<?php

namespace App\Support;

use App\Models\EgitimKatilim;
use App\Models\Firma;
use App\Models\YillikPlan;
use Illuminate\Support\Collection;

/**
 * Eğitim katılım formunun FİRMAYA özgü içeriği (işyerine özgü / 4. eğitim konuları). Boş form çıktılarında
 * (Matbu Evrak Paketi, Evrakları İndir, Boş Form) sektörün genel şablonu yerine firmanın GÜNCEL konuları basılsın diye:
 * firmanın Yıllık Eğitim Planı 4. bölümü, en son Eğitim Katılım formu, iş kalemleri ve kütüphane konuları
 * NACE/sektör eşleşmese dahi eksiksiz dahil edilir.
 */
class EgitimFirmaIcerigi
{
    /**
     * Yıllık Eğitim Planı'nın 4. bölümünden kurulan işyerine özgü bölüm; plan yok/boşsa null.
     *
     * Önce belirtilen yıla (varsayılan: mevcut yıl), orada 4. bölüm yoksa firmanın
     * 4. bölümü dolu en güncel Yıllık Eğitim Planı'na (ör. 2027 veya bir önceki yıl) bakar.
     */
    public static function planOzguBolumu(Firma $firma, string $egitimTuru, ?int $yil = null): ?array
    {
        return self::enGuncelPlanOzgu($firma, $egitimTuru, $yil)['bolum'] ?? null;
    }

    /**
     * Yıllık Eğitim Planı'nın 4. bölümünü güncelleme zamanı ve yılıyla birlikte döndürür.
     *
     * @return array{bolum: array{sektor: string, maddeler: array<int, array<string, mixed>>}, yil: int, updated_at: \Illuminate\Support\Carbon|null}|null
     */
    public static function enGuncelPlanOzgu(Firma $firma, string $egitimTuru, ?int $yil = null): ?array
    {
        $hedefYil = $yil ?? (int) now()->year;
        $bulunanYil = $hedefYil;
        $guncellemeZamani = null;

        $plan = YillikPlan::query()
            ->where('firma_id', $firma->id)
            ->where('yil', $hedefYil)
            ->first(['yil', 'egitimler', 'updated_at']);

        $konular = self::egitimlerdenOzguKonular($plan?->egitimler ?? []);
        $guncellemeZamani = $plan?->updated_at;

        if ($konular->isEmpty() && $yil === null) {
            $planlar = YillikPlan::query()
                ->where('firma_id', $firma->id)
                ->where('yil', '!=', $hedefYil)
                ->orderByDesc('yil')
                ->get(['yil', 'egitimler', 'updated_at']);

            foreach ($planlar as $p) {
                $aday = self::egitimlerdenOzguKonular($p->egitimler ?? []);
                if ($aday->isNotEmpty()) {
                    $konular = $aday;
                    $bulunanYil = (int) $p->yil;
                    $guncellemeZamani = $p->updated_at;
                    break;
                }
            }
        }

        if ($konular->isEmpty()) {
            return null;
        }

        $sinif = $firma->tehlike_sinifi ?: 'az_tehlikeli';
        // 4. bölüm fiili dk: Az Tehlikeli 2s (90 dk), Tehlikeli 4s (180 dk), Çok Tehlikeli 4s (180 dk).
        $blokDk = in_array($sinif, ['tehlikeli', 'cok_tehlikeli'], true) ? 180 : 90;
        $maddeler = $konular->map(fn (string $k) => ['madde' => $k, 'dakika' => 15, 'dahil' => true])->all();

        return [
            'yil' => $bulunanYil,
            'updated_at' => $guncellemeZamani,
            'bolum' => [
                'sektor' => 'Firmaya özgü ('.$bulunanYil.' Yıllık Eğitim Planı)',
                'maddeler' => EgitimIcerikOlusturucu::bolumDakikalariniDagit($maddeler, $blokDk),
            ],
        ];
    }

    /**
     * Matbu boş eğitim katılım formu için SADE ve FİRMAYA ÖZGÜ içerik (şablon/kütüphane şişirmesi yapmaz):
     *  1. Firmanın Yıllık Eğitim Planı 4. bölümü doluysa DOĞRUDAN ve YALNIZCA o konular kullanılır.
     *  2. YEP 4. bölümü yoksa ve firmada seçili iş kalemleri varsa yalnızca o iş kalemlerinin konuları kullanılır.
     *  3. İkisi de yoksa yalnızca ilgili sektör şablonu (kütüphane yığmadan) kullanılır.
     *
     * @return array<string, mixed>
     */
    public static function matbuFormIcerigi(Firma $firma, string $baslikAnahtari, ?string $sektorAnahtari, string $egitimTuru): array
    {
        $sinif = $firma->tehlike_sinifi ?: 'az_tehlikeli';
        if ($baslikAnahtari !== 'genel') {
            return EgitimIcerikOlusturucu::olustur($baslikAnahtari, null, $sinif, $egitimTuru);
        }

        // 1. Öncelik: Yıllık Eğitim Planı 4. Bölümü — birebir firmanın kendi konuları (ör. 5 konuysa 5 konu)
        if ($planOzgu = self::planOzguBolumu($firma, $egitimTuru)) {
            $icerik = EgitimIcerikOlusturucu::olustur('genel', null, $sinif, $egitimTuru);
            $icerik['isyerine_ozgu'] = $planOzgu;

            return $icerik;
        }

        // 2. Öncelik: Firmanın seçili iş kalemleri (YEP henüz açılmamışsa)
        $isKalemiKonulari = collect($firma->isKalemiEgitimKonulari())
            ->map(fn ($k) => trim((string) $k))
            ->filter()
            ->unique(fn (string $k) => EgitimKonulari::normalize($k))
            ->values();

        if ($isKalemiKonulari->isNotEmpty()) {
            $blokDk = in_array($sinif, ['tehlikeli', 'cok_tehlikeli'], true) ? 180 : 90;
            $maddeler = $isKalemiKonulari->map(fn (string $k) => ['madde' => $k, 'dakika' => 15, 'dahil' => true])->all();
            $icerik = EgitimIcerikOlusturucu::olustur('genel', null, $sinif, $egitimTuru);
            $icerik['isyerine_ozgu'] = [
                'sektor' => 'Firmaya özgü (İş Kalemleri)',
                'maddeler' => EgitimIcerikOlusturucu::bolumDakikalariniDagit($maddeler, $blokDk),
            ];

            return $icerik;
        }

        // 3. Son çare: Yalnızca NACE / gerçek iş grubunun temiz sektör şablonu (kütüphane yığmadan)
        $etkinSektor = $sektorAnahtari ?: IseOzguSenkron::etkinGrup($firma);

        return EgitimIcerikOlusturucu::olustur('genel', $etkinSektor, $sinif, $egitimTuru);
    }

    /**
     * Boş form için içerik: sektör şablonunun (varsa) üzerine firmanın kendi güncel konularını
     * (Yıllık Eğitim Planı 4. bölümü, en son Eğitim Katılım formu, iş kalemleri, kütüphane) ekler.
     * Sektör boş/eşleşmemiş olsa dahi firmanın kendi 4. bölümü eksiksiz kurulur.
     *
     * @return array<string, mixed>
     */
    public static function bosForm(Firma $firma, string $baslikAnahtari, ?string $sektorAnahtari, string $egitimTuru): array
    {
        $etkinSektor = $sektorAnahtari ?: IseOzguSenkron::etkinGrup($firma);
        $icerik = EgitimIcerikOlusturucu::olustur($baslikAnahtari, $etkinSektor, $firma->tehlike_sinifi ?: 'az_tehlikeli', $egitimTuru);

        return self::firmaKonulariniEkle($icerik, $firma, $baslikAnahtari, $etkinSektor, $egitimTuru);
    }

    /**
     * Verilen içeriğin (şablon, son form ya da ekrandaki form) işe özgü bölümüne firmanın güncel
     * konularını EKLER; mevcut konuları korur, 4. bölüm boş/null ise oluşturur.
     *
     * @param  array<string, mixed>  $icerik
     * @return array<string, mixed>
     */
    public static function firmaKonulariniEkle(array $icerik, Firma $firma, string $baslikAnahtari, ?string $sektorAnahtari, string $egitimTuru): array
    {
        if ($baslikAnahtari !== 'genel' || ($icerik['tip'] ?? null) !== 'genel') {
            return $icerik;
        }

        $planOzgu = self::planOzguBolumu($firma, $egitimTuru);
        $sonForm = self::enSonOzguForm($firma);

        $firmaKonulari = collect($planOzgu['maddeler'] ?? [])->pluck('madde')
            ->merge(self::aktifOzguMaddeler($sonForm?->konu_secimleri ?? [])->pluck('madde'))
            ->merge($firma->isKalemiEgitimKonulari())
            ->merge(IseOzguEgitimKutuphanesi::firmaIcin($firma)->pluck('ad'))
            ->map(fn ($k) => trim((string) $k))
            ->filter()
            ->unique(fn (string $k) => EgitimKonulari::normalize($k))
            ->values();

        if ($firmaKonulari->isEmpty()) {
            return $icerik;
        }

        if (! isset($icerik['isyerine_ozgu']) || ! is_array($icerik['isyerine_ozgu'])) {
            $icerik['isyerine_ozgu'] = [
                'sektor' => $planOzgu['sektor']
                    ?? ($sonForm?->konu_secimleri['isyerine_ozgu']['sektor'] ?? 'Firmaya özgü'),
                'maddeler' => [],
            ];
        }

        if (! isset($icerik['isyerine_ozgu']['maddeler']) || ! is_array($icerik['isyerine_ozgu']['maddeler'])) {
            $icerik['isyerine_ozgu']['maddeler'] = [];
        }

        // Mevcut maddeleri (hem dahil olan hem olmayanları) normalize anahtarla indeksle.
        $mevcutIndeks = [];
        foreach ($icerik['isyerine_ozgu']['maddeler'] as $idx => $m) {
            $norm = EgitimKonulari::normalize((string) ($m['madde'] ?? ''));
            if ($norm !== '') {
                $mevcutIndeks[$norm] = $idx;
            }
        }

        $eklendi = false;
        foreach ($firmaKonulari as $konu) {
            $norm = EgitimKonulari::normalize($konu);
            if ($norm === '') {
                continue;
            }
            if (isset($mevcutIndeks[$norm])) {
                // Önceden pasif (ör. uzaktan oturumdan kalma) ise matbuda tekrar dahil et.
                if (! ($icerik['isyerine_ozgu']['maddeler'][$mevcutIndeks[$norm]]['dahil'] ?? true)) {
                    $icerik['isyerine_ozgu']['maddeler'][$mevcutIndeks[$norm]]['dahil'] = true;
                    $eklendi = true;
                }

                continue;
            }

            $icerik['isyerine_ozgu']['maddeler'][] = ['madde' => $konu, 'dakika' => 10, 'dahil' => true];
            $mevcutIndeks[$norm] = array_key_last($icerik['isyerine_ozgu']['maddeler']);
            $eklendi = true;
        }

        if ($eklendi) {
            $sinif = $firma->tehlike_sinifi ?: 'az_tehlikeli';
            $blokDk = in_array($sinif, ['tehlikeli', 'cok_tehlikeli'], true) ? 180 : 90;
            $icerik['isyerine_ozgu']['maddeler'] = EgitimIcerikOlusturucu::bolumDakikalariniDagit(
                $icerik['isyerine_ozgu']['maddeler'],
                $blokDk,
            );
        }

        return $icerik;
    }

    /**
     * Bir `konu_secimleri` dizisi içindeki dahil (`dahil = true`) işyerine özgü maddeleri döndürür.
     *
     * @param  array<string, mixed>  $icerik
     * @return Collection<int, array<string, mixed>>
     */
    public static function aktifOzguMaddeler(array $icerik): Collection
    {
        return collect($icerik['isyerine_ozgu']['maddeler'] ?? [])
            ->filter(fn ($m) => is_array($m) && ($m['dahil'] ?? true) && filled(trim((string) ($m['madde'] ?? ''))))
            ->values();
    }

    /**
     * Firmanın 4. bölümü (işyerine özgü) dolu olan EN SON temel İSG eğitim katılım kaydını döndürür.
     * İlk/tekrar, sektör veya iş kolu fark etmeksizin en güncel kaydı bulur.
     */
    public static function enSonOzguForm(Firma $firma): ?EgitimKatilim
    {
        $kayitlar = $firma->egitimKatilimlari()
            ->where('baslik_anahtari', 'genel')
            ->orderByRaw('DATE(COALESCE(belge_tarihi, created_at)) desc')
            ->latest('id')
            ->limit(25)
            ->get();

        return $kayitlar->first(fn (EgitimKatilim $k) => self::aktifOzguMaddeler($k->konu_secimleri ?? [])->isNotEmpty());
    }

    /**
     * @param  array<int, array<string, mixed>>  $egitimler
     * @return Collection<int, string>
     */
    private static function egitimlerdenOzguKonular(array $egitimler): Collection
    {
        return collect($egitimler)
            ->where('kategori', 'ise_ozgu')
            ->pluck('konu')
            ->map(fn ($k) => trim((string) $k))
            ->filter()
            ->unique(fn (string $k) => EgitimKonulari::normalize($k))
            ->values();
    }
}
