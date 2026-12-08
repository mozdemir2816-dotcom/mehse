<?php

namespace App\Filament\Resources\Firmas;

use App\Livewire\FirmaIsyeriYetkilileri;
use App\Models\Firma;
use Filament\Actions\Action;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\HtmlString;

/**
 * "İşveren Girişi / Yetkililer" (Seçenek B — Kurumsal Çoklu Yetkili):
 * Firma listesinde ve firma düzenleme sayfasında ortak kullanılır.
 * Aynı firmaya birden fazla İşveren / İşveren Vekili ekleme, özel e-posta/kullanıcı adı,
 * ilk girişte kendi şifresini belirleme zorunluluğu ve 48 saatlik E-posta/WhatsApp davet linki sunar.
 */
class IsyeriGirisAksiyonu
{
    public static function make(): Action
    {
        return Action::make('isyeriGirisi')
            ->label('İşveren Girişi / Yetkililer')
            ->icon('heroicon-o-key')
            ->color('primary')
            ->modalHeading(fn (Firma $record): string => $record->unvan.' — İşveren Girişi & Yetkililer')
            ->modalWidth('4xl')
            ->modalContent(fn (Firma $record): HtmlString => new HtmlString(
                Blade::render('@livewire($sinif, ["firmaId" => $firmaId], key("firma-yetkili-".$firmaId))', [
                    'sinif' => FirmaIsyeriYetkilileri::class,
                    'firmaId' => $record->id,
                ]),
            ))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Kapat');
    }
}
