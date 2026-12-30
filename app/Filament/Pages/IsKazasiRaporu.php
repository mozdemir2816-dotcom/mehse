<?php

namespace App\Filament\Pages;

use App\Filament\Resources\RiskDegerlendirmesis\RiskDegerlendirmesiResource;
use App\Models\Calisan;
use App\Models\Firma;
use App\Models\IsKazasiRaporu as IsKazasiRaporuModel;
use App\Models\RiskDegerlendirmesi;
use App\Filament\Support\ImzaSecenegi;
use App\Models\KurulToplantisi as KurulToplantisiModel;
use App\Support\EkipmanKatalogu;
use App\Support\IsKazasiIstatistikUretici;
use App\Support\IsKazasiRaporuUretici;
use App\Support\KokNedenAnalizMotoru;
use App\Support\RiskSkorlama;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use UnitEnum;

use App\Filament\Concerns\SinirliErisim;
/**
 * İş Kazası İnceleme ve Kök Neden Analiz Raporu — isgpratik 6 adımlı sihirbaz
 * mantığıyla: Genel Bilgiler → 5 Neden → Balık Kılçığı (6M) → DÖF → Foto & Notlar
 * → Önizleme. Tek sayfada bölümler hâlinde; "Taslak Kaydet" / "Raporu Tamamla".
 */
class IsKazasiRaporu extends Page
{
    use \App\Filament\Concerns\SinirliErisim;

    use WithFileUploads;

    protected string $view = 'filament.pages.is-kazasi-raporu';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-exclamation-circle';

    protected static string|UnitEnum|null $navigationGroup = 'Sağlık & Olaylar';

    /** Menüde gizli — ana sayfasının sekme şeridinden açılır (App\Support\SayfaAileleri). */
    protected static bool $shouldRegisterNavigation = false;

    protected static ?int $navigationSort = 93;

    protected static ?string $slug = 'is-kazasi-raporu';

    protected static ?string $title = 'İş Kazası İnceleme Raporu';

    protected static ?string $navigationLabel = 'İş Kazası Raporu';

    #[Url(as: 'firma')]
    public ?int $firmaId = null;

    public ?int $duzenlenenId = null;

    // 1. Genel Bilgiler
    public ?int $kazazedeHizliSecId = null;

    public ?string $kazazedeAdSoyad = null;

    public ?string $kazazedeTc = null;

    public ?string $kazazedeGorev = null;

    public ?string $kazazedeKidem = null;

    public ?string $kazaTarihi = null;

    public ?string $kazaSaati = null;

    public ?string $kazaYeri = null;

    public ?string $kazaTuru = null;

    public ?string $agirlikDerecesi = null;

    public ?int $kayipGunSayisi = null;

    public ?string $kazaTanimi = null;

    // 1b. Yaralanma kaydı (24.10.2026) ve kazanın Fine-Kinney puanı
    /** @var array<int, array{bolge: ?string, tur: ?string, aciklama: ?string}> */
    public array $yaralanmalar = [];

    public ?float $kinneyOlasilik = null;

    public ?float $kinneyFrekans = null;

    public ?float $kinneySiddet = null;

    // 2. 5 Neden — sabit 5 soruya karşılık gelen yanıtlar + paralel kök neden zincirleri
    /** @var array<int, string> */
    public array $besNeden = ['', '', '', '', ''];

    /** @var array<int, array{saat: string, aciklama: string, olay_ani: bool}> Kronolojik olay zaman çizelgesi */
    public array $zamanCizelgesi = [];

    /** @var array<int, array{baslangic: string, adimlar: array<int, string>}> Paralel 5 Neden kök neden zincirleri */
    public array $ekZincirler = [];

    /** @var array<int, string> kök neden kategorileri (balık kılçığına otomatik dağıtım için) */
    public array $kokNedenKategorileri = [];

    // 3. Balık Kılçığı 6M
    /** @var array<string, array<int, string>> */
    public array $balikKilcigi = ['insan' => [], 'makine' => [], 'metot' => [], 'malzeme' => [], 'olcum' => [], 'cevre' => []];

    // 4. DÖF
    /** @var array<int, array{tip: string, sorumlu: ?string, aciklama: ?string, hedef_tarih: ?string, durum: string}> */
    public array $dofMaddeleri = [];

    // 5. Foto & Notlar
    public ?string $kritikNotlar = null;

    /** @var array<int, array{ad_soyad: string, gorev: ?string}> */
    public array $taniklar = [];

    public ?string $yeniTanikAd = null;

    public ?string $yeniTanikGorev = null;

    /** @var array<int, TemporaryUploadedFile> */
    public array $yeniFotograflar = [];

    // Bildirim / imza
    public bool $sgkBildirimiYapildi = false;

    public ?string $sgkBildirimTarihi = null;

    public ?string $raporHazirlayan = null;

    public bool $isyeriHekimiDahil = true;

    public ?string $isyeriHekimiAdi = null;

    public function mount(): void
    {
        $this->kazaTarihi = now()->toDateString();

        if ($aktarim = session()->pull('is_kazasi_aktarim')) {
            $this->firmaId = (int) ($aktarim['firma_id'] ?? 0) ?: null;
            $this->updatedFirmaId();
            $this->kazazedeHizliSecId = $aktarim['calisan_id'] ?? null;
            if ($this->kazazedeHizliSecId) {
                $this->updatedKazazedeHizliSecId();
            }
            $this->kazazedeAdSoyad = ($aktarim['kazazede_ad_soyad'] ?? null) ?: $this->kazazedeAdSoyad;
            $this->kazazedeGorev = ($aktarim['kazazede_gorev'] ?? null) ?: $this->kazazedeGorev;
            $this->kazaTarihi = ($aktarim['kaza_tarihi'] ?? null) ?: $this->kazaTarihi;
            $this->kazaSaati = $aktarim['kaza_saati'] ?? null;
            $this->kazaYeri = ($aktarim['kaza_yeri'] ?? null) ?: null;
            $this->kazaTuru = $aktarim['kaza_turu'] ?? null;
            $this->kayipGunSayisi = $aktarim['kayip_gun_sayisi'] ?? null;
            $this->kazaTanimi = ($aktarim['kaza_tanimi'] ?? null) ?: null;
            $this->besNeden = array_pad((array) ($aktarim['bes_neden'] ?? []), 5, '');
            $this->kokNedenKategorileri = (array) ($aktarim['kok_neden_kategorileri'] ?? []);
            $this->balikKilcigi = array_merge(
                ['insan' => [], 'makine' => [], 'metot' => [], 'malzeme' => [], 'olcum' => [], 'cevre' => []],
                (array) ($aktarim['balik_kilcigi'] ?? []),
            );
            $this->taniklar = (array) ($aktarim['taniklar'] ?? []);
            $this->sgkBildirimiYapildi = (bool) ($aktarim['sgk_bildirimi_yapildi'] ?? false);
            $this->sgkBildirimTarihi = $aktarim['sgk_bildirim_tarihi'] ?? null;

            Notification::make()
                ->title('Olay kaydı ('.($aktarim['kaynak_belge_no'] ?? 'Olay').') İş Kazası Raporuna aktarıldı')
                ->success()
                ->send();

            return;
        }

        if ($firmaId = request()->integer('firma') ?: \App\Support\KomutaFirma::baslangic($this->firmalar)) {
            $this->firmaId = $firmaId;
            $this->updatedFirmaId();
        }
    }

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

    /** @return Collection<int, Calisan> */
    #[Computed]
    public function calisanlar(): Collection
    {
        return $this->firma?->calisanlar()->orderBy('ad_soyad')->get() ?? collect();
    }

    #[Computed]
    public function kazaTurleri(): array
    {
        return config('isg.is_kazasi.kaza_turleri');
    }

    #[Computed]
    public function agirlikDereceleri(): array
    {
        return config('isg.is_kazasi.agirlik_dereceleri');
    }

    #[Computed]
    public function kokNedenSecenekleri(): array
    {
        return config('isg.is_kazasi.kok_neden_kategorileri');
    }

    /** @return array<string, array<int, string>> grup başlığı => anahtar listesi */
    #[Computed]
    public function kokNedenGruplari(): array
    {
        return config('isg.is_kazasi.kok_neden_gruplari');
    }

    #[Computed]
    public function besNedenSorulari(): array
    {
        return config('isg.is_kazasi.bes_neden_sorulari');
    }

    #[Computed]
    public function balikKategorileri(): array
    {
        return config('isg.balik_kilcigi.kategoriler');
    }

    #[Computed]
    public function dofTipleri(): array
    {
        return config('isg.is_kazasi.dof_onlem_tipleri');
    }

    #[Computed]
    public function dofDurumlari(): array
    {
        return config('isg.is_kazasi.dof_durumlari');
    }

    #[Computed]
    public function vucutBolgeleri(): array
    {
        return config('isg.is_kazasi.vucut_bolgeleri');
    }

    #[Computed]
    public function yaralanmaTurleri(): array
    {
        return config('isg.is_kazasi.yaralanma_turleri');
    }

    #[Computed]
    public function kinneyOlcekleri(): array
    {
        return [
            'olasilik' => RiskSkorlama::olcek('fine_kinney', 'olasilik'),
            'frekans' => RiskSkorlama::olcek('fine_kinney', 'frekans'),
            'siddet' => RiskSkorlama::olcek('fine_kinney', 'siddet'),
        ];
    }

    /** @return array{puan:int|float, duzey:string, renk:string, eylem:string} */
    #[Computed]
    public function kinneySonuc(): array
    {
        return RiskSkorlama::hesapla('fine_kinney', $this->kinneyOlasilik, $this->kinneySiddet, $this->kinneyFrekans);
    }

    /** Firmanın en güncel risk değerlendirmesi — "Risk Analizine Ekle" aksiyonu için. */
    #[Computed]
    public function sonRiskDegerlendirmesi(): ?RiskDegerlendirmesi
    {
        return $this->firma ? EkipmanKatalogu::sonDegerlendirme($this->firma) : null;
    }

    /**
     * Kaza özeti, firmanın güncel risk değerlendirmesinde (metin benzerliğiyle) zaten
     * var mı? Kesin değil, yalnız "muhtemelen zaten var" uyarısı için — engelleyici değil.
     */
    #[Computed]
    public function kazaRiskteVarMi(): bool
    {
        $rd = $this->sonRiskDegerlendirmesi;
        if (! $rd || blank($this->kazaTanimi)) {
            return false;
        }

        $aranan = EkipmanKatalogu::norm($this->kazaTanimi);
        if ($aranan === '') {
            return false;
        }

        return $rd->maddeler->contains(function ($m) use ($aranan) {
            $mevcut = EkipmanKatalogu::norm($m->tehlike);

            return $mevcut !== '' && (str_contains($mevcut, $aranan) || str_contains($aranan, $mevcut));
        });
    }

    /** Önizleme özeti — anlık. */
    #[Computed]
    public function onizleme(): array
    {
        $dolu5N = collect($this->besNeden)->filter(fn ($n) => filled(trim((string) $n)))->count();
        $ishikawa = collect($this->balikKilcigi)->flatten()->filter(fn ($n) => filled(trim((string) $n)))->count();
        $dof = collect($this->dofMaddeleri)->filter(fn ($d) => filled(trim((string) ($d['aciklama'] ?? ''))))->count();

        $eksik = [];
        if (blank($this->kazaTarihi)) {
            $eksik[] = 'Kaza Tarihi';
        }
        if (blank($this->kazazedeAdSoyad)) {
            $eksik[] = 'Kazazede Adı';
        }
        if (blank($this->kazaYeri)) {
            $eksik[] = 'Kaza Yeri';
        }
        if (blank($this->kazaTanimi)) {
            $eksik[] = 'Kaza Özeti';
        }

        return [
            'bes_neden' => $dolu5N,
            'ishikawa' => $ishikawa,
            'dof' => $dof,
            'zaman' => count(KokNedenAnalizMotoru::zamanCizelgesiSirala($this->zamanCizelgesi)),
            'ek_zincir' => count($this->ekZincirler),
            'eksik' => $eksik,
        ];
    }

    /** Canlı 6M SVG Balık Kılçığı diyagramı. */
    #[Computed]
    public function balikKilcigiSvg(): string
    {
        return KokNedenAnalizMotoru::balikKilcigiSvg($this->balikKilcigi, $this->kazaTanimi);
    }

    /** 5 Basamaklı Kontrol Hiyerarşisi piramidi ve canlı koçluk değerlendirmesi. */
    #[Computed]
    public function kontrolHiyerarsisi(): array
    {
        return KokNedenAnalizMotoru::kontrolHiyerarsisiAnalizi($this->dofMaddeleri);
    }

    /** Vücut haritasında aktif (seçili) bölgeler. @return array<int, string> */
    #[Computed]
    public function seciliVucutBolgeleri(): array
    {
        return collect($this->yaralanmalar)->pluck('bolge')->filter()->unique()->values()->all();
    }

    /** 4 hazır eğitim / demo senaryosu. */
    #[Computed]
    public function ornekSenaryolar(): array
    {
        return KokNedenAnalizMotoru::ornekSenaryolar();
    }

    /** @return Collection<int, IsKazasiRaporuModel> */
    #[Computed]
    public function gecmisKayitlar(): Collection
    {
        return $this->firma?->isKazasiRaporlari()->latest('kaza_tarihi')->latest()->get() ?? collect();
    }

    /** Sayfa içi canlı 12 kırılımlı kaza istatistikleri. */
    #[Computed]
    public function canliIstatistikler(): array
    {
        return IsKazasiIstatistikUretici::hesapla($this->firma, (int) Filament::auth()->id());
    }

    public function updatedFirmaId(): void
    {
        \App\Support\KomutaFirma::sec($this->firmaId);
        unset($this->firma, $this->calisanlar, $this->gecmisKayitlar);
        $this->raporHazirlayan = $this->firma?->igu?->ad_soyad;
        $this->isyeriHekimiAdi = $this->firma?->isyeriHekimi?->ad_soyad;
    }

    public function updatedKazazedeHizliSecId(): void
    {
        $c = $this->kazazedeHizliSecId ? $this->calisanlar->firstWhere('id', $this->kazazedeHizliSecId) : null;

        $this->kazazedeAdSoyad = $c?->ad_soyad;
        $this->kazazedeTc = $c?->tc;
        $this->kazazedeGorev = $c?->gorev;
    }

    /*
    | Yaralanma kaydı
    */
    public function yaralanmaEkle(): void
    {
        $this->yaralanmalar[] = ['bolge' => null, 'tur' => null, 'aciklama' => null];
    }

    public function yaralanmaSil(int $index): void
    {
        unset($this->yaralanmalar[$index]);
        $this->yaralanmalar = array_values($this->yaralanmalar);
    }

    /** 11 bölgeli SVG vücut haritasından bölge tıklama — seçiliyse kaldırır, değilse ekler. */
    public function vucutBolgesiToggle(string $bolge): void
    {
        $mevcutIdx = null;
        foreach ($this->yaralanmalar as $idx => $y) {
            if (($y['bolge'] ?? null) === $bolge) {
                $mevcutIdx = $idx;
                break;
            }
        }

        if ($mevcutIdx !== null) {
            $this->yaralanmaSil($mevcutIdx);
        } else {
            $this->yaralanmalar[] = ['bolge' => $bolge, 'tur' => null, 'aciklama' => null];
        }
    }

    /*
    | Kronolojik Olay Zaman Çizelgesi
    */
    public function zamanAdimiEkle(bool $olayAni = false): void
    {
        $this->zamanCizelgesi[] = [
            'saat' => $olayAni ? (string) ($this->kazaSaati ?? '') : '',
            'aciklama' => '',
            'olay_ani' => $olayAni,
        ];
    }

    public function zamanAdimiSil(int $index): void
    {
        unset($this->zamanCizelgesi[$index]);
        $this->zamanCizelgesi = array_values($this->zamanCizelgesi);
    }

    public function zamanOlayAniIsaretle(int $index): void
    {
        foreach ($this->zamanCizelgesi as $i => $z) {
            $this->zamanCizelgesi[$i]['olay_ani'] = $i === $index ? ! (bool) ($z['olay_ani'] ?? false) : false;
        }
    }

    public function zamanCizelgesiSirala(): void
    {
        $this->zamanCizelgesi = KokNedenAnalizMotoru::zamanCizelgesiSirala($this->zamanCizelgesi);
        Notification::make()->title('Zaman çizelgesi saate göre sıralandı')->success()->send();
    }

    /*
    | Paralel Kök Neden Zincirleri (Çoklu 5 Neden) + Balık Kılçığı "Köküne İn" Köprüsü
    */
    public function ekZincirBaslat(?string $baslangic = null): void
    {
        $temiz = trim((string) $baslangic);
        $this->ekZincirler[] = [
            'baslangic' => $temiz,
            'adimlar' => ['', ''],
        ];

        if ($temiz !== '') {
            Notification::make()
                ->title('Paralel kök neden zinciri açıldı')
                ->body("'{$temiz}' nedeni için 2. bölümde derinleştirme başlatıldı.")
                ->success()
                ->send();
        }
    }

    public function ekZincirAdimEkle(int $zincirIdx): void
    {
        if (! isset($this->ekZincirler[$zincirIdx])) {
            return;
        }
        $this->ekZincirler[$zincirIdx]['adimlar'][] = '';
    }

    public function ekZincirAdimSil(int $zincirIdx, int $adimIdx): void
    {
        if (! isset($this->ekZincirler[$zincirIdx]['adimlar'][$adimIdx])) {
            return;
        }
        unset($this->ekZincirler[$zincirIdx]['adimlar'][$adimIdx]);
        $this->ekZincirler[$zincirIdx]['adimlar'] = array_values($this->ekZincirler[$zincirIdx]['adimlar']);
    }

    public function ekZincirSil(int $zincirIdx): void
    {
        unset($this->ekZincirler[$zincirIdx]);
        $this->ekZincirler = array_values($this->ekZincirler);
    }

    /** Belirli bir kök nedenden doğrudan DÖF aksiyonu başlatır. */
    public function kokNedendenDofEkle(string $kokMetin): void
    {
        $temiz = trim($kokMetin);
        if ($temiz === '') {
            return;
        }
        $sorumlu = $this->firma?->isveren_vekili ?: ($this->firma?->isveren_ad ?: 'Bölüm / Bakım Sorumlusu');
        $this->dofMaddeleri[] = [
            'tip' => 'teknik',
            'sorumlu' => $sorumlu,
            'aciklama' => "Kök neden giderme ({$temiz}): ",
            'hedef_tarih' => now()->addDays(14)->toDateString(),
            'durum' => 'acik',
        ];
        Notification::make()->title('Kök nedenden DÖF aksiyonu eklendi')->success()->send();
    }

    /** 4 hazır örnek iş kazası / ramak kala senaryosundan birini forma yükler. */
    public function ornekSenaryoYukle(string $anahtar): void
    {
        $senaryo = KokNedenAnalizMotoru::ornekSenaryolar()[$anahtar] ?? null;
        if (! $senaryo) {
            return;
        }

        if (blank($this->kazazedeAdSoyad)) {
            $this->kazazedeAdSoyad = 'Örnek Çalışan';
        }
        $this->kazaSaati = $senaryo['kaza_saati'];
        $this->kazaYeri = $senaryo['kaza_yeri'];
        $this->kazazedeGorev = $senaryo['kazazede_gorev'];
        $this->kazazedeKidem = $senaryo['kazazede_kidem'];
        $this->kazaTuru = $senaryo['kaza_turu'];
        $this->agirlikDerecesi = $senaryo['agirlik_derecesi'];
        $this->kayipGunSayisi = $senaryo['kayip_gun_sayisi'];
        $this->kazaTanimi = $senaryo['kaza_tanimi'];
        $this->yaralanmalar = $senaryo['yaralanmalar'];
        $this->kinneyOlasilik = $senaryo['kinney']['olasilik'];
        $this->kinneyFrekans = $senaryo['kinney']['frekans'];
        $this->kinneySiddet = $senaryo['kinney']['siddet'];
        $this->zamanCizelgesi = $senaryo['zaman_cizelgesi'];
        $this->besNeden = $senaryo['bes_neden'];
        $this->ekZincirler = $senaryo['ek_zincirler'];
        $this->kokNedenKategorileri = $senaryo['kok_neden_kategorileri'];
        $this->balikKilcigi = $senaryo['balik_kilcigi'];
        $this->dofMaddeleri = $senaryo['dof_maddeleri'];

        Notification::make()
            ->title("Örnek senaryo yüklendi: {$senaryo['etiket']}")
            ->body('Tüm bölümler (Zaman Çizelgesi, 5 Neden, Balık Kılçığı, DÖF) dolduruldu; düzenleyip kaydedebilirsiniz.')
            ->success()
            ->send();
    }

    /*
    | Balık Kılçığı
    */
    public function balikNedenEkle(string $kategori, ?string $metin = null): void
    {
        if (! array_key_exists($kategori, $this->balikKilcigi)) {
            return;
        }

        $this->balikKilcigi[$kategori][] = $metin ?? '';
    }

    public function balikNedenSil(string $kategori, int $index): void
    {
        unset($this->balikKilcigi[$kategori][$index]);
        $this->balikKilcigi[$kategori] = array_values($this->balikKilcigi[$kategori]);
    }

    /** 5N son adımı + kök neden kategorilerini balık kılçığına dağıt. */
    public function balikKilcigiOtomatik(): void
    {
        $harita = config('isg.balik_kilcigi.kok_neden_6m', []);

        foreach ($this->kokNedenKategorileri as $kat) {
            $hedef = $harita[$kat] ?? 'metot';
            $etiket = config('isg.is_kazasi.kok_neden_kategorileri.'.$kat, $kat);

            if (! in_array($etiket, $this->balikKilcigi[$hedef], true)) {
                $this->balikKilcigi[$hedef][] = $etiket;
            }
        }

        $kok = trim((string) ($this->besNeden[4] ?? ''));

        if ($kok !== '' && ! in_array($kok, $this->balikKilcigi['metot'], true)) {
            $this->balikKilcigi['metot'][] = $kok;
        }

        Notification::make()->title('Balık kılçığı 5N ve kök nedenlerden dolduruldu — düzenleyin')->success()->send();
    }

    /** Kaza özetinden ve kaza türünden 5 Neden (5 Whys) adımlarını ve kök neden kategorilerini otomatik doldurur. */
    public function besNedenOtomatikDoldur(): void
    {
        $tanim = trim((string) $this->kazaTanimi);
        $turEtiket = $this->kazaTuru ? ($this->kazaTurleri[$this->kazaTuru] ?? $this->kazaTuru) : 'İş kazası / olay';

        if ($tanim === '' && ! $this->kazaTuru) {
            Notification::make()->title('Önce 1. bölümde Kaza Türü veya Kaza Özeti girin')->warning()->send();

            return;
        }

        $kucuk = mb_strtolower($tanim.' '.$turEtiket, 'UTF-8');

        if (str_contains($kucuk, 'düşme') || str_contains($kucuk, 'kayma') || str_contains($kucuk, 'iskele') || str_contains($kucuk, 'merdiven')) {
            $this->besNeden = [
                'Çalışan çalışma alanında dengesini kaybederek / zeminde kayarak veya yüksekten düşmüştür.',
                'Çalışma zemininde kayganlık / seviye farkı bulunması veya toplu koruma (korkuluk) önleminin eksik olması.',
                'Çalışma öncesi zemin/platform kontrolünün yapılmaması ve emniyet kemeri / kaymaz tabanlı KKD kullanılmaması.',
                'Bölümde periyodik saha kontrol listesinin (checklist) uygulanmaması ve gözetim eksikliği.',
                'Yüksekte çalışma / zemin güvenliği prosedürünün ve işbaşı pratik denetim sisteminin yetersiz olması.',
            ];
        } elseif (str_contains($kucuk, 'makine') || str_contains($kucuk, 'sıkışma') || str_contains($kucuk, 'kesilme') || str_contains($kucuk, 'pres')) {
            $this->besNeden = [
                'Çalışanın eli / uzvu makinenin hareketli veya kesici aksamı ile temas etmiştir.',
                'Makine koruyucu muhafazasının devre dışı/açık olması veya operasyon noktasına enerjili müdahale edilmesi.',
                'Arıza/sıkışma giderme sırasında LOTO (Kilitleme-Etiketleme) ve enerji kesme kuralına uyulmaması.',
                'Operatöre makineye özgü güvenli müdahale eğitiminin ve saha gözetiminin yeterince verilmemesi.',
                'Makine emniyet svici/koruyucu periyodik kontrolü ile LOTO prosedürü denetim mekanizmasının eksikliği.',
            ];
        } elseif (str_contains($kucuk, 'elektrik') || str_contains($kucuk, 'çarpması') || str_contains($kucuk, 'kablo')) {
            $this->besNeden = [
                'Çalışan enerjili iletken veya kaçak akım bulunan ekipman yüzeyi ile temas etmiştir.',
                'Kablo izolasyonunun hasarlı olması veya gövde topraklaması / kaçak akım rölesinin (30 mA) çalışmaması.',
                'Hasarlı seyyar kablo veya ekipmanın kullanım öncesi görsel kontrol yapılmadan devreye alınması.',
                'Elektrikli el aletleri ve panoların periyodik bakım/kontrol takibinin aksaması.',
                'Elektrik güvenliği, LOTO ve kullanım öncesi ekipman kontrol sisteminin sahada etkin işletilmemesi.',
            ];
        } else {
            $ozetKisa = $tanim !== '' ? \Illuminate\Support\Str::limit($tanim, 110) : $turEtiket;
            $this->besNeden = [
                "Olay gerçekleşmiştir: {$ozetKisa}",
                'Çalışma alanında tehlikeli durumun / güvensiz hareketin zamanında fark edilmemesi ve koruyucu bariyer eksikliği.',
                'İş öncesi tehlike kontrolünün yapılmaması ve güvenli çalışma talimatı / KKD kurallarına tam uyulmaması.',
                'Saha gözetimi, işbaşı pratik bilgilendirme ve periyodik kontrol takibinin yetersiz kalması.',
                'İşe özgü risk değerlendirmesi (JSA) ve proaktif saha denetim/kontrol kültürünün tam yerleşmemiş olması.',
            ];
        }

        if ($this->kokNedenKategorileri === []) {
            $tumAnahtarlar = array_keys($this->kokNedenSecenekleri);
            $this->kokNedenKategorileri = array_slice($tumAnahtarlar, 0, min(3, count($tumAnahtarlar)));
        }

        Notification::make()->title('5 Neden analizi kaza özetine göre dolduruldu')->body('Maddeleri olaya göre gözden geçirip düzenleyebilirsiniz.')->success()->send();
    }

    /** 5 Neden ve Balık Kılçığı bulgularından otomatik DÖF aksiyonları oluşturur. */
    public function kokNedenlerdenDofUret(): void
    {
        $kok5 = trim((string) ($this->besNeden[4] ?? ''));
        $kok4 = trim((string) ($this->besNeden[3] ?? ''));
        $hedef14 = now()->addDays(14)->toDateString();
        $hedef30 = now()->addDays(30)->toDateString();
        $sorumlu = $this->firma?->isveren_vekili ?: ($this->firma?->isveren_ad ?: 'Bölüm / Üretim Sorumlusu');

        $yeni = [];

        if ($kok5 !== '') {
            $yeni[] = [
                'tip' => 'teknik',
                'sorumlu' => $sorumlu,
                'aciklama' => "Kök nedenin ortadan kaldırılması ({$kok5}): İlgili ekipman/alan güvenlik tedbirlerinin tamamlanması ve doğrulama kontrolünün yapılması.",
                'hedef_tarih' => $hedef14,
                'durum' => 'acik',
            ];
        }

        if ($kok4 !== '') {
            $yeni[] = [
                'tip' => 'yonetsel',
                'sorumlu' => $sorumlu,
                'aciklama' => "Gözetim ve prosedür iyileştirmesi ({$kok4}): Bölüm çalışanlarına olay dersleri (toolbox) eğitimi verilmesi ve günlük kontrol listesinin uygulanması.",
                'hedef_tarih' => $hedef30,
                'durum' => 'acik',
            ];
        }

        if ($yeni === []) {
            $yeni[] = [
                'tip' => 'teknik',
                'sorumlu' => $sorumlu,
                'aciklama' => 'Kaza mahallindeki teknik uygunsuzluğun giderilmesi, güvenli çalışma talimatının güncellenmesi ve bölüm çalışanlarına kaza kök neden bilgilendirmesi yapılması.',
                'hedef_tarih' => $hedef14,
                'durum' => 'acik',
            ];
        }

        $this->dofMaddeleri = [...$this->dofMaddeleri, ...$yeni];

        Notification::make()->title(count($yeni).' DÖF aksiyonu kök nedenlerden üretildi')->success()->send();
    }

    /** Kayıtlı iş kazası raporundaki DÖF maddelerini DÖF Oluştur modülüne aktarır. */
    public function dofModuluneAktar(int $id)
    {
        $r = $this->firma?->isKazasiRaporlari()->find($id);
        if (! $r || ! $this->firma) {
            return null;
        }

        $maddeler = collect($r->dof_maddeleri ?? [])
            ->filter(fn (array $d) => filled(trim((string) ($d['aciklama'] ?? ''))))
            ->map(fn (array $d) => [
                'tespit' => "İş Kazası ({$r->belge_no} — {$r->kazazede_ad_soyad}): ".($r->kaza_tanimi ?: 'Kaza sonrası düzeltici faaliyet'),
                'oncelik' => 'yuksek',
                'oneri' => $d['aciklama'],
                'sorumlu' => $d['sorumlu'] ?? ($this->firma->isveren_vekili ?: $this->firma->isveren_ad),
                'termin' => $d['hedef_tarih'] ?? now()->addDays(14)->toDateString(),
                'durum' => ($d['durum'] ?? 'acik') === 'tamamlandi' ? 'tamamlandi' : 'acik',
            ])
            ->values()
            ->all();

        if ($maddeler === []) {
            $maddeler[] = [
                'tespit' => "İş Kazası ({$r->belge_no} — {$r->kazazede_ad_soyad}): ".($r->kaza_tanimi ?: 'Kaza incelemesi'),
                'oncelik' => 'yuksek',
                'oneri' => $r->kaza_nedeni ?: 'Kaza kök nedenine yönelik teknik ve idari önlemlerin alınması.',
                'sorumlu' => $this->firma->isveren_vekili ?: $this->firma->isveren_ad,
                'termin' => now()->addDays(14)->toDateString(),
                'durum' => 'acik',
            ];
        }

        session([
            'dof_aktarim' => [
                'firma_id' => $this->firma->id,
                'kaynak' => 'İş Kazası Raporu ('.$r->belge_no.')',
                'maddeler' => $maddeler,
            ],
        ]);

        return redirect(DofOlustur::getUrl(['firma' => $this->firma->id]));
    }

    /*
    | DÖF
    */
    public function dofEkle(): void
    {
        $this->dofMaddeleri[] = ['tip' => 'teknik', 'sorumlu' => null, 'aciklama' => null, 'hedef_tarih' => null, 'durum' => 'acik'];
    }

    public function dofSil(int $index): void
    {
        unset($this->dofMaddeleri[$index]);
        $this->dofMaddeleri = array_values($this->dofMaddeleri);
    }

    /*
    | Tanık / Foto
    */
    public function tanikEkle(): void
    {
        if (blank($this->yeniTanikAd)) {
            return;
        }

        $this->taniklar[] = ['ad_soyad' => $this->yeniTanikAd, 'gorev' => $this->yeniTanikGorev];
        $this->reset('yeniTanikAd', 'yeniTanikGorev');
    }

    public function tanikSil(int $index): void
    {
        unset($this->taniklar[$index]);
        $this->taniklar = array_values($this->taniklar);
    }

    public function fotoSil(int $index): void
    {
        unset($this->yeniFotograflar[$index]);
        $this->yeniFotograflar = array_values($this->yeniFotograflar);
    }

    /*
    | Kaydet & PDF
    */
    private function kaydet(string $durum): ?IsKazasiRaporuModel
    {
        if (! $this->firma) {
            Notification::make()->title('Önce firma seçin')->danger()->send();

            return null;
        }

        if (blank($this->kazazedeAdSoyad) || blank($this->kazaTanimi)) {
            Notification::make()->title('Kazazede adı ve kaza özeti zorunlu')->danger()->send();

            return null;
        }

        $veri = [
            'firma_id' => $this->firma->id,
            'calisan_id' => $this->kazazedeHizliSecId,
            'durum' => $durum,
            'kazazede_ad_soyad' => $this->kazazedeAdSoyad,
            'kazazede_tc' => $this->kazazedeTc,
            'kazazede_gorev' => $this->kazazedeGorev,
            'kazazede_kidem' => $this->kazazedeKidem,
            'kaza_tarihi' => $this->kazaTarihi,
            'kaza_saati' => $this->kazaSaati,
            'kaza_yeri' => $this->kazaYeri,
            'kaza_turu' => $this->kazaTuru,
            'agirlik_derecesi' => $this->agirlikDerecesi,
            'kayip_gun_sayisi' => $this->kayipGunSayisi,
            'kaza_tanimi' => $this->kazaTanimi,
            'yaralanmalar' => collect($this->yaralanmalar)
                ->filter(fn (array $y) => filled($y['bolge'] ?? null) || filled($y['tur'] ?? null))
                ->values()->all(),
            'kinney_olasilik' => $this->kinneyOlasilik,
            'kinney_frekans' => $this->kinneyFrekans,
            'kinney_siddet' => $this->kinneySiddet,
            'kok_neden_kategorileri' => $this->kokNedenKategorileri,
            'bes_neden' => array_map('trim', $this->besNeden),
            'kaza_nedeni' => trim((string) ($this->besNeden[4] ?? '')) ?: null,
            'balik_kilcigi' => (function (): array {
                $temiz = collect($this->balikKilcigi)
                    ->only(['insan', 'makine', 'metot', 'malzeme', 'olcum', 'cevre'])
                    ->map(fn (array $n) => array_values(array_filter(array_map('trim', $n), fn ($x) => $x !== '')))
                    ->all();

                $zaman = KokNedenAnalizMotoru::zamanCizelgesiSirala($this->zamanCizelgesi);
                if ($zaman !== []) {
                    $temiz['_zaman_cizelgesi'] = $zaman;
                }

                $ekZ = collect($this->ekZincirler)
                    ->map(fn (array $z) => [
                        'baslangic' => trim((string) ($z['baslangic'] ?? '')),
                        'adimlar' => array_values(array_filter(array_map('trim', (array) ($z['adimlar'] ?? [])), fn ($a) => $a !== '')),
                    ])
                    ->filter(fn (array $z) => $z['baslangic'] !== '' || $z['adimlar'] !== [])
                    ->values()
                    ->all();
                if ($ekZ !== []) {
                    $temiz['_ek_zincirler'] = $ekZ;
                }

                return $temiz;
            })(),
            'dof_maddeleri' => collect($this->dofMaddeleri)
                ->filter(fn (array $d) => filled(trim((string) ($d['aciklama'] ?? ''))))
                ->values()
                ->all(),
            'kritik_notlar' => $this->kritikNotlar,
            'taniklar' => $this->taniklar,
            'sgk_bildirimi_yapildi' => $this->sgkBildirimiYapildi,
            'sgk_bildirim_tarihi' => $this->sgkBildirimiYapildi ? $this->sgkBildirimTarihi : null,
            'rapor_hazirlayan' => $this->raporHazirlayan ?: $this->firma->igu?->ad_soyad,
            'rapor_hazirlayan_kase' => $this->firma->igu?->kase_gorseli,
            'isyeri_hekimi_dahil' => $this->isyeriHekimiDahil,
            'isyeri_hekimi_adi' => $this->isyeriHekimiDahil ? ($this->isyeriHekimiAdi ?: $this->firma->isyeriHekimi?->ad_soyad) : null,
            'isyeri_hekimi_kase' => $this->isyeriHekimiDahil ? $this->firma->isyeriHekimi?->kase_gorseli : null,
        ];

        $yeniFoto = \App\Support\GuvenliFoto::cokluYukle($this->yeniFotograflar, 'is-kazasi-foto');

        if ($this->duzenlenenId && $kayit = $this->firma->isKazasiRaporlari()->find($this->duzenlenenId)) {
            $veri['fotograflar'] = [...($kayit->fotograflar ?? []), ...$yeniFoto];
            $kayit->update($veri);
        } else {
            $veri['fotograflar'] = $yeniFoto;
            $kayit = IsKazasiRaporuModel::create($veri);
            $this->duzenlenenId = $kayit->id;
        }

        $this->yeniFotograflar = [];
        unset($this->gecmisKayitlar);

        return $kayit;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('taslakKaydet')
                ->label('Taslak Kaydet')
                ->icon('heroicon-o-bookmark')
                ->color('gray')
                ->visible(fn () => $this->firma !== null)
                ->action(function () {
                    if ($kayit = $this->kaydet('taslak')) {
                        Notification::make()->title('Taslak kaydedildi')->body($kayit->belge_no)->success()->send();
                    }
                }),

            Action::make('raporuTamamla')
                ->label('Raporu Tamamla ve İndir')
                ->icon('heroicon-o-document-check')
                ->visible(fn () => $this->firma !== null)
                ->schema([ImzaSecenegi::alan()])
                ->action(function (array $data) {
                    $kayit = $this->kaydet('tamamlandi');

                    if (! $kayit) {
                        return null;
                    }

                    Notification::make()->title('İş kazası raporu tamamlandı')->body($kayit->belge_no)->success()->send();

                    return IsKazasiRaporuUretici::pdf($kayit, ImzaSecenegi::secili($data));
                }),

            ActionGroup::make([
                Action::make('kollukBildirimPdf')
                    ->label('Kolluk Bildirim Tutanağı (PDF)')
                    ->icon('heroicon-o-shield-exclamation')
                    ->color('danger')
                    ->visible(fn () => $this->firma !== null)
                    ->action(function () {
                        $kayit = $this->kaydet('taslak');

                        return $kayit ? \App\Support\ResmiBildirimUretici::kollukBildirimPdf($kayit) : null;
                    }),

                Action::make('sgkBildirimPdf')
                    ->label('🏛️ SGK 3 İş Günü Üst Yazısı (PDF)')
                    ->icon('heroicon-o-building-library')
                    ->color('warning')
                    ->visible(fn () => $this->firma !== null)
                    ->action(function () {
                        $kayit = $this->kaydet('taslak');

                        return $kayit ? IsKazasiRaporuUretici::sgkBildirimYazisiPdf($kayit) : null;
                    }),

                Action::make('sgkBildirimWord')
                    ->label('📝 SGK Üst Yazısı (Word)')
                    ->icon('heroicon-o-document-text')
                    ->color('gray')
                    ->visible(fn () => $this->firma !== null)
                    ->action(function () {
                        $kayit = $this->kaydet('taslak');

                        return $kayit ? IsKazasiRaporuUretici::sgkBildirimYazisiWord($kayit) : null;
                    }),

                Action::make('sgkAlindiYukle')
                    ->label('📎 e-SGK Protokol No & Alındı PDF')
                    ->icon('heroicon-o-document-check')
                    ->color('success')
                    ->visible(fn () => $this->firma !== null)
                    ->modalHeading('e-SGK İş Kazası Bildirimi Protokol No & Alındı PDF')
                    ->modalDescription('e-SGK sisteminden alınan bildirim protokol numarasını kaydedin ve alındı belgesi PDF\'ini firma arşivine ekleyin.')
                    ->schema([
                        \Filament\Forms\Components\TextInput::make('protokol_no')
                            ->label('e-SGK Bildirim Protokol / Referans No')
                            ->placeholder('Örn. 2026-SGK-12345678')
                            ->required()
                            ->maxLength(80),
                        \Filament\Forms\Components\DatePicker::make('bildirim_tarihi')
                            ->label('e-SGK Bildirim Tarihi')
                            ->default(now()->toDateString())
                            ->required(),
                        \Filament\Forms\Components\FileUpload::make('alindi_pdf')
                            ->label('e-SGK Alındı Belgesi (PDF/Görsel — Arşivlenir)')
                            ->disk('public')
                            ->directory(fn () => 'arsiv/sgk-bildirim/'.($this->firma?->id ?? 0))
                            ->storeFileNamesIn('alindi_adi')
                            ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png'])
                            ->maxSize(10240),
                    ])
                    ->action(function (array $data): void {
                        $this->sgkBildirimiYapildi = true;
                        $this->sgkBildirimTarihi = (string) ($data['bildirim_tarihi'] ?? now()->toDateString());
                        $protokol = trim((string) ($data['protokol_no'] ?? ''));
                        $etiket = "[e-SGK Protokol No: {$protokol} | Tarih: ".\Illuminate\Support\Carbon::parse($this->sgkBildirimTarihi)->format('d.m.Y').']';
                        $mevcutNot = trim((string) ($this->kritikNotlar ?? ''));
                        if ($protokol !== '' && ! str_contains($mevcutNot, $protokol)) {
                            $this->kritikNotlar = $mevcutNot !== '' ? $etiket."\n".$mevcutNot : $etiket;
                        }
                        $kayit = $this->kaydet('taslak');

                        $yol = is_string($data['alindi_pdf'] ?? null) ? trim($data['alindi_pdf']) : '';
                        if ($kayit && $yol !== '' && \Illuminate\Support\Facades\Schema::hasTable('arsiv_dosyalari') && \Illuminate\Support\Facades\Storage::disk('public')->exists($yol)) {
                            \App\Models\ArsivDosya::create([
                                'firma_id' => $this->firma->id,
                                'kategori' => 'sgk_bildirim',
                                'baslik' => 'e-SGK İş Kazası Bildirim Alındısı — '.($kayit->belge_no ?: 'Kaza').' ('.$protokol.')',
                                'dosya_adi' => $data['alindi_adi'] ?: basename($yol),
                                'dosya_yolu' => $yol,
                                'boyut' => \Illuminate\Support\Facades\Storage::disk('public')->size($yol),
                                'baslangic_tarihi' => $this->sgkBildirimTarihi,
                                'aktif' => true,
                                'asama' => \App\Models\ArsivDosya::DOSYADA,
                                'yil' => (int) \Illuminate\Support\Carbon::parse($this->sgkBildirimTarihi)->year,
                            ]);
                        }

                        Notification::make()->title('e-SGK bildirim kaydı işlendi')->body("Protokol No: {$protokol}")->success()->send();
                    }),

                Action::make('donusEgitimiPdf')
                    ->label('🎓 İşe Dönüş Eğitimi (PDF)')
                    ->icon('heroicon-o-academic-cap')
                    ->color('success')
                    ->visible(fn () => $this->firma !== null)
                    ->modalHeading('İş Kazası Sonrası İşe Dönüş Eğitimi Tutanağı')
                    ->modalDescription('İSG Eğitim Yön. m.6/4 gereği iş kazası geçiren çalışana işe başlamadan önce verilen ilave eğitim tutanağı üretilir.')
                    ->modalSubmitActionLabel('Tutanağı İndir (PDF)')
                    ->schema([
                        \Filament\Forms\Components\DatePicker::make('egitim_tarihi')->label('Eğitim Tarihi')->default(now()->toDateString()),
                        \Filament\Forms\Components\DatePicker::make('ise_donus_tarihi')->label('Fiili İşe Dönüş Tarihi')->default(now()->toDateString()),
                        \Filament\Forms\Components\DatePicker::make('istirahat_baslangic')->label('İstirahat Başlangıç')->default(fn () => $this->kazaTarihi),
                        \Filament\Forms\Components\DatePicker::make('istirahat_bitis')->label('İstirahat Bitiş'),
                        \Filament\Forms\Components\TextInput::make('egitim_suresi')->label('Eğitim Süresi')->default('En az 2 saat (İlave İşe Dönüş Eğitimi)'),
                        \Filament\Forms\Components\Textarea::make('ek_not')->label('İlave Eğitici Notu')->rows(2),
                    ])
                    ->action(function (array $data) {
                        $kayit = $this->kaydet('taslak');
                        if (! $kayit) {
                            return null;
                        }

                        // İSG Eğitim Yön. m.6/4: İşe dönüş eğitimi üretilince eğitim katılım kaydı da oluşur → EgitimTakibi uyarısı kapanır
                        try {
                            $egTarih = ! empty($data['egitim_tarihi']) ? \Illuminate\Support\Carbon::parse($data['egitim_tarihi']) : now();
                            \App\Models\EgitimKatilim::create([
                                'firma_id' => $kayit->firma_id,
                                'baslik_anahtari' => 'genel',
                                'egitim_sekli' => 'yuz_yuze',
                                'belge_tarihi' => $egTarih->toDateString(),
                                'gun_tarihleri' => [$egTarih->toDateString()],
                                'katilimcilar' => [[
                                    'ad_soyad' => (string) $kayit->kazazede_ad_soyad,
                                    'tc' => $kayit->kazazede_tc,
                                    'gorev' => $kayit->kazazede_gorev,
                                    'katildi' => true,
                                ]],
                            ]);
                        } catch (\Throwable) {
                            // Eğitim kaydı hatası PDF indirmeyi engellemez
                        }

                        return IsKazasiRaporuUretici::donusEgitimiPdf($kayit, $data);
                    }),

                Action::make('raporWord')
                    ->label('Raporu Word (.docx) İndir')
                    ->icon('heroicon-o-document-text')
                    ->color('info')
                    ->visible(fn () => $this->firma !== null)
                    ->action(function () {
                        $kayit = $this->kaydet('taslak');

                        return $kayit ? IsKazasiRaporuUretici::word($kayit) : null;
                    }),

                Action::make('raporExcel')
                    ->label('📊 Raporu Excel (.xlsx · 5 Sekme) İndir')
                    ->icon('heroicon-o-table-cells')
                    ->color('success')
                    ->visible(fn () => $this->firma !== null)
                    ->action(function () {
                        $kayit = $this->kaydet('taslak');

                        return $kayit ? IsKazasiRaporuUretici::excel($kayit) : null;
                    }),

                Action::make('kazaIstatistikleriPdf')
                    ->label('📊 Kaza İstatistikleri (12 Kırılım PDF)')
                    ->icon('heroicon-o-chart-bar')
                    ->color('gray')
                    ->action(fn () => IsKazasiIstatistikUretici::pdf($this->firma, (int) Filament::auth()->id())),
            ])
                ->label('Bildirim & Çıktılar')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->button(),

            Action::make('riskAnalizineEkle')
                ->label(fn () => $this->sonRiskDegerlendirmesi ? 'Risk Analizine Ekle' : 'Önce Risk Değerlendirmesi Oluşturun')
                ->icon('heroicon-o-shield-exclamation')
                ->color('warning')
                ->visible(fn () => $this->firma !== null && filled($this->kazaTanimi))
                ->requiresConfirmation(fn () => $this->kazaRiskteVarMi)
                ->modalDescription('Bu kazaya benzer bir madde firmanın güncel risk değerlendirmesinde zaten var görünüyor. Yine de yeni bir madde eklemek istiyor musunuz?')
                ->action(function () {
                    if (! $this->sonRiskDegerlendirmesi) {
                        $this->redirect(RiskSihirbazi::getUrl(['firma' => $this->firma->id]));

                        return;
                    }

                    $rd = $this->sonRiskDegerlendirmesi;
                    $sira = (int) $rd->maddeler()->max('sira');

                    $rd->maddeler()->create([
                        'sira' => $sira + 1,
                        'bolum' => $this->kazaYeri,
                        'faaliyet' => $this->kazazedeGorev,
                        'tehlike' => $this->kazaTanimi,
                        'risk' => $this->kazaTuru ? $this->kazaTurleri[$this->kazaTuru].' sonucu yaralanma' : 'Kazaya bağlı yaralanma',
                        'etkilenen_calisan' => true,
                        'etkilenen_diger' => false,
                        'olasilik' => $this->kinneyOlasilik,
                        'frekans' => RiskSkorlama::ucEksenliMi($rd->yontem) ? $this->kinneyFrekans : null,
                        'siddet' => $this->kinneySiddet,
                        'durum' => 'acik',
                    ]);

                    unset($this->sonRiskDegerlendirmesi, $this->kazaRiskteVarMi);

                    Notification::make()
                        ->title('Risk değerlendirmesine eklendi')
                        ->body('Puanları ve önlemi gözden geçirip revize edin.')
                        ->success()
                        ->send();
                }),
        ];
    }

    public function duzenle(int $id): void
    {
        $r = $this->firma?->isKazasiRaporlari()->find($id);

        if (! $r) {
            return;
        }

        $this->duzenlenenId = $r->id;
        $this->kazazedeHizliSecId = $r->calisan_id;
        $this->kazazedeAdSoyad = $r->kazazede_ad_soyad;
        $this->kazazedeTc = $r->kazazede_tc;
        $this->kazazedeGorev = $r->kazazede_gorev;
        $this->kazazedeKidem = $r->kazazede_kidem;
        $this->kazaTarihi = $r->kaza_tarihi?->toDateString();
        $this->kazaSaati = $r->kaza_saati;
        $this->kazaYeri = $r->kaza_yeri;
        $this->kazaTuru = $r->kaza_turu;
        $this->agirlikDerecesi = $r->agirlik_derecesi;
        $this->kayipGunSayisi = $r->kayip_gun_sayisi;
        $this->kazaTanimi = $r->kaza_tanimi;
        $this->yaralanmalar = $r->yaralanmalar ?? [];
        $this->kinneyOlasilik = $r->kinney_olasilik;
        $this->kinneyFrekans = $r->kinney_frekans;
        $this->kinneySiddet = $r->kinney_siddet;
        $this->kokNedenKategorileri = $r->kok_neden_kategorileri ?? [];
        $this->besNeden = array_pad($r->bes_neden ?? [], 5, '');
        $this->balikKilcigi = $r->balikKilcigiSaf();
        $this->zamanCizelgesi = $r->zamanCizelgesiSatirlari();
        $this->ekZincirler = array_map(
            fn (array $z) => ['baslangic' => $z['baslangic'], 'adimlar' => $z['adimlar'] ?: ['']],
            $r->ekKokNedenZincirleri(),
        );
        $this->dofMaddeleri = $r->dof_maddeleri ?? [];
        $this->kritikNotlar = $r->kritik_notlar;
        $this->taniklar = $r->taniklar ?? [];
        $this->sgkBildirimiYapildi = (bool) $r->sgk_bildirimi_yapildi;
        $this->sgkBildirimTarihi = $r->sgk_bildirim_tarihi?->toDateString();
        $this->raporHazirlayan = $r->rapor_hazirlayan;
        $this->isyeriHekimiDahil = (bool) $r->isyeri_hekimi_dahil;
        $this->isyeriHekimiAdi = $r->isyeri_hekimi_adi;

        Notification::make()->title($r->belge_no.' düzenlemeye alındı')->success()->send();
    }

    public function gecmisPdf(int $id)
    {
        $r = $this->firma?->isKazasiRaporlari()->find($id);

        return $r ? IsKazasiRaporuUretici::pdf($r) : null;
    }

    public function gecmisWord(int $id)
    {
        $r = $this->firma?->isKazasiRaporlari()->find($id);

        return $r ? IsKazasiRaporuUretici::word($r) : null;
    }

    public function gecmisExcel(int $id)
    {
        $r = $this->firma?->isKazasiRaporlari()->find($id);

        return $r ? IsKazasiRaporuUretici::excel($r) : null;
    }

    public function gecmisDonusEgitimiPdf(int $id)
    {
        $r = $this->firma?->isKazasiRaporlari()->find($id);

        return $r ? IsKazasiRaporuUretici::donusEgitimiPdf($r) : null;
    }

    public function gecmisSgkPdf(int $id)
    {
        $r = $this->firma?->isKazasiRaporlari()->find($id);

        return $r ? IsKazasiRaporuUretici::sgkBildirimYazisiPdf($r) : null;
    }

    public function gecmisSgkWord(int $id)
    {
        $r = $this->firma?->isKazasiRaporlari()->find($id);

        return $r ? IsKazasiRaporuUretici::sgkBildirimYazisiWord($r) : null;
    }

    /** Kayıtlı iş kazası raporunu firmanın aktif/taslak İSG Kurulu toplantı gündemine ekler. */
    public function kurulGundemineEkle(int $id): void
    {
        $r = $this->firma?->isKazasiRaporlari()->find($id);

        if (! $r || ! $this->firma) {
            return;
        }

        $toplanti = $this->firma->kurulToplantilari()
            ->whereIn('durum', ['taslak', 'planlandi'])
            ->latest('tarih')
            ->first();

        if (! $toplanti) {
            $toplanti = KurulToplantisiModel::create([
                'firma_id' => $this->firma->id,
                'toplanti_no' => KurulToplantisiModel::sonrakiNo($this->firma),
                'tarih' => now()->toDateString(),
                'tur' => 'olaganustu',
                'durum' => 'taslak',
                'baskan' => $this->firma->isveren_vekili ?: $this->firma->isveren_ad,
                'gundem' => [],
                'kararlar' => [],
            ]);
        }

        $madde = "İş Kazası / Olay İncelemesi ({$r->belge_no} — {$r->kazazede_ad_soyad}, ".$r->kaza_tarihi?->format('d.m.Y')."): Kök neden analizi ve DÖF tedbirlerinin değerlendirilmesi";
        $gundem = $toplanti->gundem ?? [];

        if (! in_array($madde, $gundem, true)) {
            $gundem[] = $madde;
            $toplanti->update(['gundem' => $gundem]);
        }

        Notification::make()
            ->title('İSG Kurulu gündemine eklendi')
            ->body('Toplantı No: '.$toplanti->toplanti_no)
            ->actions([
                Action::make('kurulaGit')
                    ->label('Kurul Toplantısını Aç →')
                    ->button()
                    ->url(KurulToplantisi::getUrl(['firma' => $this->firma->id, 'toplanti' => $toplanti->id])),
            ])
            ->success()
            ->send();
    }

    public function gecmisSil(int $id): void
    {
        $this->firma?->isKazasiRaporlari()->find($id)?->delete();

        if ($this->duzenlenenId === $id) {
            $this->duzenlenenId = null;
        }

        unset($this->gecmisKayitlar);
        Notification::make()->title('Kayıt silindi')->success()->send();
    }
}
