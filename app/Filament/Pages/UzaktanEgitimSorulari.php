<?php

namespace App\Filament\Pages;

use App\Models\EgitimPaketi;
use App\Models\EgitimPaketiSorusu;
use App\Models\SoruBankasiSorusu;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables\Columns\SelectColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Online Eğitim Yönet > Sınav Soruları (08.11.2026): paket seçilir, sınav soruları havuzu
 * tek ekranda yönetilir. Her soru "sınav öncesi (ön test)", "sınav sonrası (final)" ya da
 * ikisinde birden sorulur; çalışana her sınavda havuzdan rastgele 10 soru çıkar
 * (config isg.uzaktan_egitim.on_test_soru_sayisi / final_soru_sayisi).
 */
class UzaktanEgitimSorulari extends Page implements HasTable
{
    use \App\Filament\Concerns\SinirliErisim;
    use InteractsWithTable;

    protected string $view = 'filament.pages.uzaktan-egitim-sorulari';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-question-mark-circle';

    protected static string|UnitEnum|null $navigationGroup = 'Eğitimler';

    /** Menüde gizli — Online Eğitim Yönet sekme şeridinden açılır (App\Support\SayfaAileleri). */
    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'uzaktan-egitim-sorulari';

    protected static ?string $title = 'Sınav Soruları';

    #[Url(as: 'paket')]
    public ?int $paketId = null;

    public function mount(): void
    {
        if (! $this->paketId || ! array_key_exists($this->paketId, $this->paketler)) {
            $this->paketId = array_key_first($this->paketler);
        }
    }

    #[Computed]
    public function paketler(): array
    {
        return EgitimPaketi::query()->gorunur(Filament::auth()->id())
            ->orderBy('ad')->pluck('ad', 'id')->all();
    }

    #[Computed]
    public function paket(): ?EgitimPaketi
    {
        return $this->paketId ? EgitimPaketi::query()->gorunur(Filament::auth()->id())->find($this->paketId) : null;
    }

    public function updatedPaketId(): void
    {
        unset($this->paket, $this->ozet);
        $this->resetTable();
    }

    /**
     * Havuz özeti: sınav öncesi / sonrası sınavlarda kaç soru arasından seçim yapılacağı.
     *
     * @return array{on_test: int, final: int, on_test_gereken: int, final_gereken: int, toplam: int}
     */
    #[Computed]
    public function ozet(): array
    {
        $sayilar = $this->paket?->sorular()->selectRaw('kullanim, count(*) as adet')->groupBy('kullanim')->pluck('adet', 'kullanim') ?? collect();

        return [
            'on_test' => (int) ($sayilar['ortak'] ?? 0) + (int) ($sayilar['on_test'] ?? 0),
            'final' => (int) ($sayilar['ortak'] ?? 0) + (int) ($sayilar['final'] ?? 0),
            'on_test_gereken' => (int) config('isg.uzaktan_egitim.on_test_soru_sayisi', 10),
            'final_gereken' => (int) config('isg.uzaktan_egitim.final_soru_sayisi', 10),
            'toplam' => (int) $sayilar->sum(),
            'konular' => $this->paket?->sorular()->whereIn('kullanim', ['ortak', 'final'])
                ->selectRaw('COALESCE(modul, 0) as k, count(*) as adet')->groupBy('k')->pluck('adet', 'k')->all() ?? [],
        ];
    }

    public function ozetiTazele(): void
    {
        unset($this->ozet);
    }

    private function soruFormu(): array
    {
        return [
            Select::make('kullanim')->label('Hangi sınavda sorulur')
                ->options(EgitimPaketiSorusu::KULLANIMLAR)->default('ortak')->required()->native(false),
            Select::make('modul')->label('Konu başlığı (Ek-1)')
                ->options(EgitimPaketiSorusu::KONULAR)->placeholder('Belirtilmedi')->native(false)
                ->helperText('Final sınavında sorular Genel / Sağlık / Teknik konulara dengeli dağıtılır.'),
            Select::make('zorluk')->label('Zorluk')
                ->options(EgitimPaketiSorusu::ZORLUKLAR)->placeholder('Belirtilmedi')->native(false),
            Textarea::make('soru')->label('Soru metni')->rows(2)->required()->columnSpanFull(),
            Repeater::make('secenekler')->label('Şıklar')
                ->simple(TextInput::make('secenek')->required())
                ->minItems(2)->maxItems(5)->defaultItems(4)->columnSpanFull(),
            Radio::make('dogru_index')->label('Doğru şık')
                ->options([0 => 'A', 1 => 'B', 2 => 'C', 3 => 'D', 4 => 'E'])
                ->inline()->required()->default(0),
            Textarea::make('aciklama')->label('Doğru cevabın gerekçesi (opsiyonel)')->rows(2)->columnSpanFull(),
        ];
    }

    private function paketDuzenlenebilirMi(): bool
    {
        $user = Filament::auth()->user();

        return $this->paket !== null
            && $user !== null
            && ($this->paket->user_id === $user->id || ($user instanceof \App\Models\User && $user->sahipMi()));
    }

    public function table(Table $table): Table
    {
        $duzenlenebilir = fn (): bool => $this->paketDuzenlenebilirMi();

        return $table
            ->query(fn (): Builder => EgitimPaketiSorusu::query()
                ->where('egitim_paketi_id', $this->paket?->id ?? 0)
                ->orderBy('id'))
            ->heading(fn () => $this->paket ? 'Soru havuzu — '.$this->paket->ad.($this->paketDuzenlenebilirMi() ? '' : ' (Salt okunur / paylaşımlı)') : 'Önce bir paket seçin')
            ->paginated([25, 50, 100])
            ->defaultPaginationPageOption(50)
            ->emptyStateHeading('Bu pakette henüz soru yok')
            ->emptyStateDescription('"Soru Ekle" ile sınav öncesi ve sınav sonrası sorularını ekleyin.')
            ->columns([
                TextColumn::make('sira')->label('#')->rowIndex(),
                TextColumn::make('soru')->label('Soru')->wrap()->searchable()
                    ->description(fn (EgitimPaketiSorusu $s) => 'Doğru: '.chr(65 + (int) $s->dogru_index).') '.$s->dogruSecenek()),
                SelectColumn::make('kullanim')->label('Hangi sınavda')
                    ->options(EgitimPaketiSorusu::KULLANIMLAR)->selectablePlaceholder(false)
                    ->disabled(fn () => ! $this->paketDuzenlenebilirMi())
                    ->afterStateUpdated(fn () => $this->ozetiTazele()),
                SelectColumn::make('modul')->label('Konu')
                    ->options(EgitimPaketiSorusu::KONULAR)->placeholder('—')
                    ->disabled(fn () => ! $this->paketDuzenlenebilirMi())
                    ->afterStateUpdated(fn () => $this->ozetiTazele()),
                SelectColumn::make('zorluk')->label('Zorluk')
                    ->options(EgitimPaketiSorusu::ZORLUKLAR)->placeholder('—')
                    ->disabled(fn () => ! $this->paketDuzenlenebilirMi()),
            ])
            ->filters([
                SelectFilter::make('kullanim')->label('Sınav')->options(EgitimPaketiSorusu::KULLANIMLAR),
                SelectFilter::make('modul')->label('Konu')->options(EgitimPaketiSorusu::KONULAR),
                SelectFilter::make('zorluk')->label('Zorluk')->options(EgitimPaketiSorusu::ZORLUKLAR),
                Filter::make('konusuz')->label('Yalnız konusu girilmemiş')->toggle()
                    ->query(fn (Builder $query) => $query->whereNull('modul')),
            ])
            ->headerActions([
                Action::make('bankadanCek')
                    ->label('Soru Bankasından Pakete Çek')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->color('success')
                    ->visible($duzenlenebilir)
                    ->modalHeading('Merkezi Soru Bankasından Pakete Soru Aktar')
                    ->modalDescription('Yayımlanmış (onaylı) Soru Bankası soruları seçili pakete kopyalanır; pakette zaten bulunan sorular tekrar eklenmez.')
                    ->schema([
                        Select::make('konu')
                            ->label('Konu filtresi (opsiyonel)')
                            ->options(config('isg.soru_bankasi.konular', []))
                            ->placeholder('Tüm konular')
                            ->native(false),
                        Select::make('kullanim')
                            ->label('Hangi sınavda kullanılsın')
                            ->options(EgitimPaketiSorusu::KULLANIMLAR)
                            ->default('ortak')
                            ->required()
                            ->native(false),
                        TextInput::make('adet')
                            ->label('En fazla kaç soru çekilsin')
                            ->numeric()
                            ->minValue(1)
                            ->maxValue(50)
                            ->default(10)
                            ->required(),
                    ])
                    ->action(function (array $data): void {
                        abort_unless($this->paketDuzenlenebilirMi(), 403);

                        $mevcut = $this->paket->sorular()
                            ->pluck('soru')
                            ->map(fn ($s) => mb_strtolower(trim((string) $s), 'UTF-8'))
                            ->flip();

                        $adaylar = SoruBankasiSorusu::query()
                            ->erisilebilir(Filament::auth()->id())
                            ->genelHavuz()
                            ->onayli()
                            ->whereNotNull('dogru_index')
                            ->when(filled($data['konu'] ?? null), fn ($q) => $q->where('konu', $data['konu']))
                            ->inRandomOrder()
                            ->limit(max(1, min(50, (int) ($data['adet'] ?? 10))) * 2)
                            ->get();

                        $hedef = max(1, min(50, (int) ($data['adet'] ?? 10)));
                        $eklenen = 0;

                        foreach ($adaylar as $s) {
                            if ($eklenen >= $hedef) {
                                break;
                            }
                            $anahtar = mb_strtolower(trim((string) $s->soru), 'UTF-8');
                            if (isset($mevcut[$anahtar])) {
                                continue;
                            }
                            $this->paket->sorular()->create([
                                'kullanim' => $data['kullanim'] ?? 'ortak',
                                'zorluk' => in_array($s->zorluk, array_keys(EgitimPaketiSorusu::ZORLUKLAR), true) ? $s->zorluk : null,
                                'soru' => $s->soru,
                                'secenekler' => $s->secenekler,
                                'dogru_index' => (int) $s->dogru_index,
                                'aciklama' => $s->aciklama,
                            ]);
                            $mevcut[$anahtar] = true;
                            $eklenen++;
                        }

                        $this->ozetiTazele();
                        if ($eklenen === 0) {
                            Notification::make()->title('Aktarılacak yeni onaylı soru bulunamadı')->warning()->send();

                            return;
                        }
                        Notification::make()->title($eklenen.' soru Soru Bankasından pakete eklendi')->success()->send();
                    }),
                CreateAction::make()->label('Soru Ekle')->icon('heroicon-o-plus')
                    ->visible($duzenlenebilir)
                    ->schema($this->soruFormu())
                    ->using(function (array $data) {
                        abort_unless($this->paketDuzenlenebilirMi(), 403);

                        return $this->paket->sorular()->create($data);
                    })
                    ->after(fn () => $this->ozetiTazele())
                    ->createAnother(true),
            ])
            ->recordActions([
                EditAction::make()->label('Düzenle')->visible($duzenlenebilir)->schema($this->soruFormu()),
                DeleteAction::make()->label('Sil')->visible($duzenlenebilir)->after(fn () => $this->ozetiTazele()),
            ])
            ->toolbarActions([
                BulkAction::make('konuAta')->label('Konu ata')->icon('heroicon-o-tag')
                    ->visible($duzenlenebilir)
                    ->schema([
                        Select::make('modul')->label('Konu başlığı (Ek-1)')->options(EgitimPaketiSorusu::KONULAR)->required()->native(false),
                    ])
                    ->action(function (\Illuminate\Support\Collection $records, array $data): void {
                        abort_unless($this->paketDuzenlenebilirMi(), 403);
                        $records->each->update(['modul' => $data['modul']]);
                        $this->ozetiTazele();
                        Notification::make()->title($records->count().' soruya konu atandı')->success()->send();
                    })
                    ->deselectRecordsAfterCompletion(),
                DeleteBulkAction::make()->visible($duzenlenebilir)->after(fn () => $this->ozetiTazele()),
            ]);
    }
}
