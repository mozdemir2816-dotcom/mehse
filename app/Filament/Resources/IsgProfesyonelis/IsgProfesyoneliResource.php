<?php

namespace App\Filament\Resources\IsgProfesyonelis;

use App\Filament\Concerns\SinirliErisim;
use App\Filament\Resources\IsgProfesyonelis\Pages\CreateIsgProfesyoneli;
use App\Filament\Resources\IsgProfesyonelis\Pages\EditIsgProfesyoneli;
use App\Filament\Resources\IsgProfesyonelis\Pages\ListIsgProfesyonelis;
use App\Models\Firma;
use App\Models\IsgProfesyoneli;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * İSG Profesyonelleri — İş Güvenliği Uzmanı / İşyeri Hekimi / DSP kayıtları.
 * Firmalara atanınca kaşe/imza görseli belgelerde (Atama Yazıları vb.) otomatik basılır.
 */
class IsgProfesyoneliResource extends Resource
{
    use SinirliErisim;

    protected static ?string $model = IsgProfesyoneli::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedIdentification;

    protected static string|UnitEnum|null $navigationGroup = '1. Firma ve Yasal Kimlik';

    protected static ?int $navigationSort = 5;

    protected static ?string $modelLabel = 'İSG Profesyoneli';

    protected static ?string $pluralModelLabel = 'İSG Profesyonelleri';

    protected static ?string $navigationLabel = 'İSG Profesyonelleri';

    protected static ?string $recordTitleAttribute = 'ad_soyad';

    protected static ?string $slug = 'isg-profesyonelleri';

    /**
     * Firma bazlı / çalışma portföyü süzgeci:
     * Kullanıcı kendi oluşturduğu kayıtların yanında, çalışma portföyündeki firmalara
     * atanmış İGU, İşyeri Hekimi ve DSP kayıtlarını da görür (firma sahibinin girdiği kayıtlar dahil).
     */
    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $kullanici = Filament::auth()->user();

        if (! $kullanici instanceof \App\Models\User) {
            return $query->whereRaw('1 = 0');
        }

        $portfoy = Firma::query()
            ->calismaPortfoyu($kullanici)
            ->get(['igu_id', 'isyeri_hekimi_id', 'dsp_id']);

        $atananIdler = $portfoy
            ->flatMap(fn (Firma $f) => [$f->igu_id, $f->isyeri_hekimi_id, $f->dsp_id])
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        return $query->where(function (Builder $q) use ($kullanici, $atananIdler): void {
            $q->where('user_id', $kullanici->id);
            if ($atananIdler !== []) {
                $q->orWhereIn('id', $atananIdler);
            }
        });
    }

    public static function canCreate(): bool
    {
        return ! (bool) auth()->user()?->hekimMi() && parent::canCreate();
    }

    public static function canEdit(\Illuminate\Database\Eloquent\Model $record): bool
    {
        return ! (bool) auth()->user()?->hekimMi() && parent::canEdit($record);
    }

    public static function canDelete(\Illuminate\Database\Eloquent\Model $record): bool
    {
        return ! (bool) auth()->user()?->hekimMi() && parent::canDelete($record);
    }

    public static function canDeleteAny(): bool
    {
        return ! (bool) auth()->user()?->hekimMi() && parent::canDeleteAny();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(2)->schema([
                Select::make('tip')->label('Tip')
                    ->options(config('isg.isg_profesyonelleri.tipler'))
                    ->required()->native(false),
                TextInput::make('ad_soyad')->label('Ad Soyad')->required()->maxLength(255),
                TextInput::make('unvan')->label('Unvan / Sınıf')->maxLength(255)
                    ->helperText('Örn: A Sınıfı İş Güvenliği Uzmanı, İşyeri Hekimi'),
                TextInput::make('sertifika_no')->label('Sertifika / Diploma No')->maxLength(100),
                TextInput::make('telefon')->label('Telefon')->tel()->maxLength(30),
                Toggle::make('aktif')->label('Aktif')->default(true),
                FileUpload::make('kase_gorseli')->label('Kaşe görseli')
                    ->image()->maxSize(5120)->disk('public')->directory('isg-profesyonel-kase')->imageEditor(),
                FileUpload::make('imza_gorseli')->label('İmza görseli')
                    ->image()->maxSize(5120)->disk('public')->directory('isg-profesyonel-imza')->imageEditor(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('ad_soyad')->label('Ad Soyad')->searchable()->weight('bold'),
                // Tip ve Unvan tek sütunda: yazılmış unvan (örn. A Sınıfı İş Güvenliği Uzmanı) yoksa tip adı.
                TextColumn::make('tip')->label('Rol / Unvan')->badge()
                    ->formatStateUsing(fn (IsgProfesyoneli $r) => $r->unvan ?: $r->tipEtiketi())
                    ->color(fn (IsgProfesyoneli $r) => match ($r->tip) {
                        'igu' => 'success',
                        'isyeri_hekimi' => 'info',
                        default => 'gray',
                    }),
                TextColumn::make('sertifika_no')->label('Sertifika No')->toggleable(),
                TextColumn::make('atanan_firma_sayisi')->label('Atanan Firma')->badge()->alignCenter()
                    ->state(function (IsgProfesyoneli $r): int {
                        $alan = $r->firmaAlani();

                        return $alan
                            ? Firma::query()->calismaPortfoyu()->where('aktif', true)->where($alan, $r->id)->count()
                            : 0;
                    })
                    ->formatStateUsing(fn (int $state) => $state.' firma')
                    ->color(fn (int $state) => $state > 0 ? 'primary' : 'gray'),
                IconColumn::make('kase_var')->label('Kaşe')->boolean()
                    ->state(fn (IsgProfesyoneli $r) => filled($r->kase_gorseli)),
                IconColumn::make('imza_var')->label('İmza')->boolean()
                    ->state(fn (IsgProfesyoneli $r) => filled($r->imza_gorseli)),
                IconColumn::make('aktif')->label('Aktif')->boolean(),
            ])
            ->recordActions([
                ActionGroup::make([
                    Action::make('firmalaraAta')
                        ->label('Firmalara Ata')
                        ->icon('heroicon-o-building-office-2')
                        ->visible(fn () => ! (bool) auth()->user()?->hekimMi())
                        ->modalHeading(fn (IsgProfesyoneli $record) => $record->ad_soyad.' — Firmalara Toplu Ata')
                        ->modalDescription('Seçilen firmaların ilgili alanına bu kişi atanır; işaretini kaldırdığınız firmalardan atama silinir.')
                        ->modalSubmitActionLabel('Ata')
                        ->schema(fn (IsgProfesyoneli $record) => [
                            Select::make('firma_idler')
                                ->label('Firmalar')
                                ->multiple()
                                ->searchable()
                                ->preload()
                                ->native(false)
                                ->options(fn () => Firma::query()
                                    ->calismaPortfoyu()
                                    ->orderBy('unvan')
                                    ->secenekler())
                                ->helperText($record->firmaAlani()
                                    ? null
                                    : 'Bu tip için atama alanı tanımlı değil.'),
                        ])
                        ->fillForm(fn (IsgProfesyoneli $record): array => [
                            'firma_idler' => $record->firmaAlani()
                                ? Firma::query()->calismaPortfoyu()
                                    ->where($record->firmaAlani(), $record->id)->pluck('id')->all()
                                : [],
                        ])
                        ->action(function (IsgProfesyoneli $record, array $data): void {
                            $alan = $record->firmaAlani();

                            if (! $alan) {
                                Notification::make()->title('Bu tip için atama yapılamıyor')->danger()->send();

                                return;
                            }

                            $userId = Filament::auth()->id();
                            $secilenler = $data['firma_idler'] ?? [];

                            Firma::query()->calismaPortfoyu($userId)->where($alan, $record->id)
                                ->whereNotIn('id', $secilenler)->update([$alan => null]);

                            Firma::query()->calismaPortfoyu($userId)->whereIn('id', $secilenler)
                                ->update([$alan => $record->id]);

                            Notification::make()->title(count($secilenler).' firmaya atandı')->success()->send();
                        }),

                    EditAction::make(),
                    DeleteAction::make(),
                ]),
            ])
            ->paginated([10, 25, 50])
            ->defaultPaginationPageOption(25)
            ->defaultSort('ad_soyad');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListIsgProfesyonelis::route('/'),
            'create' => CreateIsgProfesyoneli::route('/create'),
            'edit' => EditIsgProfesyoneli::route('/{record}/edit'),
        ];
    }
}
