<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\SinirliErisim;
use App\Models\Firma;
use App\Models\KimyasalKutuphane;
use App\Models\KimyasalUrun;
use App\Support\KimyasalDepolamaMotoru;
use App\Support\KimyasalEnvanterUretici;
use App\Support\KimyasalKatalogVerisi;
use BackedEnum;
use Carbon\Carbon;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/**
 * Tek Firma Kimyasal Madde Envanteri — İSG Studio `/kimyasal-envanter` akışı +
 * MEHSE üstünlükleri (Gerçek GBF/SDS PDF yükleme, 4'lü KPI, Çapraz Depolama Uyumsuzluğu,
 * Toplu Excel/Metin ekleme, 35+ alanlı sağ çekmece, canlı belge önizleme, 35 sütun seçicili
 * Excel & 2 biçimli PDF, tek tık COSHH Risk Değerlendirmesi).
 */
class FirmaKimyasallari extends Page
{
    use SinirliErisim;
    use WithFileUploads;

    /** [M8] Kimyasal envanter & çapraz depolama matrisi için tam masaüstü genişliği. */
    protected Width|string|null $maxContentWidth = Width::Full;

    protected string $view = 'filament.pages.firma-kimyasallari';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-beaker';

    protected static string|UnitEnum|null $navigationGroup = 'Firmalar';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?int $navigationSort = 4;

    protected static ?string $slug = 'firma-kimyasallari';

    protected static ?string $title = 'Kimyasal Madde Envanteri';

    protected static ?string $navigationLabel = 'Kimyasal Envanteri';

    public static function canAccess(): bool
    {
        $kullanici = Filament::auth()->user();

        return $kullanici instanceof \App\Models\User
            && (bool) ($kullanici->aktif ?? true)
            && ! $kullanici->hekimMi();
    }

    #[Url(as: 'firma')]
    public ?int $firmaId = null;

    // Katalog arama
    public string $katalogSorgu = '';

    // Paneller & Modallar
    public bool $topluAcik = false;

    public string $topluSekme = 'excel'; // excel | metin

    public bool $indirAcik = false;

    public bool $onizlemeAcik = false;

    public bool $kaynakNotlariAcik = false;

    // TRGS 510 (2021) Etkileşimli Depolama Uyumluluk Paneli
    public bool $matrisPanelAcik = false;

    public string $matrisSekme = 'yerlesim'; // yerlesim | matris | karsilastir | trgs510

    public ?int $seciliHucreSatir = null;

    public ?int $seciliHucreSutun = null;

    public string $karsilastirA = '';

    public string $karsilastirB = '';

    public string $referansLgk = '3';

    // İndirme sütun seçici
    /** @var array<int, string> */
    public array $seciliSutunlar = [];

    // Toplu ekleme
    public ?TemporaryUploadedFile $excelDosyasi = null;

    public string $topluMetin = '';

    public ?string $topluOzet = null;

    /** @var array<int, string> */
    public array $topluHatalar = [];

    // Tablo hızlı filtre & sıralama
    public string $arama = '';

    public string $sinyalFiltre = '';

    public string $ghsFiltre = '';

    public bool $gbfEksikFiltre = false;

    public string $siralaAlan = 'urun_adi';

    public string $siralaYon = 'asc';

    // Inline tablo düzenleme tamponu: [urun_id => [...]]
    /** @var array<int, array<string, mixed>> */
    public array $satirlar = [];

    // Sağdan açılan "Satır alanları" çekmecesi
    public ?int $acikUrunId = null;

    /** @var array<string, mixed> */
    public array $cekmece = [];

    public ?TemporaryUploadedFile $cekmeceSdsDosya = null;

    public function mount(): void
    {
        $this->seciliSutunlar = KimyasalKatalogVerisi::varsayilanCiktiSutunlari();

        if ($firmaId = request()->integer('firma') ?: \App\Support\KomutaFirma::baslangic($this->firmalar)) {
            $this->firmaId = $firmaId;
            \App\Support\KomutaFirma::sec($this->firmaId);
        }

        $this->satirlariYukle();
    }

    public function updatedFirmaId(): void
    {
        \App\Support\KomutaFirma::sec($this->firmaId);
        $this->acikUrunId = null;
        $this->cekmece = [];
        $this->topluOzet = null;
        $this->topluHatalar = [];
        $this->seciliHucreSatir = null;
        $this->seciliHucreSutun = null;
        $this->karsilastirA = '';
        $this->karsilastirB = '';
        unset($this->firma, $this->tumUrunler, $this->gosterilenUrunler, $this->ozet, $this->uyumsuzluklar, $this->depolamaAnalizi);
        $this->satirlariYukle();
    }

    #[Computed]
    public function firmalar(): array
    {
        return Firma::calismaPortfoyu()
            ->where('aktif', true)
            ->orderBy('unvan')
            ->secenekler()
            ->all();
    }

    #[Computed]
    public function firma(): ?Firma
    {
        return $this->firmaId
            ? Firma::calismaPortfoyu()->find($this->firmaId)
            : null;
    }

    /** @return array<string, string> */
    #[Computed]
    public function ghsIkonlar(): array
    {
        $ikonlar = [];
        foreach (array_keys(KimyasalKatalogVerisi::GHS_PIKTOGRAMLARI) as $kod) {
            $yol = resource_path("images/ghs/{$kod}.png");
            if (is_file($yol)) {
                $ikonlar[$kod] = 'data:image/png;base64,'.base64_encode((string) file_get_contents($yol));
            }
        }

        return $ikonlar;
    }

    /** @return Collection<int, array{model: KimyasalUrun, detay: array<string, mixed>, uyarilar: array<int, array{metin: string, renk: string}>, h_listesi: array<int, array{kod: string, aciklama: string}>}> */
    #[Computed]
    public function tumUrunler(): Collection
    {
        if (! $this->firma) {
            return collect();
        }

        return KimyasalUrun::query()
            ->where('firma_id', $this->firma->id)
            ->where('aktif', true)
            ->orderBy('id')
            ->get()
            ->map(function (KimyasalUrun $u): array {
                $detay = KimyasalKatalogVerisi::detayOku($u);

                return [
                    'model' => $u,
                    'detay' => $detay,
                    'uyarilar' => KimyasalKatalogVerisi::uyarilar($u, $detay),
                    'h_listesi' => KimyasalKatalogVerisi::hKodlariniCoz($detay['h_ifadeleri'] ?? ''),
                ];
            });
    }

    /** @return Collection<int, array<string, mixed>> */
    #[Computed]
    public function gosterilenUrunler(): Collection
    {
        $liste = $this->tumUrunler;

        $q = mb_strtolower(trim($this->arama), 'UTF-8');
        if ($q !== '') {
            $liste = $liste->filter(function (array $s) use ($q): bool {
                /** @var KimyasalUrun $m */
                $m = $s['model'];
                $d = $s['detay'];
                $metin = mb_strtolower(implode(' ', [
                    $m->urun_adi, $m->cas_no, $m->tedarikci, $m->kullanim_alani,
                    $d['ec_no'], $d['un_no'], $d['depolama_yeri'], $d['h_ifadeleri'], $d['kkd'],
                ]), 'UTF-8');

                return str_contains($metin, $q);
            });
        }

        if ($this->sinyalFiltre !== '') {
            $liste = $liste->filter(fn (array $s) => ($s['detay']['sinyal_kelime'] ?? '') === $this->sinyalFiltre);
        }

        if ($this->ghsFiltre !== '') {
            $liste = $liste->filter(fn (array $s) => in_array($this->ghsFiltre, $s['model']->ghsKodlari(), true));
        }

        if ($this->gbfEksikFiltre) {
            $liste = $liste->filter(fn (array $s) => ! $s['model']->sdsVarMi() || $s['model']->sds_tarihi === null);
        }

        $alan = $this->siralaAlan;
        $liste = $liste->sortBy(function (array $s) use ($alan) {
            return match ($alan) {
                'cas_no' => mb_strtolower((string) $s['model']->cas_no, 'UTF-8'),
                'fiziksel_hal' => (string) $s['model']->fiziksel_hal,
                'depolama_yeri' => mb_strtolower((string) ($s['detay']['depolama_yeri'] ?? ''), 'UTF-8'),
                'sinyal_kelime' => (string) ($s['detay']['sinyal_kelime'] ?? ''),
                default => mb_strtolower((string) $s['model']->urun_adi, 'UTF-8'),
            };
        }, SORT_REGULAR, $this->siralaYon === 'desc');

        return $liste->values();
    }

    /** @return array{toplam: int, sds_var: int, sds_eksik: int, gbf_tarihsiz: int, kritik: int} */
    #[Computed]
    public function ozet(): array
    {
        $tum = $this->tumUrunler;

        return [
            'toplam' => $tum->count(),
            'sds_var' => $tum->filter(fn ($s) => $s['model']->sdsVarMi())->count(),
            'sds_eksik' => $tum->filter(fn ($s) => ! $s['model']->sdsVarMi() || $s['model']->gozdenGecirmeDurumu() === 'gecikmis')->count(),
            'gbf_tarihsiz' => $tum->filter(fn ($s) => $s['model']->sds_tarihi === null)->count(),
            'kritik' => $tum->filter(fn ($s) => collect($s['uyarilar'])->contains(fn ($u) => $u['renk'] === 'danger'))->count(),
        ];
    }

    /** @return array{seviye: string, etiket: string, kalemler: array<int, array<string, mixed>>} */
    #[Computed]
    public function bekra(): array
    {
        return KimyasalKatalogVerisi::bekraAnalizi($this->tumUrunler->pluck('model'));
    }

    public function ozelYonetmelikIndir(string $tur): ?StreamedResponse
    {
        if (! $this->firma) {
            return null;
        }

        $this->indirAcik = false;

        return \App\Support\ResmiBildirimUretici::ozelYonetmelikFormuPdf($this->firma, $tur);
    }

    /** @return array<int, array{baslik: string, aciklama: string, maddeler: array<int, string>, seviye: string}> */
    #[Computed]
    public function uyumsuzluklar(): array
    {
        return KimyasalKatalogVerisi::depolamaUyumsuzluklari($this->tumUrunler->pluck('model'));
    }

    /** TRGS 510 (2021) 24 LGK sınıfı, N×N matris ve otomatik A–G depo yerleşim analizi. */
    #[Computed]
    public function depolamaAnalizi(): array
    {
        return KimyasalDepolamaMotoru::analizEt($this->tumUrunler->pluck('model'));
    }

    /** İki kimyasalı hızlı karşılaştırmak için firma envanteri + yerleşik katalog seçenekleri. */
    #[Computed]
    public function karsilastirmaSecenekleri(): array
    {
        $envanter = [];
        foreach ($this->tumUrunler as $s) {
            /** @var KimyasalUrun $m */
            $m = $s['model'];
            $p = KimyasalDepolamaMotoru::urunProfili($m, $s['detay']);
            $envanter['u_'.$m->id] = $m->urun_adi.' [LGK '.$p['lgk'].']';
        }

        $katalog = [];
        foreach (KimyasalKatalogVerisi::katalog() as $idx => $item) {
            $p = KimyasalDepolamaMotoru::hamProfil([
                'ad' => $item['ad'],
                'cas' => $item['cas'] ?? '',
                'hal' => $item['hal'] ?? '',
                'ghs' => $item['ghs'] ?? [],
                'h_kodlari' => array_column(KimyasalKatalogVerisi::hKodlariniCoz((string) ($item['h_ifadeleri'] ?? '')), 'kod'),
                'uyumsuz' => $item['uyumsuz'] ?? '',
                'zararlilik_sinifi' => $item['zararlilik_sinifi'] ?? '',
            ]);
            $katalog['k_'.$idx] = $item['ad'].' [LGK '.$p['lgk'].']';
        }

        return ['envanter' => $envanter, 'katalog' => $katalog];
    }

    /** Seçili iki kimyasalın canlı TRGS 510 + tepkime karşılaştırma sonucu. */
    #[Computed]
    public function ikiliKarsilastirmaSonucu(): ?array
    {
        $pA = $this->karsilastirmaProfiliCoz($this->karsilastirA);
        $pB = $this->karsilastirmaProfiliCoz($this->karsilastirB);

        if (! $pA || ! $pB) {
            return null;
        }

        return [
            'a' => $pA,
            'b' => $pB,
            'sonuc' => KimyasalDepolamaMotoru::ciftDegerlendir($pA, $pB),
        ];
    }

    /** Seçili LGK sınıfı için 24 sınıflı TRGS 510 (2021) referans özeti. */
    #[Computed]
    public function trgs510Ref(): array
    {
        return KimyasalDepolamaMotoru::trgs510Referans($this->referansLgk);
    }

    private function karsilastirmaProfiliCoz(string $anahtar): ?array
    {
        if (str_starts_with($anahtar, 'u_')) {
            $id = (int) substr($anahtar, 2);
            $satir = $this->tumUrunler->first(fn ($s) => $s['model']->id === $id);

            return $satir ? KimyasalDepolamaMotoru::urunProfili($satir['model'], $satir['detay']) : null;
        }

        if (str_starts_with($anahtar, 'k_')) {
            $idx = (int) substr($anahtar, 2);
            $item = KimyasalKatalogVerisi::katalog()[$idx] ?? null;
            if (! $item) {
                return null;
            }

            return KimyasalDepolamaMotoru::hamProfil([
                'ad' => $item['ad'],
                'cas' => $item['cas'] ?? '',
                'depo' => 'Katalog Örneği',
                'hal' => $item['hal'] ?? '',
                'ghs' => $item['ghs'] ?? [],
                'h_kodlari' => array_column(KimyasalKatalogVerisi::hKodlariniCoz((string) ($item['h_ifadeleri'] ?? '')), 'kod'),
                'uyumsuz' => $item['uyumsuz'] ?? '',
                'zararlilik_sinifi' => $item['zararlilik_sinifi'] ?? '',
            ]);
        }

        return null;
    }

    /**
     * Katalog arama sonuçları: yerleşik 30+ zengin endüstriyel kayıt + uzmanın kendi KimyasalKutuphane kayıtları.
     *
     * @return array<int, array<string, mixed>>
     */
    #[Computed]
    public function katalogSonuclari(): array
    {
        $q = trim($this->katalogSorgu);
        if (mb_strlen($q) < 2) {
            return [];
        }

        $sonuclar = [];
        foreach (KimyasalKatalogVerisi::katalogAra($q, 10) as $idx => $item) {
            $sonuclar[] = $item + ['kaynak_tip' => 'yerlesik', 'anahtar' => 'y_'.$idx];
        }

        // Uzmanın kendi kütüphane kayıtlarını da ara
        $qLow = mb_strtolower($q, 'UTF-8');
        $ozel = KimyasalKutuphane::query()
            ->where('user_id', Filament::auth()->id())
            ->orderBy('urun_adi')
            ->get()
            ->filter(fn (KimyasalKutuphane $k) => str_contains(mb_strtolower($k->urun_adi.' '.$k->cas_no.' '.$k->tedarikci, 'UTF-8'), $qLow))
            ->take(5);

        foreach ($ozel as $k) {
            $sonuclar[] = [
                'kaynak_tip' => 'kutuphane',
                'anahtar' => 'k_'.$k->id,
                'kutuphane_id' => $k->id,
                'ad' => $k->urun_adi,
                'en_ad' => '',
                'cas' => (string) ($k->cas_no ?? ''),
                'ec' => '',
                'formul' => '',
                'un' => '',
                'hal' => (string) ($k->fiziksel_hal ?? ''),
                'sinyal' => '',
                'ghs' => array_map('strtolower', $k->ghsKodlari()),
                'depolama' => (string) ($k->depolama ?? ''),
                'kaynak_notu' => 'Kullanıcı Kütüphanesi',
            ];
        }

        return $sonuclar;
    }

    #[Computed]
    public function topluMetinSatirSayisi(): int
    {
        return count($this->topluMetinCoz());
    }

    /** Tablodaki tüm satırları inline düzenleme tamponuna yükler. */
    private function satirlariYukle(): void
    {
        $this->satirlar = [];
        foreach ($this->tumUrunler as $s) {
            /** @var KimyasalUrun $m */
            $m = $s['model'];
            $d = $s['detay'];
            $this->satirlar[$m->id] = [
                'urun_adi' => (string) $m->urun_adi,
                'cas_no' => (string) ($m->cas_no ?? ''),
                'fiziksel_hal' => (string) ($m->fiziksel_hal ?? ''),
                'miktar_sayi' => (string) ($d['miktar_sayi'] ?? ''),
                'birim' => (string) ($d['birim'] ?? ''),
                'depolama_yeri' => (string) ($d['depolama_yeri'] ?? ''),
                'sinyal_kelime' => (string) ($d['sinyal_kelime'] ?? ''),
                'h_ifadeleri' => (string) ($d['h_ifadeleri'] ?? ''),
                'kkd' => (string) ($d['kkd'] ?? ''),
            ];
        }
    }

    /** Katalogdan tek tıkla (Türkçe veya İngilizce adla) madde ekle. */
    public function katalogdanEkle(string $anahtar, bool $ingilizce = false): void
    {
        if (! $this->firma) {
            Notification::make()->title('Önce bir firma seçin.')->warning()->send();

            return;
        }

        $secilen = collect($this->katalogSonuclari)->firstWhere('anahtar', $anahtar);
        if (! $secilen) {
            return;
        }

        $ad = ($ingilizce && filled($secilen['en_ad'] ?? null)) ? $secilen['en_ad'] : $secilen['ad'];

        $ozet = [
            'ec_no' => $secilen['ec'] ?? '',
            'gbf_surumu' => '',
            'formul' => $secilen['formul'] ?? '',
            'un_no' => $secilen['un'] ?? '',
            'miktar_sayi' => '',
            'birim' => '',
            'depolama_yeri' => '',
            'uyumsuz' => $secilen['uyumsuz'] ?? '',
            'sinyal_kelime' => $secilen['sinyal'] ?? '',
            'h_ifadeleri' => $secilen['h_ifadeleri'] ?? '',
            'p_ifadeleri' => $secilen['p_ifadeleri'] ?? '',
            'zararlilik_sinifi' => $secilen['zararlilik_sinifi'] ?? '',
            'maruziyet' => $secilen['maruziyet'] ?? '',
            'kkd' => $secilen['kkd'] ?? '',
            'ilk_yardim' => $secilen['ilk_yardim'] ?? '',
            'dokulme' => $secilen['dokulme'] ?? '',
            'kanserojenlik' => $secilen['kanserojenlik'] ?? '',
            'sorumlu' => '',
            'veri_kaynagi' => $secilen['kaynak_tip'] === 'kutuphane' ? 'Kullanıcı Kütüphanesi' : 'MEHSE Katalog (ICSC / ECHA CLP)',
            'kaynak_notu' => $secilen['kaynak_notu'] ?? '',
            'parlama_noktasi' => $secilen['parlama_noktasi'] ?? '',
            'lel' => $secilen['lel'] ?? '',
            'uel' => $secilen['uel'] ?? '',
            'otoyanma' => $secilen['otoyanma'] ?? '',
            'buhar_yogunlugu' => $secilen['buhar_yogunlugu'] ?? '',
            'nfpa' => $secilen['nfpa'] ?? '',
            'yangin' => $secilen['yangin'] ?? '',
        ];

        $urun = KimyasalUrun::create([
            'firma_id' => $this->firma->id,
            'urun_adi' => $ad,
            'cas_no' => ($secilen['cas'] ?? '') ?: null,
            'fiziksel_hal' => ($secilen['hal'] ?? '') ?: null,
            'depolama' => ($secilen['depolama'] ?? '') ?: null,
            'ghs' => $secilen['ghs'] ?? [],
            'ozet' => $ozet,
            'aktif' => true,
        ]);

        $this->katalogSorgu = '';
        $this->yenile();
        $this->cekmeceAc($urun->id);

        Notification::make()->title("Katalogdan eklendi: {$ad}")->success()->send();
    }

    /** "+ Madde ekle" — yeni boş satır açar ve sağ detay çekmecesini hazırlar. */
    public function bosMaddeEkle(): void
    {
        if (! $this->firma) {
            Notification::make()->title('Önce bir firma seçin.')->warning()->send();

            return;
        }

        $urun = KimyasalUrun::create([
            'firma_id' => $this->firma->id,
            'urun_adi' => 'Yeni Kimyasal Madde',
            'ghs' => [],
            'ozet' => ['veri_kaynagi' => 'Manuel giriş'],
            'aktif' => true,
        ]);

        $this->yenile();
        $this->cekmeceAc($urun->id);
        Notification::make()->title('Yeni kimyasal satırı eklendi — sağ panelden detayları doldurabilirsiniz.')->success()->send();
    }

    /** Inline tablo satırlarını anında veritabanına yazar ("Şimdi kaydet" veya blur). */
    public function satirKaydet(int $id): void
    {
        if (! $this->firma || ! isset($this->satirlar[$id])) {
            return;
        }

        $u = KimyasalUrun::where('firma_id', $this->firma->id)->find($id);
        if (! $u) {
            return;
        }

        $s = $this->satirlar[$id];
        $ad = trim((string) ($s['urun_adi'] ?? '')) ?: $u->urun_adi;
        $miktarBirlesik = trim(($s['miktar_sayi'] ?? '').' '.($s['birim'] ?? '')) ?: null;

        $ozet = KimyasalKatalogVerisi::ozetBirlestir($u->ozet ?? [], [
            'miktar_sayi' => (string) ($s['miktar_sayi'] ?? ''),
            'birim' => (string) ($s['birim'] ?? ''),
            'depolama_yeri' => (string) ($s['depolama_yeri'] ?? ''),
            'sinyal_kelime' => (string) ($s['sinyal_kelime'] ?? ''),
            'h_ifadeleri' => (string) ($s['h_ifadeleri'] ?? ''),
            'kkd' => (string) ($s['kkd'] ?? ''),
        ]);

        $u->update([
            'urun_adi' => $ad,
            'cas_no' => trim((string) ($s['cas_no'] ?? '')) ?: null,
            'fiziksel_hal' => ($s['fiziksel_hal'] ?? '') ?: null,
            'miktar' => $miktarBirlesik,
            'ozet' => $ozet,
        ]);

        if ($this->acikUrunId === $id) {
            $this->cekmeceAc($id);
        }

        unset($this->tumUrunler, $this->gosterilenUrunler, $this->ozet, $this->uyumsuzluklar, $this->depolamaAnalizi);
    }

    public function tumSatirlariKaydet(): void
    {
        foreach (array_keys($this->satirlar) as $id) {
            $this->satirKaydet((int) $id);
        }
        Notification::make()->title('Tüm tablo değişiklikleri kaydedildi.')->success()->send();
    }

    /** Sağ "Satır alanları" çekmecesini açar. */
    public function cekmeceAc(int $id): void
    {
        if (! $this->firma) {
            return;
        }

        $u = KimyasalUrun::where('firma_id', $this->firma->id)->find($id);
        if (! $u) {
            return;
        }

        $d = KimyasalKatalogVerisi::detayOku($u);
        $this->acikUrunId = $u->id;
        $this->cekmeceSdsDosya = null;
        $this->cekmece = [
            'urun_adi' => (string) $u->urun_adi,
            'cas_no' => (string) ($u->cas_no ?? ''),
            'tedarikci' => (string) ($u->tedarikci ?? ''),
            'ec_no' => $d['ec_no'],
            'sds_tarihi' => $u->sds_tarihi?->format('Y-m-d') ?? '',
            'gbf_surumu' => $d['gbf_surumu'],
            'kdu_ad_soyad' => $d['kdu_ad_soyad'],
            'kdu_sertifika_no' => $d['kdu_sertifika_no'],
            'kdu_gecerlilik' => $d['kdu_gecerlilik'],
            'turkce_gbf_uygun' => $d['turkce_gbf_uygun'],
            'fiziksel_hal' => (string) ($u->fiziksel_hal ?? ''),
            'formul' => $d['formul'],
            'un_no' => $d['un_no'],
            'miktar_sayi' => $d['miktar_sayi'],
            'birim' => $d['birim'],
            'kullanim_alani' => (string) ($u->kullanim_alani ?? ''),
            'depolama_yeri' => $d['depolama_yeri'],
            'lgk_sinifi' => $d['lgk_sinifi'],
            'depolama' => (string) ($u->depolama ?? ''),
            'uyumsuz' => $d['uyumsuz'],
            'sinyal_kelime' => $d['sinyal_kelime'],
            'ghs' => $u->ghsKodlari(),
            'h_ifadeleri' => $d['h_ifadeleri'],
            'p_ifadeleri' => $d['p_ifadeleri'],
            'zararlilik_sinifi' => $d['zararlilik_sinifi'],
            'maruziyet' => $d['maruziyet'],
            'kkd' => $d['kkd'],
            'ilk_yardim' => $d['ilk_yardim'],
            'dokulme' => $d['dokulme'],
            'kanserojenlik' => $d['kanserojenlik'],
            'sorumlu' => $d['sorumlu'],
            'veri_kaynagi' => $d['veri_kaynagi'],
            'kaynak_notu' => $d['kaynak_notu'],
            'parlama_noktasi' => $d['parlama_noktasi'],
            'lel' => $d['lel'],
            'uel' => $d['uel'],
            'otoyanma' => $d['otoyanma'],
            'buhar_yogunlugu' => $d['buhar_yogunlugu'],
            'nfpa' => $d['nfpa'],
            'yangin' => $d['yangin'],
            'sds_dosya_adi' => (string) ($u->sds_dosya_adi ?? ''),
            'sds_var' => $u->sdsVarMi(),
        ];
    }

    public function cekmeceKapat(): void
    {
        $this->acikUrunId = null;
        $this->cekmece = [];
        $this->cekmeceSdsDosya = null;
    }

    public function ghsToggle(string $kod): void
    {
        $mevcut = $this->cekmece['ghs'] ?? [];
        if (in_array($kod, $mevcut, true)) {
            $this->cekmece['ghs'] = array_values(array_diff($mevcut, [$kod]));
        } else {
            $mevcut[] = $kod;
            $this->cekmece['ghs'] = array_values(array_unique($mevcut));
        }
    }

    public function cekmeceKaydet(): void
    {
        if (! $this->firma || ! $this->acikUrunId) {
            return;
        }

        $u = KimyasalUrun::where('firma_id', $this->firma->id)->find($this->acikUrunId);
        if (! $u) {
            return;
        }

        $c = $this->cekmece;
        $ad = trim((string) ($c['urun_adi'] ?? ''));
        if ($ad === '') {
            Notification::make()->title('Madde adı zorunludur.')->danger()->send();

            return;
        }

        $sdsYol = $u->sds_dosya_yolu;
        $sdsAd = $u->sds_dosya_adi;
        if ($this->cekmeceSdsDosya) {
            $this->validate([
                'cekmeceSdsDosya' => ['file', 'mimes:pdf', 'max:15360'],
            ], [
                'cekmeceSdsDosya.mimes' => 'GBF / SDS dosyası yalnızca PDF formatında olabilir.',
                'cekmeceSdsDosya.max' => 'GBF / SDS dosyası en fazla 15 MB olabilir.',
            ]);
            $sdsYol = $this->cekmeceSdsDosya->store('sds/'.$this->firma->id, 'public');
            $sdsAd = $this->cekmeceSdsDosya->getClientOriginalName();
            $this->cekmeceSdsDosya = null;
        }

        $miktarBirlesik = trim(($c['miktar_sayi'] ?? '').' '.($c['birim'] ?? '')) ?: null;

        $ozet = KimyasalKatalogVerisi::ozetBirlestir($u->ozet ?? [], [
            'ec_no' => $c['ec_no'] ?? '',
            'gbf_surumu' => $c['gbf_surumu'] ?? '',
            'kdu_ad_soyad' => $c['kdu_ad_soyad'] ?? '',
            'kdu_sertifika_no' => $c['kdu_sertifika_no'] ?? '',
            'kdu_gecerlilik' => $c['kdu_gecerlilik'] ?? '',
            'turkce_gbf_uygun' => (bool) ($c['turkce_gbf_uygun'] ?? false),
            'formul' => $c['formul'] ?? '',
            'un_no' => $c['un_no'] ?? '',
            'miktar_sayi' => $c['miktar_sayi'] ?? '',
            'birim' => $c['birim'] ?? '',
            'depolama_yeri' => $c['depolama_yeri'] ?? '',
            'lgk_sinifi' => $c['lgk_sinifi'] ?? '',
            'uyumsuz' => $c['uyumsuz'] ?? '',
            'sinyal_kelime' => $c['sinyal_kelime'] ?? '',
            'h_ifadeleri' => $c['h_ifadeleri'] ?? '',
            'p_ifadeleri' => $c['p_ifadeleri'] ?? '',
            'zararlilik_sinifi' => $c['zararlilik_sinifi'] ?? '',
            'maruziyet' => $c['maruziyet'] ?? '',
            'kkd' => $c['kkd'] ?? '',
            'ilk_yardim' => $c['ilk_yardim'] ?? '',
            'dokulme' => $c['dokulme'] ?? '',
            'kanserojenlik' => $c['kanserojenlik'] ?? '',
            'sorumlu' => $c['sorumlu'] ?? '',
            'veri_kaynagi' => $c['veri_kaynagi'] ?? '',
            'kaynak_notu' => $c['kaynak_notu'] ?? '',
            'parlama_noktasi' => $c['parlama_noktasi'] ?? '',
            'lel' => $c['lel'] ?? '',
            'uel' => $c['uel'] ?? '',
            'otoyanma' => $c['otoyanma'] ?? '',
            'buhar_yogunlugu' => $c['buhar_yogunlugu'] ?? '',
            'nfpa' => $c['nfpa'] ?? '',
            'yangin' => $c['yangin'] ?? '',
        ]);

        $u->update([
            'urun_adi' => $ad,
            'cas_no' => trim((string) ($c['cas_no'] ?? '')) ?: null,
            'tedarikci' => trim((string) ($c['tedarikci'] ?? '')) ?: null,
            'fiziksel_hal' => ($c['fiziksel_hal'] ?? '') ?: null,
            'kullanim_alani' => trim((string) ($c['kullanim_alani'] ?? '')) ?: null,
            'miktar' => $miktarBirlesik,
            'depolama' => trim((string) ($c['depolama'] ?? '')) ?: null,
            'ghs' => array_values($c['ghs'] ?? []),
            'sds_tarihi' => filled($c['sds_tarihi'] ?? null) ? Carbon::parse($c['sds_tarihi'])->toDateString() : null,
            'sds_dosya_yolu' => $sdsYol,
            'sds_dosya_adi' => $sdsAd,
            'ozet' => $ozet,
        ]);

        $this->yenile();
        $this->cekmeceAc($u->id);
        Notification::make()->title("Madde kaydedildi: {$ad}")->success()->send();
    }

    public function cekmeceKomsu(int $yon): void
    {
        if (! $this->acikUrunId) {
            return;
        }

        $idler = $this->gosterilenUrunler->pluck('model.id')->values()->all();
        $pos = array_search($this->acikUrunId, $idler, true);
        if ($pos === false) {
            return;
        }

        $yeniPos = $pos + $yon;
        if (isset($idler[$yeniPos])) {
            $this->cekmeceAc((int) $idler[$yeniPos]);
        }
    }

    public function cogalt(int $id): void
    {
        if (! $this->firma) {
            return;
        }

        $u = KimyasalUrun::where('firma_id', $this->firma->id)->find($id);
        if (! $u) {
            return;
        }

        $kopya = $u->replicate();
        $kopya->urun_adi = $u->urun_adi.' (Kopya)';
        $kopya->save();

        $this->yenile();
        $this->cekmeceAc($kopya->id);
        Notification::make()->title("Madde çoğaltıldı: {$kopya->urun_adi}")->success()->send();
    }

    public function sil(int $id): void
    {
        if (! $this->firma) {
            return;
        }

        $u = KimyasalUrun::where('firma_id', $this->firma->id)->find($id);
        if (! $u) {
            return;
        }

        $ad = $u->urun_adi;
        $u->delete();

        if ($this->acikUrunId === $id) {
            $this->cekmeceKapat();
        }

        $this->yenile();
        Notification::make()->title("Silindi: {$ad}")->success()->send();
    }

    public function sdsIndir(int $id): ?StreamedResponse
    {
        if (! $this->firma) {
            return null;
        }

        $u = KimyasalUrun::where('firma_id', $this->firma->id)->find($id);
        if (! $u || ! $u->sdsVarMi() || ! Storage::disk('public')->exists($u->sds_dosya_yolu)) {
            Notification::make()->title('GBF / SDS dosyası bulunamadı.')->warning()->send();

            return null;
        }

        return Storage::disk('public')->download($u->sds_dosya_yolu, $u->sds_dosya_adi ?: basename($u->sds_dosya_yolu));
    }

    public function sirala(string $alan): void
    {
        if ($this->siralaAlan === $alan) {
            $this->siralaYon = $this->siralaYon === 'asc' ? 'desc' : 'asc';
        } else {
            $this->siralaAlan = $alan;
            $this->siralaYon = 'asc';
        }
    }

    public function sutunSecimi(string $mod): void
    {
        $this->seciliSutunlar = match ($mod) {
            'tumu' => array_keys(KimyasalEnvanterUretici::duzSutunHaritasi()),
            'ilk' => ['urun_adi'],
            default => KimyasalKatalogVerisi::varsayilanCiktiSutunlari(),
        };
    }

    public function excelIndir(): ?StreamedResponse
    {
        if (! $this->firma) {
            return null;
        }

        $this->indirAcik = false;

        return KimyasalEnvanterUretici::ozelExcel($this->firma, $this->seciliSutunlar);
    }

    public function pdfBelgeIndir(string $bicim = 'belge'): ?StreamedResponse
    {
        if (! $this->firma) {
            return null;
        }

        $this->indirAcik = false;

        return KimyasalEnvanterUretici::belgePdf($this->firma, $this->seciliSutunlar, $bicim);
    }

    public function sablonIndir(): StreamedResponse
    {
        return KimyasalEnvanterUretici::sablonIndir();
    }

    public function excelYukle(): void
    {
        if (! $this->firma || ! $this->excelDosyasi) {
            Notification::make()->title('Lütfen bir Excel/CSV dosyası seçin.')->warning()->send();

            return;
        }

        $sonuc = KimyasalEnvanterUretici::excelIceAktar($this->excelDosyasi->getRealPath(), $this->firma);
        $this->excelDosyasi = null;
        $this->topluHatalar = $sonuc['hatalar'];
        $this->topluOzet = "{$sonuc['basarili']} yeni kimyasal eklendi, {$sonuc['guncellenen']} kayıt güncellendi.";

        $this->yenile();
        Notification::make()->title('Excel aktarımı tamamlandı')->body($this->topluOzet)->success()->send();
    }

    public function topluMetinEkle(): void
    {
        if (! $this->firma) {
            return;
        }

        $satirlar = $this->topluMetinCoz();
        if (! $satirlar) {
            Notification::make()->title('Eklenecek geçerli satır bulunamadı.')->warning()->send();

            return;
        }

        $eklenen = 0;
        $guncellenen = 0;

        foreach ($satirlar as $s) {
            $katalog = KimyasalKatalogVerisi::katalogAra($s['cas_no'] ?: $s['urun_adi'], 1)[0] ?? null;

            $ozet = [
                'ec_no' => $katalog['ec'] ?? '',
                'formul' => $katalog['formul'] ?? '',
                'un_no' => $katalog['un'] ?? '',
                'miktar_sayi' => $s['miktar_sayi'] ?? '',
                'birim' => $s['birim'] ?? '',
                'depolama_yeri' => $s['depolama_yeri'] ?? '',
                'uyumsuz' => $katalog['uyumsuz'] ?? '',
                'sinyal_kelime' => $katalog['sinyal'] ?? '',
                'h_ifadeleri' => $katalog['h_ifadeleri'] ?? '',
                'p_ifadeleri' => $katalog['p_ifadeleri'] ?? '',
                'zararlilik_sinifi' => $katalog['zararlilik_sinifi'] ?? '',
                'maruziyet' => $katalog['maruziyet'] ?? '',
                'kkd' => $katalog['kkd'] ?? '',
                'ilk_yardim' => $katalog['ilk_yardim'] ?? '',
                'dokulme' => $katalog['dokulme'] ?? '',
                'kanserojenlik' => $katalog['kanserojenlik'] ?? '',
                'parlama_noktasi' => $katalog['parlama_noktasi'] ?? '',
                'lel' => $katalog['lel'] ?? '',
                'uel' => $katalog['uel'] ?? '',
                'otoyanma' => $katalog['otoyanma'] ?? '',
                'buhar_yogunlugu' => $katalog['buhar_yogunlugu'] ?? '',
                'nfpa' => $katalog['nfpa'] ?? '',
                'yangin' => $katalog['yangin'] ?? '',
                'veri_kaynagi' => $katalog ? 'Toplu yapıştırma + MEHSE Katalog' : 'Toplu yapıştırma',
                'kaynak_notu' => $katalog['kaynak_notu'] ?? '',
            ];

            $veri = [
                'firma_id' => $this->firma->id,
                'urun_adi' => $s['urun_adi'],
                'cas_no' => $s['cas_no'] ?: ($katalog['cas'] ?? null),
                'fiziksel_hal' => $katalog['hal'] ?? null,
                'miktar' => trim(($s['miktar_sayi'] ?? '').' '.($s['birim'] ?? '')) ?: null,
                'depolama' => $katalog['depolama'] ?? null,
                'ghs' => $katalog['ghs'] ?? [],
                'aktif' => true,
            ];

            $mevcut = KimyasalUrun::where('firma_id', $this->firma->id)->where('urun_adi', $s['urun_adi'])->first();
            if ($mevcut) {
                $veri['ozet'] = KimyasalKatalogVerisi::ozetBirlestir($mevcut->ozet ?? [], array_filter($ozet, fn ($x) => $x !== ''));
                $mevcut->update(array_filter($veri, fn ($x) => $x !== null && $x !== []));
                $guncellenen++;
            } else {
                $veri['ozet'] = $ozet;
                KimyasalUrun::create($veri);
                $eklenen++;
            }
        }

        $this->topluMetin = '';
        $this->topluHatalar = [];
        $this->topluOzet = "{$eklenen} yeni kimyasal eklendi, {$guncellenen} mevcut kayıt güncellendi.";
        $this->yenile();
        Notification::make()->title('Toplu kimyasal ekleme tamamlandı')->body($this->topluOzet)->success()->send();
    }

    /** @return array<int, array{urun_adi: string, cas_no: ?string, miktar_sayi: string, birim: string, depolama_yeri: string}> */
    private function topluMetinCoz(): array
    {
        $ham = trim($this->topluMetin);
        if ($ham === '') {
            return [];
        }

        $liste = [];
        foreach (preg_split('/\r?\n/', $ham) as $satir) {
            $satir = trim($satir);
            if ($satir === '' || str_starts_with($satir, '#')) {
                continue;
            }

            $parca = array_map('trim', preg_split('/[\t;|]+/', $satir) ?: [$satir]);
            $ad = $parca[0] ?? '';
            if (mb_strlen($ad) < 2) {
                continue;
            }

            $cas = null;
            $miktar = '';
            $birim = '';
            $depo = '';

            foreach (array_slice($parca, 1) as $p) {
                if ($p === '') {
                    continue;
                }
                if ($cas === null && preg_match('/^\d{2,7}-\d{2}-\d$/', $p)) {
                    $cas = $p;
                } elseif ($miktar === '' && preg_match('/^([\d.,]+)\s*(kg|ton|l|lt|m3|m³|adet)?$/iu', $p, $m)) {
                    $miktar = $m[1];
                    $b = mb_strtolower($m[2] ?? '', 'UTF-8');
                    $birim = match ($b) {
                        'l', 'lt' => 'L', 'm3', 'm³' => 'm3', 'kg', 'ton', 'adet' => $b, default => '',
                    };
                } elseif ($depo === '') {
                    $depo = $p;
                }
            }

            $liste[] = [
                'urun_adi' => $ad,
                'cas_no' => $cas,
                'miktar_sayi' => $miktar,
                'birim' => $birim,
                'depolama_yeri' => $depo,
            ];
        }

        return $liste;
    }

    public function hucreSec(int $satir, int $sutun): void
    {
        if ($satir === $sutun) {
            $this->seciliHucreSatir = null;
            $this->seciliHucreSutun = null;

            return;
        }

        $this->seciliHucreSatir = $satir;
        $this->seciliHucreSutun = $sutun;
    }

    public function depolamaMatrisiPdfIndir(): ?StreamedResponse
    {
        if (! $this->firma) {
            return null;
        }

        return KimyasalEnvanterUretici::depolamaMatrisiPdf($this->firma);
    }

    public function depolamaMatrisiExcelIndir(): ?StreamedResponse
    {
        if (! $this->firma) {
            return null;
        }

        return KimyasalEnvanterUretici::depolamaMatrisiExcel($this->firma);
    }

    /** Kritik TRGS 510 depolama çakışmalarını tek tıkla DÖF Oluştur modülüne aktarır. */
    public function depolamaCakismalariniDofeAktar()
    {
        if (! $this->firma) {
            return null;
        }

        $analiz = $this->depolamaAnalizi;
        $ciftler = $analiz['yasak_ciftler'];
        if (empty($ciftler)) {
            $ciftler = array_values(array_filter($analiz['sartli_ciftler'], fn (array $c) => $c['ayni_depo']));
        }

        if (empty($ciftler)) {
            Notification::make()
                ->title("DÖF'e aktarılacak kritik depolama çakışması bulunamadı.")
                ->warning()
                ->send();

            return null;
        }

        $sorumlu = $this->firma->isveren_vekili ?: $this->firma->isveren_ad;
        $maddeler = collect($ciftler)->take(20)->map(function (array $c) use ($sorumlu): array {
            $etiket = $c['ayni_depo'] ? '[AYNI DEPO — ACİL] ' : '[TRGS 510] ';

            return [
                'tespit' => "{$etiket}{$c['a']} (LGK {$c['a_lgk']}, {$c['a_depo']}) ile {$c['b']} (LGK {$c['b_lgk']}, {$c['b_depo']}) depolama uyumsuzluğu: {$c['baslik']}. {$c['aciklama']}",
                'oncelik' => $c['durum'] === 'yasak' ? 'yuksek' : 'orta',
                'oneri' => $c['kosul']." ({$c['kural']})",
                'sorumlu' => $sorumlu,
                'termin' => now()->addDays($c['ayni_depo'] ? 7 : 15)->toDateString(),
                'durum' => 'acik',
            ];
        })->values()->all();

        session(['dof_aktarim' => [
            'firma_id' => $this->firma->id,
            'kaynak' => 'Kimyasal Depolama Uyumluluk Matrisi (TRGS 510)',
            'maddeler' => $maddeler,
        ]]);

        return $this->redirect(DofOlustur::getUrl(['firma' => $this->firma->id]));
    }

    private function yenile(): void
    {
        unset($this->tumUrunler, $this->gosterilenUrunler, $this->ozet, $this->uyumsuzluklar, $this->depolamaAnalizi);
        $this->satirlariYukle();
    }
}
