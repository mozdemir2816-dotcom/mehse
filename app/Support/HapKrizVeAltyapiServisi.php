<?php

namespace App\Support;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * AFAD / Sağlık Bakanlığı Afet Yönetimi Daire Başkanlığı standartlarına göre:
 * 1) Canlı OYM Kriz & Tatbikat Komuta Modu (Form-03, Form-04, Form-06, Form-32 PDF)
 * 2) 72 Saat Öz-Yeterlilik & Kademeli Kapasite Artırımı (Surge Capacity) Hesaplayıcısı
 * 3) EK 4-H Protokol Geçerlilik Takibi, Kriz Haberleşme & OYM 15 Ekipman Denetimi
 * 4) Yönetmelik Md. 10(4) Yıllık HAP Eylem Planı + Kılavuz Tablo 1–2 Resmi PDF Çıktısı
 */
class HapKrizVeAltyapiServisi
{
    public const AMP_SEVIYELERI = [
        'Seviye 1 — Hazırlık / İzleme',
        'Seviye 2 — Kısmi Aktivasyon',
        'Seviye 3 — Tam Aktivasyon (Hastane Geneli)',
        'Seviye 4 — Bölgesel Afet / Tam Tahliye',
    ];

    public const RENK_KODLARI = [
        'Mor Kod (HAP Aktivasyonu)',
        'Kırmızı Kod (Yangın)',
        'Turuncu Kod (KBRN)',
        'Sarı Kod (Tahliye / İş Sürekliliği)',
        'Mavi Kod (Acil Tıbbi Müdahale)',
        'Beyaz Kod (Şiddet / Güvenlik)',
        'Pembe Kod (Çocuk/Bebek Güvenliği)',
    ];

    /**
     * Yönetmelik Md. 1 uyarınca 72 saat dış yardım almadan kendi kendine yeterlilik
     * ve kademeli kapasite artırımı (Surge Capacity) canlı analizi.
     *
     * @param  array<string, mixed>  $veri
     * @return array<string, mixed>
     */
    public static function yetmisIkiSaatAnalizi(array $veri): array
    {
        $yf = (array) ($veri['yatak_ve_fiziki'] ?? []);
        $pe = (array) ($veri['personel_ve_envanter'] ?? []);
        $y72 = (array) ($veri['yetmis_iki_saat'] ?? []);

        $yatak = max(1, (int) ($yf['tescilli_toplam_yatak'] ?? 1435));
        $personel = max(1, (int) ($pe['personel_genel_toplam'] ?? 7272));
        // 72 saatlik aktif vardiya nüfusu: yatan hasta + vardiya personeli (~%35) + refakatçi (~500)
        $tahminiKisi = $yatak + (int) round($personel * 0.35) + 500;

        $jenSaat = (int) ($yf['jenerator_yakit_saat'] ?? 72);
        $suM3 = (int) ($yf['su_deposu_m3'] ?? 5000);
        // Hastane su tüketimi ~0.5 m³/yatak/gün => saatlik m³
        $suSaat = (int) round(($suM3 / max(1, $yatak * 0.5)) * 24);

        $o2Saat = (int) ($y72['o2_yeterlilik_saat'] ?? 72);
        $o2Ton = ((int) ($pe['o2_tank_20ton_adet'] ?? 6) * 20) + ((int) ($pe['o2_tank_10ton_adet'] ?? 1) * 10);

        $hedefOgun = $tahminiKisi * 9; // 3 gün x 3 öğün
        $mevcutOgun = (int) ($y72['gida_ogun_stogu'] ?? 0);
        $gidaSaat = $hedefOgun > 0 ? (int) round(($mevcutOgun / $hedefOgun) * 72) : 0;

        $hedefSuLitre = $tahminiKisi * 6; // 3 gün x 2 L/gün kapalı içme suyu
        $mevcutSuLitre = (int) ($y72['icme_suyu_litre_stogu'] ?? 0);
        $icmeSuyuSaat = $hedefSuLitre > 0 ? (int) round(($mevcutSuLitre / $hedefSuLitre) * 72) : 0;

        $ilacGun = (int) ($pe['ilac_stok_gun'] ?? 130);
        $sarfGun = (int) ($pe['tibbi_sarf_stok_gun'] ?? 93);
        $kanSaat = (int) ($y72['kan_stok_saat'] ?? 48);
        $atikSaat = (int) ($y72['tibbi_atik_depolama_saat'] ?? 72);

        $morg = (int) ($yf['morg_kapasite_adet'] ?? 32);
        $cesetTorbasi = (int) ($pe['ceset_torbasi_yetiskin'] ?? 800) + (int) ($pe['ceset_torbasi_pediatrik'] ?? 200);
        $frigMetin = mb_strtolower(trim((string) ($y72['frigorifik_morg_protokol'] ?? '')), 'UTF-8');
        $frigHazir = $frigMetin !== '' && ! str_contains($frigMetin, 'eksik') && ! str_contains($frigMetin, 'yapılmalı');

        // Kademeli Surge Kapasite (%15-%20 hedefi)
        $erkenTaburcu = (int) ($y72['surge_erken_taburcu_yatak'] ?? 140);
        $elektifIptal = (int) ($y72['surge_elektif_iptal_yatak'] ?? 75);
        $sahraYatak = (int) ($y72['surge_sahra_alan_yatak'] ?? 72);
        $toplamSurge = $erkenTaburcu + $elektifIptal + $sahraYatak;
        $surgeYuzde = round(($toplamSurge / $yatak) * 100, 1);

        $kalemler = [
            [
                'ad' => 'Elektrik / Jeneratör Yakıtı',
                'deger' => "{$jenSaat} Saat",
                'hedef' => '≥ 72 Saat',
                'durum' => $jenSaat >= 72 ? 'ok' : ($jenSaat >= 48 ? 'warn' : 'err'),
                'not' => ((int) ($yf['jenerator_sabit'] ?? 13)).' sabit + '.((int) ($yf['jenerator_seyyar'] ?? 4)).' seyyar jeneratör',
            ],
            [
                'ad' => 'Kullanma Suyu Deposu',
                'deger' => number_format($suM3, 0, ',', '.')." m³ (~{$suSaat} saat)",
                'hedef' => '≥ 72 Saat',
                'durum' => $suSaat >= 72 ? 'ok' : ($suSaat >= 48 ? 'warn' : 'err'),
                'not' => '0,5 m³/yatak/gün hastane tüketim hesabıyla',
            ],
            [
                'ad' => 'Medikal Oksijen (O₂) Altyapısı',
                'deger' => "{$o2Ton} Ton + ".((int) ($pe['o2_tup_adet'] ?? 300))." tüp ({$o2Saat} saat)",
                'hedef' => '≥ 72 Saat',
                'durum' => $o2Saat >= 72 ? 'ok' : ($o2Saat >= 48 ? 'warn' : 'err'),
                'not' => 'Plandaki 6×20t vs 7×20t tank sayısı teyit edilmeli',
            ],
            [
                'ad' => 'Gıda / Afet Kumanyası (72 Saat)',
                'deger' => $mevcutOgun > 0 ? number_format($mevcutOgun, 0, ',', '.')." öğün (~{$gidaSaat} saat)" : 'Sayısal kayıt yok',
                'hedef' => number_format($hedefOgun, 0, ',', '.').' öğün',
                'durum' => $gidaSaat >= 72 ? 'ok' : ($gidaSaat >= 36 ? 'warn' : 'err'),
                'not' => "~".number_format($tahminiKisi, 0, ',', '.').' kişi × 9 öğün (hasta + vardiya + refakatçi)',
            ],
            [
                'ad' => 'Kapalı İçme Suyu Stoğu',
                'deger' => $mevcutSuLitre > 0 ? number_format($mevcutSuLitre, 0, ',', '.')." L (~{$icmeSuyuSaat} saat)" : 'Sayısal kayıt yok',
                'hedef' => number_format($hedefSuLitre, 0, ',', '.').' L',
                'durum' => $icmeSuyuSaat >= 72 ? 'ok' : ($icmeSuyuSaat >= 36 ? 'warn' : 'err'),
                'not' => 'Su kesintisi/kirlenmesinde 2 L/kişi/gün içme suyu',
            ],
            [
                'ad' => 'İlaç & Tıbbi Sarf Stoğu',
                'deger' => "{$ilacGun} gün ilaç · {$sarfGun} gün sarf",
                'hedef' => '≥ 3 Gün (72 Saat)',
                'durum' => ($ilacGun >= 3 && $sarfGun >= 3) ? 'ok' : 'err',
                'not' => '72 saat öz-yeterlilik fazlasıyla sağlanıyor',
            ],
            [
                'ad' => 'Kan & Kan Ürünleri (Kızılay)',
                'deger' => "{$kanSaat} Saat",
                'hedef' => '≥ 72 Saat / Acil Protokol',
                'durum' => $kanSaat >= 72 ? 'ok' : ($kanSaat >= 48 ? 'warn' : 'err'),
                'not' => 'Kızılay Güney Marmara Bölge Kan Merkezi acil ikmali',
            ],
            [
                'ad' => 'Morg & Frigorifik Konteyner',
                'deger' => "{$morg} göz · ".number_format($cesetTorbasi, 0, ',', '.').' torba',
                'hedef' => 'Frigorifik TIR/Konteyner Protokolü',
                'durum' => $frigHazir ? 'ok' : 'err',
                'not' => (string) ($y72['frigorifik_morg_protokol'] ?? 'Soğutmalı geçici morg protokolü eksik'),
            ],
            [
                'ad' => 'Kademeli Kapasite Artışı (Surge)',
                'deger' => "+{$toplamSurge} yatak (%{$surgeYuzde})",
                'hedef' => '≥ %15 (+'.(int) ceil($yatak * 0.15).' yatak)',
                'durum' => $surgeYuzde >= 15 ? 'ok' : ($surgeYuzde >= 10 ? 'warn' : 'err'),
                'not' => "{$erkenTaburcu} erken taburcu + {$elektifIptal} elektif iptal + {$sahraYatak} sahra/ek alan",
            ],
            [
                'ad' => 'Tıbbi Atık 72 Saat Depolama',
                'deger' => "{$atikSaat} Saat",
                'hedef' => '≥ 72 Saat',
                'durum' => $atikSaat >= 72 ? 'ok' : 'warn',
                'not' => 'SOP-16 tıbbi/tehlikeli atık geçici depolama kapasitesi',
            ],
        ];

        $puan = 0;
        foreach ($kalemler as $k) {
            $puan += $k['durum'] === 'ok' ? 100 : ($k['durum'] === 'warn' ? 50 : 0);
        }
        $yuzde = (int) round($puan / max(1, count($kalemler)));

        return [
            'tahmini_kisi' => $tahminiKisi,
            'hedef_ogun' => $hedefOgun,
            'hedef_icme_suyu_l' => $hedefSuLitre,
            'toplam_surge' => $toplamSurge,
            'surge_yuzde' => $surgeYuzde,
            'yeterlilik_yuzde' => $yuzde,
            'kalemler' => $kalemler,
        ];
    }

    /**
     * EK 4-H Protokoller için kalan gün & durum özetini hesaplar.
     *
     * @param  array<string, mixed>  $veri
     * @return array<int, array<string, mixed>>
     */
    public static function protokolDurumlari(array $veri): array
    {
        $bugun = now()->timezone('Europe/Istanbul')->startOfDay();
        $sonuc = [];
        foreach ((array) ($veri['protokoller'] ?? []) as $idx => $p) {
            $bitisStr = trim((string) ($p['bitis_tarihi'] ?? ''));
            $kalanGun = null;
            $renk = 'warn';
            if ($bitisStr !== '') {
                try {
                    $bitis = Carbon::parse($bitisStr, 'Europe/Istanbul')->startOfDay();
                    $kalanGun = (int) $bugun->diffInDays($bitis, false);
                    $renk = $kalanGun < 0 ? 'err' : ($kalanGun <= 45 ? 'warn' : 'ok');
                } catch (\Throwable) {
                    $kalanGun = null;
                }
            } elseif (str_contains(mb_strtolower((string) ($p['durum'] ?? ''), 'UTF-8'), 'eksik')) {
                $renk = 'err';
            }

            $sonuc[] = $p + [
                'index' => $idx,
                'kalan_gun' => $kalanGun,
                'renk' => $renk,
            ];
        }

        return $sonuc;
    }

    /**
     * Canlı OYM Kriz / Tatbikat Formları (Form-03, Form-04, Form-06, Form-32) resmi PDF çıktısı.
     *
     * @param  array<string, mixed>  $veri
     * @return array{yol: string, indir_ad: string}
     */
    public static function krizFormPdfUret(array $veri, string $formTipi): array
    {
        $izinli = [
            'form03' => ['kod' => 'HAP.FR.03', 'baslik' => 'FORM-03 — OLAY BİLDİRİM FORMU (112 AÇM / KKM / İL SAKOM)'],
            'form04' => ['kod' => 'HAP.FR.04', 'baslik' => 'FORM-04 — OPERASYON KAYIT VE OYM KARAR GÜNLÜĞÜ FORMU'],
            'form06' => ['kod' => 'HAP.FR.06', 'baslik' => 'FORM-06 — OLAY EYLEM PLANI STANDART FORMU (OEP)'],
            'form32' => ['kod' => 'HAP.FR.32', 'baslik' => 'FORM-32 — AFET VE ACİL DURUM SONLANDIRMA FORMU'],
        ];
        if (! isset($izinli[$formTipi])) {
            throw new RuntimeException("Geçersiz kriz form tipi: {$formTipi}");
        }

        $py = trim((string) ($veri['yillik_ayarlar']['plan_yili'] ?? '2027'));
        $pdf = Pdf::loadView('pdf.hap-kriz-formu', [
            'veri' => $veri,
            'formTipi' => $formTipi,
            'meta' => $izinli[$formTipi],
            'olay' => (array) ($veri['aktif_olay'] ?? []),
            'tarihSaat' => now()->timezone('Europe/Istanbul')->format('d.m.Y H:i'),
        ])->setPaper('a4', 'portrait');

        $tmp = sys_get_temp_dir().DIRECTORY_SEPARATOR."hap_{$formTipi}_".uniqid('', true).'.pdf';
        file_put_contents($tmp, $pdf->output());

        $stamp = now()->timezone('Europe/Istanbul')->format('Ymd_Hi');

        return [
            'yol' => $tmp,
            'indir_ad' => "HAP_{$py}_".strtoupper($formTipi)."_{$stamp}.pdf",
        ];
    }

    /**
     * Yönetmelik Md. 10(4) Yıllık HAP Eylem Planı + Kılavuz Tablo 1 (Dağıtım Çizelgesi)
     * + Kılavuz Tablo 2 (Değişiklik ve Güncelleme Kayıt Çizelgesi) resmi PDF çıktısı.
     *
     * @param  array<string, mixed>  $veri
     * @return array{yol: string, indir_ad: string}
     */
    public static function eylemPlaniVeCizelgePdfUret(array $veri): array
    {
        $py = trim((string) ($veri['yillik_ayarlar']['plan_yili'] ?? '2027'));
        $pdf = Pdf::loadView('pdf.hap-eylem-ve-cizelgeler', [
            'veri' => $veri,
            'analiz72' => self::yetmisIkiSaatAnalizi($veri),
            'mevzuat' => HapYonetimServisi::mevzuatOzeti($veri),
            'tarih' => now()->timezone('Europe/Istanbul')->format('d.m.Y'),
        ])->setPaper('a4', 'portrait');

        $tmp = sys_get_temp_dir().DIRECTORY_SEPARATOR.'hap_eylem_plani_'.uniqid('', true).'.pdf';
        file_put_contents($tmp, $pdf->output());

        return [
            'yol' => $tmp,
            'indir_ad' => "HAP_{$py}_Yillik_Eylem_Plani_ve_Tablo1_2.pdf",
        ];
    }
}
