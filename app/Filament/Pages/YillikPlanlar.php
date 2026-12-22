<?php

namespace App\Filament\Pages;

use App\Models\Firma;
use App\Models\YillikPlan as YillikPlanModel;
use App\Support\EgitimKonulari;
use App\Support\IseOzguSenkron;
use App\Support\IsKalemiKutuphanesi;
use App\Support\YillikDegerlendirmeVerisi;
use App\Support\YillikEgitimPlanlayici;
use App\Support\YillikPlanGerceklesme;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Attributes\Locked;
use UnitEnum;

/**
 * Yıllık Planlar ortak tabanı — isgpratik 86-90.jpg. Kullanıcı isteğiyle
 * (01.10.2026) üç AYRI menü sayfası: Pages/YillikPlan/YillikCalismaPlani,
 * YillikEgitimPlani, YillikDegerlendirmeRaporu. Üçü aynı YillikPlan kaydını
 * (firma + yıl) düzenler; her sayfa yalnız kendi bölümünü gösterir ($planTuru).
 * Bu sınıf abstract — Filament keşfi atlar, rota üretmez.
 */
abstract class YillikPlanlar extends Page
{
    use Concerns\YillikPlanDegerlendirmeVeAi;
    use Concerns\YillikPlanIsKalemleri;
    use Concerns\YillikCalismaPlaniIslemleri;
    use Concerns\YillikEgitimPlaniIslemleri;
    use Concerns\YillikPlanEylemleri;

    /** [M8] Geniş 12 aylık matris tablolarında yatay sıkışmayı önlemek için tam masaüstü genişliği. */
    protected Width|string|null $maxContentWidth = Width::Full;

    protected string $view = 'filament.pages.yillik-planlar';

    protected static string|UnitEnum|null $navigationGroup = 'Planlama & Arşiv';

    /** 'calisma' | 'egitim' | 'degerlendirme' — alt sınıf belirler. */
    protected static string $planTuru = 'calisma';

    /**
     * Üç sayfa da eski tek sayfanın yetki anahtarını ('yillik-planlar') kullanır;
     * verilmiş yetkiler bölünmeden geçerli kalır.
     */
    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user && $user->aktif && $user->sayfaErisimiVarMi('yillik-planlar');
    }

    public function hekimMi(): bool
    {
        return (bool) Filament::auth()->user()?->hekimMi();
    }

    public const AYLAR = ['Oca', 'Şub', 'Mar', 'Nis', 'May', 'Haz', 'Tem', 'Ağu', 'Eyl', 'Eki', 'Kas', 'Ara'];

    public const DURUM_SIRASI = ['bos', 'planlandi', 'tamamlandi'];

    #[Url(as: 'firma')]
    public ?int $firmaId = null;

    public int $yil;

    #[Locked]
    #[Url(as: 'sekme')]
    public string $sekme = 'calisma';

    public ?string $yeniFaaliyet = null;

    public ?string $yeniSorumlu = null;

    public ?string $yeniAciklama = null;

    public ?string $yeniAnaKonu = null;

    public ?string $yeniPeriyot = null;

    public ?string $yeniEgitimKonu = null;

    public ?string $yeniEgitimSure = null;

    /** Eğitim planı bölümü (config isg.yillik_plan.egitim_kategorileri) — Excel çıktısında satırın gideceği bölüm. */
    public string $yeniEgitimKategori = 'ise_ozgu';

    public ?string $yeniEgitimEgitici = null;

    public ?string $yeniEgitimHedefKitle = null;

    public string $yeniEgitimYontem = 'yuz_yuze';

    public string $yeniEgitimYeri = '';

    /** Online / Yüz Yüze dağıtım modu (YillikEgitimPlanlayici::MODLAR). */
    public string $egitimPlanModu = YillikEgitimPlanlayici::VARSAYILAN_MOD;

    // Yıllık Eğitim Planı SaaS filtre, grafik, ayar paneli & satır içi düzenleme
    public string $egitimFiltre = 'hepsi';

    public string $egitimArama = '';

    public string $egitimKategoriFiltre = '';

    public ?int $egitimSeciliAy = null;

    public bool $egitimAnalitikAcik = true;

    public bool $egitimAyarPanelAcik = false;

    public ?int $duzenlenenEgitimIndex = null;

    public string $duzenleEgitimKonu = '';

    public string $duzenleEgitimKategori = 'genel';

    public string $duzenleEgitimYontem = 'yuz_yuze';

    public string $duzenleEgitimYeri = '';

    public string $duzenleEgitimSure = '';

    public string $duzenleEgitimEgitici = '';

    public string $duzenleEgitimHedefKitle = '';

    public string $duzenleEgitimHedef = '';

    // Yıllık Değerlendirme Raporu filtre & arama
    public string $ydFiltre = 'hepsi';

    public string $ydArama = '';

    /** YDR tablo girişlerini yalnızca toplu yenileme/sıfırlama/silmede tazelemek için sürüm sayacı (yazarken odak kaybını önler). */
    public int $ydRevizyon = 0;

    /** Firmanın elle seçilmiş "Gerçek İş Grubu" (NACE'si yapılan işle tutmayan firmalar için; null = NACE otomatik). */
    public ?string $firmaEgitimGrubu = null;

    /** Firmanın işyerinde yaptığı seçili iş kalemleri (`firmalar.is_kalemleri` anahtarları). */
    public array $seciliIsKalemleri = [];

    /** İş kalemi seçicide diğer sektör gruplarını da göster/gizle. */
    public bool $tumIsKalemleriniGoster = false;

    /** Şantiye firması ilk açıldığında 'insaat_genel_tehlikeler' otomatik ön-seçildiyse true. */
    public bool $santiyeGenelOtomatikSecildi = false;

    public ?string $yeniDegerlendirmeCalisma = null;

    // Faz 3: Yıllık Çalışma Planı filtre, grafik, satır içi düzenleme & mevzuat rehberi
    public string $calismaFiltre = 'hepsi';

    public string $calismaArama = '';

    public string $calismaAnaKonu = '';

    public string $calismaSorumlu = '';

    public ?int $calismaSeciliAy = null;

    public bool $analitikPanelAcik = true;

    public bool $mevzuatRehberiAcik = false;

    public ?int $duzenlenenSatirIndex = null;

    public string $duzenleAnaKonu = '';

    public string $duzenleFaaliyet = '';

    public string $duzenleFrekans = '';

    public string $duzenleSorumlu = '';

    public string $duzenleMevzuat = '';

    public string $duzenleKayitNotu = '';

    public function mount(): void
    {
        $this->sekme = static::$planTuru;
        $this->yil = (int) now()->format('Y');

        if ($firmaId = request()->integer('firma') ?: \App\Support\KomutaFirma::baslangic($this->firmalar)) {
            $this->firmaId = $firmaId;
        }

        // Diğer yıllık plan sayfasından geçişte aynı yıl açılsın.
        if ($yil = request()->integer('yil')) {
            $this->yil = $yil;
        }

        $this->degerlendirmeyiOtomatikGuncelle();
        $this->gerceklesmeleriIsle();
        $this->egitimPlanModunuSenkronla();
    }

    /** Çalışma planında sistem kayıtları, eğitim planında katılım + LMS tamamlanmaları G olarak işlenir. */
    protected function gerceklesmeleriIsle(): void
    {
        if ($this->hekimMi() || ! ($p = $this->plan())) {
            return;
        }

        if ($this->sekme === 'calisma') {
            YillikPlanGerceklesme::isle($p);
            unset($this->plan);
        } elseif ($this->sekme === 'egitim') {
            if (EgitimKonulari::kayitlariPlanaIsle($p) > 0) {
                unset($this->plan);
            }
        }
    }

    protected function egitimPlanModunuSenkronla(): void
    {
        if ($this->sekme === 'egitim' && ($p = $this->plan())) {
            $this->egitimPlanModu = YillikEgitimPlanlayici::moduTespitEt($p->egitimler ?? [], $this->firma);
            $this->firmaEgitimGrubu = IseOzguSenkron::firmaGrubuOku($this->firma) ?? '';
            $secili = array_values(array_filter((array) ($this->firma?->is_kalemleri ?? [])));
            $this->santiyeGenelOtomatikSecildi = false;
            if ($secili === [] && IsKalemiKutuphanesi::santiyeFirmasiMi($this->firma)) {
                $secili = [IsKalemiKutuphanesi::SANTIYE_GENEL_ANAHTAR];
                $this->santiyeGenelOtomatikSecildi = true;
            }
            $this->seciliIsKalemleri = $secili;
        }
    }

    /**
     * Değerlendirme sayfası açılınca / firma-yıl değişince satırlar sistem
     * kayıtlarından yenilenir (elle düzenlenen satırlar korunur).
     */
    protected function degerlendirmeyiOtomatikGuncelle(): void
    {
        if ($this->hekimMi() || $this->sekme !== 'degerlendirme' || ! ($p = $this->plan())) {
            return;
        }

        $yeni = YillikDegerlendirmeVerisi::planiDoldur($this->firma, $this->yil, $p->degerlendirmeler ?? [])['satirlar'];

        if ($yeni !== $p->degerlendirmeler) {
            $p->update(['degerlendirmeler' => $yeni]);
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

    #[Computed]
    public function plan(): ?YillikPlanModel
    {
        return $this->firma ? YillikPlanModel::firmaYilIcin($this->firma, $this->yil) : null;
    }

    public function updatedFirmaId(): void
    {
        \App\Support\KomutaFirma::sec($this->firmaId);
        $this->tumIsKalemleriniGoster = false;
        $this->ydRevizyon++;
        unset($this->firma, $this->plan, $this->firmaEgitimOzelMi, $this->ayniIsGrubuFirmaSayisi, $this->anaIsKalemiGrubu, $this->isKalemiGruplari);
        $this->degerlendirmeyiOtomatikGuncelle();
        $this->gerceklesmeleriIsle();
        $this->egitimPlanModunuSenkronla();
    }

    public function updatedYil(): void
    {
        $this->ydRevizyon++;
        unset($this->plan);
        $this->degerlendirmeyiOtomatikGuncelle();
        $this->gerceklesmeleriIsle();
        $this->egitimPlanModunuSenkronla();
    }

    /*
    |--------------------------------------------------------------------------
    | Yıllık Eğitim Planı
    |--------------------------------------------------------------------------
    */

    // [M5] YDR ve İşe Özgü AI/Kütüphane metotları Concerns\YillikPlanDegerlendirmeVeAi trait'ine ayrıştırıldı.

    /**
     * Planı Kaydet — çalışma/eğitim ay hücreleri ve satır ekleme/silme zaten anlık
     * kaydediliyor; bu buton değerlendirme sekmesindeki serbest metin alanlarının
     * (henüz odaktan çıkmamış olsa bile) sunucuya yazılmasını garantiler ve
     * kullanıcıya "kaydedildi" geri bildirimi verir.
     */
    public function planiKaydet(): void
    {
        abort_if($this->hekimMi(), 403);

        $p = $this->plan();

        if (! $p) {
            return;
        }

        $p->update([
            'faaliyetler' => $p->faaliyetler ?? [],
            'egitimler' => $p->egitimler ?? [],
            'degerlendirmeler' => $p->degerlendirmeler ?? [],
        ]);

        unset($this->plan);

        Notification::make()
            ->title('Yıllık plan kaydedildi')
            ->body('Son kayıt: '.now()->format('d.m.Y H:i'))
            ->success()
            ->send();
    }

}
