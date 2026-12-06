<?php

namespace App\Support;

use App\Models\YillikPlan;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Yıllık Değerlendirme Raporu PDF üretimi (dompdf).
 * 36 çalışma satırı + 6 genel sonuç + firma künyesi + her sayfada imza bloğu
 * A4 yatayda tam 2 dengeli sayfaya sığacak biçimde bölünür.
 */
class YillikPlanUretici
{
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

    public static function pdfIcerik(YillikPlan $plan, bool $imzali = true): string
    {
        return Pdf::loadView('pdf.yillik-plan', self::veri($plan, $imzali))
            ->setPaper('a4', 'landscape')
            ->output();
    }

    public static function pdf(YillikPlan $plan, bool $imzali = true): StreamedResponse
    {
        $icerik = self::pdfIcerik($plan, $imzali);
        $ad = 'yillik-plan-'.Str::slug($plan->firma?->unvan ?? 'firma').'-'.$plan->yil.'.pdf';

        return response()->streamDownload(fn () => print ($icerik), $ad, ['Content-Type' => 'application/pdf']);
    }
}
