<?php

namespace App\Filament\Isyeri\Pages;

use App\Models\AcilDurumKrokisi;
use App\Models\AcilDurumPlani;
use App\Models\AcilEkip;
use App\Models\CalisanTemsilcisiSecimi;
use App\Models\Firma;
use App\Models\IsyeriHesabi;
use App\Models\KurulToplantisi;
use App\Models\RiskDegerlendirmesi;
use App\Models\TatbikatTutanagi;
use App\Models\YillikPlan;
use App\Support\AcilDurumKrokisiUretici;
use App\Support\AcilDurumPlaniUretici;
use App\Support\AcilEkipUretici;
use App\Support\CalisanTemsilcisiSecimiUretici;
use App\Support\FirmaEvrakZipUretici;
use App\Support\KurulToplantisiUretici;
use App\Support\TatbikatTutanagiUretici;
use App\Support\YillikCalismaBelgeUretici;
use App\Support\YillikEgitimBelgeUretici;
use App\Support\YillikPlanUretici;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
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

    /** @return Collection<int, YillikPlan> */
    #[Computed]
    public function yillikPlanlar(): Collection
    {
        if (! Schema::hasTable('yillik_planlar')) {
            return collect();
        }

        return YillikPlan::where('firma_id', $this->firma->id)->orderByDesc('yil')->limit(5)->get();
    }

    /** @return Collection<int, TatbikatTutanagi> */
    #[Computed]
    public function tatbikatlar(): Collection
    {
        if (! Schema::hasTable('tatbikat_tutanaklari')) {
            return collect();
        }

        return TatbikatTutanagi::where('firma_id', $this->firma->id)->latest('tatbikat_tarihi')->latest('id')->limit(6)->get();
    }

    #[Computed]
    public function kroki(): ?AcilDurumKrokisi
    {
        if (! Schema::hasTable('acil_durum_krokileri')) {
            return null;
        }

        return AcilDurumKrokisi::where('firma_id', $this->firma->id)->latest('id')->first();
    }

    #[Computed]
    public function temsilciSecimi(): ?CalisanTemsilcisiSecimi
    {
        if (! Schema::hasTable('calisan_temsilcisi_secimleri')) {
            return null;
        }

        return CalisanTemsilcisiSecimi::where('firma_id', $this->firma->id)->latest('id')->first();
    }

    /** @return Collection<int, KurulToplantisi> */
    #[Computed]
    public function kurulToplantilari(): Collection
    {
        if (! Schema::hasTable('kurul_toplantilari')) {
            return collect();
        }

        return KurulToplantisi::where('firma_id', $this->firma->id)->latest('tarih')->latest('id')->limit(8)->get();
    }

    public function yillikPlanPdfIndir(int $id, string $sekme): ?StreamedResponse
    {
        $plan = YillikPlan::where('firma_id', $this->firma->id)->find($id);
        if (! $plan) {
            Notification::make()->title('Yıllık plan bulunamadı')->danger()->send();

            return null;
        }

        return match ($sekme) {
            'calisma' => YillikCalismaBelgeUretici::pdf($plan),
            'egitim' => YillikEgitimBelgeUretici::pdf($plan),
            default => YillikPlanUretici::pdf($plan),
        };
    }

    public function tatbikatPdfIndir(int $id): ?StreamedResponse
    {
        $t = TatbikatTutanagi::where('firma_id', $this->firma->id)->find($id);
        if (! $t) {
            Notification::make()->title('Tatbikat tutanağı bulunamadı')->danger()->send();

            return null;
        }

        return TatbikatTutanagiUretici::pdf($t);
    }

    public function krokiPdfIndir(): ?StreamedResponse
    {
        if (! $this->kroki) {
            Notification::make()->title('Tahliye krokisi bulunamadı')->warning()->send();

            return null;
        }

        return AcilDurumKrokisiUretici::pdf($this->kroki);
    }

    public function temsilciPdfIndir(): ?StreamedResponse
    {
        if (! $this->temsilciSecimi) {
            Notification::make()->title('Çalışan temsilcisi atama tutanağı bulunamadı')->warning()->send();

            return null;
        }

        return CalisanTemsilcisiSecimiUretici::tutanakPdf($this->temsilciSecimi);
    }

    public function kurulPdfIndir(int $id): ?StreamedResponse
    {
        $k = KurulToplantisi::where('firma_id', $this->firma->id)->find($id);
        if (! $k) {
            Notification::make()->title('Kurul toplantı tutanağı bulunamadı')->danger()->send();

            return null;
        }

        return KurulToplantisiUretici::pdf($k);
    }
}
