<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\SinirliErisim;
use App\Models\ErisimKaydi;
use App\Models\Firma;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/**
 * KVKK Erişim Defteri — sağlık, iş kazası, firma atölyesi ve denetim ZIP
 * görüntüleme/indirme işlemlerinin değiştirilemez kayıt defteri + CSV aktarımı.
 */
class ErisimDefteri extends Page
{
    use SinirliErisim;

    protected string $view = 'filament.pages.erisim-defteri';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-finger-print';

    protected static string|UnitEnum|null $navigationGroup = 'Ayarlar';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?int $navigationSort = 95;

    protected static ?string $slug = 'erisim-defteri';

    protected static ?string $title = 'KVKK Erişim Defteri';

    protected static ?string $navigationLabel = 'Erişim Defteri';

    public static function canAccess(): bool
    {
        $kullanici = Filament::auth()->user();

        return $kullanici !== null && ($kullanici->aktif ?? true);
    }

    #[Url(as: 'firma')]
    public ?int $firmaId = null;

    public string $arama = '';

    public function mount(): void
    {
        if (! $this->firmaId && ($firmaId = \App\Support\KomutaFirma::baslangic($this->firmalar))) {
            $this->firmaId = $firmaId;
        }
    }

    public function updatedFirmaId(): void
    {
        \App\Support\KomutaFirma::sec($this->firmaId);
        unset($this->kayitlar);
    }

    #[Computed]
    public function firmalar(): array
    {
        return Firma::query()
            ->where('user_id', Filament::auth()->id())
            ->orderBy('unvan')
            ->secenekler()
            ->all();
    }

    /** @return Collection<int, ErisimKaydi> */
    #[Computed]
    public function kayitlar(): Collection
    {
        $firmaIdleri = array_keys($this->firmalar);

        return ErisimKaydi::query()
            ->where(function ($q) use ($firmaIdleri): void {
                $q->where('user_id', Filament::auth()->id());
                if ($firmaIdleri !== []) {
                    $q->orWhereIn('firma_id', $firmaIdleri);
                }
            })
            ->when($this->firmaId, fn ($q) => $q->where('firma_id', $this->firmaId))
            ->when(trim($this->arama) !== '', function ($q): void {
                $t = '%'.trim($this->arama).'%';
                $q->where(fn ($sub) => $sub
                    ->where('hedef', 'like', $t)
                    ->orWhere('detay', 'like', $t)
                    ->orWhere('kullanici_adi', 'like', $t)
                    ->orWhere('islem', 'like', $t));
            })
            ->latest('id')
            ->limit(250)
            ->get();
    }

    public function csvIndir(): StreamedResponse
    {
        $firma = $this->firmaId ? Firma::where('user_id', Filament::auth()->id())->find($this->firmaId) : null;
        ErisimKaydi::kaydet('csv_aktar', $firma, $firma?->unvan ?: 'Tüm Firmalar', 'KVKK Erişim Defteri CSV indirildi');
        unset($this->kayitlar);

        $satirlar = $this->kayitlar;
        $ad = 'kvkk-erisim-defteri-'.Str::slug($firma?->unvan ?: 'portfoy').'-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($satirlar): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Tarih', 'Kullanıcı', 'İşlem', 'Hedef / Firma', 'Detay', 'IP Adresi'], ';');
            foreach ($satirlar as $k) {
                fputcsv($out, [
                    $k->created_at?->format('d.m.Y H:i:s'),
                    $k->kullanici_adi ?: '—',
                    $k->islemEtiketi(),
                    $k->hedef ?: '—',
                    $k->detay ?: '—',
                    $k->ip_adresi ?: '—',
                ], ';');
            }
            fclose($out);
        }, $ad, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('csv')
                ->label('CSV olarak indir')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('primary')
                ->action(fn () => $this->csvIndir()),
        ];
    }
}
