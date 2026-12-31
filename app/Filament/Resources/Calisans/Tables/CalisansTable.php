<?php

namespace App\Filament\Resources\Calisans\Tables;

use App\Models\Calisan;
use App\Support\IsIzinUygunlukKontrol;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class CalisansTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => \App\Support\CalisanIsgDurumu::sorgu($query)->with('firma:id,unvan,tehlike_sinifi'))
            // Telefonda yalnız ana sütunlar görünür; diğerleri ->visibleFrom('md') (13.10.2026).
            ->columns([
                TextColumn::make('ad_soyad')->label('Ad soyad')->searchable()->sortable()->weight('bold'),
                TextColumn::make('tc')->visibleFrom('md')->label('T.C. Kimlik')->searchable()->placeholder('—')
                    ->formatStateUsing(fn (Calisan $record) => $record->maskeliTc()),
                TextColumn::make('firma.unvan')->label('Firma')->searchable()->sortable()->limit(26)->tooltip(fn (Calisan $r) => $r->firma?->unvan),
                TextColumn::make('gorev')->visibleFrom('md')->label('Görev / Departman')->searchable(['gorev', 'departman'])->placeholder('—')
                    ->description(fn (Calisan $r) => $r->departman ?: null)->limit(24)->wrap(),
                TextColumn::make('rol_etiketleri')->visibleFrom('md')->label('Roller & Mesleki Belge')
                    ->getStateUsing(function (Calisan $r): string {
                        $parcalar = collect($r->rol_etiketleri ?? [])->map(fn ($k) => Calisan::ROL_ETIKETLERI[$k] ?? $k)->all();
                        foreach ($r->meslekiBelgeler() as $b) {
                            $parcalar[] = $b['ad'].': '.($b['kalan_gun'] < 0 ? abs($b['kalan_gun']).'g geçti' : $b['kalan_gun'].'g');
                        }

                        return $parcalar ? implode(' · ', $parcalar) : '—';
                    })
                    ->wrap()
                    ->toggleable(),
                \Filament\Tables\Columns\ViewColumn::make('isg_durumu')->label('İSG Durumu')->view('filament.tables.columns.calisan-isg-durumu')
                    ->extraCellAttributes(['style' => 'min-width:15rem']),
                TextColumn::make('sube')->visibleFrom('md')->label('Şube')->searchable()->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('ise_giris')->visibleFrom('md')->label('İşe giriş')->date('d.m.Y')->sortable()->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('isten_cikis')->visibleFrom('md')->label('İşten çıkış')->date('d.m.Y')->sortable()->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('cinsiyet')->visibleFrom('md')->label('Cinsiyet')->placeholder('—')
                    ->formatStateUsing(fn ($state) => Calisan::CINSIYETLER[$state] ?? $state)->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('ozel_durum')->visibleFrom('md')->label('Özel durum')->placeholder('—')->badge()->color('warning')->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('agir_tehlikeli_iste')->visibleFrom('md')->label('Mesleki Eğitim (m.17/3)')->boolean()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('aktif')->label('Durum')->badge()->toggleable(isToggledHiddenByDefault: true)
                    ->formatStateUsing(fn ($state) => $state ? 'Aktif' : 'Pasif')
                    ->color(fn ($state) => $state ? 'success' : 'gray'),
            ])
            ->filters([
                SelectFilter::make('kimin_neyi_eksik')
                    ->label('Kimin neyi eksik?')
                    ->placeholder('Tümü')
                    ->options([
                        'egitim_eksik_gecmis' => 'Eğitimi Eksik / Süresi Geçmiş',
                        'muayene_eksik_gecmis' => 'Muayenesi Eksik / Süresi Geçmiş',
                        'kkd_yenileme_gelen' => 'KKD Yenilemesi Gelenler (≤30 gün / Geçmiş)',
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return match ($data['value'] ?? null) {
                            'egitim_eksik_gecmis' => IsIzinUygunlukKontrol::egitimEksikVeyaGecmisSorgusu($query),
                            'muayene_eksik_gecmis' => IsIzinUygunlukKontrol::muayeneEksikVeyaGecmisSorgusu($query),
                            'kkd_yenileme_gelen' => IsIzinUygunlukKontrol::kkdYenilemesiGelenSorgusu($query),
                            default => $query,
                        };
                    }),
                SelectFilter::make('firma_id')->label('Firma')->relationship('firma', 'unvan')->searchable()->preload(),
                TernaryFilter::make('aktif')->label('Personel görünümü')
                    ->placeholder('Tüm personel')->trueLabel('Aktif personel')->falseLabel('Pasif personel')
                    ->default(true),
                SelectFilter::make('sube')->label('Şube')
                    ->options(fn () => Calisan::query()->whereHas('firma', fn (Builder $q) => $q->where('aktif', true))->whereNotNull('sube')->distinct()->orderBy('sube')->pluck('sube', 'sube')->all()),
                SelectFilter::make('cinsiyet')->label('Cinsiyet')->options(Calisan::CINSIYETLER),
                TernaryFilter::make('egitim_durumu')->label('İSG Eğitimi')
                    ->placeholder('Tümü')->trueLabel('Eğitimi Kayıtlı')->falseLabel('Eğitimi Eksik')
                    ->queries(
                        true: fn (Builder $query) => $query->whereHas('egitimKayitlari'),
                        false: fn (Builder $query) => $query->whereDoesntHave('egitimKayitlari'),
                    ),
                TernaryFilter::make('ek2_durumu')->label('EK-2 Muayene')
                    ->placeholder('Tümü')->trueLabel('EK-2 Kayıtlı')->falseLabel('EK-2 Eksik')
                    ->queries(
                        true: fn (Builder $query) => $query->whereHas('muayeneFormlari'),
                        false: fn (Builder $query) => $query->whereDoesntHave('muayeneFormlari'),
                    ),
                TernaryFilter::make('tc_durumu')->label('T.C. Kimlik No')
                    ->placeholder('Tümü')->trueLabel('T.C. Dolu')->falseLabel('T.C. Boş')
                    ->queries(
                        true: fn (Builder $query) => $query->whereNotNull('tc')->where('tc', '!=', ''),
                        false: fn (Builder $query) => $query->where(fn (Builder $q) => $q->whereNull('tc')->orWhere('tc', '')),
                    ),
                SelectFilter::make('ozel_politika')->label('Özel Politika Grubu (6331 m.15)')
                    ->options([
                        'genc' => '18 Yaş Altı (Çocuk / Genç — 6 ay)',
                        'gebe' => 'Gebe / Emziren (6 ay)',
                        'engelli' => 'Engelli Çalışan (6 ay)',
                        'gece' => 'Gece Çalışanı (2 yıl)',
                        'dolu' => 'Özel Durumu Tanımlı Tümü',
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return match ($data['value'] ?? null) {
                            'genc' => $query->whereDate('dogum_tarihi', '>', now()->subYears(18)->toDateString()),
                            'gebe' => $query->where(fn (Builder $q) => $q->where('ozel_durum', 'like', '%gebe%')->orWhere('ozel_durum', 'like', '%hamile%')->orWhere('ozel_durum', 'like', '%emzir%')),
                            'engelli' => $query->where('ozel_durum', 'like', '%engelli%'),
                            'gece' => $query->where(fn (Builder $q) => $q->where('ozel_durum', 'like', '%gece%')->orWhere('notlar', 'like', '%gece%')),
                            'dolu' => $query->whereNotNull('ozel_durum')->where('ozel_durum', '!=', ''),
                            default => $query,
                        };
                    }),
                TrashedFilter::make()->label('Arşiv (Silinenler)')
                    ->placeholder('Yalnız aktif kayıtlar')
                    ->trueLabel('Arşivlenenlerle birlikte')
                    ->falseLabel('Yalnız arşivlenenler'),
            ])
            ->recordActions([
                RestoreAction::make()->label('Geri Al')->button()->color('success')
                    ->visible(fn (Calisan $record) => $record->trashed() && ! (bool) auth()->user()?->hekimMi()),
                ViewAction::make()->iconButton()->tooltip('360° Özlük Kartı')->label('360° Kart')
                    ->icon('heroicon-o-identification')->color('info')
                    ->visible(fn (Calisan $record) => ! $record->trashed()),
                EditAction::make()->iconButton()->tooltip('Düzenle')->modalWidth(\Filament\Support\Enums\Width::FiveExtraLarge)
                    ->visible(fn (Calisan $record) => ! $record->trashed() && ! (bool) auth()->user()?->hekimMi()),
                \Filament\Actions\ActionGroup::make([
                    Action::make('muayeneFormu')
                        ->label('EK-2 Muayene Formu')
                        ->icon('heroicon-o-heart')
                        ->color('primary')
                        ->visible(fn () => (bool) auth()->user()?->hekimMi())
                        ->url(fn (Calisan $record) => \App\Filament\Pages\MuayeneFormu::getUrl(['firma' => $record->firma_id, 'calisan' => $record->id])),
                    Action::make('iseDonusBelgesi')
                        ->label('İşe Dönüş Belgesi')
                        ->icon('heroicon-o-arrow-uturn-left')
                        ->color('info')
                        ->visible(fn () => (bool) auth()->user()?->hekimMi())
                        ->url(fn (Calisan $record) => \App\Filament\Pages\IseDonusBelgesi::getUrl(['firma' => $record->firma_id, 'calisan' => $record->id])),
                    Action::make('egitimKatilim')
                        ->label('Eğitim Katılım')
                        ->icon('heroicon-o-academic-cap')
                        ->visible(fn () => ! (bool) auth()->user()?->hekimMi())
                        ->url(fn (Calisan $record) => \App\Filament\Pages\EgitimKatilim::getUrl(['firma' => $record->firma_id])),
                    Action::make('kkdFormu')
                        ->label('KKD Zimmet Formu')
                        ->icon('heroicon-o-shield-check')
                        ->visible(fn () => ! (bool) auth()->user()?->hekimMi())
                        ->url(fn (Calisan $record) => \App\Filament\Pages\KkdFormu::getUrl(['firma' => $record->firma_id])),
                    Action::make('ozlukZip')
                        ->label('Özlük Dosyası (.zip)')
                        ->icon('heroicon-o-archive-box-arrow-down')
                        ->color('success')
                        ->visible(fn () => ! (bool) auth()->user()?->hekimMi())
                        ->action(fn (Calisan $record) => \App\Support\CalisanOzlukZipUretici::indir($record)),
                    Action::make('pasifeAl')->label('Pasife Al')->icon('heroicon-o-pause-circle')->color('gray')
                        ->visible(fn (Calisan $record) => ! (bool) auth()->user()?->hekimMi() && $record->aktif)
                        ->requiresConfirmation()
                        ->modalHeading(fn (Calisan $record) => "{$record->ad_soyad} pasife alınsın mı?")
                        ->modalDescription(fn (Calisan $record) => $record->pasifeAlmaUyarisi())
                        ->action(fn (Calisan $record) => static::pasifeAl(collect([$record]))),
                    Action::make('aktifEt')->label('Aktifleştir')->icon('heroicon-o-play-circle')->color('success')
                        ->visible(fn (Calisan $record) => ! (bool) auth()->user()?->hekimMi() && ! $record->aktif)
                        ->action(fn (Calisan $record) => $record->update(['aktif' => true, 'isten_cikis' => null])),
                ])->hidden(fn (Calisan $record) => $record->trashed()),
                DeleteAction::make()->iconButton()->tooltip('Arşivle (Sil)')->label('Arşivle (Sil)')
                    ->modalHeading(fn (Calisan $record) => "{$record->ad_soyad} arşivlensin mi?")
                    ->modalDescription(fn (Calisan $record) => $record->arsivlemeUyarisi())
                    ->successNotificationTitle('Çalışan arşivlendi; geçmiş eğitim ve sağlık kayıtları korundu')
                    ->visible(fn (Calisan $record) => ! $record->trashed() && ! (bool) auth()->user()?->hekimMi()),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('topluPasif')->label('Seçilenleri Pasife Al')->icon('heroicon-o-pause-circle')
                        ->requiresConfirmation()
                        ->modalDescription(function (Collection $records): string {
                            $zimmet = 0;
                            $ekip = 0;
                            $kurul = 0;
                            foreach ($records as $r) {
                                if ($r instanceof Calisan) {
                                    $s = $r->aktifGorevVeZimmetSayilari();
                                    $zimmet += $s['zimmet'];
                                    $ekip += $s['acil_ekip'];
                                    $kurul += $s['kurul'];
                                }
                            }
                            $uyari = [];
                            if ($zimmet > 0) {
                                $uyari[] = "{$zimmet} aktif KKD zimmeti";
                            }
                            if ($ekip > 0) {
                                $uyari[] = "{$ekip} aktif acil ekip görevi";
                            }
                            if ($kurul > 0) {
                                $uyari[] = "{$kurul} aktif kurul üyeliği";
                            }

                            return ($uyari ? '⚠ Seçilen çalışanlarda toplam '.implode(', ', $uyari).' bulunuyor; yine de pasife alınsın mı? ' : '')
                                .'Seçilen personel pasife alınır; çıkış tarihi boş olanlara bugün yazılır.';
                        })
                        ->action(fn (Collection $records) => static::pasifeAl($records))
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('topluAktif')->label('Seçilenleri Aktifleştir')->icon('heroicon-o-play-circle')
                        ->action(function (Collection $records): void {
                            foreach ($records as $r) {
                                if ($r instanceof Calisan) {
                                    $r->update(['aktif' => true, 'isten_cikis' => null]);
                                }
                            }
                            Notification::make()->title($records->count().' personel aktifleştirildi')->success()->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    RestoreBulkAction::make()->label('Seçilenleri Geri Al'),
                    DeleteBulkAction::make()->label('Seçilenleri Arşivle (Sil)')
                        ->modalDescription('Seçilen çalışanlar arşivlenecek (SoftDelete); bağlı eğitim, uzaktan eğitim ve sağlık tahlil kayıtları silinmeden korunur.'),
                ])->visible(fn () => ! (bool) auth()->user()?->hekimMi()),
            ])
            ->filtersLayout(\Filament\Tables\Enums\FiltersLayout::AboveContent)
            ->filtersFormColumns(4)
            ->deferFilters(false)
            ->paginated([10, 25, 50])
            ->defaultPaginationPageOption(25)
            ->defaultSort('ad_soyad');
    }

    /** @param  \Illuminate\Support\Collection<int, Calisan>  $calisanlar */
    public static function pasifeAl(\Illuminate\Support\Collection $calisanlar): void
    {
        $bugun = now()->toDateString();
        $sayi = 0;

        foreach ($calisanlar as $c) {
            if (! $c instanceof Calisan) {
                continue;
            }
            $c->update([
                'aktif' => false,
                'isten_cikis' => $c->isten_cikis ?: $bugun,
            ]);
            $sayi++;
        }

        Notification::make()->title($sayi.' personel pasife alındı')->success()->send();
    }
}
