<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\SinirliErisim;
use App\Models\Calisan;
use App\Models\Firma;
use App\Models\ToolboxKonusmasi;
use App\Models\ToolboxOturumu;
use App\Support\KomutaFirma;
use App\Support\ToolboxKartlari;
use App\Support\ToolboxOturumUretici;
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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\WithFileUploads;
use Symfony\Component\HttpFoundation\StreamedResponse;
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

    // --- Saha Oturumu & Dijital Yoklama ---
    #[Url(as: 'firma')]
    public ?int $firmaId = null;

    public ?int $duzenlenenOturumId = null;

    public string $sablonAnahtari = '';

    public string $oturumBaslik = '';

    public string $oturumKategori = 'insaat';

    public string $oturumTarih = '';

    public string $oturumSaat = '08:30';

    public string $oturumCalismaAlani = '';

    public string $oturumEgitici = '';

    public int $oturumSureDk = 5;

    public string $oturumDurum = 'tamamlandi';

    public string $oturumOzetNotlar = '';

    /** @var array<int, string> */
    public array $oturumMaddeler = [];

    /** @var array<int, string> */
    public array $oturumSorular = [];

    /** @var array<int, array{calisan_id: ?int, ad_soyad: string, gorev: string, katildi: bool, dijital_onay: bool}> */
    public array $katilimciSatirlari = [];

    public string $manuelAdSoyad = '';

    public string $manuelGorev = '';

    public $oturumFoto = null;

    public ?string $mevcutFotoYolu = null;

    public function mount(): void
    {
        $this->oturumTarih = now()->toDateString();
        $this->oturumEgitici = (string) (Filament::auth()->user()?->name ?? '');
        if (! $this->firmaId && ($firmaId = KomutaFirma::baslangic($this->firmalar))) {
            $this->firmaId = $firmaId;
        }
    }

    public function updatedFirmaId(): void
    {
        KomutaFirma::sec($this->firmaId);
        $this->yeniOturumHazirla();
        unset($this->firma, $this->firmaCalisanlari, $this->oturumlar);
    }

    #[Computed]
    public function firmalar(): array
    {
        return Firma::query()->calismaPortfoyu()->where('aktif', true)->orderBy('unvan')->secenekler()->all();
    }

    #[Computed]
    public function firma(): ?Firma
    {
        return $this->firmaId && array_key_exists($this->firmaId, $this->firmalar)
            ? Firma::find($this->firmaId)
            : null;
    }

    /** @return Collection<int, Calisan> */
    #[Computed]
    public function firmaCalisanlari(): Collection
    {
        return $this->firma
            ? Calisan::query()->where('firma_id', $this->firma->id)->where('aktif', true)->orderBy('ad_soyad')->get(['id', 'ad_soyad', 'gorev'])
            : collect();
    }

    /** @return Collection<int, ToolboxOturumu> */
    #[Computed]
    public function oturumlar(): Collection
    {
        if (! $this->firma || ! Schema::hasTable('toolbox_oturumlari')) {
            return collect();
        }

        return ToolboxOturumu::query()
            ->where('firma_id', $this->firma->id)
            ->withCount(['katilimcilar as katilan_sayisi' => fn ($q) => $q->where('katildi', true)])
            ->latest('tarih')
            ->latest('id')
            ->limit(30)
            ->get();
    }

    public function sablonSec(string $anahtar): void
    {
        $kart = ToolboxKartlari::liste()[$anahtar] ?? null;
        if (! $kart) {
            return;
        }

        $this->sablonAnahtari = $anahtar;
        $this->oturumBaslik = $kart['baslik'];
        $this->oturumKategori = $kart['kategori'];
        $this->oturumSureDk = 5;
        $this->oturumMaddeler = array_values($kart['maddeler']);
        $this->oturumSorular = ToolboxKartlari::sorular($anahtar);

        Notification::make()
            ->title('Toolbox şablonu oturuma yüklendi')
            ->body($kart['baslik'])
            ->info()
            ->send();
    }

    public function tumCalisanlariEkle(): void
    {
        if (! $this->firma) {
            Notification::make()->title('Önce bir firma seçin')->warning()->send();

            return;
        }

        $mevcutIdler = collect($this->katilimciSatirlari)->pluck('calisan_id')->filter()->map(fn ($id) => (int) $id)->all();
        $eklenen = 0;

        foreach ($this->firmaCalisanlari as $c) {
            if (in_array((int) $c->id, $mevcutIdler, true)) {
                continue;
            }
            $this->katilimciSatirlari[] = [
                'calisan_id' => (int) $c->id,
                'ad_soyad' => (string) $c->ad_soyad,
                'gorev' => (string) ($c->gorev ?? ''),
                'katildi' => true,
                'dijital_onay' => true,
            ];
            $eklenen++;
        }

        Notification::make()
            ->title($eklenen > 0 ? "{$eklenen} aktif çalışan yoklamaya eklendi" : 'Tüm aktif çalışanlar zaten listede')
            ->success()
            ->send();
    }

    public function calisanToggle(int $calisanId): void
    {
        $idx = collect($this->katilimciSatirlari)->search(fn (array $s) => (int) ($s['calisan_id'] ?? 0) === $calisanId);
        if ($idx !== false) {
            unset($this->katilimciSatirlari[$idx]);
            $this->katilimciSatirlari = array_values($this->katilimciSatirlari);

            return;
        }

        $c = $this->firmaCalisanlari->firstWhere('id', $calisanId);
        if (! $c) {
            return;
        }

        $this->katilimciSatirlari[] = [
            'calisan_id' => (int) $c->id,
            'ad_soyad' => (string) $c->ad_soyad,
            'gorev' => (string) ($c->gorev ?? ''),
            'katildi' => true,
            'dijital_onay' => true,
        ];
    }

    public function manuelKatilimciEkle(): void
    {
        $ad = trim($this->manuelAdSoyad);
        if ($ad === '') {
            return;
        }

        $this->katilimciSatirlari[] = [
            'calisan_id' => null,
            'ad_soyad' => $ad,
            'gorev' => trim($this->manuelGorev) ?: 'Taşeron / Saha Personeli',
            'katildi' => true,
            'dijital_onay' => true,
        ];
        $this->manuelAdSoyad = '';
        $this->manuelGorev = '';
    }

    public function katilimciSil(int $index): void
    {
        unset($this->katilimciSatirlari[$index]);
        $this->katilimciSatirlari = array_values($this->katilimciSatirlari);
    }

    public function yeniOturumHazirla(): void
    {
        $this->duzenlenenOturumId = null;
        $this->sablonAnahtari = '';
        $this->oturumBaslik = '';
        $this->oturumKategori = 'insaat';
        $this->oturumTarih = now()->toDateString();
        $this->oturumSaat = '08:30';
        $this->oturumCalismaAlani = '';
        $this->oturumEgitici = (string) (Filament::auth()->user()?->name ?? '');
        $this->oturumSureDk = 5;
        $this->oturumDurum = 'tamamlandi';
        $this->oturumOzetNotlar = '';
        $this->oturumMaddeler = [];
        $this->oturumSorular = [];
        $this->katilimciSatirlari = [];
        $this->oturumFoto = null;
        $this->mevcutFotoYolu = null;
    }

    public function oturumKaydet(): ?ToolboxOturumu
    {
        if (! $this->firma || ! Schema::hasTable('toolbox_oturumlari')) {
            Notification::make()->title('Önce bir firma seçin')->danger()->send();

            return null;
        }

        $baslik = trim($this->oturumBaslik);
        if ($baslik === '') {
            Notification::make()->title('Konuşma başlığı zorunludur')->danger()->send();

            return null;
        }

        $fotoYolu = $this->mevcutFotoYolu;
        if ($this->oturumFoto) {
            $this->validate([
                'oturumFoto' => ['file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            ]);
            $fotoYolu = $this->oturumFoto->store('toolbox-fotograflari/'.$this->firma->id, 'public');
        }

        $oturum = DB::transaction(function () use ($baslik, $fotoYolu): ToolboxOturumu {
            $mevcut = $this->duzenlenenOturumId
                ? ToolboxOturumu::query()->where('firma_id', $this->firma->id)->findOrFail($this->duzenlenenOturumId)
                : new ToolboxOturumu(['firma_id' => $this->firma->id, 'olusturan_id' => Filament::auth()->id()]);

            $mevcut->fill([
                'sablon_anahtari' => $this->sablonAnahtari ?: null,
                'baslik' => $baslik,
                'kategori' => $this->oturumKategori ?: 'genel',
                'tarih' => $this->oturumTarih ?: now()->toDateString(),
                'saat' => trim($this->oturumSaat) ?: null,
                'calisma_alani' => trim($this->oturumCalismaAlani) ?: null,
                'egitimi_veren_ad_soyad' => trim($this->oturumEgitici) ?: (string) (Filament::auth()->user()?->name ?: 'İSG Uzmanı'),
                'sure_dk' => max(1, min(120, $this->oturumSureDk)),
                'konusma_maddeleri' => array_values(array_filter(array_map('trim', $this->oturumMaddeler))),
                'sorulacak_sorular' => array_values(array_filter(array_map('trim', $this->oturumSorular))),
                'ozet_notlar' => trim($this->oturumOzetNotlar) ?: null,
                'durum' => in_array($this->oturumDurum, ['taslak', 'tamamlandi'], true) ? $this->oturumDurum : 'tamamlandi',
                'foto_yolu' => $fotoYolu,
            ])->save();

            $mevcut->katilimcilar()->delete();
            $firmaCalisanIdleri = $this->firmaCalisanlari->pluck('id')->map(fn ($id) => (int) $id)->all();

            foreach ($this->katilimciSatirlari as $k) {
                $ad = trim((string) ($k['ad_soyad'] ?? ''));
                if ($ad === '') {
                    continue;
                }
                $cId = filled($k['calisan_id'] ?? null) && in_array((int) $k['calisan_id'], $firmaCalisanIdleri, true)
                    ? (int) $k['calisan_id']
                    : null;

                $mevcut->katilimcilar()->create([
                    'calisan_id' => $cId,
                    'ad_soyad' => $ad,
                    'gorev' => trim((string) ($k['gorev'] ?? '')) ?: null,
                    'katildi' => (bool) ($k['katildi'] ?? true),
                    'imza_data' => ! empty($k['dijital_onay']) ? ('Dijital Onay · '.now()->format('d.m.Y H:i')) : null,
                ]);
            }

            return $mevcut->fresh(['firma', 'katilimcilar']);
        });

        $this->duzenlenenOturumId = $oturum->id;
        $this->mevcutFotoYolu = $oturum->foto_yolu;
        $this->oturumFoto = null;
        unset($this->oturumlar);

        Notification::make()
            ->title('Toolbox oturumu kaydedildi')
            ->body($oturum->baslik.' · '.$oturum->katilimcilar->where('katildi', true)->count().' katılımcı')
            ->success()
            ->send();

        return $oturum;
    }

    public function oturumYukle(int $oturumId): void
    {
        if (! $this->firma || ! Schema::hasTable('toolbox_oturumlari')) {
            return;
        }

        $o = ToolboxOturumu::query()
            ->where('firma_id', $this->firma->id)
            ->with('katilimcilar')
            ->findOrFail($oturumId);

        $this->duzenlenenOturumId = $o->id;
        $this->sablonAnahtari = (string) ($o->sablon_anahtari ?? '');
        $this->oturumBaslik = $o->baslik;
        $this->oturumKategori = $o->kategori;
        $this->oturumTarih = $o->tarih?->toDateString() ?? now()->toDateString();
        $this->oturumSaat = (string) ($o->saat ?? '08:30');
        $this->oturumCalismaAlani = (string) ($o->calisma_alani ?? '');
        $this->oturumEgitici = $o->egitimi_veren_ad_soyad;
        $this->oturumSureDk = (int) $o->sure_dk;
        $this->oturumDurum = $o->durum;
        $this->oturumOzetNotlar = (string) ($o->ozet_notlar ?? '');
        $this->oturumMaddeler = (array) ($o->konusma_maddeleri ?? []);
        $this->oturumSorular = (array) ($o->sorulacak_sorular ?? []);
        $this->mevcutFotoYolu = $o->foto_yolu;
        $this->oturumFoto = null;

        $this->katilimciSatirlari = $o->katilimcilar->map(fn ($k) => [
            'calisan_id' => $k->calisan_id,
            'ad_soyad' => $k->ad_soyad,
            'gorev' => (string) ($k->gorev ?? ''),
            'katildi' => (bool) $k->katildi,
            'dijital_onay' => filled($k->imza_data),
        ])->values()->all();
    }

    public function oturumSil(int $oturumId): void
    {
        if (! $this->firma || ! Schema::hasTable('toolbox_oturumlari')) {
            return;
        }

        $o = ToolboxOturumu::query()->where('firma_id', $this->firma->id)->findOrFail($oturumId);
        $o->delete();
        if ($this->duzenlenenOturumId === $oturumId) {
            $this->yeniOturumHazirla();
        }
        unset($this->oturumlar);
        Notification::make()->title('Toolbox oturumu arşivlendi')->success()->send();
    }

    public function oturumPdfIndir(?int $oturumId = null): ?StreamedResponse
    {
        if (! $this->firma || ! Schema::hasTable('toolbox_oturumlari')) {
            return null;
        }

        $o = $oturumId
            ? ToolboxOturumu::query()->where('firma_id', $this->firma->id)->findOrFail($oturumId)
            : $this->oturumKaydet();

        return $o ? ToolboxOturumUretici::pdf($o) : null;
    }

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
