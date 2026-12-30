<?php

namespace App\Support;

/**
 * KKD Seçim & Standart Belirleme Motoru:
 * - 8 vücut bölgesi / 25 tehlike + dinamik alt parametreler (gürültü dB(A), toz/gaz/kesilme/voltaj/zemin/sıcaklık)
 * - 12 hazır iş profili (İnşaat, İskele/Çatı, Kaynak, Taşlama, Boya/Solvent, Depo/Forklift, Elektrik Panosu, Tank/Kapalı Alan, Beton Kırma, Mutfak/Temizlik, Döküm/Fırın, Yol Çalışması)
 * - Güncel EN/ISO standartları (EN ISO 16321-1, EN ISO 20345:2022, EN 388, EN ISO 374, EN 149, EN 14387, EN 60903, EN 361 vb.) + CE Kategori I/II/III (4 haneli onaylı kuruluş no)
 * - Birlikte Kullanım / Uyumluluk Uyarıları Motoru
 * - Etkileşimli KKD Etiket Okuyucu (Label Decoder: EN 388, FFP, A2B2E2K2P3, S3S SR FO, SNR, EN 166, CE xxxx)
 * - MEHSE KKD Seçim Matrisi (10 sütun) doğrudan satır dönüştürücü
 */
class KkdSecimMotoru
{
    /** @var array<string, array{ad: string, tehlikeler: array<string, array{ad: string, alt?: array<string, mixed>}>}> */
    public const TEHLIKE_GRUPLARI = [
        'bas' => [
            'ad' => 'Baş',
            'tehlikeler' => [
                'bas_dusme' => [
                    'ad' => 'Üstten malzeme düşebilir',
                    'alt' => ['anahtar' => 'bas_yan_darbe', 'etiket' => 'Yandan darbe veya yüksekte çalışma var mı?', 'secenekler' => ['hayir' => 'Hayır, yalnız üstten', 'evet' => 'Evet (yüksekte / çene kayışlı)']],
                ],
                'bas_carpma' => ['ad' => 'Kafa alçak yere / boruya çarpabilir'],
            ],
        ],
        'goz_yuz' => [
            'ad' => 'Göz ve Yüz',
            'tehlikeler' => [
                'goz_capak' => [
                    'ad' => 'Çapak ve parçacık sıçrar',
                    'alt' => ['anahtar' => 'goz_hiz', 'etiket' => 'Parçacık hızı', 'secenekler' => ['yavas' => 'Yavaş, seyrek', 'hizli' => 'Hızlı (matkap, freze)', 'cok_hizli' => 'Çok hızlı (taşlama, kırma)']],
                ],
                'goz_kimyasal' => ['ad' => 'Kimyasal veya sıvı sıçrayabilir'],
                'goz_kaynak' => ['ad' => 'Kaynak arkı / UV ışığı var'],
            ],
        ],
        'kulak' => [
            'ad' => 'Kulak',
            'tehlikeler' => [
                'kulak_gurultu' => [
                    'ad' => 'Ortam gürültülü (≥80–85 dB(A))',
                    'alt' => ['anahtar' => 'gurultu_db', 'tip' => 'sayi', 'etiket' => 'Ölçülen günlük gürültü dB(A) (sınır 87 dB)'],
                ],
            ],
        ],
        'solunum' => [
            'ad' => 'Solunum',
            'tehlikeler' => [
                'sol_toz' => [
                    'ad' => 'Toz veya metal dumanı var',
                    'alt' => ['anahtar' => 'toz_turu', 'etiket' => 'Toz / duman türü', 'secenekler' => [
                        'kaba' => 'Kaba / düşük toksik toz',
                        'metal_cimento' => 'Çimento, metal, ahşap tozu, kaynak dumanı',
                        'silis_kanserojen' => 'Silis, kurşun, kanserojen toz',
                        'asbest' => 'Asbest / çok yüksek tehlikeli lif',
                    ]],
                ],
                'sol_gaz' => [
                    'ad' => 'Gaz veya solvent buharı var',
                    'alt' => ['anahtar' => 'gaz_turu', 'etiket' => 'Gaz / buhar türü', 'secenekler' => [
                        'solvent' => 'Solvent, boya, tiner, benzin (A)',
                        'klor_h2s' => 'Klor, H₂S, inorganik gaz (B)',
                        'asit_so2' => 'Asit buharı, SO₂ (E)',
                        'amonyak' => 'Amonyak ve türevleri (K)',
                        'karma' => 'Birden fazlası / karma gaz (ABEK)',
                    ]],
                ],
                'sol_kapali' => ['ad' => 'Kapalı alan veya oksijen azlığı (<%19,5)'],
            ],
        ],
        'el_kol' => [
            'ad' => 'El ve Kol',
            'tehlikeler' => [
                'el_kesilme' => [
                    'ad' => 'Kesilme, sıyrılma, batma',
                    'alt' => ['anahtar' => 'kesilme_seviye', 'etiket' => 'Keskinlik seviyesi', 'secenekler' => ['hafif' => 'Hafif (koli, genel montaj)', 'orta' => 'Orta (metal çapak, demir)', 'agir' => 'Ağır (sac, cam, bıçak)']],
                ],
                'el_kimyasal' => [
                    'ad' => 'Ele kimyasal temas edebilir',
                    'alt' => ['anahtar' => 'kimyasal_temas', 'etiket' => 'Temas şekli', 'secenekler' => ['sicrama' => 'Kısa sıçrama', 'aralikli' => 'Aralıklı temas', 'daldirma' => 'Uzun süre / daldırma']],
                ],
                'el_isi' => [
                    'ad' => 'Sıcak yüzeye / ergimiş metale temas',
                    'alt' => ['anahtar' => 'isi_derece', 'etiket' => 'Yüzey sıcaklığı', 'secenekler' => ['100' => '100 °C’ye kadar', '250' => '250 °C’ye kadar', '350' => '350 °C’ye kadar', '500' => '500 °C’ye kadar']],
                ],
                'el_kaynak' => [
                    'ad' => 'Kaynak yapılıyor',
                    'alt' => ['anahtar' => 'kaynak_turu', 'etiket' => 'Kaynak yöntemi', 'secenekler' => ['ark_mig' => 'Elektrot / MIG-MAG (Tip A)', 'tig' => 'TIG / Argon (Tip B — yüksek hassasiyet)']],
                ],
                'el_elektrik' => [
                    'ad' => 'Gerilim altında elektrik çalışması',
                    'alt' => ['anahtar' => 'voltaj', 'etiket' => 'Çalışma gerilimi (AC)', 'secenekler' => ['500' => '500 V (Sınıf 00)', '1000' => '1.000 V (Sınıf 0)', '7500' => '7.500 V (Sınıf 1)', '17000' => '17.000 V (Sınıf 2)', '26500' => '26.500 V (Sınıf 3)', '36000' => '36.000 V (Sınıf 4)']],
                ],
                'el_biyolojik' => ['ad' => 'Kan, atık, biyolojik / mikrop teması'],
            ],
        ],
        'ayak' => [
            'ad' => 'Ayak',
            'tehlikeler' => [
                'ayak_dusme' => [
                    'ad' => 'Ayağa malzeme düşebilir / batabilir',
                    'alt' => ['anahtar' => 'zemin_turu', 'etiket' => 'Zemin koşulu', 'secenekler' => [
                        'kuru' => 'Kuru, iç mekân (S1)',
                        'civi_sivri' => 'Çivi, sac, sivri parça (S1PS)',
                        'islak_camur' => 'Islak, çamurlu ve sivri parça (S3S)',
                        'surekli_su' => 'Sürekli su / çamur içi (S5S Çizme)',
                    ]],
                ],
                'ayak_kaygan' => ['ad' => 'Zemin yağlı / kaygan (SR)'],
            ],
        ],
        'yuksekte' => [
            'ad' => 'Yüksekte Çalışma',
            'tehlikeler' => [
                'yuksekte_dusme' => [
                    'ad' => 'Yüksekten düşme riski var',
                    'alt' => ['anahtar' => 'baglanti_tipi', 'etiket' => 'Bağlantı sistemi', 'secenekler' => [
                        'lanyard' => 'Şok emicili çift lanyard (EN 355)',
                        'makara' => 'Geri sarımlı düşüş durdurucu (EN 360)',
                        'dikey_hat' => 'Dikey yaşam hattı & tutucu (EN 353-2)',
                    ]],
                ],
            ],
        ],
        'vucut' => [
            'ad' => 'Vücut',
            'tehlikeler' => [
                'vucut_trafik' => [
                    'ad' => 'Araç ve iş makinesi trafiği',
                    'alt' => ['anahtar' => 'arac_hiz', 'etiket' => 'Araç hızı / ışık', 'secenekler' => ['yaya' => 'Yaya hızında (Sınıf 1)', '60_alti' => '60 km/saate kadar (Sınıf 2)', '60_ustu' => '60 km/saat üstü veya gece (Sınıf 3)']],
                ],
                'vucut_alev' => ['ad' => 'Isı, alev ve kıvılcım sıçraması'],
                'vucut_kimyasal' => [
                    'ad' => 'Vücuda kimyasal sıçrama / sprey',
                    'alt' => ['anahtar' => 'vucut_kim_tip', 'etiket' => 'Maruziyet tipi', 'secenekler' => ['serpinti' => 'Hafif serpinti (Tip 6)', 'toz' => 'Katı partikül / toz (Tip 5)', 'sprey' => 'Yoğun sprey (Tip 4)', 'basincli' => 'Basınçlı sıvı jeti (Tip 3)']],
                ],
                'vucut_atex' => ['ad' => 'Patlayıcı ortam (ATEX / Antistatik)'],
                'vucut_soguk' => [
                    'ad' => 'Soğuk ortam / soğuk hava deposu',
                    'alt' => ['anahtar' => 'soguk_derece', 'etiket' => 'Ortam sıcaklığı', 'secenekler' => ['eksi_5_ustu' => '-5 °C’ye kadar (EN 14058)', 'eksi_5_alti' => '-5 °C’den soğuk (EN 342)']],
                ],
                'vucut_yagmur' => ['ad' => 'Yağmur ve rüzgârlı dış saha'],
                'vucut_diz' => ['ad' => 'Diz üstünde uzun süreli çalışma'],
            ],
        ],
    ];

    /** @var array<string, array{ad: string, kisa: string, tehlikeler: array<int, string>, parametreler: array<string, mixed>}> */
    public const HAZIR_ISLER = [
        'insaat_genel' => [
            'ad' => 'İnşaat, Genel Saha',
            'kisa' => 'Baret · Eldiven · S3S Bot · Yelek',
            'tehlikeler' => ['bas_dusme', 'el_kesilme', 'ayak_dusme', 'vucut_trafik'],
            'parametreler' => ['bas_yan_darbe' => 'hayir', 'kesilme_seviye' => 'orta', 'zemin_turu' => 'islak_camur', 'arac_hiz' => '60_alti'],
        ],
        'iskele_cati' => [
            'ad' => 'İskele ve Çatı',
            'kisa' => 'Çene kayışlı baret · Emniyet kemeri · S3S',
            'tehlikeler' => ['bas_dusme', 'yuksekte_dusme', 'el_kesilme', 'ayak_dusme'],
            'parametreler' => ['bas_yan_darbe' => 'evet', 'baglanti_tipi' => 'lanyard', 'kesilme_seviye' => 'orta', 'zemin_turu' => 'islak_camur'],
        ],
        'kaynak' => [
            'ad' => 'Kaynak İşleri',
            'kisa' => 'Kaynak maskesi · Gözlük · FFP2 · Tip A eldiven · Giysi',
            'tehlikeler' => ['goz_capak', 'goz_kaynak', 'sol_toz', 'el_kaynak', 'ayak_dusme'],
            'parametreler' => ['goz_hiz' => 'hizli', 'toz_turu' => 'metal_cimento', 'kaynak_turu' => 'ark_mig', 'zemin_turu' => 'kuru'],
        ],
        'taslama_kesme' => [
            'ad' => 'Taşlama ve Kesme',
            'kisa' => 'Gözlük + Yüz siperi · Kulaklık · FFP2 · EN 388',
            'tehlikeler' => ['goz_capak', 'kulak_gurultu', 'sol_toz', 'el_kesilme', 'ayak_dusme'],
            'parametreler' => ['goz_hiz' => 'cok_hizli', 'gurultu_db' => 94, 'toz_turu' => 'metal_cimento', 'kesilme_seviye' => 'agir', 'zemin_turu' => 'civi_sivri'],
        ],
        'boya_solvent' => [
            'ad' => 'Boya ve Solvent',
            'kisa' => 'Kapalı gözlük · A2P2 maske · EN 374 · Tulum · ATEX',
            'tehlikeler' => ['goz_kimyasal', 'sol_gaz', 'el_kimyasal', 'vucut_kimyasal', 'vucut_atex', 'ayak_kaygan'],
            'parametreler' => ['gaz_turu' => 'solvent', 'kimyasal_temas' => 'aralikli', 'vucut_kim_tip' => 'sprey'],
        ],
        'depo_forklift' => [
            'ad' => 'Depo ve Forklift',
            'kisa' => 'Reflektif yelek · S1PS · Mekanik eldiven · Baret',
            'tehlikeler' => ['bas_dusme', 'el_kesilme', 'ayak_dusme', 'vucut_trafik'],
            'parametreler' => ['bas_yan_darbe' => 'hayir', 'kesilme_seviye' => 'hafif', 'zemin_turu' => 'kuru', 'arac_hiz' => 'yaya'],
        ],
        'elektrik_pano' => [
            'ad' => 'Elektrik Panosu',
            'kisa' => 'EN 50365 Baret · EN 60903 Sınıf 0 · Ark giysisi · Yüz siperi',
            'tehlikeler' => ['el_elektrik', 'goz_capak'],
            'parametreler' => ['voltaj' => '1000', 'goz_hiz' => 'hizli'],
        ],
        'tank_kapali_alan' => [
            'ad' => 'Tank ve Kapalı Alan',
            'kisa' => 'Temiz hava beslemeli EN 137 · Kurtarma kemeri · Baret · ATEX',
            'tehlikeler' => ['bas_dusme', 'sol_kapali', 'yuksekte_dusme', 'el_kimyasal', 'vucut_atex'],
            'parametreler' => ['bas_yan_darbe' => 'evet', 'baglanti_tipi' => 'makara', 'kimyasal_temas' => 'aralikli'],
        ],
        'beton_kirma' => [
            'ad' => 'Beton Kırma ve Delme',
            'kisa' => 'Baret · Gözlük+Siper · Kulaklık 98 dB · FFP3 Silika · S3S',
            'tehlikeler' => ['bas_dusme', 'goz_capak', 'kulak_gurultu', 'sol_toz', 'el_kesilme', 'ayak_dusme'],
            'parametreler' => ['bas_yan_darbe' => 'hayir', 'goz_hiz' => 'cok_hizli', 'gurultu_db' => 98, 'toz_turu' => 'silis_kanserojen', 'kesilme_seviye' => 'orta', 'zemin_turu' => 'islak_camur'],
        ],
        'mutfak_temizlik' => [
            'ad' => 'Mutfak ve Temizlik',
            'kisa' => 'Kapalı gözlük · EN 374 Kimyasal eldiven · Kaymaz SR · Isı eldiveni',
            'tehlikeler' => ['goz_kimyasal', 'el_kimyasal', 'el_isi', 'ayak_kaygan'],
            'parametreler' => ['kimyasal_temas' => 'aralikli', 'isi_derece' => '100'],
        ],
        'dokum_firin' => [
            'ad' => 'Döküm ve Fırın',
            'kisa' => 'Isı eldiveni EN 407 · EN ISO 11612 giysi · Yüz siperi · S3S',
            'tehlikeler' => ['goz_capak', 'el_isi', 'vucut_alev', 'ayak_dusme', 'kulak_gurultu'],
            'parametreler' => ['goz_hiz' => 'cok_hizli', 'isi_derece' => '350', 'zemin_turu' => 'civi_sivri', 'gurultu_db' => 90],
        ],
        'yol_calismasi' => [
            'ad' => 'Yol Çalışması',
            'kisa' => 'Sınıf 3 reflektif · Baret · Kulaklık · Yağmurluk · S3S',
            'tehlikeler' => ['bas_dusme', 'vucut_trafik', 'kulak_gurultu', 'ayak_dusme', 'vucut_yagmur'],
            'parametreler' => ['bas_yan_darbe' => 'hayir', 'arac_hiz' => '60_ustu', 'gurultu_db' => 92, 'zemin_turu' => 'islak_camur'],
        ],
    ];

    /** @var array<int, array{etiket: string, kod: string}> */
    public const ETIKET_ORNEKLERI = [
        ['etiket' => 'Eldiven: EN 388 4X43D', 'kod' => 'EN 388 4X43D'],
        ['etiket' => 'Maske: FFP2 NR D CE 2797', 'kod' => 'FFP2 NR D CE 2797'],
        ['etiket' => 'Ayakkabı: S3S SR FO', 'kod' => 'EN ISO 20345 S3S SR FO'],
        ['etiket' => 'Kulaklık: EN 352-1 SNR 31', 'kod' => 'EN 352-1 SNR 31'],
        ['etiket' => 'Gaz filtresi: A2B2E2K2P3', 'kod' => 'A2B2E2K2P3 CE 0194'],
    ];

    /** @var array<int, string> */
    public const ZORUNLU_ISARETLER = [
        'CE işareti — Kategori III (ölümcül/geri dönüşsüz risk) ürünlerde CE yanında mutlaka 4 haneli onaylı kuruluş numarası (örn. CE 2797) bulunmalıdır.',
        'Uyumlaştırılmış EN / EN ISO standart numarası ve performans seviyesi (örn. EN 388 4X43D, S3S SR, FFP3 NR D).',
        'Üretici / ithalatçı unvanı, model kodu ve beden/boyut bilgisi.',
        'Üretim veya son kullanma tarihi (özellikle baret, toz maskesi, gaz filtresi ve emniyet kemerinde zorunludur).',
        'Türkçe kullanım kılavuzu ve üreticinin AB Uygunluk Beyanı (2016/425/AB KKD Yönetmeliği).',
    ];

    /** Varsayılan alt parametreler. @return array<string, mixed> */
    public static function varsayilanParametreler(): array
    {
        return [
            'bas_yan_darbe' => 'hayir',
            'goz_hiz' => 'hizli',
            'gurultu_db' => 88,
            'toz_turu' => 'metal_cimento',
            'gaz_turu' => 'solvent',
            'kesilme_seviye' => 'orta',
            'kimyasal_temas' => 'aralikli',
            'isi_derece' => '250',
            'kaynak_turu' => 'ark_mig',
            'voltaj' => '1000',
            'zemin_turu' => 'islak_camur',
            'baglanti_tipi' => 'lanyard',
            'arac_hiz' => '60_alti',
            'vucut_kim_tip' => 'sprey',
            'soguk_derece' => 'eksi_5_ustu',
        ];
    }

    /**
     * Seçilen tehlike listesi ve alt parametrelere göre tam KKD + EN/ISO standardı + CE Kategori +
     * Birlikte Kullanım uyarıları ve MEHSE Matris satırı üretir.
     *
     * @param  array<int, string>  $seciliTehlikeler
     * @param  array<string, mixed>  $parametreler
     * @return array{
     *     donanimlar: array<int, array<string, mixed>>,
     *     uyumluluk_uyarilari: array<int, array{baslik: string, aciklama: string, seviye: string}>,
     *     svg_kkdler: array<int, string>,
     *     matris_satiri: array<string, mixed>
     * }
     */
    public static function hesapla(array $seciliTehlikeler, array $parametreler = []): array
    {
        $t = array_values(array_unique($seciliTehlikeler));
        $p = array_merge(static::varsayilanParametreler(), $parametreler);
        $var = fn (string $k): bool => in_array($k, $t, true);

        $donanimlar = [];
        $ekle = function (array $item) use (&$donanimlar): void {
            $donanimlar[$item['kod']] = $item;
        };

        // 1) BAŞ
        if ($var('el_elektrik')) {
            $ekle([
                'kod' => 'baret_elektrik',
                'ad' => 'Elektrik Yalıtkan Baret',
                'standart' => 'EN 397 + EN 50365',
                'seviye' => 'Sınıf 0 (1000V AC) · Çene kayışlı',
                'kategori' => 'Kategori III',
                'ce_notu' => 'CE + 4 haneli onaylı kuruluş no zorunlu',
                'neden' => 'Gerilim altında çalışma sırasında baş yalıtımı ve ark koruması.',
                'uyari' => 'Havalandırma deliksiz olmalı; 3–5 yıl raf/kullanım ömrü takip edilmelidir.',
                'matris_sutun' => 'baret',
                'matris_not' => 'EN 50365 Sınıf 0',
                'svg_anahtar' => 'baret',
            ]);
        } elseif ($var('bas_dusme')) {
            $yan = ($p['bas_yan_darbe'] ?? 'hayir') === 'evet';
            $ekle([
                'kod' => 'baret',
                'ad' => $yan ? 'Yüksekte Çalışma / Çene Kayışlı Baret' : 'Endüstriyel Emniyet Bareti',
                'standart' => $yan ? 'EN 12492 veya EN 397 (çene kayışlı)' : 'EN 397',
                'seviye' => $yan ? '4 noktalı çene kayışı + LD (yanal darbe)' : 'EN 397 (-20°C / 440V AC)',
                'kategori' => 'Kategori II',
                'ce_notu' => 'CE işareti + üretim tarihi damgası',
                'neden' => 'Üstten düşen nesnelere ve darbelere karşı baş koruması.',
                'uyari' => 'Darbe alan veya üretim tarihinden itibaren ömrü dolan baret derhâl değiştirilir.',
                'matris_sutun' => 'baret',
                'matris_not' => $yan ? 'EN 12492 çene kayışlı' : 'EN 397',
                'svg_anahtar' => 'baret',
            ]);
        } elseif ($var('bas_carpma')) {
            $ekle([
                'kod' => 'darbe_kepi',
                'ad' => 'Darbeye Karşı Koruyucu Kep',
                'standart' => 'EN 812',
                'seviye' => 'Sabit cisimlere çarpma koruması',
                'kategori' => 'Kategori II',
                'ce_notu' => 'CE işareti',
                'neden' => 'Alçak tavan, boru ve çıkıntılara baş çarpmasını önler.',
                'uyari' => 'EN 812 kep, üstten düşen ağır cisimlere karşı baret (EN 397) yerine geçmez!',
                'matris_sutun' => 'baret',
                'matris_not' => 'EN 812 kep',
                'svg_anahtar' => 'baret',
            ]);
        }

        // 2) GÖZ VE YÜZ
        if ($var('goz_kimyasal')) {
            $ekle([
                'kod' => 'gozluk_kapali',
                'ad' => 'Tam Kapalı Kimyasal Gözlüğü (Goggle)',
                'standart' => 'EN ISO 16321-1 (eski EN 166)',
                'seviye' => 'Kod 3 (Sıvı damlacık) + N (Buğulanmaz)',
                'kategori' => 'Kategori II',
                'ce_notu' => 'CE işareti',
                'neden' => 'Asit, baz ve solvent sıçramalarında göz çevresini tamamen kapatır.',
                'uyari' => 'Yanları açık standart gözlük sıvı sıçramasına karşı korumaz.',
                'matris_sutun' => 'gozluk',
                'matris_not' => 'EN 166 Kod 3 N',
                'svg_anahtar' => 'gozluk',
            ]);
            $ekle([
                'kod' => 'yuz_siperi',
                'ad' => 'Polikarbonat Yüz Siperi',
                'standart' => 'EN ISO 16321-1 (eski EN 166)',
                'seviye' => 'Kod 3 (Sıçrama) · Mekanik B / D',
                'kategori' => 'Kategori II',
                'ce_notu' => 'CE işareti',
                'neden' => 'Kimyasal sıçrama ve yoğun parçacık fırlamasına karşı tüm yüzü korur.',
                'uyari' => 'Yüz siperi tek başına değil, mutlaka koruyucu gözlük üzerine takılır.',
                'matris_sutun' => 'gozluk',
                'matris_not' => 'Gözlük + Siper',
                'svg_anahtar' => 'yuz_siperi',
            ]);
        } elseif ($var('goz_capak')) {
            $hiz = (string) ($p['goz_hiz'] ?? 'hizli');
            $seviye = match ($hiz) {
                'cok_hizli' => 'Yüksek hızlı darbe (E / eski B — 120 m/s) + Yüz Siperi',
                'hizli' => 'Orta darbe (D / eski F — 45–80 m/s) · Optik 1',
                default => 'Temel darbe (C / eski F) · Optik 1',
            };
            $ekle([
                'kod' => 'gozluk_darbe',
                'ad' => 'Darbe Korumalı Güvenlik Gözlüğü',
                'standart' => 'EN ISO 16321-1 (eski EN 166)',
                'seviye' => $seviye,
                'kategori' => 'Kategori II',
                'ce_notu' => 'CE işareti',
                'neden' => 'Fırlayan talaş, çapak ve parçacıklara karşı kornea koruması.',
                'uyari' => 'Çizilmiş camlar görüşü bozar; K (çizilmez) ve N (buğulanmaz) kaplama tercih edilir.',
                'matris_sutun' => 'gozluk',
                'matris_not' => $hiz === 'cok_hizli' ? 'EN 166 1B + Siper' : 'EN 166 1F',
                'svg_anahtar' => 'gozluk',
            ]);
            if ($hiz === 'cok_hizli') {
                $ekle([
                    'kod' => 'yuz_siperi_darbe',
                    'ad' => 'Darbe Korumalı Yüz Siperi',
                    'standart' => 'EN ISO 16321-1 (eski EN 166)',
                    'seviye' => 'Mekanik B / E (120 m/s)',
                    'kategori' => 'Kategori II',
                    'ce_notu' => 'CE işareti',
                    'neden' => 'Taşlama diski kırılması ve yüksek hızlı taş/metal sıçramasına karşı yüz koruması.',
                    'uyari' => 'Gözlükle birlikte kullanılır.',
                    'matris_sutun' => 'gozluk',
                    'matris_not' => 'EN 166 1B + Siper',
                    'svg_anahtar' => 'yuz_siperi',
                ]);
            }
        }

        if ($var('goz_kaynak')) {
            $ekle([
                'kod' => 'kaynak_maskesi',
                'ad' => 'Otomatik Kararan Kaynak Maskesi',
                'standart' => 'EN ISO 16321-2 (eski EN 175 + EN 379)',
                'seviye' => 'DIN 9–13 (Optik 1/1/1/2)',
                'kategori' => 'Kategori II',
                'ce_notu' => 'CE işareti',
                'neden' => 'Kaynak arkından yayılan UV/IR ışınımı ve kızgın cüruf koruması.',
                'uyari' => 'Taşlama sırasında kaynak maskesinin altı veya taşlama modu + gözlük kullanılmalıdır.',
                'matris_sutun' => 'gozluk',
                'matris_not' => 'EN 379 DIN 9-13',
                'svg_anahtar' => 'kaynak_maskesi',
            ]);
        }

        // 3) KULAK (Dinamik dB(A) → SNR Hesabı)
        if ($var('kulak_gurultu')) {
            $db = max(80, min(125, (int) ($p['gurultu_db'] ?? 88)));
            $minSnr = max(10, $db - 78);
            $maxSnr = min(37, $db - 70);
            $ekle([
                'kod' => 'kulaklik',
                'ad' => $db >= 95 ? 'Yüksek Sönümlü Manşonlu Kulaklık' : 'Kulak Koruyucu (Manşonlu / Tıkaç)',
                'standart' => 'EN 352-1 / EN 352-2 / EN 352-3',
                'seviye' => "SNR {$minSnr}–{$maxSnr} dB ({$db} dB(A) ortam için)",
                'kategori' => 'Kategori III',
                'ce_notu' => 'CE + 4 haneli onaylı kuruluş no zorunlu',
                'neden' => "85 dB(A) maruziyet eylem değerinde KKD kullanımı zorunludur (sınır 87 dB(A)).",
                'uyari' => 'Aşırı yüksek SNR seçimi uyarı/forklift seslerini duymayı engelleyebilir; hedef kulak içi 70–78 dB(A).',
                'matris_sutun' => 'kulaklik',
                'matris_not' => "SNR {$minSnr}-{$maxSnr}",
                'svg_anahtar' => 'kulaklik',
            ]);
        }

        // 4) SOLUNUM (Kapalı alan filtreyi ezer!)
        if ($var('sol_kapali')) {
            $ekle([
                'kod' => 'temiz_hava',
                'ad' => 'Temiz Hava Beslemeli Solunum Cihazı (SCBA / Hatlı)',
                'standart' => 'EN 137 (Tüplü) veya EN 14594 (Hatlı)',
                'seviye' => 'Oksijenden bağımsız pozitif basınçlı solunum',
                'kategori' => 'Kategori III',
                'ce_notu' => 'CE + 4 haneli onaylı kuruluş no zorunlu',
                'neden' => 'Kapalı alanda ve <%19,5 oksijende filtreli maskeler KESİNLİKLE KORUMAZ.',
                'uyari' => 'Giriş öncesi 4-gaz ölçümü (O₂, LEL, CO, H₂S), gözcü ve kurtarma tripodu zorunludur.',
                'matris_sutun' => 'maske',
                'matris_not' => 'EN 137 SCBA',
                'svg_anahtar' => 'gaz_maskesi',
            ]);
        } else {
            if ($var('sol_toz')) {
                $tur = (string) ($p['toz_turu'] ?? 'metal_cimento');
                [$sinif, $acik] = match ($tur) {
                    'asbest' => ['FFP3 R D (veya TM3P motorlu)', 'Asbest liflerine karşı en yüksek filtrasyon (%99+)'],
                    'silis_kanserojen' => ['FFP3 NR D / P3 filtre', 'Silis, kurşun ve kanserojen ince tozlar (30× MAK)'],
                    'kaba' => ['FFP1 NR D', 'Düşük toksik kaba tozlar (4× MAK)'],
                    default => ['FFP2 NR D', 'Çimento, metal, ahşap tozu ve kaynak dumanı (10× MAK)'],
                };
                $ekle([
                    'kod' => 'toz_maskesi',
                    'ad' => 'Partikül / Toz Maskesi',
                    'standart' => 'EN 149 (veya EN 140 + EN 143 P3)',
                    'seviye' => $sinif,
                    'kategori' => 'Kategori III',
                    'ce_notu' => 'CE + 4 haneli onaylı kuruluş no zorunlu',
                    'neden' => $acik,
                    'uyari' => 'NR tek vardiya içindir; sakal sızdırmazlığı bozar, yüze tam oturmalıdır.',
                    'matris_sutun' => 'maske',
                    'matris_not' => explode(' ', $sinif)[0],
                    'svg_anahtar' => 'toz_maskesi',
                ]);
            }
            if ($var('sol_gaz')) {
                $gTur = (string) ($p['gaz_turu'] ?? 'solvent');
                [$filtre, $renk] = match ($gTur) {
                    'klor_h2s' => ['B2 (Gri — İnorganik gaz, Cl₂, H₂S)', 'B2'],
                    'asit_so2' => ['E2 (Sarı — Asit gazları, SO₂)', 'E2'],
                    'amonyak' => ['K2 (Yeşil — Amonyak)', 'K2'],
                    'karma' => ['ABEK2P3 (Kombine çoklu gaz + partikül)', 'ABEK2P3'],
                    default => ['A2P2 / A2 (Kahverengi — Organik buhar, boya/solvent)', 'A2P2'],
                };
                $ekle([
                    'kod' => 'gaz_maskesi',
                    'ad' => 'Yarım / Tam Yüz Gaz ve Buhar Maskesi',
                    'standart' => 'EN 140 / EN 136 + EN 14387',
                    'seviye' => $filtre,
                    'kategori' => 'Kategori III',
                    'ce_notu' => 'CE + 4 haneli onaylı kuruluş no zorunlu',
                    'neden' => 'Zararlı kimyasal gaz ve organik buharların solunmasını engeller.',
                    'uyari' => 'Koku hissedildiğinde veya son kullanma tarihi dolduğunda kartuş hemen değiştirilir.',
                    'matris_sutun' => 'maske',
                    'matris_not' => $renk,
                    'svg_anahtar' => 'gaz_maskesi',
                ]);
            }
        }

        // 5) EL VE KOL
        if ($var('el_elektrik')) {
            $v = (string) ($p['voltaj'] ?? '1000');
            $sinif = match ($v) {
                '500' => 'Sınıf 00 (500 V AC)',
                '7500' => 'Sınıf 1 (7.500 V AC)',
                '17000' => 'Sınıf 2 (17.000 V AC)',
                '26500' => 'Sınıf 3 (26.500 V AC)',
                '36000' => 'Sınıf 4 (36.000 V AC)',
                default => 'Sınıf 0 (1.000 V AC)',
            };
            $ekle([
                'kod' => 'eldiven_elektrik',
                'ad' => 'Elektriksel İzolasyon Eldiveni',
                'standart' => 'EN 60903',
                'seviye' => $sinif.' + Dış deri koruyucu',
                'kategori' => 'Kategori III',
                'ce_notu' => 'CE + 4 haneli onaylı kuruluş no zorunlu',
                'neden' => 'Canlı elektrik iletkenine temas riskinde yalıtım sağlar.',
                'uyari' => 'Her kullanım öncesi hava şişirme testi ve 6 ayda bir dielektrik test zorunludur.',
                'matris_sutun' => 'eldiven',
                'matris_not' => 'EN 60903 '.$sinif,
                'svg_anahtar' => 'eldiven',
            ]);
            $ekle([
                'kod' => 'ark_giysi',
                'ad' => 'Ark Parlamasına Karşı Koruyucu Giysi',
                'standart' => 'EN 61482-2 + EN ISO 11612',
                'seviye' => 'APC 1 (4 kA) veya APC 2 (7 kA)',
                'kategori' => 'Kategori III',
                'ce_notu' => 'CE + 4 haneli onaylı kuruluş no zorunlu',
                'neden' => 'Pano kısa devre elektrik ark flaşı termal enerjisinden korur.',
                'uyari' => 'Sentetik/naylon iç giyim kullanılmamalı, metal takılar çıkarılmalıdır.',
                'matris_sutun' => 'diger',
                'matris_not' => 'EN 61482 APC1/2',
                'svg_anahtar' => 'is_tulumu',
            ]);
        }
        if ($var('el_kesilme')) {
            $kSev = (string) ($p['kesilme_seviye'] ?? 'orta');
            $kod = match ($kSev) {
                'agir' => 'EN 388 Kesilme D / E / F (örn. 4X44F)',
                'hafif' => 'EN 388 Kesilme A / B (örn. 3121A)',
                default => 'EN 388 Kesilme C / D (örn. 4X43C)',
            };
            $ekle([
                'kod' => 'eldiven_mekanik',
                'ad' => 'Mekanik / Kesilme Dirençli Eldiven',
                'standart' => 'EN 388:2016+A1:2018',
                'seviye' => $kod,
                'kategori' => 'Kategori II',
                'ce_notu' => 'CE işareti',
                'neden' => 'Keskin kenar, sac, tel ve aşındırıcı yüzeylere karşı el koruması.',
                'uyari' => 'DİKKAT: Dönen torna, matkap, freze gibi kapma riskli tezgâhlarda eldiven YASAKTIR!',
                'matris_sutun' => 'eldiven',
                'matris_not' => $kSev === 'agir' ? 'EN 388 D/F' : ($kSev === 'hafif' ? 'EN 388 A/B' : 'EN 388 C/D'),
                'svg_anahtar' => 'eldiven',
            ]);
        }
        if ($var('el_kimyasal')) {
            $kTem = (string) ($p['kimyasal_temas'] ?? 'aralikli');
            $tip = match ($kTem) {
                'daldirma' => 'Tip A (≥6 kimyasalda ≥30 dk sızma direnci)',
                'sicrama' => 'Tip C (Kısa sıçrama — nitril/neopren)',
                default => 'Tip B (≥3 kimyasalda ≥30 dk — GBF Bölüm 8 kontrolü)',
            };
            $ekle([
                'kod' => 'eldiven_kimyasal',
                'ad' => 'Kimyasal Koruyucu Eldiven',
                'standart' => 'EN ISO 374-1',
                'seviye' => $tip,
                'kategori' => 'Kategori III',
                'ce_notu' => 'CE + 4 haneli onaylı kuruluş no zorunlu',
                'neden' => 'Asit, baz, solvent ve kimyasalların ciltten emilimini ve yanığını önler.',
                'uyari' => 'Eldiven malzemesi (nitril/butil/viton) mutlaka kullanılan kimyasalın GBF Bölüm 8’ine göre seçilir.',
                'matris_sutun' => 'eldiven',
                'matris_not' => 'EN 374 '.explode(' (', $tip)[0],
                'svg_anahtar' => 'eldiven',
            ]);
        }
        if ($var('el_isi')) {
            $der = (string) ($p['isi_derece'] ?? '250');
            $sev = match ($der) {
                '100' => 'Temas ısısı Seviye 1 (100 °C)',
                '350' => 'Temas ısısı Seviye 3 (350 °C)',
                '500' => 'Temas ısısı Seviye 4 (500 °C)',
                default => 'Temas ısısı Seviye 2 (250 °C)',
            };
            $ekle([
                'kod' => 'eldiven_isi',
                'ad' => 'Isı ve Aleve Dayanıklı Eldiven',
                'standart' => 'EN 407',
                'seviye' => $sev,
                'kategori' => 'Kategori II / III',
                'ce_notu' => '>100 °C temas ısısında Kategori III (CE + 4 hane)',
                'neden' => 'Sıcak metal, fırın ve termal yanıklara karşı el koruması.',
                'uyari' => 'Islanan ısı eldiveni buhar yanığı yapar; kuru muhafaza edilmelidir.',
                'matris_sutun' => 'eldiven',
                'matris_not' => 'EN 407 '.$der.'°C',
                'svg_anahtar' => 'eldiven',
            ]);
        }
        if ($var('el_kaynak')) {
            $tip = ($p['kaynak_turu'] ?? 'ark_mig') === 'tig' ? 'Tip B (TIG — yüksek el becerisi)' : 'Tip A (Ark / MIG-MAG — yüksek ısı koruması)';
            $ekle([
                'kod' => 'eldiven_kaynak',
                'ad' => 'Kaynakçı Eldiveni',
                'standart' => 'EN 12477',
                'seviye' => $tip,
                'kategori' => 'Kategori II',
                'ce_notu' => 'CE işareti',
                'neden' => 'Kaynak kıvılcımı, radyant ısı ve keskin sac kenarlarına karşı koruma.',
                'uyari' => 'Uzun konçlu olmalı, bilek açık kalmamalıdır.',
                'matris_sutun' => 'eldiven',
                'matris_not' => 'EN 12477 '.explode(' (', $tip)[0],
                'svg_anahtar' => 'eldiven',
            ]);
            $ekle([
                'kod' => 'giysi_kaynak',
                'ad' => 'Kaynakçı Koruyucu Giysi / Deri Önlük',
                'standart' => 'EN ISO 11611',
                'seviye' => ($p['kaynak_turu'] ?? 'ark_mig') === 'tig' ? 'Sınıf 1 A1+A2' : 'Sınıf 2 A1+A2',
                'kategori' => 'Kategori II',
                'ce_notu' => 'CE işareti',
                'neden' => 'Ergimiş metal sıçraması ve kıvılcımla elbise tutuşmasını önler.',
                'uyari' => 'Cep kapakları kapalı, paçalar ayakkabı üzerine düşecek şekilde giyilir.',
                'matris_sutun' => 'diger',
                'matris_not' => 'EN ISO 11611',
                'svg_anahtar' => 'is_tulumu',
            ]);
        }
        if ($var('el_biyolojik')) {
            $ekle([
                'kod' => 'eldiven_biyo',
                'ad' => 'Mikroorganizma / Biyolojik Risk Eldiveni',
                'standart' => 'EN ISO 374-5',
                'seviye' => 'VIRUS işaretli tek kullanımlık nitril',
                'kategori' => 'Kategori III',
                'ce_notu' => 'CE + 4 haneli onaylı kuruluş no zorunlu',
                'neden' => 'Kan, vücut sıvısı ve enfeksiyöz atık temasına karşı bariyer.',
                'uyari' => 'Tek kullanımlıktır; çıkarıldıktan sonra tıbbi/tehlikeli atığa atılır.',
                'matris_sutun' => 'eldiven',
                'matris_not' => 'EN 374-5 VIRUS',
                'svg_anahtar' => 'eldiven',
            ]);
        }

        // 6) AYAK
        if ($var('ayak_dusme') || $var('ayak_kaygan')) {
            $zemin = (string) ($p['zemin_turu'] ?? 'islak_camur');
            $sr = $var('ayak_kaygan') ? ' + SR (Kaymaz)' : '';
            $fo = $var('ayak_kaygan') ? ' FO' : '';
            $cizmeMi = $var('ayak_dusme') && $zemin === 'surekli_su';
            [$kodAyak, $acikAyak] = match (true) {
                ! $var('ayak_dusme') => ['O1/S1 SR FO', 'Kaygan ve yağlı zeminde kayma önleyici taban'],
                $zemin === 'surekli_su' => ['S5S SR FO', 'Su geçirmez polimer çizme, 200J burun + batmaz taban'],
                $zemin === 'islak_camur' => ['S3S SR FO', 'Su itici saya, 200J burun + küçük çivi batmaz taban'],
                $zemin === 'civi_sivri' => ['S1PS SR', '200J burun + metal dışı delinmeye dirençli ara taban'],
                default => ['S1 SR', 'Kuru iç mekân için 200J burun koruması'],
            };
            $ekle([
                'kod' => $cizmeMi ? 'cizme' : 'ayakkabi',
                'ad' => $cizmeMi ? 'Güvenlik Çizmesi' : 'Güvenlik İş Ayakkabısı / Botu',
                'standart' => 'EN ISO 20345:2022',
                'seviye' => trim($kodAyak.$sr.$fo),
                'kategori' => 'Kategori II',
                'ce_notu' => 'CE işareti',
                'neden' => $acikAyak,
                'uyari' => '2022 sürümünde SRC yerine SR, P yerine L (büyük çivi) / S (küçük çivi) kodu aranır.',
                'matris_sutun' => $cizmeMi ? 'yuksek_ayakkabi' : 'ayakkabi',
                'matris_not' => $kodAyak,
                'svg_anahtar' => $cizmeMi ? 'cizme' : 'is_ayakkabisi',
            ]);
        }

        // 7) YÜKSEKTE ÇALIŞMA
        if ($var('yuksekte_dusme')) {
            $bag = (string) ($p['baglanti_tipi'] ?? 'lanyard');
            [$std, $sev, $not] = match ($bag) {
                'makara' => ['EN 361 + EN 360 + EN 362', 'Geri sarımlı düşüş durdurucu (keskin kenar testli)', 'EN 361+360'],
                'dikey_hat' => ['EN 361 + EN 353-2 + EN 362', 'Dikey yaşam hattı ve kılavuzlu tutucu', 'EN 361+353-2'],
                default => ['EN 361 + EN 355 + EN 362', 'Çift kollu şok emicili Y-lanyard (≤6 kN)', 'EN 361+355'],
            };
            $ekle([
                'kod' => 'emniyet_kemeri',
                'ad' => 'Paraşüt Tipi Tam Vücut Emniyet Kemeri Seti',
                'standart' => $std,
                'seviye' => $sev,
                'kategori' => 'Kategori III',
                'ce_notu' => 'CE + 4 haneli onaylı kuruluş no zorunlu',
                'neden' => 'Yüksekten düşüşü durdurur ve askıda kalma yükünü güvenli dağıtır.',
                'uyari' => '2 m şok emicili lanyardda en az ~6,5 m düşüş açıklığı gerekir; yıllık yetkili muayene şarttır.',
                'matris_sutun' => 'kemer',
                'matris_not' => $not,
                'svg_anahtar' => 'emniyet_kemeri',
            ]);
        }

        // 8) VÜCUT
        if ($var('vucut_trafik')) {
            $hiz = (string) ($p['arac_hiz'] ?? '60_alti');
            $sinif = match ($hiz) {
                '60_ustu' => 'Sınıf 3 (Yüksek hızlı yol / gece — kollu ceket veya tulum)',
                'yaya' => 'Sınıf 1 / Sınıf 2 (Depo / yaya hızı)',
                default => 'Sınıf 2 (60 km/saate kadar şantiye / saha yeleği)',
            };
            $ekle([
                'kod' => 'yelek',
                'ad' => 'Yüksek Görünürlüklü İkaz Giysisi / Yelek',
                'standart' => 'EN ISO 20471',
                'seviye' => $sinif,
                'kategori' => 'Kategori II',
                'ce_notu' => 'CE işareti',
                'neden' => 'Forklift, kamyon ve iş makinesi operatörlerinin çalışanı erken fark etmesini sağlar.',
                'uyari' => 'Reflektif şeritleri solmuş veya kirlenmiş yelekler yenilenir.',
                'matris_sutun' => 'yelek',
                'matris_not' => explode(' (', $sinif)[0],
                'svg_anahtar' => 'reflektif_yelek',
            ]);
        }
        if ($var('vucut_alev')) {
            $ekle([
                'kod' => 'giysi_alev',
                'ad' => 'Isı ve Aleve Karşı Koruyucu Giysi',
                'standart' => 'EN ISO 11612',
                'seviye' => 'A1/A2 · B1 · C1 ve üzeri (D/E ergimiş metal varsa)',
                'kategori' => 'Kategori II / III',
                'ce_notu' => 'Yüksek termal riskte Kategori III',
                'neden' => 'Alev yayılması, konvektif ve radyant ısı yanıklarını önler.',
                'uyari' => 'İçine sentetik giysi giyilmez; yıkama talimatı alev geciktiriciliği korumalıdır.',
                'matris_sutun' => 'diger',
                'matris_not' => 'EN ISO 11612',
                'svg_anahtar' => 'is_tulumu',
            ]);
        }
        if ($var('vucut_kimyasal')) {
            $kTip = (string) ($p['vucut_kim_tip'] ?? 'sprey');
            [$std, $sev] = match ($kTip) {
                'basincli' => ['EN 14605', 'Tip 3 (Sıvı sızdırmaz dikişli tulum)'],
                'sprey' => ['EN 14605', 'Tip 4 (Sprey sızdırmaz tulum)'],
                'toz' => ['EN ISO 13982-1', 'Tip 5 (Katı partikül / toz tulumu)'],
                default => ['EN 13034', 'Tip 6 (Hafif sıvı serpintisine karşı tulum)'],
            };
            $ekle([
                'kod' => 'giysi_kimyasal',
                'ad' => 'Kimyasal Koruyucu Tulum',
                'standart' => $std,
                'seviye' => $sev,
                'kategori' => 'Kategori III',
                'ce_notu' => 'CE + 4 haneli onaylı kuruluş no zorunlu',
                'neden' => 'Tehlikeli sıvı/toz kimyasalların vücutla temasını keser.',
                'uyari' => 'Eldiven ve çizme birleşim yerleri kimyasal bantla kapatılmalıdır.',
                'matris_sutun' => 'diger',
                'matris_not' => explode(' (', $sev)[0],
                'svg_anahtar' => 'is_tulumu',
            ]);
        }
        if ($var('vucut_atex')) {
            $ekle([
                'kod' => 'giysi_antistatik',
                'ad' => 'Antistatik / Elektrostatik Dağıtıcı Giysi',
                'standart' => 'EN 1149-5',
                'seviye' => 'Statik elektrik kıvılcım önleyici (ATEX Zone 0/1/2)',
                'kategori' => 'Kategori II',
                'ce_notu' => 'CE işareti',
                'neden' => 'Patlayıcı gaz/toz atmosferinde statik boşalma kıvılcımını önler.',
                'uyari' => 'Antistatik (ESD / A) ayakkabı ve topraklanmış zeminle birlikte anlamlıdır.',
                'matris_sutun' => 'diger',
                'matris_not' => 'EN 1149-5 ATEX',
                'svg_anahtar' => 'is_tulumu',
            ]);
        }
        if ($var('vucut_soguk')) {
            $der = (string) ($p['soguk_derece'] ?? 'eksi_5_ustu');
            $ekle([
                'kod' => 'giysi_soguk',
                'ad' => 'Soğuğa Karşı Koruyucu Giysi & Eldiven',
                'standart' => $der === 'eksi_5_alti' ? 'EN 342 + EN 511' : 'EN 14058 + EN 511',
                'seviye' => $der === 'eksi_5_alti' ? '-5 °C altı termal yalıtım (EN 342)' : 'Sınıf 1–4 ısı direnci (EN 14058)',
                'kategori' => 'Kategori II',
                'ce_notu' => 'CE işareti',
                'neden' => 'Soğuk hava deposu ve kış şartlarında hipotermi ve donmayı önler.',
                'uyari' => 'Islanan giysiler yalıtımını kaybeder, kuru yedek bulundurulmalıdır.',
                'matris_sutun' => 'diger',
                'matris_not' => $der === 'eksi_5_alti' ? 'EN 342' : 'EN 14058',
                'svg_anahtar' => 'is_tulumu',
            ]);
        }
        if ($var('vucut_yagmur')) {
            $ekle([
                'kod' => 'yagmurluk',
                'ad' => 'Yağmurluk / Su Geçirmez Dış Giysi',
                'standart' => 'EN 343',
                'seviye' => 'Su geçirmezlik Sınıf 3–4 · Nefes alabilirlik Sınıf 3–4',
                'kategori' => 'Kategori I / II',
                'ce_notu' => 'CE işareti',
                'neden' => 'Yağışlı dış saha çalışmasında ıslanma ve soğuma riskini azaltır.',
                'uyari' => 'Trafikli alanda yağmurluk EN ISO 20471 yüksek görünürlüklü seçilmelidir.',
                'matris_sutun' => 'diger',
                'matris_not' => 'EN 343',
                'svg_anahtar' => 'is_tulumu',
            ]);
        }
        if ($var('vucut_diz')) {
            $ekle([
                'kod' => 'dizlik',
                'ad' => 'Ergonomik Diz Koruyucu (Dizlik)',
                'standart' => 'EN 14404-1',
                'seviye' => 'Tip 1 veya Tip 2 · Seviye 1 (veya sivri zeminde Seviye 2)',
                'kategori' => 'Kategori II',
                'ce_notu' => 'CE işareti',
                'neden' => 'Sürekli diz üstü çalışmada diz kapağı ve menisküs travmalarını önler.',
                'uyari' => 'Pantolon cepli Tip 2 dizlikler kaymayı önler.',
                'matris_sutun' => 'diger',
                'matris_not' => 'EN 14404',
                'svg_anahtar' => 'is_tulumu',
            ]);
        }

        // BİRLİKTE KULLANIM & ÇAKIŞMA UYARILARI
        $uyumluluk = [];
        $kodlar = array_keys($donanimlar);
        $varKod = fn (array $aranan): bool => array_intersect($kodlar, $aranan) !== [];

        if ($varKod(['baret', 'baret_elektrik']) && $varKod(['kulaklik'])) {
            $uyumluluk[] = [
                'baslik' => 'Baret + Kulaklık Uyumu (EN 352-3)',
                'aciklama' => 'Kafa bantlı kulaklık baret süspansiyonuyla çakışır; baret yuvasına uyumlu EN 352-3 kulaklık veya EN 352-2 kulak tıkacı kullanın.',
                'seviye' => 'warning',
            ];
        }
        if ($varKod(['toz_maskesi', 'gaz_maskesi']) && $varKod(['gozluk_darbe', 'gozluk_kapali'])) {
            $uyumluluk[] = [
                'baslik' => 'Maske + Gözlük Buğulanma ve Sızdırmazlık',
                'aciklama' => 'Maske burun köprüsü gözlükle çakışmamalı; gözlük mutlaka N (buğulanmaz) kaplamalı olmalıdır.',
                'seviye' => 'warning',
            ];
        }
        if ($varKod(['eldiven_elektrik']) && $varKod(['ayakkabi', 'cizme'])) {
            $uyumluluk[] = [
                'baslik' => 'Elektrik Çalışmasında Antistatik (S1/S3) Çakışması!',
                'aciklama' => 'Standart S1/S3 antistatik (A) ayakkabılar akımı iletebilir; canlı gerilimde yalıtkan tabanlı EN 50321-1 / EH sınıfı ayakkabı ve yalıtkan paspas (EN 61111) şarttır.',
                'seviye' => 'danger',
            ];
        }
        if ($varKod(['kaynak_maskesi']) && $varKod(['toz_maskesi', 'gaz_maskesi'])) {
            $uyumluluk[] = [
                'baslik' => 'Kaynak Başlığı + Solunum Maskesi Uyumu',
                'aciklama' => 'Yarım yüz maske kaynak başlığı altına sığmayabilir; uzun kaynak işlerinde motorlu temiz hava beslemeli kaynak başlığı (PAPR — EN 12941 TH2/TH3) önerilir.',
                'seviye' => 'info',
            ];
        }
        if ($varKod(['yelek']) && $varKod(['giysi_alev', 'giysi_kaynak'])) {
            $uyumluluk[] = [
                'baslik' => 'Reflektif Yelek + Alev/Kaynak Çakışması!',
                'aciklama' => 'Standart polyester reflektif yelek eriyip deriye yapışır; alevli/kaynaklı ortamda mutlaka alev geciktirici (EN ISO 14116 / EN ISO 11612) ikaz yeleği seçin.',
                'seviye' => 'danger',
            ];
        }
        if ($varKod(['emniyet_kemeri']) && $varKod(['giysi_soguk', 'yagmurluk', 'giysi_kimyasal'])) {
            $uyumluluk[] = [
                'baslik' => 'Emniyet Kemeri Giysi Üzerine Takılır',
                'aciklama' => 'Paraşüt tipi kemer kalın dış giysinin ÜZERİNE giyilmeli ve tokalar vücuda göre yeniden ayarlanmalıdır.',
                'seviye' => 'info',
            ];
        }

        $svgKkdler = array_values(array_unique(array_filter(array_column($donanimlar, 'svg_anahtar'))));

        // MEHSE KKD Seçim Matrisi (10 sütun) hazır satır şablonu
        $matrisSatiri = ['is_kalemi' => '', 'grup' => 'Tehlike Sihirbazı'];
        foreach (array_keys(config('isg.kkd_matris.sutunlar', [])) as $sutun) {
            $matrisSatiri[$sutun] = 'gerekmez';
            $matrisSatiri[$sutun.'_not'] = null;
        }
        foreach ($donanimlar as $d) {
            $sut = $d['matris_sutun'] ?? null;
            if (! $sut || ! array_key_exists($sut, $matrisSatiri)) {
                continue;
            }
            $matrisSatiri[$sut] = 'zorunlu';
            $yeniNot = trim((string) ($d['matris_not'] ?? ''));
            if ($yeniNot !== '') {
                $eskiNot = trim((string) ($matrisSatiri[$sut.'_not'] ?? ''));
                $matrisSatiri[$sut.'_not'] = $eskiNot === '' ? $yeniNot : (str_contains($eskiNot, $yeniNot) ? $eskiNot : $eskiNot.' / '.$yeniNot);
            }
        }

        return [
            'donanimlar' => array_values($donanimlar),
            'uyumluluk_uyarilari' => $uyumluluk,
            'svg_kkdler' => $svgKkdler,
            'matris_satiri' => $matrisSatiri,
        ];
    }

    /**
     * Etkileşimli KKD Etiket Okuyucu (Label Decoder).
     * EN 388, EN 149 (FFP), EN 14387 (ABEK/P), EN ISO 20345 (S1–S5/SR/FO), EN 352 (SNR), EN 166, EN 60903 ve CE xxxx kodlarını çözümler.
     *
     * @return array{girdi: string, baslik: string, maddeler: array<int, array{kod: string, anlam: string, renk: string}>, ce_notu: ?string}
     */
    public static function etiketOku(string $girdi): array
    {
        $ham = trim($girdi);
        if ($ham === '') {
            return ['girdi' => '', 'baslik' => 'Etiket kodu girin', 'maddeler' => [], 'ce_notu' => null];
        }

        $u = mb_strtoupper($ham, 'UTF-8');
        $maddeler = [];
        $basliklar = [];
        $ceNotu = null;

        // 0) CE + 4 haneli Onaylı Kuruluş No
        if (preg_match('/\bCE\s*(\d{4})\b/', $u, $m)) {
            $ceNotu = "CE {$m[1]}: Kategori III (yüksek/ölümcül risk) KKD — {$m[1]} numaralı AB Onaylı Kuruluş denetiminden geçtiğini gösterir.";
            $maddeler[] = ['kod' => 'CE '.$m[1], 'anlam' => "Kategori III onaylı kuruluş numarası ({$m[1]}). Ölümcül veya geri dönüşsüz risk KKD’lerinde zorunludur.", 'renk' => '#0f766e'];
        } elseif (preg_match('/\bCE\b/', $u)) {
            $ceNotu = 'CE işareti mevcut (Kategori I/II için yeterli; Kategori III maske/kemer/kimyasal eldivende yanında 4 haneli numara da olmalıdır!).';
        }

        // 1) EN 388 Eldiven Kodu (örn. 4X43D, 4131X, 4X44FP)
        if (str_contains($u, '388') || preg_match('/\b([0-4X])([0-5X])([0-4X])([0-4X])([A-FX])?(P)?\b/', $u)) {
            if (preg_match('/\b([0-4X])([0-5X])([0-4X])([0-4X])([A-FX])?(P)?\b/', $u, $m)) {
                $basliklar[] = 'EN 388 Mekanik Risk Eldiveni';
                $maddeler[] = ['kod' => "Aşınma: {$m[1]}/4", 'anlam' => $m[1] === 'X' ? 'Test edilmemiş' : "Aşınma direnci seviye {$m[1]} (en yüksek 4)", 'renk' => '#2563eb'];
                $maddeler[] = ['kod' => "Coup Kesilme: {$m[2]}/5", 'anlam' => $m[2] === 'X' ? 'Eski Coup testi yapılmamış (aşağıdaki TDM harfine bakın)' : "Eski Coup kesilme seviye {$m[2]}/5", 'renk' => '#2563eb'];
                $maddeler[] = ['kod' => "Yırtılma: {$m[3]}/4", 'anlam' => $m[3] === 'X' ? 'Test edilmemiş' : "Yırtılma direnci seviye {$m[3]}/4", 'renk' => '#2563eb'];
                $maddeler[] = ['kod' => "Delinme: {$m[4]}/4", 'anlam' => $m[4] === 'X' ? 'Test edilmemiş' : "Delinme direnci seviye {$m[4]}/4", 'renk' => '#2563eb'];
                if (! empty($m[5])) {
                    $tdm = match ($m[5]) {
                        'A' => 'Çok hafif kesilme (≥2 N)',
                        'B' => 'Hafif kesilme (≥5 N)',
                        'C' => 'Orta kesilme (≥10 N)',
                        'D' => 'Yüksek kesilme (≥15 N — metal/sac işleri)',
                        'E' => 'Çok yüksek kesilme (≥22 N)',
                        'F' => 'Maksimum kesilme (≥30 N — keskin sac/cam)',
                        default => 'Test edilmemiş',
                    };
                    $maddeler[] = ['kod' => "TDM Kesilme: {$m[5]}", 'anlam' => $tdm, 'renk' => '#dc2626'];
                }
                if (! empty($m[6])) {
                    $maddeler[] = ['kod' => 'P (Darbe)', 'anlam' => 'El üstü ve parmak eklemi darbe koruması testinden geçmiştir.', 'renk' => '#7c3aed'];
                }
            }
        }

        // 2) EN 149 Toz / Partikül Maskesi (FFP1 / FFP2 / FFP3 + NR/R + D)
        if (preg_match('/\b(FFP[123])\b/', $u, $m)) {
            $basliklar[] = 'EN 149 Partikül / Toz Maskesi';
            $ffp = match ($m[1]) {
                'FFP1' => 'En az %80 filtrasyon (4× MAK — kaba tozlar)',
                'FFP2' => 'En az %94 filtrasyon (10× MAK — metal, çimento, ahşap tozu, kaynak dumanı)',
                'FFP3' => 'En az %99 filtrasyon (30× MAK — silis, kurşun, asbest, kanserojen toz)',
            };
            $maddeler[] = ['kod' => $m[1], 'anlam' => $ffp, 'renk' => '#dc2626'];
            if (preg_match('/\bNR\b/', $u)) {
                $maddeler[] = ['kod' => 'NR', 'anlam' => 'Tek kullanımlık (Non-Reusable) — en fazla 1 vardiya (8 saat) kullanılır.', 'renk' => '#d97706'];
            } elseif (preg_match('/\bR\b/', $u)) {
                $maddeler[] = ['kod' => 'R', 'anlam' => 'Tekrar kullanılabilir (Reusable) — temizlenerek birden fazla vardiyada kullanılabilir.', 'renk' => '#15803d'];
            }
            if (preg_match('/\bD\b/', $u)) {
                $maddeler[] = ['kod' => 'D (Dolomit)', 'anlam' => 'Dolomit tozu tıkanma testinden geçmiştir — yoğun tozlu ortamda daha uzun nefes konforu sağlar.', 'renk' => '#0f766e'];
            }
        }

        // 3) EN 14387 Gaz / Kombine Filtre (A2B2E2K2P3, A1P2 vb.)
        if (preg_match_all('/(AX|[ABEKP])([123])/', $u, $ms, PREG_SET_ORDER)) {
            if (! str_contains($u, 'FFP')) {
                $basliklar[] = 'EN 14387 Gaz / Kombine Solunum Filtresi';
                $gazSozluk = [
                    'A' => ['Kahverengi — Organik gaz ve buharlar (boya, tiner, solvent, kaynama >65°C)', '#92400e'],
                    'AX' => ['Kahverengi — Düşük kaynama noktalı (<65°C) organik bileşikler (tek kullanımlık)', '#92400e'],
                    'B' => ['Gri — İnorganik gaz ve buharlar (klor, H₂S, HCN — CO hariç!)', '#475569'],
                    'E' => ['Sarı — Kükürt dioksit (SO₂) ve asit gazları (HCl)', '#ca8a04'],
                    'K' => ['Yeşil — Amonyak (NH₃) ve organik amin türevleri', '#15803d'],
                    'P' => ['Beyaz — Katı ve sıvı partikül / toz filtresi', '#2563eb'],
                ];
                foreach ($ms as $pair) {
                    $tip = $pair[1];
                    $kap = $pair[2];
                    [$acik, $renk] = $gazSozluk[$tip];
                    $kapAcik = $tip === 'P' ? "Verimlilik sınıfı {$kap}/3" : "Gaz tutma kapasitesi {$kap}/3";
                    $maddeler[] = ['kod' => $tip.$kap, 'anlam' => "{$acik} · {$kapAcik}", 'renk' => $renk];
                }
            }
        }

        // 4) EN ISO 20345 Güvenlik Ayakkabısı (S1–S7 + SR/FO/HRO/ESD/M/LG)
        if (preg_match('/\b(S[1-7](?:PL|PS|P|L|S)?|SB)\b/', $u, $m)) {
            $basliklar[] = 'EN ISO 20345 Güvenlik Ayakkabısı';
            $sinif = $m[1];
            $sAcik = match (true) {
                str_starts_with($sinif, 'S5') => 'Su geçirmez çizme + 200J burun + delinmeye dirençli taban + dişli taban',
                str_starts_with($sinif, 'S4') => 'Su geçirmez çizme + 200J burun + antistatik (delinmez taban yok)',
                $sinif === 'S3S' => 'S3 (su itici + 200J burun) + S: Metal dışı küçük çivi (3 mm) batmaz ara taban (2022)',
                $sinif === 'S3L' => 'S3 (su itici + 200J burun) + L: Metal dışı büyük çivi (4,5 mm) batmaz ara taban (2022)',
                $sinif === 'S3' => 'Su itici saya + 200J burun + çelik delinmez ara taban + antistatik',
                $sinif === 'S2' => 'S1 + su itici saya (delinmez taban yok)',
                $sinif === 'S1PS' => 'Kuru iç mekân + 200J burun + küçük çivi (3 mm) batmaz metal dışı ara taban',
                $sinif === 'S1P' || $sinif === 'S1PL' => 'Kuru iç mekân + 200J burun + delinmez ara taban + antistatik',
                $sinif === 'S1' => 'Kuru iç mekân + 200J burun + antistatik + topuk şok emici',
                default => 'Temel 200J burun darbe koruması',
            };
            $maddeler[] = ['kod' => $sinif, 'anlam' => $sAcik, 'renk' => '#1e3a8a'];
            foreach ([
                'SRC' => 'Eski standart en yüksek kaymazlık (seramik + çelik zemin)',
                'SR' => '2022 sürümü kaymazlık testi (gliserinli seramik zemin)',
                'FO' => 'Akaryakıt ve hidrokarbon yağlarına dayanıklı taban',
                'HRO' => '300 °C sıcak zemin temasına (60 sn) dayanıklı taban',
                'ESD' => 'Elektrostatik boşalma korumalı (elektronik / ATEX uyumlu)',
                'LG' => 'Merdiven basamağı kavrama topuk oyuğu (Ladder Grip)',
                'EH' => '18 kV elektriksel yalıtım tabanı (canlı hat çalışması)',
                'CI' => 'Soğuk zemin yalıtımı',
                'HI' => 'Sıcak zemin yalıtımı',
            ] as $ek => $anl) {
                if (preg_match('/\b'.$ek.'\b/', $u)) {
                    $maddeler[] = ['kod' => $ek, 'anlam' => $anl, 'renk' => '#0f766e'];
                }
            }
        }

        // 5) EN 352 Kulaklık & SNR Değeri
        if (preg_match('/\bSNR\s*[:=]?\s*(\d{2})\b/', $u, $m)) {
            $basliklar[] = 'EN 352 Kulak Koruyucu';
            $snr = (int) $m[1];
            $uygunOrtam = $snr + 75;
            $maddeler[] = ['kod' => "SNR {$snr} dB", 'anlam' => "Ortalama {$snr} dB ses sönümleme sağlar; yaklaşık {$uygunOrtam} dB ortam gürültüsünü güvenli seviyeye (~75 dB) indirir.", 'renk' => '#7c3aed'];
            if (str_contains($u, '352-1')) {
                $maddeler[] = ['kod' => 'EN 352-1', 'anlam' => 'Kafa bantlı manşonlu kulaklık', 'renk' => '#475569'];
            } elseif (str_contains($u, '352-2')) {
                $maddeler[] = ['kod' => 'EN 352-2', 'anlam' => 'Kulak içi tıkaç', 'renk' => '#475569'];
            } elseif (str_contains($u, '352-3')) {
                $maddeler[] = ['kod' => 'EN 352-3', 'anlam' => 'Barete monte edilen kulaklık (baret uyumlu)', 'renk' => '#15803d'];
            }
        }

        // 6) EN 166 / 16321 Gözlük
        if (str_contains($u, '166') || str_contains($u, '16321')) {
            $basliklar[] = 'EN ISO 16321 / EN 166 Göz Koruyucu';
            foreach ([
                '1F' => 'Optik sınıf 1 (sürekli kullanım) + F (45 m/s düşük enerjili darbe)',
                '1B' => 'Optik sınıf 1 + B (120 m/s orta enerjili darbe — taşlama/torna)',
                'FT' => 'Ekstrem sıcaklıklarda (-5/+55°C) düşük enerjili darbe',
                'BT' => 'Ekstrem sıcaklıklarda (-5/+55°C) orta enerjili darbe',
                'N' => 'Buğulanmaya karşı dayanıklı cam kaplaması',
                'K' => 'İnce partikül çizilmesine karşı dayanıklı cam kaplaması',
            ] as $gk => $ga) {
                if (preg_match('/\b'.$gk.'\b/', $u)) {
                    $maddeler[] = ['kod' => $gk, 'anlam' => $ga, 'renk' => '#0369a1'];
                }
            }
        }

        if ($maddeler === []) {
            $maddeler[] = [
                'kod' => 'Tanınmadı',
                'anlam' => 'Kod otomatik eşleşmedi. Örnek biçimler: "EN 388 4X43D", "FFP2 NR D CE 2797", "S3S SR FO", "EN 352-1 SNR 31", "A2B2E2K2P3".',
                'renk' => '#64748b',
            ];
        }

        return [
            'girdi' => $ham,
            'baslik' => $basliklar !== [] ? implode(' + ', array_unique($basliklar)) : 'KKD Etiket Çözümleme',
            'maddeler' => $maddeler,
            'ce_notu' => $ceNotu,
        ];
    }

    /**
     * Mevcut KKD Seçim Matrisi satırlarından PDF/Word/Excel için otomatik Birlikte Kullanım özet uyarıları üretir.
     *
     * @param  array<int, array<string, mixed>>  $satirlar
     * @return array<int, string>
     */
    public static function matrisUyumlulukNotlari(array $satirlar): array
    {
        $notlar = [];
        foreach ($satirlar as $s) {
            $baret = ($s['baret'] ?? '') === 'zorunlu';
            $kulak = ($s['kulaklik'] ?? '') === 'zorunlu';
            $maske = ($s['maske'] ?? '') === 'zorunlu';
            $gozluk = ($s['gozluk'] ?? '') === 'zorunlu';
            $kemer = ($s['kemer'] ?? '') === 'zorunlu';
            $ad = mb_strtolower((string) ($s['is_kalemi'] ?? ''), 'UTF-8');

            if ($baret && $kulak) {
                $notlar['baret_kulak'] = 'Baret + Kulaklık: Baret süspansiyonuyla çakışmayı önlemek için EN 352-3 barete takılır kulaklık veya EN 352-2 tıkaç seçilmelidir.';
            }
            if ($maske && $gozluk) {
                $notlar['maske_gozluk'] = 'Maske + Gözlük: Buğulanmayı önlemek için gözlükte "N" (anti-fog) işareti aranmalı, burun köprüsü sızdırmazlığı kontrol edilmelidir.';
            }
            if ($kemer) {
                $notlar['kemer'] = 'Düşme Durdurma (Kat. III): CE yanında 4 haneli onaylı kuruluş no bulunmalı, 2 m şok emicili lanyardda en az 6,5 m açıklık sağlanmalıdır.';
            }
            if (str_contains($ad, 'elektrik') || str_contains($ad, 'pano')) {
                $notlar['elektrik'] = 'Elektrik Çalışması: Antistatik (S1/S3/A) ayakkabı yerine yalıtkan (EN 50321-1 / EH) ayakkabı, EN 60903 eldiven ve EN 50365 baret kullanılmalıdır.';
            }
            if (str_contains($ad, 'torna') || str_contains($ad, 'matkap') || str_contains($ad, 'freze')) {
                $notlar['doner'] = 'Döner Tezgâh Uyarısı (ISO 16089): Dönen ayna, mil ve matkap çalışırken kapma riski nedeniyle eldiven KESİNLİKLE kullanılmaz.';
            }
        }

        return array_values($notlar);
    }
}
