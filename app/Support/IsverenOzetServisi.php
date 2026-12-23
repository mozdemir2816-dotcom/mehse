<?php

namespace App\Support;

use App\Filament\Isyeri\Pages\IsyeriDofler;
use App\Filament\Isyeri\Pages\IsyeriEgitimSaglik;
use App\Filament\Isyeri\Pages\IsyeriTebligleri;
use App\Filament\Isyeri\Pages\IsyeriTeknikTakip;
use App\Models\EgitimKatilim;
use App\Models\EgitimKaydi;
use App\Models\Firma;
use App\Models\IsEkipmani;
use App\Models\MuayeneFormu;
use App\Models\SahaBulgusu;
use App\Models\Teblig;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * İşveren Portalı (/isyeri) Tek Ekran Yönetici Özeti Servisi.
 *
 * KVKK m.6 kuralı: Yalnızca oturumdaki işverenin kendi firmasına ait özet sayılar ve genel tarihler hesaplanır;
 * tıbbi tanı, EK-2 içeriği, tetkik sonucu, çalışan T.C. kimlik no veya başka firma verileri ASLA seçilmez.
 */
final class IsverenOzetServisi
{
    /**
     * @return array{
     *     uyumluluk: array{yuzde: int, kapali_dof: int, toplam_dof: int, onayli_teblig: int, toplam_teblig: int},
     *     kritik_tehlike: array{sayi: int, acik_dof: int, onay_bekleyen: int, url: string},
     *     bekleyen_teblig: array{sayi: int, hayati_sayi: int, url: string},
     *     yaklasan: array{toplam: int, periyodik: int, egitim: int, muayene: int, en_yakin_tarih: ?string, teknik_url: string, egitim_saglik_url: string}
     * }
     */
    public static function hesapla(Firma $firma, ?Carbon $referansGun = null): array
    {
        $bugun = ($referansGun ? $referansGun->copy() : now('Europe/Istanbul'))->startOfDay();
        $otuzGunSonra = $bugun->copy()->addDays(30);
        $bugunIso = $bugun->toDateString();
        $otuzGunIso = $otuzGunSonra->toDateString();

        // 1. DÖF istatistikleri (saha_bulgulari)
        $toplamDof = 0;
        $kapaliDof = 0;
        $acikDof = 0;
        $onayBekleyenDof = 0;
        $kritikTehlikeSayi = 0;

        if (Schema::hasTable('saha_bulgulari')) {
            $bulgular = SahaBulgusu::query()
                ->where('firma_id', $firma->id)
                ->get(['id', 'durum', 'oncelik', 'olasilik', 'siddet']);

            $toplamDof = $bulgular->count();
            foreach ($bulgular as $b) {
                if ($b->kapaliMi()) {
                    $kapaliDof++;

                    continue;
                }

                $acikDof++;
                if ($b->onayBekliyorMu()) {
                    $onayBekleyenDof++;
                }

                $skor = ((int) $b->olasilik) * ((int) $b->siddet);
                if (in_array((string) $b->oncelik, ['kritik', 'yuksek'], true) || $skor >= 15) {
                    $kritikTehlikeSayi++;
                }
            }
        }

        // 2. İşveren Tebliğ istatistikleri
        $toplamTeblig = 0;
        $onayliTeblig = 0;
        $bekleyenTeblig = 0;
        $bekleyenHayatiTeblig = 0;

        if (Schema::hasTable('tebligler')) {
            $tebligler = Teblig::query()
                ->where('company_id', $firma->id)
                ->where('status', '!=', 'DRAFT')
                ->get(['id', 'status', 'category']);

            $toplamTeblig = $tebligler->count();
            foreach ($tebligler as $t) {
                if ($t->status === 'ACKNOWLEDGED') {
                    $onayliTeblig++;
                } elseif (in_array($t->status, ['SENT', 'VIEWED'], true)) {
                    $bekleyenTeblig++;
                    if ($t->category === 'HAYATI_TEHLIKE') {
                        $bekleyenHayatiTeblig++;
                    }
                }
            }
        }

        // Uyumluluk Puanı (%): Kapatılan DÖF oranı + Onaylanan Tebliğ oranı (kayıt bulunan bileşenlerin ortalaması)
        $bilesenler = [];
        if ($toplamDof > 0) {
            $bilesenler[] = ($kapaliDof / $toplamDof) * 100;
        }
        if ($toplamTeblig > 0) {
            $bilesenler[] = ($onayliTeblig / $toplamTeblig) * 100;
        }
        $uyumlulukYuzde = $bilesenler === []
            ? 100
            : (int) round(array_sum($bilesenler) / count($bilesenler));

        // 3. Yaklaşan Tarihler (30 gün içi): Periyodik Kontrol + Eğitim Yenileme + Genel Muayene (sıfır tıbbi detay)
        $enYakinTarih = null;
        $tarihGuncelle = static function (?Carbon $tarih) use (&$enYakinTarih): void {
            if (! $tarih) {
                return;
            }
            if ($enYakinTarih === null || $tarih->lt($enYakinTarih)) {
                $enYakinTarih = $tarih->copy();
            }
        };

        $yaklasanPeriyodik = 0;
        if (Schema::hasTable('is_ekipmanlari')) {
            IsEkipmani::query()
                ->where('firma_id', $firma->id)
                ->where('aktif', true)
                ->whereNotNull('sonraki_vize_tarihi')
                ->whereBetween(DB::raw('DATE(sonraki_vize_tarihi)'), [$bugunIso, $otuzGunIso])
                ->get(['id', 'sonraki_vize_tarihi'])
                ->each(function (IsEkipmani $e) use (&$yaklasanPeriyodik, $tarihGuncelle): void {
                    $yaklasanPeriyodik++;
                    $tarihGuncelle($e->sonraki_vize_tarihi ? Carbon::parse($e->sonraki_vize_tarihi)->startOfDay() : null);
                });
        }

        $yaklasanEgitim = 0;
        if (Schema::hasTable('egitim_katilimlari')) {
            $yil = match ($firma->tehlike_sinifi) {
                'cok_tehlikeli' => 1,
                'az_tehlikeli' => 3,
                default => 2,
            };
            EgitimKatilim::query()
                ->where('firma_id', $firma->id)
                ->whereNotNull('belge_tarihi')
                ->get(['id', 'belge_tarihi'])
                ->each(function (EgitimKatilim $ek) use ($yil, $bugun, $otuzGunSonra, &$yaklasanEgitim, $tarihGuncelle): void {
                    $bitis = $ek->belge_tarihi?->copy()->addYears($yil)->startOfDay();
                    if ($bitis && $bitis->betweenIncluded($bugun, $otuzGunSonra)) {
                        $yaklasanEgitim++;
                        $tarihGuncelle($bitis);
                    }
                });
        }

        if (Schema::hasTable('egitim_kayitlari')) {
            EgitimKaydi::query()
                ->with(['calisan' => fn ($q) => $q->where('firma_id', $firma->id)->where('aktif', true)])
                ->whereHas('calisan', fn ($q) => $q->where('firma_id', $firma->id)->where('aktif', true))
                ->whereNotNull('tarih')
                ->get()
                ->each(function (EgitimKaydi $k) use ($bugun, $otuzGunSonra, &$yaklasanEgitim, $tarihGuncelle): void {
                    $bitis = $k->gecerlilikTarihi()?->copy()->startOfDay();
                    if ($bitis && $bitis->betweenIncluded($bugun, $otuzGunSonra)) {
                        $yaklasanEgitim++;
                        $tarihGuncelle($bitis);
                    }
                });
        }

        // KVKK m.6: Sadece aktif çalışanlara ait önerilen kontrol tarihi sayılır; tanı/EK-2/tetkik/T.C. OKUNMAZ.
        $yaklasanMuayene = 0;
        if (Schema::hasTable('muayene_formlari')) {
            $pasifler = PasifCalisanlar::icin([$firma->id]);
            MuayeneFormu::query()
                ->where('firma_id', $firma->id)
                ->whereNotNull('onerilen_kontrol_tarihi')
                ->whereBetween(DB::raw('DATE(onerilen_kontrol_tarihi)'), [$bugunIso, $otuzGunIso])
                ->get(['id', 'firma_id', 'calisan_id', 'calisan_ad_soyad', 'onerilen_kontrol_tarihi'])
                ->reject(fn (MuayeneFormu $m): bool => $pasifler->mi($m->firma_id, $m->calisan_id, $m->calisan_ad_soyad))
                ->each(function (MuayeneFormu $m) use (&$yaklasanMuayene, $tarihGuncelle): void {
                    $yaklasanMuayene++;
                    $tarihGuncelle($m->onerilen_kontrol_tarihi ? Carbon::parse($m->onerilen_kontrol_tarihi)->startOfDay() : null);
                });
        }

        return [
            'uyumluluk' => [
                'yuzde' => $uyumlulukYuzde,
                'kapali_dof' => $kapaliDof,
                'toplam_dof' => $toplamDof,
                'onayli_teblig' => $onayliTeblig,
                'toplam_teblig' => $toplamTeblig,
            ],
            'kritik_tehlike' => [
                'sayi' => $kritikTehlikeSayi,
                'acik_dof' => $acikDof,
                'onay_bekleyen' => $onayBekleyenDof,
                'url' => IsyeriDofler::getUrl(panel: 'isyeri'),
            ],
            'bekleyen_teblig' => [
                'sayi' => $bekleyenTeblig,
                'hayati_sayi' => $bekleyenHayatiTeblig,
                'url' => IsyeriTebligleri::getUrl(panel: 'isyeri'),
            ],
            'yaklasan' => [
                'toplam' => $yaklasanPeriyodik + $yaklasanEgitim + $yaklasanMuayene,
                'periyodik' => $yaklasanPeriyodik,
                'egitim' => $yaklasanEgitim,
                'muayene' => $yaklasanMuayene,
                'en_yakin_tarih' => $enYakinTarih?->format('d.m.Y'),
                'teknik_url' => IsyeriTeknikTakip::getUrl(panel: 'isyeri'),
                'egitim_saglik_url' => IsyeriEgitimSaglik::getUrl(panel: 'isyeri'),
            ],
        ];
    }
}
