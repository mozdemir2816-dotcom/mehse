<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\SinirliErisim;
use App\Models\Firma;
use App\Models\ToolboxKonusmasi;
use App\Support\KomutaFirma;
use App\Support\ToolboxKartlari;
use App\Support\UcluSahaPaketi;
use BackedEnum;
use Barryvdh\DomPDF\Facade\Pdf;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\WithFileUploads;
use UnitEnum;

/**
 * Toolbox Konuşması (İş Başı Konuşması) — uzmanın sahada kullandığı hazır kısa
 * güvenlik brifingi metinlerinin kişisel kütüphanesi. Firma bağımsız; Word/PDF/
 * Excel olarak yüklenip listeden indirilir.
 */
class ToolboxKonusmalari extends Page
{
    use SinirliErisim;
    use WithFileUploads;

    protected string $view = 'filament.pages.toolbox-konusmalari';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-megaphone';

    protected static string|UnitEnum|null $navigationGroup = 'Eğitimler';

    /** Menüde gizli — Eğitim Yönetim Merkezi sekme şeridinden açılır (App\Support\SayfaAileleri). */
    protected static bool $shouldRegisterNavigation = false;

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'toolbox-konusmalari';

    protected static ?string $title = 'Toolbox Konuşması';

    protected static ?string $navigationLabel = 'Toolbox Konuşması';

    public string $kartArama = '';

    public string $kartKategori = 'tumu';

    public string $paketArama = '';

    /** @return array<string, array{baslik: string, kategori: string, maddeler: array<int, string>}> */
    #[Computed]
    public function filtrelenmisKartlar(): array
    {
        $ara = mb_strtolower(trim($this->kartArama));

        return collect(ToolboxKartlari::liste())
            ->filter(fn (array $k) => $this->kartKategori === 'tumu' || ($k['kategori'] ?? '') === $this->kartKategori)
            ->filter(fn (array $k) => $ara === '' || str_contains(mb_strtolower($k['baslik'].' '.implode(' ', $k['maddeler'])), $ara))
            ->all();
    }

    /** @return array<string, array{ad: string, egitim_baslik: string, toolbox: string, kategori: string}> */
    #[Computed]
    public function ucluPaketKonulari(): array
    {
        $ara = mb_strtolower(trim($this->paketArama));

        return collect(UcluSahaPaketi::konular())
            ->filter(fn (array $k) => $ara === '' || str_contains(mb_strtolower($k['ad'].' '.$k['kategori']), $ara))
            ->all();
    }

    /** 35 konuluk bütünleşik 3'lü saha paketini (Özel Eğitim + Talimat + ToolBox) tek ZIP indirir. */
    public function ucluPaketIndir(string $anahtar)
    {
        $firmaId = KomutaFirma::oturumdaki();
        $izinli = Filament::auth()->user()?->calismaFirmaIdleri() ?? [];
        $firma = $firmaId && in_array($firmaId, $izinli) ? Firma::find($firmaId) : null;

        return UcluSahaPaketi::zipIndir($anahtar, $firma);
    }

    /** Hazır kartın boş katılım imza föyü (A4 PDF, sahada elle imza için). */
    public function imzaFoyu(string $anahtar)
    {
        $kart = ToolboxKartlari::liste()[$anahtar] ?? null;

        if (! $kart) {
            return null;
        }

        $pdf = Pdf::loadView('pdf.toolbox-imza-foyu', ['kart' => $kart])->setPaper('a4');

        return response()->streamDownload(fn () => print ($pdf->output()), 'toolbox-imza-foyu-'.Str::slug($kart['baslik']).'.pdf');
    }

    /** @return Collection<int, ToolboxKonusmasi> */
    #[Computed]
    public function konusmalar(): Collection
    {
        return ToolboxKonusmasi::query()
            ->where('user_id', Filament::auth()->id())
            ->latest()
            ->get();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('konusmaYukle')
                ->label('Toolbox Konuşması Yükle')
                ->icon('heroicon-o-arrow-up-tray')
                ->color('primary')
                ->modalSubmitActionLabel('Yükle')
                ->schema([
                    Select::make('firma_id')
                        ->label('İlgili İşyeri (opsiyonel)')
                        ->options(fn () => Firma::query()->calismaPortfoyu()->orderBy('unvan')->pluck('unvan', 'id')->all())
                        ->default(fn () => KomutaFirma::oturumdaki())
                        ->searchable()
                        ->nullable()
                        ->helperText('İşyeri seçilirse Yıllık Çalışma Planı Toolbox (Satır 8) yalnız bu işyerinde G olarak işlenir.'),
                    TextInput::make('baslik')->label('Başlık')->required(),
                    FileUpload::make('dosya')
                        ->label('Dosya (Word, PDF veya Excel)')
                        ->disk('public')->directory(fn () => 'toolbox-konusmalari/'.(Filament::auth()->id() ?? 0))
                        ->storeFileNamesIn('dosya_adi_ozgun')
                        ->acceptedFileTypes([
                            'application/pdf',
                            'application/msword',
                            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                            'application/vnd.ms-excel',
                            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                        ])
                        ->maxSize(15360)
                        ->required(),
                    Textarea::make('aciklama')->label('Açıklama (opsiyonel)')->rows(2),
                ])
                ->action(function (array $data): void {
                    $yol = $data['dosya'];

                    // firma_id sütunu 22.12.2026 göçüyle geldi; canlıda göç kurulmadan kayıt hata vermesin.
                    $firmaAlani = \Illuminate\Support\Facades\Schema::hasColumn('toolbox_konusmalari', 'firma_id')
                        ? ['firma_id' => filled($data['firma_id'] ?? null) ? (int) $data['firma_id'] : null]
                        : [];

                    ToolboxKonusmasi::create([
                        'user_id' => Filament::auth()->id(),
                        ...$firmaAlani,
                        'baslik' => $data['baslik'],
                        'dosya_adi' => basename((string) ($data['dosya_adi_ozgun'] ?? basename($yol))),
                        'dosya_yolu' => $yol,
                        'boyut' => Storage::disk('public')->exists($yol) ? Storage::disk('public')->size($yol) : 0,
                        'aciklama' => $data['aciklama'] ?: null,
                    ]);

                    unset($this->konusmalar);
                    Notification::make()->title('Toolbox konuşması yüklendi')->success()->send();
                }),
        ];
    }

    public function konusmaIndir(int $id)
    {
        $konusma = ToolboxKonusmasi::where('user_id', Filament::auth()->id())->find($id);

        if (! $konusma || ! Storage::disk('public')->exists($konusma->dosya_yolu)) {
            Notification::make()->title('Dosya bulunamadı')->danger()->send();

            return null;
        }

        return Storage::disk('public')->download($konusma->dosya_yolu, $konusma->dosya_adi);
    }

    public function konusmaSil(int $id): void
    {
        $konusma = ToolboxKonusmasi::where('user_id', Filament::auth()->id())->find($id);

        if (! $konusma) {
            return;
        }

        if (Storage::disk('public')->exists($konusma->dosya_yolu)) {
            Storage::disk('public')->delete($konusma->dosya_yolu);
        }

        $konusma->delete();
        unset($this->konusmalar);
        Notification::make()->title('Toolbox konuşması silindi')->success()->send();
    }
}
