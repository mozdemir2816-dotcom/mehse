<?php

namespace App\Support;

/**
 * İş Hijyeni / Ortam Ölçümleri Hesaplama ve Değerlendirme Motoru.
 *
 * 7 temel iş hijyeni kategorisinde Türk İSG mevzuatı ve TS EN / ISO standartlarına
 * göre hesaplama, eşik kontrolü, çoklu kimyasal sinerji (∑ Ci/OELi), görsel eşik
 * ölçeği, kategori bazlı önlem önerileri ve otomatik değerlendirme görüşü üretir.
 */
class OrtamOlcumHesapMotoru
{
    /** @return array<string, array{ad: string, kisaltma: string, grup: string, mevzuat: string}> */
    public static function kategoriler(): array
    {
        return [
            'gurultu' => [
                'ad' => 'Gürültü (LEX,8h / Tepe dB(C))',
                'kisaltma' => 'Gürültü',
                'grup' => 'Fiziksel Etkenler',
                'mevzuat' => 'Çalışanların Gürültü ile İlgili Risklerden Korunmalarına Dair Yönetmelik m.5 (TS EN ISO 9612)',
            ],
            'titresim' => [
                'ad' => 'Titreşim (El-Kol / Tüm Vücut A(8))',
                'kisaltma' => 'Titreşim',
                'grup' => 'Fiziksel Etkenler',
                'mevzuat' => 'Çalışanların Titreşimle İlgili Risklerden Korunmalarına Dair Yönetmelik m.5',
            ],
            'toz' => [
                'ad' => 'Toz (Solunabilir / Toplam / Asbest)',
                'kisaltma' => 'Toz',
                'grup' => 'Toz Maruziyeti',
                'mevzuat' => 'Tozla Mücadele Yönetmeliği EK-1; Kanserojen/Mutajen Yön. EK-2; Asbest Yön. m.11',
            ],
            'kimyasal' => [
                'ad' => 'Kimyasal Buhar & Gaz (TWA 8s / STEL 15dk)',
                'kisaltma' => 'Kimyasal',
                'grup' => 'Kimyasal Maruziyet',
                'mevzuat' => 'Kimyasal Maddelerle Çalışmalarda İSG Yönetmeliği EK-1 (RG 20.10.2023/32345)',
            ],
            'aydinlatma' => [
                'ad' => 'Aydınlatma Şiddeti (TS EN 12464-1)',
                'kisaltma' => 'Aydınlatma',
                'grup' => 'Fiziksel Etkenler',
                'mevzuat' => 'TS EN 12464-1 İş Yerlerinin Aydınlatılması',
            ],
            'wbgt' => [
                'ad' => 'Sıcak Ortam — WBGT (TS EN ISO 7243)',
                'kisaltma' => 'Sıcak Ortam (WBGT)',
                'grup' => 'Fiziksel Etkenler',
                'mevzuat' => 'TS EN ISO 7243 Sıcak Ortamlar — WBGT İndeksi',
            ],
            'pmv' => [
                'ad' => 'Termal Konfor — PMV / PPD (TS EN ISO 7730)',
                'kisaltma' => 'Termal Konfor (PMV)',
                'grup' => 'Fiziksel Etkenler',
                'mevzuat' => 'TS EN ISO 7730 Termal Çevrenin Ergonomisi (PMV / PPD)',
            ],
        ];
    }

    /** @return array<string, array{etiket: string, aciklama: string, uyari: ?string, renk: string}> */
    public static function labYetkiSecenekleri(): array
    {
        return [
            'evet' => [
                'etiket' => 'Evet — İSGÜM / TÜRKAK Yeterlik veya Ön Yeterlik Belgesi Var',
                'aciklama' => 'Ölçüm yetkilendirilmiş iş hijyeni laboratuvarı tarafından yapılmıştır.',
                'uyari' => null,
                'renk' => '#15803d',
            ],
            'bilmiyorum' => [
                'etiket' => 'Bilmiyorum — Laboratuvardan Belge Doğrulaması Bekleniyor',
                'aciklama' => 'İş Hijyeni Ölçüm Yön. (RG 27.01.2023/32086) gereği laboratuvarın yeterlik belgesi kontrol edilmelidir.',
                'uyari' => 'Belgeyi laboratuvardan isteyin. Yetkisiz laboratuvarın ölçümü yasal olarak geçerli sayılmaz.',
                'renk' => '#b45309',
            ],
            'hayir' => [
                'etiket' => 'Hayır — Yeterlik / Ön Yeterlik Belgesi Yok',
                'aciklama' => 'Yetkisiz kurum ölçümleri mevzuat kapsamında geçersizdir.',
                'uyari' => 'UYARI: Laboratuvarın İSGÜM yeterlik veya ön yeterlik belgesi bulunmamaktadır. RG 27.01.2023/32086 uyarınca bu ölçüm geçerli sayılmaz; yetkili bir laboratuvara yeniden yaptırılmalıdır.',
                'renk' => '#b91c1c',
            ],
        ];
    }

    /** 18 Mevzuat Toz Şablonu (Tozla Mücadele Yön. EK-1 + Kanserojen EK-2 + Asbest Yön.). */
    public static function tozKatalogu(): array
    {
        return [
            'inert_solunabilir' => ['ad' => 'Genel Toz — Solunabilir (İnert)', 'sinir' => 5.0, 'birim' => 'mg/m³', 'kanserojen' => false, 'mevzuat' => 'Tozla Mücadele Yön. EK-1'],
            'inert_toplam' => ['ad' => 'Genel Toz — Toplam (İnert)', 'sinir' => 15.0, 'birim' => 'mg/m³', 'kanserojen' => false, 'mevzuat' => 'Tozla Mücadele Yön. EK-1'],
            'portland_cimento' => ['ad' => 'Portland Çimentosu (Solunabilir)', 'sinir' => 5.0, 'birim' => 'mg/m³', 'kanserojen' => false, 'mevzuat' => 'Tozla Mücadele Yön. EK-1'],
            'mermer_kirec' => ['ad' => 'Mermer / Kireç Taşı (Kalsiyum Karbonat)', 'sinir' => 5.0, 'birim' => 'mg/m³', 'kanserojen' => false, 'mevzuat' => 'Tozla Mücadele Yön. EK-1'],
            'alci_jips' => ['ad' => 'Alçı (Jips — Kalsiyum Sülfat)', 'sinir' => 5.0, 'birim' => 'mg/m³', 'kanserojen' => false, 'mevzuat' => 'Tozla Mücadele Yön. EK-1'],
            'kuvars' => ['ad' => 'Kristal Silika — Kuvars (Solunabilir)', 'sinir' => 0.1, 'birim' => 'mg/m³', 'kanserojen' => true, 'mevzuat' => 'Kanserojen/Mutajen Yön. EK-2 (0,1 mg/m³)'],
            'kristobalit' => ['ad' => 'Kristobalit / Tridimit İçeren Toz', 'sinir' => 0.1, 'birim' => 'mg/m³', 'kanserojen' => true, 'mevzuat' => 'Kanserojen/Mutajen Yön. EK-2 (0,1 mg/m³)'],
            'komur' => ['ad' => 'Kömür Tozu (Solunabilir)', 'sinir' => 2.0, 'birim' => 'mg/m³', 'kanserojen' => false, 'mevzuat' => 'Tozla Mücadele Yön. EK-1'],
            'aluminyum' => ['ad' => 'Alüminyum Tozu (Solunabilir)', 'sinir' => 5.0, 'birim' => 'mg/m³', 'kanserojen' => false, 'mevzuat' => 'Tozla Mücadele Yön. EK-1'],
            'demir_oksit' => ['ad' => 'Demir Oksit Tozu / Dumanı', 'sinir' => 5.0, 'birim' => 'mg/m³', 'kanserojen' => false, 'mevzuat' => 'Tozla Mücadele Yön. EK-1'],
            'grafit' => ['ad' => 'Grafit Tozu (Solunabilir)', 'sinir' => 2.0, 'birim' => 'mg/m³', 'kanserojen' => false, 'mevzuat' => 'Tozla Mücadele Yön. EK-1'],
            'bakir' => ['ad' => 'Bakır Tozu ve Buğusu', 'sinir' => 1.0, 'birim' => 'mg/m³', 'kanserojen' => false, 'mevzuat' => 'Tozla Mücadele Yön. EK-1'],
            'seluloz' => ['ad' => 'Selüloz / Kâğıt Tozu (Solunabilir)', 'sinir' => 5.0, 'birim' => 'mg/m³', 'kanserojen' => false, 'mevzuat' => 'Tozla Mücadele Yön. EK-1'],
            'sert_agac' => ['ad' => 'Sert Ağaç Tozu (Kanserojen)', 'sinir' => 2.0, 'birim' => 'mg/m³', 'kanserojen' => true, 'mevzuat' => 'Kanserojen/Mutajen Yön. EK-2'],
            'pamuk_circir' => ['ad' => 'Pamuk Tozu — Çırçır ve İplik', 'sinir' => 0.2, 'birim' => 'mg/m³', 'kanserojen' => false, 'mevzuat' => 'Tozla Mücadele Yön. EK-1'],
            'pamuk_dokuma' => ['ad' => 'Pamuk Tozu — Dokuma', 'sinir' => 0.75, 'birim' => 'mg/m³', 'kanserojen' => false, 'mevzuat' => 'Tozla Mücadele Yön. EK-1'],
            'pamuk_konfeksiyon' => ['ad' => 'Pamuk Tozu — Konfeksiyon', 'sinir' => 0.5, 'birim' => 'mg/m³', 'kanserojen' => false, 'mevzuat' => 'Tozla Mücadele Yön. EK-1'],
            'mineral_yun' => ['ad' => 'Taş, Cam, Cüruf Yünü Lifleri', 'sinir' => 5.0, 'birim' => 'mg/m³', 'kanserojen' => false, 'mevzuat' => 'Tozla Mücadele Yön. EK-1'],
            'asbest' => ['ad' => 'Asbest Lifleri (Kanserojen)', 'sinir' => 0.1, 'birim' => 'lif/cm³', 'kanserojen' => true, 'mevzuat' => 'Asbestle Çalışmalarda İSG Yön. m.11 (0,1 lif/cm³)'],
        ];
    }

    /** 34 Kimyasal Buhar & Gaz Kataloğu (Kimyasal Maddeler Yön. EK-1 — RG 20.10.2023/32345 + Kanserojen EK-2). */
    public static function kimyasalKatalogu(): array
    {
        return [
            'amonyak' => ['ad' => 'Amonyak', 'twa_mg' => 14.0, 'twa_ppm' => 20.0, 'stel_mg' => 36.0, 'stel_ppm' => 50.0, 'kanserojen' => false],
            'asetik_asit' => ['ad' => 'Asetik Asit', 'twa_mg' => 25.0, 'twa_ppm' => 10.0, 'stel_mg' => 50.0, 'stel_ppm' => 20.0, 'kanserojen' => false],
            'aseton' => ['ad' => 'Aseton', 'twa_mg' => 1210.0, 'twa_ppm' => 500.0, 'stel_mg' => null, 'stel_ppm' => null, 'kanserojen' => false],
            'azot_monoksit' => ['ad' => 'Azot Monoksit (NO)', 'twa_mg' => 2.5, 'twa_ppm' => 2.0, 'stel_mg' => null, 'stel_ppm' => null, 'kanserojen' => false],
            'azot_dioksit' => ['ad' => 'Azot Dioksit (NO₂)', 'twa_mg' => 0.96, 'twa_ppm' => 0.5, 'stel_mg' => 1.91, 'stel_ppm' => 1.0, 'kanserojen' => false],
            'benzen' => ['ad' => 'Benzen (Kanserojen)', 'twa_mg' => 3.25, 'twa_ppm' => 1.0, 'stel_mg' => null, 'stel_ppm' => null, 'kanserojen' => true],
            'mek' => ['ad' => '2-Bütanon (MEK)', 'twa_mg' => 600.0, 'twa_ppm' => 200.0, 'stel_mg' => 900.0, 'stel_ppm' => 300.0, 'kanserojen' => false],
            'butil_asetat' => ['ad' => 'n-Bütil Asetat', 'twa_mg' => 241.0, 'twa_ppm' => 50.0, 'stel_mg' => 723.0, 'stel_ppm' => 150.0, 'kanserojen' => false],
            'civa' => ['ad' => 'Cıva Buharı ve İnorganik Bileşikleri', 'twa_mg' => 0.02, 'twa_ppm' => null, 'stel_mg' => null, 'stel_ppm' => null, 'kanserojen' => false],
            'etil_asetat' => ['ad' => 'Etil Asetat', 'twa_mg' => 734.0, 'twa_ppm' => 200.0, 'stel_mg' => 1468.0, 'stel_ppm' => 400.0, 'kanserojen' => false],
            'etilbenzen' => ['ad' => 'Etilbenzen', 'twa_mg' => 442.0, 'twa_ppm' => 100.0, 'stel_mg' => 884.0, 'stel_ppm' => 200.0, 'kanserojen' => false],
            'fenol' => ['ad' => 'Fenol', 'twa_mg' => 8.0, 'twa_ppm' => 2.0, 'stel_mg' => 16.0, 'stel_ppm' => 4.0, 'kanserojen' => false],
            'formik_asit' => ['ad' => 'Formik Asit', 'twa_mg' => 9.0, 'twa_ppm' => 5.0, 'stel_mg' => null, 'stel_ppm' => null, 'kanserojen' => false],
            'fosforik_asit' => ['ad' => 'Fosforik Asit', 'twa_mg' => 1.0, 'twa_ppm' => null, 'stel_mg' => 2.0, 'stel_ppm' => null, 'kanserojen' => false],
            'n_hekzan' => ['ad' => 'n-Hekzan', 'twa_mg' => 72.0, 'twa_ppm' => 20.0, 'stel_mg' => null, 'stel_ppm' => null, 'kanserojen' => false],
            'hcl' => ['ad' => 'Hidrojen Klorür (Tuz Ruhu Buharı)', 'twa_mg' => 8.0, 'twa_ppm' => 5.0, 'stel_mg' => 15.0, 'stel_ppm' => 10.0, 'kanserojen' => false],
            'hf' => ['ad' => 'Hidrojen Florür (HF)', 'twa_mg' => 1.5, 'twa_ppm' => 1.8, 'stel_mg' => 2.5, 'stel_ppm' => 3.0, 'kanserojen' => false],
            'h2s' => ['ad' => 'Hidrojen Sülfür (H₂S)', 'twa_mg' => 7.0, 'twa_ppm' => 5.0, 'stel_mg' => 14.0, 'stel_ppm' => 10.0, 'kanserojen' => false],
            'co2' => ['ad' => 'Karbondioksit (CO₂)', 'twa_mg' => 9000.0, 'twa_ppm' => 5000.0, 'stel_mg' => null, 'stel_ppm' => null, 'kanserojen' => false],
            'co' => ['ad' => 'Karbon Monoksit (CO)', 'twa_mg' => 23.0, 'twa_ppm' => 20.0, 'stel_mg' => 117.0, 'stel_ppm' => 100.0, 'kanserojen' => false],
            'klor' => ['ad' => 'Klor (Cl₂)', 'twa_mg' => null, 'twa_ppm' => null, 'stel_mg' => 1.5, 'stel_ppm' => 0.5, 'kanserojen' => false],
            'kloroform' => ['ad' => 'Kloroform', 'twa_mg' => 10.0, 'twa_ppm' => 2.0, 'stel_mg' => null, 'stel_ppm' => null, 'kanserojen' => false],
            'krom' => ['ad' => 'Krom (Metal ve Çözünmeyen Tuzları)', 'twa_mg' => 2.0, 'twa_ppm' => null, 'stel_mg' => null, 'stel_ppm' => null, 'kanserojen' => false],
            'ksilen' => ['ad' => 'Ksilen (Karışık İzomerler)', 'twa_mg' => 221.0, 'twa_ppm' => 50.0, 'stel_mg' => 442.0, 'stel_ppm' => 100.0, 'kanserojen' => false],
            'so2' => ['ad' => 'Kükürt Dioksit (SO₂)', 'twa_mg' => 1.3, 'twa_ppm' => 0.5, 'stel_mg' => 2.7, 'stel_ppm' => 1.0, 'kanserojen' => false],
            'kursun' => ['ad' => 'Kurşun (İnorganik)', 'twa_mg' => 0.15, 'twa_ppm' => null, 'stel_mg' => null, 'stel_ppm' => null, 'kanserojen' => false],
            'manganez' => ['ad' => 'Manganez (Solunabilir)', 'twa_mg' => 0.05, 'twa_ppm' => null, 'stel_mg' => null, 'stel_ppm' => null, 'kanserojen' => false],
            'metanol' => ['ad' => 'Metanol', 'twa_mg' => 260.0, 'twa_ppm' => 200.0, 'stel_mg' => null, 'stel_ppm' => null, 'kanserojen' => false],
            'metilen_klorur' => ['ad' => 'Metilen Klorür (Diklorometan)', 'twa_mg' => 353.0, 'twa_ppm' => 100.0, 'stel_mg' => 706.0, 'stel_ppm' => 200.0, 'kanserojen' => false],
            'nitrik_asit' => ['ad' => 'Nitrik Asit', 'twa_mg' => null, 'twa_ppm' => null, 'stel_mg' => 2.6, 'stel_ppm' => 1.0, 'kanserojen' => false],
            'siklohekzan' => ['ad' => 'Siklohekzan', 'twa_mg' => 700.0, 'twa_ppm' => 200.0, 'stel_mg' => null, 'stel_ppm' => null, 'kanserojen' => false],
            'sulfurik_asit' => ['ad' => 'Sülfürik Asit Sisi', 'twa_mg' => 0.05, 'twa_ppm' => null, 'stel_mg' => null, 'stel_ppm' => null, 'kanserojen' => false],
            'thf' => ['ad' => 'Tetrahidrofuran (THF)', 'twa_mg' => 150.0, 'twa_ppm' => 50.0, 'stel_mg' => 300.0, 'stel_ppm' => 100.0, 'kanserojen' => false],
            'toluen' => ['ad' => 'Toluen', 'twa_mg' => 192.0, 'twa_ppm' => 50.0, 'stel_mg' => 384.0, 'stel_ppm' => 100.0, 'kanserojen' => false],
            'vinil_klorur' => ['ad' => 'Vinil Klorür (Kanserojen)', 'twa_mg' => 2.6, 'twa_ppm' => 1.0, 'stel_mg' => null, 'stel_ppm' => null, 'kanserojen' => true],
        ];
    }

    /** 31 Aydınlatma Görev / Alan Şablonu (TS EN 12464-1). */
    public static function aydinlatmaKatalogu(): array
    {
        return [
            'koridor' => ['grup' => 'Genel Alanlar', 'ad' => 'Koridor / Geçit', 'hedef' => 100],
            'merdiven' => ['grup' => 'Genel Alanlar', 'ad' => 'Merdiven / Yürüyen Merdiven', 'hedef' => 100],
            'yukleme_rampasi' => ['grup' => 'Genel Alanlar', 'ad' => 'Yükleme Rampası', 'hedef' => 150],
            'yemekhane' => ['grup' => 'Genel Alanlar', 'ad' => 'Yemekhane / Kantin', 'hedef' => 200],
            'dinlenme_odasi' => ['grup' => 'Genel Alanlar', 'ad' => 'Dinlenme Odası', 'hedef' => 100],
            'soyunma_wc' => ['grup' => 'Genel Alanlar', 'ad' => 'Soyunma Odası / Tuvalet', 'hedef' => 200],
            'revir' => ['grup' => 'Genel Alanlar', 'ad' => 'Revir / İlk Yardım Odası', 'hedef' => 500],
            'depo_stok' => ['grup' => 'Depo', 'ad' => 'Depo — Stok Alanı', 'hedef' => 100],
            'depo_surekli' => ['grup' => 'Depo', 'ad' => 'Depo — Sürekli Çalışılan Alan', 'hedef' => 200],
            'depo_paketleme' => ['grup' => 'Depo', 'ad' => 'Paketleme / Sevkiyat', 'hedef' => 300],
            'buro_calisma' => ['grup' => 'Büro', 'ad' => 'Ofis — Yazı / Okuma / Bilgisayar', 'hedef' => 500],
            'buro_dosyalama' => ['grup' => 'Büro', 'ad' => 'Dosyalama / Kopyalama', 'hedef' => 300],
            'buro_teknik_cizim' => ['grup' => 'Büro', 'ad' => 'Teknik Çizim / CAD', 'hedef' => 750],
            'buro_toplanti' => ['grup' => 'Büro', 'ad' => 'Toplantı Odası', 'hedef' => 500],
            'buro_danisma' => ['grup' => 'Büro', 'ad' => 'Danışma / Resepsiyon', 'hedef' => 300],
            'buro_arsiv' => ['grup' => 'Büro', 'ad' => 'Arşiv', 'hedef' => 200],
            'metal_kaynak' => ['grup' => 'Metal İşleri', 'ad' => 'Kaynak İşleri', 'hedef' => 300],
            'metal_kaba_talas' => ['grup' => 'Metal İşleri', 'ad' => 'Kaba / Orta Talaşlı İmalat', 'hedef' => 300],
            'metal_hassas_talas' => ['grup' => 'Metal İşleri', 'ad' => 'Hassas Talaşlı İmalat / Taşlama', 'hedef' => 500],
            'metal_kaba_montaj' => ['grup' => 'Metal İşleri', 'ad' => 'Kaba Montaj', 'hedef' => 200],
            'metal_orta_montaj' => ['grup' => 'Metal İşleri', 'ad' => 'Orta Montaj', 'hedef' => 300],
            'metal_ince_montaj' => ['grup' => 'Metal İşleri', 'ad' => 'İnce Montaj', 'hedef' => 500],
            'metal_hassas_montaj' => ['grup' => 'Metal İşleri', 'ad' => 'Hassas Montaj', 'hedef' => 750],
            'agac_isleme' => ['grup' => 'Diğer Üretim', 'ad' => 'Ağaç İşleme Makineleri', 'hedef' => 500],
            'boyahane' => ['grup' => 'Diğer Üretim', 'ad' => 'Boyahane / Boya Kabini', 'hedef' => 750],
            'kontrol_test' => ['grup' => 'Diğer Üretim', 'ad' => 'Kalite Kontrol ve Test', 'hedef' => 500],
            'renk_kontrol' => ['grup' => 'Diğer Üretim', 'ad' => 'Renk Kontrolü / İnce Muayene', 'hedef' => 1000],
            'laboratuvar' => ['grup' => 'Diğer Üretim', 'ad' => 'Laboratuvar', 'hedef' => 500],
            'kimya_tesis' => ['grup' => 'Diğer Üretim', 'ad' => 'Kimya Tesisi Sürekli Çalışma', 'hedef' => 300],
            'dikis' => ['grup' => 'Diğer Üretim', 'ad' => 'Tekstil / Dikiş Atölyesi', 'hedef' => 750],
            'mutfak' => ['grup' => 'Diğer Üretim', 'ad' => 'Endüstriyel Mutfak', 'hedef' => 500],
        ];
    }

    /** TS EN ISO 7243 WBGT referans değerleri (°C). */
    public static function wbgtReferansMatrisi(): array
    {
        return [
            'dinlenme' => ['ad' => 'Dinlenme (oturma, bekleme)', 'alismis' => 33.0, 'alismamis' => 32.0],
            'hafif' => ['ad' => 'Hafif İş (oturarak el işi, araç kullanma)', 'alismis' => 30.0, 'alismamis' => 29.0],
            'orta' => ['ad' => 'Orta İş (ayakta sürekli el-kol işi)', 'alismis' => 28.0, 'alismamis' => 26.0],
            'agir' => ['ad' => 'Ağır İş (kürek çekme, ağır yük taşıma)', 'alismis' => 26.0, 'alismamis' => 23.0],
            'cok_agir' => ['ad' => 'Çok Ağır İş (yüksek tempoda ağır iş)', 'alismis' => 25.0, 'alismamis' => 20.0],
        ];
    }

    /**
     * Gürültü: LEX,8h = Leq + 10·log10(T/8), Tepe dB(C) (135/137/140), KKD kulağa ulaşan kontrolü.
     */
    public static function gurultuHesapla(
        float $olculenDb,
        ?float $sureSaat = 8.0,
        ?float $tepeDbC = null,
        ?float $kkdKulagaUlasan = null,
    ): array {
        $sure = ($sureSaat !== null && $sureSaat > 0 && $sureSaat <= 24) ? $sureSaat : 8.0;
        $lex = round($olculenDb + 10.0 * log10($sure / 8.0), 1);

        $tepeAsim = $tepeDbC !== null && $tepeDbC > 140.0;
        $tepeYuksekEylem = $tepeDbC !== null && $tepeDbC >= 137.0;
        $tepeDusukEylem = $tepeDbC !== null && $tepeDbC >= 135.0;

        $kkdIleGuvenli = $lex > 87.0 && $kkdKulagaUlasan !== null && $kkdKulagaUlasan <= 87.0 && ! $tepeAsim;

        if ($kkdIleGuvenli) {
            $sonuc = 'sinir';
            $etiket = 'Önlem Gerekli (KKD ile ≤ 87 dB(A))';
            $aciklama = sprintf(
                'Ortam LEX,8h %.1f dB(A) (87 dB(A) üzeri), kulak koruyucuyla kulağa ulaşan %.1f dB(A). KKD kullanımı ZORUNLU ve kaynakta azaltma önlemleri planlanmalıdır.',
                $lex,
                $kkdKulagaUlasan
            );
        } elseif ($lex > 87.0 || $tepeAsim) {
            $sonuc = 'asim';
            $etiket = $tepeAsim ? 'Tepe > 140 dB(C) Sınır Aşımı' : '> 87 dB(A) Maruziyet Sınır Aşımı';
            $aciklama = sprintf(
                'Günlük maruziyet LEX,8h %.1f dB(A)%s — Gürültü Yön. m.5 maruziyet sınır değeri aşıldı. Derhal teknik/mühendislik azaltım ve uygun SNR kulak koruyucu zorunludur.',
                $lex,
                $tepeAsim ? sprintf(' / Tepe %.1f dB(C)', $tepeDbC) : ''
            );
        } elseif ($lex >= 85.0 || $tepeYuksekEylem) {
            $sonuc = 'sinir';
            $etiket = '≥ 85 dB(A) En Yüksek Eylem Değeri';
            $aciklama = sprintf(
                'Günlük LEX,8h %.1f dB(A) — Kulak koruyucu KKD ZORUNLU, gürültülü alan işaretlemesi ve periyodik odyometri gereklidir.',
                $lex
            );
        } elseif ($lex >= 80.0 || $tepeDusukEylem) {
            $sonuc = 'sinir';
            $etiket = '≥ 80 dB(A) En Düşük Eylem Değeri';
            $aciklama = sprintf(
                'Günlük LEX,8h %.1f dB(A) — Çalışanların erişebileceği kulak koruyucu KKD bulundurulmalı ve bilgilendirme yapılmalıdır.',
                $lex
            );
        } else {
            $sonuc = 'uygun';
            $etiket = '< 80 dB(A) Eylem Değeri Altında';
            $aciklama = sprintf('Günlük LEX,8h %.1f dB(A) yasal gürültü eylem değerlerinin altındadır.', $lex);
        }

        if ($sure !== 8.0) {
            $aciklama = sprintf('%.1f dB(A) × %.1f saat → LEX,8h %.1f dB(A). ', $olculenDb, $sure, $lex).$aciklama;
        }

        return [
            'deger' => $lex,
            'sinir' => 87.0,
            'birim' => 'dB(A)',
            'sonuc' => $sonuc,
            'etiket' => $etiket,
            'aciklama' => $aciklama,
            'tepe_db_c' => $tepeDbC,
            'kkd_kulaga_ulasan' => $kkdKulagaUlasan,
            'sure_saat' => $sure,
        ];
    }

    /** Titreşim: A(8) = av · sqrt(T/8). */
    public static function titresimHesapla(float $olculenMs2, string $tip = 'el_kol', ?float $sureSaat = 8.0): array
    {
        $sure = ($sureSaat !== null && $sureSaat > 0 && $sureSaat <= 24) ? $sureSaat : 8.0;
        $a8 = round($olculenMs2 * sqrt($sure / 8.0), 2);
        $tumVucut = $tip === 'tum_vucut';
        $eylem = $tumVucut ? 0.5 : 2.5;
        $sinir = $tumVucut ? 1.15 : 5.0;

        if ($a8 > $sinir) {
            $sonuc = 'asim';
            $etiket = sprintf('Sınır Aşıldı (> %.2f m/s²)', $sinir);
            $aciklama = sprintf('Günlük A(8) %.2f m/s² — Yasal sınır (%.2f m/s²) aşıldı. Maruziyet derhal azaltılmalı, düşük titreşimli ekipman ve iş rotasyonu uygulanmalıdır.', $a8, $sinir);
        } elseif ($a8 >= $eylem) {
            $sonuc = 'sinir';
            $etiket = sprintf('Eylem Değeri Üstü (≥ %.2f m/s²)', $eylem);
            $aciklama = sprintf('Günlük A(8) %.2f m/s² — Eylem değeri (%.2f m/s²) aşıldı. Titreşim azaltım programı, mola planı ve sağlık gözetimi gereklidir.', $a8, $eylem);
        } else {
            $sonuc = 'uygun';
            $etiket = sprintf('Uygun (< %.2f m/s²)', $eylem);
            $aciklama = sprintf('Günlük A(8) %.2f m/s² yasal eylem değerinin altındadır.', $a8);
        }

        if ($sure !== 8.0) {
            $aciklama = sprintf('%.2f m/s² × %.1f saat → A(8) %.2f m/s². ', $olculenMs2, $sure, $a8).$aciklama;
        }

        return [
            'deger' => $a8,
            'eylem' => $eylem,
            'sinir' => $sinir,
            'birim' => 'm/s²',
            'tip' => $tumVucut ? 'tum_vucut' : 'el_kol',
            'sonuc' => $sonuc,
            'etiket' => $etiket,
            'aciklama' => $aciklama,
            'sure_saat' => $sure,
        ];
    }

    /** Toz: 18 mevzuat şablonu + 8 saatlik süre düzeltmesi + %50 erken uyarı + kanserojen ALARA. */
    public static function tozHesapla(
        float $olculen,
        string $tozKod = 'inert_solunabilir',
        ?float $sureSaat = 8.0,
        ?float $ozelSinir = null,
    ): array {
        $katalog = static::tozKatalogu();
        $madde = $katalog[$tozKod] ?? ['ad' => 'Özel Toz', 'sinir' => $ozelSinir ?? 5.0, 'birim' => 'mg/m³', 'kanserojen' => false, 'mevzuat' => 'Tozla Mücadele Yön. EK-1'];
        $sinir = ($ozelSinir !== null && $ozelSinir > 0) ? $ozelSinir : (float) $madde['sinir'];
        $sure = ($sureSaat !== null && $sureSaat > 0 && $sureSaat <= 24) ? $sureSaat : 8.0;
        $twa8 = round($olculen * ($sure / 8.0), 3);
        $oran = $sinir > 0 ? round(($twa8 / $sinir) * 100, 1) : 0.0;

        if ($twa8 > $sinir) {
            $sonuc = 'asim';
            $etiket = sprintf('Sınır Aşıldı (%%%s)', $oran);
        } elseif ($twa8 >= $sinir * 0.5) {
            $sonuc = 'sinir';
            $etiket = sprintf('Sınıra Yakın (%%%s — ≥ %%50 erken uyarı)', $oran);
        } else {
            $sonuc = 'uygun';
            $etiket = sprintf('Uygun (%%%s)', $oran);
        }

        $aciklama = sprintf(
            '%s: 8 saatlik ortalama %.3g %s (Sınır: %.3g %s, %%%s).',
            $madde['ad'],
            $twa8,
            $madde['birim'],
            $sinir,
            $madde['birim'],
            $oran
        );
        if (! empty($madde['kanserojen'])) {
            $aciklama .= ' KANSEROJEN (ALARA): Sınırın altında kalsa dahi maruziyet teknik olarak mümkün olan en düşük düzeye indirilmelidir.';
        }

        return [
            'ad' => $madde['ad'],
            'deger' => $twa8,
            'sinir' => $sinir,
            'birim' => $madde['birim'],
            'oran_yuzde' => $oran,
            'kanserojen' => (bool) ($madde['kanserojen'] ?? false),
            'sonuc' => $sonuc,
            'etiket' => $etiket,
            'aciklama' => $aciklama,
            'mevzuat' => $madde['mevzuat'] ?? 'Tozla Mücadele Yön. EK-1',
        ];
    }

    /** Kimyasal Buhar & Gaz: 34 madde, TWA 8s + STEL 15dk kontrolü + kanserojen ALARA. */
    public static function kimyasalHesapla(
        float $olculen,
        string $maddeKod = 'toluen',
        string $birim = 'mg/m³',
        ?float $sureSaat = 8.0,
        ?float $stelOlculen = null,
        ?float $ozelSinir = null,
    ): array {
        $katalog = static::kimyasalKatalogu();
        $madde = $katalog[$maddeKod] ?? ['ad' => 'Özel Kimyasal', 'twa_mg' => $ozelSinir, 'twa_ppm' => $ozelSinir, 'stel_mg' => null, 'stel_ppm' => null, 'kanserojen' => false];

        $ppmMi = strtolower(trim($birim)) === 'ppm';
        $twaSinir = ($ozelSinir !== null && $ozelSinir > 0)
            ? $ozelSinir
            : ($ppmMi ? ($madde['twa_ppm'] ?? $madde['stel_ppm']) : ($madde['twa_mg'] ?? $madde['stel_mg']));
        $stelSinir = $ppmMi ? ($madde['stel_ppm'] ?? null) : ($madde['stel_mg'] ?? null);

        if ($twaSinir === null && $madde['twa_mg'] !== null) {
            $twaSinir = (float) $madde['twa_mg'];
            $birim = 'mg/m³';
            $stelSinir = $madde['stel_mg'];
        }

        $sure = ($sureSaat !== null && $sureSaat > 0 && $sureSaat <= 24) ? $sureSaat : 8.0;
        $twa8 = round($olculen * ($sure / 8.0), 3);
        $oran = ($twaSinir !== null && $twaSinir > 0) ? round(($twa8 / $twaSinir) * 100, 1) : 0.0;

        $stelAsim = $stelOlculen !== null && $stelSinir !== null && $stelSinir > 0 && $stelOlculen > $stelSinir;
        $stelYakin = $stelOlculen !== null && $stelSinir !== null && $stelSinir > 0 && $stelOlculen >= $stelSinir * 0.5;

        if (($twaSinir !== null && $twa8 > $twaSinir) || $stelAsim) {
            $sonuc = 'asim';
            $etiket = $stelAsim ? 'STEL (15 dk) Sınır Aşımı' : sprintf('TWA Sınır Aşıldı (%%%s)', $oran);
        } elseif (($twaSinir !== null && $twa8 >= $twaSinir * 0.5) || $stelYakin) {
            $sonuc = 'sinir';
            $etiket = sprintf('Sınıra Yakın (%%%s — ≥ %%50 erken uyarı)', $oran);
        } else {
            $sonuc = 'uygun';
            $etiket = sprintf('Uygun (%%%s)', $oran);
        }

        $aciklama = sprintf(
            '%s: 8s TWA %.3g %s (Sınır: %s %s, %%%s).',
            $madde['ad'],
            $twa8,
            $birim,
            $twaSinir !== null ? (string) $twaSinir : '—',
            $birim,
            $oran
        );
        if ($stelOlculen !== null && $stelSinir !== null) {
            $aciklama .= sprintf(' 15 dk STEL: %.3g / %.3g %s.', $stelOlculen, $stelSinir, $birim);
        }
        if (! empty($madde['kanserojen'])) {
            $aciklama .= ' KANSEROJEN (ALARA): Sınırın altında da maruziyeti en aza indirin.';
        }

        return [
            'ad' => $madde['ad'],
            'deger' => $twa8,
            'sinir' => $twaSinir,
            'stel_sinir' => $stelSinir,
            'stel_deger' => $stelOlculen,
            'birim' => $birim,
            'oran_yuzde' => $oran,
            'kanserojen' => (bool) ($madde['kanserojen'] ?? false),
            'sonuc' => $sonuc,
            'etiket' => $etiket,
            'aciklama' => $aciklama,
        ];
    }

    /** Aydınlatma (TS EN 12464-1): 31 görev/alan şablonu + hedef karşılama % + eksik lüks. */
    public static function aydinlatmaHesapla(
        float $olculenLux,
        ?string $sablonKod = null,
        ?float $ozelHedef = null,
    ): array {
        $katalog = static::aydinlatmaKatalogu();
        $sablon = ($sablonKod !== null && isset($katalog[$sablonKod])) ? $katalog[$sablonKod] : null;
        $hedef = ($ozelHedef !== null && $ozelHedef > 0) ? $ozelHedef : (float) ($sablon['hedef'] ?? 300);

        $oran = $hedef > 0 ? round(($olculenLux / $hedef) * 100, 1) : 100.0;
        $eksik = max(0, (int) ceil($hedef - $olculenLux));

        if ($olculenLux < $hedef) {
            $sonuc = 'asim';
            $etiket = sprintf('Yetersiz (%%%s · -%d lüks)', $oran, $eksik);
            $aciklama = sprintf(
                'Hedefin %%%s kadarı karşılanıyor (%.0f / %.0f lüks). TS EN 12464-1 için en az %d lüks daha gereklidir.',
                $oran,
                $olculenLux,
                $hedef,
                $eksik
            );
        } elseif ($olculenLux <= $hedef * 1.15) {
            $sonuc = 'sinir';
            $etiket = sprintf('Asgari Sınırda (%%%s)', $oran);
            $aciklama = sprintf('Ölçülen %.0f lüks hedefi (%.0f lüks) kıl payı karşılıyor; armatür bakımı ve temizliği izlenmelidir.', $olculenLux, $hedef);
        } else {
            $sonuc = 'uygun';
            $etiket = sprintf('Uygun (%%%s)', $oran);
            $aciklama = sprintf('Ölçülen %.0f lüks, TS EN 12464-1 hedefi (%.0f lüks) üzerinde ve uygundur.', $olculenLux, $hedef);
        }

        return [
            'ad' => $sablon ? 'Aydınlatma — '.$sablon['ad'] : 'Aydınlatma Şiddeti',
            'deger' => round($olculenLux, 1),
            'sinir' => $hedef,
            'birim' => 'lüks',
            'oran_yuzde' => $oran,
            'eksik_lux' => $eksik,
            'sonuc' => $sonuc,
            'etiket' => $etiket,
            'aciklama' => $aciklama,
        ];
    }

    /** Sıcak Ortam WBGT (TS EN ISO 7243): Gölge 0,7·Tw+0,3·Tg / Güneş 0,7·Tw+0,2·Tg+0,1·Ta. */
    public static function wbgtHesapla(
        ?float $dogrudanWbgt,
        string $isYuku = 'orta',
        bool $alismis = true,
        string $ortam = 'golge',
        ?float $yasTermometre = null,
        ?float $kureSicakligi = null,
        ?float $havaSicakligi = null,
    ): array {
        $matris = static::wbgtReferansMatrisi();
        $seviye = $matris[$isYuku] ?? $matris['orta'];
        $referans = $alismis ? $seviye['alismis'] : $seviye['alismamis'];

        if ($dogrudanWbgt !== null) {
            $wbgt = round($dogrudanWbgt, 1);
            $formulNot = 'Doğrudan WBGT girişi';
        } elseif ($ortam === 'gunes' && $yasTermometre !== null && $kureSicakligi !== null && $havaSicakligi !== null) {
            $wbgt = round(0.7 * $yasTermometre + 0.2 * $kureSicakligi + 0.1 * $havaSicakligi, 1);
            $formulNot = sprintf('Güneş altı: 0,7×%.1f + 0,2×%.1f + 0,1×%.1f', $yasTermometre, $kureSicakligi, $havaSicakligi);
        } elseif ($yasTermometre !== null && $kureSicakligi !== null) {
            $wbgt = round(0.7 * $yasTermometre + 0.3 * $kureSicakligi, 1);
            $formulNot = sprintf('Kapalı/gölge: 0,7×%.1f + 0,3×%.1f', $yasTermometre, $kureSicakligi);
        } else {
            $wbgt = 0.0;
            $formulNot = 'Eksik sıcaklık verisi';
        }

        if ($wbgt > $referans) {
            $sonuc = 'asim';
            $etiket = sprintf('Referans Aşıldı (%.1f > %.1f °C)', $wbgt, $referans);
            $aciklama = sprintf('WBGT %.1f °C (%s). %s (%s) referansı %.1f °C aşıldı — iş/dinlenme rejimi, serin mola alanı ve hidrasyon önlemleri gereklidir.', $wbgt, $formulNot, $seviye['ad'], $alismis ? 'alışmış' : 'alışmamış', $referans);
        } elseif ($wbgt >= $referans - 1.5) {
            $sonuc = 'sinir';
            $etiket = sprintf('Referansa Yakın (%.1f / %.1f °C)', $wbgt, $referans);
            $aciklama = sprintf('WBGT %.1f °C (%s) referans değere (%.1f °C) çok yakındır; sıcak stresi izlenmelidir.', $wbgt, $formulNot, $referans);
        } else {
            $sonuc = 'uygun';
            $etiket = sprintf('Referans Altında (%.1f / %.1f °C)', $wbgt, $referans);
            $aciklama = sprintf('WBGT %.1f °C (%s), TS EN ISO 7243 referansı (%.1f °C) altındadır.', $wbgt, $formulNot, $referans);
        }

        return [
            'deger' => $wbgt,
            'sinir' => $referans,
            'birim' => '°C WBGT',
            'formul' => $formulNot,
            'sonuc' => $sonuc,
            'etiket' => $etiket,
            'aciklama' => $aciklama,
        ];
    }

    /** Termal Konfor PMV → PPD % (TS EN ISO 7730). */
    public static function pmvHesapla(float $pmv): array
    {
        $pmv = max(-3.0, min(3.0, round($pmv, 2)));
        $ppd = round(100.0 - 95.0 * exp(-0.03353 * pow($pmv, 4) - 0.2179 * pow($pmv, 2)), 1);
        $mutlak = abs($pmv);

        if ($mutlak <= 0.5) {
            $sonuc = 'uygun';
            $etiket = sprintf('Konfor Aralığında (PPD %%%.0f)', $ppd);
            $aciklama = sprintf('PMV %+.2f → PPD %%%.1f. TS EN ISO 7730 konfor aralığındadır (−0,5 ile +0,5 arası, PPD ≤ %%10).', $pmv, $ppd);
        } elseif ($mutlak <= 1.0) {
            $sonuc = 'sinir';
            $etiket = sprintf('Konfor Dışı (PPD %%%.0f)', $ppd);
            $aciklama = sprintf('PMV %+.2f → PPD %%%.1f (%s). TS EN ISO 7730 konfor aralığı (−0,5 / +0,5) dışındadır; iklimlendirme ve hava akımı düzenlenmelidir.', $pmv, $ppd, $pmv > 0 ? 'sıcak yönlü' : 'serin yönlü');
        } else {
            $sonuc = 'asim';
            $etiket = sprintf('Belirgin Konfor Dışı (PPD %%%.0f)', $ppd);
            $aciklama = sprintf('PMV %+.2f → PPD %%%.1f (%s). Çalışanların büyük bölümü termal rahatsızlık hisseder; HVAC/havalandırma müdahalesi gereklidir.', $pmv, $ppd, $pmv > 0 ? 'sıcak stres riski' : 'soğuk stres riski');
        }

        return [
            'deger' => $pmv,
            'ppd' => $ppd,
            'sinir' => '±0.5',
            'birim' => 'PMV',
            'sonuc' => $sonuc,
            'etiket' => $etiket,
            'aciklama' => $aciklama,
        ];
    }

    /**
     * Aynı bölgede bulunan birden fazla kimyasal ölçüm için Toplam Etki Oranı: ∑ (Ci / OELi).
     *
     * @param  array<int, array<string, mixed>>  $satirlar
     * @return array<int, array{bolge: string, maddeler: array<int, string>, toplam_oran: float, asim: bool, mesaj: string}>
     */
    public static function kimyasalToplamEtkiAnalizi(array $satirlar): array
    {
        $gruplar = [];

        foreach ($satirlar as $s) {
            $grup = mb_strtolower((string) ($s['grup'] ?? ''), 'UTF-8');
            $kat = (string) ($s['kategori_kod'] ?? '');
            $kimyasalMi = $kat === 'kimyasal' || str_contains($grup, 'kimyasal');
            if (! $kimyasalMi) {
                continue;
            }

            $bolge = trim((string) ($s['bolge'] ?? ''));
            if ($bolge === '') {
                continue;
            }

            $o = static::sayiyaCevir($s['olculen_deger'] ?? null);
            $sinir = static::sayiyaCevir($s['sinir_deger'] ?? null);
            if ($o === null || $sinir === null || $sinir <= 0) {
                continue;
            }

            $anahtar = mb_strtolower($bolge, 'UTF-8');
            $gruplar[$anahtar]['bolge'] = $bolge;
            $gruplar[$anahtar]['maddeler'][] = trim((string) ($s['parametre'] ?? 'Kimyasal'));
            $gruplar[$anahtar]['oran'] = ($gruplar[$anahtar]['oran'] ?? 0.0) + ($o / $sinir);
        }

        $sonuc = [];
        foreach ($gruplar as $g) {
            if (count($g['maddeler']) < 2) {
                continue;
            }
            $oran = round((float) $g['oran'], 2);
            if ($oran < 0.8) {
                continue;
            }
            $asim = $oran > 1.0;
            $maddeListesi = implode(', ', array_unique($g['maddeler']));
            $sonuc[] = [
                'bolge' => $g['bolge'],
                'maddeler' => array_values(array_unique($g['maddeler'])),
                'toplam_oran' => $oran,
                'asim' => $asim,
                'mesaj' => sprintf(
                    '%s: %s birlikte bulunuyor. Toplam etki oranı (∑ Ci/OELi) = %.2f.%s',
                    $g['bolge'],
                    $maddeListesi,
                    $oran,
                    $asim
                        ? ' Bu maddeler aynı hedef organı etkiliyorsa toplam maruziyet sınırın (> 1,00) üzerindedir; havalandırma ve kaynak kontrolü gereklidir.'
                        : ' Sınıra (1,00) yakındır; birlikte maruziyet izlenmelidir.'
                ),
            ];
        }

        return $sonuc;
    }

    /**
     * Bir ölçüm satırı için renkli yatay eşik ölçeği çubuğu verisi üretir.
     *
     * @param  array<string, mixed>  $s
     * @return array{yuzde: float, renk: string, etiket: string, sol: string, orta: string, sag: string}|null
     */
    public static function satirOlcekVerisi(array $s): ?array
    {
        $o = static::sayiyaCevir($s['olculen_deger'] ?? null);
        if ($o === null) {
            return null;
        }

        $param = mb_strtolower((string) ($s['parametre'] ?? ''), 'UTF-8');
        $birim = mb_strtolower((string) ($s['birim'] ?? ''), 'UTF-8');
        $sinir = static::sayiyaCevir($s['sinir_deger'] ?? null);

        if (str_contains($birim, 'db') || str_contains($param, 'gürültü')) {
            // 65..95 dB(A) görsel aralığı
            $yuzde = max(0.0, min(100.0, (($o - 65.0) / 30.0) * 100.0));
            $renk = $o > 87.0 ? '#dc2626' : ($o >= 80.0 ? '#d97706' : '#16a34a');

            return [
                'yuzde' => round($yuzde, 1),
                'renk' => $renk,
                'etiket' => sprintf('%.1f dB(A)', $o),
                'sol' => '65',
                'orta' => '80 / 85',
                'sag' => '87+',
            ];
        }

        if (str_contains($birim, 'pmv') || str_contains($param, 'pmv')) {
            $yuzde = max(0.0, min(100.0, (($o + 3.0) / 6.0) * 100.0));
            $renk = abs($o) <= 0.5 ? '#16a34a' : (abs($o) <= 1.0 ? '#d97706' : '#dc2626');

            return [
                'yuzde' => round($yuzde, 1),
                'renk' => $renk,
                'etiket' => sprintf('PMV %+.2f', $o),
                'sol' => '-3',
                'orta' => '±0,5',
                'sag' => '+3',
            ];
        }

        if ($sinir === null || $sinir <= 0) {
            return null;
        }

        if (str_contains($birim, 'lüks') || str_contains($birim, 'lux') || str_contains($param, 'aydınlatma')) {
            $yuzde = max(0.0, min(100.0, ($o / ($sinir * 1.5)) * 100.0));
            $renk = $o < $sinir ? '#dc2626' : ($o <= $sinir * 1.15 ? '#d97706' : '#16a34a');

            return [
                'yuzde' => round($yuzde, 1),
                'renk' => $renk,
                'etiket' => sprintf('%%%.0f hedef', ($o / $sinir) * 100),
                'sol' => '0',
                'orta' => 'Hedef '.(int) $sinir,
                'sag' => (int) round($sinir * 1.5).' lx',
            ];
        }

        $oran = $o / $sinir;
        $yuzde = max(0.0, min(100.0, ($oran / 1.25) * 100.0));
        $renk = $oran > 1.0 ? '#dc2626' : ($oran >= 0.5 ? '#d97706' : '#16a34a');

        return [
            'yuzde' => round($yuzde, 1),
            'renk' => $renk,
            'etiket' => sprintf('%%%.0f sınır', $oran * 100),
            'sol' => '0',
            'orta' => '%50',
            'sag' => 'Sınır '.$sinir,
        ];
    }

    /** Kategori bazlı tek tıkla seçilebilir mühendislik/idari/KKD/sağlık önlem çipleri. */
    public static function kategoriOnlemCipleri(string $kategori): array
    {
        return match ($kategori) {
            'gurultu' => [
                'Gürültü kaynağında akustik kabin / susturucu / titreşim takozu uygula',
                '85 dB(A) üstü bölgeyi "Kulak Koruyucu Zorunlu" (M003) levhasıyla işaretle',
                'EN 352 belgeli uygun SNR değerinde kulaklık / tıkaç temin et ve takibini yap',
                'Gürültülü alanda çalışanları periyodik odyometri (işitme testi) programına al',
                'Makine bakımı ve yağlama ile mekanik gürültüyü azalt, maruziyet süresini rotasyonla kısalt',
            ],
            'titresim' => [
                'Düşük titreşim emisyonlu ekipman ve anti-vibrasyon tutamak / koltuk kullan',
                'Günlük titreşimli alet kullanım süresini iş rotasyonu ve ara dinlenmelerle sınırla',
                'El-kol titreşiminde soğuktan koruma ve bakım/balans ayarı uygula',
                'Titreşime maruz kalan çalışanlar için periyodik sağlık gözetimi başlat',
            ],
            'toz' => [
                'Kaynak noktasında lokal egzoz (emici davlumbaz / HEPA filtreli aspirasyon) kur',
                'Kuru süpürme yerine ıslak temizlik veya HEPA vakumlu sistem uygula',
                'EN 149 FFP2 / FFP3 (kanserojen/asbestte FFP3) toz maskesi kullandır',
                'Kanserojen tozlarda (silika/sert ağaç/asbest) ALARA ilkesiyle kapalı proses kur',
                'Tozlu bölüm çalışanlarına periyodik akciğer grafisi ve SFT takibi yap',
            ],
            'kimyasal' => [
                'Kimyasal buhar kaynağında lokal cebri havalandırma / emiş hattı kur ve debiyi doğrula',
                'Daha az tehlikeli maddeyle ikame (substitüsyon) değerlendirmesi yap',
                'EN 14387 uygun filtreli (A/B/E/K) yarım/tam yüz gaz maskesi ve kimyasal eldiven sağla',
                'Aynı ortamda çoklu kimyasal varsa (∑ Ci/OELi > 1) toplam emiş kapasitesini artır',
                'Çalışanlara SDS eğitimi ve biyolojik/tıbbi maruziyet gözetimi uygula',
            ],
            'aydinlatma' => [
                'Arızalı / ömrünü tamamlamış armatürleri yüksek verimli LED ile değiştir',
                'Hassas çalışma tezgâhlarına lokal görev aydınlatması ekle',
                'Armatür, reflektör ve pencere temizliğini periyodik bakım planına al',
                'Parlama (kamaşma) ve gölge oluşumunu önleyecek şekilde armatür konumunu düzenle',
            ],
            'wbgt' => [
                'TS EN ISO 7243 iş/dinlenme rejimi ve gölgeli/klimalı mola alanı oluştur',
                'Sıcak kaynaklarda radyant ısı kalkanı / yalıtım ve cebri hava akımı sağla',
                'Çalışanlara serin içme suyu ve elektrolit erişimi + sıcak stresi eğitimi ver',
                'Yeni başlayan çalışanlar için kademeli ısıya alıştırma (aklimatizasyon) programı uygula',
            ],
            'pmv' => [
                'HVAC / iklimlendirme sıcaklık ve bağıl nem (%40–60) ayarlarını optimize et',
                'Hava akım hızı (cereyan) ve güneş radyasyonu için perde/difüzör ayarı yap',
                'Taze hava değişim oranını artır ve filtre bakımını gerçekleştir',
            ],
            default => [
                'Kaynakta mühendislik ve toplu koruma önlemi uygula',
                'Maruziyet süresini idari düzenleme / rotasyonla azalt',
                'Önlem tamamlanıncaya kadar uygun KKD kullanımını zorunlu kıl',
                'Önlem sonrası akredite laboratuvar ile doğrulama ölçümü yaptır',
            ],
        };
    }

    /** Satırdan otomatik kategori kodu belirler. */
    public static function satirKategorisi(array $s): string
    {
        if (! empty($s['kategori_kod']) && isset(static::kategoriler()[$s['kategori_kod']])) {
            return (string) $s['kategori_kod'];
        }

        $p = mb_strtolower((string) ($s['parametre'] ?? ''), 'UTF-8');
        $b = mb_strtolower((string) ($s['birim'] ?? ''), 'UTF-8');
        $g = mb_strtolower((string) ($s['grup'] ?? ''), 'UTF-8');

        return match (true) {
            str_contains($p, 'gürültü') || str_contains($p, 'gurultu') || str_contains($b, 'db') => 'gurultu',
            str_contains($p, 'titreşim') || str_contains($p, 'titresim') || str_contains($b, 'm/s²') || str_contains($b, 'm/s2') => 'titresim',
            str_contains($p, 'aydınlatma') || str_contains($p, 'aydinlatma') || str_contains($b, 'lüks') || str_contains($b, 'lux') => 'aydinlatma',
            str_contains($p, 'wbgt') || str_contains($b, 'wbgt') => 'wbgt',
            str_contains($p, 'pmv') || str_contains($p, 'termal') || str_contains($b, 'pmv') => 'pmv',
            str_contains($g, 'toz') || str_contains($p, 'toz') || str_contains($p, 'silika') || str_contains($p, 'kuvars') || str_contains($p, 'asbest') => 'toz',
            str_contains($g, 'kimyasal') || str_contains($p, 'voc') || str_contains($p, 'duman') || str_contains($b, 'ppm') => 'kimyasal',
            default => 'genel',
        };
    }

    /**
     * Kategori bazlı uygun / önlem gerekli / sınır dışı özet tablosu.
     *
     * @param  array<int, array<string, mixed>>  $satirlar
     * @return array<int, array{kod: string, ad: string, toplam: int, uygun: int, sinir: int, asim: int, bekliyor: int}>
     */
    public static function kategoriOzeti(array $satirlar): array
    {
        $etiketler = [
            'gurultu' => 'Gürültü',
            'titresim' => 'Titreşim',
            'toz' => 'Toz Maruziyeti',
            'kimyasal' => 'Kimyasal Buhar & Gaz',
            'aydinlatma' => 'Aydınlatma',
            'wbgt' => 'Sıcak Ortam (WBGT)',
            'pmv' => 'Termal Konfor (PMV)',
            'genel' => 'Diğer Ölçümler',
        ];

        $ozet = [];
        foreach ($satirlar as $s) {
            $kod = static::satirKategorisi($s);
            if (! isset($ozet[$kod])) {
                $ozet[$kod] = [
                    'kod' => $kod,
                    'ad' => $etiketler[$kod] ?? 'Diğer',
                    'toplam' => 0,
                    'uygun' => 0,
                    'sinir' => 0,
                    'asim' => 0,
                    'bekliyor' => 0,
                ];
            }
            $ozet[$kod]['toplam']++;
            $sonuc = (string) ($s['sonuc'] ?? 'bekliyor');
            if (isset($ozet[$kod][$sonuc])) {
                $ozet[$kod][$sonuc]++;
            } else {
                $ozet[$kod]['bekliyor']++;
            }
        }

        return array_values($ozet);
    }

    /** Otomatik değerlendirme görüşü paragrafı üretir (raporlarda düzenlenebilir özet). */
    public static function otomatikDegerlendirmeGorusu(array $satirlar, string $labYetkiDurumu = 'evet'): string
    {
        $toplam = count($satirlar);
        if ($toplam === 0) {
            return 'Henüz değerlendirilecek ortam ölçümü kaydı bulunmamaktadır.';
        }

        $uygun = 0;
        $sinir = 0;
        $asim = 0;
        $asimYerleri = [];
        foreach ($satirlar as $s) {
            $sonuc = $s['sonuc'] ?? 'bekliyor';
            if ($sonuc === 'uygun') {
                $uygun++;
            } elseif ($sonuc === 'sinir') {
                $sinir++;
            } elseif ($sonuc === 'asim') {
                $asim++;
                $asimYerleri[] = trim(($s['parametre'] ?? 'Ölçüm').(filled($s['bolge'] ?? null) ? ' ('.$s['bolge'].')' : ''));
            }
        }

        $parcalar = [
            sprintf(
                'Toplam %d ortam/kişisel maruziyet ölçümü incelenmiştir: %d ölçüm yasal/referans sınırlar içinde (Uygun), %d ölçüm eylem/erken uyarı bölgesinde (Önlem Gerekli), %d ölçüm ise sınır değer aşımı / yetersiz düzeydedir.',
                $toplam,
                $uygun,
                $sinir,
                $asim
            ),
        ];

        if ($asim > 0) {
            $parcalar[] = 'Öncelikli müdahale gerektiren noktalar: '.implode('; ', array_slice($asimYerleri, 0, 6)).($asim > 6 ? ' ve diğerleri' : '').'. Bu alanlarda kaynakta mühendislik önlemleri tamamlanıncaya kadar uygun KKD kullandırılmalı ve iyileştirme sonrası kontrol ölçümü tekrarlanmalıdır.';
        } elseif ($sinir > 0) {
            $parcalar[] = 'Sınır değer aşımı bulunmamakla birlikte eylem/erken uyarı seviyesindeki noktalarda önleyici kontrol ve periyodik sağlık gözetimi sürdürülmelidir.';
        } else {
            $parcalar[] = 'Ölçümü tamamlanan tüm parametreler ilgili mevzuat ve standart sınırları içerisindedir; proses, ekipman veya yerleşim değişikliğinde ölçümler tekrarlanmalıdır.';
        }

        $sinerji = static::kimyasalToplamEtkiAnalizi($satirlar);
        foreach ($sinerji as $sin) {
            $parcalar[] = 'Çoklu kimyasal etki notu — '.$sin['mesaj'];
        }

        if ($labYetkiDurumu === 'hayir') {
            $parcalar[] = 'KRİTİK UYARI: Ölçümü yapan laboratuvarın İSGÜM yeterlik/ön yeterlik belgesi bulunmadığından RG 27.01.2023/32086 kapsamında ölçümler geçerli sayılmaz; yetkili laboratuvara yeniden yaptırılmalıdır.';
        } elseif ($labYetkiDurumu === 'bilmiyorum') {
            $parcalar[] = 'Not: Ölçümü yapan laboratuvarın geçerli İSGÜM yeterlik/ön yeterlik belgesi dosyaya eklenerek doğrulanmalıdır.';
        }

        return implode(' ', $parcalar);
    }

    /** Aktif ölçümlere göre geçerli Türk İSG mevzuatı ve standart dayanakları listesi. */
    public static function mevzuatDayanaklari(array $satirlar): array
    {
        $dayanak = [
            '6331 Sayılı İş Sağlığı ve Güvenliği Kanunu m.10 (Risk Değerlendirmesi ve Kontrol)',
            'İş Hijyeni Ölçüm, Test ve Analizleri Hakkında Yönetmelik (RG 27.01.2023/32086)',
        ];

        $kategoriler = static::kategoriler();
        foreach ($satirlar as $s) {
            $kod = static::satirKategorisi($s);
            if (isset($kategoriler[$kod]['mevzuat'])) {
                $dayanak[] = $kategoriler[$kod]['mevzuat'];
            }
        }

        return array_values(array_unique($dayanak));
    }

    /**
     * Excel'den veya metinden 3 sütunlu toplu ölçüm yapıştırma ayrıştırıcısı.
     * Biçim: "Bölge ; Parametre / Görev ; Ölçülen Değer [; Sınır] [; Birim]" (tab veya noktalı virgül).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function topluMetindenSatirlar(string $metin, string $kategori = 'aydinlatma'): array
    {
        $satirlar = [];
        $hamSatirlar = preg_split('/\r\n|\r|\n/', trim($metin)) ?: [];

        $varsayilan = match ($kategori) {
            'gurultu' => ['param' => 'Gürültü Maruziyeti (LEX,8h)', 'grup' => 'Fiziksel Etkenler', 'birim' => 'dB(A)', 'sinir' => '87'],
            'titresim' => ['param' => 'El-Kol Titreşimi (A(8))', 'grup' => 'Fiziksel Etkenler', 'birim' => 'm/s²', 'sinir' => '5'],
            'toz' => ['param' => 'Solunabilir Toz', 'grup' => 'Toz Maruziyeti', 'birim' => 'mg/m³', 'sinir' => '5'],
            'kimyasal' => ['param' => 'Kimyasal Maruziyet', 'grup' => 'Kimyasal Maruziyet', 'birim' => 'mg/m³', 'sinir' => null],
            'wbgt' => ['param' => 'Sıcak Ortam — WBGT (TS EN ISO 7243)', 'grup' => 'Fiziksel Etkenler', 'birim' => '°C WBGT', 'sinir' => '28'],
            'pmv' => ['param' => 'Termal Konfor — PMV/PPD (TS EN ISO 7730)', 'grup' => 'Fiziksel Etkenler', 'birim' => 'PMV', 'sinir' => '±0.5'],
            default => ['param' => 'Aydınlatma Şiddeti', 'grup' => 'Fiziksel Etkenler', 'birim' => 'lüks', 'sinir' => '300'],
        };

        foreach ($hamSatirlar as $ham) {
            $ham = trim($ham);
            if ($ham === '') {
                continue;
            }
            $parcalar = str_contains($ham, "\t")
                ? explode("\t", $ham)
                : explode(';', $ham);
            $parcalar = array_map('trim', $parcalar);

            // Başlık satırını atla
            if (isset($parcalar[2]) && ! is_numeric(str_replace(',', '.', $parcalar[2])) && str_contains(mb_strtolower($parcalar[0], 'UTF-8'), 'yer')) {
                continue;
            }

            $bolge = $parcalar[0] ?? '';
            $param = ($parcalar[1] ?? '') !== '' ? $parcalar[1] : $varsayilan['param'];
            $olculen = $parcalar[2] ?? null;
            $sinir = ($parcalar[3] ?? '') !== '' ? $parcalar[3] : $varsayilan['sinir'];
            $birim = ($parcalar[4] ?? '') !== '' ? $parcalar[4] : $varsayilan['birim'];

            $sonuc = 'bekliyor';
            $not = null;
            $oSayi = static::sayiyaCevir($olculen);
            $sSayi = static::sayiyaCevir($sinir);

            if ($oSayi !== null) {
                if ($kategori === 'pmv') {
                    $h = static::pmvHesapla($oSayi);
                    $sonuc = $h['sonuc'];
                    $not = $h['aciklama'];
                } elseif ($kategori === 'aydinlatma' && $sSayi !== null && $sSayi > 0) {
                    $h = static::aydinlatmaHesapla($oSayi, null, $sSayi);
                    $sonuc = $h['sonuc'];
                    $not = $h['aciklama'];
                } elseif ($kategori === 'gurultu') {
                    $h = static::gurultuHesapla($oSayi);
                    $sonuc = $h['sonuc'];
                    $not = $h['aciklama'];
                } elseif ($sSayi !== null && $sSayi > 0) {
                    $sonuc = $oSayi > $sSayi ? 'asim' : ($oSayi >= $sSayi * 0.5 ? 'sinir' : 'uygun');
                }
            }

            $satirlar[] = [
                'parametre' => $param,
                'grup' => $varsayilan['grup'],
                'kategori_kod' => $kategori,
                'olcum_tipi' => 'ortam',
                'bolge' => $bolge,
                'periyot_ay' => 24,
                'olcum_tarihi' => null,
                'sonraki_olcum_tarihi' => null,
                'laboratuvar' => null,
                'yetki_no' => null,
                'rapor_no' => null,
                'olculen_deger' => $olculen !== '' ? $olculen : null,
                'belirsizlik' => null,
                'calisan_ad' => null,
                'sinir_deger' => $sinir,
                'birim' => $birim,
                'sonuc' => $sonuc,
                'not' => $not,
            ];
        }

        return $satirlar;
    }

    public static function sayiyaCevir(mixed $v): ?float
    {
        if ($v === null) {
            return null;
        }
        $temiz = str_replace(',', '.', trim((string) $v));

        return is_numeric($temiz) ? (float) $temiz : null;
    }
}
