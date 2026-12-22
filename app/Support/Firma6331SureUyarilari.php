<?php

namespace App\Support;

use App\Models\AcilDurumPlani;
use App\Models\Firma;
use App\Models\IsEkipmani;
use App\Models\RiskDegerlendirmesi;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

/**
 * [H2] İşveren (/isyeri) Paneli için 6331 Sayılı Kanun Periyodik Süre Uyarı Hesaplayıcısı.
 *
 * Firmanın tehlike sınıfına göre (Çok Tehlikeli: RD/ADEP 2 yıl, Eğitim 1 yıl;
 * Tehlikeli: RD/ADEP 4 yıl, Eğitim 2 yıl; Az Tehlikeli: RD/ADEP 6 yıl, Eğitim 3 yıl):
 *  - Süresi geçmiş veya eksik belge → 'kirmizi'
 *  - 30 gün veya daha az kalmış belge/eğitim/ekipman/sözleşme → 'sari'
 */
class Firma6331SureUyarilari
{
    public const UYARI_GUN = 30;

    /**
     * @return array<int, array{seviye: 'kirmizi'|'sari', baslik: string, detay: string, kalan_gun: ?int, tarih: ?string}>
     */
    public static function hesapla(Firma $firma): array
    {
        $uyarilar = [];
        $bugun = now()->startOfDay();
        $sinif = $firma->tehlike_sinifi ?: 'tehlikeli';
        $rdYil = (int) config('isg.risk_gecerlilik_yili.'.$sinif, 4);
        $adepYil = (int) config('isg.acil_durum.gecerlilik_yili.'.$sinif, 6);
        $egitimYil = match ($sinif) {
            'cok_tehlikeli' => 1,
            'az_tehlikeli' => 3,
            default => 2,
        };

        // 1. Risk Değerlendirmesi (6331 m.10 — 2/4/6 yıl)
        $sonRd = RiskDegerlendirmesi::query()
            ->where('firma_id', $firma->id)
            ->orderByDesc('gecerlilik_tarihi')
            ->orderByDesc('rapor_tarihi')
            ->first(['rapor_tarihi', 'gecerlilik_tarihi']);

        if (! $sonRd) {
            $uyarilar[] = [
                'seviye' => 'kirmizi',
                'baslik' => 'Risk Değerlendirmesi Eksik',
                'detay' => "6331 s.K. m.10 gereği ({$rdYil} yıl periyotlu) güncel risk değerlendirmesi bulunmuyor.",
                'kalan_gun' => null,
                'tarih' => null,
            ];
        } else {
            $bitis = $sonRd->gecerlilik_tarihi
                ? Carbon::parse($sonRd->gecerlilik_tarihi)->startOfDay()
                : ($sonRd->rapor_tarihi ? Carbon::parse($sonRd->rapor_tarihi)->addYears($rdYil)->startOfDay() : null);

            if ($bitis) {
                $kalan = (int) $bugun->diffInDays($bitis, false);
                if ($kalan < 0) {
                    $uyarilar[] = [
                        'seviye' => 'kirmizi',
                        'baslik' => 'Risk Değerlendirmesi Süresi Doldu',
                        'detay' => abs($kalan).' gün önce sona erdi ('.$bitis->format('d.m.Y').').',
                        'kalan_gun' => $kalan,
                        'tarih' => $bitis->format('d.m.Y'),
                    ];
                } elseif ($kalan <= self::UYARI_GUN) {
                    $uyarilar[] = [
                        'seviye' => 'sari',
                        'baslik' => 'Risk Değerlendirmesi Yenileme Yaklaşıyor',
                        'detay' => "Yenilemeye {$kalan} gün kaldı ({$bitis->format('d.m.Y')}).",
                        'kalan_gun' => $kalan,
                        'tarih' => $bitis->format('d.m.Y'),
                    ];
                }
            }
        }

        // 2. Acil Durum Eylem Planı — ADEP (6331 m.11 — 2/4/6 yıl)
        $sonAdep = AcilDurumPlani::query()
            ->where('firma_id', $firma->id)
            ->orderByDesc('gecerlilik_tarihi')
            ->orderByDesc('rapor_tarihi')
            ->first(['rapor_tarihi', 'gecerlilik_tarihi']);

        if (! $sonAdep) {
            $uyarilar[] = [
                'seviye' => 'kirmizi',
                'baslik' => 'Acil Durum Planı (ADEP) Eksik',
                'detay' => "6331 s.K. m.11 gereği ({$adepYil} yıl periyotlu) güncel ADEP bulunmuyor.",
                'kalan_gun' => null,
                'tarih' => null,
            ];
        } else {
            $bitis = $sonAdep->gecerlilik_tarihi
                ? Carbon::parse($sonAdep->gecerlilik_tarihi)->startOfDay()
                : ($sonAdep->rapor_tarihi ? Carbon::parse($sonAdep->rapor_tarihi)->addYears($adepYil)->startOfDay() : null);

            if ($bitis) {
                $kalan = (int) $bugun->diffInDays($bitis, false);
                if ($kalan < 0) {
                    $uyarilar[] = [
                        'seviye' => 'kirmizi',
                        'baslik' => 'Acil Durum Planı (ADEP) Süresi Doldu',
                        'detay' => abs($kalan).' gün önce sona erdi ('.$bitis->format('d.m.Y').').',
                        'kalan_gun' => $kalan,
                        'tarih' => $bitis->format('d.m.Y'),
                    ];
                } elseif ($kalan <= self::UYARI_GUN) {
                    $uyarilar[] = [
                        'seviye' => 'sari',
                        'baslik' => 'Acil Durum Planı (ADEP) Yenileme Yaklaşıyor',
                        'detay' => "Yenilemeye {$kalan} gün kaldı ({$bitis->format('d.m.Y')}).",
                        'kalan_gun' => $kalan,
                        'tarih' => $bitis->format('d.m.Y'),
                    ];
                }
            }
        }

        // 3. Çalışan Periyodik İSG Eğitimleri (1/2/3 yıl — EgitimTakibi motoru)
        if (Schema::hasTable('calisanlar')) {
            $egitimSatirlari = EgitimTakibi::satirlar($firma);
            $gecmis = $egitimSatirlari->where('durum', 'dolmus')->count();
            $yaklasan = $egitimSatirlari->filter(
                fn (array $s): bool => $s['durum'] === 'yaklasan'
                    || ($s['kalan_gun'] !== null && $s['kalan_gun'] >= 0 && $s['kalan_gun'] <= self::UYARI_GUN)
            )->count();

            if ($gecmis > 0) {
                $uyarilar[] = [
                    'seviye' => 'kirmizi',
                    'baslik' => "İSG Eğitim Süresi Dolan Çalışanlar ({$gecmis} kişi)",
                    'detay' => "{$egitimYil} yıllık periyot dolmuş; yenileme eğitimi planlanmalıdır.",
                    'kalan_gun' => -1,
                    'tarih' => null,
                ];
            } elseif ($yaklasan > 0) {
                $uyarilar[] = [
                    'seviye' => 'sari',
                    'baslik' => "İSG Eğitimi 30 Gün İçinde Dolacak ({$yaklasan} kişi)",
                    'detay' => "{$egitimYil} yıllık periyodik eğitim süresi yaklaşıyor.",
                    'kalan_gun' => self::UYARI_GUN,
                    'tarih' => null,
                ];
            }
        }

        // 4. İş Ekipmanları Periyodik Kontrolleri (is_ekipmanlari)
        if (Schema::hasTable('is_ekipmanlari')) {
            $ekipmanlar = IsEkipmani::query()
                ->where('firma_id', $firma->id)
                ->where('aktif', true)
                ->get(['sonraki_vize_tarihi', 'sonuc', 'ozel_notlar']);

            $gecmisEkipman = 0;
            $yaklasanEkipman = 0;
            foreach ($ekipmanlar as $ek) {
                if ($ek->sonuc === 'uygun_degil' || EkipmanEk3Meta::kullanilamazMi($ek)) {
                    $gecmisEkipman++;

                    continue;
                }
                if (! $ek->sonraki_vize_tarihi) {
                    continue;
                }
                $kalan = (int) $bugun->diffInDays(Carbon::parse($ek->sonraki_vize_tarihi)->startOfDay(), false);
                if ($kalan < 0) {
                    $gecmisEkipman++;
                } elseif ($kalan <= self::UYARI_GUN) {
                    $yaklasanEkipman++;
                }
            }

            if ($gecmisEkipman > 0) {
                $uyarilar[] = [
                    'seviye' => 'kirmizi',
                    'baslik' => "Periyodik Kontrolü Geciken / Uygunsuz Ekipman ({$gecmisEkipman} adet)",
                    'detay' => 'İş Ekipmanları Yönetmeliği gereği akredite periyodik kontrol yaptırılmalıdır.',
                    'kalan_gun' => -1,
                    'tarih' => null,
                ];
            } elseif ($yaklasanEkipman > 0) {
                $uyarilar[] = [
                    'seviye' => 'sari',
                    'baslik' => "Periyodik Kontrolü 30 Gün İçinde Dolacak Ekipman ({$yaklasanEkipman} adet)",
                    'detay' => 'Kontrol tarihleri yaklaşan iş ekipmanları için randevu planlayın.',
                    'kalan_gun' => self::UYARI_GUN,
                    'tarih' => null,
                ];
            }
        }

        // 5. OSGB / İSG Hizmet Sözleşmesi Bitiş Tarihi
        if ($firma->sozlesme_bitis) {
            $bitis = Carbon::parse($firma->sozlesme_bitis)->startOfDay();
            $kalan = (int) $bugun->diffInDays($bitis, false);
            if ($kalan < 0) {
                $uyarilar[] = [
                    'seviye' => 'kirmizi',
                    'baslik' => 'İSG Hizmet Sözleşmesi Süresi Doldu',
                    'detay' => abs($kalan).' gün önce sona erdi ('.$bitis->format('d.m.Y').').',
                    'kalan_gun' => $kalan,
                    'tarih' => $bitis->format('d.m.Y'),
                ];
            } elseif ($kalan <= self::UYARI_GUN) {
                $uyarilar[] = [
                    'seviye' => 'sari',
                    'baslik' => 'İSG Hizmet Sözleşmesi Yenileme Yaklaşıyor',
                    'detay' => "Sözleşme bitişine {$kalan} gün kaldı ({$bitis->format('d.m.Y')}).",
                    'kalan_gun' => $kalan,
                    'tarih' => $bitis->format('d.m.Y'),
                ];
            }
        }

        // Önce kırmızılar, sonra sarılar
        usort($uyarilar, static fn (array $a, array $b): int => ($a['seviye'] === $b['seviye']) ? 0 : ($a['seviye'] === 'kirmizi' ? -1 : 1));

        return $uyarilar;
    }
}
