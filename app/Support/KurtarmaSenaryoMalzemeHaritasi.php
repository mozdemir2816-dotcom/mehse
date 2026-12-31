<?php

namespace App\Support;

/**
 * Merkezi ADEP / Kurtarma Planı Senaryo → Kurtarma Malzemesi Eşleştirme Servisi.
 *
 * Firmanın ADEP'inde seçili ve uygulanabilir olan tüm kurtarma senaryoları için
 * gerekli kurtarma malzemelerini tekilleştirilmiş (deduplicated) şekilde üretir;
 * ortak malzemelerde hangi senaryolar nedeniyle eklendiğini (`kaynak_senaryolar`
 * ve `kaynak_etiketler`) korur.
 *
 * Hem ADEP (`AcilDurumPlani` + `AcilDurumBelgeVerisi` + PDF/Word Bölüm 5.1)
 * hem Acil Durum Ekipleri (`AcilEkipDurumu` + `AcilEkipUretici` + Envanter PDF)
 * aynı merkezi kaynağı kullanır.
 */
class KurtarmaSenaryoMalzemeHaritasi
{
    public const OTOMATIK_BASLIK = '- [Senaryo Bazlı Kurtarma Malzemeleri]';

    public const ESKI_ASKIDA_BASLIK = '- [Yüksekte Askıda Kalma Kurtarma Malzemeleri — Yüksekten Düşme Senaryosu]';

    /** ADEP senaryo anahtarı => kullanıcı dostu etiket. */
    public const SENARYO_ETIKETLERI = [
        'yuksekten_dusme' => 'Yüksekten Düşme',
        'heyelan' => 'Heyelan ve Toprak Kayması',
        'zehirlenme' => 'Kapalı Alan / Zehirlenme',
        'elektrik' => 'Elektrik Çarpması',
        'kimyasal' => 'Kimyasal Dökülme / Sızıntı',
        'bogulma' => 'Boğulma ve Su Kazası',
        'makine_arizasi' => 'Makine Arızası ve Sıkışma',
        'deprem' => 'Deprem / Çökme',
    ];

    /** `kurtarma_planlari.senaryo_kodu` → ADEP senaryo anahtarı eşlemesi. */
    public const KURTARMA_KODU_ESLEME = [
        'yuksekte_askida_kalma' => 'yuksekten_dusme',
        'kazi_gocugu' => 'heyelan',
        'kapali_alan' => 'zehirlenme',
        'elektrik_carpmasi' => 'elektrik',
        'kimyasal_bulasma' => 'kimyasal',
        'su_sivi_bogulma' => 'bogulma',
        'makineye_sikisma' => 'makine_arizasi',
    ];

    /**
     * Kanonik kurtarma malzemeleri kataloğu (kod => özellikler).
     * Aynı kod birden fazla senaryoda geçerse tekilleştirilir ve tüm kaynak senaryolar birleştirilir.
     *
     * @return array<string, array{ekipman: string, kategori: string, asgari: string, kontrol_periyodu: string, aciklama: string}>
     */
    public static function ekipmanKatalogu(): array
    {
        return [
            // --- Yüksekten Düşme (mevcut 5 kalem korunur) ---
            'aski_travmasi_kayisi' => [
                'ekipman' => 'Askı Travması Basamak Kayışı (Footloop)',
                'kategori' => 'Yüksekte Askıda Kalma',
                'asgari' => 'Yüksekte çalışan her personel için 1 çift',
                'kontrol_periyodu' => 'Kullanım öncesi + 6 Aylık',
                'aciklama' => 'Askıda kalan kazazedenin bacak dolaşımını korumak ve askı travmasını önlemek için (hedef müdahale ≤15 dk).',
            ],
            'desender_inis_cihazi' => [
                'ekipman' => 'Desender / Kontrollü İniş ve Kurtarma Kaldırma Cihazı',
                'kategori' => 'Yüksekte Askıda Kalma',
                'asgari' => 'En az 1 tam set (Kurtarma ekibi)',
                'kontrol_periyodu' => '6 Aylık / Yıllık yetkili',
                'aciklama' => 'Askıdaki personeli lanyarddan kurtarıp kontrollü hızla zemine veya güvenli platforma indirmek için.',
            ],
            'cift_kollu_statik_halat' => [
                'ekipman' => 'Çift Kollu Statik Kurtarma Halatı & Kenar Koruyucu Kılıf (EN 1891)',
                'kategori' => 'Düşüş / Kurtarma',
                'asgari' => 'Çalışma yüksekliğine/derinliğine uygun 1 set',
                'kontrol_periyodu' => 'Kullanım öncesi + 6 Aylık',
                'aciklama' => 'Keskin kenarlardan korumalı, sertifikalı statik emniyet ve kurtarma halatı.',
            ],
            'ankraj_sapani_karabina' => [
                'ekipman' => 'Sertifikalı Ankraj Sapanı ve Kilitli Karabinalar (EN 795 / EN 362)',
                'kategori' => 'Yüksekte Askıda Kalma',
                'asgari' => 'En az 2 ankraj sapanı + 4 kilitli karabina',
                'kontrol_periyodu' => 'Kullanım öncesi + 6 Aylık',
                'aciklama' => 'Bağımsız ve taşıma gücü doğrulanmış kurtarma ankraj noktası ve hızlı bağlantı kurulumu için.',
            ],
            'boyun_ateli_omurga_destegi' => [
                'ekipman' => 'Teleskopik Kurtarma Kancası, Boyun Ateli & Omurga Tahtası Desteği',
                'kategori' => 'Travma & Sabitleme',
                'asgari' => 'En az 1 tam set',
                'kontrol_periyodu' => '6 Aylık',
                'aciklama' => 'Yüksekten düşme veya göçük/darbe şüphesinde omurga ve boyun sabitleme ile uzaktan kurtarma bağlantısı için.',
            ],

            // --- Heyelan ve Toprak Kayması / Kazı-Göçük ---
            'kurek_kazma_seti' => [
                'ekipman' => 'Katlanır / Sökülebilir Kürek ve Kazma Seti',
                'kategori' => 'Kazı / Göçük Kurtarma',
                'asgari' => 'En az 2 set (kıvılcım çıkarmaz / el aleti)',
                'kontrol_periyodu' => '6 Aylık',
                'aciklama' => 'Göçük altında kalan kazazedenin baş-göğüs bölgesini iş makinesi kullanmadan güvenle açmak için.',
            ],
            'tahkimat_dikme_takimi' => [
                'ekipman' => 'Tahkimat / İksa Destek Kalası ve Teleskopik Dikme Takımı',
                'kategori' => 'Kazı / Göçük Kurtarma',
                'asgari' => 'Kazı/şev derinliğine uygun 1 takım',
                'kontrol_periyodu' => 'Kullanım öncesi + 6 Aylık',
                'aciklama' => 'İkincil göçük riskine karşı kazı çukuru veya heyelan kenarını emniyete almak için.',
            ],
            'arama_kurtarma_duduk_megafon' => [
                'ekipman' => 'Arama-Kurtarma Düdüğü ve Megafon Seti',
                'kategori' => 'Arama & Haberleşme',
                'asgari' => 'En az 1 megafon + ekip başı 1 düdük',
                'kontrol_periyodu' => '3 Aylık (Pil/akü kontrol)',
                'aciklama' => 'Göçük, heyelan veya deprem sonrası enkaz/saha taramasında sesli yönlendirme ve konum tespiti için.',
            ],
            'exproof_el_feneri_projektor' => [
                'ekipman' => 'Ex-Proof / Şarjlı El Feneri ve Acil Durum Projektörü',
                'kategori' => 'Arama & Aydınlatma',
                'asgari' => 'Ekip başına en az 2 adet (yedek pilli)',
                'kontrol_periyodu' => 'Aylık (Şarj/pil kontrol)',
                'aciklama' => 'Karanlık, tozlu, göçük veya enerji kesintili ortamlarda güvenli arama-kurtarma aydınlatması için.',
            ],
            'ikaz_seridi_bariyer_koni' => [
                'ekipman' => 'Çökme Güvenliği İkaz Şeridi ve Bariyer Konileri',
                'kategori' => 'Kazı / Göçük Kurtarma',
                'asgari' => 'En az 2 rulo ikaz şeridi + 6 bariyer konisi',
                'kontrol_periyodu' => '6 Aylık',
                'aciklama' => 'Heyelan/göçük çevresinde güvenli yaklaşım sınırını işaretlemek ve iş makinelerini uzak tutmak için.',
            ],

            // --- Kapalı Alan / Zehirlenme / Karbonmonoksit ---
            'dort_gaz_dedektoru' => [
                'ekipman' => 'Çoklu (4) Gaz Ölçüm Cihazı (O₂, CO, H₂S, LEL)',
                'kategori' => 'Kapalı Alan / Gaz',
                'asgari' => 'En az 1 kalibre cihaz (pompalı/problu)',
                'kontrol_periyodu' => 'Kullanım öncesi bump-test + 6 Aylık kalibrasyon',
                'aciklama' => 'Kapalı alan girişi ve zehirlenme şüphesinde oksijen eksikliği ve toksik/patlayıcı gaz ölçümü için.',
            ],
            'kurtarma_tripodu_vinc' => [
                'ekipman' => 'Kurtarma Tripodu ve Kurtarma Vinci (Winch)',
                'kategori' => 'Kapalı Alan / Gaz',
                'asgari' => 'En az 1 sertifikalı set (EN 795 / EN 1496)',
                'kontrol_periyodu' => 'Kullanım öncesi + Yıllık periyodik kontrol',
                'aciklama' => 'Kapalı alana girmeden kazazedeyi dışarıdan güvenli biçimde yukarı çekerek tahliye etmek için.',
            ],
            'scba_kacis_maskesi' => [
                'ekipman' => 'Bağımsız Temiz Hava Solunum Cihazı (SCBA) / Acil Kaçış Maskesi',
                'kategori' => 'Kapalı Alan / Solunum',
                'asgari' => 'En az 2 set (yedek hava tüplü)',
                'kontrol_periyodu' => 'Aylık basınç + Yıllık hidrostatik/bakım',
                'aciklama' => 'Oksijen yetersizliğinde (O₂ < %19,5) veya yüksek CO/H₂S ortamında güvenli müdahale ve tahliye için.',
            ],
            'dis_gozcu_telsiz_seti' => [
                'ekipman' => 'Dış Gözcü İki Yönlü Telsiz ve Haberleşme Seti (Yedek Bataryalı)',
                'kategori' => 'Kapalı Alan / Haberleşme',
                'asgari' => 'En az 2 adet (Ex-proof gerekiyorsa ATEX)',
                'kontrol_periyodu' => 'Aylık (Batarya ve kanal testi)',
                'aciklama' => 'Kapalı alan gözcüsü ile içerideki personel ve kurtarma ekibi arasında kesintisiz iletişim için.',
            ],

            // --- Elektrik Çarpması ---
            'izole_kurtarma_istakasi' => [
                'ekipman' => 'İzole Kurtarma Kancası (Istaka)',
                'kategori' => 'Elektrik / LOTO',
                'asgari' => 'Ana elektrik panosu/trafo yanında 1 adet',
                'kontrol_periyodu' => '6 Aylık (Yalıtım/göz kontrolü)',
                'aciklama' => 'Enerji kesilemediği durumlarda kazazedeyi akım kaynağından güvenli mesafeden ayırmak için.',
            ],
            'yuksek_gerilim_eldiven' => [
                'ekipman' => 'Yüksek Gerilim Yalıtkan Eldiven (EN 60903)',
                'kategori' => 'Elektrik / LOTO',
                'asgari' => 'Gerilim sınıfına uygun en az 1 çift (koruyucu çantada)',
                'kontrol_periyodu' => '6 Aylık dielektrik test + kullanım öncesi hava testi',
                'aciklama' => 'Elektrik çarpması ve pano müdahalesinde kurtarıcıyı elektrik akımından yalıtmak için.',
            ],
            'yalitkan_paspas_ortu' => [
                'ekipman' => 'Yalıtkan Paspas / Kuru Yalıtkan Zemin Örtüsü (IEC 61111)',
                'kategori' => 'Elektrik / LOTO',
                'asgari' => 'Her ana elektrik panosu önünde 1 adet',
                'kontrol_periyodu' => '6 Aylık',
                'aciklama' => 'Müdahale sırasında kurtarıcının toprakla temasını keserek elektrik çarpmasını önlemek için.',
            ],
            'gerilim_dedektoru' => [
                'ekipman' => 'Gerilim Kontrol Kalemi / Kalibre Gerilim Dedektörü',
                'kategori' => 'Elektrik / LOTO',
                'asgari' => 'En az 1 adet (çalışma gerilimine uygun)',
                'kontrol_periyodu' => 'Kullanım öncesi fonksiyon testi + Yıllık',
                'aciklama' => 'Enerji kesildikten sonra kazazedeye yaklaşmadan önce gerilimsizliği doğrulamak için.',
            ],

            // --- Kimyasal Dökülme / Sızıntı ---
            'kimyasal_dokuntu_kiti' => [
                'ekipman' => 'Kimyasal Dökülme Kiti (Emici Ped, Bariyer Sosis, Nötralizan)',
                'kategori' => 'Kimyasal Müdahale',
                'asgari' => 'Kimyasal depolama/kullanım alanlarında en az 1 kit',
                'kontrol_periyodu' => 'Aylık mühür/stok kontrolü',
                'aciklama' => 'Kimyasal sızıntıyı sınırlandırmak, kanalizasyona karışmasını önlemek ve güvenle absorbe etmek için.',
            ],
            'kimyasal_tulum_eldiven' => [
                'ekipman' => 'Kimyasala Dayanıklı Koruyucu Tulum ve Eldiven (EN 14605 / EN 374)',
                'kategori' => 'Kimyasal Müdahale',
                'asgari' => 'Müdahale ekibi için en az 2 set',
                'kontrol_periyodu' => '6 Aylık (SKT ve bütünlük kontrolü)',
                'aciklama' => 'Asit, baz ve solvent döküntülerinde kurtarma personelinin cilt temasını önlemek için.',
            ],
            'sizdirmaz_atik_bidonu' => [
                'ekipman' => 'Sızdırmaz Kimyasal Atık Toplama Bidonu ve Tehlikeli Atık Torbası',
                'kategori' => 'Kimyasal Müdahale',
                'asgari' => 'En az 1 kapaklı sızdırmaz bidon + etiketli torbalar',
                'kontrol_periyodu' => '3 Aylık',
                'aciklama' => 'Kirlenmiş emici malzeme ve kimyasal kalıntılarını güvenli biçimde toplayıp bertarafa hazırlamak için.',
            ],
            'tasinabilir_goz_vucut_dusu' => [
                'ekipman' => 'Taşınabilir Acil Göz ve Vücut Duşu Solüsyonu',
                'kategori' => 'Kimyasal Müdahale',
                'asgari' => 'Kimyasal çalışma alanında en az 2 şişe / 1 ünite',
                'kontrol_periyodu' => 'Aylık SKT ve basınç/akış kontrolü',
                'aciklama' => 'Kimyasal sıçramada ilk 30 saniye içinde kesintisiz göz ve cilt yıkaması sağlamak için.',
            ],

            // --- Boğulma ve Su Kazası ---
            'can_simidi_yuzer_halat' => [
                'ekipman' => 'Can Simidi ve Yüzer Kurtarma Halatı (Min. 20–30 m)',
                'kategori' => 'Su / Boğulma Kurtarma',
                'asgari' => 'Su kenarı / havuz / kuyu başına en az 1 set',
                'kontrol_periyodu' => '3 Aylık',
                'aciklama' => '"Uzan–At–Çek" kuralıyla suya girmeden karadan güvenli kurtarma yapmak için.',
            ],
            'kurtarma_kancali_sirik' => [
                'ekipman' => 'Kurtarma Kancalı Uzun Sırık (Teleskopik)',
                'kategori' => 'Su / Boğulma Kurtarma',
                'asgari' => 'En az 1 adet (min. 4–5 m uzanabilir)',
                'kontrol_periyodu' => '6 Aylık',
                'aciklama' => 'Kıyıya veya havuz kenarına yakın kazazedeye suya girmeden ulaşıp çekmek için.',
            ],
            'can_yelegi_kurtarma' => [
                'ekipman' => 'Can Yeleği (Çalışma / Kurtarma Tipi — EN ISO 12402)',
                'kategori' => 'Su / Boğulma Kurtarma',
                'asgari' => 'Kurtarma ekibi ve su kenarı çalışanı başına 1 adet',
                'kontrol_periyodu' => '6 Aylık (Kemer, toka, kaldırma kontrolü)',
                'aciklama' => 'Su kenarı çalışmalarında ve zorunlu su içi kurtarma operasyonlarında batmayı önlemek için.',
            ],
            'termal_battaniye' => [
                'ekipman' => 'Termal Battaniye (Alüminize Hipotermi Koruma)',
                'kategori' => 'Medikal / Kurtarma',
                'asgari' => 'En az 4 adet (acil çantasında)',
                'kontrol_periyodu' => '6 Aylık',
                'aciklama' => 'Sudan çıkarılan veya şoka giren kazazedede hipotermi ve ısı kaybını önlemek için.',
            ],

            // --- Makine Arızası ve Sıkışma ---
            'loto_kilit_etiket_seti' => [
                'ekipman' => 'LOTO (Kilitleme-Etiketleme) Acil İzolasyon Kilit Seti',
                'kategori' => 'Makine / LOTO',
                'asgari' => 'En az 1 tam set (asma kilit, çoklayıcı, uyarı etiketleri)',
                'kontrol_periyodu' => '3 Aylık',
                'aciklama' => 'Sıkışma kurtarmasında makinenin istemsiz yeniden çalışmasını kesin biçimde engellemek için.',
            ],
            'levye_kriko_ayirma_aparati' => [
                'ekipman' => 'Levye / Kriko / Mekanik Sıkışma Ayırma Aparatı',
                'kategori' => 'Makine / Kurtarma',
                'asgari' => 'En az 1 set (takoz ve sabitleme kamaları dahil)',
                'kontrol_periyodu' => '6 Aylık',
                'aciklama' => 'Makineyi tersine çevirmeden sıkışan uzvu mekanik olarak kontrollü açıp kurtarmak için.',
            ],
            'kopan_uzuv_tasima_kiti' => [
                'ekipman' => 'Kopan Uzuv Taşıma Kiti (Sızdırmaz Steril Poşet + Soğuk Paket)',
                'kategori' => 'Makine / Medikal',
                'asgari' => 'Üretim/atölye ilkyardım istasyonunda en az 1 kit',
                'kontrol_periyodu' => 'Aylık (Sterilite ve SKT kontrolü)',
                'aciklama' => 'Uzuv kopması halinde kopan parçayı buzla doğrudan temas ettirmeden soğuk zincirle 112\'ye teslim için.',
            ],

            // --- Deprem / Çökme ---
            'deprem_afet_cantasi' => [
                'ekipman' => 'Deprem / Afet Çantası (Su, Pil, Düdük, El Feneri, Radyo)',
                'kategori' => 'Deprem / Afet',
                'asgari' => 'Her kat / toplanma dolabında 1 tam çanta',
                'kontrol_periyodu' => '6 Aylık (Su/pil SKT kontrolü)',
                'aciklama' => 'Deprem sonrası elektrik ve iletişim kesintisinde temel hayatta kalma ve haberleşme desteği için.',
            ],
            'hidrolik_mekanik_kriko_kesici' => [
                'ekipman' => 'Hidrolik / Mekanik Kriko ve Kesici El Aletleri (Demir Makası, Levye)',
                'kategori' => 'Deprem / Enkaz',
                'asgari' => 'Acil müdahale dolabında en az 1 set',
                'kontrol_periyodu' => '6 Aylık',
                'aciklama' => 'Deprem sonrası sıkışan kapı/pencere açma ve hafif enkaz kaldırma müdahaleleri için.',
            ],
        ];
    }

    /**
     * Senaryo anahtarı => o senaryonun zorunlu kurtarma malzeme kodları.
     *
     * @return array<string, array<int, string>>
     */
    public static function senaryoHaritasi(): array
    {
        return [
            'yuksekten_dusme' => [
                'aski_travmasi_kayisi',
                'desender_inis_cihazi',
                'cift_kollu_statik_halat',
                'ankraj_sapani_karabina',
                'boyun_ateli_omurga_destegi',
            ],
            'heyelan' => [
                'kurek_kazma_seti',
                'tahkimat_dikme_takimi',
                'arama_kurtarma_duduk_megafon',
                'exproof_el_feneri_projektor',
                'ikaz_seridi_bariyer_koni',
                'boyun_ateli_omurga_destegi',
            ],
            'zehirlenme' => [
                'dort_gaz_dedektoru',
                'kurtarma_tripodu_vinc',
                'scba_kacis_maskesi',
                'cift_kollu_statik_halat',
                'dis_gozcu_telsiz_seti',
            ],
            'elektrik' => [
                'izole_kurtarma_istakasi',
                'yuksek_gerilim_eldiven',
                'yalitkan_paspas_ortu',
                'gerilim_dedektoru',
            ],
            'kimyasal' => [
                'kimyasal_dokuntu_kiti',
                'kimyasal_tulum_eldiven',
                'sizdirmaz_atik_bidonu',
                'tasinabilir_goz_vucut_dusu',
            ],
            'bogulma' => [
                'can_simidi_yuzer_halat',
                'kurtarma_kancali_sirik',
                'can_yelegi_kurtarma',
                'termal_battaniye',
            ],
            'makine_arizasi' => [
                'loto_kilit_etiket_seti',
                'levye_kriko_ayirma_aparati',
                'kopan_uzuv_tasima_kiti',
            ],
            'deprem' => [
                'deprem_afet_cantasi',
                'hidrolik_mekanik_kriko_kesici',
                'arama_kurtarma_duduk_megafon',
                'exproof_el_feneri_projektor',
            ],
        ];
    }

    /** ADEP veya Kurtarma Planı senaryo kodunu kanonik harita anahtarına çevirir. */
    public static function normalizeSenaryo(string $kod): ?string
    {
        $temiz = trim($kod);
        if (isset(self::SENARYO_ETIKETLERI[$temiz])) {
            return $temiz;
        }

        return self::KURTARMA_KODU_ESLEME[$temiz] ?? null;
    }

    /**
     * Verilen seçili senaryolar için tekilleştirilmiş kurtarma malzemelerini döndürür.
     * Bir malzeme birden fazla senaryoda geçiyorsa listede yalnızca 1 kez yer alır ve
     * `kaynak_senaryolar` / `kaynak_etiketler` alanlarında tüm kaynak senaryolar listelenir.
     *
     * @param  array<int, string>  $seciliSenaryolar
     * @return array<int, array{
     *     kod: string,
     *     ekipman: string,
     *     kategori: string,
     *     asgari: string,
     *     kontrol_periyodu: string,
     *     aciklama: string,
     *     kaynak: string,
     *     kaynak_senaryolar: array<int, string>,
     *     kaynak_etiketler: array<int, string>
     * }>
     */
    public static function senaryolarIcin(array $seciliSenaryolar): array
    {
        $katalog = static::ekipmanKatalogu();
        $harita = static::senaryoHaritasi();

        $normalize = [];
        foreach ($seciliSenaryolar as $kod) {
            $kanonik = static::normalizeSenaryo((string) $kod);
            if ($kanonik !== null && ! in_array($kanonik, $normalize, true)) {
                $normalize[] = $kanonik;
            }
        }

        if ($normalize === []) {
            return [];
        }

        // Kanonik senaryo sırasını koru (kararlı çıktı)
        $siraliSenaryolar = array_values(array_intersect(array_keys($harita), $normalize));

        $birlesik = [];
        foreach ($siraliSenaryolar as $senaryo) {
            $etiket = self::SENARYO_ETIKETLERI[$senaryo] ?? $senaryo;

            foreach ($harita[$senaryo] ?? [] as $ekipmanKodu) {
                if (! isset($katalog[$ekipmanKodu])) {
                    continue;
                }

                if (! isset($birlesik[$ekipmanKodu])) {
                    $birlesik[$ekipmanKodu] = [
                        'kod' => $ekipmanKodu,
                        ...$katalog[$ekipmanKodu],
                        'kaynak' => $senaryo,
                        'kaynak_senaryolar' => [$senaryo],
                        'kaynak_etiketler' => [$etiket],
                    ];
                } elseif (! in_array($senaryo, $birlesik[$ekipmanKodu]['kaynak_senaryolar'], true)) {
                    $birlesik[$ekipmanKodu]['kaynak_senaryolar'][] = $senaryo;
                    $birlesik[$ekipmanKodu]['kaynak_etiketler'][] = $etiket;
                    $birlesik[$ekipmanKodu]['kaynak'] = implode(',', $birlesik[$ekipmanKodu]['kaynak_senaryolar']);
                }
            }
        }

        return array_values($birlesik);
    }

    /** Verilen senaryolar içinde malzeme katkısı yapanların etiket listesi. */
    public static function katkiliSenaryoEtiketleri(array $seciliSenaryolar): array
    {
        $etiketler = [];
        foreach (static::senaryolarIcin($seciliSenaryolar) as $item) {
            foreach ($item['kaynak_etiketler'] as $e) {
                if (! in_array($e, $etiketler, true)) {
                    $etiketler[] = $e;
                }
            }
        }

        return $etiketler;
    }

    /** Seçili senaryolar için ADEP `uygulama.ekipman_kkd` kutusuna eklenecek formatlı metin bloğu. */
    public static function metinBlogu(array $seciliSenaryolar): string
    {
        $malzemeler = static::senaryolarIcin($seciliSenaryolar);
        if ($malzemeler === []) {
            return '';
        }

        $satirlar = [self::OTOMATIK_BASLIK];
        foreach ($malzemeler as $m) {
            $satirlar[] = '- '.$m['ekipman'].' ['.implode(', ', $m['kaynak_etiketler']).']';
        }

        return implode("\n", $satirlar);
    }

    /**
     * `uygulama.ekipman_kkd` metnini aktif senaryolarla cerrahi biçimde senkronize eder:
     * - Kullanıcının manuel yazdığı satırlar ve standart örnek satırlar 100% korunur.
     * - Önceki otomatik senaryo satırları (eski askıda kalma bloğu dahil) temizlenir.
     * - Yalnız aktif senaryoların tekilleştirilmiş kurtarma malzemeleri yeniden eklenir.
     */
    public static function metniSenkronla(string $mevcutMetin, array $aktifSenaryolar): string
    {
        $temizlenmis = static::otomatikSatirlariTemizle($mevcutMetin);
        $yeniBlok = static::metinBlogu($aktifSenaryolar);

        if ($yeniBlok === '') {
            return $temizlenmis;
        }

        return $temizlenmis === '' ? $yeniBlok : $temizlenmis."\n".$yeniBlok;
    }

    /** Otomatik üretilmiş tüm senaryo malzeme satırlarını temizler, manuel satırlara dokunmaz. */
    public static function otomatikSatirlariTemizle(string $metin): string
    {
        $norm = str_replace(["\r\n", "\r"], "\n", $metin);
        $satirlar = explode("\n", $norm);

        $katalogAdlari = array_map(
            fn (array $item) => mb_strtolower($item['ekipman'], 'UTF-8'),
            static::ekipmanKatalogu()
        );

        // 33e4d465 eski askıda kalma metin bloğundaki satır önekleri (geriye dönük temizlik)
        $eskiOnekler = [
            '- askı travması basamak kayışı (footloop)',
            '- desender / kontrollü iniş ve kurtarma kaldırma cihazı',
            '- çift kollu statik kurtarma halatı (en 1891)',
            '- sertifikalı ankraj sapanı ve kilitli karabinalar',
            '- teleskopik kurtarma kancası / kurtarma sedyesi',
        ];

        $kalan = [];
        foreach ($satirlar as $satir) {
            $trim = trim($satir);
            $kucuk = mb_strtolower($trim, 'UTF-8');

            if ($trim === self::OTOMATIK_BASLIK || $trim === self::ESKI_ASKIDA_BASLIK) {
                continue;
            }

            // Eski 33e4d465 otomatik satırları
            $eskiEslesme = false;
            foreach ($eskiOnekler as $onek) {
                if (str_starts_with($kucuk, $onek)) {
                    $eskiEslesme = true;
                    break;
                }
            }
            if ($eskiEslesme) {
                continue;
            }

            // Yeni otomatik satır formatı: "- <ekipman adı> [<senaryo etiketleri>]"
            if (preg_match('/^-\s+(.+?)\s+\[[^\]]+\]$/u', $trim, $m)) {
                $adKucuk = mb_strtolower(trim($m[1]), 'UTF-8');
                if (in_array($adKucuk, $katalogAdlari, true)) {
                    continue;
                }
            }

            $kalan[] = $satir;
        }

        return trim(implode("\n", $kalan));
    }
}
