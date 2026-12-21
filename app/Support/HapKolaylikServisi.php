<?php

namespace App\Support;

use Barryvdh\DomPDF\Facade\Pdf;
use PhpOffice\PhpSpreadsheet\IOFactory;
use RuntimeException;

/**
 * HAP Yıllık Yönetim Kolaylıkları:
 * 1) Master Excel (.xlsx) İçe Aktarma & Fark Önizleme (Import)
 * 2) 7 Hastane Birimine Hazır EBYS Veri Talep Yazısı (Metin + PDF)
 * 3) Kılavuz v2 EK 3-A (Onay Sayfası) + EK 3-B (19 Üye İmza Listesi) + Md. 10(5) Toplantı Tutanağı PDF
 * 4) Canlı KAISER Risk Analizi (EK 2-C) Hesaplayıcı + Resmi PDF
 * 5) Eksik Maddesi -> İlgili Sekme Kısayol Haritası
 */
class HapKolaylikServisi
{
    /**
     * Master Excel dosyasını okur ve mevcut veri havuzu ile karşılaştırarak
     * güvenli fark önizlemesi (eski -> yeni) üretir.
     *
     * @param  array<string, mixed>  $mevcutVeri
     * @return array{yeni_veri: array<string, mixed>, farklar: array<int, array{sekme: string, alan: string, eski: string, yeni: string}>}
     */
    public static function excelFarkAnalizi(string $xlsxYol, array $mevcutVeri): array
    {
        if (! is_file($xlsxYol)) {
            throw new RuntimeException('Yüklenen Excel dosyası bulunamadı.');
        }

        ExcelBellek::artir();
        $kitap = IOFactory::load($xlsxYol);
        $yeniVeri = $mevcutVeri;
        $farklar = [];

        // 1) Sekme: 01_Yillik_Fiziki_Envanter
        if ($kitap->sheetNameExists('01_Yillik_Fiziki_Envanter')) {
            $s1 = $kitap->getSheetByName('01_Yillik_Fiziki_Envanter');
            $katMap = [
                'Yıllık Ayarlar' => 'yillik_ayarlar',
                'Yatak ve Fiziki' => 'yatak_ve_fiziki',
                'Personel ve Envanter' => 'personel_ve_envanter',
            ];
            foreach ($s1->toArray(null, true, false, false) as $idx => $row) {
                if ($idx === 0) {
                    continue;
                }
                $kat = trim((string) ($row[0] ?? ''));
                $anahtar = trim((string) ($row[1] ?? ''));
                $hamDeger = $row[2] ?? null;
                if (! isset($katMap[$kat]) || $anahtar === '' || $hamDeger === null) {
                    continue;
                }
                $hedefGrup = $katMap[$kat];
                $eskiVal = $mevcutVeri[$hedefGrup][$anahtar] ?? null;
                if ($eskiVal === null && ! array_key_exists($anahtar, (array) ($mevcutVeri[$hedefGrup] ?? []))) {
                    continue;
                }
                $yeniVal = is_int($eskiVal)
                    ? (int) round((float) str_replace(',', '.', (string) $hamDeger))
                    : (is_float($eskiVal)
                        ? (float) str_replace(',', '.', (string) $hamDeger)
                        : trim((string) $hamDeger));

                if ((string) $eskiVal !== (string) $yeniVal) {
                    $yeniVeri[$hedefGrup][$anahtar] = $yeniVal;
                    $farklar[] = [
                        'sekme' => $kat,
                        'alan' => $anahtar,
                        'eski' => (string) $eskiVal,
                        'yeni' => (string) $yeniVal,
                    ];
                }
            }
        }

        // 2) Sekme: 02_OYE_Asil_Yedek
        if ($kitap->sheetNameExists('02_OYE_Asil_Yedek')) {
            $s2 = $kitap->getSheetByName('02_OYE_Asil_Yedek');
            $oyeIndex = [];
            foreach ((array) ($yeniVeri['oye_ekibi'] ?? []) as $i => $m) {
                $oyeIndex[(string) ($m['id'] ?? '')] = $i;
            }
            $alanMap = [
                2 => 'asil_ad', 3 => 'asil_unvan', 4 => 'asil_tel', 5 => 'asil_email',
                6 => 'yedek_ad', 7 => 'yedek_unvan', 8 => 'yedek_tel', 9 => 'yedek_email',
            ];
            foreach ($s2->toArray(null, true, false, false) as $idx => $row) {
                if ($idx === 0) {
                    continue;
                }
                $kod = trim((string) ($row[0] ?? ''));
                if (! isset($oyeIndex[$kod])) {
                    continue;
                }
                $i = $oyeIndex[$kod];
                foreach ($alanMap as $col => $key) {
                    $nv = trim((string) ($row[$col] ?? ''));
                    $ov = trim((string) ($yeniVeri['oye_ekibi'][$i][$key] ?? ''));
                    if ($nv !== '' && $nv !== $ov) {
                        $yeniVeri['oye_ekibi'][$i][$key] = $nv;
                        $farklar[] = [
                            'sekme' => 'OYE Ekibi',
                            'alan' => "{$kod} ({$key})",
                            'eski' => $ov,
                            'yeni' => $nv,
                        ];
                    }
                }
            }
        }

        // 3) Sekme: 03_Sema_Sorumlulari
        if ($kitap->sheetNameExists('03_Sema_Sorumlulari')) {
            $s3 = $kitap->getSheetByName('03_Sema_Sorumlulari');
            $srmIndex = [];
            foreach ((array) ($yeniVeri['sema_sorumlulari'] ?? []) as $i => $s) {
                $srmIndex[(string) ($s['id'] ?? '')] = $i;
            }
            foreach ($s3->toArray(null, true, false, false) as $idx => $row) {
                if ($idx === 0) {
                    continue;
                }
                $kod = trim((string) ($row[0] ?? ''));
                if (! isset($srmIndex[$kod])) {
                    continue;
                }
                $i = $srmIndex[$kod];
                foreach ([3 => 'asil', 4 => 'yedek'] as $col => $key) {
                    $nv = trim((string) ($row[$col] ?? ''));
                    $ov = trim((string) ($yeniVeri['sema_sorumlulari'][$i][$key] ?? ''));
                    if ($nv !== '' && $nv !== $ov) {
                        $yeniVeri['sema_sorumlulari'][$i][$key] = $nv;
                        $farklar[] = [
                            'sekme' => 'Birim Sorumluları',
                            'alan' => "{$kod} ({$key})",
                            'eski' => $ov,
                            'yeni' => $nv,
                        ];
                    }
                }
            }
        }

        // 4) Sekme: 05_HAP_Komisyonu_Md8
        if ($kitap->sheetNameExists('05_HAP_Komisyonu_Md8')) {
            $s5 = $kitap->getSheetByName('05_HAP_Komisyonu_Md8');
            foreach ($s5->toArray(null, true, false, false) as $idx => $row) {
                if ($idx === 0) {
                    continue;
                }
                $no = (int) ($row[0] ?? 0);
                if ($no < 1 || ! isset($yeniVeri['hap_komisyonu'][$no - 1])) {
                    continue;
                }
                $i = $no - 1;
                foreach ([2 => 'ad_soyad', 4 => 'sertifika'] as $col => $key) {
                    $nv = trim((string) ($row[$col] ?? ''));
                    $ov = trim((string) ($yeniVeri['hap_komisyonu'][$i][$key] ?? ''));
                    if ($nv !== '' && $nv !== $ov) {
                        $yeniVeri['hap_komisyonu'][$i][$key] = $nv;
                        $farklar[] = [
                            'sekme' => 'HAP Komisyonu',
                            'alan' => "Üye #{$no} ({$key})",
                            'eski' => $ov,
                            'yeni' => $nv,
                        ];
                    }
                }
            }
        }

        // 5) Sekme: 06_Afet_Timleri_Md19
        if ($kitap->sheetNameExists('06_Afet_Timleri_Md19')) {
            $s6 = $kitap->getSheetByName('06_Afet_Timleri_Md19');
            foreach ($s6->toArray(null, true, false, false) as $idx => $row) {
                if ($idx === 0) {
                    continue;
                }
                $i = $idx - 1;
                if (! isset($yeniVeri['afet_timleri'][$i])) {
                    continue;
                }
                foreach ([1 => 'hekim', 2 => 'toplam_personel', 3 => 'sertifikali_personel'] as $col => $key) {
                    $raw = $row[$col] ?? null;
                    if ($raw === null || $raw === '') {
                        continue;
                    }
                    $nv = str_contains($key, 'personel') ? (int) $raw : trim((string) $raw);
                    $ov = $yeniVeri['afet_timleri'][$i][$key] ?? '';
                    if ((string) $nv !== (string) $ov) {
                        $yeniVeri['afet_timleri'][$i][$key] = $nv;
                        $farklar[] = [
                            'sekme' => 'Afet Timleri (Md. 19)',
                            'alan' => ($yeniVeri['afet_timleri'][$i]['tim'] ?? "Tim {$idx}")." ({$key})",
                            'eski' => (string) $ov,
                            'yeni' => (string) $nv,
                        ];
                    }
                }
            }
        }

        return [
            'yeni_veri' => $yeniVeri,
            'farklar' => $farklar,
        ];
    }

    /**
     * Kılavuz v2 EK 2-C KAISER Risk Analizi canlı hesaplama ve yüksekten düşüğe sıralama.
     * Formül: Göreli Risk (%) = (Olasılık / 3) * ((İnsan + Mal + İş + Hazırlık + İç + Dış) / 18) * 100
     *
     * @param  array<string, mixed>  $veri
     * @return array<int, array<string, mixed>>
     */
    public static function kaiserHesapla(array $veri): array
    {
        $satirlar = [];
        foreach ((array) ($veri['kaiser_tehlikeler'] ?? []) as $idx => $t) {
            $olas = max(0, min(3, (int) ($t['olasilik'] ?? 0)));
            $etki = max(0, min(3, (int) ($t['insan'] ?? 0)))
                + max(0, min(3, (int) ($t['mal'] ?? 0)))
                + max(0, min(3, (int) ($t['is'] ?? 0)))
                + max(0, min(3, (int) ($t['hazirlik'] ?? 0)))
                + max(0, min(3, (int) ($t['ic'] ?? 0)))
                + max(0, min(3, (int) ($t['dis'] ?? 0)));

            $riskYuzde = (int) round(($olas / 3) * ($etki / 18) * 100);
            $seviye = $riskYuzde >= 50 ? 'YÜKSEK' : ($riskYuzde >= 25 ? 'ORTA' : 'DÜŞÜK');
            $renk = $riskYuzde >= 50 ? 'err' : ($riskYuzde >= 25 ? 'warn' : 'ok');

            $satirlar[] = $t + [
                'index' => $idx,
                'risk_yuzde' => $riskYuzde,
                'seviye' => $seviye,
                'renk' => $renk,
            ];
        }

        usort($satirlar, fn (array $a, array $b) => $b['risk_yuzde'] <=> $a['risk_yuzde']);

        return $satirlar;
    }

    /**
     * 7 hastane birimine gönderilecek hazır EBYS resmi veri talep yazılarını üretir.
     *
     * @param  array<string, mixed>  $veri
     * @return array<string, array{birim: string, konu: string, maddeler: array<int, string>, ebys_metin: string}>
     */
    public static function birimTalepListesi(array $veri): array
    {
        $py = (string) ($veri['yillik_ayarlar']['plan_yili'] ?? '2027');
        $hastane = (string) ($veri['hastane_adi'] ?? 'T.C. Sağlık Bakanlığı Bursa Şehir Hastanesi');
        $pe = (array) ($veri['personel_ve_envanter'] ?? []);
        $yf = (array) ($veri['yatak_ve_fiziki'] ?? []);
        $analiz72 = HapKrizVeAltyapiServisi::yetmisIkiSaatAnalizi($veri);

        $birimler = [
            'ik' => [
                'birim' => 'İnsan Kaynakları ve Personel Birimi',
                'konu' => "HAP {$py} Yılı Güncel Personel Dağılımı ve İletişim Teyidi (Yönetmelik Md. 15)",
                'maddeler' => [
                    'Güncel Kamu ('.($pe['kamu_personeli_toplam'] ?? 4911).') + İSS ('.($pe['iss_firma_personeli'] ?? 2361).') = Genel Personel dağılımı (Form-36/37/38/39/40).',
                    '4 OYE yöneticisinin belge içi çelişkili GSM numaralarının teyidi (Uzm. Dr. Engin ERTEK, Uzm. Dr. Perihan BİLEN, Uzm. Dr. Burcu GÜNSOY, Nazan ÇIRAY).',
                    'Bölüm 5 Personel Listesinde 11 haneli bozuk görünen 2 GSM numarasının doğrulanması: HASAN ARSLAN (5444232569) ve İREM ŞEKER (5444231770).',
                    'HAP Uygulama Yönetmeliği Md. 15(1) gereği idari görev değişikliklerinin ANINDA, ekip değişikliklerinin 6 ayda bir (Temmuz ve Ocak) HAP Ofisine bildirilmesi.',
                ],
            ],
            'teknik' => [
                'birim' => 'Teknik Hizmetler / BRS-İSS Direktörlüğü',
                'konu' => "HAP {$py} Yılı Kritik Altyapı, Sismik İzolatör, O₂ ve YORA Verileri",
                'maddeler' => [
                    'Deprem sonrası ilk 15 dakikada B03 Sismik İzolatör Katı ve esnek tesisat (su/O₂/doğalgaz) kontrolünü yapacak yetkili mühendislerin isim ve iletişim bilgileri.',
                    'O₂ tankı sayısının kesinleştirilmesi (planda 7×20 ton + 1×10 ton = 150 ton vs 6×20 ton çelişkisi) ve tam dolulukta kaç saat yettiği bilgisi.',
                    'Sabit ('.($yf['jenerator_sabit'] ?? 13).') + Seyyar ('.($yf['jenerator_seyyar'] ?? 4).') jeneratör yakıt yeterliliği (72 saat+), su deposu ('.($yf['su_deposu_m3'] ?? 5000).' m³), FM-200 ve yangın tüpü güncel sayıları.',
                    'Ana OYM hasar görürse kullanılacak Alternatif OYM konumu (Kılavuz 3.3), Heliport gece aydınlatması/GPS koordinatı (EK 4-D) ve Form-49 YORA sabitleme ilerleme raporu.',
                ],
            ],
            'egitim' => [
                'birim' => 'Eğitim Birimi ve Kalite Yönetim Direktörlüğü',
                'konu' => "HAP {$py} Yılı Eğitim-Tatbikat Raporları (Form-45/46) ve Komisyon Sertifikaları (Md. 17)",
                'maddeler' => [
                    'Bir önceki yıl gerçekleşen personel afet eğitimlerinin toplam katılımcı sayısı (Form-45 — planda hâlâ 2025 verisi 3.861 görünüyor).',
                    'Bir önceki yıl icra edilen Masa Başı ve Uygulama Tatbikatlarının katılımcı/rapor özeti (Form-46).',
                    'Yönetmelik Md. 8 ve Md. 17 gereği zorunlu 19 HAP Komisyonu üyesinin 3 günlük HAP Uygulayıcı ve Başhekim Yönetici eğitimi sertifika durumları.',
                    'Kalite Direktörü ve Acil/Ameliyathane/YBÜ Sorumlu Hemşirelerinin EK 3-B Komisyon listesi için güncel isimleri.',
                ],
            ],
            'umke' => [
                'birim' => 'Acil Tıp Kliniği ve Hastane UMKE / Afet Timleri Sorumluluğu',
                'konu' => 'Yönetmelik Md. 19 — 6 Hastane Afet Timi (UMKE) Sertifika ve Kadro Tamamlama',
                'maddeler' => [
                    '1.000–1.999 yataklı hastanelerde Yönetmelik Md. 19 gereği en az 6 Afet Timi (her timde 1 hekim + en az 4 sertifikalı sağlık personeli = 5 sertifikalı kişi) zorunludur.',
                    'EK 4-N 1. Ekip 4. sıradaki boş satıra temel eğitimli/UMKE sertifikalı 1 sağlık personeli görevlendirilmesi (şu an 1. Ekip 4 sertifikalı ile yasal alt sınırın altında).',
                    '1. Ekipte Özer ŞAHİN ve 5. Ekipte Beyar SANCAR için UMKE/Afet Timi temel eğitiminin planlanması.',
                    'Bakanlık Standart Triyaj Kartı stoğunun (Md. 18) ve Afet Triyaj Alanı malzeme kontrolünün teyidi.',
                ],
            ],
            'satinalma' => [
                'birim' => 'İdari ve Mali İşler / Satınalma Müdürlüğü',
                'konu' => "HAP {$py} Yılı EK 4-H Protokol Tarihleri, 72 Saat Gıda/Su Stoğu ve Frigorifik Morg",
                'maddeler' => [
                    'EK 4-H kapsamındaki tüm tedarikçi protokollerinin (akaryakıt, ilaç/sarf, su/gıda, güvenlik, iletişim, yangın, Kızılay kan, komşu hastane) güncel imza ve bitiş tarihleri.',
                    '72 saat öz-yeterlilik (Md. 1) için depodaki afet kumanyası/gıda stoğu (hedef ~'.number_format((int) $analiz72['hedef_ogun'], 0, ',', '.').' öğün) ve kapalı içme suyu (hedef ~'.number_format((int) $analiz72['hedef_icme_suyu_l'], 0, ',', '.').' L) miktarları.',
                    '32 gözlü morg kapasitesinin büyük afette yetersiz kalması nedeniyle Bursa Büyükşehir Belediyesi / AFAD ile Frigorifik (Soğutmalı) Geçici Morg/Konteyner protokolü yapılması.',
                    'Afet Konteyneri satınalma sürecinin güncel aşaması.',
                ],
            ],
            'bilgi_islem' => [
                'birim' => 'Bilgi İşlem Birimi ve Santral / İSS Çağrı Merkezi',
                'konu' => "HAP {$py} Yılı Kriz Haberleşme (Uydu/Telsiz/Afet Hattı) ve SRM-19 Görevlendirme",
                'maddeler' => [
                    'Şema 2.1–2.2 (SRM-19) Santral / Bilgi İşlem Donanım Asil Sorumlusu olarak gerçek kişi ad-soyad ve iletişim bilgisinin bildirilmesi.',
                    'Kılavuz v2 Md. 3.3.2 gereği Afete Özel tahsisli telefon numarasının belirlenmesi.',
                    'GSM çöküşü senaryosunda kullanılacak Uydu Telefonu, AFAD/İl SAKOM ortak telsiz kanalı/röle bilgisi ve 88 telsizin şarj/batarya kontrol kaydı.',
                    'HBYS/Siber saldırı kesintisinde manuel kağıt kayıt formlarına geçiş tatbikatının teyidi.',
                ],
            ],
            'bashekimlik' => [
                'birim' => 'Başhekimlik Makamı ve HAP Hazırlama Komisyonu',
                'konu' => "HAP {$py} Yılı Onay Süreci (EK 3-A/3-B), Tatbikat Takvimi ve Komisyon Kararları",
                'maddeler' => [
                    'EK 3-A (HAP Onay Sayfası) ve EK 3-B (19 Üye Komisyon İmza Listesi) belgelerinin 2027 yılı için ıslak imza ile onaylanması (15 Ocak KHHB teslimi).',
                    'Yönetmelik Md. 16 gereği 2027 yılı Masa Başı ve Saha tatbikatları için birbirinden farklı 2 senaryo ve kesin tarihlerin Ocak 1. haftasında İl Sağlık Afet Birimine bildirilmesi.',
                    'Çifte OYE görevi bulunan yöneticilerin (Doç. Dr. Eralp ÇEVİKKALP ve Mehmet İsa BİNGÖLBALİ) yedekleme değerlendirmesi.',
                    'Radyasyon güvenliği için mülga TAEK yerine NDK/TENMAK sorumlusunun (Linac/İyotlu Tedavi) onaylanması.',
                ],
            ],
        ];

        $sonuc = [];
        foreach ($birimler as $kod => $b) {
            $maddeMetin = [];
            foreach ($b['maddeler'] as $i => $m) {
                $maddeMetin[] = ($i + 1).'. '.$m;
            }
            $ebys = implode("\n", [
                "T.C.\nSAĞLIK BAKANLIĞI\n{$hastane}\nHAP Ofisi / Başhekimlik",
                '',
                "Konu: {$b['konu']}",
                "Dağıtım: {$b['birim']}",
                '',
                "18 Mart 2020 tarih ve 31072 sayılı Resmî Gazete'de yayımlanan Hastane Afet ve Acil Durum Planları (HAP) Uygulama Yönetmeliği ve T.C. Sağlık Bakanlığı HAP Hazırlama Kılavuzu (Sürüm 2) uyarınca hastanemiz {$py} yılı HAP güncelleme ve 15 Ocak İl Sağlık Müdürlüğü teslim süreci yürütülmektedir.",
                '',
                'Plan bütünlüğünün ve mevzuat uyumluluğunun sağlanabilmesi amacıyla biriminiz sorumluluğundaki aşağıda belirtilen bilgi, belge ve teyitlerin en geç 5 (beş) iş günü içinde HAP Ofisine bildirilmesi hususunda gereğini arz/rica ederim.',
                '',
                implode("\n", $maddeMetin),
                '',
                'Gereğini bilgilerinize arz/rica ederim.',
                'HAP Başkanı / Başhekim',
            ]);

            $sonuc[$kod] = $b + ['ebys_metin' => $ebys];
        }

        return $sonuc;
    }

    /** @return array{yol: string, indir_ad: string} */
    public static function birimTalepPdfUret(array $veri, string $birimKodu = 'tumu'): array
    {
        $tum = self::birimTalepListesi($veri);
        $secili = $birimKodu === 'tumu' || ! isset($tum[$birimKodu])
            ? $tum
            : [$birimKodu => $tum[$birimKodu]];

        $py = (string) ($veri['yillik_ayarlar']['plan_yili'] ?? '2027');
        $pdf = Pdf::loadView('pdf.hap-birim-talep', [
            'veri' => $veri,
            'talepler' => $secili,
            'tarih' => now()->timezone('Europe/Istanbul')->format('d.m.Y'),
        ])->setPaper('a4', 'portrait');

        $tmp = sys_get_temp_dir().DIRECTORY_SEPARATOR.'hap_talep_'.uniqid('', true).'.pdf';
        file_put_contents($tmp, $pdf->output());

        $ek = strtoupper($birimKodu);

        return [
            'yol' => $tmp,
            'indir_ad' => "HAP_{$py}_Birim_Veri_Talep_{$ek}.pdf",
        ];
    }

    /**
     * EK 3-B imza listesi: her kişi ayrı satır ("A / B" bölünür), boş unvanlar atlanır.
     * Görev sırası: Word komisyon tablosundaki görev (eşitlemede saklanır) → addaki parantez
     * ("Ad (Destek ve Kalite Hiz. Md.)") → komisyon (Yönetmelik) görevi.
     *
     * @return list<array{ad: string, gorev: string}>
     */
    public static function ek3bSatirlari(array $komisyon): array
    {
        $satirlar = [];
        foreach ($komisyon as $k) {
            $gorev = (string) ($k['zorunlu_gorev'] ?? '');
            $gorev = str_starts_with($gorev, HapWordTabloServisi::DIGER_UYE_ONEKI) ? substr($gorev, strlen(HapWordTabloServisi::DIGER_UYE_ONEKI)) : $gorev;
            $gorev = trim(preg_replace('/\s*\(varsa\)/iu', '', $gorev));
            foreach (array_filter(array_map('trim', explode('/', (string) ($k['ad_soyad'] ?? '')))) as $ad) {
                $kisiGorev = $gorev;
                if (preg_match('/^(.+?)\s*\(([^()]+)\)$/u', $ad, $m)) {
                    [$ad, $kisiGorev] = [trim($m[1]), trim($m[2])];
                }
                $kisiGorev = (string) ($k['word_gorevler'][$ad] ?? $kisiGorev);
                $satirlar[] = ['ad' => $ad, 'gorev' => $kisiGorev];
            }
        }

        return $satirlar;
    }

    /** Kılavuz v2 sayfa 358 (EK 3-A) ve sayfa 360 (EK 3-B) birebir ıslak imzaya hazır PDF. */
    public static function ek3OnayPdfUret(array $veri): array
    {
        $py = (string) ($veri['yillik_ayarlar']['plan_yili'] ?? '2027');
        $pdf = Pdf::loadView('pdf.hap-ek3-onay', [
            'veri' => $veri,
            'tarih' => now()->timezone('Europe/Istanbul')->format('d.m.Y'),
        ])->setPaper('a4', 'portrait');

        $tmp = sys_get_temp_dir().DIRECTORY_SEPARATOR.'hap_ek3_'.uniqid('', true).'.pdf';
        file_put_contents($tmp, $pdf->output());

        return [
            'yol' => $tmp,
            'indir_ad' => "HAP_{$py}_EK3A_Onay_ve_EK3B_Komisyon_Listesi.pdf",
        ];
    }

    /** Yönetmelik Md. 10(5) — İnceleme Makamına gönderilecek HAP Komisyonu Toplantı Tutanağı PDF. */
    public static function komisyonTutanagiPdfUret(array $veri): array
    {
        $py = (string) ($veri['yillik_ayarlar']['plan_yili'] ?? '2027');
        $pdf = Pdf::loadView('pdf.hap-komisyon-tutanagi', [
            'veri' => $veri,
            'tutanak' => (array) ($veri['komisyon_tutanagi'] ?? []),
        ])->setPaper('a4', 'portrait');

        $tmp = sys_get_temp_dir().DIRECTORY_SEPARATOR.'hap_tutanak_'.uniqid('', true).'.pdf';
        file_put_contents($tmp, $pdf->output());

        return [
            'yol' => $tmp,
            'indir_ad' => "HAP_{$py}_Komisyon_Toplanti_Tutanagi.pdf",
        ];
    }

    /** Kılavuz v2 EK 2-C — 2027 KAISER Risk Analizi resmi PDF çıktısı. */
    public static function kaiserPdfUret(array $veri): array
    {
        $py = (string) ($veri['yillik_ayarlar']['plan_yili'] ?? '2027');
        $pdf = Pdf::loadView('pdf.hap-kaiser-raporu', [
            'veri' => $veri,
            'satirlar' => self::kaiserHesapla($veri),
            'tarih' => now()->timezone('Europe/Istanbul')->format('d.m.Y'),
        ])->setPaper('a4', 'landscape');

        $tmp = sys_get_temp_dir().DIRECTORY_SEPARATOR.'hap_kaiser_'.uniqid('', true).'.pdf';
        file_put_contents($tmp, $pdf->output());

        return [
            'yol' => $tmp,
            'indir_ad' => "HAP_{$py}_EK2C_KAISER_Risk_Analizi.pdf",
        ];
    }

    /** Her eksik kodunu (EKS-01..EKS-20) doğrudan çözüleceği MEHSE sekmesine bağlar. */
    public static function eksikHedefSekme(string $kod): string
    {
        return match ($kod) {
            'EKS-01' => 'cikti',
            'EKS-02', 'EKS-11', 'EKS-12', 'EKS-15' => 'mevzuat',
            'EKS-03', 'EKS-09' => 'oye',
            'EKS-04', 'EKS-06', 'EKS-07', 'EKS-13', 'EKS-14' => 'ayarlar',
            'EKS-05' => 'sorumlular',
            'EKS-08' => 'eylem',
            'EKS-10' => 'envanter',
            'EKS-16', 'EKS-17', 'EKS-18', 'EKS-19', 'EKS-20' => 'altyapi',
            default => 'eylem',
        };
    }
}
