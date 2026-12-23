<?php

namespace App\Support;

/**
 * `config('isg.egitim')` içeriğinden bir eğitim başlığı için gösterilecek
 * konu bloklarını üretir. "genel" başlığı (İş Sağlığı ve Güvenliği) 4 sabit
 * blok içerir; diğer tüm başlıklar tek bloklu "özel" eğitimlerdir.
 *
 * Her madde `{madde, dakika, dahil}` şeklinde döner — isgpratik'in gerçek
 * ekranındaki gibi kullanıcı her maddeyi işaretleyip dakikasını
 * değiştirebilir (bkz. EgitimKatilim/SertifikaOlustur "Eğitim Konuları"
 * düzenlenebilir kontrol listesi). "Özel" başlıkların config'teki serbest
 * metin maddeleri burada varsayılan bir dakika ile nesneye çevrilir —
 * config içeriği sade tutulur, düzenlenebilirlik burada eklenir.
 */
class EgitimIcerikOlusturucu
{
    private const OZEL_VARSAYILAN_DAKIKA = 15;

    /** NACE grubu → config'te hazır olan sektör (diğer gruplar 'nace_<grup>'). */
    public const NACE_SEKTOR = [
        'insaat' => 'insaat', 'madencilik' => 'maden', 'tekstil' => 'tekstil',
        'enerji' => 'enerji_elektrik', 'mineral' => 'cimento_beton', 'tasima' => 'nakliye_tasima',
    ];

    /** @return array<string, mixed> */
    public static function olustur(string $baslikAnahtari, ?string $sektorAnahtari, string $tehlikeSinifi, string $egitimTuru = 'ilk'): array
    {
        if ($baslikAnahtari !== 'genel') {
            $ozel = config('isg.egitim.ozel_basliklar.'.$baslikAnahtari);

            return [
                'tip' => 'ozel',
                'ad' => $ozel['ad'] ?? $baslikAnahtari,
                'maddeler' => static::maddeleriHazirla($ozel['maddeler'] ?? []),
            ];
        }

        $sure = $egitimTuru === 'tekrar'
            ? config('isg.egitim.sureler.tekrar')
            : (config('isg.egitim.sureler.ilk.'.$tehlikeSinifi) ?? config('isg.egitim.sureler.ilk.az_tehlikeli'));

        $hedefDk = $sure['blok_fiili_dk'];
        // Tekrar eğitimi, tehlikeli / çok tehlikelide 1+1+2+4 ders saati (8 saat); az tehlikelide 2+2+2+2.
        [$genelDk, $saglikDk, $teknikDk, $ozguDk] = $egitimTuru === 'tekrar' && in_array($tehlikeSinifi, ['tehlikeli', 'cok_tehlikeli'], true)
            ? [45, 45, 90, 180]
            : [$hedefDk, $hedefDk, $hedefDk, $hedefDk];
        $sektor = $sektorAnahtari ? (static::tumSektorler()[$sektorAnahtari] ?? null) : null;

        return [
            'tip' => 'genel',
            'saat' => $sure['saat'],
            'egitim_turu' => $egitimTuru,
            'genel_konular' => static::maddeleriOlcekle(config('isg.egitim.genel_konular', []), $genelDk),
            'saglik_konulari' => static::maddeleriOlcekle(config('isg.egitim.saglik_konulari', []), $saglikDk),
            'teknik_konular' => static::maddeleriOlcekle(config('isg.egitim.teknik_konular', []), $teknikDk),
            'isyerine_ozgu' => $sektor ? [
                'sektor' => $sektor['ad'],
                'maddeler' => static::maddeleriHazirla($sektor['maddeler'], $ozguDk / max(count($sektor['maddeler']), 1)),
                'elle' => $sektorAnahtari === 'ozel',
            ] : null,
        ];
    }

    /**
     * @param  array<int, string|array{madde: string, dakika: int}>  $maddeler
     * @return array<int, array{madde: string, dakika: int, dahil: bool}>
     */
    private static function maddeleriHazirla(array $maddeler, float $varsayilanDakika = self::OZEL_VARSAYILAN_DAKIKA): array
    {
        return collect($maddeler)
            ->map(fn ($m) => is_array($m)
                ? [...(isset($m['kod']) ? ['kod' => $m['kod']] : []), 'madde' => $m['madde'], 'dakika' => $m['dakika'], 'dahil' => true]
                : ['madde' => $m, 'dakika' => (int) round($varsayilanDakika), 'dahil' => true])
            ->values()
            ->all();
    }

    /**
     * config'teki sabit madde/dakika ağırlıklarını KORUYARAK (ör. İlkyardım
     * diğerlerinden daha az ağırlıklı), hedef toplam dakikaya orantılı ölçekler
     * — Genel/Sağlık/Teknik Konular bloklarının tehlike sınıfına/eğitim türüne
     * göre değişen toplam süreye (bkz. config isg.egitim.sureler) uyması için.
     *
     * @param  array<int, string|array{madde: string, dakika: int}>  $maddeler
     * @return array<int, array{madde: string, dakika: int, dahil: bool}>
     */
    private static function maddeleriOlcekle(array $maddeler, float $hedefToplamDk): array
    {
        $agirlikToplami = collect($maddeler)->sum(fn ($m) => is_array($m) ? $m['dakika'] : self::OZEL_VARSAYILAN_DAKIKA);

        if ($agirlikToplami <= 0) {
            return static::maddeleriHazirla($maddeler);
        }

        $olcek = $hedefToplamDk / $agirlikToplami;

        return collect($maddeler)
            ->map(function ($m) use ($olcek) {
                $agirlik = is_array($m) ? $m['dakika'] : self::OZEL_VARSAYILAN_DAKIKA;
                $ad = is_array($m) ? $m['madde'] : $m;

                return [...(is_array($m) && isset($m['kod']) ? ['kod' => $m['kod']] : []), 'madde' => $ad, 'dakika' => max(1, (int) round($agirlik * $olcek)), 'dahil' => true];
            })
            ->values()
            ->all();
    }

    /**
     * Bir bölümdeki dahil (`dahil = true`) maddelerin dakikalarını hedef toplam fiili
     * dakikaya tam bölerek (yuvarlama kayıpsız) dağıtır. Konu eklendikçe, çıkarıldıkça
     * veya dahil işareti değiştikçe toplam bölüm süresi sabit/doğru kalır.
     *
     * @param  array<int, array<string, mixed>>  $maddeler
     * @return array<int, array<string, mixed>>
     */
    public static function bolumDakikalariniDagit(array $maddeler, int $hedefFiiliDk): array
    {
        if ($hedefFiiliDk <= 0) {
            return $maddeler;
        }

        $aktifIndeksler = [];
        foreach ($maddeler as $i => $m) {
            if ($m['dahil'] ?? true) {
                $aktifIndeksler[] = $i;
            }
        }

        $adet = count($aktifIndeksler);
        if ($adet === 0) {
            return $maddeler;
        }

        $taban = intdiv($hedefFiiliDk, $adet);
        $kalan = $hedefFiiliDk - ($taban * $adet);

        foreach ($aktifIndeksler as $sira => $idx) {
            $maddeler[$idx]['dakika'] = max(1, $taban + ($sira < $kalan ? 1 : 0));
        }

        return $maddeler;
    }

    /** Eğitim, bu duvar-saati dakikasını aşarsa 2 güne planlanır (11 saat). */
    public const IKI_GUN_ESIGI_DK = 11 * 60;

    /**
     * Bir kategori/bölümün toplam fiili ders (dk) ve dinlenme (dk) süresi —
     * yalnız dahil edilen maddeler (1 ders saati: 45 dk ders + 15 dk dinlenme).
     *
     * @param  array<int, array{dakika: int, dahil: bool}>  $maddeler
     * @return array{fiili: int, dinlenme: int}
     */
    /**
     * Kullanıcının "+ Konu Ekle" ile açıp metnini boş bıraktığı satırlar belgeye
     * boş madde olarak düşmesin: özel başlık ve işyerine özgü maddelerden atılır.
     *
     * @param  array<string, mixed>  $icerik
     * @return array<string, mixed>
     */
    public static function bosKonulariAyikla(array $icerik): array
    {
        $ayikla = fn (array $maddeler) => array_values(array_filter($maddeler, fn ($m) => trim((string) ($m['madde'] ?? '')) !== ''));

        if (isset($icerik['maddeler']) && is_array($icerik['maddeler'])) {
            $icerik['maddeler'] = $ayikla($icerik['maddeler']);
        }

        if (isset($icerik['isyerine_ozgu']['maddeler']) && is_array($icerik['isyerine_ozgu']['maddeler'])) {
            $icerik['isyerine_ozgu']['maddeler'] = $ayikla($icerik['isyerine_ozgu']['maddeler']);
        }

        return $icerik;
    }

    public static function bolumSuresi(array $maddeler): array
    {
        // Formda dakika kutusu boşaltılınca '' gelir; int + '' TypeError verir (canlıda 01.10.2026).
        $fiili = (int) collect($maddeler)->where('dahil', true)->sum(fn ($m) => (int) ($m['dakika'] ?? 0));

        return ['fiili' => $fiili, 'dinlenme' => (int) round($fiili / 3)];
    }

    /**
     * Tüm bloklardaki dahil maddelerin toplam duvar-saati süresi (fiili + dinlenme).
     *
     * @param  array<string, mixed>  $icerik  olustur() çıktısı
     */
    public static function toplamDakika(array $icerik): int
    {
        $bloklar = ($icerik['tip'] ?? null) === 'genel'
            ? [
                $icerik['genel_konular'] ?? [],
                $icerik['saglik_konulari'] ?? [],
                $icerik['teknik_konular'] ?? [],
                $icerik['isyerine_ozgu']['maddeler'] ?? [],
            ]
            : [$icerik['maddeler'] ?? []];

        return collect($bloklar)->sum(function (array $maddeler) {
            $s = static::bolumSuresi($maddeler);

            return $s['fiili'] + $s['dinlenme'];
        });
    }

    /** Toplam süre 11 saati aşıyorsa eğitim 2 güne planlanır, aşmıyorsa 1 gün. */
    public static function planlananGun(array $icerik): int
    {
        return static::toplamDakika($icerik) > self::IKI_GUN_ESIGI_DK ? 2 : 1;
    }

    /** @return array<string, string> anahtar => etiket (dropdown için) */
    public static function basliklar(): array
    {
        return ['genel' => 'İş Sağlığı ve Güvenliği']
            + collect(config('isg.egitim.ozel_basliklar', []))->map(fn ($v) => $v['ad'])->all();
    }

    /**
     * İşyerine özgü bölüm sektör listesi: config'teki 6 hazır sektör + diğer
     * NACE grupları (config/risk_nace.php — teknik risk başlıkları madde olur)
     * + "Diğer" (konular elle yazılır).
     *
     * @return array<string, array{ad: string, maddeler: array<int, string>}>
     */
    public static function tumSektorler(): array
    {
        $liste = config('isg.egitim.isyerine_ozgu_sektorler', []);

        foreach (config('risk_nace.gruplar', []) as $anahtar => $g) {
            if (! isset(self::NACE_SEKTOR[$anahtar])) {
                $liste['nace_'.$anahtar] = ['ad' => $g['ad'], 'maddeler' => $g['basliklar']];
            }
        }

        $liste['ozel'] = ['ad' => 'Firmaya özgü', 'maddeler' => []];

        return $liste;
    }

    /** @return array<string, string> anahtar => etiket */
    public static function sektorler(): array
    {
        return collect(static::tumSektorler())
            ->map(fn ($v, $k) => $k === 'ozel' ? 'Diğer — konuları elle yazacağım' : $v['ad'])
            ->sortBy(fn ($ad, $k) => $k === 'ozel' ? 'zzz' : $ad)
            ->all();
    }

    /** Firma NACE kodunun grubuna karşılık gelen sektör anahtarı. */
    public static function naceSektoru(?string $nace): ?string
    {
        $bolum = substr(preg_replace('/\D/', '', (string) $nace), 0, 2);

        foreach (config('risk_nace.gruplar', []) as $anahtar => $g) {
            if (strlen($bolum) === 2 && in_array($bolum, $g['bolumler'], true)) {
                return self::NACE_SEKTOR[$anahtar] ?? 'nace_'.$anahtar;
            }
        }

        return null;
    }
}
