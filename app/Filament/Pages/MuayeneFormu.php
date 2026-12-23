<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\KaydetSecenegi;
use App\Filament\Concerns\SinirliErisim;
use App\Filament\Support\ImzaSecenegi;
use App\Models\Calisan;
use App\Models\Firma;
use App\Models\MuayeneFormu as MuayeneFormuModel;
use App\Models\SaglikTahlilDosyasi;
use App\Models\User;
use App\Support\MuayeneFormuUretici;
use App\Support\SgkIseGirisOkuyucu;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\WithFileUploads;
use UnitEnum;

/**
 * Muayene Formu (EK-2) — İşyeri Hekimi ve Diğer Sağlık Personelinin Görev,
 * Yetki, Sorumluluk ve Eğitimleri Hakkında Yönetmelik EK-2'ye göre. isgpratik'te
 * ekran görüntüsü yok — mevzuattaki standart forma göre kuruldu.
 */
class MuayeneFormu extends Page
{
    use KaydetSecenegi;
    use SinirliErisim;
    use WithFileUploads;

    /** KVKK m.6: EK-2 Muayene Formu, hekim notları ve tahlil dosyaları yalnız İşyeri Hekimi ve sahip hesabına açıktır (10.12.2026 kullanıcı kararı). */
    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->saglikFormuErisimiVarMi();
    }

    protected string $view = 'filament.pages.muayene-formu';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-heart';

    protected static string|UnitEnum|null $navigationGroup = 'Sağlık & Olaylar';

    /** Menüde gizli — ana sayfasının sekme şeridinden açılır (App\Support\SayfaAileleri). */
    protected static bool $shouldRegisterNavigation = false;

    protected static ?int $navigationSort = 90;

    protected static ?string $slug = 'muayene-formu';

    protected static ?string $title = 'Muayene Formu (EK-2)';

    protected static ?string $navigationLabel = 'Muayene Form (EK-2)';

    #[Url(as: 'firma')]
    public ?int $firmaId = null;

    public ?int $calisanHizliSecId = null;

    public ?string $calisanAdSoyad = null;

    public ?string $calisanTc = null;

    public ?string $calisanDogumTarihi = null;

    public ?string $calisanGorevi = null;

    public ?string $iseGirisTarihi = null;

    public ?string $muayeneTarihi = null;

    public string $muayeneTuru = 'periyodik';

    public ?string $meslekOykusu = null;

    public ?string $maruzKalinanRiskler = null;

    public ?string $ozgecmis = null;

    public ?string $soygecmis = null;

    /** @var array<int, array{baslik: string, sonuc: string, not: ?string}> */
    public array $sistemikMuayene = [];

    /** @var array<int, array{anahtar: string, yapildi: bool, sonuc: ?string, not: ?string}> */
    public array $tetkikler = [];

    public ?string $sonucKanaati = null;

    public ?string $sartAciklamasi = null;

    public ?string $onerilenKontrolTarihi = null;

    public ?string $hekimAdi = null;

    public ?string $canliImza = null;

    /** EK-2 referans şablonunun yeni alanları — bkz. MuayeneFormuModel::ek2Sablon(). */
    public array $ek2 = [];

    /** KVKK Gizli Tahlil / Tetkik dosyası yükleme alanları (yalnız İşyeri Hekimi). */
    public $yeniTahlilDosya = null;

    public string $yeniTahlilBaslik = '';

    public string $yeniTahlilTur = 'kan_idrar';

    public function mount(): void
    {
        $this->muayeneTarihi = now()->toDateString();
        $this->ek2 = MuayeneFormuModel::ek2Sablon();
        $this->ek2['beyan_tarih'] = $this->muayeneTarihi;

        $this->sistemikMuayene = collect(config('isg.muayene.sistemik_muayene_basliklari'))
            ->map(fn (string $baslik) => ['baslik' => $baslik, 'sonuc' => 'normal', 'not' => null])
            ->all();

        $this->tetkikler = collect(config('isg.muayene.tetkikler'))
            ->map(fn (string $ad, string $anahtar) => ['anahtar' => $anahtar, 'yapildi' => false, 'sonuc' => null, 'not' => null])
            ->values()
            ->all();

        if ($firmaId = request()->integer('firma') ?: \App\Support\KomutaFirma::baslangic($this->firmalar)) {
            $this->firmaId = $firmaId;
            $this->updatedFirmaId();
        }

        if ($calisanId = request()->integer('calisan')) {
            $this->calisanHizliSecId = $calisanId;
            $this->updatedCalisanHizliSecId();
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
            ->where('aktif', true)
            ->orderBy('unvan')
            ->secenekler()
            ->all();
    }

    #[Computed]
    public function firma(): ?Firma
    {
        return $this->firmaId
            ? Firma::query()->where('aktif', true)->find($this->firmaId)
            : null;
    }

    /** @return Collection<int, SaglikTahlilDosyasi> */
    #[Computed]
    public function tahlilDosyalari(): Collection
    {
        $user = Filament::auth()->user();
        if (! $user instanceof User || ! $user->hekimMi() || ! $this->firma || ! Schema::hasTable('saglik_tahlil_dosyalari')) {
            return collect();
        }

        return SaglikTahlilDosyasi::query()
            ->with('calisan:id,ad_soyad')
            ->where('firma_id', $this->firma->id)
            ->when($this->calisanHizliSecId, fn ($q) => $q->where('calisan_id', $this->calisanHizliSecId))
            ->latest('id')
            ->limit(50)
            ->get();
    }

    public function tahlilDosyasiYukle(): void
    {
        $user = Filament::auth()->user();
        abort_unless($user instanceof User && $user->hekimMi(), 403);

        if (! $this->firma) {
            Notification::make()->title('Önce firma seçin')->danger()->send();

            return;
        }

        $calisanId = $this->calisanHizliSecId;
        if (! $calisanId || ! Calisan::where('firma_id', $this->firma->id)->whereKey($calisanId)->exists()) {
            Notification::make()->title('Önce bu firmadan bir çalışan seçin')->warning()->send();

            return;
        }

        $this->validate([
            'yeniTahlilBaslik' => ['required', 'string', 'max:180'],
            'yeniTahlilTur' => ['required', 'in:'.implode(',', array_keys(SaglikTahlilDosyasi::TETKIK_TURLERI))],
            'yeniTahlilDosya' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:15360'],
        ], attributes: [
            'yeniTahlilBaslik' => 'tahlil başlığı',
            'yeniTahlilTur' => 'tetkik türü',
            'yeniTahlilDosya' => 'tahlil dosyası',
        ]);

        $dizin = 'saglik-tahlilleri/'.$this->firma->id.'/'.$calisanId;
        $yol = $this->yeniTahlilDosya->store($dizin, 'local');
        $tamYol = Storage::disk('local')->path($yol);

        SaglikTahlilDosyasi::create([
            'firma_id' => $this->firma->id,
            'calisan_id' => $calisanId,
            'yukleyen_user_id' => $user->id,
            'baslik' => trim($this->yeniTahlilBaslik),
            'tetkik_turu' => $this->yeniTahlilTur,
            'dosya_yolu' => $yol,
            'orijinal_ad' => (string) $this->yeniTahlilDosya->getClientOriginalName(),
            'mime_type' => $this->yeniTahlilDosya->getMimeType(),
            'boyut' => (int) $this->yeniTahlilDosya->getSize(),
            'sha256' => is_file($tamYol) ? hash_file('sha256', $tamYol) : null,
        ]);

        $this->reset('yeniTahlilDosya', 'yeniTahlilBaslik');
        unset($this->tahlilDosyalari);

        Notification::make()->title('Tahlil/tetkik dosyası KVKK korumalı arşive yüklendi')->success()->send();
    }

    public function tahlilDosyasiSil(int $id): void
    {
        $user = Filament::auth()->user();
        abort_unless($user instanceof User && $user->hekimMi(), 403);

        if (! $this->firma) {
            return;
        }

        SaglikTahlilDosyasi::query()
            ->where('firma_id', $this->firma->id)
            ->whereKey($id)
            ->first()?->delete();

        unset($this->tahlilDosyalari);
        Notification::make()->title('Tahlil dosyası silindi')->success()->send();
    }

    /** @return Collection<int, Calisan> */
    #[Computed]
    public function calisanlar(): Collection
    {
        return $this->firma?->calisanlar()->where('aktif', true)->orderBy('ad_soyad')->get() ?? collect();
    }

    #[Computed]
    public function muayeneTurleri(): array
    {
        return config('isg.muayene.muayene_turleri');
    }

    #[Computed]
    public function sonucKanaatleri(): array
    {
        return config('isg.muayene.sonuc_kanaatleri');
    }

    /** @return Collection<int, MuayeneFormuModel> */
    #[Computed]
    public function gecmisKayitlar(): Collection
    {
        return $this->firma?->muayeneFormlari()->latest('muayene_tarihi')->latest()->get() ?? collect();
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
        $this->calisanHizliSecId = null;

        unset($this->firma, $this->calisanlar, $this->gecmisKayitlar, $this->tahlilDosyalari);
        $this->hekimAdi = $this->firma?->isyeriHekimi?->ad_soyad;
        $this->ek2['isyeri_tel'] = $this->firma?->telefon;
        $this->ek2['isyeri_eposta'] = $this->firma?->eposta;
        $this->ek2['hekim']['belge_no'] = $this->firma?->isyeriHekimi?->sertifika_no;
    }

    #[Computed]
    public function tibbiVeriGorebilirMi(): bool
    {
        $u = Filament::auth()->user();

        return $u instanceof \App\Models\User && $u->tibbiVeriGorebilirMi();
    }

    public function updatedCalisanHizliSecId(): void
    {
        $c = $this->calisanHizliSecId ? $this->calisanlar->firstWhere('id', $this->calisanHizliSecId) : null;

        $this->calisanAdSoyad = $c?->ad_soyad;
        $this->calisanTc = $c?->tc;
        $this->calisanGorevi = $c?->gorev;
        $this->iseGirisTarihi = $c?->ise_giris?->toDateString();
        $this->calisanDogumTarihi = $c?->dogum_tarihi?->toDateString();

        // Çalışan kaydındaki bilgiler EK-2'ye önceden yazılır (boşsa boş kalır).
        $this->ek2['kan_grubu'] = $c?->kan_grubu;
        $this->ek2['cinsiyet'] = $c?->cinsiyet ? (Calisan::CINSIYETLER[$c->cinsiyet] ?? $c->cinsiyet) : null;
        $this->ek2['calisan_tel'] = $c?->telefon;
        $this->ek2['meslegi'] = $c?->gorev;
        $this->ek2['calistigi_bolum'] = $c?->departman;
        $this->ek2['yaptigi_is'] = $c?->gorev;
    }

    public function oncekiIsEkle(): void
    {
        $this->ek2['onceki'][] = ['isyeri' => null, 'is' => null, 'baslama' => null, 'ayrilma' => null];
    }

    public function oncekiIsSil(int $index): void
    {
        if (count($this->ek2['onceki']) > 1) {
            unset($this->ek2['onceki'][$index]);
            $this->ek2['onceki'] = array_values($this->ek2['onceki']);
        }
    }

    /** Tıbbi anamnez sorularının tamamını "Hayır" yapar (referans şablondaki hızlı doldurma). */
    public function anamnezHayir(): void
    {
        foreach (array_keys(MuayeneFormuModel::OZGECMIS_SORULARI) as $no) {
            $this->ek2['oz'][$no]['cevap'] = 'Hayır';
        }
    }

    /** Soygeçmiş alanlarının tamamını "Sağ — Bilinen kronik hastalık yok" olarak doldurur. */
    public function soygecmisNormalDoldur(): void
    {
        foreach (['anne', 'baba', 'kardes', 'cocuk'] as $k) {
            if (blank($this->ek2['soygecmis'][$k] ?? null)) {
                $this->ek2['soygecmis'][$k] = 'Sağ — Bilinen kronik hastalık yok';
            }
        }
    }

    /** Bağışıklama (Tetanoz ve Hepatit B) alanlarını "Tam / Güncel" olarak işaretler. */
    public function asiTamDoldur(): void
    {
        $this->ek2['asi']['tetanoz']['durum'] = 'Tam';
        $this->ek2['asi']['hepatit']['durum'] = 'Tam';
        $this->ek2['asi']['diger']['durum'] = 'Yok';
    }

    /** Boş fizik muayene sistemlerini "Normal" bulgu metniyle doldurur; dolu olana dokunmaz. */
    public function fizikNormalDoldur(): void
    {
        foreach (MuayeneFormuModel::FIZIK_SISTEMLERI as $anahtar => [, , $normal]) {
            if (blank($this->ek2['fizik'][$anahtar] ?? null)) {
                $this->ek2['fizik'][$anahtar] = $normal;
            }
        }
    }

    public function kontrolTarihiOner(): void
    {
        if (! $this->firma || blank($this->muayeneTarihi)) {
            return;
        }

        $calisan = $this->calisanHizliSecId
            ? \App\Models\Calisan::where('firma_id', $this->firma->id)->find($this->calisanHizliSecId)
            : null;
        if (! $calisan && filled($this->calisanDogumTarihi)) {
            $calisan = new \App\Models\Calisan(['dogum_tarihi' => $this->calisanDogumTarihi]);
        }
        $gece = (bool) ($this->ek2['kanaat']['gece'] ?? false);
        $periyot = \App\Models\SaglikGozetimi::ozelGrupPeriyotAyi($calisan, $this->firma->tehlike_sinifi, $gece);
        $this->onerilenKontrolTarihi = Carbon::parse($this->muayeneTarihi)->addMonths((int) $periyot['ay'])->toDateString();
    }

    /*
    |--------------------------------------------------------------------------
    | Kaydet & PDF
    |--------------------------------------------------------------------------
    */

    private function kaydet(): ?MuayeneFormuModel
    {
        if (! $this->firma) {
            Notification::make()->title('Önce firma seçin')->danger()->send();

            return null;
        }

        if (blank($this->calisanAdSoyad) || blank($this->sonucKanaati)) {
            Notification::make()->title('Çalışan adı ve sonuç/kanaat zorunlu')->danger()->send();

            return null;
        }

        $gecerliCalisanId = $this->calisanHizliSecId && Calisan::where('firma_id', $this->firma->id)->whereKey($this->calisanHizliSecId)->exists()
            ? $this->calisanHizliSecId
            : null;

        $m = $this->kayitIcin(MuayeneFormuModel::class, [
            'firma_id' => $this->firma->id,
            'calisan_id' => $gecerliCalisanId,
            'calisan_ad_soyad' => $this->calisanAdSoyad,
            'calisan_tc' => $this->calisanTc,
            'calisan_dogum_tarihi' => $this->calisanDogumTarihi,
            'calisan_gorevi' => $this->calisanGorevi,
            'ise_giris_tarihi' => $this->iseGirisTarihi,
            'muayene_tarihi' => $this->muayeneTarihi,
            'muayene_turu' => $this->muayeneTuru,
            'meslek_oykusu' => $this->meslekOykusu,
            'maruz_kalinan_riskler' => $this->maruzKalinanRiskler,
            'ozgecmis' => $this->ozgecmis,
            'soygecmis' => $this->soygecmis,
            'sistemik_muayene' => $this->sistemikMuayene,
            'tetkikler' => $this->tetkikler,
            'sonuc_kanaati' => $this->sonucKanaati,
            'sart_aciklamasi' => in_array($this->sonucKanaati, ['sartli_uygun', 'uygun_degil', 'is_degisikligi'], true) ? $this->sartAciklamasi : null,
            'onerilen_kontrol_tarihi' => $this->onerilenKontrolTarihi,
            'hekim_adi' => $this->hekimAdi,
            'hekim_kase' => $this->firma->isyeriHekimi?->kase_gorseli,
            'ek2' => array_merge(MuayeneFormuModel::ek2Birlestir($this->ek2), array_filter([
                'calisan_imza' => $this->canliImza,
            ])),
        ]);
        $m->save();
        \App\Models\SaglikGozetimi::muayenedenSenkronla($m);

        // Yıllık Çalışma Planı'nda muayene satırını hemen "G" yap.
        $yil = $m->muayene_tarihi?->year;
        if ($yil && ($plan = \App\Models\YillikPlan::query()->where('firma_id', $m->firma_id)->where('yil', $yil)->first())) {
            \App\Support\YillikPlanGerceklesme::isle($plan);
        }

        unset($this->gecmisKayitlar);

        return $m;
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->kaydetAction(),
            $this->yeniKayitAction(),
            \App\Filament\Support\CanliImzaAksiyonu::make('muayene_ek2', fn () => $this->firma),

            Action::make('tumuNormalDoldur')
                ->label('✓ Tümü Normal / Hayır')
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->outlined()
                ->visible(fn () => $this->firma !== null)
                ->action(function (): void {
                    foreach ($this->sistemikMuayene as $i => $s) {
                        $this->sistemikMuayene[$i]['sonuc'] = 'normal';
                        $this->sistemikMuayene[$i]['not'] = null;
                    }
                    $this->anamnezHayir();
                    $this->soygecmisNormalDoldur();
                    $this->fizikNormalDoldur();
                    $this->sonucKanaati = 'uygun';
                    Notification::make()->title('Tüm muayene alanları "Normal / Hayır" olarak dolduruldu')->success()->send();
                }),

            Action::make('ek1Radyasyon')
                ->label('☢ EK-1 Radyasyon Formu (PDF)')
                ->icon('heroicon-o-document-text')
                ->color('warning')
                ->outlined()
                ->visible(fn () => $this->firma !== null)
                ->modalHeading('EK-1 Radyasyon Çalışanı Sağlık Muayene Formu')
                ->modalSubmitActionLabel('EK-1 PDF İndir')
                ->schema([
                    \Filament\Forms\Components\TextInput::make('dozimetre_no')->label('Dozimetre / Takip No'),
                    \Filament\Forms\Components\TextInput::make('hemogram')->label('Hemogram')->default('Normal sınırlar içinde'),
                    \Filament\Forms\Components\TextInput::make('periferik')->label('Periferik Yayma')->default('Normal'),
                    \Filament\Forms\Components\TextInput::make('goz')->label('Göz / Katarakt Muayenesi')->default('Katarakt / lens opasitesi saptanmadı'),
                    \Filament\Forms\Components\TextInput::make('cilt')->label('Dermatolojik Muayene')->default('Radyasyon dermatiti bulgusu yok'),
                    \Filament\Forms\Components\TextInput::make('tiroid')->label('Tiroid & Sistemik')->default('Normal'),
                    \Filament\Forms\Components\TextInput::make('kanaat')->label('Hekim Kanaati')->default('İyonlaştırıcı radyasyon kaynakları ile çalışmaya elverişlidir.'),
                ])
                ->action(function (array $data) {
                    $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.ek1-radyasyon', [
                        'firma' => $this->firma,
                        'calisan_ad' => $this->calisanAdSoyad,
                        'calisan_tc' => $this->calisanTc,
                        'calisan_gorev' => $this->calisanGorevi,
                        'hekim_adi' => $this->hekimAdi,
                        'tarih' => $this->muayeneTarihi ? Carbon::parse($this->muayeneTarihi)->format('d.m.Y') : now()->format('d.m.Y'),
                        ...$data,
                    ])->setPaper('a4');

                    return response()->streamDownload(
                        fn () => print ($pdf->output()),
                        'ek1-radyasyon-'.\Illuminate\Support\Str::slug($this->calisanAdSoyad ?: 'calisan').'.pdf',
                    );
                }),
            Action::make('sgkPdfYukle')
                ->label('SGK İşe Giriş PDF\'inden Doldur')
                ->icon('heroicon-o-identification')
                ->color('success')
                ->visible(fn () => $this->firma !== null)
                ->modalHeading('SGK İşe Giriş Bildirgesi PDF\'inden EK-2 Doldur')
                ->modalDescription('e-SGK Sigortalı İşe Giriş Bildirgesi PDF dosyasını yükleyin; çalışan otomatik olarak firmaya kaydedilir ve EK-2 muayene formundaki kimlik/görev bilgileri doldurulur.')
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
                        $this->muayeneTuru = 'ise_giris';
                        $this->updatedCalisanHizliSecId();
                    }

                    Notification::make()
                        ->title('SGK İşe Giriş Bildirgesinden çalışan EK-2 formuna aktarıldı')
                        ->body($ilk?->ad_soyad)
                        ->success()->send();
                }),

            Action::make('hekimKanaatPdf')
                ->label('🩺 Hekim Kanaat PDF (İşveren)')
                ->icon('heroicon-o-shield-check')
                ->color('info')
                ->outlined()
                ->visible(fn () => $this->firma !== null)
                ->modalHeading('İşyeri Hekimi Kanaat Belgesi (KVKK — İşveren Nüshası)')
                ->modalDescription('Tıbbi anamnez ve tetkik bilgileri gizlenir; yalnızca işe uygunluk kanaati ve hekim kaşesi basılır (6331 m.15/5).')
                ->schema([
                    ImzaSecenegi::alan(),
                    \Filament\Forms\Components\Radio::make('dil')
                        ->label('Belge Dili')
                        ->options(['tr' => 'Türkçe (TR)', 'tr_en' => 'Çift Dilli (TR / EN)'])
                        ->default('tr')
                        ->inline(),
                ])
                ->action(function (array $data) {
                    $m = $this->kaydet();

                    return $m ? MuayeneFormuUretici::kanaatPdf($m, ImzaSecenegi::secili($data), (string) ($data['dil'] ?? 'tr')) : null;
                }),

            Action::make('cokluEk2Pdf')
                ->label('📑 Çoklu EK-2 (Toplu PDF)')
                ->icon('heroicon-o-document-duplicate')
                ->color('gray')
                ->outlined()
                ->visible(fn () => $this->firma !== null && $this->gecmisKayitlar->isNotEmpty())
                ->modalHeading('Çoklu EK-2 Muayene Formu (Tek PDF)')
                ->modalDescription('Bu firmaya kayıtlı birden fazla EK-2 muayene formunu seçerek tek PDF dosyasında indirin.')
                ->schema(fn () => [
                    \Filament\Forms\Components\CheckboxList::make('kayit_idler')
                        ->label('Birleştirilecek EK-2 Kayıtları')
                        ->options(
                            $this->firma->muayeneFormlari()->latest('muayene_tarihi')->limit(50)->get()
                                ->mapWithKeys(fn ($k) => [$k->id => ($k->calisan_ad_soyad ?: 'Çalışan').' — '.($k->muayene_tarihi?->format('d.m.Y') ?? '—')])
                                ->all()
                        )
                        ->bulkToggleable()
                        ->required(),
                    ImzaSecenegi::alan(),
                    \Filament\Forms\Components\Radio::make('dil')
                        ->label('Belge Dili')
                        ->options(['tr' => 'Türkçe (TR)', 'tr_en' => 'Çift Dilli (TR / EN)'])
                        ->default('tr')
                        ->inline(),
                ])
                ->action(function (array $data) {
                    abort_unless(Filament::auth()->user()?->tibbiVeriGorebilirMi(), 403);
                    $idler = array_values((array) ($data['kayit_idler'] ?? []));
                    $formlar = $this->firma->muayeneFormlari()->whereIn('id', $idler)->orderBy('calisan_ad_soyad')->get();

                    if ($formlar->isEmpty()) {
                        Notification::make()->title('Seçili kayıt bulunamadı')->warning()->send();

                        return null;
                    }

                    return MuayeneFormuUretici::topluPdf($formlar, ImzaSecenegi::secili($data), (string) ($data['dil'] ?? 'tr'));
                }),

            Action::make('pdf')
                ->label('Formu Oluştur (Kaydet ve İndir)')
                ->icon('heroicon-o-document-arrow-down')
                ->visible(fn () => $this->firma !== null)
                ->schema([
                    ImzaSecenegi::alan(),
                    \Filament\Forms\Components\Radio::make('dil')
                        ->label('Belge Dili')
                        ->options(['tr' => 'Türkçe (TR)', 'tr_en' => 'Çift Dilli (TR / EN)'])
                        ->default('tr')
                        ->inline(),
                ])
                ->action(function (array $data) {
                    $m = $this->kaydet();

                    if (! $m) {
                        return null;
                    }

                    $this->ciktiAlindi();   // aynı formun diğer çıktıları aynı belgeyi kullanır

                    Notification::make()->title('Muayene formu kaydedildi')->body($m->belge_no)->success()->send();

                    return MuayeneFormuUretici::pdf($m, ImzaSecenegi::secili($data), $this->canliImza, (string) ($data['dil'] ?? 'tr'));
                }),
        ];
    }

    public function duzenle(int $id): void
    {
        abort_unless(Filament::auth()->user()?->tibbiVeriGorebilirMi(), 403);
        $m = $this->firma?->muayeneFormlari()->find($id);
        if (! $m) {
            return;
        }

        $this->calisanHizliSecId = $m->calisan_id;
        $this->calisanAdSoyad = $m->calisan_ad_soyad;
        $this->calisanTc = $m->calisan_tc;
        $this->calisanDogumTarihi = $m->calisan_dogum_tarihi?->toDateString();
        $this->calisanGorevi = $m->calisan_gorevi;
        $this->iseGirisTarihi = $m->ise_giris_tarihi?->toDateString();
        $this->muayeneTarihi = $m->muayene_tarihi?->toDateString();
        $this->muayeneTuru = $m->muayene_turu ?: 'ise_giris';
        $this->meslekOykusu = $m->meslek_oykusu;
        $this->maruzKalinanRiskler = $m->maruz_kalinan_riskler;
        $this->ozgecmis = $m->ozgecmis;
        $this->soygecmis = $m->soygecmis;
        $this->sistemikMuayene = is_array($m->sistemik_muayene) ? $m->sistemik_muayene : [];
        $this->tetkikler = is_array($m->tetkikler) ? $m->tetkikler : [];
        $this->sonucKanaati = $m->sonuc_kanaati ?: 'uygun';
        $this->sartAciklamasi = $m->sart_aciklamasi;
        $this->onerilenKontrolTarihi = $m->onerilen_kontrol_tarihi?->toDateString();
        $this->hekimAdi = $m->hekim_adi;
        $this->ek2 = MuayeneFormuModel::ek2Birlestir($m->ek2 ?? []);
        $this->canliImza = $m->ek2['calisan_imza'] ?? null;

        $this->kayitHatirla($m);
        $this->ciktiImzasi = null;

        Notification::make()
            ->title('Muayene kaydı düzenleme için yüklendi')
            ->body($m->belge_no.' — değişiklikleri yapıp Kaydet\'e basın.')
            ->info()
            ->send();
    }

    public function gecmisPdf(int $id)
    {
        abort_unless(Filament::auth()->user()?->tibbiVeriGorebilirMi(), 403);
        $m = $this->firma?->muayeneFormlari()->find($id);

        return $m ? MuayeneFormuUretici::pdf($m) : null;
    }

    public function gecmisSil(int $id): void
    {
        abort_unless((bool) Filament::auth()->user()?->tibbiVeriGorebilirMi(), 403);

        $this->firma?->muayeneFormlari()->find($id)?->delete();
        unset($this->gecmisKayitlar);
        Notification::make()->title('Kayıt silindi')->success()->send();
    }
}
