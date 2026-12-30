<?php

namespace App\Support;

use App\Models\AcilDurumKrokisi;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AcilDurumKrokisiUretici
{
    public const SVG_BOYUTLAR = [
        'A4' => ['etiket' => 'A4 Yatay (297 × 210 mm)', 'w' => '297mm', 'h' => '210mm'],
        'A3' => ['etiket' => 'A3 Yatay (420 × 297 mm)', 'w' => '420mm', 'h' => '297mm'],
        'A0' => ['etiket' => 'A0 Yatay — Büyük Pano (1189 × 841 mm)', 'w' => '1189mm', 'h' => '841mm'],
    ];

    public const PDF_BOYUTLAR = [
        'a3' => 'A3 Yatay (420 × 297 mm — TS ISO 23601 Önerilen)',
        'a4' => 'A4 Yatay (297 × 210 mm)',
        'a2' => 'A2 Yatay (594 × 420 mm — Büyük Pano)',
    ];

    public const PLAN_YONLERI = [
        0 => '0° (Standart)',
        90 => '90° (Saat yönünde çeyrek tur)',
        180 => '180° (Karşı duvar / baş aşağı)',
        270 => '270° (Saat tersine çeyrek tur)',
    ];

    /**
     * Tahliye Krokisi PDF çıktısı — A4/A3/A2, bakan kişiye göre döndürme (0/90/180/270°),
     * isteğe bağlı çift dilli (TR/EN) başlık/lejant ve canlı mobil QR kod destekli.
     *
     * @param  array{boyut?: string, aci?: int, cift_dilli?: bool, qr_goster?: bool}  $secenek
     */
    public static function pdf(AcilDurumKrokisi $kroki, array $secenek = []): StreamedResponse
    {
        $kroki->loadMissing('firma.igu', 'firma.acilDurumPlani');

        $boyut = in_array(strtolower((string) ($secenek['boyut'] ?? 'a4')), ['a4', 'a3', 'a2'], true)
            ? strtolower((string) ($secenek['boyut'] ?? 'a4'))
            : 'a4';
        $aci = in_array((int) ($secenek['aci'] ?? 0), [0, 90, 180, 270], true) ? (int) ($secenek['aci'] ?? 0) : 0;
        $ciftDilli = (bool) ($secenek['cift_dilli'] ?? false);
        $qrGoster = (bool) ($secenek['qr_goster'] ?? true);

        $dondurulmus = null;
        $gorsel = $kroki->gorsel_yolu ? storage_path('app/public/'.$kroki->gorsel_yolu) : null;
        $gorsel = $gorsel && is_file($gorsel) ? $gorsel : null;

        if ($gorsel && $aci !== 0) {
            $dondurulmus = static::dondurulmusPng($gorsel, $aci);
        }

        try {
            $pdf = Pdf::loadView('pdf.acil-durum-krokisi', [
                'kroki' => $kroki,
                'firma' => $kroki->firma,
                'boyut' => $boyut,
                'aci' => $aci,
                'ciftDilli' => $ciftDilli,
                'qrGoster' => $qrGoster,
                'gorselYolu' => $dondurulmus ?: $gorsel,
            ])->setPaper($boyut, 'landscape');

            $icerik = $pdf->output();
        } finally {
            if ($dondurulmus && is_file($dondurulmus)) {
                @unlink($dondurulmus);
            }
        }

        $ek = ($boyut !== 'a4' ? '-'.$boyut : '').($aci !== 0 ? '-'.$aci.'d' : '').($ciftDilli ? '-tr-en' : '');
        $ad = 'acil-durum-krokisi-'.str($kroki->firma?->unvan ?: 'firma')->slug().$ek.'.pdf';

        return response()->streamDownload(fn () => print ($icerik), $ad);
    }

    /** Bakan kişiye göre (TS ISO 23601) PNG kroki görselini GD ile saat yönünde 90/180/270° döndürür. */
    private static function dondurulmusPng(string $yol, int $aci): ?string
    {
        if (! function_exists('imagecreatefrompng') || ! function_exists('imagerotate')) {
            return null;
        }
        $kaynak = @imagecreatefrompng($yol);
        if (! $kaynak) {
            return null;
        }
        // PHP imagerotate saat yönünün tersine döner → saat yönü için (360 - aci)
        $beyaz = imagecolorallocate($kaynak, 255, 255, 255);
        $donuk = @imagerotate($kaynak, (360 - $aci) % 360, $beyaz);
        imagedestroy($kaynak);
        if (! $donuk) {
            return null;
        }
        $klasor = storage_path('app/gecici-pdf');
        is_dir($klasor) || @mkdir($klasor, 0775, true);
        $hedef = $klasor.'/krk-rot-'.Str::random(16).'.png';
        imagepng($donuk, $hedef, 6);
        imagedestroy($donuk);

        return is_file($hedef) ? $hedef : null;
    }

    /**
     * A4 / A3 / A0 ölçeklenebilir vektör SVG çıktısı — duvarlar, ISO 7010 sembolleri,
     * otomatik adet sayan Lejant tablosu, 112 uyarısı ve onay anteti dahil.
     */
    public static function svg(AcilDurumKrokisi $kroki, string $boyut = 'A3'): StreamedResponse
    {
        $kroki->loadMissing('firma.igu');
        $b = self::SVG_BOYUTLAR[$boyut] ?? self::SVG_BOYUTLAR['A3'];
        $svg = self::svgIcerigi($kroki, $boyut);

        $ad = 'acil-durum-krokisi-'.Str::slug($kroki->firma?->unvan ?: 'firma').'-'.strtolower(array_key_exists($boyut, self::SVG_BOYUTLAR) ? $boyut : 'a3').'.svg';

        return response()->streamDownload(
            fn () => print ($svg),
            $ad,
            ['Content-Type' => 'image/svg+xml; charset=UTF-8']
        );
    }

    public static function svgIcerigi(AcilDurumKrokisi $kroki, string $boyut = 'A3'): string
    {
        $b = self::SVG_BOYUTLAR[$boyut] ?? self::SVG_BOYUTLAR['A3'];
        $surum2 = ($kroki->antet['surum'] ?? 1) >= 2;
        $cw = $surum2 ? (int) IsgVerisi::al('kroki.genislik', 1400) : 1000;
        $ch = $surum2 ? (int) IsgVerisi::al('kroki.yukseklik', 990) : 700;
        $lejant = $kroki->lejant();
        $ustYukseklik = 72;
        $altYukseklik = max(90, 48 + (int) ceil(max(1, count($lejant)) / 4) * 24);
        $toplamH = $ustYukseklik + $ch + $altYukseklik;

        $esc = fn (?string $s): string => htmlspecialchars((string) $s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $firma = $kroki->firma;
        $tarih = $kroki->hazirlanma_tarihi?->format('d.m.Y') ?? now()->format('d.m.Y');

        $out = [];
        $out[] = '<?xml version="1.0" encoding="UTF-8"?>';
        $out[] = sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="%s" height="%s" viewBox="0 0 %d %d">',
            $b['w'], $b['h'], $cw, $toplamH
        );
        $out[] = '<rect x="0" y="0" width="'.$cw.'" height="'.$toplamH.'" fill="#ffffff" />';

        // Antet üst bant
        $out[] = '<rect x="0" y="0" width="'.$cw.'" height="'.$ustYukseklik.'" fill="#0f294a" />';
        $baslikX = 20;
        if ($logoUri = MarkaLogosu::logoDataUri()) {
            $out[] = '<rect x="14" y="10" width="176" height="52" rx="6" fill="#ffffff" />';
            $out[] = '<image x="20" y="15" width="164" height="42" preserveAspectRatio="xMidYMid meet" href="'.$logoUri.'" xlink:href="'.$logoUri.'" />';
            $baslikX = 206;
        }
        $out[] = '<text x="'.$baslikX.'" y="30" fill="#ffffff" font-family="DejaVu Sans, Arial, sans-serif" font-size="21" font-weight="bold">ACİL DURUM VE TAHLİYE KROKİSİ</text>';
        $out[] = '<text x="'.$baslikX.'" y="54" fill="#cbd5e1" font-family="DejaVu Sans, Arial, sans-serif" font-size="12.5">'
            .$esc(($firma?->unvan ?: 'FİRMA').' · '.($firma?->adres ?: '').' · Belge No: '.$kroki->belgeNo().' · Tarih: '.$tarih)
            .'</text>';
        $out[] = '<rect x="'.($cw - 240).'" y="14" width="220" height="44" rx="6" fill="#dc2626" />';
        $out[] = '<text x="'.($cw - 130).'" y="42" text-anchor="middle" fill="#ffffff" font-family="DejaVu Sans, Arial, sans-serif" font-size="16" font-weight="bold">ACİL ÇAĞRI: 112</text>';

        // Ok ucu tanımı (kaçış yolları için)
        $out[] = '<defs><marker id="kacis-ok" viewBox="0 0 10 10" refX="8" refY="5" markerWidth="7" markerHeight="7" orient="auto-start-reverse"><path d="M 0 1 L 10 5 L 0 9 z" fill="#15803d" /></marker></defs>';

        // Kroki çizim alanı
        $out[] = '<g transform="translate(0, '.$ustYukseklik.')">';
        $out[] = '<rect x="0" y="0" width="'.$cw.'" height="'.$ch.'" fill="#f8fafc" stroke="#94a3b8" stroke-width="2" />';

        // 2B odalar (ogeler.odalar)
        foreach (($kroki->ogeler['odalar'] ?? []) as $oda) {
            $ox = (float) ($oda['x'] ?? 0);
            $oy = (float) ($oda['y'] ?? 0);
            $ow = max(10, (float) ($oda['w'] ?? 80));
            $oh = max(10, (float) ($oda['h'] ?? 60));
            $dolgu = $esc($oda['dolgu'] ?? $oda['renk'] ?? '#e2e8f0');
            $out[] = sprintf(
                '<rect x="%s" y="%s" width="%s" height="%s" fill="%s" fill-opacity="0.45" stroke="#475569" stroke-width="2" />',
                $ox, $oy, $ow, $oh, $dolgu
            );
            if (filled($oda['ad'] ?? ($oda['etiket'] ?? null))) {
                $out[] = sprintf(
                    '<text x="%s" y="%s" text-anchor="middle" font-family="DejaVu Sans, Arial, sans-serif" font-size="13" font-weight="bold" fill="#1e293b">%s</text>',
                    $ox + ($ow / 2), $oy + ($oh / 2) + 4, $esc((string) ($oda['ad'] ?? $oda['etiket']))
                );
            }
        }

        // Duvarlar
        foreach (($kroki->duvarlar ?? []) as $d) {
            $out[] = sprintf(
                '<line x1="%s" y1="%s" x2="%s" y2="%s" stroke="#1e293b" stroke-width="5" stroke-linecap="round" />',
                (float) ($d['x1'] ?? 0), (float) ($d['y1'] ?? 0), (float) ($d['x2'] ?? 0), (float) ($d['y2'] ?? 0)
            );
        }

        // Kaçış yolları (ogeler.yollar — yeşil kesikli rota + yön oku)
        foreach (($kroki->ogeler['yollar'] ?? []) as $yol) {
            $noktalar = $yol['noktalar'] ?? $yol['p'] ?? [];
            if (is_array($noktalar) && count($noktalar) >= 2) {
                $pts = collect($noktalar)->map(fn ($n) => ((float) ($n['x'] ?? ($n[0] ?? 0))).','.((float) ($n['y'] ?? ($n[1] ?? 0))))->implode(' ');
                $out[] = '<polyline points="'.$pts.'" fill="none" stroke="#15803d" stroke-width="4" stroke-dasharray="10,6" stroke-linecap="round" stroke-linejoin="round" marker-end="url(#kacis-ok)" />';
            } elseif (isset($yol['x1'], $yol['y1'], $yol['x2'], $yol['y2'])) {
                $out[] = sprintf(
                    '<line x1="%s" y1="%s" x2="%s" y2="%s" stroke="#15803d" stroke-width="4" stroke-dasharray="10,6" marker-end="url(#kacis-ok)" />',
                    (float) $yol['x1'], (float) $yol['y1'], (float) $yol['x2'], (float) $yol['y2']
                );
            }
        }

        // Serbest metin etiketleri (ogeler.metinler)
        foreach (($kroki->ogeler['metinler'] ?? []) as $m) {
            if (blank($m['metin'] ?? ($m['text'] ?? null))) {
                continue;
            }
            $out[] = sprintf(
                '<text x="%s" y="%s" font-family="DejaVu Sans, Arial, sans-serif" font-size="%s" font-weight="bold" fill="%s">%s</text>',
                (float) ($m['x'] ?? 0),
                (float) ($m['y'] ?? 0),
                max(10, (int) ($m['boyut'] ?? 13)),
                $esc((string) ($m['renk'] ?? '#0f172a')),
                $esc((string) ($m['metin'] ?? $m['text']))
            );
        }

        // ISO 7010 semboller
        foreach (($kroki->semboller ?? []) as $s) {
            $out[] = trim(view('filament.pages.partials.kroki-sembol', [
                'tip' => $s['tip'] ?? '',
                'x' => $s['x'] ?? 0,
                'y' => $s['y'] ?? 0,
                'r' => $s['r'] ?? 0,
                's' => $s['s'] ?? 1,
                'etiket' => $s['etiket'] ?? null,
            ])->render());
        }
        $out[] = '</g>';

        // Alt otomatik sembol sayacı lejant + onay bandı
        $ly = $ustYukseklik + $ch;
        $out[] = '<rect x="0" y="'.$ly.'" width="'.$cw.'" height="'.$altYukseklik.'" fill="#f1f5f9" stroke="#cbd5e1" stroke-width="1" />';
        $out[] = '<text x="20" y="'.($ly + 22).'" fill="#0f172a" font-family="DejaVu Sans, Arial, sans-serif" font-size="13" font-weight="bold">OTOMATİK ISO 7010 SEMBOL LEJANTI &amp; SAYACI</text>';

        $sutunGen = (int) floor(($cw - 40) / 4);
        foreach ($lejant as $idx => $l) {
            $col = $idx % 4;
            $row = intdiv($idx, 4);
            $lx = 20 + ($col * $sutunGen);
            $ry = $ly + 44 + ($row * 24);
            $icSvg = ! empty($l['svg_kod']) ? KrokiSembolKutuphanesi::icSvg((string) $l['svg_kod'], 18.0) : null;
            if ($icSvg) {
                $out[] = '<g transform="translate('.($lx + 9).','.($ry - 4).')">'.$icSvg.'</g>';
            } else {
                $out[] = '<rect x="'.$lx.'" y="'.($ry - 12).'" width="16" height="16" rx="2" fill="'.$esc($l['renk'] ?? '#334155').'" />';
            }
            $kodOnEk = ! empty($l['kod']) && ! str_starts_with((string) $l['kod'], 'TS ') ? $l['kod'].' · ' : '';
            $out[] = '<text x="'.($lx + 24).'" y="'.$ry.'" fill="#1e293b" font-family="DejaVu Sans, Arial, sans-serif" font-size="11.5">'
                .$esc($kodOnEk.($l['ad'] ?? '').' — '.((int) ($l['adet'] ?? 0)).' adet')
                .'</text>';
        }

        $onayY = $toplamH - 12;
        $out[] = '<text x="20" y="'.$onayY.'" fill="#475569" font-family="DejaVu Sans, Arial, sans-serif" font-size="11">'
            .$esc('Hazırlayan (İGU): '.($firma?->igu?->ad_soyad ?: '........................').'   |   Onaylayan (İşveren/Vekili): '.($firma?->isveren_vekili ?: ($firma?->isveren_ad ?: '........................')).'   |   Format: '.$boyut.' Vektör SVG')
            .'</text>';

        $out[] = '</svg>';

        return implode("\n", $out);
    }
}
