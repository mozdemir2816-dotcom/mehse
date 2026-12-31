<?php

namespace App\Filament\Resources\YasalEvraks;

use App\Filament\Concerns\SinirliErisim;
use App\Filament\Resources\YasalEvraks\Pages\CreateYasalEvrak;
use App\Filament\Resources\YasalEvraks\Pages\EditYasalEvrak;
use App\Filament\Resources\YasalEvraks\Pages\ListYasalEvraks;
use App\Models\YasalEvrak;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class YasalEvrakResource extends Resource
{
    use SinirliErisim;

    protected static ?string $model = YasalEvrak::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentCheck;

    protected static string|UnitEnum|null $navigationGroup = '1. Firma ve Yasal Kimlik';

    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = 'Yasal Evrak & Sözleşmeler';

    protected static ?string $modelLabel = 'Yasal Evrak';

    protected static ?string $pluralModelLabel = 'Yasal Evraklar & Sözleşmeler';

    protected static ?string $recordTitleAttribute = 'baslik';

    protected static ?string $slug = 'yasal-evraklar';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->whereHas('firma', fn (Builder $q) => $q->calismaPortfoyu()->where('aktif', true));
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Belge & Sözleşme Bilgileri')
                ->columns(2)
                ->schema([
                    Select::make('firma_id')
                        ->label('Firma')
                        ->relationship('firma', 'unvan', fn (Builder $q) => $q->where('aktif', true)->orderBy('unvan'))
                        ->searchable()
                        ->preload()
                        ->required(),
                    Select::make('kategori')
                        ->label('Kategori')
                        ->options(YasalEvrak::KATEGORILER)
                        ->default('ruhsat')
                        ->required(),
                    TextInput::make('baslik')
                        ->label('Belge / Sözleşme Başlığı')
                        ->placeholder('Örn: İşyeri Açma ve Çalışma Ruhsatı, OSGB Hizmet Sözleşmesi')
                        ->required()
                        ->maxLength(255)
                        ->columnSpanFull(),
                    TextInput::make('belge_no')
                        ->label('Belge / Sözleşme No')
                        ->maxLength(100),
                    Select::make('durum')
                        ->label('Durum')
                        ->options(YasalEvrak::DURUMLAR)
                        ->default('aktif')
                        ->required(),
                    DatePicker::make('baslangic_tarihi')
                        ->label('Başlangıç / Düzenlenme Tarihi')
                        ->displayFormat('d.m.Y'),
                    DatePicker::make('bitis_tarihi')
                        ->label('Geçerlilik Bitiş Tarihi')
                        ->displayFormat('d.m.Y')
                        ->required(),
                    TextInput::make('hatirlatma_gun')
                        ->label('Hatırlatma Eşiği (Gün Önce)')
                        ->numeric()
                        ->minValue(0)
                        ->maxValue(365)
                        ->default(30)
                        ->required()
                        ->helperText('Bitiş tarihine bu gün sayısı veya daha az kaldığında "Yaklaşıyor" uyarısı üretilir.'),
                    FileUpload::make('dosya_yolu')
                        ->label('Belge Dosyası (Opsiyonel)')
                        ->disk('local')
                        ->directory('yasal-evraklar')
                        ->acceptedFileTypes([
                            'application/pdf',
                            'image/jpeg',
                            'image/png',
                            'application/msword',
                            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                        ])
                        ->maxSize(10240),
                    Textarea::make('aciklama')
                        ->label('Açıklama / Notlar')
                        ->rows(3)
                        ->columnSpanFull(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('firma:id,unvan'))
            ->columns([
                TextColumn::make('firma.unvan')
                    ->label('Firma')
                    ->searchable()
                    ->sortable()
                    ->limit(28),
                TextColumn::make('kategori')
                    ->label('Kategori')
                    ->badge()
                    ->color('info')
                    ->formatStateUsing(fn (?string $state) => YasalEvrak::KATEGORILER[$state] ?? $state),
                TextColumn::make('baslik')
                    ->label('Belge / Sözleşme')
                    ->searchable()
                    ->sortable()
                    ->weight('bold')
                    ->description(fn (YasalEvrak $r) => $r->belge_no ? 'No: '.$r->belge_no : null)
                    ->wrap(),
                TextColumn::make('bitis_tarihi')
                    ->label('Bitiş Tarihi')
                    ->date('d.m.Y')
                    ->sortable(),
                TextColumn::make('kalan_gun_rozet')
                    ->label('Geri Sayım / Durum')
                    ->badge()
                    ->getStateUsing(fn (YasalEvrak $r) => $r->durumRozeti()['etiket'])
                    ->color(fn (YasalEvrak $r) => $r->durumRozeti()['renk']),
                TextColumn::make('durum')
                    ->label('Kayıt Durumu')
                    ->badge()
                    ->formatStateUsing(fn (?string $state) => YasalEvrak::DURUMLAR[$state] ?? $state)
                    ->color(fn (?string $state) => $state === 'aktif' ? 'success' : 'gray'),
            ])
            ->filters([
                SelectFilter::make('firma_id')
                    ->label('Firma')
                    ->relationship('firma', 'unvan')
                    ->searchable()
                    ->preload(),
                SelectFilter::make('kategori')
                    ->label('Kategori')
                    ->options(YasalEvrak::KATEGORILER),
                SelectFilter::make('durum')
                    ->label('Durum')
                    ->options(YasalEvrak::DURUMLAR)
                    ->default('aktif'),
                SelectFilter::make('sure_durumu')
                    ->label('Süre Durumu')
                    ->options([
                        'suresi_doldu' => 'Süresi Doldu',
                        'yaklasiyor' => 'Yaklaşıyor (Hatırlatma Aralığı)',
                        'gecerli' => 'Geçerli',
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $secim = $data['value'] ?? null;
                        if (! $secim) {
                            return $query;
                        }

                        $bugun = now()->startOfDay();

                        if ($secim === 'suresi_doldu') {
                            return $query->whereDate('bitis_tarihi', '<', $bugun->toDateString());
                        }

                        // SQLite & MySQL uyumlu hatırlatma eşiği filtresi (model seviyesinde id listesiyle)
                        $idler = (clone $query)
                            ->get(['id', 'bitis_tarihi', 'hatirlatma_gun'])
                            ->filter(fn (YasalEvrak $e) => $e->takipDurumu($bugun) === $secim)
                            ->pluck('id')
                            ->all();

                        return $query->whereIn('yasal_evraklar.id', $idler ?: [-1]);
                    }),
            ])
            ->recordActions([
                Action::make('yenile')
                    ->label('Yenile')
                    ->icon('heroicon-o-arrow-path')
                    ->color('success')
                    ->modalHeading(fn (YasalEvrak $r) => $r->baslik.' — Hızlı Belge Yenileme')
                    ->modalSubmitActionLabel('Yeni Tarihle Güncelle')
                    ->schema(fn (YasalEvrak $r) => [
                        DatePicker::make('baslangic_tarihi')
                            ->label('Yeni Başlangıç Tarihi (Opsiyonel)')
                            ->default(now()->toDateString()),
                        DatePicker::make('bitis_tarihi')
                            ->label('Yeni Geçerlilik Bitiş Tarihi')
                            ->required()
                            ->default(now()->addYear()->toDateString()),
                        TextInput::make('belge_no')
                            ->label('Yeni Belge No (Opsiyonel)')
                            ->default($r->belge_no),
                    ])
                    ->action(function (YasalEvrak $record, array $data): void {
                        $record->yenile(
                            yeniBitis: $data['bitis_tarihi'],
                            yeniBaslangic: $data['baslangic_tarihi'] ?? null,
                            yeniBelgeNo: $data['belge_no'] ?? null,
                        );
                        Notification::make()
                            ->title('Belge yenilendi')
                            ->body($record->baslik.' için yeni bitiş tarihi kaydedildi.')
                            ->success()
                            ->send();
                    }),
                EditAction::make()->iconButton()->tooltip('Düzenle'),
                DeleteAction::make()->iconButton()->tooltip('Sil'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->defaultSort('bitis_tarihi', 'asc');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListYasalEvraks::route('/'),
            'create' => CreateYasalEvrak::route('/create'),
            'edit' => EditYasalEvrak::route('/{record}/edit'),
        ];
    }
}
