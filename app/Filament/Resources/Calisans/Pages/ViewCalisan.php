<?php

namespace App\Filament\Resources\Calisans\Pages;

use App\Filament\Pages\MuayeneFormu as MuayeneFormuPage;
use App\Filament\Pages\YetkinlikMatrisi as YetkinlikMatrisiPage;
use App\Filament\Resources\Calisans\CalisanResource;
use App\Models\Calisan;
use App\Support\CalisanOzlukZipUretici;
use App\Support\IsIzinUygunlukKontrol;
use App\Support\YetkinlikMatrisiMotoru;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Schema;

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
            $iliskiler = [
                'firma:id,unvan,tehlike_sinifi',
                'egitimKayitlari',
                'muayeneFormlari',
                'kkdZimmetleri',
                'acilEkipUyelikleri.ekip',
                'kurulUyelikleri',
            ];
            if (Schema::hasTable('calisan_yetkinlikleri')) {
                $iliskiler[] = 'yetkinlikler';
            }
            if (Schema::hasTable('toolbox_katilimcilari') && Schema::hasTable('toolbox_oturumlari')) {
                $iliskiler[] = 'toolboxKatilimlari.oturum';
            }
            $this->record->load($iliskiler);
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

    /** @return array<int, array<string, mixed>> */
    public function getYetkinlikOzetiProperty(): array
    {
        /** @var Calisan $calisan */
        $calisan = $this->getRecord();

        return YetkinlikMatrisiMotoru::calisanYetkinlikOzeti($calisan);
    }

    public function yetkinlikMatrisiUrl(): string
    {
        /** @var Calisan $calisan */
        $calisan = $this->getRecord();

        return YetkinlikMatrisiPage::getUrl(['firma' => $calisan->firma_id]);
    }

    /** @return \Illuminate\Support\Collection<int, \App\Models\ToolboxKatilimci> */
    public function getSonToolboxKatilimlariProperty(): \Illuminate\Support\Collection
    {
        /** @var Calisan $calisan */
        $calisan = $this->getRecord();

        if (! Schema::hasTable('toolbox_katilimcilari') || ! Schema::hasTable('toolbox_oturumlari')) {
            return collect();
        }

        return $calisan->toolboxKatilimlari
            ->filter(fn ($k) => $k->katildi && $k->oturum !== null)
            ->sortByDesc(fn ($k) => $k->oturum->tarih?->timestamp ?? 0)
            ->take(10)
            ->values();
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
