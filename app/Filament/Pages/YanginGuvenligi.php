<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\SinirliErisim;
use App\Models\Firma;
use App\Models\YanginGuvenligiDegerlendirmesi as YanginModel;
use App\Support\KomutaFirma;
use App\Support\YanginGuvenligiUretici;
use App\Support\YanginYukuHesaplayici;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Yangın Güvenliği Genel Durum Değerlendirmesi — bina kullanımı, kat/kullanıcı
 * yükü, bölümler ve faaliyet/depolama risklerinden bina yangın tehlike sınıfı
 * belirlenir; kütüphaneden tespitler seçilip rapor (PDF) üretilir.
 */
class YanginGuvenligi extends Page
{
    use SinirliErisim;

    protected string $view = 'filament.pages.yangin-guvenligi';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-fire';

    protected static string|UnitEnum|null $navigationGroup = 'Acil Durum & Yangın';

    /** Menüde gizli — Acil Durum & Yangın sekme şeridinden açılır (App\Support\SayfaAileleri). */
    protected static bool $shouldRegisterNavigation = false;

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'yangin-guvenligi';

    protected static ?string $title = 'Yangın Güvenliği Değerlendirmesi';

    protected static ?string $navigationLabel = 'Yangın Güvenliği';

    #[Url(as: 'firma')]
    public ?int $firmaId = null;

    public ?string $incelemeYeri = null;

    public ?string $yapiDurumu = null;

    public ?string $kullanimAciklamasi = null;

    public ?string $kullanimTuru = null;

    public ?string $tabanAlaniM2 = null;

    public ?int $katSayisi = null;

    /** Uzman önerisi: her X m²'ye 1 söndürücü (yönetmelikten sıkıysa raporda ayrıca yazılır). */
    public ?int $yscUzmanM2 = null;

    public ?int $kullaniciYuku = null;

    /** @var array<string, bool> */
    public array $ozelKullanimlar = [];

    /** @var array<int, string> */
    public array $bolumler = [];

    /** @var array<int, string> */
    public array $riskler = [];

    /** @var array<int, array{madde: string, oncelik: string}> */
    public array $tespitler = [];

    public bool $sinifElle = false;

    public ?string $elleSinif = null;

    public ?string $genelNot = null;

    public ?string $degerlendirmeTarihi = null;

    // --- Kalorifik Yangın Yükü Analizi (TS EN 1991-1-2 · JRC 2014, ozel_kullanimlar['yangin_yuku'] içinde saklanır) ---
    /** @var array<int, array<string, mixed>> */
    public array $yanginYukuMahalleri = [];

    public int $aktifMahalIndex = 0;

    public int $whatIfAzaltim = 30;

    public string $yeniKalemTip = 'malzeme'; // malzeme | nesne | ozel

    public string $seciliMalzeme = 'karton';

    public string $seciliNesne = 'ahsap_palet';

    public string $ozelKalemAd = '';

    public float $ozelKalemMjKg = 20.0;

    public float $yeniKalemMiktar = 100.0;

    public string $yeniKalemBirim = 'kg';

    public ?string $yeniKalemAzami = null;

    public function mount(): void
    {
        $this->degerlendirmeTarihi = now()->toDateString();

        if ($firmaId = request()->integer('firma') ?: KomutaFirma::baslangic($this->firmalar)) {
            $this->firmaId = $firmaId;
            $this->updatedFirmaId();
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

    #[Computed]
    public function kayit(): ?YanginModel
    {
        return $this->firma ? YanginModel::firmaIcin($this->firma) : null;
    }

    #[Computed]
    public function kullanimTurleri(): array
    {
        return config('isg.yangin_guvenligi.kullanim_turleri');
    }

    #[Computed]
    public function yapiDurumlari(): array
    {
        return config('isg.yangin_guvenligi.yapi_durumlari');
    }

    #[Computed]
    public function bolumKutuphanesi(): array
    {
        return config('isg.yangin_guvenligi.bolum_kutuphanesi');
    }

    #[Computed]
    public function riskKutuphanesi(): array
    {
        return config('isg.yangin_guvenligi.risk_kutuphanesi');
    }

    #[Computed]
    public function tespitKutuphanesi(): array
    {
        return config('isg.yangin_guvenligi.tespit_kutuphanesi');
    }

    #[Computed]
    public function siniflar(): array
    {
        return config('isg.yangin_guvenligi.tehlike_siniflari');
    }

    /** Anlık hesaplanan tehlike sınıfı (kaydetmeden). */
    #[Computed]
    public function anlikSinif(): string
    {
        $gecici = new YanginModel([
            'kullanim_turu' => $this->kullanimTuru,
            'kullanici_yuku' => $this->kullaniciYuku,
            'riskler' => $this->riskler,
        ]);

        return $this->sinifElle && $this->elleSinif
            ? $this->elleSinif
            : $gecici->hesaplaTehlikeSinifi();
    }

    /** Ekrandaki (kaydedilmemiş) değerlerle kapalı alan, kullanıcı yükü ve söndürücü hesabı (BYKHY Md.32, 99). */
    #[Computed]
    public function hesap(): array
    {
        $gecici = new YanginModel([
            'kullanim_turu' => $this->kullanimTuru,
            'taban_alani_m2' => is_numeric($this->tabanAlaniM2) ? $this->tabanAlaniM2 : null,
            'kat_sayisi' => $this->katSayisi,
            'ysc_uzman_m2' => $this->yscUzmanM2,
            'kullanici_yuku' => $this->kullaniciYuku,
            'bolumler' => $this->bolumler,
            'riskler' => $this->riskler,
            'ozel_kullanimlar' => $this->ozelKullanimlar,
        ]);
        $gecici->belirlenen_tehlike_sinifi = $this->anlikSinif;
        $gecici->setRelation('firma', $this->firma);

        return ['alan' => $gecici->toplamAlan(), 'yuk' => $gecici->kullaniciYukuHesabi(), 'ysc' => $gecici->yscHesabi()];
    }

    public function updatedFirmaId(): void
    {
        KomutaFirma::sec($this->firmaId);
        unset($this->firma, $this->kayit);

        $k = $this->kayit();
        $this->incelemeYeri = $k?->inceleme_yeri;
        $this->yapiDurumu = $k?->yapi_durumu;
        $this->kullanimAciklamasi = $k?->kullanim_aciklamasi;
        $this->kullanimTuru = $k?->kullanim_turu;
        $this->tabanAlaniM2 = $k?->taban_alani_m2 ? (string) $k->taban_alani_m2 : null;
        $this->katSayisi = $k?->kat_sayisi;
        $this->yscUzmanM2 = $k?->ysc_uzman_m2;
        $this->kullaniciYuku = $k?->kullanici_yuku;
        $this->ozelKullanimlar = collect($k?->ozel_kullanimlar ?? [])
            ->only(['kapali_otopark', 'bodrum', 'konaklama', 'toplanti', 'kazan_dairesi'])
            ->map(fn ($v) => (bool) $v)
            ->all();
        $this->yanginYukuMahalleri = $k?->yanginYukuMahalleri() ?? [];
        $this->aktifMahalIndex = 0;
        $this->bolumler = $k?->bolumler ?? [];
        $this->riskler = $k?->riskler ?? [];
        $this->tespitler = $k?->tespitler ?? [];
        $this->sinifElle = (bool) ($k?->sinif_elle);
        $this->elleSinif = $k?->sinif_elle ? $k->belirlenen_tehlike_sinifi : null;
        $this->genelNot = $k?->genel_not;
        $this->degerlendirmeTarihi = $k?->degerlendirme_tarihi?->toDateString() ?? now()->toDateString();
    }

    public function tespitEkle(int $index): void
    {
        $madde = $this->tespitKutuphanesi[$index] ?? null;

        if (! $madde) {
            return;
        }

        if (collect($this->tespitler)->contains(fn ($t) => $t['madde'] === $madde['madde'])) {
            return;
        }

        $this->tespitler[] = $madde;
    }

    public function tespitSil(int $index): void
    {
        unset($this->tespitler[$index]);
        $this->tespitler = array_values($this->tespitler);
    }

    /** Tespit önceliği Orta ⇄ Yüksek (02.11.2026). Kaydet ile kalıcı olur. */
    public function oncelikDegistir(int $index): void
    {
        if (isset($this->tespitler[$index])) {
            $this->tespitler[$index]['oncelik'] = ($this->tespitler[$index]['oncelik'] ?? 'orta') === 'yuksek' ? 'orta' : 'yuksek';
        }
    }

    public function serbestTespitEkle(string $metin): void
    {
        if (trim($metin) === '') {
            return;
        }

        $this->tespitler[] = ['madde' => trim($metin), 'oncelik' => 'orta'];
    }

    // ---------- KALORİFİK YANGIN YÜKÜ ANALİZİ (TS EN 1991-1-2 · JRC 2014) ----------

    #[Computed]
    public function yanginYukuAnalizi(): array
    {
        return YanginYukuHesaplayici::tumAnaliz($this->yanginYukuMahalleri);
    }

    #[Computed]
    public function aktifMahalAnalizi(): ?array
    {
        return $this->yanginYukuAnalizi['mahaller'][$this->aktifMahalIndex] ?? null;
    }

    #[Computed]
    public function whatIfSonuc(): ?array
    {
        return $this->aktifMahalAnalizi
            ? YanginYukuHesaplayici::whatIfHesapla($this->aktifMahalAnalizi, $this->whatIfAzaltim)
            : null;
    }

    #[Computed]
    public function yanginYukuMalzemeleri(): array
    {
        return YanginYukuHesaplayici::malzemeler();
    }

    #[Computed]
    public function yanginYukuNesneleri(): array
    {
        return YanginYukuHesaplayici::hazirNesneler();
    }

    #[Computed]
    public function yanginYukuMekanTurleri(): array
    {
        return YanginYukuHesaplayici::mekanTurleri();
    }

    #[Computed]
    public function jrcReferanslari(): array
    {
        return YanginYukuHesaplayici::jrcReferanslari();
    }

    public function mahalEkle(?string $ad = null, string $mekanTuru = 'depo', float $alanM2 = 100.0, string $kat = 'Zemin Kat'): void
    {
        $no = count($this->yanginYukuMahalleri) + 1;
        $this->yanginYukuMahalleri[] = [
            'ad' => filled($ad) ? trim($ad) : "Mahal / Kompartıman #{$no}",
            'mekan_turu' => isset(YanginYukuHesaplayici::mekanTurleri()[$mekanTuru]) ? $mekanTuru : 'depo',
            'kat' => $kat,
            'alan_m2' => max(1.0, $alanM2),
            'kalemler' => [],
        ];
        $this->aktifMahalIndex = count($this->yanginYukuMahalleri) - 1;
    }

    public function mahalSil(int $index): void
    {
        unset($this->yanginYukuMahalleri[$index]);
        $this->yanginYukuMahalleri = array_values($this->yanginYukuMahalleri);
        $this->aktifMahalIndex = max(0, min($this->aktifMahalIndex, count($this->yanginYukuMahalleri) - 1));
    }

    public function ornekYanginYukuYukle(): void
    {
        $this->yanginYukuMahalleri = YanginYukuHesaplayici::ornekSenaryo();
        $this->aktifMahalIndex = 0;
        Notification::make()->title('3 mahalli örnek yangın yükü senaryosu yüklendi')->success()->send();
    }

    public function hazirNesneEkle(string $nesneKod, float $miktar = 10.0): void
    {
        if (! isset($this->yanginYukuMahalleri[$this->aktifMahalIndex])) {
            $this->mahalEkle('Ana Mahal', 'depo', max(50.0, (float) ($this->tabanAlaniM2 ?: 100)));
        }

        $nesne = YanginYukuHesaplayici::hazirNesneler()[$nesneKod] ?? null;
        if (! $nesne) {
            return;
        }

        $this->yanginYukuMahalleri[$this->aktifMahalIndex]['kalemler'][] = [
            'ad' => $nesne['ad'],
            'grup' => $nesne['grup'],
            'miktar' => max(0.1, $miktar),
            'azami_miktar' => null,
            'birim' => $nesne['birim'],
            'birim_kutle' => $nesne['birim_kutle'],
            'mj_kg' => $nesne['mj_kg'],
        ];
    }

    public function malzemeEkle(): void
    {
        if (! isset($this->yanginYukuMahalleri[$this->aktifMahalIndex])) {
            $this->mahalEkle('Ana Mahal', 'depo', max(50.0, (float) ($this->tabanAlaniM2 ?: 100)));
        }

        $miktar = max(0.1, (float) $this->yeniKalemMiktar);
        $azami = filled($this->yeniKalemAzami) && is_numeric($this->yeniKalemAzami) ? (float) $this->yeniKalemAzami : null;

        if ($this->yeniKalemTip === 'nesne') {
            $n = YanginYukuHesaplayici::hazirNesneler()[$this->seciliNesne] ?? null;
            if (! $n) {
                return;
            }
            $kalem = [
                'ad' => $n['ad'],
                'grup' => $n['grup'],
                'miktar' => $miktar,
                'azami_miktar' => $azami,
                'birim' => $n['birim'],
                'birim_kutle' => $n['birim_kutle'],
                'mj_kg' => $n['mj_kg'],
            ];
        } elseif ($this->yeniKalemTip === 'ozel') {
            $ad = trim($this->ozelKalemAd);
            if ($ad === '') {
                Notification::make()->title('Özel malzeme adını girin')->warning()->send();

                return;
            }
            $kalem = [
                'ad' => $ad,
                'grup' => 'Özel',
                'miktar' => $miktar,
                'azami_miktar' => $azami,
                'birim' => in_array($this->yeniKalemBirim, ['kg', 'g', 'ton', 'adet', 'litre'], true) ? $this->yeniKalemBirim : 'kg',
                'birim_kutle' => 1.0,
                'mj_kg' => max(1.0, (float) $this->ozelKalemMjKg),
            ];
            $this->ozelKalemAd = '';
        } else {
            $m = YanginYukuHesaplayici::malzemeler()[$this->seciliMalzeme] ?? null;
            if (! $m) {
                return;
            }
            $kalem = [
                'ad' => $m['ad'],
                'grup' => $m['grup'],
                'miktar' => $miktar,
                'azami_miktar' => $azami,
                'birim' => $m['birim'],
                'birim_kutle' => $m['birim_kutle'],
                'mj_kg' => $m['mj_kg'],
            ];
        }

        $this->yanginYukuMahalleri[$this->aktifMahalIndex]['kalemler'][] = $kalem;
        $this->yeniKalemAzami = null;
    }

    public function kalemSil(int $mahalIdx, int $kalemIdx): void
    {
        if (isset($this->yanginYukuMahalleri[$mahalIdx]['kalemler'][$kalemIdx])) {
            unset($this->yanginYukuMahalleri[$mahalIdx]['kalemler'][$kalemIdx]);
            $this->yanginYukuMahalleri[$mahalIdx]['kalemler'] = array_values($this->yanginYukuMahalleri[$mahalIdx]['kalemler']);
        }
    }

    /** Firmanın Kimyasal Envanterindeki yanıcı/parlayıcı ürünleri aktif mahalle aktarır. */
    public function kimyasallardanYaniciCek(): void
    {
        if (! $this->firma) {
            return;
        }

        $kalemler = YanginYukuHesaplayici::firmaKimyasallarindanCek($this->firma);
        if ($kalemler === []) {
            Notification::make()->title('Kimyasal envanterde yanıcı/parlayıcı madde bulunamadı')->warning()->send();

            return;
        }

        if (! isset($this->yanginYukuMahalleri[$this->aktifMahalIndex])) {
            $this->mahalEkle('Kimyasal Depo', 'kimyasal', max(30.0, (float) ($this->tabanAlaniM2 ?: 60)));
        }

        foreach ($kalemler as $k) {
            $this->yanginYukuMahalleri[$this->aktifMahalIndex]['kalemler'][] = $k;
        }

        Notification::make()
            ->title(count($kalemler).' yanıcı kimyasal madde eklendi')
            ->body('Miktar ve birim değerlerini gerçek stok durumuna göre güncelleyebilirsiniz.')
            ->success()
            ->send();
    }

    /** Hesaplanan yangın yükü önerilerini tek tıkla 4. Tespit ve Öneriler listesine (ve DÖF'e) aktarır. */
    public function yanginYukuOnerileriniTespiteEkle(): void
    {
        $oneriler = $this->yanginYukuAnalizi['oneriler'] ?? [];
        if ($oneriler === []) {
            Notification::make()->title('Eklenecek otomatik yangın yükü önerisi yok')->warning()->send();

            return;
        }

        $eklenen = 0;
        foreach ($oneriler as $o) {
            $var = collect($this->tespitler)->contains(fn ($t) => ($t['madde'] ?? '') === $o['madde']);
            if (! $var) {
                $this->tespitler[] = ['madde' => $o['madde'], 'oncelik' => $o['oncelik']];
                $eklenen++;
            }
        }

        Notification::make()
            ->title($eklenen > 0 ? "{$eklenen} yangın yükü önerisi tespitlere eklendi" : 'Öneriler zaten tespit listesinde mevcut')
            ->success()
            ->send();
    }

    /** Yangın yükü analizini çok sekmeli Excel (.xlsx) olarak indirir. */
    public function yanginYukuExcelIndir()
    {
        if (! $this->firma) {
            return null;
        }
        $this->kaydet(sessiz: true);

        return YanginGuvenligiUretici::yanginYukuExcel($this->kayit());
    }

    public function kaydet(bool $sessiz = false): void
    {
        $k = $this->kayit();

        if (! $k) {
            Notification::make()->title('Önce bir firma seçin')->danger()->send();

            return;
        }

        $ozelKayit = collect($this->ozelKullanimlar)
            ->only(['kapali_otopark', 'bodrum', 'konaklama', 'toplanti', 'kazan_dairesi'])
            ->map(fn ($v) => (bool) $v)
            ->all();
        if ($this->yanginYukuMahalleri !== []) {
            $ozelKayit['yangin_yuku'] = array_values($this->yanginYukuMahalleri);
        }

        $k->fill([
            'inceleme_yeri' => $this->incelemeYeri,
            'yapi_durumu' => $this->yapiDurumu,
            'kullanim_aciklamasi' => $this->kullanimAciklamasi,
            'kullanim_turu' => $this->kullanimTuru,
            'taban_alani_m2' => $this->tabanAlaniM2 ?: null,
            'kat_sayisi' => $this->katSayisi,
            'ysc_uzman_m2' => $this->yscUzmanM2 ?: null,
            'kullanici_yuku' => $this->kullaniciYuku,
            'ozel_kullanimlar' => $ozelKayit,
            'bolumler' => array_values($this->bolumler),
            'riskler' => array_values($this->riskler),
            'tespitler' => $this->tespitler,
            'sinif_elle' => $this->sinifElle,
            'genel_not' => $this->genelNot,
            'degerlendirme_tarihi' => $this->degerlendirmeTarihi,
        ]);

        if ($this->sinifElle && $this->elleSinif) {
            $k->belirlenen_tehlike_sinifi = $this->elleSinif;
        }

        $k->save();

        unset($this->kayit);

        if (! $sessiz) {
            Notification::make()->title('Yangın güvenliği değerlendirmesi kaydedildi')->success()->send();
        }
    }

    /** Yangın güvenliği tespitlerini DÖF Oluştur modülüne aktarır. */
    public function dofeAktar()
    {
        if (! $this->firma || ! $this->tespitler) {
            Notification::make()->title('Aktarılacak yangın güvenliği tespiti yok')->warning()->send();

            return null;
        }

        $this->kaydet(sessiz: true);

        $sorumlu = $this->firma->isveren_vekili ?: $this->firma->isveren_ad;
        $maddeler = collect($this->tespitler)
            ->filter(fn (array $t) => filled(trim((string) ($t['madde'] ?? ''))))
            ->map(fn (array $t) => [
                'tespit' => '[Yangın Güvenliği] '.trim((string) $t['madde']),
                'oncelik' => ($t['oncelik'] ?? 'orta') === 'yuksek' ? 'yuksek' : 'orta',
                'oneri' => 'Binaların Yangından Korunması Hakkında Yönetmelik hükümlerine uygun olarak eksiklik giderilmelidir.',
                'sorumlu' => $sorumlu,
                'termin' => now()->addDays(15)->toDateString(),
                'durum' => 'acik',
            ])
            ->values()
            ->all();

        session(['dof_aktarim' => [
            'firma_id' => $this->firma->id,
            'kaynak' => 'Yangın Güvenliği Değerlendirmesi',
            'maddeler' => $maddeler,
        ]]);

        return $this->redirect(DofOlustur::getUrl(['firma' => $this->firma->id]));
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('kaydet')
                ->label('Kaydet')
                ->icon('heroicon-o-check')
                ->visible(fn () => $this->firma !== null)
                ->action(fn () => $this->kaydet()),

            Action::make('dofeAktar')
                ->label("Tespitleri DÖF'e Aktar")
                ->icon('heroicon-o-arrow-right-circle')
                ->color('warning')
                ->visible(fn () => $this->firma !== null && filled($this->tespitler))
                ->action(fn () => $this->dofeAktar()),

            Action::make('pdf')
                ->label('Değerlendirme Raporu (PDF)')
                ->icon('heroicon-o-document-arrow-down')
                ->color('gray')
                ->visible(fn () => $this->firma !== null)
                ->action(function () {
                    $this->kaydet(sessiz: true);

                    return YanginGuvenligiUretici::pdf($this->kayit());
                }),
        ];
    }
}
