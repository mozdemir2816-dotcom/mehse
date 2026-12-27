<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * Tek vinçli kaldırma planı (Lifting Plan) hesaplama ve emniyet kontrol motoru.
 *
 * - Doluluk oranı eşikleri: <= %75 yeşil (standart), %75,1–%85 sarı (kritik),
 *   > %85 kırmızı (yüksek risk), > %100 kesin kaldırma yasağı (onaylanamaz).
 * - Personel Sepeti (Man Basket / F04–F05) aktifse vinç kapasite sınırı <= %50'dir
 *   ve > %50 durumunda onay engellenir; rüzgar durdurma sınırı 7 m/s olur.
 * - Sapan açı çarpanları: EN 818-4 / EN 1492 / EN 13414 simetrik yük tablosu.
 */
class KaldirmaPlaniHesaplayici
{
    public const ESIK_STANDART = 75.0;

    public const ESIK_KRITIK = 85.0;

    public const ESIK_YASAK = 100.0;

    public const ESIK_PERSONEL_SEPETI = 50.0;

    public const RUZGAR_DIKKAT_MS = 10.0;

    public const RUZGAR_DURDUR_MS = 14.0;

    public const RUZGAR_SEPET_DURDUR_MS = 7.0;

    public const RUZGAR_MEWP_DURDUR_MS = 12.5;

    /** Standart EN 1492 / EN 818 tek kol WLL sınıfları (kg). */
    public const STANDART_WLL_SINIFLARI_KG = [1000, 2000, 3000, 4000, 5000, 6000, 8000, 10000, 12000, 15000, 20000];

    /** Alternatif/kısa makine tipi anahtarlarını kanonik anahtara normalize eder. */
    public static function vincTipiNormalize(string $tip): string
    {
        return match ($tip) {
            'mobil_vinc' => 'mobil',
            'hiyap_kamyon_ustu' => 'hiyap',
            'paletli_vinc' => 'paletli',
            'kule_vinc' => 'kule',
            'manlift_platform' => 'eklemli_manlift',
            default => $tip,
        };
    }

    /** Alternatif yük şekli anahtarlarını kanonik anahtara normalize eder. */
    public static function yukSekliNormalize(string $sekil): string
    {
        return match ($sekil) {
            'düzensiz_ozel' => 'duzensiz_ozel',
            default => $sekil,
        };
    }

    /** Sapan doluluğunu <= %85 tutacak bir üst standart tek kol WLL sınıfını önerir (örn. "4 t (4.000 kg)"). */
    public static function onerilenWllSinifi(float $toplamYuk, float $katsayi, float $mevcutTekKolWll): ?string
    {
        if ($toplamYuk <= 0.0 || $katsayi <= 0.0) {
            return null;
        }
        $gerekli = max($mevcutTekKolWll + 1, $toplamYuk / ($katsayi * 0.85));
        foreach (self::STANDART_WLL_SINIFLARI_KG as $sinif) {
            if ($sinif >= $gerekli) {
                $ton = $sinif / 1000;
                $ustIndex = array_search($sinif, self::STANDART_WLL_SINIFLARI_KG, true);
                $sonraki = ($ustIndex !== false && isset(self::STANDART_WLL_SINIFLARI_KG[$ustIndex + 1]))
                    ? self::STANDART_WLL_SINIFLARI_KG[$ustIndex + 1]
                    : null;

                return $sonraki
                    ? sprintf('%d t (%s kg) veya %d t (%s kg)', $ton, number_format($sinif, 0, ',', '.'), $sonraki / 1000, number_format($sonraki, 0, ',', '.'))
                    : sprintf('%d t (%s kg)', $ton, number_format($sinif, 0, ',', '.'));
            }
        }

        return sprintf('%s kg+', number_format(ceil($gerekli / 1000) * 1000, 0, ',', '.'));
    }

    /**
     * Yük diyagramı (Load Chart) noktalarından verilen yarıçap/yükseklik için lineer interpolasyon yapar.
     *
     * @param  array<int, array{yaricap_m?: mixed, kapasite_kg?: mixed}>  $noktalar
     */
    public static function diyagramdanKapasite(array $noktalar, float $eksenDegeri): ?float
    {
        $temiz = [];
        foreach ($noktalar as $n) {
            if (! is_array($n)) {
                continue;
            }
            $r = (float) ($n['yaricap_m'] ?? 0);
            $k = (float) ($n['kapasite_kg'] ?? 0);
            if ($r > 0 && $k > 0) {
                $temiz[] = ['r' => $r, 'k' => $k];
            }
        }
        if (count($temiz) < 2 || $eksenDegeri <= 0) {
            return null;
        }
        usort($temiz, fn (array $a, array $b): int => $a['r'] <=> $b['r']);

        if ($eksenDegeri <= $temiz[0]['r']) {
            return round($temiz[0]['k'], 1);
        }
        $son = $temiz[count($temiz) - 1];
        if ($eksenDegeri > $son['r']) {
            return 0.0; // Maksimum erişim / yarıçap dışı
        }
        for ($i = 0; $i < count($temiz) - 1; $i++) {
            $a = $temiz[$i];
            $b = $temiz[$i + 1];
            if ($eksenDegeri >= $a['r'] && $eksenDegeri <= $b['r']) {
                $fark = $b['r'] - $a['r'];
                if ($fark <= 0.0001) {
                    return round($a['k'], 1);
                }
                $oran = ($eksenDegeri - $a['r']) / $fark;

                return round($a['k'] + ($b['k'] - $a['k']) * $oran, 1);
            }
        }

        return round($son['k'], 1);
    }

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
     *     maks_izinli_doluluk: float,
     *     risk_seviyesi: 'yesil'|'sari'|'kirmizi',
     *     risk_etiketi: string,
     *     kaldirma_sinifi: 'standart'|'kritik',
     *     kritik_nedenler: array<int, string>,
     *     personel_sepeti_aktif: bool,
     *     kaldirma_yasak: bool,
     *     etkin_yaricap_m: float,
     *     bom_acisi_derece: ?float,
     *     sapan: array<string, mixed>,
     *     uyarilar: array<int, array{seviye: 'kirmizi'|'sari', mesaj: string}>
     * }
     */
    public static function hesapla(array $veri): array
    {
        $ek = is_array($veri['ek_veriler'] ?? null) ? $veri['ek_veriler'] : [];
        $yd = is_array($ek['yuk_degerlendirme'] ?? null) ? $ek['yuk_degerlendirme'] : [];
        $sepet = is_array($ek['personel_sepeti'] ?? null) ? $ek['personel_sepeti'] : [];
        $yukSekli = self::yukSekliNormalize((string) ($yd['yuk_sekli'] ?? 'kutu_dikdortgen'));
        $keskinKenar = ! empty($yd['keskin_kenar']);
        $vincTipi = self::vincTipiNormalize((string) ($veri['vinc_tipi'] ?? 'mobil'));
        $personelMakinesi = in_array($vincTipi, ['sepetli_vinc', 'eklemli_manlift', 'makasli_platform'], true);
        $personelSepetiAktif = ! empty($sepet['aktif']) || $yukSekli === 'personel_sepeti' || $personelMakinesi;
        // Vinç kancasına asılı sepet istisnasında Ek-III %50 derating geçerlidir; EN 280 platformlarda nominal SWL (%100).
        $asiliSepetModu = (! empty($sepet['aktif']) || $yukSekli === 'personel_sepeti') && ! $personelMakinesi;

        $netYuk = max(0.0, (float) ($veri['yuk_agirligi_kg'] ?? 0));
        $dara = max(0.0, (float) ($veri['dara_agirligi_kg'] ?? 0));
        $toplamYuk = round($netYuk + $dara, 2);
        $vincKapasitesi = max(0.0, (float) ($veri['vinc_kapasitesi_kg'] ?? 0));

        $doluluk = $vincKapasitesi > 0.0
            ? round(($toplamYuk / $vincKapasitesi) * 100, 1)
            : ($toplamYuk > 0.0 ? 999.9 : 0.0);

        $maksIzinliDoluluk = $asiliSepetModu ? self::ESIK_PERSONEL_SEPETI : self::ESIK_YASAK;
        $sepetLimitAsimi = $asiliSepetModu && $doluluk > self::ESIK_PERSONEL_SEPETI;
        $kaldirmaYasak = $doluluk > self::ESIK_YASAK || $sepetLimitAsimi || ($toplamYuk > 0.0 && $vincKapasitesi <= 0.0);

        $riskSeviyesi = match (true) {
            $sepetLimitAsimi || $doluluk > self::ESIK_KRITIK => 'kirmizi',
            $doluluk > self::ESIK_STANDART => 'sari',
            default => 'yesil',
        };

        $riskEtiketi = match (true) {
            $sepetLimitAsimi => 'Kaldırma Yapılamaz (Personel Sepeti Kapasite Sınırı > %50)',
            $kaldirmaYasak => 'Kaldırma Yapılamaz (Kapasite Aşımı > %100)',
            $riskSeviyesi === 'kirmizi' => 'Yüksek Risk (> %85 — Mühendislik Onayı / Daha Büyük Makine Gerekli)',
            $riskSeviyesi === 'sari' => 'Kritik Kaldırma (%75–%85 — İlave Gözetim ve Onay Gerekir)',
            default => $asiliSepetModu
                ? 'Asılı Personel Sepeti İzni (≤ %50 Kapasite — Kritik Kaldırma)'
                : ($personelMakinesi
                    ? 'EN 280 Personel Platformu (Güvenli Bölge ≤ %75)'
                    : 'Standart / Güvenli Kaldırma (≤ %75)'),
        };

        // Genişletilmiş Kritik Kaldırma Nedenleri (F06 – Lift Evaluation)
        $kritikNedenler = [];
        if ($doluluk > self::ESIK_STANDART) {
            $kritikNedenler[] = sprintf('Doluluk oranı > %%75 (%%%.1f)', $doluluk);
        }
        if ($asiliSepetModu) {
            $kritikNedenler[] = 'Vinçle asılı personel sepeti (Man Basket / F04–F05)';
        } elseif ($personelMakinesi) {
            $kritikNedenler[] = 'EN 280 personel yükseltici platform (yüksekte çalışma)';
        }
        $cogDurumu = (string) ($yd['agirlik_merkezi'] ?? 'simetrik');
        $eksantrikCog = in_array($cogDurumu, ['eksantrik', 'sola_kacik', 'saga_kacik'], true);
        if ($eksantrikCog) {
            $yon = match ($cogDurumu) {
                'sola_kacik' => 'Sola kaçık',
                'saga_kacik' => 'Sağa kaçık',
                default => 'Eksantrik / kayık',
            };
            $kritikNedenler[] = "{$yon} ağırlık merkezi (COG)";
        }

        $kritikEtiketMap = [
            'enerji_hatti_yakini' => 'Havai enerji hattı yakınında çalışma',
            'kor_nokta' => 'Operatör görüş dışı / kör nokta kaldırma',
            'eksantrik_yuk' => 'Asimetrik / dengesiz yük geometrisi',
            'tehlikeli_yuk' => 'Yanıcı, kimyasal veya hassas/yüksek değerli yük',
            'personel_sepeti' => 'Personel sepeti / insan kaldırma istisnası',
            'tandem_ozel' => 'Çoklu vinç / özel mühendislik kaldırması',
        ];
        $seciliKriterler = is_array($yd['kritik_kriterler'] ?? null) ? $yd['kritik_kriterler'] : [];
        foreach ($seciliKriterler as $k) {
            if (is_string($k) && isset($kritikEtiketMap[$k]) && ! in_array($kritikEtiketMap[$k], $kritikNedenler, true)) {
                $kritikNedenler[] = $kritikEtiketMap[$k];
            }
        }

        $kaldirmaSinifi = count($kritikNedenler) > 0 ? 'kritik' : 'standart';

        // Etkin çalışma yarıçapı: alış (R1), bırakış (R2) ve ana yarıçaptan en kritiği
        $yaricap = max(0.0, (float) ($veri['calisma_yaricapi_m'] ?? 0));
        $alisR = max(0.0, (float) ($yd['alis_yaricapi_m'] ?? 0));
        $birakisR = max(0.0, (float) ($yd['birakis_yaricapi_m'] ?? 0));
        $etkinYaricap = max($yaricap, $alisR, $birakisR);

        // Yük diyagramı (Load Chart) interpolasyonu — makaslı platformda eksen H (yükseklik), diğerlerinde R (yarıçap)
        $diyagramNoktalari = is_array($ek['yuk_diyagrami'] ?? null) ? $ek['yuk_diyagrami'] : [];
        $diyagramEksen = $vincTipi === 'makasli_platform'
            ? max(0.0, (float) ($veri['kaldirma_yuksekligi_m'] ?? 0))
            : $etkinYaricap;
        $diyagramKapasite = self::diyagramdanKapasite($diyagramNoktalari, $diyagramEksen);

        $bomUzunlugu = max(0.0, (float) ($veri['bom_uzunlugu_m'] ?? 0));
        $bomAcisi = isset($veri['bom_acisi_derece']) && $veri['bom_acisi_derece'] !== '' && $veri['bom_acisi_derece'] !== null
            ? round(max(0.0, min(89.0, (float) $veri['bom_acisi_derece'])), 1)
            : null;

        $uyarilar = [];

        if ($sepetLimitAsimi) {
            $uyarilar[] = [
                'seviye' => 'kirmizi',
                'mesaj' => sprintf('Personel sepeti operasyonunda vinç doluluk oranı %%%.1f (> %%50). İş Ekipmanları Yön. Ek-III ve BS 7121 gereği kaldırma yapılamaz ve onaylanamaz.', $doluluk),
            ];
        } elseif ($kaldirmaYasak) {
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

        if (in_array($vincTipi, ['mobil', 'paletli', 'hiyap', 'teleskopik', 'sepetli_vinc', 'eklemli_manlift'], true) && $bomUzunlugu > 0.0 && $etkinYaricap > 0.0) {
            if ($etkinYaricap > $bomUzunlugu) {
                $uyarilar[] = [
                    'seviye' => 'kirmizi',
                    'mesaj' => sprintf('Etkin çalışma yarıçapı (%.1f m), bom/erişim uzunluğundan (%.1f m) büyük olamaz.', $etkinYaricap, $bomUzunlugu),
                ];
            } elseif ($bomAcisi === null) {
                $bomAcisi = round(rad2deg(acos(min(1.0, $etkinYaricap / $bomUzunlugu))), 1);
            }
        }

        if ($diyagramKapasite !== null) {
            if ($diyagramKapasite <= 0.0) {
                $uyarilar[] = [
                    'seviye' => 'kirmizi',
                    'mesaj' => sprintf('Seçilen %s (%.1f m), yük diyagramındaki maksimum erişim sınırının dışında!', $vincTipi === 'makasli_platform' ? 'çalışma yüksekliği' : 'etkin yarıçap', $diyagramEksen),
                ];
            } elseif ($vincKapasitesi > $diyagramKapasite * 1.05) {
                $uyarilar[] = [
                    'seviye' => 'sari',
                    'mesaj' => sprintf('Girilen kapasite (%.0f kg), yük diyagramında %.1f m için hesaplanan değeri (%.0f kg) aşıyor — "Grafikten Kapasiteyi Al" ile güncelleyin.', $vincKapasitesi, $diyagramEksen, $diyagramKapasite),
                ];
            }
        }

        if ($eksantrikCog) {
            $yonMetin = match ($cogDurumu) {
                'sola_kacik' => 'sola kaçık (sol uç ağır)',
                'saga_kacik' => 'sağa kaçık (sağ uç ağır)',
                default => 'eksantrik (kayık)',
            };
            $uyarilar[] = [
                'seviye' => 'sari',
                'mesaj' => "Yük ağırlık merkezi {$yonMetin}. Kanca ağırlık merkezinin dikey eksenine hizalanmalı ve deneme kaldırmada (20–30 cm) denge doğrulanmalıdır.",
            ];
        }

        if ($keskinKenar) {
            $uyarilar[] = [
                'seviye' => 'sari',
                'mesaj' => 'Keskin kenar işaretli — Sapan koruyucu / köşe pedi zorunludur (EN 1492 / F03).',
            ];
        }

        if (($yd['zemin_tipi'] ?? '') === 'toprak_yumusak') {
            $uyarilar[] = [
                'seviye' => 'sari',
                'mesaj' => 'Zemin tipi "Toprak / Yumuşak Zemin" seçili. Geniş alanlı çelik/ahşap dağıtıcı plaka ve zemin taşıma gücü onayı zorunludur.',
            ];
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

        $onerilenWll = ($etkinSapanKapasite > 0.0 && $sapanDoluluk > 85.0)
            ? self::onerilenWllSinifi($toplamYuk, $katsayi, $tekKolWll)
            : null;

        if ($kolSayisi > 1 && $sapanAcisi > 60.0) {
            $uyarilar[] = [
                'seviye' => 'kirmizi',
                'mesaj' => sprintf('Sapan düşey açısı %.0f° (> 60°). EN 818 / EN 1492 gereği 60° üzeri sapan açısı güvenli değildir; daha uzun sapan veya travers kullanın.', $sapanAcisi),
            ];
        } elseif ($etkinSapanKapasite > 0.0 && $sapanDoluluk > 100.0) {
            $uyarilar[] = [
                'seviye' => 'kirmizi',
                'mesaj' => sprintf(
                    'Sapan etkin kapasitesi (%.1f kg) toplam yük (%.1f kg) için yetersiz (%%%.1f).%s',
                    $etkinSapanKapasite,
                    $toplamYuk,
                    $sapanDoluluk,
                    $onerilenWll ? ' Önerilen tek kol WLL sınıfı: '.$onerilenWll.'.' : ''
                ),
            ];
        } elseif ($etkinSapanKapasite > 0.0 && $sapanDoluluk > 85.0) {
            $uyarilar[] = [
                'seviye' => 'sari',
                'mesaj' => sprintf(
                    'Sapan doluluk oranı %%%.1f (> %%85); tek kol için bir üst sınıf WLL önerilir%s.',
                    $sapanDoluluk,
                    $onerilenWll ? ' (örn. '.$onerilenWll.')' : ''
                ),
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

        // F03 – Aksesuar Sicili (Rigging Register) muayene & uygunluk kontrolü
        $aksesuarlar = is_array($ek['aksesuar_sicili'] ?? null) ? $ek['aksesuar_sicili'] : [];
        $bugun = Carbon::today();
        foreach ($aksesuarlar as $ak) {
            if (! is_array($ak)) {
                continue;
            }
            $etiket = trim((string) ($ak['etiket_no'] ?? '')) ?: 'İsimsiz Aksesuar';
            if (($ak['durum'] ?? 'uygun') === 'uygun_degil') {
                $uyarilar[] = [
                    'seviye' => 'kirmizi',
                    'mesaj' => sprintf('Aksesuar sicilindeki "%s" görsel/teknik kontrolde "Uygun Değil" işaretli — hizmet dışına alınmalıdır.', $etiket),
                ];
            } elseif (! empty($ak['vize_tarihi'])) {
                try {
                    if (Carbon::parse((string) $ak['vize_tarihi'])->lt($bugun)) {
                        $uyarilar[] = [
                            'seviye' => 'kirmizi',
                            'mesaj' => sprintf('Aksesuar sicilindeki "%s" periyodik muayene vizesi (%s) dolmuş.', $etiket, (string) $ak['vize_tarihi']),
                        ];
                    }
                } catch (\Throwable) {
                    // Geçersiz tarih yoksayılır
                }
            }
        }

        // F02 – Vinç operasyon öncesi kritik emniyet cihazı kontrolü
        $vincKontrol = is_array($ek['vinc_kontrol'] ?? null) ? $ek['vinc_kontrol'] : [];
        $kritikVincCihazlari = ['lmi', 'anti_two_block', 'kanca_mandali', 'halat_tambur', 'denge_ayaklari', 'acil_stop'];
        foreach ($kritikVincCihazlari as $c) {
            if (($vincKontrol[$c] ?? 'uygun') === 'uygun_degil') {
                $uyarilar[] = [
                    'seviye' => 'kirmizi',
                    'mesaj' => 'F02 Vinç Kontrol Listesinde kritik emniyet donanımı "Uygun Değil" işaretli — arıza giderilmeden operasyona başlanamaz.',
                ];
                break;
            }
        }

        // Saha kontrol listesi (rüzgar hızı & enerji hattı)
        $kl = is_array($veri['kontrol_listesi'] ?? null) ? $veri['kontrol_listesi'] : [];
        $ruzgar = isset($kl['ruzgar_hizi_ms']) && $kl['ruzgar_hizi_ms'] !== '' ? (float) $kl['ruzgar_hizi_ms'] : null;

        // F05 – Personel Sepeti otomatik engel senkronizasyonu & yük tutarsızlığı kontrolü
        $sepetKapasiteEngel = $sepetLimitAsimi;
        $sepetRuzgarEngel = $asiliSepetModu && $ruzgar !== null && $ruzgar > self::RUZGAR_SEPET_DURDUR_MS;
        $sepetKontrollerEtkin = is_array($sepet['kontroller'] ?? null) ? $sepet['kontroller'] : [];
        if ($personelSepetiAktif) {
            if ($sepetKapasiteEngel) {
                $sepetKontrollerEtkin['kapasite_elli'] = 'uygun_degil';
            }
            if ($sepetRuzgarEngel) {
                $sepetKontrollerEtkin['ruzgar_yedi'] = 'uygun_degil';
            }

            // Yük tipi / sepet tutarsızlığı: personel sepetiyle ağır malzeme kaldırılamaz
            $beklenenUstSepetYuk = max(
                1200.0,
                (float) ($sepet['sepet_agirligi_kg'] ?? 350) + (max(1, (int) ($sepet['kisi_sayisi'] ?? 2)) * 120.0) + 250.0
            );
            if ($netYuk > 1000.0 || ($asiliSepetModu && $toplamYuk > $beklenenUstSepetYuk)) {
                $uyarilar[] = [
                    'seviye' => 'kirmizi',
                    'mesaj' => sprintf(
                        'Personel sepeti ile aynı anda ağır malzeme yükü kaldırılamaz (Net yük: %.0f kg, Toplam: %.0f kg); sepet darası + personel + el aleti değerlerini kontrol edin.',
                        $netYuk,
                        $toplamYuk
                    ),
                ];
            }

            if (in_array('uygun_degil', $sepetKontrollerEtkin, true)) {
                $uyarilar[] = [
                    'seviye' => 'kirmizi',
                    'mesaj' => 'F05 Personel Sepeti Kontrol Listesinde "Uygun Değil / ENGEL" madde mevcut — F04 onayı kilitlidir, personel kaldırmaya izin verilemez.',
                ];
            }
        }

        if ($asiliSepetModu && $ruzgar !== null && $ruzgar > self::RUZGAR_SEPET_DURDUR_MS) {
            $uyarilar[] = [
                'seviye' => 'kirmizi',
                'mesaj' => sprintf('Rüzgar hızı %.1f m/s (> %.0f m/s). Vinçle asılı personel sepeti operasyonu kesinlikle durdurulmalıdır.', $ruzgar, self::RUZGAR_SEPET_DURDUR_MS),
            ];
        } elseif ($personelMakinesi && $ruzgar !== null && $ruzgar > self::RUZGAR_MEWP_DURDUR_MS) {
            $uyarilar[] = [
                'seviye' => 'kirmizi',
                'mesaj' => sprintf('Rüzgar hızı %.1f m/s (> %.1f m/s). EN 280 personel platformu operasyonu durdurulmalıdır.', $ruzgar, self::RUZGAR_MEWP_DURDUR_MS),
            ];
        } elseif ($ruzgar !== null && $ruzgar > self::RUZGAR_DURDUR_MS) {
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

        // Onay öncesi F01-F03 eksik alan tespiti
        $imz = is_array($veri['imzalar'] ?? null) ? $veri['imzalar'] : [];
        $eksikAlanlar = [];
        if (array_key_exists('vinc_adi', $veri) && trim((string) $veri['vinc_adi']) === '') {
            $eksikAlanlar[] = 'Vinç Marka / Model';
        }
        if (array_key_exists('vinc_seri_no', $veri) && trim((string) $veri['vinc_seri_no']) === '') {
            $eksikAlanlar[] = 'Seri No / Plaka';
        }
        if (array_key_exists('vinc_vize_tarihi', $veri) && trim((string) ($veri['vinc_vize_tarihi'] ?? '')) === '') {
            $eksikAlanlar[] = 'Periyodik Vize Bitiş Tarihi';
        }
        if (array_key_exists('imzalar', $veri)) {
            if (trim((string) ($imz['operator_ad'] ?? '')) === '') {
                $eksikAlanlar[] = 'Vinç Operatörü';
            }
            if (trim((string) ($imz['isaretci_ad'] ?? '')) === '') {
                $eksikAlanlar[] = 'İşaretçi / Sapan Bağlayıcı';
            }
            if (trim((string) ($imz['sorumlu_ad'] ?? '')) === '') {
                $eksikAlanlar[] = 'Kaldırma Sorumlusu';
            }
        }

        return [
            'yuk_agirligi_kg' => round($netYuk, 2),
            'dara_agirligi_kg' => round($dara, 2),
            'toplam_yuk_kg' => $toplamYuk,
            'vinc_kapasitesi_kg' => round($vincKapasitesi, 2),
            'doluluk_orani' => $doluluk,
            'maks_izinli_doluluk' => $maksIzinliDoluluk,
            'risk_seviyesi' => $riskSeviyesi,
            'risk_etiketi' => $riskEtiketi,
            'kaldirma_sinifi' => $kaldirmaSinifi,
            'kritik_nedenler' => $kritikNedenler,
            'personel_sepeti_aktif' => $personelSepetiAktif,
            'personel_makinesi' => $personelMakinesi,
            'asili_sepet_modu' => $asiliSepetModu,
            'yuk_sekli' => $yukSekli,
            'keskin_kenar' => $keskinKenar,
            'cog_durumu' => $cogDurumu,
            'sepet_kapasite_engel' => $sepetKapasiteEngel,
            'sepet_ruzgar_engel' => $sepetRuzgarEngel,
            'sepet_kontroller_etkin' => $sepetKontrollerEtkin,
            'kaldirma_yasak' => $kaldirmaYasak,
            'etkin_yaricap_m' => round($etkinYaricap, 2),
            'diyagram_kapasitesi_kg' => $diyagramKapasite,
            'bom_acisi_derece' => $bomAcisi,
            'eksik_alanlar' => $eksikAlanlar,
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
                'onerilen_wll_metin' => $onerilenWll,
                'aksesuar_ekipman_id' => ! empty($s['aksesuar_ekipman_id']) ? (int) $s['aksesuar_ekipman_id'] : null,
            ],
            'uyarilar' => $uyarilar,
        ];
    }
}
