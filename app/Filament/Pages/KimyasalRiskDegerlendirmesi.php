<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\SinirliErisim;
use App\Models\Firma;
use App\Models\KimyasalRiskDegerlendirmesi as KimyasalRiskModel;
use App\Support\CoshhMaruziyetMotoru;
use App\Support\KimyasalRiskUretici;
use App\Support\KomutaFirma;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Kimyasal Risk Değerlendirmesi — firmanın kimyasal envanterindeki her ürün için
 * tehlike grubu × kullanım miktarı × uçuculuk'tan kontrol yaklaşımı (COSHH
 * Essentials 1-4) hesaplanır. Kimyasal Sicili envanterinden ürün çekilir.
 */
class KimyasalRiskDegerlendirmesi extends Page
{
    use SinirliErisim;

    protected string $view = 'filament.pages.kimyasal-risk-degerlendirmesi';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-beaker';

    protected static string|UnitEnum|null $navigationGroup = 'Risk & Tehlike Yönetimi';

    protected static ?int $navigationSort = 6;

    protected static ?string $slug = 'kimyasal-risk-degerlendirmesi';

    protected static ?string $title = 'Kimyasal Risk Değerlendirmesi';

    protected static ?string $navigationLabel = 'Kimyasal Risk Değ.';

    // Kimyasal Yönetimi sayfasından açılır.
    protected static bool $shouldRegisterNavigation = false;

    #[Url(as: 'firma')]
    public ?int $firmaId = null;

    /** @var array<int, array<string, mixed>> */
    public array $satirlar = [];

    public ?string $genelNot = null;

    public ?string $degerlendirmeTarihi = null;

    public ?int $yeniUrunId = null;

    public ?string $yeniSerbest = null;

    public function mount(): void
    {
        $this->degerlendirmeTarihi = now()->toDateString();

        if (! $this->firmaId && ($firmaId = KomutaFirma::baslangic($this->firmalar))) {
            $this->firmaId = $firmaId;
            $this->updatedFirmaId();
        }
    }

    #[Computed]
    public function firmalar(): array
    {
        return Firma::query()
            ->calismaPortfoyu()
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

    #[Computed]
    public function kayit(): ?KimyasalRiskModel
    {
        return $this->firma ? KimyasalRiskModel::firmaIcin($this->firma) : null;
    }

    /** @return Collection */
    #[Computed]
    public function envanter()
    {
        return $this->firma?->kimyasalUrunler()->where('aktif', true)->orderBy('urun_adi')->get() ?? collect();
    }

    /** Envanterde (Kimyasal Sicili) olup henüz değerlendirme satırlarına eklenmemiş aktif ürünler. */
    #[Computed]
    public function degerlendirmeBekleyenler(): Collection
    {
        if ($this->envanter->isEmpty()) {
            return collect();
        }

        $mevcutIdler = collect($this->satirlar)->pluck('kimyasal_urun_id')->filter()->map(fn ($id) => (int) $id)->all();
        $mevcutAdlar = collect($this->satirlar)->pluck('kimyasal_adi')->map(fn ($ad) => mb_strtolower(trim((string) $ad), 'UTF-8'))->all();

        return $this->envanter->reject(fn ($u) => in_array((int) $u->id, $mevcutIdler, true)
            || in_array(mb_strtolower(trim((string) $u->urun_adi), 'UTF-8'), $mevcutAdlar, true))->values();
    }

    /** Envanterde (Kimyasal Sicili) SDS / GBF dosyası eksik olan aktif ürünler. */
    #[Computed]
    public function sdsEksikUrunler(): Collection
    {
        return $this->envanter->reject->sdsVarMi()->values();
    }

    #[Computed]
    public function gruplar(): array
    {
        return config('isg.kimyasal_risk.tehlike_gruplari');
    }

    #[Computed]
    public function miktarlar(): array
    {
        return config('isg.kimyasal_risk.miktarlar');
    }

    #[Computed]
    public function ucuculukSecenekleri(): array
    {
        return config('isg.kimyasal_risk.ucuculuk');
    }

    #[Computed]
    public function yaklasimlar(): array
    {
        return config('isg.kimyasal_risk.yaklasimlar');
    }

    public function updatedFirmaId(): void
    {
        KomutaFirma::sec($this->firmaId);
        unset($this->firma, $this->kayit, $this->envanter, $this->degerlendirmeBekleyenler, $this->sdsEksikUrunler);

        $kayit = $this->kayit();
        $this->satirlar = $kayit?->satirlar ?? [];
        $this->genelNot = $kayit?->genel_not;
        $this->degerlendirmeTarihi = $kayit?->degerlendirme_tarihi?->toDateString() ?? now()->toDateString();
    }

    /** GHS sınıflarından kaba bir tehlike grubu tahmini (kullanıcı düzeltir). */
    private function ghsdenGrup(array $ghs): string
    {
        return match (true) {
            in_array('ghs08', $ghs, true) => 'E',   // KMR / uzun vadeli
            in_array('ghs06', $ghs, true) => 'D',   // akut toksik
            in_array('ghs05', $ghs, true) => 'C',   // aşındırıcı
            in_array('ghs07', $ghs, true) => 'B',   // tahriş / zararlı
            default => 'A',
        };
    }

    private function satirYap(array $ust): array
    {
        return array_merge([
            'kimyasal_urun_id' => null, 'kimyasal_adi' => '', 'kullanim_alani' => null,
            'tehlike_grubu' => 'A', 'deri_goz_yolu' => false, 'cmr' => false,
            'miktar' => 'az', 'ucuculuk' => 'orta', 'maruziyet_yollari' => ['soluma'],
            'h_kodlari' => [], 'kaynama_noktasi_c' => null, 'proses_sicakligi_c' => null,
            'buhar_basinci_pa' => null, 'oel_ppm' => null, 'svc_ppm' => null, 'oel_kati' => null,
            'uzman_degerlendirme_onayi' => false,
            'kontrol_yaklasimi' => 1, 'alinan_onlemler' => null, 'artik_risk' => 'dusuk', 'not' => null,
        ], $ust);
    }

    public function envanterdenEkle(): void
    {
        $urun = $this->envanter->firstWhere('id', $this->yeniUrunId);

        if (! $urun) {
            Notification::make()->title('Envanterden ürün seçin')->danger()->send();

            return;
        }

        if (collect($this->satirlar)->contains(fn (array $s) => (int) $s['kimyasal_urun_id'] === $urun->id)) {
            Notification::make()->title('Bu ürün zaten listede')->warning()->send();

            return;
        }

        $ghs = $urun->ghs ?? [];
        $this->satirlar[] = $this->satirYap([
            'kimyasal_urun_id' => $urun->id,
            'kimyasal_adi' => $urun->urun_adi,
            'kullanim_alani' => $urun->kullanim_alani ?? null,
            'tehlike_grubu' => $this->ghsdenGrup($ghs),
            'cmr' => in_array('ghs08', $ghs, true),
            'ucuculuk' => in_array($urun->fiziksel_hal, ['gaz', 'aerosol', 'toz'], true) ? 'yuksek' : 'orta',
        ]);
        unset($this->degerlendirmeBekleyenler);
    }

    /** Seçili firmanın Kimyasal Sicili envanterindeki henüz eklenmemiş tüm aktif kimyasalları tek tıkla aktarır. */
    public function tumEnvanteriAktar(): void
    {
        if (! $this->firma) {
            Notification::make()->title('Önce bir firma seçin')->warning()->send();

            return;
        }

        $mevcutIdler = collect($this->satirlar)->pluck('kimyasal_urun_id')->filter()->map(fn ($id) => (int) $id)->all();
        $mevcutAdlar = collect($this->satirlar)->pluck('kimyasal_adi')->map(fn ($ad) => mb_strtolower(trim((string) $ad), 'UTF-8'))->all();
        $eklenen = 0;

        foreach ($this->envanter as $urun) {
            if (in_array((int) $urun->id, $mevcutIdler, true) || in_array(mb_strtolower(trim((string) $urun->urun_adi), 'UTF-8'), $mevcutAdlar, true)) {
                continue;
            }
            $ghs = (array) ($urun->ghs ?? []);
            $this->satirlar[] = $this->satirYap([
                'kimyasal_urun_id' => $urun->id,
                'kimyasal_adi' => $urun->urun_adi,
                'kullanim_alani' => $urun->kullanim_alani ?? null,
                'tehlike_grubu' => $this->ghsdenGrup($ghs),
                'cmr' => in_array('ghs08', $ghs, true),
                'ucuculuk' => in_array($urun->fiziksel_hal, ['gaz', 'aerosol', 'toz'], true) ? 'yuksek' : 'orta',
            ]);
            $eklenen++;
        }

        if ($eklenen === 0) {
            Notification::make()->title('Kimyasal Sicilindeki tüm ürünler zaten listede')->info()->send();

            return;
        }

        unset($this->degerlendirmeBekleyenler);

        Notification::make()
            ->title($eklenen.' kimyasal Kimyasal Sicilinden aktarıldı')
            ->body('Tehlike grubu ve uçuculuk değerlerini gözden geçirip sağ üstten "Kaydet"e basın.')
            ->success()
            ->send();
    }

    public function serbestEkle(): void
    {
        if (blank($this->yeniSerbest)) {
            Notification::make()->title('Kimyasal adı gerekli')->danger()->send();

            return;
        }

        $this->satirlar[] = $this->satirYap(['kimyasal_adi' => $this->yeniSerbest]);
        $this->reset('yeniSerbest');
    }

    public function satirSil(int $index): void
    {
        unset($this->satirlar[$index]);
        $this->satirlar = array_values($this->satirlar);
        unset($this->degerlendirmeBekleyenler);
        $this->kaydet(sessiz: true);
    }

    /** Anlık kontrol yaklaşımı önizlemesi (kaydetmeden). */
    public function yaklasimOnizle(int $index): int
    {
        $s = $this->satirlar[$index] ?? [];
        $grup = $s['tehlike_grubu'] ?? 'A';
        $cmr = (bool) ($s['cmr'] ?? false);
        $ucuculuk = $s['ucuculuk'] ?? 'dusuk';

        if (is_array($s['h_kodlari'] ?? null) && $s['h_kodlari'] !== []) {
            $h = CoshhMaruziyetMotoru::hKodlarindanGrup($s['h_kodlari']);
            if ($h['gecerli_kodlar'] !== []) {
                $grup = $h['tehlike_grubu'];
                $cmr = $cmr || $h['cmr'];
            }
        }

        if (is_numeric($s['kaynama_noktasi_c'] ?? null) && is_numeric($s['proses_sicakligi_c'] ?? null)) {
            $u = CoshhMaruziyetMotoru::ucuculukHesapla((float) $s['kaynama_noktasi_c'], (float) $s['proses_sicakligi_c']);
            if ($u !== null) {
                $ucuculuk = $u['ucuculuk'];
            }
        }

        return KimyasalRiskModel::kontrolYaklasimi(
            $grup,
            $s['miktar'] ?? 'az',
            $ucuculuk,
            $cmr,
        );
    }

    /** Faz 3.2 — H-Kodu toggle: tehlike grubu (A–E), S-Grubu ve CMR anlık güncellenir. */
    public function hKoduToggle(int $index, string $kod): void
    {
        if (! isset($this->satirlar[$index]) || ! array_key_exists($kod, CoshhMaruziyetMotoru::H_KODLARI)) {
            return;
        }

        $mevcut = is_array($this->satirlar[$index]['h_kodlari'] ?? null) ? $this->satirlar[$index]['h_kodlari'] : [];
        $yeni = in_array($kod, $mevcut, true)
            ? array_values(array_diff($mevcut, [$kod]))
            : [...$mevcut, $kod];

        $this->satirlar[$index]['h_kodlari'] = $yeni;
        if ($yeni !== []) {
            $h = CoshhMaruziyetMotoru::hKodlarindanGrup($yeni);
            $this->satirlar[$index]['tehlike_grubu'] = $h['tehlike_grubu'];
            $this->satirlar[$index]['deri_goz_yolu'] = $h['s_grubu'];
            $this->satirlar[$index]['cmr'] = $h['cmr'];
        }
    }

    /** Satır için canlı COSHH analiz paketi (H-kodu, uçuculuk, SVC/OEL, CA-4 kapısı). */
    public function coshhOnizle(int $index): array
    {
        return CoshhMaruziyetMotoru::satirAnaliz($this->satirlar[$index] ?? [], $this->yaklasimOnizle($index));
    }

    public function kaydet(bool $sessiz = false): void
    {
        $kayit = $this->kayit();

        if (! $kayit) {
            Notification::make()->title('Önce bir firma seçin')->danger()->send();

            return;
        }

        $kayit->update([
            'satirlar' => $this->satirlar,
            'genel_not' => $this->genelNot,
            'degerlendirme_tarihi' => $this->degerlendirmeTarihi,
        ]);
        $this->satirlar = $kayit->fresh()->satirlar ?? [];

        if (! $sessiz) {
            Notification::make()->title('Kimyasal risk değerlendirmesi kaydedildi')->success()->send();
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('merkez')
                ->label('Kimyasal Yönetimi')
                ->icon('heroicon-o-arrow-left')
                ->color('gray')
                ->url(fn () => KimyasalYonetimi::getUrl(array_filter(['firma' => $this->firmaId]))),

            Action::make('kaydet')
                ->label('Kaydet')
                ->icon('heroicon-o-check')
                ->visible(fn () => $this->firma !== null)
                ->action(fn () => $this->kaydet()),

            Action::make('pdf')
                ->label('PDF Raporu')
                ->icon('heroicon-o-document-arrow-down')
                ->color('gray')
                ->visible(fn () => filled($this->kayit()?->satirlar))
                ->action(function () {
                    $this->kaydet(sessiz: true);

                    return KimyasalRiskUretici::pdf($this->kayit());
                }),

            Action::make('word')
                ->label('Word (.docx)')
                ->icon('heroicon-o-document-text')
                ->color('info')
                ->visible(fn () => filled($this->kayit()?->satirlar))
                ->action(function () {
                    $this->kaydet(sessiz: true);

                    return KimyasalRiskUretici::word($this->kayit());
                }),
        ];
    }
}
