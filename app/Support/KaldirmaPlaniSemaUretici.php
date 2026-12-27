<?php

namespace App\Support;

use App\Models\KaldirmaPlani;

/**
 * Kaldırma Planı için parametrik 2B SVG yan kesit şeması üreticisi.
 *
 * Saf SVG 1.1 öğeleri (açık fill/stroke, dış bağımlılıksız) kullanır;
 * hem tarayıcıda canlı önizlemede hem DomPDF çıktısında (data URI img)
 * kayıpsız vektör olarak render edilir.
 */
class KaldirmaPlaniSemaUretici
{
    /**
     * @param  array<string, mixed>  $veri
     * @param  bool  $pdfUyumlu  DomPDF php-svg-lib yalnızca WinAnsi AFM fontlarını desteklediğinden
     *                           PDF için şema içi metinleri teknik mühendislik notasyonuna indirger
     *                           (Türkçe başlık/rozet HTML olarak PDF üst bandında basılır).
     */
    public static function svg(array $veri, bool $pdfUyumlu = false): string
    {
        $hesap = KaldirmaPlaniHesaplayici::hesapla($veri);
        $vincTipi = (string) ($veri['vinc_tipi'] ?? 'mobil');
        $yaricap = max(1.0, (float) ($hesap['etkin_yaricap_m'] ?: ($veri['calisma_yaricapi_m'] ?? 10)));
        $bom = max($yaricap, (float) ($veri['bom_uzunlugu_m'] ?? 18));
        $yukseklik = max(1.0, (float) ($veri['kaldirma_yuksekligi_m'] ?? 8));
        $aci = $hesap['bom_acisi_derece'] ?? round(rad2deg(acos(min(0.98, max(0.15, $yaricap / max(1.0, $bom))))), 1);
        $kolSayisi = (int) ($hesap['sapan']['kol_sayisi'] ?? 2);
        $sapanAci = (float) ($hesap['sapan']['sapan_acisi_derece'] ?? 45);

        $renk = match ($hesap['risk_seviyesi']) {
            'kirmizi' => '#b91c1c',
            'sari' => '#b45309',
            default => '#15803d',
        };
        $rozetBg = match ($hesap['risk_seviyesi']) {
            'kirmizi' => '#fee2e2',
            'sari' => '#fef3c7',
            default => '#dcfce7',
        };
        $durumMetni = $hesap['kaldirma_yasak']
            ? ($hesap['personel_sepeti_aktif'] ? 'SEPET >%50 YASAK' : 'KALDIRMA YAPILAMAZ')
            : ($hesap['personel_sepeti_aktif']
                ? ($pdfUyumlu ? 'PERSONEL SEPETI (<=%50)' : 'PERSONEL SEPETİ (≤%50)')
                : match ($hesap['risk_seviyesi']) {
                    'kirmizi' => $pdfUyumlu ? 'YUKSEK RISK (>%85)' : 'YÜKSEK RİSK (>%85)',
                    'sari' => $pdfUyumlu ? 'KRITIK (%75-%85)' : 'KRİTİK (%75–%85)',
                    default => $pdfUyumlu ? 'GUVENLI (<=%75)' : 'GÜVENLİ (≤%75)',
                });

        $esc = fn (string $s): string => htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $yukMetin = $hesap['toplam_yuk_kg'] >= 1000
            ? number_format($hesap['toplam_yuk_kg'] / 1000, 2, ',', '.').' t'
            : number_format($hesap['toplam_yuk_kg'], 0, ',', '.').' kg';
        $kapMetin = $hesap['vinc_kapasitesi_kg'] >= 1000
            ? number_format($hesap['vinc_kapasitesi_kg'] / 1000, 2, ',', '.').' t'
            : number_format($hesap['vinc_kapasitesi_kg'], 0, ',', '.').' kg';

        $vincAdi = KaldirmaPlani::VINC_TIPLERI[$vincTipi] ?? 'Vinç';
        $kl = is_array($veri['kontrol_listesi'] ?? null) ? $veri['kontrol_listesi'] : [];
        $enerjiUyari = ($kl['enerji_hatti'] ?? '') === 'uygun_degil';

        $w = 720;
        $h = 285;
        $zeminY = 242;

        $out = [];
        $out[] = sprintf('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %d %d">', $w, $h);
        // Arka plan & çerçeve
        $out[] = sprintf('<rect x="0" y="0" width="%d" height="%d" fill="#f8fafc" stroke="#cbd5e1" stroke-width="1.5"/>', $w, $h);
        // Hafif ızgara
        for ($gx = 60; $gx < $w; $gx += 60) {
            $out[] = sprintf('<line x1="%d" y1="0" x2="%d" y2="%d" stroke="#e2e8f0" stroke-width="0.7"/>', $gx, $gx, $zeminY);
        }
        for ($gy = 48; $gy < $zeminY; $gy += 48) {
            $out[] = sprintf('<line x1="0" y1="%d" x2="%d" y2="%d" stroke="#e2e8f0" stroke-width="0.7"/>', $gy, $w, $gy);
        }
        // Zemin bandı
        $out[] = sprintf('<rect x="0" y="%d" width="%d" height="%d" fill="#e2e8f0"/>', $zeminY, $w, $h - $zeminY);
        $out[] = sprintf('<line x1="0" y1="%d" x2="%d" y2="%d" stroke="#475569" stroke-width="2.5"/>', $zeminY, $w, $zeminY);

        // Sol üst başlık (PDF modunda başlık HTML şeridinde Türkçe DejaVu Sans ile basılır)
        if (! $pdfUyumlu) {
            $out[] = '<text x="14" y="22" font-family="DejaVu Sans, Arial, sans-serif" font-size="11.5" font-weight="bold" fill="#0f294a">2B YAN KESİT KALDIRMA ŞEMASI — '.$esc($vincAdi).'</text>';
        }

        // Sağ üst doluluk rozeti
        $dolulukYazisi = $hesap['doluluk_orani'] >= 999 ? '>%100' : '%'.number_format($hesap['doluluk_orani'], 1, ',', '.');
        $out[] = sprintf('<rect x="498" y="8" width="210" height="38" rx="6" fill="%s" stroke="%s" stroke-width="1.5"/>', $rozetBg, $renk);
        $out[] = sprintf('<text x="603" y="24" text-anchor="middle" font-family="DejaVu Sans, Arial, sans-serif" font-size="12" font-weight="bold" fill="%s">DOLULUK: %s</text>', $renk, $esc($dolulukYazisi));
        $out[] = sprintf('<text x="603" y="39" text-anchor="middle" font-family="DejaVu Sans, Arial, sans-serif" font-size="9.5" font-weight="bold" fill="%s">%s</text>', $renk, $esc($durumMetni));

        // Vinç tipine göre geometri
        if ($vincTipi === 'koprulu_tavan') {
            $kancaX = 430;
            $kiriY = 74;
            $yukY = 178;
            // Yan kolonlar & köprü kirişi
            $out[] = sprintf('<rect x="82" y="%d" width="16" height="%d" fill="#64748b" stroke="#334155" stroke-width="1.5"/>', $kiriY, $zeminY - $kiriY);
            $out[] = sprintf('<rect x="612" y="%d" width="16" height="%d" fill="#64748b" stroke="#334155" stroke-width="1.5"/>', $kiriY, $zeminY - $kiriY);
            $out[] = sprintf('<rect x="74" y="%d" width="562" height="18" rx="2" fill="#eab308" stroke="#854d0e" stroke-width="1.5"/>', $kiriY - 6);
            // Kedi / araba
            $out[] = sprintf('<rect x="%d" y="%d" width="56" height="22" rx="3" fill="#1e293b"/>', $kancaX - 28, $kiriY - 12);
            // Halat
            $out[] = sprintf('<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#334155" stroke-width="2.5"/>', $kancaX, $kiriY + 10, $kancaX, $yukY - 34);
            $pivotX = 98;
            $tipX = $kancaX;
            $tipY = $kiriY + 10;
        } elseif ($vincTipi === 'kule') {
            $pivotX = 165;
            $tipY = 66;
            $tipX = (int) round(min(545, max(320, $pivotX + 180 + min(180, $yaricap * 6))));
            $yukY = 176;
            // Kule gövdesi + karşı ağırlık + yatay ok (jib)
            $out[] = sprintf('<rect x="%d" y="%d" width="24" height="%d" fill="#facc15" stroke="#854d0e" stroke-width="1.5"/>', $pivotX - 12, $tipY, $zeminY - $tipY);
            for ($ky = $tipY + 16; $ky < $zeminY - 12; $ky += 22) {
                $out[] = sprintf('<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#854d0e" stroke-width="1.2"/>', $pivotX - 12, $ky, $pivotX + 12, $ky + 16);
                $out[] = sprintf('<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#854d0e" stroke-width="1.2"/>', $pivotX + 12, $ky, $pivotX - 12, $ky + 16);
            }
            $out[] = sprintf('<rect x="80" y="%d" width="%d" height="14" fill="#eab308" stroke="#854d0e" stroke-width="1.5"/>', $tipY, ($tipX + 45) - 80);
            $out[] = sprintf('<rect x="84" y="%d" width="38" height="20" fill="#475569"/>', $tipY + 14);
            $out[] = sprintf('<polygon points="%d,%d %d,%d %d,%d" fill="none" stroke="#854d0e" stroke-width="1.8"/>', $pivotX, $tipY - 26, 95, $tipY, $tipX, $tipY);
            // Şaryo & halat
            $kancaX = $tipX;
            $out[] = sprintf('<rect x="%d" y="%d" width="26" height="12" fill="#1e293b"/>', $kancaX - 13, $tipY + 10);
            $out[] = sprintf('<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#334155" stroke-width="2.5"/>', $kancaX, $tipY + 22, $kancaX, $yukY - 34);
        } else {
            // Mobil / Hiyap / Teleskopik vinç (eğik bom + denge ayakları)
            $pivotX = 165;
            $pivotY = 194;
            $aciRad = deg2rad(max(22.0, min(78.0, $aci)));
            $bomPx = 215.0;
            $tipX = (int) round(min(540, $pivotX + cos($aciRad) * $bomPx * 1.45));
            $tipY = (int) round(max(54, $pivotY - sin($aciRad) * $bomPx * 0.72));
            $kancaX = $tipX;
            $yukY = 178;

            // Denge ayakları & takozlar
            $out[] = sprintf('<rect x="74" y="%d" width="30" height="7" fill="#334155"/>', $zeminY - 7);
            $out[] = sprintf('<rect x="218" y="%d" width="30" height="7" fill="#334155"/>', $zeminY - 7);
            $out[] = sprintf('<line x1="89" y1="214" x2="89" y2="%d" stroke="#475569" stroke-width="5"/>', $zeminY - 7);
            $out[] = sprintf('<line x1="233" y1="214" x2="233" y2="%d" stroke="#475569" stroke-width="5"/>', $zeminY - 7);
            // Şasi + kabin + tekerlekler
            $out[] = '<rect x="92" y="206" width="138" height="20" rx="3" fill="#1e293b"/>';
            $out[] = '<rect x="192" y="184" width="36" height="22" rx="3" fill="#eab308" stroke="#854d0e" stroke-width="1.5"/>';
            $out[] = '<rect x="202" y="189" width="20" height="10" rx="1" fill="#bae6fd"/>';
            $out[] = '<rect x="128" y="182" width="54" height="24" rx="3" fill="#facc15" stroke="#854d0e" stroke-width="1.5"/>';
            $out[] = '<circle cx="114" cy="230" r="11" fill="#0f172a" stroke="#94a3b8" stroke-width="2"/>';
            $out[] = '<circle cx="152" cy="230" r="11" fill="#0f172a" stroke="#94a3b8" stroke-width="2"/>';
            $out[] = '<circle cx="208" cy="230" r="11" fill="#0f172a" stroke="#94a3b8" stroke-width="2"/>';

            // Bom
            $out[] = sprintf('<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#854d0e" stroke-width="13" stroke-linecap="round"/>', $pivotX, $pivotY, $tipX, $tipY);
            $out[] = sprintf('<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#facc15" stroke-width="9" stroke-linecap="round"/>', $pivotX, $pivotY, $tipX, $tipY);
            $out[] = sprintf('<circle cx="%d" cy="%d" r="6" fill="#1e293b"/>', $pivotX, $pivotY);
            $out[] = sprintf('<circle cx="%d" cy="%d" r="5" fill="#1e293b"/>', $tipX, $tipY);

            // Bom uzunluğu & açı etiketi (bom çizgisinin sol-üstünde temiz boşluk bırak)
            $midX = (int) round(($pivotX + $tipX) / 2) - 78;
            $midY = (int) round(($pivotY + $tipY) / 2) - 24;
            $bomEtiket = $pdfUyumlu
                ? sprintf('L = %.1f m (%.0f°)', $bom, $aci)
                : sprintf('L = %.1f m (α ≈ %.0f°)', $bom, $aci);
            $out[] = sprintf('<text x="%d" y="%d" font-family="DejaVu Sans, Arial, sans-serif" font-size="10" font-weight="bold" fill="#0f294a">%s</text>', $midX, $midY, $esc($bomEtiket));

            // Halat
            $out[] = sprintf('<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#334155" stroke-width="2.5"/>', $kancaX, $tipY + 5, $kancaX, $yukY - 34);
        }

        // Kanca bloğu
        $kancaY = $yukY - 34;
        $out[] = sprintf('<rect x="%d" y="%d" width="14" height="14" rx="2" fill="#facc15" stroke="#1e293b" stroke-width="1.5"/>', $kancaX - 7, $kancaY);

        // Sapan kolları (1–4 kol görseli)
        $yukGen = 78;
        $yukYuk = 36;
        $yukUstY = $yukY;
        if ($kolSayisi === 1) {
            $out[] = sprintf('<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#0f766e" stroke-width="2.2"/>', $kancaX, $kancaY + 14, $kancaX, $yukUstY);
        } else {
            $out[] = sprintf('<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#0f766e" stroke-width="2.2"/>', $kancaX, $kancaY + 14, $kancaX - 30, $yukUstY);
            $out[] = sprintf('<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#0f766e" stroke-width="2.2"/>', $kancaX, $kancaY + 14, $kancaX + 30, $yukUstY);
            if ($kolSayisi >= 3) {
                $out[] = sprintf('<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#0f766e" stroke-width="1.6" stroke-dasharray="3,2"/>', $kancaX, $kancaY + 14, $kancaX - 12, $yukUstY);
            }
            if ($kolSayisi >= 4) {
                $out[] = sprintf('<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#0f766e" stroke-width="1.6" stroke-dasharray="3,2"/>', $kancaX, $kancaY + 14, $kancaX + 12, $yukUstY);
            }
        }

        // Asılı yük kutusu
        $out[] = sprintf('<rect x="%d" y="%d" width="%d" height="%d" rx="4" fill="%s" fill-opacity="0.16" stroke="%s" stroke-width="2"/>', $kancaX - ($yukGen / 2), $yukUstY, $yukGen, $yukYuk, $renk, $renk);
        $out[] = sprintf('<text x="%d" y="%d" text-anchor="middle" font-family="DejaVu Sans, Arial, sans-serif" font-size="11" font-weight="bold" fill="#0f172a">%s</text>', $kancaX, $yukUstY + 16, $esc($yukMetin));
        $out[] = sprintf('<text x="%d" y="%d" text-anchor="middle" font-family="DejaVu Sans, Arial, sans-serif" font-size="8.5" fill="#475569">Kap: %s</text>', $kancaX, $yukUstY + 29, $esc($kapMetin));

        // Çalışma yarıçapı (R) ölçü çizgisi (zemin altında)
        $rY = $zeminY + 22;
        $out[] = sprintf('<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#1d4ed8" stroke-width="1.5" stroke-dasharray="4,3"/>', $pivotX, $zeminY, $pivotX, $rY + 4);
        $out[] = sprintf('<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#1d4ed8" stroke-width="1.5" stroke-dasharray="4,3"/>', $kancaX, $yukUstY + $yukYuk, $kancaX, $rY + 4);
        $out[] = sprintf('<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#1d4ed8" stroke-width="1.8"/>', $pivotX, $rY, $kancaX, $rY);
        $rEtiket = $pdfUyumlu
            ? sprintf('R = %.1f m', $yaricap)
            : sprintf('Çalışma Yarıçapı R = %.1f m', $yaricap);
        $out[] = sprintf('<text x="%d" y="%d" text-anchor="middle" font-family="DejaVu Sans, Arial, sans-serif" font-size="10.5" font-weight="bold" fill="#1d4ed8">%s</text>', (int) round(($pivotX + $kancaX) / 2), $rY - 5, $esc($rEtiket));

        // Kaldırma yüksekliği (H) ölçü çizgisi (sağda)
        $hX = min(680, $kancaX + 76);
        $out[] = sprintf('<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#0f766e" stroke-width="1.5"/>', $hX, $tipY, $hX, $zeminY);
        $out[] = sprintf('<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#0f766e" stroke-width="1.5"/>', $hX - 5, $tipY, $hX + 5, $tipY);
        $out[] = sprintf('<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#0f766e" stroke-width="1.5"/>', $hX - 5, $zeminY, $hX + 5, $zeminY);
        $out[] = sprintf('<text x="%d" y="%d" font-family="DejaVu Sans, Arial, sans-serif" font-size="10" font-weight="bold" fill="#0f766e">H = %.1f m</text>', $hX - 24, (int) round(($tipY + $zeminY) / 2) - 4, $yukseklik);

        // Sapan bilgisi alt not
        $out[] = sprintf('<text x="14" y="%d" font-family="DejaVu Sans, Arial, sans-serif" font-size="9" fill="#334155">Sapan: %d kol · %.0f° · Etkin WLL: %s</text>', $h - 8, $kolSayisi, $sapanAci, $hesap['sapan']['etkin_kapasite_kg'] > 0 ? number_format($hesap['sapan']['etkin_kapasite_kg'], 0, ',', '.').' kg' : 'Girilmedi');

        // Havai enerji hattı uyarısı (uygun_degil ise görsel uyarı)
        if ($enerjiUyari) {
            $out[] = '<rect x="530" y="54" width="178" height="24" rx="4" fill="#fef08a" stroke="#b91c1c" stroke-width="1.5"/>';
            $enerjiMetin = $pdfUyumlu ? '(!) ENERJI HATTI UYARISI' : '⚡ ENERJİ HATTI UYARISI';
            $out[] = sprintf('<text x="619" y="70" text-anchor="middle" font-family="DejaVu Sans, Arial, sans-serif" font-size="9.5" font-weight="bold" fill="#991b1b">%s</text>', $esc($enerjiMetin));
        }

        $out[] = '</svg>';

        return implode('', $out);
    }

    /** DomPDF uyumlu base64 SVG Data URI. */
    public static function dataUri(array $veri): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode(self::svg($veri, true));
    }
}
