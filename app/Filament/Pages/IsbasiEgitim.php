<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\KaydetSecenegi;
use App\Filament\Concerns\SinirliErisim;
use App\Filament\Support\ImzaSecenegi;
use App\Models\EgitimSunumu;
use App\Models\Firma;
use App\Models\IsbasiEgitimTutanagi as IsbasiEgitimTutanagiModel;
use App\Support\IsbasiEgitimTutanagiUretici;
use App\Support\SgkIseGirisOkuyucu;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * İşbaşı / Oryantasyon Eğitim Tutanağı — isgpratik 60.jpg. İşe yeni başlayan
 * her çalışan için ayrı, tek sayfalık tutanak.
 */
class IsbasiEgitim extends Page
{
    use KaydetSecenegi;
    use SinirliErisim;

    protected string $view = 'filament.pages.isbasi-egitim';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-identification';

    protected static string|UnitEnum|null $navigationGroup = 'Eğitimler';

    /** Menüde gizli — Eğitim Yönetim Merkezi sekme şeridinden açılır (App\Support\SayfaAileleri). */
    protected static bool $shouldRegisterNavigation = false;

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'isbasi-egitim';

    protected static ?string $title = 'İşbaşı Eğitim Tutanağı';

    protected static ?string $navigationLabel = 'İşbaşı Eğt. Tutanağı';

    #[Url(as: 'firma')]
    public ?int $firmaId = null;

    public ?int $calisanHizliSecId = null;

    public ?string $calisanAdSoyad = null;

    public ?string $calisanTc = null;

    public ?string $calisanGorev = null;

    public bool $tcGizli = false;

    public ?string $egitimTarihi = null;

    public ?int $sureSaat = 2;

    public ?string $egitimYeri = null;

    public ?string $egitimiVeren = null;

    public string $egitimYontemi = 'Uygulamalı';

    public ?string $belgeTarihi = null;

    public bool $iguImzasi = true;

    public bool $isyeriHekimiImzasi = false;

    public ?string $canliImza = null;

    /** @var array<int, string> */
    public array $secilenKonular = [];

    public function mount(): void
    {
        $this->egitimTarihi = now()->toDateString();
        $this->belgeTarihi = now()->toDateString();

        if ($firmaId = request()->integer('firma') ?: \App\Support\KomutaFirma::baslangic($this->firmalar)) {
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
            ->where('user_id', Filament::auth()->id())
            ->orderBy('unvan')
            ->secenekler()
            ->all();
    }

    #[Computed]
    public function firma(): ?Firma
    {
        return $this->firmaId
            ? Firma::where('user_id', Filament::auth()->id())->find($this->firmaId)
            : null;
    }

    #[Computed]
    public function calisanlar(): Collection
    {
        return $this->firma?->calisanlar()->orderBy('ad_soyad')->get() ?? collect();
    }

    #[Computed]
    public function konuKategorileri(): array
    {
        return config('isg.isbasi_egitim.konu_kategorileri');
    }

    #[Computed]
    public function egitimYontemleri(): array
    {
        return config('isg.isbasi_egitim.egitim_yontemleri');
    }

    #[Computed]
    public function toplamMaddeSayisi(): int
    {
        return collect($this->konuKategorileri())->flatten()->count();
    }

    /** @return Collection<int, IsbasiEgitimTutanagiModel> */
    #[Computed]
    public function gecmisTutanaklar(): Collection
    {
        return $this->firma?->isbasiEgitimTutanaklari()->latest()->get() ?? collect();
    }

    public function updatedFirmaId(): void
    {
        \App\Support\KomutaFirma::sec($this->firmaId);
        $this->kayitUnut();

        unset($this->firma, $this->calisanlar, $this->gecmisTutanaklar);
    }

    public function updatedCalisanHizliSecId(): void
    {
        $c = $this->calisanHizliSecId ? $this->calisanlar->firstWhere('id', $this->calisanHizliSecId) : null;

        $this->calisanAdSoyad = $c?->ad_soyad;
        $this->calisanTc = $c?->tc;
        $this->calisanGorev = $c?->gorev;
        unset($this->eslesenSunumlar);
    }

    public function updatedCalisanGorev(): void
    {
        unset($this->eslesenSunumlar);
    }

    /*
    |--------------------------------------------------------------------------
    | İşe özgü eğitim sunumları (kendi arşivim)
    |--------------------------------------------------------------------------
    */

    /** @return Collection<int, EgitimSunumu> */
    #[Computed]
    public function sunumlar(): Collection
    {
        return EgitimSunumu::where('user_id', Filament::auth()->id())->orderBy('gorev')->get();
    }

    /** Seçili/girilen göreve göre eşleşen sunumlar (büyük-küçük harf duyarsız, kısmi eşleşme). */
    #[Computed]
    public function eslesenSunumlar(): Collection
    {
        if (blank($this->calisanGorev)) {
            return collect();
        }

        $aranan = mb_strtolower(trim($this->calisanGorev));

        return $this->sunumlar->filter(fn (EgitimSunumu $s) => str_contains(mb_strtolower($s->gorev), $aranan)
            || str_contains($aranan, mb_strtolower($s->gorev)))->values();
    }

    public function sunumIndir(int $id)
    {
        $sunum = EgitimSunumu::where('user_id', Filament::auth()->id())->find($id);

        if (! $sunum || ! $sunum->dosya_yolu || ! Storage::disk('public')->exists($sunum->dosya_yolu)) {
            Notification::make()->title('Dosya bulunamadı')->danger()->send();

            return null;
        }

        return Storage::disk('public')->download($sunum->dosya_yolu, $sunum->dosya_adi);
    }

    public function sunumSil(int $id): void
    {
        $sunum = EgitimSunumu::where('user_id', Filament::auth()->id())->find($id);

        if ($sunum?->dosya_yolu && Storage::disk('public')->exists($sunum->dosya_yolu)) {
            Storage::disk('public')->delete($sunum->dosya_yolu);
        }

        $sunum?->delete();
        unset($this->sunumlar, $this->eslesenSunumlar);
    }

    /*
    |--------------------------------------------------------------------------
    | Konu seçimi
    |--------------------------------------------------------------------------
    */

    public function konuToggle(string $madde): void
    {
        $this->secilenKonular = in_array($madde, $this->secilenKonular, true)
            ? array_values(array_diff($this->secilenKonular, [$madde]))
            : [...$this->secilenKonular, $madde];
    }

    public function tumKonular(bool $sec): void
    {
        $this->secilenKonular = $sec ? collect($this->konuKategorileri())->flatten()->all() : [];
    }

    /*
    |--------------------------------------------------------------------------
    | Kaydet & PDF
    |--------------------------------------------------------------------------
    */

    private function kaydet(): ?IsbasiEgitimTutanagiModel
    {
        if (! $this->firma || blank($this->calisanAdSoyad)) {
            Notification::make()->title('Firma ve çalışan adı zorunlu')->danger()->send();

            return null;
        }

        if ($this->sureSaat !== null && $this->sureSaat < 2) {
            Notification::make()
                ->title('İşbaşı eğitimi en az 2 saat olmalıdır')
                ->body('Çalışanların İSG Eğitimlerinin Usul ve Esasları Hakkında Yönetmelik m.7 gereği işe başlama eğitimi en az 2 saat ve uygulamalı/yüz yüze verilmelidir.')
                ->danger()
                ->send();

            return null;
        }

        $t = $this->kayitIcin(IsbasiEgitimTutanagiModel::class, [
            'firma_id' => $this->firma->id,
            'calisan_ad_soyad' => $this->calisanAdSoyad,
            'calisan_tc' => $this->calisanTc,
            'tc_gizli' => $this->tcGizli,
            'egitim_tarihi' => $this->egitimTarihi,
            'sure_saat' => $this->sureSaat,
            'egitim_yeri' => $this->egitimYeri,
            'egitimi_veren' => $this->egitimiVeren,
            'egitim_yontemi' => $this->egitimYontemi,
            'belge_tarihi' => $this->belgeTarihi,
            'igu_imzasi' => $this->iguImzasi,
            'isyeri_hekimi_imzasi' => $this->isyeriHekimiImzasi,
            'konular' => $this->secilenKonular,
        ]);
        $t->save();

        // 6331 m.17/1: İşbaşı eğitimi işe giriş tarihinden sonra yapıldıysa uzman uyarılır (kayıt yine de alınır).
        if (filled($this->egitimTarihi)) {
            $calisan = \App\Models\Calisan::query()
                ->where('firma_id', $this->firma->id)
                ->where(function ($q): void {
                    if (filled($this->calisanTc)) {
                        $q->where('tc', trim((string) $this->calisanTc));
                    } else {
                        $q->where('ad_soyad', trim((string) $this->calisanAdSoyad));
                    }
                })
                ->first();

            if ($calisan?->ise_giris && \Illuminate\Support\Carbon::parse($this->egitimTarihi)->gt($calisan->ise_giris)) {
                Notification::make()
                    ->warning()
                    ->title('Gecikmeli İşbaşı Eğitimi Uyarısı (6331 m.17/1)')
                    ->body("Eğitim tarihi (".\Illuminate\Support\Carbon::parse($this->egitimTarihi)->format('d.m.Y')."), çalışanın işe giriş tarihinden ({$calisan->ise_giris->format('d.m.Y')}) sonradır. Mevzuata göre işbaşı eğitimi fiilen işe başlamadan önce verilmelidir.")
                    ->send();
            }
        }

        unset($this->gecmisTutanaklar);

        return $t;
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->kaydetAction(),
            $this->yeniKayitAction(),
            \App\Filament\Support\CanliImzaAksiyonu::make('isbasi_egitim', fn () => $this->firma),
            Action::make('sgkPdfYukle')
                ->label('SGK İşe Giriş PDF\'inden Doldur')
                ->icon('heroicon-o-identification')
                ->color('success')
                ->visible(fn () => $this->firma !== null)
                ->modalHeading('SGK İşe Giriş Bildirgesi PDF\'inden Çalışan Doldur')
                ->modalDescription('e-SGK İşe Giriş Bildirgesi PDF dosyasını yükleyin; çalışan otomatik olarak firmaya kaydedilir ve bu tutanaktaki Ad Soyad, T.C., Görev ve Eğitim Tarihi alanları doldurulur.')
                ->modalSubmitActionLabel('PDF\'ten Aktar')
                ->schema([
                    FileUpload::make('dosya')
                        ->label('SGK İşe Giriş Bildirgesi PDF')
                        ->disk('local')
                        ->directory('sgk-ice-aktarim')
                        ->acceptedFileTypes(['application/pdf'])
                        ->maxSize(15360)
                        ->required(),
                ])
                ->action(function (array $data): void {
                    $yol = Storage::disk('local')->path($data['dosya']);
                    try {
                        $kayitlar = SgkIseGirisOkuyucu::dosyadanCikar($yol);
                    } finally {
                        Storage::disk('local')->delete($data['dosya']);
                    }

                    if (! $kayitlar) {
                        Notification::make()->title('PDF dosyasından çalışan bilgisi okunamadı')->danger()->send();

                        return;
                    }

                    $sonuc = SgkIseGirisOkuyucu::firmayaKaydet($this->firma, $kayitlar);
                    unset($this->calisanlar);

                    $ilk = $sonuc['calisanlar']->first();
                    if ($ilk) {
                        $this->calisanHizliSecId = $ilk->id;
                        $this->calisanAdSoyad = $ilk->ad_soyad;
                        $this->calisanTc = $ilk->tc;
                        $this->calisanGorev = $ilk->gorev;
                        if ($ilk->ise_giris) {
                            $this->egitimTarihi = $ilk->ise_giris->toDateString();
                            $this->belgeTarihi = $ilk->ise_giris->toDateString();
                        }
                        unset($this->eslesenSunumlar);
                    }

                    Notification::make()
                        ->title('SGK İşe Giriş Bildirgesinden çalışan aktarıldı')
                        ->body($ilk?->ad_soyad)
                        ->success()->send();
                }),

            Action::make('sunumYukle')
                ->label('Eğitim Sunumu Yükle')
                ->icon('heroicon-o-presentation-chart-bar')
                ->color('gray')
                ->modalHeading('İşe Özgü Eğitim Sunumu Yükle')
                ->modalDescription('Görev/iş adına göre kaydedilir — o göreve yeni biri başladığında burada önerilir. Firmadan bağımsız, kendi arşivinizdir.')
                ->modalSubmitActionLabel('Yükle')
                ->schema([
                    TextInput::make('gorev')->label('Görev / İş Adı')->required()->helperText('Örn. "Kaynakçı", "Forklift Operatörü"'),
                    TextInput::make('baslik')->label('Sunum Başlığı')->required(),
                    FileUpload::make('dosya')->label('Sunum Dosyası (PowerPoint/PDF)')
                        ->disk('public')
                        ->directory(fn () => 'egitim-sunumlari/'.Filament::auth()->id())
                        ->storeFileNamesIn('dosya_adi')
                        ->acceptedFileTypes([
                            'application/pdf',
                            'application/vnd.ms-powerpoint',
                            'application/vnd.openxmlformats-officedocument.presentationml.presentation',
                        ])
                        ->maxSize(20480)
                        ->required(),
                ])
                ->action(function (array $data): void {
                    EgitimSunumu::create([
                        'user_id' => Filament::auth()->id(),
                        'gorev' => $data['gorev'],
                        'baslik' => $data['baslik'],
                        'dosya_adi' => $data['dosya_adi'] ?: basename($data['dosya']),
                        'dosya_yolu' => $data['dosya'],
                        'boyut' => Storage::disk('public')->exists($data['dosya']) ? Storage::disk('public')->size($data['dosya']) : 0,
                    ]);

                    unset($this->sunumlar, $this->eslesenSunumlar);
                    Notification::make()->title('Eğitim sunumu yüklendi')->success()->send();
                }),

            Action::make('pdf')
                ->label('PDF İndir')
                ->icon('heroicon-o-document-arrow-down')
                ->visible(fn () => $this->firma !== null)
                ->action(function () {
                    $t = $this->kaydet();
                    if ($t) {
                        $this->ciktiAlindi();   // aynı formun diğer çıktıları aynı belgeyi kullanır
                    }

                    return $t ? IsbasiEgitimTutanagiUretici::pdf($t, $this->canliImza) : null;
                }),

            Action::make('katilimFormu')
                ->label('Katılım Formu (Toplu)')
                ->icon('heroicon-o-user-group')
                ->color('gray')
                ->tooltip('Firma çalışanlarının aynı eğitime katılımını tek sayfada imzalatmak için')
                ->visible(fn () => $this->firma !== null)
                ->action(fn () => IsbasiEgitimTutanagiUretici::katilimFormuPdf($this->firma, [
                    ...$this->katilimFormuVerisi(),
                    'katilimcilar' => $this->calisanlar->map(fn ($c) => [
                        'ad_soyad' => $c->ad_soyad,
                        'tc' => $c->tc,
                        'gorev' => $c->gorev,
                    ])->all(),
                ])),

            Action::make('bosTutanak')
                ->label('Boş Tutanak (Elle Doldurulacak)')
                ->icon('heroicon-o-pencil-square')
                ->color('gray')
                ->visible(fn () => $this->firma !== null)
                ->tooltip('Çalışan kaydetmeden, adı / T.C. boş tek kişilik tutanak — seçili konular ve eğitim bilgileriyle')
                ->action(function () {
                    // Kaydedilmez; çalışan alanları kalemle doldurulur.
                    $t = new IsbasiEgitimTutanagiModel([
                        'firma_id' => $this->firma->id,
                        'calisan_ad_soyad' => '.......................................',
                        'calisan_tc' => '...........................',
                        'tc_gizli' => false,
                        'egitim_tarihi' => $this->egitimTarihi ?: null,
                        'sure_saat' => $this->sureSaat,
                        'egitim_yeri' => $this->egitimYeri,
                        'egitimi_veren' => $this->egitimiVeren,
                        'egitim_yontemi' => $this->egitimYontemi,
                        'belge_tarihi' => $this->belgeTarihi ?: null,
                        'igu_imzasi' => $this->iguImzasi,
                        'isyeri_hekimi_imzasi' => $this->isyeriHekimiImzasi,
                        'konular' => $this->secilenKonular,
                    ]);
                    $t->setRelation('firma', $this->firma);

                    return IsbasiEgitimTutanagiUretici::pdf($t);
                }),

            Action::make('bosKatilimFormu')
                ->label('Boş Katılım Formu')
                ->icon('heroicon-o-pencil-square')
                ->color('gray')
                ->tooltip('Firma seçmeden, boş imza satırlarıyla — işyerinde elle doldurup imzalatmak için')
                ->action(fn () => IsbasiEgitimTutanagiUretici::katilimFormuPdf($this->firma, [
                    ...$this->katilimFormuVerisi(),
                    'katilimcilar' => [],
                ])),
        ];
    }

    /** @return array<string, mixed> */
    private function katilimFormuVerisi(): array
    {
        return [
            'egitim_tarihi' => $this->egitimTarihi,
            'sure_saat' => $this->sureSaat,
            'egitim_yeri' => $this->egitimYeri,
            'egitimi_veren' => $this->egitimiVeren,
            'egitim_yontemi' => $this->egitimYontemi,
            'belge_tarihi' => $this->belgeTarihi,
            'igu_imzasi' => $this->iguImzasi,
            'isyeri_hekimi_imzasi' => $this->isyeriHekimiImzasi,
            'konular' => $this->secilenKonular,
        ];
    }

    public function gecmisPdf(int $id)
    {
        $t = $this->firma?->isbasiEgitimTutanaklari()->find($id);

        return $t ? IsbasiEgitimTutanagiUretici::pdf($t) : null;
    }

    public function gecmisSil(int $id): void
    {
        $this->firma?->isbasiEgitimTutanaklari()->find($id)?->delete();
        unset($this->gecmisTutanaklar);
        Notification::make()->title('Kayıt silindi')->success()->send();
    }
}
