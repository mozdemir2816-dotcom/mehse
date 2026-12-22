<?php

namespace App\Filament\Pages;

use App\Models\Calisan;
use App\Models\Firma;
use App\Models\KkdStokKarti;
use App\Models\KkdZimmet;
use App\Support\KkdDegisimSuresi;
use App\Support\KkdGorevOnerisi;
use App\Support\KkdStok;
use App\Support\KkdTakipUretici;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Enums\Width;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * KKD Takip (isgsuite "KKD Takip") — personel bazlı kalıcı KKD zimmet sicili
 * (yenileme / SKT takibi, iade, yenileme) + firma KKD stok kartları (giriş,
 * zimmet çıkışı, iade, fire). Teslim tutanağı mevcut KKD Zimmet Formu
 * şablonundan, personelin teslimdeki tüm KKD'leriyle üretilir.
 */
class KkdTakip extends Page
{
    use \App\Filament\Concerns\AileAnaSayfasi;

    use \App\Filament\Concerns\SinirliErisim;

    protected string $view = 'filament.pages.kkd-takip';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-archive-box';

    protected static string|UnitEnum|null $navigationGroup = '3. Saha Denetim ve DÖF';

    protected static ?int $navigationSort = 6;

    protected static ?string $slug = 'kkd-takip';

    protected static ?string $title = 'KKD Takip';

    protected static ?string $navigationLabel = 'KKD & Zimmet Takibi';

    #[Url(as: 'firma')]
    public ?int $firmaId = null;

    public ?string $arama = null;

    public ?string $durumFiltre = null;

    public function mount(): void
    {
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
        return Firma::calismaPortfoyu()->where('aktif', true)->orderBy('unvan')->secenekler()->all();
    }

    #[Computed]
    public function firma(): ?Firma
    {
        return $this->firmaId && array_key_exists($this->firmaId, $this->firmalar)
            ? Firma::find($this->firmaId)
            : null;
    }

    /** @return Collection<int, KkdZimmet> */
    #[Computed]
    public function tumZimmetler(): Collection
    {
        return $this->firma
            ? $this->firma->kkdZimmetleri()->with('stokKarti')->latest('teslim_tarihi')->latest('id')->get()
            : collect();
    }

    /** @return Collection<int, KkdZimmet> */
    #[Computed]
    public function zimmetler(): Collection
    {
        $aranan = mb_strtolower(trim((string) $this->arama));

        return $this->tumZimmetler
            ->when($this->durumFiltre, fn (Collection $c) => $c->filter(
                fn (KkdZimmet $z) => in_array($this->durumFiltre, ['aktif', 'yaklasan', 'gecikmis'], true)
                    ? $z->aktifMi() && ($this->durumFiltre === 'aktif' || $z->takipDurumu() === $this->durumFiltre)
                    : $z->durum === $this->durumFiltre,
            ))
            ->when($aranan !== '', fn (Collection $c) => $c->filter(
                fn (KkdZimmet $z) => str_contains(
                    mb_strtolower(implode(' ', [$z->zimmet_no, $z->personel_ad_soyad, $z->tur, $z->marka, $z->model, $z->seri_no, $z->bolum])),
                    $aranan,
                ),
            ))
            ->values();
    }

    /** @return Collection<int, KkdStokKarti> */
    #[Computed]
    public function stokKartlari(): Collection
    {
        return $this->firma?->kkdStokKartlari()->orderBy('tur')->get() ?? collect();
    }

    /** @return array{aktif: int, yaklasan: int, gecikmis: int, dusuk_stok: int} */
    #[Computed]
    public function ozet(): array
    {
        $aktifler = $this->tumZimmetler->filter->aktifMi();

        return [
            'aktif' => $aktifler->count(),
            'yaklasan' => $aktifler->filter(fn (KkdZimmet $z) => $z->takipDurumu() === 'yaklasan')->count(),
            'gecikmis' => $aktifler->filter(fn (KkdZimmet $z) => $z->takipDurumu() === 'gecikmis')->count(),
            'dusuk_stok' => $this->stokKartlari->filter->dusukStokMu()->count(),
        ];
    }

    public function updatedFirmaId(): void
    {
        \App\Support\KomutaFirma::sec($this->firmaId);
        unset($this->firma, $this->tumZimmetler, $this->zimmetler, $this->stokKartlari, $this->ozet);
    }

    public function updatedArama(): void
    {
        unset($this->zimmetler);
    }

    public function updatedDurumFiltre(): void
    {
        unset($this->zimmetler);
    }

    private function pasifCalisanEngeli(mixed $calisanId): bool
    {
        if (blank($calisanId) || ! $this->firma->calisanlar()->whereKey($calisanId)->where('aktif', false)->exists()) {
            return false;
        }

        Notification::make()->title('Pasif çalışana KKD zimmetlenemez')
            ->body('Üzerindeki KKD\'leri iade alın; yeni teslim için çalışanı yeniden aktif yapın.')
            ->danger()->send();

        return true;
    }

    private function yenile(): void
    {
        unset($this->tumZimmetler, $this->zimmetler, $this->stokKartlari, $this->ozet);
    }

    private function zimmet(int $id): KkdZimmet
    {
        return $this->firma->kkdZimmetleri()->findOrFail($id);
    }

    /** Modal formu için model değerleri — tarihler Y-m-d. */
    private function formDegerleri(\Illuminate\Database\Eloquent\Model $m): array
    {
        return collect($m->getAttributes())
            ->map(fn ($v, string $k) => $m->getAttribute($k) instanceof \DateTimeInterface ? $m->getAttribute($k)->format('Y-m-d') : $m->getAttribute($k))
            ->all();
    }
    private function stokKarti(int $id): KkdStokKarti
    {
        return $this->firma->kkdStokKartlari()->findOrFail($id);
    }

    /*
    |--------------------------------------------------------------------------
    | Form parçaları
    |--------------------------------------------------------------------------
    */

    /** @return array<string, string> */
    private function kategoriSecenekleri(): array
    {
        return collect(config('isg.kkd.kategoriler'))->map(fn (array $k) => $k['ad'])->all();
    }

    /** @return array<int, string> kategori boşsa tüm katalog */
    private function turOnerileri(?string $kategori): array
    {
        return collect(config('isg.kkd.kategoriler'))
            ->when($kategori, fn ($c) => $c->only([$kategori]))
            ->flatMap(fn (array $k) => collect($k['maddeler'])->pluck('ad'))
            ->values()
            ->all();
    }

    /** Tür + teslim tarihine göre raf ömrü ve yenileme tarihini önerir; elle girilmiş alanın üzerine yazmaz. */
    private function degisimiHesapla(Get $get, Set $set): void
    {
        $sure = KkdDegisimSuresi::sure($get('tur'));

        if (! $sure) {
            return;
        }

        if (blank($get('raf_omru'))) {
            $set('raf_omru', $sure['etiket']);
        }

        if (blank($get('yenileme_tarihi')) && ($tarih = KkdDegisimSuresi::sonrakiDegisim($get('tur'), $get('teslim_tarihi')))) {
            $set('yenileme_tarihi', $tarih);
        }
    }

    /** Kartın bilgilerini zimmet formuna kopyalar (boş bırakılan alanlar dolar). */
    private function kartiFormaAktar(?int $kartId, Set $set): void
    {
        $kart = $kartId ? $this->stokKartlari->firstWhere('id', $kartId) : null;

        if (! $kart) {
            return;
        }

        $set('kategori', $kart->kategori);
        $set('tur', $kart->tur);
        $set('marka', $kart->marka);
        $set('model', $kart->model);
        $set('beden', $kart->beden);
        $set('raf_omru', $kart->raf_omru);
        $set('son_kullanma', $kart->son_kullanma?->toDateString());
        $set('yenileme_tarihi', $kart->yenileme_tarihi?->toDateString());
    }

    /** @return array<int, mixed> */
    private function zimmetSemasi(bool $duzenleme): array
    {
        return [
            Grid::make(2)->schema([
                Select::make('calisan_id')
                    ->label('Personel (kayıtlı çalışan)')
                    ->options(fn () => $this->firma?->calisanlar()->orderBy('ad_soyad')->pluck('ad_soyad', 'id')->all() ?? [])
                    ->searchable()
                    ->live()
                    ->afterStateUpdated(function (?string $state, Set $set): void {
                        $c = $state ? $this->firma?->calisanlar()->find($state) : null;
                        if ($c) {
                            $set('personel_ad_soyad', $c->ad_soyad);
                            $set('bolum', $c->sube ?: $c->gorev);
                        }
                    }),
                Select::make('onerilen_kkd')
                    ->label('Görevine göre önerilen KKD (KKD Seçim Matrisi)')
                    ->placeholder('Önce personel seçin')
                    ->options(function (Get $get): array {
                        $c = $get('calisan_id') ? $this->firma?->calisanlar()->find($get('calisan_id')) : null;

                        return $c && $this->firma ? KkdGorevOnerisi::oner($this->firma, $c->gorev)['kalemler'] : [];
                    })
                    ->helperText(function (Get $get): ?string {
                        $c = $get('calisan_id') ? $this->firma?->calisanlar()->find($get('calisan_id')) : null;
                        $oner = $c && $this->firma ? KkdGorevOnerisi::oner($this->firma, $c->gorev) : null;

                        return $oner && $oner['is_kalemi'] !== '' ? 'Matris satırı: '.$oner['is_kalemi'].' — seçince KKD türü ve değişim tarihi dolar' : ($c ? 'Görev "'.($c->gorev ?: '—').'" için matriste eşleşen satır yok; türü elle seçin.' : null);
                    })
                    ->live()
                    ->dehydrated(false)
                    ->visible(! $duzenleme)
                    ->afterStateUpdated(function (?string $state, Get $get, Set $set): void {
                        $etiket = $state ? config('isg.kkd_matris.sutunlar.'.$state) : null;

                        if ($etiket) {
                            $set('tur', KkdGorevOnerisi::turAdi($etiket));
                            $this->degisimiHesapla($get, $set);
                        }
                    }),
                TextInput::make('personel_ad_soyad')->label('Personel Ad Soyad')->required()->maxLength(255),
                TextInput::make('bolum')->label('Bölüm / Görev')->maxLength(255),
                DatePicker::make('teslim_tarihi')->label('Teslim Tarihi')->required()->live()
                    ->afterStateUpdated(fn (Get $get, Set $set) => $this->degisimiHesapla($get, $set)),
                Select::make('kategori')
                    ->label('KKD Kategorisi')
                    ->options(fn () => $this->kategoriSecenekleri())
                    ->live(),
                TextInput::make('tur')
                    ->label('KKD Türü')
                    ->required()
                    ->maxLength(255)
                    ->datalist(fn (Get $get) => $this->turOnerileri($get('kategori')))
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn (Get $get, Set $set) => $this->degisimiHesapla($get, $set))
                    ->helperText('Listeden seçin ya da yazın — baret/emniyet kemeri için 5 yıllık değişim tarihi otomatik hesaplanır'),
                Select::make('kkd_stok_karti_id')
                    ->label('Stoktan düş (isteğe bağlı)')
                    ->placeholder('Stok kartı seçmeden devam et')
                    ->options(fn (Get $get) => $this->stokKartlari
                        ->when($get('kategori'), fn ($c, $k) => $c->where('kategori', $k))
                        ->mapWithKeys(fn (KkdStokKarti $k) => [$k->id => $k->etiket().' (mevcut: '.$k->mevcut.')'])
                        ->all())
                    ->live()
                    ->afterStateUpdated(fn (?string $state, Set $set) => $this->kartiFormaAktar($state ? (int) $state : null, $set))
                    ->disabled($duzenleme)
                    ->dehydrated(! $duzenleme),
                TextInput::make('adet')
                    ->label('Adet')
                    ->numeric()->integer()->minValue(1)
                    ->required()
                    ->disabled($duzenleme)
                    ->dehydrated(! $duzenleme),
                TextInput::make('marka')->label('Marka')->maxLength(255),
                TextInput::make('model')->label('Model')->maxLength(255),
                TextInput::make('beden')->label('Beden')->maxLength(255),
                TextInput::make('seri_no')->label('Seri No')->maxLength(255),
                TextInput::make('raf_omru')->label('Raf Ömrü')->placeholder('Örn. 5 yıl')->maxLength(255),
                TextInput::make('garanti')->label('Garanti')->placeholder('Örn. 2 yıl')->maxLength(255),
                DatePicker::make('son_kullanma')->label('Son Kullanma (SKT)'),
                DatePicker::make('yenileme_tarihi')->label('Yenileme / Kontrol Tarihi'),
                Select::make('durum')
                    ->label('Durum')
                    ->options(config('isg.kkd_takip.durumlar'))
                    ->required()
                    ->visible(! $duzenleme),
                TextInput::make('teslim_eden')->label('Teslim Eden')->maxLength(255),
                TextInput::make('en_standardi')->label('EN Standardı')->placeholder('Örn. EN 397 / EN 361 / EN ISO 20345')->maxLength(120),
                TextInput::make('ce_nb_no')->label('CE / Onaylanmış Kuruluş No (AB 2016/425)')->placeholder('Örn. CE 0082 (Kat III için 4 hane)')->maxLength(60),
                Select::make('kkd_kategorisi_ab')->label('AB 2016/425 Risk Kategorisi')->options([
                    'Kat I' => 'Kategori I (Basit Risk)',
                    'Kat II' => 'Kategori II (Orta Risk)',
                    'Kat III' => 'Kategori III (Ölümcül / Kalıcı Risk — NB 4 hane zorunlu)',
                ]),
                \Filament\Forms\Components\FileUpload::make('imzali_tutanak_pdf')
                    ->label('Islak İmzalı Zimmet Tutanağı (PDF/Foto — Arşivlenir)')
                    ->disk('public')
                    ->directory(fn () => 'arsiv/kkd-zimmet/'.($this->firma?->id ?? 0))
                    ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png', 'image/webp'])
                    ->maxSize(8192)
                    ->visible(! $duzenleme),
            ]),
            Textarea::make('risk_alani')->label('Risk / Kullanım Alanı')->rows(2),
            Textarea::make('aciklama')->label('Açıklama')->rows(2),
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Zimmet aksiyonları
    |--------------------------------------------------------------------------
    */

    public function yeniZimmetAction(): Action
    {
        return Action::make('yeniZimmet')
            ->label('Yeni Zimmet')
            ->icon('heroicon-o-plus')
            ->modalHeading('Yeni KKD Zimmet Kaydı')
            ->modalWidth(Width::ThreeExtraLarge)
            ->modalSubmitActionLabel('Zimmeti Kaydet')
            ->fillForm(fn (): array => [
                'teslim_tarihi' => now()->toDateString(),
                'adet' => 1,
                'durum' => 'teslim_edildi',
                'teslim_eden' => Filament::auth()->user()?->name,
            ])
            ->schema(fn () => $this->zimmetSemasi(false))
            ->action(function (array $data): void {
                if ($this->pasifCalisanEngeli($data['calisan_id'] ?? null)) {
                    return;
                }

                if (! empty($data['kkd_stok_karti_id'])) {
                    $kart = $this->firma->kkdStokKartlari()->find((int) $data['kkd_stok_karti_id']);
                    $vade = $kart?->vade();
                    if ($kart && $vade !== null && $vade->isPast() && ! $vade->isToday()) {
                        Notification::make()
                            ->danger()
                            ->title('Son kullanma tarihi dolmuş KKD zimmetlenemez')
                            ->body("{$kart->tur} stok kartının SKT/yenileme tarihi ({$vade->format('d.m.Y')}) geçmiştir; yeni lot/stok girişi yapın.")
                            ->send();

                        return;
                    }
                    $istenen = max(1, (int) ($data['adet'] ?? 1));
                    if ($kart && (int) $kart->mevcut < $istenen) {
                        Notification::make()
                            ->danger()
                            ->title('Yetersiz KKD stoğu')
                            ->body("{$kart->tur} için mevcut stok {$kart->mevcut} adet; {$istenen} adet zimmet çıkışı yapılamaz.")
                            ->send();

                        return;
                    }
                }

                $enStandart = trim((string) ($data['en_standardi'] ?? ''));
                $ceNb = trim((string) ($data['ce_nb_no'] ?? ''));
                $abKat = trim((string) ($data['kkd_kategorisi_ab'] ?? ''));
                $imzaliYol = is_string($data['imzali_tutanak_pdf'] ?? null) ? trim($data['imzali_tutanak_pdf']) : null;
                unset($data['en_standardi'], $data['ce_nb_no'], $data['kkd_kategorisi_ab'], $data['imzali_tutanak_pdf']);

                $metaParca = array_filter([
                    $enStandart !== '' ? 'EN: '.$enStandart : null,
                    $ceNb !== '' ? 'CE-NB: '.$ceNb : null,
                    $abKat !== '' ? 'Kat: '.$abKat : null,
                ]);
                if ($metaParca !== []) {
                    $etiket = '['.implode(' | ', $metaParca).']';
                    $mevcutAciklama = trim((string) ($data['aciklama'] ?? ''));
                    $data['aciklama'] = $mevcutAciklama !== '' ? $etiket."\n".$mevcutAciklama : $etiket;
                }

                $z = $this->firma->kkdZimmetleri()->create($data);

                if ($imzaliYol && \Illuminate\Support\Facades\Schema::hasTable('arsiv_dosyalari') && \Illuminate\Support\Facades\Storage::disk('public')->exists($imzaliYol)) {
                    \App\Models\ArsivDosya::create([
                        'firma_id' => $this->firma->id,
                        'kategori' => 'kkd_zimmet',
                        'baslik' => 'İmzalı KKD Zimmet Tutanağı — '.$z->personel_ad_soyad.' ('.$z->tur.')',
                        'dosya_adi' => basename($imzaliYol),
                        'dosya_yolu' => $imzaliYol,
                        'boyut' => (int) \Illuminate\Support\Facades\Storage::disk('public')->size($imzaliYol),
                        'baslangic_tarihi' => $z->teslim_tarihi,
                        'gecerlilik_sonu' => $z->vade(),
                        'aktif' => true,
                    ]);
                }

                if ($z->aktifMi()) {
                    KkdStok::zimmetCikisi($z->load('stokKarti'));
                }

                $this->yenile();

                Notification::make()->title('Zimmet kaydedildi')->body($z->zimmet_no)->success()->send();
            });
    }

    public function zimmetDuzenleAction(): Action
    {
        return Action::make('zimmetDuzenle')
            ->label('Düzenle')
            ->modalHeading('KKD Zimmet Kaydını Düzenle')
            ->modalDescription('Adet ve stok kartı sonradan değiştirilemez; yanlışsa kaydı silip yeniden girin.')
            ->modalWidth(Width::ThreeExtraLarge)
            ->modalSubmitActionLabel('Kaydet')
            ->fillForm(fn (array $arguments): array => $this->formDegerleri($this->zimmet($arguments['id'])))
            ->schema(fn () => $this->zimmetSemasi(true))
            ->action(function (array $data, array $arguments): void {
                $enStandart = trim((string) ($data['en_standardi'] ?? ''));
                $ceNb = trim((string) ($data['ce_nb_no'] ?? ''));
                $abKat = trim((string) ($data['kkd_kategorisi_ab'] ?? ''));
                unset($data['en_standardi'], $data['ce_nb_no'], $data['kkd_kategorisi_ab'], $data['imzali_tutanak_pdf']);

                $metaParca = array_filter([
                    $enStandart !== '' ? 'EN: '.$enStandart : null,
                    $ceNb !== '' ? 'CE-NB: '.$ceNb : null,
                    $abKat !== '' ? 'Kat: '.$abKat : null,
                ]);
                if ($metaParca !== []) {
                    $etiket = '['.implode(' | ', $metaParca).']';
                    $mevcutAciklama = preg_replace('/^\[[^\]]*(?:EN:|CE-NB:|Kat:)[^\]]*\]\s*/u', '', trim((string) ($data['aciklama'] ?? ''))) ?? '';
                    $data['aciklama'] = $mevcutAciklama !== '' ? $etiket."\n".$mevcutAciklama : $etiket;
                }

                $this->zimmet($arguments['id'])->update($data);
                $this->yenile();

                Notification::make()->title('Zimmet güncellendi')->success()->send();
            });
    }

    /** Teslimdeki kaydı iade / kayıp / hasarlı olarak kapatır. */
    public function durumDegistirAction(): Action
    {
        return Action::make('durumDegistir')
            ->label('İade / Durum')
            ->modalHeading('Zimmet Durumunu Değiştir')
            ->modalWidth(Width::Large)
            ->fillForm(fn (array $arguments): array => [
                'durum' => 'iade_edildi',
                'iade_tarihi' => now()->toDateString(),
                'stoga_geri' => (bool) $this->zimmet($arguments['id'])->kkd_stok_karti_id,
            ])
            ->schema(fn (array $arguments) => [
                Select::make('durum')
                    ->label('Yeni Durum')
                    ->options(collect(config('isg.kkd_takip.durumlar'))->only(['iade_edildi', 'kayip', 'hasarli'])->all())
                    ->required()
                    ->live(),
                DatePicker::make('iade_tarihi')->label('Tarih')->required(),
                Toggle::make('stoga_geri')
                    ->label('Stoğa geri ekle')
                    ->visible(fn (Get $get) => $get('durum') === 'iade_edildi' && $this->zimmet($arguments['id'])->kkd_stok_karti_id),
            ])
            ->action(function (array $data, array $arguments): void {
                $z = $this->zimmet($arguments['id']);

                if (! $z->aktifMi()) {
                    return;
                }

                $z->update(['durum' => $data['durum'], 'iade_tarihi' => $data['iade_tarihi']]);

                if ($data['durum'] === 'iade_edildi' && ($data['stoga_geri'] ?? false)) {
                    KkdStok::iade($z->load('stokKarti'));
                }

                $this->yenile();

                Notification::make()->title($z->zimmet_no.' — '.$z->durumEtiketi())->success()->send();
            });
    }

    /** Eski KKD'yi "Yenilendi" yapıp aynı personele yeni zimmet açar. */
    public function zimmetYenileAction(): Action
    {
        return Action::make('zimmetYenile')
            ->label('Yenile')
            ->modalHeading('KKD Yenileme — yeni zimmet')
            ->modalDescription('Eski kayıt "Yenilendi" olarak kapanır, aynı personele aynı KKD için yeni zimmet açılır.')
            ->modalWidth(Width::Large)
            ->fillForm(function (array $arguments): array {
                $z = $this->zimmet($arguments['id']);

                return [
                    'teslim_tarihi' => now()->toDateString(),
                    'kkd_stok_karti_id' => $z->kkd_stok_karti_id,
                    'yenileme_tarihi' => null,
                    'son_kullanma' => null,
                    'seri_no' => null,
                ];
            })
            ->schema([
                DatePicker::make('teslim_tarihi')->label('Teslim Tarihi')->required(),
                Select::make('kkd_stok_karti_id')
                    ->label('Stoktan düş (isteğe bağlı)')
                    ->placeholder('Stok kartı seçmeden devam et')
                    ->options(fn () => $this->stokKartlari->mapWithKeys(fn (KkdStokKarti $k) => [$k->id => $k->etiket().' (mevcut: '.$k->mevcut.')'])->all()),
                TextInput::make('seri_no')->label('Yeni Seri No'),
                DatePicker::make('son_kullanma')->label('Yeni SKT'),
                DatePicker::make('yenileme_tarihi')->label('Sonraki Yenileme / Kontrol'),
            ])
            ->action(function (array $data, array $arguments): void {
                $eski = $this->zimmet($arguments['id']);

                $yeni = $eski->replicate(['zimmet_no', 'iade_tarihi']);
                $yeni->fill([
                    ...$data,
                    'durum' => 'teslim_edildi',
                    'teslim_eden' => Filament::auth()->user()?->name ?? $eski->teslim_eden,
                    'aciklama' => trim(($eski->aciklama ? $eski->aciklama."\n" : '').$eski->zimmet_no.' yenilemesi'),
                ]);
                $yeni->save();

                if ($eski->aktifMi()) {
                    $eski->update(['durum' => 'yenilendi', 'iade_tarihi' => $data['teslim_tarihi']]);
                }
                KkdStok::zimmetCikisi($yeni->load('stokKarti'));

                $this->yenile();

                Notification::make()->title('KKD yenilendi')->body($eski->zimmet_no.' → '.$yeni->zimmet_no)->success()->send();
            });
    }

    public function zimmetSil(int $id): void
    {
        $z = $this->zimmet($id);

        // Hatalı girilip silinen teslim stoktan düşülmüşse geri eklenir.
        if ($z->aktifMi()) {
            KkdStok::iade($z->load('stokKarti'), 'Zimmet silindi: '.$z->zimmet_no);
        }

        $z->delete();
        $this->yenile();
    }

    public function zimmetFormu(int $id)
    {
        return KkdTakipUretici::personelZimmetFormu($this->zimmet($id));
    }

    /*
    |--------------------------------------------------------------------------
    | Stok aksiyonları
    |--------------------------------------------------------------------------
    */

    /** @return array<int, mixed> */
    private function stokSemasi(bool $duzenleme): array
    {
        return [
            Grid::make(2)->schema([
                Select::make('kategori')->label('KKD Kategorisi')->options(fn () => $this->kategoriSecenekleri())->live(),
                TextInput::make('tur')
                    ->label('KKD Türü')
                    ->required()
                    ->maxLength(255)
                    ->datalist(fn (Get $get) => $this->turOnerileri($get('kategori'))),
                TextInput::make('marka')->label('Marka')->maxLength(255),
                TextInput::make('model')->label('Model')->maxLength(255),
                TextInput::make('beden')->label('Beden')->maxLength(255),
                TextInput::make('mevcut')
                    ->label('İlk Stok Adedi')
                    ->numeric()->integer()->minValue(0)
                    ->visible(! $duzenleme),
                TextInput::make('asgari')->label('Asgari Stok')->numeric()->integer()->minValue(0),
                TextInput::make('raf_omru')->label('Raf Ömrü')->maxLength(255),
                DatePicker::make('son_kullanma')->label('Son Kullanma'),
                DatePicker::make('yenileme_tarihi')->label('Yenileme / Kontrol'),
            ]),
            Textarea::make('aciklama')->label('Açıklama')->rows(2),
        ];
    }

    public function yeniStokKartiAction(): Action
    {
        return Action::make('yeniStokKarti')
            ->label('Yeni Stok Kartı')
            ->icon('heroicon-o-plus')
            ->modalHeading('Yeni KKD Stok Kartı')
            ->modalWidth(Width::TwoExtraLarge)
            ->modalSubmitActionLabel('Stok Kartını Kaydet')
            ->fillForm(fn (): array => ['mevcut' => 0, 'asgari' => 0])
            ->schema(fn () => $this->stokSemasi(false))
            ->action(function (array $data): void {
                $ilk = (int) ($data['mevcut'] ?? 0);
                $kart = $this->firma->kkdStokKartlari()->create([...$data, 'mevcut' => 0, 'asgari' => (int) ($data['asgari'] ?? 0)]);

                if ($ilk > 0) {
                    KkdStok::giris($kart, $ilk, 'İlk stok');
                }

                $this->yenile();

                Notification::make()->title('Stok kartı oluşturuldu')->body($kart->etiket())->success()->send();
            });
    }

    public function stokDuzenleAction(): Action
    {
        return Action::make('stokDuzenle')
            ->label('Düzenle')
            ->modalHeading('Stok Kartını Düzenle')
            ->modalDescription('Mevcut adet yalnız stok hareketiyle (giriş / fire) değişir.')
            ->modalWidth(Width::TwoExtraLarge)
            ->fillForm(fn (array $arguments): array => $this->formDegerleri($this->stokKarti($arguments['id'])))
            ->schema(fn () => $this->stokSemasi(true))
            ->action(function (array $data, array $arguments): void {
                $this->stokKarti($arguments['id'])->update([...$data, 'asgari' => (int) ($data['asgari'] ?? 0)]);
                $this->yenile();

                Notification::make()->title('Stok kartı güncellendi')->success()->send();
            });
    }

    public function stokHareketAction(): Action
    {
        return Action::make('stokHareket')
            ->label('Giriş / Fire')
            ->modalHeading(fn (array $arguments) => 'Stok Hareketi — '.$this->stokKarti($arguments['id'])->etiket())
            ->modalWidth(Width::Large)
            ->fillForm(fn (): array => ['tip' => 'giris', 'tarih' => now()->toDateString()])
            ->schema([
                Select::make('tip')
                    ->label('Hareket')
                    ->options(collect(config('isg.kkd_takip.hareket_tipleri'))->only(['giris', 'fire'])->all())
                    ->required(),
                TextInput::make('miktar')->label('Miktar')->numeric()->integer()->minValue(1)->required(),
                DatePicker::make('tarih')->label('Tarih')->required(),
                TextInput::make('aciklama')->label('Açıklama')->placeholder('Örn. fatura no, hurda nedeni'),
            ])
            ->action(function (array $data, array $arguments): void {
                $kart = $this->stokKarti($arguments['id']);
                $miktar = (int) $data['miktar'];

                $data['tip'] === 'fire'
                    ? KkdStok::fire($kart, $miktar, $data['aciklama'] ?? null, $data['tarih'])
                    : KkdStok::giris($kart, $miktar, $data['aciklama'] ?? null, $data['tarih']);

                $this->yenile();

                Notification::make()->title('Stok güncellendi')->body($kart->etiket().' — mevcut: '.$kart->fresh()->mevcut)->success()->send();
            });
    }

    public function stokGecmisiAction(): Action
    {
        return Action::make('stokGecmisi')
            ->label('Geçmiş')
            ->modalHeading(fn (array $arguments) => 'Stok Hareketleri — '.$this->stokKarti($arguments['id'])->etiket())
            ->modalWidth(Width::TwoExtraLarge)
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Kapat')
            ->modalContent(fn (array $arguments) => view('filament.pages.partials.kkd-stok-gecmisi', [
                'hareketler' => $this->stokKarti($arguments['id'])->hareketler()->with('zimmet')->get(),
            ]));
    }

    public function stokSil(int $id): void
    {
        $kart = $this->stokKarti($id);

        // Canlı DB'de yabancı anahtar yok — cascade / null'lamayı burada yap.
        $kart->hareketler()->delete();
        KkdZimmet::where('kkd_stok_karti_id', $kart->id)->update(['kkd_stok_karti_id' => null]);
        $kart->delete();
        $this->yenile();
    }

    /** Çalışan portalından gelen KKD talepleri (K5). */
    #[Computed]
    public function kkdTalepleri(): Collection
    {
        if (! $this->firma || ! \Illuminate\Support\Facades\Schema::hasTable('kkd_talepleri')) {
            return collect();
        }

        return \App\Models\KkdTalebi::query()
            ->where('firma_id', $this->firma->id)
            ->orderByRaw("CASE WHEN durum = 'bekliyor' THEN 0 ELSE 1 END")
            ->latest('id')
            ->limit(25)
            ->get();
    }

    public function kkdTalepDurum(int $id, string $durum): void
    {
        if (! $this->firma || ! in_array($durum, ['onaylandi', 'teslim_edildi', 'reddedildi'], true)) {
            return;
        }
        $t = \App\Models\KkdTalebi::where('firma_id', $this->firma->id)->with('calisan')->find($id);
        if (! $t) {
            return;
        }
        if ($durum === 'teslim_edildi' && $this->pasifCalisanEngeli($t->calisan_id)) {
            return;
        }
        $oncekiDurum = $t->durum;
        $t->update(['durum' => $durum]);

        // Talep "Teslim Edildi" olunca otomatik KKD zimmet kaydı aç + eşleşen stoktan düş
        if ($durum === 'teslim_edildi' && $oncekiDurum !== 'teslim_edildi') {
            $kart = $this->firma->kkdStokKartlari()
                ->get()
                ->first(function (KkdStokKarti $k) use ($t): bool {
                    $vade = $k->vade();
                    $sktGecmis = $vade !== null && $vade->isPast() && ! $vade->isToday();

                    return ! $sktGecmis
                        && (int) $k->mevcut >= 1
                        && mb_strtolower(trim((string) $k->tur), 'UTF-8') === mb_strtolower(trim((string) $t->kkd_turu), 'UTF-8');
                });

            $z = $this->firma->kkdZimmetleri()->create([
                'calisan_id' => $t->calisan_id,
                'kkd_stok_karti_id' => $kart?->id,
                'personel_ad_soyad' => $t->calisan_ad_soyad ?: ($t->calisan?->ad_soyad ?? 'Personel'),
                'bolum' => $t->calisan?->gorev ?: $t->calisan?->departman,
                'kategori' => $kart?->kategori,
                'tur' => $t->kkd_turu,
                'marka' => $kart?->marka,
                'model' => $kart?->model,
                'beden' => $t->beden ?: $kart?->beden,
                'adet' => 1,
                'teslim_tarihi' => now()->toDateString(),
                'son_kullanma' => $kart?->son_kullanma,
                'yenileme_tarihi' => $kart?->yenileme_tarihi,
                'durum' => 'teslim_edildi',
                'teslim_eden' => Filament::auth()->user()?->name,
                'aciklama' => 'Çalışan KKD talebinden (#'.$t->id.') otomatik zimmetlendi.',
            ]);

            if ($kart) {
                KkdStok::zimmetCikisi($z->load('stokKarti'));
                $guncelKart = $kart->fresh();
                if ($guncelKart && (int) $guncelKart->asgari > 0 && (int) $guncelKart->mevcut <= (int) $guncelKart->asgari) {
                    Notification::make()
                        ->warning()
                        ->title('Asgari KKD Stok Uyarısı')
                        ->body("{$guncelKart->etiket()} stoğu {$guncelKart->mevcut} adede düştü (asgari: {$guncelKart->asgari}).")
                        ->send();
                }
            }

            $this->yenile();
            Notification::make()
                ->title('KKD teslim edildi ve otomatik zimmetlendi')
                ->body($z->zimmet_no.' — '.$z->personel_ad_soyad.($kart ? ' (stoktan 1 adet düşüldü)' : ''))
                ->success()
                ->send();

            return;
        }

        unset($this->kkdTalepleri);
        Notification::make()->title('KKD talebi güncellendi: '.\App\Models\KkdTalebi::DURUMLAR[$durum])->success()->send();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('excel')
                ->label('Excel')
                ->icon('heroicon-o-table-cells')
                ->color('gray')
                ->visible(fn () => $this->firma !== null && $this->tumZimmetler->isNotEmpty())
                ->action(fn () => KkdTakipUretici::excel($this->firma, $this->zimmetler)),
        ];
    }
}
