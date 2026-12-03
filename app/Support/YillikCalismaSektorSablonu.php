<?php

namespace App\Support;

use App\Models\Firma;
use App\Models\YillikPlan;

/**
 * Yıllık Çalışma Planı — 7 Sektör Şablonu + Tehlike Sınıfı Duyarlı Yasal Periyot Dağıtıcısı.
 *
 * Mevcut 36 maddelik standart şablonu baz alır; seçilen sektöre ve firmanın tehlike sınıfına
 * (Çok Tehlikeli / Tehlikeli / Az Tehlikeli / 50+ Çalışan / Maden) göre:
 *  - Gerçekçi 3 aylık / 6 aylık / yıllık Q1–Q4 dengeli ay dağıtımı uygular (Ekim–Aralık yığılmasını giderir)
 *  - Özel Politika Gerektiren Gruplar (6331 m.10) ve İlkyardımcı / Ekip Sertifika Takibi satırlarını ekler
 *  - Ofis/Hizmet gibi sektörlerde gereksiz ağır sanayi satırlarını (ATEX, Basınçlı Kap, Vinç) temizler
 *  - Maden işyerlerinde 6 ayda 1 acil durum tatbikatı ve ÖFK / gaz ölçüm satırlarını ekler
 *  - Mevcut tamamlanmış (G) ayları ve sözleşme başlangıç kilidini korur.
 */
class YillikCalismaSektorSablonu
{
    public const SEKTORLER = [
        'genel_uretim' => 'Fabrika / Genel Üretim (38 faaliyet · Q1–Q4 dengeli)',
        'insaat_santiye' => 'İnşaat / Şantiye (Yüksekte çalışma, iskele, kazı, SGP dahil)',
        'ofis_hizmet' => 'Ofis / Hizmet / Ticaret (Yalın — ağır sanayi satırları çıkarılır)',
        'metal_makina' => 'Metal / Makina / Otomotiv (Kaynak, pres, vinç, gürültü/toz)',
        'depo_lojistik' => 'Depo / Lojistik (Forklift, raf güvenliği, yükleme rampası)',
        'saglik_hastane' => 'Sağlık / Hastane / Klinik (Biyolojik risk, radyasyon, tıbbi atık)',
        'maden' => 'Maden / Taş Ocağı (6 ayda 1 tatbikat, ÖFK, gaz/toz ölçümü)',
    ];

    /**
     * Firmanın NACE koduna göre en uygun sektör şablonunu önerir.
     */
    public static function onerilenSektor(?Firma $firma): string
    {
        $nace = preg_replace('/\D/', '', (string) $firma?->nace_kodu);
        $iki = substr($nace, 0, 2);

        return match (true) {
            in_array($iki, ['05', '06', '07', '08', '09'], true) => 'maden',
            in_array($iki, ['41', '42', '43'], true) || YillikPlanSablonu::santiyeMi($firma) => 'insaat_santiye',
            in_array($iki, ['86', '87', '88'], true) => 'saglik_hastane',
            in_array($iki, ['49', '50', '51', '52', '53'], true) => 'depo_lojistik',
            in_array($iki, ['24', '25', '28', '29', '30'], true) => 'metal_makina',
            in_array($iki, ['62', '63', '64', '65', '66', '68', '69', '70', '73', '74', '78', '82', '85'], true) => 'ofis_hizmet',
            default => 'genel_uretim',
        };
    }

    /**
     * Seçilen sektör şablonunu firmanın tehlike sınıfı, çalışan sayısı ve sözleşme kilidine göre üretir.
     *
     * @param  array<int, array<string, mixed>>  $mevcutSatirlar  G (tamamlandi) işaretlerini korumak için
     * @return array<int, array<string, mixed>>
     */
    public static function uret(Firma $firma, int $yil, string $sektor, array $mevcutSatirlar = []): array
    {
        $kilitAy = $firma->planKilitAyIndeksi($yil);
        $sinif = $firma->tehlike_sinifi ?: 'tehlikeli';
        $madenMi = $sektor === 'maden';

        // Mevcut G'leri normalize faaliyet adıyla sakla
        $mevcutG = [];
        foreach ($mevcutSatirlar as $m) {
            $key = EgitimKonulari::normalize((string) ($m['faaliyet'] ?? ''));
            foreach (($m['aylar'] ?? []) as $ay => $d) {
                if ($d === 'tamamlandi') {
                    $mevcutG[$key][$ay] = true;
                }
            }
        }

        $temel = config('yillik_plan_sablonu.faaliyetler', []);
        $satirlar = [];

        $ofisHaricAnaKonular = ['PATLAYICI ORTAM', 'İŞ EKİPMANLARI', 'MAKİNE GÜVENLİĞİ', 'ALT İŞVEREN'];

        foreach ($temel as $f) {
            $ana = (string) ($f['ana_konu'] ?? '');
            $ad = (string) ($f['faaliyet'] ?? '');

            if ($sektor === 'ofis_hizmet' && in_array($ana, $ofisHaricAnaKonular, true)) {
                continue;
            }

            // Gerçekçi, tehlike sınıfı duyarlı ve Q1–Q4 dengeli periyot & ay ataması
            $aylarIndeks = $f['varsayilan_aylar'] ?? [];
            $frekans = (string) ($f['frekans'] ?? '');

            if (str_contains($ad, 'Yıllık çalışma planının') || str_contains($ad, 'Yıllık eğitim planının')) {
                $aylarIndeks = [0, 11]; // Ocak gözden geçirme + Aralık yeni yıl hazırlığı
                $frekans = 'Yılda 1 (Yıl Başı / Sonu)';
            } elseif (str_contains($ad, 'Risk değerlendirmesinin')) {
                $frekans = match ($sinif) {
                    'cok_tehlikeli' => '2 Yılda 1 / Yıllık Gözden Geçirme',
                    'tehlikeli' => '4 Yılda 1 / Yıllık Gözden Geçirme',
                    default => '6 Yılda 1 / Yıllık Gözden Geçirme',
                };
                $aylarIndeks = $sinif === 'cok_tehlikeli' ? [0, 5, 11] : [1, 7];
            } elseif (str_contains($ad, 'Acil durum planının')) {
                $frekans = match ($sinif) {
                    'cok_tehlikeli' => '2 Yılda 1 / Yıllık Kontrol',
                    'tehlikeli' => '4 Yılda 1 / Yıllık Kontrol',
                    default => '6 Yılda 1 / Yıllık Kontrol',
                };
                $aylarIndeks = [1]; // Şubat
            } elseif (str_contains($ad, 'Acil durum ekipleri')) {
                $aylarIndeks = [1, 7]; // Şubat & Ağustos
            } elseif (str_contains($ad, 'tatbikat')) {
                $frekans = $madenMi ? '6 Ayda 1 (Maden Yön.)' : 'Yılda En Az 1';
                $aylarIndeks = $madenMi ? [3, 9] : [5]; // Maden: Nisan & Ekim; Diğer: Haziran
            } elseif (str_contains($ad, 'Yangın söndürücüler')) {
                $frekans = '6 Aylık Kontrol / Yıllık Bakım';
                $aylarIndeks = [2, 8]; // Mart & Eylül
            } elseif (str_contains($ad, 'Yangın algılama')) {
                $frekans = 'Yılda 1';
                $aylarIndeks = [3]; // Nisan
            } elseif (str_contains($ad, 'Kaldırma ve iletme') || str_contains($ad, 'Basınçlı kap')) {
                $frekans = 'Yılda 1 (EK-III)';
                $aylarIndeks = [4]; // Mayıs
            } elseif (str_contains($ad, 'panolar, prizler')) {
                $frekans = '3 Aylık';
                $aylarIndeks = [2, 5, 8, 11]; // Mar, Haz, Eyl, Ara
            } elseif (str_contains($ad, 'topraklama ve yıldırımdan')) {
                $frekans = 'Yılda 1';
                $aylarIndeks = [4]; // Mayıs
            } elseif (str_contains($ad, 'Kimyasal envanter')) {
                $frekans = '6 Aylık / Değişiklikte';
                $aylarIndeks = [2, 8]; // Mart & Eylül
            } elseif (str_contains($ad, 'Patlamadan korunma')) {
                $aylarIndeks = [3]; // Nisan
            } elseif (str_contains($ad, 'Gürültü, toz')) {
                $aylarIndeks = [6]; // Temmuz
            } elseif (str_contains($ad, 'Periyodik sağlık muayeneleri')) {
                $frekans = match ($sinif) {
                    'cok_tehlikeli' => 'Yılda 1 (Çok Tehlikeli)',
                    'tehlikeli' => '3 Yılda 1 (Tehlikeli)',
                    default => '5 Yılda 1 (Az Tehlikeli)',
                };
                $aylarIndeks = $sinif === 'cok_tehlikeli' ? [2, 8] : [3];
            } elseif (str_contains($ad, 'temel İSG eğitimlerinin')) {
                $frekans = match ($sinif) {
                    'cok_tehlikeli' => 'Yılda 1 (16 Saat)',
                    'tehlikeli' => '2 Yılda 1 (12 Saat)',
                    default => '3 Yılda 1 (8 Saat)',
                };
                $aylarIndeks = $sinif === 'cok_tehlikeli' ? [1, 4, 7, 10] : [2, 8];
            } elseif (str_contains($ad, 'İçme-kullanma suyu')) {
                $frekans = '6 Aylık';
                $aylarIndeks = [3, 9];
            } elseif (str_contains($ad, 'Elle taşıma, ergonomi')) {
                $frekans = '3 Aylık';
                $aylarIndeks = [2, 5, 8, 11];
            } elseif (str_contains($ad, 'Çalışan temsilcisi')) {
                $aylarIndeks = [0]; // Ocak
            }

            $f['frekans'] = $frekans;
            $f['varsayilan_aylar'] = $aylarIndeks;
            $satirlar[] = $f;
        }

        // Her sektöre eklenen 2 kritik yasal satır (6331 m.10 Özel Politika + İlkyardımcı Sertifika)
        $satirlar[] = [
            'ana_konu' => 'ÖZEL POLİTİKA GRUPLARI',
            'faaliyet' => 'Genç/çocuk, gebe/emziren, engelli ve kronik/yaşlı çalışanların risk ve sağlık gözetimi takibi',
            'frekans' => '6 Aylık / Değişiklikte',
            'sorumlu' => 'İşyeri Hekimi / İGU / İşveren',
            'yasal_gereklilik' => '6331 sayılı İSG Kanunu md.10; Gebe veya Emziren Kadınların Çalıştırılma Şartlarıyla İlgili Yönetmelik',
            'kayit_notu' => 'Özel politika takibi',
            'varsayilan_aylar' => [1, 7],
        ];
        $satirlar[] = [
            'ana_konu' => 'ACİL DURUM',
            'faaliyet' => 'İlkyardımcı sertifika geçerlilik (3 yıl) ve acil durum ekiplerinin yıllık uygulamalı eğitim takibi',
            'frekans' => 'Yılda 1 / 3 Yılda 1 Yenileme',
            'sorumlu' => 'İşveren / İşyeri Hekimi / İGU',
            'yasal_gereklilik' => 'İlkyardım Yönetmeliği; İşyerlerinde Acil Durumlar Hakkında Yönetmelik md.11',
            'kayit_notu' => 'İlkyardımcı sertifika',
            'varsayilan_aylar' => [2, 8],
        ];

        // Sektöre özel ek faaliyetler
        foreach (self::sektoreOzelSatirlar($sektor) as $ek) {
            $satirlar[] = $ek;
        }

        $hazir = YillikPlan::maddeAylarIle($satirlar, $kilitAy);
        $hazir = YillikPlanSablonu::kurulPeriyodunuYerlestir($hazir, $firma, $kilitAy);

        // Mevcut G (tamamlandi) işaretlerini koru
        foreach ($hazir as $i => $row) {
            $key = EgitimKonulari::normalize((string) ($row['faaliyet'] ?? ''));
            foreach (($mevcutG[$key] ?? []) as $ay => $_) {
                $hazir[$i]['aylar'][$ay] = 'tamamlandi';
            }
        }

        return $hazir;
    }

    /** @return array<int, array<string, mixed>> */
    private static function sektoreOzelSatirlar(string $sektor): array
    {
        return match ($sektor) {
            'insaat_santiye' => [[
                'ana_konu' => 'YAPI İŞLERİ / SGP',
                'faaliyet' => 'Sağlık ve Güvenlik Planı (SGP), cephe iskelesi, kazı/iksa ve yüksekte çalışma yaşam hattı kontrolleri',
                'frekans' => 'Aylık / Faz Değişiminde',
                'sorumlu' => 'İGU / Şantiye Şefi / İşveren',
                'yasal_gereklilik' => 'Yapı İşlerinde İş Sağlığı ve Güvenliği Yönetmeliği (Ek-3 / Ek-4)',
                'kayit_notu' => 'SGP & İskele kontrol',
                'varsayilan_aylar' => range(0, 11),
            ]],
            'maden' => [[
                'ana_konu' => 'MADEN GÜVENLİĞİ',
                'faaliyet' => 'Sağlık ve Güvenlik Dokümanı (SGD), ferdi kurtarıcı (ÖFK) SKT/seri takibi, gaz/toz ölçümü ve tahkimat denetimi',
                'frekans' => 'Aylık / 6 Ayda 1 Tatbikat',
                'sorumlu' => 'İşveren / İGU / Daimi Nezaretçi',
                'yasal_gereklilik' => 'Maden İşyerlerinde İş Sağlığı ve Güvenliği Yönetmeliği',
                'kayit_notu' => 'SGD & ÖFK takibi',
                'varsayilan_aylar' => range(0, 11),
            ]],
            'saglik_hastane' => [[
                'ana_konu' => 'BİYOLOJİK / RADYASYON',
                'faaliyet' => 'Kesici-delici alet yaralanma takibi, aşılama, tıbbi atık ve radyasyon dozimetre (EK-1) kontrolleri',
                'frekans' => '3 Aylık / Sürekli',
                'sorumlu' => 'İşyeri Hekimi / İGU / Enfeksiyon Komitesi',
                'yasal_gereklilik' => 'Biyolojik Etkenlere Maruziyet Risklerinin Önlenmesi Hakkında Yönetmelik; Radyasyon Güvenliği Yön.',
                'kayit_notu' => 'Dozimetre & Aşı',
                'varsayilan_aylar' => [2, 5, 8, 11],
            ]],
            'depo_lojistik' => [[
                'ana_konu' => 'DEPO VE RAF GÜVENLİĞİ',
                'faaliyet' => 'Depo raf statik/hasar kontrolü, yükleme rampası takoz/bariyer ve forklift-yaya ayrımı denetimi',
                'frekans' => '3 Aylık',
                'sorumlu' => 'İGU / Depo Sorumlusu',
                'yasal_gereklilik' => 'İş Ekipmanları Yönetmeliği; İşyeri Bina ve Eklentileri Yönetmeliği',
                'kayit_notu' => 'Raf & Rampa kontrol',
                'varsayilan_aylar' => [2, 5, 8, 11],
            ]],
            'metal_makina' => [[
                'ana_konu' => 'SICAK İŞ / PRES / KAYNAK',
                'faaliyet' => 'Kaynak dumanı lokal havalandırma, pres çift-el/ışık perdesi koruyucuları ve sıcak iş izin kontrolleri',
                'frekans' => 'Aylık',
                'sorumlu' => 'İGU / Üretim & Bakım Sorumlusu',
                'yasal_gereklilik' => 'İş Ekipmanları Yönetmeliği; Kimyasal Maddeler Yönetmeliği',
                'kayit_notu' => 'Pres & Sıcak İş',
                'varsayilan_aylar' => range(0, 11),
            ]],
            default => [],
        };
    }
}
