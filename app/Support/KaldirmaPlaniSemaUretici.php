<?php

namespace App\Support;

use App\Models\KaldirmaPlani;

/**
 * Kaldırma Planı için ekipman tipine göre dinamik ve modüler 2B SVG yan kesit şeması.
 *
 * Desteklenen ekipman tipleri (alias destekli):
 * - mobil (mobil_vinc)          : Tekerlekli mobil vinç + denge ayakları + teleskopik bom
 * - paletli (paletli_vinc)      : Paletli alt yürüyüş + kafes (lattice) bomlu vinç
 * - hiyap (hiyap_kamyon_ustu)   : Kamyon kasası + kabin arkası mafsallı kırmızı hiyap bomu
 * - kule (kule_vinc)            : Kafes kule + yatay ok (jib) + şaryo
 * - koprulu_tavan               : Endüstriyel köprülü / tavan vinci
 * - teleskopik                  : Teleskopik yükleyici (Manitou)
 * - sepetli_vinc                : Araç üstü sepetli platform
 * - eklemli_manlift (manlift_platform): Eklemli Z-bomlu kendinden yürüyüşlü manlift
 * - makasli_platform            : Hidrolik X-makaslı platform
 */
class KaldirmaPlaniSemaUretici
{
    /**
     * @param  array<string, mixed>  $veri
     * @param  bool  $pdfUyumlu  DomPDF php-svg-lib WinAnsi AFM uyumluluk modu.
     */
    public static function svg(array $veri, bool $pdfUyumlu = false): string
    {
        $hesap = KaldirmaPlaniHesaplayici::hesapla($veri);
        $vincTipi = KaldirmaPlaniHesaplayici::vincTipiNormalize((string) ($veri['vinc_tipi'] ?? 'mobil'));
        $yaricap = max(1.0, (float) ($hesap['etkin_yaricap_m'] ?: ($veri['calisma_yaricapi_m'] ?? 10)));
        $bom = max($yaricap, (float) ($veri['bom_uzunlugu_m'] ?? 18));
        $yukseklik = max(1.0, (float) ($veri['kaldirma_yuksekligi_m'] ?? 8));
        $aci = $hesap['bom_acisi_derece'] ?? round(rad2deg(acos(min(0.98, max(0.15, $yaricap / max(1.0, $bom))))), 1);
        $kolSayisi = (int) ($hesap['sapan']['kol_sayisi'] ?? 2);
        $sapanAci = (float) ($hesap['sapan']['sapan_acisi_derece'] ?? 45);
        $asiliSepet = ! empty($hesap['asili_sepet_modu']);
        $personelMakinesi = ! empty($hesap['personel_makinesi']);
        $yukSekli = (string) ($hesap['yuk_sekli'] ?? 'kutu_dikdortgen');
        $cogDurumu = (string) ($hesap['cog_durumu'] ?? 'simetrik');
        $keskinKenar = ! empty($hesap['keskin_kenar']);
        $ek = is_array($veri['ek_veriler'] ?? null) ? $veri['ek_veriler'] : [];
        $yd = is_array($ek['yuk_degerlendirme'] ?? null) ? $ek['yuk_degerlendirme'] : [];
        $boyutEtiketi = self::boyutEtiketi($yd);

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
            ? ($asiliSepet ? 'SEPET >%50 ONAYLANAMAZ' : 'KALDIRMA YAPILAMAZ')
            : ($asiliSepet
                ? ($pdfUyumlu ? 'ASILI SEPET (<=%50)' : 'ASILI SEPET (≤%50)')
                : ($personelMakinesi
                    ? 'EN 280 PLATFORM'
                    : match ($hesap['risk_seviyesi']) {
                        'kirmizi' => $pdfUyumlu ? 'YUKSEK RISK (>%85)' : 'YÜKSEK RİSK (>%85)',
                        'sari' => $pdfUyumlu ? 'KRITIK (%75-%85)' : 'KRİTİK (%75–%85)',
                        default => $pdfUyumlu ? 'GUVENLI (<=%75)' : 'GÜVENLİ (≤%75)',
                    }));

        $yukMetin = $hesap['toplam_yuk_kg'] >= 1000
            ? number_format($hesap['toplam_yuk_kg'] / 1000, 2, ',', '.').' t'
            : number_format($hesap['toplam_yuk_kg'], 0, ',', '.').' kg';
        $kapMetin = $hesap['vinc_kapasitesi_kg'] >= 1000
            ? number_format($hesap['vinc_kapasitesi_kg'] / 1000, 2, ',', '.').' t'
            : number_format($hesap['vinc_kapasitesi_kg'], 0, ',', '.').' kg';

        $vincAdi = KaldirmaPlani::VINC_TIPLERI[$vincTipi] ?? 'Vinç';
        if ($asiliSepet) {
            $vincAdi .= ' + Asılı Personel Sepeti';
        }
        $kl = is_array($veri['kontrol_listesi'] ?? null) ? $veri['kontrol_listesi'] : [];
        $enerjiUyari = ($kl['enerji_hatti'] ?? '') === 'uygun_degil';

        $w = 720;
        $h = 285;
        $zeminY = 242;

        $out = [];
        $out[] = sprintf('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %d %d">', $w, $h);
        $out[] = sprintf('<rect x="0" y="0" width="%d" height="%d" fill="#f8fafc" stroke="#cbd5e1" stroke-width="1.5"/>', $w, $h);
        for ($gx = 60; $gx < $w; $gx += 60) {
            $out[] = sprintf('<line x1="%d" y1="0" x2="%d" y2="%d" stroke="#e2e8f0" stroke-width="0.7"/>', $gx, $gx, $zeminY);
        }
        for ($gy = 48; $gy < $zeminY; $gy += 48) {
            $out[] = sprintf('<line x1="0" y1="%d" x2="%d" y2="%d" stroke="#e2e8f0" stroke-width="0.7"/>', $gy, $w, $gy);
        }
        $out[] = sprintf('<rect x="0" y="%d" width="%d" height="%d" fill="#e2e8f0"/>', $zeminY, $w, $h - $zeminY);
        $out[] = sprintf('<line x1="0" y1="%d" x2="%d" y2="%d" stroke="#475569" stroke-width="2.5"/>', $zeminY, $w, $zeminY);

        if (! $pdfUyumlu) {
            $out[] = '<text x="14" y="22" font-family="DejaVu Sans, Arial, sans-serif" font-size="11.5" font-weight="bold" fill="#0f294a">2B YAN KESİT KALDIRMA ŞEMASI — '.self::esc($vincAdi).'</text>';
        }

        // Sağ üst doluluk rozeti
        $dolulukYazisi = $hesap['doluluk_orani'] >= 999 ? '>%100' : '%'.number_format($hesap['doluluk_orani'], 1, ',', '.');
        $out[] = sprintf('<rect x="498" y="8" width="210" height="38" rx="6" fill="%s" stroke="%s" stroke-width="1.5"/>', $rozetBg, $renk);
        $out[] = sprintf('<text x="603" y="24" text-anchor="middle" font-family="DejaVu Sans, Arial, sans-serif" font-size="12" font-weight="bold" fill="%s">DOLULUK: %s</text>', $renk, self::esc($dolulukYazisi));
        $out[] = sprintf('<text x="603" y="39" text-anchor="middle" font-family="DejaVu Sans, Arial, sans-serif" font-size="9.5" font-weight="bold" fill="%s">%s</text>', $renk, self::esc($durumMetni));

        // Modüler ekipman çizici yönlendirmesi
        $geo = match ($vincTipi) {
            'makasli_platform' => self::cizMakasliPlatform($out, $zeminY, $renk, $yukMetin, $kapMetin),
            'eklemli_manlift' => self::cizEklemliManlift($out, $zeminY, $yaricap, $renk, $yukMetin, $kapMetin),
            'sepetli_vinc' => self::cizSepetliVinc($out, $zeminY, $aci, $renk, $yukMetin, $kapMetin),
            'koprulu_tavan' => self::cizKopruluTavan($out, $zeminY, $asiliSepet),
            'kule' => self::cizKuleVinc($out, $zeminY, $yaricap, $asiliSepet),
            'paletli' => self::cizPaletliVinc($out, $zeminY, $bom, $aci, $asiliSepet, $pdfUyumlu),
            'hiyap' => self::cizHiyapVinc($out, $zeminY, $bom, $aci, $asiliSepet, $pdfUyumlu),
            default => self::cizMobilVinc($out, $zeminY, $bom, $aci, $asiliSepet, $pdfUyumlu),
        };

        if ($geo['cizAsiliYuk']) {
            self::cizAsiliYukVeyaSepet(
                $out,
                $geo['kancaX'],
                $geo['yukY'],
                $kolSayisi,
                $asiliSepet,
                $yukSekli,
                $cogDurumu,
                $keskinKenar,
                $boyutEtiketi,
                $renk,
                $yukMetin,
                $kapMetin
            );
        }

        // Çalışma yarıçapı (R) ölçü çizgisi (Türkçe ondalık virgül: R = 10,0 m)
        if ($vincTipi !== 'makasli_platform') {
            $rY = $zeminY + 22;
            $rStr = number_format($yaricap, 1, ',', '.');
            $out[] = sprintf('<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#1d4ed8" stroke-width="1.5" stroke-dasharray="4,3"/>', $geo['pivotX'], $zeminY, $geo['pivotX'], $rY + 4);
            $rDropStartY = $boyutEtiketi !== null ? min($zeminY, $geo['yukY'] + 49) : min($zeminY, $geo['yukY'] + 38);
            $out[] = sprintf('<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#1d4ed8" stroke-width="1.5" stroke-dasharray="4,3"/>', $geo['kancaX'], $rDropStartY, $geo['kancaX'], $rY + 4);
            $out[] = sprintf('<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#1d4ed8" stroke-width="1.8"/>', $geo['pivotX'], $rY, $geo['kancaX'], $rY);
            $rEtiket = $pdfUyumlu ? "R = {$rStr} m" : "Çalışma Yarıçapı R = {$rStr} m";
            $out[] = sprintf('<text x="%d" y="%d" text-anchor="middle" font-family="DejaVu Sans, Arial, sans-serif" font-size="10.5" font-weight="bold" fill="#1d4ed8">%s</text>', (int) round(($geo['pivotX'] + $geo['kancaX']) / 2), $rY - 5, self::esc($rEtiket));
        }

        // Kaldırma yüksekliği (H) ölçü çizgisi — beyaz etiket kapsülü sayesinde dikey çizgi virgülden geçmez (H = 8,0 m)
        $hX = min(656, $geo['kancaX'] + 78);
        $hMidY = (int) round(($geo['tipY'] + $zeminY) / 2);
        $hStr = number_format($yukseklik, 1, ',', '.');
        $out[] = sprintf('<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#0f766e" stroke-width="1.5"/>', $hX, $geo['tipY'], $hX, $zeminY);
        $out[] = sprintf('<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#0f766e" stroke-width="1.5"/>', $hX - 5, $geo['tipY'], $hX + 5, $geo['tipY']);
        $out[] = sprintf('<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#0f766e" stroke-width="1.5"/>', $hX - 5, $zeminY, $hX + 5, $zeminY);
        $out[] = sprintf('<rect x="%d" y="%d" width="76" height="17" rx="3" fill="#ffffff" stroke="#0f766e" stroke-width="1"/>', $hX - 38, $hMidY - 9);
        $out[] = sprintf('<text x="%d" y="%d" text-anchor="middle" font-family="DejaVu Sans, Arial, sans-serif" font-size="9.5" font-weight="bold" fill="#0f766e">H = %s m</text>', $hX, $hMidY + 3, self::esc($hStr));

        // Alt özet not
        $altNot = $personelMakinesi
            ? sprintf('EN 280 Platform · Yük: %s · Kapasite: %s · H = %s m', $yukMetin, $kapMetin, $hStr)
            : sprintf('Sapan: %d kol · %.0f° · Etkin WLL: %s', $kolSayisi, $sapanAci, $hesap['sapan']['etkin_kapasite_kg'] > 0 ? number_format($hesap['sapan']['etkin_kapasite_kg'], 0, ',', '.').' kg' : 'Girilmedi');
        $out[] = sprintf('<text x="14" y="%d" font-family="DejaVu Sans, Arial, sans-serif" font-size="9" fill="#334155">%s</text>', $h - 8, self::esc($altNot));

        if ($enerjiUyari) {
            $out[] = '<rect x="530" y="54" width="178" height="24" rx="4" fill="#fef08a" stroke="#b91c1c" stroke-width="1.5"/>';
            $enerjiMetin = $pdfUyumlu ? '(!) ENERJI HATTI UYARISI' : '⚡ ENERJİ HATTI UYARISI';
            $out[] = sprintf('<text x="619" y="70" text-anchor="middle" font-family="DejaVu Sans, Arial, sans-serif" font-size="9.5" font-weight="bold" fill="#991b1b">%s</text>', self::esc($enerjiMetin));
        }

        $out[] = '</svg>';

        return implode('', $out);
    }

    /** DomPDF uyumlu base64 SVG Data URI. */
    public static function dataUri(array $veri): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode(self::svg($veri, true));
    }

    private static function esc(string $s): string
    {
        return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    /** @param array<int, string> $out */
    private static function cizIsci(array &$out, int $cx, int $tabanY): void
    {
        $out[] = sprintf('<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#1e293b" stroke-width="2.4"/>', $cx - 3, $tabanY - 12, $cx - 4, $tabanY);
        $out[] = sprintf('<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#1e293b" stroke-width="2.4"/>', $cx + 3, $tabanY - 12, $cx + 4, $tabanY);
        $out[] = sprintf('<rect x="%d" y="%d" width="11" height="14" rx="2" fill="#f97316" stroke="#9a3412" stroke-width="1"/>', $cx - 5.5, $tabanY - 25);
        $out[] = sprintf('<circle cx="%d" cy="%d" r="4.5" fill="#fed7aa" stroke="#7c2d12" stroke-width="0.9"/>', $cx, $tabanY - 30);
        $out[] = sprintf('<path d="M %d %d A 5.5 5 0 0 1 %d %d Z" fill="#facc15" stroke="#854d0e" stroke-width="1"/>', $cx - 5.5, $tabanY - 31, $cx + 5.5, $tabanY - 31);
    }

    /** @param array<int, string> $out */
    private static function cizPersonelSepeti(array &$out, int $cx, int $altY, bool $tavanli, string $renk, string $yukMetin, string $kapMetin): void
    {
        $gen = 72;
        $yuk = 40;
        $x0 = $cx - (int) ($gen / 2);
        $y0 = $altY - $yuk;
        if ($tavanli) {
            $out[] = sprintf('<rect x="%d" y="%d" width="%d" height="5" fill="#334155"/>', $x0 - 2, $y0 - 12, $gen + 4);
            $out[] = sprintf('<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#475569" stroke-width="1.8"/>', $x0 + 2, $y0 - 7, $x0 + 2, $y0);
            $out[] = sprintf('<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#475569" stroke-width="1.8"/>', $x0 + $gen - 2, $y0 - 7, $x0 + $gen - 2, $y0);
        }
        self::cizIsci($out, $cx - 10, $altY - 5);
        self::cizIsci($out, $cx + 12, $altY - 5);
        $out[] = sprintf('<rect x="%d" y="%d" width="%d" height="%d" rx="3" fill="%s" fill-opacity="0.12" stroke="%s" stroke-width="2"/>', $x0, $y0, $gen, $yuk, $renk, $renk);
        $out[] = sprintf('<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="%s" stroke-width="1.4"/>', $x0, $y0 + 14, $x0 + $gen, $y0 + 14, $renk);
        $out[] = sprintf('<rect x="%d" y="%d" width="%d" height="9" fill="#facc15" stroke="#854d0e" stroke-width="1.2"/>', $x0, $altY - 9, $gen);
        $out[] = sprintf('<rect x="%d" y="%d" width="84" height="16" rx="3" fill="#ffffff" stroke="%s" stroke-width="1"/>', $cx - 42, $altY + 3, $renk);
        $out[] = sprintf('<text x="%d" y="%d" text-anchor="middle" font-family="DejaVu Sans, Arial, sans-serif" font-size="8.5" font-weight="bold" fill="#0f172a">%s / %s</text>', $cx, $altY + 14, self::esc($yukMetin), self::esc($kapMetin));
    }

    /** @param array<string, mixed> $yd */
    private static function boyutEtiketi(array $yd): ?string
    {
        $parcalar = [];
        foreach (['uzunluk_m', 'genislik_m', 'yukseklik_m'] as $k) {
            if (isset($yd[$k]) && $yd[$k] !== '' && (float) $yd[$k] > 0) {
                $parcalar[] = number_format((float) $yd[$k], 1, ',', '.');
            }
        }
        if (count($parcalar) === 0) {
            return null;
        }
        if (count($parcalar) === 3) {
            return sprintf('%s × %s × %s m', $parcalar[0], $parcalar[1], $parcalar[2]);
        }

        return implode(' × ', $parcalar).' m';
    }

    /**
     * Mühendislik Ağırlık Merkezi (COG) siyah-beyaz çeyrek daire + artı nişangah sembolü.
     *
     * @param  array<int, string>  $out
     */
    private static function cizCogIsaretcisi(array &$out, int $merkezX, int $merkezY, string $cogDurumu): void
    {
        $kayma = match ($cogDurumu) {
            'sola_kacik' => -22,
            'saga_kacik' => 22,
            'eksantrik' => -14,
            default => 0,
        };
        $cx = $merkezX + $kayma;
        $cy = $merkezY;
        $r = 5.5;

        // Siyah-beyaz klasik COG dairesi (çapraz 2 siyah çeyrek dilim + artı çizgileri)
        $out[] = sprintf('<circle cx="%d" cy="%d" r="%.1f" fill="#ffffff" stroke="#0f172a" stroke-width="1.2"/>', $cx, $cy, $r);
        $out[] = sprintf('<path d="M %d %d L %d %.1f A %.1f %.1f 0 0 1 %.1f %d Z" fill="#0f172a"/>', $cx, $cy, $cx, $cy - $r, $r, $r, $cx + $r, $cy);
        $out[] = sprintf('<path d="M %d %d L %d %.1f A %.1f %.1f 0 0 1 %.1f %d Z" fill="#0f172a"/>', $cx, $cy, $cx, $cy + $r, $r, $r, $cx - $r, $cy);
        $out[] = sprintf('<line x1="%.1f" y1="%d" x2="%.1f" y2="%d" stroke="#0f172a" stroke-width="0.9"/>', $cx - $r - 2.5, $cy, $cx + $r + 2.5, $cy);
        $out[] = sprintf('<line x1="%d" y1="%.1f" x2="%d" y2="%.1f" stroke="#0f172a" stroke-width="0.9"/>', $cx, $cy - $r - 2.5, $cx, $cy + $r + 2.5);
        $out[] = sprintf('<text x="%d" y="%.1f" text-anchor="middle" font-family="DejaVu Sans, Arial, sans-serif" font-size="6.8" font-weight="bold" fill="#0f172a">COG</text>', $cx, $cy - $r - 3.5);
    }

    /** @param array<int, string> $out */
    private static function cizAsiliYukVeyaSepet(
        array &$out,
        int $kancaX,
        int $yukY,
        int $kolSayisi,
        bool $asiliSepet,
        string $yukSekli,
        string $cogDurumu,
        bool $keskinKenar,
        ?string $boyutEtiketi,
        string $renk,
        string $yukMetin,
        string $kapMetin
    ): void {
        $kancaY = $yukY - 34;
        $out[] = sprintf('<rect x="%d" y="%d" width="14" height="14" rx="2" fill="#facc15" stroke="#1e293b" stroke-width="1.5"/>', $kancaX - 7, $kancaY);
        $sepetCizilsin = $asiliSepet || $yukSekli === 'personel_sepeti';
        $yukUstY = $sepetCizilsin ? $yukY - 6 : $yukY;

        $sapanGen = match (true) {
            $sepetCizilsin => 30,
            $yukSekli === 'celik_kiris_makas' => 44,
            $yukSekli === 'panel_levha' => 42,
            $yukSekli === 'silindir_boru_tank' => 34,
            default => 30,
        };

        if ($kolSayisi === 1 && ! $sepetCizilsin) {
            $out[] = sprintf('<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#0f766e" stroke-width="2.2"/>', $kancaX, $kancaY + 14, $kancaX, $yukUstY);
        } else {
            $out[] = sprintf('<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#0f766e" stroke-width="2.2"/>', $kancaX, $kancaY + 14, $kancaX - $sapanGen, $yukUstY);
            $out[] = sprintf('<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#0f766e" stroke-width="2.2"/>', $kancaX, $kancaY + 14, $kancaX + $sapanGen, $yukUstY);
            if ($kolSayisi >= 3 || $sepetCizilsin) {
                $out[] = sprintf('<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#0f766e" stroke-width="1.6" stroke-dasharray="3,2"/>', $kancaX, $kancaY + 14, $kancaX - (int) round($sapanGen * 0.42), $yukUstY);
            }
            if ($kolSayisi >= 4 || $sepetCizilsin) {
                $out[] = sprintf('<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#0f766e" stroke-width="1.6" stroke-dasharray="3,2"/>', $kancaX, $kancaY + 14, $kancaX + (int) round($sapanGen * 0.42), $yukUstY);
            }
        }

        if ($sepetCizilsin) {
            self::cizPersonelSepeti($out, $kancaX, $yukY + 46, true, $renk, $yukMetin, $kapMetin);

            return;
        }

        // Keskin kenar işaretliyse sapan temas köşelerine koruyucu turuncu ped çiz
        if ($keskinKenar) {
            $out[] = sprintf('<rect x="%d" y="%d" width="9" height="6" rx="1" fill="#f59e0b" stroke="#92400e" stroke-width="1"/>', $kancaX - $sapanGen - 4, $yukUstY - 3);
            $out[] = sprintf('<rect x="%d" y="%d" width="9" height="6" rx="1" fill="#f59e0b" stroke="#92400e" stroke-width="1"/>', $kancaX + $sapanGen - 5, $yukUstY - 3);
        }

        $altEtiketY = match ($yukSekli) {
            'celik_kiris_makas' => self::cizYukCelikKirisMakas($out, $kancaX, $yukUstY, $renk, $yukMetin, $kapMetin),
            'silindir_boru_tank' => self::cizYukSilindirBoruTank($out, $kancaX, $yukUstY, $renk, $yukMetin, $kapMetin),
            'panel_levha' => self::cizYukPanelLevha($out, $kancaX, $yukUstY, $renk, $yukMetin, $kapMetin),
            'duzensiz_ozel' => self::cizYukDuzensizOzel($out, $kancaX, $yukUstY, $renk, $yukMetin, $kapMetin),
            default => self::cizYukKutuStandart($out, $kancaX, $yukUstY, $renk, $yukMetin, $kapMetin),
        };

        // Ağırlık Merkezi (COG) sembolü — üst kenar hizasında net okunur
        self::cizCogIsaretcisi($out, $kancaX, $yukUstY + 1, $cogDurumu);

        // Yük boyut etiketi (U × G × Y) — varsa küçük beyaz kapsülde göster
        if ($boyutEtiketi !== null) {
            $out[] = sprintf('<rect x="%d" y="%d" width="98" height="13" rx="2.5" fill="#ffffff" stroke="#64748b" stroke-width="0.8"/>', $kancaX - 49, $altEtiketY + 2);
            $out[] = sprintf('<text x="%d" y="%d" text-anchor="middle" font-family="DejaVu Sans, Arial, sans-serif" font-size="7.5" font-weight="bold" fill="#334155">%s</text>', $kancaX, $altEtiketY + 11, self::esc($boyutEtiketi));
        }
    }

    /** @param array<int, string> $out */
    private static function cizYukKutuStandart(array &$out, int $cx, int $y0, string $renk, string $yukMetin, string $kapMetin): int
    {
        $w = 82;
        $h = 34;
        $out[] = sprintf('<rect x="%d" y="%d" width="%d" height="%d" rx="4" fill="%s" fill-opacity="0.16" stroke="%s" stroke-width="2"/>', $cx - ($w / 2), $y0, $w, $h, $renk, $renk);
        // Köşe kaldırma kulakları
        $out[] = sprintf('<circle cx="%d" cy="%d" r="2.5" fill="#334155"/>', $cx - 30, $y0);
        $out[] = sprintf('<circle cx="%d" cy="%d" r="2.5" fill="#334155"/>', $cx + 30, $y0);
        $out[] = sprintf('<text x="%d" y="%d" text-anchor="middle" font-family="DejaVu Sans, Arial, sans-serif" font-size="10.5" font-weight="bold" fill="#0f172a">%s</text>', $cx, $y0 + 16, self::esc($yukMetin));
        $out[] = sprintf('<text x="%d" y="%d" text-anchor="middle" font-family="DejaVu Sans, Arial, sans-serif" font-size="8" fill="#475569">Kap: %s</text>', $cx, $y0 + 28, self::esc($kapMetin));

        return $y0 + $h;
    }

    /** Çelik Kiriş / I-Profil / Çatı Makası (çapraz kafes kiriş). @param array<int, string> $out */
    private static function cizYukCelikKirisMakas(array &$out, int $cx, int $y0, string $renk, string $yukMetin, string $kapMetin): int
    {
        $w = 118;
        $h = 28;
        $x0 = $cx - (int) ($w / 2);
        // Üst & alt çelik başlıklar (I-profil flanşları)
        $out[] = sprintf('<rect x="%d" y="%d" width="%d" height="5" fill="#334155" stroke="%s" stroke-width="1"/>', $x0, $y0, $w, $renk);
        $out[] = sprintf('<rect x="%d" y="%d" width="%d" height="5" fill="#334155" stroke="%s" stroke-width="1"/>', $x0, $y0 + $h - 5, $w, $renk);
        // Kafes gövde & çapraz diyagonaller
        $out[] = sprintf('<rect x="%d" y="%d" width="%d" height="%d" fill="%s" fill-opacity="0.12" stroke="%s" stroke-width="1.2"/>', $x0 + 2, $y0 + 5, $w - 4, $h - 10, $renk, $renk);
        for ($i = 0; $i < 6; $i++) {
            $ax = $x0 + 4 + ($i * 18);
            $bx = $ax + 18;
            $out[] = sprintf('<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#475569" stroke-width="1.2"/>', $ax, $y0 + 5, $bx, $y0 + $h - 5);
            $out[] = sprintf('<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#475569" stroke-width="1.2"/>', $bx, $y0 + 5, $ax, $y0 + $h - 5);
        }
        $out[] = sprintf('<rect x="%d" y="%d" width="70" height="14" rx="2" fill="#ffffff" fill-opacity="0.9"/>', $cx - 35, $y0 + 7);
        $out[] = sprintf('<text x="%d" y="%d" text-anchor="middle" font-family="DejaVu Sans, Arial, sans-serif" font-size="8.5" font-weight="bold" fill="#0f172a">%s / %s</text>', $cx, $y0 + 17, self::esc($yukMetin), self::esc($kapMetin));

        return $y0 + $h;
    }

    /** Silindirik Yük / Boru / Tank (yatay silindir + bomba uç kapaklar). @param array<int, string> $out */
    private static function cizYukSilindirBoruTank(array &$out, int $cx, int $y0, string $renk, string $yukMetin, string $kapMetin): int
    {
        $w = 104;
        $h = 32;
        $x0 = $cx - (int) ($w / 2);
        $cy = $y0 + (int) ($h / 2);
        // Gövde + bombe uç kapaklar
        $out[] = sprintf('<rect x="%d" y="%d" width="%d" height="%d" rx="14" fill="%s" fill-opacity="0.16" stroke="%s" stroke-width="2"/>', $x0, $y0, $w, $h, $renk, $renk);
        $out[] = sprintf('<ellipse cx="%d" cy="%d" rx="8" ry="%d" fill="#ffffff" fill-opacity="0.35" stroke="%s" stroke-width="1.3"/>', $x0 + 11, $cy, (int) ($h / 2) - 1, $renk);
        $out[] = sprintf('<ellipse cx="%d" cy="%d" rx="8" ry="%d" fill="%s" fill-opacity="0.1" stroke="%s" stroke-width="1.3"/>', $x0 + $w - 11, $cy, (int) ($h / 2) - 1, $renk, $renk);
        // Sapan kuşak bantları
        $out[] = sprintf('<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#0f766e" stroke-width="2.2"/>', $cx - 34, $y0, $cx - 34, $y0 + $h);
        $out[] = sprintf('<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#0f766e" stroke-width="2.2"/>', $cx + 34, $y0, $cx + 34, $y0 + $h);
        $out[] = sprintf('<text x="%d" y="%d" text-anchor="middle" font-family="DejaVu Sans, Arial, sans-serif" font-size="9.5" font-weight="bold" fill="#0f172a">%s</text>', $cx, $y0 + 15, self::esc($yukMetin));
        $out[] = sprintf('<text x="%d" y="%d" text-anchor="middle" font-family="DejaVu Sans, Arial, sans-serif" font-size="7.8" fill="#475569">Kap: %s</text>', $cx, $y0 + 26, self::esc($kapMetin));

        return $y0 + $h;
    }

    /** Sandviç Panel / Sac Levha / Paletli Yük (yatay katmanlı istif). @param array<int, string> $out */
    private static function cizYukPanelLevha(array &$out, int $cx, int $y0, string $renk, string $yukMetin, string $kapMetin): int
    {
        $w = 112;
        $h = 30;
        $x0 = $cx - (int) ($w / 2);
        // 4 katmanlı levha istifi + palet altlığı
        for ($i = 0; $i < 4; $i++) {
            $ly = $y0 + ($i * 6);
            $out[] = sprintf('<rect x="%d" y="%d" width="%d" height="5" fill="%s" fill-opacity="0.18" stroke="%s" stroke-width="1.1"/>', $x0, $ly, $w, $renk, $renk);
        }
        // Alt ahşap palet blokları
        $out[] = sprintf('<rect x="%d" y="%d" width="%d" height="5" fill="#92400e" stroke="#451a03" stroke-width="0.9"/>', $x0 + 4, $y0 + 25, $w - 8);
        $out[] = sprintf('<rect x="%d" y="%d" width="74" height="14" rx="2" fill="#ffffff" fill-opacity="0.92"/>', $cx - 37, $y0 + 6);
        $out[] = sprintf('<text x="%d" y="%d" text-anchor="middle" font-family="DejaVu Sans, Arial, sans-serif" font-size="8.5" font-weight="bold" fill="#0f172a">%s / %s</text>', $cx, $y0 + 16, self::esc($yukMetin), self::esc($kapMetin));

        return $y0 + $h;
    }

    /** Düzensiz / Özel Şekil (asimetrik çokgen + kesikli zarf). @param array<int, string> $out */
    private static function cizYukDuzensizOzel(array &$out, int $cx, int $y0, string $renk, string $yukMetin, string $kapMetin): int
    {
        $h = 34;
        $pts = sprintf(
            '%d,%d %d,%d %d,%d %d,%d %d,%d',
            $cx - 42, $y0 + 6,
            $cx - 10, $y0,
            $cx + 44, $y0 + 4,
            $cx + 36, $y0 + $h,
            $cx - 38, $y0 + $h - 2
        );
        $out[] = sprintf('<rect x="%d" y="%d" width="90" height="%d" fill="none" stroke="#94a3b8" stroke-width="0.9" stroke-dasharray="3,2"/>', $cx - 45, $y0, $h);
        $out[] = sprintf('<polygon points="%s" fill="%s" fill-opacity="0.18" stroke="%s" stroke-width="2"/>', $pts, $renk, $renk);
        $out[] = sprintf('<text x="%d" y="%d" text-anchor="middle" font-family="DejaVu Sans, Arial, sans-serif" font-size="10" font-weight="bold" fill="#0f172a">%s</text>', $cx, $y0 + 17, self::esc($yukMetin));
        $out[] = sprintf('<text x="%d" y="%d" text-anchor="middle" font-family="DejaVu Sans, Arial, sans-serif" font-size="7.8" fill="#475569">Özel · %s</text>', $cx, $y0 + 28, self::esc($kapMetin));

        return $y0 + $h;
    }

    /**
     * Mobil Vinç / Teleskopik.
     *
     * @param  array<int, string>  $out
     * @return array{cizAsiliYuk: bool, pivotX: int, kancaX: int, tipY: int, yukY: int}
     */
    private static function cizMobilVinc(array &$out, int $zeminY, float $bom, float $aci, bool $asiliSepet, bool $pdfUyumlu): array
    {
        $pivotX = 165;
        $pivotY = 194;
        $aciRad = deg2rad(max(22.0, min(78.0, $aci)));
        $bomPx = 215.0;
        $tipX = (int) round(min(525, $pivotX + cos($aciRad) * $bomPx * 1.45));
        $tipY = (int) round(max(54, $pivotY - sin($aciRad) * $bomPx * 0.72));
        $yukY = $asiliSepet ? 174 : 178;

        $out[] = sprintf('<rect x="74" y="%d" width="30" height="7" fill="#334155"/>', $zeminY - 7);
        $out[] = sprintf('<rect x="218" y="%d" width="30" height="7" fill="#334155"/>', $zeminY - 7);
        $out[] = sprintf('<line x1="89" y1="214" x2="89" y2="%d" stroke="#475569" stroke-width="5"/>', $zeminY - 7);
        $out[] = sprintf('<line x1="233" y1="214" x2="233" y2="%d" stroke="#475569" stroke-width="5"/>', $zeminY - 7);
        $out[] = '<rect x="92" y="206" width="138" height="20" rx="3" fill="#1e293b"/>';
        $out[] = '<rect x="192" y="184" width="36" height="22" rx="3" fill="#eab308" stroke="#854d0e" stroke-width="1.5"/>';
        $out[] = '<rect x="202" y="189" width="20" height="10" rx="1" fill="#bae6fd"/>';
        $out[] = '<rect x="128" y="182" width="54" height="24" rx="3" fill="#facc15" stroke="#854d0e" stroke-width="1.5"/>';
        $out[] = '<circle cx="114" cy="230" r="11" fill="#0f172a" stroke="#94a3b8" stroke-width="2"/>';
        $out[] = '<circle cx="152" cy="230" r="11" fill="#0f172a" stroke="#94a3b8" stroke-width="2"/>';
        $out[] = '<circle cx="208" cy="230" r="11" fill="#0f172a" stroke="#94a3b8" stroke-width="2"/>';

        $out[] = sprintf('<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#854d0e" stroke-width="13" stroke-linecap="round"/>', $pivotX, $pivotY, $tipX, $tipY);
        $out[] = sprintf('<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#facc15" stroke-width="9" stroke-linecap="round"/>', $pivotX, $pivotY, $tipX, $tipY);
        $out[] = sprintf('<circle cx="%d" cy="%d" r="6" fill="#1e293b"/>', $pivotX, $pivotY);
        $out[] = sprintf('<circle cx="%d" cy="%d" r="5" fill="#1e293b"/>', $tipX, $tipY);

        $midX = (int) round(($pivotX + $tipX) / 2) - 78;
        $midY = (int) round(($pivotY + $tipY) / 2) - 24;
        $bomStr = number_format($bom, 1, ',', '.');
        $bomEtiket = $pdfUyumlu ? sprintf('L = %s m (%.0f°)', $bomStr, $aci) : sprintf('L = %s m (α ≈ %.0f°)', $bomStr, $aci);
        $out[] = sprintf('<text x="%d" y="%d" font-family="DejaVu Sans, Arial, sans-serif" font-size="10" font-weight="bold" fill="#0f294a">%s</text>', $midX, $midY, self::esc($bomEtiket));
        $out[] = sprintf('<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#334155" stroke-width="2.5"/>', $tipX, $tipY + 5, $tipX, $yukY - 34);

        return ['cizAsiliYuk' => true, 'pivotX' => $pivotX, 'kancaX' => $tipX, 'tipY' => $tipY, 'yukY' => $yukY];
    }

    /**
     * Kamyon Üstü Hiyap Vinç (mafsallı knuckle bom + kamyon kasası).
     *
     * @param  array<int, string>  $out
     * @return array{cizAsiliYuk: bool, pivotX: int, kancaX: int, tipY: int, yukY: int}
     */
    private static function cizHiyapVinc(array &$out, int $zeminY, float $bom, float $aci, bool $asiliSepet, bool $pdfUyumlu): array
    {
        $pivotX = 186;
        $pivotY = 188;
        $eklemX = 285;
        $eklemY = 104;
        $tipX = (int) round(min(505, max(350, $eklemX + 135)));
        $tipY = 74;
        $yukY = $asiliSepet ? 174 : 178;

        // Kamyon şasi, kasa ve kabin + denge ayakları
        $out[] = sprintf('<rect x="158" y="%d" width="28" height="7" fill="#334155"/>', $zeminY - 7);
        $out[] = sprintf('<line x1="172" y1="214" x2="172" y2="%d" stroke="#475569" stroke-width="5"/>', $zeminY - 7);
        $out[] = '<rect x="74" y="198" width="110" height="16" rx="2" fill="#e2e8f0" stroke="#475569" stroke-width="1.5"/>';
        $out[] = '<rect x="74" y="212" width="166" height="14" rx="2" fill="#1e293b"/>';
        $out[] = '<rect x="200" y="178" width="42" height="34" rx="3" fill="#2563eb" stroke="#1e3a8a" stroke-width="1.5"/>';
        $out[] = '<rect x="216" y="184" width="20" height="12" rx="1" fill="#dbeafe"/>';
        $out[] = '<circle cx="104" cy="230" r="11" fill="#0f172a" stroke="#94a3b8" stroke-width="2"/>';
        $out[] = '<circle cx="136" cy="230" r="11" fill="#0f172a" stroke="#94a3b8" stroke-width="2"/>';
        $out[] = '<circle cx="218" cy="230" r="11" fill="#0f172a" stroke="#94a3b8" stroke-width="2"/>';

        // Kırmızı mafsallı hiyap kulesi & 2 kademeli bom
        $out[] = '<rect x="180" y="184" width="14" height="28" fill="#dc2626" stroke="#7f1d1d" stroke-width="1.2"/>';
        $out[] = sprintf('<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#7f1d1d" stroke-width="12" stroke-linecap="round"/>', $pivotX, $pivotY, $eklemX, $eklemY);
        $out[] = sprintf('<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#ef4444" stroke-width="8" stroke-linecap="round"/>', $pivotX, $pivotY, $eklemX, $eklemY);
        $out[] = sprintf('<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#7f1d1d" stroke-width="10" stroke-linecap="round"/>', $eklemX, $eklemY, $tipX, $tipY);
        $out[] = sprintf('<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#f97316" stroke-width="6" stroke-linecap="round"/>', $eklemX, $eklemY, $tipX, $tipY);
        $out[] = sprintf('<circle cx="%d" cy="%d" r="6" fill="#1e293b"/>', $eklemX, $eklemY);
        $out[] = sprintf('<circle cx="%d" cy="%d" r="4.5" fill="#1e293b"/>', $tipX, $tipY);

        $bomStr = number_format($bom, 1, ',', '.');
        $out[] = sprintf('<text x="276" y="70" font-family="DejaVu Sans, Arial, sans-serif" font-size="9.5" font-weight="bold" fill="#0f294a">Hiyap L = %s m</text>', self::esc($bomStr));
        $out[] = sprintf('<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#334155" stroke-width="2.5"/>', $tipX, $tipY + 5, $tipX, $yukY - 34);

        return ['cizAsiliYuk' => true, 'pivotX' => $pivotX, 'kancaX' => $tipX, 'tipY' => $tipY, 'yukY' => $yukY];
    }

    /**
     * Paletli Vinç (Crawler tracks + kafes/lattice çelik bom).
     *
     * @param  array<int, string>  $out
     * @return array{cizAsiliYuk: bool, pivotX: int, kancaX: int, tipY: int, yukY: int}
     */
    private static function cizPaletliVinc(array &$out, int $zeminY, float $bom, float $aci, bool $asiliSepet, bool $pdfUyumlu): array
    {
        $pivotX = 180;
        $pivotY = 192;
        $aciRad = deg2rad(max(26.0, min(78.0, $aci)));
        $bomPx = 220.0;
        $tipX = (int) round(min(525, $pivotX + cos($aciRad) * $bomPx * 1.4));
        $tipY = (int) round(max(52, $pivotY - sin($aciRad) * $bomPx * 0.72));
        $yukY = $asiliSepet ? 174 : 178;

        // Paletli alt yürüyüş takımı (crawler)
        $out[] = sprintf('<rect x="86" y="%d" width="150" height="22" rx="11" fill="#1e293b" stroke="#0f172a" stroke-width="2"/>', $zeminY - 22);
        for ($rx = 102; $rx <= 220; $rx += 24) {
            $out[] = sprintf('<circle cx="%d" cy="%d" r="6" fill="#475569" stroke="#94a3b8" stroke-width="1.5"/>', $rx, $zeminY - 11);
        }
        // Döner kule + karşı ağırlık + kabin
        $out[] = '<rect x="100" y="182" width="38" height="36" rx="2" fill="#475569" stroke="#1e293b" stroke-width="1.5"/>';
        $out[] = '<rect x="138" y="178" width="66" height="40" rx="3" fill="#eab308" stroke="#854d0e" stroke-width="1.5"/>';
        $out[] = '<rect x="176" y="184" width="22" height="14" rx="1" fill="#bae6fd"/>';

        // Kafes (lattice) bom — iki paralel kiriş + çapraz destekler + gergi halatı
        $dx = $tipX - $pivotX;
        $dy = $tipY - $pivotY;
        $len = max(1.0, hypot($dx, $dy));
        $nx = -$dy / $len * 7.0;
        $ny = $dx / $len * 7.0;

        $out[] = sprintf('<line x1="%.1f" y1="%.1f" x2="%.1f" y2="%.1f" stroke="#854d0e" stroke-width="2.8"/>', $pivotX + $nx, $pivotY + $ny, $tipX + $nx, $tipY + $ny);
        $out[] = sprintf('<line x1="%.1f" y1="%.1f" x2="%.1f" y2="%.1f" stroke="#854d0e" stroke-width="2.8"/>', $pivotX - $nx, $pivotY - $ny, $tipX - $nx, $tipY - $ny);
        $adimSayi = 9;
        for ($i = 0; $i < $adimSayi; $i++) {
            $t1 = $i / $adimSayi;
            $t2 = ($i + 1) / $adimSayi;
            $ax = $pivotX + $dx * $t1;
            $ay = $pivotY + $dy * $t1;
            $bx = $pivotX + $dx * $t2;
            $by = $pivotY + $dy * $t2;
            $out[] = sprintf('<line x1="%.1f" y1="%.1f" x2="%.1f" y2="%.1f" stroke="#ca8a04" stroke-width="1.5"/>', $ax + $nx, $ay + $ny, $bx - $nx, $by - $ny);
            $out[] = sprintf('<line x1="%.1f" y1="%.1f" x2="%.1f" y2="%.1f" stroke="#ca8a04" stroke-width="1.5"/>', $ax - $nx, $ay - $ny, $bx + $nx, $by + $ny);
        }
        // Gergi A-çerçevesi & halatı
        $out[] = sprintf('<line x1="126" y1="182" x2="144" y2="148" stroke="#334155" stroke-width="3"/>');
        $out[] = sprintf('<line x1="144" y1="148" x2="%d" y2="%d" stroke="#334155" stroke-width="1.5" stroke-dasharray="5,3"/>', $tipX, $tipY);

        $midX = (int) round(($pivotX + $tipX) / 2) - 82;
        $midY = (int) round(($pivotY + $tipY) / 2) - 24;
        $bomStr = number_format($bom, 1, ',', '.');
        $bomEtiket = $pdfUyumlu ? sprintf('Kafes L = %s m (%.0f°)', $bomStr, $aci) : sprintf('Kafes Bom L = %s m (α ≈ %.0f°)', $bomStr, $aci);
        $out[] = sprintf('<text x="%d" y="%d" font-family="DejaVu Sans, Arial, sans-serif" font-size="9.5" font-weight="bold" fill="#0f294a">%s</text>', $midX, $midY, self::esc($bomEtiket));
        $out[] = sprintf('<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#334155" stroke-width="2.5"/>', $tipX, $tipY + 5, $tipX, $yukY - 34);

        return ['cizAsiliYuk' => true, 'pivotX' => $pivotX, 'kancaX' => $tipX, 'tipY' => $tipY, 'yukY' => $yukY];
    }

    /**
     * Kule Vinç.
     *
     * @param  array<int, string>  $out
     * @return array{cizAsiliYuk: bool, pivotX: int, kancaX: int, tipY: int, yukY: int}
     */
    private static function cizKuleVinc(array &$out, int $zeminY, float $yaricap, bool $asiliSepet): array
    {
        $pivotX = 165;
        $tipY = 66;
        $tipX = (int) round(min(525, max(320, $pivotX + 180 + min(170, $yaricap * 6))));
        $yukY = $asiliSepet ? 174 : 176;

        $out[] = sprintf('<rect x="%d" y="%d" width="24" height="%d" fill="#facc15" stroke="#854d0e" stroke-width="1.5"/>', $pivotX - 12, $tipY, $zeminY - $tipY);
        for ($ky = $tipY + 16; $ky < $zeminY - 12; $ky += 22) {
            $out[] = sprintf('<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#854d0e" stroke-width="1.2"/>', $pivotX - 12, $ky, $pivotX + 12, $ky + 16);
            $out[] = sprintf('<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#854d0e" stroke-width="1.2"/>', $pivotX + 12, $ky, $pivotX - 12, $ky + 16);
        }
        $out[] = sprintf('<rect x="80" y="%d" width="%d" height="14" fill="#eab308" stroke="#854d0e" stroke-width="1.5"/>', $tipY, ($tipX + 45) - 80);
        $out[] = sprintf('<rect x="84" y="%d" width="38" height="20" fill="#475569"/>', $tipY + 14);
        $out[] = sprintf('<polygon points="%d,%d %d,%d %d,%d" fill="none" stroke="#854d0e" stroke-width="1.8"/>', $pivotX, $tipY - 26, 95, $tipY, $tipX, $tipY);
        $out[] = sprintf('<rect x="%d" y="%d" width="26" height="12" fill="#1e293b"/>', $tipX - 13, $tipY + 10);
        $out[] = sprintf('<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#334155" stroke-width="2.5"/>', $tipX, $tipY + 22, $tipX, $yukY - 34);

        return ['cizAsiliYuk' => true, 'pivotX' => $pivotX, 'kancaX' => $tipX, 'tipY' => $tipY, 'yukY' => $yukY];
    }

    /**
     * Köprülü / Tavan Vinci.
     *
     * @param  array<int, string>  $out
     * @return array{cizAsiliYuk: bool, pivotX: int, kancaX: int, tipY: int, yukY: int}
     */
    private static function cizKopruluTavan(array &$out, int $zeminY, bool $asiliSepet): array
    {
        $kancaX = 420;
        $kiriY = 74;
        $yukY = $asiliSepet ? 174 : 178;

        $out[] = sprintf('<rect x="82" y="%d" width="16" height="%d" fill="#64748b" stroke="#334155" stroke-width="1.5"/>', $kiriY, $zeminY - $kiriY);
        $out[] = sprintf('<rect x="598" y="%d" width="16" height="%d" fill="#64748b" stroke="#334155" stroke-width="1.5"/>', $kiriY, $zeminY - $kiriY);
        $out[] = sprintf('<rect x="74" y="%d" width="548" height="18" rx="2" fill="#eab308" stroke="#854d0e" stroke-width="1.5"/>', $kiriY - 6);
        $out[] = sprintf('<rect x="%d" y="%d" width="56" height="22" rx="3" fill="#1e293b"/>', $kancaX - 28, $kiriY - 12);
        $out[] = sprintf('<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#334155" stroke-width="2.5"/>', $kancaX, $kiriY + 10, $kancaX, $yukY - 34);

        return ['cizAsiliYuk' => true, 'pivotX' => 98, 'kancaX' => $kancaX, 'tipY' => $kiriY + 10, 'yukY' => $yukY];
    }

    /**
     * Sepetli Vinç (Araç Üstü Platform).
     *
     * @param  array<int, string>  $out
     * @return array{cizAsiliYuk: bool, pivotX: int, kancaX: int, tipY: int, yukY: int}
     */
    private static function cizSepetliVinc(array &$out, int $zeminY, float $aci, string $renk, string $yukMetin, string $kapMetin): array
    {
        $pivotX = 165;
        $pivotY = 194;
        $aciRad = deg2rad(max(24.0, min(74.0, $aci)));
        $tipX = (int) round(min(485, $pivotX + cos($aciRad) * 275.0));
        $tipY = (int) round(max(68, $pivotY - sin($aciRad) * 145.0));
        $kancaX = $tipX + 20;

        $out[] = sprintf('<rect x="74" y="%d" width="30" height="7" fill="#334155"/>', $zeminY - 7);
        $out[] = sprintf('<rect x="218" y="%d" width="30" height="7" fill="#334155"/>', $zeminY - 7);
        $out[] = sprintf('<line x1="89" y1="214" x2="89" y2="%d" stroke="#475569" stroke-width="5"/>', $zeminY - 7);
        $out[] = sprintf('<line x1="233" y1="214" x2="233" y2="%d" stroke="#475569" stroke-width="5"/>', $zeminY - 7);
        $out[] = '<rect x="92" y="206" width="138" height="20" rx="3" fill="#1e293b"/>';
        $out[] = '<rect x="192" y="184" width="36" height="22" rx="3" fill="#0284c7" stroke="#0c4a6e" stroke-width="1.5"/>';
        $out[] = '<rect x="202" y="189" width="20" height="10" rx="1" fill="#bae6fd"/>';
        $out[] = '<rect x="130" y="186" width="50" height="20" rx="3" fill="#0ea5e9" stroke="#0c4a6e" stroke-width="1.5"/>';
        $out[] = '<circle cx="114" cy="230" r="11" fill="#0f172a" stroke="#94a3b8" stroke-width="2"/>';
        $out[] = '<circle cx="208" cy="230" r="11" fill="#0f172a" stroke="#94a3b8" stroke-width="2"/>';
        $out[] = sprintf('<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#0c4a6e" stroke-width="12" stroke-linecap="round"/>', $pivotX, $pivotY, $tipX, $tipY);
        $out[] = sprintf('<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#38bdf8" stroke-width="8" stroke-linecap="round"/>', $pivotX, $pivotY, $tipX, $tipY);
        $out[] = sprintf('<circle cx="%d" cy="%d" r="6" fill="#1e293b"/>', $pivotX, $pivotY);
        self::cizPersonelSepeti($out, $kancaX, $tipY + 12, false, $renk, $yukMetin, $kapMetin);

        return ['cizAsiliYuk' => false, 'pivotX' => $pivotX, 'kancaX' => $kancaX, 'tipY' => $tipY, 'yukY' => $tipY + 12];
    }

    /**
     * Eklemli / Teleskopik Manlift (MEWP).
     *
     * @param  array<int, string>  $out
     * @return array{cizAsiliYuk: bool, pivotX: int, kancaX: int, tipY: int, yukY: int}
     */
    private static function cizEklemliManlift(array &$out, int $zeminY, float $yaricap, string $renk, string $yukMetin, string $kapMetin): array
    {
        $pivotX = 175;
        $pivotY = 204;
        $eklemX = 275;
        $eklemY = 128;
        $tipX = (int) round(min(495, max(350, $pivotX + 185 + min(130, $yaricap * 10))));
        $tipY = 86;
        $kancaX = $tipX + 22;

        $out[] = '<rect x="115" y="206" width="112" height="22" rx="4" fill="#ea580c" stroke="#9a3412" stroke-width="1.5"/>';
        $out[] = '<rect x="132" y="192" width="58" height="16" rx="3" fill="#1e293b"/>';
        $out[] = '<circle cx="136" cy="231" r="11" fill="#0f172a" stroke="#94a3b8" stroke-width="2"/>';
        $out[] = '<circle cx="206" cy="231" r="11" fill="#0f172a" stroke="#94a3b8" stroke-width="2"/>';
        $out[] = sprintf('<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#9a3412" stroke-width="11" stroke-linecap="round"/>', $pivotX, $pivotY, $eklemX, $eklemY);
        $out[] = sprintf('<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#fb923c" stroke-width="7" stroke-linecap="round"/>', $pivotX, $pivotY, $eklemX, $eklemY);
        $out[] = sprintf('<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#9a3412" stroke-width="10" stroke-linecap="round"/>', $eklemX, $eklemY, $tipX, $tipY);
        $out[] = sprintf('<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#fb923c" stroke-width="6" stroke-linecap="round"/>', $eklemX, $eklemY, $tipX, $tipY);
        $out[] = sprintf('<circle cx="%d" cy="%d" r="6" fill="#1e293b"/>', $eklemX, $eklemY);
        $out[] = sprintf('<circle cx="%d" cy="%d" r="5" fill="#1e293b"/>', $tipX, $tipY);
        self::cizPersonelSepeti($out, $kancaX, $tipY + 12, false, $renk, $yukMetin, $kapMetin);

        return ['cizAsiliYuk' => false, 'pivotX' => $pivotX, 'kancaX' => $kancaX, 'tipY' => $tipY, 'yukY' => $tipY + 12];
    }

    /**
     * Makaslı Platform (Scissor Lift).
     *
     * @param  array<int, string>  $out
     * @return array{cizAsiliYuk: bool, pivotX: int, kancaX: int, tipY: int, yukY: int}
     */
    private static function cizMakasliPlatform(array &$out, int $zeminY, string $renk, string $yukMetin, string $kapMetin): array
    {
        $cx = 340;
        $platAltY = 104;
        $tabanY = $zeminY - 22;

        $out[] = sprintf('<rect x="%d" y="%d" width="124" height="16" rx="3" fill="#1e293b"/>', $cx - 62, $tabanY);
        $out[] = sprintf('<circle cx="%d" cy="%d" r="9" fill="#0f172a" stroke="#94a3b8" stroke-width="2"/>', $cx - 42, $zeminY - 9);
        $out[] = sprintf('<circle cx="%d" cy="%d" r="9" fill="#0f172a" stroke="#94a3b8" stroke-width="2"/>', $cx + 42, $zeminY - 9);
        $kademeler = 3;
        $adim = (int) round(($tabanY - $platAltY) / $kademeler);
        for ($i = 0; $i < $kademeler; $i++) {
            $yAlt = $tabanY - ($i * $adim);
            $yUst = $yAlt - $adim;
            $out[] = sprintf('<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#b45309" stroke-width="5" stroke-linecap="round"/>', $cx - 46, $yAlt, $cx + 46, $yUst);
            $out[] = sprintf('<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#eab308" stroke-width="5" stroke-linecap="round"/>', $cx + 46, $yAlt, $cx - 46, $yUst);
            $out[] = sprintf('<circle cx="%d" cy="%d" r="3.5" fill="#1e293b"/>', $cx, (int) round(($yAlt + $yUst) / 2));
        }
        self::cizPersonelSepeti($out, $cx, $platAltY, false, $renk, $yukMetin, $kapMetin);

        return ['cizAsiliYuk' => false, 'pivotX' => $cx - 62, 'kancaX' => $cx + 62, 'tipY' => $platAltY - 40, 'yukY' => $platAltY];
    }
}
