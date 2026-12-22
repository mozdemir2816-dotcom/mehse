<?php

namespace App\Support;

use App\Models\EgitimKatilim;
use App\Models\YillikPlan;
use Illuminate\Support\Str;

/**
 * Temel İSG eğitimi konularının ORTAK ANA LİSTESİ (25.10.2026, kullanıcı
 * kararı): Eğitim Katılım, Yıllık Eğitim Planı ve sertifikalar aynı konuyu
 * sabit bir kodla (G1–G4 genel, S1–S5 sağlık, T1–T12 teknik) tanır. Metinler
 * `config('isg.egitim.*_konulari')`'ndan gelir; plan şablonu (VİZYON Excel'i),
 * eski planlar ve eski katılım kayıtlarındaki farklı yazımlar ES_ANLAMLILAR ile
 * aynı koda bağlanır. Eğitim kaydedildiğinde plan hücresi kendiliğinden
 * "tamamlandı" olur (planiIsle).
 */
class EgitimKonulari
{
    public const BLOKLAR = ['genel_konular' => 'genel', 'saglik_konulari' => 'saglik', 'teknik_konular' => 'teknik'];

    /** Ana metinden farklı yazımlar (normalize edilmiş halleriyle karşılaştırılır). */
    private const ES_ANLAMLILAR = [
        'S2' => ['Hastalıktan korunma prensipleri ve korunma tekniklerinin uygulanması'],
        'S5' => ['Tütün ürünlerinin zararları ve pasif etkilenim', 'Tütün ürünlerinin zararları', 'Bağımlılık yapıcı maddelerin zararları'],
        'T3' => ['Parlama, patlama, yangın ve yangından korunma'],
        'T8' => ['İş kazalarının sebepleri ve korunma prensipleri ile tekniklerinin uygulanması', 'İş kazalarının sebepleri'],
        'T9' => ['Güvenlik ve sağlık işaretleri'],
        'T12' => ['Tahliye ve kurtarma', 'Acil durumlar', 'Acil durum, tahliye ve kurtarma'],
    ];

    /** Birleşik yazılmış eski plan satırı → kapsadığı tüm kodlar. */
    private const BIRLESIK = [
        'Parlama, patlama, yangın ve yangından korunma' => ['T3', 'T4'],
    ];

    /**
     * Özel eğitim başlıklarının (config isg.egitim.ozel_basliklar) Yıllık Eğitim Planı
     * 5. bölüm ("Diğer Eğitimler") mevcut şablon satırlarıyla eşleşme anahtarları.
     * Her özel başlık planda `O:<anahtar>` stabil plan_kodu ile tutulur.
     */
    public const OZEL_ESLEME = [
        'sondurme_ekibi' => ['sondurme ekibi egitimi', 'sondurme ekibi'],
        'kurtarma_ekibi' => ['kurtarma ekibi egitimi', 'kurtarma ekibi'],
        'ilkyardim_ekibi' => ['ilkyardimci ekibi egitimi', 'ilk yardim ekibi', 'ilkyardim ekibi'],
        'koruma_ekibi' => ['koruma ekibi', 'koruma ekibi egitimi'],
        'yuksekte_calisma' => ['yuksekte calisma', 'yukseklerde calisma'],
        'yangin_sondurme' => ['yangin sondurme ve ilk mudahale', 'sondurme ekibi egitimi'],
        'ise_baslama' => ['yeni isbasi', 'ise baslama'],
    ];

    /** Özel eğitim başlığı için stabil plan kodu: `O:<anahtar>`. */
    public static function ozelPlanKodu(string $baslikAnahtari): string
    {
        return 'O:'.trim($baslikAnahtari);
    }

    /** 5. bölüm ("diger") satırı verilen özel eğitim başlığıyla eşleşiyor mu? */
    public static function ozelSatirEslesirMi(array $satir, string $baslikAnahtari): bool
    {
        if (($satir['kategori'] ?? null) !== 'diger') {
            return false;
        }

        $planKodu = self::ozelPlanKodu($baslikAnahtari);
        if (($satir['kod'] ?? null) === $planKodu) {
            return true;
        }

        $satirNorm = self::normalize((string) ($satir['konu'] ?? ''));
        if ($satirNorm === '') {
            return false;
        }

        $configAd = (string) (config('isg.egitim.ozel_basliklar.'.$baslikAnahtari.'.ad') ?? '');
        if ($configAd !== '' && self::normalize($configAd) === $satirNorm) {
            return true;
        }

        foreach (self::OZEL_ESLEME[$baslikAnahtari] ?? [] as $es) {
            $esNorm = self::normalize($es);
            if ($esNorm !== '' && ($satirNorm === $esNorm || str_starts_with($satirNorm, $esNorm))) {
                return true;
            }
        }

        return false;
    }

    /** 5. bölüm satırına eşleşen özel başlık kodu varsa `O:<anahtar>` döner. */
    public static function ozelKodBul(?string $konu): ?string
    {
        $norm = self::normalize($konu);
        if ($norm === '') {
            return null;
        }

        foreach (config('isg.egitim.ozel_basliklar', []) as $anahtar => $ozel) {
            if (self::normalize((string) ($ozel['ad'] ?? '')) === $norm) {
                return self::ozelPlanKodu((string) $anahtar);
            }
        }

        foreach (self::OZEL_ESLEME as $anahtar => $yazimlar) {
            foreach ($yazimlar as $y) {
                $yNorm = self::normalize($y);
                if ($yNorm !== '' && ($norm === $yNorm || str_starts_with($norm, $yNorm))) {
                    return self::ozelPlanKodu($anahtar);
                }
            }
        }

        return null;
    }

    /** @return array<string, array{kod: string, madde: string, kategori: string}> kod => konu (sıralı) */
    public static function tumu(): array
    {
        $liste = [];

        foreach (self::BLOKLAR as $blok => $kategori) {
            foreach (config('isg.egitim.'.$blok, []) as $m) {
                $liste[$m['kod']] = ['kod' => $m['kod'], 'madde' => $m['madde'], 'kategori' => $kategori];
            }
        }

        return $liste;
    }

    public static function normalize(?string $metin): string
    {
        return Str::of((string) $metin)->replace(['İ', 'I'], ['i', 'ı'])->lower()->ascii()
            ->replaceMatches('/[^a-z0-9 ]/', ' ')->squish()->toString();
    }

    /** Konu metninin kodu (ana metin veya eş anlamlı); bulunamazsa null. */
    public static function kodBul(?string $metin): ?string
    {
        return self::kodlarBul($metin)[0] ?? null;
    }

    /** @return array<int, string> Birleşik satırlarda birden fazla kod döner. */
    public static function kodlarBul(?string $metin): array
    {
        $n = self::normalize($metin);

        if ($n === '') {
            return [];
        }

        foreach (self::BIRLESIK as $birlesik => $kodlar) {
            if (self::normalize($birlesik) === $n) {
                return $kodlar;
            }
        }

        foreach (self::tumu() as $kod => $konu) {
            if (self::normalize($konu['madde']) === $n) {
                return [$kod];
            }
        }

        foreach (self::ES_ANLAMLILAR as $kod => $yazimlar) {
            foreach ($yazimlar as $y) {
                if (self::normalize($y) === $n) {
                    return [$kod];
                }
            }
        }

        return [];
    }

    /** Bir konu maddesinin kodu: kayıtlı `kod` alanı, yoksa metinden. */
    public static function maddeKodu(array $madde, string $metinAlani = 'madde'): ?string
    {
        return $madde['kod'] ?? self::kodBul($madde[$metinAlani] ?? null);
    }

    /**
     * Yıllık eğitim planı satırlarını ana listeye çevirir: temel (genel/sağlık/
     * teknik) satırlar kodlanır, metni ve kategorisi ana listeden gelir; birleşik
     * satır bölünür; aynı koda düşen satırlar ay durumlarıyla birleştirilir;
     * planda hiç olmayan temel konu kendi kategorisinin sonuna eklenir (ay durumu
     * kategorideki ilk satırdan, "tamamlandı"lar "planlandı" sayılarak). İşe özgü,
     * diğer ve eşleşmeyen satırlara dokunulmaz.
     *
     * @param  array<int, array<string, mixed>>  $satirlar
     * @return array<int, array<string, mixed>>
     */
    public static function planSatirlariniCevir(array $satirlar): array
    {
        $ana = self::tumu();
        $kodlu = [];   // kod => satır
        $digerleri = [];
        $sira = [];    // çıktı sırası: ['kod', x] | ['satir', i]

        foreach (array_values($satirlar) as $i => $s) {
            $temel = in_array($s['kategori'] ?? null, self::BLOKLAR, true) || isset($s['kod']);
            $kodlar = $temel ? (isset($s['kod']) ? [$s['kod']] : self::kodlarBul($s['konu'] ?? null)) : [];
            $kodlar = array_values(array_filter($kodlar, fn ($k) => isset($ana[$k])));

            if (! $kodlar) {
                if (($s['kategori'] ?? null) === 'diger' && blank($s['kod'] ?? null)) {
                    if ($ozelKod = self::ozelKodBul($s['konu'] ?? null)) {
                        $s['kod'] = $ozelKod;
                    }
                } elseif (($s['kategori'] ?? null) === 'ise_ozgu' && blank($s['konu_anahtari'] ?? null) && filled($s['konu'] ?? null)) {
                    $s['konu_anahtari'] = IseOzguEgitimKutuphanesi::konuAnahtari((string) $s['konu'], $s['kutuphane_anahtari'] ?? null);
                }
                $digerleri[$i] = $s;
                $sira[] = ['satir', $i];

                continue;
            }

            foreach ($kodlar as $kod) {
                $yeni = [...$s, 'kod' => $kod, 'konu' => $ana[$kod]['madde'], 'kategori' => $ana[$kod]['kategori']];

                if (isset($kodlu[$kod])) {
                    $kodlu[$kod]['aylar'] = self::aylariBirlestir($kodlu[$kod]['aylar'] ?? [], $yeni['aylar'] ?? []);
                } else {
                    $kodlu[$kod] = $yeni;
                    $sira[] = ['kod', $kod];
                }
            }
        }

        // Eksik temel konular, kendi kategorisindeki son koddan sonra.
        foreach ($ana as $kod => $konu) {
            if (isset($kodlu[$kod])) {
                continue;
            }

            $ornek = collect($kodlu)->firstWhere('kategori', $konu['kategori']);
            $kodlu[$kod] = [
                'kod' => $kod,
                'konu' => $konu['madde'],
                'kategori' => $konu['kategori'],
                'hedef' => $konu['madde'].' hakkında çalışanları bilgilendirmek',
                'egitici' => $ornek['egitici'] ?? 'İŞ GÜVENLİĞİ UZMANI',
                'hafta' => $ornek['hafta'] ?? null,
                'aylar' => array_map(fn ($d) => $d === 'tamamlandi' ? 'planlandi' : $d, $ornek['aylar'] ?? array_fill(0, 12, 'bos')),
            ];

            $konum = self::sonKonum($sira, $kodlu, $konu['kategori']);
            array_splice($sira, $konum, 0, [['kod', $kod]]);
        }

        // Temel konular ana listedeki sırayla, kategori blokları yerinde kalır.
        $sonuc = [];
        $kategoriSirasi = array_flip(array_keys($ana));
        $bekleyen = collect($sira)->where(0, 'kod')->pluck(1)->sortBy(fn ($k) => $kategoriSirasi[$k])->values()->all();
        $j = 0;

        foreach ($sira as [$tur, $x]) {
            $sonuc[] = $tur === 'kod' ? $kodlu[$bekleyen[$j++]] : $digerleri[$x];
        }

        return $sonuc;
    }

    /** Kategorinin son kodlu satırından sonraki sıra konumu (yoksa ilk temel olmayan bloktan önce). */
    private static function sonKonum(array $sira, array $kodlu, string $kategori): int
    {
        $konum = null;

        foreach ($sira as $i => [$tur, $x]) {
            if ($tur === 'kod' && ($kodlu[$x]['kategori'] ?? null) === $kategori) {
                $konum = $i + 1;
            }
        }

        if ($konum !== null) {
            return $konum;
        }

        foreach ($sira as $i => [$tur]) {
            if ($tur === 'satir') {
                return $i;
            }
        }

        return count($sira);
    }

    /** Ay durumları birleşimi: tamamlandı > planlandı > boş. */
    private static function aylariBirlestir(array $a, array $b): array
    {
        $agirlik = ['bos' => 0, 'planlandi' => 1, 'tamamlandi' => 2];
        $sonuc = [];

        for ($ay = 0; $ay < 12; $ay++) {
            $x = $a[$ay] ?? 'bos';
            $y = $b[$ay] ?? 'bos';
            $sonuc[$ay] = ($agirlik[$y] ?? 0) > ($agirlik[$x] ?? 0) ? $y : $x;
        }

        return $sonuc;
    }

    /**
     * Plan, temel konularda henüz kodlanmamış satır içeriyor mu? (Çevrilmiş
     * planda kullanıcının sildiği konu tekrar eklenmesin diye eksik kod sayılmaz.)
     */
    public static function cevrilmeliMi(array $satirlar): bool
    {
        return collect($satirlar)->contains(fn ($s) => in_array($s['kategori'] ?? null, self::BLOKLAR, true) && ! isset($s['kod']));
    }

    /**
     * Eğitim Katılım kaydındaki işlenen konuları, firmanın o yılki planında eğitim ayına
     * "tamamlandı" (G) işler:
     *  - 'genel' kayıtlar: 1–3. bölüm koddan, 4. bölüm stabil `konu_anahtari` / metinden eşlenir
     *    (RG 02.04.2026: yalnız uzaktan oturumda 4. bölüm asla G yapılmaz). Plan yoksa açılmaz.
     *  - Özel eğitimler (`baslik_anahtari !== 'genel'`): 5. bölümde (`diger`, `yuz_yuze`) `O:<anahtar>`
     *    satırı varsa ilgili ayı G yapar, yoksa yeni satır ekleyip G işaretler (plan yoksa açar).
     *  - Tarih boş bırakılan matbu formlar (`belge_tarihi === null`) asla G tetiklemez.
     */
    public static function planiIsle(EgitimKatilim $kayit): int
    {
        return self::planiIsleDetayli($kayit)['isaretlenen_hucre'];
    }

    /**
     * @return array{eklenen_konu: int, isaretlenen_hucre: int}
     */
    public static function planiIsleDetayli(EgitimKatilim $kayit, bool $elleKoru = true): array
    {
        if (! $kayit->belge_tarihi || ! $kayit->firma) {
            return ['eklenen_konu' => 0, 'isaretlenen_hucre' => 0];
        }

        $yil = (int) $kayit->belge_tarihi->year;
        $ozelMi = filled($kayit->baslik_anahtari) && $kayit->baslik_anahtari !== 'genel';

        if ($ozelMi) {
            $plan = YillikPlan::firmaYilIcin($kayit->firma, $yil);
            [$satirlar, $eklenen, $sayi] = self::ozelKaydiIsaretle($plan->egitimler ?? [], $kayit, $elleKoru);

            if ($eklenen > 0 || $sayi > 0) {
                $plan->update(['egitimler' => $satirlar]);
            }

            return ['eklenen_konu' => $eklenen, 'isaretlenen_hucre' => $sayi];
        }

        if ($kayit->baslik_anahtari !== 'genel') {
            return ['eklenen_konu' => 0, 'isaretlenen_hucre' => 0];
        }

        $plan = YillikPlan::query()->where('firma_id', $kayit->firma_id)->where('yil', $yil)->first();

        if (! $plan) {
            return ['eklenen_konu' => 0, 'isaretlenen_hucre' => 0];
        }

        $plan = YillikPlan::firmaYilIcin($kayit->firma, $yil);
        [$satirlar, $sayi] = self::isaretle($plan->egitimler ?? [], $kayit, $elleKoru);

        if ($sayi > 0) {
            $plan->update(['egitimler' => $satirlar]);
        }

        return ['eklenen_konu' => 0, 'isaretlenen_hucre' => $sayi];
    }

    /**
     * Firmanın plan yılındaki TÜM (temel + özel) Eğitim Katılım kayıtlarını ve tamamlanan
     * LMS atamalarını plana işler. Tekrar çalıştırmak güvenlidir.
     */
    public static function kayitlariPlanaIsle(YillikPlan $plan, bool $elleKoru = true): int
    {
        $satirlar = $plan->egitimler ?? [];
        $toplam = 0;
        $eklenenKonu = 0;

        $kayitlar = EgitimKatilim::query()
            ->where('firma_id', $plan->firma_id)
            ->whereNotNull('belge_tarihi')
            ->whereYear('belge_tarihi', $plan->yil)
            ->orderBy('belge_tarihi')
            ->get();

        foreach ($kayitlar as $kayit) {
            if ($kayit->baslik_anahtari === 'genel') {
                [$satirlar, $sayi] = self::isaretle($satirlar, $kayit, $elleKoru);
                $toplam += $sayi;
            } elseif (filled($kayit->baslik_anahtari)) {
                [$satirlar, $eklenen, $sayi] = self::ozelKaydiIsaretle($satirlar, $kayit, $elleKoru);
                $eklenenKonu += $eklenen;
                $toplam += $sayi;
            }
        }

        // Tamamlanmış uzaktan eğitim (LMS) atamaları, ilgili ayın online temel konularını G (tamamlandı) işler.
        $lmsAylar = \App\Models\EgitimAtamasi::query()
            ->where('durum', 'tamamlandi')
            ->whereNotNull('tamamlandi_at')
            ->whereYear('tamamlandi_at', $plan->yil)
            ->whereHas('calisan', fn ($q) => $q->where('firma_id', $plan->firma_id))
            ->pluck('tamamlandi_at')
            ->map(fn ($t) => (int) \Illuminate\Support\Carbon::parse($t)->month - 1)
            ->unique()
            ->values();

        if ($lmsAylar->isNotEmpty()) {
            $azTehlikeli = $plan->firma?->tehlike_sinifi === 'az_tehlikeli';
            foreach ($lmsAylar as $ay) {
                foreach ($satirlar as $i => $s) {
                    $kat = $s['kategori'] ?? null;
                    $yontem = $s['yontem'] ?? null;
                    $onlineUygun = in_array($kat, ['genel', 'saglik', 'teknik'], true)
                        || ($kat === 'ise_ozgu' && $azTehlikeli);

                    if (! $onlineUygun) {
                        continue;
                    }
                    // Satır açıkça 'yuz_yuze' işaretliyse yalnız LMS ile tamamlandı sayılmaz.
                    if ($yontem === 'yuz_yuze') {
                        continue;
                    }
                    if ($elleKoru && ! empty($s['elle_aylar'][$ay])) {
                        continue;
                    }

                    if (($s['aylar'][$ay] ?? 'bos') !== 'tamamlandi') {
                        $satirlar[$i]['aylar'][$ay] = 'tamamlandi';
                        $toplam++;
                    }
                }
            }
        }

        if ($toplam > 0 || $eklenenKonu > 0) {
            $plan->update(['egitimler' => $satirlar]);
        }

        return $toplam;
    }

    /**
     * Özel eğitim başlığını (`baslik_anahtari !== 'genel'`) YEP 5. bölümde (`diger`) eşleştirir;
     * yoksa `O:<anahtar>` kodu ve `yuz_yuze` yöntemiyle yeni satır ekleyip ilgili ayı G işaretler.
     *
     * @param  array<int, array<string, mixed>>  $satirlar
     * @return array{0: array<int, array<string, mixed>>, 1: int, 2: int} [satirlar, eklenen_konu, isaretlenen_hucre]
     */
    private static function ozelKaydiIsaretle(array $satirlar, EgitimKatilim $kayit, bool $elleKoru = true): array
    {
        $baslik = trim((string) $kayit->baslik_anahtari);
        if ($baslik === '' || $baslik === 'genel' || ! $kayit->belge_tarihi) {
            return [$satirlar, 0, 0];
        }

        $planKodu = self::ozelPlanKodu($baslik);
        $ay = (int) $kayit->belge_tarihi->month - 1;
        $eslesenIdx = null;

        foreach ($satirlar as $i => $s) {
            if (self::ozelSatirEslesirMi($s, $baslik)) {
                $eslesenIdx = $i;
                break;
            }
        }

        if ($eslesenIdx !== null) {
            $degisti = false;
            if (blank($satirlar[$eslesenIdx]['kod'] ?? null)) {
                $satirlar[$eslesenIdx]['kod'] = $planKodu;
                $degisti = true;
            }
            if ($elleKoru && ! empty($satirlar[$eslesenIdx]['elle_aylar'][$ay])) {
                return [$satirlar, 0, 0];
            }
            if (($satirlar[$eslesenIdx]['aylar'][$ay] ?? 'bos') !== 'tamamlandi') {
                $satirlar[$eslesenIdx]['aylar'][$ay] = 'tamamlandi';

                return [$satirlar, 0, 1];
            }

            return [$satirlar, 0, $degisti ? 0 : 0];
        }

        // 5. bölümde eşleşen satır yok → RG 02.04.2026 uyumlu yüz yüze yeni satır ekle ve G işaretle.
        $ad = $kayit->basliklarEtiketi();
        $toplamDk = EgitimIcerikOlusturucu::toplamDakika($kayit->konu_secimleri ?? []);
        $sureSaat = $toplamDk > 0 ? round($toplamDk / 60, 2) : null;
        $aylar = array_fill(0, 12, 'bos');
        $aylar[$ay] = 'tamamlandi';

        $satirlar[] = [
            'kod' => $planKodu,
            'konu' => $ad,
            'kategori' => 'diger',
            'yontem' => 'yuz_yuze',
            'egitim_yeri' => YillikEgitimPlanlayici::varsayilanEgitimYeri('yuz_yuze', 'diger'),
            'egitici' => $kayit->isg_uzmani_adi ?: IseOzguEgitimKutuphanesi::VARSAYILAN_EGITICI,
            'hedef' => $ad.' kapsamında çalışanların bilgi ve uygulama yeterliliğini sağlamak',
            'hedef_kitle' => filled($kayit->is_kolu) ? $kayit->is_kolu : 'İlgili Çalışanlar',
            'hafta' => 2,
            'sure_saat' => $sureSaat,
            'online_saat' => 0.0,
            'yuz_yuze_saat' => $sureSaat ?? 0.0,
            'aylar' => $aylar,
            'aciklama' => 'Eğitim Katılım kaydından ('.($kayit->belge_no ?: 'kayıt').') otomatik eklendi.',
        ];

        return [$satirlar, 1, 1];
    }

    /**
     * @param  array<int, array<string, mixed>>  $satirlar
     * @return array{0: array<int, array<string, mixed>>, 1: int}
     */
    private static function isaretle(array $satirlar, EgitimKatilim $kayit, bool $elleKoru = true): array
    {
        $icerik = $kayit->konu_secimleri ?? [];
        $kodlar = [];
        $ozguNorm = [];
        $ozguAnahtar = [];

        foreach (array_keys(self::BLOKLAR) as $blok) {
            foreach ($icerik[$blok] ?? [] as $m) {
                if (($m['dahil'] ?? true) && ($kod = self::maddeKodu($m))) {
                    $kodlar[$kod] = true;
                }
            }
        }

        // RG 02.04.2026 Md.12/3: yalnız uzaktan (online) oturumda Tehlikeli/Çok Tehlikeli 4. bölüm ASLA G yapılmaz.
        $uzaktanDortYasak = $kayit->egitim_sekli === 'uzaktan'
            && YillikEgitimPlanlayici::zorunluYuzYuzeMi(['kategori' => 'ise_ozgu'], $kayit->firma);

        if (! $uzaktanDortYasak) {
            $userId = $kayit->firma?->user_id;
            foreach ($icerik['isyerine_ozgu']['maddeler'] ?? [] as $m) {
                if ($m['dahil'] ?? true) {
                    $metin = trim((string) ($m['madde'] ?? ''));
                    if ($metin !== '') {
                        $ozguNorm[self::normalize($metin)] = true;
                        $ozguAnahtar[IseOzguEgitimKutuphanesi::anahtarBul($metin, $userId)] = true;
                    }
                }
            }
        }

        $ay = (int) $kayit->belge_tarihi->month - 1;
        $sayi = 0;

        foreach ($satirlar as $i => $s) {
            if ($elleKoru && ! empty($s['elle_aylar'][$ay])) {
                continue;
            }

            $kat = $s['kategori'] ?? null;

            if ($kat === 'ise_ozgu') {
                if ($uzaktanDortYasak) {
                    continue;
                }
                $satirAnahtar = $s['konu_anahtari'] ?? $s['kutuphane_anahtari'] ?? null;
                $eslesti = ($satirAnahtar && isset($ozguAnahtar[$satirAnahtar]))
                    || isset($ozguNorm[self::normalize((string) ($s['konu'] ?? ''))]);
            } elseif (isset($s['kod'])) {
                $eslesti = isset($kodlar[$s['kod']]);
            } else {
                $eslesti = false;
            }

            if ($eslesti && ($s['aylar'][$ay] ?? 'bos') !== 'tamamlandi') {
                $satirlar[$i]['aylar'][$ay] = 'tamamlandi';
                $sayi++;
            }
        }

        return [$satirlar, $sayi];
    }
}
