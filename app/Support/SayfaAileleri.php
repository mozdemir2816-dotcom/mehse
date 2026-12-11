<?php

namespace App\Support;

use App\Filament\Pages;
use App\Filament\Resources\EgitimPaketis\EgitimPaketiResource;
use App\Filament\Resources\RiskDegerlendirmesis\RiskDegerlendirmesiResource;
use App\Filament\Resources\RiskProsedurs\RiskProsedurResource;
use App\Filament\Resources\RiskSablonus\RiskSablonuResource;
use App\Filament\Resources\GeriBildirims\GeriBildirimResource;
use App\Filament\Resources\TeklifTalepleris\TeklifTalebiResource;
use App\Filament\Resources\Tehlikes\TehlikeResource;
use Filament\Resources\Resource;

/**
 * Menü sadeleştirmesi (11.10.2026, isgpratik karşılaştırması sonrası): aynı işi
 * yapan sayfalar "aile" olarak gruplanır. Ailenin ilk sayfası sol menüde görünür,
 * diğerleri menüden gizlenir ($shouldRegisterNavigation = false) ve her aile
 * sayfasının üstünde ortak sekme şeridinden açılır
 * (resources/views/filament/components/sayfa-sekmeleri.blade.php).
 *
 * URL'ler, yetki anahtarları (SinirliErisim) ve kayıtlı veriler değişmez —
 * yalnız menüdeki yer değişir.
 */
class SayfaAileleri
{
    /** @return array<string, array<int, array{0: class-string, 1: string}>> */
    public static function aileler(): array
    {
        return [
            'kontrol' => [
                // Komuta Merkezi 3 sekme: Portföy Genel Bakış, Firma Denetim & Operasyon, Risk Panosu.
                // Profilim artık Hesap & Yönetim altında kendi temiz girişinde yer alır (20.11.2026).
                [Pages\KontrolMerkezi::class, 'Portföy Genel Bakış'],
                [Pages\FirmaDenetimOperasyon::class, 'Firma Denetim & Operasyon'],
                [Pages\RiskMerkezi::class, 'Risk Panosu'],
            ],
            'saha' => [
                [Pages\HizliSahaBulgusu::class, 'Bulgular'],
                [Pages\ZiyaretModu::class, 'Bugün (Ziyaret Modu)'],
                [Pages\SahaEkrani::class, 'Saha Ekranı'],
                [Pages\SahaDenetimi::class, 'Saha Denetimi'],
                [Pages\KontrolKarti::class, 'Kontrol Kartı'],
                [Pages\AiSahaAnalizi::class, 'Gözlem Raporu (AI)'],
                [Pages\DofOlustur::class, 'DÖF'],
                [Pages\TespitOneriDefteri::class, 'Tespit Öneri Defteri'],
                [Pages\OnayliDefterNushalari::class, 'Onaylı Defter Nüshaları'],
                [Pages\OnBilgilendirmeler::class, 'Ön Bilgilendirme / Tebliğ'],
            ],
            // Risk & Tehlike Yönetimi: 12 sayfa → 3 ana sekme (30.10.2026); GRUPLAR['risk'] bkz.
            'risk' => [
                [Pages\RiskSihirbazi::class, 'Yeni Değerlendirme'],
                [RiskDegerlendirmesiResource::class, 'Kayıtlı Değerlendirmeler'],
                [Pages\SaglikGuvenlikPlani::class, 'Sağlık & Güvenlik Planı (SGP)'],
                [Pages\MadenIsg::class, 'Maden İSG (SGD / ÖFK)'],
                [Pages\JsaDegerlendirmesi::class, 'JSA (İşe Özgü Risk)'],
                [Pages\KimyasalYonetimi::class, 'Kimyasal Yönetimi'],
                [Pages\KimyasalRiskDegerlendirmesi::class, 'Kimyasal Risk Değ.'],
                [Pages\KimyasalSicili::class, 'Kimyasal Sicili / Afiş'],
                [Pages\PkdSicili::class, 'PKD Sicili (Patlama)'],
                [Pages\TehlikeRiskAnalitigi::class, 'Tehlike ve Risk Analitiği'],
                [TehlikeResource::class, 'Tehlike Kütüphanesi'],
                [RiskSablonuResource::class, 'Sektör Şablonları'],
                [RiskProsedurResource::class, 'Risk Prosedürleri'],
                [Pages\TehlikeCakismalari::class, 'Kütüphane Çakışmaları'],
                [Pages\EkipEvraklari::class, 'Risk & Evrak Havuzu'],
            ],
            'acil' => [
                [Pages\AcilDurumPlani::class, 'Acil Durum Planı'],
                [Pages\SivilSavunmaPlani::class, 'Sivil Savunma Planı'],
                [Pages\AcilDurumKrokisi::class, 'Kroki'],
                [Pages\AcilDurumEkipleri::class, 'Ekipler'],
                [Pages\YanginGuvenligi::class, 'Yangın Güvenliği'],
                [Pages\TatbikatTutanagi::class, 'Tatbikat Tutanağı'],
                [Pages\TabelaTasarimi::class, 'Tabela & Levha'],
            ],
            // Eğitim & Yetkinlik Yönetim Merkezi: 9 sayfa → 3 ana sekme, tek menü girişi (30.10.2026); GRUPLAR['egitim'] bkz.
            'egitim' => [
                [Pages\EgitimKatilim::class, 'Eğitim Katılım'],
                [Pages\IsbasiEgitim::class, 'İşbaşı Eğitimi'],
                [Pages\EgitimYenilemeTakibi::class, 'Eğitim Takibi (Yenileme)'],
                [Pages\SertifikaOlustur::class, 'Sertifika'],
                [EgitimPaketiResource::class, 'Paketler'],
                [Pages\UzaktanEgitimFirmaAyarlari::class, 'Firma Ayarları'],
                [Pages\UzaktanEgitimAtama::class, 'Atama'],
                [Pages\UzaktanEgitimTakip::class, 'Takip'],
                [Pages\UzaktanEgitimYilBasi::class, 'Yıl Başı Toplu Eğitim'],
                [Pages\UzaktanEgitimSorulari::class, 'Sınav Soruları'],
                [Pages\SoruBankasi::class, 'Soru Bankası'],
                [Pages\EgitimSorulari::class, 'AI ile Soru / Sınav'],
                [Pages\ToolboxKonusmalari::class, 'Toolbox Konuşmaları'],
                [Pages\IseOzguEgitimKonulari::class, 'İşe Özgü Eğitim Konuları'],
            ],
            // İSG Yıllık Planlama & Değerlendirme Merkezi: 3 sayfa → 3 ana sekme, Planlama & Arşiv'de tek menü girişi
            // (30.10.2026; 31.10.2026 kullanıcı isteğiyle Eğitim merkezinden geri alındı); GRUPLAR['yillik'] bkz.
            'yillik' => [
                [Pages\YillikPlan\YillikCalismaPlani::class, 'Yıllık Çalışma Planı'],
                [Pages\YillikPlan\YillikEgitimPlani::class, 'Yıllık Eğitim Planı'],
                [Pages\YillikPlan\YillikDegerlendirmeRaporu::class, 'Yıllık Değerlendirme Raporu'],
            ],
            // Sağlık & Olay Yönetim Merkezi: 7 sayfa → 3 ana sekme, tek menü girişi (30.10.2026); GRUPLAR['saglik_olay'] bkz.
            'saglik_olay' => [
                [Pages\SaglikGozetimi::class, 'Sağlık Gözetimi'],
                [Pages\MuayeneFormu::class, 'Muayene Formu (EK-2)'],
                [Pages\IseDonusBelgesi::class, 'İşe Dönüş Belgesi'],
                [Pages\MeslekHastaligiBildirimi::class, 'Meslek Hastalığı Bildirimi'],
                [Pages\OlayKayitlari::class, 'Olay Kayıtları'],
                [Pages\IsKazasiRaporu::class, 'Kaza İnceleme Raporu'],
                [Pages\KazaIstatistikleri::class, 'İstatistikler'],
                [Pages\OlayKomuta360::class, 'Olay Komuta 360°'],
            ],
            // Sistem Yönetim & Entegrasyon Merkezi
            'ayarlar' => [
                [Pages\Ayarlar::class, 'Ayarlar'],
                [Pages\Guvenlik::class, 'Güvenlik'],
                [Pages\ErisimDefteri::class, 'KVKK Erişim Defteri'],
                [Pages\KullaniciYonetimi::class, 'Kullanıcı Yetkileri'],
                [Pages\Mevzuat::class, 'Mevzuat'],
                [Pages\HazirIstemler::class, 'Hazır İstemler'],
            ],
            'isg_katip' => [
                [Pages\IsgKatipSozlesmeleri::class, 'İSG-KATİP Sözleşmeleri'],
                [Pages\IsgKatipRobot::class, 'İBYS Veri Aktarımı (XML/JSON)'],
            ],
            // Resmi Belge & Kurul Yönetim Merkezi: 6 sayfa → 3 ana sekme, tek menü girişi (30.10.2026); GRUPLAR['belge'] bkz.
            'belge' => [
                [Pages\IsIzinFormu::class, 'İş İzin Formu (PTW)'],
                [Pages\TalimatOlustur::class, 'Talimat Oluştur'],
                [Pages\AtamaYazilari::class, 'Atama Yazıları'],
                [Pages\CalisanTemsilcisiSecimi::class, 'Çalışan Temsilcisi Seçimi'],
                [Pages\CezaTeblig::class, 'Ceza ve Tebliğ Tutanağı'],
                [Pages\GeciciGorevlendirme::class, 'Geçici Görevlendirme'],
            ],
            // Tesis Güvenliği, Ekipman & Dış Paydaş Merkezi: 8 sayfa → 3 ana sekme, tek menü girişi (30.10.2026); GRUPLAR['kkd'] bkz.
            'kkd' => [
                [Pages\KkdTakip::class, 'Zimmet & Stok'],
                [Pages\KkdFormu::class, 'KKD Formu'],
                [Pages\KkdSecimMatrisi::class, 'Seçim Matrisi'],
            ],
            // Menü mantık denetimi (30.10.2026): "KKD" menüsünde KKD dışı sayfalar vardı; başlıkla içerik eşleşsin diye ayrıldı.
            'ekipman' => [
                [Pages\PeriyodikKontrol::class, 'Periyodik Kontrol'],
                [Pages\OrtamOlcumleri::class, 'Ortam Ölçümleri'],
                [Pages\EkipmanAfisleri::class, 'Ekipman Afişleri'],
                [Pages\TopluMakinePaketi::class, 'Toplu Makine Paketi'],
                [Pages\MatbuEvrakPaketi::class, 'Matbu Evrak Paketi'],
            ],
            'dis_paydas' => [
                [Pages\TaseronYonetimi::class, 'Taşeron / Alt İşveren'],
                [Pages\ZiyaretciYonetimi::class, 'Tesis Giriş / Ziyaretçi Kartı'],
                [Pages\YoklamaPuantaj::class, 'Günlük Yoklama & Puantaj'],
            ],
            // Satış/üyelik girişleri tek yerde: aday firmalar + web teklif formu + OSGB üyelik başvuruları.
            'pazarlama' => [
                [Pages\Pazarlama::class, 'Aday Firmalar'],
                [TeklifTalebiResource::class, 'Teklif Talepleri'],
                [Pages\Basvurular::class, 'OSGB Başvuruları'],
                [GeriBildirimResource::class, 'Geri Bildirimler'],
            ],
            'arsiv' => [
                [Pages\DokumanYonetimi::class, 'Arşiv'],
            ],
            'araclar' => [
                [Pages\Araclar::class, 'Araçlar'],
                [Pages\EReetem::class, 'Ücretsiz E-Reçetem'],
            ],
        ];
    }

    /**
     * Üst sekme grupları: bir ailenin sayfaları az sayıda ana sekmede toplanır (29.10.2026, Saha Yönetim & Denetim).
     * Sayfalar eski adreslerinde kalır; ana sekme grubun ilk sayfasını açar, grubun diğer sayfaları alt hap şeridinden.
     *
     * @var array<string, array<int, array{etiket: string, ikon: string, siniflar: array<int, class-string>}>>
     */
    public const GRUPLAR = [
        // Kontrol Merkezi: 3 ana sekme (Profilim artık Hesap & Yönetim menüsünde — çift sekme şeridi kaldırıldı)
        'kontrol' => [
            ['etiket' => 'Portföy Genel Bakış', 'ikon' => 'heroicon-o-squares-2x2', 'siniflar' => [Pages\KontrolMerkezi::class]],
            ['etiket' => 'Firma Denetim & Operasyon', 'ikon' => 'heroicon-o-clipboard-document-check', 'siniflar' => [Pages\FirmaDenetimOperasyon::class]],
            ['etiket' => 'Risk Panosu', 'ikon' => 'heroicon-o-chart-bar', 'siniflar' => [Pages\RiskMerkezi::class]],
        ],
        // Sistem Yönetim & Entegrasyon Merkezi
        'ayarlar' => [
            ['etiket' => 'Genel Ayarlar & Görünüm', 'ikon' => 'heroicon-o-cog-6-tooth', 'siniflar' => [Pages\Ayarlar::class]],
            ['etiket' => 'Güvenlik, Oturumlar & Ekip Yetkileri', 'ikon' => 'heroicon-o-lock-closed', 'siniflar' => [Pages\Guvenlik::class, Pages\ErisimDefteri::class, Pages\KullaniciYonetimi::class]],
            ['etiket' => 'Mevzuat & Hazır İstemler', 'ikon' => 'heroicon-o-book-open', 'siniflar' => [Pages\Mevzuat::class, Pages\HazirIstemler::class]],
        ],
        // Resmi Belge & Kurul Yönetim Merkezi (30.10.2026)
        'belge' => [
            [
                'etiket' => 'İş İzni (PTW) & Güvenli Çalışma Talimatları',
                'ikon' => 'heroicon-o-shield-check',
                'siniflar' => [Pages\IsIzinFormu::class, Pages\TalimatOlustur::class],
            ],
            [
                'etiket' => 'Yasal Atamalar, Temsilci & Tebliğler',
                'ikon' => 'heroicon-o-scale',
                'siniflar' => [Pages\AtamaYazilari::class, Pages\CalisanTemsilcisiSecimi::class, Pages\CezaTeblig::class, Pages\GeciciGorevlendirme::class],
            ],
        ],
        'saglik_olay' => [
            [
                'etiket' => 'Sağlık Gözetimi & EK-2',
                'ikon' => 'heroicon-o-heart',
                'siniflar' => [Pages\SaglikGozetimi::class, Pages\MuayeneFormu::class, Pages\IseDonusBelgesi::class, Pages\MeslekHastaligiBildirimi::class],
            ],
            [
                'etiket' => 'Olay / Kaza & Kök Neden',
                'ikon' => 'heroicon-o-exclamation-triangle',
                'siniflar' => [Pages\OlayKayitlari::class, Pages\IsKazasiRaporu::class],
            ],
            [
                'etiket' => 'Kaza İstatistikleri',
                'ikon' => 'heroicon-o-chart-bar',
                'siniflar' => [Pages\KazaIstatistikleri::class],
            ],
            [
                'etiket' => 'Olay Komuta 360°',
                'ikon' => 'heroicon-o-presentation-chart-line',
                'siniflar' => [Pages\OlayKomuta360::class],
            ],
        ],
        'egitim' => [
            [
                'etiket' => 'Yasal Eğitim Takibi & Tutanaklar',
                'ikon' => 'heroicon-o-clipboard-document-list',
                'siniflar' => [Pages\EgitimKatilim::class, Pages\IsbasiEgitim::class, Pages\EgitimYenilemeTakibi::class, Pages\SertifikaOlustur::class],
            ],
            [
                // Online Eğitim Yönet (08.11.2026): Paketler · Atama · Takip · Sınav Soruları.
                'etiket' => 'Online Eğitim Yönet',
                'ikon' => 'heroicon-o-computer-desktop',
                'siniflar' => [EgitimPaketiResource::class, Pages\UzaktanEgitimFirmaAyarlari::class, Pages\UzaktanEgitimAtama::class, Pages\UzaktanEgitimTakip::class, Pages\UzaktanEgitimYilBasi::class, Pages\UzaktanEgitimSorulari::class],
            ],
            [
                'etiket' => 'Soru & İçerik Bankası',
                'ikon' => 'heroicon-o-book-open',
                'siniflar' => [Pages\SoruBankasi::class, Pages\EgitimSorulari::class, Pages\ToolboxKonusmalari::class, Pages\IseOzguEgitimKonulari::class],
            ],
        ],
        // İSG Yıllık Planlama & Değerlendirme Merkezi (30.10.2026)
        'yillik' => [
            ['etiket' => 'Yıllık Çalışma Planı (Master P/G Matrisi)', 'ikon' => 'heroicon-o-calendar-days', 'siniflar' => [Pages\YillikPlan\YillikCalismaPlani::class]],
            ['etiket' => 'Yıllık Eğitim Planı', 'ikon' => 'heroicon-o-academic-cap', 'siniflar' => [Pages\YillikPlan\YillikEgitimPlani::class]],
            ['etiket' => 'Yıl Sonu Değerlendirme Raporu', 'ikon' => 'heroicon-o-chart-bar', 'siniflar' => [Pages\YillikPlan\YillikDegerlendirmeRaporu::class]],
        ],
        // Acil Durum & Yangın: 5 sayfa → 3 ana sekme, tek menü girişi (30.10.2026)
        'acil' => [
            [
                'etiket' => 'Acil Durum Eylem Planı (ADEP)',
                'ikon' => 'heroicon-o-exclamation-triangle',
                'siniflar' => [Pages\AcilDurumPlani::class, Pages\SivilSavunmaPlani::class, Pages\AcilDurumEkipleri::class, Pages\AcilDurumKrokisi::class],
            ],
            [
                'etiket' => 'Yangın Güvenliği & Risk Belirleme',
                'ikon' => 'heroicon-o-fire',
                'siniflar' => [Pages\YanginGuvenligi::class],
            ],
            [
                'etiket' => 'Tatbikat Tutanağı & Senaryolar',
                'ikon' => 'heroicon-o-flag',
                'siniflar' => [Pages\TatbikatTutanagi::class],
            ],
            [
                'etiket' => 'Güvenlik Levhaları (Tabela)',
                'ikon' => 'heroicon-o-exclamation-circle',
                'siniflar' => [Pages\TabelaTasarimi::class],
            ],
        ],
        'risk' => [
            [
                'etiket' => 'Risk Analiz Sihirbazı & Değerlendirmeler',
                'ikon' => 'heroicon-o-bolt',
                'siniflar' => [Pages\RiskSihirbazi::class, RiskDegerlendirmesiResource::class, Pages\SaglikGuvenlikPlani::class, Pages\MadenIsg::class, Pages\JsaDegerlendirmesi::class],
            ],
            [
                'etiket' => 'Kimyasal, PKD & Tehlike Analitiği',
                'ikon' => 'heroicon-o-beaker',
                'siniflar' => [Pages\KimyasalYonetimi::class, Pages\KimyasalRiskDegerlendirmesi::class, Pages\KimyasalSicili::class, Pages\PkdSicili::class, Pages\TehlikeRiskAnalitigi::class],
            ],
            [
                'etiket' => 'Merkezi Kütüphane & Şablonlar',
                'ikon' => 'heroicon-o-book-open',
                'siniflar' => [TehlikeResource::class, RiskSablonuResource::class, RiskProsedurResource::class, Pages\TehlikeCakismalari::class, Pages\EkipEvraklari::class],
            ],
        ],
        'saha' => [
            [
                'etiket' => 'Saha Bulguları & Denetim',
                'ikon' => 'heroicon-o-bolt',
                'siniflar' => [Pages\HizliSahaBulgusu::class, Pages\ZiyaretModu::class, Pages\SahaEkrani::class, Pages\SahaDenetimi::class, Pages\KontrolKarti::class],
            ],
            [
                'etiket' => 'Bulgu & DÖF Takip Havuzu',
                'ikon' => 'heroicon-o-clipboard-document-check',
                'siniflar' => [Pages\DofOlustur::class],
            ],
            [
                'etiket' => 'Yasal Rapor & Defter',
                'ikon' => 'heroicon-o-document-text',
                'siniflar' => [Pages\TespitOneriDefteri::class, Pages\OnayliDefterNushalari::class, Pages\AiSahaAnalizi::class, Pages\OnBilgilendirmeler::class],
            ],
        ],
    ];

    /**
     * Gruplu ailenin sekmeleri: `ust` ana sekmeler (grubun ilk erişilebilir sayfasına gider), `alt` aktif grubun
     * birden çok sayfası varsa o sayfalar. Aile gruplu değilse (veya sayfa ailede yoksa) null — düz `sekmeler()` kullanılır.
     *
     * @param  array<int, string>  $kapsamlar
     * @return array{aile: string, ust: array<int, array{etiket: string, ikon: string, url: string, aktif: bool}>, alt: array<int, array{etiket: string, url: string, aktif: bool}>}|null
     */
    public static function sekmeGruplari(array $kapsamlar): ?array
    {
        foreach (static::GRUPLAR as $aile => $gruplar) {
            $uyeler = static::aileler()[$aile] ?? [];
            $aktifSinif = collect($uyeler)->pluck(0)->first(fn (string $s) => in_array($s, $kapsamlar, true));

            if (! $aktifSinif) {
                continue;
            }

            $etiketler = collect($uyeler)->mapWithKeys(fn (array $u) => [$u[0] => $u[1]]);
            $firma = request()->integer('firma') ?: KomutaFirma::oturumdaki();
            $ust = $alt = [];

            foreach ($gruplar as $grup) {
                $erisilebilir = collect($grup['siniflar'])->filter(fn (string $s) => $s::canAccess())->values();

                if ($erisilebilir->isEmpty()) {
                    continue;
                }

                $aktif = in_array($aktifSinif, $grup['siniflar'], true);
                $ust[] = ['etiket' => $grup['etiket'], 'ikon' => $grup['ikon'], 'url' => static::url($erisilebilir->first(), $firma), 'aktif' => $aktif];

                if ($aktif && $erisilebilir->count() > 1) {
                    $alt = $erisilebilir->map(fn (string $s) => [
                        'etiket' => $etiketler[$s] ?? class_basename($s),
                        'url' => static::url($s, $firma),
                        'aktif' => $s === $aktifSinif,
                    ])->all();
                }
            }

            return ['aile' => $aile, 'ust' => $ust, 'alt' => $alt];
        }

        return null;
    }

    /**
     * Render hook kapsamlarına (sayfa sınıfı; Resource sayfasında + Resource
     * sınıfı) göre ailenin sekmeleri. Aile yoksa boş dizi.
     *
     * @param  array<int, string>  $kapsamlar
     * @return array<int, array{etiket: string, url: string, aktif: bool}>
     */
    public static function sekmeler(array $kapsamlar): array
    {
        foreach (static::aileler() as $uyeler) {
            $aktifSinif = collect($uyeler)->pluck(0)->first(fn (string $s) => in_array($s, $kapsamlar, true));

            if (! $aktifSinif) {
                continue;
            }

            $firma = request()->integer('firma') ?: KomutaFirma::oturumdaki();

            return collect($uyeler)
                ->filter(fn (array $u) => $u[0]::canAccess())
                ->map(fn (array $u) => [
                    'etiket' => $u[1],
                    'url' => static::url($u[0], $firma),
                    'aktif' => $u[0] === $aktifSinif,
                    // Menüde gizli üyelerin rozeti (ör. yeni teklif talebi) sekmede görünsün;
                    // ailenin ana sayfası rozetini zaten sol menüde gösterir.
                    'rozet' => $u[0] !== $uyeler[0][0] && method_exists($u[0], 'getNavigationBadge') ? $u[0]::getNavigationBadge() : null,
                ])
                ->values()
                ->all();
        }

        return [];
    }

    /**
     * Ana sayfanın menü vurgusu için ailedeki tüm sayfaların rota desenleri;
     * sınıf bir ailenin ana sayfası değilse boş dizi.
     *
     * @param  class-string  $anaSinif
     * @return array<int, string>
     */
    public static function aktifRotalar(string $anaSinif): array
    {
        foreach (static::aileler() as $uyeler) {
            if ($uyeler[0][0] !== $anaSinif) {
                continue;
            }

            return collect($uyeler)
                // Kendi görünür yan menü girişi olan alt sayfalar yalnızca kendi grubunu vurgulasın (çift vurgu önleme).
                ->filter(fn (array $u) => $u[0] === $anaSinif || ! $u[0]::shouldRegisterNavigation())
                ->map(fn (array $u) => is_subclass_of($u[0], Resource::class)
                    ? $u[0]::getRouteBaseName().'.*'
                    : $u[0]::getRouteName())
                ->values()
                ->all();
        }

        return [];
    }

    /** @param  class-string  $sinif */
    private static function url(string $sinif, ?int $firma): string
    {
        $parametre = $firma ? ['firma' => $firma] : [];

        return is_subclass_of($sinif, Resource::class)
            ? $sinif::getUrl('index', $parametre)
            : $sinif::getUrl($parametre);
    }
}
