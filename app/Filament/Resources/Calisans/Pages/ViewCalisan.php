<?php

namespace App\Filament\Resources\Calisans\Pages;

use App\Filament\Pages\MuayeneFormu as MuayeneFormuPage;
use App\Filament\Resources\Calisans\CalisanResource;
use App\Models\Calisan;
use App\Support\CalisanOzlukZipUretici;
use App\Support\IsIzinUygunlukKontrol;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Çalışan 360° Özlük Kartı — Temel İSG Eğitimi, Periyodik Sağlık Muayenesi,
 * KKD Zimmetleri ve Uyarı / Ceza kayıtlarını tek ekranda özetler.
 */
class ViewCalisan extends ViewRecord
{
    protected static string $resource = CalisanResource::class;

    protected string $view = 'filament.resources.calisans.pages.view-calisan';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
        $this->authorizeAccess();

        if ($this->record instanceof Calisan) {
            $this->record->load([
                'firma:id,unvan,tehlike_sinifi',
                'egitimKayitlari',
                'muayeneFormlari',
                'kkdZimmetleri',
                'acilEkipUyelikleri.ekip',
                'kurulUyelikleri',
            ]);
        }
    }

    public function getTitle(): string|Htmlable
    {
        /** @var Calisan $calisan */
        $calisan = $this->getRecord();

        return $calisan->ad_soyad.' — 360° Özlük Kartı';
    }

    public function getBreadcrumb(): string
    {
        return '360° Özlük Kartı';
    }

    /** @return array<string, mixed> */
    public function getOzetProperty(): array
    {
        /** @var Calisan $calisan */
        $calisan = $this->getRecord();

        return IsIzinUygunlukKontrol::calisan360Ozeti($calisan);
    }

    protected function getHeaderActions(): array
    {
        /** @var Calisan $calisan */
        $calisan = $this->getRecord();
        $hekim = (bool) auth()->user()?->hekimMi();

        return array_values(array_filter([
            Action::make('listeyeDon')
                ->label('Çalışan Listesi')
                ->icon('heroicon-o-arrow-left')
                ->color('gray')
                ->url(CalisanResource::getUrl('index')),
            $hekim ? Action::make('muayeneFormu')
                ->label('EK-2 Muayene Formu')
                ->icon('heroicon-o-heart')
                ->color('primary')
                ->url(MuayeneFormuPage::getUrl(['firma' => $calisan->firma_id, 'calisan' => $calisan->id])) : null,
            ! $hekim ? Action::make('ozlukZip')
                ->label('Özlük Dosyası (.zip)')
                ->icon('heroicon-o-archive-box-arrow-down')
                ->color('success')
                ->action(fn () => CalisanOzlukZipUretici::indir($calisan)) : null,
            ! $hekim ? EditAction::make()
                ->label('Düzenle')
                ->icon('heroicon-o-pencil-square') : null,
        ]));
    }
}
