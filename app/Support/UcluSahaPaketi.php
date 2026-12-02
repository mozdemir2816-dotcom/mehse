<?php

namespace App\Support;

use App\Models\Firma;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

/**
 * 35 Konuluk Bütünleşik 3'lü Saha Paketi:
 * Tek bir konu seçildiğinde o konunun:
 *  1) Özel Eğitim Katılım Formu (PDF)
 *  2) Güvenli Çalışma Talimatı & Tebellüğ Formu (PDF)
 *  3) 5 Dakikalık ToolBox Konuşması & İmza Föyü (PDF)
 * belgelerini uyumlu şekilde üretip tek ZIP'te indirir veya ilgili ekrana yönlendirir.
 */
class UcluSahaPaketi
{
    /**
     * 35 temel İSG konusu: [ad, egitim_baslik, toolbox_anahtar, kategori]
     *
     * @return array<string, array{ad: string, egitim_baslik: string, toolbox: string, kategori: string}>
     */
    public static function konular(): array
    {
        return [
            'insaat_bosluklar' => ['ad' => 'İnşaat Genel Tehlikeleri (Boşluklar, Merdiven & Asansör Şaftları)', 'egitim_baslik' => 'insaat_genel_tehlikeler', 'toolbox' => 'insaat_bosluklar', 'kategori' => 'İnşaat & Yüksekte'],
            'yuksekte_calisma' => ['ad' => 'Yüksekte Çalışma', 'egitim_baslik' => 'yuksekte_calisma', 'toolbox' => 'yuksekte_calisma', 'kategori' => 'İnşaat & Yüksekte'],
            'iskele_merdiven' => ['ad' => 'İskele, Merdiven ve Platform Güvenliği', 'egitim_baslik' => 'iskele_merdiven', 'toolbox' => 'iskele', 'kategori' => 'İnşaat & Yüksekte'],
            'kazi_hendek' => ['ad' => 'Kazı ve Hendek Güvenliği', 'egitim_baslik' => 'kazi_hendek', 'toolbox' => 'kazi_hendek', 'kategori' => 'İnşaat & Yüksekte'],
            'kaldirma_sapanlama' => ['ad' => 'Kaldırma ve Sapanlama Güvenliği', 'egitim_baslik' => 'kaldirma_sapanlama', 'toolbox' => 'kaldirma_sapanlama', 'kategori' => 'Kaldırma & Trafik'],
            'forklift_is_makinesi' => ['ad' => 'Forklift ve İş Makinesi Çevresinde Güvenlik', 'egitim_baslik' => 'forklift_is_makinesi', 'toolbox' => 'forklift', 'kategori' => 'Kaldırma & Trafik'],
            'yangin_sondurme' => ['ad' => 'Yangın Söndürme ve İlk Müdahale', 'egitim_baslik' => 'yangin_sondurme', 'toolbox' => 'yangin_sondurucu_abc', 'kategori' => 'Acil Durum & Yangın'],
            'acil_durum_tahliye' => ['ad' => 'Acil Durum, Tahliye ve Toplanma', 'egitim_baslik' => 'acil_durum_tahliye', 'toolbox' => 'acil_kacis_tahliye', 'kategori' => 'Acil Durum & Yangın'],
            'kapali_alan' => ['ad' => 'Kapalı Alanda Güvenli Çalışma', 'egitim_baslik' => 'kapali_alan', 'toolbox' => 'kapali_alan', 'kategori' => 'Özel Riskli İşler'],
            'kimyasal_guvenlik' => ['ad' => 'Kimyasallarla Güvenli Çalışma', 'egitim_baslik' => 'kimyasal_guvenlik', 'toolbox' => 'kimyasal', 'kategori' => 'Kimyasal & ATEX'],
            'loto_kilitleme' => ['ad' => 'Kilitleme – Etiketleme (EKED / LOTO)', 'egitim_baslik' => 'loto_kilitleme', 'toolbox' => 'loto_kilitleme', 'kategori' => 'Elektrik & Bakım'],
            'elektrik_guvenligi' => ['ad' => 'Elektrikle Güvenli Çalışma', 'egitim_baslik' => 'elektrik_guvenligi', 'toolbox' => 'elektrik', 'kategori' => 'Elektrik & Bakım'],
            'sicak_isler' => ['ad' => 'Sıcak İşler (Kaynak, Kesme, Taşlama)', 'egitim_baslik' => 'sicak_isler', 'toolbox' => 'sicak_is', 'kategori' => 'Makine & Sıcak İş'],
            'makine_koruyucu' => ['ad' => 'Makine Koruyucuları ve Hareketli Aksam', 'egitim_baslik' => 'makine_koruyucu', 'toolbox' => 'makine_koruyuculari', 'kategori' => 'Makine & Sıcak İş'],
            'basincli_kap_tup' => ['ad' => 'Basınçlı Kaplar ve Gaz Tüpleri', 'egitim_baslik' => 'basincli_kap_tup', 'toolbox' => 'gaz_tupleri_tasima', 'kategori' => 'Kimyasal & ATEX'],
            'atex_patlayici' => ['ad' => 'Patlayıcı Ortam ve ATEX Farkındalığı', 'egitim_baslik' => 'atex_patlayici', 'toolbox' => 'atex_patlayici_ortam', 'kategori' => 'Kimyasal & ATEX'],
            'kkd_kullanimi' => ['ad' => 'KKD Seçimi ve Doğru Kullanımı', 'egitim_baslik' => 'kkd_kullanimi', 'toolbox' => 'baret_kullanimi', 'kategori' => 'KKD & Hijyen'],
            'solunum_toz' => ['ad' => 'Solunum Koruyucular ve Tozla Mücadele', 'egitim_baslik' => 'solunum_toz', 'toolbox' => 'solunum_maskesi', 'kategori' => 'KKD & Hijyen'],
            'gurultu_titresim' => ['ad' => 'Gürültü ve Titreşimden Korunma', 'egitim_baslik' => 'gurultu_titresim', 'toolbox' => 'gurultu_korunma', 'kategori' => 'KKD & Hijyen'],
            'elle_tasima_ergonomi' => ['ad' => 'Elle Taşıma ve Ergonomi', 'egitim_baslik' => 'elle_tasima_ergonomi', 'toolbox' => 'elle_tasima', 'kategori' => 'Ergonomi & Sağlık'],
            'kayma_takilma_dusme' => ['ad' => 'Kayma, Takılma ve Aynı Seviyede Düşmeler', 'egitim_baslik' => 'kayma_takilma_dusme', 'toolbox' => 'kayma_takilma', 'kategori' => 'Genel Saha'],
            'is_izin_jsa' => ['ad' => 'İş İzin Sistemi (PTW) ve Güvenli İş Analizi (JSA)', 'egitim_baslik' => 'is_izin_jsa', 'toolbox' => 'is_izin_ptw', 'kategori' => 'Özel Riskli İşler'],
            'taseron_ziyaretci' => ['ad' => 'Taşeron ve Ziyaretçi Saha Güvenliği', 'egitim_baslik' => 'taseron_ziyaretci', 'toolbox' => 'taseron_koordinasyon', 'kategori' => 'Genel Saha'],
            'is_kazasi_sonrasi' => ['ad' => 'İş Kazası, Ramak Kala ve Dönüş Bilgilendirmesi', 'egitim_baslik' => 'is_kazasi_sonrasi', 'toolbox' => 'ramak_kala_bildirimi', 'kategori' => 'Acil Durum & Yangın'],
            'isyeri_hijyen' => ['ad' => 'Biyolojik Etkenler ve İşyeri Hijyeni', 'egitim_baslik' => 'isyeri_hijyen', 'toolbox' => 'el_hijyeni_biyolojik', 'kategori' => 'Ergonomi & Sağlık'],
            'gida_su_hijyen' => ['ad' => 'Gıda ve Su Sektöründe Hijyen', 'egitim_baslik' => 'gida_su_hijyen', 'toolbox' => 'gida_mutfak_guvenligi', 'kategori' => 'Ergonomi & Sağlık'],
            'termal_riskler' => ['ad' => 'Termal Riskler (Sıcak / Soğuk Ortam)', 'egitim_baslik' => 'termal_riskler', 'toolbox' => 'sicak_hava_calisma', 'kategori' => 'Ergonomi & Sağlık'],
            'psikososyal_vardiya' => ['ad' => 'Psikososyal Riskler, Yorgunluk ve Vardiya', 'egitim_baslik' => 'psikososyal_vardiya', 'toolbox' => 'psikososyal_iletisim', 'kategori' => 'Ergonomi & Sağlık'],
            'ofis_ekranli_arac' => ['ad' => 'Ofis ve Ekranlı Araçlarla Çalışma', 'egitim_baslik' => 'ofis_ekranli_arac', 'toolbox' => 'ofis_ergonomi', 'kategori' => 'Ergonomi & Sağlık'],
            'aku_sarj_bakim' => ['ad' => 'Akü Şarjı ve Elektrikli Araç Bakımı', 'egitim_baslik' => 'aku_sarj_bakim', 'toolbox' => 'aku_sarj_guvenligi', 'kategori' => 'Elektrik & Bakım'],
            'havuz_su_kenari' => ['ad' => 'Su Kenarı, Havuz ve Boğulma Riskleri', 'egitim_baslik' => 'havuz_su_kenari', 'toolbox' => 'su_kenari_havuz', 'kategori' => 'Özel Riskli İşler'],
            'laboratuvar_numune' => ['ad' => 'Laboratuvar ve Numune Hazırlama Güvenliği', 'egitim_baslik' => 'laboratuvar_numune', 'toolbox' => 'laboratuvar_guvenligi', 'kategori' => 'Kimyasal & ATEX'],
            'fiziksel_risk' => ['ad' => 'Fiziksel Risk Etmenleri', 'egitim_baslik' => 'fiziksel_risk', 'toolbox' => 'titresim_riski', 'kategori' => 'KKD & Hijyen'],
            'maden_acik_ocak' => ['ad' => 'Açık Ocakta Şev ve Trafik Güvenliği', 'egitim_baslik' => 'kazi_hendek', 'toolbox' => 'maden_sev_trafik', 'kategori' => 'Özel Riskli İşler'],
            'maden_yeralti_ofk' => ['ad' => 'Yeraltında Havalandırma, Tahkimat ve Ferdi Kurtarıcı (ÖFK)', 'egitim_baslik' => 'kapali_alan', 'toolbox' => 'maden_yeralti_ofk', 'kategori' => 'Özel Riskli İşler'],
        ];
    }

    /** Seçili konunun 3 belgesini (Eğitim Katılım Formu + Talimat & Tebellüğ + ToolBox İmza Föyü) tek ZIP olarak indirir. */
    public static function zipIndir(string $anahtar, ?Firma $firma = null): ?StreamedResponse
    {
        $konu = static::konular()[$anahtar] ?? null;
        if (! $konu) {
            return null;
        }

        $kart = ToolboxKartlari::liste()[$konu['toolbox']] ?? null;
        $icerik = EgitimIcerikOlusturucu::olustur($konu['egitim_baslik'], null, $firma?->tehlike_sinifi ?: 'tehlikeli', 'ilk');

        // 1) Boş Özel Eğitim Katılım Formu PDF içeriği
        $egitimYanit = EgitimKatilimUretici::bosFormPdf($konu['egitim_baslik'], null, $firma?->tehlike_sinifi ?: 'tehlikeli', 'ilk', $firma, $icerik);
        ob_start();
        $egitimYanit->sendContent();
        $egitimPdf = (string) ob_get_clean();

        // 2) Güvenli Çalışma Talimatı & Tebellüğ PDF
        $talimatMaddeleri = collect($icerik['maddeler'] ?? [])->pluck('madde')
            ->merge($kart['maddeler'] ?? [])
            ->filter()->unique()->values()->all();

        $talimatPdf = Pdf::loadView('pdf.uclu-paket-talimat', [
            'baslik' => $konu['ad'].' — Güvenli Çalışma Talimatı',
            'firma' => $firma,
            'maddeler' => $talimatMaddeleri,
        ])->setPaper('a4')->output();

        // 3) 5 Dakikalık ToolBox İmza Föyü PDF
        $toolboxPdf = $kart
            ? Pdf::loadView('pdf.toolbox-imza-foyu', ['kart' => $kart])->setPaper('a4')->output()
            : '';

        $slug = Str::slug($konu['ad']);
        $zipYolu = tempnam(sys_get_temp_dir(), 'mehse-uclu').'.zip';
        $zip = new ZipArchive;
        $zip->open($zipYolu, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString("1-Ozel-Egitim-Katilim-{$slug}.pdf", $egitimPdf);
        $zip->addFromString("2-Guvenli-Calisma-Talimati-{$slug}.pdf", $talimatPdf);
        if ($toolboxPdf !== '') {
            $zip->addFromString("3-Toolbox-Imza-Foyu-{$slug}.pdf", $toolboxPdf);
        }
        $zip->close();

        return response()->streamDownload(function () use ($zipYolu): void {
            echo file_get_contents($zipYolu);
            @unlink($zipYolu);
        }, "uclu-saha-paketi-{$slug}.zip");
    }
}
