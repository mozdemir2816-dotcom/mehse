<?php

namespace App\Support;

use App\Models\KimyasalUrun;
use Illuminate\Support\Collection;

/**
 * TRGS 510 (2021) 24 Depolama Sınıfı (LGK 1–13) + Kimyasal Tepkime Uyumluluk Motoru
 * ve Otomatik Depo Bölümü / Dolap Yerleşim Planlayıcısı.
 *
 * Dayanak: TRGS 510 (2021) Birlikte Depolama Tablosu, SEA / CLP / KKDİK Yönetmeliği ve
 * Kimyasal Maddelerle Çalışmalarda Sağlık ve Güvenlik Önlemleri Hakkında Yönetmelik.
 * GBF (SDS) Bölüm 7.2 / 15'teki tedarikçi LGK sınıfı varsa önceliklidir; yoksa GHS +
 * H/EUH ifadeleri + fiziksel hâlden otomatik hesaplanır.
 */
class KimyasalDepolamaMotoru
{
    /**
     * 24 resmi TRGS 510 (2021) Depolama Sınıfı (LGK).
     *
     * @var array<string, array{ad: string, kisa: string, renk: string, bolge: string}>
     */
    public const LGK_SINIFLARI = [
        '1' => ['ad' => 'Patlayıcı maddeler', 'kisa' => 'Patlayıcı', 'renk' => '#991b1b', 'bolge' => 'patlayici'],
        '2A' => ['ad' => 'Basınçlı / sıvılaştırılmış / çözünmüş gazlar', 'kisa' => 'Basınçlı Gaz', 'renk' => '#0369a1', 'bolge' => 'gaz'],
        '2B' => ['ad' => 'Aerosol spreyler ve basınçlı gaz kapları', 'kisa' => 'Aerosol / Sprey', 'renk' => '#c2410c', 'bolge' => 'yanici'],
        '3' => ['ad' => 'Alevlenir sıvılar', 'kisa' => 'Alevlenir Sıvı', 'renk' => '#dc2626', 'bolge' => 'yanici'],
        '4.1A' => ['ad' => 'Diğer potansiyel patlayıcı maddeler', 'kisa' => 'Pot. Patlayıcı', 'renk' => '#991b1b', 'bolge' => 'patlayici'],
        '4.1B' => ['ad' => 'Alevlenir katılar', 'kisa' => 'Alevlenir Katı', 'renk' => '#dc2626', 'bolge' => 'yanici'],
        '4.2' => ['ad' => 'Piroforik veya kendiliğinden ısınan maddeler', 'kisa' => 'Piroforik', 'renk' => '#b91c1c', 'bolge' => 'yanici'],
        '4.3' => ['ad' => 'Su ile alevlenir gaz çıkaran maddeler', 'kisa' => 'Suyla Tepkimeli', 'renk' => '#b91c1c', 'bolge' => 'yanici'],
        '5.1A' => ['ad' => 'Çok güçlü oksitleyici maddeler', 'kisa' => 'Güçlü Oksitleyici', 'renk' => '#d97706', 'bolge' => 'oksitleyici'],
        '5.1B' => ['ad' => 'Oksitleyici maddeler', 'kisa' => 'Oksitleyici', 'renk' => '#d97706', 'bolge' => 'oksitleyici'],
        '5.1C' => ['ad' => 'Amonyum nitrat ve içerikli karışımlar', 'kisa' => 'Amonyum Nitrat', 'renk' => '#b45309', 'bolge' => 'oksitleyici'],
        '5.2' => ['ad' => 'Organik peroksitler ve kendiliğinden tepkimeye girenler', 'kisa' => 'Org. Peroksit', 'renk' => '#991b1b', 'bolge' => 'patlayici'],
        '6.1A' => ['ad' => 'Yanıcı akut toksik maddeler (Kat. 1–3)', 'kisa' => 'Yanıcı Toksik', 'renk' => '#7e22ce', 'bolge' => 'toksik'],
        '6.1B' => ['ad' => 'Yanmaz akut toksik maddeler (Kat. 1–3)', 'kisa' => 'Yanmaz Toksik', 'renk' => '#6b21a8', 'bolge' => 'toksik'],
        '6.1C' => ['ad' => 'Yanıcı toksik / CMR kronik etkili maddeler', 'kisa' => 'Yanıcı CMR', 'renk' => '#7e22ce', 'bolge' => 'toksik'],
        '6.1D' => ['ad' => 'Yanmaz toksik / CMR kronik etkili maddeler', 'kisa' => 'Yanmaz CMR', 'renk' => '#6b21a8', 'bolge' => 'toksik'],
        '6.2' => ['ad' => 'Bulaşıcı maddeler', 'kisa' => 'Bulaşıcı', 'renk' => '#581c87', 'bolge' => 'toksik'],
        '7' => ['ad' => 'Radyoaktif maddeler', 'kisa' => 'Radyoaktif', 'renk' => '#854d0e', 'bolge' => 'toksik'],
        '8A' => ['ad' => 'Yanıcı aşındırıcı maddeler', 'kisa' => 'Yanıcı Aşındırıcı', 'renk' => '#0f766e', 'bolge' => 'asit_baz'],
        '8B' => ['ad' => 'Yanmaz aşındırıcı maddeler (Asit / Baz)', 'kisa' => 'Yanmaz Aşındırıcı', 'renk' => '#0f766e', 'bolge' => 'asit_baz'],
        '10' => ['ad' => 'Diğer sınıflara girmeyen yanıcı sıvılar', 'kisa' => 'Yanıcı Sıvı (Diğer)', 'renk' => '#475569', 'bolge' => 'genel'],
        '11' => ['ad' => 'Diğer sınıflara girmeyen yanıcı katılar', 'kisa' => 'Yanıcı Katı (Diğer)', 'renk' => '#475569', 'bolge' => 'genel'],
        '12' => ['ad' => 'Yanmaz sıvılar', 'kisa' => 'Yanmaz Sıvı', 'renk' => '#15803d', 'bolge' => 'genel'],
        '13' => ['ad' => 'Yanmaz katılar', 'kisa' => 'Yanmaz Katı', 'renk' => '#15803d', 'bolge' => 'genel'],
    ];

    /**
     * Depo bölümü / dolap şablonları.
     *
     * @var array<string, array{ad: string, renk: string, onlem: string}>
     */
    private const BOLGE_TANIMLARI = [
        'patlayici' => [
            'ad' => 'Patlayıcı / Organik Peroksit İzole Bölümü',
            'renk' => '#991b1b',
            'onlem' => 'Bağımsız yangın kompartımanı, kıvılcımsız ATEX tesisat ve sıcaklık kontrolü zorunludur.',
        ],
        'oksitleyici' => [
            'ad' => 'Oksitleyici Bölümü',
            'renk' => '#d97706',
            'onlem' => 'Yanıcı sıvılar, organik maddeler, ahşap/karton ambalajlar ve ısı kaynaklarından ayrı tutulmalıdır.',
        ],
        'gaz' => [
            'ad' => 'Basınçlı Gaz Tüpü Alanı',
            'renk' => '#0369a1',
            'onlem' => 'Üstten/alttan havalandırmalı kafeste zincirli dik sabitleme; oksijen ile yanıcı gaz tüpleri ≥ 6 m ayrı.',
        ],
        'yanici' => [
            'ad' => 'Yanıcı Madde / ATEX Dolabı (EN 14470-1)',
            'renk' => '#dc2626',
            'onlem' => '90 dk yangına dayanıklı EN 14470-1 dolap veya ATEX depo, statik topraklama ve %110 taşma tavası.',
        ],
        'asit' => [
            'ad' => 'Asit Dolabı (Bağımsız Taşma Tavası)',
            'renk' => '#0f766e',
            'onlem' => 'Korozyona dayanıklı HDPE/PP raflar, bağımsız %110 taşma havuzu; baz ve hipokloritten kesinlikle ayrı.',
        ],
        'baz' => [
            'ad' => 'Baz & Hipoklorit Dolabı',
            'renk' => '#0d9488',
            'onlem' => 'Asitlerden ayrı dolap ve taşma tavasında saklanmalı; yakınında acil göz duşu bulunmalıdır.',
        ],
        'toksik' => [
            'ad' => 'Kilitli Toksik / CMR / Zehir Dolabı',
            'renk' => '#7e22ce',
            'onlem' => 'Çift kilitli, yalnızca yetkili personel erişimli, lokal emişli dolap; asitlerden izole.',
        ],
        'genel' => [
            'ad' => 'Genel / Yanmaz Kimyasal Deposu',
            'renk' => '#15803d',
            'onlem' => 'Sızdırmaz zemin/palet tavası, etiketli raf düzeni ve güncel GBF dosyası erişilebilir olmalıdır.',
        ],
    ];

    /**
     * Bir `KimyasalUrun` kaydından tam TRGS 510 + kimyasal tepkime profilini çıkarır.
     *
     * @return array{id: ?int, ad: string, cas: string, depo: string, miktar: string, hal: string, ghs: array<int, string>, h_kodlari: array<int, string>, lgk: string, lgk_ad: string, alt_grup: string, bolge_anahtar: string}
     */
    public static function urunProfili(KimyasalUrun $u, ?array $detay = null): array
    {
        $d = $detay ?? KimyasalKatalogVerisi::detayOku($u);
        $ghs = $u->ghsKodlari();
        $hList = array_column(KimyasalKatalogVerisi::hKodlariniCoz((string) ($d['h_ifadeleri'] ?? '')), 'kod');
        if (preg_match_all('/\bEUH\d{3}\b/i', (string) ($d['h_ifadeleri'] ?? ''), $euh)) {
            $hList = array_values(array_unique(array_merge($hList, array_map('strtoupper', $euh[0]))));
        }

        return static::hamProfil([
            'id' => $u->id,
            'ad' => (string) $u->urun_adi,
            'cas' => (string) ($u->cas_no ?? ''),
            'depo' => (string) ($d['depolama_yeri'] ?: ($u->depolama ?: 'Belirtilmedi')),
            'miktar' => (string) ($u->miktar ?? ''),
            'hal' => (string) ($u->fiziksel_hal ?? ''),
            'ghs' => $ghs,
            'h_kodlari' => $hList,
            'uyumsuz' => (string) ($d['uyumsuz'] ?? ''),
            'zararlilik_sinifi' => (string) ($d['zararlilik_sinifi'] ?? ''),
            'lgk_elle' => (string) ($d['lgk_sinifi'] ?? ''),
        ]);
    }

    /**
     * Katalog kaydı veya serbest girdiden TRGS 510 + alt grup profili üretir.
     *
     * @param  array<string, mixed>  $ham
     * @return array{id: ?int, ad: string, cas: string, depo: string, miktar: string, hal: string, ghs: array<int, string>, h_kodlari: array<int, string>, lgk: string, lgk_ad: string, alt_grup: string, bolge_anahtar: string}
     */
    public static function hamProfil(array $ham): array
    {
        $ad = (string) ($ham['ad'] ?? 'Kimyasal');
        $cas = (string) ($ham['cas'] ?? '');
        $hal = mb_strtolower((string) ($ham['hal'] ?? ''), 'UTF-8');
        $ghs = array_values(array_unique(array_map('strtolower', (array) ($ham['ghs'] ?? []))));
        $hKod = array_values(array_unique(array_map('strtoupper', (array) ($ham['h_kodlari'] ?? []))));
        $metin = mb_strtolower(implode(' ', [
            $ad,
            $cas,
            (string) ($ham['uyumsuz'] ?? ''),
            (string) ($ham['zararlilik_sinifi'] ?? ''),
        ]), 'UTF-8');

        $asitMi = preg_match('/asit|tuz ruhu|kezzap|zaç|7647-01-0|7664-93-9|7697-37-2|7664-38-2|7664-39-3|64-19-7/u', $metin) === 1;
        $hipokloritMi = preg_match('/hipoklorit|çamaşır suyu|camasir suyu|7681-52-9|7778-54-3/u', $metin) === 1;
        $bazMi = ! $asitMi && preg_match('/hidroksit|kostik|amonyak|kireç|1310-73-2|1310-58-3|1336-21-6/u', $metin) === 1;
        $siyanurMi = preg_match('/siyanür|siyanur|sülfür|sulfur|143-33-9|151-50-8|7783-06-4/u', $metin) === 1;
        $oksijenGaziMi = ($hal === 'gaz' || in_array('ghs04', $ghs, true)) && preg_match('/oksijen|7782-44-7/u', $metin) === 1;
        $yaniciGazMi = ($hal === 'gaz' || in_array('ghs04', $ghs, true)) && (in_array('ghs02', $ghs, true) || array_intersect($hKod, ['H220', 'H221']) !== []);

        $altGrup = match (true) {
            $siyanurMi => 'siyanur',
            $hipokloritMi => 'hipoklorit',
            $oksijenGaziMi => 'oksijen_gazi',
            $yaniciGazMi => 'yanici_gaz',
            $asitMi => 'asit',
            $bazMi => 'baz',
            default => 'genel',
        };

        $elleLgk = trim((string) ($ham['lgk_elle'] ?? ''));
        $lgk = ($elleLgk !== '' && isset(self::LGK_SINIFLARI[$elleLgk]))
            ? $elleLgk
            : static::otomatikLgk($ghs, $hKod, $hal, $metin);

        $bolgeAnahtar = self::LGK_SINIFLARI[$lgk]['bolge'] ?? 'genel';
        if ($bolgeAnahtar === 'asit_baz') {
            $bolgeAnahtar = in_array($altGrup, ['baz', 'hipoklorit'], true) ? 'baz' : 'asit';
        } elseif ($altGrup === 'hipoklorit' && $bolgeAnahtar === 'genel') {
            $bolgeAnahtar = 'baz';
        } elseif ($altGrup === 'siyanur') {
            $bolgeAnahtar = 'toksik';
        }

        return [
            'id' => isset($ham['id']) ? (int) $ham['id'] : null,
            'ad' => $ad,
            'cas' => $cas,
            'depo' => (string) ($ham['depo'] ?? 'Belirtilmedi'),
            'miktar' => (string) ($ham['miktar'] ?? ''),
            'hal' => $hal,
            'ghs' => $ghs,
            'h_kodlari' => $hKod,
            'lgk' => $lgk,
            'lgk_ad' => self::LGK_SINIFLARI[$lgk]['ad'] ?? $lgk,
            'alt_grup' => $altGrup,
            'bolge_anahtar' => $bolgeAnahtar,
        ];
    }

    /**
     * İki kimyasal profilini TRGS 510 (2021) + özel tepkime kurallarıyla karşılaştırır.
     *
     * @param  array<string, mixed>  $a
     * @param  array<string, mixed>  $b
     * @return array{durum: 'uyumlu'|'sartli'|'yasak', simge: string, baslik: string, aciklama: string, kosul: string, kural: string}
     */
    public static function ciftDegerlendir(array $a, array $b): array
    {
        $gA = (string) ($a['alt_grup'] ?? 'genel');
        $gB = (string) ($b['alt_grup'] ?? 'genel');
        $lA = (string) ($a['lgk'] ?? '12');
        $lB = (string) ($b['lgk'] ?? '12');

        $cift = fn (string $x, string $y): bool => ($gA === $x && $gB === $y) || ($gA === $y && $gB === $x);

        // 1) Öncelikli kimyasal tepkime istisnaları (aynı LGK içinde olsalar bile!)
        if ($cift('asit', 'hipoklorit')) {
            return [
                'durum' => 'yasak',
                'simge' => '×',
                'baslik' => 'Asit + Hipoklorit → Ölümcül Klor (Cl₂) Gazı!',
                'aciklama' => 'Asitler sodyum/kalsiyum hipoklorit (çamaşır suyu, havuz kloru) ile temas ettiğinde anında zehirli klor gazı çıkarır.',
                'kosul' => 'Aynı LGK 8B sınıfında olsalar dahi kesinlikle ayrı dolap ve bağımsız taşma tavalarında depolanmalıdır.',
                'kural' => 'Kimyasal Tepkime İstisnası (EUH031 / Asit + Hipoklorit)',
            ];
        }

        if ($cift('asit', 'siyanur')) {
            return [
                'durum' => 'yasak',
                'simge' => '×',
                'baslik' => 'Asit + Siyanür/Sülfür → Ölümcül HCN / H₂S Gazı!',
                'aciklama' => 'Asitlerle temas saniyeler içinde ölümcül hidrojen siyanür (HCN) veya hidrojen sülfür (H₂S) gazı üretir.',
                'kosul' => 'Çift kilitli tamamen ayrı depolama bölmeleri zorunludur.',
                'kural' => 'Kimyasal Tepkime İstisnası (EUH032 / Asit + Siyanür)',
            ];
        }

        if ($cift('oksijen_gazi', 'yanici_gaz')) {
            return [
                'durum' => 'yasak',
                'simge' => '×',
                'baslik' => 'Oksijen Tüpü + Yanıcı Gaz Tüpü (Asetilen / LPG / H₂)',
                'aciklama' => 'Her ikisi de LGK 2A sınıfında olsa da oksijen kaçağı yanıcı gazla birleştiğinde şiddetli patlama oluşturur.',
                'kosul' => 'En az 6 metre mesafe veya en az 1,5–2 m yüksekliğinde yangına dayanıklı (EI 90) bölme duvarı ile ayrılmalıdır.',
                'kural' => 'TRGS 510 Bölüm 10 / Basınçlı Tüp Ayrımı (LGK 2A)',
            ];
        }

        if ($cift('asit', 'baz')) {
            return [
                'durum' => 'sartli',
                'simge' => '!',
                'baslik' => 'Kuvvetli Asit + Kuvvetli Baz (Ekzotermik Tepkime)',
                'aciklama' => 'Asit ve baz dökülüp karışırsa şiddetli ısı açığa çıkar, kaynama ve kimyasal sıçrama tehlikesi doğar.',
                'kosul' => 'Aynı odada tutulacaksa ayrı raflarda, bağımsız %110 kapasiteli taşma tavalarında ve acil göz duşu yakınında saklanmalıdır.',
                'kural' => 'TRGS 510 / Asit-Baz Ayrımı (LGK 8)',
            ];
        }

        // 2) Resmi TRGS 510 (2021) 24×24 Depolama Sınıfı (LGK) Kuralları
        [$durum, $kosul] = static::trgs510Kurali($lA, $lB);

        return match ($durum) {
            'yasak' => [
                'durum' => 'yasak',
                'simge' => '×',
                'baslik' => "Ayrı Bölüme Koyun (LGK {$lA} × LGK {$lB})",
                'aciklama' => static::yasakAciklama($lA, $lB),
                'kosul' => $kosul ?: 'Yangına dayanıklı (en az EI 90) ayrı depolama bölümü veya ayrı güvenlik dolabı zorunludur.',
                'kural' => "TRGS 510 (2021) — LGK {$lA} × LGK {$lB}",
            ],
            'sartli' => [
                'durum' => 'sartli',
                'simge' => '!',
                'baslik' => "Şartlı Birlikte Depolama (LGK {$lA} × LGK {$lB})",
                'aciklama' => "LGK {$lA} ve LGK {$lB} sınıfları yalnızca ek teknik ve organizasyonel tedbirlerle birlikte depolanabilir.",
                'kosul' => $kosul ?: 'Ayrı taşma tavası, yanmaz ayırıcı bölme, düşük stok limiti ve yangın algılama/söndürme gereklidir.',
                'kural' => "TRGS 510 (2021) — LGK {$lA} × LGK {$lB}",
            ],
            default => [
                'durum' => 'uyumlu',
                'simge' => '+',
                'baslik' => "Birlikte Depolanabilir (LGK {$lA} × LGK {$lB})",
                'aciklama' => 'TRGS 510 tablosuna göre aynı depolama bölümünde birlikte saklanmasına engel bulunmamaktadır.',
                'kosul' => 'Yine de tedarikçi GBF Bölüm 7.2 / Bölüm 10 reaktivite notları kontrol edilmeli ve etiketler okunur tutulmalıdır.',
                'kural' => "TRGS 510 (2021) — LGK {$lA} × LGK {$lB}",
            ],
        };
    }

    /**
     * Firmanın aktif kimyasalları için eksiksiz N×N matris, otomatik A–G depo bölgeleri ve çakışma analizi.
     *
     * @param  Collection<int, KimyasalUrun>  $urunler
     * @return array<string, mixed>
     */
    public static function analizEt(Collection $urunler): array
    {
        $profiller = $urunler->values()->map(fn (KimyasalUrun $u) => static::urunProfili($u))->all();

        // Otomatik depo bölgelerini (A, B, C...) oluştur
        $bolgeSirasi = ['patlayici', 'oksitleyici', 'gaz', 'yanici', 'asit', 'baz', 'toksik', 'genel'];
        $gruplu = [];
        foreach ($profiller as $p) {
            $gruplu[$p['bolge_anahtar']][] = $p;
        }

        $harfler = range('A', 'H');
        $bolgeler = [];
        $bolgeHarfHaritasi = [];
        $hIdx = 0;
        foreach ($bolgeSirasi as $bAnahtar) {
            if (empty($gruplu[$bAnahtar])) {
                continue;
            }
            $kod = $harfler[$hIdx++] ?? (string) $hIdx;
            $tanim = self::BOLGE_TANIMLARI[$bAnahtar];
            $bolgeHarfHaritasi[$bAnahtar] = ['kod' => $kod, 'ad' => $tanim['ad']];
            $bolgeler[] = [
                'kod' => $kod,
                'anahtar' => $bAnahtar,
                'ad' => $tanim['ad'],
                'renk' => $tanim['renk'],
                'onlem' => $tanim['onlem'],
                'lgkler' => array_values(array_unique(array_column($gruplu[$bAnahtar], 'lgk'))),
                'maddeler' => $gruplu[$bAnahtar],
            ];
        }

        foreach ($profiller as &$p) {
            $b = $bolgeHarfHaritasi[$p['bolge_anahtar']] ?? ['kod' => 'G', 'ad' => 'Genel Depo'];
            $p['bolge_kod'] = $b['kod'];
            $p['bolge_ad'] = $b['ad'];
        }
        unset($p);

        $n = count($profiller);
        $hucreler = [];
        $detaylar = [];
        $yasakCiftler = [];
        $sartliCiftler = [];
        $uyumluSayisi = 0;
        $ayniDepoSayisi = 0;

        for ($i = 0; $i < $n; $i++) {
            for ($j = 0; $j < $n; $j++) {
                if ($i === $j) {
                    $hucreler[$i][$j] = 'kendi';
                    continue;
                }

                $sonuc = static::ciftDegerlendir($profiller[$i], $profiller[$j]);
                $hucreler[$i][$j] = $sonuc['durum'];
                $detaylar[$i][$j] = $sonuc;

                if ($j > $i) {
                    $d1 = mb_strtolower(trim($profiller[$i]['depo']), 'UTF-8');
                    $d2 = mb_strtolower(trim($profiller[$j]['depo']), 'UTF-8');
                    $ayniDepo = $d1 !== '' && $d1 !== 'belirtilmedi' && $d1 === $d2;

                    if ($sonuc['durum'] === 'yasak') {
                        if ($ayniDepo) {
                            $ayniDepoSayisi++;
                        }
                        $yasakCiftler[] = [
                            'a' => $profiller[$i]['ad'],
                            'a_lgk' => $profiller[$i]['lgk'],
                            'a_depo' => $profiller[$i]['depo'],
                            'b' => $profiller[$j]['ad'],
                            'b_lgk' => $profiller[$j]['lgk'],
                            'b_depo' => $profiller[$j]['depo'],
                            'ayni_depo' => $ayniDepo,
                            ...$sonuc,
                        ];
                    } elseif ($sonuc['durum'] === 'sartli') {
                        $sartliCiftler[] = [
                            'a' => $profiller[$i]['ad'],
                            'a_lgk' => $profiller[$i]['lgk'],
                            'a_depo' => $profiller[$i]['depo'],
                            'b' => $profiller[$j]['ad'],
                            'b_lgk' => $profiller[$j]['lgk'],
                            'b_depo' => $profiller[$j]['depo'],
                            'ayni_depo' => $ayniDepo,
                            ...$sonuc,
                        ];
                    } else {
                        $uyumluSayisi++;
                    }
                }
            }
        }

        // Aynı depoda çakışan yasak çiftleri en üste çıkar
        usort($yasakCiftler, fn ($x, $y) => ($y['ayni_depo'] ? 1 : 0) <=> ($x['ayni_depo'] ? 1 : 0));

        return [
            'maddeler' => $profiller,
            'hucreler' => $hucreler,
            'detaylar' => $detaylar,
            'bolgeler' => $bolgeler,
            'yasak_ciftler' => $yasakCiftler,
            'sartli_ciftler' => $sartliCiftler,
            'ozet' => [
                'toplam' => $n,
                'bolge_sayisi' => count($bolgeler),
                'yasak_sayisi' => count($yasakCiftler),
                'sartli_sayisi' => count($sartliCiftler),
                'uyumlu_sayisi' => $uyumluSayisi,
                'ayni_depo_sayisi' => $ayniDepoSayisi,
            ],
        ];
    }

    /**
     * Seçili bir TRGS 510 LGK sınıfının diğer tüm 24 sınıfla uyumluluk özetini döndürür.
     *
     * @return array{sinif: string, ad: string, uyumlu: array<int, string>, sartli: array<int, array{lgk: string, kosul: string}>, yasak: array<int, string>}
     */
    public static function trgs510Referans(string $lgk): array
    {
        $lgk = isset(self::LGK_SINIFLARI[$lgk]) ? $lgk : '3';
        $uyumlu = [];
        $sartli = [];
        $yasak = [];

        foreach (array_keys(self::LGK_SINIFLARI) as $diger) {
            [$durum, $kosul] = static::trgs510Kurali($lgk, $diger);
            if ($durum === 'uyumlu') {
                $uyumlu[] = $diger;
            } elseif ($durum === 'sartli') {
                $sartli[] = ['lgk' => $diger, 'kosul' => $kosul];
            } else {
                $yasak[] = $diger;
            }
        }

        return [
            'sinif' => $lgk,
            'ad' => self::LGK_SINIFLARI[$lgk]['ad'],
            'uyumlu' => $uyumlu,
            'sartli' => $sartli,
            'yasak' => $yasak,
        ];
    }

    /**
     * GHS + H-ifadeleri + fiziksel hâlden otomatik TRGS 510 LGK sınıfı belirler.
     *
     * @param  array<int, string>  $ghs
     * @param  array<int, string>  $hKod
     */
    private static function otomatikLgk(array $ghs, array $hKod, string $hal, string $metin): string
    {
        $hasH = fn (array $aranan): bool => array_intersect($hKod, $aranan) !== [];
        $yanici = in_array('ghs02', $ghs, true) || $hasH(['H220', 'H221', 'H222', 'H223', 'H224', 'H225', 'H226', 'H228']);

        if (in_array('ghs01', $ghs, true) || $hasH(['H200', 'H201', 'H202', 'H203', 'H204', 'H205'])) {
            return '1';
        }
        if ($hal === 'aerosol' || $hasH(['H222', 'H223', 'H229']) || str_contains($metin, 'sprey')) {
            return '2B';
        }
        if ($hal === 'gaz' || in_array('ghs04', $ghs, true) || $hasH(['H280', 'H281'])) {
            return '2A';
        }
        if ($hasH(['H240', 'H241', 'H242']) || str_contains($metin, 'organik peroksit')) {
            return '5.2';
        }
        if ($hasH(['H260', 'H261'])) {
            return '4.3';
        }
        if ($hasH(['H250', 'H251', 'H252'])) {
            return '4.2';
        }
        if (str_contains($metin, 'amonyum nitrat') || str_contains($metin, '6484-52-2')) {
            return '5.1C';
        }
        if ($hasH(['H271']) || (in_array('ghs03', $ghs, true) && str_contains($metin, 'güçlü oksitleyici'))) {
            return '5.1A';
        }
        if (in_array('ghs03', $ghs, true) || $hasH(['H270', 'H272']) || str_contains($metin, 'oksitleyici') || str_contains($metin, 'peroksit')) {
            return '5.1B';
        }
        if ($hasH(['H224', 'H225', 'H226']) || (in_array('ghs02', $ghs, true) && $hal === 'sivi')) {
            return '3';
        }
        if ($hasH(['H228']) || (in_array('ghs02', $ghs, true) && in_array($hal, ['kati', 'toz'], true))) {
            return '4.1B';
        }
        if (in_array('ghs06', $ghs, true) || $hasH(['H300', 'H301', 'H310', 'H311', 'H330', 'H331'])) {
            return $yanici ? '6.1A' : '6.1B';
        }
        if (in_array('ghs08', $ghs, true) && $hasH(['H340', 'H350', 'H350i', 'H360', 'H360D', 'H360FD', 'H370', 'H372'])) {
            return $yanici ? '6.1C' : '6.1D';
        }
        if (in_array('ghs05', $ghs, true) || $hasH(['H290', 'H314', 'H318'])) {
            return $yanici ? '8A' : '8B';
        }
        if (str_contains($metin, 'yağ') || str_contains($metin, 'yag') || str_contains($metin, 'motorin') || str_contains($metin, 'mazot')) {
            return '10';
        }

        return match ($hal) {
            'kati', 'toz' => $yanici ? '11' : '13',
            default => $yanici ? '10' : '12',
        };
    }

    /**
     * TRGS 510 (2021) Tablo 12 resmi birlikte depolama karar kuralı.
     *
     * @return array{0: 'uyumlu'|'sartli'|'yasak', 1: string}
     */
    public static function trgs510Kurali(string $a, string $b): array
    {
        if ($a === $b) {
            if (in_array($a, ['1', '4.1A', '5.1A', '5.2', '6.2', '7'], true)) {
                return ['sartli', 'Yüksek tehlike sınıfı — yalnızca üretici GBF onayı ve özel kompartımanda aynı grup maddeler depolanabilir.'];
            }

            return ['uyumlu', 'Aynı TRGS 510 depolama sınıfı.'];
        }

        // Tam izolasyon gerektiren sınıflar (TRGS 510): 1, 4.1A, 5.1A, 5.1C, 5.2, 6.2, 7
        $izole = ['1', '4.1A', '5.1A', '5.1C', '5.2', '6.2', '7'];
        if (in_array($a, $izole, true) || in_array($b, $izole, true)) {
            $diger = in_array($a, $izole, true) ? $b : $a;
            $ozel = in_array($a, $izole, true) ? $a : $b;
            // 5.1C veya 5.2 ile yanmaz katı/sıvı (12, 13) istisnai olarak şartlı olabilir
            if (in_array($ozel, ['5.1C', '5.2'], true) && in_array($diger, ['12', '13'], true)) {
                return ['sartli', 'Yanıcı ambalaj (karton/ahşap) bulunmaması ve fiziksel ayrım şartıyla sınırlı depolama.'];
            }

            return ['yasak', "LGK {$ozel} maddeleri diğer depolama sınıflarından bağımsız yangın kompartımanında izole edilmelidir."];
        }

        $pair = fn (array $g1, array $g2): bool => (in_array($a, $g1, true) && in_array($b, $g2, true))
            || (in_array($b, $g1, true) && in_array($a, $g2, true));

        // 4.2 (piroforik) ve 4.3 (suyla tepkimeli) neredeyse her sınıfla yasak
        if ($pair(['4.2', '4.3'], ['2A', '2B', '3', '4.1B', '5.1B', '6.1A', '6.1B', '6.1C', '6.1D', '8A', '8B', '10', '11'])) {
            return ['yasak', 'Piroforik / suyla tepkimeli maddeler diğer yanıcı, oksitleyici, sulu ve aşındırıcı maddelerden tamamen ayrılmalıdır.'];
        }
        if ($pair(['4.2', '4.3'], ['12', '13'])) {
            return ['sartli', 'Sulu sıvı içermemesi ve suyla temas riski bulunmaması şartıyla ayrı rafta tutulabilir.'];
        }

        // 5.1B (Oksitleyici) ile yanıcı, gaz, aerosol, toksik, aşındırıcı
        if ($pair(['5.1B'], ['2A', '2B', '3', '4.1B', '6.1A', '8A'])) {
            return ['yasak', 'Oksitleyici maddeler (5.1B) yanıcı sıvı/katı/gaz ve aerosollerle birlikte depolanamaz — kendiliğinden tutuşma riski!'];
        }
        if ($pair(['5.1B'], ['6.1B', '6.1C', '6.1D', '8B', '10', '11'])) {
            return ['sartli', 'TRGS 510: En fazla 1 ton (otomatik söndürme ile 20 ton), ayrı taşma tavası ve yanmaz ayırıcı bölme şartıyla.'];
        }
        if ($pair(['5.1B'], ['12', '13'])) {
            return ['uyumlu', 'Yanıcı ambalaj miktarı düşük tutulmalıdır.'];
        }

        // 2A (Basınçlı Gazlar)
        if ($pair(['2A'], ['2B', '3', '4.1B', '6.1A', '8A'])) {
            return ['yasak', 'Basınçlı gaz tüpleri (2A) alevlenir sıvı, aerosol ve yanıcı aşındırıcılardan ayrı bölümde (yangında tüp patlama riski) tutulmalıdır.'];
        }
        if ($pair(['2A'], ['6.1B', '6.1C', '6.1D', '8B', '10', '11'])) {
            return ['sartli', 'Tüp sayısı sınırlı (≤50 tüp), yanmaz bölme/en az 2 m mesafe ve mekanik havalandırma şartıyla.'];
        }
        if ($pair(['2A'], ['12', '13'])) {
            return ['uyumlu', 'Tüpler devrilmeye karşı zincirle sabitlenmelidir.'];
        }

        // 2B (Aerosol) & 3 (Alevlenir sıvı) & 4.1B (Alevlenir katı)
        if ($pair(['2B'], ['3', '4.1B'])) {
            return ['sartli', 'Yangına dayanıklı dolap (EN 14470-1) veya fırlama kafesi ve uygun yangın söndürme sistemi şartıyla.'];
        }
        if ($pair(['3'], ['4.1B'])) {
            return ['sartli', 'Ayrı taşma tavası, düşük toplam stok ve kıvılcımsız ATEX depo şartıyla.'];
        }
        if ($pair(['2B', '3', '4.1B'], ['6.1A', '6.1B', '6.1C', '6.1D'])) {
            return ['sartli', 'TRGS 510: Ayrı kilitli dolap / taşma havuzu ve duman algılama-söndürme tedbirleri şartıyla.'];
        }
        if ($pair(['2B', '3', '4.1B'], ['8A', '8B'])) {
            return ['sartli', 'Aşındırıcıların alevlenir kaplarını delmesini önlemek için ayrı taşma tavası ve fiziksel ayrım şartıyla.'];
        }
        if ($pair(['2B', '3', '4.1B'], ['10', '11', '12', '13'])) {
            return ['uyumlu', 'Yanıcı sıvılar için %110 taşma tavası sağlanmalıdır.'];
        }

        // 6.1A–D (Toksik / CMR) & 8A/8B (Aşındırıcı) & 10–13 (Genel)
        if ($pair(['6.1A', '6.1B', '6.1C', '6.1D'], ['8A', '8B'])) {
            return ['sartli', 'Kilitli toksik dolap + ayrı taşma tavası; asitlerle zehirli gaz çıkaran maddeler kesinlikle ayrılmalıdır.'];
        }

        return ['uyumlu', 'TRGS 510 tablosuna göre birlikte depolanabilir.'];
    }

    private static function yasakAciklama(string $a, string $b): string
    {
        $cift = [$a, $b];
        if (in_array('5.1B', $cift, true) || in_array('5.1A', $cift, true)) {
            return 'Oksitleyici maddeler yanıcı sıvı/katı/gazlarla temas ederse şiddetli yangın veya kendiliğinden tutuşma riski oluşturur.';
        }
        if (in_array('2A', $cift, true)) {
            return 'Basınçlı gaz tüpleri yanıcı sıvı/aerosol yangınına maruz kalırsa BLEVE / tüp patlaması riski doğar.';
        }
        if (in_array('1', $cift, true) || in_array('5.2', $cift, true)) {
            return 'Patlayıcı veya organik peroksit sınıfı maddeler diğer tüm tehlikeli maddelerden bağımsız kompartımanda izole edilmelidir.';
        }

        return "TRGS 510 (2021) birlikte depolama tablosuna göre LGK {$a} ve LGK {$b} sınıflarının aynı bölümde depolanması yasaktır.";
    }
}
