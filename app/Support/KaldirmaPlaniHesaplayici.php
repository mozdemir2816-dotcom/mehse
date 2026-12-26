<?php

namespace App\Support;

/**
 * Tek vinçli kaldırma planı (Lifting Plan) hesaplama ve emniyet kontrol motoru.
 *
 * - Doluluk oranı eşikleri: <= %75 yeşil (standart), %75,1–%85 sarı (kritik),
 *   > %85 kırmızı (yüksek risk), > %100 kesin kaldırma yasağı (onaylanamaz).
 * - Sapan açı çarpanları: EN 818-4 / EN 1492 / EN 13414 simetrik yük tablosu.
 */
class KaldirmaPlaniHesaplayici
{
    public const ESIK_STANDART = 75.0;

    public const ESIK_KRITIK = 85.0;

    public const ESIK_YASAK = 100.0;

    public const RUZGAR_DIKKAT_MS = 10.0;

    public const RUZGAR_DURDUR_MS = 14.0;

    /**
     * Sapan açı ve kol sayısına göre mod katsayısı (EN 818 / EN 1492 / EN 13414).
     * 4 kollu sapanlarda dahi 3 kol taşıyıcı kabul edilir (M = 2.1 / 1.5).
     */
    public static function sapanKatsayisi(int $kolSayisi, float $aciDerece): float
    {
        if ($kolSayisi <= 1) {
            return 1.0;
        }

        if ($aciDerece > 60.0) {
            return 0.0;
        }

        if ($kolSayisi === 2) {
            return $aciDerece <= 45.0 ? 1.4 : 1.0;
        }

        // 3 veya 4 kol
        return $aciDerece <= 45.0 ? 2.1 : 1.5;
    }

    /**
     * Kaldırma planının tüm sayısal hesaplarını, risk seviyesini ve emniyet uyarılarını üretir.
     *
     * @param  array<string, mixed>  $veri
     * @return array{
     *     yuk_agirligi_kg: float,
     *     dara_agirligi_kg: float,
     *     toplam_yuk_kg: float,
     *     vinc_kapasitesi_kg: float,
     *     doluluk_orani: float,
     *     risk_seviyesi: 'yesil'|'sari'|'kirmizi',
     *     risk_etiketi: string,
     *     kaldirma_sinifi: 'standart'|'kritik',
     *     kaldirma_yasak: bool,
     *     bom_acisi_derece: ?float,
     *     sapan: array<string, mixed>,
     *     uyarilar: array<int, array{seviye: 'kirmizi'|'sari', mesaj: string}>
     * }
     */
    public static function hesapla(array $veri): array
    {
        $netYuk = max(0.0, (float) ($veri['yuk_agirligi_kg'] ?? 0));
        $dara = max(0.0, (float) ($veri['dara_agirligi_kg'] ?? 0));
        $toplamYuk = round($netYuk + $dara, 2);
        $vincKapasitesi = max(0.0, (float) ($veri['vinc_kapasitesi_kg'] ?? 0));

        $doluluk = $vincKapasitesi > 0.0
            ? round(($toplamYuk / $vincKapasitesi) * 100, 1)
            : ($toplamYuk > 0.0 ? 999.9 : 0.0);

        $kaldirmaYasak = $doluluk > self::ESIK_YASAK || ($toplamYuk > 0.0 && $vincKapasitesi <= 0.0);

        $riskSeviyesi = match (true) {
            $doluluk > self::ESIK_KRITIK => 'kirmizi',
            $doluluk > self::ESIK_STANDART => 'sari',
            default => 'yesil',
        };

        $riskEtiketi = match (true) {
            $kaldirmaYasak => 'Kaldırma Yapılamaz (Kapasite Aşımı > %100)',
            $riskSeviyesi === 'kirmizi' => 'Yüksek Risk (> %85 — Mühendislik Onayı / Daha Büyük Vinç Gerekli)',
            $riskSeviyesi === 'sari' => 'Kritik Kaldırma (%75–%85 — İlave Gözetim ve Onay Gerekir)',
            default => 'Standart / Güvenli Kaldırma (≤ %75)',
        };

        $kaldirmaSinifi = $doluluk > self::ESIK_STANDART ? 'kritik' : 'standart';

        // Bom açısı: elle girilmemişse ve bomlu vinçse R / L oranından hesapla
        $vincTipi = (string) ($veri['vinc_tipi'] ?? 'mobil');
        $yaricap = max(0.0, (float) ($veri['calisma_yaricapi_m'] ?? 0));
        $bomUzunlugu = max(0.0, (float) ($veri['bom_uzunlugu_m'] ?? 0));
        $bomAcisi = isset($veri['bom_acisi_derece']) && $veri['bom_acisi_derece'] !== '' && $veri['bom_acisi_derece'] !== null
            ? round(max(0.0, min(89.0, (float) $veri['bom_acisi_derece'])), 1)
            : null;

        $uyarilar = [];

        if ($kaldirmaYasak) {
            $uyarilar[] = [
                'seviye' => 'kirmizi',
                'mesaj' => $vincKapasitesi <= 0.0
                    ? 'Vinç kapasitesi girilmediği veya 0 olduğu için kaldırma yapılamaz ve plan onaylanamaz.'
                    : sprintf('Toplam yük (%.1f kg) vinç kapasitesini (%.1f kg) aşıyor (%%%.1f). Kaldırma yapılamaz ve plan onaylanamaz.', $toplamYuk, $vincKapasitesi, $doluluk),
            ];
        } elseif ($riskSeviyesi === 'kirmizi') {
            $uyarilar[] = [
                'seviye' => 'kirmizi',
                'mesaj' => sprintf('Doluluk oranı %%%.1f (> %%85). Daha yüksek kapasiteli vinç seçilmeli veya mühendislik onayı alınmalıdır.', $doluluk),
            ];
        } elseif ($riskSeviyesi === 'sari') {
            $uyarilar[] = [
                'seviye' => 'sari',
                'mesaj' => sprintf('Doluluk oranı %%%.1f (%%75–%%85). Kritik kaldırma sınıfında değerlendirilmeli, zemin/rüzgar teyidi yapılmalıdır.', $doluluk),
            ];
        }

        if (in_array($vincTipi, ['mobil', 'hiyap', 'teleskopik'], true) && $bomUzunlugu > 0.0 && $yaricap > 0.0) {
            if ($yaricap > $bomUzunlugu) {
                $uyarilar[] = [
                    'seviye' => 'kirmizi',
                    'mesaj' => sprintf('Çalışma yarıçapı (%.1f m), bom uzunluğundan (%.1f m) büyük olamaz.', $yaricap, $bomUzunlugu),
                ];
            } elseif ($bomAcisi === null) {
                $bomAcisi = round(rad2deg(acos(min(1.0, $yaricap / $bomUzunlugu))), 1);
            }
        }

        // Sapan / aksesuar açı hesabı
        $s = is_array($veri['sapan_bilgisi'] ?? null) ? $veri['sapan_bilgisi'] : [];
        $kolSayisi = max(1, min(4, (int) ($s['kol_sayisi'] ?? 2)));
        $sapanAcisi = $kolSayisi === 1 ? 0.0 : max(0.0, min(85.0, (float) ($s['sapan_acisi_derece'] ?? 45)));
        $tekKolWll = max(0.0, (float) ($s['tek_kol_wll_kg'] ?? 0));
        $kilitWll = max(0.0, (float) ($s['kilit_mapa_wll_kg'] ?? 0));
        $katsayi = self::sapanKatsayisi($kolSayisi, $sapanAcisi);
        $etkinSapanKapasite = round($tekKolWll * $katsayi, 1);
        $sapanDoluluk = $etkinSapanKapasite > 0.0 ? round(($toplamYuk / $etkinSapanKapasite) * 100, 1) : 0.0;
        $sapanRisk = match (true) {
            $kolSayisi > 1 && $sapanAcisi > 60.0 => 'kirmizi',
            $etkinSapanKapasite > 0.0 && $sapanDoluluk > 100.0 => 'kirmizi',
            $etkinSapanKapasite > 0.0 && $sapanDoluluk > 85.0 => 'sari',
            default => 'yesil',
        };

        if ($kolSayisi > 1 && $sapanAcisi > 60.0) {
            $uyarilar[] = [
                'seviye' => 'kirmizi',
                'mesaj' => sprintf('Sapan düşey açısı %.0f° (> 60°). EN 818 / EN 1492 gereği 60° üzeri sapan açısı güvenli değildir; daha uzun sapan veya travers kullanın.', $sapanAcisi),
            ];
        } elseif ($etkinSapanKapasite > 0.0 && $sapanDoluluk > 100.0) {
            $uyarilar[] = [
                'seviye' => 'kirmizi',
                'mesaj' => sprintf('Sapan etkin kapasitesi (%.1f kg) toplam yük (%.1f kg) için yetersiz (%%%.1f).', $etkinSapanKapasite, $toplamYuk, $sapanDoluluk),
            ];
        } elseif ($etkinSapanKapasite > 0.0 && $sapanDoluluk > 85.0) {
            $uyarilar[] = [
                'seviye' => 'sari',
                'mesaj' => sprintf('Sapan doluluk oranı %%%.1f (> %%85); daha yüksek WLL değerli sapan önerilir.', $sapanDoluluk),
            ];
        }

        // Kilit / mapa WLL kontrolü (kol başına düşen gerilme)
        if ($kilitWll > 0.0 && $katsayi > 0.0 && $toplamYuk > 0.0) {
            $kolBasinaYuk = round($toplamYuk / $katsayi, 1);
            if ($kolBasinaYuk > $kilitWll) {
                $uyarilar[] = [
                    'seviye' => 'kirmizi',
                    'mesaj' => sprintf('Kilit/mapa WLL kapasitesi (%.1f kg), sapan kolu başına düşen yükten (%.1f kg) düşük.', $kilitWll, $kolBasinaYuk),
                ];
            }
        }

        // Vinç periyodik muayene vize uyarısı
        $vizeDurumu = (string) ($veri['vinc_vize_durumu'] ?? '');
        if (in_array($vizeDurumu, ['dolmus', 'uygun_degil'], true)) {
            $uyarilar[] = [
                'seviye' => 'kirmizi',
                'mesaj' => 'Seçili vincin periyodik muayene vizesi dolmuş veya "Uygun Değil" durumunda (Ek-III Md. 2.2). Muayene tamamlanmadan kaldırma yapılmamalıdır.',
            ];
        } elseif ($vizeDurumu === 'yaklasan') {
            $uyarilar[] = [
                'seviye' => 'sari',
                'mesaj' => 'Seçili vincin periyodik muayene vize tarihi yaklaşıyor.',
            ];
        }

        // Saha kontrol listesi (rüzgar hızı & enerji hattı)
        $kl = is_array($veri['kontrol_listesi'] ?? null) ? $veri['kontrol_listesi'] : [];
        $ruzgar = isset($kl['ruzgar_hizi_ms']) && $kl['ruzgar_hizi_ms'] !== '' ? (float) $kl['ruzgar_hizi_ms'] : null;
        if ($ruzgar !== null && $ruzgar > self::RUZGAR_DURDUR_MS) {
            $uyarilar[] = [
                'seviye' => 'kirmizi',
                'mesaj' => sprintf('Rüzgar hızı %.1f m/s (> %.0f m/s). Kaldırma operasyonu durdurulmalıdır.', $ruzgar, self::RUZGAR_DURDUR_MS),
            ];
        } elseif ($ruzgar !== null && $ruzgar > self::RUZGAR_DIKKAT_MS) {
            $uyarilar[] = [
                'seviye' => 'sari',
                'mesaj' => sprintf('Rüzgar hızı %.1f m/s (> %.0f m/s). Geniş yüzeyli yüklerde üretici rüzgar limitleri kontrol edilmelidir.', $ruzgar, self::RUZGAR_DIKKAT_MS),
            ];
        }

        if (($kl['enerji_hatti'] ?? null) === 'uygun_degil') {
            $uyarilar[] = [
                'seviye' => 'kirmizi',
                'mesaj' => 'Havai enerji hattı emniyet mesafesi sağlanmamış — enerji kesilmeden veya bariyer kurulmadan çalışılamaz.',
            ];
        }

        return [
            'yuk_agirligi_kg' => round($netYuk, 2),
            'dara_agirligi_kg' => round($dara, 2),
            'toplam_yuk_kg' => $toplamYuk,
            'vinc_kapasitesi_kg' => round($vincKapasitesi, 2),
            'doluluk_orani' => $doluluk,
            'risk_seviyesi' => $riskSeviyesi,
            'risk_etiketi' => $riskEtiketi,
            'kaldirma_sinifi' => $kaldirmaSinifi,
            'kaldirma_yasak' => $kaldirmaYasak,
            'bom_acisi_derece' => $bomAcisi,
            'sapan' => [
                'tip' => (string) ($s['tip'] ?? 'polyester_bez'),
                'kol_sayisi' => $kolSayisi,
                'sapan_acisi_derece' => $sapanAcisi,
                'tek_kol_wll_kg' => $tekKolWll,
                'kilit_mapa_wll_kg' => $kilitWll,
                'aci_katsayisi' => $katsayi,
                'etkin_kapasite_kg' => $etkinSapanKapasite,
                'sapan_doluluk_orani' => $sapanDoluluk,
                'sapan_risk' => $sapanRisk,
                'aksesuar_ekipman_id' => ! empty($s['aksesuar_ekipman_id']) ? (int) $s['aksesuar_ekipman_id'] : null,
            ],
            'uyarilar' => $uyarilar,
        ];
    }
}
