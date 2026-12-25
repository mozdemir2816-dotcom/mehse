<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\KaydetSecenegi;
use App\Filament\Concerns\SinirliErisim;
use App\Models\Calisan;
use App\Models\EgitimSinavi as EgitimSinaviModel;
use App\Models\Firma;
use App\Models\SoruBankasiSorusu;
use App\Support\EgitimSinaviUretici;
use App\Support\GeminiSoruUretici;
use App\Support\KomutaFirma;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Eğitim Soruları — isgpratik 69-70.jpg. Sektör + zorluğa göre Gemini ile
 * 10 soruluk çoktan seçmeli sınav üretilir, katılımcı listesine PDF verilir.
 */
class EgitimSorulari extends Page
{
    use KaydetSecenegi;
    use SinirliErisim;

    protected string $view = 'filament.pages.egitim-sorulari';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-question-mark-circle';

    protected static string|UnitEnum|null $navigationGroup = 'Eğitimler';

    /** Menüde gizli — ana sayfasının sekme şeridinden açılır (App\Support\SayfaAileleri). */
    protected static bool $shouldRegisterNavigation = false;

    protected static ?int $navigationSort = 92;

    protected static ?string $slug = 'egitim-sorulari';

    protected static ?string $title = 'Eğitim Soruları';

    protected static ?string $navigationLabel = 'Eğitim Soruları';

    #[Url(as: 'firma')]
    public ?int $firmaId = null;

    public ?string $sektorAnahtari = null;

    public string $zorluk = 'karisik';

    public string $sinavZamani = 'sonra';

    public bool $cevapAnahtariDahil = true;

    /** @var array<int, array{soru: string, secenekler: array<int, string>, dogru_index: int}> */
    public array $sorular = [];

    // manuel soru ekleme
    public ?string $yeniSoruMetni = null;

    /** @var array<int, string> */
    public array $yeniSecenekler = ['', '', '', ''];

    public int $yeniDogruIndex = 0;

    // katılımcı ekleme
    public ?string $yeniKatilimciAd = null;

    public ?string $yeniKatilimciTc = null;

    public ?string $yeniSinavTarihi = null;

    /** @var array<int, array{ad_soyad: string, tc: ?string, sinav_tarihi: ?string}> */
    public array $katilimcilar = [];

    public function mount(): void
    {
        $this->yeniSinavTarihi = now()->toDateString();

        if ($firmaId = request()->integer('firma') ?: KomutaFirma::baslangic($this->firmalar)) {
            $this->firmaId = $firmaId;
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Hesaplanan veriler
    |--------------------------------------------------------------------------
    */

    #[Computed]
    public function firmalar(): array
    {
        return Firma::query()
            ->calismaPortfoyu()
            ->orderBy('unvan')
            ->secenekler()
            ->all();
    }

    #[Computed]
    public function firma(): ?Firma
    {
        return $this->firmaId
            ? Firma::calismaPortfoyu()->find($this->firmaId)
            : null;
    }

    /** @return Collection<int, Calisan> */
    #[Computed]
    public function calisanlar(): Collection
    {
        return $this->firma?->calisanlar()->orderBy('ad_soyad')->get() ?? collect();
    }

    #[Computed]
    public function sektorler(): array
    {
        return ['' => 'Genel'] + collect(config('isg.risk_ai.sektorler'))->map(fn ($s) => $s['ad'])->all();
    }

    #[Computed]
    public function zorluklar(): array
    {
        return config('isg.egitim_sorulari.zorluklar');
    }

    #[Computed]
    public function zamanlar(): array
    {
        return config('isg.egitim_sorulari.zamanlar');
    }

    #[Computed]
    public function aiAktif(): bool
    {
        return GeminiSoruUretici::aktifMi();
    }

    /** @return Collection<int, EgitimSinaviModel> */
    #[Computed]
    public function gecmisSinavlar(): Collection
    {
        return $this->firma?->egitimSinavlari()->latest()->get() ?? collect();
    }

    public function updatedFirmaId(): void
    {
        KomutaFirma::sec($this->firmaId);
        $this->kayitUnut();

        unset($this->firma, $this->calisanlar, $this->gecmisSinavlar, $this->bankaSayisi, $this->firmaOzelSoruSayisi);
    }

    /*
    |--------------------------------------------------------------------------
    | Soru üretimi & yönetimi
    |--------------------------------------------------------------------------
    */

    public function aiIleUret(): void
    {
        $sektorAdi = $this->sektorAnahtari ? config('isg.risk_ai.sektorler.'.$this->sektorAnahtari.'.ad') : 'Genel';
        $zorlukEtiketi = $this->zorluklar()[$this->zorluk] ?? 'Karışık';

        $sorular = GeminiSoruUretici::uret($sektorAdi, $zorlukEtiketi);

        if (! $sorular) {
            Notification::make()->title('Soru üretilemedi')->body('AI servisi yanıt vermedi veya devre dışı; elle soru ekleyebilirsiniz.')->warning()->send();

            return;
        }

        $this->sorular = array_map(fn ($s) => [
            'soru' => $s['soru'],
            'secenekler' => $s['secenekler'],
            'dogru_index' => $s['dogru_index'],
        ], $sorular);

        Notification::make()->title(count($sorular).' soru üretildi')->success()->send();
    }

    /** Onaylı soru bankasından, seçilen firma + sektöre uygun toplam soru sayısı. */
    #[Computed]
    public function bankaSayisi(): int
    {
        return SoruBankasiSorusu::query()
            ->erisilebilir(Filament::auth()->id())
            ->onayli()
            ->kapsamaUygun($this->sektorAnahtari, $this->firma?->nace_kodu, $this->firma?->id)
            ->count();
    }

    /** Seçili firmaya özel onaylı soru sayısı. */
    #[Computed]
    public function firmaOzelSoruSayisi(): int
    {
        if (! $this->firma) {
            return 0;
        }

        return SoruBankasiSorusu::query()
            ->erisilebilir(Filament::auth()->id())
            ->onayli()
            ->firmayaOzel($this->firma->id)
            ->count();
    }

    public function bankadanEkle(?string $konu, int $adet, bool $sadeceFirmayaOzel = false): void
    {
        $sorgu = SoruBankasiSorusu::query()
            ->erisilebilir(Filament::auth()->id())
            ->onayli();

        if ($sadeceFirmayaOzel && $this->firma) {
            $sorgu->firmayaOzel($this->firma->id);
        } else {
            $sorgu->kapsamaUygun($this->sektorAnahtari, $this->firma?->nace_kodu, $this->firma?->id);
        }

        $sorular = $sorgu
            ->when($konu, fn ($q) => $q->where('konu', $konu))
            ->inRandomOrder()
            ->limit(max(1, min(50, $adet)))
            ->get();

        if ($sorular->isEmpty()) {
            Notification::make()->title('Bankada uygun soru bulunamadı')->body('Soru Bankası sayfasından bu firma/sektör için onaylı soru ekleyin.')->warning()->send();

            return;
        }

        $mevcut = collect($this->sorular)
            ->map(fn ($s) => mb_strtolower(trim((string) ($s['soru'] ?? '')), 'UTF-8'))
            ->flip();

        $eklenen = 0;
        foreach ($sorular as $s) {
            $anahtar = mb_strtolower(trim((string) $s->soru), 'UTF-8');
            if (isset($mevcut[$anahtar])) {
                continue;
            }
            $this->sorular[] = ['soru' => $s->soru, 'secenekler' => $s->secenekler, 'dogru_index' => $s->dogru_index];
            $mevcut[$anahtar] = true;
            $eklenen++;
        }

        Notification::make()
            ->title($eklenen > 0 ? $eklenen.' soru bankadan eklendi' : 'Seçilen sorular zaten sınav listesinde mevcut')
            ->color($eklenen > 0 ? 'success' : 'info')
            ->send();
    }

    /** Seçili firmanın tüm onaylı özel sorularını tek tıkla sınav listesine ekler. */
    public function firmayaOzelSorulariEkle(): void
    {
        if (! $this->firma) {
            Notification::make()->title('Önce firma seçin')->warning()->send();

            return;
        }

        $this->bankadanEkle(null, 50, true);
    }

    public function soruEkle(): void
    {
        $secenekler = array_values(array_filter($this->yeniSecenekler, fn ($s) => filled($s)));

        if (blank($this->yeniSoruMetni) || count($secenekler) !== 4) {
            Notification::make()->title('Soru metni ve 4 şık gerekli')->danger()->send();

            return;
        }

        $this->sorular[] = [
            'soru' => $this->yeniSoruMetni,
            'secenekler' => $secenekler,
            'dogru_index' => $this->yeniDogruIndex,
        ];

        $this->reset('yeniSoruMetni', 'yeniSecenekler', 'yeniDogruIndex');
        $this->yeniSecenekler = ['', '', '', ''];
    }

    public function soruSil(int $index): void
    {
        unset($this->sorular[$index]);
        $this->sorular = array_values($this->sorular);
    }

    public function sifirla(): void
    {
        $this->sorular = [];
    }

    /** Ekrandaki soruları merkezi Soru Bankasına taslak olarak kaydeder (aynı metinleri atlar). */
    public function bankayaKaydet(): void
    {
        $this->bankayaKaydetIc(false);
    }

    /** Ekrandaki soruları seçili firmaya özel ve doğrudan onaylı olarak Soru Bankasına kaydeder. */
    public function firmayaOzelBankayaKaydet(): void
    {
        if (! $this->firma) {
            Notification::make()->title('Önce firma seçin')->warning()->send();

            return;
        }

        $this->bankayaKaydetIc(true);
    }

    private function bankayaKaydetIc(bool $firmayaOzel): void
    {
        if (! $this->sorular) {
            Notification::make()->title('Kaydedilecek soru yok')->warning()->send();

            return;
        }

        $userId = Filament::auth()->id();
        $firmaId = $firmayaOzel ? $this->firma?->id : null;
        $mevcut = SoruBankasiSorusu::query()
            ->where('user_id', $userId)
            ->when($firmaId !== null, fn ($q) => $q->where('firma_id', $firmaId), fn ($q) => $q->whereNull('firma_id'))
            ->pluck('soru')
            ->map(fn ($s) => mb_strtolower(trim((string) $s), 'UTF-8'))
            ->flip();

        $zorluk = in_array($this->zorluk, ['kolay', 'orta', 'zor'], true) ? $this->zorluk : 'orta';
        $eklenen = 0;

        foreach ($this->sorular as $s) {
            $metin = trim((string) ($s['soru'] ?? ''));
            $anahtar = mb_strtolower($metin, 'UTF-8');

            if ($metin === '' || isset($mevcut[$anahtar])) {
                continue;
            }

            SoruBankasiSorusu::create([
                'user_id' => $userId,
                'firma_id' => $firmaId,
                'soru' => $metin,
                'secenekler' => array_values($s['secenekler'] ?? []),
                'dogru_index' => (int) ($s['dogru_index'] ?? 0),
                'sektor_anahtari' => $firmayaOzel ? null : ($this->sektorAnahtari ?: null),
                'nace_onekleri' => $firmayaOzel ? null : ($this->firma?->nace_kodu ? ','.$this->firma->nace_kodu.',' : null),
                'konu' => 'genel_isg',
                'zorluk' => $zorluk,
                'durum' => $firmayaOzel ? 'onaylandi' : 'taslak',
                'onaylayan' => $firmayaOzel ? Filament::auth()->user()?->name : null,
                'onay_tarihi' => $firmayaOzel ? now() : null,
                'uretim_kaynagi' => 'manuel',
            ]);
            $mevcut[$anahtar] = true;
            $eklenen++;
        }

        unset($this->bankaSayisi, $this->firmaOzelSoruSayisi);

        if ($eklenen === 0) {
            Notification::make()->title($firmayaOzel ? 'Tüm sorular bu firmanın özel havuzunda zaten mevcut' : 'Tüm sorular zaten Soru Bankasında mevcut')->info()->send();

            return;
        }

        Notification::make()
            ->title($firmayaOzel
                ? $eklenen.' soru bu firmaya özel onaylı olarak kaydedildi'
                : $eklenen.' soru Soru Bankasına taslak olarak kaydedildi')
            ->body($firmayaOzel
                ? 'Sadece bu firmanın sınavlarında hemen kullanılabilir.'
                : 'Soru Bankası sekmesinden inceleyip yayımlayabilirsiniz.')
            ->success()
            ->send();
    }

    /*
    |--------------------------------------------------------------------------
    | Katılımcılar
    |--------------------------------------------------------------------------
    */

    public function katilimciHizliEkle(int $calisanId): void
    {
        $c = $this->calisanlar->firstWhere('id', $calisanId);

        if ($c) {
            $this->katilimcilar[] = ['ad_soyad' => $c->ad_soyad, 'tc' => $c->tc, 'sinav_tarihi' => $this->yeniSinavTarihi];
        }
    }

    public function katilimciEkle(): void
    {
        if (blank($this->yeniKatilimciAd)) {
            return;
        }

        $this->katilimcilar[] = [
            'ad_soyad' => $this->yeniKatilimciAd,
            'tc' => $this->yeniKatilimciTc,
            'sinav_tarihi' => $this->yeniSinavTarihi,
        ];

        $this->reset('yeniKatilimciAd', 'yeniKatilimciTc');
    }

    public function katilimciSil(int $index): void
    {
        unset($this->katilimcilar[$index]);
        $this->katilimcilar = array_values($this->katilimcilar);
    }

    /*
    |--------------------------------------------------------------------------
    | Kaydet & PDF
    |--------------------------------------------------------------------------
    */

    private function kaydet(): ?EgitimSinaviModel
    {
        if (! $this->firma) {
            Notification::make()->title('Önce firma seçin')->danger()->send();

            return null;
        }

        if (! $this->sorular) {
            Notification::make()->title('Soru eklenmedi')->danger()->send();

            return null;
        }

        $sinav = $this->kayitIcin(EgitimSinaviModel::class, [
            'firma_id' => $this->firma->id,
            'sektor_anahtari' => $this->sektorAnahtari ?: null,
            'zorluk' => $this->zorluk,
            'sinav_zamani' => $this->sinavZamani,
            'cevap_anahtari_dahil' => $this->cevapAnahtariDahil,
            'sorular' => $this->sorular,
            'katilimcilar' => $this->katilimcilar,
        ]);
        $sinav->save();

        unset($this->gecmisSinavlar);

        return $sinav;
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->kaydetAction(),
            $this->yeniKayitAction(),
            Action::make('bankadanCek')
                ->label('Soru Bankasından Ekle')
                ->icon('heroicon-o-rectangle-stack')
                ->color('gray')
                ->modalDescription(fn () => 'Seçili firma ve sektöre uygun onaylı sorulardan çekilir. Havuzda uygun soru: '.$this->bankaSayisi().($this->firmaOzelSoruSayisi() > 0 ? ' (bu firmaya özel: '.$this->firmaOzelSoruSayisi().')' : ''))
                ->schema([
                    Toggle::make('sadece_firmaya_ozel')
                        ->label(fn () => 'Yalnızca bu firmaya özel soruları getir ('.$this->firmaOzelSoruSayisi().' soru)')
                        ->default(false)
                        ->visible(fn () => $this->firma !== null && $this->firmaOzelSoruSayisi() > 0),
                    Select::make('konu')
                        ->label('Konu (opsiyonel)')
                        ->options(config('isg.soru_bankasi.konular'))
                        ->placeholder('Tüm konular'),
                    TextInput::make('adet')
                        ->label('Soru sayısı')
                        ->numeric()->default(10)->minValue(1)->maxValue(50),
                ])
                ->action(fn (array $data) => $this->bankadanEkle($data['konu'] ?? null, (int) ($data['adet'] ?? 10), (bool) ($data['sadece_firmaya_ozel'] ?? false))),

            Action::make('pdf')
                ->label('PDF İndir (Kaydet)')
                ->icon('heroicon-o-document-arrow-down')
                ->visible(fn () => $this->firma !== null)
                ->action(function () {
                    $sinav = $this->kaydet();
                    if ($sinav) {
                        $this->ciktiAlindi();   // aynı formun diğer çıktıları aynı belgeyi kullanır
                    }

                    return $sinav ? EgitimSinaviUretici::pdf($sinav) : null;
                }),
        ];
    }

    public function gecmisPdf(int $id)
    {
        $sinav = $this->firma?->egitimSinavlari()->find($id);

        return $sinav ? EgitimSinaviUretici::pdf($sinav) : null;
    }

    public function gecmisSil(int $id): void
    {
        $this->firma?->egitimSinavlari()->find($id)?->delete();
        unset($this->gecmisSinavlar);
        Notification::make()->title('Kayıt silindi')->success()->send();
    }
}
