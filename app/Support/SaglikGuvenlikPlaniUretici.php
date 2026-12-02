<?php

namespace App\Support;

use App\Models\Firma;
use App\Models\SaglikGuvenlikPlani as SgpModel;
use Barryvdh\DomPDF\Facade\Pdf;
use Closure;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Illuminate\Support\Str;
use PhpOffice\PhpWord\IOFactory as WordIO;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\SimpleType\Jc;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Yapı İşlerinde İş Sağlığı ve Güvenliği Yönetmeliği (m.5, m.7, m.8, Ek-1, Ek-2, Ek-3)
 * kapsamında Sağlık ve Güvenlik Planı (SGP) PDF üretici.
 */
class SaglikGuvenlikPlaniUretici
{
    /**
     * Yapı İşlerinde İSG Yönetmeliği Ek-1 & Ek-2 kapsamındaki standart yapı iş fazları.
     *
     * @return array<string, array{baslik: string, tehlikeler: string, onlemler: string, kkd: string}>
     */
    public static function isFazlari(): array
    {
        return [
            'santiye_kurulum' => [
                'baslik' => '1. Şantiye Kurulumu, Geçici Elektrik ve Çevre Güvenliği',
                'tehlikeler' => 'Yetkisiz giriş, kaçak elektrik akımı, şantiye içi araç-yaya çarpışması, yangın',
                'onlemler' => 'Şantiye çevresi en az 2 m perde ile kapatılır, giriş-çıkış kontrol altına alınır. Tüm tali panolarda 30 mA kaçak akım rölesi bulundurulur ve topraklama ölçümü yapılır. Araç ve yaya yolları ayrılır.',
                'kkd' => 'Baret (EN 397), Reflektörlü Yelek, Çelik Burunlu Ayakkabı (S3)',
            ],
            'kazi_temel' => [
                'baslik' => '2. Kazı, Hafriyat, İksa ve Temel Çalışmaları (Ek-2 Özel Risk)',
                'tehlikeler' => 'Toprak kayması / göçük, yeraltı enerji ve doğalgaz hatları, kazı çukuruna düşme',
                'onlemler' => '1,50 metreden derin kazılarda yan yüzeyler şevlendirilir veya iksa sistemi kurulur. Kazı kenarına 1 m mesafede malzeme istiflenmez, kenar korkulukları ve gece ikaz lambaları tesis edilir. Kazı öncesi altyapı planları kontrol edilir.',
                'kkd' => 'Baret (EN 397), S3 İş Ayakkabısı, Toz Maskesi (FFP2), Koruyucu Gözlük',
            ],
            'kalip_demir_beton' => [
                'baslik' => '3. Kalıp, Donatı (Demir) ve Beton Döküm İşleri',
                'tehlikeler' => 'Filiz demirlerine saplanma, kalıp çökmesi, beton pompası bom teması, yüksekten düşme',
                'onlemler' => 'Açıkta kalan filiz demirlerine mantar koruyucu başlık takılır. Kalıp sökümü yetkili teknik nezaretçi kontrolünde yapılır. Beton pompası ayakları tam açılır, enerji nakil hatlarına güvenli mesafe korunur.',
                'kkd' => 'Baret, Kesilmeye Dirençli Eldiven (EN 388), S3 Çelik Tabanlı Bot, Emniyet Kemeri',
            ],
            'yuksekte_iskele' => [
                'baslik' => '4. Yüksekte Çalışma, Cephe İskelesi, Çatı ve Kenar Koruma (Ek-2 Özel Risk)',
                'tehlikeler' => 'Döşeme boşluklarından, iskeleden veya çatıdan düşme, yukarıdan malzeme düşmesi',
                'onlemler' => 'Asansör, aydınlık ve şaft boşlukları sağlam korkuluk (110 cm üst, 55 cm ara, 15 cm topuk levhası) ve güvenlik ağı ile kapatılır. Cephe iskeleleri TS EN 12810/12811 standardına uygun kurulur ve yeşil/kırmızı etiketle kontrol edilir.',
                'kkd' => 'Paraşüt Tipi Tam Vücut Emniyet Kemeri (EN 361), Çift Kollu Şok Emicili Lanyard, Çene Bantlı Baret',
            ],
            'vinc_kaldirma' => [
                'baslik' => '5. Kule Vinç, Mobil Vinç ve Ağır Yük Kaldırma Operasyonları',
                'tehlikeler' => 'Yükün devrilmesi / düşmesi, sapan kopması, rüzgar etkisi, bom çarpışması',
                'onlemler' => 'Kaldırma ekipmanlarının yılda en az 1 kez periyodik kontrolü yapılır. Yük altında insan bulundurulmaz, eğitimli işaretçi/sapancı görevlendirilir. Rüzgar hızı 50 km/s üzerinde vinç operasyonu durdurulur.',
                'kkd' => 'Baret, Mekanik Koruyucu Eldiven, Reflektörlü Yelek, S3 Ayakkabı',
            ],
            'elektrik_mekanik' => [
                'baslik' => '6. Elektrik Tesisatı, Mekanik Montaj ve Sıcak İş / Kaynak Çalışmaları',
                'tehlikeler' => 'Elektrik çarpması, ark parlaması, yangın/patlama, kaynak gazı solunumu',
                'onlemler' => 'Sıcak iş ve enerji kesme (EKED/LOTO) için İş İzin Formu (PTW) düzenlenir. Oksi-asetilen tüplerinde alev geri tepme valfi kullanılır, çalışma alanında yangın tüpü bulundurulur.',
                'kkd' => 'Kaynak Maskesi, Yanmaz Deri Önlük/Eldiven, İzole Eldiven ve Ayakkabı',
            ],
            'ince_isler_boya' => [
                'baslik' => '7. Duvar, Sıva, Boya, Kimyasal ve İnce İşler',
                'tehlikeler' => 'Kimyasal buhar/toz maruziyeti, seyyar merdivenden düşme, yetersiz aydınlatma',
                'onlemler' => 'Kimyasalların GBF (MSDS) formları sahada bulundurulur, kapalı alanlarda cebri havalandırma sağlanır. Seyyar A tipi merdivenler yerine korkuluklu platform tercih edilir.',
                'kkd' => 'Organik Buhar/Toz Maskesi, Kimyasal Eldiven (EN 374), Koruyucu Gözlük',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function fazSecenekleri(): array
    {
        return collect(static::isFazlari())
            ->mapWithKeys(fn (array $f, string $k) => [$k => $f['baslik']])
            ->all();
    }

    /**
     * Yapı İşlerinde İSG Yönetmeliği m.8 uyarınca Ek-3 Bildirim zorunluluğu hesabı.
     * (>30 iş günü ve devamlı >20 çalışan) VEYA (>500 yevmiye).
     */
    public static function ek3BildirimZorunluMu(int $sureGun, int $azamiCalisan, int $toplamYevmiye): bool
    {
        return ($sureGun > 30 && $azamiCalisan > 20) || $toplamYevmiye > 500;
    }

    /**
     * @param  array{
     *     santiye_adi?: ?string,
     *     santiye_adresi?: ?string,
     *     proje_muduru?: ?string,
     *     hazirlik_koordinatoru?: ?string,
     *     uygulama_koordinatoru?: ?string,
     *     baslangic_tarihi?: ?string,
     *     tahmini_sure_gun?: int|string|null,
     *     azami_calisan?: int|string|null,
     *     toplam_yevmiye?: int|string|null,
     *     taseron_sayisi?: int|string|null,
     *     fazlar?: array<int, string>,
     *     ozel_kurallar?: ?string,
     * }  $veri
     */
    public static function pdf(Firma $firma, array $veri = []): StreamedResponse
    {
        $firma->loadMissing(['igu', 'isyeriHekimi', 'dsp', 'taseronlar', 'acilEkipler.uyeler']);

        $sureGun = max(1, (int) ($veri['tahmini_sure_gun'] ?? 90));
        $azamiCalisan = max(1, (int) ($veri['azami_calisan'] ?? ($firma->calisan_sayisi ?: 25)));
        $toplamYevmiye = max(1, (int) ($veri['toplam_yevmiye'] ?? ($sureGun * $azamiCalisan)));

        $secilenFazAnahtarlari = ! empty($veri['fazlar']) && is_array($veri['fazlar'])
            ? $veri['fazlar']
            : array_keys(static::isFazlari());

        $tumFazlar = static::isFazlari();
        $fazlar = collect($secilenFazAnahtarlari)
            ->map(fn (string $k) => $tumFazlar[$k] ?? null)
            ->filter()
            ->values()
            ->all();

        $sonRisk = $firma->riskDegerlendirmeleri()
            ->with('maddeler')
            ->latest('rapor_tarihi')
            ->latest('id')
            ->first();

        $oncelikliRiskler = $sonRisk
            ? $sonRisk->maddeler->sortByDesc(fn ($m) => (float) ($m->puan ?? ((float) $m->olasilik * (float) ($m->frekans ?: 1) * (float) $m->siddet)))->take(12)->values()
            : collect();

        $isverenAd = $firma->isveren_vekili ?: ($firma->isveren_ad ?: '—');

        $pdf = Pdf::loadView('pdf.saglik-guvenlik-plani', [
            'firma' => $firma,
            'veri' => [
                'santiye_adi' => ! empty($veri['santiye_adi']) ? $veri['santiye_adi'] : ($firma->unvan.' Şantiyesi'),
                'santiye_adresi' => ! empty($veri['santiye_adresi']) ? $veri['santiye_adresi'] : ($firma->adres ?: $firma->il),
                'proje_tanimi' => $veri['proje_tanimi'] ?? null,
                'isin_sahibi' => $veri['isin_sahibi'] ?? null,
                'yapi_denetim_firmasi' => $veri['yapi_denetim_firmasi'] ?? null,
                'tebligat_adresi' => $veri['tebligat_adresi'] ?? null,
                'tel_fax' => $veri['tel_fax'] ?? null,
                'web_adresi' => $veri['web_adresi'] ?? null,
                'proje_muduru' => ! empty($veri['proje_muduru']) ? $veri['proje_muduru'] : $isverenAd,
                'proje_sorumlusu_detay' => $veri['proje_sorumlusu_detay'] ?? null,
                'hazirlik_koordinatoru' => ! empty($veri['hazirlik_koordinatoru']) ? $veri['hazirlik_koordinatoru'] : ($firma->igu?->ad_soyad ?: '—'),
                'hazirlik_koordinatoru_detay' => $veri['hazirlik_koordinatoru_detay'] ?? null,
                'uygulama_koordinatoru' => ! empty($veri['uygulama_koordinatoru']) ? $veri['uygulama_koordinatoru'] : ($firma->igu?->ad_soyad ?: '—'),
                'uygulama_koordinatoru_detay' => $veri['uygulama_koordinatoru_detay'] ?? null,
                'calisan_temsilcisi' => $veri['calisan_temsilcisi'] ?? null,
                'ana_yuklenici' => $veri['ana_yuklenici'] ?? null,
                'baslangic_tarihi' => ! empty($veri['baslangic_tarihi']) ? $veri['baslangic_tarihi'] : now()->format('d.m.Y'),
                'bitis_tarihi' => $veri['bitis_tarihi'] ?? null,
                'duzenleme_tarihi' => ! empty($veri['duzenleme_tarihi']) ? $veri['duzenleme_tarihi'] : now()->format('d.m.Y'),
                'dokuman_no' => ! empty($veri['dokuman_no']) ? $veri['dokuman_no'] : ('SGP-'.now()->format('Y').'-'.str_pad((string) $firma->id, 3, '0', STR_PAD_LEFT)),
                'revizyon_no' => $veri['revizyon_no'] ?? '00',
                'tahmini_sure_gun' => $sureGun,
                'azami_calisan' => $azamiCalisan,
                'toplam_yevmiye' => $toplamYevmiye,
                'taseron_sayisi' => (int) ($veri['taseron_sayisi'] ?? $firma->taseronlar->where('aktif', true)->count()),
                'ek3_zorunlu' => static::ek3BildirimZorunluMu($sureGun, $azamiCalisan, $toplamYevmiye),
                'ozel_kurallar' => $veri['ozel_kurallar'] ?? null,
                'kayitli_alt_isverenler' => $veri['kayitli_alt_isverenler'] ?? [],
                'kendi_namina_calisanlar' => $veri['kendi_namina_calisanlar'] ?? [],
            ],
            'fazlar' => $fazlar,
            'taseronlar' => $firma->taseronlar->where('aktif', true)->values(),
            'oncelikliRiskler' => $oncelikliRiskler,
        ])->setPaper('a4');

        $dompdf = $pdf->getDomPDF();
        $dompdf->render();
        $dompdf->getCanvas()->page_script(function ($pageNumber, $pageCount, $canvas, $fontMetrics): void {
            $font = $fontMetrics->getFont('DejaVu Sans', 'normal');
            $canvas->text(485, 820, "Sayfa {$pageNumber} / {$pageCount}", $font, 7.5, [0.35, 0.4, 0.48]);
        });

        $dosyaAdi = 'saglik-guvenlik-plani-'.Str::slug($firma->secimEtiketi()).'.pdf';

        return response()->streamDownload(fn () => print ($dompdf->output()), $dosyaAdi);
    }

    /** Kayıtlı SGP modelini PDF üreticisinin beklediği diziye çevirir. */
    public static function kayitVerisi(SgpModel $sgp): array
    {
        $kisiDetay = fn (?string $tc, ?string $meslek, ?string $gsm): ?string => collect([
            filled($tc) ? 'T.C.: '.$tc : null,
            filled($meslek) ? $meslek : null,
            filled($gsm) ? 'Tel: '.$gsm : null,
        ])->filter()->implode(' · ') ?: null;

        $altlar = is_array($sgp->alt_isverenler) ? $sgp->alt_isverenler : [];

        return [
            'dokuman_no' => $sgp->dokuman_no ?: SgpModel::sonrakiDokumanNo($sgp->firma),
            'revizyon_no' => $sgp->revizyon_no ?: '00',
            'duzenleme_tarihi' => $sgp->hazirlama_tarihi?->format('d.m.Y') ?? now()->format('d.m.Y'),
            'santiye_adi' => $sgp->proje_adi ?: ($sgp->firma->unvan.' Şantiyesi'),
            'santiye_adresi' => $sgp->yapi_acik_adresi ?: ($sgp->firma->adres ?: $sgp->firma->il),
            'proje_tanimi' => $sgp->proje_tanimi,
            'isin_sahibi' => $sgp->isin_sahibi,
            'yapi_denetim_firmasi' => $sgp->yapi_denetim_firmasi,
            'tebligat_adresi' => $sgp->tebligat_adresi,
            'tel_fax' => $sgp->tel_fax,
            'web_adresi' => $sgp->web_adresi,
            'baslangic_tarihi' => $sgp->proje_baslama_tarihi?->format('d.m.Y') ?? now()->format('d.m.Y'),
            'bitis_tarihi' => $sgp->proje_bitis_tarihi?->format('d.m.Y'),
            'proje_muduru' => $sgp->proje_sorumlusu_adi ?: ($sgp->firma->isveren_vekili ?: ($sgp->firma->isveren_ad ?: '—')),
            'proje_sorumlusu_detay' => $kisiDetay($sgp->proje_sorumlusu_tc, $sgp->proje_sorumlusu_meslek, $sgp->proje_sorumlusu_gsm),
            'hazirlik_koordinatoru' => $sgp->hazirlik_koordinatoru_adi ?: ($sgp->firma->igu?->ad_soyad ?: '—'),
            'hazirlik_koordinatoru_detay' => $kisiDetay($sgp->hazirlik_koordinatoru_tc, $sgp->hazirlik_koordinatoru_meslek, $sgp->hazirlik_koordinatoru_gsm),
            'uygulama_koordinatoru' => $sgp->uygulama_koordinatoru_adi ?: ($sgp->firma->igu?->ad_soyad ?: '—'),
            'uygulama_koordinatoru_detay' => $kisiDetay($sgp->uygulama_koordinatoru_tc, $sgp->uygulama_koordinatoru_meslek, $sgp->uygulama_koordinatoru_gsm),
            'calisan_temsilcisi' => filled($sgp->calisan_temsilcisi_adi)
                ? trim($sgp->calisan_temsilcisi_adi.' '.($kisiDetay($sgp->calisan_temsilcisi_tc, $sgp->calisan_temsilcisi_gorevi, $sgp->calisan_temsilcisi_gsm) ? '('.$kisiDetay($sgp->calisan_temsilcisi_tc, $sgp->calisan_temsilcisi_gorevi, $sgp->calisan_temsilcisi_gsm).')' : ''))
                : null,
            'ana_yuklenici' => filled($sgp->ana_yuklenici_unvani) ? trim($sgp->ana_yuklenici_unvani.($sgp->ana_yuklenici_sgk_no ? ' · SGK: '.$sgp->ana_yuklenici_sgk_no : '').($sgp->ana_yuklenici_isveren ? ' · Yetkili: '.$sgp->ana_yuklenici_isveren : '')) : null,
            'tahmini_sure_gun' => (int) ($sgp->tahmini_sure_gun ?: 90),
            'azami_calisan' => (int) ($sgp->azami_calisan ?: 25),
            'toplam_yevmiye' => (int) ($sgp->toplam_yevmiye ?: 600),
            'taseron_sayisi' => count($altlar) ?: $sgp->firma->taseronlar()->where('aktif', true)->count(),
            'fazlar' => is_array($sgp->fazlar) && $sgp->fazlar !== [] ? $sgp->fazlar : array_keys(static::isFazlari()),
            'ozel_kurallar' => $sgp->ozel_kurallar,
            'kayitli_alt_isverenler' => $altlar,
            'kendi_namina_calisanlar' => is_array($sgp->kendi_namina_calisanlar) ? $sgp->kendi_namina_calisanlar : [],
        ];
    }

    /** Veritabanına kayıtlı SGP'den resmi PDF üretir. */
    public static function kayittanPdf(SgpModel $sgp): StreamedResponse
    {
        $sgp->loadMissing(['firma.igu', 'firma.isyeriHekimi', 'firma.dsp', 'firma.taseronlar']);

        return static::pdf($sgp->firma, static::kayitVerisi($sgp));
    }

    /** Veritabanına kayıtlı SGP'den düzenlenebilir Word (.docx) belgesi üretir. */
    public static function kayittanWord(SgpModel $sgp): StreamedResponse
    {
        $sgp->loadMissing(['firma.igu', 'firma.isyeriHekimi']);
        $firma = $sgp->firma;
        $v = static::kayitVerisi($sgp);
        $tumFazlar = static::isFazlari();
        $fazlar = collect($v['fazlar'])->map(fn (string $k) => $tumFazlar[$k] ?? null)->filter()->values()->all();

        $word = new PhpWord;
        $word->setDefaultFontName('Arial');
        $word->setDefaultFontSize(9);

        $kenar = ['borderSize' => 6, 'borderColor' => '94A3B8', 'cellMargin' => 70];
        $baslikBg = ['bgColor' => 'E2E8F0', 'valign' => 'center'];
        $etiketBg = ['bgColor' => 'F1F5F9'];
        $h2 = ['bold' => true, 'size' => 10.5, 'color' => '0F172A'];
        $h2p = ['spaceBefore' => 180, 'spaceAfter' => 60];

        $bolum = $word->addSection(['marginTop' => 600, 'marginBottom' => 650, 'marginLeft' => 650, 'marginRight' => 650]);
        $bolum->addFooter()->addPreserveText(
            'Yapı İşleri Sağlık ve Güvenlik Planı (SGP) · '.($firma?->unvan ?? '').' · '.$v['dokuman_no'].' Rev.'.$v['revizyon_no'].' · Sayfa {PAGE} / {NUMPAGES}',
            ['size' => 7, 'color' => '64748B'], ['alignment' => Jc::END]
        );

        $bolum->addText('YAPI İŞLERİ SAĞLIK VE GÜVENLİK PLANI (SGP)', ['bold' => true, 'size' => 13, 'color' => '0F172A'], ['alignment' => Jc::CENTER, 'spaceAfter' => 40]);
        $bolum->addText('6331 Sayılı İSG Kanunu ve Yapı İşlerinde İSG Yönetmeliği (m.5, m.7, m.8, Ek-1, Ek-2, Ek-3)', ['size' => 8.5, 'color' => '475569'], ['alignment' => Jc::CENTER, 'spaceAfter' => 160]);

        $bolum->addText('1. PROJE / ŞANTİYE KÜNYESİ VE SORUMLULAR', $h2, $h2p);
        $t = $bolum->addTable($kenar + ['width' => 100 * 50, 'unit' => 'pct']);
        foreach ([
            ['İşveren / Firma Unvanı', $firma->unvan, 'Doküman No / Revizyon', $v['dokuman_no'].' · Rev.'.$v['revizyon_no'].' · '.$v['duzenleme_tarihi']],
            ['SGK Sicil / NACE', ($firma->sgk_sicil_no ?: '—').' / '.($firma->nace_kodu ?: '—'), 'Tehlike Sınıfı', $firma->tehlikeSinifiEtiketi()],
            ['Proje / Şantiye Adı', $v['santiye_adi'], 'Yapı Açık Adresi', $v['santiye_adresi'] ?: '—'],
            ['İşin Sahibi', $v['isin_sahibi'] ?: '—', 'Yapı Denetim Firması', $v['yapi_denetim_firmasi'] ?: '—'],
            ['Proje Başlama / Bitiş', $v['baslangic_tarihi'].($v['bitis_tarihi'] ? ' – '.$v['bitis_tarihi'] : ''), 'Süre / Azami Çalışan / Yevmiye', $v['tahmini_sure_gun'].' gün / '.$v['azami_calisan'].' kişi / '.$v['toplam_yevmiye'].' yevmiye'],
            ['Proje Sorumlusu / Müdürü', trim($v['proje_muduru'].' '.($v['proje_sorumlusu_detay'] ? '('.$v['proje_sorumlusu_detay'].')' : '')), 'Çalışan Temsilcisi', $v['calisan_temsilcisi'] ?: '—'],
            ['Hazırlık Koordinatörü', trim($v['hazirlik_koordinatoru'].' '.($v['hazirlik_koordinatoru_detay'] ? '('.$v['hazirlik_koordinatoru_detay'].')' : '')), 'Uygulama Koordinatörü', trim($v['uygulama_koordinatoru'].' '.($v['uygulama_koordinatoru_detay'] ? '('.$v['uygulama_koordinatoru_detay'].')' : ''))],
            ['İGU / İşyeri Hekimi', 'İGU: '.($firma->igu?->ad_soyad ?: '—').' | İH: '.($firma->isyeriHekimi?->ad_soyad ?: '—'), 'Ek-3 Bildirim Durumu', static::ek3BildirimZorunluMu($v['tahmini_sure_gun'], $v['azami_calisan'], $v['toplam_yevmiye']) ? 'ZORUNLU (Yön. m.8)' : 'İhtiyari / Standart SGP'],
        ] as $row) {
            $t->addRow();
            $t->addCell(2100, $etiketBg)->addText($row[0], ['bold' => true]);
            $t->addCell(3000)->addText((string) $row[1]);
            $t->addCell(2100, $etiketBg)->addText($row[2], ['bold' => true]);
            $t->addCell(3000)->addText((string) $row[3]);
        }

        if (filled($v['proje_tanimi'])) {
            $bolum->addText('Proje Tanımı: '.$v['proje_tanimi'], [], ['spaceBefore' => 80]);
        }

        $bolum->addText('2. YAPI İŞ FAZLARI, EK-2 ÖZEL RİSKLER VE TEDBİRLER', $h2, $h2p);
        $ft = $bolum->addTable($kenar + ['width' => 100 * 50, 'unit' => 'pct']);
        $ft->addRow();
        foreach ([['Yapı İş Fazı', 2400], ['Tehlike ve Riskler', 2300], ['Teknik Önlemler', 3600], ['Zorunlu KKD', 1900]] as [$b, $g]) {
            $ft->addCell($g, $baslikBg)->addText($b, ['bold' => true]);
        }
        foreach ($fazlar as $f) {
            $ft->addRow();
            $ft->addCell(2400)->addText($f['baslik'], ['bold' => true]);
            $ft->addCell(2300)->addText($f['tehlikeler']);
            $ft->addCell(3600)->addText($f['onlemler']);
            $ft->addCell(1900)->addText($f['kkd']);
        }

        if (! empty($v['kayitli_alt_isverenler'])) {
            $bolum->addText('3. ALT İŞVERENLER (TAŞERON KOORDİNASYONU)', $h2, $h2p);
            $at = $bolum->addTable($kenar + ['width' => 100 * 50, 'unit' => 'pct']);
            $at->addRow();
            foreach ([['Alt İşveren / SGK No', 2600], ['Yapılan İş', 2800], ['Başlama – Bitiş', 2000], ['İGU / İşyeri Hekimi', 2800]] as [$b, $g]) {
                $at->addCell($g, $baslikBg)->addText($b, ['bold' => true]);
            }
            foreach ($v['kayitli_alt_isverenler'] as $a) {
                $at->addRow();
                $at->addCell(2600)->addText(trim(($a['unvan'] ?? '—').(filled($a['sgk_no'] ?? null) ? "\nSGK: ".$a['sgk_no'] : '')));
                $at->addCell(2800)->addText((string) ($a['is_detayi'] ?? '—'));
                $at->addCell(2000)->addText(collect([$a['baslama'] ?? null, $a['bitis'] ?? null])->filter()->implode(' – ') ?: '—');
                $at->addCell(2800)->addText('İGU: '.($a['igu'] ?? '—')."\nİH: ".($a['iyh'] ?? '—'));
            }
        }

        if (! empty($v['kendi_namina_calisanlar'])) {
            $bolum->addText('4. KENDİ NAM VE HESABINA ÇALIŞANLAR', $h2, $h2p);
            $kt = $bolum->addTable($kenar + ['width' => 100 * 50, 'unit' => 'pct']);
            $kt->addRow();
            foreach ([['Ad Soyad / T.C.', 2800], ['GSM / Adres', 2600], ['İş Detayı', 3000], ['Tarih Aralığı', 1800]] as [$b, $g]) {
                $kt->addCell($g, $baslikBg)->addText($b, ['bold' => true]);
            }
            foreach ($v['kendi_namina_calisanlar'] as $k) {
                $kt->addRow();
                $kt->addCell(2800)->addText(trim(($k['ad_soyad'] ?? '—').(filled($k['tc'] ?? null) ? ' ('.$k['tc'].')' : '')));
                $kt->addCell(2600)->addText(collect([$k['gsm'] ?? null, $k['adres'] ?? null])->filter()->implode(' · ') ?: '—');
                $kt->addCell(3000)->addText((string) ($k['is_detayi'] ?? '—'));
                $kt->addCell(1800)->addText(collect([$k['baslama'] ?? null, $k['bitis'] ?? null])->filter()->implode(' – ') ?: '—');
            }
        }

        if (filled($v['ozel_kurallar'])) {
            $bolum->addText('PROJEYE ÖZEL ŞANTİYE KURALLARI', $h2, $h2p);
            $bolum->addText((string) $v['ozel_kurallar']);
        }

        $bolum->addTextBreak(1);
        $imza = $bolum->addTable($kenar + ['width' => 100 * 50, 'unit' => 'pct']);
        $imza->addRow(900);
        foreach ([
            ['SAĞLIK VE GÜVENLİK KOORDİNATÖRÜ / İGU', $v['uygulama_koordinatoru']],
            ['İŞYERİ HEKİMİ', $firma->isyeriHekimi?->ad_soyad ?: '............................'],
            ['İŞVEREN / PROJE MÜDÜRÜ', $v['proje_muduru']],
        ] as [$rol, $ad]) {
            $cell = $imza->addCell(3400);
            $cell->addText($rol, ['bold' => true, 'size' => 8], ['alignment' => Jc::CENTER]);
            $cell->addText($ad, ['size' => 8.5], ['alignment' => Jc::CENTER, 'spaceBefore' => 60]);
            $cell->addText('(İmza – Kaşe)', ['size' => 7.5, 'color' => '64748B'], ['alignment' => Jc::CENTER, 'spaceBefore' => 180]);
        }

        $gecici = tempnam(sys_get_temp_dir(), 'mehse-sgp').'.docx';
        WordIO::createWriter($word, 'Word2007')->save($gecici);

        $dosyaAdi = 'saglik-guvenlik-plani-'.Str::slug($firma->secimEtiketi()).'-'.Str::slug($v['dokuman_no']).'.docx';

        return response()->streamDownload(function () use ($gecici): void {
            echo file_get_contents($gecici);
            @unlink($gecici);
        }, $dosyaAdi);
    }

    /**
     * Sayfa başlıklarında kullanılabilecek hazır Filament modal aksiyonu.
     *
     * @param  ?Closure(): ?Firma  $seciliFirma
     */
    public static function filamentAction(?Closure $seciliFirma = null): Action
    {
        return Action::make('saglikGuvenlikPlani')
            ->label('Sağlık & Güvenlik Planı (SGP)')
            ->icon('heroicon-o-building-office-2')
            ->color('primary')
            ->modalWidth('2xl')
            ->modalHeading('Yapı İşleri Sağlık ve Güvenlik Planı (SGP) Oluştur')
            ->modalDescription('Yapı İşlerinde İSG Yönetmeliği (m.5, m.7, m.8, Ek-2 ve Ek-3) kapsamında firmanın İGU/İH atamalarını, alt işverenlerini, öncelikli risk maddelerini ve seçilen yapı iş fazlarını içeren resmi SGP PDF çıktısını üretir.')
            ->modalSubmitActionLabel('SGP PDF İndir')
            ->schema([
                Select::make('firma_id')
                    ->label('Firma / İşyeri')
                    ->options(fn () => Firma::query()
                        ->where('user_id', Filament::auth()->id())
                        ->orderBy('unvan')
                        ->secenekler()
                        ->all())
                    ->default(fn () => $seciliFirma ? $seciliFirma()?->id : null)
                    ->searchable()
                    ->required(),
                TextInput::make('santiye_adi')
                    ->label('Proje / Şantiye Adı')
                    ->placeholder('Boş bırakılırsa firma ünvanı kullanılır'),
                TextInput::make('santiye_adresi')
                    ->label('Şantiye Adresi')
                    ->placeholder('Boş bırakılırsa firma adresi kullanılır'),
                TextInput::make('proje_muduru')
                    ->label('İşveren / Proje Müdürü')
                    ->placeholder('Boş bırakılırsa işveren adı kullanılır'),
                TextInput::make('uygulama_koordinatoru')
                    ->label('Sağlık ve Güvenlik Koordinatörü')
                    ->placeholder('Boş bırakılırsa atanan İGU adı kullanılır'),
                TextInput::make('tahmini_sure_gun')
                    ->label('Tahmini İş Süresi (İş Günü)')
                    ->numeric()
                    ->default(90)
                    ->helperText('30 iş günü üzeri ve >20 çalışan (veya >500 yevmiye) işlerde Ek-3 Yapı İşleri Bildirimi zorunluluğu otomatik işaretlenir.'),
                TextInput::make('azami_calisan')
                    ->label('Aynı Anda Azami Çalışan Sayısı')
                    ->numeric()
                    ->default(fn () => $seciliFirma && $seciliFirma()?->calisan_sayisi ? $seciliFirma()->calisan_sayisi : 25),
                TextInput::make('toplam_yevmiye')
                    ->label('Toplam Yevmiye (Adam × Gün)')
                    ->numeric()
                    ->default(600),
                CheckboxList::make('fazlar')
                    ->label('Kapsamdaki Yapı İş Fazları ve Ek-2 Özel Riskli İşler')
                    ->options(static::fazSecenekleri())
                    ->default(array_keys(static::isFazlari()))
                    ->columns(1)
                    ->required(),
                Textarea::make('ozel_kurallar')
                    ->label('Projeye / Şantiyeye Özel Ek Kurallar (İsteğe Bağlı)')
                    ->rows(2),
            ])
            ->action(function (array $data) {
                $firma = Firma::where('user_id', Filament::auth()->id())->findOrFail($data['firma_id']);

                return static::pdf($firma, $data);
            });
    }
}
