<?php

namespace App\Support;

/**
 * Sağlık Gözetimi Gereklilik Motoru (Faz 2.1 — Öner Daş P1 Entegrasyonu).
 *
 * 19 Maruziyet + 6 Özel Politika Grubu → 17 Tıbbi Tetkik Başlığı
 * (İşe Giriş / Periyodik / Ayrılış matrisi), önerilen periyot (ay),
 * 40 yıl saklama süresi uyarısı ve RG 20.01.2022 / 31725 mevzuat dayanakları.
 *
 * KVKK uyumludur: hiç bir kişisel tıbbi tanı veya klinik veri içermez;
 * saf mevzuat planlama ve gereklilik analizi üretir.
 */
class SaglikGereklilikMotoru
{
    /** 19 Mesleki Maruziyet Başlığı */
    public const MARUZIYETLER = [
        'gurultu' => [
            'ad' => 'Gürültü (≥ 80–85 dB(A))',
            'kategori' => 'Fiziksel',
            'saklama_40_yil' => false,
            'dayanak' => 'Çalışanların Gürültü ile İlgili Risklerden Korunmalarına Dair Yön. m.13',
        ],
        'titresim_el_kol' => [
            'ad' => 'El-Kol / Tüm Vücut Titreşimi',
            'kategori' => 'Fiziksel',
            'saklama_40_yil' => false,
            'dayanak' => 'Çalışanların Titreşimle İlgili Risklerden Korunmalarına Dair Yön. m.12',
        ],
        'toz_silika' => [
            'ad' => 'Solunabilir Toz / Silika (Pnömokonyoz)',
            'kategori' => 'Kimyasal / Toz',
            'saklama_40_yil' => true,
            'dayanak' => 'Tozla Mücadele Yönetmeliği m.10–12 · ILO Pnömokonyoz Okuması',
        ],
        'asbest' => [
            'ad' => 'Asbest Maruziyeti',
            'kategori' => 'Kimyasal / Toz',
            'saklama_40_yil' => true,
            'dayanak' => 'Asbestle Çalışmalarda İSG Yönetmeliği m.16 (En az 40 yıl saklama zorunlu)',
        ],
        'kanserojen_mutajen' => [
            'ad' => 'Kanserojen / Mutajen / Üreme Toksini Kimyasallar',
            'kategori' => 'Kimyasal / Toz',
            'saklama_40_yil' => true,
            'dayanak' => 'Kanserojen veya Mutajen Maddelerle Çalışmalarda İSG Yön. m.16 (En az 40 yıl saklama)',
        ],
        'kursun' => [
            'ad' => 'Kurşun ve İnorganik Bileşikleri',
            'kategori' => 'Kimyasal / Toz',
            'saklama_40_yil' => false,
            'dayanak' => 'Kimyasal Maddelerle Çalışmalarda İSG Yön. EK-II (Kan kurşunu biyolojik sınır: 70 µg/100 ml)',
        ],
        'cozucu_benzen' => [
            'ad' => 'Organik Çözücüler (Benzen, Toluen, Ksilen)',
            'kategori' => 'Kimyasal / Toz',
            'saklama_40_yil' => true,
            'dayanak' => 'Kimyasal Maddelerle Çalışmalarda İSG Yön. m.12 & Kanserojen/Mutajen Yön. (Benzen: 40 yıl)',
        ],
        'agir_metal' => [
            'ad' => 'Ağır Metaller (Cıva, Kadmiyum, Krom, Nikel)',
            'kategori' => 'Kimyasal / Toz',
            'saklama_40_yil' => false,
            'dayanak' => 'Kimyasal Maddelerle Çalışmalarda İSG Yön. m.12',
        ],
        'kaynak_dumani' => [
            'ad' => 'Kaynak Dumanı & Gazları',
            'kategori' => 'Kimyasal / Toz',
            'saklama_40_yil' => false,
            'dayanak' => 'Tozla Mücadele Yön. & Kimyasal Maddeler Yön.',
        ],
        'biyolojik' => [
            'ad' => 'Biyolojik Etkenler / Kan & Vücut Sıvısı / Tıbbi Atık',
            'kategori' => 'Biyolojik',
            'saklama_40_yil' => true,
            'dayanak' => 'Biyolojik Etkenlere Maruziyet Risklerinin Önlenmesi Yön. m.16 (Grup 3/4 kalıcı etken: 40 yıl)',
        ],
        'gida_temas' => [
            'ad' => 'Gıda Üretimi / Hazırlama & Temas',
            'kategori' => 'Biyolojik',
            'saklama_40_yil' => false,
            'dayanak' => 'Hijyen Eğitimi Yönetmeliği (05.07.2013/28698 RG — portör mülga, hijyen belgesi & hekim taraması)',
        ],
        'ekranli_arac' => [
            'ad' => 'Ekranlı Araçlarla Çalışma',
            'kategori' => 'Ergonomik / Görev',
            'saklama_40_yil' => false,
            'dayanak' => 'Ekranlı Araçlarla Çalışmalarda İSG Yönetmeliği m.9',
        ],
        'yuksekte_calisma' => [
            'ad' => 'Yüksekte Çalışma (≥ 1,8 m / Denge & Vertigo)',
            'kategori' => 'Ergonomik / Görev',
            'saklama_40_yil' => false,
            'dayanak' => 'Yapı İşlerinde İSG Yön. & 6331 m.15 (Denge, nöroloji, kardiyoloji, görme uygunluğu)',
        ],
        'kapali_alan' => [
            'ad' => 'Kapalı / Kısıtlı Alan & Solunum Cihazı (SCBA)',
            'kategori' => 'Ergonomik / Görev',
            'saklama_40_yil' => false,
            'dayanak' => '6331 m.15 (Kardiyopulmoner uygunluk, SFT, EKG, klostrofobi değerlendirmesi)',
        ],
        'elektrik_yg' => [
            'ad' => 'Elektrik & Yüksek Gerilim Çalışması',
            'kategori' => 'Ergonomik / Görev',
            'saklama_40_yil' => false,
            'dayanak' => 'Elektrik Kuvvetli Akım Tesisleri Yön. & 6331 m.15 (EKG, renk körlüğü, nöroloji)',
        ],
        'arac_is_makinesi' => [
            'ad' => 'Araç Sürücülüğü / Forklift / Vinç / İş Makinesi',
            'kategori' => 'Ergonomik / Görev',
            'saklama_40_yil' => false,
            'dayanak' => 'Karayolları Trafik Yön. & 6331 m.15 (Psikoteknik, görme, işitme, refleks)',
        ],
        'elle_tasima_ergonomi' => [
            'ad' => 'Elle Yük Taşıma & Tekrarlayıcı Ergonomik Yük',
            'kategori' => 'Ergonomik / Görev',
            'saklama_40_yil' => false,
            'dayanak' => 'Elle Taşıma İşleri Yönetmeliği & 6331 m.15',
        ],
        'iyonlastirici_radyasyon' => [
            'ad' => 'İyonlaştırıcı Radyasyon',
            'kategori' => 'Fiziksel',
            'saklama_40_yil' => true,
            'dayanak' => 'Radyasyon Güvenliği Yönetmeliği (En az 30–40 yıl tıbbi kayıt saklama)',
        ],
        'termal_konfor' => [
            'ad' => 'Aşırı Sıcak / Soğuk Ortam & Gece Postası',
            'kategori' => 'Fiziksel',
            'saklama_40_yil' => false,
            'dayanak' => 'Postalar Halinde İşçi Çalıştırlarak Yürütülen İşlerde Yön. m.7 (Gece çalışanı: en geç 2 yılda bir)',
        ],
    ];

    /** 6 Özel Politika / Hassas Grup */
    public const OZEL_GRUPLAR = [
        'genc_calisan' => [
            'ad' => 'Çocuk / Genç Çalışan (<18 Yaş)',
            'periyot_ay' => 6,
            'saklama_40_yil' => false,
            'not' => 'En geç 6 ayda bir periyodik muayene zorunludur; ağır ve tehlikeli işlerde çalıştırılmaz.',
            'dayanak' => 'İşyeri Hekimi Yön. m.9/2-c & Çocuk ve Genç İşçilerin Çalıştırılma Usul ve Esasları Yön.',
        ],
        'gebe_emziren' => [
            'ad' => 'Gebe veya Emziren Çalışan',
            'periyot_ay' => 6,
            'saklama_40_yil' => false,
            'not' => 'En geç 6 ayda bir muayene; gece postası, iyonlaştırıcı radyasyon, kurşun ve kanserojen maruziyet kısıtı uygulanır.',
            'dayanak' => 'Gebe veya Emziren Kadınların Çalıştırılma Şartlarıyla İlgili Yön. & İşyeri Hekimi Yön. m.9/2-c',
        ],
        'engelli' => [
            'ad' => 'Engelli Çalışan',
            'periyot_ay' => 6,
            'saklama_40_yil' => false,
            'not' => 'En geç 6 ayda bir sağlık gözetimi ve çalışma ortamı ergonomik uygunluk kontrolü yapılır.',
            'dayanak' => '6331 m.10/1-ç & İşyeri Hekimi Yön. m.9/2-c',
        ],
        'kronik_hastalik' => [
            'ad' => 'Kronik Hastalık / Düzenli İlaç Kullanımı',
            'periyot_ay' => 6,
            'saklama_40_yil' => false,
            'not' => 'Yüksekte çalışma, araç kullanımı ve sıcak ortam görevleri hekim tarafından şartlı değerlendirilir.',
            'dayanak' => '6331 m.15 & İşyeri Hekimi Yön. m.9/2-c (hekim kararıyla sıklaştırılmış periyot)',
        ],
        'meslek_hastaligi_suphesi' => [
            'ad' => 'Meslek Hastalığı Şüphesi / Tanılı Çalışan',
            'periyot_ay' => 6,
            'saklama_40_yil' => true,
            'not' => 'Yetkili meslek hastalıkları hastanesine sevk, hedef organ biyolojik izlemi ve 40 yıl kayıt saklama uygulanır.',
            'dayanak' => '6331 m.14–15 & RG 20.01.2022 / 31725 (Meslek Hastalıkları Sevk & Gözetim Esasları)',
        ],
        'uzun_devamsizlik' => [
            'ad' => 'Uzun Süreli Hastalık / İş Kazası Sonrası İşe Dönüş',
            'periyot_ay' => null,
            'saklama_40_yil' => false,
            'not' => 'İş kazası, meslek hastalığı veya sağlık nedeniyle tekrarlanan işten uzaklaşmalarda işe dönüş muayenesi zorunludur.',
            'dayanak' => '6331 sayılı Kanun m.15/1-c (İşe Dönüş Muayenesi)',
        ],
    ];

    /** 17 Tıbbi Tetkik Başlığı + MEHSE `saglik_tetkik.turleri` eşleşme anahtarı */
    public const TETKIKLER = [
        'ek2_fizik_muayene' => [
            'ad' => 'EK-2 Fizik Muayene & Mesleki Anamnez',
            'takip_anahtari' => 'periyodik',
            'varsayilan_periyot_ay' => null, // tehlike sınıfına göre 12/36/60
            'aciklama' => 'Tüm çalışanlarda işe giriş ve tehlike sınıfına göre periyodik fizik muayene.',
            'dayanak' => '6331 m.15 · İşyeri Hekimi Yön. EK-2',
        ],
        'ise_donus_muayenesi' => [
            'ad' => 'İşe Dönüş Muayenesi',
            'takip_anahtari' => 'ise_donus',
            'varsayilan_periyot_ay' => null,
            'aciklama' => 'İş kazası, meslek hastalığı veya uzun süreli sağlık istirahati sonrası işe dönüş değerlendirmesi.',
            'dayanak' => '6331 m.15/1-c',
        ],
        'odyometri' => [
            'ad' => 'İşitme Testi (Odyometri)',
            'takip_anahtari' => 'odyometri',
            'varsayilan_periyot_ay' => 12,
            'aciklama' => 'Gürültülü ortamlar (≥80 dB(A) hak, ≥85 dB(A) zorunlu) ve araç/makine operatörleri.',
            'dayanak' => 'Gürültü Yön. m.13 · RG 20.01.2022/31725',
        ],
        'sft' => [
            'ad' => 'Solunum Fonksiyon Testi (SFT / Spirometri)',
            'takip_anahtari' => 'sft',
            'varsayilan_periyot_ay' => 12,
            'aciklama' => 'Toz, asbest, kaynak dumanı, çözücü, kapalı alan/SCBA çalışanları.',
            'dayanak' => 'Tozla Mücadele Yön. · Asbest Yön. · RG 20.01.2022/31725',
        ],
        'akciger_ilo' => [
            'ad' => 'PA Akciğer Grafisi (ILO Pnömokonyoz Okuması)',
            'takip_anahtari' => 'akciger_grafisi',
            'varsayilan_periyot_ay' => 24,
            'aciklama' => 'Silika, asbest, ağır toz ve kaynak dumanı maruziyetinde ILO standartlı grafi.',
            'dayanak' => 'Tozla Mücadele Yön. m.10 · Asbest Yön. m.16',
        ],
        'hemogram_biyokimya' => [
            'ad' => 'Hemogram + Karaciğer (ALT/AST) & Böbrek (Üre/Kreatinin)',
            'takip_anahtari' => 'kan_tahlili',
            'varsayilan_periyot_ay' => 12,
            'aciklama' => 'Kimyasal, benzen/çözücü, kanserojen, ağır metal ve radyasyon maruziyetinde hematolojik/organ taraması.',
            'dayanak' => 'Kimyasal Maddeler Yön. m.12 · Kanserojen/Mutajen Yön. m.16',
        ],
        'kan_kursunu' => [
            'ad' => 'Kan Kurşunu & Biyolojik İzleme (µg/dL)',
            'takip_anahtari' => 'kan_kursunu',
            'varsayilan_periyot_ay' => 6,
            'aciklama' => 'Kurşun maruziyetinde kan kurşunu düzeyi (40 µg/100 ml üzeri tıbbi gözetim, 70 µg/100 ml sınır).',
            'dayanak' => 'Kimyasal Maddeler Yön. EK-II (RG 20.01.2022/31725)',
        ],
        'tam_idrar' => [
            'ad' => 'Tam İdrar Tahlili & Biyolojik Metabolit Taraması',
            'takip_anahtari' => 'idrar_tahlili',
            'varsayilan_periyot_ay' => 12,
            'aciklama' => 'Çözücü (hippurik asit/fenol), ağır metal (idrar kadmiyum/cıva) ve kimyasal maruziyet izlemi.',
            'dayanak' => 'Kimyasal Maddeler Yön. m.12',
        ],
        'ekg_kardiyoloji' => [
            'ad' => 'EKG & Kardiyovasküler Değerlendirme',
            'takip_anahtari' => 'periyodik',
            'varsayilan_periyot_ay' => 12,
            'aciklama' => 'Yüksekte çalışma, elektrik/YG, kapalı alan, aşırı sıcak/gece postası ve kronik hastalık grupları.',
            'dayanak' => '6331 m.15 · İşyeri Hekimi Yön. EK-2',
        ],
        'goz_gorme' => [
            'ad' => 'Göz Muayenesi (Görme Keskinliği & Renk Görme)',
            'takip_anahtari' => 'goz',
            'varsayilan_periyot_ay' => 12,
            'aciklama' => 'Ekranlı araç, elektrik (renk körlüğü), araç/vinç operatörü, yüksekte çalışma ve kaynak işleri.',
            'dayanak' => 'Ekranlı Araçlar Yön. m.9 · 6331 m.15',
        ],
        'norolojik_denge' => [
            'ad' => 'Nörolojik Muayene & Denge / Vertigo Taraması',
            'takip_anahtari' => 'periyodik',
            'varsayilan_periyot_ay' => 12,
            'aciklama' => 'Yüksekte çalışma, titreşim (nöropati), elektrik, kurşun/çözücü nörotoksisite taraması.',
            'dayanak' => '6331 m.15 · Titreşim Yön. m.12',
        ],
        'kas_iskelet' => [
            'ad' => 'Kas-İskelet Sistemi & Periferik Vasküler Muayene',
            'takip_anahtari' => 'periyodik',
            'varsayilan_periyot_ay' => 12,
            'aciklama' => 'Elle yük taşıma, el-kol titreşimi (Raynaud/beyaz parmak), ekranlı araç ve engelli uyum takibi.',
            'dayanak' => 'Elle Taşıma Yön. · Titreşim Yön. m.12',
        ],
        'psikoteknik' => [
            'ad' => 'Psikoteknik Değerlendirme',
            'takip_anahtari' => 'psikoteknik',
            'varsayilan_periyot_ay' => 60,
            'aciklama' => 'Ticari araç sürücüleri, forklift, vinç ve iş makinesi operatörleri (5 yılda bir).',
            'dayanak' => 'Karayolları Taşıma Yön. & 6331 m.15',
        ],
        'dermatoloji' => [
            'ad' => 'Dermatolojik Muayene (Mesleki Kontakt Dermatit)',
            'takip_anahtari' => 'periyodik',
            'varsayilan_periyot_ay' => 12,
            'aciklama' => 'Çözücü, ağır metal (krom/nikel), kanserojen kimyasallar ve gıda temaslı çalışanlar.',
            'dayanak' => 'Kimyasal Maddeler Yön. m.12',
        ],
        'hepatit_seroloji' => [
            'ad' => 'Hepatit B/C Tarama & Bağışıklama (Anti-HBs)',
            'takip_anahtari' => 'hepatit',
            'varsayilan_periyot_ay' => 12,
            'aciklama' => 'Biyolojik etken, sağlık/revir, atık ve kan/vücut sıvısı temas riski olan personel.',
            'dayanak' => 'Biyolojik Etkenler Yön. m.16',
        ],
        'tetanoz_asi' => [
            'ad' => 'Tetanoz Aşısı & Bağışıklama Takibi',
            'takip_anahtari' => 'tetanoz',
            'varsayilan_periyot_ay' => 120,
            'aciklama' => 'Metal, inşaat, atık, tarım ve kesici/delici yaralanma riski yüksek işlerde (10 yılda bir rapel).',
            'dayanak' => 'Biyolojik Etkenler Yön. & 6331 m.15',
        ],
        'hijyen_gida' => [
            'ad' => 'Hijyen Eğitimi & Gıda Sağlık Taraması',
            'takip_anahtari' => 'portor',
            'varsayilan_periyot_ay' => 6,
            'aciklama' => 'Gıda üretimi/servisi çalışanlarında enfeksiyon taraması ve MEB onaylı hijyen belgesi kontrolü.',
            'dayanak' => 'Hijyen Eğitimi Yönetmeliği (05.07.2013/28698 RG)',
        ],
    ];

    /**
     * Maruziyet → Tetkik kuralları:
     * [tetkik_kodu => ['ise_giris' => bool, 'periyodik' => bool, 'ayrilis' => bool, 'periyot_ay' => ?int]]
     */
    private const MARUZIYET_KURALLARI = [
        'gurultu' => [
            'odyometri' => ['ise_giris' => true, 'periyodik' => true, 'ayrilis' => true, 'periyot_ay' => 12],
        ],
        'titresim_el_kol' => [
            'kas_iskelet' => ['ise_giris' => true, 'periyodik' => true, 'ayrilis' => true, 'periyot_ay' => 12],
            'norolojik_denge' => ['ise_giris' => true, 'periyodik' => true, 'ayrilis' => false, 'periyot_ay' => 12],
        ],
        'toz_silika' => [
            'sft' => ['ise_giris' => true, 'periyodik' => true, 'ayrilis' => true, 'periyot_ay' => 12],
            'akciger_ilo' => ['ise_giris' => true, 'periyodik' => true, 'ayrilis' => true, 'periyot_ay' => 24],
        ],
        'asbest' => [
            'sft' => ['ise_giris' => true, 'periyodik' => true, 'ayrilis' => true, 'periyot_ay' => 12],
            'akciger_ilo' => ['ise_giris' => true, 'periyodik' => true, 'ayrilis' => true, 'periyot_ay' => 24],
        ],
        'kanserojen_mutajen' => [
            'hemogram_biyokimya' => ['ise_giris' => true, 'periyodik' => true, 'ayrilis' => true, 'periyot_ay' => 6],
            'tam_idrar' => ['ise_giris' => true, 'periyodik' => true, 'ayrilis' => true, 'periyot_ay' => 12],
            'dermatoloji' => ['ise_giris' => true, 'periyodik' => true, 'ayrilis' => false, 'periyot_ay' => 12],
        ],
        'kursun' => [
            'kan_kursunu' => ['ise_giris' => true, 'periyodik' => true, 'ayrilis' => true, 'periyot_ay' => 6],
            'hemogram_biyokimya' => ['ise_giris' => true, 'periyodik' => true, 'ayrilis' => true, 'periyot_ay' => 6],
            'tam_idrar' => ['ise_giris' => true, 'periyodik' => true, 'ayrilis' => false, 'periyot_ay' => 12],
            'norolojik_denge' => ['ise_giris' => false, 'periyodik' => true, 'ayrilis' => true, 'periyot_ay' => 12],
        ],
        'cozucu_benzen' => [
            'hemogram_biyokimya' => ['ise_giris' => true, 'periyodik' => true, 'ayrilis' => true, 'periyot_ay' => 6],
            'tam_idrar' => ['ise_giris' => true, 'periyodik' => true, 'ayrilis' => true, 'periyot_ay' => 12],
            'sft' => ['ise_giris' => true, 'periyodik' => true, 'ayrilis' => false, 'periyot_ay' => 12],
            'dermatoloji' => ['ise_giris' => false, 'periyodik' => true, 'ayrilis' => false, 'periyot_ay' => 12],
        ],
        'agir_metal' => [
            'hemogram_biyokimya' => ['ise_giris' => true, 'periyodik' => true, 'ayrilis' => true, 'periyot_ay' => 12],
            'tam_idrar' => ['ise_giris' => true, 'periyodik' => true, 'ayrilis' => true, 'periyot_ay' => 12],
            'dermatoloji' => ['ise_giris' => true, 'periyodik' => true, 'ayrilis' => false, 'periyot_ay' => 12],
        ],
        'kaynak_dumani' => [
            'sft' => ['ise_giris' => true, 'periyodik' => true, 'ayrilis' => true, 'periyot_ay' => 12],
            'akciger_ilo' => ['ise_giris' => true, 'periyodik' => true, 'ayrilis' => false, 'periyot_ay' => 24],
            'goz_gorme' => ['ise_giris' => true, 'periyodik' => true, 'ayrilis' => false, 'periyot_ay' => 12],
            'tetanoz_asi' => ['ise_giris' => true, 'periyodik' => true, 'ayrilis' => false, 'periyot_ay' => 120],
        ],
        'biyolojik' => [
            'hepatit_seroloji' => ['ise_giris' => true, 'periyodik' => true, 'ayrilis' => true, 'periyot_ay' => 12],
            'tetanoz_asi' => ['ise_giris' => true, 'periyodik' => true, 'ayrilis' => false, 'periyot_ay' => 120],
            'hemogram_biyokimya' => ['ise_giris' => true, 'periyodik' => true, 'ayrilis' => false, 'periyot_ay' => 12],
        ],
        'gida_temas' => [
            'hijyen_gida' => ['ise_giris' => true, 'periyodik' => true, 'ayrilis' => false, 'periyot_ay' => 6],
            'dermatoloji' => ['ise_giris' => true, 'periyodik' => true, 'ayrilis' => false, 'periyot_ay' => 12],
        ],
        'ekranli_arac' => [
            'goz_gorme' => ['ise_giris' => true, 'periyodik' => true, 'ayrilis' => false, 'periyot_ay' => 24],
            'kas_iskelet' => ['ise_giris' => false, 'periyodik' => true, 'ayrilis' => false, 'periyot_ay' => 24],
        ],
        'yuksekte_calisma' => [
            'ekg_kardiyoloji' => ['ise_giris' => true, 'periyodik' => true, 'ayrilis' => false, 'periyot_ay' => 12],
            'norolojik_denge' => ['ise_giris' => true, 'periyodik' => true, 'ayrilis' => false, 'periyot_ay' => 12],
            'goz_gorme' => ['ise_giris' => true, 'periyodik' => true, 'ayrilis' => false, 'periyot_ay' => 12],
            'odyometri' => ['ise_giris' => true, 'periyodik' => true, 'ayrilis' => false, 'periyot_ay' => 12],
        ],
        'kapali_alan' => [
            'sft' => ['ise_giris' => true, 'periyodik' => true, 'ayrilis' => false, 'periyot_ay' => 12],
            'ekg_kardiyoloji' => ['ise_giris' => true, 'periyodik' => true, 'ayrilis' => false, 'periyot_ay' => 12],
            'norolojik_denge' => ['ise_giris' => true, 'periyodik' => true, 'ayrilis' => false, 'periyot_ay' => 12],
        ],
        'elektrik_yg' => [
            'ekg_kardiyoloji' => ['ise_giris' => true, 'periyodik' => true, 'ayrilis' => false, 'periyot_ay' => 12],
            'goz_gorme' => ['ise_giris' => true, 'periyodik' => true, 'ayrilis' => false, 'periyot_ay' => 12],
            'norolojik_denge' => ['ise_giris' => true, 'periyodik' => true, 'ayrilis' => false, 'periyot_ay' => 12],
            'tetanoz_asi' => ['ise_giris' => true, 'periyodik' => true, 'ayrilis' => false, 'periyot_ay' => 120],
        ],
        'arac_is_makinesi' => [
            'psikoteknik' => ['ise_giris' => true, 'periyodik' => true, 'ayrilis' => false, 'periyot_ay' => 60],
            'goz_gorme' => ['ise_giris' => true, 'periyodik' => true, 'ayrilis' => false, 'periyot_ay' => 12],
            'odyometri' => ['ise_giris' => true, 'periyodik' => true, 'ayrilis' => false, 'periyot_ay' => 24],
            'ekg_kardiyoloji' => ['ise_giris' => true, 'periyodik' => true, 'ayrilis' => false, 'periyot_ay' => 12],
        ],
        'elle_tasima_ergonomi' => [
            'kas_iskelet' => ['ise_giris' => true, 'periyodik' => true, 'ayrilis' => false, 'periyot_ay' => 12],
        ],
        'iyonlastirici_radyasyon' => [
            'hemogram_biyokimya' => ['ise_giris' => true, 'periyodik' => true, 'ayrilis' => true, 'periyot_ay' => 12],
            'goz_gorme' => ['ise_giris' => true, 'periyodik' => true, 'ayrilis' => true, 'periyot_ay' => 12],
            'dermatoloji' => ['ise_giris' => true, 'periyodik' => true, 'ayrilis' => false, 'periyot_ay' => 12],
        ],
        'termal_konfor' => [
            'ekg_kardiyoloji' => ['ise_giris' => true, 'periyodik' => true, 'ayrilis' => false, 'periyot_ay' => 12],
            'hemogram_biyokimya' => ['ise_giris' => false, 'periyodik' => true, 'ayrilis' => false, 'periyot_ay' => 24],
        ],
    ];

    /**
     * Seçilen tehlike sınıfı, maruziyetler ve özel gruplara göre tam gereklilik matrisini üretir.
     *
     * @param  array<int, string>  $maruziyetKodlari
     * @param  array<int, string>  $ozelGrupKodlari
     * @return array{
     *     tehlike_sinifi: string,
     *     temel_muayene_ay: int,
     *     etkin_muayene_ay: int,
     *     saklama_yil: int,
     *     saklama_40_yil_sebepleri: array<int, string>,
     *     secili_maruziyetler: array<int, array<string, mixed>>,
     *     secili_ozel_gruplar: array<int, array<string, mixed>>,
     *     tetkikler: array<int, array<string, mixed>>,
     *     ozel_uyarilar: array<int, string>,
     *     mevzuat_dayanaklari: array<int, string>,
     *     kvkk_notu: string
     * }
     */
    public static function analizEt(
        ?string $tehlikeSinifi,
        array $maruziyetKodlari = [],
        array $ozelGrupKodlari = [],
    ): array {
        $sinif = in_array($tehlikeSinifi, ['cok_tehlikeli', 'tehlikeli', 'az_tehlikeli'], true)
            ? $tehlikeSinifi
            : 'tehlikeli';

        $temelAy = match ($sinif) {
            'cok_tehlikeli' => 12,
            'tehlikeli' => 36,
            default => 60,
        };

        $maruziyetler = array_values(array_unique(array_filter(
            $maruziyetKodlari,
            fn ($k) => is_string($k) && array_key_exists($k, self::MARUZIYETLER),
        )));

        $ozelGruplar = array_values(array_unique(array_filter(
            $ozelGrupKodlari,
            fn ($k) => is_string($k) && array_key_exists($k, self::OZEL_GRUPLAR),
        )));

        // Etkin genel muayene periyodu (özel gruplar veya gece postası kısaltabilir)
        $etkinAy = $temelAy;
        $ozelUyarilar = [];
        $saklama40Sebepleri = [];
        $dayanaklar = [
            '6331 sayılı İş Sağlığı ve Güvenliği Kanunu m.15 (Sağlık Gözetimi)',
            'İşyeri Hekimi ve Diğer Sağlık Personelinin Görev, Yetki, Sorumluluk ve Eğitimleri Hk. Yön. m.9/2-c & EK-2',
            'RG 20.01.2022 / 31725 — İş Sağlığı ve Güvenliği Sağlık Gözetimi & Tetkik Esasları',
        ];

        if (in_array('termal_konfor', $maruziyetler, true) && $etkinAy > 24) {
            $etkinAy = 24;
            $ozelUyarilar[] = 'Gece postası / termal konfor nedeniyle periyodik muayene süresi en geç 2 yıla (24 ay) düşürüldü.';
        }

        foreach ($ozelGruplar as $gKod) {
            $g = self::OZEL_GRUPLAR[$gKod];
            if ($g['periyot_ay'] !== null && $g['periyot_ay'] < $etkinAy) {
                $etkinAy = (int) $g['periyot_ay'];
            }
            $ozelUyarilar[] = $g['ad'].': '.$g['not'];
            $dayanaklar[] = $g['dayanak'];
            if ($g['saklama_40_yil']) {
                $saklama40Sebepleri[] = $g['ad'];
            }
        }

        foreach ($maruziyetler as $mKod) {
            $m = self::MARUZIYETLER[$mKod];
            $dayanaklar[] = $m['dayanak'];
            if ($m['saklama_40_yil']) {
                $saklama40Sebepleri[] = $m['ad'];
            }
        }

        // Her zaman EK-2 Fizik Muayene ile başla
        $birlesik = [
            'ek2_fizik_muayene' => [
                'ise_giris' => true,
                'periyodik' => true,
                'ayrilis' => $saklama40Sebepleri !== [],
                'periyot_ay' => $etkinAy,
                'kaynaklar' => ['Temel Yasal Zorunluluk (6331 m.15)'],
            ],
        ];

        // Özel grup kaynaklı ek tetkikler
        if (in_array('uzun_devamsizlik', $ozelGruplar, true)) {
            $birlesik['ise_donus_muayenesi'] = [
                'ise_giris' => false,
                'periyodik' => true,
                'ayrilis' => false,
                'periyot_ay' => null,
                'kaynaklar' => [self::OZEL_GRUPLAR['uzun_devamsizlik']['ad']],
            ];
        }
        if (in_array('kronik_hastalik', $ozelGruplar, true)) {
            static::tetkikBirlestir($birlesik, 'ekg_kardiyoloji', true, true, false, 12, self::OZEL_GRUPLAR['kronik_hastalik']['ad']);
            static::tetkikBirlestir($birlesik, 'hemogram_biyokimya', true, true, false, 12, self::OZEL_GRUPLAR['kronik_hastalik']['ad']);
        }
        if (in_array('engelli', $ozelGruplar, true)) {
            static::tetkikBirlestir($birlesik, 'kas_iskelet', true, true, false, 6, self::OZEL_GRUPLAR['engelli']['ad']);
        }
        if (in_array('meslek_hastaligi_suphesi', $ozelGruplar, true)) {
            static::tetkikBirlestir($birlesik, 'hemogram_biyokimya', true, true, true, 6, self::OZEL_GRUPLAR['meslek_hastaligi_suphesi']['ad']);
            static::tetkikBirlestir($birlesik, 'sft', false, true, true, 6, self::OZEL_GRUPLAR['meslek_hastaligi_suphesi']['ad']);
        }

        // 19 Maruziyet kurallarını tekilleştirerek birleştir (en sık periyodu al)
        foreach ($maruziyetler as $mKod) {
            $mAd = self::MARUZIYETLER[$mKod]['ad'];
            foreach (self::MARUZIYET_KURALLARI[$mKod] ?? [] as $tKod => $kural) {
                static::tetkikBirlestir(
                    $birlesik,
                    $tKod,
                    $kural['ise_giris'],
                    $kural['periyodik'],
                    $kural['ayrilis'],
                    $kural['periyot_ay'],
                    $mAd,
                );
            }
        }

        // Sonuç satırlarını 17 tetkik katalog sırasına göre düzenle
        $tetkikSatirlari = [];
        foreach (self::TETKIKLER as $tKod => $meta) {
            if (! isset($birlesik[$tKod])) {
                continue;
            }
            $b = $birlesik[$tKod];
            $periyotAy = $b['periyot_ay'] ?? $meta['varsayilan_periyot_ay'];

            $tetkikSatirlari[] = [
                'kod' => $tKod,
                'ad' => $meta['ad'],
                'takip_anahtari' => $meta['takip_anahtari'],
                'ise_giris' => (bool) $b['ise_giris'],
                'periyodik' => (bool) $b['periyodik'],
                'ayrilis' => (bool) $b['ayrilis'],
                'periyot_ay' => $periyotAy,
                'periyot_etiket' => static::periyotEtiketi($periyotAy),
                'kaynaklar' => array_values(array_unique($b['kaynaklar'])),
                'aciklama' => $meta['aciklama'],
                'dayanak' => $meta['dayanak'],
            ];
        }

        $saklamaYil = $saklama40Sebepleri !== [] ? 40 : 15;

        return [
            'tehlike_sinifi' => $sinif,
            'temel_muayene_ay' => $temelAy,
            'etkin_muayene_ay' => $etkinAy,
            'saklama_yil' => $saklamaYil,
            'saklama_40_yil_sebepleri' => array_values(array_unique($saklama40Sebepleri)),
            'secili_maruziyetler' => array_map(fn ($k) => ['kod' => $k, ...self::MARUZIYETLER[$k]], $maruziyetler),
            'secili_ozel_gruplar' => array_map(fn ($k) => ['kod' => $k, ...self::OZEL_GRUPLAR[$k]], $ozelGruplar),
            'tetkikler' => $tetkikSatirlari,
            'ozel_uyarilar' => array_values(array_unique($ozelUyarilar)),
            'mevzuat_dayanaklari' => array_values(array_unique($dayanaklar)),
            'kvkk_notu' => '6331 s.K. m.15/5 ve KVKK m.6 gereği bu gereklilik raporu yalnızca işyeri sağlık gözetimi planlaması içindir; bireysel tıbbi tetkik sonuçları ve tanılar yalnızca İşyeri Hekimi tarafından kişisel sağlık dosyasında gizlilikle saklanır.',
        ];
    }

    /** @param array<string, array<string, mixed>> $birlesik */
    private static function tetkikBirlestir(
        array &$birlesik,
        string $kod,
        bool $iseGiris,
        bool $periyodik,
        bool $ayrilis,
        ?int $periyotAy,
        string $kaynak,
    ): void {
        if (! isset($birlesik[$kod])) {
            $birlesik[$kod] = [
                'ise_giris' => $iseGiris,
                'periyodik' => $periyodik,
                'ayrilis' => $ayrilis,
                'periyot_ay' => $periyotAy,
                'kaynaklar' => [$kaynak],
            ];

            return;
        }

        $birlesik[$kod]['ise_giris'] = $birlesik[$kod]['ise_giris'] || $iseGiris;
        $birlesik[$kod]['periyodik'] = $birlesik[$kod]['periyodik'] || $periyodik;
        $birlesik[$kod]['ayrilis'] = $birlesik[$kod]['ayrilis'] || $ayrilis;

        if ($periyotAy !== null) {
            $mevcut = $birlesik[$kod]['periyot_ay'];
            $birlesik[$kod]['periyot_ay'] = $mevcut === null ? $periyotAy : min($mevcut, $periyotAy);
        }

        $birlesik[$kod]['kaynaklar'][] = $kaynak;
    }

    public static function periyotEtiketi(?int $ay): string
    {
        if ($ay === null) {
            return 'Olay / Hekim Kararı';
        }
        if ($ay < 12) {
            return $ay.' ayda bir';
        }
        if ($ay % 12 === 0) {
            $yil = (int) ($ay / 12);

            return $yil === 1 ? 'Yılda 1 kez (12 ay)' : $yil.' yılda 1 kez ('.$ay.' ay)';
        }

        return $ay.' ayda bir';
    }
}
