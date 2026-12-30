<?php

namespace App\Support;

use App\Models\Firma;
use App\Models\TabelaTasarimi;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

/**
 * Kayıtlı tabela tasarımının PDF şablonu (dompdf) ve SVG indirmesi (30.10.2026). Levha, TabelaSvgUretici'nin
 * gerçek vektör SVG'siyle çizilir; 96 dpi'a göre gerçek ölçüde (mm) A4'e yerleşir, sığmıyorsa orantılı küçülür.
 *
 * 02.11.2026: A3 seçeneği ve "Önerilen Tüm Levhaları Otomatik Paketle (ZIP)" — risk / saha bulgusu önerilerinin
 * her biri için sayfayı dolduran baskı PDF'i + vektör SVG.
 */
class TabelaPdfUretici
{
    private const MM_PX = 25.4 / 96;

    /** Yazdırılabilir alan (12 mm kenar boşluğu, başlık ve alt satır payı düşülmüş), mm. */
    public const SAYFALAR = [
        'a4' => ['dikey' => [186.0, 240.0], 'yatay' => [273.0, 153.0]],
        'a3' => ['dikey' => [273.0, 363.0], 'yatay' => [396.0, 240.0]],
    ];

    public static function svgDosyaAdi(TabelaTasarimi $t): string
    {
        return 'tabela-'.Str::slug($t->baslik ?: 'levha').'.svg';
    }

    public static function svgIndir(TabelaTasarimi $t): StreamedResponse
    {
        $logoUri = TalimatUretici::firmaLogosu($t->firma);
        $svg = TabelaSvgUretici::svg((array) $t->tasarim, false, $logoUri);

        return response()->streamDownload(fn () => print ($svg), self::svgDosyaAdi($t), ['Content-Type' => 'image/svg+xml']);
    }

    public static function pdf(TabelaTasarimi $t, string $ebat = 'a4'): StreamedResponse
    {
        $logoUri = TalimatUretici::firmaLogosu($t->firma);
        $icerik = static::pdfIcerik((array) ($t->tasarim ?? TabelaTasarimi::varsayilanTasarim()), $t->baslik, $t->firma?->unvan, $ebat, false, $logoUri);
        $ek = $ebat !== 'a4' ? '-'.$ebat : '';

        return response()->streamDownload(fn () => print ($icerik), 'tabela-'.Str::slug($t->baslik ?: 'levha').$ek.'.pdf', ['Content-Type' => 'application/pdf']);
    }

    /**
     * Levhanın PDF'i (ikili içerik). $sayfayaYay: levha baskı ölçüsünde sayfayı dolduracak kadar büyütülür
     * (toplu pakette A3 seçildiğinde A3 levha basılsın diye); değilse gerçek ölçü, sığmazsa küçültülür.
     */
    public static function pdfIcerik(array $veri, ?string $baslik, ?string $firma, string $ebat = 'a4', bool $sayfayaYay = false, ?string $logoUri = null): string
    {
        $ebat = isset(self::SAYFALAR[$ebat]) ? $ebat : 'a4';
        $svg = TabelaSvgUretici::svg($veri, pdf: true, logoUri: $logoUri);

        $gPx = (float) ($veri['width'] ?? 480);
        $yPx = (float) ($veri['height'] ?? 680);
        $gMm = $gPx * self::MM_PX;
        $yMm = $yPx * self::MM_PX;

        $yatay = $gMm > $yMm;
        [$enGenislik, $enYukseklik] = self::SAYFALAR[$ebat][$yatay ? 'yatay' : 'dikey'];
        $sigdir = min($enGenislik / $gMm, $enYukseklik / $yMm);
        $olcek = $sayfayaYay ? $sigdir : min(1.0, $sigdir);

        return Pdf::loadView('pdf.tabela', [
            'baslik' => $baslik,
            'firma' => $firma,
            'svgUri' => 'data:image/svg+xml;base64,'.base64_encode($svg),
            'genislikMm' => round($gMm * $olcek, 1),
            'yukseklikMm' => round($yMm * $olcek, 1),
            'pikselGenislik' => (int) $gPx,
            'pikselYukseklik' => (int) $yPx,
            'olcekMetni' => match (true) {
                $sayfayaYay => strtoupper($ebat).' baskı ölçüsü',
                $olcek < 1 => 'sayfaya sığdırmak için %'.round($olcek * 100).' ölçeğinde',
                default => 'gerçek ölçü',
            },
        ])->setPaper($ebat, $yatay ? 'landscape' : 'portrait')->output();
    }

    /** Levhanın baskı ölçüsü metni (mm), WhatsApp mesajı için. */
    public static function olcuMetni(array $veri): string
    {
        return round((float) ($veri['width'] ?? 480) * self::MM_PX).' × '.round((float) ($veri['height'] ?? 680) * self::MM_PX).' mm';
    }

    /**
     * "⚡ Önerilen Tüm Levhaları Otomatik Paketle (ZIP)": firmanın risk değerlendirmesi ve açık saha
     * bulgularından önerilen her levha için A4 / A3 baskı PDF'i + vektör SVG (baskı evi her ölçüde büyütebilir).
     */
    public static function oneriPaketi(Firma $firma, string $ebat = 'a4'): ?StreamedResponse
    {
        $oneriler = TabelaOnerisi::firmaIcin($firma, 50);
        if ($oneriler === []) {
            return null;
        }

        $ebat = isset(self::SAYFALAR[$ebat]) ? $ebat : 'a4';
        $yol = tempnam(sys_get_temp_dir(), 'tabela');
        $zip = new ZipArchive;
        $zip->open($yol, ZipArchive::OVERWRITE);

        foreach (array_values($oneriler) as $i => $o) {
            $ad = sprintf('%02d-%s', $i + 1, Str::slug($o['etiket']));
            $zip->addFromString($ad.'-'.$ebat.'.pdf', static::pdfIcerik($o['tasarim'], $o['etiket'], $firma->unvan, $ebat, sayfayaYay: true));
            $zip->addFromString($ad.'.svg', TabelaSvgUretici::svg($o['tasarim']));
        }
        $zip->addFromString('OKUBENI.txt', implode("\r\n", [
            $firma->unvan.' — önerilen güvenlik levhaları ('.now()->format('d.m.Y').')',
            'Her levha için '.strtoupper($ebat).' baskı PDF\'i ve vektör SVG (baskı evi istenen ölçüde büyütebilir).',
            'Kaynak: risk değerlendirmesindeki açık maddeler ve açık saha bulguları (ANSI Z535 / ISO 7010 / Sağlık ve Güvenlik İşaretleri Yönetmeliği).',
            '',
            ...collect($oneriler)->values()->map(fn ($o, $i) => sprintf('%02d. %s — %s', $i + 1, $o['etiket'], $o['tasarim']['signalTr'] ?? '')),
        ]));
        $zip->close();

        return response()->streamDownload(function () use ($yol) {
            readfile($yol);
            @unlink($yol);
        }, 'tabela-paketi-'.Str::slug($firma->unvan).'-'.$ebat.'.zip', ['Content-Type' => 'application/zip']);
    }

    /**
     * A4 Çoklu Dizim (1 / 2 / 4 / 8 / 16 levha / sayfa) PDF içeriği — kesim çizgili baskı ve etiket üretimi.
     *
     * @param  array<int, array{baslik: string, adet?: int, tasarim: array<string, mixed>}>  $kalemler
     */
    public static function cokluPdfIcerik(
        array $kalemler,
        int $sayfaBasi = 4,
        bool $kesimCizgisi = true,
        int $kenarMm = 5,
        ?string $firma = null,
        ?string $logoUri = null,
    ): string {
        $sayfaBasi = in_array($sayfaBasi, [1, 2, 4, 8, 16], true) ? $sayfaBasi : 4;
        $kenarMm = in_array($kenarMm, [0, 5, 10], true) ? $kenarMm : 5;
        $yatay = in_array($sayfaBasi, [2, 8], true);

        $duz = [];
        foreach ($kalemler as $k) {
            $tasarim = (array) ($k['tasarim'] ?? []);
            if ($tasarim === []) {
                continue;
            }
            $svg = TabelaSvgUretici::svg($tasarim, pdf: true, logoUri: $logoUri);
            $uri = 'data:image/svg+xml;base64,'.base64_encode($svg);
            $adet = max(1, min(32, (int) ($k['adet'] ?? 1)));
            for ($i = 0; $i < $adet; $i++) {
                $duz[] = [
                    'baslik' => (string) ($k['baslik'] ?? 'Levha'),
                    'svgUri' => $uri,
                ];
            }
        }

        $sayfalar = $duz ? array_chunk($duz, $sayfaBasi) : [[]];

        return Pdf::loadView('pdf.tabela-coklu', [
            'sayfalar' => $sayfalar,
            'sayfaBasi' => $sayfaBasi,
            'kesimCizgisi' => $kesimCizgisi,
            'kenarMm' => $kenarMm,
            'firma' => $firma,
        ])->setPaper('a4', $yatay ? 'landscape' : 'portrait')->output();
    }

    /**
     * @param  array<int, array{baslik: string, adet?: int, tasarim: array<string, mixed>}>  $kalemler
     */
    public static function cokluPdf(
        array $kalemler,
        int $sayfaBasi = 4,
        bool $kesimCizgisi = true,
        int $kenarMm = 5,
        ?string $firma = null,
        ?string $logoUri = null,
        string $dosyaAd = 'isg-levhalari',
    ): StreamedResponse {
        $icerik = static::cokluPdfIcerik($kalemler, $sayfaBasi, $kesimCizgisi, $kenarMm, $firma, $logoUri);

        return response()->streamDownload(
            fn () => print ($icerik),
            Str::slug($dosyaAd).'-a4-'.$sayfaBasi.'li.pdf',
            ['Content-Type' => 'application/pdf'],
        );
    }

    /**
     * 6 hazır sektör paketinden birini A4/A3 PDF + vektör SVG ZIP olarak indirir.
     */
    public static function sektorPaketiZip(string $paketKodu, ?Firma $firma = null, string $ebat = 'a4'): ?StreamedResponse
    {
        $paket = TabelaSektorPaketleri::paketler()[$paketKodu] ?? null;
        if (! $paket) {
            return null;
        }

        $ebat = isset(self::SAYFALAR[$ebat]) ? $ebat : 'a4';
        $logoUri = TalimatUretici::firmaLogosu($firma);
        $yol = tempnam(sys_get_temp_dir(), 'tsek');
        $zip = new ZipArchive;
        $zip->open($yol, ZipArchive::OVERWRITE);

        foreach (array_values($paket['levhalar']) as $i => $l) {
            $tasarim = $l['tasarim'];
            if ($firma) {
                $tasarim['companyName'] = $firma->unvan;
                $tasarim['showLogo'] = true;
            }
            $ad = sprintf('%02d-%s', $i + 1, Str::slug($l['baslik']));
            $zip->addFromString($ad.'-'.$ebat.'.pdf', static::pdfIcerik($tasarim, $l['baslik'], $firma?->unvan, $ebat, sayfayaYay: true, logoUri: $logoUri));
            $zip->addFromString($ad.'.svg', TabelaSvgUretici::svg($tasarim, false, $logoUri));
        }

        $zip->addFromString('OKUBENI.txt', implode("\r\n", [
            $paket['ad'].($firma ? ' — '.$firma->unvan : '').' ('.now()->format('d.m.Y').')',
            $paket['aciklama'],
            'Her levha için '.strtoupper($ebat).' baskı PDF\'i ve vektör SVG dahildir.',
        ]));
        $zip->close();

        return response()->streamDownload(function () use ($yol) {
            readfile($yol);
            @unlink($yol);
        }, 'sektor-levha-paketi-'.Str::slug($paketKodu).'-'.$ebat.'.zip', ['Content-Type' => 'application/zip']);
    }

    /**
     * WhatsApp / dijital ekran paylaşımı için levha PNG ikili içeriği.
     * Kaydedilmiş PNG varsa doğrudan döndürür; yoksa PHP GD + DejaVuSans ile üretir.
     */
    public static function pngIcerik(array $veri, ?string $baslik = null, ?string $firma = null, ?string $kayitliYol = null): string
    {
        if ($kayitliYol && Storage::disk('public')->exists($kayitliYol)) {
            $ham = (string) Storage::disk('public')->get($kayitliYol);
            if (str_starts_with($ham, "\x89PNG")) {
                return $ham;
            }
        }

        $t = TabelaTasarimi::temizle($veri + TabelaTasarimi::varsayilanTasarim());
        $w = 960;
        $h = (int) round($w * ((float) $t['height'] / max(200.0, (float) $t['width'])));
        $h = max(680, min(1600, $h));

        $img = imagecreatetruecolor($w, $h);
        imageantialias($img, true);

        $rgb = function (string $hex, array $fallback = [0, 0, 0]) use ($img): int {
            $hex = ltrim($hex, '#');
            if (strlen($hex) !== 6) {
                return imagecolorallocate($img, $fallback[0], $fallback[1], $fallback[2]);
            }

            return imagecolorallocate($img, hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2)));
        };

        $cBodyBg = $rgb($t['bodyBg'], [255, 255, 255]);
        $cBodyTxt = $rgb($t['bodyTextCol'], [17, 17, 17]);
        $cHdrBg = $rgb($t['headerBg'], [208, 44, 47]);
        $cHdrTxt = $rgb($t['headerTextCol'], [255, 255, 255]);
        $cBorder = $rgb($t['borderColor'], [0, 0, 0]);
        $cSlate = imagecolorallocate($img, 100, 116, 139);
        $cYellow = imagecolorallocate($img, 254, 212, 2);
        $cBlue = imagecolorallocate($img, 0, 90, 169);
        $cRed = imagecolorallocate($img, 208, 44, 47);
        $cGreen = imagecolorallocate($img, 0, 136, 81);
        $cWhite = imagecolorallocate($img, 255, 255, 255);
        $cBlack = imagecolorallocate($img, 17, 17, 17);

        imagefilledrectangle($img, 0, 0, $w, $h, $cBodyBg);
        $bw = max(6, (int) $t['borderWidth'] * 2);
        imagesetthickness($img, $bw);
        imagerectangle($img, (int) ($bw / 2), (int) ($bw / 2), $w - (int) ($bw / 2), $h - (int) ($bw / 2), $cBorder);
        imagesetthickness($img, 1);

        $fontReg = base_path('vendor/dompdf/dompdf/lib/fonts/DejaVuSans.ttf');
        $fontBold = base_path('vendor/dompdf/dompdf/lib/fonts/DejaVuSans-Bold.ttf');
        $ttf = function_exists('imagettftext') && is_file($fontReg) && is_file($fontBold);

        $center = function (string $font, int $size, int $cy, int $col, string $txt) use ($img, $w, $ttf): void {
            if ($ttf) {
                $b = imagettfbbox($size, 0, $font, $txt);
                $tw = $b ? abs($b[2] - $b[0]) : 0;
                imagettftext($img, $size, 0, (int) (($w - $tw) / 2), $cy, $col, $font, $txt);
            } else {
                imagestring($img, 5, (int) ($w / 2 - strlen($txt) * 4), $cy - 10, $txt, $col);
            }
        };

        $y = $bw;
        if ($t['standardType'] === 'ansi') {
            $hdrH = 126;
            imagefilledrectangle($img, $bw, $y, $w - $bw, $y + $hdrH, $cHdrBg);
            imagefilledrectangle($img, $bw, $y + $hdrH - 6, $w - $bw, $y + $hdrH, $cBlack);
            $sinyal = mb_strtoupper(str_replace(['i', 'ı'], ['İ', 'I'], $t['signalTr']));
            if ($t['signalEn'] !== '') {
                $sinyal .= ' / '.strtoupper($t['signalEn']);
            }
            $center($fontBold, 34, $y + 78, $cHdrTxt, $sinyal);
            $y += $hdrH;
        }

        // Piktogram rozetleri
        $picCount = max(1, (int) $t['picCount']);
        $picH = (int) round($h * 0.34);
        $slotW = (int) (($w - 2 * $bw) / $picCount);
        $r = min(105, (int) ($slotW * 0.34), (int) ($picH * 0.38));
        $pCy = $y + (int) ($picH / 2);

        for ($i = 0; $i < $picCount; $i++) {
            $key = (string) ($t['slots'][$i] ?? 'warn_general');
            $pInfo = TabelaPiktogramlari::tum()[$key] ?? ['cat' => 'uyari', 'name' => $key];
            $cat = $pInfo['cat'] ?? 'uyari';
            $cx = $bw + $i * $slotW + (int) ($slotW / 2);

            if ($cat === 'uyari') {
                $pts = [$cx, $pCy - $r, $cx + $r, $pCy + (int) ($r * 0.86), $cx - $r, $pCy + (int) ($r * 0.86)];
                imagefilledpolygon($img, $pts, $cYellow);
                imagesetthickness($img, 7);
                imagepolygon($img, $pts, $cBlack);
                imagesetthickness($img, 1);
                $centerTxtCol = $cBlack;
                $simge = '!';
            } elseif ($cat === 'emredici') {
                imagefilledellipse($img, $cx, $pCy, $r * 2, $r * 2, $cBlue);
                $centerTxtCol = $cWhite;
                $simge = 'KKD';
            } elseif ($cat === 'yasak') {
                imagefilledellipse($img, $cx, $pCy, $r * 2, $r * 2, $cRed);
                imagefilledellipse($img, $cx, $pCy, (int) ($r * 1.6), (int) ($r * 1.6), $cWhite);
                imagesetthickness($img, 10);
                imageline($img, $cx - (int) ($r * 0.58), $pCy - (int) ($r * 0.58), $cx + (int) ($r * 0.58), $pCy + (int) ($r * 0.58), $cRed);
                imagesetthickness($img, 1);
                $centerTxtCol = $cBlack;
                $simge = 'YASAK';
            } elseif ($cat === 'ghs' || $cat === 'adr') {
                $pts = [$cx, $pCy - $r, $cx + $r, $pCy, $cx, $pCy + $r, $cx - $r, $pCy];
                imagefilledpolygon($img, $pts, $cWhite);
                imagesetthickness($img, 9);
                imagepolygon($img, $pts, $cat === 'ghs' ? $cRed : $cBlack);
                imagesetthickness($img, 1);
                $centerTxtCol = $cBlack;
                $simge = strtoupper($cat);
            } else {
                $bgCol = $cat === 'acil' ? $cGreen : $cRed;
                imagefilledrectangle($img, $cx - $r, $pCy - $r, $cx + $r, $pCy + $r, $bgCol);
                $centerTxtCol = $cWhite;
                $simge = $cat === 'acil' ? 'ACİL' : 'YANGIN';
            }

            if ($ttf) {
                $b = imagettfbbox(20, 0, $fontBold, $simge);
                $tw = $b ? abs($b[2] - $b[0]) : 0;
                imagettftext($img, 20, 0, (int) ($cx - $tw / 2), $pCy + 8, $centerTxtCol, $fontBold, $simge);
                $etiket = Str::limit((string) ($pInfo['name'] ?? ''), 18);
                $b2 = imagettfbbox(12, 0, $fontReg, $etiket);
                $tw2 = $b2 ? abs($b2[2] - $b2[0]) : 0;
                imagettftext($img, 12, 0, (int) ($cx - $tw2 / 2), $pCy + $r + 24, $cSlate, $fontReg, $etiket);
            }
        }

        $y += $picH;
        imagesetthickness($img, 3);
        imageline($img, $bw, $y, $w - $bw, $y, $cBlack);
        imagesetthickness($img, 1);
        $y += 58;

        // Ana başlık + açıklama + opsiyonel İngilizce
        $anaBaslik = mb_strtoupper(str_replace(['i', 'ı'], ['İ', 'I'], $t['mainTitle'] ?: ($baslik ?? 'GÜVENLİK LEVHASI')));
        foreach (explode("\n", wordwrap($anaBaslik, 26, "\n", true)) as $sat) {
            $center($fontBold, 30, $y, $cBodyTxt, $sat);
            $y += 46;
        }
        $y += 16;
        foreach (explode("\n", wordwrap((string) $t['descText'], 46, "\n", true)) as $sat) {
            if ($y > $h - 140) {
                break;
            }
            $center($fontReg, 20, $y, $cBodyTxt, $sat);
            $y += 32;
        }

        if ($t['showEn'] && ($t['enTitle'] !== '' || $t['enDesc'] !== '')) {
            $y += 14;
            imageline($img, 80, $y, $w - 80, $y, $cSlate);
            $y += 36;
            if ($t['enTitle'] !== '') {
                $center($fontBold, 20, $y, $cSlate, strtoupper($t['enTitle']));
                $y += 30;
            }
            if ($t['enDesc'] !== '' && $y < $h - 70) {
                $center($fontReg, 15, $y, $cSlate, Str::limit($t['enDesc'], 68));
            }
        }

        // Alt şerit (firma + levha kodu)
        $altMetin = collect([$t['companyName'] ?: $firma, $t['signCode'] ?: null, 'MEHSE İSG'])->filter()->implode('  ·  ');
        $center($fontBold, 14, $h - $bw - 18, $cSlate, $altMetin);

        ob_start();
        imagepng($img, null, 6);
        $out = (string) ob_get_clean();
        imagedestroy($img);

        return $out;
    }

    public static function pngIndir(TabelaTasarimi $t): StreamedResponse
    {
        $icerik = static::pngIcerik((array) ($t->tasarim ?? TabelaTasarimi::varsayilanTasarim()), $t->baslik, $t->firma?->unvan, $t->gorsel_yolu);

        return response()->streamDownload(
            fn () => print ($icerik),
            'tabela-'.Str::slug($t->baslik ?: 'levha').'.png',
            ['Content-Type' => 'image/png'],
        );
    }
}
