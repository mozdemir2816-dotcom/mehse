<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\SinirliErisim;
use App\Models\Firma;
use App\Models\IsKazasiRaporu as IsKazasiRaporuModel;
use App\Models\KazaMaliyeti as KazaMaliyetiModel;
use App\Support\KazaMaliyetiHesapMotoru;
use App\Support\KazaMaliyetiUretici;
use App\Support\KomutaFirma;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/**
 * İş Kazası Maliyet Analizi — Buzdağı Modeli (`kaza-maliyeti`).
 *
 * 5510 Sayılı Kanun m.18 SGK geçici iş göremezlik ücret farkı (ayakta 2/3, yatarak 1/2),
 * 13 Doğrudan + 13 Dolaylı maliyet kalemi (Saat → TL çeviricili), Buzdağı çarpanı,
 * Eşdeğer Satış Cirosu, Önleme Yatırımı ROI, mevcut `IsKazasiRaporu` kaydından tek tıkla
 * veri çekme ve PDF / Word / 3 sekmeli Excel çıktıları.
 */
class KazaMaliyeti extends Page
{
    use SinirliErisim;

    protected string $view = 'filament.pages.kaza-maliyeti';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-calculator';

    protected static string|UnitEnum|null $navigationGroup = '5. Tebliğ ve Raporlama';

    /** Menüde gizli — Olay & Kaza Yönetimi sekme şeridinden açılır (App\Support\SayfaAileleri). */
    protected static bool $shouldRegisterNavigation = false;

    protected static ?int $navigationSort = 95;

    protected static ?string $slug = 'kaza-maliyeti';

    protected static ?string $title = 'İş Kazası Maliyet Analizi (Buzdağı)';

    protected static ?string $navigationLabel = 'Kaza Maliyeti (Buzdağı)';

    #[Url(as: 'firma')]
    public ?int $firmaId = null;

    #[Url(as: 'kaza')]
    public ?int $isKazasiRaporuId = null;

    public ?int $duzenlenenId = null;

    public string $aktifSekme = 'dogrudan';

    // Temel alanlar
    public string $baslik = '';

    public ?string $kazaTarihi = null;

    public string $kazazedeAdSoyad = '';

    // 5510 m.18 SGK parametreleri
    public string $tedaviTipi = 'ayakta';

    public int $istirahatGunu = 0;

    public float $gunlukBrutUcret = 1500.0;

    public bool $isverenFarkOduyorMu = true;

    // Saatlik birim ücretler (TL/saat)
    public float $saatlikUcretCalisan = 250.0;

    public float $saatlikUcretIgu = 650.0;

    public float $saatlikUcretYonetici = 900.0;

    // Yönetim karar göstergeleri girdileri
    public float $netKarMarjiYuzde = 10.0;

    public float $onlemeYatirimiTl = 0.0;

    public string $yoneticiOzeti = '';

    /** @var array<string, array{tutar: float|string, not: string}> */
    public array $dogrudanKalemler = [];

    /** @var array<string, array{saat: float|string, tutar: float|string, rol: string, not: string}> */
    public array $dolayliKalemler = [];

    public function hekimMi(): bool
    {
        return (bool) (Filament::auth()->user()?->hekimMi() ?? false);
    }

    public function mount(): void
    {
        $baslangicKazaId = request()->integer('kaza') ?: $this->isKazasiRaporuId;

        if ($firmaId = request()->integer('firma') ?: KomutaFirma::baslangic($this->firmalar)) {
            $this->firmaId = $firmaId;
            $this->updatedFirmaId();
        } else {
            $this->yeniAnalizHazirla();
        }

        if ($baslangicKazaId && $this->firma) {
            $this->kazaRaporundanCek($baslangicKazaId);
        }
    }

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

    /** @return Collection<int, IsKazasiRaporuModel> */
    #[Computed]
    public function kazaRaporlari(): Collection
    {
        if (! $this->firma) {
            return collect();
        }

        return IsKazasiRaporuModel::query()
            ->where('firma_id', $this->firma->id)
            ->orderByDesc('kaza_tarihi')
            ->orderByDesc('id')
            ->limit(40)
            ->get(['id', 'belge_no', 'kaza_tarihi', 'kazazede_ad_soyad', 'kaza_turu', 'kayip_gun_sayisi', 'agirlik_derecesi']);
    }

    /** @return Collection<int, KazaMaliyetiModel> */
    #[Computed]
    public function kayitliAnalizler(): Collection
    {
        if (! $this->firma) {
            return collect();
        }

        return KazaMaliyetiModel::query()
            ->where('firma_id', $this->firma->id)
            ->with('isKazasiRaporu:id,belge_no')
            ->latest('id')
            ->get();
    }

    /** Canlı hesaplama özeti (her değişiklikte anlık güncellenir). */
    #[Computed]
    public function ozet(): array
    {
        return KazaMaliyetiHesapMotoru::hesapla([
            'tedavi_tipi' => $this->tedaviTipi,
            'istirahat_gunu' => $this->istirahatGunu,
            'gunluk_brut_ucret' => $this->gunlukBrutUcret,
            'isveren_fark_oduyor_mu' => $this->isverenFarkOduyorMu,
            'saatlik_ucret_calisan' => $this->saatlikUcretCalisan,
            'saatlik_ucret_igu' => $this->saatlikUcretIgu,
            'saatlik_ucret_yonetici' => $this->saatlikUcretYonetici,
            'net_kar_marji_yuzde' => $this->netKarMarjiYuzde,
            'onleme_yatirimi_tl' => $this->onlemeYatirimiTl,
            'dogrudan_kalemler' => $this->dogrudanKalemler,
            'dolayli_kalemler' => $this->dolayliKalemler,
        ]);
    }

    public function updatedFirmaId(): void
    {
        KomutaFirma::sec($this->firmaId);
        unset($this->firma, $this->kazaRaporlari, $this->kayitliAnalizler);
        $this->yeniAnalizHazirla();
    }

    public function yeniAnalizHazirla(): void
    {
        $this->duzenlenenId = null;
        $this->isKazasiRaporuId = null;
        $this->baslik = $this->firma ? ($this->firma->unvan.' — İş Kazası Maliyet Analizi') : 'İş Kazası Maliyet Analizi';
        $this->kazaTarihi = now()->toDateString();
        $this->kazazedeAdSoyad = '';
        $this->tedaviTipi = 'ayakta';
        $this->istirahatGunu = 0;
        $this->gunlukBrutUcret = 1500.0;
        $this->isverenFarkOduyorMu = true;
        $this->saatlikUcretCalisan = 250.0;
        $this->saatlikUcretIgu = 650.0;
        $this->saatlikUcretYonetici = 900.0;
        $this->netKarMarjiYuzde = 10.0;
        $this->onlemeYatirimiTl = 0.0;
        $this->yoneticiOzeti = '';
        $this->dogrudanKalemler = KazaMaliyetiHesapMotoru::varsayilanDogrudan();
        $this->dolayliKalemler = KazaMaliyetiHesapMotoru::varsayilanDolayli();
        unset($this->ozet);
    }

    /** Mevcut MEHSE `IsKazasiRaporu` kaydından tek tıkla kaza bilgilerini çeker. */
    public function kazaRaporundanCek(int|string|null $raporId): void
    {
        abort_if($this->hekimMi(), 403);

        if (! $this->firma || blank($raporId)) {
            $this->isKazasiRaporuId = null;

            return;
        }

        $rapor = IsKazasiRaporuModel::query()
            ->where('firma_id', $this->firma->id)
            ->find((int) $raporId);

        if (! $rapor) {
            return;
        }

        $this->isKazasiRaporuId = $rapor->id;
        $this->baslik = trim($rapor->belge_no.' — '.$rapor->kazaTuruEtiketi().' Maliyet Analizi');
        $this->kazaTarihi = $rapor->kaza_tarihi?->toDateString() ?? now()->toDateString();
        $this->kazazedeAdSoyad = (string) ($rapor->kazazede_ad_soyad ?? '');
        $this->istirahatGunu = max(0, (int) ($rapor->kayip_gun_sayisi ?? 0));
        $this->tedaviTipi = in_array($rapor->agirlik_derecesi, ['agir', 'uzuv_kaybi', 'olumlu'], true) ? 'yatarak' : 'ayakta';
        if ($this->dogrudanKalemler['kaza_gunu_ucreti']['tutar'] == 0 && $this->gunlukBrutUcret > 0) {
            $this->dogrudanKalemler['kaza_gunu_ucreti']['tutar'] = $this->gunlukBrutUcret;
        }
        unset($this->ozet);

        Notification::make()
            ->title($rapor->belge_no.' kaza raporu bağlandı')
            ->body('Tarih, kazazede ve '.$this->istirahatGunu.' kayıp gün bilgisi 5510 m.18 hesabına aktarıldı.')
            ->success()
            ->send();
    }

    /** Hazır gerçekçi örnek senaryo doldurur ("Örnekle Dene"). */
    public function ornekYukle(string $senaryo): void
    {
        abort_if($this->hekimMi(), 403);

        $ornek = KazaMaliyetiHesapMotoru::ornekSenaryo($senaryo);
        $this->baslik = $ornek['baslik'];
        $this->tedaviTipi = $ornek['tedavi_tipi'];
        $this->istirahatGunu = $ornek['istirahat_gunu'];
        $this->gunlukBrutUcret = (float) $ornek['gunluk_brut_ucret'];
        $this->isverenFarkOduyorMu = (bool) $ornek['isveren_fark_oduyor_mu'];
        $this->saatlikUcretCalisan = (float) $ornek['saatlik_ucret_calisan'];
        $this->saatlikUcretIgu = (float) $ornek['saatlik_ucret_igu'];
        $this->saatlikUcretYonetici = (float) $ornek['saatlik_ucret_yonetici'];
        $this->netKarMarjiYuzde = (float) $ornek['net_kar_marji_yuzde'];
        $this->onlemeYatirimiTl = (float) $ornek['onleme_yatirimi_tl'];
        $this->dogrudanKalemler = $ornek['dogrudan_kalemler'];
        $this->dolayliKalemler = $ornek['dolayli_kalemler'];
        unset($this->ozet);

        Notification::make()->title('Örnek kaza senaryosu yüklendi')->info()->send();
    }

    /** Sektör ortalamasıyla (1:4 Buzdağı) doğrudan toplamı baz alarak dolaylı kalemleri orantılı tahmin eder. */
    public function buzdagiTahminEt(float $carpan = 4.0): void
    {
        abort_if($this->hekimMi(), 403);

        $dogrudanToplam = (float) ($this->ozet['dogrudan_toplam_tl'] ?? 0.0);

        if ($dogrudanToplam <= 0.0) {
            Notification::make()
                ->title('Önce doğrudan maliyet girin')
                ->body('1:4 Buzdağı tahmini için en az bir doğrudan maliyet kalemi veya 5510 m.18 istirahat günü girmelisiniz.')
                ->warning()
                ->send();

            return;
        }

        $this->dolayliKalemler = KazaMaliyetiHesapMotoru::sektorOrtalamasiDolayliDagitim($dogrudanToplam, $carpan);
        $this->aktifSekme = 'dolayli';
        unset($this->ozet);

        $yeniOzet = $this->ozet;

        Notification::make()
            ->title('Sektör ortalamasıyla (1:4 Buzdağı) tahmin uygulandı')
            ->body('Doğrudan '.KazaMaliyetiHesapMotoru::tl($yeniOzet['dogrudan_toplam_tl']).' → Dolaylı '.KazaMaliyetiHesapMotoru::tl($yeniOzet['dolayli_toplam_tl']).' ('.number_format($yeniOzet['buzdagi_carpani'], 2, ',', '.').'×)')
            ->success()
            ->send();
    }

    public function kaydet(): ?KazaMaliyetiModel
    {
        abort_if($this->hekimMi(), 403);

        if (! $this->firma) {
            Notification::make()->title('Önce firma seçin')->danger()->send();

            return null;
        }

        $baslik = trim($this->baslik) ?: ($this->firma->unvan.' — İş Kazası Maliyet Analizi');

        $kayit = $this->duzenlenenId
            ? KazaMaliyetiModel::query()->where('firma_id', $this->firma->id)->findOrFail($this->duzenlenenId)
            : new KazaMaliyetiModel(['firma_id' => $this->firma->id, 'olusturan_id' => Filament::auth()->id()]);

        $kayit->fill([
            'is_kazasi_raporu_id' => $this->isKazasiRaporuId,
            'baslik' => $baslik,
            'kaza_tarihi' => $this->kazaTarihi ?: null,
            'kazazede_ad_soyad' => trim($this->kazazedeAdSoyad) ?: null,
            'tedavi_tipi' => $this->tedaviTipi === 'yatarak' ? 'yatarak' : 'ayakta',
            'istirahat_gunu' => max(0, (int) $this->istirahatGunu),
            'gunluk_brut_ucret' => max(0.0, (float) $this->gunlukBrutUcret),
            'isveren_fark_oduyor_mu' => (bool) $this->isverenFarkOduyorMu,
            'saatlik_ucret_calisan' => max(0.0, (float) $this->saatlikUcretCalisan),
            'saatlik_ucret_igu' => max(0.0, (float) $this->saatlikUcretIgu),
            'saatlik_ucret_yonetici' => max(0.0, (float) $this->saatlikUcretYonetici),
            'net_kar_marji_yuzde' => max(0.1, min(100.0, (float) $this->netKarMarjiYuzde)),
            'onleme_yatirimi_tl' => max(0.0, (float) $this->onlemeYatirimiTl),
            'dogrudan_kalemler' => $this->dogrudanKalemler,
            'dolayli_kalemler' => $this->dolayliKalemler,
            'yonetici_ozeti' => trim($this->yoneticiOzeti) ?: null,
        ])->save();

        $this->duzenlenenId = $kayit->id;
        unset($this->kayitliAnalizler, $this->ozet);

        Notification::make()
            ->title('Kaza maliyet analizi kaydedildi ('.$kayit->analiz_kodu.')')
            ->body('Genel toplam: '.KazaMaliyetiHesapMotoru::tl($kayit->genel_toplam_tl).' · Buzdağı çarpanı: '.number_format($kayit->buzdagi_carpani, 2, ',', '.').'×')
            ->success()
            ->send();

        return $kayit;
    }

    public function analizYukle(int $id): void
    {
        if (! $this->firma) {
            return;
        }

        $kayit = KazaMaliyetiModel::query()
            ->where('firma_id', $this->firma->id)
            ->findOrFail($id);

        $this->duzenlenenId = $kayit->id;
        $this->isKazasiRaporuId = $kayit->is_kazasi_raporu_id;
        $this->baslik = (string) $kayit->baslik;
        $this->kazaTarihi = $kayit->kaza_tarihi?->toDateString();
        $this->kazazedeAdSoyad = (string) ($kayit->kazazede_ad_soyad ?? '');
        $this->tedaviTipi = $kayit->tedavi_tipi ?: 'ayakta';
        $this->istirahatGunu = (int) $kayit->istirahat_gunu;
        $this->gunlukBrutUcret = (float) $kayit->gunluk_brut_ucret;
        $this->isverenFarkOduyorMu = (bool) $kayit->isveren_fark_oduyor_mu;
        $this->saatlikUcretCalisan = (float) $kayit->saatlik_ucret_calisan;
        $this->saatlikUcretIgu = (float) $kayit->saatlik_ucret_igu;
        $this->saatlikUcretYonetici = (float) $kayit->saatlik_ucret_yonetici;
        $this->netKarMarjiYuzde = (float) $kayit->net_kar_marji_yuzde;
        $this->onlemeYatirimiTl = (float) $kayit->onleme_yatirimi_tl;
        $this->yoneticiOzeti = (string) ($kayit->yonetici_ozeti ?? '');
        $this->dogrudanKalemler = array_replace_recursive(KazaMaliyetiHesapMotoru::varsayilanDogrudan(), (array) ($kayit->dogrudan_kalemler ?? []));
        $this->dolayliKalemler = array_replace_recursive(KazaMaliyetiHesapMotoru::varsayilanDolayli(), (array) ($kayit->dolayli_kalemler ?? []));
        unset($this->ozet);
    }

    public function analizSil(int $id): void
    {
        abort_if($this->hekimMi(), 403);

        if (! $this->firma) {
            return;
        }

        $kayit = KazaMaliyetiModel::query()
            ->where('firma_id', $this->firma->id)
            ->findOrFail($id);

        $kod = $kayit->analiz_kodu;
        $kayit->delete();

        if ($this->duzenlenenId === $id) {
            $this->yeniAnalizHazirla();
        }
        unset($this->kayitliAnalizler);

        Notification::make()->title($kod.' silindi')->success()->send();
    }

    private function ciktiModeli(?int $id = null): ?KazaMaliyetiModel
    {
        if (! $this->firma) {
            return null;
        }

        if ($id !== null) {
            return KazaMaliyetiModel::query()->where('firma_id', $this->firma->id)->findOrFail($id);
        }

        if (! $this->hekimMi()) {
            return $this->kaydet();
        }

        return $this->duzenlenenId
            ? KazaMaliyetiModel::query()->where('firma_id', $this->firma->id)->find($this->duzenlenenId)
            : null;
    }

    public function pdfIndir(?int $id = null): ?StreamedResponse
    {
        $m = $this->ciktiModeli($id);

        return $m ? KazaMaliyetiUretici::pdf($m) : null;
    }

    public function wordIndir(?int $id = null): ?StreamedResponse
    {
        $m = $this->ciktiModeli($id);

        return $m ? KazaMaliyetiUretici::word($m) : null;
    }

    public function excelIndir(?int $id = null): ?StreamedResponse
    {
        $m = $this->ciktiModeli($id);

        return $m ? KazaMaliyetiUretici::excel($m) : null;
    }
}
