<?php

namespace App\Support;

use App\Models\Firma;
use App\Models\SoruBankasiSorusu;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Çalışanların İş Sağlığı ve Güvenliği Eğitimlerinin Usul ve Esasları Hakkında Yönetmelik (m.15)
 * kapsamında Eğitim Sonu Değerlendirme Sınav Kâğıdı (Ön Test / Son Test) ve Cevap Anahtarı PDF üretici.
 */
class EgitimSinavKagidiUretici
{
    /**
     * @return array<int, array{soru: string, siklar: array{A: string, B: string, C: string, D: string}, dogru: string}>
     */
    public static function sorular(): array
    {
        return [
            [
                'soru' => '6331 sayılı İş Sağlığı ve Güvenliği Kanunu\'na göre ciddi ve yakın bir tehlike ile karşı karşıya kalan çalışan ne yapmalıdır?',
                'siklar' => [
                    'A' => 'Tehlikeyi önemsemeden çalışmaya devam etmelidir',
                    'B' => 'Kurula veya işverene başvurarak durumun tespit edilmesini ve tedbir alınmasını talep etmeli, tedbir alınıncaya kadar çalışmaktan kaçınma hakkını kullanmalıdır',
                    'C' => 'Kimseye haber vermeden işyerini terk etmelidir',
                    'D' => 'Tehlikeli durumu kendi imkânlarıyla tamir etmeye çalışmalıdır',
                ],
                'dogru' => 'B',
            ],
            [
                'soru' => 'İşyerinde çalışana zarar verme potansiyeli olup ancak zarara veya yaralanmaya yol açmayan olaya ne ad verilir?',
                'siklar' => [
                    'A' => 'Meslek hastalığı',
                    'B' => 'İş kazası',
                    'C' => 'Ramak kala olay',
                    'D' => 'Periyodik kontrol',
                ],
                'dogru' => 'C',
            ],
            [
                'soru' => 'Kişisel Koruyucu Donanım (KKD) kullanımı ile ilgili aşağıdakilerden hangisi doğrudur?',
                'siklar' => [
                    'A' => 'Sadece denetim olduğu günlerde kullanılmalıdır',
                    'B' => 'Toplu korunma önlemlerinin riski tam önleyemediği durumlarda, işe uygun ve CE işaretli KKD talimatlara uygun olarak sürekli kullanılmalıdır',
                    'C' => 'Çalışan isterse KKD üzerinde delik açıp değişiklik yapabilir',
                    'D' => 'Yıpranan veya kırılan KKD yenisiyle değiştirilmeden kullanılmaya devam edilmelidir',
                ],
                'dogru' => 'B',
            ],
            [
                'soru' => 'Yangın anında yangın söndürme tüpü kullanılırken (P.A.S.S. kuralı) hortum nereye tutulmalıdır?',
                'siklar' => [
                    'A' => 'Alevlerin en üst noktasına',
                    'B' => 'Dumanın yoğun olduğu tavana',
                    'C' => 'Rüzgârı arkaya alarak alevin dibine (yanmakta olan maddenin tabanına)',
                    'D' => 'Rüzgâra karşı durarak alevin ortasına',
                ],
                'dogru' => 'C',
            ],
            [
                'soru' => 'Elle yük kaldırma ve taşıma işlerinde bel sağlığını korumak için aşağıdakilerden hangisi yapılmalıdır?',
                'siklar' => [
                    'A' => 'Dizler bükülmeden belden eğilerek yük kaldırılmalıdır',
                    'B' => 'Yük vücuttan mümkün olduğunca uzakta tutulmalıdır',
                    'C' => 'Dizler bükülerek çömelinmeli, sırt dik tutulmalı ve yük vücuda yakın tutularak bacak kuvvetiyle kaldırılmalıdır',
                    'D' => 'Yük kaldırılırken bel ani hareketle sağa-sola döndürülmelidir',
                ],
                'dogru' => 'C',
            ],
            [
                'soru' => 'İş ekipmanları ve makinelerle çalışırken aşağıdaki davranışlardan hangisi kesinlikle yasaktır?',
                'siklar' => [
                    'A' => 'Çalışmaya başlamadan önce acil durdurma butonunu kontrol etmek',
                    'B' => 'Makine koruyucu kapaklarını ve emniyet sensörlerini devre dışı bırakmak veya makine çalışırken bakım/temizlik yapmak',
                    'C' => 'Arızalı ekipmanı amire bildirmek',
                    'D' => 'Makine kullanım talimatına uymak',
                ],
                'dogru' => 'B',
            ],
            [
                'soru' => 'Elektrik kaynaklı iş kazalarını önlemek için aşağıdaki tedbirlerden hangisi doğrudur?',
                'siklar' => [
                    'A' => 'Islak zeminde ve ıslak elle elektrikli el aleti kullanmak',
                    'B' => 'Fişi prizden kablosundan çekerek çıkarmak',
                    'C' => 'Panoların önünde yalıtkan paspas bulundurmak, kaçak akım rölesi kullanmak ve hasarlı kabloları derhal kullanım dışı bırakmak',
                    'D' => 'Yetkisiz kişilerce elektrik panosuna müdahale etmek',
                ],
                'dogru' => 'C',
            ],
            [
                'soru' => 'İşyerinde acil durum (yangın, deprem, gaz kaçağı vb.) alarmı çaldığında çalışanların ilk yapması gereken nedir?',
                'siklar' => [
                    'A' => 'Asansörü kullanarak binadan inmeye çalışmak',
                    'B' => 'Panik yapmadan çalıştığı ekipmanı güvenli duruma getirip acil çıkış yönlendirmelerini takip ederek Acil Durum Toplanma Alanına gitmek',
                    'C' => 'Şahsi eşyalarını toplamak için soyunma odasına dönmek',
                    'D' => 'Olay yerine gidip kalabalık oluşturmak',
                ],
                'dogru' => 'B',
            ],
            [
                'soru' => 'Kimyasal maddelerle çalışılan alanlarda kimyasalın tehlikelerini, ilk yardım ve depolama kurallarını gösteren belgenin adı nedir?',
                'siklar' => [
                    'A' => 'Güvenlik Bilgi Formu (GBF / MSDS)',
                    'B' => 'Personel İzin Formu',
                    'C' => 'Vardiya Çizelgesi',
                    'D' => 'Yıllık Üretim Planı',
                ],
                'dogru' => 'A',
            ],
            [
                'soru' => 'İşyerinde bir iş kazası veya yaralanma meydana geldiğinde ne yapılmalıdır?',
                'siklar' => [
                    'A' => 'Küçük yaralanmalar gizlenmeli ve kimseye söylenmemelidir',
                    'B' => 'Olay yeri güvenliği sağlanmalı, yetkili ilkyardımcıya/112\'ye ve işveren/İSG birimine derhal bilgi verilmelidir',
                    'C' => 'Eğitimsiz kişilerce yaralıya rastgele müdahale edilmelidir',
                    'D' => 'Kaza ertesi hafta bildirilmelidir',
                ],
                'dogru' => 'B',
            ],
            [
                'soru' => 'Yüksekte çalışma sırasında düşmeyi durdurma sistemleri (paraşüt tipi emniyet kemeri) nereye bağlanmalıdır?',
                'siklar' => [
                    'A' => 'Sertifikalı ve dayanımı doğrulanmış yaşam hattı veya ankraj noktasına',
                    'B' => 'Elektrik kablo tavasına veya plastik su borusuna',
                    'C' => 'Taşınabilir seyyar merdivenin en üst basamağına',
                    'D' => 'Bağlantı yapılmadan sadece bele takılması yeterlidir',
                ],
                'dogru' => 'A',
            ],
            [
                'soru' => 'Kapalı ve dar alanlara (tank, silo, menhol vb.) girmeden önce yapılması gereken en kritik kontrol hangisidir?',
                'siklar' => [
                    'A' => 'İçerideki gaz/oksijen ölçümünün kalibreli cihazla yapılması, iş izni alınması ve dış gözcü görevlendirilmesi',
                    'B' => 'Hızlıca içeri girip nefes tutarak işi bitirmek',
                    'C' => 'Sadece el feneri ile içeri bakıp girmek',
                    'D' => 'Dışarıda kimseye haber vermeden tek başına çalışmak',
                ],
                'dogru' => 'A',
            ],
            [
                'soru' => 'EKED / LOTO (Kilitleme-Etiketleme) uygulamasının temel amacı nedir?',
                'siklar' => [
                    'A' => 'Bakım ve onarım sırasında makine/ekipmanın kazara enerjilenmesini veya çalışmasını tamamen engellemek',
                    'B' => 'Üretim hızını artırmak',
                    'C' => 'Makineyi sadece vardiya sonunda kapatmak',
                    'D' => 'Elektrik tüketimini ölçmek',
                ],
                'dogru' => 'A',
            ],
            [
                'soru' => 'Gürültülü ortamlarda kulak koruyucu donanım (kulak tıkacı/manşon) ne zaman takılmalıdır?',
                'siklar' => [
                    'A' => 'Gürültü rahatsız ederse birkaç dakika takılıp çıkarılmalıdır',
                    'B' => 'Yalnızca denetim sırasında takılmalıdır',
                    'C' => 'Gürültülü alana girmeden önce takılmalı ve maruziyet boyunca kesintisiz kullanılmalıdır',
                    'D' => 'Sadece mesai bitiminde takılmalıdır',
                ],
                'dogru' => 'C',
            ],
            [
                'soru' => 'İşyerinde güvenlik ve sağlık işaretlerinde KIRMIZI renk ve daire içinde çapraz çizgi ne anlama gelir?',
                'siklar' => [
                    'A' => 'Zorunlu hareket (emredici)',
                    'B' => 'Yasaklayıcı işaret (tehlikeli davranış/giriş yasak)',
                    'C' => 'Acil çıkış ve ilk yardım',
                    'D' => 'Genel bilgilendirme',
                ],
                'dogru' => 'B',
            ],
            [
                'soru' => 'Forklift ve iş makinelerinin çalıştığı alanlarda yayaların uyması gereken temel kural nedir?',
                'siklar' => [
                    'A' => 'Yaya yürüyüş yollarını kullanmak, operatörle göz teması kurmadan araç yoluna çıkmamak ve yük altında durmamak',
                    'B' => 'Forkliftin arkasından koşarak geçmek',
                    'C' => 'Forklift çatallarının üzerinde yolculuk etmek',
                    'D' => 'Kulaklıkla müzik dinleyerek araç yolundan yürümek',
                ],
                'dogru' => 'A',
            ],
            [
                'soru' => '6331 sayılı Kanun kapsamında iş kazası SGK\'ya en geç kaç iş günü içinde bildirilmelidir?',
                'siklar' => [
                    'A' => '30 gün içinde',
                    'B' => 'Kazadan sonraki 3 iş günü içinde',
                    'C' => 'Ay sonunda toplu olarak',
                    'D' => 'Yalnızca çalışan talep ederse',
                ],
                'dogru' => 'B',
            ],
            [
                'soru' => 'Sıcak çalışma (kaynak, kesme, taşlama) öncesinde aşağıdakilerden hangisi zorunludur?',
                'siklar' => [
                    'A' => 'Çalışma alanındaki yanıcı maddelerin uzaklaştırılması, yangın söndürücünün hazır bulundurulması ve sıcak iş izni alınması',
                    'B' => 'Yanıcı solvent bidonlarının hemen yanında kaynak yapılması',
                    'C' => 'Kaynak gözlüğü takmadan hızlıca işlem yapılması',
                    'D' => 'Havalandırmanın tamamen kapatılması',
                ],
                'dogru' => 'A',
            ],
            [
                'soru' => 'Çalışanların periyodik sağlık muayeneleri (EK-2) hangi amaçla yapılır?',
                'siklar' => [
                    'A' => 'Çalışanın yaptığı işe sağlık yönünden uygunluğunu izlemek ve meslek hastalıklarını erken tespit etmek',
                    'B' => 'Sadece işe girişte bir kez yapılıp bırakılmak için',
                    'C' => 'Yalnızca idari dosya doldurmak için',
                    'D' => 'İsteğe bağlı olarak çalışan isterse yapılır',
                ],
                'dogru' => 'A',
            ],
            [
                'soru' => 'İşyerinde tertip, düzen ve temizlik (5S) neden iş güvenliği açısından kritik öneme sahiptir?',
                'siklar' => [
                    'A' => 'Takılma, düşme, yangın yükü birikimi ve acil çıkışların kapanması gibi kazaları doğrudan önlediği için',
                    'B' => 'Yalnızca ziyaretçiler geldiğinde güzel görünmesi için',
                    'C' => 'İş güvenliğiyle ilgisi yoktur',
                    'D' => 'Sadece temizlik personelinin görevidir',
                ],
                'dogru' => 'A',
            ],
        ];
    }

    /**
     * Firmanın Soru Bankası'ndaki onaylı, firmaya özel sorularını sınav kâğıdı biçiminde döndürür.
     *
     * @return array<int, array{soru: string, siklar: array{A: string, B: string, C: string, D: string}, dogru: ?string}>
     */
    public static function firmaOzelSorulari(?Firma $firma): array
    {
        if (! $firma || ! $firma->exists) {
            return [];
        }

        $harfler = ['A', 'B', 'C', 'D'];

        return SoruBankasiSorusu::query()
            ->firmayaOzel($firma->id)
            ->onayli()
            ->orderBy('id')
            ->get()
            ->map(function (SoruBankasiSorusu $s) use ($harfler): ?array {
                $sec = array_values(array_map(fn ($v) => trim((string) $v), (array) ($s->secenekler ?? [])));
                if (blank($s->soru) || count($sec) < 4 || count(array_filter(array_slice($sec, 0, 4))) < 4) {
                    return null;
                }
                $dogru = ($s->dogru_index !== null && isset($harfler[(int) $s->dogru_index]))
                    ? $harfler[(int) $s->dogru_index]
                    : null;

                return [
                    'soru' => trim($s->soru),
                    'siklar' => [
                        'A' => $sec[0],
                        'B' => $sec[1],
                        'C' => $sec[2],
                        'D' => $sec[3],
                    ],
                    'dogru' => $dogru,
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    /** Firmanın sınav kâğıdında kullanılabilecek onaylı, firmaya özel soru sayısı. */
    public static function firmaOzelSoruSayisi(?Firma $firma): int
    {
        if (! $firma || ! $firma->exists) {
            return 0;
        }

        return SoruBankasiSorusu::query()
            ->firmayaOzel($firma->id)
            ->onayli()
            ->count();
    }

    /**
     * Önce firmanın onaylı özel sorularını kullanır (20+ özel soruda Ön Test = ilk 10,
     * Son Test = sonraki 10; 1–9 özel soruda tamamını alıp kalanını genel havuzdan tamamlar).
     * Firmaya özel soru yoksa 20 soruluk genel havuzdan çeşitlendirilmiş N soru seçer.
     *
     * @return array<int, array{soru: string, siklar: array{A: string, B: string, C: string, D: string}, dogru: string}>
     */
    public static function soruSec(?Firma $firma = null, ?string $tarih = null, string $sinavTuru = '', int $adet = 10, bool $firmaOzelKullan = true): array
    {
        $ozel = $firmaOzelKullan ? static::firmaOzelSorulari($firma) : [];

        if ($ozel !== []) {
            $norm = mb_strtolower($sinavTuru, 'UTF-8');
            $onTestMi = (bool) preg_match('/(?<!s)(?:ön|on)\s*test/u', $norm);
            $sonTestMi = (bool) preg_match('/son\s*test/u', $norm) && ! $onTestMi;

            if (count($ozel) >= $adet * 2 && $sonTestMi) {
                return array_slice($ozel, $adet, $adet);
            }

            if (count($ozel) >= $adet) {
                return array_slice($ozel, 0, $adet);
            }

            // 1..(adet-1) arası firmaya özel soru varsa tamamını başa al, kalanını genel havuzdan tamamla.
            $eksik = $adet - count($ozel);
            $tamamlayici = static::genelHavuzdanSec($firma, $tarih, $sinavTuru, $eksik);

            return array_values([...$ozel, ...$tamamlayici]);
        }

        return static::genelHavuzdanSec($firma, $tarih, $sinavTuru, $adet);
    }

    /**
     * @return array<int, array{soru: string, siklar: array{A: string, B: string, C: string, D: string}, dogru: string}>
     */
    private static function genelHavuzdanSec(?Firma $firma, ?string $tarih, string $sinavTuru, int $adet): array
    {
        $havuz = static::sorular();
        if (count($havuz) <= $adet) {
            return $havuz;
        }

        $tohum = crc32(($firma?->id ?? 0).'|'.($tarih ?: now()->toDateString()).'|'.$sinavTuru);
        $indeksler = array_keys($havuz);
        usort($indeksler, fn (int $a, int $b) => (crc32($tohum.'-'.$a) <=> crc32($tohum.'-'.$b)));
        $secilen = array_slice($indeksler, 0, $adet);

        return array_values(array_map(fn (int $i) => $havuz[$i], $secilen));
    }

    /**
     * @param  array<int, array{ad_soyad?: ?string, tc?: ?string, gorev?: ?string}>  $katilimcilar
     */
    public static function pdf(
        ?Firma $firma,
        string $egitimBasligi,
        ?string $tarih,
        array $katilimcilar = [],
        string $sinavTuru = 'Son Test (Değerlendirme Sınavı)',
        bool $firmaOzelKullan = true,
    ): StreamedResponse {
        $liste = count($katilimcilar) > 0
            ? $katilimcilar
            : [['ad_soyad' => '', 'tc' => '', 'gorev' => '']];

        $pdf = Pdf::loadView('pdf.egitim-sinav-kagidi', [
            'firma' => $firma,
            'egitimBasligi' => $egitimBasligi,
            'tarih' => $tarih ?: now()->format('d.m.Y'),
            'sinavTuru' => $sinavTuru,
            'katilimcilar' => $liste,
            'sorular' => static::soruSec($firma, $tarih, $sinavTuru, 10, $firmaOzelKullan),
        ])->setPaper('a4');

        $ad = 'isg-egitim-sinav-kagidi-'.Str::slug($firma ? ($firma->kisa_ad ?: $firma->unvan) : 'bos').'.pdf';

        return response()->streamDownload(fn () => print ($pdf->output()), $ad);
    }
}
