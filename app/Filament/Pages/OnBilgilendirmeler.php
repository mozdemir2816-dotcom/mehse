<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\SinirliErisim;
use BackedEnum;
use Filament\Pages\Page;
use UnitEnum;

/**
 * Eski adres (geriye uyum): 15.12.2026 itibarıyla Ön Bilgilendirme / Tebliğ akışı
 * SHA-256 + değiştirilemez IP loglu "İşveren Tebliğ Kutusu" (IsverenTebligleri) altında
 * tekilleştirilmiştir. Eski yer imleri otomatik olarak yeni ekrana yönlenir.
 */
class OnBilgilendirmeler extends Page
{
    use SinirliErisim;

    protected string $view = 'filament.pages.komuta-yonlendirme';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-megaphone';

    protected static string|UnitEnum|null $navigationGroup = '5. Tebliğ ve Raporlama';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?int $navigationSort = 99;

    protected static ?string $slug = 'on-bilgilendirmeler';

    protected static ?string $title = 'İşveren Tebliğ Kutusu';

    protected static ?string $navigationLabel = 'İşveren Tebliğ Kutusu';

    public function mount(): void
    {
        $this->redirect(IsverenTebligleri::getUrl(array_filter([
            'firma' => request()->integer('firma') ?: null,
        ])));
    }
}
