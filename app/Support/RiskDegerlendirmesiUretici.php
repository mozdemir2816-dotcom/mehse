<?php

namespace App\Support;

use App\Models\RiskDegerlendirmesi;
use App\Models\RiskProsedur;
use Barryvdh\DomPDF\Facade\Pdf;
use Dompdf\Dompdf;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfParser\StreamReader;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Risk Değerlendirmesi PDF üretimi (dompdf) — sırasıyla: Kapak → seçilen Risk
 * Analizi Prosedürü (RiskProsedur, yönteme göre) → Form (künye + metodoloji
 * 5x5/Fine-Kinney ölçekleri + risk tablosu + ekip listesi + onay). Her sayfada
 * tekrarlanan başlık satırı (tablonun kendi <thead>'ı) + alt bilgi imza şeridi
 * (İşveren/İGU/Hekim/Temsilci/Destek) + sayfa numarası (kapak hariç); kapağın
 * altına page_script ile toplam sayfa sayısı damgalanır (rapor tek render'da
 * üretilir — büyük raporlarda çift render süre sınırını aşıyordu).
 */
class RiskDegerlendirmesiUretici
{
    /**
     * Bu sayıdan çok maddeli raporlarda dosya adı sabit tutulur ve PDF diskten
     * (önbellekten) sunulur — bkz. RiskDegerlendirmesi::PDF_ARKA_PLAN_ESIGI.
     */
    /**
     * PDF'te "Hazırlayan" olarak gösterilecek kişi. Bu değerlendirmeye özel
     * seçilmiş bir İGU varsa (kaşe/imza dahil) o kullanılır; yoksa geriye
     * dönük uyumluluk için hesap sahibinin kendi adı/unvanı/kaşesi/imzası
     * gösterilir (RiskDegerlendirmesi::booted() zaten firmanın atanmış
     * İGU'sunu otomatik dolduruyor — bu yalnız hiç İGU kaydı olmayan
     * eski/manuel senaryolar için devrededir).
     */
    public static function hazirlayan(RiskDegerlendirmesi $rd): object
    {
        $igu = $rd->igu;
        $hesapSahibi = $rd->firma?->user;

        return (object) [
            'name' => $igu?->ad_soyad ?: $hesapSahibi?->name,
            'unvan' => $igu ? $igu->unvan : ($hesapSahibi?->unvan ? $hesapSahibi->unvanEtiketi() : null),
            'sertifika_no' => $igu?->sertifika_no,
            'kase_gorseli' => $igu?->kase_gorseli ?: $hesapSahibi?->kase_gorseli,
            'imza_gorseli' => $igu?->imza_gorseli ?: $hesapSahibi?->imza_gorseli,
        ];
    }

    /** İmzasız (matbu) nüsha ayrı dosyada — bkz. uretVeKaydet(). */
    public static function onbellekYolu(RiskDegerlendirmesi $rd, bool $imzali = true): string
    {
        return 'risk-pdf/'.$rd->id.($imzali ? '' : '-imzasiz').'.pdf';
    }

    /**
     * Arka planda (cron/RiskPdfUret) çağrılır: PDF'i render edip diske yazar,
     * göreli storage yolunu (imzalı nüsha) döndürür. Kullanıcıya hiçbir HTTP yanıtı
     * üretmez. İmzalı ve imzasız iki nüsha birden üretilir — indirirken "İmzasız"
     * seçilse de önceden imzalı hazırlanan dosya veriliyordu (kullanıcı 15.10.2026).
     */
    public static function uretVeKaydet(RiskDegerlendirmesi $rd): string
    {
        foreach ([true, false] as $imzali) {
            Storage::disk('local')->put(self::onbellekYolu($rd, $imzali), self::olustur($rd, $imzali));
        }

        return self::onbellekYolu($rd);
    }

    public static function pdf(RiskDegerlendirmesi $rd, bool $imzali = true): StreamedResponse
    {
        if ($rd->hastaneMi()) {
            return HastaneRiskPdfUretici::pdf($rd);
        }

        if ($rd->pdfHazirMi($imzali)) {
            $ad = 'risk-degerlendirmesi-'.Str::slug($rd->firma_unvan ?: 'firma').($imzali ? '' : '-imzasiz').'.pdf';
            $yol = Storage::disk('local')->path($rd->pdfDosyasi($imzali));

            return response()->streamDownload(fn () => readfile($yol), $ad, ['Content-Type' => 'application/pdf']);
        }

        $pdf = self::olustur($rd, $imzali);
        $ad = 'risk-degerlendirmesi-'.Str::slug($rd->firma_unvan ?: 'firma').'.pdf';

        return response()->streamDownload(fn () => print ($pdf), $ad);
    }

    /**
     * Rapor verisi (PDF görünümü + Excel / Word çıktısı ortak): firma, hazırlayan,
     * hekim, imza sahipleri (ekip + Atama Yazıları), ekip tablosu, metodoloji, prosedür.
     *
     * @return array<string, mixed>
     */
    /**
     * Kapak "İşyeri bilgileri" metinleri — PDF ve Excel aynı kaynaktan (08.11.2026).
     *
     * @return array{kapsam: string, faaliyet: string, tehlike: string}
     */
    public static function kapakBilgileri(RiskDegerlendirmesi $rd): array
    {
        $firma = $rd->firma;
        // Kapsam notu boşsa inşaat firmalarında şantiye faaliyetleri yazılır (kullanıcı 19.10.2026).
        $kapsam = filled($rd->kapsam_notu) ? (string) $rd->kapsam_notu
            : (NaceGrubu::bul($firma?->nace_kodu ?: $rd->firma_nace) === 'insaat' ? 'Kazı çalışmaları, kalıp, demir, beton ve kamp alanı' : '');
        // firma_nace bazen açıklamayı da içerir ("22.12.01 Plastik ...") → kodu firmadan al.
        $naceKod = $firma?->nace_kodu ?: $rd->firma_nace;

        return [
            'kapsam' => $kapsam,
            'faaliyet' => collect([$firma?->nace_aciklama, $naceKod])->filter()->unique()->implode(' / '),
            'tehlike' => collect([$firma?->tehlikeSinifiEtiketi(), $firma?->calisan_sayisi ? $firma->calisan_sayisi.' çalışan' : null])->filter()->implode(' / '),
        ];
    }

    public static function veri(RiskDegerlendirmesi $rd, bool $imzali = true): array
    {
        $rd->loadMissing('maddeler', 'firma.user', 'firma.isyeriHekimi', 'igu');
        // Çıktıda maddeler puana göre yüksekten düşüğe (eşitte kayıt sırası) — kullanıcı 14.10.2026.
        $rd->setRelation('maddeler', $rd->maddeler->sort(fn ($a, $b) => ((float) $b->puan <=> (float) $a->puan) ?: ($a->sira <=> $b->sira) ?: ($a->id <=> $b->id))->values());

        $yontemAnahtari = 'risk_'.$rd->yontem;
        $userId = $rd->firma?->user_id;
        // Kapaktaki ve "Risk Değerlendirme Ekibi" tablosundaki adlar önce bu değerlendirmenin
        // kendi ekip listesinden, o rol boşsa firmanın atama yazılarından (RiskEkibiOtomatik) gelir.
        $elleEkip = collect($rd->ekip ?? [])->filter(fn (array $u) => filled($u['ad'] ?? null));
        $otoEkip = collect($rd->firma ? RiskEkibiOtomatik::imzaSahipleri($rd->firma) : []);
        $kucuk = fn (?string $s) => TurkceMetin::kucuk((string) $s);
        $rolVarMi = fn (string $anahtar) => $elleEkip->contains(fn (array $u) => str_contains($kucuk($u['unvan'] ?? ''), $anahtar));
        $ekip = $elleEkip->concat($otoEkip->filter(function (array $u) use ($rolVarMi, $kucuk) {
            $unvan = $kucuk($u['unvan'] ?? '');

            foreach (['temsilci', 'destek', 'bilgi sahibi'] as $anahtar) {
                if (str_contains($unvan, $anahtar)) {
                    return ! $rolVarMi($anahtar);
                }
            }

            return false;
        }))->values();

        $uzman = self::hazirlayan($rd);
        $hekim = $rd->firma?->isyeriHekimi;
        // Kapak ve imza şeridinde kaşeli görevlilerin adı da yazılır (kullanıcı 19.10.2026, yalnız risk raporu).
        $isverenAdi = $rd->firma?->isveren_vekili ?: $rd->firma?->isveren_ad;
        $iguAdi = $uzman->name ? trim($uzman->name.($uzman->sertifika_no ? ' (Belge No: '.$uzman->sertifika_no.')' : '')) : null;
        $hekimAdi = $hekim?->ad_soyad ? trim($hekim->ad_soyad.($hekim->sertifika_no ? ' (Belge No: '.$hekim->sertifika_no.')' : '')) : null;
        $temsilciler = $ekip->filter(fn (array $u) => str_contains($kucuk($u['unvan'] ?? ''), 'temsilci'))->values();
        $destekElemanlari = $ekip->filter(fn (array $u) => str_contains($kucuk($u['unvan'] ?? ''), 'destek'))->values();
        $temsilci = $temsilciler->first();
        $destekElemani = $destekElemanlari->first();
        $bilgiSahibiCalisanlar = $ekip->filter(fn (array $u) => str_contains($kucuk($u['unvan'] ?? ''), 'bilgi sahibi'))->values();
        $bilgiSahibiCalisan = $bilgiSahibiCalisanlar->first();

        $ekipGosterim = [
            ['unvan' => 'İşveren', 'ad' => $isverenAdi ?? ''],
            ['unvan' => 'İş Güvenliği Uzmanı', 'ad' => $iguAdi ?? ''],
            ['unvan' => 'İşyeri Hekimi', 'ad' => $hekimAdi ?? ''],
            ...($temsilciler->isNotEmpty()
                ? $temsilciler->map(fn (array $u) => ['unvan' => 'Çalışan Temsilcisi', 'ad' => $u['ad'] ?? ''])->all()
                : [['unvan' => 'Çalışan Temsilcisi', 'ad' => '']]),
            ...($destekElemanlari->isNotEmpty()
                ? $destekElemanlari->map(fn (array $u) => ['unvan' => 'Destek Elemanı', 'ad' => $u['ad'] ?? ''])->all()
                : [['unvan' => 'Destek Elemanı', 'ad' => '']]),
            ...($bilgiSahibiCalisanlar->isNotEmpty()
                ? $bilgiSahibiCalisanlar->map(fn (array $u) => ['unvan' => 'Bilgi Sahibi Çalışan', 'ad' => $u['ad'] ?? ''])->all()
                : [['unvan' => 'Bilgi Sahibi Çalışan', 'ad' => '']]),
            ['unvan' => '', 'ad' => ''],
        ];

        $gorselUri = static function (?string $yol): ?string {
            if (! $yol) {
                return null;
            }
            $tam = storage_path('app/public/'.$yol);
            if (! is_file($tam)) {
                return null;
            }
            $ext = strtolower(pathinfo($tam, PATHINFO_EXTENSION));
            $mime = $ext === 'jpg' || $ext === 'jpeg' ? 'image/jpeg' : 'image/png';

            return 'data:'.$mime.';base64,'.base64_encode((string) file_get_contents($tam));
        };

        $kaseUri = $imzali ? [
            'isveren' => $gorselUri($rd->firma?->isveren_kase_gorseli ?: $rd->firma?->isveren_imza_gorseli),
            'igu' => $gorselUri($uzman->kase_gorseli ?? ($uzman->imza_gorseli ?? null)),
            'hekim' => $gorselUri($hekim?->kase_gorseli ?: $hekim?->imza_gorseli),
        ] : ['isveren' => null, 'igu' => null, 'hekim' => null];

        // Özel politika gerektiren gruplar özeti (6331 m.10 & RD Yön. m.8)
        $ozelPolitika = [
            'genc' => 0,
            'gebe_emziren' => 0,
            'engelli' => 0,
            'yasli' => 0,
        ];
        if ($rd->firma) {
            foreach ($rd->firma->calisanlar()->where('aktif', true)->get(['dogum_tarihi', 'ozel_durum']) as $c) {
                $yas = $c->dogum_tarihi ? $c->dogum_tarihi->age : null;
                $oz = mb_strtolower((string) $c->ozel_durum, 'UTF-8');
                if (($yas !== null && $yas < 18) || str_contains($oz, 'genç') || str_contains($oz, 'genc') || str_contains($oz, 'çocuk') || str_contains($oz, 'stajyer')) {
                    $ozelPolitika['genc']++;
                }
                if (str_contains($oz, 'gebe') || str_contains($oz, 'hamile') || str_contains($oz, 'emzir')) {
                    $ozelPolitika['gebe_emziren']++;
                }
                if (str_contains($oz, 'engelli')) {
                    $ozelPolitika['engelli']++;
                }
                if (($yas !== null && $yas >= 60) || str_contains($oz, 'yaşlı') || str_contains($oz, 'yasli') || str_contains($oz, 'kronik')) {
                    $ozelPolitika['yasli']++;
                }
            }
        }

        return [
            'rd' => $rd,
            'firma' => $rd->firma,
            'uzman' => $uzman,
            'hekim' => $hekim,
            'isverenAdi' => $isverenAdi,
            'iguAdi' => $iguAdi,
            'hekimAdi' => $hekimAdi,
            'temsilci' => $temsilci,
            'temsilciler' => $temsilciler,
            'destekElemani' => $destekElemani,
            'destekElemanlari' => $destekElemanlari,
            'bilgiSahibiCalisan' => $bilgiSahibiCalisan,
            'bilgiSahibiCalisanlar' => $bilgiSahibiCalisanlar,
            'ekipGosterim' => $ekipGosterim,
            'kaseUri' => $kaseUri,
            'ozelPolitika' => $ozelPolitika,
            'belgeHash' => $rd->belgeHash(),
            'riskOzeti' => $rd->riskOzeti(),
            'metodoloji' => config('isg.'.$yontemAnahtari),
            'eksenEtiketleri' => RiskSkorlama::eksenEtiketleri($rd->yontem),
            'prosedur' => $userId ? RiskProsedur::aktifIcin($userId, $rd->yontem) : null,
            'imzali' => $imzali,
        ];
    }

    private static function olustur(RiskDegerlendirmesi $rd, bool $imzali = true): string
    {
        // Büyük raporlar (300+ risk maddesi) dompdf'te hem belleği hem süreyi zorlar:
        //  - 2026-09-04: iki kez render (önizleme + gerçek) 512M memory_limit'i
        //    aşıp "Allowed memory size exhausted" ile indirmeyi düşürüyordu.
        //  - Sonra da tek render ~113 sn sürüp web'in 120 sn max_execution_time
        //    sınırına takılıyordu (352 maddelik gerçek rapor, XAMPP) — paylaşımlı
        //    hosting'te bu süre sınırı PHP'nin kendi ayarından bağımsız, web
        //    sunucusu (LiteSpeed) seviyesinde daha da sıkı olabiliyor; bu yüzden
        //    RiskDegerlendirmesi::PDF_ARKA_PLAN_ESIGI üstü raporlar artık HTTP
        //    isteği içinde değil, cron ile arka planda (RiskPdfUret) üretiliyor.
        // Çözüm: (a) belleği yükselt, (b) süre sınırını kaldır, (c) raporu TEK
        // KEZ render et — kapaktaki "Toplam Sayfa" bilgisi artık ön render yerine
        // page_script ile damgalanıyor (aşağıya bakınız).
        $mevcutLimit = ini_get('memory_limit');
        if ($mevcutLimit !== '-1' && (int) $mevcutLimit < 1536) {
            ini_set('memory_limit', '1536M');
        }

        if (function_exists('set_time_limit')) {
            // Arka plan komutunda (cron) sınır yok — 800+ maddelik rapor 600 sn'yi aşabiliyor.
            @set_time_limit(app()->runningInConsole() ? 0 : 600);
        }

        $veri = self::veri($rd, $imzali);

        // İki parça (kullanıcı 14.10.2026): kapak + prosedür + künye/yöntem DİKEY A4,
        // risk tablosu (yeni sayfadan) + ekip/onay YATAY A4. dompdf tek belgede
        // sayfa yönünü değiştiremediği için ayrı render edilip FPDI ile birleştirilir.
        $dikey = Pdf::loadView('pdf.risk-degerlendirmesi', $veri + ['bolum' => 'dikey'])->setPaper('a4');
        $yatay = Pdf::loadView('pdf.risk-degerlendirmesi', $veri + ['bolum' => 'yatay'])->setPaper('a4', 'landscape');

        // Kapaktaki "Toplam sayfa sayısı" hücresinin konumu çizim sırasında yakalanır
        // (dompdf render bitince kutu ağacını boşaltır); sayı aşağıda page_script ile
        // o hücreye yazılır — çift render yok (300+ maddede süreyi ikiye katlıyordu).
        $toplamHucre = null;
        self::konumYakala($dikey->getDomPDF(), 'kapak-toplam-sayfa', $toplamHucre);
        self::araBasliklariGizle($yatay->getDomPDF());
        $dikey->render();
        $yatay->render();

        $dikeySayfa = $dikey->getDomPDF()->getCanvas()->get_page_count();
        $toplam = $dikeySayfa + $yatay->getDomPDF()->getCanvas()->get_page_count();

        self::sayfaNumaralari($dikey->getDomPDF(), 0, $toplam, $toplamHucre);
        self::sayfaNumaralari($yatay->getDomPDF(), $dikeySayfa, $toplam, null);

        return self::birlestir([$dikey->output(), $yatay->output()]);
    }

    /**
     * Sayfa numarası kapakta (1. sayfa) gösterilmez, diğer sayfalarda devam eder.
     * Alt imza şeridinin sağındaki boş hücrenin ortasında (kullanıcı 01.11.2026; önceden şeridin üstündeydi)
     * — sayfanın üstünde tabloya çok yakın olduğu için üstüne biniyordu.
     *
     * @page alt marjı 95px, imza şeridi (.sayfa-alt) tam o marjın altına
     * yaslanmış durumda (bottom:-95px). $oncekiSayfa: birleştirilen belgede bu
     * parçadan önceki sayfa sayısı; $toplam: tüm belgenin sayfa sayısı.
     *
     * @param  array{0: float, 1: float, 2: float, 3: float}|null  $toplamHucre
     */
    private static function sayfaNumaralari(Dompdf $dompdf, int $oncekiSayfa, int $toplam, ?array $toplamHucre): void
    {
        $canvas = $dompdf->getCanvas();
        $fontMetrics = $dompdf->getFontMetrics();
        $font = $fontMetrics->getFont('DejaVu Sans', 'normal');

        $canvas->page_script(function (int $pageNumber) use ($canvas, $font, $fontMetrics, $toplamHucre, $oncekiSayfa, $toplam): void {
            $no = $oncekiSayfa + $pageNumber;

            if ($no === 1) {
                if ($toplamHucre) {
                    [$x, $y, , $h] = $toplamHucre;
                    $canvas->text($x + 6, $y + ($h - 7.5) / 2 - 1.5, "{$toplam} sayfa", $font, 7.5, [0, 0, 0]);
                }

                // Şablondaki kapak alt bilgisi (sağ alt).
                $metin = 'Risk Değerlendirmesi  |  Kapak';
                $genislik = $fontMetrics->getTextWidth($metin, $font, 7);
                $canvas->text($canvas->get_width() - 45 - $genislik, $canvas->get_height() - 40, $metin, $font, 7, [0, 0, 0]);

                return;
            }

            // Son sayfada (Ekip + ONAY) imzalar ONAY tablosunda: alt imza şeridi beyazla örtülür,
            // aynı kişiler iki kez imza atmasın (kullanıcı 14.10.2026). Şerit = alt 95px ≈ 72pt.
            if ($no === $toplam) {
                $canvas->filled_rectangle(0, $canvas->get_height() - 72, $canvas->get_width(), 72, [1, 1, 1]);
            }

            // İmza şeridinin sağındaki boş hücrenin (td.sayfa-no, içerik genişliğinin %9'u) ortasına iki satır
            // (kullanıcı 01.11.2026). Yatay kenar boşluğu 25px = 18.75pt; şerit ≈ alttan 64pt, ortası alttan ~32pt.
            $w = $canvas->get_width();
            $ortaX = $w - 18.75 - 0.045 * ($w - 37.5);
            $ortaY = $canvas->get_height() - 32;
            foreach (['Sayfa' => -9.5, "{$no} / {$toplam}" => 0.5] as $metin => $dy) {
                $x = $ortaX - $fontMetrics->getTextWidth($metin, $font, 8) / 2;
                $canvas->text($x, $ortaY + $dy, $metin, $font, 8, [0.4, 0.4, 0.4]);
            }
        });
    }

    /**
     * PDF parçalarını sırayla tek belgede birleştirir; her sayfa kendi boyut/yönüyle.
     *
     * @param  array<int, string>  $parcalar  PDF içerikleri
     */
    private static function birlestir(array $parcalar): string
    {
        $fpdi = new Fpdi;
        $fpdi->SetAutoPageBreak(false);

        foreach ($parcalar as $icerik) {
            $sayfaSayisi = $fpdi->setSourceFile(StreamReader::createByString($icerik));
            for ($i = 1; $i <= $sayfaSayisi; $i++) {
                $sablon = $fpdi->importPage($i);
                $boyut = $fpdi->getTemplateSize($sablon);
                $fpdi->AddPage($boyut['orientation'], [$boyut['width'], $boyut['height']]);
                $fpdi->useTemplate($sablon);
            }
        }

        return $fpdi->Output('S');
    }

    /**
     * Render sırasında id'si verilen öğenin kutusunu [x, y, genişlik, yükseklik] (pt, sayfa
     * koordinatı) $konum'a yazar. Render'dan ÖNCE çağrılmalı: dompdf iş bitince kutu ağacını
     * boşalttığı için konum sonradan okunamaz.
     *
     * @param  array{0: float, 1: float, 2: float, 3: float}|null  $konum
     */
    /**
     * Risk tablosu 100'er maddelik parçalara bölünür (dompdf hızı / belleği — tek tablo 1300 maddede 2 GB'ı aşıyor).
     * 2. parçadan itibaren her parçanın başlık satırı sayfanın ortasına düşüyor ve tablo içinde başlık tekrarlanıyordu
     * (kullanıcı 08.11.2026). Bu satır sayfa başında değilse çizilmez; sayfa başına taşan kopyası çizilir.
     */
    public static function araBasliklariGizle(Dompdf $dompdf): void
    {
        $dompdf->setCallbacks([[
            'event' => 'begin_frame',
            'f' => function ($kutu): void {
                $dugum = $kutu->get_node();
                if (! $dugum instanceof \DOMElement || $dugum->nodeName !== 'tr' || $dugum->getAttribute('class') !== 'devam-baslik') {
                    return;
                }
                // Sayfa başı: @page üst marjı (46px = 34,5pt). Ortadaki başlık bunun epey altındadır.
                if ((float) $kutu->get_position('y') > 45) {
                    // Stil nesnesi sayfa başlarındaki kopyalarla ortak — yalnız bu satıra ait kopya gizlenir.
                    $stil = clone $kutu->get_style();
                    $stil->set_prop('visibility', 'hidden');
                    $kutu->set_style($stil);
                }
            },
        ]]);
    }

    public static function konumYakala(Dompdf $dompdf, string $id, ?array &$konum): void
    {
        $dompdf->setCallbacks([[
            'event' => 'end_frame',
            'f' => function ($kutu) use ($id, &$konum): void {
                if ($konum !== null) {
                    return;
                }

                $dugum = $kutu->get_node();

                if ($dugum instanceof \DOMElement && $dugum->getAttribute('id') === $id) {
                    $b = $kutu->get_padding_box();
                    $konum = [(float) $b['x'], (float) $b['y'], (float) $b['w'], (float) $b['h']];
                }
            },
        ]]);
    }
}
