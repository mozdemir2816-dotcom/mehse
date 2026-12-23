<?php

namespace App\Support;

use App\Models\YillikPlan;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Yıllık Değerlendirme Raporu PDF üretimi (dompdf).
 * 36 çalışma satırı + 6 genel sonuç + firma künyesi + her sayfada imza bloğu
 * A4 yatayda 2 dengeli sayfaya bölünür; metinler sığmayacak kadar uzunsa sayfa eklenir.
 */
class YillikPlanUretici
{
    /** Tablo yazısı bundan küçülmez; sığmıyorsa rapor bir sayfa daha açılır. */
    public const ASGARI_FONT_PX = 6.2;

    /** İçerik ile imza alanı arasında kalması gereken en az boşluk (pt). */
    private const IMZA_PAYI_PT = 5.0;

    private const AZAMI_SAYFA = 8;

    /** @return array<string, mixed> */
    public static function veri(YillikPlan $plan, bool $imzali = true): array
    {
        $plan->loadMissing(['firma.igu', 'firma.isyeriHekimi']);
        $firma = $plan->firma;

        $logoUri = null;
        if ($firma?->logo) {
            $tam = storage_path('app/public/'.$firma->logo);
            if (is_file($tam)) {
                $ext = strtolower(pathinfo($tam, PATHINFO_EXTENSION));
                $mime = in_array($ext, ['jpg', 'jpeg'], true) ? 'image/jpeg' : 'image/png';
                $logoUri = 'data:'.$mime.';base64,'.base64_encode((string) file_get_contents($tam));
            }
        }

        return [
            'plan' => $plan,
            'firma' => $firma,
            'aylar' => ['Oca', 'Şub', 'Mar', 'Nis', 'May', 'Haz', 'Tem', 'Ağu', 'Eyl', 'Eki', 'Kas', 'Ara'],
            'imzali' => $imzali,
            'logoUri' => $logoUri,
            'belgeNo' => $plan->belgeNo('degerlendirme'),
            'belgeHash' => $plan->degerlendirmeBelgeHash(),
            'kurulOnay' => $plan->kurulOnayOzeti(),
            'ycpAnaliz' => $plan->calismaAnalizi(),
            'yepAnaliz' => $plan->egitimAnalizi(),
            'ydrAnaliz' => $plan->degerlendirmeAnalizi(),
        ];
    }

    /**
     * Çalışma satırlarını ve genel sonuç bloğunu 1 veya tam 2 dengeli sayfaya böler.
     *
     * @param  array<int, array<string, mixed>>  $degerlendirmeler
     * @return array<int, array{baslangic: int, calismalar: array<int, array<string, mixed>>, geneller: array<int, array<string, mixed>>}>
     */
    public static function sayfalaraBol(array $degerlendirmeler): array
    {
        $tum = collect($degerlendirmeler);
        $calismalar = $tum->where('tur', '!=', 'genel')->values()->all();
        $geneller = $tum->where('tur', 'genel')->values()->all();
        $toplam = count($calismalar);

        // Kısa raporlar (ör. <= 14 çalışma satırı) tek sayfada kalır.
        if ($toplam <= 14) {
            return [[
                'baslangic' => 0,
                'calismalar' => $calismalar,
                'geneller' => $geneller,
            ]];
        }

        // Her satırın tahmini dikey ağırlığını hesapla (sonuç + çalışma + yöntem + yapan satır sayısı).
        $satirAgirligi = static function (array $d): float {
            $c = max(1, (int) ceil(mb_strlen((string) ($d['calisma'] ?? ''), 'UTF-8') / 34));
            $y = max(1, (int) ceil(mb_strlen((string) ($d['yapan_kisi'] ?? ''), 'UTF-8') / 26));
            $m = max(1, (int) ceil(mb_strlen((string) ($d['yontem'] ?? ''), 'UTF-8') / 30));
            $s = max(1, (int) ceil(mb_strlen((string) ($d['sonuc'] ?? ''), 'UTF-8') / 108));
            $satir = max($c, $y, $m, $s);

            return 1.0 + ($satir - 1) * 0.52;
        };

        $agirliklar = array_map($satirAgirligi, $calismalar);
        $genelAgirlik = $geneller === [] ? 0.0 : (1.6 + array_sum(array_map(
            static fn (array $g): float => 1.0 + max(0, (int) ceil(mb_strlen((string) ($g['sonuc'] ?? ''), 'UTF-8') / 145) - 1) * 0.52,
            $geneller
        )));

        // Sayfa 1'de özet skor şeridi (+2.2 birim), Sayfa 2'de Genel Sonuç bloğu (+$genelAgirlik birim) yer alır.
        $sayfa1Sabit = 2.2;
        $sayfa2Sabit = $genelAgirlik;
        $toplamAgirlik = array_sum($agirliklar);
        $hedefSayfa1 = ($toplamAgirlik + $sayfa2Sabit - $sayfa1Sabit) / 2.0;

        $birikim = 0.0;
        $bolme = (int) ceil($toplam * 0.58);
        $enIyiFark = PHP_FLOAT_MAX;

        for ($i = 1; $i < $toplam; $i++) {
            $birikim += $agirliklar[$i - 1];
            $fark = abs($birikim - $hedefSayfa1);
            if ($fark < $enIyiFark) {
                $enIyiFark = $fark;
                $bolme = $i;
            }
        }

        return [
            [
                'baslangic' => 0,
                'calismalar' => array_slice($calismalar, 0, $bolme),
                'geneller' => [],
            ],
            [
                'baslangic' => $bolme,
                'calismalar' => array_slice($calismalar, $bolme),
                'geneller' => $geneller,
            ],
        ];
    }

    /** Çalışma satırlarını (ağırlıkça dengeli) istenen sayfa adedine böler; genel sonuç bloğu son sayfadadır. */
    private static function sayfaAdedineBol(array $degerlendirmeler, int $adet): array
    {
        $tum = collect($degerlendirmeler);
        $calismalar = $tum->where('tur', '!=', 'genel')->values()->all();
        $geneller = $tum->where('tur', 'genel')->values()->all();
        $uzunluk = static fn (array $d): float => 60.0 + max(
            mb_strlen((string) ($d['sonuc'] ?? '')),
            mb_strlen((string) ($d['calisma'] ?? '')) * 3,
            mb_strlen((string) ($d['yontem'] ?? '')) * 3,
        );
        // Genel sonuç satırı daha geniş sütunda (yaklaşık iki kat) yazılır.
        $genelYuk = array_sum(array_map(static fn (array $g): float => 60.0 + mb_strlen((string) ($g['sonuc'] ?? '')) / 2, $geneller));
        $hedef = (array_sum(array_map($uzunluk, $calismalar)) + $genelYuk) / $adet;

        $gruplar = array_fill(0, $adet, []);
        $birikim = 0.0;
        foreach ($calismalar as $d) {
            $yuk = $uzunluk($d);
            $gruplar[min($adet - 1, (int) floor(($birikim + $yuk / 2) / max(1.0, $hedef)))][] = $d;
            $birikim += $yuk;
        }

        $sayfalar = [];
        $baslangic = 0;
        foreach ($gruplar as $i => $grup) {
            $son = $i === $adet - 1;
            if ($grup === [] && ! ($son && $geneller !== [])) {
                continue;
            }
            $sayfalar[] = ['baslangic' => $baslangic, 'calismalar' => $grup, 'geneller' => $son ? $geneller : []];
            $baslangic += count($grup);
        }

        return $sayfalar;
    }

    /**
     * İmza bloğu sayfanın altına sabittir; metin uzunluğundan yapılan tahmin şaşarsa tablo imzanın altına girer. Bu yüzden
     * her sayfanın GERÇEK yerleşimi ölçülür: çakışan sayfada önce satır boşluğu, sonra yazı küçültülür; asgari yazıda da
     * sığmıyorsa rapor bir sayfa daha açılarak bölünür.
     */
    public static function pdfIcerik(YillikPlan $plan, bool $imzali = true): string
    {
        $veri = self::veri($plan, $imzali);
        $degerlendirmeler = $plan->degerlendirmeler ?? [];
        $sayfalar = self::sayfalaraBol($degerlendirmeler);

        for ($adet = count($sayfalar); ; $adet++) {
            $daraltma = [];

            for ($deneme = 0; $deneme < 8; $deneme++) {
                [$icerik, $tasan] = self::olcerekBas([...$veri, 'sayfalar' => $sayfalar, 'daraltma' => $daraltma]);
                if ($tasan === []) {
                    return $icerik;
                }

                $asgaride = false;
                foreach ($tasan as $sayfa => $pt) {
                    $satir = max(1, count($sayfalar[$sayfa]['calismalar']) + count($sayfalar[$sayfa]['geneller']));
                    $onceki = $daraltma[$sayfa] ?? ['bosluk' => 0.0, 'font' => 0.0];
                    $asgaride = $asgaride || $onceki['font'] >= 2.4;
                    // İlk adım yalnız boşluk (pt → px, satırın üst + alt dolgusu); yetmezse yazı da küçülür.
                    $daraltma[$sayfa] = [
                        'bosluk' => $onceki['bosluk'] + ($pt / 0.75) / ($satir * 2) + 0.05,
                        'font' => $onceki['font'] + ($deneme === 0 && $pt < 90 ? 0.0 : 0.4),
                    ];
                }
                if ($asgaride) {
                    break;
                }
            }

            if ($adet >= self::AZAMI_SAYFA) {
                return $icerik;
            }
            $sayfalar = self::sayfaAdedineBol($degerlendirmeler, $adet + 1);
        }
    }

    /**
     * PDF'i basar ve imza alanına giren sayfaları döner.
     *
     * @param  array<string, mixed>  $veri
     * @return array{0: string, 1: array<int, float>} [PDF, sayfa sırası => taşma (pt)]
     */
    private static function olcerekBas(array $veri): array
    {
        $alt = $ust = $kagitlar = [];
        $pdf = Pdf::loadView('pdf.yillik-plan', $veri)->setPaper('a4', 'landscape');
        $pdf->getDomPDF()->setCallbacks([['event' => 'end_frame', 'f' => function ($frame, $canvas) use (&$alt, &$ust, &$kagitlar): void {
            $dugum = $frame->get_node();
            if (! $dugum instanceof \DOMElement || ! $dugum->hasAttribute('data-sayfa')) {
                return;
            }
            $sayfa = (int) $dugum->getAttribute('data-sayfa');
            $kutu = $frame->get_border_box();
            if ($dugum->getAttribute('class') === 'sayfa-icerik') {
                $alt[$sayfa] = $kutu['y'] + $kutu['h'];
                $kagitlar[$sayfa][$canvas->get_page_number()] = true;
            } else {
                $ust[$sayfa] = $kutu['y'];
            }
        }]]);
        $icerik = $pdf->output();

        $tasan = [];
        foreach ($alt as $sayfa => $y) {
            if (count($kagitlar[$sayfa]) > 1) {
                $tasan[$sayfa] = 100.0 + $y; // içerik sonraki kâğıda bölündü
            } elseif (isset($ust[$sayfa]) && $y + self::IMZA_PAYI_PT > $ust[$sayfa]) {
                $tasan[$sayfa] = $y + self::IMZA_PAYI_PT - $ust[$sayfa];
            }
        }

        return [$icerik, $tasan];
    }

    public static function pdf(YillikPlan $plan, bool $imzali = true): StreamedResponse
    {
        $icerik = self::pdfIcerik($plan, $imzali);
        $ad = 'yillik-plan-'.Str::slug($plan->firma?->unvan ?? 'firma').'-'.$plan->yil.'.pdf';

        return response()->streamDownload(fn () => print ($icerik), $ad, ['Content-Type' => 'application/pdf']);
    }
}
