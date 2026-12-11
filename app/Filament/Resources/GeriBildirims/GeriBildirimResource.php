<?php

namespace App\Filament\Resources\GeriBildirims;

use App\Filament\Resources\GeriBildirims\Pages\ListGeriBildirims;
use App\Models\GeriBildirim;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\SelectColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Storage;
use UnitEnum;

/**
 * Kullanıcıların panel içinden gönderdiği görüş / hata / soru bildirimleri (11.12.2026).
 * Yalnız sahip hesap görür; "Pazarlama & Talepler" sekme şeridinden açılır.
 */
class GeriBildirimResource extends Resource
{
    protected static ?string $model = GeriBildirim::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftEllipsis;

    protected static string|UnitEnum|null $navigationGroup = 'Firmalar & Çalışanlar';

    /** Menüde gizli — "Pazarlama & Talepler" sekme şeridinden açılır (App\Support\SayfaAileleri, 'pazarlama'). */
    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $modelLabel = 'Geri Bildirim';

    protected static ?string $pluralModelLabel = 'Geri Bildirimler';

    protected static ?string $navigationLabel = 'Geri Bildirimler';

    protected static ?string $slug = 'geri-bildirimler';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return (bool) ($user && $user->aktif && $user->sahipMi());
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('user:id,name,email'))
            ->defaultSort('created_at', 'desc')
            ->paginated([15, 30, 50])
            ->defaultPaginationPageOption(15)
            ->emptyStateIcon('heroicon-o-chat-bubble-left-ellipsis')
            ->emptyStateHeading('Henüz geri bildirim yok')
            ->emptyStateDescription('Kullanıcılar üst çubuktaki "Görüş bildir" düğmesiyle yazdıklarında burada görünür; ayrıca e-postanıza bildirim gelir.')
            ->columns([
                TextColumn::make('created_at')->label('Tarih')->dateTime('d.m.Y H:i')->sortable(),
                TextColumn::make('tur')->label('Tür')->badge()
                    ->formatStateUsing(fn (?string $state) => GeriBildirim::TURLER[$state] ?? $state)
                    ->color(fn (?string $state) => match ($state) {
                        'hata' => 'danger',
                        'oneri' => 'success',
                        'soru' => 'info',
                        default => 'gray',
                    }),
                TextColumn::make('user.name')->label('Kullanıcı')
                    ->description(fn (GeriBildirim $r) => $r->user?->email)
                    ->placeholder('Silinmiş kullanıcı')
                    ->searchable(),
                TextColumn::make('mesaj')->label('Mesaj')->limit(70)->wrap()->searchable(),
                TextColumn::make('sayfa_adresi')->label('Sayfa')
                    ->formatStateUsing(fn (?string $state) => $state ? (parse_url($state, PHP_URL_PATH) ?: '/') : null)
                    ->url(fn (GeriBildirim $r) => $r->sayfa_adresi, shouldOpenInNewTab: true)
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('ekran_goruntusu')->label('Görüntü')
                    ->formatStateUsing(fn (?string $state) => $state ? 'Var' : null)
                    ->placeholder('—')
                    ->toggleable(),
                SelectColumn::make('durum')->label('Durum')
                    ->options(GeriBildirim::DURUMLAR)
                    ->selectablePlaceholder(false)
                    ->rules(['required', 'in:'.implode(',', array_keys(GeriBildirim::DURUMLAR))]),
            ])
            ->filters([
                SelectFilter::make('durum')->label('Durum')->options(GeriBildirim::DURUMLAR),
                SelectFilter::make('tur')->label('Tür')->options(GeriBildirim::TURLER),
            ])
            ->recordActions([
                Action::make('gor')
                    ->label('Aç')
                    ->icon('heroicon-o-eye')
                    ->modalHeading(fn (GeriBildirim $r) => $r->turEtiketi().' bildirimi')
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Kapat')
                    ->schema([
                        TextEntry::make('created_at')->label('Tarih')->dateTime('d.m.Y H:i'),
                        TextEntry::make('user.name')->label('Kullanıcı')
                            ->formatStateUsing(fn ($state, GeriBildirim $record) => $state.($record->user?->email ? ' — '.$record->user->email : ''))
                            ->placeholder('Silinmiş kullanıcı'),
                        TextEntry::make('sayfa_adresi')->label('Sayfa')
                            ->url(fn (GeriBildirim $record) => $record->sayfa_adresi, shouldOpenInNewTab: true)
                            ->placeholder('—'),
                        TextEntry::make('mesaj')->label('Mesaj')->prose(),
                        TextEntry::make('tarayici')->label('Tarayıcı')->size('xs')->color('gray')->placeholder('—'),
                        TextEntry::make('yonetici_notu')->label('Notunuz')->placeholder('—'),
                    ]),
                Action::make('goruntu')
                    ->label('Görüntüyü indir')
                    ->icon('heroicon-o-photo')
                    ->color('gray')
                    ->visible(fn (GeriBildirim $r) => filled($r->ekran_goruntusu)
                        && Storage::disk(GeriBildirim::DISK)->exists($r->ekran_goruntusu))
                    ->action(fn (GeriBildirim $r) => Storage::disk(GeriBildirim::DISK)
                        ->download($r->ekran_goruntusu, 'geri-bildirim-'.$r->id.'.'.pathinfo($r->ekran_goruntusu, PATHINFO_EXTENSION))),
                ActionGroup::make([
                    EditAction::make()->label('Durum / not')->modalHeading('Bildirimi güncelle')
                        ->schema([
                            Select::make('durum')->label('Durum')->options(GeriBildirim::DURUMLAR)->required(),
                            Textarea::make('yonetici_notu')->label('Notunuz')->rows(3)->maxLength(2000),
                        ]),
                    DeleteAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListGeriBildirims::route('/'),
        ];
    }
}
