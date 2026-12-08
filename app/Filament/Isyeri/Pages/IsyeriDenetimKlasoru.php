<?php

namespace App\Filament\Isyeri\Pages;

use App\Models\ErisimKaydi;
use App\Models\Firma;
use App\Models\IsyeriHesabi;
use App\Support\FirmaEvrakZipUretici;
use BackedEnum;
use Carbon\CarbonInterface;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Livewire\Attributes\Computed;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/**
 * İşveren (/isyeri) — Denetim Klasörü (PDF / ZIP İndirme).
 * Yalnızca oturumdaki firmanın KVKK tıbbi verilerden arındırılmış tüm resmi İSG belgelerini PDF veya toplu ZIP sunar.
 */
class IsyeriDenetimKlasoru extends Page
{
    protected string $view = 'filament.isyeri.pages.isyeri-denetim-klasoru';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-archive-box-arrow-down';

    protected static string|UnitEnum|null $navigationGroup = '5. Tebliğ ve Raporlama';

    protected static ?string $navigationLabel = 'Denetim Klasörü (PDF)';

    protected static ?string $title = 'Denetim Klasörü (PDF & Teftiş Paketi)';

    protected static ?string $slug = 'denetim-klasoru';

    protected static ?int $navigationSort = 2;

    #[Computed]
    public function firma(): Firma
    {
        /** @var IsyeriHesabi $hesap */
        $hesap = Filament::auth()->user();

        return Firma::with(['igu', 'isyeriHekimi'])->findOrFail($hesap->firma_id);
    }

    /** @return array<int, array{anahtar: string, tip: string, tarih: CarbonInterface}> */
    #[Computed]
    public function evraklar(): array
    {
        return FirmaEvrakZipUretici::liste($this->firma);
    }

    public function pdfIndir(string $anahtar): ?StreamedResponse
    {
        $yanit = FirmaEvrakZipUretici::pdf($this->firma, $anahtar);

        if (! $yanit) {
            Notification::make()->title('Belge bulunamadı')->danger()->send();
        }

        return $yanit;
    }

    public function zipIndir(): ?StreamedResponse
    {
        if ($this->evraklar === []) {
            Notification::make()->title('İndirilecek belge bulunmuyor')->warning()->send();

            return null;
        }

        ErisimKaydi::kaydet(
            'denetim_zip',
            $this->firma,
            'İşveren Denetim Klasörü (ZIP)',
            count($this->evraklar).' belge (KVKK tıbbi veri filtrelenmiş)',
        );

        return FirmaEvrakZipUretici::denetimDosyasiZip($this->firma);
    }
}
