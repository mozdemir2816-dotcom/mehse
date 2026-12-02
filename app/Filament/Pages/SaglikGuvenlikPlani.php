<?php

namespace App\Filament\Pages;

use App\Models\Firma;
use App\Models\SaglikGuvenlikPlani as SgpModel;
use App\Support\SaglikGuvenlikPlaniUretici;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Yapı İşleri Sağlık ve Güvenlik Planı (SGP) — Yapı İşlerinde İSG Yönetmeliği m.5, m.7, m.8, Ek-1/2/3.
 * Firmaya kalıcı kaydedilir, revize edilebilir, alt işveren & kendi namına çalışan listelerini tutar ve
 * hem resmi PDF hem düzenlenebilir Word (.docx) üretir.
 */
class SaglikGuvenlikPlani extends Page
{
    protected string $view = 'filament.pages.saglik-guvenlik-plani';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-building-office-2';

    protected static string|UnitEnum|null $navigationGroup = 'Risk & Tehlike';

    /** Menüde gizli — Risk & Tehlike Yönetimi sekme şeridinden açılır (App\Support\SayfaAileleri). */
    protected static bool $shouldRegisterNavigation = false;

    protected static ?int $navigationSort = 4;

    protected static ?string $slug = 'saglik-guvenlik-plani';

    protected static ?string $title = 'Sağlık ve Güvenlik Planı (SGP)';

    protected static ?string $navigationLabel = 'Sağlık & Güvenlik Planı (SGP)';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user && $user->aktif && $user->sayfaErisimiVarMi('risk-sihirbazi');
    }

    #[Url(as: 'firma')]
    public ?int $firmaId = null;

    public ?int $sgpId = null;

    /** Yüklenen kayıt eski (arşiv) revizyon mu? */
    public bool $arsivRevizyon = false;

    // Künye & Proje Bilgileri
    public ?string $dokumanNo = null;

    public string $revizyonNo = '00';

    public ?string $hazirlamaTarihi = null;

    public ?string $projeAdi = null;

    public ?string $projeTanimi = null;

    public ?string $isinSahibi = null;

    public ?string $yapiDenetimFirmasi = null;

    public ?string $yapiAcikAdresi = null;

    public ?string $tebligatAdresi = null;

    public ?string $telFax = null;

    public ?string $webAdresi = null;

    public ?string $projeBaslamaTarihi = null;

    public ?string $projeBitisTarihi = null;

    public int $tahminiSureGun = 90;

    public int $azamiCalisan = 25;

    public int $toplamYevmiye = 2250;

    // Sorumlular & Koordinatörler & Temsilci
    public ?string $projeSorumlusuAdi = null;

    public ?string $projeSorumlusuTc = null;

    public ?string $projeSorumlusuMeslek = null;

    public ?string $projeSorumlusuGsm = null;

    public ?string $hazirlikKoordinatoruAdi = null;

    public ?string $hazirlikKoordinatoruTc = null;

    public ?string $hazirlikKoordinatoruMeslek = null;

    public ?string $hazirlikKoordinatoruGsm = null;

    public ?string $uygulamaKoordinatoruAdi = null;

    public ?string $uygulamaKoordinatoruTc = null;

    public ?string $uygulamaKoordinatoruMeslek = null;

    public ?string $uygulamaKoordinatoruGsm = null;

    public ?string $calisanTemsilcisiAdi = null;

    public ?string $calisanTemsilcisiTc = null;

    public ?string $calisanTemsilcisiGorevi = null;

    public ?string $calisanTemsilcisiGsm = null;

    // Ana Yüklenici
    public ?string $anaYukleniciUnvani = null;

    public ?string $anaYukleniciIsveren = null;

    public ?string $anaYukleniciSgkNo = null;

    public ?string $anaYukleniciAdres = null;

    public ?string $anaYukleniciGsm = null;

    /** @var array<int, array<string, mixed>> */
    public array $altIsverenler = [];

    /** @var array<int, array<string, mixed>> */
    public array $kendiNaminaCalisanlar = [];

    /** @var array<int, string> */
    public array $fazlar = [];

    public ?string $ozelKurallar = null;

    // Yeni alt işveren / kendi namına çalışan ekleme alanları
    public ?string $yeniAltUnvan = null;

    public ?string $yeniAltSgk = null;

    public ?string $yeniAltIs = null;

    public ?string $yeniAltBaslama = null;

    public ?string $yeniAltBitis = null;

    public ?string $yeniAltIgu = null;

    public ?string $yeniAltIyh = null;

    public ?string $yeniKendiAd = null;

    public ?string $yeniKendiTc = null;

    public ?string $yeniKendiGsm = null;

    public ?string $yeniKendiIs = null;

    public ?string $yeniKendiBaslama = null;

    public ?string $yeniKendiBitis = null;

    public function mount(): void
    {
        $this->hazirlamaTarihi = now()->toDateString();
        $this->projeBaslamaTarihi = now()->toDateString();
        $this->fazlar = array_keys(SaglikGuvenlikPlaniUretici::isFazlari());

        if ($firmaId = request()->integer('firma') ?: \App\Support\KomutaFirma::baslangic($this->firmalar)) {
            $this->firmaId = $firmaId;
            $this->updatedFirmaId();
        }
    }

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
            ? Firma::where('user_id', Filament::auth()->id())->with(['igu', 'isyeriHekimi', 'taseronlar'])->find($this->firmaId)
            : null;
    }

    /** @return Collection<int, SgpModel> */
    #[Computed]
    public function kayitlar(): Collection
    {
        return $this->firma
            ? SgpModel::where('firma_id', $this->firma->id)->latest('hazirlama_tarihi')->latest('id')->get()
            : collect();
    }

    #[Computed]
    public function ek3ZorunluMu(): bool
    {
        return SaglikGuvenlikPlaniUretici::ek3BildirimZorunluMu($this->tahminiSureGun, $this->azamiCalisan, $this->toplamYevmiye);
    }

    #[Computed]
    public function fazSecenekleri(): array
    {
        return SaglikGuvenlikPlaniUretici::fazSecenekleri();
    }

    public function updatedFirmaId(): void
    {
        \App\Support\KomutaFirma::sec($this->firmaId);
        unset($this->firma, $this->kayitlar);

        if ($son = $this->kayitlar->first()) {
            $this->kayitYukle($son->id);
        } else {
            $this->yeniFormHazirla();
        }
    }

    public function updatedTahminiSureGun(): void
    {
        $this->toplamYevmiye = max(1, (int) $this->tahminiSureGun * max(1, (int) $this->azamiCalisan));
    }

    public function updatedAzamiCalisan(): void
    {
        $this->toplamYevmiye = max(1, (int) $this->tahminiSureGun * max(1, (int) $this->azamiCalisan));
    }

    public function yeniFormHazirla(): void
    {
        $f = $this->firma;
        $this->sgpId = null;
        $this->arsivRevizyon = false;
        $this->dokumanNo = $f ? SgpModel::sonrakiDokumanNo($f) : null;
        $this->revizyonNo = '00';
        $this->hazirlamaTarihi = now()->toDateString();
        $this->projeAdi = $f ? $f->unvan.' Şantiyesi' : null;
        $this->projeTanimi = null;
        $this->isinSahibi = $f?->unvan;
        $this->yapiDenetimFirmasi = null;
        $this->yapiAcikAdresi = $f ? collect([$f->adres, $f->ilce, $f->il])->filter()->implode(', ') : null;
        $this->tebligatAdresi = $this->yapiAcikAdresi;
        $this->telFax = $f?->telefon;
        $this->webAdresi = null;
        $this->projeBaslamaTarihi = now()->toDateString();
        $this->projeBitisTarihi = null;
        $this->tahminiSureGun = 90;
        $this->azamiCalisan = max(1, (int) ($f?->calisan_sayisi ?: 25));
        $this->toplamYevmiye = $this->tahminiSureGun * $this->azamiCalisan;

        $this->projeSorumlusuAdi = $f?->isveren_vekili ?: $f?->isveren_ad;
        $this->projeSorumlusuTc = null;
        $this->projeSorumlusuMeslek = 'İşveren / Proje Müdürü';
        $this->projeSorumlusuGsm = $f?->telefon;

        $this->hazirlikKoordinatoruAdi = $f?->igu?->ad_soyad;
        $this->hazirlikKoordinatoruTc = null;
        $this->hazirlikKoordinatoruMeslek = 'İş Güvenliği Uzmanı';
        $this->hazirlikKoordinatoruGsm = null;

        $this->uygulamaKoordinatoruAdi = $f?->igu?->ad_soyad;
        $this->uygulamaKoordinatoruTc = null;
        $this->uygulamaKoordinatoruMeslek = 'İş Güvenliği Uzmanı';
        $this->uygulamaKoordinatoruGsm = null;

        $this->calisanTemsilcisiAdi = null;
        $this->calisanTemsilcisiTc = null;
        $this->calisanTemsilcisiGorevi = 'Çalışan Temsilcisi';
        $this->calisanTemsilcisiGsm = null;

        $this->anaYukleniciUnvani = $f?->unvan;
        $this->anaYukleniciIsveren = $f?->isveren_ad;
        $this->anaYukleniciSgkNo = $f?->sgk_sicil_no;
        $this->anaYukleniciAdres = $this->yapiAcikAdresi;
        $this->anaYukleniciGsm = $f?->telefon;

        $this->altIsverenler = $f ? $f->taseronlar->where('aktif', true)->map(fn ($t) => [
            'unvan' => $t->unvan,
            'sgk_no' => $t->sgk_sicil_no ?? null,
            'is_detayi' => $t->faaliyet ?? null,
            'baslama' => null,
            'bitis' => null,
            'igu' => null,
            'iyh' => null,
        ])->values()->all() : [];

        $this->kendiNaminaCalisanlar = [];
        $this->fazlar = array_keys(SaglikGuvenlikPlaniUretici::isFazlari());
        $this->ozelKurallar = null;
    }

    public function kayitYukle(int $id): void
    {
        $sgp = $this->firma ? SgpModel::where('firma_id', $this->firma->id)->find($id) : null;
        if (! $sgp) {
            return;
        }

        $this->sgpId = $sgp->id;
        $this->arsivRevizyon = $sgp->arsivMi();
        $this->dokumanNo = $sgp->dokuman_no;
        $this->revizyonNo = $sgp->revizyon_no ?: '00';
        $this->hazirlamaTarihi = $sgp->hazirlama_tarihi?->toDateString();
        $this->projeAdi = $sgp->proje_adi;
        $this->projeTanimi = $sgp->proje_tanimi;
        $this->isinSahibi = $sgp->isin_sahibi;
        $this->yapiDenetimFirmasi = $sgp->yapi_denetim_firmasi;
        $this->yapiAcikAdresi = $sgp->yapi_acik_adresi;
        $this->tebligatAdresi = $sgp->tebligat_adresi;
        $this->telFax = $sgp->tel_fax;
        $this->webAdresi = $sgp->web_adresi;
        $this->projeBaslamaTarihi = $sgp->proje_baslama_tarihi?->toDateString();
        $this->projeBitisTarihi = $sgp->proje_bitis_tarihi?->toDateString();
        $this->tahminiSureGun = (int) ($sgp->tahmini_sure_gun ?: 90);
        $this->azamiCalisan = (int) ($sgp->azami_calisan ?: 25);
        $this->toplamYevmiye = (int) ($sgp->toplam_yevmiye ?: 600);

        $this->projeSorumlusuAdi = $sgp->proje_sorumlusu_adi;
        $this->projeSorumlusuTc = $sgp->proje_sorumlusu_tc;
        $this->projeSorumlusuMeslek = $sgp->proje_sorumlusu_meslek;
        $this->projeSorumlusuGsm = $sgp->proje_sorumlusu_gsm;

        $this->hazirlikKoordinatoruAdi = $sgp->hazirlik_koordinatoru_adi;
        $this->hazirlikKoordinatoruTc = $sgp->hazirlik_koordinatoru_tc;
        $this->hazirlikKoordinatoruMeslek = $sgp->hazirlik_koordinatoru_meslek;
        $this->hazirlikKoordinatoruGsm = $sgp->hazirlik_koordinatoru_gsm;

        $this->uygulamaKoordinatoruAdi = $sgp->uygulama_koordinatoru_adi;
        $this->uygulamaKoordinatoruTc = $sgp->uygulama_koordinatoru_tc;
        $this->uygulamaKoordinatoruMeslek = $sgp->uygulama_koordinatoru_meslek;
        $this->uygulamaKoordinatoruGsm = $sgp->uygulama_koordinatoru_gsm;

        $this->calisanTemsilcisiAdi = $sgp->calisan_temsilcisi_adi;
        $this->calisanTemsilcisiTc = $sgp->calisan_temsilcisi_tc;
        $this->calisanTemsilcisiGorevi = $sgp->calisan_temsilcisi_gorevi;
        $this->calisanTemsilcisiGsm = $sgp->calisan_temsilcisi_gsm;

        $this->anaYukleniciUnvani = $sgp->ana_yuklenici_unvani;
        $this->anaYukleniciIsveren = $sgp->ana_yuklenici_isveren;
        $this->anaYukleniciSgkNo = $sgp->ana_yuklenici_sgk_no;
        $this->anaYukleniciAdres = $sgp->ana_yuklenici_adres;
        $this->anaYukleniciGsm = $sgp->ana_yuklenici_gsm;

        $this->altIsverenler = is_array($sgp->alt_isverenler) ? $sgp->alt_isverenler : [];
        $this->kendiNaminaCalisanlar = is_array($sgp->kendi_namina_calisanlar) ? $sgp->kendi_namina_calisanlar : [];
        $this->fazlar = is_array($sgp->fazlar) && $sgp->fazlar !== [] ? $sgp->fazlar : array_keys(SaglikGuvenlikPlaniUretici::isFazlari());
        $this->ozelKurallar = $sgp->ozel_kurallar;
    }

    public function altIsverenEkle(): void
    {
        if (blank($this->yeniAltUnvan)) {
            return;
        }

        $this->altIsverenler[] = [
            'unvan' => trim((string) $this->yeniAltUnvan),
            'sgk_no' => filled($this->yeniAltSgk) ? trim((string) $this->yeniAltSgk) : null,
            'is_detayi' => filled($this->yeniAltIs) ? trim((string) $this->yeniAltIs) : null,
            'baslama' => $this->yeniAltBaslama ?: null,
            'bitis' => $this->yeniAltBitis ?: null,
            'igu' => filled($this->yeniAltIgu) ? trim((string) $this->yeniAltIgu) : null,
            'iyh' => filled($this->yeniAltIyh) ? trim((string) $this->yeniAltIyh) : null,
        ];

        $this->reset('yeniAltUnvan', 'yeniAltSgk', 'yeniAltIs', 'yeniAltBaslama', 'yeniAltBitis', 'yeniAltIgu', 'yeniAltIyh');
    }

    public function altIsverenSil(int $index): void
    {
        unset($this->altIsverenler[$index]);
        $this->altIsverenler = array_values($this->altIsverenler);
    }

    public function kendiNaminaEkle(): void
    {
        if (blank($this->yeniKendiAd)) {
            return;
        }

        $this->kendiNaminaCalisanlar[] = [
            'ad_soyad' => trim((string) $this->yeniKendiAd),
            'tc' => filled($this->yeniKendiTc) ? trim((string) $this->yeniKendiTc) : null,
            'gsm' => filled($this->yeniKendiGsm) ? trim((string) $this->yeniKendiGsm) : null,
            'is_detayi' => filled($this->yeniKendiIs) ? trim((string) $this->yeniKendiIs) : null,
            'baslama' => $this->yeniKendiBaslama ?: null,
            'bitis' => $this->yeniKendiBitis ?: null,
        ];

        $this->reset('yeniKendiAd', 'yeniKendiTc', 'yeniKendiGsm', 'yeniKendiIs', 'yeniKendiBaslama', 'yeniKendiBitis');
    }

    public function kendiNaminaSil(int $index): void
    {
        unset($this->kendiNaminaCalisanlar[$index]);
        $this->kendiNaminaCalisanlar = array_values($this->kendiNaminaCalisanlar);
    }

    public function fazToggle(string $anahtar): void
    {
        $this->fazlar = in_array($anahtar, $this->fazlar, true)
            ? array_values(array_diff($this->fazlar, [$anahtar]))
            : [...$this->fazlar, $anahtar];
    }

    public function kaydet(bool $revizyonArtir = false): ?SgpModel
    {
        if (! $this->firma) {
            Notification::make()->title('Önce firma seçin')->warning()->send();

            return null;
        }

        $mevcut = $this->sgpId ? SgpModel::where('firma_id', $this->firma->id)->find($this->sgpId) : null;
        if ($mevcut?->arsivMi() && ! $revizyonArtir) {
            Notification::make()->title('Arşiv revizyonu değiştirilemez')
                ->body('Değişiklik için "Yeni Revizyon Kaydet" düğmesini kullanın.')->warning()->send();

            return null;
        }

        $ayniBelge = null;
        if ($revizyonArtir && $mevcut) {
            $ayniBelge = SgpModel::where('firma_id', $this->firma->id)->where('dokuman_no', $mevcut->dokuman_no);
            $enBuyuk = (clone $ayniBelge)->pluck('revizyon_no')->map(fn ($r) => (int) preg_replace('/\D/', '', (string) $r))->max();
            $this->revizyonNo = str_pad((string) ((int) $enBuyuk + 1), 2, '0', STR_PAD_LEFT);
            $this->dokumanNo = $mevcut->dokuman_no;
        }

        $veri = [
            'firma_id' => $this->firma->id,
            'dokuman_no' => $this->dokumanNo ?: SgpModel::sonrakiDokumanNo($this->firma),
            'revizyon_no' => $this->revizyonNo ?: '00',
            'hazirlama_tarihi' => $this->hazirlamaTarihi ?: now()->toDateString(),
            'proje_adi' => $this->projeAdi ?: ($this->firma->unvan.' Şantiyesi'),
            'proje_tanimi' => $this->projeTanimi,
            'isin_sahibi' => $this->isinSahibi,
            'yapi_denetim_firmasi' => $this->yapiDenetimFirmasi,
            'yapi_acik_adresi' => $this->yapiAcikAdresi,
            'tebligat_adresi' => $this->tebligatAdresi,
            'tel_fax' => $this->telFax,
            'web_adresi' => $this->webAdresi,
            'proje_baslama_tarihi' => $this->projeBaslamaTarihi ?: null,
            'proje_bitis_tarihi' => $this->projeBitisTarihi ?: null,
            'tahmini_sure_gun' => max(1, (int) $this->tahminiSureGun),
            'azami_calisan' => max(1, (int) $this->azamiCalisan),
            'toplam_yevmiye' => max(1, (int) $this->toplamYevmiye),
            'proje_sorumlusu_adi' => $this->projeSorumlusuAdi,
            'proje_sorumlusu_tc' => $this->projeSorumlusuTc,
            'proje_sorumlusu_meslek' => $this->projeSorumlusuMeslek,
            'proje_sorumlusu_gsm' => $this->projeSorumlusuGsm,
            'hazirlik_koordinatoru_adi' => $this->hazirlikKoordinatoruAdi,
            'hazirlik_koordinatoru_tc' => $this->hazirlikKoordinatoruTc,
            'hazirlik_koordinatoru_meslek' => $this->hazirlikKoordinatoruMeslek,
            'hazirlik_koordinatoru_gsm' => $this->hazirlikKoordinatoruGsm,
            'uygulama_koordinatoru_adi' => $this->uygulamaKoordinatoruAdi,
            'uygulama_koordinatoru_tc' => $this->uygulamaKoordinatoruTc,
            'uygulama_koordinatoru_meslek' => $this->uygulamaKoordinatoruMeslek,
            'uygulama_koordinatoru_gsm' => $this->uygulamaKoordinatoruGsm,
            'calisan_temsilcisi_adi' => $this->calisanTemsilcisiAdi,
            'calisan_temsilcisi_tc' => $this->calisanTemsilcisiTc,
            'calisan_temsilcisi_gorevi' => $this->calisanTemsilcisiGorevi,
            'calisan_temsilcisi_gsm' => $this->calisanTemsilcisiGsm,
            'ana_yuklenici_unvani' => $this->anaYukleniciUnvani,
            'ana_yuklenici_isveren' => $this->anaYukleniciIsveren,
            'ana_yuklenici_sgk_no' => $this->anaYukleniciSgkNo,
            'ana_yuklenici_adres' => $this->anaYukleniciAdres,
            'ana_yuklenici_gsm' => $this->anaYukleniciGsm,
            'alt_isverenler' => array_values($this->altIsverenler),
            'kendi_namina_calisanlar' => array_values($this->kendiNaminaCalisanlar),
            'fazlar' => $this->fazlar ?: array_keys(SaglikGuvenlikPlaniUretici::isFazlari()),
            'ozel_kurallar' => $this->ozelKurallar,
        ];

        if ($ayniBelge) {
            $sgp = \Illuminate\Support\Facades\DB::transaction(function () use ($ayniBelge, $veri): SgpModel {
                $ayniBelge->update(['durum' => 'arsiv']);

                return SgpModel::create([...$veri, 'durum' => 'aktif']);
            });
        } else {
            $sgp = $mevcut ? tap($mevcut)->update($veri) : SgpModel::create($veri);
        }
        $this->sgpId = $sgp->id;
        $this->arsivRevizyon = false;
        $this->dokumanNo = $sgp->dokuman_no;
        unset($this->kayitlar);

        Notification::make()
            ->title($revizyonArtir ? "SGP Rev.{$sgp->revizyon_no} olarak kaydedildi" : 'Sağlık ve Güvenlik Planı kaydedildi')
            ->success()
            ->send();

        return $sgp;
    }

    /** Arşiv revizyonu kaydedilmeden, saklandığı hâliyle çıktı verir. */
    private function ciktiKaydi(): ?SgpModel
    {
        if ($this->arsivRevizyon && $this->firma) {
            return SgpModel::where('firma_id', $this->firma->id)->find($this->sgpId);
        }

        return $this->kaydet();
    }

    public function pdfIndir()
    {
        $sgp = $this->ciktiKaydi();

        return $sgp ? SaglikGuvenlikPlaniUretici::kayittanPdf($sgp) : null;
    }

    public function wordIndir()
    {
        $sgp = $this->ciktiKaydi();

        return $sgp ? SaglikGuvenlikPlaniUretici::kayittanWord($sgp) : null;
    }

    public function kayitSil(int $id): void
    {
        $sgp = $this->firma ? SgpModel::where('firma_id', $this->firma->id)->find($id) : null;
        if (! $sgp) {
            return;
        }

        $sgp->delete();
        if ($this->sgpId === $id) {
            $this->yeniFormHazirla();
        }
        unset($this->kayitlar);
        Notification::make()->title('SGP kaydı silindi')->success()->send();
    }
}
