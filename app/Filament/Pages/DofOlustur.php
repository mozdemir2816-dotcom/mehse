<?php

namespace App\Filament\Pages;

use App\Models\DofRaporu;
use App\Models\Firma;
use App\Models\OlayKaydi;
use App\Models\Teblig;
use Illuminate\Support\Facades\Schema;
use App\Filament\Support\ImzaSecenegi;
use App\Support\DofRaporuUretici;
use App\Support\DofTabloOkuyucu;
use App\Support\GeminiOneriDanismani;
use App\Support\RiskSkorlama;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Illuminate\Support\Facades\Storage;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\WithFileUploads;
use UnitEnum;

use App\Filament\Concerns\SinirliErisim;
/**
 * DÖF Oluştur (Çoklu DÖF) — isgpratik 158.jpg. Saha gözetimi sonucu birden
 * çok Düzeltici Önleyici Faaliyet maddesini tek raporda toplar; "AI ile Öneri
 * Al" GeminiOneriDanismani'yı (Tespit Öneri Defteri ile aynı) kullanır.
 */
class DofOlustur extends Page
{
    use \App\Filament\Concerns\SinirliErisim;
    use \App\Filament\Concerns\KaydetSecenegi;

    use \App\Filament\Concerns\HazirRaporYukleme;
    use WithFileUploads;
    use \App\Filament\Concerns\WhatsAppGonderir;

    protected string $view = 'filament.pages.dof-olustur';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-check';

    protected static string|UnitEnum|null $navigationGroup = 'Genel';

    /** Menüde gizli — ana sayfasının sekme şeridinden açılır (App\Support\SayfaAileleri). */
    protected static bool $shouldRegisterNavigation = false;

    protected static ?int $navigationSort = 98;

    protected static ?string $slug = 'dof';

    protected static ?string $title = 'DÖF Oluştur';

    protected static ?string $navigationLabel = 'DÖF Oluştur';

    #[Url(as: 'firma')]
    public ?int $firmaId = null;

    public ?string $alanBolge = null;

    public ?string $gozetimTarihAraligi = null;

    public ?string $raporTarihi = null;

    public ?string $gozetimYapan = null;

    public ?string $gozetimYapanSertifikaNo = null;

    public ?string $sorumluKisi = 'İşveren / İşveren Vekili';

    public ?string $isverenVekiliAdi = null;

    /** @var array<int, array{tespit: string, oncelik: string, oneri: ?string, sorumlu: ?string, termin: ?string, durum: string}> */
    public array $maddeler = [];

    /** DÖF bir Olay Kaydı'ndan aktarıldıysa — kaydedilince olaya bağlanır. */
    public ?int $kaynakOlayKaydiId = null;

    public ?string $yeniTespit = null;

    public string $yeniOncelik = 'orta';

    public ?string $yeniOneri = null;

    public ?string $yeniSorumlu = null;

    public ?string $yeniTermin = null;

    /** DÖF maddesi risk değerlendirme metodu: 'standart', 'matris_5x5' veya 'fine_kinney'. */
    public string $yeniRiskMetodu = 'standart';

    public ?float $yeniOlasilik = null;

    public ?float $yeniFrekans = null;

    public ?float $yeniSiddet = null;

    /** Sahada tespit edilen uygunsuzluğun fotoğraf kanıtı (yeni madde eklerken). */
    public $yeniFoto = null;

    /** Listedeki maddeye sonradan fotoğraf eklemek için (madde indeksi => dosya). */
    public array $maddeFotolari = [];

    public function mount(): void
    {
        $this->raporTarihi = now()->toDateString();

        if ($aktarim = session()->pull('dof_aktarim')) {
            $this->firmaId = $aktarim['firma_id'];
            $this->updatedFirmaId();

            // Başka sayfanın "Hazır Rapor Yükle"sine verilen DÖF tablosu (Word/Excel)
            if (isset($aktarim['tablo'])) {
                $this->aktarimUygula($aktarim['tablo']);

                return;
            }

            $this->maddeler = [...$this->maddeler, ...$aktarim['maddeler']];
            $this->kaynakOlayKaydiId = $aktarim['olay_kaydi_id'] ?? null;

            Notification::make()
                ->title(count($aktarim['maddeler']).' bulgu '.($aktarim['kaynak'] ?? 'AI Saha Analizi').'\'nden aktarıldı')
                ->success()
                ->send();

            return;
        }

        // ?firma= yoksa Saha modülü ortak firma bağlamı (App\Support\KomutaFirma) açılır.
        if ($firmaId = request()->integer('firma') ?: \App\Support\KomutaFirma::baslangic($this->firmalar)) {
            $this->firmaId = $firmaId;
            $this->updatedFirmaId();
        }

        // ?kayit= verilmişse (ör. Ramak Kala → Resmi DÖF dönüşümü sonrası) doğrudan ilgili DÖF kaydını yükle.
        if ($kayitId = request()->integer('kayit')) {
            $dof = DofRaporu::query()
                ->whereHas('firma')
                ->when($this->firmaId, fn ($q) => $q->where('firma_id', $this->firmaId))
                ->find($kayitId);

            if ($dof) {
                $this->firmaId = $dof->firma_id;
                $this->alanBolge = $dof->alan_bolge;
                $this->gozetimTarihAraligi = $dof->gozetim_tarih_araligi;
                $this->raporTarihi = $dof->rapor_tarihi?->toDateString() ?? now()->toDateString();
                $this->gozetimYapan = $dof->gozetim_yapan;
                $this->gozetimYapanSertifikaNo = $dof->gozetim_yapan_sertifika_no;
                $this->sorumluKisi = $dof->sorumlu_kisi;
                $this->isverenVekiliAdi = $dof->isveren_vekili_adi;
                $this->maddeler = array_values($dof->maddeler ?? []);
                $this->kayitHatirla($dof);
                unset($this->firma, $this->gecmisKayitlar);
            }
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Hesaplanan veriler
    |--------------------------------------------------------------------------
    */

    /**
     * Firma modelinin kendi görünürlük global scope'u (bkz. Firma::booted) zaten
     * sahip olunan + paylaşılan firmaları doğru kapsıyor — burada AYRICA
     * `user_id` ile filtrelemek (eski, tek kullanıcılı dönemden kalma) paylaşılan
     * firmaları dışlayıp uzmanın DÖF'ünü görememesine/indirememesine yol açıyordu.
     */
    #[Computed]
    public function firmalar(): array
    {
        return Firma::query()
            ->orderBy('unvan')
            ->secenekler()
            ->all();
    }

    #[Computed]
    public function firma(): ?Firma
    {
        return $this->firmaId
            ? Firma::find($this->firmaId)
            : null;
    }

    #[Computed]
    public function oncelikler(): array
    {
        return config('isg.dof.oncelikler');
    }

    #[Computed]
    public function durumlar(): array
    {
        return config('isg.dof.durumlar');
    }

    #[Computed]
    public function aiAktif(): bool
    {
        return GeminiOneriDanismani::aktifMi();
    }

    /** Açık olan DÖF kaydına bağlı resmi İşveren Tebliği (mükerrer tebliğ koruması rozeti için). */
    #[Computed]
    public function aktifDofTebligi(): ?Teblig
    {
        $dofId = $this->kayitlar[DofRaporu::class] ?? null;
        if (! $dofId || ! Schema::hasTable('tebligler') || ! Schema::hasColumn('tebligler', 'source_dof_id')) {
            return null;
        }

        return Teblig::query()
            ->where('source_dof_id', $dofId)
            ->first();
    }

    /** @return Collection<int, DofRaporu> */
    #[Computed]
    public function gecmisKayitlar(): Collection
    {
        if (! $this->firma) {
            return collect();
        }

        $sorgu = $this->firma->dofRaporlari()->latest();
        if (Schema::hasTable('tebligler') && Schema::hasColumn('tebligler', 'source_dof_id')) {
            $sorgu->with('teblig');
        }

        return $sorgu->get();
    }

    /*
    |--------------------------------------------------------------------------
    | Portföy Geneli Takip — isgpratik DÖF ana ekranı (24.jpg)
    |--------------------------------------------------------------------------
    */

    public string $takipSekme = 'acik';

    public string $takipArama = '';

    public string $takipOncelikFiltre = '';

    /** Aktif firma seçiliyken varsayılan yalnız aktif firmanın DÖF maddeleri gösterilir; true yapılırsa tüm portföy açılır. */
    public bool $takipTumFirmalar = false;

    /** @var array<string, string> "raporId-maddeIndex" => kapatma notu taslağı */
    public array $kapatmaNotlari = [];

    /** @var array<string, mixed> "raporId-maddeIndex" => kapanış fotoğrafı yüklemesi */
    public array $kapatmaFotolari = [];

    public function takipSekmeSec(string $sekme): void
    {
        if (in_array($sekme, ['acik', 'kapali'], true)) {
            $this->takipSekme = $sekme;
        }
    }

    public function updatedTakipTumFirmalar(): void
    {
        unset($this->tumMaddeler, $this->takipOzeti, $this->acikMaddelerFiltreli, $this->kapanmisMaddelerFiltreli);
    }

    /** Aktif işyeri bağlamı varken varsayılan yalnız aktif firmanın (isteğe bağlı tüm portföyün) DÖF maddeleri. */
    #[Computed]
    public function tumMaddeler(): Collection
    {
        $filtreFirmaId = ($this->firmaId && ! $this->takipTumFirmalar) ? $this->firmaId : null;

        return DofRaporu::query()
            ->whereHas('firma')
            ->when($filtreFirmaId, fn ($q) => $q->where('firma_id', $filtreFirmaId))
            ->with('firma')
            ->get()
            ->flatMap(fn (DofRaporu $rapor) => collect($rapor->maddeler ?? [])->map(fn (array $m, int $i) => [
                ...$m,
                'anahtar' => $rapor->id.'-'.$i,
                'rapor_id' => $rapor->id,
                'firma_id' => $rapor->firma_id,
                'madde_index' => $i,
                'firma' => $rapor->firma?->unvan ?? '—',
                'belge_no' => $rapor->belge_no,
            ]));
    }

    #[Computed]
    public function takipOzeti(): array
    {
        $filtreFirmaId = ($this->firmaId && ! $this->takipTumFirmalar) ? $this->firmaId : null;
        $tumu = $this->tumMaddeler;
        $acik = $tumu->where('durum', '!=', 'tamamlandi');
        $kapanmis = $tumu->where('durum', 'tamamlandi');

        return [
            'toplam_dof' => DofRaporu::query()
                ->whereHas('firma')
                ->when($filtreFirmaId, fn ($q) => $q->where('firma_id', $filtreFirmaId))
                ->count(),
            'acik_madde' => $acik->count(),
            'kapanmis_madde' => $kapanmis->count(),
            'kapatma_orani' => $tumu->isEmpty() ? 0 : round(($kapanmis->count() / $tumu->count()) * 100),
            'oncelik_dagilimi' => $acik->countBy('oncelik'),
        ];
    }

    /** @return Collection<int, array> arama/filtre uygulanmış açık maddeler */
    #[Computed]
    public function acikMaddelerFiltreli(): Collection
    {
        $terim = mb_strtolower(trim($this->takipArama));

        return $this->tumMaddeler
            ->where('durum', '!=', 'tamamlandi')
            ->when($this->takipOncelikFiltre !== '', fn ($q) => $q->where('oncelik', $this->takipOncelikFiltre))
            ->when($terim !== '', fn ($q) => $q->filter(
                fn (array $m) => str_contains(mb_strtolower($m['tespit'] ?? ''), $terim)
                    || str_contains(mb_strtolower($m['firma'] ?? ''), $terim)
                    || str_contains(mb_strtolower($m['belge_no'] ?? ''), $terim),
            ))
            ->sortByDesc(fn (array $m) => array_search($m['oncelik'] ?? 'dusuk', ['dusuk', 'orta', 'yuksek', 'kritik']))
            ->values();
    }

    /** @return Collection<int, array> arama/filtre uygulanmış kapatılan (arşiv) maddeler */
    #[Computed]
    public function kapanmisMaddelerFiltreli(): Collection
    {
        $terim = mb_strtolower(trim($this->takipArama));

        return $this->tumMaddeler
            ->where('durum', 'tamamlandi')
            ->when($this->takipOncelikFiltre !== '', fn ($q) => $q->where('oncelik', $this->takipOncelikFiltre))
            ->when($terim !== '', fn ($q) => $q->filter(
                fn (array $m) => str_contains(mb_strtolower($m['tespit'] ?? ''), $terim)
                    || str_contains(mb_strtolower($m['firma'] ?? ''), $terim)
                    || str_contains(mb_strtolower($m['belge_no'] ?? ''), $terim),
            ))
            ->values();
    }

    /** Arşivdeki veya aktif listedeki DÖF raporunu PDF olarak indirir. */
    public function raporPdfIndir(int $raporId)
    {
        $rapor = DofRaporu::query()->whereHas('firma')->find($raporId);

        return $rapor ? DofRaporuUretici::pdf($rapor) : null;
    }

    /** Portföydeki (kaydedilmiş) bir DÖF maddesini "Kapatıldı (CLOSED)" yapıp closed_at, closed_by ve kapanış fotoğrafını kaydeder. */
    public function maddeKapat(int $raporId, int $maddeIndex): void
    {
        $rapor = DofRaporu::query()
            ->whereHas('firma')
            ->find($raporId);

        if (! $rapor || ! isset($rapor->maddeler[$maddeIndex])) {
            return;
        }

        $maddeler = $rapor->maddeler;
        if (($maddeler[$maddeIndex]['durum'] ?? 'acik') === 'tamamlandi') {
            abort(403, 'Kapatılmış (CLOSED) DÖF maddesi düzenlenemez.');
        }

        $anahtar = $raporId.'-'.$maddeIndex;
        $foto = $this->kapatmaFotolari[$anahtar] ?? null;
        $kapatmaFotoYolu = $maddeler[$maddeIndex]['kapatma_foto'] ?? null;

        if ($foto) {
            $this->validate([
                "kapatmaFotolari.{$anahtar}" => ['image', 'max:10240'],
            ], [
                "kapatmaFotolari.{$anahtar}.image" => 'Kapanış kanıtı geçerli bir fotoğraf olmalıdır.',
            ]);
            $kapatmaFotoYolu = $foto->store('dof-kanit', 'public');
        }

        if (blank($kapatmaFotoYolu)) {
            Notification::make()
                ->title('Kapanış fotoğrafı zorunludur')
                ->body('DÖF maddesi kapatılırken giderildiğini gösteren kapanış fotoğrafı yüklenmelidir.')
                ->danger()
                ->send();

            return;
        }

        $simdi = now();
        $maddeler[$maddeIndex]['durum'] = 'tamamlandi';
        $maddeler[$maddeIndex]['kapatma_notu'] = $this->kapatmaNotlari[$anahtar] ?? null;
        $maddeler[$maddeIndex]['kapatma_tarihi'] = $simdi->toDateString();
        $maddeler[$maddeIndex]['closed_at'] = $simdi->toIso8601String();
        $maddeler[$maddeIndex]['closed_by'] = Filament::auth()->id();
        $maddeler[$maddeIndex]['closed_by_name'] = Filament::auth()->user()?->name;
        $maddeler[$maddeIndex]['kapatma_foto'] = $kapatmaFotoYolu;
        $rapor->update(['maddeler' => $maddeler]);

        unset($this->kapatmaNotlari[$anahtar], $this->kapatmaFotolari[$anahtar], $this->tumMaddeler, $this->takipOzeti, $this->acikMaddelerFiltreli, $this->kapanmisMaddelerFiltreli);
        unset($this->gecmisKayitlar);

        Notification::make()
            ->title('DÖF maddesi kilitlenerek kapatıldı')
            ->body('Kayıt Kapatılanlar (Arşiv) sekmesine taşındı; düzenlenemez ve silinemez.')
            ->success()
            ->send();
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

        unset($this->firma, $this->gecmisKayitlar, $this->tumMaddeler, $this->takipOzeti, $this->acikMaddelerFiltreli, $this->kapanmisMaddelerFiltreli);

        foreach ($this->firmaKunyesi() as $alan => $deger) {
            $this->{$alan} = $deger;
        }
    }

    /**
     * Künyenin kişi bilgileri firma kaydından: gözetim yapan = firmanın İGU'su,
     * İGU atanmamışsa hesap sahibi (uzmanın kendisi); işveren vekili firmadan.
     * Word/Excel'den aktarımda bu alanlar dosyadakiyle değiştirilmez (kullanıcı
     * isteği 08.10.2026 — dışarıda hazırlanan raporlar aynı standartta çıksın).
     *
     * @return array<string, ?string>
     */
    private function firmaKunyesi(): array
    {
        $firma = $this->firma;

        if (! $firma) {
            return [];
        }

        $igu = $firma->igu;
        $sahip = $firma->user;

        return [
            'gozetimYapan' => $igu?->ad_soyad ?: $sahip?->name,
            'gozetimYapanSertifikaNo' => $igu ? $igu->sertifika_no : $sahip?->sertifika_no,
            'isverenVekiliAdi' => $firma->isveren_vekili ?: $firma->isveren_ad,
        ];
    }

    public function maddeEkle(): void
    {
        if (blank($this->yeniTespit)) {
            return;
        }

        $riskSonuc = $this->yeniRiskSonuc();

        $this->maddeler[] = [
            'tespit' => $this->yeniTespit,
            'oncelik' => $this->yeniOncelik,
            'oneri' => $this->yeniOneri,
            'sorumlu' => $this->yeniSorumlu,
            'termin' => $this->yeniTermin,
            'durum' => 'acik',
            'foto_yolu' => \App\Support\GuvenliFoto::yukle($this->yeniFoto, 'dof-foto'),
            ...(($riskSonuc && ($riskSonuc['puan'] ?? 0) > 0) ? [
                'risk_metodu' => $this->yeniRiskMetodu,
                'risk_puani' => $riskSonuc['puan'],
                'risk_duzeyi' => $riskSonuc['duzey'],
            ] : []),
        ];

        $this->reset('yeniTespit', 'yeniOneri', 'yeniSorumlu', 'yeniTermin', 'yeniFoto', 'yeniOlasilik', 'yeniFrekans', 'yeniSiddet');
        $this->yeniOncelik = 'orta';
    }

    /*
    |--------------------------------------------------------------------------
    | DÖF şablonlarım (site denetimi 22.11 madde 15, 11.12.2026)
    |--------------------------------------------------------------------------
    | Sık yazılan tespit + düzeltici faaliyet + öncelik + sorumlu, users.ayarlar['dof_sablonlari']'nda
    | saklanır; "Şablondan doldur" elle giriş alanlarını doldurur (termin / fotoğraf her seferinde ayrı).
    */

    public const DOF_SABLON_SINIRI = 50;

    public string $dofSablonSecimi = '';

    /** @return array<int, array{tespit: string, oneri: ?string, oncelik: string, sorumlu: ?string}> */
    #[Computed]
    public function dofSablonlari(): array
    {
        $user = Filament::auth()->user();

        return array_values((array) (((array) ($user?->ayarlar ?? []))['dof_sablonlari'] ?? []));
    }

    public function dofSablonKaydet(): void
    {
        $tespit = trim((string) $this->yeniTespit);
        if ($tespit === '') {
            Notification::make()->title('Önce tespiti yazın')->body('Şablon, elle giriş alanlarındaki tespit ve düzeltici faaliyetten oluşur.')->warning()->send();

            return;
        }

        $sablonlar = collect($this->dofSablonlari)->reject(fn ($s) => mb_strtolower(trim($s['tespit'])) === mb_strtolower($tespit))->values();
        if ($sablonlar->count() >= self::DOF_SABLON_SINIRI) {
            Notification::make()->title('En çok '.self::DOF_SABLON_SINIRI.' DÖF şablonu kaydedilebilir')->body('Kullanmadığınız bir şablonu silin.')->warning()->send();

            return;
        }

        $sablonlar->push([
            'tespit' => mb_substr($tespit, 0, 1000),
            'oneri' => filled($this->yeniOneri) ? mb_substr(trim((string) $this->yeniOneri), 0, 2000) : null,
            'oncelik' => $this->yeniOncelik,
            'sorumlu' => filled($this->yeniSorumlu) ? trim((string) $this->yeniSorumlu) : null,
        ]);
        \App\Support\KullaniciAyarlari::kaydet(Filament::auth()->user(), ['dof_sablonlari' => $sablonlar->sortBy('tespit', SORT_NATURAL | SORT_FLAG_CASE)->values()->all()]);
        unset($this->dofSablonlari);

        Notification::make()->title('DÖF şablonu kaydedildi')->body(\Illuminate\Support\Str::limit($tespit, 80))->success()->send();
    }

    public function updatedDofSablonSecimi(): void
    {
        $s = $this->dofSablonSecimi === '' ? null : ($this->dofSablonlari[(int) $this->dofSablonSecimi] ?? null);
        if (! $s) {
            return;
        }

        $this->yeniTespit = $s['tespit'];
        $this->yeniOneri = $s['oneri'] ?? null;
        $this->yeniOncelik = array_key_exists($s['oncelik'] ?? '', $this->oncelikler) ? $s['oncelik'] : 'orta';
        $this->yeniSorumlu = $s['sorumlu'] ?? null;
    }

    public function dofSablonSil(): void
    {
        $sablonlar = $this->dofSablonlari;
        $i = $this->dofSablonSecimi === '' ? null : (int) $this->dofSablonSecimi;
        if ($i === null || ! isset($sablonlar[$i])) {
            return;
        }

        unset($sablonlar[$i]);
        \App\Support\KullaniciAyarlari::kaydet(Filament::auth()->user(), ['dof_sablonlari' => array_values($sablonlar)]);
        unset($this->dofSablonlari);
        $this->dofSablonSecimi = '';

        Notification::make()->title('DÖF şablonu silindi')->success()->send();
    }

    /** Hazır termin kısayolu (1 Hafta, 2 Hafta, 1 Ay, 2 Ay, 3 Ay, 6 Ay). */
    public function terminKisayolu(int $gun): void
    {
        $this->yeniTermin = now()->addDays($gun)->toDateString();
    }

    /** @return array{puan:int|float, duzey:string, renk:string, eylem:string}|null */
    #[Computed]
    public function yeniRiskSonuc(): ?array
    {
        if ($this->yeniRiskMetodu === 'standart') {
            return null;
        }

        return RiskSkorlama::hesapla(
            $this->yeniRiskMetodu,
            $this->yeniOlasilik,
            $this->yeniSiddet,
            $this->yeniRiskMetodu === 'fine_kinney' ? $this->yeniFrekans : null,
        );
    }

    public function updatedYeniOlasilik(): void
    {
        $this->riskOnceliginiSenkronla();
    }

    public function updatedYeniFrekans(): void
    {
        $this->riskOnceliginiSenkronla();
    }

    public function updatedYeniSiddet(): void
    {
        $this->riskOnceliginiSenkronla();
    }

    private function riskOnceliginiSenkronla(): void
    {
        $sonuc = $this->yeniRiskSonuc();
        if (! $sonuc || ! ($sonuc['puan'] ?? 0)) {
            return;
        }

        $puan = (float) $sonuc['puan'];
        if ($this->yeniRiskMetodu === 'fine_kinney') {
            $this->yeniOncelik = match (true) {
                $puan >= 400 => 'kritik',
                $puan >= 200 => 'yuksek',
                $puan >= 70 => 'orta',
                default => 'dusuk',
            };
        } else {
            $this->yeniOncelik = match (true) {
                $puan >= 20 => 'kritik',
                $puan >= 12 => 'yuksek',
                $puan >= 6 => 'orta',
                default => 'dusuk',
            };
        }
    }

    /** Ham saha notundan Tespit + Düzeltici Faaliyet (Öneri) + Öncelik oto-doldurma. */
    public function aiOtoDoldur(): void
    {
        $not = trim((string) $this->yeniTespit);
        if ($not === '') {
            Notification::make()->title('Önce kısa bir tespit / uygunsuzluk notu yazın')->warning()->send();

            return;
        }

        if ($this->aiAktif && ($oneri = GeminiOneriDanismani::oner($not))) {
            $this->yeniOneri = $oneri;
            Notification::make()->title('Düzeltici faaliyet yapay zekâ ile dolduruldu')->success()->send();

            return;
        }

        $kucuk = mb_strtolower($not, 'UTF-8');
        $this->yeniOneri = match (true) {
            str_contains($kucuk, 'elektrik') || str_contains($kucuk, 'pano') || str_contains($kucuk, 'kablo')
                => 'Elektrik panosu ve açık kablolar yetkili elektrikçi tarafından izole edilmeli, kaçak akım rölesi (30 mA) kontrol edilmeli, pano önü yalıtkan paspas tamamlanmalı ve yetkisiz erişime karşı kilitlenmelidir.',
            str_contains($kucuk, 'yangın') || str_contains($kucuk, 'tüp') || str_contains($kucuk, 'acil çıkış')
                => 'Yangın söndürme tüplerinin basınç/dolum kontrolleri yapılmalı, yerden 90 cm yüksekliğe asılmalı, önleri ve acil çıkış güzergâhları malzeme istifinden arındırılarak sürekli açık tutulmalıdır.',
            str_contains($kucuk, 'iskele') || str_contains($kucuk, 'yüksek') || str_contains($kucuk, 'korkuluk') || str_contains($kucuk, 'boşluk')
                => 'Düşme tehlikesi bulunan kat/şaft boşluklarına standartlara uygun (110 cm üst, 55 cm ara kayıt ve 15 cm topuk levhalı) korkuluk yapılmalı, emniyet kemeri yaşam hattı kurulmalıdır.',
            str_contains($kucuk, 'kkd') || str_contains($kucuk, 'baret') || str_contains($kucuk, 'gözlük') || str_contains($kucuk, 'ayakkabı')
                => 'Çalışanlara yapılan işe uygun EN standartlı Kişisel Koruyucu Donanım (KKD) zimmet tutanağı ile teslim edilmeli, sahada kullanımı günlük olarak denetlenmelidir.',
            str_contains($kucuk, 'makine') || str_contains($kucuk, 'koruyucu') || str_contains($kucuk, 'pres') || str_contains($kucuk, 'acil durdurma')
                => 'Makinenin döner/hareketli aksam koruyucu muhafazaları ve acil durdurma (E-Stop) butonu aktif hale getirilmeli, güvenlik donanımı devre dışı bırakılarak kesinlikle çalıştırılmamalıdır.',
            str_contains($kucuk, 'kimyasal') || str_contains($kucuk, 'msds') || str_contains($kucuk, 'depolama')
                => 'Kimyasal maddelerin Türkçe Güvenlik Bilgi Formları (GBF/MSDS) çalışma alanına asılmalı, taşma havuzlu ve havalandırmalı alanda etiketli şekilde depolanmalıdır.',
            default
                => 'Tespit edilen uygunsuzluk 6331 sayılı İSG Kanunu m.4 kapsamında teknik ve idari tedbirlerle giderilmeli, ilgili çalışanlara bilgilendirme yapılarak tekrarını önleyici saha kontrolü sağlanmalıdır.',
        };

        Notification::make()->title('Düzeltici faaliyet önerisi otomatik dolduruldu')->success()->send();
    }

    public function tablodanAktar(array $data): void
    {
        $yol = (string) ($data['dosya'] ?? '');
        $adi = (string) ($data['dosya_adi'] ?? $yol);
        $metin = trim((string) ($data['metin'] ?? ''));

        try {
            $sonuc = $yol !== ''
                ? DofTabloOkuyucu::oku(Storage::disk('local')->path($yol), pathinfo($adi, PATHINFO_EXTENSION))
                : ($metin !== '' ? DofTabloOkuyucu::okuMetin($metin) : ['bilgi' => [], 'maddeler' => []]);
        } catch (\Throwable $e) {
            report($e);
            $sonuc = ['bilgi' => [], 'maddeler' => []];
        } finally {
            if ($yol !== '') {
                Storage::disk('local')->delete($yol);
            }
        }

        $fotolar = array_values(array_filter((array) ($data['fotograflar'] ?? [])));

        if (! $sonuc['maddeler']) {
            Storage::disk('public')->delete($fotolar);
            Notification::make()
                ->title('Dosyada DÖF tablosu bulunamadı')
                ->body('Tabloda "Tespit / Uygunsuzluk" ve "Öneri / Düzeltici Faaliyet" başlıklı sütunlar olmalı.')
                ->danger()->send();

            return;
        }

        // 14.11.2026: Fotoğraf No'ya göre fotoğraf + Gemini işaretiyle numaralı çember (ortak yardımcı, 13.12.2026).
        $sonuc = DofTabloOkuyucu::fotograflariBagla($sonuc, $fotolar, (array) ($data['fotograf_adlari'] ?? []), $this->dofIlkMaddeNo());
        $fotosuz = $sonuc['fotosuz'];

        $this->aktarimUygula($sonuc);

        if ($uyari = \App\Support\SahaBulguExcelOkuyucu::fotoUyarisi($fotosuz, count($fotolar))) {
            Notification::make()->title('Bazı maddeler fotoğrafsız eklendi')->body($uyari)->warning()->persistent()->send();
        }
    }

    /** Bu sayfada aktarılan ilk maddenin rapordaki numarası (çember numarası için). */
    protected function dofIlkMaddeNo(): int
    {
        return count($this->maddeler) + 1;
    }

    /** "Hazır Rapor Yükle"ye DÖF tablosu verildiyse bu sayfada yönlendirmeden aktarılır. */
    protected function dofTablosunuAktar(array $tablo)
    {
        $this->aktarimUygula($tablo);

        return null;
    }

    /**
     * DofTabloOkuyucu sonucunu sayfaya işler — "Word/Excel'den Aktar", "Hazır
     * Rapor Yükle"ye verilen DÖF tablosu ve başka sayfadan yönlendirme ortak.
     *
     * @param  array{bilgi: array<string, string>, maddeler: array<int, array<string, mixed>>}  $sonuc
     */
    public function aktarimUygula(array $sonuc): void
    {
        // Dosyadan yalnız alan/bölge ve tarihler alınır; kişi bilgileri (gözetim
        // yapan, sertifika, işveren vekili, sorumlu kişi) firma kaydından gelir —
        // dosyadaki yalnız firmada karşılığı boşsa kullanılır.
        $firmadan = array_filter($this->firmaKunyesi());

        foreach ($sonuc['bilgi'] ?? [] as $alan => $deger) {
            if (isset($firmadan[$alan]) || $alan === 'sorumluKisi') {
                continue;
            }

            if (blank($this->{$alan}) || $alan === 'raporTarihi') {
                $this->{$alan} = $deger;
            }
        }

        foreach ($firmadan as $alan => $deger) {
            $this->{$alan} = $deger;
        }

        $maddeler = array_map(function (array $m) {
            unset($m['foto_no'], $m['isaret']);

            return $m;
        }, $sonuc['maddeler']);
        $this->maddeler = [...$this->maddeler, ...$maddeler];

        $fotolu = count(array_filter($maddeler, fn (array $m) => filled($m['foto_yolu'] ?? null)));
        $fotoNotu = ($fotolu ? $fotolu.' maddeye fotoğraf bağlandı. ' : '')
            .(! empty($sonuc['isaretlenen']) ? $sonuc['isaretlenen'].' maddede uygunsuzluğun yeri fotoğrafta numaralı çemberle işaretlendi. ' : '');

        Notification::make()
            ->title(count($sonuc['maddeler']).' madde aktarıldı')
            ->body($fotoNotu.($this->firma ? 'Eksik fotoğrafları ekleyip "DÖF Raporu (Kaydet ve İndir)" ile çıktı alın.' : 'Kaydetmek için firmayı seçin.'))
            ->success()->send();
    }

    public function updatedMaddeFotolari($dosya, $index): void
    {
        $index = (int) $index;

        if (! isset($this->maddeler[$index]) || ! $dosya) {
            return;
        }

        if (in_array((string) ($this->maddeler[$index]['durum'] ?? 'acik'), DofRaporu::KAPALI_DURUMLAR, true)) {
            unset($this->maddeFotolari[$index]);
            Notification::make()->title('Kapatılmış (CLOSED) DÖF maddesi düzenlenemez')->danger()->send();

            return;
        }

        $this->validate(['maddeFotolari.'.$index => 'image|max:10240']);

        $this->maddeler[$index]['foto_yolu'] = $dosya->store('dof-foto', 'public');
        unset($this->maddeFotolari[$index]);
    }

    public function maddeFotoKaldir(int $index): void
    {
        if (! isset($this->maddeler[$index])) {
            return;
        }

        if (in_array((string) ($this->maddeler[$index]['durum'] ?? 'acik'), DofRaporu::KAPALI_DURUMLAR, true)) {
            Notification::make()->title('Kapatılmış (CLOSED) DÖF maddesi düzenlenemez')->danger()->send();

            return;
        }

        $this->maddeler[$index]['foto_yolu'] = null;
    }

    public function maddeSil(int $index): void
    {
        if (isset($this->maddeler[$index]) && ($this->maddeler[$index]['durum'] ?? 'acik') === 'tamamlandi') {
            Notification::make()
                ->title('Kapatılmış (CLOSED) DÖF maddesi silinemez')
                ->body('Kapatılan kayıtlar kalıcı arşivde saklanır.')
                ->danger()
                ->send();

            return;
        }

        unset($this->maddeler[$index]);
        $this->maddeler = array_values($this->maddeler);
        $this->maddeFotolari = [];
    }

    public function durumGuncelle(int $index, string $durum, ?string $kapatmaNotu = null): void
    {
        if (! isset($this->maddeler[$index])) {
            return;
        }

        if (($this->maddeler[$index]['durum'] ?? 'acik') === 'tamamlandi') {
            Notification::make()
                ->title('Kapatılmış (CLOSED) DÖF maddesi değiştirilemez')
                ->body('Kapatılan kayıtlar yeniden açılamaz veya düzenlenemez.')
                ->danger()
                ->send();

            return;
        }

        if ($durum === 'tamamlandi') {
            $madde = $this->maddeler[$index];
            $not = trim((string) ($kapatmaNotu ?? ($madde['kapatma_notu'] ?? '')));
            // foto_yolu uygunsuzluğun tespit fotoğrafıdır; giderildiğinin kanıtı sayılmaz.
            $fotoVar = filled($madde['kapatma_foto'] ?? null);

            if (! $fotoVar) {
                Notification::make()
                    ->title('Kapanış fotoğrafı zorunludur')
                    ->body('DÖF maddesi Kapatıldı (CLOSED) durumuna geçerken kapanış fotoğrafı eklenmelidir.')
                    ->danger()
                    ->send();

                return;
            }

            if ($not !== '') {
                $this->maddeler[$index]['kapatma_notu'] = $not;
            }
            $simdi = now();
            $this->maddeler[$index]['kapatma_tarihi'] ??= $simdi->toDateString();
            $this->maddeler[$index]['closed_at'] = $simdi->toIso8601String();
            $this->maddeler[$index]['closed_by'] = Filament::auth()->id();
            $this->maddeler[$index]['closed_by_name'] = Filament::auth()->user()?->name;
        }

        $this->maddeler[$index]['durum'] = $durum;
    }

    public function aiOnerisiAl(): void
    {
        $oneri = GeminiOneriDanismani::oner((string) $this->yeniTespit);

        if ($oneri) {
            $this->yeniOneri = $oneri;
        } else {
            Notification::make()->title('Öneri alınamadı')->body('Yapay zeka şu an kullanılamıyor.')->warning()->send();
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Kaydet & PDF
    |--------------------------------------------------------------------------
    */

    private function kaydet(): ?DofRaporu
    {
        if (! $this->firma) {
            Notification::make()->title('Önce firma seçin')->danger()->send();

            return null;
        }

        if (! $this->maddeler) {
            Notification::make()->title('En az bir DÖF maddesi ekleyin')->danger()->send();

            return null;
        }

        $d = $this->kayitIcin(DofRaporu::class, [
            'firma_id' => $this->firma->id,
            'alan_bolge' => $this->alanBolge,
            'gozetim_tarih_araligi' => $this->gozetimTarihAraligi,
            'rapor_tarihi' => $this->raporTarihi,
            'gozetim_yapan' => $this->gozetimYapan,
            'gozetim_yapan_sertifika_no' => $this->gozetimYapanSertifikaNo,
            'gozetim_yapan_kase' => $this->firma->igu?->kase_gorseli,
            'sorumlu_kisi' => $this->sorumluKisi,
            'isveren_vekili_adi' => $this->isverenVekiliAdi,
            'maddeler' => $this->maddeler,
        ]);
        try {
            $d->save();
        } catch (\LogicException $e) {
            Notification::make()->title('Kilitli kayıt değiştirilemez')->body($e->getMessage())->danger()->send();

            return null;
        }

        // Kayıt maddeleri ortak bulgulara bağladı (bulgu_id); sayfa da bunu taşısın,
        // tekrar kaydedilirse aynı bulgular kullanılsın.
        $this->maddeler = $d->fresh()->maddeler ?? $this->maddeler;

        // Olay Kaydı'ndan gelen DÖF → olayın "DÖF" sütununa bağla (ilk DÖF korunur).
        if ($this->kaynakOlayKaydiId) {
            OlayKaydi::where('firma_id', $this->firma->id)
                ->whereKey($this->kaynakOlayKaydiId)
                ->whereNull('dof_raporu_id')
                ->update(['dof_raporu_id' => $d->id]);
        }

        unset($this->gecmisKayitlar);

        return $d;
    }

    protected function hazirRaporKategorisi(): string
    {
        return 'dof';
    }

    protected function getHeaderActions(): array
    {
        return [
            // [UX2][UI2] Tek birincil CTA ("DÖF Raporu (Kaydet ve İndir)"); ikincil işlemler İçe Aktar ve Çıktı & Paylaş gruplarında toplanır.
            $this->kaydetAction()->color('gray')->outlined(),
            $this->yeniKayitAction(),

            ActionGroup::make([
                Action::make('bulgulardanEkle')
                    ->label('Saha Bulgularından Ekle')
                    ->icon('heroicon-o-queue-list')
                    ->color('gray')
                    ->visible(fn () => $this->firma !== null)
                    ->modalDescription('Saha Bulguları\'nda kayıtlı açık bulgular DÖF maddesi olarak eklenir; madde tamamlanınca bulgu da kapanır.')
                    ->schema([
                        \Filament\Forms\Components\CheckboxList::make('idler')
                            ->label('Açık bulgular')
                            ->options(fn () => \App\Support\BulguHavuzu::secenekler($this->firma->id, $this->maddeler))
                            ->required()
                            ->bulkToggleable(),
                    ])
                    ->action(function (array $data): void {
                        $eklenen = \App\Models\SahaBulgusu::query()->where('firma_id', $this->firma->id)->whereIn('id', $data['idler'])->orderBy('id')->get();
                        $this->maddeler = [...$this->maddeler, ...$eklenen->map(fn (\App\Models\SahaBulgusu $b) => \App\Support\BulguDonusturucu::dofMaddesi($b, bolumOnEki: true))->all()];
                        Notification::make()->title($eklenen->count().' bulgu eklendi')->success()->send();
                    }),

                Action::make('tablodanAktar')
                    ->label("Word/Excel'den Aktar")
                    ->icon('heroicon-o-table-cells')
                    ->color('gray')
                    ->modalHeading("Word/Excel/CSV veya tablodan DÖF aktar")
                    ->modalDescription('Bilgisayarda hazırladığınız Word/Excel/CSV dosyasını yükleyin ya da Gemini\'nin verdiği CSV / Markdown tabloyu doğrudan yapıştırın. Maddeler listeye eklenir, fotoğraflar Fotoğraf No\'ya göre eşleşir.')
                    ->modalSubmitActionLabel('Aktar')
                    ->stickyModalFooter()
                    ->schema([
                        // MIME yerine uzantı — gerekçe DosyaKabul'de.
                        \App\Filament\Support\DosyaKabul::uygula(FileUpload::make('dosya')->storeFileNamesIn('dosya_adi')
                            ->label('Word (.docx), Excel (.xlsx/.xls) veya CSV (.csv) dosyası')
                            ->disk('local')->directory('dof-aktarim'), ['docx', 'xlsx', 'xls', 'csv'])
                            ->maxSize(20480)
                            ->required(fn (Get $get): bool => blank($get('metin')))
                            ->validationMessages(['required' => 'Word/Excel/CSV dosyası yükleyin veya aşağıdaki kutuya tablo metnini yapıştırın.']),
                        Textarea::make('metin')
                            ->label('Veya Tablo / CSV Metnini Yapıştır')
                            ->rows(5)
                            ->placeholder("Fotoğraf No,Tespit,Öneri,Öncelik,Sorumlu,Termin,Dayanak,İşaret X,İşaret Y,İşaret Çap\n1,Korkuluk eksik,Korkuluk kurulmalı,Kritik,İşveren,...")
                            ->helperText('Dosya yüklemek yerine Gemini\'nin verdiği CSV ya da "|" Markdown tablosunu doğrudan buraya yapıştırabilirsiniz.'),
                        FileUpload::make('fotograflar')
                            ->label('Fotoğraflar (isteğe bağlı)')
                            ->helperText('Tablodaki "Fotoğraf No"ya göre maddelere yerleşir. Dosya adları numaralıysa (1.jpg, 2.jpg…) numaraya, değilse sıraya bakılır (sürükleyerek düzeltebilirsiniz). Fotoğrafı Excel/Word\'de maddenin satırına yapıştırdıysanız burayı boş bırakın.')
                            ->storeFileNamesIn('fotograf_adlari')
                            ->image()
                            ->multiple()
                            ->reorderable()
                            ->appendFiles()
                            ->maxFiles(20)
                            ->maxSize(10240)
                            ->disk('public')->directory('dof-foto'),
                    ])
                    ->action(fn (array $data) => $this->tablodanAktar($data)),

                $this->hazirRaporYukleAction(),
            ])
                ->label('İçe Aktar')
                ->icon('heroicon-o-arrow-up-tray')
                ->color('gray')
                ->outlined()
                ->button()
                ->dropdownWidth(\Filament\Support\Enums\Width::Small),

            ActionGroup::make([
                \App\Support\TopluTespitDofUretici::filamentAction(fn (): ?Firma => $this->firma),

                Action::make('word')
                    ->label('Word (.docx) İndir')
                    ->icon('heroicon-o-document-text')
                    ->color('gray')
                    ->visible(fn () => $this->firma !== null)
                    ->action(function () {
                        $d = $this->kaydet();

                        if (! $d) {
                            return null;
                        }

                        $this->ciktiAlindi();

                        return DofRaporuUretici::word($d);
                    }),

                Action::make('whatsapp')
                    ->label('WhatsApp ile İşverene Gönder')
                    ->color('success')
                    ->icon('heroicon-o-chat-bubble-left-right')
                    ->visible(fn () => $this->firma !== null)
                    ->action(function (): void {
                        if ($d = $this->kaydet()) {
                            $this->whatsappAc($this->getWhatsappShareUrl($d->id), 'DÖF raporu');
                        }
                    }),

                // [UX6] Tek tık handoff: açık DÖF maddelerini doğrudan firmanın Tespit ve Öneri Defterine aktarır.
                Action::make('deftereAktar')
                    ->label('Deftere İşle →')
                    ->color('warning')
                    ->icon('heroicon-o-book-open')
                    ->visible(fn () => $this->firma !== null)
                    ->tooltip('Açık DÖF maddelerini firmanın Onaylı Tespit ve Öneri Defterine tek tıkla ekler ve Defter ekranını açar.')
                    ->action(function () {
                        $aciklar = collect($this->maddeler)
                            ->filter(fn (array $m) => ($m['durum'] ?? 'acik') !== 'tamamlandi' && filled($m['tespit'] ?? null))
                            ->values();

                        if ($aciklar->isNotEmpty()) {
                            $defter = \App\Models\TespitOneriDefteri::firmaIcin($this->firma);
                            $mevcut = array_values($defter->maddeler ?? []);
                            $mevcutTespitler = collect($mevcut)->pluck('tespit')->filter()->all();
                            $eklenen = 0;

                            foreach ($aciklar as $m) {
                                $tespit = trim((string) ($m['tespit'] ?? ''));
                                if (in_array($tespit, $mevcutTespitler, true)) {
                                    continue;
                                }
                                $mevcut[] = [
                                    'tespit' => $tespit,
                                    'oneri' => trim((string) ($m['oneri'] ?? '')) ?: \App\Models\TespitOneriDefteri::VARSAYILAN_ONERI,
                                    'oncelik' => $m['oncelik'] ?? 'orta',
                                    'dayanak' => 'DÖF Raporu Aktarımı (6331 SK m.4 & m.10)',
                                    'hayati_tehlike' => ($m['oncelik'] ?? '') === 'kritik',
                                ];
                                $eklenen++;
                            }

                            if ($eklenen > 0) {
                                $defter->update(['maddeler' => $mevcut]);
                                Notification::make()->title("{$eklenen} açık DÖF maddesi Tespit ve Öneri Defterine aktarıldı")->success()->send();
                            }
                        }

                        return $this->redirect(TespitOneriDefteri::getUrl(['firma' => $this->firmaId]));
                    }),
            ])
                ->label('Çıktı & Paylaş')
                ->icon('heroicon-o-share')
                ->color('gray')
                ->outlined()
                ->button()
                ->dropdownWidth(\Filament\Support\Enums\Width::Small)
                ->visible(fn () => $this->firma !== null),

            Action::make('pdf')
                ->label('DÖF Raporu (Kaydet ve İndir)')
                ->color('accent')
                ->icon('heroicon-o-document-arrow-down')
                ->visible(fn () => $this->firma !== null)
                ->schema([ImzaSecenegi::alan()])
                ->action(function (array $data) {
                    $d = $this->kaydet();

                    if (! $d) {
                        return null;
                    }

                    $this->ciktiAlindi();   // aynı formun diğer çıktıları aynı belgeyi kullanır

                    Notification::make()->title('DÖF raporu kaydedildi')->body($d->belge_no)->success()->send();

                    return DofRaporuUretici::pdf($d, ImzaSecenegi::secili($data));
                }),
        ];
    }

    /**
     * DÖF raporunu işverene gönderen WhatsApp bağlantısı (imzalı 30 günlük PDF bağlantısıyla).
     * İşverenin cep telefonu yoksa null.
     */
    public function getWhatsappShareUrl(int $dofReportId): ?string
    {
        $d = $this->firma?->dofRaporlari()->find($dofReportId);

        return $d ? \App\Support\IsverenWhatsApp::url($d->firma, \App\Support\IsverenWhatsApp::dofMesaji($d)) : null;
    }

    public function gecmisWhatsapp(int $id): void
    {
        $this->whatsappAc($this->getWhatsappShareUrl($id), 'DÖF raporu');
    }

    public function gecmisPdf(int $id)
    {
        $d = $this->firma?->dofRaporlari()->find($id);

        return $d ? DofRaporuUretici::pdf($d) : null;
    }

    public function gecmisWord(int $id)
    {
        $d = $this->firma?->dofRaporlari()->find($id);

        return $d ? DofRaporuUretici::word($d) : null;
    }

    public function gecmisSil(int $id): void
    {
        $d = $this->firma?->dofRaporlari()->find($id);
        if (! $d) {
            return;
        }
        $kapaliVar = collect($d->maddeler ?? [])->contains(
            fn ($m) => in_array((string) ($m['durum'] ?? ''), ['tamamlandi', 'CLOSED', 'kapandi'], true)
        );
        if ($kapaliVar) {
            Notification::make()
                ->title('Kapatılmış madde içeren DÖF raporu silinemez')
                ->body('6331 arşiv ve denetim izi gereği kapatılan kayıtlar silmeye kilitlidir.')
                ->danger()
                ->send();

            return;
        }
        $d->delete();
        unset($this->gecmisKayitlar);
        Notification::make()->title('Kayıt silindi')->success()->send();
    }
}
