<?php

namespace App\Support;

use App\Models\KaldirmaPlani;

/**
 * Kaldırma Grafiği / Yük Diyagramı (Load Chart) parametrik SVG üreticisi.
 *
 * - X ekseni: Çalışma Yarıçapı R (m) — Makaslı Platform için Çalışma Yüksekliği H (m).
 * - Y ekseni: Makine Kapasitesi / Brüt Yük (kg).
 * - Lacivert eğri: %100 Makine Maksimum Yük Diyagramı.
 * - Yeşil taralı bölge: Güvenli çalışma zarfı (≤ %75 veya asılı personel sepetinde ≤ %50).
 * - Kesikli eğri: Kritik eşik (%85 turuncu veya asılı personel sepetinde %50 kırmızı tavan).
 * - Nokta işaretleyici: Anlık operasyon noktası (Etkin R / H, Toplam Brüt Yük).
 */
class KaldirmaPlaniGrafikUretici
{
    /**
     * @param  array<string, mixed>  $veri
     * @param  bool  $pdfUyumlu  DomPDF php-svg-lib WinAnsi AFM uyumluluk modu.
     */
    public static function svg(array $veri, bool $pdfUyumlu = false): string
    {
        $hesap = KaldirmaPlaniHesaplayici::hesapla($veri);
        $vincTipi = KaldirmaPlaniHesaplayici::vincTipiNormalize((string) ($veri['vinc_tipi'] ?? 'mobil'));
        $ek = is_array($veri['ek_veriler'] ?? null) ? $veri['ek_veriler'] : [];
        $hamNoktalar = is_array($ek['yuk_diyagrami'] ?? null) && count($ek['yuk_diyagrami']) >= 2
            ? $ek['yuk_diyagrami']
            : (KaldirmaPlani::VARSAYILAN_YUK_DIYAGRAMLARI[$vincTipi] ?? KaldirmaPlani::VARSAYILAN_YUK_DIYAGRAMLARI['mobil']);

        $noktalar = [];
        foreach ($hamNoktalar as $n) {
            if (! is_array($n)) {
                continue;
            }
            $r = (float) ($n['yaricap_m'] ?? 0);
            $k = (float) ($n['kapasite_kg'] ?? 0);
            if ($r > 0 && $k > 0) {
                $noktalar[] = ['r' => $r, 'k' => $k];
            }
        }
        if (count($noktalar) < 2) {
            $noktalar = [
                ['r' => 4.0, 'k' => max(1000.0, (float) ($hesap['vinc_kapasitesi_kg'] ?: 5000))],
                ['r' => 16.0, 'k' => max(500.0, (float) ($hesap['vinc_kapasitesi_kg'] ?: 5000) * 0.5)],
            ];
        }
        usort($noktalar, fn (array $a, array $b): int => $a['r'] <=> $b['r']);

        $opXVal = $vincTipi === 'makasli_platform'
            ? max(0.5, (float) ($veri['kaldirma_yuksekligi_m'] ?? 6))
            : max(0.5, (float) ($hesap['etkin_yaricap_m'] ?: ($veri['calisma_yaricapi_m'] ?? 10)));
        $opYVal = max(0.0, (float) $hesap['toplam_yuk_kg']);

        $minR = 0.0;
        $maxR = max(max(array_column($noktalar, 'r')), $opXVal) * 1.08;
        $maxK = max(max(array_column($noktalar, 'k')), $opYVal, (float) $hesap['vinc_kapasitesi_kg'], 500.0) * 1.15;

        $w = 720;
        $h = 245;
        $padL = 68;
        $padR = 24;
        $padT = 36;
        $padB = 42;
        $plotW = $w - $padL - $padR;
        $plotH = $h - $padT - $padB;

        $xPx = fn (float $r): float => $padL + (($r - $minR) / max(0.1, $maxR - $minR)) * $plotW;
        $yPx = fn (float $k): float => $padT + $plotH - (min($maxK, max(0.0, $k)) / max(1.0, $maxK)) * $plotH;

        $asiliSepet = ! empty($hesap['asili_sepet_modu']);
        $guvenliOran = $asiliSepet ? 0.50 : 0.75;
        $esikOran = $asiliSepet ? 0.50 : 0.85;
        $esikRenk = $asiliSepet ? '#b91c1c' : '#d97706';

        $opRenk = match ($hesap['risk_seviyesi']) {
            'kirmizi' => '#b91c1c',
            'sari' => '#b45309',
            default => '#15803d',
        };

        $esc = fn (string $s): string => htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $eksenBaslik = $vincTipi === 'makasli_platform'
            ? ($pdfUyumlu ? 'Calisma Yuksekligi H (m)' : 'Çalışma Yüksekliği H (m)')
            : ($pdfUyumlu ? 'Calisma Yaricapi R (m)' : 'Çalışma Yarıçapı R (m)');
        $baslik = $pdfUyumlu
            ? sprintf('KALDIRMA GRAFIGI / YUK DIYAGRAMI (%s)', $asiliSepet ? 'ASILI SEPET <=%50' : '%100 / %85 / %75')
            : sprintf('KALDIRMA GRAFİĞİ / YÜK DİYAGRAMI (%s)', $asiliSepet ? 'ASILI SEPET ≤%50 SINIRI' : '%100 Kapasite · %85 Kritik · %75 Güvenli');

        $out = [];
        $out[] = sprintf('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %d %d">', $w, $h);
        $out[] = sprintf('<rect x="0" y="0" width="%d" height="%d" fill="#ffffff" stroke="#cbd5e1" stroke-width="1.5"/>', $w, $h);
        $out[] = sprintf('<rect x="%d" y="%d" width="%d" height="%d" fill="#f8fafc" stroke="#cbd5e1" stroke-width="1"/>', $padL, $padT, $plotW, $plotH);

        // Başlık
        $out[] = sprintf('<text x="14" y="21" font-family="DejaVu Sans, Arial, sans-serif" font-size="10.5" font-weight="bold" fill="#0f294a">%s</text>', $esc($baslik));

        // Yatay ızgara + Y ekseni etiketleri (5 adım)
        for ($i = 0; $i <= 4; $i++) {
            $val = ($maxK / 4) * $i;
            $yy = $yPx($val);
            $out[] = sprintf('<line x1="%d" y1="%.1f" x2="%d" y2="%.1f" stroke="#e2e8f0" stroke-width="0.9"/>', $padL, $yy, $padL + $plotW, $yy);
            $etiket = $val >= 1000 ? number_format($val / 1000, 1, ',', '.').' t' : number_format($val, 0, ',', '.').' kg';
            $out[] = sprintf('<text x="%d" y="%.1f" text-anchor="end" font-family="DejaVu Sans, Arial, sans-serif" font-size="8.5" fill="#475569">%s</text>', $padL - 6, $yy + 3, $esc($etiket));
        }

        // Dikey ızgara + X ekseni etiketleri (6 adım)
        for ($i = 0; $i <= 5; $i++) {
            $rVal = ($maxR / 5) * $i;
            $xx = $xPx($rVal);
            $out[] = sprintf('<line x1="%.1f" y1="%d" x2="%.1f" y2="%d" stroke="#e2e8f0" stroke-width="0.9"/>', $xx, $padT, $xx, $padT + $plotH);
            $out[] = sprintf('<text x="%.1f" y="%d" text-anchor="middle" font-family="DejaVu Sans, Arial, sans-serif" font-size="8.5" fill="#475569">%.1f m</text>', $xx, $padT + $plotH + 14, $rVal);
        }

        // Güvenli çalışma bölgesi dolgusu (yeşil polygon)
        $guvenliPts = [];
        $guvenliPts[] = sprintf('%.1f,%.1f', $xPx($noktalar[0]['r']), $yPx(0));
        foreach ($noktalar as $n) {
            $guvenliPts[] = sprintf('%.1f,%.1f', $xPx($n['r']), $yPx($n['k'] * $guvenliOran));
        }
        $guvenliPts[] = sprintf('%.1f,%.1f', $xPx($noktalar[count($noktalar) - 1]['r']), $yPx(0));
        $out[] = sprintf('<polygon points="%s" fill="#16a34a" fill-opacity="0.14"/>', implode(' ', $guvenliPts));

        // %100 Maksimum kapasite eğrisi (lacivert)
        $maxPts = array_map(fn (array $n): string => sprintf('%.1f,%.1f', $xPx($n['r']), $yPx($n['k'])), $noktalar);
        $out[] = sprintf('<polyline points="%s" fill="none" stroke="#0f294a" stroke-width="2.4"/>', implode(' ', $maxPts));

        // Kritik / Sepet eşik eğrisi (kesikli)
        $esikPts = array_map(fn (array $n): string => sprintf('%.1f,%.1f', $xPx($n['r']), $yPx($n['k'] * $esikOran)), $noktalar);
        $out[] = sprintf('<polyline points="%s" fill="none" stroke="%s" stroke-width="1.8" stroke-dasharray="6,4"/>', implode(' ', $esikPts), $esikRenk);

        // Eğri noktaları ve kısa değer etiketleri
        foreach ($noktalar as $n) {
            $nx = $xPx($n['r']);
            $ny = $yPx($n['k']);
            $out[] = sprintf('<circle cx="%.1f" cy="%.1f" r="3.2" fill="#0f294a"/>', $nx, $ny);
            $kEt = $n['k'] >= 1000 ? number_format($n['k'] / 1000, 1, ',', '.').'t' : number_format($n['k'], 0, ',', '.');
            $out[] = sprintf('<text x="%.1f" y="%.1f" text-anchor="middle" font-family="DejaVu Sans, Arial, sans-serif" font-size="7.5" fill="#0f294a">%s</text>', $nx, max($padT + 9, $ny - 6), $esc($kEt));
        }

        // Anlık Operasyon Noktası (Etkin R / H, Toplam Brüt Yük)
        $opX = $xPx($opXVal);
        $opY = $yPx($opYVal);
        $out[] = sprintf('<line x1="%.1f" y1="%d" x2="%.1f" y2="%.1f" stroke="%s" stroke-width="1.3" stroke-dasharray="3,3"/>', $opX, $padT + $plotH, $opX, $opY, $opRenk);
        $out[] = sprintf('<line x1="%d" y1="%.1f" x2="%.1f" y2="%.1f" stroke="%s" stroke-width="1.3" stroke-dasharray="3,3"/>', $padL, $opY, $opX, $opY, $opRenk);
        $out[] = sprintf('<circle cx="%.1f" cy="%.1f" r="7" fill="%s" fill-opacity="0.22" stroke="%s" stroke-width="2"/>', $opX, $opY, $opRenk, $opRenk);
        $out[] = sprintf('<circle cx="%.1f" cy="%.1f" r="3.5" fill="%s"/>', $opX, $opY, $opRenk);

        $opYukEt = $opYVal >= 1000 ? number_format($opYVal / 1000, 2, ',', '.').' t' : number_format($opYVal, 0, ',', '.').' kg';
        $opMetin = sprintf('%s=%s m · %s (%%%s)', $vincTipi === 'makasli_platform' ? 'H' : 'R', number_format($opXVal, 1, ',', '.'), $opYukEt, number_format((float) $hesap['doluluk_orani'], 1, ',', '.'));
        $etiketSagda = $opX <= $padL + $plotW - 165;
        $pillW = 148;
        $pillX = $etiketSagda ? $opX + 10 : $opX - 10 - $pillW;
        $pillY = max($padT + 4, min($padT + $plotH - 20, $opY - 22));
        $out[] = sprintf('<rect x="%.1f" y="%.1f" width="%d" height="16" rx="3" fill="#ffffff" fill-opacity="0.92" stroke="%s" stroke-width="1"/>', $pillX, $pillY, $pillW, $opRenk);
        $out[] = sprintf(
            '<text x="%.1f" y="%.1f" text-anchor="middle" font-family="DejaVu Sans, Arial, sans-serif" font-size="8.5" font-weight="bold" fill="%s">%s</text>',
            $pillX + ($pillW / 2),
            $pillY + 11.5,
            $opRenk,
            $esc($opMetin)
        );

        // X ekseni başlığı & mini lejant
        $out[] = sprintf('<text x="%d" y="%d" text-anchor="middle" font-family="DejaVu Sans, Arial, sans-serif" font-size="9" font-weight="bold" fill="#334155">%s</text>', (int) ($padL + $plotW / 2), $h - 10, $esc($eksenBaslik));
        $lejantY = 20;
        $out[] = sprintf('<line x1="472" y1="%d" x2="490" y2="%d" stroke="#0f294a" stroke-width="2.4"/>', $lejantY - 3, $lejantY - 3);
        $out[] = sprintf('<text x="494" y="%d" font-family="DejaVu Sans, Arial, sans-serif" font-size="8" fill="#334155">%%100 Kap.</text>', $lejantY);
        $out[] = sprintf('<line x1="548" y1="%d" x2="566" y2="%d" stroke="%s" stroke-width="1.8" stroke-dasharray="4,2"/>', $lejantY - 3, $lejantY - 3, $esikRenk);
        $out[] = sprintf('<text x="570" y="%d" font-family="DejaVu Sans, Arial, sans-serif" font-size="8" fill="%s">%s</text>', $lejantY, $esikRenk, $asiliSepet ? '%50 Sepet' : '%85 Kritik');
        $out[] = sprintf('<circle cx="634" cy="%d" r="3.5" fill="%s"/>', $lejantY - 3, $opRenk);
        $out[] = sprintf('<text x="641" y="%d" font-family="DejaVu Sans, Arial, sans-serif" font-size="8" font-weight="bold" fill="%s">Bu Plan</text>', $lejantY, $opRenk);

        $out[] = '</svg>';

        return implode('', $out);
    }

    /** DomPDF uyumlu base64 SVG Data URI. */
    public static function dataUri(array $veri): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode(self::svg($veri, true));
    }
}
