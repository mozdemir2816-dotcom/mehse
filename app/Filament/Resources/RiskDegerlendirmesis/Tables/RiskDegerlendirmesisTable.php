<?php

namespace App\Filament\Resources\RiskDegerlendirmesis\Tables;

use App\Models\RiskDegerlendirmesi;
use App\Support\IsverenWhatsApp;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;

class RiskDegerlendirmesisTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('firma')->withCount('maddeler'))
            ->columns([
                TextColumn::make('belge_no')->label('Belge No')->searchable()->sortable()->weight('bold')
                    ->icon(fn (RiskDegerlendirmesi $r) => $r->kilitliMi() ? 'heroicon-m-lock-closed' : null)
                    ->iconColor('success')
                    ->description(fn (RiskDegerlendirmesi $r) => collect([
                        filled($r->revizyon_no) ? 'v'.$r->revizyon_no : null,
                        filled($r->proje_adi) ? $r->proje_adi : null,
                    ])->filter()->implode(' · ') ?: null),
                TextColumn::make('firma.unvan')->label('Firma')->searchable()->sortable()->weight('semibold')->limit(36)
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('yontem')->label('Yöntem')->badge()->color('info')
                    ->formatStateUsing(fn (RiskDegerlendirmesi $r) => $r->yontemEtiketi()),
                TextColumn::make('maddeler_count')->label('Madde')->alignCenter()->badge()->color('primary')
                    ->formatStateUsing(fn ($state) => $state.' madde'),
                TextColumn::make('rapor_tarihi')->label('Rapor')->date('d.m.Y')->sortable()->placeholder('—'),
                TextColumn::make('gecerlilik_tarihi')->label('Geçerlilik')->date('d.m.Y')->sortable()->placeholder('—')
                    ->color(fn (RiskDegerlendirmesi $r) => $r->gecerlilikGecti() ? 'danger' : null)
                    ->weight(fn (RiskDegerlendirmesi $r) => $r->gecerlilikGecti() ? 'bold' : null),
                TextColumn::make('durum')->label('Durum')->badge()
                    ->formatStateUsing(fn (string $state) => RiskDegerlendirmesi::DURUMLAR[$state] ?? $state)
                    ->color(fn (string $state) => RiskDegerlendirmesi::DURUM_RENKLERI[$state] ?? 'gray'),
                TextColumn::make('revizyon_uyari')->label('Md.12 Takip')->badge()->alignCenter()
                    ->state(function (RiskDegerlendirmesi $r): ?string {
                        if ($r->durum === 'arsiv') {
                            return null;
                        }
                        $g = $r->revizyonGerekceleri();

                        return $g ? count($g).' tetikleyici' : 'Güncel';
                    })
                    ->color(fn (?string $state) => $state && str_contains($state, 'tetikleyici') ? 'warning' : 'success')
                    ->tooltip(fn (RiskDegerlendirmesi $r) => ($g = $r->revizyonGerekceleri()) ? 'Revizyon gerekebilir: '.implode(', ', $g) : 'Rapor sonrası revizyon tetikleyicisi yok')
                    ->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('firma_id')->label('Firma')->relationship('firma', 'unvan')->searchable()->preload(),
                SelectFilter::make('yontem')->label('Yöntem')->options(config('isg.risk_yontemleri')),
                SelectFilter::make('durum')->label('Durum')->options(RiskDegerlendirmesi::DURUMLAR),
            ])
            ->groups([
                Group::make('firma.unvan')->label('Firma')->collapsible(),
            ])
            ->defaultGroup('firma.unvan')
            ->recordActions([
                EditAction::make()
                    ->label(fn () => \Filament\Facades\Filament::auth()->user()?->hekimMi() ? 'Görüntüle' : 'Düzenle')
                    ->icon(fn () => \Filament\Facades\Filament::auth()->user()?->hekimMi() ? 'heroicon-o-eye' : 'heroicon-m-pencil-square'),
                ActionGroup::make([
                    // 02.11.2026: işverene WhatsApp ile risk raporu (30 günlük imzalı PDF bağlantısı); cep telefonu yoksa gizli.
                    Action::make('whatsapp')->label('WhatsApp')->icon('heroicon-o-chat-bubble-left-right')->color('success')
                        ->visible(fn (RiskDegerlendirmesi $record) => ! (\Filament\Facades\Filament::auth()->user()?->hekimMi() ?? false) && IsverenWhatsApp::telefon($record->firma) !== null)
                        ->action(fn (RiskDegerlendirmesi $record, $livewire) => $livewire->js('window.open('.json_encode(IsverenWhatsApp::url($record->firma, IsverenWhatsApp::riskMesaji($record))).', "_blank")')),
                    // 13.11.2026: firma/birim başına tek yürürlükteki değerlendirme; öncekiler arşive alınır.
                    Action::make('yururlugeAl')->label('Yürürlüğe al')->icon('heroicon-o-check-badge')->color('success')
                        ->visible(fn (RiskDegerlendirmesi $record) => ! (\Filament\Facades\Filament::auth()->user()?->hekimMi() ?? false) && $record->durum !== 'yayinlandi')
                        ->requiresConfirmation()
                        ->modalHeading('Yürürlüğe al')
                        ->modalDescription('Bu değerlendirme firmanın geçerli risk değerlendirmesi olur; aynı firma / birim için yürürlükteki önceki değerlendirme arşive alınır.')
                        ->action(function (RiskDegerlendirmesi $record): void {
                            abort_if(\Filament\Facades\Filament::auth()->user()?->hekimMi(), 403);
                            $record->yururlugeAl();
                            Notification::make()->title($record->belge_no.' yürürlüğe alındı')->success()->send();
                        }),
                    Action::make('yeniRevizyon')
                        ->label('Yeni Revizyon Aç (Kopyala)')
                        ->icon('heroicon-o-document-duplicate')
                        ->color('warning')
                        ->visible(fn () => ! (\Filament\Facades\Filament::auth()->user()?->hekimMi() ?? false))
                        ->modalHeading('Mevcut Maddeleri Kopyalayarak Yeni Revizyon Aç')
                        ->modalDescription('Bu değerlendirmedeki tüm risk maddeleri korunarak bir sonraki revizyon taslak olarak açılır; önceki sürüm aynen saklanır.')
                        ->schema([
                            \Filament\Forms\Components\TextInput::make('neden')
                                ->label('Revizyon Nedeni')
                                ->placeholder('Örn: Periyodik yenileme / yeni ekipman / ramak kala sonrası')
                                ->maxLength(200),
                        ])
                        ->action(function (RiskDegerlendirmesi $record, array $data): void {
                            abort_if(\Filament\Facades\Filament::auth()->user()?->hekimMi(), 403);
                            $yeni = $record->yeniVersiyonAc($data['neden'] ?? null);
                            Notification::make()
                                ->title($yeni->belge_no.' (v'.$yeni->revizyon_no.') açıldı')
                                ->body($yeni->maddeler()->count().' madde kopyalandı.')
                                ->success()
                                ->send();
                        }),
                    DeleteAction::make()
                        ->visible(fn (RiskDegerlendirmesi $record) => ! (\Filament\Facades\Filament::auth()->user()?->hekimMi() ?? false) && ! $record->kilitliMi()),
                ])->visible(fn () => ! (\Filament\Facades\Filament::auth()->user()?->hekimMi() ?? false)),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->visible(fn () => ! (\Filament\Facades\Filament::auth()->user()?->hekimMi() ?? false))
                        ->action(function (\Illuminate\Database\Eloquent\Collection $records): void {
                            abort_if(\Filament\Facades\Filament::auth()->user()?->hekimMi(), 403);
                            $records->reject(fn (RiskDegerlendirmesi $r) => $r->kilitliMi())->each->delete();
                        }),
                ]),
            ])
            ->defaultSort('created_at', 'desc');
    }
}
