<?php

namespace App\Filament\Pages;

use App\Models\Firma;
use App\Models\IsIzinFormu as IsIzinFormuModel;
use App\Models\Taseron;
use App\Models\TaseronBelgesi;
use App\Models\TaseronCalisani;
use App\Models\TaseronSahaGiris;
use App\Models\TespitOneriDefteri as TespitOneriDefteriModel;
use Illuminate\Support\Facades\Schema;
use App\Support\TaseronUretici;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Support\Enums\Width;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Taşeron / Alt İşveren Yönetimi (isgsuite "Taşeron Yönetimi") — işyeri
 * bazında alt işveren ve taşeron firmaları: sözleşme, çalışan (ana personel
 * sayısına eklenmez), belge + geçerlilik ve iş izni bağları; uygunluk eksikleri
 * ve Uygunluk Raporu PDF'i.
 */
class TaseronYonetimi extends Page
{
    use \App\Filament\Concerns\AileAnaSayfasi;
    use \App\Filament\Concerns\SinirliErisim;

    protected string $view = 'filament.pages.taseron-yonetimi';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-building-office';

    /** Sidebar ekrana sığsın diye Genel grubunda (31.10.2026 kullanıcı isteği). */
    protected static string|UnitEnum|null $navigationGroup = '1. Firma ve Yasal Kimlik';

    protected static ?int $navigationSort = 6;

    protected static ?string $slug = 'taseron-yonetimi';

    protected static ?string $title = 'Taşeron / Alt İşveren Yönetimi';

    /** Menüde "Dış Paydaş" tek girişi; Ziyaretçi sekme şeridinden açılır (App\Support\SayfaAileleri, 'dis_paydas'). */
    protected static ?string $navigationLabel = 'Dış Paydaş';

    /** Liste filtresi (boş = tüm işyerleri). */
    #[Url(as: 'firma')]
    public ?int $firmaId = null;

    public bool $pasifleriGoster = false;

    /** "Yönet" ile açılan taşeron. */
    public ?int $seciliId = null;

    // --- Çalışan ekleme formu ---
    public ?string $calisanAd = null;

    public ?string $calisanGorev = null;

    public ?string $calisanTc = null;

    public ?string $calisanIseGiris = null;

    public ?string $calisanEgitim = null;

    public ?string $calisanSaglik = null;

    public ?string $calisanMykBitis = null;

    public ?int $baglanacakIzinId = null;

    // --- Saha Giriş / Çıkış & Belge Kapısı ("Şu An Sahada Kim Var?") ---
    public ?int $girisCalisanId = null;

    public bool $girisEksikOnayi = false;

    public ?string $girisEksikNotu = null;

    public function mount(): void
    {
        if (! $this->firmaId && ($firmaId = \App\Support\KomutaFirma::baslangic($this->firmalar))) {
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
        return Firma::calismaPortfoyu()
            ->where('aktif', true)
            ->orderBy('unvan')
            ->secenekler()
            ->all();
    }

    /** @return Collection<int, Taseron> */
    #[Computed]
    public function taseronlar(): Collection
    {
        return Taseron::query()
            ->whereIn('firma_id', array_keys($this->firmalar))
            ->when($this->firmaId, fn ($q) => $q->where('firma_id', $this->firmaId))
            ->when(! $this->pasifleriGoster, fn ($q) => $q->where('aktif', true))
            ->with(['firma', 'calisanlar', 'belgeler'])
            ->orderByDesc('aktif')
            ->orderBy('unvan')
            ->get();
    }

    #[Computed]
    public function secili(): ?Taseron
    {
        return $this->seciliId
            ? Taseron::query()
                ->whereIn('firma_id', array_keys($this->firmalar))
                ->with(['firma', 'calisanlar', 'belgeler', 'isIzinleri'])
                ->find($this->seciliId)
            : null;
    }

    /** Seçili taşeronun işyerindeki, henüz bağlanmamış iş izinleri. */
    #[Computed]
    public function baglanabilirIzinler(): array
    {
        if (! $this->secili) {
            return [];
        }

        $bagli = $this->secili->isIzinleri->pluck('id')->all();

        return IsIzinFormuModel::query()
            ->where('firma_id', $this->secili->firma_id)
            ->whereNotIn('id', $bagli)
            ->latest('baslangic')->latest('id')
            ->get()
            ->mapWithKeys(fn (IsIzinFormuModel $f) => [$f->id => trim(($f->izin_no ?: '#'.$f->id).' — '.($f->calisma_alani ?: 'Alan belirtilmemiş')
                .($f->baslangic ? ' ('.$f->baslangic->format('d.m.Y').')' : ''))])
            ->all();
    }

    private function yenile(): void
    {
        unset($this->taseronlar, $this->secili, $this->baglanabilirIzinler);
    }

    private function taseron(int $id): Taseron
    {
        return Taseron::query()->whereIn('firma_id', array_keys($this->firmalar))->findOrFail($id);
    }

    public function updatedFirmaId(): void
    {
        \App\Support\KomutaFirma::sec($this->firmaId);
        $this->yenile();
    }

    public function updatedPasifleriGoster(): void
    {
        $this->yenile();
    }

    public function yonet(int $id): void
    {
        $this->seciliId = $this->taseron($id)->id;
        $this->reset('calisanAd', 'calisanGorev', 'calisanTc', 'calisanIseGiris', 'calisanEgitim', 'calisanSaglik', 'baglanacakIzinId');
        $this->yenile();
    }

    public function kapat(): void
    {
        $this->seciliId = null;
        $this->yenile();
    }

    /*
    |--------------------------------------------------------------------------
    | Taşeron kaydı
    |--------------------------------------------------------------------------
    */

    /** @return array<int, mixed> */
    private function taseronSemasi(bool $yeni): array
    {
        return [
            Section::make('Firma bilgileri')->schema([
                Grid::make(2)->schema([
                    Select::make('firma_id')
                        ->label('İşyeri (asıl işveren)')
                        ->options(fn () => $this->firmalar)
                        ->searchable()
                        ->required()
                        ->visible($yeni),
                    Select::make('tur')->label('Tür')->options(config('isg.taseron.turler'))->required(),
                    TextInput::make('unvan')->label('Taşeron / alt işveren ünvanı')->required()->maxLength(255),
                    TextInput::make('faaliyet')->label('Yaptığı iş / faaliyet')->placeholder('Örn. Elektrik tesisatı, temizlik, kaba inşaat')->maxLength(255),
                    TextInput::make('vergi_no')->label('Vergi no')->maxLength(255),
                    TextInput::make('sgk_sicil_no')->label('SGK işyeri sicil no (alt işveren)')->maxLength(255),
                    Select::make('tehlike_sinifi')
                        ->label('Tehlike sınıfı')
                        ->options(config('isg.tehlike_siniflari'))
                        ->placeholder('İşyerininki kullanılsın')
                        ->helperText('Çalışan eğitim / sağlık raporu geçerliliği buna göre hesaplanır.'),
                ]),
            ]),
            Section::make('Sözleşme ve iletişim')->schema([
                Grid::make(2)->schema([
                    TextInput::make('sozlesme_no')->label('Sözleşme no')->maxLength(255),
                    DatePicker::make('sozlesme_baslangic')->label('Onay / sözleşme başlangıç')
                        ->default(fn () => now()->toDateString()),
                    DatePicker::make('sozlesme_bitis')->label('Sözleşme bitiş tarihi')
                        ->default(fn () => now()->addMonthsNoOverflow(Taseron::ONAY_SURESI_AY)->toDateString())
                        ->afterOrEqual('sozlesme_baslangic')
                        ->helperText('6 aydan uzun süren alt işveren sözleşmelerinde 6331 m.22/2 ortak İSG Kurulu yükümlülüğü otomatik değerlendirilir.'),
                    TextInput::make('yetkili')->label('Yetkili')->maxLength(255),
                    TextInput::make('telefon')->label('Telefon')->tel()->maxLength(255),
                    TextInput::make('eposta')->label('E-posta')->email()->maxLength(255),
                    TextInput::make('isg_uzmani')->label('Taşeronun İSG uzmanı')->maxLength(255),
                    TextInput::make('isyeri_hekimi')->label('Taşeronun işyeri hekimi')->maxLength(255),
                ]),
            ]),
            Textarea::make('ilk_calisanlar')
                ->label('İlk çalışanlar (isteğe bağlı)')
                ->helperText('Her satıra bir kişi: "Ad Soyad - Görev". Çalışanlar ana personel listesine eklenmez.')
                ->rows(3)
                ->visible($yeni),
            Textarea::make('notlar')->label('Notlar')->rows(2),
        ];
    }

    private function yazmaYetkisiKontrol(): void
    {
        abort_if((bool) Filament::auth()->user()?->hekimMi(), 403, 'İşyeri Hekimi Dış Paydaş / Taşeron kayıtlarını değiştiremez (yalnız görüntüleme).');
    }

    public function yeniTaseronAction(): Action
    {
        return Action::make('yeniTaseron')
            ->visible(fn () => ! (bool) Filament::auth()->user()?->hekimMi())
            ->label('Yeni Taşeron / Alt İşveren')
            ->icon('heroicon-o-plus')
            ->modalHeading('Taşeron / Alt İşveren Kaydı')
            ->modalWidth(Width::FourExtraLarge)
            ->modalSubmitActionLabel('Kaydet')
            ->fillForm(fn (): array => [
                'firma_id' => $this->firmaId,
                'tur' => 'alt_isveren',
                'sozlesme_baslangic' => now()->toDateString(),
                'sozlesme_bitis' => now()->addMonthsNoOverflow(Taseron::ONAY_SURESI_AY)->toDateString(),
            ])
            ->schema(fn () => $this->taseronSemasi(true))
            ->action(function (array $data): void {
                abort_unless(array_key_exists((int) $data['firma_id'], $this->firmalar), 403);

                if (blank($data['sozlesme_baslangic'] ?? null)) {
                    $data['sozlesme_baslangic'] = now()->toDateString();
                }
                if (blank($data['sozlesme_bitis'] ?? null) && ($data['tur'] ?? null) !== 'ziyaretci_firma') {
                    $data['sozlesme_bitis'] = \Illuminate\Support\Carbon::parse($data['sozlesme_baslangic'])
                        ->addMonthsNoOverflow(Taseron::ONAY_SURESI_AY)
                        ->toDateString();
                }

                $ilk = $data['ilk_calisanlar'] ?? null;
                unset($data['ilk_calisanlar']);

                $t = Taseron::create($data);

                foreach (preg_split('/\r?\n/', (string) $ilk) as $satir) {
                    [$ad, $gorev] = array_pad(array_map('trim', preg_split('/\s+[-–]\s+/u', trim($satir), 2)), 2, null);
                    if (filled($ad)) {
                        $t->calisanlar()->create(['ad_soyad' => $ad, 'gorev' => $gorev ?: null]);
                    }
                }

                $this->seciliId = $t->id;
                $this->yenile();

                Notification::make()->title($t->unvan.' kaydedildi')->body($t->turEtiketi().' — '.$t->firma->unvan)->success()->send();
            });
    }

    public function taseronDuzenleAction(): Action
    {
        return Action::make('taseronDuzenle')
            ->visible(fn () => ! (bool) Filament::auth()->user()?->hekimMi())
            ->label('Bilgileri Düzenle')
            ->icon('heroicon-o-pencil-square')
            ->modalHeading('Taşeron / Alt İşveren Bilgileri')
            ->modalWidth(Width::FourExtraLarge)
            ->fillForm(function (): array {
                $t = $this->taseron($this->seciliId);

                return collect($t->getAttributes())
                    ->map(fn ($v, string $k) => $t->getAttribute($k) instanceof \DateTimeInterface ? $t->getAttribute($k)->format('Y-m-d') : $v)
                    ->all();
            })
            ->schema(fn () => $this->taseronSemasi(false))
            ->action(function (array $data): void {
                $this->taseron($this->seciliId)->update($data);
                $this->yenile();

                Notification::make()->title('Bilgiler güncellendi')->success()->send();
            });
    }

    public function aktiflikDegistir(): void
    {
        $this->yazmaYetkisiKontrol();
        $t = $this->taseron($this->seciliId);
        $t->update(['aktif' => ! $t->aktif]);
        $this->yenile();

        Notification::make()->title($t->unvan.($t->aktif ? ' aktifleştirildi' : ' pasife alındı'))->success()->send();
    }

    /** Taşeronun 6 aylık çalışma onayını bugünden itibaren yeniden başlatır / yeniler. */
    public function altiAyOnayla(?int $id = null): void
    {
        $this->yazmaYetkisiKontrol();
        $t = $this->taseron($id ?? $this->seciliId);
        $t->altiAyOnayla();
        \App\Support\DenetimKaydedici::kaydet('Taşeron Yönetimi', 'onayladi', $t->unvan.' — 6 aylık onay yenilendi (bitiş: '.$t->sozlesme_bitis?->format('d.m.Y').')', $t->firma_id, Taseron::class, $t->id);
        $this->yenile();

        Notification::make()
            ->title($t->unvan.' — 6 aylık onay verildi')
            ->body('Yeni geçerlilik bitiş tarihi: '.$t->sozlesme_bitis?->format('d.m.Y'))
            ->success()
            ->send();
    }

    /** Süresi dolan veya eski taşeron self-servis başvuru linkini yeni token + 6 ay ile yeniler. */
    public function basvuruLinkYenile(int $id): void
    {
        $b = \App\Models\TaseronBasvurusu::query()
            ->whereIn('firma_id', array_keys($this->firmalar))
            ->findOrFail($id);

        $b->forceFill([
            'token' => \Illuminate\Support\Str::random(36),
            'durum' => 'link_acik',
            'ret_nedeni' => null,
            'created_at' => now(),
        ])->save();

        unset($this->basvurular);
        Notification::make()
            ->title('Başvuru linki 6 ay için yenilendi')
            ->body($b->basvuruLinki())
            ->success()
            ->send();
    }

    public function taseronSil(): void
    {
        $this->yazmaYetkisiKontrol();
        $t = $this->taseron($this->seciliId);
        $t->delete();
        $this->seciliId = null;
        $this->yenile();

        Notification::make()->title($t->unvan.' silindi')->success()->send();
    }

    public function uygunlukRaporu()
    {
        return TaseronUretici::uygunlukPdf($this->taseron($this->seciliId));
    }

    /** Örnek form PDF'i: 'taahhut' (İSG taahhütnamesi) veya 'ziyaretci' (ziyaretçi bilgilendirme). */
    public function ornekForm(string $form)
    {
        return TaseronUretici::ornekFormPdf($this->taseron($this->seciliId), $form);
    }

    /** Taşeron/alt işveren uygunsuzluklarını 6331 m.23 koordinasyon görevi gereği DÖF'e aktarır. */
    public function eksikleriDofaAktar(): void
    {
        $t = $this->taseron($this->seciliId);
        $eksikler = $t->eksikler();

        if ($eksikler === []) {
            Notification::make()->title('Aktarılacak taşeron eksiği yok')->warning()->send();

            return;
        }

        $maddeler = array_map(fn (string $e): array => [
            'tespit' => 'Taşeron / Alt İşveren uygunsuzluğu ('.$t->unvan.'): '.$e,
            'oncelik' => 'yuksek',
            'oneri' => '6331 sayılı Kanun m.23 ve Alt İşverenlik Yönetmeliği gereği ilgili belge/eğitim/sağlık eksiği giderilmeden saha çalışmasına izin verilmemeli, taşeron yetkilisine yazılı tebliğ yapılmalıdır.',
            'sorumlu' => $t->yetkili ?: $t->unvan,
            'termin' => now()->addDays(7)->toDateString(),
            'durum' => 'acik',
        ], $eksikler);

        session([
            'dof_aktarim' => [
                'firma_id' => $t->firma_id,
                'kaynak' => 'Taşeron / Alt İşveren Yönetimi',
                'maddeler' => $maddeler,
            ],
        ]);

        $this->redirect(DofOlustur::getUrl());
    }

    /** Taşeron/alt işveren eksiklerini firmanın Onaylı Defterine (6331 m.23 dayanağıyla) işler. */
    public function eksikleriDeftereAktar(): void
    {
        $t = $this->taseron($this->seciliId);
        $eksikler = $t->eksikler();

        if ($eksikler === []) {
            Notification::make()->title('Deftere işlenecek taşeron eksiği yok')->warning()->send();

            return;
        }

        $defter = TespitOneriDefteriModel::firmaIcin($t->firma);
        $mevcut = $defter->maddeler ?? [];

        foreach ($eksikler as $e) {
            $mevcut[] = [
                'tespit' => 'Taşeron / Alt İşveren uygunsuzluğu ('.$t->unvan.'): '.$e,
                'oneri' => 'İlgili taşeron / alt işveren yetkilisine yazılı bildirim yapılarak eksik belge/eğitim/sağlık kayıtları tamamlanmalı; eksikler giderilmeden saha çalışması başlatılmamalıdır.',
                'dayanak' => '6331 sayılı Kanun m.23 (Koordinasyon) · Alt İşverenlik Yönetmeliği',
                'oncelik' => 'yuksek',
                'foto_yolu' => null,
            ];
        }

        $defter->update(['maddeler' => $mevcut]);

        Notification::make()
            ->title(count($eksikler).' taşeron eksiği Onaylı Deftere işlendi')
            ->success()
            ->send();

        $this->redirect(TespitOneriDefteri::getUrl(['firma' => $t->firma_id]));
    }

    /*
    |--------------------------------------------------------------------------
    | Çalışanlar
    |--------------------------------------------------------------------------
    */

    public function calisanEkle(): void
    {
        $this->yazmaYetkisiKontrol();
        $t = $this->taseron($this->seciliId);

        if (blank($this->calisanAd)) {
            Notification::make()->title('Ad soyad zorunlu')->danger()->send();

            return;
        }

        $t->calisanlar()->create([
            'ad_soyad' => trim($this->calisanAd),
            'gorev' => $this->calisanGorev,
            'tc_maskeli' => TaseronCalisani::maskele($this->calisanTc),
            'ise_giris' => $this->calisanIseGiris ?: null,
            'isg_egitim_tarihi' => $this->calisanEgitim ?: null,
            'saglik_raporu_tarihi' => $this->calisanSaglik ?: null,
            'myk_belge_bitis_tarihi' => $this->calisanMykBitis ?: null,
        ]);

        $this->reset('calisanAd', 'calisanGorev', 'calisanTc', 'calisanIseGiris', 'calisanEgitim', 'calisanSaglik', 'calisanMykBitis');
        $this->yenile();
    }

    /** Şu an sahada ("İçeride") olan taşeron çalışanları. @return Collection<int, TaseronSahaGiris> */
    #[Computed]
    public function sahadakiTaseronlar(): Collection
    {
        if (! Schema::hasTable('taseron_saha_girisleri')) {
            return collect();
        }

        return TaseronSahaGiris::query()
            ->iceride()
            ->whereIn('firma_id', array_keys($this->firmalar))
            ->when($this->firmaId, fn ($q) => $q->where('firma_id', $this->firmaId))
            ->with(['firma:id,unvan', 'taseron:id,unvan,firma_id,tehlike_sinifi', 'calisan.taseron.firma'])
            ->orderByDesc('giris_zamani')
            ->get();
    }

    /** Saha girişi yapılabilecek aktif taşeron çalışanları (halihazırda içeride olanlar hariç). @return Collection<int, TaseronCalisani> */
    #[Computed]
    public function girisYapabilecekCalisanlar(): Collection
    {
        $icerideIdler = $this->sahadakiTaseronlar->pluck('taseron_calisani_id')->all();

        return TaseronCalisani::query()
            ->where('aktif', true)
            ->when($icerideIdler !== [], fn ($q) => $q->whereNotIn('id', $icerideIdler))
            ->whereHas('taseron', fn ($q) => $q
                ->where('aktif', true)
                ->whereIn('firma_id', array_keys($this->firmalar))
                ->when($this->firmaId, fn ($f) => $f->where('firma_id', $this->firmaId))
            )
            ->with(['taseron.firma'])
            ->orderBy('ad_soyad')
            ->get();
    }

    /** Giriş için seçilen taşeron çalışanının anlık belge kapısı durumu. */
    #[Computed]
    public function seciliGirisCalisanDurumu(): ?array
    {
        if (! $this->girisCalisanId) {
            return null;
        }

        $c = $this->girisYapabilecekCalisanlar->firstWhere('id', (int) $this->girisCalisanId);

        return $c ? $c->sahaGirisDurumu() : null;
    }

    public function updatedGirisCalisanId(): void
    {
        $this->girisEksikOnayi = false;
        $this->girisEksikNotu = null;
        unset($this->seciliGirisCalisanDurumu);
    }

    public function sahaGirisiAc(): void
    {
        $this->yazmaYetkisiKontrol();
        if (! Schema::hasTable('taseron_saha_girisleri')) {
            return;
        }

        $calisan = TaseronCalisani::query()
            ->where('aktif', true)
            ->whereHas('taseron', fn ($q) => $q->whereIn('firma_id', array_keys($this->firmalar)))
            ->with('taseron.firma')
            ->find($this->girisCalisanId);

        if (! $calisan) {
            $this->addError('giris', 'Lütfen giriş yapacak bir taşeron çalışanı seçin.');
            Notification::make()->title('Çalışan seçilmedi')->danger()->send();

            return;
        }

        $durum = $calisan->sahaGirisDurumu();
        if (! $durum['giris_yapabilir'] && ! $this->girisEksikOnayi) {
            $mesaj = $calisan->ad_soyad.' — Belgesi Eksik / Giriş Engelli: '.implode('; ', $durum['eksikler']);
            $this->addError('giris', $mesaj);
            Notification::make()
                ->title('Belge Kapısı: Giriş Engellendi')
                ->body($mesaj.'. Devam etmek için sorumlu onay kutusunu işaretlemelisiniz.')
                ->danger()
                ->persistent()
                ->send();

            return;
        }

        TaseronSahaGiris::create([
            'firma_id' => $calisan->taseron->firma_id,
            'taseron_id' => $calisan->taseron_id,
            'taseron_calisani_id' => $calisan->id,
            'giris_zamani' => now(),
            'belge_durumu' => $durum['giris_yapabilir'] ? 'uygun' : 'belgesi_eksik',
            'eksik_onayi_verildi' => ! $durum['giris_yapabilir'] && $this->girisEksikOnayi,
            'eksik_onay_notu' => ! $durum['giris_yapabilir'] ? trim((string) $this->girisEksikNotu) ?: null : null,
        ]);

        $this->reset('girisCalisanId', 'girisEksikOnayi', 'girisEksikNotu');
        unset($this->sahadakiTaseronlar, $this->girisYapabilecekCalisanlar, $this->seciliGirisCalisanDurumu);

        Notification::make()
            ->title($calisan->ad_soyad.' için saha girişi açıldı')
            ->color($durum['giris_yapabilir'] ? 'success' : 'warning')
            ->send();
    }

    public function sahaCikisiYap(int $girisId): void
    {
        $this->yazmaYetkisiKontrol();
        if (! Schema::hasTable('taseron_saha_girisleri')) {
            return;
        }

        $kayit = TaseronSahaGiris::query()
            ->iceride()
            ->whereIn('firma_id', array_keys($this->firmalar))
            ->with('calisan')
            ->findOrFail($girisId);

        $kayit->cikisYap();
        unset($this->sahadakiTaseronlar, $this->girisYapabilecekCalisanlar, $this->seciliGirisCalisanDurumu);

        Notification::make()
            ->title(($kayit->calisan?->ad_soyad ?? 'Taşeron çalışanı').' için çıkış kaydedildi')
            ->success()
            ->send();
    }

    private function calisan(int $id): TaseronCalisani
    {
        return $this->taseron($this->seciliId)->calisanlar()->findOrFail($id);
    }

    public function calisanAktiflik(int $id): void
    {
        $c = $this->calisan($id);
        $c->update(['aktif' => ! $c->aktif]);
        $this->yenile();
    }

    public function calisanSil(int $id): void
    {
        $this->yazmaYetkisiKontrol();
        $this->calisan($id)->delete();
        $this->yenile();
    }

    public function calisanDuzenleAction(): Action
    {
        return Action::make('calisanDuzenle')
            ->label('Düzenle')
            ->modalHeading('Taşeron Çalışanı')
            ->modalWidth(Width::TwoExtraLarge)
            ->fillForm(function (array $arguments): array {
                $c = $this->calisan($arguments['id']);

                return [
                    'ad_soyad' => $c->ad_soyad,
                    'gorev' => $c->gorev,
                    'tc_maskeli' => $c->tc_maskeli,
                    'ise_giris' => $c->ise_giris?->toDateString(),
                    'isg_egitim_tarihi' => $c->isg_egitim_tarihi?->toDateString(),
                    'saglik_raporu_tarihi' => $c->saglik_raporu_tarihi?->toDateString(),
                    'myk_belge_bitis_tarihi' => $c->myk_belge_bitis_tarihi?->toDateString(),
                ];
            })
            ->schema([
                Grid::make(2)->schema([
                    TextInput::make('ad_soyad')->label('Ad soyad')->required(),
                    TextInput::make('gorev')->label('Görev'),
                    TextInput::make('tc_maskeli')->label('Kimlik no (maskelenir)'),
                    DatePicker::make('ise_giris')->label('İşe giriş'),
                    DatePicker::make('isg_egitim_tarihi')->label('Son İSG eğitimi'),
                    DatePicker::make('saglik_raporu_tarihi')->label('Son sağlık raporu'),
                    DatePicker::make('myk_belge_bitis_tarihi')->label('MYK belge bitiş tarihi (opsiyonel)'),
                ]),
            ])
            ->action(function (array $data, array $arguments): void {
                $data['tc_maskeli'] = TaseronCalisani::maskele($data['tc_maskeli'] ?? null);
                $this->calisan($arguments['id'])->update($data);
                $this->yenile();
            });
    }

    /*
    |--------------------------------------------------------------------------
    | Belgeler
    |--------------------------------------------------------------------------
    */

    public function belgeEkleAction(): Action
    {
        return Action::make('belgeEkle')
            ->label('Belge Ekle')
            ->icon('heroicon-o-paper-clip')
            ->modalHeading('Taşeron Belgesi')
            ->modalWidth(Width::TwoExtraLarge)
            ->schema([
                Grid::make(2)->schema([
                    Select::make('tur')
                        ->label('Belge türü')
                        ->options(collect(config('isg.taseron.belge_turleri'))->map(fn (array $b) => $b['ad'])->all())
                        ->required(),
                    TextInput::make('baslik')->label('Belge başlığı (isteğe bağlı)'),
                    DatePicker::make('gecerlilik_sonu')->label('Geçerlilik sonu')->helperText('Süresiz belgede boş bırakın'),
                    TextInput::make('notu')->label('Not'),
                ]),
                FileUpload::make('dosya')
                    ->label('Dosya')
                    ->disk('public')
                    ->directory(fn () => 'taseron/'.$this->taseron($this->seciliId)->firma_id)
                    ->preserveFilenames()
                    ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png',
                        'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                        'application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])
                    ->maxSize(20480),
            ])
            ->action(function (array $data): void {
                $t = $this->taseron($this->seciliId);
                $yol = $data['dosya'] ?? null;

                $t->belgeler()->create([
                    'tur' => $data['tur'],
                    'baslik' => $data['baslik'] ?: null,
                    'gecerlilik_sonu' => $data['gecerlilik_sonu'] ?: null,
                    'notu' => $data['notu'] ?: null,
                    'dosya_yolu' => $yol,
                    'dosya_adi' => $yol ? basename($yol) : null,
                    'boyut' => $yol && Storage::disk('public')->exists($yol) ? Storage::disk('public')->size($yol) : null,
                ]);

                $this->yenile();

                Notification::make()->title('Belge eklendi')->success()->send();
            });
    }

    private function belge(int $id): TaseronBelgesi
    {
        return $this->taseron($this->seciliId)->belgeler()->findOrFail($id);
    }

    public function belgeIndir(int $id)
    {
        $b = $this->belge($id);

        if (! $b->dosya_yolu || ! Storage::disk('public')->exists($b->dosya_yolu)) {
            Notification::make()->title('Dosya bulunamadı')->danger()->send();

            return null;
        }

        return Storage::disk('public')->download($b->dosya_yolu, $b->dosya_adi);
    }

    public function belgeSil(int $id): void
    {
        $this->yazmaYetkisiKontrol();
        $this->belge($id)->delete();
        $this->yenile();
    }

    /*
    |--------------------------------------------------------------------------
    | İş izni bağları — iş izni kaydını değiştirmez, yalnız bağ kurar.
    |--------------------------------------------------------------------------
    */

    public function izinBagla(): void
    {
        $t = $this->taseron($this->seciliId);

        if (! $this->baglanacakIzinId || ! array_key_exists($this->baglanacakIzinId, $this->baglanabilirIzinler)) {
            Notification::make()->title('Bir iş izni seçin')->danger()->send();

            return;
        }

        $t->isIzinleri()->syncWithoutDetaching([$this->baglanacakIzinId]);
        $this->baglanacakIzinId = null;
        $this->yenile();

        Notification::make()->title('İş izni taşerona bağlandı')->success()->send();
    }

    public function izinBagKaldir(int $izinId): void
    {
        $this->taseron($this->seciliId)->isIzinleri()->detach($izinId);
        $this->yenile();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('koordinasyonPdf')
                ->label('Koordinasyon Tutanağı (PDF)')
                ->icon('heroicon-o-document-text')
                ->color('info')
                ->visible(fn () => (bool) $this->firmaId)
                ->action(function () {
                    $firma = Firma::calismaPortfoyu()->find($this->firmaId);

                    return $firma ? \App\Support\TaseronKoordinasyonUretici::pdf($firma) : null;
                }),

            Action::make('koordinasyonWord')
                ->label('Koordinasyon (Word)')
                ->icon('heroicon-o-document-arrow-down')
                ->color('gray')
                ->visible(fn () => (bool) $this->firmaId)
                ->action(function () {
                    $firma = Firma::calismaPortfoyu()->find($this->firmaId);

                    return $firma ? \App\Support\TaseronKoordinasyonUretici::word($firma) : null;
                }),

            Action::make('basvuruLinkiUret')
                ->label('Taşeron Başvuru Linki / QR Üret')
                ->icon('heroicon-o-qr-code')
                ->color('primary')
                ->visible(fn () => ! (bool) Filament::auth()->user()?->hekimMi())
                ->modalHeading('Self-Servis Taşeron Başvuru Linki Oluştur')
                ->modalDescription('Seçilen işyeri için benzersiz bir başvuru linki ve QR kod üretilir. Taşeron şifre açmadan kendi firma bilgisini ve İSG evraklarını yükler; onayınızla taşeron siciline aktarılır.')
                ->schema([
                    Select::make('firma_id')
                        ->label('Ana İşyeri')
                        ->options(fn () => $this->firmalar)
                        ->default(fn () => $this->firmaId)
                        ->required(),
                    TextInput::make('unvan')->label('Beklenen Taşeron Adı (opsiyonel)')->maxLength(200),
                ])
                ->modalSubmitActionLabel('Link & QR Oluştur')
                ->action(function (array $data): void {
                    abort_unless(array_key_exists((int) $data['firma_id'], $this->firmalar), 403);
                    $b = \App\Models\TaseronBasvurusu::create([
                        'firma_id' => (int) $data['firma_id'],
                        'unvan' => trim((string) ($data['unvan'] ?? '')) ?: null,
                        'durum' => 'link_acik',
                    ]);
                    unset($this->basvurular);
                    Notification::make()
                        ->title('Taşeron başvuru linki hazır')
                        ->body($b->basvuruLinki())
                        ->success()
                        ->persistent()
                        ->send();
                }),

            Action::make('liste_excel')
                ->label('Excel')
                ->icon('heroicon-o-table-cells')
                ->color('gray')
                ->visible(fn () => $this->taseronlar->isNotEmpty())
                ->action(fn () => TaseronUretici::listeExcel($this->taseronlar)),
        ];
    }

    /** Self-servis taşeron başvuru linkleri ve gelen evrak başvuruları (K2). */
    #[Computed]
    public function basvurular(): Collection
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('taseron_basvurulari')) {
            return collect();
        }

        return \App\Models\TaseronBasvurusu::query()
            ->whereIn('firma_id', array_keys($this->firmalar))
            ->when($this->firmaId, fn ($q) => $q->where('firma_id', $this->firmaId))
            ->with('firma:id,unvan')
            ->latest('id')
            ->limit(20)
            ->get();
    }

    /** Gelen taşeron başvurusunu onaylayıp doğrudan Taseron + TaseronBelgesi kaydına aktarır (K2). */
    public function basvuruOnayla(int $id): void
    {
        $b = \App\Models\TaseronBasvurusu::query()
            ->whereIn('firma_id', array_keys($this->firmalar))
            ->findOrFail($id);

        if ($b->durum === 'onaylandi') {
            Notification::make()->title('Bu başvuru zaten onaylanmış')->warning()->send();

            return;
        }

        if (! $b->unvan) {
            Notification::make()->title('Taşeron henüz formu doldurmamış')->warning()->send();

            return;
        }

        $taseron = \Illuminate\Support\Facades\DB::transaction(function () use ($b): Taseron {
            $baslangic = now()->startOfDay();
            $taseron = Taseron::create([
                'firma_id' => $b->firma_id,
                'tur' => 'taseron',
                'unvan' => $b->unvan,
                'vergi_no' => $b->vergi_no,
                'faaliyet' => $b->faaliyet,
                'yetkili' => $b->yetkili_ad,
                'telefon' => $b->telefon,
                'eposta' => $b->eposta,
                'sozlesme_baslangic' => $baslangic->toDateString(),
                'sozlesme_bitis' => $baslangic->copy()->addMonthsNoOverflow(Taseron::ONAY_SURESI_AY)->toDateString(),
                'aktif' => true,
            ]);

            foreach ((array) ($b->yuklenen_belgeler ?? []) as $blg) {
                TaseronBelgesi::create([
                    'taseron_id' => $taseron->id,
                    'tur' => $blg['tur'] ?? 'diger',
                    'gecerlilik_sonu' => filled($blg['gecerlilik_sonu'] ?? null) ? $blg['gecerlilik_sonu'] : null,
                    'notu' => filled($blg['tarih'] ?? null) ? 'Başvuru yükleme tarihi: '.$blg['tarih'] : null,
                    'dosya_yolu' => $blg['dosya'] ?? null,
                    'dosya_adi' => $blg['ad'] ?? 'Belge',
                ]);
            }

            $b->update([
                'taseron_id' => $taseron->id,
                'durum' => 'onaylandi',
                'incelenme_at' => now(),
            ]);

            return $taseron;
        });

        unset($this->basvurular, $this->taseronlar);
        $this->seciliId = $taseron->id;
        Notification::make()->title('Taşeron onaylandı ve sicile aktarıldı')->body($taseron->unvan.' + '.count((array) $b->yuklenen_belgeler).' evrak kaydedildi.')->success()->send();
    }

    public function basvuruReddetAction(): Action
    {
        return Action::make('basvuruReddet')
            ->modalHeading('Taşeron Başvurusundan Eksik / Revizyon İste')
            ->schema([
                Textarea::make('ret_nedeni')->label('Eksik / Reddetme Nedeni')->rows(3)->required(),
            ])
            ->modalSubmitActionLabel('Eksik Bildir')
            ->action(function (array $data, array $arguments): void {
                $b = \App\Models\TaseronBasvurusu::query()
                    ->whereIn('firma_id', array_keys($this->firmalar))
                    ->findOrFail((int) ($arguments['id'] ?? 0));

                $b->update([
                    'durum' => 'reddedildi',
                    'ret_nedeni' => trim($data['ret_nedeni']),
                    'incelenme_at' => now(),
                ]);
                unset($this->basvurular);
                Notification::make()->title('Eksik talebi taşeron portalına yansıtıldı')->warning()->send();
            });
    }
}
