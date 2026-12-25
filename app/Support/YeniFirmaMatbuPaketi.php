<?php

namespace App\Support;

use App\Models\Firma;
use App\Models\KkdMatrisi;
use App\Models\Talimat;
use App\Models\YillikPlan;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfParser\StreamReader;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;
use ZipArchive;

/**
 * Yeni Firma Matbu Başlangıç & Tam Teslim Paketi.
 *
 * Yeni gelen bir işyeri (henüz çalışan/plan/ekipman kaydı olmasa dahi) için
 * 6331 sayılı Kanun kapsamındaki tüm başlangıç, plan, görevlendirme, eğitim,
 * KKD, talimat, makine, kimyasal, iş kazası ve tespit-öneri defteri evraklarını
 * elle doldurulacak (noktalı tarih & imzasız) matbu hâlde tek tıkla:
 *   - Klasörlü ZIP (işyerine dijital teslim)
 *   - Tek Birleşik Yazdırılabilir PDF (Kapak + İçindekiler + Teslim Tutanağı)
 * olarak üretir.
 */
class YeniFirmaMatbuPaketi
{
    public const MATBU_TARIH = '.... / .... / 20....';

    /** @var array<string, array{klasor: string, grup: string, ad: string, aciklama: string}> */
    public const KALEMLER = [
        'kkd_matrisi' => [
            'klasor' => '01-Planlar-ve-Matris',
            'grup' => '01. Planlar & Matris',
            'ad' => 'KKD Seçim Matrisi',
            'aciklama' => 'Kayıtlı matris varsa ondan, yoksa sektör/genel katalogdan otomatik üretilir.',
        ],
        'yillik_calisma_plani' => [
            'klasor' => '01-Planlar-ve-Matris',
            'grup' => '01. Planlar & Matris',
            'ad' => 'Yıllık Çalışma Planı (YÇP)',
            'aciklama' => 'Tehlike sınıfı ve sektöre göre 12 aylık çalışma planı.',
        ],
        'yillik_egitim_plani' => [
            'klasor' => '01-Planlar-ve-Matris',
            'grup' => '01. Planlar & Matris',
            'ad' => 'Yıllık Eğitim Planı (YEP)',
            'aciklama' => 'RG 02.04.2026 uyumlu 4 bölümlü yıllık eğitim planı.',
        ],
        'calisan_temsilcisi' => [
            'klasor' => '02-Gorevlendirme-ve-Temsilci',
            'grup' => '02. Görevlendirme & Temsilci',
            'ad' => 'Çalışan Temsilcisi Seçim Seti (5 Belge)',
            'aciklama' => 'Duyuru, başvuru dilekçesi, aday listesi, oy pusulası ve seçim tutanağı (boş).',
        ],
        'gorevlendirmeler' => [
            'klasor' => '02-Gorevlendirme-ve-Temsilci',
            'grup' => '02. Görevlendirme & Temsilci',
            'ad' => 'Görevlendirme / Atama Yazıları',
            'aciklama' => 'İşveren Vekili, Risk Ekibi, Destek Elemanları (Söndürme/Kurtarma/Koruma/İlk Yardım) boş atama yazıları.',
        ],
        'egitim_katilim' => [
            'klasor' => '03-Egitim-ve-KKD-Zimmet',
            'grup' => '03. Eğitim & Zimmet (Matbu)',
            'ad' => 'İSG Eğitim Katılım, İşbaşı & Sınav Kâğıdı',
            'aciklama' => 'Boş Temel İSG Katılım Formu (firmanın son eğitim formuyla aynı içerikte) + İşbaşı Eğitimi Formu + Sınav Kâğıdı (firmaya özel sorular varsa onlardan; 20+ soruda Ön Test ve Son Test ayrı üretilir).',
        ],
        'kkd_zimmet' => [
            'klasor' => '03-Egitim-ve-KKD-Zimmet',
            'grup' => '03. Eğitim & Zimmet (Matbu)',
            'ad' => 'KKD Zimmet ve Teslim Tutanağı (Boş)',
            'aciklama' => '14 satırlı, EN/CE/beden/tarih/imza alanları elle doldurulacak zimmet tutanağı.',
        ],
        'calisma_talimatlari' => [
            'klasor' => '04-Talimat-Makine-Kimyasal',
            'grup' => '04. Saha: Talimat, Makine & Kimyasal',
            'ad' => 'Çalışma Talimatları',
            'aciklama' => 'Firmaya kayıtlı talimatlar; yoksa genel/sektörel temel İSG çalışma talimatı.',
        ],
        'makine_matbu' => [
            'klasor' => '04-Talimat-Makine-Kimyasal',
            'grup' => '04. Saha: Talimat, Makine & Kimyasal',
            'ad' => 'Makine / Ekipman Matbu Evrakları',
            'aciklama' => 'Kayıtlı ekipmanların talimatı, aylık günlük kontrol çizelgesi ve güvenlik afişi.',
        ],
        'kimyasal_msds' => [
            'klasor' => '04-Talimat-Makine-Kimyasal',
            'grup' => '04. Saha: Talimat, Makine & Kimyasal',
            'ad' => 'Kimyasal MSDS Özet Afişleri / Boş Envanter',
            'aciklama' => 'Kayıtlı kimyasalların MSDS afişleri + depolama matrisi; yoksa boş MSDS envanter formu.',
        ],
        'is_kazasi_formlari' => [
            'klasor' => '05-Is-Kazasi-ve-Defter',
            'grup' => '05. İş Kazası & Defter (Matbu)',
            'ad' => 'İş Kazası Tutanağı & Araştırma (Kök Neden) Formu',
            'aciklama' => 'Boş İş Kazası Olay Tutanağı + 5 Neden Kök Neden Araştırma & DÖF Formu.',
        ],
        'tespit_oneri_defteri' => [
            'klasor' => '05-Is-Kazasi-ve-Defter',
            'grup' => '05. İş Kazası & Defter (Matbu)',
            'ad' => 'Tespit & Öneri Defteri İlk Yazısı',
            'aciklama' => 'Firmanın tehlike sınıfına göre 6331 temel yasal yükümlülükler ilk defter yazısı.',
        ],
        'santiye_teblig_formlari' => [
            'klasor' => '06-Santiye-Teblig-ve-Kontrol-Formlari',
            'grup' => '06. Şantiye İSG Tebliğ & Kontrol',
            'ad' => 'Şantiye İşveren Tebliğ & Malzeme Kontrol Formları (5 Form)',
            'aciklama' => 'DOS-01 (İSG/Özlük/Ekipman), ALT-01 (Alt İşveren & MYK), KAZ-01 (Kazı), KAB-01 (Kaba İşler) ve CEP-01 (Cephe/Sıva/Havalandırma).',
        ],
    ];

    /** @var array<string, array{etiket: string, kalemler: array<int, string>}> */
    public const PRESETLER = [
        'yeni_firma_tam' => [
            'etiket' => 'Yeni Firma Tam Başlangıç Seti',
            'kalemler' => [
                'kkd_matrisi', 'yillik_calisma_plani', 'yillik_egitim_plani',
                'calisan_temsilcisi', 'gorevlendirmeler',
                'egitim_katilim', 'kkd_zimmet',
                'calisma_talimatlari', 'makine_matbu', 'kimyasal_msds',
                'is_kazasi_formlari', 'tespit_oneri_defteri',
            ],
        ],
        'santiye_tam' => [
            'etiket' => 'Şantiye Tam Tebliğ Paketi (Tümü + 5 Şantiye Formu)',
            'kalemler' => [
                'kkd_matrisi', 'yillik_calisma_plani', 'yillik_egitim_plani',
                'calisan_temsilcisi', 'gorevlendirmeler',
                'egitim_katilim', 'kkd_zimmet',
                'calisma_talimatlari', 'makine_matbu', 'kimyasal_msds',
                'is_kazasi_formlari', 'tespit_oneri_defteri', 'santiye_teblig_formlari',
            ],
        ],
        'temel_evrak' => [
            'etiket' => 'Temel İSG Dosyası (Planlar, Atama, Eğitim, KKD, Kaza, Defter)',
            'kalemler' => [
                'kkd_matrisi', 'yillik_calisma_plani', 'yillik_egitim_plani',
                'calisan_temsilcisi', 'gorevlendirmeler',
                'egitim_katilim', 'kkd_zimmet',
                'is_kazasi_formlari', 'tespit_oneri_defteri',
            ],
        ],
        'saha_ekipman' => [
            'etiket' => 'Sadece Saha Paketi (Talimat, Makine, Kimyasal, KKD Zimmet)',
            'kalemler' => [
                'kkd_matrisi', 'kkd_zimmet', 'calisma_talimatlari', 'makine_matbu', 'kimyasal_msds',
            ],
        ],
    ];

    /** Preset butonlarında dinamik grup sayısını tek kaynaktan üretir (12/13 uyumsuzluğunu önler). */
    public static function presetEtiketi(string $anahtar): string
    {
        $preset = self::PRESETLER[$anahtar] ?? null;
        if (! $preset) {
            return $anahtar;
        }

        return $preset['etiket'].' ('.count($preset['kalemler']).' grup)';
    }

    /** Tanımlı toplam matbu evrak grubu sayısı. */
    public static function toplamGrupSayisi(): int
    {
        return count(self::KALEMLER);
    }

    /** İçindekiler satırında çift kod tekrarını ("İSG-FRM-DOS-01 — DOS-01 · ...") temizler. */
    public static function santiyeFormBasligi(array $form): string
    {
        $kod = trim((string) ($form['kod'] ?? ''));
        $kisaAd = trim((string) ($form['kisa_ad'] ?? ''));
        $temizAd = trim((string) preg_replace('/^[A-ZÇĞİÖŞÜ]+-\d+\s*[·\-–—]\s*/u', '', $kisaAd));

        return $kod !== '' ? $kod.' — '.($temizAd !== '' ? $temizAd : $kisaAd) : $kisaAd;
    }

    /** @return array<string, array<string, mixed>> */
    public static function santiyeFormlari(): array
    {
        $yol = resource_path('data/isg/santiye_teblig_formlari.php');

        return is_file($yol) ? (array) require $yol : [];
    }

    /** Firmanın şantiye / inşaat işyeri olup olmadığını NACE, iş kalemleri ve unvandan belirler. */
    public static function santiyeFirmasiMi(?Firma $firma): bool
    {
        if (! $firma) {
            return false;
        }
        if (NaceGrubu::bul($firma->nace_kodu) === 'insaat') {
            return true;
        }
        if (! empty(array_filter((array) ($firma->is_kalemleri ?? [])))) {
            return true;
        }
        $metin = mb_strtolower(($firma->unvan ?? '').' '.($firma->nace_aciklama ?? '').' '.($firma->faaliyet_alani ?? ''));

        return (bool) preg_match('/inşaat|insaat|şantiye|santiye|yapı|yapi|taahhüt|taahhut|hafriyat|müteahhit|muteahhit/u', $metin);
    }

    /** Tek bir şantiye tebliğ/kontrol formunu indirilebilir PDF olarak üretir. */
    public static function santiyeFormuPdf(
        Firma $firma,
        string $formAnahtari,
        bool $kaseBas = false,
        bool $tarihlerBos = true,
    ): StreamedResponse {
        $formlar = self::santiyeFormlari();
        abort_unless(isset($formlar[$formAnahtari]), 404);

        $firma->loadMissing(['igu', 'isyeriHekimi', 'user']);
        $form = $formlar[$formAnahtari];
        $matbuTarih = $tarihlerBos ? self::MATBU_TARIH : now()->format('d.m.Y');
        $ekipKase = self::kaseYollari($firma, $kaseBas);

        $pdf = Pdf::loadView('pdf.matbu.santiye-teblig-formu', [
            'firma' => $firma,
            'form' => $form,
            'matbuTarih' => $matbuTarih,
            'kaseBas' => $kaseBas,
            'iguKase' => $ekipKase['igu'],
        ])->setPaper('a4')->output();

        $ad = Str::slug($form['kod'].'-'.Str::limit($firma->kisa_ad ?: $firma->unvan, 30, '')).'.pdf';

        return response()->streamDownload(fn () => print ($pdf), $ad, ['Content-Type' => 'application/pdf']);
    }

    /**
     * Seçilen kalemler için tüm PDF ikili içeriklerini üretir.
     *
     * @param  array<int, string>  $secilenKalemler
     * @return array<int, array{yol: string, grup: string, ad: string, kaynak: string, pdf: string, sayfa: int}>
     */
    public static function belgeler(
        Firma $firma,
        array $secilenKalemler = [],
        bool $kaseBas = false,
        bool $tarihlerBos = true,
        bool $kayitliVarsaKullan = true,
    ): array {
        @set_time_limit(app()->runningInConsole() ? 0 : 300);

        $firma->loadMissing(['igu', 'isyeriHekimi', 'user']);
        if ($secilenKalemler !== []) {
            $kalemler = array_values(array_intersect($secilenKalemler, array_keys(self::KALEMLER)));
        } else {
            $kalemler = self::santiyeFirmasiMi($firma)
                ? self::PRESETLER['santiye_tam']['kalemler']
                : self::PRESETLER['yeni_firma_tam']['kalemler'];
        }

        $matbuTarih = $tarihlerBos ? self::MATBU_TARIH : now()->format('d.m.Y');
        $yil = (int) now()->year;
        $ekipKase = self::kaseYollari($firma, $kaseBas);
        $sonuc = [];

        $ekle = function (string $yol, string $grup, string $ad, string $kaynak, string $pdf) use (&$sonuc): void {
            if ($pdf === '' || ! str_starts_with($pdf, '%PDF')) {
                return;
            }
            $sonuc[] = [
                'yol' => $yol,
                'grup' => $grup,
                'ad' => $ad,
                'kaynak' => $kaynak,
                'pdf' => $pdf,
                'sayfa' => self::sayfaSayisi($pdf),
            ];
        };

        // 01. KKD Seçim Matrisi
        if (in_array('kkd_matrisi', $kalemler, true)) {
            $kayitli = $kayitliVarsaKullan ? $firma->kkdMatrisi : null;
            if ($kayitli && $kayitli->doluMu()) {
                $matris = $kayitli;
                $kaynak = 'Kayıtlı';
            } else {
                $matris = self::varsayilanKkdMatrisi($firma);
                $kaynak = 'Matbu (Otomatik)';

                // Firmada KKD matrisi henüz tanımlı/dolu değilse şantiye/sektör matrisi otomatik kaydedilir
                if ($kayitliVarsaKullan && $firma->exists && $matris->doluMu()) {
                    $hedef = $kayitli ?: KkdMatrisi::firmaIcin($firma);
                    if (! $hedef->doluMu()) {
                        $hedef->update([
                            'satirlar' => $matris->satirlar,
                            'genel_not' => $hedef->genel_not ?: $matris->genel_not,
                        ]);
                        $hedef->setRelation('firma', $firma);
                        $firma->setRelation('kkdMatrisi', $hedef);
                        $matris = $hedef;
                    }
                }
            }
            $pdf = Pdf::loadView('pdf.kkd-matris', [
                'matris' => $matris,
                'firma' => $firma,
                'sutunlar' => config('isg.kkd_matris.sutunlar'),
                'durumlar' => config('isg.kkd_matris.durumlar'),
                'matbuTarih' => $matbuTarih,
            ])->setPaper('a4', 'landscape')->output();

            $ekle('01-Planlar-ve-Matris/01-kkd-secim-matrisi.pdf', '01. Planlar & Matris', 'KKD Seçim Matrisi', $kaynak, $pdf);
        }

        // 01. Yıllık Çalışma Planı & Yıllık Eğitim Planı (ortak YillikPlan şablonu)
        $plan = null;
        $planKaynak = 'Matbu (Şablon)';
        if (in_array('yillik_calisma_plani', $kalemler, true) || in_array('yillik_egitim_plani', $kalemler, true)) {
            $kayitliPlan = $kayitliVarsaKullan
                ? YillikPlan::query()->where('firma_id', $firma->id)->where('yil', $yil)->first()
                : null;
            if ($kayitliPlan) {
                $plan = $kayitliPlan;
                $plan->setRelation('firma', $firma);
                $planKaynak = 'Kayıtlı';
            } else {
                $sablon = YillikPlanSablonu::icerik($firma, $yil);
                $plan = new YillikPlan([
                    'firma_id' => $firma->id,
                    'yil' => $yil,
                    'faaliyetler' => $sablon['faaliyetler'],
                    'egitimler' => $sablon['egitimler'],
                    'degerlendirmeler' => [],
                ]);
                $plan->setRelation('firma', $firma);
            }
        }

        if ($plan && in_array('yillik_calisma_plani', $kalemler, true)) {
            $veri = YillikCalismaBelgeUretici::veri($plan, $kaseBas);
            $veri['matbuTarih'] = $matbuTarih;
            if (! $kaseBas) {
                $veri['kaseUri'] = ['isveren' => null, 'igu' => null, 'hekim' => null];
            } else {
                $veri['kaseUri']['isveren'] = null; // İşveren ıslak imza
            }
            $pdf = Pdf::loadView('pdf.yillik-calisma-plani', $veri)->setPaper('a4', 'landscape')->output();
            $ekle("01-Planlar-ve-Matris/02-yillik-calisma-plani-{$yil}.pdf", '01. Planlar & Matris', "Yıllık Çalışma Planı ({$yil})", $planKaynak, $pdf);
        }

        if ($plan && in_array('yillik_egitim_plani', $kalemler, true)) {
            $veri = YillikEgitimBelgeUretici::veri($plan, $kaseBas);
            $veri['matbuTarih'] = $matbuTarih;
            if (! $kaseBas) {
                $veri['kaseUri'] = ['isveren' => null, 'igu' => null, 'hekim' => null];
            } else {
                $veri['kaseUri']['isveren'] = null;
            }
            $pdf = Pdf::loadView('pdf.yillik-egitim-plani', $veri)->setPaper('a4', 'landscape')->output();
            $ekle("01-Planlar-ve-Matris/03-yillik-egitim-plani-{$yil}.pdf", '01. Planlar & Matris', "Yıllık Eğitim Planı ({$yil})", $planKaynak, $pdf);
        }

        // 02. Çalışan Temsilcisi Seçim Seti (5 boş belge)
        if (in_array('calisan_temsilcisi', $kalemler, true)) {
            $temsilciBaslik = [
                'secim-duyuru-ilani-bos.pdf' => 'Seçim Duyuru İlanı (Boş)',
                'aday-basvuru-dilekcesi-bos.pdf' => 'Aday Başvuru Dilekçesi (Boş)',
                'kesin-aday-listesi-bos.pdf' => 'Kesin Aday Listesi (Boş)',
                'oy-pusulasi-bos.pdf' => 'Oy Pusulası (Boş)',
                'atama-tutanagi-bos.pdf' => 'Seçim Sonuç ve Atama Tutanağı (Boş)',
            ];
            foreach (CalisanTemsilcisiSecimiUretici::bosBelgeler($firma) as $dosya => $icerik) {
                $etiket = $temsilciBaslik[$dosya] ?? Str::headline(pathinfo($dosya, PATHINFO_FILENAME));
                $ekle('02-Gorevlendirme-ve-Temsilci/temsilci-'.$dosya, '02. Görevlendirme & Temsilci', 'Çalışan Temsilcisi — '.$etiket, 'Matbu', $icerik);
            }
        }

        // 02. Görevlendirme / Atama Yazıları
        if (in_array('gorevlendirmeler', $kalemler, true)) {
            $oncelikliRoller = [
                'isveren_vekili',
                'calisan_temsilcisi',
                'risk_degerlendirme_ekibi',
                'yangin_sondurme_ekibi',
                'arama_kurtarma_ekibi',
                'ilk_yardim_ekibi',
                'koruma_ekibi',
            ];
            $tanimliRoller = array_keys(config('isg.atama.roller', []));
            $seciliRoller = array_values(array_intersect($oncelikliRoller, $tanimliRoller));
            if ($seciliRoller === []) {
                $seciliRoller = array_slice($tanimliRoller, 0, 6);
            }

            foreach ($seciliRoller as $rol) {
                $ekipMi = config('isg.atama.roller.'.$rol.'.tip') === 'ekip';
                $kayit = AtamaYazisiUretici::bosKayit($firma, $rol, $ekipMi ? 2 : 1, $tarihlerBos ? null : now()->toDateString());
                $pdf = self::streamIcerik(AtamaYazisiUretici::pdf($kayit, $kaseBas));
                $ekle('02-Gorevlendirme-ve-Temsilci/atama-'.Str::slug($kayit->rolEtiketi()).'.pdf', '02. Görevlendirme & Temsilci', 'Görevlendirme — '.$kayit->rolEtiketi(), 'Matbu', $pdf);
            }
        }

        // 03. Eğitim Katılım + İşbaşı Eğitimi + Sınav Kâğıdı
        if (in_array('egitim_katilim', $kalemler, true)) {
            $temelPdf = self::streamIcerik(EgitimKatilimUretici::firmaBosFormPdf($firma, 'genel', $kaseBas, $kayitliVarsaKullan));
            $ekle('03-Egitim-ve-KKD-Zimmet/01-temel-isg-egitim-katilim-formu.pdf', '03. Eğitim & Zimmet', 'Temel İSG Eğitim Katılım Formu (Boş)', 'Matbu', $temelPdf);

            $isbasiPdf = self::streamIcerik(IsbasiEgitimTutanagiUretici::katilimFormuPdf($firma, [
                'katilimcilar' => [],
                'konular' => [],
                'egitim_tarihi' => $tarihlerBos ? null : now()->toDateString(),
            ]));
            $ekle('03-Egitim-ve-KKD-Zimmet/02-isbasi-egitimi-katilim-formu.pdf', '03. Eğitim & Zimmet', 'İşbaşı Eğitimi Katılım Formu (Boş)', 'Matbu', $isbasiPdf);

            $ozelSoruSayisi = $kayitliVarsaKullan ? EgitimSinavKagidiUretici::firmaOzelSoruSayisi($firma) : 0;

            if ($ozelSoruSayisi >= 20) {
                $onTestPdf = self::streamIcerik(EgitimSinavKagidiUretici::pdf(
                    $firma,
                    'Temel İş Sağlığı ve Güvenliği Eğitimi',
                    $matbuTarih,
                    [],
                    'Ön Test (Seviye Tespit Sınavı)',
                    true,
                ));
                $ekle('03-Egitim-ve-KKD-Zimmet/03a-egitim-on-test-sinav-kagidi.pdf', '03. Eğitim & Zimmet', 'Eğitim Değerlendirme Sınav Kâğıdı — Ön Test (Firmaya Özel 10 Soru)', 'Firmaya Özel', $onTestPdf);

                $sonTestPdf = self::streamIcerik(EgitimSinavKagidiUretici::pdf(
                    $firma,
                    'Temel İş Sağlığı ve Güvenliği Eğitimi',
                    $matbuTarih,
                    [],
                    'Son Test (Değerlendirme Sınavı)',
                    true,
                ));
                $ekle('03-Egitim-ve-KKD-Zimmet/03b-egitim-son-test-sinav-kagidi.pdf', '03. Eğitim & Zimmet', 'Eğitim Değerlendirme Sınav Kâğıdı — Son Test (Firmaya Özel 10 Soru)', 'Firmaya Özel', $sonTestPdf);
            } else {
                $sinavPdf = self::streamIcerik(EgitimSinavKagidiUretici::pdf(
                    $firma,
                    'Temel İş Sağlığı ve Güvenliği Eğitimi',
                    $matbuTarih,
                    [],
                    'Ön Test / Son Test Değerlendirme Sınavı',
                    $kayitliVarsaKullan,
                ));
                $sinavBaslik = $ozelSoruSayisi > 0
                    ? 'Eğitim Değerlendirme Sınav Kâğıdı (Firmaya Özel 10 Soru)'
                    : 'Eğitim Değerlendirme Sınav Kâğıdı (10 Soru)';
                $ekle(
                    '03-Egitim-ve-KKD-Zimmet/03-egitim-degerlendirme-sinav-kagidi.pdf',
                    '03. Eğitim & Zimmet',
                    $sinavBaslik,
                    $ozelSoruSayisi > 0 ? 'Firmaya Özel' : 'Matbu',
                    $sinavPdf,
                );
            }
        }

        // 03. Boş KKD Zimmet Tutanağı
        if (in_array('kkd_zimmet', $kalemler, true)) {
            $pdf = Pdf::loadView('pdf.matbu.kkd-zimmet-tutanagi', [
                'firma' => $firma,
                'matbuTarih' => $matbuTarih,
                'kaseBas' => $kaseBas,
                'iguKase' => $ekipKase['igu'],
            ])->setPaper('a4')->output();
            $ekle('03-Egitim-ve-KKD-Zimmet/04-kkd-zimmet-ve-teslim-tutanagi.pdf', '03. Eğitim & Zimmet', 'KKD Zimmet ve Teslim Tutanağı (Boş 14 Satır)', 'Matbu', $pdf);
        }

        // 04. Çalışma Talimatları (kayıtlı varsa onlar; yoksa genel temel İSG çalışma talimatı)
        if (in_array('calisma_talimatlari', $kalemler, true)) {
            $kayitliTalimatlar = $kayitliVarsaKullan
                ? $firma->talimatlar()->orderBy('baslik')->limit(15)->get()
                : collect();

            if ($kayitliTalimatlar->isNotEmpty()) {
                foreach ($kayitliTalimatlar as $idx => $t) {
                    $pdf = self::streamIcerik(TalimatUretici::pdf($t, $kaseBas, 10));
                    $ekle('04-Talimat-Makine-Kimyasal/talimat-'.str_pad((string) ($idx + 1), 2, '0', STR_PAD_LEFT).'-'.Str::slug($t->baslik).'.pdf', '04. Talimat, Makine & Kimyasal', 'Talimat — '.$t->baslik, 'Kayıtlı', $pdf);
                }
            } else {
                $genelTalimat = self::varsayilanGenelTalimat($firma, $tarihlerBos);
                $pdf = self::streamIcerik(TalimatUretici::pdf($genelTalimat, $kaseBas, 22));
                $ekle('04-Talimat-Makine-Kimyasal/talimat-01-genel-isg-calisma-talimati.pdf', '04. Talimat, Makine & Kimyasal', 'Genel İş Sağlığı ve Güvenliği Çalışma Talimatı', 'Matbu', $pdf);
            }
        }

        // 04. Makine / Ekipman Matbu Evrakları (kayıtlı ekipmanlar)
        if (in_array('makine_matbu', $kalemler, true)) {
            $ay = Carbon::today()->startOfMonth();
            foreach (MatbuEvrakPaketi::ekipmanlar($firma) as $e) {
                try {
                    foreach (EkipmanTebligPaketi::belgeler($e, $ay, false) as $dosya => $icerik) {
                        $ad = $e->ekipman_adi.' — '.match (true) {
                            str_contains($dosya, 'talimat') => 'Çalışma Talimatı',
                            str_contains($dosya, 'kontrol-cizelgesi') => 'Aylık Günlük Kontrol Çizelgesi',
                            str_contains($dosya, 'afisi') => 'Güvenlik Afişi',
                            default => Str::headline(pathinfo($dosya, PATHINFO_FILENAME)),
                        };
                        $ekle('04-Talimat-Makine-Kimyasal/makine-'.Str::slug($e->ekipman_adi).'-'.$dosya, '04. Talimat, Makine & Kimyasal', $ad, 'Kayıtlı Ekipman', $icerik);
                    }
                } catch (Throwable) {
                    // Tek ekipmanda hata olsa da paket devam eder
                }
            }
        }

        // 04. Kimyasal MSDS Özet Afişleri + Depolama Matrisi veya Boş Envanter
        if (in_array('kimyasal_msds', $kalemler, true)) {
            $kimyasallar = MatbuEvrakPaketi::kimyasallar($firma);
            $ozetli = $kimyasallar->filter->ozetVarMi()->values();

            if ($ozetli->isNotEmpty()) {
                foreach ($ozetli as $k) {
                    try {
                        $pdf = KimyasalOzetleri::afisPdf($k);
                        $ekle('04-Talimat-Makine-Kimyasal/msds-afis-'.Str::slug($k->urun_adi).'.pdf', '04. Talimat, Makine & Kimyasal', 'MSDS Özet Afişi — '.$k->urun_adi, 'Kayıtlı Kimyasal', $pdf);
                    } catch (Throwable) {
                        // Devam
                    }
                }
            }

            if ($kimyasallar->count() >= 2) {
                try {
                    $matrisPdf = self::streamIcerik(KimyasalEnvanterUretici::depolamaMatrisiPdf($firma));
                    $ekle('04-Talimat-Makine-Kimyasal/kimyasal-depolama-uyumluluk-matrisi.pdf', '04. Talimat, Makine & Kimyasal', 'Kimyasal Depolama Uyumluluk Matrisi', 'Kayıtlı Kimyasal', $matrisPdf);
                } catch (Throwable) {
                    // Devam
                }
            }

            if ($ozetli->isEmpty()) {
                $bosEnvPdf = Pdf::loadView('pdf.matbu.kimyasal-envanter-bos', [
                    'firma' => $firma,
                    'matbuTarih' => $matbuTarih,
                ])->setPaper('a4', 'landscape')->output();
                $ekle('04-Talimat-Makine-Kimyasal/kimyasal-madde-envanteri-ve-msds-takip-formu.pdf', '04. Talimat, Makine & Kimyasal', 'Kimyasal Madde Envanteri & MSDS Takip Listesi (Boş)', 'Matbu', $bosEnvPdf);
            }
        }

        // 05. İş Kazası Tutanağı & İş Kazası Araştırma / Kök Neden Formu
        if (in_array('is_kazasi_formlari', $kalemler, true)) {
            $tutanakPdf = Pdf::loadView('pdf.matbu.is-kazasi-tutanagi', [
                'firma' => $firma,
                'matbuTarih' => $matbuTarih,
                'kaseBas' => $kaseBas,
                'iguKase' => $ekipKase['igu'],
                'hekimKase' => $ekipKase['hekim'],
            ])->setPaper('a4')->output();
            $ekle('05-Is-Kazasi-ve-Defter/01-is-kazasi-olay-tutanagi.pdf', '05. İş Kazası & Defter', 'İş Kazası Olay Tutanağı (Boş)', 'Matbu', $tutanakPdf);

            $arastirmaPdf = Pdf::loadView('pdf.matbu.is-kazasi-arastirma-formu', [
                'firma' => $firma,
                'matbuTarih' => $matbuTarih,
                'kaseBas' => $kaseBas,
                'iguKase' => $ekipKase['igu'],
                'hekimKase' => $ekipKase['hekim'],
            ])->setPaper('a4')->output();
            $ekle('05-Is-Kazasi-ve-Defter/02-is-kazasi-arastirma-ve-kok-neden-formu.pdf', '05. İş Kazası & Defter', 'İş Kazası Araştırma ve Kök Neden Formu (Boş)', 'Matbu', $arastirmaPdf);
        }

        // 05. Tespit & Öneri Defteri İlk Yazısı
        if (in_array('tespit_oneri_defteri', $kalemler, true)) {
            $defterPdf = Pdf::loadView('pdf.matbu.tespit-oneri-defteri-ilk-yazi', [
                'firma' => $firma,
                'matbuTarih' => $matbuTarih,
                'kaseBas' => $kaseBas,
                'iguKase' => $ekipKase['igu'],
                'hekimKase' => $ekipKase['hekim'],
                'maddeler' => self::ilkDefterMaddeleri($firma),
            ])->setPaper('a4')->output();
            $ekle('05-Is-Kazasi-ve-Defter/03-tespit-ve-oneri-defteri-ilk-yazi.pdf', '05. İş Kazası & Defter', 'Tespit & Öneri Defteri — İlk Başlangıç Yazısı', 'Matbu (6331)', $defterPdf);
        }

        // 06. Şantiye İSG Tebliğ, Malzeme Talep & Evrak Kontrol Formları (5 Form)
        if (in_array('santiye_teblig_formlari', $kalemler, true)) {
            foreach (self::santiyeFormlari() as $form) {
                $formPdf = Pdf::loadView('pdf.matbu.santiye-teblig-formu', [
                    'firma' => $firma,
                    'form' => $form,
                    'matbuTarih' => $matbuTarih,
                    'kaseBas' => $kaseBas,
                    'iguKase' => $ekipKase['igu'],
                ])->setPaper('a4')->output();

                $ekle(
                    '06-Santiye-Teblig-ve-Kontrol-Formlari/'.$form['dosya'],
                    '06. Şantiye İSG Tebliğ & Kontrol',
                    self::santiyeFormBasligi($form),
                    'Matbu (Şantiye)',
                    $formPdf,
                );
            }
        }

        return $sonuc;
    }

    /**
     * Klasörlü ZIP Paketi (Kapak + İçindekiler/Teslim Tutanağı + her evrak ayrı PDF).
     *
     * @param  array<int, string>  $secilenKalemler
     */
    public static function zip(
        Firma $firma,
        array $secilenKalemler = [],
        bool $kaseBas = false,
        bool $tarihlerBos = true,
        bool $kayitliVarsaKullan = true,
    ): StreamedResponse {
        $belgeler = self::belgeler($firma, $secilenKalemler, $kaseBas, $tarihlerBos, $kayitliVarsaKullan);
        $matbuTarih = $tarihlerBos ? self::MATBU_TARIH : now()->format('d.m.Y');
        $kapak = self::kapakPdf($firma, $belgeler, $matbuTarih, $kaseBas);

        $ham = tempnam(sys_get_temp_dir(), 'mehse-matbu-zip');
        @unlink($ham);
        $zipYolu = $ham.'.zip';
        $zip = new ZipArchive;
        if ($zip->open($zipYolu, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Matbu evrak paketi ZIP dosyası oluşturulamadı.');
        }

        $zip->addFromString('00-KAPAK-VE-TESLIM-TUTANAGI.pdf', $kapak);
        foreach ($belgeler as $b) {
            $zip->addFromString($b['yol'], $b['pdf']);
        }
        $zip->close();

        $ad = 'matbu-baslangic-paketi-'.Str::slug(Str::limit($firma->kisa_ad ?: $firma->unvan, 40, '')).'-'.now()->format('Y-m-d').'.zip';

        return response()->streamDownload(function () use ($zipYolu): void {
            if (is_file($zipYolu)) {
                readfile($zipYolu);
                @unlink($zipYolu);
            }
        }, $ad, ['Content-Type' => 'application/zip']);
    }

    /**
     * Tek Birleşik Yazdırılabilir PDF (Kapak + İçindekiler + Teslim Tutanağı + tüm seçili evraklar, sayfa numaralı).
     *
     * @param  array<int, string>  $secilenKalemler
     */
    public static function birlesikPdf(
        Firma $firma,
        array $secilenKalemler = [],
        bool $kaseBas = false,
        bool $tarihlerBos = true,
        bool $kayitliVarsaKullan = true,
    ): StreamedResponse {
        $belgeler = self::belgeler($firma, $secilenKalemler, $kaseBas, $tarihlerBos, $kayitliVarsaKullan);
        $matbuTarih = $tarihlerBos ? self::MATBU_TARIH : now()->format('d.m.Y');
        $kapak = self::kapakPdf($firma, $belgeler, $matbuTarih, $kaseBas);

        $pdfler = array_merge([$kapak], array_column($belgeler, 'pdf'));
        $birlesik = self::fpdiBirlestir($pdfler);

        $ad = 'matbu-baslangic-paketi-'.Str::slug(Str::limit($firma->kisa_ad ?: $firma->unvan, 40, '')).'-'.now()->format('Y-m-d').'.pdf';

        return response()->streamDownload(fn () => print ($birlesik), $ad, ['Content-Type' => 'application/pdf']);
    }

    /** @param  array<int, array{yol: string, grup: string, ad: string, kaynak: string, pdf: string, sayfa: int}>  $belgeler */
    private static function kapakPdf(Firma $firma, array $belgeler, string $matbuTarih, bool $kaseBas): string
    {
        $ekipKase = self::kaseYollari($firma, $kaseBas);

        $olustur = function (int $kapakSayfa) use ($firma, $belgeler, $matbuTarih, $kaseBas, $ekipKase): string {
            $sayfa = $kapakSayfa + 1;
            $icindekiler = [];
            foreach ($belgeler as $b) {
                $bitis = $sayfa + $b['sayfa'] - 1;
                $icindekiler[] = [
                    'grup' => $b['grup'],
                    'ad' => $b['ad'],
                    'kaynak' => $b['kaynak'],
                    'sayfa_aralik' => $b['sayfa'] > 1 ? "{$sayfa}–{$bitis}" : (string) $sayfa,
                ];
                $sayfa = $bitis + 1;
            }

            return Pdf::loadView('pdf.matbu.teslim-kapak', [
                'firma' => $firma,
                'icindekiler' => $icindekiler,
                'toplamSayfa' => $sayfa - 1,
                'matbuTarih' => $matbuTarih,
                'kaseBas' => $kaseBas,
                'igu' => $firma->igu,
                'iguKase' => $ekipKase['igu'],
            ])->setPaper('a4')->output();
        };

        $kapak = $olustur(1);
        $kapakSayfa = self::sayfaSayisi($kapak);
        if ($kapakSayfa !== 1) {
            $kapak = $olustur($kapakSayfa);
        }

        return $kapak;
    }

    /** @param  array<int, string>  $pdfler */
    private static function fpdiBirlestir(array $pdfler): string
    {
        $toplam = array_sum(array_map(self::sayfaSayisi(...), $pdfler));
        $fpdi = new Fpdi;
        $fpdi->SetAutoPageBreak(false);
        $fpdi->SetFont('Helvetica', '', 7);
        $fpdi->SetTextColor(100, 116, 139);
        $no = 0;

        foreach ($pdfler as $icerik) {
            try {
                $adet = $fpdi->setSourceFile(StreamReader::createByString($icerik));
                for ($i = 1; $i <= $adet; $i++) {
                    $tpl = $fpdi->importPage($i);
                    $boyut = $fpdi->getTemplateSize($tpl);
                    $fpdi->AddPage($boyut['orientation'], [$boyut['width'], $boyut['height']]);
                    $fpdi->useTemplate($tpl);
                    $no++;
                    $fpdi->SetXY(0, $boyut['height'] - 4.5);
                    $fpdi->Cell($boyut['width'] - 6, 3, 'Sayfa '.$no.' / '.$toplam, 0, 0, 'R');
                }
            } catch (Throwable) {
                // Uyumsuz PDF sayfası birleştirmeyi kırmasın
            }
        }

        return $fpdi->Output('S');
    }

    private static function sayfaSayisi(string $pdf): int
    {
        try {
            return max(1, (new Fpdi)->setSourceFile(StreamReader::createByString($pdf)));
        } catch (Throwable) {
            return 1;
        }
    }

    private static function streamIcerik(StreamedResponse $yanit): string
    {
        ob_start();
        $yanit->sendContent();

        return (string) ob_get_clean();
    }

    /** @return array{igu: ?string, hekim: ?string} */
    private static function kaseYollari(Firma $firma, bool $kaseBas): array
    {
        if (! $kaseBas) {
            return ['igu' => null, 'hekim' => null];
        }

        $coz = static function (?string $yol): ?string {
            if (! $yol) {
                return null;
            }
            $tam = storage_path('app/public/'.$yol);

            return is_file($tam) ? $tam : null;
        };

        return [
            'igu' => $coz($firma->igu?->kase_gorseli ?: ($firma->igu?->imza_gorseli ?: $firma->user?->kase_gorseli)),
            'hekim' => $coz($firma->isyeriHekimi?->kase_gorseli ?: $firma->isyeriHekimi?->imza_gorseli),
        ];
    }

    private static function varsayilanKkdMatrisi(Firma $firma): KkdMatrisi
    {
        $gruplar = config('isg.kkd_matris.is_kalemleri', []);
        $satirlar = [];

        // 1) Firma üzerinde seçili şantiye/iş kalemleri varsa doğrudan onlara göre KKD matrisi kur
        $seciliAnahtarlar = array_values(array_filter((array) ($firma->is_kalemleri ?? [])));
        if ($seciliAnahtarlar !== []) {
            foreach ($gruplar as $grupAdi => $maddeler) {
                foreach ($maddeler as $madde) {
                    if (! empty($madde['anahtar']) && ! empty($madde['ad']) && in_array($madde['anahtar'], $seciliAnahtarlar, true)) {
                        $satirlar[] = KkdMatrisiUretici::satirOlustur($grupAdi, (string) $madde['ad']);
                    }
                }
            }
        }

        // 2) Seçili iş kalemi yoksa NACE sektörüne göre (şantiye/inşaat veya boş NACE'de İnşaat / Şantiye) doldur
        if ($satirlar === []) {
            $naceGrubu = NaceGrubu::bul($firma->nace_kodu);
            $hedefGrup = match ($naceGrubu) {
                'insaat', null => 'İnşaat / Şantiye',
                'metal', 'plastik', 'ahsap', 'tekstil', 'kimya', 'mineral', 'basim', 'enerji' => 'İmalat / Fabrika',
                'gida', 'tarim' => 'Gıda / Tarım / Ormancılık',
                'ofis', 'ticaret', 'tasima', 'konaklama', 'temizlik', 'egitim', 'saglik' => 'Genel / Hizmet / Lojistik',
                default => 'İnşaat / Şantiye',
            };
            if (! isset($gruplar[$hedefGrup])) {
                $hedefGrup = array_key_first($gruplar) ?: '';
            }

            if ($hedefGrup !== '' && isset($gruplar[$hedefGrup])) {
                foreach ($gruplar[$hedefGrup] as $madde) {
                    if (! empty($madde['ad'])) {
                        $satirlar[] = KkdMatrisiUretici::satirOlustur($hedefGrup, (string) $madde['ad']);
                    }
                }
            }
        }

        $m = new KkdMatrisi([
            'firma_id' => $firma->id,
            'genel_not' => 'İşyerinde yapılan işlere göre asgari KKD gereklilikleridir; risk değerlendirmesi ile güncellenir.',
            'satirlar' => $satirlar,
        ]);
        $m->setRelation('firma', $firma);

        return $m;
    }

    private static function varsayilanGenelTalimat(Firma $firma, bool $tarihlerBos): Talimat
    {
        $t = new Talimat([
            'firma_id' => $firma->id,
            'dokuman_no' => 'TLM-GENEL-01',
            'baslik' => 'Genel İş Sağlığı ve Güvenliği Çalışma Talimatı',
            'yayin_tarihi' => $tarihlerBos ? null : now()->toDateString(),
            'maddeler' => [
                'İşyerinde belirlenen tüm iş sağlığı ve güvenliği kurallarına, ikaz levhalarına ve yazılı çalışma talimatlarına eksiksiz uyunuz.',
                'İşe başlamadan önce çalışma alanınızı, kullanacağınız makine, ekipman ve el aletlerini gözle kontrol ediniz; arızalı ekipmanı kullanmayınız ve amirinize bildiriniz.',
                'Göreviniz için tarafınıza zimmetlenen CE belgeli Kişisel Koruyucu Donanımları (KKD) çalışma boyunca kesintisiz kullanınız.',
                'Makine koruyucularını, acil durdurma butonlarını ve emniyet sensörlerini kesinlikle devre dışı bırakmayınız; makine çalışırken bakım, temizlik veya ayar yapmayınız.',
                'Yüksekte çalışma, sıcak çalışma, kapalı alan, elektrik ve LOTO (kilitleme-etiketleme) gerektiren işlere yazılı İş İzni (PTW) alınmadan başlamayınız.',
                'Kimyasal maddeleri orijinal ve etiketli ambalajlarında saklayınız; kullanmadan önce Türkçe Güvenlik Bilgi Formu (GBF/MSDS) kurallarına uyunuz.',
                'Acil çıkış yolları, yangın söndürme tüpleri, elektrik panoları ve ilk yardım dolaplarının önünü daima açık ve erişilebilir tutunuz.',
                'Gördüğünüz tehlikeli durumları, ramak kala olayları ve her türlü iş kazasını derhal işverene / İSG birimine bildiriniz.',
                'Acil durum alarmı çaldığında ekipmanı güvenle durdurup panik yapmadan Acil Durum Toplanma Alanına gidiniz.',
            ],
        ]);
        $t->setRelation('firma', $firma);

        return $t;
    }

    /** @return array<int, array{konu: string, dayanak: string, metin: string}> */
    private static function ilkDefterMaddeleri(Firma $firma): array
    {
        $sinif = $firma->tehlike_sinifi ?: 'tehlikeli';
        $rdYil = match ($sinif) { 'cok_tehlikeli' => 2, 'tehlikeli' => 4, default => 6 };
        $egSaat = match ($sinif) { 'cok_tehlikeli' => '16 saat (yılda 1)', 'tehlikeli' => '12 saat (2 yılda 1)', default => '8 saat (3 yılda 1)' };
        $ek2Yil = match ($sinif) { 'cok_tehlikeli' => 'yılda 1', 'tehlikeli' => '3 yılda 1', default => '5 yılda 1' };
        $ekipOran = match ($sinif) { 'cok_tehlikeli' => 30, 'tehlikeli' => 40, default => 50 };
        $ilkYardimOran = match ($sinif) { 'cok_tehlikeli' => 10, 'tehlikeli' => 15, default => 20 };

        return [
            [
                'konu' => 'Risk Değerlendirmesi (RD)',
                'dayanak' => '6331 m.10 · RD Yön. m.6 & m.12',
                'metin' => "İşyerine özgü Risk Değerlendirmesi hazırlanmalı, çalışanlara tebliğ edilmeli ve en geç {$rdYil} yılda bir (veya iş kazası/proses değişikliğinde derhal) yenilenmelidir.",
            ],
            [
                'konu' => 'Acil Durum Planı, Ekipler & Tatbikat',
                'dayanak' => '6331 m.11 · ADHY m.11–14',
                'metin' => "Acil Durum Planı (ADEP) ve tahliye krokisi hazırlanmalı; her {$ekipOran} çalışana 1 Söndürme/Kurtarma/Koruma destek elemanı ve her {$ilkYardimOran} çalışana 1 sertifikalı ilk yardımcı görevlendirilmeli; yılda en az 1 tatbikat yapılmalıdır.",
            ],
            [
                'konu' => 'İSG Eğitimleri & İşbaşı Eğitimi',
                'dayanak' => '6331 m.17 · İSG Eğitim Yön.',
                'metin' => "Yeni işe başlayan her çalışana fiilen işe başlamadan en az 2 saat uygulamalı işbaşı eğitimi ve tehlike sınıfına uygun {$egSaat} temel İSG eğitimi verilerek belgelendirilmelidir.",
            ],
            [
                'konu' => 'Sağlık Gözetimi (EK-2 Muayene)',
                'dayanak' => '6331 m.15 · İşyeri Hekimi Yön.',
                'metin' => "Tüm çalışanların işe giriş ve {$ek2Yil} periyodik EK-2 sağlık muayeneleri (özel politika gruplarında 6 ayda 1) işyeri hekimi tarafından tamamlanmalıdır.",
            ],
            [
                'konu' => 'İş Ekipmanları Periyodik Kontrolleri',
                'dayanak' => 'İş Ekipmanları Yön. EK-III',
                'metin' => 'Basınçlı kaplar, kaldırma-iletme araçları, elektrik tesisatı, topraklama, paratoner ve yangın tesisatının yetkili (EKİPNET kayıtlı) kişilerce yıllık periyodik kontrolleri yaptırılmalıdır.',
            ],
            [
                'konu' => 'KKD Matrisi & Zimmet Tutanakları',
                'dayanak' => 'KKD Yön. m.6–8',
                'metin' => 'İş kollarına uygun CE belgeli (AB 2016/425) KKD\'ler çalışanlara ücretsiz ve ıslak imzalı zimmet tutanağı ile teslim edilerek kullanım takibi yapılmalıdır.',
            ],
            [
                'konu' => 'Çalışan Temsilcisi & İSG Kurulu',
                'dayanak' => '6331 m.20 & m.22',
                'metin' => 'Çalışan sayısına uygun Çalışan Temsilcisi seçimle belirlenip yazılı görevlendirilmeli; 50 ve üzeri çalışanda İSG Kurulu oluşturularak düzenli toplantı tutanakları tutulmalıdır.',
            ],
            [
                'konu' => 'İş Kazası & Meslek Hastalığı Bildirimi',
                'dayanak' => '6331 m.14 · 5510 m.13',
                'metin' => 'İş kazaları kazadan sonraki 3 iş günü içinde e-SGK üzerinden SGK\'ya bildirilmeli, kaza tutanağı ile kök neden araştırması düzenlenip İSG dosyasında saklanmalıdır.',
            ],
        ];
    }
}
