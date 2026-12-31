<?php

namespace App\Support;

use App\Filament\Pages\DofOlustur;
use App\Filament\Pages\KkdTakip;
use App\Filament\Pages\MuayeneFormu;
use App\Filament\Pages\PeriyodikKontrol;
use App\Filament\Pages\YetkinlikMatrisi;
use App\Filament\Resources\Calisans\CalisanResource;
use App\Filament\Resources\YasalEvraks\YasalEvrakResource;
use App\Models\Calisan;
use App\Models\CalisanYetkinlik;
use App\Models\Firma;
use App\Models\IsEkipmani;
use App\Models\IsyeriHesabi;
use App\Models\KkdZimmet;
use App\Models\SahaBulgusu;
use App\Models\User;
use App\Models\YasalEvrak;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Merkezi "Yapılacak İşler" Aksiyon Kuyruğu Servisi.
 *
 * Günü yaklaşan veya süresi geçen tüm kritik İSG kayıtlarını (Temel İSG Eğitimi,
 * Periyodik Sağlık Muayenesi, KKD Zimmet Yenilemesi, Ekipman Periyodik Kontrolü,
 * Açık/Geciken DÖF ve Yasal Evrak/Sözleşmeler) tek bir tarih sıralı listede birleştirir.
 *
 * Rol & KVKK kuralları:
 *  - Kullanıcı yalnızca yetkili olduğu aktif firmaların kayıtlarını görür.
 *  - İşyeri Hekimi (`hekimMi`) yalnızca atandığı firmalardaki `muayene` kategorisini görür.
 *  - İGU / İşveren / Admin rollerinde `muayene` satırları KVKK gereği yalnızca tarih,
 *    kalan gün ve durum bilgisi içerir; klinik notlar veya tetkik detayları asla okunmaz.
 */
class YapilacakIslerServisi
{
    public const KATEGORILER = [
        'egitim' => 'Eğitim',
        'yetkinlik' => 'Yetkinlik',
        'muayene' => 'Muayene',
        'kkd' => 'KKD',
        'ekipman' => 'Ekipman',
        'dof' => 'DÖF',
        'yasal_evrak' => 'Yasal Evrak',
    ];

    public const ONCELIKLER = [
        'gecikmis' => 'Gecikmiş',
        'acil' => 'Acil (≤7 gün)',
        'yaklasan' => 'Yaklaşan',
    ];

    public const ESIK_GUN = 30;

    public const DOF_ESIK_GUN = 7;

    /** Kullanıcının rolüne göre görebileceği kategoriler. @return array<int, string> */
    public static function izinliKategoriler(User|IsyeriHesabi $kullanici): array
    {
        if ($kullanici instanceof User && $kullanici->hekimMi()) {
            return ['muayene'];
        }

        return array_keys(self::KATEGORILER);
    }

    /**
     * Birleşik, en acilden başlayarak tarih sıralı aksiyon kuyruğu.
     *
     * @return Collection<int, array{
     *     id: string,
     *     firma_id: int,
     *     firma: string,
     *     kategori: string,
     *     kategori_etiket: string,
     *     baslik: string,
     *     alt_bilgi: string,
     *     son_tarih: Carbon,
     *     kalan_gun: int,
     *     oncelik: string,
     *     oncelik_etiket: string,
     *     url: ?string
     * }>
     */
    public static function kuyruk(
        User|IsyeriHesabi $kullanici,
        ?Carbon $referans = null,
        ?string $kategoriFiltresi = null,
        ?int $firmaIdFiltresi = null,
    ): Collection {
        $bugun = ($referans ?? Carbon::today())->copy()->startOfDay();
        $izinliKategoriler = static::izinliKategoriler($kullanici);

        if ($kategoriFiltresi !== null && $kategoriFiltresi !== '' && $kategoriFiltresi !== 'tumu') {
            if (! in_array($kategoriFiltresi, $izinliKategoriler, true)) {
                return collect();
            }
            $aktifKategoriler = [$kategoriFiltresi];
        } else {
            $aktifKategoriler = $izinliKategoriler;
        }

        $firmalar = static::yetkiliFirmalar($kullanici, $firmaIdFiltresi);
        if ($firmalar->isEmpty()) {
            return collect();
        }

        $firmaMap = $firmalar->keyBy('id');
        $firmaIdleri = $firmaMap->keys()->all();
        $hekimMi = $kullanici instanceof User && $kullanici->hekimMi();
        $isverenMi = $kullanici instanceof IsyeriHesabi;

        $kalemler = collect();

        // 1 & 2) Temel İSG Eğitimi + Periyodik Sağlık Muayenesi (tek sorguyla, KVKK-güvenli)
        $egitimGerek = in_array('egitim', $aktifKategoriler, true);
        $muayeneGerek = in_array('muayene', $aktifKategoriler, true);

        if ($egitimGerek || $muayeneGerek) {
            $iliskiler = [];
            if ($egitimGerek) {
                $iliskiler[] = 'egitimKayitlari:id,calisan_id,tur,tarih';
            }
            if ($muayeneGerek) {
                // KVKK: yalnızca tarih ve tür seçilir; ozgecmis/tetkikler/sistemik_muayene ASLA sorgulanmaz.
                $iliskiler[] = 'muayeneFormlari:id,calisan_id,muayene_tarihi,muayene_turu';
            }

            $calisanlar = Calisan::query()
                ->whereIn('firma_id', $firmaIdleri)
                ->where('aktif', true)
                ->with($iliskiler)
                ->get(['id', 'firma_id', 'ad_soyad', 'gorev']);

            foreach ($calisanlar as $calisan) {
                $firma = $firmaMap->get($calisan->firma_id);
                if (! $firma) {
                    continue;
                }

                $durum = IsIzinUygunlukKontrol::calisanDurumu($calisan, $firma->tehlike_sinifi, $bugun);

                if ($egitimGerek && in_array($durum['egitim']['durum'], ['dolmus', 'yaklasan'], true) && $durum['egitim']['bitis_tarihi']) {
                    $kalan = (int) $durum['egitim']['kalan_gun'];
                    $kalemler->push(static::kalemOlustur(
                        id: 'egitim-'.$calisan->id,
                        firma: $firma,
                        kategori: 'egitim',
                        baslik: $calisan->ad_soyad.' — Temel İSG Eğitimi',
                        altBilgi: ($calisan->gorev ? $calisan->gorev.' · ' : '').'Periyot: '.$durum['egitim']['periyot_yil'].' yıl',
                        sonTarih: $durum['egitim']['bitis_tarihi'],
                        kalanGun: $kalan,
                        url: $isverenMi ? null : static::sayfaUrl(fn () => CalisanResource::getUrl('view', ['record' => $calisan->id])),
                    ));
                }

                if ($muayeneGerek && in_array($durum['muayene']['durum'], ['dolmus', 'yaklasan'], true) && $durum['muayene']['bitis_tarihi']) {
                    $kalan = (int) $durum['muayene']['kalan_gun'];
                    $url = match (true) {
                        $isverenMi => null,
                        $hekimMi => static::sayfaUrl(fn () => MuayeneFormu::getUrl(['firma' => $firma->id, 'calisan' => $calisan->id])),
                        default => static::sayfaUrl(fn () => CalisanResource::getUrl('view', ['record' => $calisan->id])),
                    };

                    $kalemler->push(static::kalemOlustur(
                        id: 'muayene-'.$calisan->id,
                        firma: $firma,
                        kategori: 'muayene',
                        baslik: $calisan->ad_soyad.' — Periyodik Sağlık Muayenesi',
                        altBilgi: ($calisan->gorev ? $calisan->gorev.' · ' : '').'Periyot: '.$durum['muayene']['periyot_yil'].' yıl',
                        sonTarih: $durum['muayene']['bitis_tarihi'],
                        kalanGun: $kalan,
                        url: $url,
                    ));
                }
            }
        }

        // 3) KKD Zimmet Yenilemeleri (geçmiş veya ≤30 gün)
        if (in_array('kkd', $aktifKategoriler, true)) {
            $kkdEsik = $bugun->copy()->addDays(self::ESIK_GUN)->toDateString();
            $zimmetler = KkdZimmet::query()
                ->whereIn('firma_id', $firmaIdleri)
                ->where('durum', 'teslim_edildi')
                ->whereHas('calisan', fn ($q) => $q->where('aktif', true))
                ->where(function ($w) use ($kkdEsik): void {
                    $w->whereDate('yenileme_tarihi', '<=', $kkdEsik)
                        ->orWhereDate('son_kullanma', '<=', $kkdEsik);
                })
                ->with('calisan:id,ad_soyad')
                ->get(['id', 'firma_id', 'calisan_id', 'tur', 'kategori', 'yenileme_tarihi', 'son_kullanma', 'durum']);

            foreach ($zimmetler as $z) {
                $firma = $firmaMap->get($z->firma_id);
                $vade = $z->vade();
                if (! $firma || ! $vade) {
                    continue;
                }
                $kalan = (int) $bugun->diffInDays($vade->copy()->startOfDay(), false);
                if ($kalan > self::ESIK_GUN) {
                    continue;
                }

                $ad = $z->calisan?->ad_soyad ?: 'Çalışan';
                $ekipman = $z->tur ?: $z->kategoriEtiketi();

                $kalemler->push(static::kalemOlustur(
                    id: 'kkd-'.$z->id,
                    firma: $firma,
                    kategori: 'kkd',
                    baslik: $ad.' — '.$ekipman.' (KKD Yenileme)',
                    altBilgi: 'Zimmet yenileme / SKT takibi',
                    sonTarih: $vade->copy()->startOfDay(),
                    kalanGun: $kalan,
                    url: $isverenMi ? null : static::sayfaUrl(fn () => KkdTakip::getUrl(['firma' => $firma->id])),
                ));
            }
        }

        // 4) Ekipman Periyodik Kontrolleri (geçmiş veya ≤30 gün)
        if (in_array('ekipman', $aktifKategoriler, true)) {
            $ekipmanEsik = $bugun->copy()->addDays(self::ESIK_GUN)->toDateString();
            $ekipmanlar = IsEkipmani::query()
                ->whereIn('firma_id', $firmaIdleri)
                ->where('aktif', true)
                ->whereNotNull('sonraki_vize_tarihi')
                ->whereDate('sonraki_vize_tarihi', '<=', $ekipmanEsik)
                ->get(['id', 'firma_id', 'ekipman_adi', 'seri_no', 'sonraki_vize_tarihi']);

            foreach ($ekipmanlar as $e) {
                $firma = $firmaMap->get($e->firma_id);
                if (! $firma || ! $e->sonraki_vize_tarihi) {
                    continue;
                }
                $vize = $e->sonraki_vize_tarihi->copy()->startOfDay();
                $kalan = (int) $bugun->diffInDays($vize, false);

                $kalemler->push(static::kalemOlustur(
                    id: 'ekipman-'.$e->id,
                    firma: $firma,
                    kategori: 'ekipman',
                    baslik: $e->ekipman_adi.' — Periyodik Kontrol',
                    altBilgi: $e->seri_no ? 'Seri No: '.$e->seri_no : 'İş Ekipmanı Vize Takibi',
                    sonTarih: $vize,
                    kalanGun: $kalan,
                    url: $isverenMi ? null : static::sayfaUrl(fn () => PeriyodikKontrol::getUrl(['firma' => $firma->id])),
                ));
            }
        }

        // 5) Açık / Geciken DÖF Maddeleri (termin geçmiş veya ≤7 gün)
        if (in_array('dof', $aktifKategoriler, true)) {
            $dofEsik = $bugun->copy()->addDays(self::DOF_ESIK_GUN)->toDateString();
            $bulgular = SahaBulgusu::query()
                ->whereIn('firma_id', $firmaIdleri)
                ->whereNotIn('durum', ['kapandi', 'ertelendi'])
                ->whereNotNull('termin')
                ->whereDate('termin', '<=', $dofEsik)
                ->get(['id', 'firma_id', 'bulgu_no', 'uygunsuzluk', 'sorumlu', 'termin', 'durum']);

            foreach ($bulgular as $b) {
                $firma = $firmaMap->get($b->firma_id);
                if (! $firma || ! $b->termin) {
                    continue;
                }
                $termin = $b->termin->copy()->startOfDay();
                $kalan = (int) $bugun->diffInDays($termin, false);

                $kalemler->push(static::kalemOlustur(
                    id: 'dof-'.$b->id,
                    firma: $firma,
                    kategori: 'dof',
                    baslik: ($b->bulgu_no ? $b->bulgu_no.': ' : '').str($b->uygunsuzluk)->limit(70),
                    altBilgi: $b->sorumlu ? 'Sorumlu: '.$b->sorumlu : 'Açık DÖF / Saha Bulgusu',
                    sonTarih: $termin,
                    kalanGun: $kalan,
                    url: $isverenMi ? null : static::sayfaUrl(fn () => DofOlustur::getUrl(['firma' => $firma->id])),
                ));
            }
        }

        // 6) Yasal Evrak & Sözleşmeler (geçmiş veya hatirlatma_gun içinde)
        if (in_array('yasal_evrak', $aktifKategoriler, true) && Schema::hasTable('yasal_evraklar')) {
            $evraklar = YasalEvrak::query()
                ->whereIn('firma_id', $firmaIdleri)
                ->where('durum', 'aktif')
                ->get(['id', 'firma_id', 'kategori', 'baslik', 'belge_no', 'bitis_tarihi', 'hatirlatma_gun']);

            foreach ($evraklar as $evrak) {
                $firma = $firmaMap->get($evrak->firma_id);
                if (! $firma || ! $evrak->bitis_tarihi) {
                    continue;
                }

                $durum = $evrak->takipDurumu($bugun);
                if (! in_array($durum, ['suresi_doldu', 'yaklasiyor'], true)) {
                    continue;
                }

                $kalan = $evrak->kalanGun($bugun);
                $kalemler->push(static::kalemOlustur(
                    id: 'yasal_evrak-'.$evrak->id,
                    firma: $firma,
                    kategori: 'yasal_evrak',
                    baslik: $evrak->baslik,
                    altBilgi: $evrak->kategoriEtiketi().($evrak->belge_no ? ' · No: '.$evrak->belge_no : ''),
                    sonTarih: $evrak->bitis_tarihi->copy()->startOfDay(),
                    kalanGun: $kalan,
                    url: $isverenMi ? null : static::sayfaUrl(fn () => YasalEvrakResource::getUrl('edit', ['record' => $evrak->id])),
                ));
            }
        }

        // 7) Personel İSG Yetkinlikleri & Sertifikaları (zorunlu olup süresi geçmiş veya ≤30 gün kalmış; temel eğitim/muayene/KKD ile mükerrer olmaz)
        if (in_array('yetkinlik', $aktifKategoriler, true) && Schema::hasTable('calisan_yetkinlikleri')) {
            $yetkEsik = $bugun->copy()->addDays(self::ESIK_GUN)->toDateString();
            $yetkinlikler = CalisanYetkinlik::query()
                ->whereIn('firma_id', $firmaIdleri)
                ->where('zorunlu_mu', true)
                ->whereNotIn('yetkinlik_kodu', ['temel_isg', 'saglik_muayene', 'kkd_kullanim'])
                ->whereNotNull('gecerlilik_bitis')
                ->whereDate('gecerlilik_bitis', '<=', $yetkEsik)
                ->whereHas('calisan', fn ($q) => $q->where('aktif', true))
                ->with('calisan:id,ad_soyad,gorev')
                ->get(['id', 'firma_id', 'calisan_id', 'yetkinlik_kodu', 'gecerlilik_bitis', 'belge_no']);

            foreach ($yetkinlikler as $yk) {
                $firma = $firmaMap->get($yk->firma_id);
                if (! $firma || ! $yk->gecerlilik_bitis) {
                    continue;
                }
                $bitis = $yk->gecerlilik_bitis->copy()->startOfDay();
                $kalan = (int) $bugun->diffInDays($bitis, false);
                $yetkAdi = YetkinlikMatrisiMotoru::YETKINLIKLER[$yk->yetkinlik_kodu]['ad'] ?? $yk->yetkinlik_kodu;
                $ad = $yk->calisan?->ad_soyad ?: 'Çalışan';

                $kalemler->push(static::kalemOlustur(
                    id: 'yetkinlik-'.$yk->id,
                    firma: $firma,
                    kategori: 'yetkinlik',
                    baslik: $ad.' — '.$yetkAdi,
                    altBilgi: ($yk->calisan?->gorev ? $yk->calisan->gorev.' · ' : '').($yk->belge_no ? 'Belge No: '.$yk->belge_no : 'Yetkinlik Matrisi'),
                    sonTarih: $bitis,
                    kalanGun: $kalan,
                    url: $isverenMi ? null : static::sayfaUrl(fn () => YetkinlikMatrisi::getUrl(['firma' => $firma->id])),
                ));
            }
        }

        return $kalemler
            ->sortBy(fn (array $k) => [$k['kalan_gun'], $k['firma'], $k['baslik']])
            ->values();
    }

    /**
     * Kuyruk kalemlerinden Dashboard / sayfa üstü KPI özetini hesaplar.
     *
     * @param  Collection<int, array<string, mixed>>  $kalemler
     * @return array{gecikmis: int, otuz_gun: int, yasal_evrak: int, toplam: int, kategori_sayilari: array<string, int>}
     */
    public static function ozet(Collection $kalemler): array
    {
        $kategoriSayilari = [];
        foreach (array_keys(self::KATEGORILER) as $kat) {
            $kategoriSayilari[$kat] = $kalemler->where('kategori', $kat)->count();
        }

        return [
            'gecikmis' => $kalemler->filter(fn (array $k) => $k['kalan_gun'] < 0)->count(),
            'otuz_gun' => $kalemler->filter(fn (array $k) => $k['kalan_gun'] >= 0 && $k['kalan_gun'] <= 30)->count(),
            'yasal_evrak' => $kategoriSayilari['yasal_evrak'] ?? 0,
            'toplam' => $kalemler->count(),
            'kategori_sayilari' => $kategoriSayilari,
        ];
    }

    /** @return Collection<int, Firma> */
    private static function yetkiliFirmalar(User|IsyeriHesabi $kullanici, ?int $firmaIdFiltresi): Collection
    {
        if ($kullanici instanceof IsyeriHesabi) {
            $idler = $kullanici->firma_id ? [(int) $kullanici->firma_id] : [];
        } else {
            $idler = array_values(array_map('intval', collect($kullanici->calismaFirmaIdleri())->all()));
        }

        if ($firmaIdFiltresi !== null) {
            $idler = in_array($firmaIdFiltresi, $idler, true) ? [$firmaIdFiltresi] : [];
        }

        if ($idler === []) {
            return collect();
        }

        return Firma::query()
            ->withoutGlobalScope('gorunurluk')
            ->whereIn('id', $idler)
            ->where('aktif', true)
            ->orderBy('unvan')
            ->get(['id', 'unvan', 'tehlike_sinifi']);
    }

    /** @return array<string, mixed> */
    private static function kalemOlustur(
        string $id,
        Firma $firma,
        string $kategori,
        string $baslik,
        string $altBilgi,
        Carbon $sonTarih,
        int $kalanGun,
        ?string $url,
    ): array {
        $oncelik = match (true) {
            $kalanGun < 0 => 'gecikmis',
            $kalanGun <= 7 => 'acil',
            default => 'yaklasan',
        };

        return [
            'id' => $id,
            'firma_id' => (int) $firma->id,
            'firma' => (string) $firma->unvan,
            'kategori' => $kategori,
            'kategori_etiket' => self::KATEGORILER[$kategori] ?? $kategori,
            'baslik' => $baslik,
            'alt_bilgi' => $altBilgi,
            'son_tarih' => $sonTarih,
            'kalan_gun' => $kalanGun,
            'oncelik' => $oncelik,
            'oncelik_etiket' => match ($oncelik) {
                'gecikmis' => 'Gecikmiş',
                'acil' => 'Acil',
                default => 'Yaklaşan',
            },
            'url' => $url,
        ];
    }

    private static function sayfaUrl(callable $uretici): ?string
    {
        try {
            return $uretici();
        } catch (Throwable) {
            return null;
        }
    }
}
