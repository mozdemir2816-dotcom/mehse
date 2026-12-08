<?php

namespace App\Filament\Isyeri\Pages;

use App\Models\AcilDurumPlani;
use App\Models\AcilEkip;
use App\Models\Firma;
use App\Models\IsyeriHesabi;
use App\Models\RiskDegerlendirmesi;
use App\Support\AcilDurumPlaniUretici;
use App\Support\AcilEkipUretici;
use App\Support\FirmaEvrakZipUretici;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/**
 * İşveren (/isyeri) — Zorunlu Planlar (Risk Değerlendirmesi, ADEP, Acil Durum Ekipleri).
 * Salt okunur: yalnızca görüntüleme ve PDF indirme; oluşturma, düzenleme veya silme yoktur.
 */
class IsyeriZorunluPlanlar extends Page
{
    protected string $view = 'filament.isyeri.pages.isyeri-zorunlu-planlar';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-check';

    protected static string|UnitEnum|null $navigationGroup = '2. Zorunlu Plan ve Dokümanlar';

    protected static ?string $navigationLabel = 'Zorunlu Planlar';

    protected static ?string $title = 'Zorunlu Planlar — Risk Değerlendirmesi, ADEP & Ekipler';

    protected static ?string $slug = 'zorunlu-planlar';

    protected static ?int $navigationSort = 1;

    #[Computed]
    public function firma(): Firma
    {
        /** @var IsyeriHesabi $hesap */
        $hesap = Filament::auth()->user();

        return Firma::with(['igu', 'isyeriHekimi'])->findOrFail($hesap->firma_id);
    }

    /** @return Collection<int, RiskDegerlendirmesi> */
    #[Computed]
    public function riskDegerlendirmeleri(): Collection
    {
        return RiskDegerlendirmesi::query()
            ->where('firma_id', $this->firma->id)
            ->latest('rapor_tarihi')
            ->latest('id')
            ->get();
    }

    /** @return Collection<int, AcilDurumPlani> */
    #[Computed]
    public function acilDurumPlanlari(): Collection
    {
        return AcilDurumPlani::query()
            ->where('firma_id', $this->firma->id)
            ->latest('rapor_tarihi')
            ->latest('id')
            ->get();
    }

    /** @return Collection<int, AcilEkip> */
    #[Computed]
    public function acilDurumEkipleri(): Collection
    {
        return AcilEkip::query()
            ->where('firma_id', $this->firma->id)
            ->with('uyeler')
            ->orderBy('id')
            ->get();
    }

    public function riskPdfIndir(int $id): ?StreamedResponse
    {
        $yanit = FirmaEvrakZipUretici::pdf($this->firma, RiskDegerlendirmesi::class.':'.$id);
        if (! $yanit) {
            Notification::make()->title('Risk değerlendirmesi bulunamadı')->danger()->send();
        }

        return $yanit;
    }

    public function adepPdfIndir(int $id): ?StreamedResponse
    {
        $plan = AcilDurumPlani::query()
            ->where('firma_id', $this->firma->id)
            ->find($id);

        if (! $plan) {
            Notification::make()->title('Acil durum planı bulunamadı')->danger()->send();

            return null;
        }

        return AcilDurumPlaniUretici::pdf($plan);
    }

    public function ekipPdfIndir(): ?StreamedResponse
    {
        if ($this->acilDurumEkipleri->isEmpty()) {
            Notification::make()->title('Kayıtlı acil durum ekibi bulunmuyor')->warning()->send();

            return null;
        }

        return AcilEkipUretici::pdf($this->firma, $this->acilDurumEkipleri);
    }
}
