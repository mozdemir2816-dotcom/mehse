<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\SinirliErisim;
use App\Filament\Concerns\WhatsAppGonderir;
use App\Filament\Support\ImzaSecenegi;
use App\Models\Calisan;
use App\Models\DofRaporu;
use App\Models\Firma;
use App\Models\RiskDegerlendirmesi;
use App\Models\SahaDenetimi as SahaDenetimiModel;
use App\Models\SahaDenetimiOzelMadde;
use App\Support\GuvenliFoto;
use App\Support\HaftalikEkipmanKontrolUretici;
use App\Support\IsgVerisi;
use App\Support\IsverenWhatsApp;
use App\Support\KomutaFirma;
use App\Support\RiskSkorlama;
use App\Support\SahaDenetimiUretici;
use App\Support\SahaFineKinneyKutuphanesi;
use App\Support\SahaSektorDefteri;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Facades\Filament;
use Filament\Forms\Components\CheckboxList;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\WithFileUploads;
use UnitEnum;

/**
 * Saha Denetimi ("Şantiye Denetim ve Değerlendirme") — isgpratik SAHA
 * DENETİMİ/1-15.jpg + gerçek örnek PDF. 9 kategori / 41 maddelik kontrol
 * listesi tek sayfada doldurulur (isgpratik'teki 9 adımlı sihirbaz yerine);
 * PDF çıktısı isgpratik'in gerçek raporuyla birebir aynı düzende.
 */
class SahaDenetimi extends Page
{
    use SinirliErisim;
    use WhatsAppGonderir;
    use WithFileUploads;

    protected string $view = 'filament.pages.saha-denetimi';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static string|UnitEnum|null $navigationGroup = 'Genel';

    /** Menüde gizli — ana sayfasının sekme şeridinden açılır (App\Support\SayfaAileleri). */
    protected static bool $shouldRegisterNavigation = false;

    protected static ?int $navigationSort = 97;

    protected static ?string $slug = 'saha-denetimi';

    protected static ?string $title = 'Saha Denetimi';

    protected static ?string $navigationLabel = 'Saha Denetimi';

    #[Url(as: 'firma')]
    public ?int $firmaId = null;

    public ?string $isTanimi = null;

    public ?string $santiyeAdi = null;

    public ?string $santiyeSorumlusu = null;

    public ?string $isReferansNo = null;

    public ?string $denetimTarihi = null;

    public ?string $denetimSaati = null;

    public ?string $denetciAdi = null;

    /** null = tüm sektörler için ortak liste — config isg.risk_ai.sektorler */
    public ?string $sektorAnahtari = null;

    /** "Sektöre Özgü Kontrol" bölümü: SahaSektorDefteri sektör anahtarı (40 sektör). */
    public ?string $defterSektoru = null;

    /** "Fine-Kinney Saha Gözetimi" bölümü: SahaFineKinneyKutuphanesi sektör anahtarı (40 sektör × 20 madde). */
    public ?string $fkSektoru = null;

    /** @var array<string, array{sonuc: ?string, aciklama: ?string, foto_yolu: ?string, fotolar?: array<int, string>}> kod => cevap */
    public array $cevaplar = [];

    /** @var array<string, UploadedFile|array<int, UploadedFile>> kod => yüklenen fotoğraf(lar) — madde başına birden fazla kanıt */
    public array $fotoYuklemeleri = [];

    /** @var array<int, array{ad_soyad: string, gorev: ?string, kkd: string}> */
    public array $ekipUyeleri = [];

    public ?string $yeniEkipAdSoyad = null;

    public ?string $yeniEkipGorev = null;

    /** @var array<int, string> */
    public array $yeniEkipKkd = [];

    public ?string $genelNotlar = null;

    public bool $taslakYuklendi = false;

    public ?string $yeniOzelSektorAnahtari = null;

    public ?string $yeniOzelKategoriAdi = null;

    public ?string $yeniOzelIfade = null;

    public bool $yeniOzelKritik = false;

    public bool $yeniOzelUygulanamazIzni = true;

    public function mount(): void
    {
        $this->denetimTarihi = now()->toDateString();
        $this->denetimSaati = now()->format('H:i');

        $this->cevaplariSenkronizeEt();

        // ?firma= yoksa Saha modülü ortak firma bağlamı (App\Support\KomutaFirma) açılır.
        if ($firmaId = request()->integer('firma') ?: KomutaFirma::baslangic($this->firmalar)) {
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

    /** Sabit 41 madde + kullanıcının o sektör için eklediği özel maddeler. */
    #[Computed]
    public function kategoriler(): array
    {
        $kategoriler = config('isg.saha_denetimi.kategoriler');

        $gecerliOzelMaddeler = $this->ozelMaddeler
            ->filter(fn (SahaDenetimiOzelMadde $m) => $m->sektor_anahtari === null || $m->sektor_anahtari === $this->sektorAnahtari)
            ->groupBy('kategori_ad');

        foreach ($gecerliOzelMaddeler as $kategoriAdi => $maddeler) {
            $ozelMaddeListesi = $maddeler->map(fn (SahaDenetimiOzelMadde $m) => [
                'kod' => 'OZL'.$m->id,
                'ifade' => $m->ifade,
                'kritik' => $m->kritik,
                'uygulanamaz_izni' => $m->uygulanamaz_izni,
            ])->values()->all();

            $eslesenAnahtar = collect($kategoriler)->search(fn ($k) => $k['ad'] === $kategoriAdi);

            if ($eslesenAnahtar !== false) {
                $kategoriler[$eslesenAnahtar]['maddeler'] = [...$kategoriler[$eslesenAnahtar]['maddeler'], ...$ozelMaddeListesi];
            } else {
                $kategoriler['ozel_'.Str::slug($kategoriAdi, '_')] = ['ad' => $kategoriAdi, 'maddeler' => $ozelMaddeListesi];
            }
        }

        // Master defterdeki sektöre özgü 40 maddelik liste (dayanak mevzuat + öneri ile).
        if ($defter = SahaSektorDefteri::kategori($this->defterSektoru)) {
            $kategoriler['sektor_defteri'] = $defter;
        }

        // Fine-Kinney saha gözetimi kütüphanesi — varsayılan O/F/Ş puanı ve DÖF önerisiyle.
        if ($fk = SahaFineKinneyKutuphanesi::kategori($this->fkSektoru)) {
            $kategoriler['fine_kinney'] = $fk;
        }

        return $kategoriler;
    }

    /** @return array<string, string> */
    #[Computed]
    public function defterSektorleri(): array
    {
        return SahaSektorDefteri::sektorler();
    }

    /** @return array<string, string> */
    #[Computed]
    public function fkSektorleri(): array
    {
        return SahaFineKinneyKutuphanesi::sektorler();
    }

    /** @return array{olasilik: array<string, string>, frekans: array<string, string>, siddet: array<string, string>} */
    #[Computed]
    public function kinneyOlcekleri(): array
    {
        return [
            'olasilik' => RiskSkorlama::olcek('fine_kinney', 'olasilik'),
            'frekans' => RiskSkorlama::olcek('fine_kinney', 'frekans'),
            'siddet' => RiskSkorlama::olcek('fine_kinney', 'siddet'),
        ];
    }

    #[Computed]
    public function kkdSecenekleri(): array
    {
        return config('isg.saha_denetimi.kkd_secenekleri');
    }

    #[Computed]
    public function sektorler(): array
    {
        return collect(config('isg.risk_ai.sektorler'))->map(fn ($s) => $s['ad'])->all();
    }

    /** @return Collection<int, SahaDenetimiOzelMadde> */
    #[Computed]
    public function ozelMaddeler(): Collection
    {
        return SahaDenetimiOzelMadde::where('user_id', Filament::auth()->id())
            ->orderBy('kategori_ad')
            ->orderBy('sira')
            ->get();
    }

    /** @return Collection<int, Calisan> */
    #[Computed]
    public function calisanlar(): Collection
    {
        return $this->firma?->calisanlar()->orderBy('ad_soyad')->get() ?? collect();
    }

    /** @return array{uygun: int, uygun_degil: int, yuzde: float, kritik_var: bool} */
    #[Computed]
    public function canliSonuc(): array
    {
        $maddeler = $this->tumMaddeler();
        $uygun = 0;
        $uygunDegil = 0;
        $kritikVar = false;

        foreach ($maddeler as $kod => $madde) {
            $cevap = $this->cevaplar[$this->anahtar($kod)] ?? null;

            if (($cevap['sonuc'] ?? null) === 'uygun') {
                $uygun++;
            } elseif (($cevap['sonuc'] ?? null) === 'uygun_degil') {
                $uygunDegil++;
                if ($madde['kritik']) {
                    $kritikVar = true;
                }
            }
        }

        $cevaplanan = $uygun + $uygunDegil;

        return [
            'uygun' => $uygun,
            'uygun_degil' => $uygunDegil,
            'yuzde' => $cevaplanan > 0 ? round($uygun / $cevaplanan * 100, 2) : 0.0,
            'kritik_var' => $kritikVar,
        ];
    }

    /** @return Collection<int, SahaDenetimiModel> */
    #[Computed]
    public function gecmisKayitlar(): Collection
    {
        return $this->firma?->sahaDenetimleri()->where('durum', 'tamamlandi')->latest()->get() ?? collect();
    }

    /** Firma başına en fazla 1 açık taslak — "kaldığı yerden devam et". */
    #[Computed]
    public function aktifTaslak(): ?SahaDenetimiModel
    {
        return $this->firma?->sahaDenetimleri()->where('durum', 'taslak')->first();
    }

    /** kod => madde config (tüm kategoriler + özel maddeler düzleştirilmiş). */
    private function tumMaddeler(): array
    {
        $sonuc = [];

        foreach ($this->kategoriler as $kategoriAnahtari => $kategori) {
            foreach ($kategori['maddeler'] as $madde) {
                $sonuc[$madde['kod']] = [...$madde, 'kategori_anahtari' => $kategoriAnahtari, 'kategori_ad' => $kategori['ad']];
            }
        }

        return $sonuc;
    }

    /** Henüz $cevaplar'da olmayan (yeni eklenen özel) maddeler için boş cevap girişi açar. */
    private function cevaplariSenkronizeEt(): void
    {
        foreach ($this->tumMaddeler() as $kod => $madde) {
            $anahtar = $this->anahtar($kod);

            if (! isset($this->cevaplar[$anahtar])) {
                $this->cevaplar[$anahtar] = ['sonuc' => null, 'aciklama' => null, 'foto_yolu' => null, 'fotolar' => [], 'risk' => null, 'sorumlu' => null, 'termin' => null];
            }
        }
    }

    /**
     * Maddenin kayıtlı fotoğrafları + bu oturumda yüklenenler (diske yazılır).
     * Örnek rapordaki gibi bir maddeye birden fazla kanıt eklenebilir.
     *
     * @return array<int, string>
     */
    private function fotolariTopla(string $anahtar, array $cevap): array
    {
        $yollar = SahaDenetimiModel::maddeFotolari($cevap);

        foreach (Arr::wrap($this->fotoYuklemeleri[$anahtar] ?? []) as $dosya) {
            if ($yuklenen = GuvenliFoto::yukle($dosya, 'saha-denetimi-foto')) {
                $yollar[] = $yuklenen;
            }
        }

        return array_values(array_unique($yollar));
    }

    /** Uygunsuz Fine-Kinney maddesinin O/F/Ş + puan + düzey alanları (diğer maddelerde boş). */
    private function fkSnapshot(array $madde, array $cevap): array
    {
        if (! isset($madde['fk']) || ($cevap['sonuc'] ?? null) !== 'uygun_degil') {
            return ['fk_olasilik' => null, 'fk_frekans' => null, 'fk_siddet' => null, 'fk_puan' => null, 'fk_duzey' => null, 'fk_seviye' => null];
        }

        $p = SahaFineKinneyKutuphanesi::puanla($cevap['fk_olasilik'] ?? null, $cevap['fk_frekans'] ?? null, $cevap['fk_siddet'] ?? null);

        return [
            'fk_olasilik' => RiskSkorlama::sayi($cevap['fk_olasilik'] ?? null),
            'fk_frekans' => RiskSkorlama::sayi($cevap['fk_frekans'] ?? null),
            'fk_siddet' => RiskSkorlama::sayi($cevap['fk_siddet'] ?? null),
            'fk_puan' => $p['seviye'] ? $p['puan'] : null,
            'fk_duzey' => $p['seviye'] ? $p['duzey'] : null,
            'fk_seviye' => $p['seviye'],
        ];
    }

    private function ifadeYaz(string $ifade): string
    {
        return str_replace('{FIRMA}', $this->firma?->unvan ?? '{FİRMA}', $ifade);
    }

    /**
     * "1.1" gibi kodlar Livewire'ın dot-notation property yolunda (wire:model,
     * ->set()) her noktayı ayrı bir dizi seviyesi sanar; bu yüzden $cevaplar/
     * $fotoYuklemeleri dizilerinde gerçek anahtar olarak nokta içermeyen bu
     * güvenli hale kullanılır (görüntüleme/PDF'te hâlâ gerçek "kod" kullanılır).
     */
    public function anahtar(string $kod): string
    {
        return str_replace('.', '_', $kod);
    }

    /*
    |--------------------------------------------------------------------------
    | Form alanları
    |--------------------------------------------------------------------------
    */

    public function updatedFirmaId(): void
    {
        KomutaFirma::sec($this->firmaId);
        unset($this->firma, $this->calisanlar, $this->gecmisKayitlar, $this->aktifTaslak);
        $this->denetciAdi = $this->firma?->igu?->ad_soyad;

        // Firma NACE kodundan Fine-Kinney sektörü otomatik seçilir (taslak varsa taslaktaki geçerli).
        $this->fkSektoru = SahaFineKinneyKutuphanesi::naceSektoru($this->firma?->nace_kodu);
        unset($this->kategoriler);
        $this->cevaplariSenkronizeEt();

        if ($taslak = $this->aktifTaslak) {
            $this->taslaktanYukle($taslak);
        }
    }

    private function taslaktanYukle(SahaDenetimiModel $taslak): void
    {
        $this->isTanimi = $taslak->is_tanimi;
        $this->santiyeAdi = $taslak->santiye_adi;
        $this->santiyeSorumlusu = $taslak->santiye_sorumlusu;
        $this->isReferansNo = $taslak->is_referans_no;
        $this->denetimTarihi = $taslak->denetim_tarihi?->toDateString() ?? $this->denetimTarihi;
        $this->denetimSaati = $taslak->denetim_saati ?? $this->denetimSaati;
        $this->denetciAdi = $taslak->denetci_adi ?: $this->denetciAdi;
        $this->sektorAnahtari = $taslak->sektor_anahtari;
        $this->defterSektoru = collect($taslak->cevaplar ?? [])->pluck('defter_sektoru')->filter()->first();
        $this->fkSektoru = collect($taslak->cevaplar ?? [])->pluck('fk_sektoru')->filter()->first() ?? $this->fkSektoru;
        $this->ekipUyeleri = $taslak->ekip_uyeleri ?? [];
        $this->genelNotlar = $taslak->genel_notlar;

        unset($this->kategoriler);
        $this->cevaplariSenkronizeEt();

        foreach ($taslak->cevaplar ?? [] as $c) {
            $anahtar = $this->anahtar($c['kod']);
            if (isset($this->cevaplar[$anahtar])) {
                $fotolar = SahaDenetimiModel::maddeFotolari($c);
                $this->cevaplar[$anahtar] = ['sonuc' => $c['sonuc'], 'aciklama' => $c['aciklama'], 'foto_yolu' => $fotolar[0] ?? null, 'fotolar' => $fotolar, 'risk' => $c['risk'] ?? null, 'sorumlu' => $c['sorumlu'] ?? null, 'termin' => $c['termin'] ?? null];

                // Fine-Kinney puanı; risk puandan türetilmişse boş bırakılır ki puan değişince yeniden türesin.
                foreach (['fk_olasilik', 'fk_frekans', 'fk_siddet'] as $alan) {
                    $this->cevaplar[$anahtar][$alan] = isset($c[$alan]) ? (string) $c[$alan] : null;
                }
                if (filled($c['fk_seviye'] ?? null) && ($c['risk'] ?? null) === $c['fk_seviye']) {
                    $this->cevaplar[$anahtar]['risk'] = null;
                }
            }
        }

        $this->taslakYuklendi = true;
    }

    public function taslakTemizle(): void
    {
        $this->aktifTaslak?->delete();
        unset($this->aktifTaslak);

        $this->reset([
            'isTanimi', 'santiyeAdi', 'santiyeSorumlusu', 'isReferansNo', 'sektorAnahtari', 'defterSektoru', 'fkSektoru',
            'ekipUyeleri', 'genelNotlar', 'cevaplar', 'taslakYuklendi',
        ]);
        $this->denetciAdi = $this->firma?->igu?->ad_soyad;
        unset($this->kategoriler);
        $this->cevaplariSenkronizeEt();

        Notification::make()->title('Taslak temizlendi')->success()->send();
    }

    public function updatedSektorAnahtari(): void
    {
        unset($this->kategoriler);
        $this->cevaplariSenkronizeEt();
    }

    public function updatedFkSektoru(): void
    {
        $this->fkSektoru = $this->fkSektoru ?: null;
        unset($this->kategoriler);
        $this->cevaplariSenkronizeEt();
    }

    public function updatedDefterSektoru(): void
    {
        $this->defterSektoru = $this->defterSektoru ?: null;
        unset($this->kategoriler);
        $this->cevaplariSenkronizeEt();
    }

    /** Maddenin önerisini (düzeltici faaliyet) uygunsuzluk açıklamasına ekler. */
    public function oneriyiAciklamayaEkle(string $kod): void
    {
        $oneri = $this->tumMaddeler()[$kod]['oneri'] ?? null;
        $anahtar = $this->anahtar($kod);

        if (! $oneri || ! isset($this->cevaplar[$anahtar])) {
            return;
        }

        $mevcut = trim((string) ($this->cevaplar[$anahtar]['aciklama'] ?? ''));
        $satir = 'Öneri: '.$oneri;

        if (! str_contains($mevcut, $satir)) {
            $this->cevaplar[$anahtar]['aciklama'] = $mevcut === '' ? $satir : $mevcut.'
'.$satir;
        }
    }

    public function ozelMaddeEkle(): void
    {
        if (blank($this->yeniOzelKategoriAdi) || blank($this->yeniOzelIfade)) {
            Notification::make()->title('Kategori adı ve madde ifadesi zorunlu')->danger()->send();

            return;
        }

        $madde = SahaDenetimiOzelMadde::create([
            'sektor_anahtari' => $this->yeniOzelSektorAnahtari,
            'kategori_ad' => $this->yeniOzelKategoriAdi,
            'ifade' => $this->yeniOzelIfade,
            'kritik' => $this->yeniOzelKritik,
            'uygulanamaz_izni' => $this->yeniOzelUygulanamazIzni,
        ]);

        unset($this->ozelMaddeler, $this->kategoriler);
        $this->cevaplariSenkronizeEt();

        $this->reset('yeniOzelKategoriAdi', 'yeniOzelIfade', 'yeniOzelKritik');
        $this->yeniOzelUygulanamazIzni = true;

        Notification::make()->title('Kontrol maddesi eklendi')->body($madde->kategori_ad.' — '.$madde->ifade)->success()->send();
    }

    public function ozelMaddeSil(int $id): void
    {
        $madde = SahaDenetimiOzelMadde::where('user_id', Filament::auth()->id())->find($id);

        if (! $madde) {
            return;
        }

        unset($this->cevaplar[$this->anahtar('OZL'.$madde->id)]);
        $madde->delete();
        unset($this->ozelMaddeler, $this->kategoriler);
    }

    /**
     * "✓ Tümünü Uygun İşaretle" (02.11.2026): yalnız henüz cevaplanmamış maddeler "uygun" olur;
     * "Uygun Değil" / "Uygulanamaz" seçimlerine dokunulmaz. $kategori verilirse yalnız o kategori.
     */
    public function tumunuUygunIsaretle(?string $kategori = null): void
    {
        $sayi = 0;

        foreach ($this->kategoriler as $anahtar => $k) {
            if ($kategori !== null && (string) $anahtar !== $kategori) {
                continue;
            }

            foreach ($k['maddeler'] as $madde) {
                $a = $this->anahtar($madde['kod']);
                if (isset($this->cevaplar[$a]) && blank($this->cevaplar[$a]['sonuc'] ?? null)) {
                    $this->cevaplar[$a]['sonuc'] = 'uygun';
                    $sayi++;
                }
            }
        }

        Notification::make()->title($sayi ? $sayi.' madde "Uygun" işaretlendi' : 'Cevaplanmamış madde yok')
            ->body($sayi ? 'Uygun Değil / Uygulanamaz seçimleriniz korundu.' : null)->success()->send();
    }

    public function cevapVer(string $kod, string $sonuc): void
    {
        $anahtar = $this->anahtar($kod);

        if (isset($this->cevaplar[$anahtar])) {
            $this->cevaplar[$anahtar]['sonuc'] = $sonuc;

            // Fine-Kinney maddesi uygunsuz işaretlenince kütüphanedeki varsayılan puan gelir (değiştirilebilir).
            $fk = $this->tumMaddeler()[$kod]['fk'] ?? null;
            if ($sonuc === 'uygun_degil' && $fk && blank($this->cevaplar[$anahtar]['fk_olasilik'] ?? null)) {
                $this->cevaplar[$anahtar]['fk_olasilik'] = (string) $fk['olasilik'];
                $this->cevaplar[$anahtar]['fk_frekans'] = (string) $fk['frekans'];
                $this->cevaplar[$anahtar]['fk_siddet'] = (string) $fk['siddet'];
            }
        }
    }

    /** Fine-Kinney maddesinin o anki puanı (cevaptaki O/F/Ş ile). */
    public function fkPuani(string $kod): array
    {
        $c = $this->cevaplar[$this->anahtar($kod)] ?? [];

        return SahaFineKinneyKutuphanesi::puanla($c['fk_olasilik'] ?? null, $c['fk_frekans'] ?? null, $c['fk_siddet'] ?? null);
    }

    /** Bir maddeye eklenen (yeni yüklenen ve taslaktan gelen) tüm fotoğrafları kaldırır. */
    public function fotoKaldir(string $kod): void
    {
        $anahtar = $this->anahtar($kod);

        unset($this->fotoYuklemeleri[$anahtar]);

        if (isset($this->cevaplar[$anahtar])) {
            $this->cevaplar[$anahtar]['foto_yolu'] = null;
            $this->cevaplar[$anahtar]['fotolar'] = [];
        }
    }

    /** Kayıtlı (taslaktan gelen) fotoğraflardan yalnız birini kaldırır. */
    public function kayitliFotoSil(string $kod, int $sira): void
    {
        $anahtar = $this->anahtar($kod);

        if (! isset($this->cevaplar[$anahtar])) {
            return;
        }

        $fotolar = SahaDenetimiModel::maddeFotolari($this->cevaplar[$anahtar]);
        unset($fotolar[$sira]);
        $fotolar = array_values($fotolar);

        $this->cevaplar[$anahtar]['fotolar'] = $fotolar;
        $this->cevaplar[$anahtar]['foto_yolu'] = $fotolar[0] ?? null;
    }

    public function ekipHizliEkle(int $calisanId): void
    {
        $c = $this->calisanlar->firstWhere('id', $calisanId);

        if ($c) {
            $this->ekipUyeleri[] = ['ad_soyad' => $c->ad_soyad, 'gorev' => $c->gorev, 'kkd' => ''];
        }
    }

    public function ekipEkle(): void
    {
        if (blank($this->yeniEkipAdSoyad)) {
            return;
        }

        $this->ekipUyeleri[] = [
            'ad_soyad' => $this->yeniEkipAdSoyad,
            'gorev' => $this->yeniEkipGorev,
            'kkd' => implode(', ', $this->yeniEkipKkd),
        ];

        $this->reset('yeniEkipAdSoyad', 'yeniEkipGorev', 'yeniEkipKkd');
    }

    public function ekipSil(int $index): void
    {
        unset($this->ekipUyeleri[$index]);
        $this->ekipUyeleri = array_values($this->ekipUyeleri);
    }

    /*
    |--------------------------------------------------------------------------
    | Kaydet & PDF
    |--------------------------------------------------------------------------
    */

    private function kaydet(): ?SahaDenetimiModel
    {
        if (! $this->firma) {
            Notification::make()->title('Önce firma seçin')->danger()->send();

            return null;
        }

        $maddeler = $this->tumMaddeler();

        foreach ($maddeler as $kod => $madde) {
            $cevap = $this->cevaplar[$this->anahtar($kod)] ?? [];

            if (($cevap['sonuc'] ?? null) === 'uygun_degil' && blank($cevap['aciklama'] ?? null)) {
                Notification::make()->title('Uygunsuzluk açıklaması zorunlu')
                    ->body($kod.' — '.$this->ifadeYaz($madde['ifade']))
                    ->danger()->send();

                return null;
            }
        }

        $cevaplarSnapshot = [];
        $uygun = 0;
        $uygunDegil = 0;
        $kritikUygunsuzlukVar = false;

        foreach ($maddeler as $kod => $madde) {
            $anahtar = $this->anahtar($kod);
            $cevap = $this->cevaplar[$anahtar] ?? ['sonuc' => null, 'aciklama' => null, 'foto_yolu' => null];
            $fotolar = $this->fotolariTopla($anahtar, $cevap);

            if ($cevap['sonuc'] === 'uygun') {
                $uygun++;
            } elseif ($cevap['sonuc'] === 'uygun_degil') {
                $uygunDegil++;
                if ($madde['kritik']) {
                    $kritikUygunsuzlukVar = true;
                }
            }

            $cevaplarSnapshot[] = [
                'kategori_ad' => $madde['kategori_ad'],
                'kod' => $kod,
                'ifade' => $this->ifadeYaz($madde['ifade']),
                'kritik' => $madde['kritik'],
                'dayanak' => $madde['dayanak'] ?? null,
                'oneri' => $madde['oneri'] ?? null,
                'defter_sektoru' => isset($madde['dayanak']) ? $this->defterSektoru : null,
                'fk_sektoru' => isset($madde['fk']) ? $this->fkSektoru : null,
                'fk_kategori' => $madde['fk_kategori'] ?? null,
                'sonuc' => $cevap['sonuc'],
                'aciklama' => $cevap['aciklama'],
                ...$this->fkSnapshot($madde, $cevap),
                // Risk / sorumlu / termin yalnız uygunsuz maddede anlamlı (master saha gözlem defteri sütunları).
                // Fine-Kinney maddesinde risk seçilmemişse puandan türetilir.
                'risk' => $cevap['sonuc'] === 'uygun_degil' ? (($cevap['risk'] ?? null) ?: $this->fkSnapshot($madde, $cevap)['fk_seviye']) : null,
                'sorumlu' => $cevap['sonuc'] === 'uygun_degil' ? ($cevap['sorumlu'] ?? null) : null,
                'termin' => $cevap['sonuc'] === 'uygun_degil' ? (($cevap['termin'] ?? null) ?: null) : null,
                'foto_yolu' => $fotolar[0] ?? null,
                'fotolar' => $fotolar,
            ];
        }

        $cevaplanan = $uygun + $uygunDegil;

        $d = new SahaDenetimiModel([
            'firma_id' => $this->firma->id,
            'sektor_anahtari' => $this->sektorAnahtari,
            'durum' => 'tamamlandi',
            'revizyon' => $this->firma->sahaDenetimleri()->where('durum', 'tamamlandi')->count() + 1,
            'is_tanimi' => $this->isTanimi,
            'santiye_adi' => $this->santiyeAdi,
            'santiye_sorumlusu' => $this->santiyeSorumlusu,
            'is_referans_no' => $this->isReferansNo,
            'denetim_tarihi' => $this->denetimTarihi,
            'denetim_saati' => $this->denetimSaati,
            'denetci_adi' => $this->denetciAdi,
            'denetci_kase' => $this->firma->igu?->kase_gorseli,
            'cevaplar' => $cevaplarSnapshot,
            'ekip_uyeleri' => $this->ekipUyeleri,
            'genel_notlar' => $this->genelNotlar,
            'uygunluk_yuzdesi' => $cevaplanan > 0 ? round($uygun / $cevaplanan * 100, 2) : null,
            'kritik_uygunsuzluk_var' => $kritikUygunsuzlukVar,
        ]);
        $d->save();

        // Denetim tamamlandı — bu firma için bekleyen taslak varsa artık gereksiz.
        $this->firma->sahaDenetimleri()->where('durum', 'taslak')->delete();

        unset($this->gecmisKayitlar, $this->aktifTaslak);
        $this->taslakYuklendi = false;

        return $d;
    }

    /**
     * Yarıda bırakılan denetimi kaydeder — "Denetimi Tamamla"nın aksine
     * hiçbir alan zorunlu değildir (uygunsuzluk açıklaması dahil). Firma
     * başına tek taslak tutulur; ikinci "Taslak Kaydet" öncekini günceller.
     */
    public function taslakKaydet(): void
    {
        if (! $this->firma) {
            Notification::make()->title('Önce firma seçin')->danger()->send();

            return;
        }

        $cevaplarSnapshot = [];
        foreach ($this->tumMaddeler() as $kod => $madde) {
            $anahtar = $this->anahtar($kod);
            $cevap = $this->cevaplar[$anahtar] ?? ['sonuc' => null, 'aciklama' => null, 'foto_yolu' => null];
            $fotolar = $this->fotolariTopla($anahtar, $cevap);

            $cevaplarSnapshot[] = [
                'kategori_ad' => $madde['kategori_ad'],
                'kod' => $kod,
                'ifade' => $this->ifadeYaz($madde['ifade']),
                'kritik' => $madde['kritik'],
                'dayanak' => $madde['dayanak'] ?? null,
                'oneri' => $madde['oneri'] ?? null,
                'defter_sektoru' => isset($madde['dayanak']) ? $this->defterSektoru : null,
                'fk_sektoru' => isset($madde['fk']) ? $this->fkSektoru : null,
                'fk_kategori' => $madde['fk_kategori'] ?? null,
                'sonuc' => $cevap['sonuc'],
                'aciklama' => $cevap['aciklama'],
                ...$this->fkSnapshot($madde, $cevap),
                // Risk / sorumlu / termin yalnız uygunsuz maddede anlamlı (master saha gözlem defteri sütunları).
                // Fine-Kinney maddesinde risk seçilmemişse puandan türetilir.
                'risk' => $cevap['sonuc'] === 'uygun_degil' ? (($cevap['risk'] ?? null) ?: $this->fkSnapshot($madde, $cevap)['fk_seviye']) : null,
                'sorumlu' => $cevap['sonuc'] === 'uygun_degil' ? ($cevap['sorumlu'] ?? null) : null,
                'termin' => $cevap['sonuc'] === 'uygun_degil' ? (($cevap['termin'] ?? null) ?: null) : null,
                'foto_yolu' => $fotolar[0] ?? null,
                'fotolar' => $fotolar,
            ];
        }

        $taslak = $this->aktifTaslak ?? new SahaDenetimiModel(['firma_id' => $this->firma->id, 'durum' => 'taslak', 'revizyon' => 0]);

        $taslak->forceFill([
            'sektor_anahtari' => $this->sektorAnahtari,
            'is_tanimi' => $this->isTanimi,
            'santiye_adi' => $this->santiyeAdi,
            'santiye_sorumlusu' => $this->santiyeSorumlusu,
            'is_referans_no' => $this->isReferansNo,
            'denetim_tarihi' => $this->denetimTarihi,
            'denetim_saati' => $this->denetimSaati,
            'denetci_adi' => $this->denetciAdi,
            'cevaplar' => $cevaplarSnapshot,
            'ekip_uyeleri' => $this->ekipUyeleri,
            'genel_notlar' => $this->genelNotlar,
        ])->save();

        unset($this->aktifTaslak);
        $this->taslakYuklendi = true;

        Notification::make()->title('Taslak kaydedildi')->body('Kaldığınız yerden devam edebilirsiniz.')->success()->send();
    }

    /** Uygunsuz maddeleri tek tıkla Çoklu DÖF raporuna aktarır (C20). */
    public function uygunsuzluklariDofeAktar(): void
    {
        if (! $this->firma) {
            return;
        }

        $maddeler = $this->uygunsuzMaddeListesi();
        if ($maddeler === []) {
            Notification::make()->title('Aktarılacak uygunsuz madde yok')->body('Önce en az bir maddeyi "Uygun Değil" işaretleyin.')->warning()->send();

            return;
        }

        $dof = DofRaporu::create([
            'firma_id' => $this->firma->id,
            'rapor_tarihi' => $this->denetimTarihi ?: now()->toDateString(),
            'gozetim_yapan' => $this->denetciAdi ?: Filament::auth()->user()?->name,
            'maddeler' => array_map(fn (array $m): array => [
                'alan' => $this->santiyeAdi ?: DofRaporu::VARSAYILAN_ALAN,
                'tespit' => $m['ifade'].($m['aciklama'] ? ' — '.$m['aciklama'] : ''),
                'oneri' => 'Düzeltici ve önleyici faaliyet uygulanarak uygunsuzluk giderilmelidir.',
                'oncelik' => $m['kritik'] ? 'kritik' : 'yuksek',
                'durum' => 'acik',
                'sorumlu' => $m['sorumlu'] ?: DofRaporu::VARSAYILAN_SORUMLU,
                'termin' => $m['termin'] ?: now()->addDays($m['kritik'] ? 1 : 7)->toDateString(),
            ], $maddeler),
        ]);

        Notification::make()
            ->title(count($maddeler).' uygunsuzluk Çoklu DÖF\'e aktarıldı')
            ->body('Belge No: '.$dof->belge_no)
            ->actions([
                Action::make('dofAc')->label('DÖF Havuzuna Git')->url(DofOlustur::getUrl(['firma' => $this->firma->id]))->button(),
            ])
            ->success()
            ->send();
    }

    /** Uygunsuz maddeleri tek tıkla firmanın en güncel Risk Değerlendirmesine ekler (C20). */
    public function uygunsuzluklariRiskeAktar(): void
    {
        if (! $this->firma) {
            return;
        }

        $maddeler = $this->uygunsuzMaddeListesi();
        if ($maddeler === []) {
            Notification::make()->title('Aktarılacak uygunsuz madde yok')->body('Önce en az bir maddeyi "Uygun Değil" işaretleyin.')->warning()->send();

            return;
        }

        $rd = $this->firma->riskDegerlendirmeleri()->whereNull('kilitli_at')->latest('id')->first();
        if (! $rd) {
            $yil = (int) config('isg.risk_yenileme_yili.'.($this->firma->tehlike_sinifi ?: 'cok_tehlikeli'), 2);
            $rd = RiskDegerlendirmesi::create([
                'firma_id' => $this->firma->id,
                'yontem' => 'matris_5x5',
                'rapor_tarihi' => now()->toDateString(),
                'gecerlilik_tarihi' => now()->addYears($yil)->toDateString(),
                'durum' => 'taslak',
            ]);
        }

        $sira = (int) ($rd->maddeler()->max('sira') ?? 0);
        foreach ($maddeler as $m) {
            $sira++;
            $rd->maddeler()->create([
                'sira' => $sira,
                'bolum' => $this->santiyeAdi ?: 'Saha Denetimi',
                'faaliyet' => $m['kategori'] ?: 'Saha Kontrolü',
                'tehlike' => $m['ifade'],
                'risk' => $m['aciklama'] ?: 'Saha denetiminde tespit edilen uygunsuzluk kaynaklı iş kazası riski',
                'oneri' => 'Tespit edilen uygunsuzluğun ivedilikle giderilmesi ve kontrolünün sağlanması.',
                'mevzuat' => '6331 sayılı İş Sağlığı ve Güvenliği Kanunu',
                'olasilik' => $m['kritik'] ? 4 : 3,
                'siddet' => $m['kritik'] ? 5 : 4,
                'sorumlu' => $m['sorumlu'] ?: 'İşveren / Saha Sorumlusu',
                'termin' => $m['termin'] ?: now()->addDays(15)->toDateString(),
                'durum' => 'acik',
            ]);
        }

        Notification::make()
            ->title(count($maddeler).' uygunsuzluk Risk Değerlendirmesine aktarıldı')
            ->body('Kayıt: '.($rd->belge_no ?: '#'.$rd->id))
            ->success()
            ->send();
    }

    /** @return array<int, array{kod: string, kategori: string, ifade: string, kritik: bool, aciklama: ?string, sorumlu: ?string, termin: ?string}> */
    private function uygunsuzMaddeListesi(): array
    {
        $harita = [];
        foreach ($this->kategoriler as $kat) {
            $katAdi = (string) ($kat['ad'] ?? 'Saha Denetimi');
            foreach ((array) ($kat['maddeler'] ?? []) as $m) {
                if (isset($m['kod'])) {
                    $harita[(string) $m['kod']] = [
                        'kategori' => $katAdi,
                        'ifade' => (string) ($m['ifade'] ?? $m['kod']),
                        'kritik' => (bool) ($m['kritik'] ?? false),
                    ];
                }
            }
        }

        $sonuc = [];
        foreach ($this->cevaplar as $kod => $cevap) {
            if (($cevap['sonuc'] ?? null) !== 'uygun_degil') {
                continue;
            }
            $tanim = $harita[(string) $kod] ?? null;
            $sonuc[] = [
                'kod' => (string) $kod,
                'kategori' => (string) ($tanim['kategori'] ?? $cevap['kategori'] ?? 'Saha Denetimi'),
                'ifade' => (string) ($tanim['ifade'] ?? $cevap['ifade'] ?? $kod),
                'kritik' => (bool) ($tanim['kritik'] ?? $cevap['kritik'] ?? false),
                'aciklama' => $cevap['aciklama'] ?? null,
                'sorumlu' => $cevap['sorumlu'] ?? null,
                'termin' => $cevap['termin'] ?? null,
            ];
        }

        return $sonuc;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('taslak')
                ->label('Taslak Olarak Kaydet')
                ->icon('heroicon-o-bookmark')
                ->color('gray')
                ->visible(fn () => $this->firma !== null)
                ->action(fn () => $this->taslakKaydet()),

            Action::make('pdf')
                ->label('Tamamla ve PDF')->tooltip('Denetimi Tamamla (Kaydet ve İndir PDF)')
                ->icon('heroicon-o-document-arrow-down')
                ->visible(fn () => $this->firma !== null)
                ->schema([ImzaSecenegi::alan()])
                ->action(function (array $data) {
                    $d = $this->kaydet();

                    if (! $d) {
                        return null;
                    }

                    $bulgu = collect($d->fresh()->cevaplar ?? [])->whereNotNull('bulgu_id')->count();
                    Notification::make()->title('Saha denetimi kaydedildi')
                        ->body($d->belgeAdi().($bulgu ? " — {$bulgu} uygunsuzluk Saha Bulguları'na eklendi (aksiyon / sorumlu / termin orada)." : ''))
                        ->success()->send();

                    return SahaDenetimiUretici::pdf($d, ImzaSecenegi::secili($data));
                }),

            Action::make('whatsapp')
                ->label('📲 Tamamla ve WhatsApp ile Gönder')
                ->color('success')
                ->icon('heroicon-o-chat-bubble-left-right')
                ->visible(fn () => $this->firma !== null)
                ->requiresConfirmation()
                ->modalHeading('Denetim tamamlansın ve işverene gönderilsin mi?')
                ->modalDescription('Denetim kaydedilir (uygunsuzluklar Saha Bulguları\'na düşer) ve işverenin cep telefonuna firma adı, tarih, uygunsuzluk sayısı ve 30 gün geçerli PDF bağlantısı içeren WhatsApp mesajı hazırlanır.')
                ->action(function (): void {
                    if ($d = $this->kaydet()) {
                        $this->whatsappAc(IsverenWhatsApp::url($d->firma, IsverenWhatsApp::sahaDenetimiMesaji($d)), 'Denetim raporu');
                    }
                }),

            ActionGroup::make([
                Action::make('cokluDofAktar')
                    ->label('⚡ Çoklu DÖF\'e Aktar')
                    ->icon('heroicon-o-bolt')
                    ->color('warning')
                    ->visible(fn () => $this->firma !== null)
                    ->action(fn () => $this->uygunsuzluklariDofeAktar()),

                Action::make('riskeAktar')
                    ->label('🛡 Risk Değerlendirmesine Aktar')
                    ->icon('heroicon-o-shield-exclamation')
                    ->color('danger')
                    ->visible(fn () => $this->firma !== null)
                    ->action(fn () => $this->uygunsuzluklariRiskeAktar()),

                Action::make('excel')
                    ->label('📊 Excel Raporu')
                    ->tooltip('Saha Denetimini Excel (.xlsx) olarak indir')
                    ->icon('heroicon-o-table-cells')
                    ->color('gray')
                    ->visible(fn () => $this->firma !== null)
                    ->action(function () {
                        $d = $this->kaydet();

                        return $d ? SahaDenetimiUretici::excel($d) : null;
                    }),

                Action::make('deftereGit')
                    ->label('📘 Tespit ve Öneri Defterine Geç →')
                    ->icon('heroicon-o-book-open')
                    ->color('warning')
                    ->visible(fn () => $this->firma !== null)
                    ->url(fn () => TespitOneriDefteri::getUrl(['firma' => $this->firmaId])),

                Action::make('isEOzguKontrolListesi')
                    ->label('İşe Özgü Kontrol Listesi (JSA)')
                    ->icon('heroicon-o-clipboard-document-check')
                    ->color('gray')
                    ->url(fn () => JsaDegerlendirmesi::getUrl($this->firmaId ? ['firma' => $this->firmaId] : []))
                    ->openUrlInNewTab(),

                Action::make('ekipmanKontrolFormlari')
                    ->label('Ekipman Haftalık Kontrol Formu')
                    ->icon('heroicon-o-wrench-screwdriver')
                    ->color('gray')
                    ->modalHeading('Haftalık Ekipman Kontrol Formu Üret')
                    ->modalDescription('Firmada bulunan ekipman tiplerini seçin — her biri için boş, doldurulmaya hazır haftalık kontrol formu tek PDF içinde üretilir. Periyodik kontrolün (resmî muayene) yerine geçmez, sahadaki günlük/haftalık operatör kontrolü içindir.')
                    ->modalSubmitActionLabel('PDF Üret ve İndir')
                    ->schema([
                        CheckboxList::make('tipIndeksleri')
                            ->label('Ekipman Tipleri')
                            ->options(fn () => collect(IsgVerisi::al('haftalik_ekipman_kontrol.tipler'))
                                ->mapWithKeys(fn (array $t, int $i) => [$i => $t['ad']]))
                            ->searchable()
                            ->bulkToggleable()
                            ->columns(2)
                            ->required(),
                        ImzaSecenegi::alan(),
                    ])
                    ->action(function (array $data) {
                        return HaftalikEkipmanKontrolUretici::pdf(
                            array_map('intval', $data['tipIndeksleri']),
                            $this->firma?->unvan,
                        );
                    }),
            ])
                ->label('Aktarım & Ek Formlar')
                ->icon('heroicon-o-ellipsis-horizontal')
                ->color('gray')
                ->button(),
        ];
    }

    public function gecmisWhatsapp(int $id): void
    {
        $d = $this->firma?->sahaDenetimleri()->where('durum', 'tamamlandi')->find($id);

        $this->whatsappAc($d ? IsverenWhatsApp::url($d->firma, IsverenWhatsApp::sahaDenetimiMesaji($d)) : null, 'Denetim raporu');
    }

    public function gecmisPdf(int $id)
    {
        $d = $this->firma?->sahaDenetimleri()->find($id);

        return $d ? SahaDenetimiUretici::pdf($d) : null;
    }

    public function gecmisExcel(int $id)
    {
        $d = $this->firma?->sahaDenetimleri()->find($id);

        return $d ? SahaDenetimiUretici::excel($d) : null;
    }

    public function gecmisSil(int $id): void
    {
        $this->firma?->sahaDenetimleri()->find($id)?->delete();
        unset($this->gecmisKayitlar);
        Notification::make()->title('Kayıt silindi')->success()->send();
    }
}
