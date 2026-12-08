<?php

namespace App\Filament\Isyeri\Pages;

use App\Models\DofRaporu;
use App\Models\Firma;
use App\Models\IsyeriHesabi;
use App\Support\DofRaporuUretici;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/**
 * İşveren (/isyeri) — Açık & Arşiv DÖF'ler.
 * Salt okunur: yalnızca görüntüleme, termin takibi ve PDF indirme; oluşturma, düzenleme, silme veya kapatma yoktur.
 */
class IsyeriDofler extends Page
{
    protected string $view = 'filament.isyeri.pages.isyeri-dofler';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-check';

    protected static string|UnitEnum|null $navigationGroup = '3. Saha Denetim ve DÖF';

    protected static ?string $navigationLabel = "Açık & Arşiv DÖF'ler";

    protected static ?string $title = "Açık & Arşiv DÖF'ler (Termin Takibi)";

    protected static ?string $slug = 'dofler';

    protected static ?int $navigationSort = 1;

    public string $sekme = 'acik';

    public function sekmeSec(string $sekme): void
    {
        if (in_array($sekme, ['acik', 'kapali'], true)) {
            $this->sekme = $sekme;
        }
    }

    #[Computed]
    public function firma(): Firma
    {
        /** @var IsyeriHesabi $hesap */
        $hesap = Filament::auth()->user();

        return Firma::with(['igu', 'isyeriHekimi'])->findOrFail($hesap->firma_id);
    }

    /** @return Collection<int, array<string, mixed>> */
    #[Computed]
    public function tumMaddeler(): Collection
    {
        $bugun = now()->startOfDay();

        return DofRaporu::query()
            ->where('firma_id', $this->firma->id)
            ->latest('rapor_tarihi')
            ->latest('id')
            ->get()
            ->flatMap(function (DofRaporu $rapor) use ($bugun): Collection {
                return collect($rapor->maddeler ?? [])->map(function (array $m, int $i) use ($rapor, $bugun): array {
                    $durum = (string) ($m['durum'] ?? 'acik');
                    $kapali = in_array($durum, ['tamamlandi', 'kapandi', 'CLOSED'], true);
                    $termin = filled($m['termin'] ?? null) ? Carbon::parse((string) $m['termin'])->startOfDay() : null;
                    $kalanGun = $termin ? (int) $bugun->diffInDays($termin, false) : null;

                    return [
                        'rapor_id' => $rapor->id,
                        'belge_no' => $rapor->belge_no,
                        'rapor_tarihi' => $rapor->rapor_tarihi?->format('d.m.Y') ?? '—',
                        'alan_bolge' => $rapor->alanBolgeMetni(),
                        'madde_no' => $i + 1,
                        'tespit' => (string) ($m['tespit'] ?? '—'),
                        'oneri' => (string) ($m['oneri'] ?? '—'),
                        'oncelik' => (string) ($m['oncelik'] ?? 'orta'),
                        'oncelik_etiketi' => DofRaporu::oncelikEtiketi($m['oncelik'] ?? 'orta'),
                        'sorumlu' => DofRaporu::maddeSorumlusu($m),
                        'termin_tr' => $termin ? $termin->format('d.m.Y') : 'Belirtilmedi',
                        'kalan_gun' => $kalanGun,
                        'kapali' => $kapali,
                        'durum_etiketi' => DofRaporu::durumEtiketi($durum),
                        'closed_at' => $m['closed_at'] ?? ($m['kapatma_tarihi'] ?? null),
                    ];
                });
            })
            ->values();
    }

    /** @return Collection<int, array<string, mixed>> */
    #[Computed]
    public function acikMaddeler(): Collection
    {
        return $this->tumMaddeler->filter(fn (array $m) => ! $m['kapali'])->values();
    }

    /** @return Collection<int, array<string, mixed>> */
    #[Computed]
    public function kapaliMaddeler(): Collection
    {
        return $this->tumMaddeler->filter(fn (array $m) => $m['kapali'])->values();
    }

    public function pdfIndir(int $raporId): ?StreamedResponse
    {
        $rapor = DofRaporu::query()
            ->where('firma_id', $this->firma->id)
            ->find($raporId);

        if (! $rapor) {
            Notification::make()->title('DÖF raporu bulunamadı')->danger()->send();

            return null;
        }

        return DofRaporuUretici::pdf($rapor);
    }

    /** Firmaya ait tüm Tespit & Öneri + DÖF kayıtlarını tek A4 PDF olarak indirir. */
    public function topluPdfIndir(): StreamedResponse
    {
        return \App\Support\TopluTespitDofUretici::pdf($this->firma, [
            'durum' => $this->sekme === 'kapali' ? 'kapali' : 'tumu',
        ]);
    }
}
