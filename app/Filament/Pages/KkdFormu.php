<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\KaydetSecenegi;
use App\Filament\Concerns\SinirliErisim;
use App\Models\Calisan;
use App\Models\Firma;
use App\Models\KkdMatrisi;
use App\Models\KkdZimmetFormu as KkdZimmetFormuModel;
use App\Support\KkdZimmetFormuSenkron;
use App\Support\KkdZimmetFormuUretici;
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
 * KKD Zimmet Formu — isgpratik 71-75.jpg. Çoklu çalışan × çoklu KKD seçimi
 * (6 kategori) → her çalışan için ayrı teslim tutanağı sayfası.
 */
class KkdFormu extends Page
{
    use KaydetSecenegi;
    use SinirliErisim;

    protected string $view = 'filament.pages.kkd-formu';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-shield-check';

    protected static string|UnitEnum|null $navigationGroup = 'Saha Dışı Kayıtlar';

    /** Menüde gizli — ana sayfasının sekme şeridinden açılır (App\Support\SayfaAileleri). */
    protected static bool $shouldRegisterNavigation = false;

    protected static ?int $navigationSort = 90;

    protected static ?string $slug = 'kkd-formu';

    protected static ?string $title = 'KKD Zimmet Formu';

    protected static ?string $navigationLabel = 'KKD Formu';

    #[Url(as: 'firma')]
    public ?int $firmaId = null;

    public ?string $teslimTarihi = null;

    public ?string $periyodikKontrolTarihi = null;

    public ?string $teslimEden = null;

    public ?string $canliImza = null;

    public bool $tcGizli = false;

    /** @var array<int, int> */
    public array $secilenCalisanIdler = [];

    public ?string $manuelAdSoyad = null;

    public ?string $manuelTc = null;

    public ?string $manuelDepartman = null;

    /** @var array<int, array{ad_soyad: string, tc: ?string, departman: ?string}> */
    public array $manuelCalisanlar = [];

    /** @var array<int, string> "kategori|ad" biçiminde seçilen KKD anahtarları */
    public array $secilenKkdler = [];

    public ?string $secilenIsKalemi = null;

    /**
     * KKD Seçim Matrisi'nden ("bu iş kalemine bu KKD'ler zorunlu" — firma
     * bazlı) doldurulan satırlar. secilenKkdler'daki sabit katalogdan ayrı
     * tutulur çünkü kkdleriTopla() o listeyi config('isg.kkd.kategoriler')
     * katalogundan arayarak çözer — matris hücreleri serbest metin
     * olduğundan (ör. "S3", "Sıçrama riski") o aramaya uymaz.
     *
     * @var array<int, array{ad: string, standart: string, kategori: string}>
     */
    public array $matristenGelenKkdler = [];

    public function mount(): void
    {
        $this->teslimTarihi = now()->toDateString();

        if ($firmaId = request()->integer('firma') ?: \App\Support\KomutaFirma::baslangic($this->firmalar)) {
            $this->firmaId = $firmaId;

            if ($isKalemi = trim((string) request()->query('is_kalemi', ''))) {
                $this->secilenIsKalemi = $isKalemi;
                $this->isKalemindenDoldur();
            }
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
        return Firma::calismaPortfoyu()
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
    public function kategoriler(): array
    {
        return config('isg.kkd.kategoriler');
    }

    /**
     * Firmanın KKD Seçim Matrisi'ndeki iş kalemi satırları — "İş Kalemine
     * Göre Doldur" seçicisi için ad listesi.
     *
     * @return array<int, string>
     */
    #[Computed]
    public function isKalemleri(): array
    {
        if (! $this->firma) {
            return [];
        }

        return collect(KkdMatrisi::firmaIcin($this->firma)->satirlar ?? [])
            ->pluck('is_kalemi')
            ->filter()
            ->values()
            ->all();
    }

    /** @return Collection<int, KkdZimmetFormuModel> */
    #[Computed]
    public function gecmisFormlar(): Collection
    {
        return $this->firma?->kkdZimmetFormlari()->latest()->get() ?? collect();
    }

    public function updatedFirmaId(): void
    {
        \App\Support\KomutaFirma::sec($this->firmaId);
        $this->kayitUnut();

        unset($this->firma, $this->calisanlar, $this->gecmisFormlar, $this->isKalemleri);
        $this->secilenCalisanIdler = [];
        $this->matristenGelenKkdler = [];
        $this->secilenIsKalemi = null;
    }

    /*
    |--------------------------------------------------------------------------
    | Çalışan seçimi
    |--------------------------------------------------------------------------
    */

    private function pasifCalisanUyar(): void
    {
        Notification::make()->title('Pasif çalışana KKD zimmetlenemez')
            ->body('Çalışan işten ayrılmış / pasif görünüyor. Üzerindeki KKD\'leri KKD Takip ekranından iade alın.')
            ->danger()->send();
    }

    private function pasifSeciliMi(): bool
    {
        return $this->calisanlar->whereIn('id', $this->secilenCalisanIdler)->where('aktif', false)->isNotEmpty();
    }

    public function calisanToggle(int $id): void
    {
        if (! in_array($id, $this->secilenCalisanIdler, true) && $this->calisanlar->where('id', $id)->where('aktif', false)->isNotEmpty()) {
            $this->pasifCalisanUyar();

            return;
        }

        $this->secilenCalisanIdler = in_array($id, $this->secilenCalisanIdler, true)
            ? array_values(array_diff($this->secilenCalisanIdler, [$id]))
            : [...$this->secilenCalisanIdler, $id];
    }

    public function tumCalisanlariSec(): void
    {
        $this->secilenCalisanIdler = $this->calisanlar->where('aktif', true)->pluck('id')->values()->all();
    }

    public function manuelCalisanEkle(): void
    {
        if (blank($this->manuelAdSoyad)) {
            return;
        }

        $this->manuelCalisanlar[] = [
            'ad_soyad' => $this->manuelAdSoyad,
            'tc' => $this->manuelTc,
            'departman' => $this->manuelDepartman,
        ];

        $this->reset('manuelAdSoyad', 'manuelTc', 'manuelDepartman');
    }

    public function manuelCalisanSil(int $index): void
    {
        unset($this->manuelCalisanlar[$index]);
        $this->manuelCalisanlar = array_values($this->manuelCalisanlar);
    }

    /*
    |--------------------------------------------------------------------------
    | KKD seçimi
    |--------------------------------------------------------------------------
    */

    public function kkdToggle(string $kategori, string $ad): void
    {
        $anahtar = $kategori.'|'.$ad;

        $this->secilenKkdler = in_array($anahtar, $this->secilenKkdler, true)
            ? array_values(array_diff($this->secilenKkdler, [$anahtar]))
            : [...$this->secilenKkdler, $anahtar];
    }

    public function kategoriTumunuSec(string $kategori): void
    {
        $maddeler = collect($this->kategoriler()[$kategori]['maddeler'] ?? [])->pluck('ad');
        $yeniAnahtarlar = $maddeler->map(fn ($ad) => $kategori.'|'.$ad)->all();

        $this->secilenKkdler = array_values(array_unique([...$this->secilenKkdler, ...$yeniAnahtarlar]));
    }

    public function kkdSecimiTemizle(): void
    {
        $this->secilenKkdler = [];
    }

    /*
    |--------------------------------------------------------------------------
    | KKD şablonlarım (site denetimi 22.11 madde 13, 11.12.2026)
    |--------------------------------------------------------------------------
    | Uzmanın kendi KKD setleri (ör. "Kaynakçı", "Boyacı") users.ayarlar['kkd_sablonlari']'nda
    | saklanır; tüm firmalarında tek tıkla uygulanır. Ad aynıysa üzerine yazılır.
    */

    public const SABLON_SINIRI = 20;

    public ?string $yeniSablonAdi = null;

    /** @return array<int, array{ad: string, kkdler: array<int, string>, matris: array<int, array<string, string>>}> */
    #[Computed]
    public function kkdSablonlari(): array
    {
        $user = Filament::auth()->user();

        return array_values((array) (((array) ($user?->ayarlar ?? []))['kkd_sablonlari'] ?? []));
    }

    public function sablonKaydet(): void
    {
        $ad = trim((string) $this->yeniSablonAdi);
        if ($ad === '') {
            Notification::make()->title('Şablona bir ad verin')->body('Örn. Kaynakçı, Boyacı, Forklift operatörü.')->warning()->send();

            return;
        }
        if (! $this->secilenKkdler && ! $this->matristenGelenKkdler) {
            Notification::make()->title('Önce KKD seçin')->body('Şablon, şu an seçili KKD\'lerden oluşur.')->warning()->send();

            return;
        }

        $sablonlar = collect($this->kkdSablonlari)->reject(fn ($s) => mb_strtolower($s['ad']) === mb_strtolower($ad))->values();
        if ($sablonlar->count() >= self::SABLON_SINIRI) {
            Notification::make()->title('En çok '.self::SABLON_SINIRI.' şablon kaydedilebilir')->body('Kullanmadığınız bir şablonu silin.')->warning()->send();

            return;
        }

        $sablonlar->push(['ad' => mb_substr($ad, 0, 60), 'kkdler' => array_values($this->secilenKkdler), 'matris' => array_values($this->matristenGelenKkdler)]);
        \App\Support\KullaniciAyarlari::kaydet(Filament::auth()->user(), ['kkd_sablonlari' => $sablonlar->sortBy('ad', SORT_NATURAL | SORT_FLAG_CASE)->values()->all()]);
        unset($this->kkdSablonlari);
        $this->yeniSablonAdi = null;

        Notification::make()->title('"'.$ad.'" şablonu kaydedildi')->success()->send();
    }

    public function sablonUygula(int $i): void
    {
        $s = $this->kkdSablonlari[$i] ?? null;
        if (! $s) {
            return;
        }

        $this->secilenKkdler = array_values(array_unique([...$this->secilenKkdler, ...($s['kkdler'] ?? [])]));
        $mevcut = collect($this->matristenGelenKkdler)->pluck('ad')->map(fn ($a) => mb_strtolower((string) $a));
        foreach ($s['matris'] ?? [] as $m) {
            if (! $mevcut->contains(mb_strtolower((string) ($m['ad'] ?? '')))) {
                $this->matristenGelenKkdler[] = $m;
            }
        }

        Notification::make()->title('"'.$s['ad'].'" şablonu uygulandı')->success()->send();
    }

    public function sablonSil(int $i): void
    {
        $sablonlar = $this->kkdSablonlari;
        if (! isset($sablonlar[$i])) {
            return;
        }

        unset($sablonlar[$i]);
        \App\Support\KullaniciAyarlari::kaydet(Filament::auth()->user(), ['kkd_sablonlari' => array_values($sablonlar)]);
        unset($this->kkdSablonlari);
    }

    /** Sektöre veya tehlike sınıfına göre hazır EN standartlı KKD setini tek tıkla seçer. */
    public function sektorKkdPaketiUygula(string $paket): void
    {
        $kelimeler = match ($paket) {
            'insaat' => ['baret', 'gözlük', 'yelek', 'kemer', 'eldiven', 'ayakkabı', 'bot', 'toz maskesi'],
            'uretim' => ['gözlük', 'kulak', 'eldiven', 'ayakkabı', 'baret'],
            'kimya' => ['gözlük', 'siper', 'maske', 'kimyasal', 'eldiven', 'önlük', 'çizme', 'ayakkabı'],
            'depo' => ['baret', 'yelek', 'eldiven', 'ayakkabı'],
            default => ['gözlük', 'eldiven', 'ayakkabı'],
        };

        $secilen = [];
        foreach ($this->kategoriler() as $katAnahtar => $kategori) {
            foreach ($kategori['maddeler'] ?? [] as $m) {
                $adKucuk = mb_strtolower($m['ad'], 'UTF-8');
                foreach ($kelimeler as $k) {
                    if (str_contains($adKucuk, $k)) {
                        $secilen[] = $katAnahtar.'|'.$m['ad'];
                        break;
                    }
                }
            }
        }

        $this->secilenKkdler = array_values(array_unique([...$this->secilenKkdler, ...$secilen]));
        Notification::make()->title(count($this->secilenKkdler).' KKD kalemi seçildi')->success()->send();
    }

    /**
     * "İş Kalemine Göre Doldur" — KKD Seçim Matrisi'nde o iş kalemi için
     * dolu olan sütunları (ör. baret ✔, eldiven "EN 388") doğrudan teslim
     * listesine ekler; firma bu standardı bilmiyordum diyemesin diye matris
     * ile zimmet formu burada birleşir. Önceki matristen dolum yerini alır
     * (aynı iş kalemine tekrar tıklanınca çoğalmasın).
     */
    public function isKalemindenDoldur(): void
    {
        $isKalemi = $this->secilenIsKalemi;

        if (blank($isKalemi) || ! $this->firma) {
            return;
        }

        $satir = collect(KkdMatrisi::firmaIcin($this->firma)->satirlar ?? [])
            ->firstWhere('is_kalemi', $isKalemi);

        if (! $satir) {
            return;
        }

        $sutunlar = config('isg.kkd_matris.sutunlar', []);
        $durumlar = config('isg.kkd_matris.durumlar', []);

        $this->matristenGelenKkdler = collect($sutunlar)
            ->map(function (string $etiket, string $sutun) use ($satir, $durumlar, $isKalemi) {
                $durum = $satir[$sutun] ?? 'gerekmez';
                if (! in_array($durum, ['zorunlu', 'duruma_gore'], true)) {
                    return null;
                }

                $standart = $durumlar[$durum]['etiket'] ?? $durum;
                if (filled($satir[$sutun.'_not'] ?? null)) {
                    $standart .= ' — '.$satir[$sutun.'_not'];
                }

                return ['ad' => $etiket, 'standart' => $standart, 'kategori' => 'İş Kalemi Standardı: '.$isKalemi];
            })
            ->filter()
            ->values()
            ->all();

        Notification::make()
            ->title(count($this->matristenGelenKkdler).' KKD, "'.$isKalemi.'" standardından eklendi')
            ->success()->send();
    }

    public function matristenSil(int $index): void
    {
        unset($this->matristenGelenKkdler[$index]);
        $this->matristenGelenKkdler = array_values($this->matristenGelenKkdler);
    }

    public function matristenTemizle(): void
    {
        $this->matristenGelenKkdler = [];
        $this->secilenIsKalemi = null;
    }

    /*
    |--------------------------------------------------------------------------
    | Kaydet & PDF
    |--------------------------------------------------------------------------
    */

    /** @return array<int, array{ad_soyad: string, tc: ?string, departman: ?string, calisan_id: ?int}> */
    private function calisanlariTopla(): array
    {
        $firmaCalisanlari = $this->calisanlar
            ->whereIn('id', $this->secilenCalisanIdler)
            ->map(fn (Calisan $c) => ['ad_soyad' => $c->ad_soyad, 'tc' => $c->tc, 'departman' => $c->gorev, 'calisan_id' => $c->id])
            ->values()
            ->all();

        $manuel = collect($this->manuelCalisanlar)
            ->map(fn (array $c) => [...$c, 'calisan_id' => null])
            ->all();

        $liste = [...$firmaCalisanlari, ...$manuel];

        if ($this->tcGizli) {
            $liste = array_map(function (array $c): array {
                $tc = trim((string) ($c['tc'] ?? ''));
                if (strlen($tc) >= 7) {
                    $c['tc'] = substr($tc, 0, 3).'*****'.substr($tc, -3);
                }

                return $c;
            }, $liste);
        }

        if ($this->canliImza && count($liste) === 1) {
            $liste[0]['imza'] = $this->canliImza;
        }

        return $liste;
    }

    /** @return array<int, array{ad: string, standart: string, kategori: string}> */
    private function kkdleriTopla(): array
    {
        $kategoriler = $this->kategoriler();

        $katalogdan = collect($this->secilenKkdler)
            ->map(function (string $anahtar) use ($kategoriler) {
                [$kategori, $ad] = explode('|', $anahtar, 2);
                $madde = collect($kategoriler[$kategori]['maddeler'] ?? [])->firstWhere('ad', $ad);

                return $madde ? ['ad' => $ad, 'standart' => $madde['standart'], 'kategori' => $kategoriler[$kategori]['ad']] : null;
            })
            ->filter();

        return $katalogdan->concat($this->matristenGelenKkdler)->values()->all();
    }

    /**
     * kkdleriTopla() ile paralel ama bridge için kategori ANAHTARINI da
     * taşır (kkdleriTopla() PDF/JSON için görünen adı üretir, o metoda
     * dokunulmaz). Bkz. App\Support\KkdZimmetFormuSenkron.
     *
     * @return array<int, array{ad: string, standart: ?string, kategori_anahtari: ?string, kategori_adi: string}>
     */
    private function kkdKalemleriBridgeIcin(): array
    {
        $kategoriler = $this->kategoriler();

        $katalogdan = collect($this->secilenKkdler)
            ->map(function (string $anahtar) use ($kategoriler) {
                [$kategoriAnahtari, $ad] = explode('|', $anahtar, 2);
                $madde = collect($kategoriler[$kategoriAnahtari]['maddeler'] ?? [])->firstWhere('ad', $ad);

                return $madde ? [
                    'ad' => $ad,
                    'standart' => $madde['standart'],
                    'kategori_anahtari' => $kategoriAnahtari,
                    'kategori_adi' => $kategoriler[$kategoriAnahtari]['ad'],
                ] : null;
            })
            ->filter();

        $matristen = collect($this->matristenGelenKkdler)
            ->map(fn (array $k) => [
                'ad' => $k['ad'],
                'standart' => $k['standart'] ?? null,
                'kategori_anahtari' => null,
                'kategori_adi' => $k['kategori'],
            ]);

        return $katalogdan->concat($matristen)->values()->all();
    }

    private function kaydet(): ?KkdZimmetFormuModel
    {
        if (! $this->firma || ! $this->teslimTarihi) {
            Notification::make()->title('Firma ve teslim tarihi zorunlu')->danger()->send();

            return null;
        }

        if ($this->pasifSeciliMi()) {
            $this->pasifCalisanUyar();

            return null;
        }

        $calisanlar = $this->calisanlariTopla();
        $kkdler = $this->kkdleriTopla();

        if (! $calisanlar || ! $kkdler) {
            Notification::make()->title('En az bir çalışan ve bir KKD seçin')->danger()->send();

            return null;
        }

        $form = $this->kayitIcin(KkdZimmetFormuModel::class, [
            'firma_id' => $this->firma->id,
            'teslim_tarihi' => $this->teslimTarihi,
            'periyodik_kontrol_tarihi' => $this->periyodikKontrolTarihi,
            'teslim_eden' => $this->teslimEden,
            'calisanlar' => $calisanlar,
            'kkdler' => $kkdler,
        ]);
        $form->save();

        KkdZimmetFormuSenkron::senkronEt($form, $calisanlar, $this->kkdKalemleriBridgeIcin());

        unset($this->gecmisFormlar);

        return $form;
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->kaydetAction(),
            $this->yeniKayitAction(),
            \App\Filament\Support\CanliImzaAksiyonu::make('kkd', fn () => $this->firma),
            Action::make('sgkPdfYukle')
                ->label('SGK İşe Giriş PDF\'inden Çalışan Ekle')
                ->icon('heroicon-o-identification')
                ->color('success')
                ->visible(fn () => $this->firma !== null)
                ->modalHeading('SGK İşe Giriş Bildirgesi PDF\'inden Çalışan Ekle ve Seç')
                ->modalDescription('e-SGK Sigortalı İşe Giriş Bildirgesi PDF dosyasını (tekli veya çoklu) yükleyin; çalışan(lar) otomatik olarak firmaya kaydedilir ve bu KKD zimmet formunda seçili hale gelir.')
                ->modalSubmitActionLabel('PDF\'ten Aktar')
                ->schema([
                    FileUpload::make('dosyalar')
                        ->label('SGK İşe Giriş Bildirgesi PDF Dosyaları')
                        ->disk('local')
                        ->directory('sgk-ice-aktarim')
                        ->acceptedFileTypes(['application/pdf'])
                        ->maxSize(15360)
                        ->multiple()
                        ->maxFiles(30)
                        ->required(),
                ])
                ->action(function (array $data): void {
                    $dosyalar = is_array($data['dosyalar'] ?? null) ? $data['dosyalar'] : array_filter([$data['dosyalar'] ?? null]);
                    $yollar = array_map(fn (string $d) => Storage::disk('local')->path($d), $dosyalar);

                    try {
                        $kayitlar = SgkIseGirisOkuyucu::dosyalardanCikar($yollar);
                    } finally {
                        foreach ($dosyalar as $d) {
                            Storage::disk('local')->delete($d);
                        }
                    }

                    if (! $kayitlar) {
                        Notification::make()->title('PDF dosyasından çalışan bilgisi okunamadı')->danger()->send();

                        return;
                    }

                    $sonuc = SgkIseGirisOkuyucu::firmayaKaydet($this->firma, $kayitlar);
                    unset($this->calisanlar);

                    $yeniIdler = $sonuc['calisanlar']->pluck('id')->all();
                    $this->secilenCalisanIdler = array_values(array_unique([...$this->secilenCalisanIdler, ...$yeniIdler]));

                    Notification::make()
                        ->title($sonuc['calisanlar']->count().' çalışan SGK PDF\'inden eklendi ve seçildi')
                        ->body($sonuc['calisanlar']->pluck('ad_soyad')->implode(', '))
                        ->success()->send();
                }),

            Action::make('bosForm')
                ->label('Boş Form (Elle Doldurulacak)')
                ->icon('heroicon-o-pencil-square')
                ->color('gray')
                ->visible(fn () => $this->firma !== null)
                ->modalDescription('Seçili KKD\'ler listelenir; personel adı / T.C. / görev ve imza boş kalır — firmada kalemle doldurulur. Çalışan kaydı ve form kaydı oluşturulmaz.')
                ->modalSubmitActionLabel('PDF İndir')
                ->schema([
                    TextInput::make('adet')->label('Kaç kişilik (sayfa)')->numeric()->minValue(1)->maxValue(50)->default(1)->required(),
                ])
                ->action(function (array $data) {
                    $kkdler = $this->kkdleriTopla();

                    if (! $kkdler) {
                        Notification::make()->title('Önce teslim edilecek KKD\'leri seçin')->danger()->send();

                        return null;
                    }

                    // Kaydedilmez; her sayfa bir kişi için boş.
                    $form = new KkdZimmetFormuModel([
                        'firma_id' => $this->firma->id,
                        'teslim_tarihi' => $this->teslimTarihi ?: null,
                        'periyodik_kontrol_tarihi' => $this->periyodikKontrolTarihi ?: null,
                        'teslim_eden' => $this->teslimEden,
                        'calisanlar' => array_fill(0, max(1, min(50, (int) $data['adet'])), null),
                        'kkdler' => $kkdler,
                    ]);
                    $form->form_no = 'BOŞ FORM';
                    $form->setRelation('firma', $this->firma);

                    return KkdZimmetFormuUretici::pdf($form);
                }),

            Action::make('pdf')
                ->label('PDF Oluştur (Kaydet)')
                ->icon('heroicon-o-document-arrow-down')
                ->visible(fn () => $this->firma !== null)
                ->action(function () {
                    $form = $this->kaydet();
                    if ($form) {
                        $this->ciktiAlindi();   // aynı formun diğer çıktıları aynı belgeyi kullanır
                    }

                    return $form ? KkdZimmetFormuUretici::pdf($form, $this->canliImza) : null;
                }),
        ];
    }

    public function gecmisPdf(int $id)
    {
        $form = $this->firma?->kkdZimmetFormlari()->find($id);

        return $form ? KkdZimmetFormuUretici::pdf($form) : null;
    }

    public function gecmisSil(int $id): void
    {
        $this->firma?->kkdZimmetFormlari()->find($id)?->delete();
        unset($this->gecmisFormlar);
        Notification::make()->title('Kayıt silindi')->success()->send();
    }
}
