<?php

namespace App\Support;

/**
 * İş Kazası Maliyet Analizi — Buzdağı Modeli Hesap Motoru (5510 m.18 + 13 Doğrudan + 13 Dolaylı).
 *
 * Dayanaklar:
 *  - 5510 Sayılı Sosyal Sigortalar ve Genel Sağlık Sigortası Kanunu m.18:
 *    İş kazasında geçici iş göremezlik ödeneği 1. günden itibaren ödenir;
 *    ayakta tedavide günlük kazancın 2/3'ü, yatarak tedavide 1/2'si SGK tarafından karşılanır.
 *    İşveren ücret farkını tamamladığında ayakta 1/3, yatarak 1/2 işverene yansır.
 *  - Frank Bird / HSE Buzdağı (Iceberg) Maliyet Modeli:
 *    Görünen doğrudan maliyetlerin altında kalan görünmeyen dolaylı maliyetler,
 *    Eşdeğer Satış Cirosu ve Önleme Yatırımı ROI Çarpanı.
 */
class KazaMaliyetiHesapMotoru
{
    public const TEDAVI_TIPLERI = [
        'ayakta' => 'Ayakta Tedavi (5510 m.18 — SGK 2/3, Fark 1/3)',
        'yatarak' => 'Yatarak Tedavi (5510 m.18 — SGK 1/2, Fark 1/2)',
    ];

    public const ROL_ETIKETLERI = [
        'calisan' => 'Çalışan Saati',
        'igu' => 'İGU / İH Saati',
        'yonetici' => 'Yönetici Saati',
        'sabit' => 'Direkt TL',
    ];

    /**
     * 13 Doğrudan (Görünen — Buzdağı Üstü) Maliyet Kalemi Kataloğu.
     *
     * @return array<string, array{ad: string, aciklama: string, otomatik?: bool}>
     */
    public static function dogrudanKatalog(): array
    {
        return [
            'sgk_ucret_farki' => [
                'ad' => '5510 m.18 SGK Geçici İş Göremezlik Ücret Farkı',
                'aciklama' => 'İstirahat günü × günlük brüt ücret üzerinden SGK ödeneği (ayakta 2/3, yatarak 1/2) sonrası işverence tamamlanan fark.',
                'otomatik' => true,
            ],
            'kaza_gunu_ucreti' => [
                'ad' => 'Kaza Günü Kayıp Çalışma Ücreti',
                'aciklama' => 'Kaza günü işyerinde çalışılamayan ancak işverence ödenen tam günlük ücret.',
            ],
            'ilk_mudahale_nakil' => [
                'ad' => 'İlk Müdahale, Ambulans ve Hastane Nakil Giderleri',
                'aciklama' => 'Özel ambulans, acil servis ulaşım, sarf malzeme ve refakat giderleri.',
            ],
            'ilac_tedavi_farki' => [
                'ad' => 'SGK Dışı Tedavi, İlaç, Protez ve Fizik Tedavi Farkları',
                'aciklama' => 'Özel hastane fark ücreti, medikal malzeme, ortez/protez ve rehabilitasyon.',
            ],
            'makine_ekipman_hasari' => [
                'ad' => 'Makine, Tezgâh ve İş Ekipmanı Hasarı / Onarımı',
                'aciklama' => 'Kazada hasar gören makine, yedek parça, kalıp veya araç onarım bedeli.',
            ],
            'hammadde_urun_fire' => [
                'ad' => 'Hammadde, Yarı Mamul ve Ürün Fire / Hasarı',
                'aciklama' => 'Kaza anında bozulan üretim partisi, dökülen kimyasal veya hurda malzeme.',
            ],
            'bina_tesis_hasari' => [
                'ad' => 'Bina, Tesisat, Raf veya Saha Altyapı Hasarı',
                'aciklama' => 'Elektrik panosu, boru hattı, raf sistemi veya yapısal onarım masrafı.',
            ],
            'uretim_durusu_dogrudan' => [
                'ad' => 'Hat / Makine Doğrudan Üretim Duruş Maliyeti',
                'aciklama' => 'Olay yeri incelemesi ve onarım boyunca duran üretim hattının brüt katkı kaybı.',
            ],
            'idari_para_cezasi' => [
                'ad' => '6331 / 5510 İdari Para Cezaları',
                'aciklama' => 'SGK geç bildirim, tespit edilen mevzuat ihlalleri veya teftiş cezaları.',
            ],
            'sgk_rucu_tazminat' => [
                'ad' => 'SGK Rücu Davası & Maddi/Manevi Tazminat Karşılığı',
                'aciklama' => 'İşveren kusur oranına göre SGK rücu talebi ve uzlaşma/tazminat bedeli.',
            ],
            'hukuk_avukatlik' => [
                'ad' => 'Avukatlık, Bilirkişi ve Yargılama Giderleri',
                'aciklama' => 'Ceza/hukuk dosyası vekâlet ücreti, teknik bilirkişi ve dosya masrafları.',
            ],
            'sigorta_prim_artisi' => [
                'ad' => 'Sigorta Poliçesi Hasarsızlık Kaybı / Prim Artışı',
                'aciklama' => 'İşveren mali mesuliyet, makine kırılması veya ferdi kaza prim artışı.',
            ],
            'diger_dogrudan' => [
                'ad' => 'Diğer Doğrudan Maliyetler',
                'aciklama' => 'Olay yeri temizliği, tehlikeli atık bertarafı, geçici ekipman kiralama vb.',
            ],
        ];
    }

    /**
     * 13 Dolaylı (Görünmeyen — Buzdağı Altı) Maliyet Kalemi Kataloğu.
     *
     * @return array<string, array{ad: string, aciklama: string, rol: string}>
     */
    public static function dolayliKatalog(): array
    {
        return [
            'kaza_inceleme_suresi' => [
                'ad' => 'Kaza İnceleme ve Kök Neden Analizi Zamanı',
                'aciklama' => 'İGU, İH ve saha ekibinin olay yeri incelemesi, tanık görüşmesi ve raporlama saati.',
                'rol' => 'igu',
            ],
            'sgk_resmi_bildirim' => [
                'ad' => 'SGK, Kolluk ve Resmî Bildirim / Dosyalama Süresi',
                'aciklama' => '3 iş günü SGK bildirimi, kolluk tutanağı ve İSG arşiv kayıtlarının hazırlanması.',
                'rol' => 'igu',
            ],
            'teftis_denetim_hazirligi' => [
                'ad' => 'Müfettiş / Teftiş Hazırlığı ve İfade Süreleri',
                'aciklama' => 'İş müfettişi incelemesi, savcılık/kolluk ifade süreçleri ve belge sunumu.',
                'rol' => 'yonetici',
            ],
            'isg_kurulu_toplantisi' => [
                'ad' => 'Olağanüstü İSG Kurulu ve Yönetim Değerlendirme Toplantısı',
                'aciklama' => 'Yönetici, birim amirleri, İGU/İH ve çalışan temsilcisi toplantı saatleri.',
                'rol' => 'yonetici',
            ],
            'olay_ani_duran_calisanlar' => [
                'ad' => 'Olay Anında İşi Bırakan / Yardım Eden Çalışanların Kayıp Süresi',
                'aciklama' => 'Kaza anında panik, yardım veya merak nedeniyle üretimi durduran tüm çalışan saatleri.',
                'rol' => 'calisan',
            ],
            'kazazede_verim_kaybi' => [
                'ad' => 'Kazazedenin İşe Dönüş Sonrası Verim Düşüşü',
                'aciklama' => 'İyileşme ve adaptasyon sürecinde tam kapasite çalışılamayan eşdeğer saatler.',
                'rol' => 'calisan',
            ],
            'ikame_personel_fazla_mesai' => [
                'ad' => 'İkame Personel ve Fazla Mesai / Vardiya Maliyeti',
                'aciklama' => 'Kazazedenin işini kapatmak için yapılan fazla mesai ve ek vardiya saatleri.',
                'rol' => 'calisan',
            ],
            'yeni_personel_ise_alim' => [
                'ad' => 'Geçici / Yeni Personel İşe Alım, Oryantasyon ve Eğitim',
                'aciklama' => 'İK görüşmeleri, işbaşı eğitimi, İSG eğitimi ve süpervizyon saatleri.',
                'rol' => 'yonetici',
            ],
            'ekipman_yeniden_devreye' => [
                'ad' => 'Makine Yeniden Kurulum, Kalibrasyon ve Güvenlik Kontrolü',
                'aciklama' => 'Bakım ekibinin onarım sonrası test, koruyucu montajı ve devreye alma saati.',
                'rol' => 'calisan',
            ],
            'teslimat_gecikme_cezasi' => [
                'ad' => 'Müşteri Teslimat Gecikmesi / Sözleşme Ceza Bedeli',
                'aciklama' => 'Termin gecikmesi nedeniyle ödenen gecikme cezası veya acil nakliye farkı.',
                'rol' => 'sabit',
            ],
            'siparis_musteri_kaybi' => [
                'ad' => 'İptal Edilen Sipariş, Müşteri ve Kurumsal İtibar Kaybı',
                'aciklama' => 'İhale/tedarikçi puanı düşüşü veya iptal olan siparişin net kâr kaybı.',
                'rol' => 'sabit',
            ],
            'moral_motivasyon_etkisi' => [
                'ad' => 'Ekip Moral Düşüşü, Devamsızlık ve İşgücü Devir Etkisi',
                'aciklama' => 'Kaza sonrası ekip genelindeki yavaşlama ve artan devamsızlık saatleri.',
                'rol' => 'calisan',
            ],
            'diger_dolayli' => [
                'ad' => 'Diğer Dolaylı Maliyetler',
                'aciklama' => 'Tedarik zinciri aksaması, taşeron gecikme talebi, ek denetim danışmanlığı vb.',
                'rol' => 'sabit',
            ],
        ];
    }

    /** Boş / varsayılan 13 doğrudan kalem dizisi. */
    public static function varsayilanDogrudan(): array
    {
        $out = [];
        foreach (static::dogrudanKatalog() as $kod => $meta) {
            $out[$kod] = ['tutar' => 0.0, 'not' => ''];
        }

        return $out;
    }

    /** Boş / varsayılan 13 dolaylı kalem dizisi. */
    public static function varsayilanDolayli(): array
    {
        $out = [];
        foreach (static::dolayliKatalog() as $kod => $meta) {
            $out[$kod] = ['saat' => 0.0, 'tutar' => 0.0, 'rol' => $meta['rol'], 'not' => ''];
        }

        return $out;
    }

    /**
     * Sektör ortalaması 1:4 Buzdağı kuralıyla doğrudan toplam tutarı baz alarak dolaylı kalemleri orantılı doldurur.
     *
     * @return array<string, array{saat: float, tutar: float, rol: string, not: string}>
     */
    public static function sektorOrtalamasiDolayliDagitim(float $dogrudanToplamTl, float $carpan = 4.0): array
    {
        $kalemler = static::varsayilanDolayli();
        $hedefDolayli = round(max(0.0, $dogrudanToplamTl) * max(0.0, $carpan), 2);

        if ($hedefDolayli <= 0.0) {
            return $kalemler;
        }

        // Toplam ağırlık = 1.00 (%100); son kaleme yuvarlama farkı eklenerek tam hedef tutar korunur.
        $agirliklar = [
            'olay_ani_duran_calisanlar' => 0.25,
            'ikame_personel_fazla_mesai' => 0.20,
            'kazazede_verim_kaybi' => 0.12,
            'yeni_personel_ise_alim' => 0.10,
            'kaza_inceleme_suresi' => 0.08,
            'teslimat_gecikme_cezasi' => 0.08,
            'siparis_musteri_kaybi' => 0.08,
            'teftis_denetim_hazirligi' => 0.05,
            'sgk_resmi_bildirim' => 0.04,
        ];

        $dagitilan = 0.0;
        $kodlar = array_keys($agirliklar);
        $sonKod = end($kodlar);
        $etiket = '1:'.rtrim(rtrim(number_format($carpan, 2, ',', '.'), '0'), ',').' Buzdağı sektör ortalaması tahmini';

        foreach ($agirliklar as $kod => $oran) {
            $tutar = $kod === $sonKod
                ? round($hedefDolayli - $dagitilan, 2)
                : round($hedefDolayli * $oran, 2);
            $dagitilan = round($dagitilan + $tutar, 2);

            $kalemler[$kod] = [
                'saat' => 0.0,
                'tutar' => max(0.0, $tutar),
                'rol' => 'sabit',
                'not' => $etiket,
            ];
        }

        return $kalemler;
    }

    /**
     * 5510 Sayılı Kanun m.18 SGK geçici iş göremezlik ödeneği ve işveren ücret farkı hesabı.
     *
     * @return array{
     *     tedavi_tipi: string,
     *     istirahat_gunu: int,
     *     gunluk_brut_ucret: float,
     *     sgk_orani: float,
     *     isveren_fark_orani: float,
     *     toplam_brut_ucret_tl: float,
     *     sgk_odenegi_tl: float,
     *     isveren_farki_tl: float,
     *     aciklama: string
     * }
     */
    public static function sgk5510Hesapla(
        string $tedaviTipi,
        int $istirahatGunu,
        float $gunlukBrutUcret,
        bool $isverenFarkOduyorMu = true,
    ): array {
        $tip = $tedaviTipi === 'yatarak' ? 'yatarak' : 'ayakta';
        $gun = max(0, $istirahatGunu);
        $gunluk = max(0.0, $gunlukBrutUcret);

        $sgkOrani = $tip === 'yatarak' ? 0.5 : (2 / 3);
        $farkOrani = 1.0 - $sgkOrani;
        $toplamBrut = round($gun * $gunluk, 2);
        $sgkOdenegi = round($toplamBrut * $sgkOrani, 2);
        $isverenFarki = $isverenFarkOduyorMu ? round($toplamBrut - $sgkOdenegi, 2) : 0.0;

        $aciklama = $tip === 'yatarak'
            ? "5510 m.18 (Yatarak): {$gun} gün × ".number_format($gunluk, 2, ',', '.').' TL → SGK 1/2 ('.number_format($sgkOdenegi, 2, ',', '.').' TL), işveren farkı 1/2 ('.number_format($isverenFarki, 2, ',', '.').' TL).'
            : "5510 m.18 (Ayakta): {$gun} gün × ".number_format($gunluk, 2, ',', '.').' TL → SGK 2/3 ('.number_format($sgkOdenegi, 2, ',', '.').' TL), işveren farkı 1/3 ('.number_format($isverenFarki, 2, ',', '.').' TL).';

        return [
            'tedavi_tipi' => $tip,
            'istirahat_gunu' => $gun,
            'gunluk_brut_ucret' => $gunluk,
            'sgk_orani' => round($sgkOrani * 100, 2),
            'isveren_fark_orani' => round($farkOrani * 100, 2),
            'toplam_brut_ucret_tl' => $toplamBrut,
            'sgk_odenegi_tl' => $sgkOdenegi,
            'isveren_farki_tl' => $isverenFarki,
            'aciklama' => $aciklama,
        ];
    }

    /**
     * Tüm maliyet kalemlerini ve yönetim karar göstergelerini (Buzdağı çarpanı, Eşdeğer Ciro, Önleme ROI) hesaplar.
     *
     * @param  array<string, mixed>  $girdi
     * @return array<string, mixed>
     */
    public static function hesapla(array $girdi): array
    {
        $sgk = static::sgk5510Hesapla(
            (string) ($girdi['tedavi_tipi'] ?? 'ayakta'),
            (int) ($girdi['istirahat_gunu'] ?? 0),
            (float) ($girdi['gunluk_brut_ucret'] ?? 0),
            (bool) ($girdi['isveren_fark_oduyor_mu'] ?? true),
        );

        $ucretler = [
            'calisan' => max(0.0, (float) ($girdi['saatlik_ucret_calisan'] ?? 250)),
            'igu' => max(0.0, (float) ($girdi['saatlik_ucret_igu'] ?? 650)),
            'yonetici' => max(0.0, (float) ($girdi['saatlik_ucret_yonetici'] ?? 900)),
            'sabit' => 0.0,
        ];

        $hamDogrudan = (array) ($girdi['dogrudan_kalemler'] ?? []);
        $dogrudanSatirlar = [];
        $dogrudanToplam = 0.0;

        foreach (static::dogrudanKatalog() as $kod => $meta) {
            $kayit = (array) ($hamDogrudan[$kod] ?? []);
            $tutar = $kod === 'sgk_ucret_farki'
                ? $sgk['isveren_farki_tl']
                : max(0.0, round((float) ($kayit['tutar'] ?? 0), 2));

            $dogrudanToplam = round($dogrudanToplam + $tutar, 2);
            $dogrudanSatirlar[$kod] = [
                'kod' => $kod,
                'ad' => $meta['ad'],
                'aciklama' => $meta['aciklama'],
                'otomatik' => (bool) ($meta['otomatik'] ?? false),
                'tutar' => $tutar,
                'not' => trim((string) ($kayit['not'] ?? '')),
            ];
        }

        $hamDolayli = (array) ($girdi['dolayli_kalemler'] ?? []);
        $dolayliSatirlar = [];
        $dolayliToplam = 0.0;
        $toplamKayipSaat = 0.0;

        foreach (static::dolayliKatalog() as $kod => $meta) {
            $kayit = (array) ($hamDolayli[$kod] ?? []);
            $rol = array_key_exists((string) ($kayit['rol'] ?? ''), self::ROL_ETIKETLERI)
                ? (string) $kayit['rol']
                : $meta['rol'];
            $saat = $rol === 'sabit' ? 0.0 : max(0.0, round((float) ($kayit['saat'] ?? 0), 2));
            $saatlikBirim = $ucretler[$rol] ?? 0.0;
            $saatTutari = round($saat * $saatlikBirim, 2);
            $ekTutar = max(0.0, round((float) ($kayit['tutar'] ?? 0), 2));
            $satirToplam = round($saatTutari + $ekTutar, 2);

            $toplamKayipSaat = round($toplamKayipSaat + $saat, 2);
            $dolayliToplam = round($dolayliToplam + $satirToplam, 2);

            $dolayliSatirlar[$kod] = [
                'kod' => $kod,
                'ad' => $meta['ad'],
                'aciklama' => $meta['aciklama'],
                'rol' => $rol,
                'rol_etiket' => self::ROL_ETIKETLERI[$rol] ?? $rol,
                'saat' => $saat,
                'saatlik_birim' => $saatlikBirim,
                'saat_tutari' => $saatTutari,
                'tutar' => $ekTutar,
                'toplam' => $satirToplam,
                'not' => trim((string) ($kayit['not'] ?? '')),
            ];
        }

        $genelToplam = round($dogrudanToplam + $dolayliToplam, 2);
        $dogrudanPay = $genelToplam > 0 ? round(($dogrudanToplam / $genelToplam) * 100, 1) : 0.0;
        $dolayliPay = $genelToplam > 0 ? round(100.0 - $dogrudanPay, 1) : 0.0;
        $buzdagiCarpani = $dogrudanToplam > 0 ? round($dolayliToplam / $dogrudanToplam, 2) : 0.0;

        $netKarMarji = max(0.1, min(100.0, (float) ($girdi['net_kar_marji_yuzde'] ?? 10)));
        $esdegerCiro = $genelToplam > 0 ? round($genelToplam / ($netKarMarji / 100), 2) : 0.0;

        $onlemeYatirimi = max(0.0, round((float) ($girdi['onleme_yatirimi_tl'] ?? 0), 2));
        $onlemeRoi = ($onlemeYatirimi > 0 && $genelToplam > 0) ? round($genelToplam / $onlemeYatirimi, 2) : null;

        // En yüksek 5 maliyet kalemi (yönetici özet grafiği için)
        $enYuksekKalemler = collect($dogrudanSatirlar)
            ->map(fn ($s) => ['ad' => $s['ad'], 'tur' => 'Doğrudan', 'tutar' => $s['tutar']])
            ->merge(collect($dolayliSatirlar)->map(fn ($s) => ['ad' => $s['ad'], 'tur' => 'Dolaylı', 'tutar' => $s['toplam']]))
            ->filter(fn ($s) => $s['tutar'] > 0)
            ->sortByDesc('tutar')
            ->take(5)
            ->values()
            ->all();

        $yorum = static::yoneticiYorumu($genelToplam, $buzdagiCarpani, $netKarMarji, $esdegerCiro, $onlemeYatirimi, $onlemeRoi);

        return [
            'sgk' => $sgk,
            'dogrudan_satirlar' => $dogrudanSatirlar,
            'dolayli_satirlar' => $dolayliSatirlar,
            'dogrudan_toplam_tl' => $dogrudanToplam,
            'dolayli_toplam_tl' => $dolayliToplam,
            'genel_toplam_tl' => $genelToplam,
            'dogrudan_pay_yuzde' => $dogrudanPay,
            'dolayli_pay_yuzde' => $dolayliPay,
            'buzdagi_carpani' => $buzdagiCarpani,
            'toplam_kayip_saat' => $toplamKayipSaat,
            'net_kar_marji_yuzde' => $netKarMarji,
            'esdeger_ciro_tl' => $esdegerCiro,
            'onleme_yatirimi_tl' => $onlemeYatirimi,
            'onleme_roi_carpani' => $onlemeRoi,
            'en_yuksek_kalemler' => $enYuksekKalemler,
            'yorum' => $yorum,
        ];
    }

    private static function yoneticiYorumu(
        float $genelToplam,
        float $buzdagi,
        float $marj,
        float $ciro,
        float $onleme,
        ?float $roi,
    ): string {
        if ($genelToplam <= 0) {
            return 'Maliyet kalemleri girildiğinde Buzdağı çarpanı, eşdeğer satış cirosu ve önleme yatırımı ROI analizi otomatik üretilir.';
        }

        $parcalar = [
            'Bu iş kazasının işletmeye toplam maliyeti '.self::tl($genelToplam).' olarak hesaplanmıştır.',
        ];

        if ($buzdagi > 0) {
            $parcalar[] = 'Buzdağı çarpanı '.number_format($buzdagi, 2, ',', '.').'× olup görünen her 1 TL doğrudan maliyete karşılık '.number_format($buzdagi, 2, ',', '.').' TL görünmeyen dolaylı maliyet oluşmuştur.';
        }

        $parcalar[] = '%'.number_format($marj, 1, ',', '.').' net kâr marjı varsayımıyla bu zararı telafi etmek için '.self::tl($ciro).' ek satış cirosu üretilmesi gerekmektedir.';

        if ($roi !== null && $onleme > 0) {
            $parcalar[] = 'Kazayı önleyecek '.self::tl($onleme).' tutarındaki İSG yatırımı dikkate alındığında kaza maliyeti, önleme yatırımının '.number_format($roi, 2, ',', '.').' katıdır.';
        }

        return implode(' ', $parcalar);
    }

    /** Hazır gerçekçi örnek senaryolar ("Örnekle Dene"). */
    public static function ornekSenaryo(string $anahtar): array
    {
        $dogrudan = static::varsayilanDogrudan();
        $dolayli = static::varsayilanDolayli();

        if ($anahtar === 'yuksekten_dusme') {
            $dogrudan['kaza_gunu_ucreti']['tutar'] = 1800;
            $dogrudan['ilk_mudahale_nakil']['tutar'] = 4500;
            $dogrudan['ilac_tedavi_farki']['tutar'] = 28000;
            $dogrudan['uretim_durusu_dogrudan']['tutar'] = 45000;
            $dogrudan['idari_para_cezasi']['tutar'] = 65000;
            $dogrudan['sgk_rucu_tazminat']['tutar'] = 180000;
            $dogrudan['hukuk_avukatlik']['tutar'] = 35000;

            $dolayli['kaza_inceleme_suresi']['saat'] = 24;
            $dolayli['sgk_resmi_bildirim']['saat'] = 10;
            $dolayli['teftis_denetim_hazirligi']['saat'] = 32;
            $dolayli['isg_kurulu_toplantisi']['saat'] = 12;
            $dolayli['olay_ani_duran_calisanlar']['saat'] = 80;
            $dolayli['kazazede_verim_kaybi']['saat'] = 120;
            $dolayli['ikame_personel_fazla_mesai']['saat'] = 160;
            $dolayli['yeni_personel_ise_alim']['saat'] = 20;
            $dolayli['teslimat_gecikme_cezasi']['tutar'] = 95000;
            $dolayli['siparis_musteri_kaybi']['tutar'] = 120000;
            $dolayli['moral_motivasyon_etkisi']['saat'] = 60;

            return [
                'baslik' => 'Şantiye İskele / Yüksekten Düşme Maliyet Analizi (Örnek)',
                'tedavi_tipi' => 'yatarak',
                'istirahat_gunu' => 90,
                'gunluk_brut_ucret' => 1800,
                'isveren_fark_oduyor_mu' => true,
                'saatlik_ucret_calisan' => 280,
                'saatlik_ucret_igu' => 700,
                'saatlik_ucret_yonetici' => 1000,
                'net_kar_marji_yuzde' => 10,
                'onleme_yatirimi_tl' => 45000,
                'dogrudan_kalemler' => $dogrudan,
                'dolayli_kalemler' => $dolayli,
            ];
        }

        if ($anahtar === 'hafif_kesik') {
            $dogrudan['kaza_gunu_ucreti']['tutar'] = 1350;
            $dogrudan['ilk_mudahale_nakil']['tutar'] = 1200;
            $dogrudan['ilac_tedavi_farki']['tutar'] = 1500;
            $dogrudan['hammadde_urun_fire']['tutar'] = 2400;

            $dolayli['kaza_inceleme_suresi']['saat'] = 4;
            $dolayli['sgk_resmi_bildirim']['saat'] = 2;
            $dolayli['isg_kurulu_toplantisi']['saat'] = 2;
            $dolayli['olay_ani_duran_calisanlar']['saat'] = 10;
            $dolayli['kazazede_verim_kaybi']['saat'] = 16;
            $dolayli['ikame_personel_fazla_mesai']['saat'] = 20;

            return [
                'baslik' => 'Atölye El Kesilmesi Maliyet Analizi (Örnek)',
                'tedavi_tipi' => 'ayakta',
                'istirahat_gunu' => 5,
                'gunluk_brut_ucret' => 1350,
                'isveren_fark_oduyor_mu' => true,
                'saatlik_ucret_calisan' => 240,
                'saatlik_ucret_igu' => 600,
                'saatlik_ucret_yonetici' => 850,
                'net_kar_marji_yuzde' => 12,
                'onleme_yatirimi_tl' => 3500,
                'dogrudan_kalemler' => $dogrudan,
                'dolayli_kalemler' => $dolayli,
            ];
        }

        // Varsayılan: makine_sikisma (30 gün yatarak — klasik Buzdağı örneği)
        $dogrudan['kaza_gunu_ucreti']['tutar'] = 1500;
        $dogrudan['ilk_mudahale_nakil']['tutar'] = 2500;
        $dogrudan['ilac_tedavi_farki']['tutar'] = 8500;
        $dogrudan['makine_ekipman_hasari']['tutar'] = 18000;
        $dogrudan['hammadde_urun_fire']['tutar'] = 6000;
        $dogrudan['uretim_durusu_dogrudan']['tutar'] = 22000;

        $dolayli['kaza_inceleme_suresi']['saat'] = 12;
        $dolayli['sgk_resmi_bildirim']['saat'] = 6;
        $dolayli['teftis_denetim_hazirligi']['saat'] = 14;
        $dolayli['isg_kurulu_toplantisi']['saat'] = 6;
        $dolayli['olay_ani_duran_calisanlar']['saat'] = 36;
        $dolayli['kazazede_verim_kaybi']['saat'] = 48;
        $dolayli['ikame_personel_fazla_mesai']['saat'] = 64;
        $dolayli['ekipman_yeniden_devreye']['saat'] = 16;
        $dolayli['teslimat_gecikme_cezasi']['tutar'] = 25000;
        $dolayli['moral_motivasyon_etkisi']['saat'] = 24;

        return [
            'baslik' => 'Pres / Makine Sıkışması Maliyet Analizi (Örnek)',
            'tedavi_tipi' => 'yatarak',
            'istirahat_gunu' => 30,
            'gunluk_brut_ucret' => 1500,
            'isveren_fark_oduyor_mu' => true,
            'saatlik_ucret_calisan' => 250,
            'saatlik_ucret_igu' => 650,
            'saatlik_ucret_yonetici' => 900,
            'net_kar_marji_yuzde' => 10,
            'onleme_yatirimi_tl' => 25000,
            'dogrudan_kalemler' => $dogrudan,
            'dolayli_kalemler' => $dolayli,
        ];
    }

    public static function tl(float $deger): string
    {
        return number_format($deger, 2, ',', '.').' TL';
    }
}
