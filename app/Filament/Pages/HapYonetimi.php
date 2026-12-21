<?php

namespace App\Filament\Pages;

use App\Support\HapBolum1Servisi;
use App\Support\HapEkipVeTatbikatServisi;
use App\Support\HapFiloVeKanServisi;
use App\Support\HapFormIndirmeServisi;
use App\Support\HapIkPersonelServisi;
use App\Support\HapKolaylikServisi;
use App\Support\HapKrizVeAltyapiServisi;
use App\Support\HapOyeTebligServisi;
use App\Support\HapRehberVeArsivServisi;
use App\Support\HapYonetimServisi;
use App\Support\HapYoraVeBakimServisi;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\File;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\WithFileUploads;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;
use UnitEnum;

/**
 * Bursa Şehir Hastanesi HAP (Hastane Afet ve Acil Durum Planı) Yıllık Yönetim Paneli.
 * Yalnızca sahip hesap ve sahip tarafından Kullanıcı Yönetimi üzerinden özel olarak
 * "HAP Tam Yetki" verilen aktif kullanıcılar erişir (SinirliErisim kasıtlı kullanılmaz).
 */
class HapYonetimi extends Page
{
    use WithFileUploads;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return (bool) ($user && $user->hapErisimiVarMi());
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess();
    }

    protected string $view = 'filament.pages.hap-yonetimi';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-building-office-2';

    protected static string|UnitEnum|null $navigationGroup = '2. Zorunlu Plan ve Dokümanlar';

    protected static ?int $navigationSort = 5;

    protected static ?string $slug = 'hap-yonetimi';

    protected static ?string $title = 'HAP — Hastane Afet ve Acil Durum Planı';

    protected static ?string $navigationLabel = 'HAP (Hastane Afet Planı)';

    public const SEKMELER = [
        'ayarlar' => '1. Yıllık Ayarlar',
        'oye' => '2. OYE & Şema',
        'sorumlular' => '3. Birim Sorumluları',
        'fiziki' => '4. Yatak & Fiziki',
        'envanter' => '5. Personel & Envanter',
        'bolum1' => '6. Bölüm 1 Tabloları',
        'mevzuat' => '7. Mevzuat & Komisyon',
        'ekipler' => '8. Ekipler, Eğitim & Tatbikat',
        'teblig' => '9. OYE Görev & Tebliğ',
        'kriz' => '10. Canlı OYM & Kriz',
        'altyapi' => '11. 72 Saat & Protokoller',
        'eylem' => '12. Eylem, KAISER & EBYS',
        'eksikler' => '13. Eksikler & Teyit',
        'cikti' => '14. Devir, Excel & Word',
    ];

    #[Url(as: 'sekme', history: true, except: 'ayarlar')]
    public string $aktifSekme = 'ayarlar';

    /** @var array<string, mixed> */
    public array $veri = [];

    /** OYE Tebliğ Merkezinde seçili yönetici ve senaryo */
    public string $seciliOyeId = 'OYE-01';

    public string $seciliSenaryo = 'tumu';

    /** Canlı OYM Karar Günlüğü (Form-04) hızlı giriş alanları */
    public string $yeniKararPozisyon = 'HAP Başkanı';

    public string $yeniKararBirim = 'OYM';

    public string $yeniKararMetin = '';

    /** Master Excel (.xlsx) içe aktarma ve fark önizleme durumu */
    public $yuklenecekExcel = null;

    /** @var array<int, array{sekme: string, alan: string, eski: string, yeni: string}> */
    public array $excelFarkOnizleme = [];

    /** @var array<string, mixed>|null */
    public ?array $excelBekleyenVeri = null;

    /** Birimlere EBYS Veri Talep Yazısı seçili birim kodu */
    public string $seciliTalepBirimi = 'ik';

    /** Bölüm 1 Asansör envanteri (92 asansör) filtreleri */
    public string $asansorBlokFiltre = 'TUMU';

    public string $asansorArama = '';

    /** Modül 1 Bina Acil Durum Ekipleri filtreleri */
    public string $ekipTurFiltre = 'TUMU';

    public string $ekipArama = '';

    /** Tatbikat senaryosuna göre otomatik form & sorumlu dağıtım matrisi */
    public string $seciliTatbikatSenaryo = 'sel';

    public string $tatbikatFormGorunum = 'kisiye';

    /** Modül 2 İK Personel, Branş & GSM/KVKK Excel denetimi */
    public string $ikBransArama = '';

    public $yuklenecekIkExcel = null;

    public $yuklenecekGsmExcel = null;

    /** @var array<string, mixed> */
    public array $gsmDenetimSonucu = [];

    /** Modül 5 & 6: Form-47 Rehber, Evrak Kasası ve Yönetici Değişikliği Sihirbazı */
    public string $rehberArama = '';

    public string $evrakYili = '2027';

    public string $evrakKategori = 'Kroki & Harita (EK 4-D / EK 4-R)';

    public string $evrakBaslik = '';

    public $yuklenecekEvrak = null;

    public string $degisimOyeId = 'OYE-01';

    public string $degisimRol = 'asil';

    public string $degisimYeniAd = '';

    public string $degisimYeniUnvan = '';

    public string $degisimYeniTel = '';

    public string $degisimYeniEmail = '';

    public string $degisimNedeni = 'İdari görev değişikliği (Yönetmelik Md. 15/1)';

    public string $sonDegisimEbys = '';

    /** Yeni veya güncellenmiş .docx şablonu yüklemek için. */
    public $yuklenecekModul = null;

    /** @var array<int, array<string, mixed>> Son Word üretim özeti */
    public array $sonUretimOzeti = [];

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);

        $this->veri = HapYonetimServisi::veriOku();
        if (! array_key_exists($this->aktifSekme, self::SEKMELER)) {
            $this->aktifSekme = 'ayarlar';
        }
    }

    public function sekmeSec(string $sekme): void
    {
        if (array_key_exists($sekme, self::SEKMELER)) {
            $this->aktifSekme = $sekme;
        }
    }

    /** @return array<int, array{durum: string, mesaj: string}> */
    #[Computed]
    public function dogrulamalar(): array
    {
        return HapYonetimServisi::dogrula($this->veri);
    }

    /** @return array<string, mixed> */
    #[Computed]
    public function mevzuat(): array
    {
        return HapYonetimServisi::mevzuatOzeti($this->veri);
    }

    /** @return array<int, array{etiket: string, madde: string, tarih: string, kalan_gun: int, durum: string}> */
    #[Computed]
    public function yasalGeriSayimlar(): array
    {
        return HapYonetimServisi::yasalGeriSayimlar($this->veri);
    }

    /** @return array<int, array{ad: string, boyut_kb: int, tarih: string}> */
    #[Computed]
    public function arsivler(): array
    {
        return HapYonetimServisi::arsivListesi();
    }

    /** @return array<string, mixed> */
    #[Computed]
    public function oyeGorevKarti(): array
    {
        return HapOyeTebligServisi::gorevKartiHazirla($this->veri, $this->seciliOyeId, $this->seciliSenaryo);
    }

    /** @return array<string, mixed> */
    #[Computed]
    public function analiz72Saat(): array
    {
        return HapKrizVeAltyapiServisi::yetmisIkiSaatAnalizi($this->veri);
    }

    /** @return array<int, array<string, mixed>> */
    #[Computed]
    public function protokollerAnaliz(): array
    {
        return HapKrizVeAltyapiServisi::protokolDurumlari($this->veri);
    }

    /** @return array<int, array<string, mixed>> */
    #[Computed]
    public function kaiserSatirlari(): array
    {
        return HapKolaylikServisi::kaiserHesapla($this->veri);
    }

    /** @return array<string, array<string, mixed>> */
    #[Computed]
    public function birimTalepleri(): array
    {
        return HapKolaylikServisi::birimTalepListesi($this->veri);
    }

    /** @return array<string, mixed> */
    #[Computed]
    public function bolum1Ozet(): array
    {
        return HapBolum1Servisi::ozetVeDenetim($this->veri);
    }

    /** @return array<string, mixed> */
    #[Computed]
    public function ekipTatbikatAnaliz(): array
    {
        return HapEkipVeTatbikatServisi::analiz($this->veri);
    }

    /** @return array<string, mixed> */
    #[Computed]
    public function tatbikatFormMatrisi(): array
    {
        return HapEkipVeTatbikatServisi::tatbikatFormMatrisi($this->veri, $this->seciliTatbikatSenaryo);
    }

    /** @return array<string, mixed> */
    #[Computed]
    public function ikOzet(): array
    {
        return HapIkPersonelServisi::ozet($this->veri);
    }

    /** @return array<string, mixed> */
    #[Computed]
    public function yoraBakimAnaliz(): array
    {
        return HapYoraVeBakimServisi::analiz($this->veri);
    }

    /** @return array<string, mixed> */
    #[Computed]
    public function filoKanAnaliz(): array
    {
        return HapFiloVeKanServisi::analiz($this->veri);
    }

    /** @return array<string, mixed> */
    #[Computed]
    public function rehberAnaliz(): array
    {
        return HapRehberVeArsivServisi::rehberAnalizi($this->veri);
    }

    /** @return array<int, array{ad: string, boyut_kb: int, boyut_mb: float, guncelleme: string}> */
    #[Computed]
    public function sablonlar(): array
    {
        return HapYonetimServisi::sablonListesi();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('kaydet')
                ->label('Verileri Kaydet')
                ->icon('heroicon-o-check')
                ->color('primary')
                ->action(fn () => $this->kaydet()),

            Action::make('icNushaIndir')
                ->label('İç Nüsha Word İndir')
                ->icon('heroicon-o-document-arrow-down')
                ->color('success')
                ->action(fn () => $this->anaCiktiIndir(false)),

            Action::make('kvkkIndir')
                ->label('KVKK Maskeli İndir')
                ->icon('heroicon-o-shield-check')
                ->color('warning')
                ->action(fn () => $this->anaCiktiIndir(true)),

            Action::make('masterExcel')
                ->label('Master Excel')
                ->icon('heroicon-o-table-cells')
                ->color('gray')
                ->action(fn () => $this->masterExcelIndir()),
        ];
    }

    public function kaydet(): void
    {
        $py = trim((string) ($this->veri['yillik_ayarlar']['plan_yili'] ?? '2027'));
        $this->veri = HapYonetimServisi::veriKaydet(
            $this->veri,
            'Master Veri Güncellendi',
            "HAP {$py} yıllık ayarlar, OYE, birim sorumluları, fiziki/envanter ve eksik listesi kaydedildi."
        );

        Notification::make()
            ->title('HAP verileri kaydedildi')
            ->body("Plan Yılı {$py} master havuzu güncellendi.")
            ->success()
            ->send();
    }

    public function uyariTemizle(int $index): void
    {
        if (! isset($this->veri['oye_ekibi'][$index])) {
            return;
        }

        $gorev = (string) ($this->veri['oye_ekibi'][$index]['gorev'] ?? '');
        $this->veri['oye_ekibi'][$index]['uyari'] = '';
        $this->veri = HapYonetimServisi::veriKaydet(
            $this->veri,
            'OYE Uyarısı Doğrulandı',
            "{$gorev} iletişim/rol uyarısı doğrulandı olarak işaretlendi."
        );

        Notification::make()
            ->title('Uyarı doğrulandı')
            ->body("{$gorev} kaydındaki teyit uyarısı temizlendi.")
            ->success()
            ->send();
    }

    public function sorumluEkle(): void
    {
        $liste = is_array($this->veri['sema_sorumlulari'] ?? null) ? $this->veri['sema_sorumlulari'] : [];
        $sonrakiNo = str_pad((string) (count($liste) + 1), 2, '0', STR_PAD_LEFT);
        $liste[] = [
            'id' => "SRM-{$sonrakiNo}",
            'bolum' => 'Operasyon',
            'gorev' => '',
            'asil' => '',
            'yedek' => '',
        ];
        $this->veri['sema_sorumlulari'] = $liste;
    }

    public function sorumluSil(int $index): void
    {
        if (! isset($this->veri['sema_sorumlulari'][$index])) {
            return;
        }

        unset($this->veri['sema_sorumlulari'][$index]);
        $this->veri['sema_sorumlulari'] = array_values($this->veri['sema_sorumlulari']);
    }

    public function eksikDurumDegistir(int $index): void
    {
        if (! isset($this->veri['eksikler_listesi'][$index])) {
            return;
        }

        $yeniDurum = empty($this->veri['eksikler_listesi'][$index]['tamamlandi']);
        $this->veri['eksikler_listesi'][$index]['tamamlandi'] = $yeniDurum;
        $kod = (string) ($this->veri['eksikler_listesi'][$index]['kod'] ?? 'EKS');
        $this->veri = HapYonetimServisi::veriKaydet(
            $this->veri,
            $yeniDurum ? 'Denetim Eksiği Kapatıldı' : 'Denetim Eksiği Yeniden Açıldı',
            "{$kod} maddesi ".($yeniDurum ? 'tamamlandı olarak işaretlendi.' : 'bekliyor durumuna alındı.')
        );

        Notification::make()
            ->title($yeniDurum ? "{$kod} tamamlandı" : "{$kod} yeniden açıldı")
            ->success()
            ->send();
    }

    public function eksikEkle(): void
    {
        $liste = is_array($this->veri['eksikler_listesi'] ?? null) ? $this->veri['eksikler_listesi'] : [];
        $sonrakiNo = str_pad((string) (count($liste) + 1), 2, '0', STR_PAD_LEFT);
        $liste[] = [
            'kod' => "EKS-{$sonrakiNo}",
            'oncelik' => 'ORTA',
            'konum' => '',
            'aciklama' => '',
            'aksiyon' => '',
            'tamamlandi' => false,
        ];
        $this->veri['eksikler_listesi'] = $liste;
    }

    public function eksikSil(int $index): void
    {
        if (! isset($this->veri['eksikler_listesi'][$index])) {
            return;
        }

        unset($this->veri['eksikler_listesi'][$index]);
        $this->veri['eksikler_listesi'] = array_values($this->veri['eksikler_listesi']);
    }

    public function afetTimiEkle(): void
    {
        $liste = is_array($this->veri['afet_timleri'] ?? null) ? $this->veri['afet_timleri'] : [];
        $no = count($liste) + 1;
        $liste[] = [
            'tim' => "{$no}. Ekip",
            'hekim' => '',
            'toplam_personel' => 5,
            'sertifikali_personel' => 0,
            'eksik_notu' => '',
        ];
        $this->veri['afet_timleri'] = $liste;
    }

    public function afetTimiSil(int $index): void
    {
        if (! isset($this->veri['afet_timleri'][$index])) {
            return;
        }

        unset($this->veri['afet_timleri'][$index]);
        $this->veri['afet_timleri'] = array_values($this->veri['afet_timleri']);
    }

    public function takvimDurumDegistir(int $index): void
    {
        if (! isset($this->veri['mevzuat_takvimi'][$index])) {
            return;
        }

        $mevcut = (string) ($this->veri['mevzuat_takvimi'][$index]['durum'] ?? 'Bekliyor');
        $yeni = $mevcut === 'Tamamlandı' ? 'Bekliyor' : 'Tamamlandı';
        $this->veri['mevzuat_takvimi'][$index]['durum'] = $yeni;
        $donem = (string) ($this->veri['mevzuat_takvimi'][$index]['donem'] ?? '');
        $this->veri = HapYonetimServisi::veriKaydet(
            $this->veri,
            'Mevzuat Takvimi Güncellendi',
            "{$donem} adımı '{$yeni}' olarak işaretlendi."
        );

        Notification::make()
            ->title("{$donem}: {$yeni}")
            ->success()
            ->send();
    }

    public function tebligDurumGuncelle(string $oyeId, string $rol, string $durum): void
    {
        if (! in_array($rol, ['asil', 'yedek'], true)) {
            return;
        }
        $tarih = $durum === 'Tebliğ Edilmedi' ? '' : now()->timezone('Europe/Istanbul')->format('d.m.Y');
        $this->veri['oye_teblig_kayitlari'][$oyeId]["{$rol}_durum"] = $durum;
        $this->veri['oye_teblig_kayitlari'][$oyeId]["{$rol}_tarih"] = $tarih;

        $this->veri = HapYonetimServisi::veriKaydet(
            $this->veri,
            'OYE Tebliğ Durumu Güncellendi',
            "{$oyeId} ({$rol}) tebliğ durumu '{$durum}' olarak kaydedildi."
        );

        Notification::make()
            ->title("{$oyeId} tebliğ durumu kaydedildi")
            ->body(strtoupper($rol).": {$durum}")
            ->success()
            ->send();
    }

    public function tebligPdfIndir(?string $oyeId = null, ?string $senaryo = null): ?StreamedResponse
    {
        try {
            $hedefOye = $oyeId ?: $this->seciliOyeId;
            $hedefSen = $senaryo ?: $this->seciliSenaryo;
            $sonuc = HapOyeTebligServisi::tebligPdfUret($this->veri, $hedefOye, $hedefSen);

            $this->veri = HapYonetimServisi::veriKaydet(
                $this->veri,
                'OYE Tebliğ Föyü PDF Üretildi',
                "{$sonuc['indir_ad']} indirildi."
            );

            $yol = $sonuc['yol'];
            $ad = $sonuc['indir_ad'];

            return response()->streamDownload(function () use ($yol): void {
                if (is_file($yol)) {
                    readfile($yol);
                    @unlink($yol);
                }
            }, $ad, ['Content-Type' => 'application/pdf']);
        } catch (Throwable $e) {
            Notification::make()->title('Tebliğ PDF üretilemedi')->body($e->getMessage())->danger()->send();

            return null;
        }
    }

    public function topluTebligZipIndir(?string $senaryo = null): ?StreamedResponse
    {
        try {
            $hedefSen = $senaryo ?: $this->seciliSenaryo;
            $sonuc = HapOyeTebligServisi::topluTebligZipUret($this->veri, $hedefSen);

            $this->veri = HapYonetimServisi::veriKaydet(
                $this->veri,
                'Toplu OYE Tebliğ Paketi Üretildi',
                "{$sonuc['adet']} yönetici için {$sonuc['indir_ad']} paketlendi."
            );

            $yol = $sonuc['yol'];
            $ad = $sonuc['indir_ad'];

            return response()->streamDownload(function () use ($yol): void {
                if (is_file($yol)) {
                    readfile($yol);
                    @unlink($yol);
                }
            }, $ad, ['Content-Type' => 'application/zip']);
        } catch (Throwable $e) {
            Notification::make()->title('Toplu tebliğ paketi üretilemedi')->body($e->getMessage())->danger()->send();

            return null;
        }
    }

    /** EK 1-C tekil resmi form (Form-01 .. Form-49) tek tıkla A4 PDF indir. */
    public function ek1cFormPdfIndir(string $formKodu, ?string $oyeId = null, ?string $senaryo = null, ?string $yedekAd = null): ?StreamedResponse
    {
        try {
            $sonuc = HapFormIndirmeServisi::formPdfUret(
                $this->veri,
                $formKodu,
                $oyeId,
                $senaryo,
                $yedekAd
            );

            return $this->pdfStream($sonuc['yol'], $sonuc['indir_ad']);
        } catch (Throwable $e) {
            Notification::make()->title("{$formKodu} PDF indirilemedi")->body($e->getMessage())->danger()->send();

            return null;
        }
    }

    /** Seçili OYE yöneticisinin tüm formlarını tek ZIP paketinde indir. */
    public function uyeFormlariZipIndir(?string $oyeId = null, ?string $senaryo = null): ?StreamedResponse
    {
        try {
            $sonuc = HapFormIndirmeServisi::uyeFormlariZipUret(
                $this->veri,
                $oyeId ?: $this->seciliOyeId,
                $senaryo ?: $this->seciliSenaryo
            );
            $yol = $sonuc['yol'];
            $ad = $sonuc['indir_ad'];

            return response()->streamDownload(function () use ($yol): void {
                if (is_file($yol)) {
                    readfile($yol);
                    @unlink($yol);
                }
            }, $ad, ['Content-Type' => 'application/zip']);
        } catch (Throwable $e) {
            Notification::make()->title('Form paketi üretilemedi')->body($e->getMessage())->danger()->send();

            return null;
        }
    }

    public function yeniYilaDevret(): void
    {
        try {
            $sonuc = HapYonetimServisi::yeniYilaDevret($this->veri);
            $this->veri = $sonuc['veri'];
            unset($this->arsivler, $this->yasalGeriSayimlar, $this->mevzuat, $this->dogrulamalar);

            Notification::make()
                ->title("HAP {$sonuc['yeni_yil']} yılına devredildi")
                ->body("Önceki yıl {$sonuc['arsiv_dosya']} olarak arşivlendi; tarihler ve takvim yeni yıla hazırlandı.")
                ->success()
                ->send();
        } catch (Throwable $e) {
            Notification::make()->title('Yıllık devir başarısız')->body($e->getMessage())->danger()->send();
        }
    }

    public function arsivdenYukle(string $dosyaAdi): void
    {
        try {
            $this->veri = HapYonetimServisi::arsivdenYukle($dosyaAdi);
            unset($this->arsivler, $this->yasalGeriSayimlar, $this->mevzuat, $this->dogrulamalar);

            Notification::make()
                ->title('Arşiv geri yüklendi')
                ->body("{$dosyaAdi} verileri aktif çalışma alanına alındı.")
                ->success()
                ->send();
        } catch (Throwable $e) {
        Notification::make()
            ->title('Arşiv yüklenemedi')
            ->body($e->getMessage())
            ->danger()
            ->send();
        }
    }

    // --- MODÜL 1: CANLI OYM KRİZ & TATBİKAT KOMUTA MODU ---

    public function olayAktiveEt(): void
    {
        $simdi = now()->timezone('Europe/Istanbul')->format('d.m.Y H:i');
        $olay = (array) ($this->veri['aktif_olay'] ?? []);
        $olay['aktif'] = true;
        $olay['baslangic_zamani'] = $olay['baslangic_zamani'] ?: $simdi;
        $olay['bitis_zamani'] = '';
        if (trim((string) ($olay['olay_adi'] ?? '')) === '') {
            $olay['olay_adi'] = ($olay['tur'] ?? 'Tatbikat').' — '.$simdi;
        }
        $gunluk = is_array($olay['karar_gunlugu'] ?? null) ? $olay['karar_gunlugu'] : [];
        array_unshift($gunluk, [
            'saat' => $simdi,
            'pozisyon' => 'HAP Başkanı',
            'birim' => 'OYM',
            'karar' => "AMP AKTİVE EDİLDİ ({$olay['amp_seviyesi']} · {$olay['renk_kodu']}). OYE göreve çağrıldı.",
        ]);
        $olay['karar_gunlugu'] = $gunluk;
        $this->veri['aktif_olay'] = $olay;

        $this->veri = HapYonetimServisi::veriKaydet(
            $this->veri,
            'Canlı OYM / AMP Aktivasyonu',
            "{$olay['olay_adi']} ({$olay['amp_seviyesi']}) başlatıldı."
        );

        Notification::make()->title('AMP Aktivasyonu Başlatıldı')->body($olay['olay_adi'])->warning()->send();
    }

    public function olaySonlandir(): void
    {
        $simdi = now()->timezone('Europe/Istanbul')->format('d.m.Y H:i');
        $olay = (array) ($this->veri['aktif_olay'] ?? []);
        $olay['aktif'] = false;
        $olay['bitis_zamani'] = $simdi;
        $gunluk = is_array($olay['karar_gunlugu'] ?? null) ? $olay['karar_gunlugu'] : [];
        array_unshift($gunluk, [
            'saat' => $simdi,
            'pozisyon' => 'HAP Başkanı',
            'birim' => 'OYM',
            'karar' => 'AMP SONLANDIRILDI (Form-32). Kademeli normalleşme ve Form-33 raporlama başlatıldı.',
        ]);
        $olay['karar_gunlugu'] = $gunluk;
        $this->veri['aktif_olay'] = $olay;

        $this->veri = HapYonetimServisi::veriKaydet(
            $this->veri,
            'Canlı OYM / AMP Sonlandırıldı',
            ($olay['olay_adi'] ?? 'Olay')." {$simdi} itibarıyla sonlandırıldı."
        );

        Notification::make()->title('AMP Sonlandırıldı (Form-32 hazır)')->success()->send();
    }

    public function kararEkle(): void
    {
        $metin = trim($this->yeniKararMetin);
        if ($metin === '') {
            Notification::make()->title('Karar / bildirim metni giriniz')->warning()->send();

            return;
        }
        $simdi = now()->timezone('Europe/Istanbul')->format('d.m.Y H:i');
        $gunluk = is_array($this->veri['aktif_olay']['karar_gunlugu'] ?? null)
            ? $this->veri['aktif_olay']['karar_gunlugu']
            : [];
        array_unshift($gunluk, [
            'saat' => $simdi,
            'pozisyon' => trim($this->yeniKararPozisyon) ?: 'OYE',
            'birim' => trim($this->yeniKararBirim) ?: 'OYM',
            'karar' => $metin,
        ]);
        $this->veri['aktif_olay']['karar_gunlugu'] = $gunluk;
        $this->yeniKararMetin = '';

        $this->veri = HapYonetimServisi::veriKaydet($this->veri);
        Notification::make()->title('Form-04 karar kaydı eklendi')->success()->send();
    }

    public function kararSil(int $index): void
    {
        if (! isset($this->veri['aktif_olay']['karar_gunlugu'][$index])) {
            return;
        }
        unset($this->veri['aktif_olay']['karar_gunlugu'][$index]);
        $this->veri['aktif_olay']['karar_gunlugu'] = array_values($this->veri['aktif_olay']['karar_gunlugu']);
        $this->veri = HapYonetimServisi::veriKaydet($this->veri);
    }

    public function krizFormPdfIndir(string $formTipi): ?StreamedResponse
    {
        try {
            $this->veri = HapYonetimServisi::veriKaydet($this->veri);
            $sonuc = HapKrizVeAltyapiServisi::krizFormPdfUret($this->veri, $formTipi);
            $yol = $sonuc['yol'];
            $ad = $sonuc['indir_ad'];

            return response()->streamDownload(function () use ($yol): void {
                if (is_file($yol)) {
                    readfile($yol);
                    @unlink($yol);
                }
            }, $ad, ['Content-Type' => 'application/pdf']);
        } catch (Throwable $e) {
            Notification::make()->title('Kriz formu PDF üretilemedi')->body($e->getMessage())->danger()->send();

            return null;
        }
    }

    // --- MODÜL 3: EK 4-H PROTOKOL & OYM EKİPMAN YÖNETİMİ ---

    public function protokolEkle(): void
    {
        $liste = is_array($this->veri['protokoller'] ?? null) ? $this->veri['protokoller'] : [];
        $liste[] = ['ad' => '', 'kurum' => '', 'imza_tarihi' => '', 'bitis_tarihi' => '', 'durum' => 'Tarih Girilmeli'];
        $this->veri['protokoller'] = $liste;
    }

    public function protokolSil(int $index): void
    {
        if (! isset($this->veri['protokoller'][$index])) {
            return;
        }
        unset($this->veri['protokoller'][$index]);
        $this->veri['protokoller'] = array_values($this->veri['protokoller']);
    }

    // --- MODÜL 4: YILLIK HAP EYLEM PLANI & DAĞITIM ÇİZELGESİ ---

    public function eylemEkle(): void
    {
        $liste = is_array($this->veri['yillik_eylem_plani'] ?? null) ? $this->veri['yillik_eylem_plani'] : [];
        $no = str_pad((string) (count($liste) + 1), 2, '0', STR_PAD_LEFT);
        $liste[] = ['kod' => "EYL-{$no}", 'kategori' => 'İyileştirme', 'faaliyet' => '', 'sorumlu' => '', 'termin' => '', 'durum' => 'Planlandı'];
        $this->veri['yillik_eylem_plani'] = $liste;
    }

    public function eylemSil(int $index): void
    {
        if (! isset($this->veri['yillik_eylem_plani'][$index])) {
            return;
        }
        unset($this->veri['yillik_eylem_plani'][$index]);
        $this->veri['yillik_eylem_plani'] = array_values($this->veri['yillik_eylem_plani']);
    }

    public function dagitimEkle(): void
    {
        $liste = is_array($this->veri['dagitim_cizelgesi'] ?? null) ? $this->veri['dagitim_cizelgesi'] : [];
        $liste[] = ['tip' => 'İç Dağıtım', 'birim' => '', 'adet' => 1, 'basili' => true, 'dijital' => true, 'not' => ''];
        $this->veri['dagitim_cizelgesi'] = $liste;
    }

    public function dagitimSil(int $index): void
    {
        if (! isset($this->veri['dagitim_cizelgesi'][$index])) {
            return;
        }
        unset($this->veri['dagitim_cizelgesi'][$index]);
        $this->veri['dagitim_cizelgesi'] = array_values($this->veri['dagitim_cizelgesi']);
    }

    public function eylemPlaniPdfIndir(): ?StreamedResponse
    {
        try {
            $this->veri = HapYonetimServisi::veriKaydet(
                $this->veri,
                'Yıllık HAP Eylem Planı & Tablo 1–2 PDF Üretildi',
                '15 Ocak KHHB teslim eki (Yıllık Eylem Planı + 72 Saat Özeti + Tablo 1 & Tablo 2) indirildi.'
            );
            $sonuc = HapKrizVeAltyapiServisi::eylemPlaniVeCizelgePdfUret($this->veri);
            $yol = $sonuc['yol'];
            $ad = $sonuc['indir_ad'];

            return response()->streamDownload(function () use ($yol): void {
                if (is_file($yol)) {
                    readfile($yol);
                    @unlink($yol);
                }
            }, $ad, ['Content-Type' => 'application/pdf']);
        } catch (Throwable $e) {
            Notification::make()->title('Eylem Planı PDF üretilemedi')->body($e->getMessage())->danger()->send();

            return null;
        }
    }

    // --- KOLAYLIK 1: MASTER EXCEL İÇE AKTARMA (FARK ÖNİZLEMELİ) ---

    public function excelOnizle(): void
    {
        $this->validate([
            'yuklenecekExcel' => ['required', 'file', 'mimes:xlsx', 'max:20480'],
        ], [
            'yuklenecekExcel.required' => 'Lütfen bir Master Excel (.xlsx) dosyası seçin.',
            'yuklenecekExcel.mimes' => 'Yalnızca .xlsx uzantılı Excel dosyaları yüklenebilir.',
        ]);

        try {
            $sonuc = HapKolaylikServisi::excelFarkAnalizi($this->yuklenecekExcel->getRealPath(), $this->veri);
            $this->excelFarkOnizleme = $sonuc['farklar'];
            $this->excelBekleyenVeri = $sonuc['yeni_veri'];
            $this->yuklenecekExcel = null;

            if ($this->excelFarkOnizleme === []) {
                $this->excelBekleyenVeri = null;
                Notification::make()->title('Değişiklik bulunamadı')->body('Yüklenen Excel mevcut verilerle birebir aynı.')->info()->send();

                return;
            }

            Notification::make()
                ->title(count($this->excelFarkOnizleme).' alan değişikliği tespit edildi')
                ->body('Aşağıdaki fark tablosunu inceleyip "Değişiklikleri Onayla ve Uygula" düğmesine basın.')
                ->success()
                ->send();
        } catch (Throwable $e) {
            Notification::make()->title('Excel okunamadı')->body($e->getMessage())->danger()->send();
        }
    }

    public function excelFarklariUygula(): void
    {
        if (! is_array($this->excelBekleyenVeri)) {
            return;
        }
        $adet = count($this->excelFarkOnizleme);
        $this->veri = HapYonetimServisi::veriKaydet(
            $this->excelBekleyenVeri,
            'Master Excel İçe Aktarıldı',
            "{$adet} alan değişikliği Master Excel yüklemesi ile güncellendi."
        );
        $this->excelFarkOnizleme = [];
        $this->excelBekleyenVeri = null;
        unset($this->dogrulamalar, $this->mevzuat, $this->analiz72Saat, $this->kaiserSatirlari);

        Notification::make()->title("{$adet} değişiklik uygulandı ve kaydedildi")->success()->send();
    }

    public function excelOnizlemeIptal(): void
    {
        $this->excelFarkOnizleme = [];
        $this->excelBekleyenVeri = null;
    }

    // --- KOLAYLIK 2 & 3 & 4: EK 3-A/3-B, TOPLANTI TUTANAĞI, EBYS TALEP, KAISER PDF ---

    public function ek3OnayPdfIndir(): ?StreamedResponse
    {
        try {
            $this->veri = HapYonetimServisi::veriKaydet($this->veri);
            $sonuc = HapKolaylikServisi::ek3OnayPdfUret($this->veri);

            return $this->pdfStream($sonuc['yol'], $sonuc['indir_ad']);
        } catch (Throwable $e) {
            Notification::make()->title('EK 3-A/3-B PDF üretilemedi')->body($e->getMessage())->danger()->send();

            return null;
        }
    }

    public function komisyonTutanagiPdfIndir(): ?StreamedResponse
    {
        try {
            $this->veri = HapYonetimServisi::veriKaydet(
                $this->veri,
                'Komisyon Toplantı Tutanağı PDF Üretildi (Md. 10/5)',
                'Toplantı No: '.($this->veri['komisyon_tutanagi']['toplanti_no'] ?? '')
            );
            $sonuc = HapKolaylikServisi::komisyonTutanagiPdfUret($this->veri);

            return $this->pdfStream($sonuc['yol'], $sonuc['indir_ad']);
        } catch (Throwable $e) {
            Notification::make()->title('Toplantı tutanağı üretilemedi')->body($e->getMessage())->danger()->send();

            return null;
        }
    }

    public function birimTalepPdfIndir(?string $birimKodu = null): ?StreamedResponse
    {
        try {
            $sonuc = HapKolaylikServisi::birimTalepPdfUret($this->veri, $birimKodu ?: $this->seciliTalepBirimi);

            return $this->pdfStream($sonuc['yol'], $sonuc['indir_ad']);
        } catch (Throwable $e) {
            Notification::make()->title('Birim talep PDF üretilemedi')->body($e->getMessage())->danger()->send();

            return null;
        }
    }

    public function kaiserSatirEkle(): void
    {
        $liste = is_array($this->veri['kaiser_tehlikeler'] ?? null) ? $this->veri['kaiser_tehlikeler'] : [];
        $liste[] = ['kategori' => 'Doğal', 'tehlike' => '', 'olasilik' => 1, 'insan' => 1, 'mal' => 1, 'is' => 1, 'hazirlik' => 1, 'ic' => 1, 'dis' => 1];
        $this->veri['kaiser_tehlikeler'] = $liste;
    }

    public function kaiserSatirSil(int $index): void
    {
        if (! isset($this->veri['kaiser_tehlikeler'][$index])) {
            return;
        }
        unset($this->veri['kaiser_tehlikeler'][$index]);
        $this->veri['kaiser_tehlikeler'] = array_values($this->veri['kaiser_tehlikeler']);
    }

    public function kaiserPdfIndir(): ?StreamedResponse
    {
        try {
            $this->veri = HapYonetimServisi::veriKaydet(
                $this->veri,
                'EK 2-C KAISER Risk Analizi PDF Üretildi',
                'Güncel '.($this->veri['yillik_ayarlar']['plan_yili'] ?? '2027').' KAISER tehlike puanlaması dışa aktarıldı.'
            );
            $sonuc = HapKolaylikServisi::kaiserPdfUret($this->veri);

            return $this->pdfStream($sonuc['yol'], $sonuc['indir_ad']);
        } catch (Throwable $e) {
            Notification::make()->title('KAISER PDF üretilemedi')->body($e->getMessage())->danger()->send();

            return null;
        }
    }

    // --- BÖLÜM 1 FİZİKİ, KLİNİK & ENVANTER TABLOLARI (12 BAŞLIK) ---

    public function yoneticiEkle(): void
    {
        $liste = is_array($this->veri['bolum1_tablolar']['hastane_yonetimi'] ?? null)
            ? $this->veri['bolum1_tablolar']['hastane_yonetimi']
            : [];
        $liste[] = ['no' => count($liste) + 1, 'ad_soyad' => '', 'gorev' => ''];
        $this->veri['bolum1_tablolar']['hastane_yonetimi'] = $liste;
    }

    public function yoneticiSil(int $index): void
    {
        if (! isset($this->veri['bolum1_tablolar']['hastane_yonetimi'][$index])) {
            return;
        }
        unset($this->veri['bolum1_tablolar']['hastane_yonetimi'][$index]);
        $this->veri['bolum1_tablolar']['hastane_yonetimi'] = array_values($this->veri['bolum1_tablolar']['hastane_yonetimi']);
    }

    public function ybuSatirEkle(): void
    {
        $liste = is_array($this->veri['bolum1_tablolar']['yogun_bakimlar'] ?? null)
            ? $this->veri['bolum1_tablolar']['yogun_bakimlar']
            : [];
        $liste[] = ['adi' => '', 'seviye' => '3.Basamak', 'konum' => '', 'yatak' => 0, 'ventilator' => 0];
        $this->veri['bolum1_tablolar']['yogun_bakimlar'] = $liste;
    }

    public function ybuSatirSil(int $index): void
    {
        if (! isset($this->veri['bolum1_tablolar']['yogun_bakimlar'][$index])) {
            return;
        }
        unset($this->veri['bolum1_tablolar']['yogun_bakimlar'][$index]);
        $this->veri['bolum1_tablolar']['yogun_bakimlar'] = array_values($this->veri['bolum1_tablolar']['yogun_bakimlar']);
    }

    public function suTankEkle(): void
    {
        $liste = is_array($this->veri['bolum1_tablolar']['su_depolari'] ?? null)
            ? $this->veri['bolum1_tablolar']['su_depolari']
            : [];
        $liste[] = ['no' => count($liste) + 1, 'bina' => 'TSB', 'depo' => '', 'kapasite_m3' => 0, 'tur' => 'Kullanım'];
        $this->veri['bolum1_tablolar']['su_depolari'] = $liste;
    }

    public function suTankSil(int $index): void
    {
        if (! isset($this->veri['bolum1_tablolar']['su_depolari'][$index])) {
            return;
        }
        unset($this->veri['bolum1_tablolar']['su_depolari'][$index]);
        $this->veri['bolum1_tablolar']['su_depolari'] = array_values($this->veri['bolum1_tablolar']['su_depolari']);
    }

    public function asansorEkle(): void
    {
        $liste = is_array($this->veri['bolum1_tablolar']['asansorler'] ?? null)
            ? $this->veri['bolum1_tablolar']['asansorler']
            : [];
        $blok = $this->asansorBlokFiltre !== 'TUMU' ? $this->asansorBlokFiltre : 'A BLOK';
        $liste[] = ['blok' => $blok, 'asansor_no' => '', 'mac_tel' => '', 'seri_no' => '', 'kimlik_no' => '', 'mahal' => '', 'gorevi' => 'Sedye Asansörü', 'katlar' => ''];
        $this->veri['bolum1_tablolar']['asansorler'] = $liste;
    }

    public function asansorSil(int $index): void
    {
        if (! isset($this->veri['bolum1_tablolar']['asansorler'][$index])) {
            return;
        }
        unset($this->veri['bolum1_tablolar']['asansorler'][$index]);
        $this->veri['bolum1_tablolar']['asansorler'] = array_values($this->veri['bolum1_tablolar']['asansorler']);
    }

    public function bolum1PdfIndir(): ?StreamedResponse
    {
        try {
            $this->veri = HapYonetimServisi::veriKaydet($this->veri, 'Bölüm 1 Raporu PDF Üretildi', 'Hastane Yönetimi, Tablo 3–4, Yatak/YBÜ/Su/KBRN ve 92 Asansör raporu indirildi.');
            $sonuc = HapBolum1Servisi::bolum1PdfUret($this->veri);

            return $this->pdfStream($sonuc['yol'], $sonuc['indir_ad']);
        } catch (Throwable $e) {
            Notification::make()->title('Bölüm 1 PDF üretilemedi')->body($e->getMessage())->danger()->send();

            return null;
        }
    }

    public function bolum1ExcelIndir(): ?StreamedResponse
    {
        try {
            $this->veri = HapYonetimServisi::veriKaydet($this->veri, 'Bölüm 1 Excel Dışa Aktarıldı', '8 sekmeli Bölüm 1 fiziki/klinik/envanter Excel indirildi.');
            $sonuc = HapBolum1Servisi::bolum1ExcelUret($this->veri);
            $yol = $sonuc['yol'];
            $ad = $sonuc['indir_ad'];

            return response()->streamDownload(function () use ($yol): void {
                if (is_file($yol)) {
                    readfile($yol);
                    @unlink($yol);
                }
            }, $ad, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
        } catch (Throwable $e) {
            Notification::make()->title('Bölüm 1 Excel üretilemedi')->body($e->getMessage())->danger()->send();

            return null;
        }
    }

    // --- MODÜL 1: BİNA ACİL DURUM EKİPLERİ, EĞİTİM (FORM-45), TATBİKAT (FORM-46) & DÖF ---

    public function acilEkipUyeEkle(): void
    {
        $liste = is_array($this->veri['acil_durum_ekipleri'] ?? null) ? $this->veri['acil_durum_ekipleri'] : [];
        $tur = $this->ekipTurFiltre !== 'TUMU' ? $this->ekipTurFiltre : 'Söndürme Ekibi';
        $liste[] = [
            'ekip_turu' => $tur,
            'blok_kat' => '',
            'ad_soyad' => '',
            'unvan_birim' => '',
            'gorev' => 'Üye',
            'telefon' => '',
            'egitim_tarihi' => now()->format('Y-m-d'),
            'sertifika_bitis' => now()->addYears($tur === 'İlk Yardım Ekibi' ? 3 : 1)->format('Y-m-d'),
        ];
        $this->veri['acil_durum_ekipleri'] = $liste;
    }

    public function acilEkipUyeSil(int $index): void
    {
        if (! isset($this->veri['acil_durum_ekipleri'][$index])) {
            return;
        }
        unset($this->veri['acil_durum_ekipleri'][$index]);
        $this->veri['acil_durum_ekipleri'] = array_values($this->veri['acil_durum_ekipleri']);
    }

    public function egitimKayitEkle(): void
    {
        $liste = is_array($this->veri['egitim_kayitlari'] ?? null) ? $this->veri['egitim_kayitlari'] : [];
        $liste[] = [
            'tarih' => now()->format('Y-m-d'),
            'egitim_adi' => '',
            'tur' => 'Temel Afet Bilinci & HAP Tanıtım',
            'egitmen_kurum' => 'Bursa Şehir Hastanesi Eğitim Birimi',
            'hedef_grup' => 'Tüm Personel',
            'katilimci_sayisi' => 0,
            'belge_durumu' => 'Planlandı',
        ];
        $this->veri['egitim_kayitlari'] = $liste;
    }

    public function egitimKayitSil(int $index): void
    {
        if (! isset($this->veri['egitim_kayitlari'][$index])) {
            return;
        }
        unset($this->veri['egitim_kayitlari'][$index]);
        $this->veri['egitim_kayitlari'] = array_values($this->veri['egitim_kayitlari']);
    }

    public function tatbikatKayitEkle(): void
    {
        $liste = is_array($this->veri['tatbikat_kayitlari'] ?? null) ? $this->veri['tatbikat_kayitlari'] : [];
        $py = (string) ($this->veri['yillik_ayarlar']['plan_yili'] ?? '2027');
        $liste[] = [
            'yil' => $py,
            'tarih' => "{$py}-06-15",
            'tur' => 'Saha (Fonksiyonel) Tatbikatı',
            'senaryo' => '',
            'duyuru_tarihi' => "{$py}-06-05",
            'il_saglik_bildirim' => 'Planlandı',
            'katilimci_sayisi' => 0,
            'sure_dk' => 120,
            'durum' => 'Planlandı',
            'gozlemci_ozet' => '',
        ];
        $this->veri['tatbikat_kayitlari'] = $liste;
    }

    public function tatbikatKayitSil(int $index): void
    {
        if (! isset($this->veri['tatbikat_kayitlari'][$index])) {
            return;
        }
        unset($this->veri['tatbikat_kayitlari'][$index]);
        $this->veri['tatbikat_kayitlari'] = array_values($this->veri['tatbikat_kayitlari']);
    }

    public function tatbikatDofEkle(): void
    {
        $liste = is_array($this->veri['tatbikat_doflari'] ?? null) ? $this->veri['tatbikat_doflari'] : [];
        $liste[] = [
            'kod' => 'DOF-'.str_pad((string) (count($liste) + 1), 2, '0', STR_PAD_LEFT),
            'kaynak_tatbikat' => '',
            'tespit_edilen_aksaklik' => '',
            'iyilestirme_faaliyeti' => '',
            'sorumlu_birim' => '',
            'termin' => now()->addDays(30)->format('Y-m-d'),
            'durum' => 'Açık',
            'kapanis_tarihi' => '',
        ];
        $this->veri['tatbikat_doflari'] = $liste;
    }

    public function tatbikatDofSil(int $index): void
    {
        if (! isset($this->veri['tatbikat_doflari'][$index])) {
            return;
        }
        unset($this->veri['tatbikat_doflari'][$index]);
        $this->veri['tatbikat_doflari'] = array_values($this->veri['tatbikat_doflari']);
    }

    public function tatbikatDofDurumDegistir(int $index): void
    {
        if (! isset($this->veri['tatbikat_doflari'][$index])) {
            return;
        }
        $kapali = ($this->veri['tatbikat_doflari'][$index]['durum'] ?? '') === 'Kapatıldı';
        $this->veri['tatbikat_doflari'][$index]['durum'] = $kapali ? 'Açık' : 'Kapatıldı';
        $this->veri['tatbikat_doflari'][$index]['kapanis_tarihi'] = $kapali ? '' : now()->timezone('Europe/Istanbul')->format('d.m.Y');
        $kod = (string) ($this->veri['tatbikat_doflari'][$index]['kod'] ?? 'DÖF');
        $this->veri = HapYonetimServisi::veriKaydet($this->veri, 'Tatbikat DÖF Güncellendi', "{$kod} durumu güncellendi.");
        unset($this->ekipTatbikatAnaliz);
    }

    public function ekipTatbikatPdfIndir(string $tip = 'tumu'): ?StreamedResponse
    {
        try {
            $this->veri = HapYonetimServisi::veriKaydet($this->veri, 'Ekipler & Form-45/46/DÖF PDF Üretildi', "Kapsam: {$tip}");
            $sonuc = HapEkipVeTatbikatServisi::raporPdfUret($this->veri, $tip);

            return $this->pdfStream($sonuc['yol'], $sonuc['indir_ad']);
        } catch (Throwable $e) {
            Notification::make()->title('PDF üretilemedi')->body($e->getMessage())->danger()->send();

            return null;
        }
    }

    public function ekipTatbikatExcelIndir(): ?StreamedResponse
    {
        try {
            $this->veri = HapYonetimServisi::veriKaydet($this->veri, 'Ekipler & Tatbikat Excel Üretildi', '4 sekmeli Excel dışa aktarıldı.');
            $sonuc = HapEkipVeTatbikatServisi::excelUret($this->veri);
            $yol = $sonuc['yol'];
            $ad = $sonuc['indir_ad'];

            return response()->streamDownload(function () use ($yol): void {
                if (is_file($yol)) {
                    readfile($yol);
                    @unlink($yol);
                }
            }, $ad, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
        } catch (Throwable $e) {
            Notification::make()->title('Excel üretilemedi')->body($e->getMessage())->danger()->send();

            return null;
        }
    }

    public function tatbikatSenaryosunuYukle(string $senaryoMetni): void
    {
        $this->seciliTatbikatSenaryo = HapEkipVeTatbikatServisi::senaryoMetnindenKod($senaryoMetni);
        unset($this->tatbikatFormMatrisi);

        $ad = $this->tatbikatFormMatrisi['senaryo']['ad'] ?? $this->seciliTatbikatSenaryo;
        Notification::make()
            ->title("Tatbikat form matrisi güncellendi: {$ad}")
            ->body('Aşağıdaki "Tatbikat Senaryosuna Göre Otomatik Form & Sorumlu Matrisi" bölümünden tüm formları görebilirsiniz.')
            ->info()
            ->send();
    }

    public function tatbikatFormMatrisiPdfIndir(): ?StreamedResponse
    {
        try {
            $sonuc = HapEkipVeTatbikatServisi::tatbikatFormMatrisiPdfUret($this->veri, $this->seciliTatbikatSenaryo);

            return $this->pdfStream($sonuc['yol'], $sonuc['indir_ad']);
        } catch (Throwable $e) {
            Notification::make()->title('Tatbikat form matrisi PDF üretilemedi')->body($e->getMessage())->danger()->send();

            return null;
        }
    }

    // --- MODÜL 2: İK PERSONEL, 183 BRANŞ, 6 AYLIK EXCEL & BOZUK GSM / KVKK ---

    public function ikOzetiEnvantereEsitle(): void
    {
        $this->veri = HapIkPersonelServisi::ozetiEnvantereEsitle($this->veri);
        $this->veri = HapYonetimServisi::veriKaydet($this->veri, 'İK Personel Toplamları Eşitlendi', '8.1.26–8.1.28 İK toplamları Sekme 5 envanter alanlarına aktarıldı.');
        unset($this->ikOzet, $this->dogrulamalar);
        Notification::make()->title('İK toplamları Sekme 5 ile eşitlendi')->success()->send();
    }

    public function ikExcelIndir(): ?StreamedResponse
    {
        try {
            $sonuc = HapIkPersonelServisi::ikExcelUret($this->veri);
            $yol = $sonuc['yol'];
            $ad = $sonuc['indir_ad'];

            return response()->streamDownload(function () use ($yol): void {
                if (is_file($yol)) {
                    readfile($yol);
                    @unlink($yol);
                }
            }, $ad, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
        } catch (Throwable $e) {
            Notification::make()->title('İK Excel üretilemedi')->body($e->getMessage())->danger()->send();

            return null;
        }
    }

    public function ikPdfIndir(): ?StreamedResponse
    {
        try {
            $this->veri = HapYonetimServisi::veriKaydet($this->veri, 'İK Personel & Branş PDF Üretildi', '8.1.26–8.1.28 personel dağılım raporu indirildi.');
            $sonuc = HapIkPersonelServisi::ikPdfUret($this->veri);

            return $this->pdfStream($sonuc['yol'], $sonuc['indir_ad']);
        } catch (Throwable $e) {
            Notification::make()->title('İK PDF üretilemedi')->body($e->getMessage())->danger()->send();

            return null;
        }
    }

    public function ikIstatistikExcelYukle(): void
    {
        $this->validate([
            'yuklenecekIkExcel' => ['required', 'file', 'mimes:xlsx', 'max:20480'],
        ], [
            'yuklenecekIkExcel.required' => 'Lütfen 5 sekmeli İK Excel (.xlsx) dosyasını seçin.',
            'yuklenecekIkExcel.mimes' => 'Yalnızca .xlsx uzantılı Excel dosyaları yüklenebilir.',
        ]);

        try {
            $sonuc = HapIkPersonelServisi::ikIstatistikExcelIceAktar($this->yuklenecekIkExcel->getRealPath(), $this->veri);
            $this->veri = HapYonetimServisi::veriKaydet($sonuc['veri'], '6 Aylık İK Excel İçe Aktarıldı', $sonuc['ozet_mesaj']);
            $this->yuklenecekIkExcel = null;
            unset($this->ikOzet, $this->dogrulamalar);

            Notification::make()->title('İK verileri güncellendi')->body($sonuc['ozet_mesaj'])->success()->send();
        } catch (Throwable $e) {
            Notification::make()->title('İK Excel okunamadı')->body($e->getMessage())->danger()->send();
        }
    }

    public function gsmDenetleVeKvkkIndir(): ?StreamedResponse
    {
        $this->validate([
            'yuklenecekGsmExcel' => ['required', 'file', 'mimes:xlsx', 'max:30720'],
        ], [
            'yuklenecekGsmExcel.required' => 'Lütfen personel iletişim Excel (.xlsx) dosyasını seçin.',
            'yuklenecekGsmExcel.mimes' => 'Yalnızca .xlsx uzantılı Excel dosyaları yüklenebilir.',
        ]);

        try {
            $py = (string) ($this->veri['yillik_ayarlar']['plan_yili'] ?? '2027');
            $sonuc = HapIkPersonelServisi::gsmDenetleVeKvkkExcelUret($this->yuklenecekGsmExcel->getRealPath(), $py);
            $this->yuklenecekGsmExcel = null;
            $this->gsmDenetimSonucu = [
                'toplam_satir' => $sonuc['toplam_satir'],
                'gecerli_gsm' => $sonuc['gecerli_gsm'],
                'eksik_gsm' => $sonuc['eksik_gsm'],
                'hatali_gsm' => $sonuc['hatali_gsm'],
            ];

            $hataliSayi = count($sonuc['hatali_gsm']);
            Notification::make()
                ->title("GSM Denetimi Tamamlandı ({$hataliSayi} hatalı)")
                ->body("{$sonuc['toplam_satir']} satır tarandı; KVKK maskeli Excel indiriliyor.")
                ->color($hataliSayi > 0 ? 'warning' : 'success')
                ->send();

            $yol = $sonuc['kvkk_yol'];
            $ad = $sonuc['kvkk_ad'];

            return response()->streamDownload(function () use ($yol): void {
                if (is_file($yol)) {
                    readfile($yol);
                    @unlink($yol);
                }
            }, $ad, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
        } catch (Throwable $e) {
            Notification::make()->title('GSM denetimi başarısız')->body($e->getMessage())->danger()->send();

            return null;
        }
    }

    // --- MODÜL 3: YORA (FORM-48/49) & PERİYODİK BAKIM / NDK / SKT TAKVİMİ ---

    public function yoraKayitEkle(): void
    {
        $liste = is_array($this->veri['yora_kayitlari'] ?? null) ? $this->veri['yora_kayitlari'] : [];
        $liste[] = [
            'blok_birim' => '',
            'kategori' => 'Dolap, Raf & Arşiv Sabitleme',
            'risk_sorun' => '',
            'onlem_sabitleme' => '',
            'sorumlu' => 'Teknik Hizmetler / BRS-İSS',
            'termin' => now()->addDays(60)->format('Y-m-d'),
            'durum' => 'Planlandı',
        ];
        $this->veri['yora_kayitlari'] = $liste;
    }

    public function yoraKayitSil(int $index): void
    {
        if (! isset($this->veri['yora_kayitlari'][$index])) {
            return;
        }
        unset($this->veri['yora_kayitlari'][$index]);
        $this->veri['yora_kayitlari'] = array_values($this->veri['yora_kayitlari']);
    }

    public function bakimSktEkle(): void
    {
        $liste = is_array($this->veri['periyodik_bakim_skt'] ?? null) ? $this->veri['periyodik_bakim_skt'] : [];
        $liste[] = [
            'kod' => 'BKM-'.str_pad((string) (count($liste) + 1), 2, '0', STR_PAD_LEFT),
            'kategori' => 'Jeneratör & UPS Yük Testi',
            'ekipman_sistem' => '',
            'periyot' => 'Yıllık',
            'sorumlu_birim' => 'Teknik Hizmetler / BRS-İSS',
            'son_tarih' => now()->format('Y-m-d'),
            'sonraki_tarih' => now()->addYear()->format('Y-m-d'),
            'not' => '',
        ];
        $this->veri['periyodik_bakim_skt'] = $liste;
    }

    public function bakimSktSil(int $index): void
    {
        if (! isset($this->veri['periyodik_bakim_skt'][$index])) {
            return;
        }
        unset($this->veri['periyodik_bakim_skt'][$index]);
        $this->veri['periyodik_bakim_skt'] = array_values($this->veri['periyodik_bakim_skt']);
    }

    public function yoraBakimPdfIndir(string $tip = 'tumu'): ?StreamedResponse
    {
        try {
            $this->veri = HapYonetimServisi::veriKaydet($this->veri, 'YORA & Periyodik Bakım PDF Üretildi', "Kapsam: {$tip}");
            $sonuc = HapYoraVeBakimServisi::raporPdfUret($this->veri, $tip);

            return $this->pdfStream($sonuc['yol'], $sonuc['indir_ad']);
        } catch (Throwable $e) {
            Notification::make()->title('YORA/Bakım PDF üretilemedi')->body($e->getMessage())->danger()->send();

            return null;
        }
    }

    public function yoraBakimExcelIndir(): ?StreamedResponse
    {
        try {
            $sonuc = HapYoraVeBakimServisi::excelUret($this->veri);
            $yol = $sonuc['yol'];
            $ad = $sonuc['indir_ad'];

            return response()->streamDownload(function () use ($yol): void {
                if (is_file($yol)) {
                    readfile($yol);
                    @unlink($yol);
                }
            }, $ad, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
        } catch (Throwable $e) {
            Notification::make()->title('YORA/Bakım Excel üretilemedi')->body($e->getMessage())->danger()->send();

            return null;
        }
    }

    // --- MODÜL 4: ARAÇ FİLOSU (8 ARAÇ + 13 ŞOFÖR + 13 İÇ ARAÇ) & KAN MERKEZİ ---

    public function aracEkle(): void
    {
        $liste = is_array($this->veri['arac_filosu']['araclar'] ?? null) ? $this->veri['arac_filosu']['araclar'] : [];
        $liste[] = [
            'arac_adi' => '',
            'plaka' => '',
            'kullanim_amaci' => 'Hizmet Aracı',
            'muayene_bitis' => now()->addYear()->format('Y-m-d'),
            'sigorta_bitis' => now()->addYear()->format('Y-m-d'),
        ];
        $this->veri['arac_filosu']['araclar'] = $liste;
    }

    public function aracSil(int $index): void
    {
        if (! isset($this->veri['arac_filosu']['araclar'][$index])) {
            return;
        }
        unset($this->veri['arac_filosu']['araclar'][$index]);
        $this->veri['arac_filosu']['araclar'] = array_values($this->veri['arac_filosu']['araclar']);
    }

    public function soforEkle(): void
    {
        $liste = is_array($this->veri['arac_filosu']['soforler'] ?? null) ? $this->veri['arac_filosu']['soforler'] : [];
        $liste[] = [
            'sira' => count($liste) + 1,
            'ad_soyad' => '',
            'mezuniyet' => 'Lise',
            'meslek' => 'Şoför',
            'telefon' => '',
            'ehliyet' => 'B',
        ];
        $this->veri['arac_filosu']['soforler'] = $liste;
    }

    public function soforSil(int $index): void
    {
        if (! isset($this->veri['arac_filosu']['soforler'][$index])) {
            return;
        }
        unset($this->veri['arac_filosu']['soforler'][$index]);
        $this->veri['arac_filosu']['soforler'] = array_values($this->veri['arac_filosu']['soforler']);
    }

    public function filoKanPdfIndir(bool $kvkk = false): ?StreamedResponse
    {
        try {
            $sonuc = HapFiloVeKanServisi::raporPdfUret($this->veri, $kvkk);

            return $this->pdfStream($sonuc['yol'], $sonuc['indir_ad']);
        } catch (Throwable $e) {
            Notification::make()->title('Filo & Kan Merkezi PDF üretilemedi')->body($e->getMessage())->danger()->send();

            return null;
        }
    }

    public function filoKanExcelIndir(): ?StreamedResponse
    {
        try {
            $sonuc = HapFiloVeKanServisi::excelUret($this->veri);
            $yol = $sonuc['yol'];
            $ad = $sonuc['indir_ad'];

            return response()->streamDownload(function () use ($yol): void {
                if (is_file($yol)) {
                    readfile($yol);
                    @unlink($yol);
                }
            }, $ad, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
        } catch (Throwable $e) {
            Notification::make()->title('Filo & Kan Merkezi Excel üretilemedi')->body($e->getMessage())->danger()->send();

            return null;
        }
    }

    // --- MODÜL 5 & 6: FORM-47 REHBER, EVRAK KASASI & YÖNETİCİ DEĞİŞİKLİĞİ SİHİRBAZI ---

    public function rehberSatirEkle(): void
    {
        $liste = is_array($this->veri['dis_kurum_rehberi'] ?? null) ? $this->veri['dis_kurum_rehberi'] : [];
        $liste[] = ['kurum' => '', 'telefon' => '', 'ozellik' => 'Sabit Telefon', 'son_teyit' => now()->format('Y-m-d')];
        $this->veri['dis_kurum_rehberi'] = $liste;
    }

    public function rehberSatirSil(int $index): void
    {
        if (! isset($this->veri['dis_kurum_rehberi'][$index])) {
            return;
        }
        unset($this->veri['dis_kurum_rehberi'][$index]);
        $this->veri['dis_kurum_rehberi'] = array_values($this->veri['dis_kurum_rehberi']);
    }

    public function form47PdfIndir(): ?StreamedResponse
    {
        try {
            $sonuc = HapRehberVeArsivServisi::form47PdfUret($this->veri);

            return $this->pdfStream($sonuc['yol'], $sonuc['indir_ad']);
        } catch (Throwable $e) {
            Notification::make()->title('Form-47 PDF üretilemedi')->body($e->getMessage())->danger()->send();

            return null;
        }
    }

    public function evrakKasasinaYukle(): void
    {
        $this->validate([
            'evrakBaslik' => ['required', 'string', 'min:3', 'max:200'],
            'yuklenecekEvrak' => ['required', 'file', 'mimes:pdf,png,jpg,jpeg,docx,xlsx', 'max:25600'],
        ], [
            'evrakBaslik.required' => 'Belge veya kroki başlığını giriniz.',
            'yuklenecekEvrak.required' => 'Lütfen yüklenecek dosyayı seçin.',
            'yuklenecekEvrak.mimes' => 'PDF, PNG, JPG, DOCX veya XLSX yüklenebilir.',
        ]);

        $klasor = HapRehberVeArsivServisi::evrakKlasoru();
        File::ensureDirectoryExists($klasor);

        $ext = strtolower((string) $this->yuklenecekEvrak->getClientOriginalExtension());
        $temizAd = preg_replace('/[^A-Za-z0-9._-]/', '_', (string) $this->yuklenecekEvrak->getClientOriginalName()) ?: "evrak.{$ext}";
        $dosyaAdi = now()->format('Ymd_His').'_'.$temizAd;
        $hedef = $klasor.DIRECTORY_SEPARATOR.$dosyaAdi;
        File::copy($this->yuklenecekEvrak->getRealPath(), $hedef);

        $liste = is_array($this->veri['evrak_kasasi'] ?? null) ? $this->veri['evrak_kasasi'] : [];
        array_unshift($liste, [
            'yil' => trim($this->evrakYili) ?: (string) ($this->veri['yillik_ayarlar']['plan_yili'] ?? '2027'),
            'kategori' => $this->evrakKategori,
            'baslik' => trim($this->evrakBaslik),
            'dosya' => $dosyaAdi,
            'boyut_kb' => (int) ceil((int) File::size($hedef) / 1024),
            'tarih' => now()->timezone('Europe/Istanbul')->format('d.m.Y H:i'),
        ]);
        $this->veri['evrak_kasasi'] = $liste;
        $this->veri = HapYonetimServisi::veriKaydet($this->veri, 'Evrak Kasasına Belge Yüklendi', "{$this->evrakBaslik} ({$dosyaAdi})");

        $this->yuklenecekEvrak = null;
        $this->evrakBaslik = '';

        Notification::make()->title('Belge kasaya yüklendi')->success()->send();
    }

    public function evrakIndir(int $index): ?StreamedResponse
    {
        try {
            $kayit = $this->veri['evrak_kasasi'][$index] ?? null;
            if (! is_array($kayit) || empty($kayit['dosya'])) {
                return null;
            }
            $yol = HapRehberVeArsivServisi::guvenliEvrakYolu((string) $kayit['dosya']);
            $ad = (string) $kayit['dosya'];

            return response()->streamDownload(function () use ($yol): void {
                if (is_file($yol)) {
                    readfile($yol);
                }
            }, $ad);
        } catch (Throwable $e) {
            Notification::make()->title('Belge indirilemedi')->body($e->getMessage())->danger()->send();

            return null;
        }
    }

    public function evrakSil(int $index): void
    {
        $kayit = $this->veri['evrak_kasasi'][$index] ?? null;
        if (! is_array($kayit)) {
            return;
        }
        if (! empty($kayit['dosya'])) {
            HapRehberVeArsivServisi::evrakSil((string) $kayit['dosya']);
        }
        unset($this->veri['evrak_kasasi'][$index]);
        $this->veri['evrak_kasasi'] = array_values($this->veri['evrak_kasasi']);
        $this->veri = HapYonetimServisi::veriKaydet($this->veri, 'Evrak Kasasından Belge Silindi', (string) ($kayit['baslik'] ?? ''));
    }

    public function yoneticiDegisikligiUygula(): void
    {
        try {
            $sonuc = HapRehberVeArsivServisi::yoneticiDegisikligiUygula($this->veri, [
                'oye_id' => $this->degisimOyeId,
                'rol' => $this->degisimRol,
                'yeni_ad' => $this->degisimYeniAd,
                'yeni_unvan' => $this->degisimYeniUnvan,
                'yeni_tel' => $this->degisimYeniTel,
                'yeni_email' => $this->degisimYeniEmail,
                'neden' => $this->degisimNedeni,
            ]);

            $this->veri = HapYonetimServisi::veriKaydet($sonuc['veri'], 'OYE Yönetici Değişikliği (Md. 15/1)', $sonuc['ozet']);
            $this->sonDegisimEbys = $sonuc['ebys_metin'];
            $this->degisimYeniAd = '';
            $this->degisimYeniUnvan = '';
            $this->degisimYeniTel = '';
            $this->degisimYeniEmail = '';

            Notification::make()->title('Yönetici değişikliği kaydedildi')->body($sonuc['ozet'])->success()->send();
        } catch (Throwable $e) {
            Notification::make()->title('Değişiklik uygulanamadı')->body($e->getMessage())->danger()->send();
        }
    }

    private function pdfStream(string $yol, string $ad): StreamedResponse
    {
        return response()->streamDownload(function () use ($yol): void {
            if (is_file($yol)) {
                readfile($yol);
                @unlink($yol);
            }
        }, $ad, ['Content-Type' => 'application/pdf']);
    }

    public function modulYukle(): void
    {
        $this->validate([
            'yuklenecekModul' => ['required', 'file', 'mimes:docx', 'max:204800'],
        ], [
            'yuklenecekModul.required' => 'Lütfen bir Word (.docx) şablon dosyası seçin.',
            'yuklenecekModul.mimes' => 'Yalnızca .docx uzantılı Word dosyaları yüklenebilir.',
            'yuklenecekModul.max' => 'Dosya boyutu en fazla 200 MB olabilir.',
        ]);

        $orijinalAd = basename((string) $this->yuklenecekModul->getClientOriginalName());
        $guvenliAd = preg_replace('/[^A-Za-z0-9._-]/', '_', $orijinalAd) ?: ('HAP_Sablon_'.now()->format('Ymd_His').'.docx');
        if (! str_ends_with(strtolower($guvenliAd), '.docx')) {
            $guvenliAd .= '.docx';
        }

        $hedefKlasor = HapYonetimServisi::sablonKlasoru();
        File::ensureDirectoryExists($hedefKlasor);
        $hedefYol = $hedefKlasor.DIRECTORY_SEPARATOR.$guvenliAd;

        File::copy($this->yuklenecekModul->getRealPath(), $hedefYol);
        $this->yuklenecekModul = null;
        unset($this->sablonlar);

        $this->veri = HapYonetimServisi::veriKaydet(
            $this->veri,
            'Word Şablonu Yüklendi',
            "{$guvenliAd} şablon klasörüne eklendi."
        );

        Notification::make()
            ->title('Word şablonu eklendi')
            ->body("{$guvenliAd} artık çıktılara dahil edilecek.")
            ->success()
            ->send();
    }

    /** Tek şablon varsa doğrudan .docx, birden fazla şablon varsa toplu .zip indirir. */
    public function anaCiktiIndir(bool $kvkk = false): ?StreamedResponse
    {
        $sablonlar = $this->sablonlar;
        if (count($sablonlar) === 1) {
            return $this->tekModulIndir($sablonlar[0]['ad'], $kvkk);
        }

        return $this->topluZipIndir($kvkk);
    }

    public function tekModulIndir(string $dosyaAdi, bool $kvkk = false): ?StreamedResponse
    {
        try {
            $sonuc = HapYonetimServisi::wordUret($dosyaAdi, $this->veri, $kvkk);
            $this->sonUretimOzeti = [[
                'dosya' => $sonuc['indir_ad'],
                'duzeltme' => $sonuc['duzeltme'],
                'kvkk_maske' => $sonuc['kvkk_maske'],
            ]];

            $tip = $kvkk ? 'KVKK Maskeli Word Üretildi' : 'İç Nüsha Word Üretildi';
            $this->veri = HapYonetimServisi::veriKaydet(
                $this->veri,
                $tip,
                "{$sonuc['indir_ad']} üretildi ({$sonuc['duzeltme']} alan eşleştirme, {$sonuc['kvkk_maske']} KVKK maskeleme)."
            );

            $yol = $sonuc['yol'];
            $indirAd = $sonuc['indir_ad'];

            return response()->streamDownload(function () use ($yol): void {
                if (is_file($yol)) {
                    readfile($yol);
                    @unlink($yol);
                }
            }, $indirAd, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            ]);
        } catch (Throwable $e) {
            Notification::make()
                ->title('Word dosyası üretilemedi')
                ->body($e->getMessage())
                ->danger()
                ->send();

            return null;
        }
    }

    public function topluZipIndir(bool $kvkk = false): ?StreamedResponse
    {
        try {
            $sonuc = HapYonetimServisi::topluZipUret($this->veri, $kvkk);
            $this->sonUretimOzeti = $sonuc['ozet'];

            $toplamDuzeltme = array_sum(array_column($sonuc['ozet'], 'duzeltme'));
            $toplamMaske = array_sum(array_column($sonuc['ozet'], 'kvkk_maske'));
            $modulSayisi = count($sonuc['ozet']);
            $tip = $kvkk ? 'Dış Paylaşım (KVKK Maskeli ZIP)' : 'İç Nüsha (Toplu Word ZIP)';

            $this->veri = HapYonetimServisi::veriKaydet(
                $this->veri,
                $tip,
                "{$modulSayisi} Word dosyası paketlendi ({$toplamDuzeltme} alan güncelleme, {$toplamMaske} KVKK maskeleme)."
            );

            $yol = $sonuc['yol'];
            $indirAd = $sonuc['indir_ad'];

            return response()->streamDownload(function () use ($yol): void {
                if (is_file($yol)) {
                    readfile($yol);
                    @unlink($yol);
                }
            }, $indirAd, [
                'Content-Type' => 'application/zip',
            ]);
        } catch (Throwable $e) {
            Notification::make()
                ->title('ZIP paketi üretilemedi')
                ->body($e->getMessage())
                ->danger()
                ->send();

            return null;
        }
    }

    public function masterExcelIndir(): ?StreamedResponse
    {
        try {
            $sonuc = HapYonetimServisi::masterExcelUret($this->veri);
            $this->veri = HapYonetimServisi::veriKaydet(
                $this->veri,
                'Master Excel Dışa Aktarıldı',
                "{$sonuc['indir_ad']} indirildi."
            );

            $yol = $sonuc['yol'];
            $indirAd = $sonuc['indir_ad'];

            return response()->streamDownload(function () use ($yol): void {
                if (is_file($yol)) {
                    readfile($yol);
                    @unlink($yol);
                }
            }, $indirAd, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]);
        } catch (Throwable $e) {
            Notification::make()
                ->title('Excel üretilemedi')
                ->body($e->getMessage())
                ->danger()
                ->send();

            return null;
        }
    }
}
