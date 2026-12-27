<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\SinirliErisim;
use App\Models\Calisan;
use App\Models\Firma;
use App\Models\IsEkipmani;
use App\Models\KaldirmaPlani as KaldirmaPlaniModel;
use App\Support\KaldirmaPlaniGrafikUretici;
use App\Support\KaldirmaPlaniHesaplayici;
use App\Support\KaldirmaPlaniSemaUretici;
use App\Support\KaldirmaPlaniUretici;
use App\Support\KaldirmaPlaniWordUretici;
use App\Support\KomutaFirma;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\WithFileUploads;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/**
 * Kaldırma Planı & Metot Beyanı (Lifting Plan & Method Statement — F01–F06):
 * tek vinçli kaldırma hesabı, 1–4 kollu sapan açı kontrolü, aksesuar sicili,
 * F02 vinç kontrolü, opsiyonel F04–F05 personel sepeti (%50 sınırı), canlı 2B SVG
 * ve 3 çıktı formatı (1 sayfa saha PDF · Tam Paket PDF · Düzenlenebilir Word .docx).
 * Menüde gizlidir; Ekipman & Periyodik Kontroller (`ekipman`) sekme şeridinden açılır.
 */
class KaldirmaPlani extends Page
{
    use SinirliErisim;
    use WithFileUploads;

    protected Width|string|null $maxContentWidth = Width::Full;

    protected string $view = 'filament.pages.kaldirma-plani';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-arrow-up-on-square-stack';

    protected static string|UnitEnum|null $navigationGroup = 'Ekipman & Periyodik Kontroller';

    /** Menüde gizli — Ekipman & Periyodik Kontrol sekme şeridinden açılır (App\Support\SayfaAileleri, 'ekipman'). */
    protected static bool $shouldRegisterNavigation = false;

    protected static ?int $navigationSort = 50;

    protected static ?string $slug = 'kaldirma-plani';

    protected static ?string $title = 'Kaldırma Planı';

    protected static ?string $navigationLabel = 'Kaldırma Planı';

    #[Url(as: 'firma')]
    public ?int $firmaId = null;

    public ?int $seciliId = null;

    /** Form sekmeleri: 'plan' | 'ekipman_sicil' | 'metot_sepet' */
    public string $aktifSekme = 'plan';

    // Genel & Vinç alanları
    public string $planAdi = '';

    public string $calismaAlani = '';

    public string $planTarihi = '';

    public string $durum = 'taslak';

    public ?int $isEkipmaniId = null;

    public string $vincTipi = 'mobil';

    public string $vincAdi = '';

    public string $vincSeriNo = '';

    public ?string $vincVizeTarihi = null;

    public ?string $vincVizeDurumu = null;

    // Yük & Geometri
    public string $yukTanimi = '';

    public $yukAgirligiKg = 3500;

    public $daraAgirligiKg = 350;

    public $vincKapasitesiKg = 6000;

    public $calismaYaricapiM = 10;

    public $bomUzunluguM = 18;

    public $kaldirmaYuksekligiM = 8;

    public $bomAcisiDerece = '';

    // Sapan / Aksesuar
    public string $sapanTip = 'polyester_bez';

    public int $sapanKolSayisi = 2;

    public $sapanAci = 45;

    public $sapanTekKolWll = 3000;

    public $sapanKilitWll = 3250;

    public ?int $sapanAksesuarId = null;

    /** @var array<string, mixed> */
    public array $kontrolListesi = [];

    /** @var array<string, string> */
    public array $imzalar = [];

    public string $ozelNotlar = '';

    /** F01–F06 + Metot Beyanı + Personel Sepeti yapılandırılmış verileri. */
    /** @var array<string, mixed> */
    public array $ekVeriler = [];

    public ?int $eklenecekAksesuarId = null;

    /** Saha / ekipman referans fotoğrafı (opsiyonel yükleme). */
    public $ekipmanFoto = null;

    public function mount(): void
    {
        $id = request()->integer('firma') ?: KomutaFirma::baslangic($this->firmalar);
        $this->firmaId = $id && array_key_exists($id, $this->firmalar) ? $id : null;
        $this->formuSifirla();
    }

    public function updatedFirmaId(): void
    {
        KomutaFirma::sec($this->firmaId);
        $this->seciliId = null;
        $this->formuSifirla();
    }

    public function updatedEkipmanFoto(): void
    {
        if (! $this->firma || ! $this->ekipmanFoto) {
            return;
        }

        $this->validate([
            'ekipmanFoto' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ], [
            'ekipmanFoto.image' => 'Yalnızca geçerli bir görsel dosyası (JPG, PNG, WEBP) yüklenebilir.',
            'ekipmanFoto.max' => 'Referans fotoğrafı en fazla 4 MB olabilir.',
        ]);

        $eskiYol = $this->ekVeriler['ekipman_foto_yolu'] ?? null;
        $ext = strtolower($this->ekipmanFoto->getClientOriginalExtension() ?: 'jpg');
        if (! in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            $ext = 'jpg';
        }
        $dosyaAdi = 'kld-'.$this->firma->id.'-'.now()->format('YmdHis').'-'.Str::random(6).'.'.$ext;
        $yeniYol = $this->ekipmanFoto->storeAs('kaldirma-plani-foto', $dosyaAdi, 'public');

        if ($eskiYol && is_string($eskiYol) && str_starts_with($eskiYol, 'kaldirma-plani-foto/')) {
            Storage::disk('public')->delete($eskiYol);
        }

        $this->ekVeriler['ekipman_foto_yolu'] = $yeniYol;
        $this->ekipmanFoto = null;

        Notification::make()->title('Referans fotoğrafı eklendi — planı kaydetmeyi unutmayın')->success()->send();
    }

    public function ekipmanFotoSil(): void
    {
        $eskiYol = $this->ekVeriler['ekipman_foto_yolu'] ?? null;
        if ($eskiYol && is_string($eskiYol) && str_starts_with($eskiYol, 'kaldirma-plani-foto/')) {
            Storage::disk('public')->delete($eskiYol);
        }
        $this->ekVeriler['ekipman_foto_yolu'] = null;
        $this->ekipmanFoto = null;
    }

    public function updatedVincTipi(): void
    {
        $this->ekVeriler['yuk_diyagrami'] = KaldirmaPlaniModel::VARSAYILAN_YUK_DIYAGRAMLARI[$this->vincTipi]
            ?? KaldirmaPlaniModel::VARSAYILAN_YUK_DIYAGRAMLARI['mobil'];

        if (in_array($this->vincTipi, KaldirmaPlaniModel::PERSONEL_MAKINE_TIPLERI, true)) {
            $this->ekVeriler['personel_sepeti']['aktif'] = true;
            $this->ekVeriler['yuk_degerlendirme']['yuk_sekli'] = 'personel_sepeti';
        }
    }

    public function updatedEkVerilerYukDegerlendirmeYukSekli($value): void
    {
        if (KaldirmaPlaniHesaplayici::yukSekliNormalize((string) $value) === 'personel_sepeti') {
            $this->ekVeriler['personel_sepeti']['aktif'] = true;
        }
    }

    /** Personel sepeti / adam kaldırma için makine, kapasite, geometri ve yük diyagramını tek tıkla uygular. */
    public function personelMakinesiSec(string $tip): void
    {
        $sablonlar = [
            'sepetli_vinc' => [
                'vincTipi' => 'sepetli_vinc',
                'yukTanimi' => 'Personel Sepeti (2 Personel + El Aleti)',
                'yukAgirligiKg' => 180,
                'daraAgirligiKg' => 0,
                'vincKapasitesiKg' => 230,
                'calismaYaricapiM' => 12,
                'bomUzunluguM' => 20,
                'kaldirmaYuksekligiM' => 16,
            ],
            'eklemli_manlift' => [
                'vincTipi' => 'eklemli_manlift',
                'yukTanimi' => 'Eklemli Manlift Platformu (2 Personel + Ekipman)',
                'yukAgirligiKg' => 180,
                'daraAgirligiKg' => 0,
                'vincKapasitesiKg' => 230,
                'calismaYaricapiM' => 8,
                'bomUzunluguM' => 14,
                'kaldirmaYuksekligiM' => 12,
            ],
            'makasli_platform' => [
                'vincTipi' => 'makasli_platform',
                'yukTanimi' => 'Makaslı Platform (2 Personel + Malzeme)',
                'yukAgirligiKg' => 220,
                'daraAgirligiKg' => 0,
                'vincKapasitesiKg' => 320,
                'calismaYaricapiM' => 1,
                'bomUzunluguM' => 12,
                'kaldirmaYuksekligiM' => 10,
            ],
            'mobil' => [
                'vincTipi' => 'mobil',
                'yukTanimi' => 'Asılı Personel Sepeti (2 Personel + Alet)',
                'yukAgirligiKg' => 200,
                'daraAgirligiKg' => 450,
                'vincKapasitesiKg' => 5500,
                'calismaYaricapiM' => 14,
                'bomUzunluguM' => 22,
                'kaldirmaYuksekligiM' => 14,
            ],
        ];

        $s = $sablonlar[$tip] ?? $sablonlar['sepetli_vinc'];
        $this->vincTipi = $s['vincTipi'];
        $this->yukTanimi = $s['yukTanimi'];
        $this->yukAgirligiKg = $s['yukAgirligiKg'];
        $this->daraAgirligiKg = $s['daraAgirligiKg'];
        $this->vincKapasitesiKg = $s['vincKapasitesiKg'];
        $this->calismaYaricapiM = $s['calismaYaricapiM'];
        $this->bomUzunluguM = $s['bomUzunluguM'];
        $this->kaldirmaYuksekligiM = $s['kaldirmaYuksekligiM'];
        $this->bomAcisiDerece = '';
        $this->ekVeriler['personel_sepeti']['aktif'] = true;
        $this->ekVeriler['yuk_diyagrami'] = KaldirmaPlaniModel::VARSAYILAN_YUK_DIYAGRAMLARI[$this->vincTipi]
            ?? KaldirmaPlaniModel::VARSAYILAN_YUK_DIYAGRAMLARI['mobil'];
    }

    public function diyagramSatirEkle(): void
    {
        $liste = is_array($this->ekVeriler['yuk_diyagrami'] ?? null) ? $this->ekVeriler['yuk_diyagrami'] : [];
        $son = end($liste);
        $yeniR = is_array($son) ? ((float) ($son['yaricap_m'] ?? 10) + 4) : 10;
        $yeniK = is_array($son) ? max(100, round(((float) ($son['kapasite_kg'] ?? 2000)) * 0.75, -1)) : 2000;
        $this->ekVeriler['yuk_diyagrami'][] = ['yaricap_m' => $yeniR, 'kapasite_kg' => $yeniK];
    }

    public function diyagramSatirSil(int $index): void
    {
        if (isset($this->ekVeriler['yuk_diyagrami'][$index])) {
            unset($this->ekVeriler['yuk_diyagrami'][$index]);
            $this->ekVeriler['yuk_diyagrami'] = array_values($this->ekVeriler['yuk_diyagrami']);
        }
    }

    public function diyagramVarsayilanYukle(): void
    {
        $this->ekVeriler['yuk_diyagrami'] = KaldirmaPlaniModel::VARSAYILAN_YUK_DIYAGRAMLARI[$this->vincTipi]
            ?? KaldirmaPlaniModel::VARSAYILAN_YUK_DIYAGRAMLARI['mobil'];
    }

    public function grafiktenKapasiteAl(): void
    {
        $kap = $this->hesap['diyagram_kapasitesi_kg'] ?? null;
        if ($kap !== null && $kap > 0) {
            $this->vincKapasitesiKg = $kap;
            Notification::make()
                ->title('Kapasite yük diyagramından güncellendi')
                ->body(number_format((float) $kap, 0, ',', '.').' kg olarak uygulandı.')
                ->success()
                ->send();
        } else {
            Notification::make()
                ->title('Yük diyagramı aralığı dışında')
                ->body('Çalışma yarıçapı/yüksekliği diyagram sınırlarının dışında olduğu için kapasite çekilemedi.')
                ->warning()
                ->send();
        }
    }

    public function updatedIsEkipmaniId(): void
    {
        if (! $this->firma || ! $this->isEkipmaniId) {
            return;
        }

        $ekipman = IsEkipmani::query()
            ->where('firma_id', $this->firma->id)
            ->find($this->isEkipmaniId);

        if (! $ekipman) {
            $this->isEkipmaniId = null;

            return;
        }

        $this->vincAdi = trim($ekipman->ekipman_adi.($ekipman->marka_model ? ' ('.$ekipman->marka_model.')' : ''));
        $this->vincSeriNo = (string) ($ekipman->seri_no ?? '');
        $this->vincVizeTarihi = $ekipman->sonraki_vize_tarihi?->toDateString();
        $this->vincVizeDurumu = $ekipman->vizeDurumu();
        $this->vincTipi = $this->vincTipiTahminEt($ekipman->ekipman_adi.' '.$ekipman->tip);

        if ($kap = $this->kapasiteCozKg($ekipman->kapasite)) {
            $this->vincKapasitesiKg = $kap;
        }
    }

    #[Computed]
    public function firmalar(): array
    {
        return Firma::query()->calismaPortfoyu()->orderBy('unvan')->secenekler()->all();
    }

    #[Computed]
    public function firma(): ?Firma
    {
        return $this->firmaId ? Firma::query()->calismaPortfoyu()->find($this->firmaId) : null;
    }

    /** @return Collection<int, IsEkipmani> */
    #[Computed]
    public function vincEkipmanlari(): Collection
    {
        if (! $this->firma) {
            return collect();
        }

        return IsEkipmani::query()
            ->where('firma_id', $this->firma->id)
            ->where('aktif', true)
            ->where('kategori', 'kaldirma_iletme')
            ->orderBy('ekipman_adi')
            ->get();
    }

    /** @return array<int, string> */
    #[Computed]
    public function calisanAdlari(): array
    {
        if (! $this->firma) {
            return [];
        }

        return Calisan::query()
            ->where('firma_id', $this->firma->id)
            ->orderBy('ad_soyad')
            ->limit(200)
            ->pluck('ad_soyad')
            ->all();
    }

    /** @return Collection<int, KaldirmaPlaniModel> */
    #[Computed]
    public function planlar(): Collection
    {
        if (! $this->firma) {
            return collect();
        }

        return KaldirmaPlaniModel::query()
            ->where('firma_id', $this->firma->id)
            ->orderByDesc('plan_tarihi')
            ->orderByDesc('id')
            ->get();
    }

    /** @return array<string, mixed> */
    #[Computed]
    public function hesap(): array
    {
        return KaldirmaPlaniHesaplayici::hesapla($this->formVerisi());
    }

    #[Computed]
    public function semaSvg(): string
    {
        return KaldirmaPlaniSemaUretici::svg($this->formVerisi());
    }

    #[Computed]
    public function grafikSvg(): string
    {
        return KaldirmaPlaniGrafikUretici::svg($this->formVerisi());
    }

    /** cPanel'de symlink kapalı olsa dahi form önizlemesinin kırılmaması için base64 Data URI döner. */
    #[Computed]
    public function ekipmanFotoOnizlemeUri(): ?string
    {
        $yol = $this->ekVeriler['ekipman_foto_yolu'] ?? null;
        if (! is_string($yol) || ! str_starts_with($yol, 'kaldirma-plani-foto/') || str_contains($yol, '..')) {
            return null;
        }
        if (! Storage::disk('public')->exists($yol)) {
            return null;
        }
        $bytes = Storage::disk('public')->get($yol);
        if (! $bytes) {
            return null;
        }
        $ext = strtolower(pathinfo($yol, PATHINFO_EXTENSION));
        $mime = match ($ext) {
            'png' => 'image/png',
            'webp' => 'image/webp',
            default => 'image/jpeg',
        };

        return 'data:'.$mime.';base64,'.base64_encode($bytes);
    }

    public function aksesuarSatirEkle(): void
    {
        $this->ekVeriler['aksesuar_sicili'][] = [
            'ekipman_id' => null,
            'tur' => 'bez_sapan',
            'etiket_no' => '',
            'wll_kg' => 3000,
            'renk_kodu' => '',
            'vize_tarihi' => '',
            'durum' => 'uygun',
        ];
    }

    public function ekipmandanAksesuarEkle(): void
    {
        if (! $this->firma || ! $this->eklenecekAksesuarId) {
            return;
        }

        $ek = IsEkipmani::query()
            ->where('firma_id', $this->firma->id)
            ->find($this->eklenecekAksesuarId);

        if (! $ek) {
            return;
        }

        $m = mb_strtolower($ek->ekipman_adi.' '.$ek->tip, 'UTF-8');
        $tur = match (true) {
            str_contains($m, 'zincir') => 'zincir',
            str_contains($m, 'halat') => 'celik_halat',
            str_contains($m, 'mapa') || str_contains($m, 'kilit') || str_contains($m, 'shackle') => 'kilit_mapa',
            str_contains($m, 'travers') || str_contains($m, 'kiriş') => 'travers',
            str_contains($m, 'kanca') => 'kanca',
            default => 'bez_sapan',
        };

        $this->ekVeriler['aksesuar_sicili'][] = [
            'ekipman_id' => $ek->id,
            'tur' => $tur,
            'etiket_no' => trim(($ek->seri_no ?: $ek->ekipman_adi)),
            'wll_kg' => $this->kapasiteCozKg($ek->kapasite) ?? 0,
            'renk_kodu' => '',
            'vize_tarihi' => $ek->sonraki_vize_tarihi?->toDateString() ?? '',
            'durum' => in_array($ek->vizeDurumu(), ['dolmus', 'uygun_degil'], true) ? 'uygun_degil' : 'uygun',
        ];

        $this->eklenecekAksesuarId = null;
    }

    public function aksesuarSatirSil(int $index): void
    {
        if (isset($this->ekVeriler['aksesuar_sicili'][$index])) {
            unset($this->ekVeriler['aksesuar_sicili'][$index]);
            $this->ekVeriler['aksesuar_sicili'] = array_values($this->ekVeriler['aksesuar_sicili']);
        }
    }

    public function yeniPlan(): void
    {
        $this->seciliId = null;
        $this->aktifSekme = 'plan';
        $this->formuSifirla();
    }

    public function planYukle(int $id): void
    {
        if (! $this->firma) {
            return;
        }

        $plan = KaldirmaPlaniModel::query()
            ->where('firma_id', $this->firma->id)
            ->find($id);

        if (! $plan) {
            Notification::make()->title('Kaldırma planı bulunamadı')->danger()->send();

            return;
        }

        $this->seciliId = $plan->id;
        $this->planAdi = (string) $plan->plan_adi;
        $this->calismaAlani = (string) ($plan->calisma_alani ?? '');
        $this->planTarihi = $plan->plan_tarihi?->toDateString() ?? now()->toDateString();
        $this->durum = (string) $plan->durum;
        $this->isEkipmaniId = $plan->is_ekipmani_id;
        $this->vincTipi = (string) $plan->vinc_tipi;
        $this->vincAdi = (string) ($plan->vinc_adi ?? '');
        $this->vincSeriNo = (string) ($plan->vinc_seri_no ?? '');
        $this->vincVizeTarihi = $plan->vinc_vize_tarihi?->toDateString();
        $this->vincVizeDurumu = $plan->vinc_vize_durumu;
        $this->yukTanimi = (string) ($plan->yuk_tanimi ?? '');
        $this->yukAgirligiKg = $plan->yuk_agirligi_kg;
        $this->daraAgirligiKg = $plan->dara_agirligi_kg;
        $this->vincKapasitesiKg = $plan->vinc_kapasitesi_kg;
        $this->calismaYaricapiM = $plan->calisma_yaricapi_m;
        $this->bomUzunluguM = $plan->bom_uzunlugu_m;
        $this->kaldirmaYuksekligiM = $plan->kaldirma_yuksekligi_m;
        $this->bomAcisiDerece = $plan->bom_acisi_derece !== null ? (string) $plan->bom_acisi_derece : '';

        $s = $plan->sapan_bilgisi ?? [];
        $this->sapanTip = (string) ($s['tip'] ?? 'polyester_bez');
        $this->sapanKolSayisi = (int) ($s['kol_sayisi'] ?? 2);
        $this->sapanAci = $s['sapan_acisi_derece'] ?? 45;
        $this->sapanTekKolWll = $s['tek_kol_wll_kg'] ?? 0;
        $this->sapanKilitWll = $s['kilit_mapa_wll_kg'] ?? 0;
        $this->sapanAksesuarId = $s['aksesuar_ekipman_id'] ?? null;

        $this->kontrolListesi = array_merge($this->varsayilanKontrolListesi(), $plan->kontrol_listesi ?? []);
        $this->imzalar = array_merge($this->varsayilanImzalar(), $plan->imzalar ?? []);
        $this->ozelNotlar = (string) ($plan->ozel_notlar ?? '');
        $this->ekVeriler = $plan->ekVeriler();
    }

    public function planCogalt(int $id): void
    {
        $this->planYukle($id);
        if ($this->seciliId !== null) {
            $this->seciliId = null;
            $this->planAdi = trim($this->planAdi.' (Kopya)');
            $this->durum = 'taslak';
            $this->planTarihi = now()->toDateString();
            Notification::make()->title('Plan kopyalandı — düzenleyip kaydedebilirsiniz')->info()->send();
        }
    }

    public function planSil(int $id): void
    {
        if (! $this->firma) {
            return;
        }

        $plan = KaldirmaPlaniModel::query()
            ->where('firma_id', $this->firma->id)
            ->find($id);

        if (! $plan) {
            return;
        }

        $fotoYol = $plan->ek_veriler['ekipman_foto_yolu'] ?? null;
        if (is_string($fotoYol) && str_starts_with($fotoYol, 'kaldirma-plani-foto/')) {
            Storage::disk('public')->delete($fotoYol);
        }

        $plan->delete();
        if ($this->seciliId === $id) {
            $this->yeniPlan();
        }

        Notification::make()->title('Kaldırma planı silindi')->success()->send();
    }

    public function kaydet(): void
    {
        if (! $this->firma) {
            Notification::make()->title('Önce firma seçin')->danger()->send();

            return;
        }

        $planAdi = trim($this->planAdi);
        if ($planAdi === '') {
            Notification::make()->title('Plan adı zorunludur')->danger()->send();

            return;
        }

        $veri = $this->formVerisi();
        $hesap = KaldirmaPlaniHesaplayici::hesapla($veri);

        // Kesin emniyet kuralı: > %100 (Personel Sepetinde > %50) dolulukta "Onaylandı" engellenir.
        if ($this->durum === 'onaylandi' && $hesap['kaldirma_yasak']) {
            $limit = (int) $hesap['maks_izinli_doluluk'];
            Notification::make()
                ->title('Kaldırma Yapılamaz — Onay Engellendi')
                ->body($hesap['personel_sepeti_aktif']
                    ? "Personel sepeti aktifken doluluk oranı %{$limit} sınırını aştığı için plan \"Onaylandı\" olarak kaydedilemez."
                    : "Doluluk oranı %{$limit} sınırını aştığı (veya vinç kapasitesi girilmediği) için plan \"Onaylandı\" olarak kaydedilemez.")
                ->danger()
                ->send();

            return;
        }

        $ekipmanId = $this->isEkipmaniId
            ? IsEkipmani::query()->where('firma_id', $this->firma->id)->whereKey($this->isEkipmaniId)->value('id')
            : null;

        $plan = $this->seciliId
            ? KaldirmaPlaniModel::query()->where('firma_id', $this->firma->id)->find($this->seciliId)
            : null;

        if (! $plan) {
            $plan = new KaldirmaPlaniModel(['firma_id' => $this->firma->id, 'user_id' => Filament::auth()->id()]);
        }

        $plan->fill([
            'is_ekipmani_id' => $ekipmanId,
            'plan_adi' => mb_substr($planAdi, 0, 160),
            'calisma_alani' => mb_substr(trim($this->calismaAlani), 0, 160) ?: null,
            'plan_tarihi' => $this->planTarihi ?: now()->toDateString(),
            'durum' => array_key_exists($this->durum, KaldirmaPlaniModel::DURUMLAR) ? $this->durum : 'taslak',
            'vinc_tipi' => array_key_exists($this->vincTipi, KaldirmaPlaniModel::VINC_TIPLERI) ? $this->vincTipi : 'mobil',
            'vinc_adi' => mb_substr(trim($this->vincAdi), 0, 160) ?: null,
            'vinc_seri_no' => mb_substr(trim($this->vincSeriNo), 0, 80) ?: null,
            'vinc_vize_tarihi' => $this->vincVizeTarihi ?: null,
            'vinc_vize_durumu' => $this->vincVizeDurumu ?: null,
            'yuk_tanimi' => mb_substr(trim($this->yukTanimi), 0, 200) ?: null,
            'yuk_agirligi_kg' => max(0, (float) $this->yukAgirligiKg),
            'dara_agirligi_kg' => max(0, (float) $this->daraAgirligiKg),
            'vinc_kapasitesi_kg' => max(0, (float) $this->vincKapasitesiKg),
            'calisma_yaricapi_m' => max(0, (float) $this->calismaYaricapiM),
            'bom_uzunlugu_m' => max(0, (float) $this->bomUzunluguM),
            'kaldirma_yuksekligi_m' => max(0, (float) $this->kaldirmaYuksekligiM),
            'bom_acisi_derece' => $this->bomAcisiDerece !== '' && $this->bomAcisiDerece !== null ? (float) $this->bomAcisiDerece : null,
            'sapan_bilgisi' => $veri['sapan_bilgisi'],
            'kontrol_listesi' => $this->temizKontrolListesi(),
            'imzalar' => $this->temizImzalar(),
            'ozel_notlar' => mb_substr(trim($this->ozelNotlar), 0, 1000) ?: null,
            'ek_veriler' => $this->temizEkVeriler(),
        ]);

        $plan->save();

        if (blank($plan->belge_no)) {
            $plan->forceFill(['belge_no' => $plan->belgeNo()])->saveQuietly();
        }

        $this->seciliId = $plan->id;

        Notification::make()
            ->title('Kaldırma planı kaydedildi')
            ->body($plan->belgeNo().' · Doluluk %'.number_format((float) $plan->doluluk_orani, 1, ',', '.'))
            ->success()
            ->send();
    }

    public function pdfIndir(?int $id = null): ?StreamedResponse
    {
        $plan = $this->ciktiPlaniBul($id);

        return $plan ? KaldirmaPlaniUretici::pdf($plan) : null;
    }

    public function tamPaketPdfIndir(?int $id = null): ?StreamedResponse
    {
        $plan = $this->ciktiPlaniBul($id);

        return $plan ? KaldirmaPlaniUretici::tamPaketPdf($plan) : null;
    }

    public function wordIndir(?int $id = null): ?StreamedResponse
    {
        $plan = $this->ciktiPlaniBul($id);

        return $plan ? KaldirmaPlaniWordUretici::docx($plan) : null;
    }

    private function ciktiPlaniBul(?int $id): ?KaldirmaPlaniModel
    {
        if (! $this->firma) {
            return null;
        }

        $hedefId = $id ?? $this->seciliId;
        if (! $hedefId) {
            Notification::make()->title('Önce planı kaydedin')->warning()->send();

            return null;
        }

        $plan = KaldirmaPlaniModel::query()
            ->where('firma_id', $this->firma->id)
            ->find($hedefId);

        if (! $plan) {
            Notification::make()->title('Kaldırma planı bulunamadı')->danger()->send();

            return null;
        }

        return $plan;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('yeni')
                ->label('Yeni Plan')
                ->icon('heroicon-o-plus')
                ->color('gray')
                ->visible(fn () => $this->firma !== null)
                ->action(fn () => $this->yeniPlan()),
            Action::make('pdf')
                ->label('Saha Formu (1s PDF)')
                ->icon('heroicon-o-document-arrow-down')
                ->color('gray')
                ->visible(fn () => $this->firma !== null && $this->seciliId !== null)
                ->action(fn () => $this->pdfIndir()),
            Action::make('paket_pdf')
                ->label('Tam Paket PDF (MS+F01–F06)')
                ->icon('heroicon-o-document-text')
                ->color('primary')
                ->visible(fn () => $this->firma !== null && $this->seciliId !== null)
                ->action(fn () => $this->tamPaketPdfIndir()),
            Action::make('word')
                ->label('Word (.docx)')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('success')
                ->visible(fn () => $this->firma !== null && $this->seciliId !== null)
                ->action(fn () => $this->wordIndir()),
        ];
    }

    /** @return array<string, mixed> */
    private function formVerisi(): array
    {
        return [
            'vinc_tipi' => $this->vincTipi,
            'vinc_adi' => $this->vincAdi,
            'vinc_seri_no' => $this->vincSeriNo,
            'vinc_vize_tarihi' => $this->vincVizeTarihi,
            'yuk_agirligi_kg' => (float) ($this->yukAgirligiKg ?: 0),
            'dara_agirligi_kg' => (float) ($this->daraAgirligiKg ?: 0),
            'vinc_kapasitesi_kg' => (float) ($this->vincKapasitesiKg ?: 0),
            'calisma_yaricapi_m' => (float) ($this->calismaYaricapiM ?: 0),
            'bom_uzunlugu_m' => (float) ($this->bomUzunluguM ?: 0),
            'kaldirma_yuksekligi_m' => (float) ($this->kaldirmaYuksekligiM ?: 0),
            'bom_acisi_derece' => $this->bomAcisiDerece !== '' && $this->bomAcisiDerece !== null ? (float) $this->bomAcisiDerece : null,
            'vinc_vize_durumu' => $this->vincVizeDurumu,
            'sapan_bilgisi' => [
                'tip' => $this->sapanTip,
                'kol_sayisi' => (int) $this->sapanKolSayisi,
                'sapan_acisi_derece' => (float) ($this->sapanAci ?: 0),
                'tek_kol_wll_kg' => (float) ($this->sapanTekKolWll ?: 0),
                'kilit_mapa_wll_kg' => (float) ($this->sapanKilitWll ?: 0),
                'aksesuar_ekipman_id' => $this->sapanAksesuarId,
            ],
            'kontrol_listesi' => $this->kontrolListesi,
            'imzalar' => $this->imzalar,
            'ek_veriler' => $this->ekVeriler,
        ];
    }

    private function formuSifirla(): void
    {
        $this->planAdi = '';
        $this->calismaAlani = '';
        $this->planTarihi = now()->toDateString();
        $this->durum = 'taslak';
        $this->isEkipmaniId = null;
        $this->vincTipi = 'mobil';
        $this->vincAdi = '';
        $this->vincSeriNo = '';
        $this->vincVizeTarihi = null;
        $this->vincVizeDurumu = null;
        $this->yukTanimi = '';
        $this->yukAgirligiKg = 3500;
        $this->daraAgirligiKg = 350;
        $this->vincKapasitesiKg = 6000;
        $this->calismaYaricapiM = 10;
        $this->bomUzunluguM = 18;
        $this->kaldirmaYuksekligiM = 8;
        $this->bomAcisiDerece = '';
        $this->sapanTip = 'polyester_bez';
        $this->sapanKolSayisi = 2;
        $this->sapanAci = 45;
        $this->sapanTekKolWll = 3000;
        $this->sapanKilitWll = 3250;
        $this->sapanAksesuarId = null;
        $this->kontrolListesi = $this->varsayilanKontrolListesi();
        $this->imzalar = $this->varsayilanImzalar();
        $this->ozelNotlar = '';
        $this->ekVeriler = KaldirmaPlaniModel::varsayilanEkVeriler();
        $this->eklenecekAksesuarId = null;
        $this->ekipmanFoto = null;
    }

    /** @return array<string, mixed> */
    private function varsayilanKontrolListesi(): array
    {
        $liste = ['ruzgar_hizi_ms' => ''];
        foreach (array_keys(KaldirmaPlaniModel::KONTROL_MADDELERI) as $k) {
            $liste[$k] = 'uygun';
        }

        return $liste;
    }

    /** @return array<string, string> */
    private function varsayilanImzalar(): array
    {
        $firma = $this->firma;

        return [
            'operator_ad' => '',
            'operator_belge' => '',
            'isaretci_ad' => '',
            'sorumlu_ad' => '',
            'igu_ad' => (string) ($firma?->igu?->ad_soyad ?: Filament::auth()->user()?->name ?: ''),
            'isveren_ad' => (string) ($firma?->isveren_vekili ?: ($firma?->isveren_ad ?: '')),
        ];
    }

    /** @return array<string, mixed> */
    private function temizKontrolListesi(): array
    {
        $izinli = ['uygun', 'uygun_degil', 'muaf'];
        $cikti = [
            'ruzgar_hizi_ms' => isset($this->kontrolListesi['ruzgar_hizi_ms']) && $this->kontrolListesi['ruzgar_hizi_ms'] !== ''
                ? round(max(0, min(60, (float) $this->kontrolListesi['ruzgar_hizi_ms'])), 1)
                : null,
        ];
        foreach (array_keys(KaldirmaPlaniModel::KONTROL_MADDELERI) as $k) {
            $v = (string) ($this->kontrolListesi[$k] ?? 'uygun');
            $cikti[$k] = in_array($v, $izinli, true) ? $v : 'uygun';
        }

        return $cikti;
    }

    /** @return array<string, string> */
    private function temizImzalar(): array
    {
        $alanlar = ['operator_ad', 'operator_belge', 'isaretci_ad', 'sorumlu_ad', 'igu_ad', 'isveren_ad'];
        $cikti = [];
        foreach ($alanlar as $a) {
            $cikti[$a] = mb_substr(trim((string) ($this->imzalar[$a] ?? '')), 0, 120);
        }

        return $cikti;
    }

    /** @return array<string, mixed> */
    private function temizEkVeriler(): array
    {
        $v = KaldirmaPlaniModel::varsayilanEkVeriler();
        $yd = is_array($this->ekVeriler['yuk_degerlendirme'] ?? null) ? $this->ekVeriler['yuk_degerlendirme'] : [];
        $ms = is_array($this->ekVeriler['metot_beyani'] ?? null) ? $this->ekVeriler['metot_beyani'] : [];
        $vk = is_array($this->ekVeriler['vinc_kontrol'] ?? null) ? $this->ekVeriler['vinc_kontrol'] : [];
        $ak = is_array($this->ekVeriler['aksesuar_sicili'] ?? null) ? $this->ekVeriler['aksesuar_sicili'] : [];
        $sp = is_array($this->ekVeriler['personel_sepeti'] ?? null) ? $this->ekVeriler['personel_sepeti'] : [];

        $izinliDurum = ['uygun', 'uygun_degil', 'muaf'];
        $vincKontrolTemiz = [];
        foreach (array_keys(KaldirmaPlaniModel::VINC_KONTROL_MADDELERI) as $k) {
            $val = (string) ($vk[$k] ?? 'uygun');
            $vincKontrolTemiz[$k] = in_array($val, $izinliDurum, true) ? $val : 'uygun';
        }

        $sepetKontrolTemiz = [];
        $spKontrol = is_array($sp['kontroller'] ?? null) ? $sp['kontroller'] : [];
        foreach (array_keys(KaldirmaPlaniModel::SEPET_KONTROL_MADDELERI) as $k) {
            $val = (string) ($spKontrol[$k] ?? 'uygun');
            $sepetKontrolTemiz[$k] = in_array($val, ['uygun', 'uygun_degil'], true) ? $val : 'uygun';
        }

        $aksesuarTemiz = [];
        foreach ($ak as $satir) {
            if (! is_array($satir)) {
                continue;
            }
            $tur = (string) ($satir['tur'] ?? 'bez_sapan');
            $aksesuarTemiz[] = [
                'ekipman_id' => ! empty($satir['ekipman_id']) ? (int) $satir['ekipman_id'] : null,
                'tur' => array_key_exists($tur, KaldirmaPlaniModel::AKSESUAR_TURLERI) ? $tur : 'bez_sapan',
                'etiket_no' => mb_substr(trim((string) ($satir['etiket_no'] ?? '')), 0, 80),
                'wll_kg' => max(0, (float) ($satir['wll_kg'] ?? 0)),
                'renk_kodu' => mb_substr(trim((string) ($satir['renk_kodu'] ?? '')), 0, 40),
                'vize_tarihi' => ! empty($satir['vize_tarihi']) ? mb_substr(trim((string) $satir['vize_tarihi']), 0, 10) : '',
                'durum' => ($satir['durum'] ?? 'uygun') === 'uygun_degil' ? 'uygun_degil' : 'uygun',
            ];
            if (count($aksesuarTemiz) >= 30) {
                break;
            }
        }

        $kritikSecili = array_values(array_intersect(
            is_array($yd['kritik_kriterler'] ?? null) ? $yd['kritik_kriterler'] : [],
            array_keys(KaldirmaPlaniModel::KRITIK_KRITERLER)
        ));

        $diyagramTemiz = [];
        $hamDiyagram = is_array($this->ekVeriler['yuk_diyagrami'] ?? null) ? $this->ekVeriler['yuk_diyagrami'] : [];
        foreach ($hamDiyagram as $n) {
            if (! is_array($n)) {
                continue;
            }
            $r = round(max(0, (float) ($n['yaricap_m'] ?? 0)), 2);
            $k = round(max(0, (float) ($n['kapasite_kg'] ?? 0)), 1);
            if ($r > 0 && $k > 0) {
                $diyagramTemiz[] = ['yaricap_m' => $r, 'kapasite_kg' => $k];
            }
            if (count($diyagramTemiz) >= 16) {
                break;
            }
        }
        usort($diyagramTemiz, fn (array $a, array $b): int => $a['yaricap_m'] <=> $b['yaricap_m']);

        $fotoYolu = $this->ekVeriler['ekipman_foto_yolu'] ?? null;
        $fotoYoluTemiz = is_string($fotoYolu) && str_starts_with($fotoYolu, 'kaldirma-plani-foto/') && ! str_contains($fotoYolu, '..')
            ? mb_substr($fotoYolu, 0, 200)
            : null;

        $yukSekli = KaldirmaPlaniHesaplayici::yukSekliNormalize((string) ($yd['yuk_sekli'] ?? 'kutu_dikdortgen'));
        if (! array_key_exists($yukSekli, KaldirmaPlaniModel::YUK_SEKILLERI)) {
            $yukSekli = 'kutu_dikdortgen';
        }

        return [
            'ekipman_foto_yolu' => $fotoYoluTemiz,
            'yuk_degerlendirme' => [
                'yuk_sekli' => $yukSekli,
                'yuk_tarifi' => mb_substr(trim((string) ($yd['yuk_tarifi'] ?? '')), 0, 320),
                'uzunluk_m' => $yd['uzunluk_m'] !== '' && $yd['uzunluk_m'] !== null ? round(max(0, (float) $yd['uzunluk_m']), 2) : '',
                'genislik_m' => $yd['genislik_m'] !== '' && $yd['genislik_m'] !== null ? round(max(0, (float) $yd['genislik_m']), 2) : '',
                'yukseklik_m' => $yd['yukseklik_m'] !== '' && $yd['yukseklik_m'] !== null ? round(max(0, (float) $yd['yukseklik_m']), 2) : '',
                'agirlik_merkezi' => array_key_exists((string) ($yd['agirlik_merkezi'] ?? ''), KaldirmaPlaniModel::AGIRLIK_MERKEZI_SECENEKLERI)
                    ? (string) $yd['agirlik_merkezi'] : 'simetrik',
                'cog_notu' => mb_substr(trim((string) ($yd['cog_notu'] ?? '')), 0, 160),
                'keskin_kenar' => ! empty($yd['keskin_kenar']),
                'kaldirma_noktasi_adedi' => max(1, min(16, (int) ($yd['kaldirma_noktasi_adedi'] ?? 4))),
                'kaldirma_noktasi_durumu' => ($yd['kaldirma_noktasi_durumu'] ?? 'uygun') === 'ozel_aparat' ? 'ozel_aparat' : 'uygun',
                'alis_yaricapi_m' => $yd['alis_yaricapi_m'] !== '' && $yd['alis_yaricapi_m'] !== null ? round(max(0, (float) $yd['alis_yaricapi_m']), 2) : '',
                'birakis_yaricapi_m' => $yd['birakis_yaricapi_m'] !== '' && $yd['birakis_yaricapi_m'] !== null ? round(max(0, (float) $yd['birakis_yaricapi_m']), 2) : '',
                'zemin_tipi' => array_key_exists((string) ($yd['zemin_tipi'] ?? ''), KaldirmaPlaniModel::ZEMIN_TIPLERI)
                    ? (string) $yd['zemin_tipi'] : 'beton',
                'takoz_plaka_ebat' => mb_substr(trim((string) ($yd['takoz_plaka_ebat'] ?? '')), 0, 140),
                'kritik_kriterler' => $kritikSecili,
            ],
            'yuk_diyagrami' => count($diyagramTemiz) > 0
                ? $diyagramTemiz
                : (KaldirmaPlaniModel::VARSAYILAN_YUK_DIYAGRAMLARI[$this->vincTipi] ?? KaldirmaPlaniModel::VARSAYILAN_YUK_DIYAGRAMLARI['mobil']),
            'aksesuar_sicili' => $aksesuarTemiz,
            'vinc_kontrol' => $vincKontrolTemiz,
            'metot_beyani' => [
                'amac' => mb_substr(trim((string) ($ms['amac'] ?? $v['metot_beyani']['amac'])), 0, 1200),
                'kapsam' => mb_substr(trim((string) ($ms['kapsam'] ?? $v['metot_beyani']['kapsam'])), 0, 1200),
                'iletisim_yontemi' => array_key_exists((string) ($ms['iletisim_yontemi'] ?? ''), KaldirmaPlaniModel::ILETISIM_YONTEMLERI)
                    ? (string) $ms['iletisim_yontemi'] : 'telsiz_ve_el',
                'telsiz_kanali' => mb_substr(trim((string) ($ms['telsiz_kanali'] ?? '')), 0, 60),
                'atanmis_kisi_ad' => mb_substr(trim((string) ($ms['atanmis_kisi_ad'] ?? '')), 0, 120),
                'uygulama_adimlari' => mb_substr(trim((string) ($ms['uygulama_adimlari'] ?? $v['metot_beyani']['uygulama_adimlari'])), 0, 3000),
                'acil_durum_plani' => mb_substr(trim((string) ($ms['acil_durum_plani'] ?? $v['metot_beyani']['acil_durum_plani'])), 0, 1500),
            ],
            'personel_sepeti' => [
                'aktif' => ! empty($sp['aktif']),
                'sepet_seri_no' => mb_substr(trim((string) ($sp['sepet_seri_no'] ?? '')), 0, 80),
                'sepet_agirligi_kg' => max(0, (float) ($sp['sepet_agirligi_kg'] ?? 350)),
                'kisi_sayisi' => max(1, min(6, (int) ($sp['kisi_sayisi'] ?? 2))),
                'kurtarma_plani' => mb_substr(trim((string) ($sp['kurtarma_plani'] ?? $v['personel_sepeti']['kurtarma_plani'])), 0, 1000),
                'kontroller' => $sepetKontrolTemiz,
            ],
        ];
    }

    private function vincTipiTahminEt(string $metin): string
    {
        $m = mb_strtolower($metin, 'UTF-8');

        return match (true) {
            str_contains($m, 'palet') || str_contains($m, 'crawler') || str_contains($m, 'kafes bom') => 'paletli',
            str_contains($m, 'makas') || str_contains($m, 'scissor') => 'makasli_platform',
            str_contains($m, 'manlift') || str_contains($m, 'eklemli') || str_contains($m, 'mewp') => 'eklemli_manlift',
            str_contains($m, 'sepetli') => 'sepetli_vinc',
            str_contains($m, 'tavan') || str_contains($m, 'köprü') || str_contains($m, 'kopru') || str_contains($m, 'caraskal') => 'koprulu_tavan',
            str_contains($m, 'kule') => 'kule',
            str_contains($m, 'hiyap') || str_contains($m, 'hiab') || str_contains($m, 'araç üstü') => 'hiyap',
            str_contains($m, 'manitou') || str_contains($m, 'teleskop') || str_contains($m, 'telehandler') => 'teleskopik',
            default => 'mobil',
        };
    }

    /** "25 ton", "5.5 t", "3200 kg" gibi metinlerden kg cinsinden sayı çıkarır. */
    private function kapasiteCozKg(?string $metin): ?float
    {
        if (blank($metin)) {
            return null;
        }

        if (! preg_match('/(\d+(?:[.,]\d+)?)\s*(ton|t|kg)?/iu', $metin, $m)) {
            return null;
        }

        $sayi = (float) str_replace(',', '.', $m[1]);
        if ($sayi <= 0) {
            return null;
        }

        $birim = mb_strtolower($m[2] ?? '', 'UTF-8');

        return in_array($birim, ['ton', 't'], true) ? round($sayi * 1000, 1) : round($sayi, 1);
    }
}
