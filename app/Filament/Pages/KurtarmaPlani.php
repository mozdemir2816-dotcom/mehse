<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\SinirliErisim;
use App\Models\Calisan;
use App\Models\Firma;
use App\Models\IsIzinFormu as IsIzinFormuModel;
use App\Models\KurtarmaPlani as KurtarmaPlaniModel;
use App\Services\KurtarmaPlaniServisi;
use App\Support\KomutaFirma;
use App\Support\KurtarmaPlaniUretici;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/**
 * İSG Kurtarma Planı Oluşturma (`kurtarma-plani`) — 8 kritik senaryo,
 * 10 dinamik ekip rolü, 28 kurtarma ekipmanı kontrolü, bloklayıcı hazırlık
 * kapısı (Blocking Gate), İş İzin Formu (PTW) entegrasyonu ve PDF / Word / Excel çıktıları.
 */
class KurtarmaPlani extends Page
{
    use SinirliErisim;

    protected string $view = 'filament.pages.kurtarma-plani';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-lifebuoy';

    protected static string|UnitEnum|null $navigationGroup = '2. Plan ve Dokümanlar';

    /** Menüde gizli — Acil Durum (ADEP) sekme şeridinden açılır (App\Support\SayfaAileleri). */
    protected static bool $shouldRegisterNavigation = false;

    protected static ?int $navigationSort = 5;

    protected static ?string $slug = 'kurtarma-plani';

    protected static ?string $title = 'İSG Kurtarma Planı';

    protected static ?string $navigationLabel = 'Kurtarma Planı';

    #[Url(as: 'firma')]
    public ?int $firmaId = null;

    #[Url(as: 'izin')]
    public ?int $isIzinFormuId = null;

    public ?int $duzenlenenPlanId = null;

    public string $aktifSekme = 'senaryo';

    // Plan temel alanları
    public string $senaryoKodu = 'yuksekte_askida_kalma';

    public string $baslik = '';

    public string $calismaAlani = '';

    public string $riskSeviyesi = 'kritik';

    public int $hedefMudahaleDakika = 15;

    public string $fizyolojikEsikNotu = '';

    public ?string $tatbikatTarihi = null;

    public ?string $tatbikatNotlari = null;

    public bool $aktifMi = true;

    /** @var array<int, array{kurum: string, telefon: ?string, mesafe_km: ?string, tahmini_dk: ?string}> */
    public array $disYardimKurumlari = [];

    /** @var array<int, string> */
    public array $yapilmayacaklar = [];

    public string $yeniYasak = '';

    /** @var array<string, array{ad: string, tarih: ?string, onay: bool}> */
    public array $imzaDurumu = [];

    /** @var array<int, array<string, mixed>> */
    public array $ekipSatirlari = [];

    /** @var array<int, array<string, mixed>> */
    public array $ekipmanSatirlari = [];

    public string $eklenecekRolKodu = 'kurtarici';

    public string $eklenecekEkipmanKodu = 'oed_aed_cihazi';

    public function mount(): void
    {
        $baslangicIzinId = $this->isIzinFormuId ?: (request()->integer('izin') ?: null);
        $this->firmaId = $this->firmaId ?: (request()->integer('firma') ?: KomutaFirma::baslangic($this->firmalar));

        if ($baslangicIzinId) {
            $izin = IsIzinFormuModel::find($baslangicIzinId);
            if ($izin) {
                $this->firmaId = (int) $izin->firma_id;
            }
        }

        if ($this->firmaId) {
            $this->updatedFirmaId();
        } else {
            $this->senaryoyuUygula($this->senaryoKodu);
        }

        if ($baslangicIzinId && $this->firma) {
            $this->isIzinFormundanHazirla($baslangicIzinId);
        }
    }

    private function servis(): KurtarmaPlaniServisi
    {
        return app(KurtarmaPlaniServisi::class);
    }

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

    /** @return Collection<int, KurtarmaPlaniModel> */
    #[Computed]
    public function kayitliPlanlar(): Collection
    {
        if (! $this->firma) {
            return collect();
        }

        return KurtarmaPlaniModel::query()
            ->where('firma_id', $this->firma->id)
            ->with(['isIzinFormu:id,izin_no,calisma_alani'])
            ->latest()
            ->get();
    }

    /** @return Collection<int, Calisan> */
    #[Computed]
    public function calisanlar(): Collection
    {
        if (! $this->firma) {
            return collect();
        }

        return Calisan::query()
            ->where('firma_id', $this->firma->id)
            ->where('aktif', true)
            ->orderBy('ad_soyad')
            ->get(['id', 'ad_soyad', 'telefon', 'gorev', 'rol_etiketleri']);
    }

    /** @return Collection<int, IsIzinFormuModel> */
    #[Computed]
    public function isIzinFormlari(): Collection
    {
        if (! $this->firma) {
            return collect();
        }

        return IsIzinFormuModel::query()
            ->where('firma_id', $this->firma->id)
            ->latest()
            ->limit(40)
            ->get(['id', 'izin_no', 'calisma_alani', 'izin_turleri', 'durum']);
    }

    #[Computed]
    public function hazirlikAnalizi(): array
    {
        return $this->servis()->hazirlikAnalizi($this->ekipmanSatirlari, $this->ekipSatirlari);
    }

    #[Computed]
    public function aktifSenaryo(): array
    {
        return $this->servis()->senaryo($this->senaryoKodu) ?? [];
    }

    public function updatedFirmaId(): void
    {
        KomutaFirma::sec($this->firmaId);
        unset($this->firma, $this->kayitliPlanlar, $this->calisanlar, $this->isIzinFormlari);

        $this->yeniPlanHazirla();
    }

    public function yeniPlanHazirla(?string $senaryoKodu = null): void
    {
        $this->duzenlenenPlanId = null;
        $this->isIzinFormuId = null;
        $this->tatbikatTarihi = null;
        $this->tatbikatNotlari = null;
        $this->aktifMi = true;
        $this->disYardimKurumlari = $this->servis()->varsayilanDisYardim();
        $this->imzaDurumu = $this->varsayilanImzalar();
        $this->senaryoyuUygula($senaryoKodu ?: 'yuksekte_askida_kalma');
    }

    public function senaryoSec(string $kod): void
    {
        if (! $this->servis()->senaryo($kod)) {
            return;
        }
        $this->senaryoyuUygula($kod);
    }

    private function senaryoyuUygula(string $kod): void
    {
        $senaryo = $this->servis()->senaryo($kod);
        if (! $senaryo) {
            return;
        }

        $this->senaryoKodu = $kod;
        $this->baslik = $senaryo['ad'].' Kurtarma Planı';
        $this->riskSeviyesi = (string) ($senaryo['risk_seviyesi'] ?? 'kritik');
        $this->hedefMudahaleDakika = (int) ($senaryo['hedef_dakika'] ?? 15);
        $this->fizyolojikEsikNotu = (string) ($senaryo['fizyolojik_esik'] ?? '');
        $this->yapilmayacaklar = array_values((array) ($senaryo['yapilmayacaklar'] ?? []));
        $this->ekipSatirlari = $this->servis()->senaryoIcinVarsayilanEkip($kod);
        $this->ekipmanSatirlari = $this->servis()->senaryoIcinVarsayilanEkipmanlar($kod);

        if ($this->disYardimKurumlari === []) {
            $this->disYardimKurumlari = $this->servis()->varsayilanDisYardim();
        }
        if ($this->imzaDurumu === []) {
            $this->imzaDurumu = $this->varsayilanImzalar();
        }

        unset($this->hazirlikAnalizi, $this->aktifSenaryo);
    }

    public function isIzinFormundanHazirla(int $izinId): void
    {
        $izin = IsIzinFormuModel::query()
            ->where('id', $izinId)
            ->when($this->firmaId, fn ($q) => $q->where('firma_id', $this->firmaId))
            ->first();

        if (! $izin) {
            return;
        }

        $onerilen = $this->servis()->isIzinFormundanSenaryoOner($izin);
        $this->senaryoyuUygula($onerilen);
        $this->isIzinFormuId = $izin->id;
        if (filled($izin->calisma_alani)) {
            $this->calismaAlani = (string) $izin->calisma_alani;
        }
    }

    public function planYukle(int $planId): void
    {
        if (! $this->firma) {
            return;
        }

        $plan = KurtarmaPlaniModel::query()
            ->where('firma_id', $this->firma->id)
            ->with(['ekipUyeleri', 'ekipmanKontrolleri'])
            ->find($planId);

        if (! $plan) {
            Notification::make()->title('Kurtarma planı bulunamadı')->danger()->send();

            return;
        }

        $this->duzenlenenPlanId = $plan->id;
        $this->isIzinFormuId = $plan->is_izin_formu_id;
        $this->senaryoKodu = $plan->senaryo_kodu;
        $this->baslik = $plan->baslik;
        $this->calismaAlani = $plan->calisma_alani;
        $this->riskSeviyesi = $plan->risk_seviyesi;
        $this->hedefMudahaleDakika = (int) $plan->hedef_mudahale_dakika;
        $this->fizyolojikEsikNotu = (string) ($plan->fizyolojik_esik_notu ?? '');
        $this->tatbikatTarihi = $plan->tatbikat_tarihi?->toDateString();
        $this->tatbikatNotlari = $plan->tatbikat_notlari;
        $this->aktifMi = (bool) $plan->aktif_mi;
        $this->disYardimKurumlari = ! empty($plan->dis_yardim_kurumlari)
            ? $plan->dis_yardim_kurumlari
            : $this->servis()->varsayilanDisYardim();
        $this->yapilmayacaklar = array_values((array) ($plan->yapilmayacaklar ?? []));
        $this->imzaDurumu = ! empty($plan->imza_durumu) ? $plan->imza_durumu : $this->varsayilanImzalar();

        $this->ekipSatirlari = $plan->ekipUyeleri->map(fn ($u) => [
            'calisan_id' => $u->calisan_id,
            'rol_kodu' => $u->rol_kodu,
            'rol_adi' => $u->rol_adi,
            'ad_soyad' => $u->ad_soyad,
            'telefon' => $u->telefon ?? '',
            'yetkinlik_notu' => $u->yetkinlik_notu ?? '',
            'yedek_mi' => (bool) $u->yedek_mi,
        ])->values()->all();

        $this->ekipmanSatirlari = $plan->ekipmanKontrolleri->map(fn ($e) => [
            'ekipman_kodu' => $e->ekipman_kodu,
            'ekipman_adi' => $e->ekipman_adi,
            'kategori' => $e->kategori,
            'zorunlu_mu' => (bool) $e->zorunlu_mu,
            'durum' => $e->durum,
            'adet' => (int) $e->adet,
            'son_kontrol_tarihi' => $e->son_kontrol_tarihi?->toDateString(),
            'not' => $e->not ?? '',
        ])->values()->all();

        unset($this->hazirlikAnalizi, $this->aktifSenaryo);
    }

    /** Çalışan seçildiğinde ad_soyad, telefon ve görev otomatik doldurulur. */
    public function updatedEkipSatirlari(mixed $deger, string $anahtar): void
    {
        [$i, $alan] = array_pad(explode('.', $anahtar, 2), 2, null);

        if ($alan !== 'calisan_id' || ! isset($this->ekipSatirlari[$i]) || ! $this->firma) {
            return;
        }

        if (blank($deger)) {
            return;
        }

        $calisan = Calisan::query()
            ->where('firma_id', $this->firma->id)
            ->find((int) $deger);

        if ($calisan) {
            $this->ekipSatirlari[$i]['ad_soyad'] = (string) $calisan->ad_soyad;
            if (filled($calisan->telefon)) {
                $this->ekipSatirlari[$i]['telefon'] = (string) $calisan->telefon;
            }
            if (filled($calisan->gorev) && blank($this->ekipSatirlari[$i]['yetkinlik_notu'] ?? null)) {
                $this->ekipSatirlari[$i]['yetkinlik_notu'] = (string) $calisan->gorev;
            }
        }

        unset($this->hazirlikAnalizi);
    }

    public function updatedEkipmanSatirlari(): void
    {
        unset($this->hazirlikAnalizi);
    }

    public function ekipRoluEkle(): void
    {
        $rol = $this->servis()->roller()[$this->eklenecekRolKodu] ?? null;
        if (! $rol) {
            return;
        }

        $this->ekipSatirlari[] = [
            'calisan_id' => null,
            'rol_kodu' => $this->eklenecekRolKodu,
            'rol_adi' => $rol['ad'],
            'ad_soyad' => '',
            'telefon' => '',
            'yetkinlik_notu' => $rol['onerilen_yetkinlik'] ?? '',
            'yedek_mi' => false,
        ];
        unset($this->hazirlikAnalizi);
    }

    public function ekipRoluSil(int $index): void
    {
        unset($this->ekipSatirlari[$index]);
        $this->ekipSatirlari = array_values($this->ekipSatirlari);
        unset($this->hazirlikAnalizi);
    }

    public function ekipmanEkle(): void
    {
        $e = $this->servis()->ekipmanKatalogu()[$this->eklenecekEkipmanKodu] ?? null;
        if (! $e) {
            return;
        }

        $this->ekipmanSatirlari[] = [
            'ekipman_kodu' => $this->eklenecekEkipmanKodu,
            'ekipman_adi' => $e['ad'],
            'kategori' => $e['kategori'],
            'zorunlu_mu' => true,
            'durum' => 'eksik',
            'adet' => 1,
            'son_kontrol_tarihi' => null,
            'not' => '',
        ];
        unset($this->hazirlikAnalizi);
    }

    public function ekipmanDurumuAyarla(int $index, string $durum): void
    {
        if (! isset($this->ekipmanSatirlari[$index]) || ! in_array($durum, ['var', 'eksik', 'gerekmiyor'], true)) {
            return;
        }

        $this->ekipmanSatirlari[$index]['durum'] = $durum;
        if ($durum === 'var' && blank($this->ekipmanSatirlari[$index]['son_kontrol_tarihi'] ?? null)) {
            $this->ekipmanSatirlari[$index]['son_kontrol_tarihi'] = now()->toDateString();
        }
        unset($this->hazirlikAnalizi);
    }

    public function tumEkipmanlariVarIsaretle(): void
    {
        $bugun = now()->toDateString();
        foreach ($this->ekipmanSatirlari as $i => $e) {
            if (($e['durum'] ?? 'eksik') === 'eksik') {
                $this->ekipmanSatirlari[$i]['durum'] = 'var';
                if (blank($e['son_kontrol_tarihi'] ?? null)) {
                    $this->ekipmanSatirlari[$i]['son_kontrol_tarihi'] = $bugun;
                }
            }
        }
        unset($this->hazirlikAnalizi);
    }

    public function ekipmanSil(int $index): void
    {
        unset($this->ekipmanSatirlari[$index]);
        $this->ekipmanSatirlari = array_values($this->ekipmanSatirlari);
        unset($this->hazirlikAnalizi);
    }

    public function yasakEkle(): void
    {
        $metin = trim($this->yeniYasak);
        if ($metin === '') {
            return;
        }
        $this->yapilmayacaklar[] = $metin;
        $this->yeniYasak = '';
    }

    public function yasakSil(int $index): void
    {
        unset($this->yapilmayacaklar[$index]);
        $this->yapilmayacaklar = array_values($this->yapilmayacaklar);
    }

    public function kaydet(bool $sessiz = false): ?KurtarmaPlaniModel
    {
        if (! $this->firma) {
            Notification::make()->title('Önce bir firma seçin')->danger()->send();

            return null;
        }

        if (blank($this->calismaAlani)) {
            $this->calismaAlani = 'Genel Çalışma Alanı';
        }

        $mevcut = $this->duzenlenenPlanId
            ? KurtarmaPlaniModel::where('firma_id', $this->firma->id)->find($this->duzenlenenPlanId)
            : null;

        $plan = $this->servis()->planOlusturVeyaGuncelle(
            firma: $this->firma,
            planVerisi: [
                'is_izin_formu_id' => $this->isIzinFormuId,
                'baslik' => $this->baslik ?: ($this->aktifSenaryo['ad'] ?? 'İSG Kurtarma Planı'),
                'senaryo_kodu' => $this->senaryoKodu,
                'calisma_alani' => $this->calismaAlani,
                'risk_seviyesi' => $this->riskSeviyesi,
                'hedef_mudahale_dakika' => $this->hedefMudahaleDakika,
                'fizyolojik_esik_notu' => $this->fizyolojikEsikNotu,
                'dis_yardim_kurumlari' => $this->disYardimKurumlari,
                'yapilmayacaklar' => $this->yapilmayacaklar,
                'tatbikat_tarihi' => $this->tatbikatTarihi,
                'tatbikat_notlari' => $this->tatbikatNotlari,
                'imza_durumu' => $this->imzaDurumu,
                'aktif_mi' => $this->aktifMi,
            ],
            ekipSatirlari: $this->ekipSatirlari,
            ekipmanSatirlari: $this->ekipmanSatirlari,
            mevcut: $mevcut,
            olusturanId: Filament::auth()->id(),
        );

        $this->duzenlenenPlanId = $plan->id;
        unset($this->kayitliPlanlar, $this->hazirlikAnalizi);

        if (! $sessiz) {
            $bildirim = Notification::make()
                ->title("Kurtarma planı kaydedildi ({$plan->plan_kodu})")
                ->body($plan->blokluMu() ? $plan->blokMesaji() : 'Tüm zorunlu ekipmanlar hazır — plan uygulanabilir durumda.');

            $plan->blokluMu() ? $bildirim->warning()->send() : $bildirim->success()->send();
        }

        return $plan;
    }

    /** Seçili senaryoya göre örnek çalışma alanı, ekip üyeleri ve hazır ekipman kontrol listesini tek tıkla doldurur. */
    public function ornekVeriDoldur(): void
    {
        if (! $this->firma) {
            Notification::make()->title('Önce bir firma seçin')->warning()->send();

            return;
        }

        $senaryo = $this->aktifSenaryo;
        $this->calismaAlani = match ($this->senaryoKodu) {
            'yuksekte_askida_kalma' => 'A Blok Çatı Bakım Hattı (+12m Kotu)',
            'kapali_alan' => 'Hammadde Silo-2 Menhol İçi',
            'kazi_gocugu' => 'Altyapı Kanal Kazısı (-3,2m)',
            'elektrik_carpmasi' => 'Ana OG/AG Trafo ve Dağıtım Panosu',
            'makineye_sikisma' => 'Pres Atölyesi — Hidrolik Pres #4',
            'kimyasal_bulasma' => 'Asit / Solvent Dozaj ve Depolama Alanı',
            'yanginda_mahsur_kalma' => 'Boya Kabini ve Sıcak İş Bölgesi',
            default => 'Atıksu Havuzu / Pompa Çukuru',
        };

        $ornekIsimler = ['Ahmet Yılmaz', 'Mehmet Demir', 'Ayşe Kaya', 'Mustafa Çelik', 'Fatma Şahin', 'Ali Öztürk'];
        $calisanlar = $this->calisanlar->values();

        foreach ($this->ekipSatirlari as $i => $satir) {
            if (filled($satir['ad_soyad'] ?? null)) {
                continue;
            }
            $c = $calisanlar->get($i);
            if ($c) {
                $this->ekipSatirlari[$i]['calisan_id'] = $c->id;
                $this->ekipSatirlari[$i]['ad_soyad'] = (string) $c->ad_soyad;
                $this->ekipSatirlari[$i]['telefon'] = (string) ($c->telefon ?: '0532 000 00 0'.($i + 1));
            } else {
                $this->ekipSatirlari[$i]['ad_soyad'] = $ornekIsimler[$i % count($ornekIsimler)];
                $this->ekipSatirlari[$i]['telefon'] = '0532 000 00 0'.($i + 1);
            }
        }

        $this->tumEkipmanlariVarIsaretle();
        $this->tatbikatTarihi = $this->tatbikatTarihi ?: now()->toDateString();
        $this->tatbikatNotlari = $this->tatbikatNotlari ?: (($senaryo['ad'] ?? 'Kurtarma').' senaryosu için masa başı ve saha ekipman doğrulaması tamamlandı.');
        unset($this->hazirlikAnalizi);

        Notification::make()
            ->title('Örnek kurtarma planı verileri dolduruldu')
            ->body('Ekip rolleri ve zorunlu ekipman kontrolleri örnek değerlerle hazırlandı.')
            ->info()
            ->send();
    }

    /** Blokajlı Hazırlık Kapısı: zorunlu ekipman eksikse veya lider atanmamışsa onayı engeller. */
    public function planiOnayla(): ?KurtarmaPlaniModel
    {
        $plan = $this->kaydet(sessiz: true);
        if (! $plan) {
            return null;
        }

        try {
            $onayli = $this->servis()->planiOnayla($plan);
        } catch (ValidationException $e) {
            $mesajlar = collect($e->errors())->flatten()->all();
            $this->addError('hazirlik_durumu', implode(' | ', $mesajlar));

            Notification::make()
                ->title('Kurtarma planı onaylanamaz — Hazırlık kapısı bloklu')
                ->body(implode(' · ', $mesajlar))
                ->danger()
                ->persistent()
                ->send();

            return null;
        }

        $this->imzaDurumu = (array) ($onayli->imza_durumu ?? $this->imzaDurumu);
        unset($this->kayitliPlanlar, $this->hazirlikAnalizi);

        Notification::make()
            ->title("Kurtarma planı onaylandı ({$onayli->plan_kodu})")
            ->body('Tüm zorunlu ekipmanlar hazır ve Kurtarma Ekip Lideri atanmış durumda.')
            ->success()
            ->send();

        return $onayli;
    }

    public function planSil(int $planId): void
    {
        if (! $this->firma) {
            return;
        }

        $plan = KurtarmaPlaniModel::where('firma_id', $this->firma->id)->find($planId);
        if (! $plan) {
            return;
        }

        $plan->delete();
        if ($this->duzenlenenPlanId === $planId) {
            $this->yeniPlanHazirla();
        }
        unset($this->kayitliPlanlar);

        Notification::make()->title('Kurtarma planı arşivlendi (silindi)')->success()->send();
    }

    public function pdfIndir(?int $planId = null): ?StreamedResponse
    {
        $plan = $planId ? $this->firmaPlaniniBul($planId) : $this->kaydet(sessiz: true);

        return $plan ? KurtarmaPlaniUretici::pdf($plan) : null;
    }

    public function wordIndir(?int $planId = null): ?StreamedResponse
    {
        $plan = $planId ? $this->firmaPlaniniBul($planId) : $this->kaydet(sessiz: true);

        return $plan ? KurtarmaPlaniUretici::word($plan) : null;
    }

    public function excelIndir(?int $planId = null): ?StreamedResponse
    {
        $plan = $planId ? $this->firmaPlaniniBul($planId) : $this->kaydet(sessiz: true);

        return $plan ? KurtarmaPlaniUretici::excel($plan) : null;
    }

    private function firmaPlaniniBul(int $planId): ?KurtarmaPlaniModel
    {
        if (! $this->firma) {
            return null;
        }

        return KurtarmaPlaniModel::where('firma_id', $this->firma->id)->find($planId);
    }

    private function varsayilanImzalar(): array
    {
        $firma = $this->firma;

        return [
            'lider' => ['rol' => 'Kurtarma Lideri', 'ad' => '', 'tarih' => null, 'onay' => false],
            'kurtarici' => ['rol' => 'Kurtarıcı', 'ad' => '', 'tarih' => null, 'onay' => false],
            'igu' => ['rol' => 'İş Güvenliği Uzmanı', 'ad' => (string) ($firma?->igu?->ad_soyad ?? ''), 'tarih' => null, 'onay' => false],
            'isveren' => ['rol' => 'İşveren / İşveren Vekili', 'ad' => (string) ($firma?->isveren_vekili ?: ($firma?->isveren_ad ?? '')), 'tarih' => null, 'onay' => false],
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('yeniPlan')
                ->label('Yeni Plan')
                ->icon('heroicon-o-plus')
                ->color('gray')
                ->visible(fn () => $this->firma !== null)
                ->action(fn () => $this->yeniPlanHazirla()),

            Action::make('ornekDoldur')
                ->label('Örnek Veri Doldur')
                ->icon('heroicon-o-sparkles')
                ->color('info')
                ->visible(fn () => $this->firma !== null)
                ->action(fn () => $this->ornekVeriDoldur()),

            Action::make('kaydet')
                ->label('Taslak Kaydet')
                ->icon('heroicon-o-check')
                ->color('gray')
                ->visible(fn () => $this->firma !== null)
                ->action(fn () => $this->kaydet()),

            Action::make('onayla')
                ->label('Planı Onayla')
                ->icon('heroicon-o-shield-check')
                ->color('success')
                ->visible(fn () => $this->firma !== null)
                ->action(fn () => $this->planiOnayla()),

            Action::make('pdf')
                ->label('PDF')
                ->icon('heroicon-o-document-arrow-down')
                ->color('gray')
                ->visible(fn () => $this->firma !== null)
                ->action(fn () => $this->pdfIndir()),

            Action::make('word')
                ->label('Word (.docx)')
                ->icon('heroicon-o-document-text')
                ->color('gray')
                ->visible(fn () => $this->firma !== null)
                ->action(fn () => $this->wordIndir()),

            Action::make('excel')
                ->label('Excel')
                ->icon('heroicon-o-table-cells')
                ->color('gray')
                ->visible(fn () => $this->firma !== null)
                ->action(fn () => $this->excelIndir()),
        ];
    }
}
