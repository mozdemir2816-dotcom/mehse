<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;
use ZipArchive;

/**
 * Bursa Şehir Hastanesi HAP (Hastane Afet ve Acil Durum Planı) yıllık veri yönetimi,
 * canlı tutarlılık denetimi, 1.443 sayfalık şablon-korumalı yüksek hızlı Word (.docx)
 * güncelleme, kapsamlı KVKK maskeleme ve Master Excel üretimi.
 */
class HapYonetimServisi
{
    /** Word çıktısında her zaman düzeltilen, şablonda tek anlamlı olduğu doğrulanmış yazım hataları. */
    public const YAZIM_DUZELTMELERI = [
        '0/07/2018 tarih ve 30474' => '10/07/2018 tarih ve 30474',
        'Uzm.Dr. Uzm. Dr.' => 'Uzm. Dr.',
        'MÜDAHELE' => 'MÜDAHALE',
        'Dış Kuramlarla' => 'Dış Kurumlarla',
        'Bursa Şehir Hastanesiacil' => 'Bursa Şehir Hastanesi Acil',
        // 21.12.2026 Word uzman incelemesi — yazım düzeltme paketi (şablon değişmez, yalnız çıktı)
        'HAP Uygulama Yönetmeliği’nin 14’üncü maddesinde' => 'HAP Uygulama Yönetmeliği’nin 15’inci maddesinde',
        'Acil Durum Sonlandırma Formu (Form 33)' => 'Acil Durum Sonlandırma Formu (Form 32)',
        'Salgın Hastalık İnfluenza Ulusal Hazırlık Planı' => 'Pandemik İnfluenza Ulusal Hazırlık Planı',
        'Salgın Hastalıkye' => 'Salgın Hastalığa',
        'Saldırılafı Konusunda Güvenlikle İlgili Alınane Tedbirler' => 'Saldırıları Konusunda Güvenlikle İlgili Alınan Tedbirler',
        'Standart Operasyon Prosedürü Standart Operasyon Prosedürü' => 'Standart Operasyon Prosedürü',
        '(Bomba Tehdidi))' => '(Bomba Tehdidi)',
        'tarafından tarafından' => 'tarafından',
        'bitmesine kadar kadar' => 'bitmesine kadar',
        'servisi için için' => 'servisi için',
        'TAKİP FORMU FORMU' => 'TAKİP FORMU',
        'HASTALIKLARI UZMANI UZMANI' => 'HASTALIKLARI UZMANI',
        'kullanılan kullanılan' => 'kullanılan',
        'Yoğun Yoğun Bakım' => 'Yoğun Bakım',
        'Genel Genel Cerrahi' => 'Genel Cerrahi',
        'Toplam Toplam' => 'Toplam',
        'kan  kan ürün' => 'kan ürün',
        'hasta  hasta yakın' => 'hasta ve hasta yakın',
        'Birim Birim liderlerinden' => 'Birim liderlerinden',
        'p Birim ersonel' => 'personel',
        'Olay Yonetim' => 'Olay Yönetim',
        'Proseduru' => 'Prosedürü',
        'Prossedürü' => 'Prosedürü',
        'Presedürü' => 'Prosedürü',
        'Dökümantasyon' => 'Dokümantasyon',
        'Dökümantsyon' => 'Dokümantasyon',
        'müdahele' => 'müdahale',
        'Müdühale' => 'Müdahale',
        'Müdhale' => 'Müdahale',
        'hiç bir ' => 'hiçbir ',
        'gercekliştirilir' => 'gerçekleştirilir',
        'yönetmenlik' => 'yönetmelik',
        'laboratuar,' => 'laboratuvar,',
        'SUPERVİZOR' => 'SÜPERVİZÖR',
        'Cocuk Acil' => 'Çocuk Acil',
        'Coçuk' => 'Çocuk',
        'çocok' => 'çocuk',
        'Kadin Doğum' => 'Kadın Doğum',
        'DOĞUN ACİL' => 'DOĞUM ACİL',
        ' yada ' => ' ya da ',
        ' yâda ' => ' ya da ',
        'ihtiyac ' => 'ihtiyaç ',
        'ihtiyaclar' => 'ihtiyaçlar',
        'Uzmani' => 'Uzmanı',
        'duzeyini' => 'düzeyini',
        'Hastananin' => 'Hastanenin',
        'Yardınmcısı' => 'Yardımcısı',
        'Taliamtı' => 'Talimatı',
        'Taliamatları' => 'Talimatları',
        'Elektirik' => 'Elektrik',
        'enfeksyon' => 'enfeksiyon',
        'Opreasyon' => 'Operasyon',
        'Depatman' => 'Departman',
        'tarfından' => 'tarafından',
        'Raporlma' => 'Raporlama',
        'Merlezi' => 'Merkezi',
        'İletşim' => 'İletişim',
        'göden geçir' => 'gözden geçir',
        'Ttakip' => 'Takip',
        'Ceerahisi' => 'Cerrahisi',
        'Çerrahi' => 'Cerrahi',
        'Cenel Cer' => 'Genel Cer',
        'Hastalıları' => 'Hastalıkları',
        'Hastalikları' => 'Hastalıkları',
        'hastalrın' => 'hastaların',
        'hastalarıa' => 'hastalara',
        'Tedsvi Odsı' => 'Tedavi Odası',
        'Ğögüs' => 'Göğüs',
        'Gögüs' => 'Göğüs',
        'Hizmetlei' => 'Hizmetleri',
        'Persone Mesai' => 'Personel Mesai',
        'Sormlusu' => 'Sorumlusu',
        'Sorunlusu' => 'Sorumlusu',
        'Basanak' => 'Basamak',
        'Kalite ve estek' => 'Kalite ve Destek',
        'TRIYAJ' => 'TRİYAJ',
        'TAHLIYE' => 'TAHLİYE',
        'Tiyaj' => 'Triyaj',
        'organıze' => 'organize',
        'hakında' => 'hakkında',
        'Tasıma' => 'Taşıma',
        'Yuksek' => 'Yüksek',
        'yonelik' => 'yönelik',
        'duzenli' => 'düzenli',
    ];

    public static function anaKlasor(): string
    {
        return storage_path('app/private/hap');
    }

    public static function sablonKlasoru(): string
    {
        return self::anaKlasor().DIRECTORY_SEPARATOR.'sablonlar';
    }

    public static function arsivKlasoru(): string
    {
        return self::anaKlasor().DIRECTORY_SEPARATOR.'arsiv';
    }

    public static function veriYolu(): string
    {
        return self::anaKlasor().DIRECTORY_SEPARATOR.'hap_master_data.json';
    }

    /** @return array<string, mixed> */
    public static function veriOku(): array
    {
        $yol = self::veriYolu();
        if (! is_file($yol)) {
            return self::varsayilanVeri();
        }

        $ham = json_decode((string) file_get_contents($yol), true);

        return is_array($ham) ? $ham : self::varsayilanVeri();
    }

    /** @param array<string, mixed> $veri */
    public static function veriKaydet(array $veri, ?string $islem = null, ?string $aciklama = null): array
    {
        File::ensureDirectoryExists(self::anaKlasor());

        if ($islem !== null) {
            $gecmis = is_array($veri['revizyon_gecmisi'] ?? null) ? $veri['revizyon_gecmisi'] : [];
            array_unshift($gecmis, [
                'tarih' => now()->timezone('Europe/Istanbul')->format('d.m.Y H:i'),
                'islem' => $islem,
                'aciklama' => $aciklama ?? '',
            ]);
            $veri['revizyon_gecmisi'] = array_slice($gecmis, 0, 40);
        }

        file_put_contents(
            self::veriYolu(),
            json_encode($veri, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        );

        return $veri;
    }

    /** @return array<int, array{ad: string, boyut_kb: int, boyut_mb: float, guncelleme: string}> */
    public static function sablonListesi(): array
    {
        $klasor = self::sablonKlasoru();
        if (! is_dir($klasor)) {
            return [];
        }

        $liste = [];
        foreach (File::files($klasor) as $dosya) {
            if (strtolower($dosya->getExtension()) !== 'docx') {
                continue;
            }
            $size = $dosya->getSize();
            $liste[] = [
                'ad' => $dosya->getFilename(),
                'boyut_kb' => (int) ceil($size / 1024),
                'boyut_mb' => round($size / 1024 / 1024, 2),
                'guncelleme' => date('d.m.Y H:i', $dosya->getMTime()),
            ];
        }

        usort($liste, fn (array $a, array $b) => strcmp($a['ad'], $b['ad']));

        return $liste;
    }

    /**
     * Canlı sayısal, telefon ve denetim eksikliği kontrolleri.
     *
     * @param  array<string, mixed>  $veri
     * @return array<int, array{durum: string, mesaj: string}>
     */
    public static function dogrula(array $veri): array
    {
        $yf = (array) ($veri['yatak_ve_fiziki'] ?? []);
        $pe = (array) ($veri['personel_ve_envanter'] ?? []);
        $oye = (array) ($veri['oye_ekibi'] ?? []);
        $eksikler = (array) ($veri['eksikler_listesi'] ?? []);

        $sonuc = [];

        $tescilli = (int) ($yf['tescilli_toplam_yatak'] ?? 0);
        $klinik = (int) ($yf['klinik_yatak'] ?? 0);
        $yb = (int) ($yf['yogun_bakim_yatak'] ?? 0);
        $yatakToplam = $klinik + $yb;
        $sonuc[] = $yatakToplam === $tescilli
            ? ['durum' => 'ok', 'mesaj' => "Yatak toplamı tutarlı ({$klinik} Klinik + {$yb} YBÜ = {$tescilli})"]
            : ['durum' => 'err', 'mesaj' => "Klinik ({$klinik}) + YBÜ ({$yb}) = {$yatakToplam} ≠ Tescilli Yatak ({$tescilli})"];

        $cerrahi = (int) ($yf['cerrahi_servis_yatak'] ?? 0);
        $dahili = (int) ($yf['dahili_servis_yatak'] ?? 0);
        $servisToplam = $cerrahi + $dahili;
        $sonuc[] = $servisToplam === $klinik
            ? ['durum' => 'ok', 'mesaj' => "Cerrahi ({$cerrahi}) + Dahili ({$dahili}) = Klinik ({$klinik})"]
            : ['durum' => 'err', 'mesaj' => "Cerrahi ({$cerrahi}) + Dahili ({$dahili}) = {$servisToplam} ≠ Klinik ({$klinik})"];

        $genelP = (int) ($pe['personel_genel_toplam'] ?? 0);
        $kamuP = (int) ($pe['kamu_personeli_toplam'] ?? 0);
        $issP = (int) ($pe['iss_firma_personeli'] ?? 0);
        $persToplam = $kamuP + $issP;
        $sonuc[] = $persToplam === $genelP
            ? ['durum' => 'ok', 'mesaj' => "Kamu ({$kamuP}) + İSS ({$issP}) = Genel Personel ({$genelP})"]
            : ['durum' => 'err', 'mesaj' => "Kamu ({$kamuP}) + İSS ({$issP}) = {$persToplam} ≠ Genel ({$genelP})"];

        $uyariSayisi = count(array_filter($oye, fn ($m) => filled($m['uyari'] ?? null)));
        $sonuc[] = $uyariSayisi > 0
            ? ['durum' => 'warn', 'mesaj' => "OYE sekmesinde teyit bekleyen {$uyariSayisi} telefon/rol uyarısı var"]
            : ['durum' => 'ok', 'mesaj' => 'Tüm OYE iletişim kayıtları doğrulandı'];

        $acikEksik = count(array_filter($eksikler, fn ($e) => empty($e['tamamlandi'])));
        if ($eksikler !== []) {
            $sonuc[] = $acikEksik > 0
                ? ['durum' => 'warn', 'mesaj' => "Eksikler & Teyit listesinde {$acikEksik} açık madde var"]
                : ['durum' => 'ok', 'mesaj' => 'Tüm denetim eksikleri kapatıldı'];
        }

        // Yönetmelik Md. 19 — Hastane Afet Timi (UMKE) alt sınır denetimi
        $mev = self::mevzuatOzeti($veri);
        if ($mev['uygun_tim_sayisi'] < $mev['zorunlu_tim_sayisi']) {
            $sonuc[] = [
                'durum' => 'err',
                'mesaj' => "Md. 19 Afet Timi eksik: {$mev['uygun_tim_sayisi']}/{$mev['zorunlu_tim_sayisi']} tam tim (≥5 sertifikalı)",
            ];
        } else {
            $sonuc[] = [
                'durum' => 'ok',
                'mesaj' => "Md. 19 Afet Timi tam ({$mev['uygun_tim_sayisi']}/{$mev['zorunlu_tim_sayisi']} tim · ≥5 sertifikalı)",
            ];
        }

        return $sonuc;
    }

    /**
     * 18 Mart 2020 RG 31072 HAP Uygulama Yönetmeliği ve HAP Hazırlama Kılavuzu v2
     * uyarınca canlı mevzuat uyumluluk hesaplaması (şablona dokunmadan).
     *
     * @param  array<string, mixed>  $veri
     * @return array<string, mixed>
     */
    public static function mevzuatOzeti(array $veri): array
    {
        $ay = (array) ($veri['yillik_ayarlar'] ?? []);
        $yf = (array) ($veri['yatak_ve_fiziki'] ?? []);
        $pe = (array) ($veri['personel_ve_envanter'] ?? []);
        $komisyon = (array) ($veri['hap_komisyonu'] ?? []);
        $timler = (array) ($veri['afet_timleri'] ?? []);
        $takvim = (array) ($veri['mevzuat_takvimi'] ?? []);

        $yatak = (int) ($yf['tescilli_toplam_yatak'] ?? 0);

        // Yönetmelik Md. 4 & 10 — Hastane ölçeği ve zorunlu HAP yapısı
        if ($yatak >= 500) {
            $olcek = 'Büyük Ölçekli Hastane (≥ 500 yatak)';
            $yapi = 'HAP Ofisi + Tüm Birim Müdahale Prosedürleri (Kılavuz 3.2.3)';
        } elseif ($yatak >= 100) {
            $olcek = 'Orta Ölçekli Hastane (100–499 yatak)';
            $yapi = 'HAP Birimi';
        } else {
            $olcek = 'Küçük Ölçekli Hastane (≤ 99 yatak)';
            $yapi = 'HAP Temsilciliği';
        }

        // Yönetmelik Md. 19(1) — Yatak sayısına göre zorunlu Afet Timi sayısı
        $zorunluTim = match (true) {
            $yatak >= 3000 => 10,
            $yatak >= 2000 => 8,
            $yatak >= 1000 => 6,
            $yatak >= 500 => 4,
            $yatak >= 301 => 3,
            $yatak >= 100 => 2,
            default => 1,
        };

        $uygunTim = 0;
        $eksikTimler = [];
        foreach ($timler as $t) {
            $hekimVar = trim((string) ($t['hekim'] ?? '')) !== '';
            $sert = (int) ($t['sertifikali_personel'] ?? 0);
            if ($hekimVar && $sert >= 5) {
                $uygunTim++;
            } else {
                $eksikTimler[] = ($t['tim'] ?? 'Tim')." ({$sert}/5 sertifikalı)";
            }
        }

        // Yönetmelik Md. 8 & 17 — Komisyon (19 zorunlu unvan) doluluk & eğitim
        $komToplam = max(1, count($komisyon));
        $komDolu = count(array_filter($komisyon, fn ($k) => trim((string) ($k['ad_soyad'] ?? '')) !== ''));
        $komSert = count(array_filter($komisyon, fn ($k) => ($k['sertifika'] ?? '') === 'Alındı'));

        // Md. 1 — 72 Saat sekmesindeki kalem analiziyle aynı sonuç (gıda, su, O2, kan, morg, surge dahil)
        $analiz72 = HapKrizVeAltyapiServisi::yetmisIkiSaatAnalizi($veri);
        $kalem72Durumlari = array_column($analiz72['kalemler'], 'durum');
        $md1Durum = in_array('err', $kalem72Durumlari, true) ? 'err' : (in_array('warn', $kalem72Durumlari, true) ? 'warn' : 'ok');
        $md1Eksikler = array_map(
            fn (array $k) => "{$k['ad']}: {$k['deger']}",
            array_filter($analiz72['kalemler'], fn (array $k) => $k['durum'] !== 'ok')
        );
        $md1Detay = $md1Eksikler === []
            ? count($analiz72['kalemler']).' kalemin tamamı 72 saat hedefini karşılıyor'
            : 'Yetersiz / teyit bekleyen: '.implode(' · ', $md1Eksikler);

        $triyajTeyit = trim((string) ($ay['triyaj_karti_teyit_tarihi'] ?? ''));

        $altOymVar = trim((string) ($ay['oym_alternatif_konumu'] ?? '')) !== '';
        $afetTelVar = trim((string) ($ay['afete_ozel_telefon'] ?? '')) !== '';

        $mbSen = mb_strtolower(trim((string) ($ay['tatbikat_masabasi_senaryo'] ?? '')), 'UTF-8');
        $shSen = mb_strtolower(trim((string) ($ay['tatbikat_saha_senaryo'] ?? '')), 'UTF-8');
        $farkliSenaryo = ($mbSen !== '' && $shSen !== '' && $mbSen !== $shSen && ! str_contains($mbSen, 'seçiniz') && ! str_contains($shSen, 'seçiniz'));

        $takvimTamam = count(array_filter($takvim, fn ($t) => ($t['durum'] ?? '') === 'Tamamlandı'));

        $maddeler = [
            [
                'madde' => 'Yönetmelik Md. 1',
                'baslik' => 'İlk 72 Saat Kendi Kendine Yeterlilik',
                'durum' => $md1Durum,
                'detay' => $md1Detay,
            ],
            [
                'madde' => 'Yönetmelik Md. 4 & 10',
                'baslik' => 'Hastane Ölçeği & HAP Ofisi Yapılanması',
                // Bilgi amaçlı: yatak sayısından türetilir, uyum puanına katılmaz
                'durum' => 'bilgi',
                'detay' => "{$olcek} → {$yapi}",
            ],
            [
                'madde' => 'Yönetmelik Md. 19',
                'baslik' => "Hastane Afet Timleri / UMKE (En Az {$zorunluTim} Tim · 1 Hekim + 4 Sertifikalı)",
                'durum' => $uygunTim >= $zorunluTim ? 'ok' : 'err',
                'detay' => $uygunTim >= $zorunluTim
                    ? "{$uygunTim}/{$zorunluTim} tim yasal alt sınırı karşılıyor"
                    : "{$uygunTim}/{$zorunluTim} tam tim — Eksik: ".implode(', ', $eksikTimler),
            ],
            [
                'madde' => 'Yönetmelik Md. 8 & 17',
                'baslik' => 'HAP Hazırlama Komisyonu (19 Zorunlu Unvan & Sertifikalı Eğitim)',
                'durum' => ($komDolu >= 18 && $komSert >= 18) ? 'ok' : ($komDolu >= 12 ? 'warn' : 'err'),
                'detay' => "{$komDolu}/{$komToplam} görev atandı · {$komSert}/{$komToplam} HAP Uygulayıcı/Yönetici sertifikası doğrulandı",
            ],
            [
                'madde' => 'Kılavuz v2 Md. 3.3',
                'baslik' => 'Ana OYM + Hasar Halinde Alternatif OYM Konumu',
                'durum' => $altOymVar ? 'ok' : 'warn',
                'detay' => $altOymVar
                    ? 'Ana: '.($ay['oym_ana_konumu'] ?? '—').' · Alternatif: '.($ay['oym_alternatif_konumu'] ?? '—')
                    : 'Ana OYM tanımlı ancak Alternatif OYM konumu boş (1. Yıllık Ayarlar sekmesinden girin)',
            ],
            [
                'madde' => 'Kılavuz v2 Md. 3.3.2',
                'baslik' => 'Afete Özel Telefon Numarası',
                'durum' => $afetTelVar ? 'ok' : 'warn',
                'detay' => $afetTelVar
                    ? 'Tanımlı: '.($ay['afete_ozel_telefon'] ?? '')
                    : 'Afete özel tahsisli telefon numarası henüz girilmedi (1. Yıllık Ayarlar)',
            ],
            [
                'madde' => 'Yönetmelik Md. 16 & Kılavuz 7.2',
                'baslik' => 'Yıllık Masa Başı + Saha Tatbikatı (Her Yıl Farklı Senaryo)',
                'durum' => $farkliSenaryo ? 'ok' : 'warn',
                'detay' => $farkliSenaryo
                    ? 'Masa Başı: '.($ay['tatbikat_masabasi_senaryo'] ?? '').' · Saha: '.($ay['tatbikat_saha_senaryo'] ?? '')
                    : '2027 için birbirinden ve geçen yıldan farklı Masa Başı + Saha senaryoları netleştirilmeli',
            ],
            [
                'madde' => 'Yönetmelik Md. 10, 11 & 15',
                'baslik' => 'Yıllık Takvim & Onay Zinciri (15 Ocak → 15 Şubat → Temmuz/Ocak)',
                'durum' => $takvimTamam === count($takvim) && $takvim !== [] ? 'ok' : 'warn',
                'detay' => "{$takvimTamam}/".count($takvim).' yıllık mevzuat adımı tamamlandı',
            ],
            [
                'madde' => 'Yönetmelik Md. 18 & Kılavuz 3.3.3',
                'baslik' => 'Bakanlık Standart Triyaj Kartı & 5 Renk Görev Yeleği',
                'durum' => $triyajTeyit !== '' ? 'ok' : 'warn',
                'detay' => $triyajTeyit !== ''
                    ? "Bakanlık standart triyaj kartının kullanıldığı {$triyajTeyit} tarihinde teyit edildi · Yelekler 5 renk standardında"
                    : 'Bakanlık standart triyaj kartının kullanıldığı teyit edilmedi (1. Yıllık Ayarlar → Triyaj Kartı Teyit Tarihi)',
            ],
            [
                'madde' => 'Kılavuz v2 Md. 6.4 & 6.5 (KVKK)',
                'baslik' => 'İç/Dış Paylaşım Ayrımı & Kişisel Veri Koruması',
                // Bilgi amaçlı: yazılım özelliği, hastanenin uyum kanıtı değil — puana katılmaz
                'durum' => 'bilgi',
                'detay' => 'Dış paylaşım nüshasında GSM, ev adresi ve şahsi e-posta maskelenir (Word çıktısında KVKK seçeneği)',
            ],
        ];

        // 'bilgi' maddeleri puanlanmaz; yüzde yalnız gerçekten denetlenen maddelerden çıkar
        $puanli = array_filter($maddeler, fn (array $m) => $m['durum'] !== 'bilgi');
        $puan = 0;
        foreach ($puanli as $m) {
            $puan += match ($m['durum']) {
                'ok' => 100,
                'warn' => 50,
                default => 0,
            };
        }
        $uyumYuzde = (int) round($puan / max(1, count($puanli)));

        return [
            'hastane_olcegi' => $olcek,
            'hap_yapisi' => $yapi,
            'zorunlu_tim_sayisi' => $zorunluTim,
            'uygun_tim_sayisi' => $uygunTim,
            'eksik_timler' => $eksikTimler,
            'komisyon_dolu' => $komDolu,
            'komisyon_sertifikali' => $komSert,
            'komisyon_toplam' => $komToplam,
            'uyum_yuzde' => $uyumYuzde,
            'maddeler' => $maddeler,
        ];
    }

    /**
     * Yönetmelik Md. 10, 15 ve 16'daki zorunlu yıllık takvim tarihlerine kalan günleri hesaplar.
     *
     * @param  array<string, mixed>  $veri
     * @return array<int, array{etiket: string, madde: string, tarih: string, kalan_gun: int, durum: string}>
     */
    public static function yasalGeriSayimlar(array $veri): array
    {
        $py = (int) trim((string) ($veri['yillik_ayarlar']['plan_yili'] ?? date('Y')));
        if ($py < 2020 || $py > 2100) {
            $py = (int) date('Y');
        }
        $bugun = now()->timezone('Europe/Istanbul')->startOfDay();

        $hedefler = [
            ['etiket' => 'Tatbikat Tarihleri Bildirimi (Ocak 1. Hafta)', 'madde' => 'Md. 16(1)', 'tarih' => "{$py}-01-07"],
            ['etiket' => 'İnceleme Makamına Dijital Teslim (KHHB)', 'madde' => 'Md. 10(4), 15(1)', 'tarih' => "{$py}-01-15"],
            ['etiket' => 'İl Sağlık Müdürü Onayı & Basılı Nüsha', 'madde' => 'Md. 11(6), 15(1)', 'tarih' => "{$py}-02-15"],
            ['etiket' => '6 Aylık Ekip Güncellemesi (Temmuz)', 'madde' => 'Md. 15(1)', 'tarih' => "{$py}-07-15"],
        ];

        $sonuc = [];
        foreach ($hedefler as $h) {
            $hedef = Carbon::parse($h['tarih'], 'Europe/Istanbul')->startOfDay();
            $kalan = (int) $bugun->diffInDays($hedef, false);
            $durum = match (true) {
                $kalan < 0 => 'gecmis',
                $kalan <= 30 => 'kritik',
                $kalan <= 90 => 'yaklasiyor',
                default => 'normal',
            };
            $sonuc[] = [
                'etiket' => $h['etiket'],
                'madde' => $h['madde'],
                'tarih' => $hedef->format('d.m.Y'),
                'kalan_gun' => $kalan,
                'durum' => $durum,
            ];
        }

        return $sonuc;
    }

    /**
     * Mevcut yılın verilerini arşivler ve şablona dokunmadan sistemi yeni plan yılına (örn. 2027 -> 2028) devreder.
     *
     * @param  array<string, mixed>  $veri
     * @return array{veri: array<string, mixed>, arsiv_dosya: string, yeni_yil: string}
     */
    public static function yeniYilaDevret(array $veri, ?string $hedefYil = null): array
    {
        $eskiYil = trim((string) ($veri['yillik_ayarlar']['plan_yili'] ?? '2027'));
        $yeniYil = $hedefYil !== null && trim($hedefYil) !== ''
            ? trim($hedefYil)
            : (string) (((int) $eskiYil ?: (int) date('Y')) + 1);
        $sonrakiYil = (string) ((int) $yeniYil + 1);

        // 1) Mevcut yılın tam JSON yedeğini arşive al
        File::ensureDirectoryExists(self::arsivKlasoru());
        $arsivAd = "HAP_{$eskiYil}_Arsiv_".now()->timezone('Europe/Istanbul')->format('Ymd_His').'.json';
        file_put_contents(
            self::arsivKlasoru().DIRECTORY_SEPARATOR.$arsivAd,
            json_encode($veri, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        );

        // 2) Yıllık tarihleri ve revizyon numarasını yeni yıla taşı
        $ay = (array) ($veri['yillik_ayarlar'] ?? []);
        $revNo = (int) ltrim((string) ($ay['ana_plan_revizyon_no'] ?? '06'), '0');
        $ay['plan_yili'] = $yeniYil;
        $ay['istatistik_baz_yili'] = $eskiYil;
        $ay['teslim_tarihi'] = "15 Ocak {$yeniYil}";
        $ay['onay_teslim_15_subat'] = "15 Şubat {$yeniYil}";
        $ay['kaiser_analiz_tarihi'] = "01.01.{$yeniYil}";
        $ay['alti_aylik_guncelleme_tarihi'] = "Temmuz {$yeniYil} ve Ocak {$sonrakiYil}";
        $ay['ana_plan_revizyon_no'] = str_pad((string) ($revNo + 1), 2, '0', STR_PAD_LEFT);
        $ay['ana_plan_revizyon_tarihi'] = now()->timezone('Europe/Istanbul')->format('d.m.Y');
        $veri['yillik_ayarlar'] = $ay;

        // 3) Yıllık takvim adımlarını yeni yıl için sıfırla
        foreach ((array) ($veri['mevzuat_takvimi'] ?? []) as $i => $tk) {
            $veri['mevzuat_takvimi'][$i]['durum'] = 'Bekliyor';
        }

        // 4) Yıllık OYE tebliğ kayıtlarını yeni yıl için yenilemeye hazırla
        foreach ((array) ($veri['oye_teblig_kayitlari'] ?? []) as $oyeId => $kayit) {
            foreach (['asil', 'yedek'] as $rol) {
                $veri['oye_teblig_kayitlari'][$oyeId]["{$rol}_durum"] = 'Tebliğ Edilmedi';
                $veri['oye_teblig_kayitlari'][$oyeId]["{$rol}_tarih"] = '';
                $veri['oye_teblig_kayitlari'][$oyeId]["{$rol}_senaryo"] = '';
                $veri['oye_teblig_kayitlari'][$oyeId]["{$rol}_surum"] = '';
                // _dosya korunur: önceki yılın imzalı föyü Evrak Kasası'nda arşiv olarak kalır
            }
        }

        // 5) Ofis Görevlerim işaretleri yeni yıl için sıfırlanır (eski yıl arşiv JSON'unda kalır)
        $veri = HapOfisGorevleriServisi::yeniYilaSifirla($veri);

        $veri = self::veriKaydet(
            $veri,
            "Yeni Plan Yılına Devredildi ({$eskiYil} → {$yeniYil})",
            "Önceki yıl {$arsivAd} olarak arşivlendi; teslim/onay/KAISER tarihleri ve yıllık takvim {$yeniYil} yılına taşındı."
        );

        return [
            'veri' => $veri,
            'arsiv_dosya' => $arsivAd,
            'yeni_yil' => $yeniYil,
        ];
    }

    /** @return array<int, array{ad: string, boyut_kb: int, tarih: string}> */
    public static function arsivListesi(): array
    {
        $klasor = self::arsivKlasoru();
        if (! is_dir($klasor)) {
            return [];
        }

        $liste = [];
        foreach (File::files($klasor) as $f) {
            if (strtolower($f->getExtension()) !== 'json') {
                continue;
            }
            $liste[] = [
                'ad' => $f->getFilename(),
                'boyut_kb' => (int) ceil($f->getSize() / 1024),
                'tarih' => date('d.m.Y H:i', $f->getMTime()),
            ];
        }
        usort($liste, fn (array $a, array $b) => strcmp($b['ad'], $a['ad']));

        return $liste;
    }

    /** @return array<string, mixed> */
    public static function arsivdenYukle(string $dosyaAdi): array
    {
        $guvenli = basename($dosyaAdi);
        $yol = self::arsivKlasoru().DIRECTORY_SEPARATOR.$guvenli;
        if (! is_file($yol)) {
            throw new RuntimeException("Arşiv dosyası bulunamadı: {$guvenli}");
        }
        $ham = json_decode((string) file_get_contents($yol), true);
        if (! is_array($ham)) {
            throw new RuntimeException('Arşiv dosyası okunamadı.');
        }

        return self::veriKaydet($ham, 'Arşivden Geri Yüklendi', "{$guvenli} yedeği aktif veri havuzuna yüklendi.");
    }

    /**
     * Tek bir .docx dosyasını (136 MB tam plan dahil) DOM yüklemeden yüksek hızlı doğrusal
     * leaf-<w:p> tarayıcıyla şablon/biçim/şema kutucuklarını koruyarak günceller.
     *
     * @param  array<string, mixed>  $veri
     * @return array{yol: string, indir_ad: string, duzeltme: int, kvkk_maske: int, tablo_rapor: array<string, mixed>}
     */
    public static function wordUret(string $dosyaAdi, array $veri, bool $kvkk = false): array
    {
        @ini_set('memory_limit', '1024M');
        @set_time_limit(300);

        $guvenliAd = basename($dosyaAdi);
        $kaynak = self::sablonKlasoru().DIRECTORY_SEPARATOR.$guvenliAd;
        if (! is_file($kaynak)) {
            throw new RuntimeException("HAP şablon dosyası bulunamadı: {$guvenliAd}");
        }

        $gecici = sys_get_temp_dir().DIRECTORY_SEPARATOR.'hap_docx_'.uniqid('', true).'.docx';
        if (! copy($kaynak, $gecici)) {
            throw new RuntimeException('Geçici Word kopyası oluşturulamadı.');
        }

        $reps = self::degistirmeListesi($veri);
        $py = trim((string) ($veri['yillik_ayarlar']['plan_yili'] ?? '2027'));

        $zip = new ZipArchive;
        if ($zip->open($gecici) !== true) {
            @unlink($gecici);
            throw new RuntimeException('Word (.docx) arşivi açılamadı.');
        }

        $toplamDuzeltme = 0;
        $toplamMaske = 0;
        $tabloRapor = ['tablo' => 0, 'hucre' => 0, 'satir_eklenen' => 0, 'satir_silinen' => 0, 'uyarilar' => [], 'cizelge_kayit' => 0, 'tatbikat_hucre' => 0, 'plan_eki' => 0, 'baslik_duzeltme' => 0, 'bilgiler' => []];
        $takipTablolari = array_values(array_filter(
            HapWordTabloServisi::takipOku()['tablolar'],
            fn (array $t) => ($t['sablon'] ?? '') === $guvenliAd
        ));

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if (! is_string($name)) {
                continue;
            }
            if (! preg_match('#^word/(document|header\d*|footer\d*)\.xml$#', $name)) {
                continue;
            }

            $xml = $zip->getFromIndex($i);
            if (! is_string($xml) || $xml === '') {
                continue;
            }

            $isDoc = ($name === 'word/document.xml');
            $kapakYilDegis = ($isDoc && $py !== '' && $py !== '2027');

            // Takipteki tablolar: yalnız değişen hücreler/satırlar (bul-değiştirden önce)
            $tabloDegisti = false;
            if ($isDoc) {
                $onceki = $xml;
                if ($takipTablolari !== []) {
                    $tu = HapWordTabloServisi::uygula($xml, $takipTablolari);
                    $tabloRapor = array_merge($tabloRapor, $tu['rapor']);
                    $xml = $tu['xml'];
                    unset($tu);
                }
                // Otomatik bölümler yalnız tam planda aranır/uyarılır (ileride eklenecek modül şablonlarında yersiz uyarı olmasın)
                $tamPlan = str_contains($dosyaAdi, 'Tam_Plan');
                // Kılavuz Tablo 2: mehse değişiklik kayıtları (Yönetmelik Md. 15)
                $cz = HapWordTabloServisi::degisiklikCizelgesiYaz($xml, (array) ($veri['degisiklik_kayitlari'] ?? []));
                $xml = $cz['xml'];
                $tabloRapor['cizelge_kayit'] = $cz['kayit'];
                $tabloRapor['uyarilar'] = array_merge($tabloRapor['uyarilar'], $tamPlan ? $cz['uyarilar'] : []);
                // Ek 1-C Form-44: masa başı / saha tatbikatı tarihleri (Yönetmelik Md. 16)
                $ay = (array) ($veri['yillik_ayarlar'] ?? []);
                $tt = HapWordTabloServisi::tatbikatTarihleriYaz($xml, (string) ($ay['tatbikat_masabasi_tarih'] ?? ''), (string) ($ay['tatbikat_saha_tarih'] ?? ''));
                $xml = $tt['xml'];
                $tabloRapor['tatbikat_hucre'] = $tt['hucre'];
                $tabloRapor['bilgiler'] = $tamPlan ? $tt['uyarilar'] : [];
                // Plan metnine onaylı ekler (Yönetmelik Md. 15 güncelleme yöntemi, Md. 16 tatbikat usulü)
                $pe = HapWordTabloServisi::planEkleriniYaz($xml);
                $xml = $pe['xml'];
                $tabloRapor['plan_eki'] = $pe['eklenen'];
                $tabloRapor['uyarilar'] = array_merge($tabloRapor['uyarilar'], $tamPlan ? $pe['uyarilar'] : []);
                // Başlık numarası düzeltmeleri — yalnız tam plan şablonuna özgü (21.12.2026 denetimi)
                if ($tamPlan) {
                    $bd = HapWordTabloServisi::basliklariDuzelt($xml, (string) $zip->getFromName('word/numbering.xml'));
                    $xml = $bd['xml'];
                    $tabloRapor['baslik_duzeltme'] = $bd['duzeltilen'];
                    if ($bd['bulunamayan'] !== []) {
                        $tabloRapor['bilgiler'][] = count($bd['bulunamayan']).' başlık numarası düzeltmesi şablonda bulunamadı (şablon değişmiş olabilir): '.implode('; ', array_slice($bd['bulunamayan'], 0, 5)).(count($bd['bulunamayan']) > 5 ? ' …' : '');
                    }
                    unset($bd);
                }
                $tabloDegisti = $xml !== $onceki;
                unset($onceki, $cz, $tt, $pe);
            }

            if ($reps === [] && ! ($kvkk && $isDoc) && ! $kapakYilDegis) {
                if ($tabloDegisti) {
                    $zip->addFromString($name, $xml);
                }
                unset($xml);

                continue;
            }

            [$yeniXml, $duz, $maske] = self::xmlParagraflariIsle(
                $xml,
                $reps,
                $kvkk && $isDoc,
                $kapakYilDegis ? $py : null
            );

            if ($duz > 0 || $maske > 0 || $tabloDegisti) {
                $zip->addFromString($name, $yeniXml);
                $toplamDuzeltme += $duz;
                $toplamMaske += $maske;
            }
            unset($xml, $yeniXml);
        }

        // İçindekiler ve sayfa numaraları Word açılırken yenilensin (şablon dosyası değişmez, yalnız çıktı)
        $ayarlar = $zip->getFromName('word/settings.xml');
        if (is_string($ayarlar) && $ayarlar !== '') {
            $yeniAyar = HapWordTabloServisi::alanGuncellemeEkle($ayarlar);
            if ($yeniAyar !== $ayarlar) {
                $zip->addFromString('word/settings.xml', $yeniAyar);
            }
        }

        $zip->close();

        $indirAd = $py !== '' && $py !== '2027' ? str_replace('2027', $py, $guvenliAd) : $guvenliAd;
        if ($kvkk) {
            $indirAd = preg_replace('/\.docx$/i', '_KVKK_MASKELI.docx', $indirAd) ?? $indirAd;
        }

        return [
            'yol' => $gecici,
            'indir_ad' => $indirAd,
            'duzeltme' => $toplamDuzeltme,
            'kvkk_maske' => $toplamMaske,
            'tablo_rapor' => $tabloRapor,
        ];
    }

    /**
     * Tüm şablonları güncelleyip tek ZIP paketi (veya tek dosya varsa doğrudan ZIP) olarak üretir.
     *
     * @param  array<string, mixed>  $veri
     * @return array{yol: string, indir_ad: string, ozet: array<int, array<string, mixed>>}
     */
    public static function topluZipUret(array $veri, bool $kvkk = false): array
    {
        @ini_set('memory_limit', '1024M');
        @set_time_limit(300);

        $sablonlar = self::sablonListesi();
        if ($sablonlar === []) {
            throw new RuntimeException('Kayıtlı HAP Word şablonu bulunamadı.');
        }

        $py = trim((string) ($veri['yillik_ayarlar']['plan_yili'] ?? '2027'));
        $zipYol = sys_get_temp_dir().DIRECTORY_SEPARATOR.'hap_zip_'.uniqid('', true).'.zip';
        $zip = new ZipArchive;
        if ($zip->open($zipYol, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('ZIP arşivi oluşturulamadı.');
        }

        $geciciler = [];
        $ozet = [];

        try {
            foreach ($sablonlar as $s) {
                $sonuc = self::wordUret($s['ad'], $veri, $kvkk);
                $geciciler[] = $sonuc['yol'];
                // Zaten sıkıştırılmış .docx için CM_STORE çok daha hızlı ve CPU dostudur
                $zip->addFile($sonuc['yol'], $sonuc['indir_ad']);
                $zip->setCompressionName($sonuc['indir_ad'], ZipArchive::CM_STORE);
                $ozet[] = [
                    'dosya' => $sonuc['indir_ad'],
                    'duzeltme' => $sonuc['duzeltme'],
                    'kvkk_maske' => $sonuc['kvkk_maske'],
                    'tablo_rapor' => $sonuc['tablo_rapor'],
                ];
            }
            $zip->close();
        } finally {
            foreach ($geciciler as $g) {
                @unlink($g);
            }
        }

        $indirAd = $kvkk
            ? "HAP_{$py}_Dis_Paylasim_KVKK_Maskeli.zip"
            : "HAP_{$py}_Ic_Nusha_Tam_Paket.zip";

        return [
            'yol' => $zipYol,
            'indir_ad' => $indirAd,
            'ozet' => $ozet,
        ];
    }

    /**
     * Master HAP verilerini 4 sekmeli kurumsal Excel (.xlsx) dosyasına aktarır.
     *
     * @param  array<string, mixed>  $veri
     * @return array{yol: string, indir_ad: string}
     */
    public static function masterExcelUret(array $veri): array
    {
        ExcelBellek::artir();
        $kitap = new Spreadsheet;

        $hdrStyle = [
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 11],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '0F294A']],
        ];
        $bdrStyle = [
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']]],
        ];

        // Sekme 1: Yıllık, Fiziki & Envanter
        $s1 = $kitap->getActiveSheet();
        $s1->setTitle('01_Yillik_Fiziki_Envanter');
        $s1->fromArray(['Kategori', 'Alan Anahtarı', 'Güncel Değer'], null, 'A1');
        $s1->getStyle('A1:C1')->applyFromArray($hdrStyle);
        $r = 2;
        foreach ([
            'Yıllık Ayarlar' => (array) ($veri['yillik_ayarlar'] ?? []),
            'Yatak ve Fiziki' => (array) ($veri['yatak_ve_fiziki'] ?? []),
            'Personel ve Envanter' => (array) ($veri['personel_ve_envanter'] ?? []),
        ] as $kat => $alanlar) {
            foreach ($alanlar as $k => $v) {
                $s1->fromArray([$kat, $k, is_scalar($v) ? $v : json_encode($v, JSON_UNESCAPED_UNICODE)], null, "A{$r}");
                $r++;
            }
        }
        $s1->getStyle('A1:C'.max(1, $r - 1))->applyFromArray($bdrStyle);
        foreach (['A' => 24, 'B' => 34, 'C' => 48] as $col => $w) {
            $s1->getColumnDimension($col)->setWidth($w);
        }

        // Sekme 2: OYE Ekibi
        $s2 = $kitap->createSheet();
        $s2->setTitle('02_OYE_Asil_Yedek');
        $s2->fromArray(['Kod', 'HAP Görevi', 'Asil Ad Soyad', 'Asil Unvan', 'Asil Telefon', 'Asil E-posta', 'Yedek Ad Soyad', 'Yedek Unvan', 'Yedek Telefon', 'Yedek E-posta'], null, 'A1');
        $s2->getStyle('A1:J1')->applyFromArray($hdrStyle);
        $r = 2;
        foreach ((array) ($veri['oye_ekibi'] ?? []) as $m) {
            $s2->fromArray([
                $m['id'] ?? '', $m['gorev'] ?? '',
                $m['asil_ad'] ?? '', $m['asil_unvan'] ?? '', $m['asil_tel'] ?? '', $m['asil_email'] ?? '',
                $m['yedek_ad'] ?? '', $m['yedek_unvan'] ?? '', $m['yedek_tel'] ?? '', $m['yedek_email'] ?? '',
            ], null, "A{$r}");
            $r++;
        }
        $s2->getStyle('A1:J'.max(1, $r - 1))->applyFromArray($bdrStyle);
        foreach (range('A', 'J') as $col) {
            $s2->getColumnDimension($col)->setWidth(22);
        }

        // Sekme 3: Şema Birim Sorumluları
        $s3 = $kitap->createSheet();
        $s3->setTitle('03_Sema_Sorumlulari');
        $s3->fromArray(['Kod', 'Bölüm', 'Görev / Birim', 'Asil Sorumlu', 'Yedek Sorumlu'], null, 'A1');
        $s3->getStyle('A1:E1')->applyFromArray($hdrStyle);
        $r = 2;
        foreach ((array) ($veri['sema_sorumlulari'] ?? []) as $s) {
            $s3->fromArray([$s['id'] ?? '', $s['bolum'] ?? '', $s['gorev'] ?? '', $s['asil'] ?? '', $s['yedek'] ?? ''], null, "A{$r}");
            $r++;
        }
        $s3->getStyle('A1:E'.max(1, $r - 1))->applyFromArray($bdrStyle);
        foreach (['A' => 12, 'B' => 18, 'C' => 36, 'D' => 30, 'E' => 30] as $col => $w) {
            $s3->getColumnDimension($col)->setWidth($w);
        }

        // Sekme 4: Eksikler & Teyit Takibi
        $s4 = $kitap->createSheet();
        $s4->setTitle('04_Eksikler_ve_Teyit');
        $s4->fromArray(['Kod', 'Öncelik', 'Durum', 'Konum / Bölüm', 'Bulgu / Eksik', 'Önerilen Aksiyon'], null, 'A1');
        $s4->getStyle('A1:F1')->applyFromArray($hdrStyle);
        $r = 2;
        foreach ((array) ($veri['eksikler_listesi'] ?? []) as $e) {
            $s4->fromArray([
                $e['kod'] ?? '',
                $e['oncelik'] ?? '',
                ! empty($e['tamamlandi']) ? 'Tamamlandı' : 'Bekliyor',
                $e['konum'] ?? '',
                $e['aciklama'] ?? '',
                $e['aksiyon'] ?? '',
            ], null, "A{$r}");
            $r++;
        }
        $s4->getStyle('A1:F'.max(1, $r - 1))->applyFromArray($bdrStyle);
        foreach (['A' => 10, 'B' => 12, 'C' => 14, 'D' => 28, 'E' => 48, 'F' => 48] as $col => $w) {
            $s4->getColumnDimension($col)->setWidth($w);
        }

        // Sekme 5: Yönetmelik Md. 8 — HAP Hazırlama Komisyonu
        $s5 = $kitap->createSheet();
        $s5->setTitle('05_HAP_Komisyonu_Md8');
        $s5->fromArray(['No', 'Yönetmelik Md. 8 Zorunlu Görev', 'Atanan Ad Soyad', 'Zorunlu Eğitim (Md. 17)', 'Sertifika Durumu'], null, 'A1');
        $s5->getStyle('A1:E1')->applyFromArray($hdrStyle);
        $r = 2;
        foreach ((array) ($veri['hap_komisyonu'] ?? []) as $k) {
            $s5->fromArray([
                $k['no'] ?? $r - 1,
                $k['zorunlu_gorev'] ?? '',
                $k['ad_soyad'] ?? '',
                $k['egitim_turu'] ?? '',
                $k['sertifika'] ?? '',
            ], null, "A{$r}");
            $r++;
        }
        $s5->getStyle('A1:E'.max(1, $r - 1))->applyFromArray($bdrStyle);
        foreach (['A' => 8, 'B' => 44, 'C' => 34, 'D' => 32, 'E' => 20] as $col => $w) {
            $s5->getColumnDimension($col)->setWidth($w);
        }

        // Sekme 6: Yönetmelik Md. 19 — Hastane Afet Timleri (UMKE)
        $s6 = $kitap->createSheet();
        $s6->setTitle('06_Afet_Timleri_Md19');
        $s6->fromArray(['Tim', 'Sorumlu Hekim (Md. 4/j)', 'Toplam Personel', 'Sertifikalı Personel (≥5)', 'Durum / Eksik Notu'], null, 'A1');
        $s6->getStyle('A1:E1')->applyFromArray($hdrStyle);
        $r = 2;
        foreach ((array) ($veri['afet_timleri'] ?? []) as $t) {
            $s6->fromArray([
                $t['tim'] ?? '',
                $t['hekim'] ?? '',
                $t['toplam_personel'] ?? 0,
                $t['sertifikali_personel'] ?? 0,
                $t['eksik_notu'] ?? '',
            ], null, "A{$r}");
            $r++;
        }
        $s6->getStyle('A1:E'.max(1, $r - 1))->applyFromArray($bdrStyle);
        foreach (['A' => 14, 'B' => 36, 'C' => 18, 'D' => 24, 'E' => 48] as $col => $w) {
            $s6->getColumnDimension($col)->setWidth($w);
        }

        // Sekme 7: OYE Görev & Form Tebliğ Takibi
        $s7 = $kitap->createSheet();
        $s7->setTitle('07_OYE_Teblig_Takibi');
        $s7->fromArray(['Kod', 'HAP Görevi', 'Asil Yönetici', 'Asil Tebliğ Durumu', 'Asil Tarih', 'Yedek Yönetici', 'Yedek Tebliğ Durumu', 'Yedek Tarih'], null, 'A1');
        $s7->getStyle('A1:H1')->applyFromArray($hdrStyle);
        $tebligler = (array) ($veri['oye_teblig_kayitlari'] ?? []);
        $r = 2;
        foreach ((array) ($veri['oye_ekibi'] ?? []) as $m) {
            $id = (string) ($m['id'] ?? '');
            $t = (array) ($tebligler[$id] ?? []);
            $s7->fromArray([
                $id,
                $m['gorev'] ?? '',
                $m['asil_ad'] ?? '',
                $t['asil_durum'] ?? 'Tebliğ Edilmedi',
                $t['asil_tarih'] ?? '',
                $m['yedek_ad'] ?? '',
                $t['yedek_durum'] ?? 'Tebliğ Edilmedi',
                $t['yedek_tarih'] ?? '',
            ], null, "A{$r}");
            $r++;
        }
        $s7->getStyle('A1:H'.max(1, $r - 1))->applyFromArray($bdrStyle);
        foreach (['A' => 10, 'B' => 30, 'C' => 24, 'D' => 22, 'E' => 14, 'F' => 24, 'G' => 22, 'H' => 14] as $col => $w) {
            $s7->getColumnDimension($col)->setWidth($w);
        }

        $tmp = sys_get_temp_dir().DIRECTORY_SEPARATOR.'hap_xls_'.uniqid('', true).'.xlsx';
        (new Xlsx($kitap))->save($tmp);
        $py = trim((string) ($veri['yillik_ayarlar']['plan_yili'] ?? '2027'));

        return [
            'yol' => $tmp,
            'indir_ad' => "HAP_Master_Veri_{$py}.xlsx",
        ];
    }

    /**
     * Doğrusal O(N) leaf-<w:p> XML tarayıcısı: DOM yüklemeden 139 MB XML üzerinde
     * hem metin/tablo/şema kutucuğu güncellemelerini hem kapsamlı KVKK maskelemeyi saniyeler içinde yapar.
     *
     * @param  array<int, array{0: string, 1: string}>  $reps
     * @return array{0: string, 1: int, 2: int}
     */
    private static function xmlParagraflariIsle(string $xml, array $reps, bool $kvkk, ?string $yeniPlanYili): array
    {
        $len = strlen($xml);
        $out = [];
        $lastWrite = 0;
        $pos = 0;
        $duzeltme = 0;
        $maske = 0;

        $telPattern = '/0?\s*\(?\s*5\d{2}\s*\)?[\s\-]*\d{3}[\s\-]*\d{2}[\s\-]*\d{2}/u';
        $mailPattern = '/[A-Za-z0-9._%+\-]+@(?:gmail|hotmail|outlook|yahoo|icloud|yandex|live|windowslive|mynet)\.[A-Za-z]{2,}/iu';
        $adresPattern = '/\bMAH\.?\b.{0,130}\b(?:SK\.?|SOK\.?|CAD\.?|CD\.?|BULV|NO\s*:)/iu';

        while ($pos < $len) {
            $pStart = strpos($xml, '<w:p', $pos);
            if ($pStart === false) {
                break;
            }

            // <w:p> veya <w:p ...> olmalı (<w:pPr>, <w:pStyle>, <w:pict> vb. hariç)
            $afterTag = $xml[$pStart + 4] ?? '';
            if ($afterTag !== '>' && $afterTag !== ' ') {
                $pos = $pStart + 4;

                continue;
            }

            $pEnd = strpos($xml, '</w:p>', $pStart + 4);
            if ($pEnd === false) {
                break;
            }

            // İç içe DrawingML textbox (<w:txbxContent>) içinde başka <w:p varsa en içteki leaf'e in
            $innerStart = $pStart + 4;
            while (true) {
                $nextP = strpos($xml, '<w:p', $innerStart);
                if ($nextP === false || $nextP > $pEnd) {
                    break;
                }
                $ch = $xml[$nextP + 4] ?? '';
                if ($ch === '>' || $ch === ' ') {
                    $pStart = $nextP;
                    $innerStart = $nextP + 4;
                } else {
                    $innerStart = $nextP + 4;
                }
            }

            $chunkEnd = $pEnd + 6;
            $chunk = substr($xml, $pStart, $chunkEnd - $pStart);
            $pos = $chunkEnd;

            // Hızlı ön eleme: <w:t içermeyen boş paragrafları atla
            if (strpos($chunk, '<w:t') === false) {
                continue;
            }

            if (! preg_match_all('/(<w:t(?:\s[^>]*)?>)(.*?)(<\/w:t>)/s', $chunk, $m, PREG_OFFSET_CAPTURE)) {
                continue;
            }

            $runSayisi = count($m[0]);
            $runTexts = [];
            for ($k = 0; $k < $runSayisi; $k++) {
                $runTexts[$k] = html_entity_decode($m[2][$k][0], ENT_QUOTES | ENT_XML1, 'UTF-8');
            }
            $full = implode('', $runTexts);
            if ($full === '') {
                continue;
            }

            $pDegisti = false;

            // 1) Master veri değişiklikleri (run biçimini koruyarak)
            if ($reps !== []) {
                foreach ($reps as [$eski, $yeni]) {
                    if ($eski !== '' && str_contains($full, $eski)) {
                        $c = self::runlardaDegistir($runTexts, $eski, $yeni);
                        if ($c > 0) {
                            $duzeltme += $c;
                            $pDegisti = true;
                            $full = implode('', $runTexts);
                        }
                    }
                }
            }

            // 2) Kapak ve EK 2-B bağımsız '2027' yılı paragrafı
            if ($yeniPlanYili !== null && trim($full) === '2027') {
                $c = self::runlardaDegistir($runTexts, '2027', $yeniPlanYili);
                if ($c > 0) {
                    $duzeltme += $c;
                    $pDegisti = true;
                    $full = implode('', $runTexts);
                }
            }

            // 3) Kapsamlı KVKK Maskeleme (8.939 GSM + 7.801 Ev Adresi + Kişisel E-posta)
            if ($kvkk) {
                $kvkkHit = false;
                $yeniFull = $full;

                // 3a. Şahsi ev adresi tespiti (kurumsal hastane / resmi kurum adresleri korunur)
                if (stripos($yeniFull, 'MAH') !== false && preg_match($adresPattern, $yeniFull)) {
                    if (! self::kurumsalAdresMi($yeniFull)) {
                        $yeniFull = '[KVKK GİZLİ ADRES]';
                        $maske++;
                        $kvkkHit = true;
                    }
                }

                // 3b. Kişisel cep telefonu (05xx / 5xx)
                if (! $kvkkHit && preg_match('/5\d{2}/', $yeniFull)) {
                    $cTel = 0;
                    $replaced = preg_replace($telPattern, '0(5XX) XXX XX XX [KVKK]', $yeniFull, -1, $cTel);
                    if ($cTel > 0 && is_string($replaced)) {
                        $yeniFull = $replaced;
                        $maske += $cTel;
                        $kvkkHit = true;
                    }
                }

                // 3c. Kişisel e-posta (@gmail, @hotmail vb.; @saglik.gov.tr korunur)
                if (str_contains($yeniFull, '@') && preg_match($mailPattern, $yeniFull)) {
                    $cMail = 0;
                    $replaced = preg_replace($mailPattern, '[KVKK GİZLİ E-POSTA]', $yeniFull, -1, $cMail);
                    if ($cMail > 0 && is_string($replaced)) {
                        $yeniFull = $replaced;
                        $maske += $cMail;
                        $kvkkHit = true;
                    }
                }

                if ($kvkkHit) {
                    $runTexts[0] = $yeniFull;
                    for ($k = 1; $k < $runSayisi; $k++) {
                        $runTexts[$k] = '';
                    }
                    $pDegisti = true;
                }
            }

            if (! $pDegisti) {
                continue;
            }

            // Değişen paragrafı orijinal run XML yapısını koruyarak yeniden oluştur
            $rebuilt = '';
            $cLast = 0;
            for ($k = 0; $k < $runSayisi; $k++) {
                $mOffset = $m[0][$k][1];
                $mLen = strlen($m[0][$k][0]);
                $rebuilt .= substr($chunk, $cLast, $mOffset - $cLast);

                $openTag = $m[1][$k][0];
                $nt = $runTexts[$k];
                if ($nt !== '' && ! str_contains($openTag, 'xml:space') && ($nt[0] === ' ' || $nt[strlen($nt) - 1] === ' ')) {
                    $openTag = '<w:t xml:space="preserve">';
                }
                $rebuilt .= $openTag.htmlspecialchars($nt, ENT_XML1 | ENT_NOQUOTES, 'UTF-8').'</w:t>';
                $cLast = $mOffset + $mLen;
            }
            $rebuilt .= substr($chunk, $cLast);

            $out[] = substr($xml, $lastWrite, $pStart - $lastWrite);
            $out[] = $rebuilt;
            $lastWrite = $chunkEnd;
        }

        if ($lastWrite === 0) {
            return [$xml, $duzeltme, $maske];
        }

        $out[] = substr($xml, $lastWrite);

        return [implode('', $out), $duzeltme, $maske];
    }

    /** Kurumsal hastane / resmi kurum adreslerini KVKK maskelemesinden muaf tutar. */
    private static function kurumsalAdresMi(string $metin): bool
    {
        $muaf = [
            'Doğanköy', 'DOĞANKÖY', 'Şifa Caddesi', 'Bursa Şehir Hastanesi',
            'Nilüfer Köyü', 'BURSAGAZ', 'Belediye', 'Valilik', 'Kaymakamlığı',
            'İl Sağlık', 'Müdürlüğü', 'Başkanlığı', 'Komutanlığı', 'Emniyet',
            'Devlet Hastanesi', 'Eğitim Araştırma', 'Eğitim ve Araştırma', 'AFAD', 'Kızılay',
        ];
        foreach ($muaf as $k) {
            if (stripos($metin, $k) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * Run metin dizisi üzerinde UTF-8 uyumlu, biçim koruyucu span değiştirme.
     *
     * @param  array<int, string>  $runTexts
     */
    private static function runlardaDegistir(array &$runTexts, string $eski, string $yeni): int
    {
        $eskiLen = mb_strlen($eski, 'UTF-8');
        if ($eskiLen === 0) {
            return 0;
        }

        $count = 0;
        $n = count($runTexts);
        $yeniLen = mb_strlen($yeni, 'UTF-8');
        $searchFrom = 0;
        while (true) {
            $joined = implode('', $runTexts);
            $idx = mb_strpos($joined, $eski, $searchFrom, 'UTF-8');
            if ($idx === false) {
                break;
            }
            $end = $idx + $eskiLen;
            $pos = 0;
            $started = false;

            for ($i = 0; $i < $n; $i++) {
                $rLen = mb_strlen($runTexts[$i], 'UTF-8');
                $rStart = $pos;
                $rEnd = $pos + $rLen;
                $pos = $rEnd;

                if ($rEnd <= $idx || $rStart >= $end) {
                    continue;
                }

                $ls = max(0, $idx - $rStart);
                $le = min($rLen, $end - $rStart);
                $on = mb_substr($runTexts[$i], 0, $ls, 'UTF-8');
                $son = mb_substr($runTexts[$i], $le, null, 'UTF-8');

                if (! $started) {
                    $runTexts[$i] = $on.$yeni.$son;
                    $started = true;
                } else {
                    $runTexts[$i] = $on.$son;
                }
            }

            $searchFrom = $idx + $yeniLen;
            $count++;
            if ($count > 20) {
                break;
            }
        }

        return $count;
    }

    /**
     * @param  array<string, mixed>  $veri
     * @return array<int, array{0: string, 1: string}>
     */
    /**
     * Word üretiminde uygulanacak bul-değiştir listesi (Yeni Yıl Sihirbazı önizlemesi için).
     *
     * @return list<array{0: string, 1: string}>
     */
    public static function degistirmeListesiOku(array $veri): array
    {
        return self::degistirmeListesi($veri);
    }

    private static function degistirmeListesi(array $veri): array
    {
        $ay = (array) ($veri['yillik_ayarlar'] ?? []);
        $yf = (array) ($veri['yatak_ve_fiziki'] ?? []);
        $pe = (array) ($veri['personel_ve_envanter'] ?? []);

        $reps = [];

        $py = trim((string) ($ay['plan_yili'] ?? '2027'));
        if ($py !== '' && $py !== '2027') {
            $reps[] = ['Hastane Afet ve Acil Durum Planı (HAP) 2027', "Hastane Afet ve Acil Durum Planı (HAP) {$py}"];
            $reps[] = ['HAP 2027 YILI EĞİTİM-TATBİKAT PLANI FORMU', "HAP {$py} YILI EĞİTİM-TATBİKAT PLANI FORMU"];
            $reps[] = ['02/01/2027 ilâ', "02/01/{$py} ilâ"];
            $reps[] = ['31/12/2027 arasında', "31/12/{$py} arasında"];
        }

        $teslim = trim((string) ($ay['teslim_tarihi'] ?? "15 Ocak {$py}"));
        if ($teslim !== '' && $teslim !== '15 Ocak 2027') {
            $reps[] = ['15 Ocak 2027 tarihine kadar', "{$teslim} tarihine kadar"];
        }

        $anaRevTar = trim((string) ($ay['ana_plan_revizyon_tarihi'] ?? '08.09.2026'));
        if ($anaRevTar !== '' && $anaRevTar !== '08.09.2026') {
            $reps[] = ['08.09.2026', $anaRevTar];
        }

        $rtar = trim((string) ($ay['kalite_revizyon_tarihi'] ?? '01/09/2025'));
        if ($rtar !== '' && $rtar !== '01/09/2025') {
            $reps[] = ['01/09/2025', $rtar];
        }

        $kaiser = trim((string) ($ay['kaiser_analiz_tarihi'] ?? '01.01.2026'));
        if ($kaiser !== '' && $kaiser !== '01.01.2026') {
            $reps[] = ['KAISER RISK ANALIZI 01.01.2026', "KAISER RISK ANALIZI {$kaiser}"];
        }

        $sayim = trim((string) ($ay['personel_sayim_tarihi'] ?? '07 Aralık 2026'));
        if ($sayim !== '' && $sayim !== '07 Aralık 2026') {
            $reps[] = ['GENEL TOPLAM *07 Aralık  2026', "GENEL TOPLAM *{$sayim}"];
        }

        $egKat = (int) ($ay['form45_egitim_katilimci'] ?? 3861);
        if ($egKat !== 3861 && $egKat > 0) {
            $reps[] = ['3861', (string) $egKat];
        }

        // OYE değişiklikleri (Şema 2.1/2.2 kutucukları ve tüm tablolar)
        foreach ((array) ($veri['oye_ekibi'] ?? []) as $m) {
            $eski = (array) ($m['eski_degerler'] ?? []);
            foreach (['asil_ad', 'asil_tel', 'yedek_ad', 'yedek_tel'] as $alan) {
                $ov = trim((string) ($eski[$alan] ?? ''));
                $nv = trim((string) ($m[$alan] ?? ''));
                if ($ov !== '' && $nv !== '' && $ov !== $nv) {
                    $reps[] = [$ov, $nv];
                }
            }
        }

        // Sayısal göstergeler (Yeni Yıl Sihirbazı gösterge kartı; fiziki/envanter alanları dahil)
        foreach (HapYeniYilSihirbaziServisi::gostergeDegisiklikleri($veri) as $rep) {
            $reps[] = $rep;
        }

        // Şablonda geçen yıldan kalmış yıl ifadeleri (21.12.2026 Word denetimi K5, O1)
        $pyInt = (int) $py;
        if ($pyInt >= 2021 && $pyInt <= 2100) {
            for ($y = 2020; $y < $pyInt; $y++) {
                $reps[] = ["güncellenmiş 15 Ocak {$y} tarihine kadar", "güncellenmiş 15 Ocak {$pyInt} tarihine kadar"];
                if ($y !== $pyInt - 1) {
                    $onceki = $pyInt - 1;
                    $reps[] = ["HAP {$y} YILI EĞİTİM RAPOR FORMU", "HAP {$onceki} YILI EĞİTİM RAPOR FORMU"];
                    $reps[] = ["HAP {$y} YILI TATBİKAT RAPOR FORMU", "HAP {$onceki} YILI TATBİKAT RAPOR FORMU"];
                }
            }
        }

        // Kullanıcının Word Tablo Takibi sekmesinde girdiği metin değişiklikleri
        foreach (HapWordTabloServisi::takipOku()['metin_degisiklikleri'] as $md) {
            $eski = (string) ($md['eski'] ?? '');
            if ($eski !== '' && ! empty($md['aktif']) && $eski !== (string) ($md['yeni'] ?? '')) {
                $reps[] = [$eski, (string) ($md['yeni'] ?? '')];
            }
        }

        // Uzun ifadeler önce değiştirilsin
        usort($reps, fn (array $a, array $b) => mb_strlen($b[0], 'UTF-8') <=> mb_strlen($a[0], 'UTF-8'));

        // Kesin yazım düzeltmeleri EN SONDA: isim kalıpları "Uzm.Dr. Ad" önüne ikinci unvan ekleyebiliyor
        // (ör. "Burcu GÜNSOY" → "Uzm. Dr. Burcu GÜNSOY"); oluşan çift unvan burada temizlenir.
        foreach (self::YAZIM_DUZELTMELERI as $eski => $yeni) {
            $reps[] = [$eski, $yeni];
        }

        return $reps;
    }

    /** @return array<string, mixed> */
    private static function varsayilanVeri(): array
    {
        return [
            'hastane_adi' => 'T.C. Sağlık Bakanlığı Bursa Şehir Hastanesi',
            'yillik_ayarlar' => [
                'kaynak_dosya' => 'HAP 2027 (güncel)3.docx',
                'dokuman_kodu' => 'AD.PL.01',
                'yayin_tarihi' => '13.07.2021',
                'ana_plan_revizyon_no' => '06',
                'ana_plan_revizyon_tarihi' => '08.09.2026',
                'sayfa_sayisi' => '1443',
                'ek_sayisi' => '29',
                'plan_yili' => '2027',
                'teslim_tarihi' => '15 Ocak 2027',
                'istatistik_baz_yili' => '2026',
                'personel_sayim_tarihi' => '07 Aralık 2026',
                'kalite_revizyon_no' => '02',
                'kalite_revizyon_tarihi' => '01/09/2025',
                'kaiser_analiz_tarihi' => '01.01.2026',
                'form45_egitim_katilimci' => 3861,
                'form46_masabasi_katilimci' => 75,
                'form46_uygulama_katilimci' => 195,
                'kbrn_durumu' => 'Aktif',
                'yora_durumu' => 'Kısmen tamamlandı, devam etmektedir',
                'afet_konteyneri_durumu' => 'Satınalma aşamasında',
                'oym_ana_konumu' => 'FTR Binası 2. Klinik Kat',
                'medya_bilgilendirme_alani' => 'Başhekimlik Camlı İdari Toplantı Salonu',
            ],
            'oye_ekibi' => [],
            'sema_sorumlulari' => [],
            'yatak_ve_fiziki' => [],
            'personel_ve_envanter' => [],
            'eksikler_listesi' => [],
            'revizyon_gecmisi' => [],
        ];
    }
}
