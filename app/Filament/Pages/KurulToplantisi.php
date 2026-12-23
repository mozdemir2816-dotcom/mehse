<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\SinirliErisim;
use App\Filament\Support\ImzaSecenegi;
use App\Models\Calisan;
use App\Models\Firma;
use App\Models\KurulToplantisi as KurulToplantisiModel;
use App\Models\KurulUyesi;
use App\Models\SahaBulgusu;
use App\Models\YillikPlan;
use App\Support\AtamaYazisiUretici;
use App\Support\AtamaYazisiWordUretici;
use App\Support\BagliKayitGuncelleyici;
use App\Support\EgitimTakibi;
use App\Support\GeminiKararDanismani;
use App\Support\IsverenWhatsApp;
use App\Support\KararDofAktarici;
use App\Support\KurulAtamaEgitim;
use App\Support\KurulCagriUretici;
use App\Support\KurulKatilimciAktarici;
use App\Support\KurulToplantisiUretici;
use App\Support\KurulUyeleri;
use App\Support\YillikPlanGerceklesme;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Facades\Filament;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Enums\Width;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * İSG Kurulu — isgsuite.tr "İSG Kurulu" modülü düzeni:
 * işyeri bağlamı → metrikler → kalıcı kurul üyeleri (Üye Yönet) → toplantılar
 * (Toplantı Planla) → seçili toplantının katılım / gündem / kararları → PDF.
 * Üyelik kuralları ve Md.6/Md.9: App\Support\KurulUyeleri.
 */
class KurulToplantisi extends Page
{
    use \App\Filament\Concerns\AileAnaSayfasi;
    use SinirliErisim;

    protected string $view = 'filament.pages.kurul-toplantisi';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-users';

    /** Sol menüde kendi girişi (30.10.2026): Belge merkezinden ayrıldı, İş İzin Formu'nun hemen altında. */
    protected static string|UnitEnum|null $navigationGroup = '1. Firma ve Yasal Kimlik';

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'kurul-toplantisi';

    protected static ?string $title = 'Kurul, Temsilci & Atamalar';

    protected static ?string $navigationLabel = 'Kurul, Temsilci & Atamalar';

    #[Url(as: 'firma')]
    public ?int $firmaId = null;

    #[Url(as: 'toplanti')]
    public ?int $toplantiId = null;

    // Seçili toplantının künye alanları (detay bölümünde düzenlenir)
    public ?string $toplantiNo = null;

    public ?string $belgeNo = null;

    public ?string $revizyonNo = null;

    public ?string $tarih = null;

    public ?string $saat = null;

    public ?string $bitisSaati = null;

    public ?string $yer = null;

    public ?string $baskan = null;

    public ?string $tur = 'olagan';

    public ?string $durum = 'taslak';

    public ?string $sonrakiToplanti = null;

    public ?string $notlar = null;

    // Üye Yönet modalı
    public string $uyeArama = '';

    public string $uyeRol = 'diger';

    public ?string $elleUyeAd = null;

    public ?string $elleUyeGorev = null;

    // Katılımcı ekleme formu
    public ?string $yeniKatilimciAd = null;

    public ?string $yeniKatilimciGorev = null;

    // Katılımcı düzenleme (toplantı tutanağındaki kişi)
    public ?int $duzenlenenKatilimciIndex = null;

    /** @var array{ad_soyad?: ?string, gorev?: ?string, rol?: ?string} */
    public array $katilimciForm = [];

    // Kurul üyesi düzenleme (Üye Yönet)
    public ?int $duzenlenenUyeId = null;

    /** @var array{ad_soyad?: ?string, gorev?: ?string, rol?: ?string} */
    public array $uyeForm = [];

    // Gündem ekleme
    public ?string $yeniGundemMaddesi = null;

    // Karar ekleme / düzenleme
    public ?int $kararGundemIndex = null;

    /** Kayıtlı bir kararı düzenlerken o kararın kararlar[] içindeki indeksi. */
    public ?int $duzenlenenKararIndex = null;

    public ?string $yeniKararMetni = null;

    public ?string $yeniKararSorumlu = null;

    public ?string $yeniKararTermin = null;

    /** Karar düzenlenirken bağlı olduğu gündem maddesi (değiştirilebilir). */
    public ?string $yeniKararGundem = null;

    // Gündem maddesi düzenleme
    public ?int $duzenlenenGundemIndex = null;

    public ?string $gundemDuzenMetni = null;

    /** Muhalefet şerhi giriş alanları (İSG Kurulları Yön. m.9/5). */
    public ?string $yeniSerhUye = null;

    public ?string $yeniSerhKararNo = null;

    /** AI Kurul Gündemi & Yıllık Faaliyet Özeti taslak durumu (yalnız önizleme, uzman onayıyla aktarılır). */
    public ?int $aiOzetYili = null;

    public ?array $aiKurulOzeti = null;

    public ?string $aiKurulOzetiMetin = null;

    public ?string $yeniSerhMetni = null;

    /** Toplantı listesi filtresi (durum + arama). */
    public string $toplantiDurumFiltre = '';

    public string $toplantiArama = '';

    public function mount(): void
    {
        $firmalar = $this->firmalar();
        $this->firmaId = \App\Support\KomutaFirma::baslangic($firmalar)
            ?: (int) array_key_first($firmalar)
            ?: null;

        if ($this->firmaId) {
            \App\Support\KomutaFirma::sec($this->firmaId);
        }

        // Sayfa yenilenince URL'deki toplantı açık kalsın; firmaya ait değilse kapat
        if ($this->toplantiId) {
            $this->toplanti() ? $this->toplantiSec($this->toplantiId) : $this->toplantiId = null;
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
            ? Firma::query()->calismaPortfoyu()->find($this->firmaId)
            : null;
    }

    /** @return Collection<int, Calisan> */
    #[Computed]
    public function calisanlar(): Collection
    {
        return $this->firma?->calisanlar()->where('aktif', true)->orderBy('ad_soyad')->get() ?? collect();
    }

    /** @return Collection<int, KurulUyesi> */
    #[Computed]
    public function uyeler(): Collection
    {
        return $this->firma ? KurulUyeleri::aktifUyeler($this->firma) : collect();
    }

    /** @return array<string, string> */
    #[Computed]
    public function eksikZorunlular(): array
    {
        return $this->firma ? KurulUyeleri::eksikZorunlular($this->firma) : [];
    }

    /** @return array<string, array{ad_soyad: string, gorev: ?string}|null> */
    #[Computed]
    public function oneriler(): array
    {
        return $this->firma ? KurulUyeleri::oneriler($this->firma) : [];
    }

    /** @return Collection<int, Calisan> Üye Yönet: aramaya uyan, henüz üye olmayan çalışanlar */
    #[Computed]
    public function adayCalisanlar(): Collection
    {
        $uyeAdlari = $this->uyeler->pluck('ad_soyad')->map(fn ($a) => mb_strtolower($a))->all();
        $arama = mb_strtolower(trim($this->uyeArama));

        return $this->calisanlar
            ->reject(fn (Calisan $c) => in_array(mb_strtolower($c->ad_soyad), $uyeAdlari, true))
            ->filter(fn (Calisan $c) => $arama === ''
                || str_contains(mb_strtolower($c->ad_soyad.' '.$c->gorev.' '.$c->departman), $arama))
            ->values();
    }

    /** @return Collection<int, KurulToplantisiModel> */
    #[Computed]
    public function toplantilar(): Collection
    {
        return $this->firma?->kurulToplantilari()->latest('tarih')->latest()->get() ?? collect();
    }

    /** @return array{aktif_uye: int, planli: int, toplam: int, eksik: int} */
    #[Computed]
    public function metrikler(): array
    {
        return [
            'aktif_uye' => $this->uyeler->count(),
            'planli' => $this->toplantilar->filter(fn (KurulToplantisiModel $t) => $t->tarih?->gte(today()))->count(),
            'toplam' => $this->toplantilar->count(),
            'eksik' => count($this->eksikZorunlular),
        ];
    }

    #[Computed]
    public function toplanti(): ?KurulToplantisiModel
    {
        return $this->toplantiId
            ? $this->firma?->kurulToplantilari()->find($this->toplantiId)
            : null;
    }

    #[Computed]
    public function hazirGundemMaddeleri(): array
    {
        return config('isg.kurul_toplantisi.hazir_gundem_maddeleri', []);
    }

    #[Computed]
    public function katilimciGorevleri(): array
    {
        return config('isg.kurul_toplantisi.katilimci_gorevleri', []);
    }

    #[Computed]
    public function aiAktif(): bool
    {
        return GeminiKararDanismani::aktifMi();
    }

    /** Kurul üyelerinin atama yazısı ve eğitim durumu (panel). @return array{atama: array<string, mixed>, egitim: array<string, mixed>}|null */
    #[Computed]
    public function atamaEgitim(): ?array
    {
        if (! $this->firma || KurulAtamaEgitim::uyeler($this->firma)->isEmpty()) {
            return null;
        }

        return ['atama' => KurulAtamaEgitim::atamaDurumu($this->firma), 'egitim' => KurulAtamaEgitim::egitimDurumu($this->firma), 'planli' => KurulAtamaEgitim::planliEgitim($this->firma)];
    }

    /**
     * Kurul üyesi atandı / değişti / çıkarıldı: İSG Kurulu atama yazısı otomatik hazırlanır, eğitim bekleyen üyeler
     * hatırlatılır ve ana sayfa görevleri yenilenir.
     */
    private function atamaVeEgitimiGuncelle(): void
    {
        unset($this->atamaEgitim);

        if (! $this->firma) {
            return;
        }

        $yazi = KurulAtamaEgitim::atamaYazisiHazirla($this->firma);
        $planli = KurulAtamaEgitim::egitimPlanla($this->firma);   // eğitimi olmayan üyeler Eğitim Katılım'da planlanır
        \App\Support\GorevDurumu::onbellegiTemizle(Filament::auth()->user());
        unset($this->atamaEgitim);

        if (! $yazi) {
            return;
        }

        $bekleyen = KurulAtamaEgitim::egitimDurumu($this->firma)['eksik']->count();

        Notification::make()->success()
            ->title('Atama yazısı hazırlandı')
            ->body('İSG Kurulu atama yazısı güncel üyelerle hazırlandı (Atama Yazıları > İSG Kurulu, ya da bu sayfadaki "Atama ve eğitim" bölümü).'
                .($bekleyen ? " {$bekleyen} üyenin İSG Kurulu eğitimi Eğitim Katılım'da planlandı".($planli ? ' ('.$planli->belge_no.')' : '').'.' : ''))
            ->send();
    }

    /** "Atama yazısı (PDF)": güncel üyelerle hazırlanıp indirilir. */
    public function atamaYazisiPdf()
    {
        $yazi = $this->firma ? KurulAtamaEgitim::atamaYazisiHazirla($this->firma) : null;
        unset($this->atamaEgitim);

        return $yazi ? AtamaYazisiUretici::pdf($yazi) : null;
    }

    public function atamaYazisiWord()
    {
        $yazi = $this->firma ? KurulAtamaEgitim::atamaYazisiHazirla($this->firma) : null;
        unset($this->atamaEgitim);

        return $yazi ? AtamaYazisiWordUretici::docx($yazi) : null;
    }

    /** Eğitimi olmayan kurul üyelerini İSG Kurulu eğitim katılım formuna hazır aktarır. */
    public function kurulEgitimFormunaGit()
    {
        $aktarim = $this->firma ? KurulAtamaEgitim::egitimAktarimi($this->firma) : null;

        if (! $aktarim) {
            Notification::make()->title('Eğitim bekleyen kurul üyesi yok')->info()->send();

            return null;
        }

        session(['egitim_katilim_aktarim' => $aktarim]);

        return $this->redirect(\App\Filament\Pages\EgitimKatilim::getUrl(['firma' => $this->firma->id]));
    }

    /** @return array<string, mixed> */
    #[Computed]
    public function sonrakiOzeti(): array
    {
        return KurulUyeleri::sonrakiToplantiOzeti($this->firma);
    }

    /** Durum ve arama filtresi uygulanmış toplantı listesi. @return Collection<int, KurulToplantisiModel> */
    #[Computed]
    public function filtrelenmisToplantilar(): Collection
    {
        $q = mb_strtolower(trim($this->toplantiArama), 'UTF-8');

        return $this->toplantilar->filter(function (KurulToplantisiModel $t) use ($q): bool {
            if ($this->toplantiDurumFiltre !== '' && $t->durum !== $this->toplantiDurumFiltre) {
                return false;
            }
            if ($q === '') {
                return true;
            }
            $metin = mb_strtolower(
                ($t->toplanti_no ?? '').' '.($t->belge_no ?? '').' '.($t->baskan ?? '').' '.($t->yer ?? '').' '.implode(' ', $t->gundem ?? []),
                'UTF-8'
            );

            return str_contains($metin, $q);
        })->values();
    }

    private function onbellekTemizle(): void
    {
        unset($this->firma, $this->calisanlar, $this->uyeler, $this->eksikZorunlular, $this->oneriler,
            $this->adayCalisanlar, $this->toplantilar, $this->filtrelenmisToplantilar, $this->metrikler,
            $this->toplanti, $this->atamaEgitim, $this->sonrakiOzeti);
    }

    public function updatedFirmaId(): void
    {
        \App\Support\KomutaFirma::sec($this->firmaId);
        $this->onbellekTemizle();
        $this->toplantiId = null;
        $this->toplantiDurumFiltre = '';
        $this->toplantiArama = '';
        $this->reset('duzenlenenKatilimciIndex', 'duzenlenenGundemIndex', 'duzenlenenKararIndex', 'kararGundemIndex');
    }

    public function updatedUyeArama(): void
    {
        unset($this->adayCalisanlar);
    }

    /*
    |--------------------------------------------------------------------------
    | Kurul üyeleri (Üye Yönet modalı)
    |--------------------------------------------------------------------------
    */

    /** Firma kaydından önerilen kişiyi o rolle üye yapar (işveren/İGU/hekim/temsilci). */
    public function oneriyiEkle(string $rol): void
    {
        $oneri = $this->oneriler[$rol] ?? null;

        if (! $this->firma || ! $oneri) {
            return;
        }

        $this->uyeKaydet($rol, $oneri['ad_soyad'], $oneri['gorev']);
    }

    public function calisaniEkle(int $calisanId): void
    {
        $c = $this->calisanlar->firstWhere('id', $calisanId);

        if (! $c || ! array_key_exists($this->uyeRol, KurulUyeleri::roller())) {
            return;
        }

        $this->uyeKaydet($this->uyeRol, $c->ad_soyad, $c->gorev, $c->id);
    }

    public function elleUyeEkle(): void
    {
        if (blank($this->elleUyeAd) || ! array_key_exists($this->uyeRol, KurulUyeleri::roller())) {
            Notification::make()->title('Ad soyad ve kurul rolü gerekli')->warning()->send();

            return;
        }

        $this->uyeKaydet($this->uyeRol, trim($this->elleUyeAd), $this->elleUyeGorev);
        $this->reset('elleUyeAd', 'elleUyeGorev');
    }

    private function uyeKaydet(string $rol, string $adSoyad, ?string $gorev, ?int $calisanId = null): void
    {
        if (! $this->firma) {
            return;
        }

        $anahtar = EgitimTakibi::adAnahtari($adSoyad);
        $zatenVar = $this->firma->kurulUyeleri()->where('aktif', true)->where('rol', $rol)->get()
            ->contains(fn (KurulUyesi $u) => EgitimTakibi::adAnahtari($u->ad_soyad) === $anahtar);

        if ($zatenVar) {
            Notification::make()->title("{$adSoyad} bu rolle zaten kurulda kayıtlı")->info()->send();

            return;
        }

        $this->firma->kurulUyeleri()->create([
            'rol' => $rol,
            'ad_soyad' => $adSoyad,
            'gorev' => $gorev,
            'calisan_id' => $calisanId,
            'aktif' => true,
        ]);

        $this->onbellekTemizle();
        Notification::make()->title("{$adSoyad} kurula eklendi")->success()->send();
        $this->atamaVeEgitimiGuncelle();
    }

    public function uyeKaldir(int $id): void
    {
        $this->hekimYazmaEngeli();
        $this->firma?->kurulUyeleri()->whereKey($id)->delete();
        $this->onbellekTemizle();
        $this->atamaVeEgitimiGuncelle();
    }

    public function uyeDuzenle(int $id): void
    {
        $u = $this->firma?->kurulUyeleri()->find($id);

        if (! $u) {
            return;
        }

        $this->duzenlenenUyeId = $u->id;
        $this->uyeForm = ['ad_soyad' => $u->ad_soyad, 'gorev' => $u->gorev, 'rol' => $u->rol];
    }

    public function uyeDuzenlemeIptal(): void
    {
        $this->reset('duzenlenenUyeId', 'uyeForm');
    }

    /**
     * Kurul üyesini günceller (örn. işveren vekili değişti). Kişinin geçtiği
     * toplantı tutanaklarındaki katılımcı kopyası da (eski adla eşleşen) yeni
     * bilgiye çevrilir — tutanakları yeniden yazmak gerekmez.
     */
    public function uyeGuncelle(): void
    {
        $u = $this->firma?->kurulUyeleri()->find($this->duzenlenenUyeId);
        $ad = trim((string) ($this->uyeForm['ad_soyad'] ?? ''));

        if (! $u || $ad === '') {
            return;
        }

        $eskiAd = $u->ad_soyad;
        $rol = array_key_exists($this->uyeForm['rol'] ?? '', KurulUyeleri::roller()) ? $this->uyeForm['rol'] : $u->rol;
        $u->update(['ad_soyad' => $ad, 'gorev' => $this->uyeForm['gorev'] ?: null, 'rol' => $rol]);

        $tutanak = 0;

        // Yalnız henüz onaylanmamış/tamamlanmamış taslak tutanaklar güncellenir; geçmiş imzalı karar defteri tutanakları korunur.
        foreach ($this->firma->kurulToplantilari()->where('durum', 'taslak')->get() as $t) {
            $degisti = false;
            $katilimcilar = collect($t->katilimcilar ?? [])->map(function (array $k) use ($eskiAd, $ad, $rol, &$degisti) {
                if (! BagliKayitGuncelleyici::ayni($k['ad_soyad'] ?? '', $eskiAd)) {
                    return $k;
                }
                $degisti = true;

                return [...$k, 'ad_soyad' => $ad, 'gorev' => $this->uyeForm['gorev'] ?: ($k['gorev'] ?? null), 'rol' => $rol];
            })->all();

            if ($degisti) {
                $t->update(['katilimcilar' => $katilimcilar]);
                $tutanak++;
            }
        }

        $this->uyeDuzenlemeIptal();
        $this->onbellekTemizle();
        unset($this->toplanti);
        $this->atamaVeEgitimiGuncelle();

        Notification::make()->title('Kurul üyesi güncellendi')
            ->body($tutanak ? "{$tutanak} toplantı tutanağındaki bilgisi de güncellendi." : null)
            ->success()->send();
    }

    /*
    |--------------------------------------------------------------------------
    | Toplantılar
    |--------------------------------------------------------------------------
    */

    public function toplantiSec(int $id): void
    {
        $this->toplantiId = $id;
        $this->reset('duzenlenenKatilimciIndex', 'duzenlenenGundemIndex', 'duzenlenenKararIndex', 'kararGundemIndex');
        unset($this->toplanti);

        $t = $this->toplanti();

        if ($t) {
            $this->toplantiNo = $t->toplanti_no;
            $this->belgeNo = $t->belge_no;
            $this->revizyonNo = $t->revizyon_no;
            $this->tarih = $t->tarih?->toDateString();
            $this->saat = $t->saat;
            $this->bitisSaati = $t->bitis_saati;
            $this->yer = $t->yer;
            $this->baskan = $t->baskan;
            $this->tur = $t->tur ?: 'olagan';
            $this->durum = $t->durum ?: 'taslak';
            $this->sonrakiToplanti = $t->sonraki_toplanti?->toDateString();
            $this->notlar = $t->notlar;
        }
    }

    public function toplantiKapat(): void
    {
        $this->toplantiId = null;
        unset($this->toplanti);
    }

    /** Zorunlu üye eksikken resmî durum (planlandı/tamamlandı) verilemez. */
    private function izinliDurum(string $durum): string
    {
        return $this->eksikZorunlular && $durum !== 'taslak' ? 'taslak' : $durum;
    }

    /** İşyeri Hekimi Kurul & Temsilci ekranında tutanağı görebilir, şerh koyabilir ve imzalayabilir; diğer yönetim işlemleri salt okunurdur. */
    public function hekimSaltOkunurMu(): bool
    {
        return (bool) Filament::auth()->user()?->hekimMi();
    }

    private function hekimYazmaEngeli(): void
    {
        abort_if($this->hekimSaltOkunurMu(), 403, 'İşyeri Hekimi kurul yönetim kayıtlarını değiştiremez; yalnızca tutanağı görüntüleyip imzalayabilir.');
    }

    /** İşyeri Hekimi doğal üye olarak seçili kurul tutanağını dijital onay/imza ile imzalar. */
    public function hekimImzala(): void
    {
        $kullanici = Filament::auth()->user();
        abort_unless($kullanici instanceof \App\Models\User && ($kullanici->hekimMi() || $kullanici->sahipMi()), 403);

        $t = $this->toplanti();
        if (! $t) {
            Notification::make()->title('Önce bir kurul toplantısı seçin')->warning()->send();

            return;
        }

        $imzaZaman = now('Europe/Istanbul')->format('d.m.Y H:i');
        $katilimcilar = is_array($t->katilimcilar) ? $t->katilimcilar : [];
        $bulundu = false;

        foreach ($katilimcilar as $i => $k) {
            if (($k['rol'] ?? null) === 'isyeri_hekimi') {
                $katilimcilar[$i]['katildi'] = true;
                $katilimcilar[$i]['imzalandi'] = true;
                $katilimcilar[$i]['imza_tarihi'] = $imzaZaman;
                $katilimcilar[$i]['imzalayan_user_id'] = $kullanici->id;
                $katilimcilar[$i]['imzalayan_ad'] = $kullanici->name;
                $bulundu = true;
                break;
            }
        }

        if (! $bulundu) {
            $katilimcilar[] = [
                'ad_soyad' => $kullanici->name,
                'gorev' => 'İşyeri Hekimi',
                'rol' => 'isyeri_hekimi',
                'katildi' => true,
                'imzalandi' => true,
                'imza_tarihi' => $imzaZaman,
                'imzalayan_user_id' => $kullanici->id,
                'imzalayan_ad' => $kullanici->name,
            ];
        }

        $t->katilimcilar = $katilimcilar;
        $t->surumKaydiOlustur('hekim_imzasi', "İşyeri Hekimi ({$kullanici->name}) doğal üye olarak tutanağı imzaladı ({$imzaZaman}).");
        $t->save();

        unset($this->toplanti, $this->toplantilar, $this->filtrelenmisToplantilar);
        Notification::make()
            ->title('Kurul tutanağı İşyeri Hekimi olarak imzalandı')
            ->body("{$kullanici->name} · {$imzaZaman}")
            ->success()
            ->send();
    }

    public function toplantiBilgileriniKaydet(): void
    {
        $this->hekimYazmaEngeli();

        $t = $this->toplanti();

        if (! $t || $this->kilitEngeli($t)) {
            return;
        }

        $durum = $this->izinliDurum((string) $this->durum);
        $oncekiDurum = $t->durum;
        $nisapUyarisi = false;

        // İSG Kurulları Yön. m.9: katılımcı listesi girilmiş ve salt çoğunluk / başkan katılımı sağlanmamışsa tamamlandı kilitlenir.
        if ($durum === 'tamamlandi' && count($t->katilimcilar ?? []) > 0 && ! $t->nisapSaglandiMi()) {
            $durum = 'taslak';
            $this->durum = 'taslak';
            $nisapUyarisi = true;
            Notification::make()
                ->title('Toplantı yeter sayısı (salt çoğunluk) sağlanmadı')
                ->body('İSG Kurulları Yönetmeliği m.9 gereği Başkan katılımı ve üye tam sayısının salt çoğunluğu sağlanmadan toplantı "Tamamlandı" yapılamaz. Taslak olarak kaydedildi.')
                ->warning()
                ->send();
        }

        $t->fill([
            'toplanti_no' => $this->toplantiNo,
            'belge_no' => $this->belgeNo,
            'revizyon_no' => $this->revizyonNo,
            'tarih' => $this->tarih ?: ($t->tarih?->toDateString() ?? now()->toDateString()),
            'saat' => $this->saat,
            'bitis_saati' => $this->bitisSaati,
            'yer' => $this->yer,
            'baskan' => $this->baskan,
            'tur' => $this->tur ?: 'olagan',
            'durum' => $durum,
            'sonraki_toplanti' => $this->sonrakiToplanti ?: null,
            'notlar' => $this->notlar,
        ]);

        if ($durum === 'tamamlandi' && $oncekiDurum !== 'tamamlandi') {
            $t->surumKaydiOlustur('kesinlestirme', 'Tutanak tamamlandı ve imzaya kesinleştirildi.');
        }

        $t->save();
        $this->belgeNo = $t->belge_no;

        // Tamamlanan kurul toplantısı Yıllık Çalışma Planı'na canlı gerçekleşti (G) olarak işlenir.
        if ($durum === 'tamamlandi' && $this->firma && $t->tarih) {
            if ($yp = YillikPlan::where('firma_id', $this->firma->id)->where('yil', $t->tarih->year)->first()) {
                YillikPlanGerceklesme::isle($yp);
            }
        }

        unset($this->toplantilar, $this->filtrelenmisToplantilar, $this->metrikler, $this->toplanti, $this->sonrakiOzeti);

        if ($nisapUyarisi) {
            return;
        }

        if ($durum !== $this->durum) {
            $this->durum = $durum;
            Notification::make()->title('Toplantı taslak olarak kaydedildi')
                ->body('Eksik zorunlu kurul üyeleri tamamlanmadan toplantı "Planlandı" / "Tamamlandı" yapılamaz.')
                ->warning()->send();

            return;
        }

        Notification::make()->title('Toplantı bilgileri kaydedildi')->success()->send();
    }

    /** Tamamlanmış (imzalanmış) kurul toplantısı değişiklik/silmeye karşı kilitlidir. */
    private function kilitEngeli(?KurulToplantisiModel $t = null): bool
    {
        $hedef = $t ?? $this->toplanti();

        if ($hedef?->durum !== 'tamamlandi') {
            return false;
        }

        Notification::make()
            ->title('Tamamlanmış kurul toplantısı kilitlidir')
            ->body('İmzalı tutanak bütünlüğünü korumak için gündem, katılımcı ve karar metinleri değiştirilemez veya silinemez. Değişiklik için "Revizyona Aç" düğmesini kullanın.')
            ->warning()
            ->send();

        return true;
    }

    /** Kilitli (tamamlanmış) toplantıyı açık onayla revizyona (taslak) açar; revizyon numarasını artırır ve sürüm geçmişine işler. */
    public function revizyonaAc(int $id, ?string $gerekce = null): void
    {
        $this->hekimYazmaEngeli();

        $t = $this->firma?->kurulToplantilari()->find($id);

        if (! $t || $t->durum !== 'tamamlandi') {
            return;
        }

        $yeniRev = str_pad((string) (((int) preg_replace('/\D/', '', (string) $t->revizyon_no)) + 1), 2, '0', STR_PAD_LEFT);
        $t->durum = 'taslak';
        $t->revizyon_no = $yeniRev;
        $t->surumKaydiOlustur('revizyona_acma', $gerekce ?: 'Kesinleştirilmiş tutanak revizyon amacıyla tekrar açıldı.');
        $t->save();

        if ($this->toplantiId === $t->id) {
            $this->durum = 'taslak';
            $this->revizyonNo = $yeniRev;
        }
        unset($this->toplantilar, $this->metrikler, $this->toplanti);
        Notification::make()->title(($t->toplanti_no ?: 'Toplantı')." Rev.{$yeniRev} olarak revizyona açıldı")->warning()->send();
    }

    /** İSG Kurulları Yönetmeliği m.9/5 gereği kararlara muhalefet şerhi ekler. */
    public function serhEkle(): void
    {
        $t = $this->toplanti();
        $uye = trim((string) $this->yeniSerhUye);
        $metin = trim((string) $this->yeniSerhMetni);

        if (! $t || $uye === '' || $metin === '') {
            Notification::make()->title('Şerh koyan üye adı ve şerh gerekçesi zorunludur')->warning()->send();

            return;
        }

        // Katılımcı listesinden üyenin görevini bul (varsa)
        $eslesen = collect($t->katilimcilar ?? [])->first(fn ($k) => mb_strtolower(trim((string) ($k['ad_soyad'] ?? ''))) === mb_strtolower($uye));
        $gorev = $eslesen['gorev'] ?? (filled($eslesen['rol'] ?? null) ? config('isg.kurul_toplantisi.roller.'.$eslesen['rol'].'.ad', $eslesen['rol']) : 'Kurul Üyesi');

        $serhler = is_array($t->serhler) ? $t->serhler : [];
        $serhler[] = [
            'id' => \Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(8)),
            'uye_ad' => $uye,
            'uye_gorev' => $gorev,
            'karar_no' => filled($this->yeniSerhKararNo) ? trim((string) $this->yeniSerhKararNo) : 'Genel',
            'metin' => $metin,
            'tarih' => now()->format('d.m.Y H:i'),
            'kullanici' => auth()->user()?->name ?? 'Uzman',
        ];
        $t->serhler = $serhler;
        if ($t->durum === 'tamamlandi') {
            $t->surumKaydiOlustur('serh_eklendi', $uye.' tarafından muhalefet şerhi işlendi.');
        }
        $t->save();

        $this->reset('yeniSerhUye', 'yeniSerhKararNo', 'yeniSerhMetni');
        unset($this->toplanti);
        Notification::make()->title('Muhalefet şerhi tutanağa işlendi')->success()->send();
    }

    public function serhSil(int $index): void
    {
        $this->hekimYazmaEngeli();

        $t = $this->toplanti();

        if (! $t || $this->kilitEngeli($t)) {
            return;
        }

        $serhler = is_array($t->serhler) ? $t->serhler : [];
        if (! isset($serhler[$index])) {
            return;
        }

        unset($serhler[$index]);
        $t->update(['serhler' => array_values($serhler)]);
        unset($this->toplanti);
    }

    public function toplantiSil(int $id): void
    {
        $this->hekimYazmaEngeli();

        $t = $this->firma?->kurulToplantilari()->find($id);

        if (! $t || $this->kilitEngeli($t)) {
            return;
        }

        $t->delete();

        if ($this->toplantiId === $id) {
            $this->toplantiId = null;
        }

        unset($this->toplantilar, $this->metrikler, $this->toplanti);
    }

    /*
    |--------------------------------------------------------------------------
    | Katılımcılar (toplantıya ait snapshot)
    |--------------------------------------------------------------------------
    */

    /** Güncel kurul üyelerini toplantıya yeniden aktarır; mevcut katılım işaretleri korunur. */
    public function uyeleriAktar(): void
    {
        $t = $this->toplanti();

        if (! $t || ! $this->firma || $this->kilitEngeli($t)) {
            return;
        }

        $eski = collect($t->katilimcilar ?? [])->keyBy(fn ($k) => mb_strtolower($k['ad_soyad'] ?? ''));
        $yeni = collect(KurulUyeleri::katilimciSnapshot($this->firma))
            ->map(fn (array $k) => [...$k, 'katildi' => $eski->get(mb_strtolower($k['ad_soyad']))['katildi'] ?? true]);
        $elle = $eski->reject(fn ($k, $ad) => $yeni->contains(fn ($y) => mb_strtolower($y['ad_soyad']) === $ad))->values();

        $t->update(['katilimcilar' => $yeni->concat($elle)->values()->all()]);
        unset($this->toplanti, $this->toplantilar, $this->filtrelenmisToplantilar);
    }

    /** "Önceki toplantıdan katılanları aktar": kaynak toplantı kullanıcının herhangi bir firmasından seçilebilir (ortak toplantı). */
    public function oncekindenAktarAction(): Action
    {
        return Action::make('oncekindenAktar')
            ->modalHeading('Önceki toplantıdan katılanları aktar')
            ->modalDescription('Seçtiğiniz toplantıda "Katıldı" işaretli olanlar bu toplantının katılım listesine aktarılır. İki firma ortak toplantı '
                .'yapıyorsa diğer firmanın toplantısını da seçebilirsiniz (köşeli parantezde firma adı yazar).')
            ->modalWidth(Width::TwoExtraLarge)
            ->modalSubmitActionLabel('Aktar')
            ->fillForm(fn () => ['kaynak' => $this->firma ? KurulKatilimciAktarici::varsayilanKaynakId($this->firma, $this->toplanti()) : null, 'mod' => 'degistir'])
            ->schema(fn () => [
                Select::make('kaynak')->label('Aktarılacak toplantı')->required()->searchable()
                    ->options(fn () => $this->firma ? KurulKatilimciAktarici::kaynakSecenekleri($this->firma, $this->toplantiId, (int) Filament::auth()->id()) : [])
                    ->helperText('Yalnız katılanı olan toplantılar listelenir.'),
                Radio::make('mod')->label('Mevcut katılım listesi')->required()->default('degistir')
                    ->options(['degistir' => 'Önceki toplantıdakilerle DEĞİŞTİR', 'ekle' => 'Önceki toplantıdakileri mevcut listeye EKLE (olanlar korunur)']),
            ])
            ->action(function (array $data): void {
                $t = $this->toplanti();
                if ($t && $this->kilitEngeli($t)) {
                    return;
                }
                $kaynak = KurulToplantisiModel::query()
                    ->whereIn('firma_id', Firma::query()->calismaPortfoyu()->pluck('id'))
                    ->find($data['kaynak'] ?? null);

                if (! $t || ! $kaynak) {
                    Notification::make()->title('Toplantı bulunamadı')->danger()->send();

                    return;
                }

                $adet = KurulKatilimciAktarici::aktar($t, $kaynak, (string) ($data['mod'] ?? 'degistir'));
                unset($this->toplanti, $this->toplantilar, $this->filtrelenmisToplantilar);

                Notification::make()->success()
                    ->title($adet.' kişi aktarıldı')
                    ->body(($kaynak->toplanti_no ?: 'Toplantı').' — '.$kaynak->tarih?->format('d.m.Y').' toplantısında katılanlar. Gerekirse "Katıldı/Katılmadı" işaretlerini düzeltin.')
                    ->send();
            });
    }

    public function katilimciEkle(): void
    {
        $t = $this->toplanti();

        if (! $t || $this->kilitEngeli($t) || blank($this->yeniKatilimciAd)) {
            return;
        }

        $katilimcilar = $t->katilimcilar ?? [];
        $anahtar = EgitimTakibi::adAnahtari($this->yeniKatilimciAd);
        if (collect($katilimcilar)->contains(fn ($k) => EgitimTakibi::adAnahtari($k['ad_soyad'] ?? '') === $anahtar)) {
            Notification::make()->title($this->yeniKatilimciAd.' zaten katılımcı listesinde')->info()->send();

            return;
        }

        $katilimcilar[] = [
            'ad_soyad' => trim($this->yeniKatilimciAd),
            'gorev' => $this->yeniKatilimciGorev,
            'rol' => null,
            'katildi' => true,
        ];
        $t->update(['katilimcilar' => $katilimcilar]);
        unset($this->toplanti, $this->toplantilar, $this->filtrelenmisToplantilar);

        $this->reset('yeniKatilimciAd', 'yeniKatilimciGorev');
    }

    /** Kurul dışı bir firma çalışanını bu toplantıya katılımcı olarak ekler. */
    public function katilimHizliEkle(int $calisanId): void
    {
        $t = $this->toplanti();
        $c = $this->calisanlar->firstWhere('id', $calisanId);

        if (! $t || $this->kilitEngeli($t) || ! $c) {
            return;
        }

        $katilimcilar = $t->katilimcilar ?? [];
        $anahtar = EgitimTakibi::adAnahtari($c->ad_soyad);
        if (collect($katilimcilar)->contains(fn ($k) => EgitimTakibi::adAnahtari($k['ad_soyad'] ?? '') === $anahtar)) {
            return;
        }

        $katilimcilar[] = ['ad_soyad' => $c->ad_soyad, 'gorev' => $c->gorev, 'rol' => null, 'katildi' => true];
        $t->update(['katilimcilar' => $katilimcilar]);
        unset($this->toplanti, $this->toplantilar, $this->filtrelenmisToplantilar);
    }

    public function katilimToggle(int $index): void
    {
        $t = $this->toplanti();
        $katilimcilar = $t?->katilimcilar ?? [];

        if (! $t || $this->kilitEngeli($t) || ! isset($katilimcilar[$index])) {
            return;
        }

        $katilimcilar[$index]['katildi'] = ! ($katilimcilar[$index]['katildi'] ?? false);
        $t->update(['katilimcilar' => $katilimcilar]);
        unset($this->toplanti, $this->toplantilar, $this->filtrelenmisToplantilar);
    }

    public function katilimciSil(int $index): void
    {
        $t = $this->toplanti();

        if (! $t || $this->kilitEngeli($t)) {
            return;
        }

        $katilimcilar = $t->katilimcilar ?? [];
        unset($katilimcilar[$index]);
        $t->update(['katilimcilar' => array_values($katilimcilar)]);
        $this->reset('duzenlenenKatilimciIndex', 'katilimciForm');
        unset($this->toplanti, $this->toplantilar, $this->filtrelenmisToplantilar);
    }

    public function katilimciDuzenle(int $index): void
    {
        $k = $this->toplanti()?->katilimcilar[$index] ?? null;

        if ($k === null) {
            return;
        }

        $this->duzenlenenKatilimciIndex = $index;
        $this->katilimciForm = ['ad_soyad' => $k['ad_soyad'] ?? '', 'gorev' => $k['gorev'] ?? '', 'rol' => $k['rol'] ?? ''];
    }

    public function katilimciDuzenlemeIptal(): void
    {
        $this->reset('duzenlenenKatilimciIndex', 'katilimciForm');
    }

    /** Bu toplantının tutanağındaki kişiyi düzeltir (ad / görev / kuruldaki rolü). */
    public function katilimciGuncelle(): void
    {
        $t = $this->toplanti();
        $katilimcilar = $t?->katilimcilar ?? [];
        $i = $this->duzenlenenKatilimciIndex;
        $ad = trim((string) ($this->katilimciForm['ad_soyad'] ?? ''));

        if (! $t || $this->kilitEngeli($t) || $i === null || ! isset($katilimcilar[$i]) || $ad === '') {
            return;
        }

        $rol = $this->katilimciForm['rol'] ?? null;
        $katilimcilar[$i] = [
            ...$katilimcilar[$i],
            'ad_soyad' => $ad,
            'gorev' => ($this->katilimciForm['gorev'] ?? '') ?: null,
            'rol' => array_key_exists((string) $rol, KurulUyeleri::roller()) ? $rol : null,
        ];
        $t->update(['katilimcilar' => $katilimcilar]);

        $this->katilimciDuzenlemeIptal();
        unset($this->toplanti, $this->toplantilar, $this->filtrelenmisToplantilar);
        Notification::make()->title('Katılımcı güncellendi')->success()->send();
    }

    /*
    |--------------------------------------------------------------------------
    | Gündem
    |--------------------------------------------------------------------------
    */

    public function gundemEkle(): void
    {
        $t = $this->toplanti();

        if (! $t || $this->kilitEngeli($t) || blank($this->yeniGundemMaddesi)) {
            return;
        }

        $gundem = $t->gundem ?? [];
        $gundem[] = $this->yeniGundemMaddesi;
        $t->update(['gundem' => $gundem]);
        unset($this->toplanti, $this->toplantilar, $this->filtrelenmisToplantilar);

        $this->reset('yeniGundemMaddesi');
    }

    public function hazirGundemEkle(string $madde): void
    {
        $t = $this->toplanti();

        if (! $t || $this->kilitEngeli($t)) {
            return;
        }

        $gundem = $t->gundem ?? [];

        if (! in_array($madde, $gundem, true)) {
            $gundem[] = $madde;
            $t->update(['gundem' => $gundem]);
            unset($this->toplanti, $this->toplantilar, $this->filtrelenmisToplantilar);
        }
    }

    public function gundemDuzenle(int $index): void
    {
        $madde = $this->toplanti()?->gundem[$index] ?? null;

        if ($madde === null) {
            return;
        }

        $this->duzenlenenGundemIndex = $index;
        $this->gundemDuzenMetni = $madde;
    }

    public function gundemDuzenlemeIptal(): void
    {
        $this->reset('duzenlenenGundemIndex', 'gundemDuzenMetni');
    }

    /** Gündem maddesinin metnini günceller; o maddeye bağlı kararlar da yeni metne taşınır. */
    public function gundemGuncelle(): void
    {
        $t = $this->toplanti();
        $gundem = $t?->gundem ?? [];
        $i = $this->duzenlenenGundemIndex;
        $yeni = trim((string) $this->gundemDuzenMetni);

        if (! $t || $this->kilitEngeli($t) || $i === null || ! isset($gundem[$i]) || $yeni === '') {
            return;
        }

        $eski = $gundem[$i];
        $gundem[$i] = $yeni;
        $kararlar = collect($t->kararlar ?? [])
            ->map(fn (array $k) => ($k['gundem_maddesi'] ?? null) === $eski ? [...$k, 'gundem_maddesi' => $yeni] : $k)
            ->all();

        $t->update(['gundem' => $gundem, 'kararlar' => $kararlar]);

        $this->gundemDuzenlemeIptal();
        unset($this->toplanti, $this->toplantilar, $this->filtrelenmisToplantilar);
        Notification::make()->title('Gündem maddesi güncellendi')->success()->send();
    }

    public function gundemSil(int $index): void
    {
        $t = $this->toplanti();

        if (! $t || $this->kilitEngeli($t)) {
            return;
        }

        $gundem = $t->gundem ?? [];
        unset($gundem[$index]);
        $t->update(['gundem' => array_values($gundem)]);
        unset($this->toplanti, $this->toplantilar, $this->filtrelenmisToplantilar);
    }

    /*
    |--------------------------------------------------------------------------
    | Kararlar
    |--------------------------------------------------------------------------
    */

    public function kararFormuAc(int $gundemIndex): void
    {
        $this->kararGundemIndex = $gundemIndex;
        $this->duzenlenenKararIndex = null;
        $this->yeniKararMetni = null;
        $this->yeniKararSorumlu = null;
        $this->yeniKararTermin = null;
    }

    /** Kayıtlı bir kararı düzenlemeye açar — metin/sorumlu/termin alanları doldurulur. */
    public function kararDuzenle(int $index): void
    {
        $karar = $this->toplanti()?->kararlar[$index] ?? null;

        if (! $karar) {
            return;
        }

        $this->kararGundemIndex = null;
        $this->duzenlenenKararIndex = $index;
        $this->yeniKararMetni = $karar['karar_metni'] ?? null;
        $this->yeniKararSorumlu = $karar['sorumlu'] ?? null;
        $this->yeniKararTermin = $karar['termin'] ?? null;
        $this->yeniKararGundem = $karar['gundem_maddesi'] ?? null;
    }

    public function kararDuzenlemeIptal(): void
    {
        $this->duzenlenenKararIndex = null;
        $this->reset('yeniKararMetni', 'yeniKararSorumlu', 'yeniKararTermin', 'yeniKararGundem');
    }

    /** Düzenlenen kararın metin/sorumlu/termin alanlarını günceller (gündem + durum korunur). */
    public function kararGuncelle(): void
    {
        $t = $this->toplanti();
        $kararlar = $t?->kararlar ?? [];

        if (! $t || $this->kilitEngeli($t)
            || $this->duzenlenenKararIndex === null
            || ! isset($kararlar[$this->duzenlenenKararIndex])
            || blank($this->yeniKararMetni)) {
            return;
        }

        $kararlar[$this->duzenlenenKararIndex] = [
            ...$kararlar[$this->duzenlenenKararIndex],
            'gundem_maddesi' => filled($this->yeniKararGundem)
                ? trim($this->yeniKararGundem)
                : $kararlar[$this->duzenlenenKararIndex]['gundem_maddesi'],
            'karar_metni' => $this->yeniKararMetni,
            'sorumlu' => $this->yeniKararSorumlu,
            'termin' => $this->yeniKararTermin,
        ];
        $t->update(['kararlar' => $kararlar]);

        $this->kararDuzenlemeIptal();
        unset($this->toplanti, $this->toplantilar, $this->filtrelenmisToplantilar);
        Notification::make()->title('Karar güncellendi')->success()->send();
    }

    public function kararAiOner(): void
    {
        $t = $this->toplanti();
        $gundem = $t?->gundem ?? [];

        if ($this->kararGundemIndex === null || ! isset($gundem[$this->kararGundemIndex])) {
            return;
        }

        $oneri = GeminiKararDanismani::oner($gundem[$this->kararGundemIndex], $this->firma?->nace_aciklama);

        if ($oneri) {
            $this->yeniKararMetni = $oneri;
        } else {
            Notification::make()->title('AI önerisi alınamadı')->warning()->send();
        }
    }

    public function kararEkle(): void
    {
        $t = $this->toplanti();
        $gundem = $t?->gundem ?? [];

        if (! $t || $this->kilitEngeli($t) || $this->kararGundemIndex === null || ! isset($gundem[$this->kararGundemIndex]) || blank($this->yeniKararMetni)) {
            return;
        }

        $kararlar = $t->kararlar ?? [];
        $kararlar[] = [
            'gundem_maddesi' => $gundem[$this->kararGundemIndex],
            'karar_metni' => $this->yeniKararMetni,
            'sorumlu' => $this->yeniKararSorumlu,
            'termin' => $this->yeniKararTermin,
            'durum' => 'beklemede',
        ];
        // Tekil kimlik KurulToplantisi::saving() ile verilir.
        $t->update(['kararlar' => $kararlar]);

        $this->kararGundemIndex = null;
        $this->reset('yeniKararMetni', 'yeniKararSorumlu', 'yeniKararTermin');
    }

    public function kararDurumGuncelle(int $index, string $durum): void
    {
        $t = $this->toplanti();
        $kararlar = $t?->kararlar ?? [];

        if (! $t || ! isset($kararlar[$index])) {
            return;
        }

        if (! isset(KurulToplantisiModel::KARAR_DURUMLARI[$durum])) {
            return;
        }

        $kararlar[$index]['durum'] = $durum;
        $kararlar[$index]['kapanis_tarihi'] = $durum === 'tamamlandi' ? now()->toDateString() : null;
        $t->update(['kararlar' => $kararlar]);

        // Bağlı DÖF (SahaBulgusu) varsa durumu çift yönlü senkronla.
        // 10.12.2026: Kapalı DÖF değiştirilemez; DÖF yalnız kapanış fotoğrafı varsa kapanır
        // (her kapanışta fotoğraf kuralı) — yoksa açık kalır ve uzman uyarılır (önceden 500 veriyordu).
        if (filled($kararlar[$index]['bulgu_id'] ?? null)) {
            $bulgu = SahaBulgusu::query()
                ->where('firma_id', $t->firma_id)
                ->find((int) $kararlar[$index]['bulgu_id']);
            if ($bulgu && ! $bulgu->kapaliMi()) {
                if ($durum === 'tamamlandi') {
                    $foto = $bulgu->kapanis_kaniti_dosya ?: $bulgu->employer_proof_photo_path;
                    if (filled($foto)) {
                        $simdi = now();
                        $bulgu->update([
                            'durum' => 'kapandi',
                            'kapanis_tarihi' => $simdi->toDateString(),
                            'closed_at' => $simdi,
                            'closed_by' => Filament::auth()->id(),
                            'closed_by_name' => Filament::auth()->user()?->name,
                            'kapanis_kaniti_dosya' => $foto,
                        ]);
                    } else {
                        Notification::make()
                            ->title('Karar tamamlandı, bağlı DÖF açık kaldı')
                            ->body('DÖF\'ü kapatmak için Saha Bulguları ekranından kapanış fotoğrafı ekleyin.')
                            ->warning()
                            ->send();
                    }
                } elseif (! $bulgu->onayBekliyorMu() && $bulgu->durum !== 'acik') {
                    $bulgu->update(['durum' => 'acik', 'kapanis_tarihi' => null]);
                }
            }
        }

        unset($this->toplanti, $this->toplantilar, $this->filtrelenmisToplantilar, $this->metrikler);
    }

    /** Devreden kararın bu toplantıdaki durumunu kaydeder (kaynak toplantının kararı güncellenir). */
    public function devredenDurum(int $kaynakId, string $kararId, string $durum): void
    {
        $this->toplanti()?->devredenGuncelle($kaynakId, $kararId, $durum, null);
    }

    /** Devreden karar için bu toplantıdaki görüşme notu. */
    public function devredenNotu(int $kaynakId, string $kararId, string $not): void
    {
        $this->toplanti()?->devredenGuncelle($kaynakId, $kararId, null, trim($not) !== '' ? trim($not) : null);
    }

    /** Kurul kararını Saha Bulgu & DÖF Takip Havuzu'na görev olarak aktarır (tekrar basılırsa çift kayıt açmaz). */
    public function kararDofAktar(int $index): void
    {
        $t = $this->toplanti();
        $mevcutMu = filled(($t?->kararlar[$index]['bulgu_id'] ?? null));
        $bulgu = $t ? KararDofAktarici::aktar($t, $index) : null;

        if (! $bulgu) {
            return;
        }

        unset($this->toplanti);
        Notification::make()
            ->title($mevcutMu ? 'Karar zaten DÖF havuzunda' : 'Karar DÖF havuzuna görev olarak aktarıldı')
            ->body($bulgu->bulgu_no)
            ->success()
            ->send();
    }

    /** Toplantıdaki tüm açık ve henüz aktarılmamış kararları tek tıkla DÖF havuzuna gönderir. */
    public function tumKararlariDofAktar(): void
    {
        $t = $this->toplanti();
        if (! $t) {
            return;
        }

        $eklenen = 0;
        $mevcut = 0;
        foreach (($t->kararlar ?? []) as $i => $k) {
            if (($k['durum'] ?? 'beklemede') === 'tamamlandi' || blank($k['karar_metni'] ?? null)) {
                continue;
            }
            if (filled($k['bulgu_id'] ?? null)) {
                $mevcut++;
                continue;
            }
            if (KararDofAktarici::aktar($t->fresh(), $i)) {
                $eklenen++;
            }
        }

        unset($this->toplanti, $this->toplantilar, $this->filtrelenmisToplantilar);
        Notification::make()
            ->title($eklenen > 0 ? "{$eklenen} karar DÖF havuzuna aktarıldı" : 'Aktarılacak yeni açık karar yok')
            ->body($mevcut > 0 ? "{$mevcut} karar zaten DÖF havuzundaydı." : null)
            ->color($eklenen > 0 ? 'success' : 'info')
            ->send();
    }

    /** Firmanın tehlike sınıfı periyoduna göre (1/2/3 ay) tek tıkla sonraki kurul toplantısını planlar. */
    public function sonrakiToplantiyiHizliPlanla(): void
    {
        $this->hekimYazmaEngeli();
        if (! $this->firma) {
            return;
        }

        $ozet = $this->sonrakiOzeti;
        $hedefTarih = $ozet['sonraki_toplanti'] && $ozet['sonraki_toplanti']->gte(today())
            ? $ozet['sonraki_toplanti']->toDateString()
            : today()->addDays(7)->toDateString();

        $durum = $this->izinliDurum('planlandi');
        $baskan = KurulUyeleri::aktifUyeler($this->firma)->firstWhere('rol', 'baskan')?->ad_soyad
            ?: ($this->firma->isveren_vekili ?: $this->firma->isveren_ad);
        $yeni = KurulToplantisiModel::create([
            'firma_id' => $this->firma->id,
            'toplanti_no' => KurulToplantisiModel::sonrakiNo($this->firma, $hedefTarih),
            'tarih' => $hedefTarih,
            'saat' => '10:00',
            'tur' => 'olagan',
            'durum' => $durum,
            'baskan' => $baskan,
            'sonraki_toplanti' => KurulUyeleri::sonrakiToplanti($this->firma, $hedefTarih),
            'katilimcilar' => KurulUyeleri::katilimciSnapshot($this->firma),
            'gundem' => array_slice(
                collect((array) config('isg.kurul_toplantisi.hazir_gundem_maddeleri', []))->flatten()->values()->all(),
                0,
                4,
            ),
        ]);

        $this->onbellekTemizle();
        $this->toplantiSec($yeni->id);

        Notification::make()->success()
            ->title("Sonraki kurul toplantısı planlandı ({$yeni->toplanti_no})")
            ->body(\Illuminate\Support\Carbon::parse($hedefTarih)->format('d.m.Y').' · '.$ozet['periyot_etiketi'])
            ->send();
    }

    public function kararSil(int $index): void
    {
        $t = $this->toplanti();

        if (! $t || $this->kilitEngeli($t)) {
            return;
        }

        $kararlar = $t->kararlar ?? [];
        unset($kararlar[$index]);
        $t->update(['kararlar' => array_values($kararlar)]);
        $this->reset('duzenlenenKararIndex');
        unset($this->toplanti, $this->toplantilar, $this->filtrelenmisToplantilar, $this->metrikler);
    }

    /**
     * Seçilen işyeri ve yıl için yalnızca anonim/sayısal verilerden Kurul Gündemi &
     * Yıllık Faaliyet Özeti taslağı üretir (KVKK güvenli; işveren/hekim 403).
     */
    public function kurulOzetiUret(?int $yil = null): void
    {
        abort_if($this->hekimSaltOkunurMu(), 403, 'Kurul özeti AI üretimi yalnızca İSG Uzmanı / Yönetici tarafından kullanılabilir.');

        $firma = $this->firma;
        if (! $firma) {
            Notification::make()->title('Önce bir işyeri seçin')->warning()->send();

            return;
        }

        $hedefYil = $yil ?? $this->aiOzetYili ?? (int) now()->year;
        $this->aiOzetYili = $hedefYil;

        $sonuc = app(\App\Services\AiKurulOzetiServisi::class)->ozetUret($firma, $hedefYil);
        $this->aiKurulOzeti = $sonuc;
        $this->aiKurulOzetiMetin = $sonuc['taslak_metin'];

        $bildirim = Notification::make()
            ->title($sonuc['ai_aktif'] ? "{$hedefYil} Yılı AI Kurul Özeti Taslağı Hazır" : "{$hedefYil} Yılı Kural Tabanlı Kurul Taslağı Hazır")
            ->body($sonuc['uyari'] ?: 'Anonim İSG istatistiklerinden gündem maddeleri ve özet taslağı oluşturuldu.');

        $sonuc['ai_aktif'] ? $bildirim->success()->send() : $bildirim->warning()->send();
    }

    /** Üretilen taslak gündem maddelerini seçili toplantının gündemine ekler (uzman onayıyla). */
    public function aiGundemiToplantiyaEkle(): void
    {
        abort_if($this->hekimSaltOkunurMu(), 403);

        $toplanti = $this->toplanti();
        $maddeler = (array) ($this->aiKurulOzeti['gundem_maddeleri'] ?? []);
        if (! $toplanti || $maddeler === []) {
            Notification::make()->title('Aktarılacak toplantı veya gündem maddesi yok')->warning()->send();

            return;
        }

        $mevcut = collect((array) ($toplanti->gundem ?? []))->values()->all();
        foreach ($maddeler as $m) {
            if (! in_array($m, $mevcut, true)) {
                $mevcut[] = $m;
            }
        }
        $toplanti->update(['gundem' => $mevcut]);
        unset($this->toplanti);

        Notification::make()->title('Gündem maddeleri toplantıya aktarıldı')->success()->send();
    }

    /*
    |--------------------------------------------------------------------------
    | Başlık aksiyonları: Üye Yönet · Toplantı Planla · Canlı İmza · Çıktı & Paylaş
    |--------------------------------------------------------------------------
    */

    protected function getHeaderActions(): array
    {
        return [
            Action::make('kurulOzetiUret')
                ->label('Kurul Gündemi & Yıllık Özet Taslağı Üret')
                ->icon('heroicon-o-sparkles')
                ->color('accent')
                ->visible(fn () => ! $this->hekimSaltOkunurMu())
                ->disabled(fn () => ! $this->firma)
                ->action(fn () => $this->kurulOzetiUret()),

            Action::make('uyeYonet')
                ->label('Üye Yönet')
                ->icon('heroicon-o-user-plus')
                ->color('gray')
                ->visible(fn () => ! $this->hekimSaltOkunurMu())
                ->disabled(fn () => ! $this->firma)
                ->modalHeading(fn () => 'Kurul Üyesi Seçimi — '.\Illuminate\Support\Str::limit((string) ($this->firma?->unvan ?? ''), 50))
                ->modalDescription('Zorunlu üyeler görevlendirmelerden önerilir; diğerlerini aday personelden ya da elle ekleyin. Her ekleme anında kaydedilir.')
                ->modalWidth(Width::SevenExtraLarge)
                ->stickyModalHeader()
                ->stickyModalFooter()
                ->modalContent(fn () => view('filament.pages.partials.kurul-uye-yonet'))
                ->modalSubmitAction(false)
                ->modalCancelActionLabel('Tamam'),

            $this->toplantiPlanlaAction(),

            \App\Filament\Support\CanliImzaAksiyonu::make('kurul', fn () => $this->firma),

            ActionGroup::make([
                Action::make('pdf')
                    ->label('Tutanak PDF İndir')
                    ->icon('heroicon-o-document-arrow-down')
                    ->color('danger')
                    ->visible(fn () => $this->toplanti() !== null)
                    ->action(fn () => KurulToplantisiUretici::pdf($this->toplanti())),

                Action::make('word')
                    ->label('Tutanak Word İndir')
                    ->icon('heroicon-o-document-text')
                    ->color('info')
                    ->visible(fn () => $this->toplanti() !== null)
                    ->action(fn () => KurulToplantisiUretici::word($this->toplanti())),

                Action::make('excel')
                    ->label('Tutanak Excel İndir')
                    ->icon('heroicon-o-table-cells')
                    ->color('gray')
                    ->visible(fn () => $this->toplanti() !== null)
                    ->action(fn () => KurulToplantisiUretici::excel($this->toplanti())),

                $this->cagriFormuAction(),

                Action::make('kurulEgitimTesti')
                    ->label('📝 Kurul Sınavı (10 Soru PDF)')
                    ->icon('heroicon-o-academic-cap')
                    ->color('gray')
                    ->visible(fn () => $this->firma !== null)
                    ->action(fn () => \App\Support\EkipEgitimTestiUretici::pdf('isg_kurulu', $this->firma)),

                Action::make('whatsapp')
                    ->label('WhatsApp ile Paylaş')
                    ->icon('heroicon-o-chat-bubble-left-right')
                    ->color('success')
                    ->visible(fn () => $this->firma !== null)
                    ->url(function (): string {
                        $t = $this->toplanti();
                        $f = $this->firma;
                        $mesaj = ($f?->unvan ?? '').' — İSG Kurulu Toplantısı '
                            .($t?->toplanti_no ? "({$t->toplanti_no})\n" : "\n")
                            .($t?->tarih ? 'Tarih: '.$t->tarih->format('d.m.Y').($t->saat ? ' '.$t->saat : '')."\n" : '')
                            .($t?->yer ? 'Yer: '.$t->yer."\n" : '')
                            .($t ? 'Gündem: '.count($t->gundem ?? []).' madde · Karar: '.count($t->kararlar ?? []).' adet' : 'Kurul toplantı daveti ve gündem bildirimi (Yön. m.9 — 48 saat önce).');

                        return IsverenWhatsApp::url($f, $mesaj, true);
                    }, shouldOpenInNewTab: true),
            ])
                ->label('Çıktı, Çağrı & Paylaş')
                ->icon('heroicon-o-document-arrow-down')
                ->color('primary')
                ->button()
                ->visible(fn () => $this->firma !== null),
        ];
    }

    /**
     * Toplantıya Çağrı Formu — Yönetmelik Md.9: gündem, yer, gün ve saat
     * toplantıdan en az 48 saat önce üyelere bildirilir. Davetliler ve gündem
     * seçili toplantıdan; çağrı tarihi / olağanüstü nedeni yalnız çıktıya basılır.
     */
    private function cagriFormuAction(): Action
    {
        return Action::make('cagri')
            ->label('Çağrı Formu')
            ->icon('heroicon-o-megaphone')
            ->color('warning')
            ->visible(fn () => $this->toplanti() !== null)
            ->modalHeading('Toplantıya Çağrı Formu')
            ->modalDescription('Kurul üyelerine toplantıdan önce dağıtılır ve tebellüğ imzası alınır (İSG Kurulları Hakkında Yönetmelik Md.9).')
            ->modalSubmitActionLabel('İndir')
            ->fillForm(fn (): array => ['cagri_tarihi' => now()->toDateString(), 'onceki_kararlar' => true, 'bicim' => 'pdf'])
            ->schema([
                Callout::make('Gündem boş')
                    ->description('Toplantıya henüz gündem maddesi eklenmedi — çağrıda yalnız "Dilek ve temenniler" görünür.')
                    ->status('warning')
                    ->visible(fn () => ! ($this->toplanti()?->gundem ?? [])),
                Grid::make(['default' => 1, 'sm' => 2])->schema([
                    DatePicker::make('cagri_tarihi')->label('Çağrı (bildirim) tarihi')->required()
                        ->native(false)->displayFormat('d.m.Y')->live(),
                    Radio::make('bicim')->label('Biçim')->options(['pdf' => 'PDF', 'word' => 'Word (düzenlenebilir)'])->inline()->required(),
                ]),
                Callout::make('48 saat kuralı')
                    ->description(fn () => 'Olağan toplantıda gündem, yer, gün ve saat toplantıdan en az 48 saat önce bildirilmelidir. '
                        .'Toplantı tarihi: '.($this->toplanti()?->tarih?->format('d.m.Y') ?? '—').' — çağrı tarihini öne alın ya da toplantıyı erteleyin.')
                    ->status('danger')
                    ->visible(fn (Get $get) => ! KurulCagriUretici::sureYeterli($this->toplanti(), $get('cagri_tarihi'))),
                Textarea::make('olaganustu_nedeni')->label('Olağanüstü toplantı nedeni')->rows(2)
                    ->placeholder('Örn: 05.10.2026 tarihinde meydana gelen ağır iş kazası')
                    ->visible(fn () => $this->toplanti()?->tur === 'olaganustu'),
                Toggle::make('onceki_kararlar')->label('Önceki toplantının takipteki (tamamlanmamış) kararları eklensin'),
            ])
            ->action(fn (array $data) => $data['bicim'] === 'word'
                ? KurulCagriUretici::word($this->toplanti(), $data)
                : KurulCagriUretici::pdf($this->toplanti(), $data));
    }

    private function toplantiPlanlaAction(): Action
    {
        return Action::make('toplantiPlanla')
            ->label('Toplantı Planla')
            ->icon('heroicon-o-calendar-days')
            ->visible(fn () => ! $this->hekimSaltOkunurMu())
            ->disabled(fn () => ! $this->firma)
            ->modalHeading(fn () => 'Yeni İSG Kurulu Toplantısı — '.($this->firma?->unvan ?? ''))
            ->modalWidth(Width::FourExtraLarge)
            ->stickyModalHeader()
            ->stickyModalFooter()
            ->modalSubmitActionLabel('Toplantıyı Kaydet')
            ->fillForm(function (): array {
                $tarih = now()->toDateString();

                return [
                    'tarih' => $tarih,
                    'toplanti_no' => KurulToplantisiModel::sonrakiNo($this->firma, $tarih),
                    'revizyon_no' => '00',
                    'saat' => '14:00',
                    'tur' => 'olagan',
                    'durum' => 'taslak',
                    'sonraki_toplanti' => KurulUyeleri::sonrakiToplanti($this->firma, $tarih)->toDateString(),
                    'gundem_hazir' => ['Bir önceki toplantı kararlarının gözden geçirilmesi'],
                    // Önceki toplantıda katılanlar otomatik gelsin (varsa): her seferinde listeyi güncellemekle uğraşılmasın.
                    'katilim_kaynak' => $kaynakId = KurulKatilimciAktarici::varsayilanKaynakId($this->firma, null, $tarih),
                    'onceki_katilanlar' => $kaynakId !== null,
                ];
            })
            ->schema([
                Callout::make('Resmî durum engeli')
                    ->description(fn () => 'Eksik zorunlu üyeler ('.implode(', ', $this->eksikZorunlular)
                        .') tamamlanmadan toplantı yalnız "Taslak" olarak kaydedilebilir. "Üye Yönet" ile tamamlayın.')
                    ->status('warning')
                    ->visible(fn () => (bool) $this->eksikZorunlular),

                Grid::make(['default' => 1, 'sm' => 2, 'lg' => 3])->schema([
                    DatePicker::make('tarih')->label('Toplantı tarihi')->required()->native(false)->displayFormat('d.m.Y')
                        ->live()
                        ->afterStateUpdated(fn (?string $state, Set $set) => $state
                            ? $set('sonraki_toplanti', KurulUyeleri::sonrakiToplanti($this->firma, $state)->toDateString())
                            : null),
                    TextInput::make('toplanti_no')->label('Toplantı no')->maxLength(50),
                    TextInput::make('belge_no')->label('Belge no')->maxLength(50),
                    TextInput::make('revizyon_no')->label('Revizyon')->maxLength(10),
                    TimePicker::make('saat')->label('Başlangıç')->seconds(false),
                    TimePicker::make('bitis_saati')->label('Bitiş')->seconds(false),
                    TextInput::make('yer')->label('Toplantı yeri')->placeholder('Örn: Toplantı salonu')->maxLength(255),
                    DatePicker::make('sonraki_toplanti')->label('Sonraki toplantı')->native(false)->displayFormat('d.m.Y')
                        ->helperText(fn () => 'Yönetmelik Md.9 — '.KurulUyeleri::periyotEtiketi($this->firma).' ('
                            .config('isg.tehlike_siniflari.'.$this->firma?->tehlike_sinifi, '—').')'),
                    Select::make('tur')->label('Toplantı türü')->options(config('isg.kurul_toplantisi.turler'))->required(),
                    Select::make('durum')->label('Durum')->required()
                        ->options(fn () => $this->eksikZorunlular
                            ? ['taslak' => 'Taslak']
                            : config('isg.kurul_toplantisi.durumlar')),
                ]),

                // Uzun hazır gündem listesi kapalı gelir — modal tek ekrana sığsın,
                // "Toplantıyı Kaydet" kaydırmadan görünsün (alt bilgi ayrıca yapışkan).
                Textarea::make('gundem_ek')->label('Gündem maddeleri')->rows(2)
                    ->helperText('Her satır ayrı bir gündem maddesi olur. Kayıttan sonra da eklenip düzenlenebilir.'),

                Section::make('Hazır gündem maddelerinden seç')->compact()
                    ->collapsible()->collapsed()
                    ->schema([
                        CheckboxList::make('gundem_hazir')->hiddenLabel()
                            ->options(fn () => collect(config('isg.kurul_toplantisi.hazir_gundem_maddeleri', []))
                                ->flatten()->mapWithKeys(fn (string $m) => [$m => $m])->all())
                            ->columns(2)->searchable()->bulkToggleable(),
                    ]),

                Section::make('Katılımcılar')->compact()->schema([
                    Toggle::make('onceki_katilanlar')->label('Önceki toplantıda katılanları otomatik aktar')->live()
                        ->helperText('Kapalıysa güncel kurul üyelerinin tamamı katılımcı olarak gelir. Katılım işaretlerini toplantı açıldıktan sonra da düzeltebilirsiniz.'),
                    Select::make('katilim_kaynak')->label('Katılanların alınacağı toplantı')->searchable()
                        ->visible(fn (Get $get) => (bool) $get('onceki_katilanlar'))
                        ->options(fn () => $this->firma ? KurulKatilimciAktarici::kaynakSecenekleri($this->firma, null, (int) Filament::auth()->id()) : [])
                        ->helperText('İki firma ortak toplantı yapıyorsa diğer firmanın toplantısını da seçebilirsiniz.'),
                ]),

                Textarea::make('notlar')->label('Notlar')->rows(1),
            ])
            ->action(function (array $data): void {
                $firma = $this->firma;

                if (! $firma) {
                    return;
                }

                $gundem = collect($data['gundem_hazir'] ?? [])
                    ->concat(preg_split('/\r\n|\r|\n/', (string) ($data['gundem_ek'] ?? '')) ?: [])
                    ->map(fn ($m) => trim((string) $m))->filter()->unique()->values()->all();

                $baskan = $this->uyeler->firstWhere('rol', 'baskan');
                $durum = $this->izinliDurum((string) $data['durum']);

                // Katılımcılar: önceki toplantıda katılanlar (seçildiyse ve kaynağın katılanı varsa), yoksa güncel kurul üyeleri.
                $katilimcilar = KurulUyeleri::katilimciSnapshot($firma);
                $aktarildi = false;

                if (! empty($data['onceki_katilanlar']) && filled($data['katilim_kaynak'] ?? null)) {
                    $kaynak = KurulToplantisiModel::query()
                        ->whereIn('firma_id', Firma::query()->calismaPortfoyu()->pluck('id'))
                        ->find($data['katilim_kaynak']);
                    $katilanlar = $kaynak ? KurulKatilimciAktarici::katilanlar($kaynak) : [];

                    if ($katilanlar) {
                        $katilimcilar = $katilanlar;
                        $aktarildi = true;
                    }
                }

                $toplanti = $firma->kurulToplantilari()->create([
                    'toplanti_no' => $data['toplanti_no'] ?: KurulToplantisiModel::sonrakiNo($firma, $data['tarih']),
                    'belge_no' => $data['belge_no'] ?? null,
                    'revizyon_no' => $data['revizyon_no'] ?? null,
                    'tarih' => $data['tarih'],
                    'saat' => $data['saat'] ? substr((string) $data['saat'], 0, 5) : null,
                    'bitis_saati' => $data['bitis_saati'] ? substr((string) $data['bitis_saati'], 0, 5) : null,
                    'yer' => $data['yer'] ?? null,
                    'baskan' => $baskan?->ad_soyad,
                    'tur' => $data['tur'],
                    'durum' => $durum,
                    'sonraki_toplanti' => $data['sonraki_toplanti'] ?? null,
                    'katilimcilar' => $katilimcilar,
                    'gundem' => $gundem,
                    'kararlar' => [],
                    'notlar' => $data['notlar'] ?? null,
                ]);

                unset($this->toplantilar, $this->metrikler);
                $this->toplantiSec($toplanti->id);

                Notification::make()
                    ->title('Toplantı kaydedildi')
                    ->body($aktarildi
                        ? 'Katılımcılar önceki toplantıda katılanlardan aktarıldı; gerekirse "Katıldı/Katılmadı" işaretlerini düzeltin.'
                        : 'Katılımcılar güncel kurul üyelerinden tarihsel kopya olarak sabitlendi.')
                    ->success()->send();
            });
    }
}
