<?php

namespace App\Filament\Isyeri\Pages;

use App\Models\DofRaporu;
use App\Models\Firma;
use App\Models\IsyeriHesabi;
use App\Models\SahaBulgusu;
use App\Support\DofOnayServisi;
use App\Support\DofRaporuUretici;
use App\Support\SahaBulgusuUretici;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\WithFileUploads;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/**
 * İşveren (/isyeri) — Açık, Onay Bekleyen & Arşiv DÖF'ler.
 * İşveren yalnızca kendi firmasının OPEN veya REJECTED DÖF kayıtlarına düzeltme kanıtı (fotoğraf + açıklama)
 * yükleyip İSG Uzmanı onayına gönderebilir; doğrudan DÖF oluşturamaz, silemez veya kapatamaz.
 */
class IsyeriDofler extends Page
{
    use WithFileUploads;

    protected string $view = 'filament.isyeri.pages.isyeri-dofler';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-check';

    protected static string|UnitEnum|null $navigationGroup = '3. Saha Denetim ve DÖF';

    protected static ?string $navigationLabel = "Açık & Arşiv DÖF'ler";

    protected static ?string $title = "Açık & Arşiv DÖF'ler (Termin ve Kanıt Takibi)";

    protected static ?string $slug = 'dofler';

    protected static ?int $navigationSort = 1;

    #[Url(as: 'sekme')]
    public string $sekme = 'acik';

    /** @var array<int, mixed> */
    public array $kanitFoto = [];

    /** @var array<int, string> */
    public array $kanitNot = [];

    public function sekmeSec(string $sekme): void
    {
        if (in_array($sekme, ['acik', 'onay_bekliyor', 'kapali'], true)) {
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

    /** @return Collection<int, SahaBulgusu> */
    #[Computed]
    public function tumSahaBulgular(): Collection
    {
        return SahaBulgusu::query()
            ->where('firma_id', $this->firma->id)
            ->latest('id')
            ->get();
    }

    /** @return Collection<int, SahaBulgusu> */
    #[Computed]
    public function acikBulgular(): Collection
    {
        return $this->tumSahaBulgular
            ->filter(fn (SahaBulgusu $b) => in_array($b->durum, ['acik', 'devam_ediyor', 'ertelendi', SahaBulgusu::STATUS_REJECTED], true))
            ->values();
    }

    /** @return Collection<int, SahaBulgusu> */
    #[Computed]
    public function onayBekleyenBulgular(): Collection
    {
        return $this->tumSahaBulgular
            ->filter(fn (SahaBulgusu $b) => $b->onayBekliyorMu())
            ->values();
    }

    /** @return Collection<int, SahaBulgusu> */
    #[Computed]
    public function kapaliBulgular(): Collection
    {
        return $this->tumSahaBulgular
            ->filter(fn (SahaBulgusu $b) => $b->kapaliMi())
            ->values();
    }

    /** İşveren düzeltme kanıtı yükler ve kaydı İSG Uzmanı onayına (PENDING_APPROVAL) gönderir. */
    public function kanitGonder(int $bulguId): void
    {
        /** @var IsyeriHesabi $hesap */
        $hesap = Filament::auth()->user();
        abort_unless($hesap instanceof IsyeriHesabi && $hesap->aktif, 403);

        $bulgu = SahaBulgusu::query()
            ->where('firma_id', $hesap->firma_id)
            ->findOrFail($bulguId);

        abort_unless($bulgu->isverenKanitYukleyebilirMi(), 403, 'Bu durumdaki DÖF kaydına kanıt yüklenemez.');

        $this->validate([
            "kanitFoto.{$bulguId}" => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            "kanitNot.{$bulguId}" => ['required', 'string', 'min:5', 'max:2000'],
        ], [
            "kanitFoto.{$bulguId}.required" => 'Düzeltme kanıtı fotoğrafı zorunludur.',
            "kanitFoto.{$bulguId}.image" => 'Yüklenen dosya geçerli bir fotoğraf olmalıdır.',
            "kanitFoto.{$bulguId}.mimes" => 'Yalnızca JPG, PNG veya WEBP formatında fotoğraf yüklenebilir.',
            "kanitFoto.{$bulguId}.max" => 'Fotoğraf boyutu en fazla 5 MB olabilir.',
            "kanitNot.{$bulguId}.required" => 'Yapılan düzeltme açıklaması zorunludur.',
            "kanitNot.{$bulguId}.min" => 'Açıklama en az 5 karakter olmalıdır.',
        ]);

        DofOnayServisi::isverenKanitGonder(
            $bulgu,
            $hesap,
            $this->kanitFoto[$bulguId],
            (string) $this->kanitNot[$bulguId],
        );

        unset(
            $this->kanitFoto[$bulguId],
            $this->kanitNot[$bulguId],
            $this->tumSahaBulgular,
            $this->acikBulgular,
            $this->onayBekleyenBulgular,
            $this->kapaliBulgular,
        );

        $this->sekme = 'onay_bekliyor';

        Notification::make()
            ->title('Düzeltme kanıtı İSG Uzmanı onayına gönderildi')
            ->body("{$bulgu->bulgu_no} numaralı kayıt Onay Bekliyor durumuna alındı ve atanan İSG Uzmanınıza bildirildi.")
            ->success()
            ->send();
    }

    public function bulguPdfIndir(int $bulguId): ?StreamedResponse
    {
        $bulgu = SahaBulgusu::query()
            ->where('firma_id', $this->firma->id)
            ->find($bulguId);

        if (! $bulgu) {
            Notification::make()->title('DÖF kaydı bulunamadı')->danger()->send();

            return null;
        }

        return SahaBulgusuUretici::pdf($bulgu);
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
