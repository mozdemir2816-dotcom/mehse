<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\SinirliErisim;
use App\Models\Calisan;
use App\Models\Firma;
use App\Models\IsEkipmani;
use App\Models\KaldirmaPlani as KaldirmaPlaniModel;
use App\Support\KaldirmaPlaniHesaplayici;
use App\Support\KaldirmaPlaniSemaUretici;
use App\Support\KaldirmaPlaniUretici;
use App\Support\KomutaFirma;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/**
 * Kaldırma Planı Hazırlama (Lifting Plan) — tek vinçli kaldırma hesabı,
 * 1–4 kollu sapan açı kontrolü, canlı 2B SVG yan kesit şeması ve tek sayfa A4 PDF.
 * Menüde gizlidir; Ekipman & Periyodik Kontroller (`ekipman`) sekme şeridinden açılır.
 */
class KaldirmaPlani extends Page
{
    use SinirliErisim;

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

    public function yeniPlan(): void
    {
        $this->seciliId = null;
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

        // Kesin emniyet kuralı: > %100 dolulukta "Onaylandı" olarak kaydedilemez.
        if ($this->durum === 'onaylandi' && $hesap['kaldirma_yasak']) {
            Notification::make()
                ->title('Kaldırma Yapılamaz — Onay Engellendi')
                ->body('Doluluk oranı %100\'ü aştığı (veya vinç kapasitesi girilmediği) için plan "Onaylandı" olarak kaydedilemez.')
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

        return KaldirmaPlaniUretici::pdf($plan);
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
                ->label('A4 PDF İndir')
                ->icon('heroicon-o-document-arrow-down')
                ->color('primary')
                ->visible(fn () => $this->firma !== null && $this->seciliId !== null)
                ->action(fn () => $this->pdfIndir()),
        ];
    }

    /** @return array<string, mixed> */
    private function formVerisi(): array
    {
        return [
            'vinc_tipi' => $this->vincTipi,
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

    private function vincTipiTahminEt(string $metin): string
    {
        $m = mb_strtolower($metin, 'UTF-8');

        return match (true) {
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
