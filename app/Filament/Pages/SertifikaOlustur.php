<?php

namespace App\Filament\Pages;

use App\Models\Calisan;
use App\Models\Firma;
use App\Models\Sertifika;
use App\Support\EgitimIcerikOlusturucu;
use App\Support\KatilimciExcelOkuyucu;
use App\Filament\Support\CiktiBicimi;
use App\Filament\Support\ImzaSecenegi;
use App\Filament\Support\PdfIndirmeSecenegi;
use App\Support\SertifikaUretici;
use App\Support\SertifikaYildizGrupUretici;
use BackedEnum;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\WithFileUploads;
use UnitEnum;

use App\Filament\Concerns\SinirliErisim;
/**
 * Sertifika Oluştur — isgpratik 66-68.jpg. 4 tip (İSG / Yüksekte Çalışma /
 * Kapalı Alan / Yangın); İSG tipi çoklu eğitici (İGU + İşyeri Hekimi, isg.egitim
 * 'genel' içeriği), diğerleri tek eğitici + sabit özel başlık içeriği. Eğitici
 * kaşesi firmaya atanmış İSG Profesyoneli'nden otomatik gelir. Katılımcı
 * başına PDF'te ayrı bir sertifika sayfası üretilir.
 */
class SertifikaOlustur extends Page
{
    use \App\Filament\Concerns\SinirliErisim;
    use \App\Filament\Concerns\KaydetSecenegi;

    use WithFileUploads;

    protected string $view = 'filament.pages.sertifika-olustur';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-check-badge';

    protected static string|UnitEnum|null $navigationGroup = 'Eğitimler';

    /** Menüde gizli — ana sayfasının sekme şeridinden açılır (App\Support\SayfaAileleri). */
    protected static bool $shouldRegisterNavigation = false;

    protected static ?int $navigationSort = 90;

    protected static ?string $slug = 'sertifika';

    protected static ?string $title = 'Sertifika Oluştur';

    protected static ?string $navigationLabel = 'Sertifika Oluştur';

    #[Url(as: 'firma')]
    public ?int $firmaId = null;

    public string $tip = 'isg';

    public string $tur = 'ilk_defa';

    public string $sekil = 'yuz_yuze';

    public ?string $sektorAnahtari = null;

    public int $gunSayisi = 1;

    /** @var array<int, ?string> */
    public array $egitimTarihleri = [null];

    public ?string $gecerlilikTarihi = null;

    public ?string $sureMetni = null;

    public bool $egiticiIguDahil = true;

    public ?string $egiticiIguAdi = null;

    public bool $egiticiHekimDahil = false;

    public ?string $egiticiHekimAdi = null;

    public string $logoKonumu = 'sol';

    public string $cerceve = 'sade';

    public bool $tcMaskele = false;

    /** @var array<int, int> */
    public array $secilenCalisanIdler = [];

    /** @var array<int, array{ad_soyad: string, tc: ?string, gorev: ?string}> */
    public array $manuelKatilimcilar = [];

    public bool $elleEklenenleriFirmayaKaydet = false;

    public ?string $yeniAdSoyad = null;

    public ?string $yeniTc = null;

    public ?string $yeniGorev = null;

    public ?UploadedFile $excelDosya = null;

    /** @var array<int, string> */
    public array $excelHatalar = [];

    /** @var array<string, mixed> EgitimIcerikOlusturucu çıktısı — kullanıcı her maddeyi dahil/hariç bırakıp dakikasını değiştirebilir. */
    public array $icerik = [];

    public function mount(): void
    {
        $this->icerikYenile();

        if ($firmaId = request()->integer('firma') ?: \App\Support\KomutaFirma::baslangic($this->firmalar)) {
            $this->firmaId = $firmaId;
            $this->updatedFirmaId();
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

    /** @return Collection<int, Calisan> */
    #[Computed]
    public function calisanlar(): Collection
    {
        return $this->firma?->calisanlar()->orderBy('ad_soyad')->get() ?? collect();
    }

    #[Computed]
    public function tipler(): array
    {
        return config('isg.sertifika.tipler');
    }

    #[Computed]
    public function tipTanimi(): array
    {
        return config('isg.sertifika.tipler.'.$this->tip, []);
    }

    #[Computed]
    public function cokluEgiticiMi(): bool
    {
        return (bool) ($this->tipTanimi()['coklu_egitici'] ?? false);
    }

    #[Computed]
    public function sektorler(): array
    {
        return EgitimIcerikOlusturucu::sektorler();
    }

    private function icerikYenile(): void
    {
        $anahtar = $this->cokluEgiticiMi ? 'genel' : ($this->tipTanimi()['icerik_anahtari'] ?? 'genel');

        $this->icerik = EgitimIcerikOlusturucu::olustur(
            $anahtar,
            $this->cokluEgiticiMi ? $this->sektorAnahtari : null,
            $this->firma?->tehlike_sinifi ?? 'az_tehlikeli',
            $this->tur === 'tekrar' ? 'tekrar' : 'ilk',
        );
    }

    /** @return Collection<int, Sertifika> */
    #[Computed]
    public function gecmisKayitlar(): Collection
    {
        return $this->firma?->sertifikalar()->latest()->get() ?? collect();
    }

    /*
    |--------------------------------------------------------------------------
    | Form alanları
    |--------------------------------------------------------------------------
    */

    public function updatedFirmaId(): void
    {
        \App\Support\KomutaFirma::sec($this->firmaId);
        $this->kayitUnut();

        unset($this->firma, $this->calisanlar, $this->gecmisKayitlar);
        $this->secilenCalisanIdler = $this->calisanlar->pluck('id')->all();
        $this->egiticiIguAdi = $this->firma?->igu?->ad_soyad;
        $this->egiticiHekimAdi = $this->firma?->isyeriHekimi?->ad_soyad;
        $this->icerikYenile();
    }

    /** Uygulamalı (uzaktan verilemeyen) özel sertifika tipleri — Yönetmelik m.12. */
    public const UYGULAMALI_TIPLER = ['yukseklik', 'kapali_alan', 'yangin', 'kimyasal'];

    public function updatedTip(): void
    {
        unset($this->tipTanimi, $this->cokluEgiticiMi);

        if (! $this->cokluEgiticiMi) {
            $this->sektorAnahtari = null;
            $this->egiticiHekimDahil = false;
        }

        if ($this->sekil === 'uzaktan' && in_array($this->tip, self::UYGULAMALI_TIPLER, true)) {
            $this->sekil = 'yuz_yuze';
        }

        $this->icerikYenile();
    }

    public function updatedSektorAnahtari(): void
    {
        $this->icerikYenile();
    }

    /*
    |--------------------------------------------------------------------------
    | İşyerine özgü konular — kullanıcı ekler / çıkarır / metnini düzenler
    | (Eğitim Katılım ile aynı; sertifika içeriği eğitim içeriğiyle örtüşsün).
    |--------------------------------------------------------------------------
    */

    public function isyerineOzguMaddeEkle(): void
    {
        if (! isset($this->icerik['isyerine_ozgu']['maddeler'])) {
            Notification::make()->title('Önce bir işyerine özgü risk sektörü seçin')->warning()->send();

            return;
        }

        $this->icerik['isyerine_ozgu']['maddeler'][] = ['madde' => '', 'dakika' => 10, 'dahil' => true];
    }

    public function isyerineOzguMaddeCikar(int $index): void
    {
        if (! isset($this->icerik['isyerine_ozgu']['maddeler'][$index])) {
            return;
        }

        unset($this->icerik['isyerine_ozgu']['maddeler'][$index]);
        $this->icerik['isyerine_ozgu']['maddeler'] = array_values($this->icerik['isyerine_ozgu']['maddeler']);
    }

    /**
     * Özel (tek bloklu) başlıklarda kullanıcının eklediği konular (`ek` işaretli)
     * — ör. Fiziksel Risk Etmenleri'ne birden fazla yeni konu.
     */
    public function ozelMaddeEkle(): void
    {
        if (($this->icerik['tip'] ?? null) !== 'ozel') {
            return;
        }

        $this->icerik['maddeler'][] = ['madde' => '', 'dakika' => 15, 'dahil' => true, 'ek' => true];
    }

    public function ozelMaddeCikar(int $index): void
    {
        if (empty($this->icerik['maddeler'][$index]['ek'])) {
            return;
        }

        unset($this->icerik['maddeler'][$index]);
        $this->icerik['maddeler'] = array_values($this->icerik['maddeler']);
    }

    public function updatedTur(): void
    {
        if ($this->tur === 'tekrar' && $this->cokluEgiticiMi) {
            $this->sureMetni = '8 saat';
        }
        $this->icerikYenile();
    }

    public function updatedGunSayisi(): void
    {
        $this->gunSayisi = max(1, min(10, $this->gunSayisi));
        $this->egitimTarihleri = array_pad(array_slice($this->egitimTarihleri, 0, $this->gunSayisi), $this->gunSayisi, null);
    }

    public function gecerlilikOtomatik(string $tehlikeSinifi): void
    {
        $yil = config('isg.sertifika.gecerlilik_yili.'.$tehlikeSinifi, 1);
        $baz = collect($this->egitimTarihleri)->filter()->last() ?? now()->toDateString();

        $this->gecerlilikTarihi = Carbon::parse($baz)->addYears($yil)->toDateString();
    }

    public function calisanToggle(int $id): void
    {
        $this->secilenCalisanIdler = in_array($id, $this->secilenCalisanIdler, true)
            ? array_values(array_diff($this->secilenCalisanIdler, [$id]))
            : [...$this->secilenCalisanIdler, $id];
    }

    public function tumCalisanlar(bool $sec): void
    {
        $this->secilenCalisanIdler = $sec ? $this->calisanlar->pluck('id')->all() : [];
    }

    /*
    |--------------------------------------------------------------------------
    | Katılımcılar — manuel ekleme & Excel toplu yükleme
    |--------------------------------------------------------------------------
    */

    public function manuelEkle(): void
    {
        $this->validate(['yeniAdSoyad' => 'required|string|max:190']);

        $this->manuelKatilimcilar[] = [
            'ad_soyad' => $this->yeniAdSoyad,
            'tc' => $this->yeniTc ?: null,
            'gorev' => $this->yeniGorev ?: null,
        ];

        $this->reset('yeniAdSoyad', 'yeniTc', 'yeniGorev');
    }

    public function manuelCikar(int $index): void
    {
        unset($this->manuelKatilimcilar[$index]);
        $this->manuelKatilimcilar = array_values($this->manuelKatilimcilar);
    }

    public function excelIceAktar(): void
    {
        $this->validate(['excelDosya' => 'required|file|mimes:xlsx,xls,csv']);

        try {
            $sonuc = KatilimciExcelOkuyucu::oku($this->excelDosya->getRealPath());
        } catch (\Throwable $e) {
            Notification::make()->title('Dosya okunamadı')->body($e->getMessage())->danger()->send();

            return;
        }

        $eklenen = 0;

        foreach ($sonuc['katilimcilar'] as $k) {
            $zaten = collect($this->manuelKatilimcilar)->contains(
                fn ($m) => mb_strtolower(trim($m['ad_soyad'])) === mb_strtolower(trim($k['ad_soyad'])),
            );

            if (! $zaten) {
                $this->manuelKatilimcilar[] = $k;
                $eklenen++;
            }
        }

        $this->excelHatalar = $sonuc['hatalar'];
        $this->excelDosya = null;

        Notification::make()->title($eklenen.' katılımcı eklendi')->success()->send();
    }

    public function excelSablonIndir()
    {
        return KatilimciExcelOkuyucu::sablonIndir();
    }

    /** @return array<int, array{ad_soyad: string, tc: ?string, gorev: ?string}> */
    private function katilimcilarTopla(): array
    {
        $firmaCalisanlari = $this->calisanlar
            ->whereIn('id', $this->secilenCalisanIdler)
            ->map(fn (Calisan $c) => [
                'ad_soyad' => $c->ad_soyad,
                'tc' => $c->tc,
                'gorev' => $c->gorev,
            ])
            ->values()
            ->all();

        return [...$firmaCalisanlari, ...$this->manuelKatilimcilar];
    }

    /*
    |--------------------------------------------------------------------------
    | Kaydet & PDF
    |--------------------------------------------------------------------------
    */

    private function kaydet(): ?Sertifika
    {
        if (! $this->firma) {
            Notification::make()->title('Önce firma seçin')->danger()->send();

            return null;
        }

        if (! $this->katilimcilarTopla()) {
            Notification::make()->title('En az bir katılımcı gerekli')->danger()->send();

            return null;
        }

        if ($this->sekil === 'uzaktan' && in_array($this->tip, self::UYGULAMALI_TIPLER, true)) {
            Notification::make()
                ->title('Uygulamalı eğitim uzaktan sertifikalandırılamaz')
                ->body('Yüksekte çalışma, kapalı alan, yangın ve kimyasal gibi uygulamalı eğitimler yüz yüze verilmelidir (Yönetmelik m.12).')
                ->danger()
                ->send();

            return null;
        }

        if ($this->elleEklenenleriFirmayaKaydet) {
            foreach ($this->manuelKatilimcilar as $k) {
                $anahtar = filled($k['tc'] ?? null)
                    ? ['firma_id' => $this->firma->id, 'tc' => $k['tc']]
                    : ['firma_id' => $this->firma->id, 'ad_soyad' => $k['ad_soyad']];

                Calisan::firstOrCreate($anahtar, [
                    'firma_id' => $this->firma->id,
                    'ad_soyad' => $k['ad_soyad'],
                    'tc' => $k['tc'] ?? null,
                    'gorev' => $k['gorev'] ?? null,
                ]);
            }
        }

        $s = $this->kayitIcin(Sertifika::class, [
            'firma_id' => $this->firma->id,
            'tip' => $this->tip,
            'tur' => $this->tur,
            'sekil' => $this->sekil,
            'sektor_anahtari' => $this->cokluEgiticiMi ? $this->sektorAnahtari : null,
            'gun_sayisi' => $this->gunSayisi,
            'egitim_tarihleri' => $this->egitimTarihleri,
            'gecerlilik_tarihi' => $this->gecerlilikTarihi,
            'sure_metni' => $this->sureMetni,
            'egitici_igu_dahil' => $this->cokluEgiticiMi ? $this->egiticiIguDahil : true,
            'egitici_igu_adi' => $this->egiticiIguAdi,
            'egitici_igu_kase' => $this->firma->igu?->kase_gorseli,
            'egitici_hekim_dahil' => $this->cokluEgiticiMi && $this->egiticiHekimDahil,
            'egitici_hekim_adi' => $this->cokluEgiticiMi ? $this->egiticiHekimAdi : null,
            'egitici_hekim_kase' => $this->cokluEgiticiMi && $this->egiticiHekimDahil ? $this->firma->isyeriHekimi?->kase_gorseli : null,
            'logo_konumu' => $this->logoKonumu,
            'cerceve' => $this->cerceve,
            'konu_icerigi' => EgitimIcerikOlusturucu::bosKonulariAyikla($this->icerik),
            'katilimcilar' => $this->katilimcilarTopla(),
        ]);
        $s->save();

        unset($this->gecmisKayitlar);

        return $s;
    }

    protected function getHeaderActions(): array
    {
        return [
            // [UI2] Tek birincil CTA ("Sertifika Oluştur"); Kaydet ve Yıldız Grup ikincil nötr çerçeveli.
            $this->kaydetAction()->color('gray')->outlined(),
            $this->yeniKayitAction(),
            Action::make('pdf')
                ->label('Sertifika Oluştur')->tooltip('Sertifikayı Oluştur (Kaydet ve İndir)')
                ->icon('heroicon-o-document-arrow-down')
                ->visible(fn () => $this->firma !== null)
                ->schema([
                    PdfIndirmeSecenegi::alan(),
                    ImzaSecenegi::alan(),
                    \Filament\Forms\Components\Radio::make('sayfa_duzeni')
                        ->label('Sayfa Düzeni')
                        ->options([
                            'tek' => 'Tek Sayfa (Ön yüzde özet konular)',
                            'arkali_onlu' => 'Arkalı Önlü (Ön: Sertifika · Arka: Detaylı Konu Müfredatı)',
                        ])
                        ->default('tek')
                        ->inline(),
                ])
                ->action(function (array $data) {
                    $s = $this->kaydet();

                    if (! $s) {
                        return null;
                    }

                    $this->ciktiAlindi();   // aynı formun diğer çıktıları aynı belgeyi kullanır

                    Notification::make()->title('Sertifika kaydedildi')->body($s->belge_no)->success()->send();

                    return SertifikaUretici::indir(
                        $s,
                        ImzaSecenegi::secili($data),
                        $this->tcMaskele,
                        ($data['sayfa_duzeni'] ?? 'tek') === 'arkali_onlu',
                        PdfIndirmeSecenegi::tekTekMi($data),
                    );
                }),

            ActionGroup::make([
                Action::make('zipIndir')
                    ->label('Katılımcı Başına Ayrı PDF (ZIP)')
                    ->icon('heroicon-o-archive-box-arrow-down')
                    ->color('gray')
                    ->visible(fn () => $this->firma !== null)
                    ->schema([
                        ImzaSecenegi::alan(),
                        \Filament\Forms\Components\Radio::make('sayfa_duzeni')
                            ->label('Sayfa Düzeni')
                            ->options([
                                'tek' => 'Tek Sayfa',
                                'arkali_onlu' => 'Arkalı Önlü (2 Sayfa)',
                            ])
                            ->default('tek')
                            ->inline(),
                    ])
                    ->action(function (array $data) {
                        $s = $this->kaydet();

                        if (! $s) {
                            return null;
                        }

                        $this->ciktiAlindi();

                        Notification::make()->title('Sertifika ZIP arşivi hazırlanıyor')->body(count($s->katilimcilar ?? []).' katılımcı için ayrı PDF')->success()->send();

                        return SertifikaUretici::zip($s, ImzaSecenegi::secili($data), $this->tcMaskele, ($data['sayfa_duzeni'] ?? 'tek') === 'arkali_onlu');
                    }),

                Action::make('topluPdf')
                    ->label('Yıldız Grup Sertifika İndir (PDF)')
                    ->icon('heroicon-o-document-arrow-down')
                    ->color('success')
                    ->visible(fn () => $this->firma !== null && $this->tip === 'isg')
                    ->schema([PdfIndirmeSecenegi::alan(), ImzaSecenegi::alan()])
                    ->action(function (array $data) {
                        $s = $this->kaydet();

                        if (! $s) {
                            return null;
                        }

                        $this->ciktiAlindi();

                        return SertifikaYildizGrupUretici::pdf($s, ImzaSecenegi::secili($data), PdfIndirmeSecenegi::tekTekMi($data));
                    }),

                Action::make('onizle')
                    ->label('Canlı Önizle')
                    ->icon('heroicon-o-eye')
                    ->color('gray')
                    ->visible(fn () => $this->firma !== null && $this->tip === 'isg')
                    ->modalHeading('Yıldız Grup Sertifikası — Önizleme (kaydedilmez)')
                    ->modalWidth('5xl')
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Kapat')
                    ->modalContent(fn () => view('filament.pages.partials.sertifika-onizleme', [
                        'katilimci' => $this->katilimcilarTopla()[0] ?? null,
                        'firmaUnvan' => $this->firma?->unvan,
                        'icerik' => EgitimIcerikOlusturucu::bosKonulariAyikla($this->icerik),
                        'tarihler' => $this->egitimTarihleri,
                        'sure' => $this->sureMetni,
                        'tur' => $this->tur,
                        'sekil' => $this->sekil,
                    ])),

                Action::make('sgkPdfYukle')
                    ->label('SGK İşe Giriş PDF\'inden Katılımcı Ekle')
                    ->icon('heroicon-o-identification')
                    ->color('success')
                    ->visible(fn () => $this->firma !== null)
                    ->modalHeading('SGK İşe Giriş Bildirgesi PDF\'inden Katılımcı Ekle')
                    ->modalDescription('e-SGK Sigortalı İşe Giriş Bildirgesi PDF dosyalarını yükleyin; çalışanlar otomatik olarak firmaya kaydedilir ve sertifika listesinde seçili hale gelir.')
                    ->modalSubmitActionLabel('PDF\'ten Aktar')
                    ->schema([
                        \Filament\Forms\Components\FileUpload::make('dosyalar')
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
                        $yollar = array_map(fn (string $d) => \Illuminate\Support\Facades\Storage::disk('local')->path($d), $dosyalar);

                        try {
                            $kayitlar = \App\Support\SgkIseGirisOkuyucu::dosyalardanCikar($yollar);
                        } finally {
                            foreach ($dosyalar as $d) {
                                \Illuminate\Support\Facades\Storage::disk('local')->delete($d);
                            }
                        }

                        if (! $kayitlar) {
                            Notification::make()->title('PDF dosyasından çalışan bilgisi okunamadı')->danger()->send();

                            return;
                        }

                        $sonuc = \App\Support\SgkIseGirisOkuyucu::firmayaKaydet($this->firma, $kayitlar);
                        $yeniIdler = $sonuc['calisanlar']->pluck('id')->map(fn ($id) => (int) $id)->all();
                        $this->secilenCalisanIdler = array_values(array_unique([...$this->secilenCalisanIdler, ...$yeniIdler]));
                        unset($this->calisanlar);

                        Notification::make()
                            ->title(count($yeniIdler).' çalışan sertifika listesine eklendi')
                            ->body("Yeni kayıt: {$sonuc['eklenen']} · Güncellenen: {$sonuc['guncellenen']}")
                            ->success()
                            ->send();
                    }),

                Action::make('whatsapp')
                    ->label('WhatsApp ile Paylaş')
                    ->icon('heroicon-o-chat-bubble-left-right')
                    ->color('gray')
                    ->visible(fn () => $this->firma !== null)
                    ->action(function () {
                        $metin = 'Merhaba, '.$this->firma->unvan.' çalışanlarına ait İSG eğitim sertifikaları hazırlandı. '
                            .count($this->katilimcilarTopla()).' katılımcı. PDF dosyasını ayrıca ileteceğim.';
                        $this->js('window.open('.json_encode('https://wa.me/?text='.rawurlencode($metin)).', "_blank")');
                    }),
            ])
                ->label('Diğer Çıktı & Araçlar')
                ->icon('heroicon-o-ellipsis-horizontal')
                ->color('gray')
                ->outlined()
                ->button()
                ->dropdownWidth(\Filament\Support\Enums\Width::Small)
                ->visible(fn () => $this->firma !== null),

            Action::make('yildizGrup')
                ->label('Yıldız Grup Eğitim Sertifikası')
                ->icon('heroicon-o-table-cells')
                ->color('gray')
                ->outlined()
                ->visible(fn () => $this->firma !== null && $this->tip === 'isg')
                ->schema([CiktiBicimi::alan(), PdfIndirmeSecenegi::pdfSeciliyseAlan(), ImzaSecenegi::alan()])
                ->action(function (array $data) {
                    $s = $this->kaydet();

                    if (! $s) {
                        return null;
                    }

                    $this->ciktiAlindi();   // aynı formun diğer çıktıları aynı belgeyi kullanır

                    $indirme = SertifikaYildizGrupUretici::cikti($s, ImzaSecenegi::secili($data), CiktiBicimi::secili($data), PdfIndirmeSecenegi::tekTekMi($data));

                    if (! $indirme) {
                        Notification::make()->title('Bu sertifika tipi için Yıldız Grup şablonu uygun değil')->warning()->send();

                        return null;
                    }

                    Notification::make()->title('Sertifika kaydedildi')->body($s->belge_no)->success()->send();

                    return $indirme;
                }),
        ];
    }

    public function gecmisPdf(int $id, bool $imzali = true, bool $tekTek = false)
    {
        $s = $this->firma?->sertifikalar()->find($id);

        return $s ? SertifikaUretici::indir($s, $imzali, false, false, $tekTek) : null;
    }

    /** Geçmiş sertifikadan PDF indir — toplu / tek tek (isimle ayrı PDF) ve imzalı / imzasız sorulur. */
    public function gecmisPdfAction(): Action
    {
        return Action::make('gecmisPdf')
            ->modalHeading('Sertifika İndir (PDF)')
            ->modalSubmitActionLabel('İndir')
            ->schema([PdfIndirmeSecenegi::alan(), ImzaSecenegi::alan()])
            ->action(fn (array $data, array $arguments) => $this->gecmisPdf((int) $arguments['id'], ImzaSecenegi::secili($data), PdfIndirmeSecenegi::tekTekMi($data)));
    }

    public function gecmisYildizGrup(int $id, bool $imzali = true, string $bicim = 'xlsx', bool $tekTek = false)
    {
        $s = $this->firma?->sertifikalar()->find($id);

        return $s ? SertifikaYildizGrupUretici::cikti($s, $imzali, $bicim, $tekTek) : null;
    }

    /** Geçmiş sertifikadan Yıldız Grup çıktısı — biçim, PDF toplu/tek tek ve imzalı / imzasız sorulur. */
    public function gecmisYildizGrupAction(): Action
    {
        return Action::make('gecmisYildizGrup')
            ->modalHeading('Yıldız Grup Eğitim Sertifikası')
            ->modalSubmitActionLabel('İndir')
            ->schema([CiktiBicimi::alan(), PdfIndirmeSecenegi::pdfSeciliyseAlan(), ImzaSecenegi::alan()])
            ->action(fn (array $data, array $arguments) => $this->gecmisYildizGrup((int) $arguments['id'], ImzaSecenegi::secili($data), CiktiBicimi::secili($data), PdfIndirmeSecenegi::tekTekMi($data)));
    }

    public function gecmisSil(int $id): void
    {
        $this->firma?->sertifikalar()->find($id)?->delete();
        unset($this->gecmisKayitlar);
        Notification::make()->title('Kayıt silindi')->success()->send();
    }
}
