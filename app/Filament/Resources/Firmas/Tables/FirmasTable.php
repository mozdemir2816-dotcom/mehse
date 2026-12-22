<?php

namespace App\Filament\Resources\Firmas\Tables;

use App\Filament\Pages\AcilDurumPlani;
use App\Filament\Resources\Firmas\EvrakPaketiAksiyonu;
use App\Filament\Resources\Firmas\FirmaResource;
use App\Filament\Resources\Firmas\IsyeriGirisAksiyonu;
use App\Models\Firma;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class FirmasTable
{
    public static function configure(Table $table): Table
    {
        return $table
            // Çöp Kutusu: silinenler de sorguya girsin; hangi sekmede ne görüneceğini
            // ListFirmas::getTabs() deleted_at'e göre süzer.
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->withoutGlobalScopes([SoftDeletingScope::class])
                ->with('isyeriHesaplari')
                ->withCount(['calisanlar as aktif_calisan_sayisi' => fn (Builder $q) => $q->where('aktif', true)]))
            // Telefonda yalnız ana sütunlar görünür; diğerleri ->visibleFrom('md') (13.10.2026).
            // Çöp Kutusu sekmesinde yalnız firma + silinme tarihi (Geri Al telefonda da görünsün).
            ->columns([
                TextColumn::make('unvan')->label('Firma')->searchable()->sortable()->weight('bold')
                    ->description(fn (Firma $r) => $r->kisa_ad ?: null)->limit(64)->wrap(),
                TextColumn::make('nace_kodu')->hidden(fn ($livewire) => static::copSekmesi($livewire))->visibleFrom('md')->label('NACE')->searchable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('tehlike_sinifi')->hidden(fn ($livewire) => static::copSekmesi($livewire))->label('Tehlike sınıfı')->badge()
                    ->formatStateUsing(fn (Firma $r) => $r->tehlikeSinifiEtiketi())
                    ->color(fn (string $state) => match ($state) {
                        'cok_tehlikeli' => 'danger',
                        'tehlikeli' => 'warning',
                        default => 'success',
                    }),
                TextColumn::make('calisan_sayisi')->hidden(fn ($livewire) => static::copSekmesi($livewire))->label('Çalışan')->sortable()->alignCenter()
                    ->formatStateUsing(function ($state, Firma $record): string {
                        $aktif = (int) ($record->aktif_calisan_sayisi ?? 0);
                        $katip = (int) ($record->calisan_sayisi ?? 0);

                        if ($aktif > 0) {
                            return ($katip > 0 && $katip !== $aktif)
                                ? "{$aktif} (KATİP: {$katip})"
                                : (string) $aktif;
                        }

                        return (string) $katip;
                    })
                    ->tooltip(function (Firma $record): ?string {
                        $aktif = (int) ($record->aktif_calisan_sayisi ?? 0);
                        $katip = (int) ($record->calisan_sayisi ?? 0);

                        if ($aktif > 0 && $katip > 0 && $aktif !== $katip) {
                            return "Aktif çalışan listesinde {$aktif} kişi kayıtlı; firma kartı / İSG-KATİP sayısı {$katip}.";
                        }

                        if ($aktif === 0 && $katip > 0) {
                            return "Çalışan listesi boş; firma kartında {$katip} kişi bildiriliyor.";
                        }

                        return null;
                    }),
                TextColumn::make('isveren_ad')->hidden(fn ($livewire) => static::copSekmesi($livewire))->visibleFrom('md')->label('İşveren / vekili')->searchable(['isveren_ad', 'isveren_vekili'])
                    ->state(fn (Firma $r) => $r->isveren_ad ?: $r->isveren_vekili)->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('telefon')->hidden(fn ($livewire) => static::copSekmesi($livewire))->visibleFrom('md')->label('Telefon')->searchable()->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('adres')->hidden(fn ($livewire) => static::copSekmesi($livewire))->visibleFrom('md')->label('Adres')->limit(40)->tooltip(fn (Firma $r) => $r->adres)->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('il')->hidden(fn ($livewire) => static::copSekmesi($livewire))->visibleFrom('md')->label('İl')->searchable()->toggleable()
                    ->formatStateUsing(fn (?string $state) => filled($state) ? mb_convert_case(mb_strtolower(str_replace(['I', 'İ'], ['ı', 'i'], trim($state)), 'UTF-8'), MB_CASE_TITLE, 'UTF-8') : null),
                TextColumn::make('sozlesme_bitis')->hidden(fn ($livewire) => static::copSekmesi($livewire))->visibleFrom('md')->label('Sözleşme bitişi')->date('d.m.Y')->sortable()
                    ->placeholder('—')
                    ->color(fn (?Firma $r) => $r?->sozlesme_bitis?->isPast() ? 'danger' : null),
                TextColumn::make('isveren_hesap_durumu')
                    ->hidden(fn ($livewire) => static::copSekmesi($livewire))
                    ->visibleFrom('lg')
                    ->label('İşveren Girişi')
                    ->badge()
                    ->getStateUsing(function (Firma $r): string {
                        $hesaplar = $r->isyeriHesaplari;
                        if ($hesaplar->isEmpty()) {
                            return 'Tanımsız';
                        }
                        $aktif = $hesaplar->where('aktif', true);
                        if ($aktif->isEmpty()) {
                            return 'Kapalı';
                        }
                        $kendiSifre = $aktif->filter(fn ($h) => $h->sifre_degistirildi_at !== null)->count();

                        return $kendiSifre > 0
                            ? $aktif->count().' Yetkili (Aktif)'
                            : $aktif->count().' Yetkili (Davet)';
                    })
                    ->color(function (Firma $r): string {
                        $hesaplar = $r->isyeriHesaplari;
                        if ($hesaplar->isEmpty()) {
                            return 'gray';
                        }
                        $aktif = $hesaplar->where('aktif', true);
                        if ($aktif->isEmpty()) {
                            return 'danger';
                        }

                        return $aktif->contains(fn ($h) => $h->sifre_degistirildi_at !== null) ? 'success' : 'warning';
                    })
                    ->toggleable(),
                IconColumn::make('aktif')->visibleFrom('md')->label('Aktif')->boolean()
                    ->hidden(fn ($livewire) => static::copSekmesi($livewire)),
                TextColumn::make('deleted_at')->label('Silinme')->dateTime('d.m.Y H:i')
                    ->description(fn (Firma $r) => 'Kalıcı silinmesine '.$r->copteKalanGun().' gün')
                    ->visible(fn ($livewire) => static::copSekmesi($livewire)),
            ])
            ->filters([
                SelectFilter::make('tehlike_sinifi')->label('Tehlike sınıfı')->options(config('isg.tehlike_siniflari')),
                TernaryFilter::make('aktif')->label('Firma görünümü')
                    ->placeholder('Tüm firmalar')->trueLabel('Aktif firmalar')->falseLabel('Pasif firmalar')
                    // Çöp Kutusu sekmesinde aktif/pasif ayrımı yok — silinen her firma görünsün.
                    ->queries(
                        true: fn (Builder $query) => $query->whereRaw('(firmalar.aktif = 1 OR firmalar.deleted_at IS NOT NULL)'),
                        false: fn (Builder $query) => $query->whereRaw('(firmalar.aktif = 0 OR firmalar.deleted_at IS NOT NULL)'),
                    )
                    // [H3] Varsayılan aktif görünümde ekstra "Aktif filtreler" satırı tablo üstünü gereksiz şişirmesin.
                    ->indicateUsing(fn (array $data): array => ($data['value'] ?? null) === false || ($data['value'] ?? null) === '0' ? ['Firma görünümü: Pasif firmalar'] : [])
                    ->default(true),
            ])
            // Çöp Kutusu'ndaki firma açılmaz; aktif firmalar tek tıkla "Firma Anasayfası (Atölye)" kokpitini açar.
            ->recordUrl(fn (Firma $record) => $record->trashed() ? null : \App\Filament\Pages\FirmaAnasayfasi::getUrl(['firma' => $record->id]))
            ->recordActionsColumnLabel('İşlemler')
            ->recordActions([
                RestoreAction::make()->label('Geri Al')->button()->color('success')
                    ->visible(fn (Firma $record) => $record->trashed() && ! (bool) auth()->user()?->hekimMi())
                    ->successNotificationTitle('Firma tüm kayıtlarıyla geri alındı'),
                ForceDeleteAction::make()->label('Kalıcı Sil')
                    ->visible(fn (Firma $record) => $record->trashed() && ! (bool) auth()->user()?->hekimMi())
                    ->modalDescription('Firma ve bağlı TÜM kayıtları (çalışanlar, eğitimler, risk değerlendirmeleri...) kalıcı silinir. Bu işlem geri alınamaz.'),
                EditAction::make()->iconButton()->tooltip('Firma Bilgilerini Düzenle')
                    ->hidden(fn (Firma $record) => $record->trashed() || (bool) auth()->user()?->hekimMi()),
                ActionGroup::make([
                    Action::make('firmaAnasayfasi')
                        ->label('Firma Anasayfası (Atölye)')
                        ->icon('heroicon-o-building-office-2')
                        ->color('primary')
                        ->url(fn (Firma $record) => \App\Filament\Pages\FirmaAnasayfasi::getUrl(['firma' => $record->id])),
                    Action::make('firmaCalisanlari')
                        ->label('Çalışan Listesi & Toplu Ekle')
                        ->icon('heroicon-o-users')
                        ->color('success')
                        ->visible(fn () => ! (bool) auth()->user()?->hekimMi())
                        ->url(fn (Firma $record) => \App\Filament\Pages\FirmaCalisanlari::getUrl(['firma' => $record->id])),
                    Action::make('firmaEkipmanlari')
                        ->label('Ekipman Listesi & Toplu Ekle')
                        ->icon('heroicon-o-wrench-screwdriver')
                        ->color('warning')
                        ->visible(fn () => ! (bool) auth()->user()?->hekimMi())
                        ->url(fn (Firma $record) => \App\Filament\Pages\FirmaEkipmanlari::getUrl(['firma' => $record->id])),
                    Action::make('firmaKimyasallari')
                        ->label('Kimyasal Envanter & Katalog')
                        ->icon('heroicon-o-beaker')
                        ->color('info')
                        ->visible(fn () => ! (bool) auth()->user()?->hekimMi())
                        ->url(fn (Firma $record) => \App\Filament\Pages\FirmaKimyasallari::getUrl(['firma' => $record->id])),
                    Action::make('hizliEvrakMatrisi')
                        ->label('Hızlı Evrak Matrisi')
                        ->icon('heroicon-o-squares-2x2')
                        ->color('primary')
                        ->visible(fn () => ! (bool) auth()->user()?->hekimMi())
                        ->url(fn (Firma $record) => \App\Filament\Pages\KontrolMerkezi::getUrl(['firma' => $record->id, 'sekme' => 'hizli_evrak'])),
                    Action::make('isverenUyumKarnesi')
                        ->label('İşveren Uyum Karnesi (PDF)')
                        ->icon('heroicon-o-document-chart-bar')
                        ->color('info')
                        ->action(fn (Firma $record) => \App\Support\IsverenFirmaKarnesiUretici::pdf($record)),
                    Action::make('cariHesap')
                        ->label('OSGB Cari & Tahsilat')
                        ->icon('heroicon-o-banknotes')
                        ->color('success')
                        ->visible(fn () => ! (bool) auth()->user()?->hekimMi())
                        ->url(fn (Firma $record) => \App\Filament\Pages\CariHesap::getUrl(['firma' => $record->id])),
                    Action::make('acilDurumPlani')
                        ->label('Acil Durum Planı')
                        ->icon('heroicon-o-exclamation-triangle')
                        ->color('danger')
                        ->visible(fn () => ! (bool) auth()->user()?->hekimMi())
                        ->url(fn (Firma $record) => AcilDurumPlani::getUrl(['firma' => $record->id])),
                    EvrakPaketiAksiyonu::make()->visible(fn () => ! (bool) auth()->user()?->hekimMi()),
                    IsyeriGirisAksiyonu::make()->visible(fn () => ! (bool) auth()->user()?->hekimMi()),
                    Action::make('pasifeAl')->label('Pasife Al')->icon('heroicon-o-pause-circle')
                        ->visible(fn (Firma $record) => $record->aktif && ! (bool) auth()->user()?->hekimMi())
                        ->requiresConfirmation()
                        ->modalDescription('Firma listeden düşer ve işyeri girişi çalışmaz; tüm kayıt ve evrakları korunur. İstediğiniz zaman tekrar aktifleştirebilirsiniz.')
                        ->action(fn (Firma $record) => $record->update(['aktif' => false])),
                    Action::make('aktifEt')->label('Aktifleştir')->icon('heroicon-o-play-circle')->color('success')
                        ->visible(fn (Firma $record) => ! $record->aktif && ! (bool) auth()->user()?->hekimMi())
                        ->action(fn (Firma $record) => $record->update(['aktif' => true])),
                    static::silAksiyonu(DeleteAction::make())->visible(fn () => ! (bool) auth()->user()?->hekimMi()),
                ])->hidden(fn (Firma $record) => $record->trashed()),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()->label('Seçilenleri Çöp Kutusuna Taşı')
                        ->modalDescription('Seçilen firmalar Çöp Kutusu\'na taşınır; '.Firma::COP_SURESI_AY.' ay içinde geri alınabilir.'),
                    RestoreBulkAction::make()->label('Seçilenleri Geri Al'),
                    ForceDeleteBulkAction::make()->label('Seçilenleri Kalıcı Sil'),
                ])->visible(fn () => ! (bool) auth()->user()?->hekimMi()),
            ])
            ->paginated([10, 25, 50])
            ->defaultPaginationPageOption(25)
            ->defaultSort('unvan');
    }

    /** Firmalar listesinde "Çöp Kutusu" sekmesi açık mı (ListFirmas::getTabs). */
    public static function copSekmesi(mixed $livewire): bool
    {
        return ($livewire->activeTab ?? null) === 'cop';
    }

    /** Liste ve düzenleme sayfasındaki Sil: Çöp Kutusu'na taşır, kalıcı silmez. */
    public static function silAksiyonu(DeleteAction $aksiyon): DeleteAction
    {
        return $aksiyon
            ->label('Çöp Kutusuna Taşı')
            ->modalHeading('Firma Çöp Kutusu\'na taşınsın mı?')
            ->modalDescription('Firma ve bağlı tüm kayıtları listelerden kalkar. Firmalar > Çöp Kutusu sekmesinden '
                .Firma::COP_SURESI_AY.' ay içinde tek tıkla geri alabilirsiniz; süre dolunca kalıcı silinir.')
            ->modalSubmitActionLabel('Çöp Kutusuna Taşı')
            ->successNotificationTitle('Firma Çöp Kutusu\'na taşındı');
    }
}
