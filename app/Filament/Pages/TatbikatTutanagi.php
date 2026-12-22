<?php

namespace App\Filament\Pages;

use App\Models\AcilDurumPlani as AcilDurumPlaniModel;
use App\Models\Firma;
use App\Models\TatbikatTutanagi as TatbikatTutanagiModel;
use App\Models\YillikPlan as YillikPlanModel;
use App\Filament\Support\ImzaSecenegi;
use App\Support\TatbikatDofAktarici;
use App\Support\TatbikatPeriyodu;
use App\Support\TatbikatTutanagiUretici;
use App\Support\YillikPlanGerceklesme;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use UnitEnum;

use App\Filament\Concerns\SinirliErisim;
/**
 * Tatbikat Tutanağı — isgpratik 61-65.jpg. Senaryo seçimi otomatik metin
 * doldurur; görev alan ekipler + değerlendirme kontrol listesi + DÖF
 * önerileri + katılımcılar ile tam tutanak PDF üretir.
 */
class TatbikatTutanagi extends Page
{
    use \App\Filament\Concerns\SinirliErisim;

    use WithFileUploads;

    protected string $view = 'filament.pages.tatbikat-tutanagi';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-fire';

    protected static string|UnitEnum|null $navigationGroup = 'Acil Durum & Yangın';

    /** Menüde gizli — Acil Durum & Yangın sekme şeridinden açılır (App\Support\SayfaAileleri). */
    protected static bool $shouldRegisterNavigation = false;

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'tatbikat';

    protected static ?string $title = 'Tatbikat Tutanağı';

    protected static ?string $navigationLabel = 'Tatbikat Tutanağı';

    #[Url(as: 'firma')]
    public ?int $firmaId = null;

    /** Kayıtta saklanan biçim: tek anahtar veya virgülle ayrılmış (bileşik) anahtarlar. */
    public ?string $senaryoAnahtari = null;

    /** @var array<int, string> Çoklu / bileşik tatbikat için seçilen senaryolar (tetikleme sırasında). */
    public array $secilenSenaryolar = [];

    /** Son otomatik önerilen hedef tahliye süresi — uzman değiştirmediyse seçim değişince yenilenir. */
    public ?int $otomatikHedef = null;

    public ?string $senaryoMetni = null;

    public ?string $tatbikatTarihi = null;

    public ?string $tatbikatYeri = null;

    /** Düzenlenen kayıt (null = yeni). */
    public ?int $duzenlenenId = null;

    public string $durum = 'yapildi';

    public ?string $toplanmaAlani = null;

    public ?int $katilimciSayisi = null;

    // --- Kayıt listesi (tüm işyerleri) ---
    public ?string $listeArama = null;

    public ?string $listeDurum = null;

    public ?string $baslamaSaati = null;

    public ?string $bitisSaati = null;

    public ?int $tahliyeDk = null;

    /** Planlanan (hedef) tahliye süresi, dk — senaryo seçilince önerilen değer gelir. */
    public ?int $hedefTahliyeDk = null;

    /** Son otomatik üretilen senaryo metni — uzman elle değiştirmediyse yer/toplanma değişince yenilenir. */
    public ?string $otomatikMetin = null;

    public bool $haberliTatbikat = true;

    public bool $yillikPlanDahilinde = true;

    public ?string $isverenVekili = null;

    public ?string $isGuvenligiUzmani = null;

    public ?string $tatbikatKoordinatoru = null;

    public bool $isyeriHekimiImzasi = false;

    public ?string $canliImza = null;

    public ?string $belgeTarihi = null;

    // Ekipler
    public ?string $yeniEkipAd = null;

    public ?string $yeniEkipTipi = null;

    /** @var array<int, array{ad_soyad: string, ekip: ?string}> */
    public array $ekipler = [];

    // Değerlendirmeler
    /** @var array<int, array{soru: string, cevap: ?string}> */
    public array $degerlendirmeler = [];

    public ?string $yeniOzelSoru = null;

    public ?string $gozlem = null;

    // Eksiklikler
    public ?string $yeniEksiklik = null;

    /** @var array<int, string> */
    public array $eksiklikler = [];

    // DÖF önerileri
    public ?string $yeniDofFaaliyet = null;

    public ?string $yeniDofSorumlu = null;

    public ?string $yeniDofTarih = null;

    /** @var array<int, array{faaliyet: string, sorumlu: ?string, tarih: ?string}> */
    public array $dofOnerileri = [];

    // Katılımcılar
    public ?string $yeniKatilimciAd = null;

    public ?string $yeniKatilimciTc = null;

    public ?string $yeniKatilimciGorev = null;

    /** @var array<int, array{ad_soyad: string, tc: ?string, gorev: ?string}> */
    public array $katilimcilar = [];

    // Fotoğraflar
    /** @var array<int, TemporaryUploadedFile> */
    public array $yeniFotograflar = [];

    /** Düzenlenen kayıtta diskte bulunan mevcut fotoğraflar: [['yol' => string, 'aciklama' => string]]. */
    public array $mevcutFotograflar = [];

    /** Aktif sekme: 'form' | 'kayitlar' */
    public string $aktifSekme = 'form';

    /** Çalışan seçim açılır kutuları (300 buton patlamasını önler). */
    public ?int $seciliEkipCalisanId = null;

    public string $seciliEkipTipi = 'Söndürme Ekibi';

    public ?int $seciliKatilimciCalisanId = null;

    public function mount(): void
    {
        $this->tatbikatTarihi = now()->toDateString();
        $this->belgeTarihi = now()->toDateString();
        $this->degerlendirmeler = collect(config('isg.tatbikat.degerlendirme_sorulari'))
            ->map(fn ($s) => ['soru' => $s, 'cevap' => null])
            ->all();

        if ($firmaId = request()->integer('firma') ?: \App\Support\KomutaFirma::baslangic($this->firmalar)) {
            $this->firmaId = $firmaId;
            $this->yetkilileriDoldur();
        }

        // Firma sayfasındaki "Tatbikatlar" sekmesinden ?duzenle=ID ile gelinir.
        if ($duzenle = request()->integer('duzenle')) {
            $this->duzenle($duzenle);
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

    #[Computed]
    public function calisanlar(): Collection
    {
        return $this->firma?->calisanlar()->orderBy('ad_soyad')->get() ?? collect();
    }

    #[Computed]
    public function senaryolar(): array
    {
        return config('isg.tatbikat.senaryolar');
    }

    #[Computed]
    public function ekipSecenekleri(): array
    {
        return config('isg.tatbikat.ekip_secenekleri');
    }

    #[Computed]
    public function degerlendirmeSecenekleri(): array
    {
        return config('isg.tatbikat.degerlendirme_secenekleri');
    }

    /** @return Collection<int, TatbikatTutanagiModel> */
    #[Computed]
    public function gecmisTutanaklar(): Collection
    {
        return $this->firma?->tatbikatTutanaklari()->latest()->get() ?? collect();
    }

    /**
     * Tatbikat kayıtları — firma seçiliyse o firma, değilse tüm firmalar.
     *
     * @return Collection<int, TatbikatTutanagiModel>
     */
    #[Computed]
    public function kayitlar(): Collection
    {
        $aranan = mb_strtolower(trim((string) $this->listeArama));

        return TatbikatTutanagiModel::query()
            ->whereIn('firma_id', array_keys($this->firmalar))
            ->when($this->firmaId, fn ($q) => $q->where('firma_id', $this->firmaId))
            ->with('firma')
            ->orderByDesc('tatbikat_tarihi')
            ->latest('id')
            ->get()
            ->filter(fn (TatbikatTutanagiModel $t) => ! $this->listeDurum
                || ($this->listeDurum === 'gecikmis' ? $t->gecikmisMi() : $t->durum === $this->listeDurum))
            ->filter(fn (TatbikatTutanagiModel $t) => $aranan === '' || str_contains(
                mb_strtolower(implode(' ', [$t->senaryoEtiketi(), $t->tatbikat_koordinatoru, $t->senaryo_metni, $t->tatbikat_yeri, $t->firma?->unvan])),
                $aranan,
            ))
            ->values();
    }

    /** @return array{toplam: int, planlandi: int, yapildi: int, takip: int, gecikmis: int} */
    #[Computed]
    public function ozet(): array
    {
        $hepsi = TatbikatTutanagiModel::query()
            ->whereIn('firma_id', array_keys($this->firmalar))
            ->when($this->firmaId, fn ($q) => $q->where('firma_id', $this->firmaId))
            ->get();

        return [
            'toplam' => $hepsi->count(),
            'planlandi' => $hepsi->where('durum', 'planlandi')->count(),
            'yapildi' => $hepsi->where('durum', 'yapildi')->count(),
            'takip' => $hepsi->where('durum', 'takip')->count(),
            'gecikmis' => $hepsi->filter->gecikmisMi()->count(),
        ];
    }

    #[Computed]
    public function durumlar(): array
    {
        return config('isg.tatbikat.durumlar');
    }

    public function updatedFirmaId(): void
    {
        \App\Support\KomutaFirma::sec($this->firmaId);
        unset($this->firma, $this->calisanlar, $this->gecmisTutanaklar, $this->kayitlar, $this->ozet);
        $this->duzenlenenId = null;
        $this->isverenVekili = $this->isGuvenligiUzmani = null;
        $this->yetkilileriDoldur();
    }

    /** İmza bloğu adları firmada tanımlı işveren / vekil ve atanmış İGU'dan önden gelir (düzenlenebilir). */
    private function yetkilileriDoldur(): void
    {
        $firma = $this->firma;
        if (! $firma) {
            return;
        }

        $this->isverenVekili ??= ($firma->isveren_ad ?: $firma->isveren_vekili) ?: null;
        $this->isGuvenligiUzmani ??= ($firma->igu?->ad_soyad ?: $firma->user?->name) ?: null;
    }

    public function updatedListeArama(): void
    {
        unset($this->kayitlar);
    }

    public function updatedListeDurum(): void
    {
        unset($this->kayitlar);
    }

    private function kayit(int $id): TatbikatTutanagiModel
    {
        return TatbikatTutanagiModel::query()->whereIn('firma_id', array_keys($this->firmalar))->findOrFail($id);
    }

    /** Kaydı forma yükler; "Kaydet" / "PDF İndir" artık bu kaydı günceller. */
    public function duzenle(int $id, ?string $yeniDurum = null): void
    {
        $t = $this->kayit($id);

        $this->firmaId = $t->firma_id;
        unset($this->firma, $this->calisanlar, $this->gecmisTutanaklar);

        $this->duzenlenenId = $t->id;
        $this->durum = $yeniDurum ?? ($t->durum ?: 'yapildi');
        $this->senaryoAnahtari = $t->senaryo_anahtari;
        $this->secilenSenaryolar = $t->bilesenler();
        $this->senaryoMetni = $t->senaryo_metni;
        $this->tatbikatTarihi = $t->tatbikat_tarihi?->toDateString();
        $this->tatbikatYeri = $t->tatbikat_yeri;
        $this->toplanmaAlani = $t->toplanma_alani;
        $this->baslamaSaati = $t->baslama_saati;
        $this->bitisSaati = $t->bitis_saati;
        $this->tahliyeDk = $t->tahliye_dk;
        $this->hedefTahliyeDk = $t->hedef_tahliye_dk;
        $this->katilimciSayisi = $t->katilimci_sayisi;
        $this->haberliTatbikat = (bool) $t->haberli_tatbikat;
        $this->yillikPlanDahilinde = (bool) $t->yillik_plan_dahilinde;
        $this->isverenVekili = $t->isveren_vekili;
        $this->isGuvenligiUzmani = $t->is_guvenligi_uzmani;
        $this->tatbikatKoordinatoru = $t->tatbikat_koordinatoru;
        $this->isyeriHekimiImzasi = (bool) $t->isyeri_hekimi_imzasi;
        $this->belgeTarihi = $t->belge_tarihi?->toDateString();
        $this->ekipler = $t->ekipler ?? [];
        $this->degerlendirmeler = $t->degerlendirmeler ?: collect(config('isg.tatbikat.degerlendirme_sorulari'))
            ->map(fn ($s) => ['soru' => $s, 'cevap' => null])->all();
        $this->gozlem = $t->gozlem;
        $this->eksiklikler = $t->eksiklikler ?? [];
        $this->dofOnerileri = $t->dof_onerileri ?? [];
        $this->katilimcilar = $t->katilimcilar ?? [];
        $this->mevcutFotograflar = collect($t->fotograflar ?? [])
            ->map(function ($f) {
                $yol = TatbikatTutanagiModel::fotoYolu($f);

                return $yol ? ['yol' => $yol, 'aciklama' => TatbikatTutanagiModel::fotoAciklama($f)] : null;
            })
            ->filter()
            ->values()
            ->all();
        $this->yeniFotograflar = [];
        $this->aktifSekme = 'form';

        Notification::make()->title($t->senaryoEtiketi().' düzenleniyor')->body('Değişiklikleri yapıp Kaydet / PDF İndir ile güncelleyin.')->info()->send();
    }

    /** @return array<string, mixed> */
    #[Computed]
    public function periyotOzeti(): array
    {
        return TatbikatPeriyodu::firmaOzeti($this->firma);
    }

    /** Bir sonraki yasal dönem (Maden 6 ay / Normal 12 ay) için planlı tatbikat formu açar. */
    public function sonrakiDonemiPlanla(): void
    {
        $firma = $this->firma;
        if (! $firma) {
            return;
        }

        $periyot = TatbikatPeriyodu::firmaOzeti($firma);
        $hedefTarih = $periyot['sonraki_tatbikat']
            ? ($periyot['sonraki_tatbikat']->lt(today()) ? today()->addDays(14) : $periyot['sonraki_tatbikat'])
            : today()->addDays(14);

        $this->yeniKayit();
        $this->durum = 'planlandi';
        $this->tatbikatTarihi = $hedefTarih->toDateString();
        $this->aktifSekme = 'form';

        Notification::make()
            ->title('Sonraki dönem tatbikatı planlama modunda açıldı')
            ->body('Planlanan tarih: '.$hedefTarih->format('d.m.Y').' ('.$periyot['periyot_etiketi'].')')
            ->info()
            ->send();
    }

    public function mevcutFotografSil(int $index): void
    {
        if (! isset($this->mevcutFotograflar[$index])) {
            return;
        }
        unset($this->mevcutFotograflar[$index]);
        $this->mevcutFotograflar = array_values($this->mevcutFotograflar);
    }

    public function mevcutFotografAciklama(int $index, string $aciklama): void
    {
        if (! isset($this->mevcutFotograflar[$index])) {
            return;
        }
        $this->mevcutFotograflar[$index]['aciklama'] = trim($aciklama);
    }

    public function seciliCalisaniEkibeEkle(): void
    {
        if (! $this->seciliEkipCalisanId) {
            return;
        }
        $this->ekipHizliEkle($this->seciliEkipCalisanId, $this->seciliEkipTipi ?: 'Söndürme Ekibi');
        $this->seciliEkipCalisanId = null;
    }

    public function seciliCalisaniKatilimciEkle(): void
    {
        if (! $this->seciliKatilimciCalisanId) {
            return;
        }
        $this->katilimciHizliEkle($this->seciliKatilimciCalisanId);
        $this->seciliKatilimciCalisanId = null;
    }

    /** Tek bir DÖF önerisini Saha Bulgu & DÖF Havuzuna aktarır (mükerrer önlemeli). */
    public function dofHavuzunaAktar(int $index): void
    {
        $t = $this->kaydet();
        if (! $t) {
            return;
        }

        $bulgu = TatbikatDofAktarici::dofSatiriAktar($t, $index);
        if (! $bulgu) {
            Notification::make()->title('Aktarılacak DÖF metni boş')->warning()->send();

            return;
        }

        $this->dofOnerileri = $t->fresh()->dof_onerileri ?? $this->dofOnerileri;
        Notification::make()
            ->title("DÖF Havuzuna aktarıldı (#{$bulgu->id})")
            ->body($bulgu->uygunsuzluk)
            ->success()
            ->send();
    }

    /** Tutanaktaki tüm DÖF önerilerini/eksiklikleri tek tıkla Saha Bulgu & DÖF Havuzuna aktarır. */
    public function tumDoflariHavuzunaAktar(): void
    {
        $t = $this->kaydet();
        if (! $t) {
            return;
        }

        $sonuc = TatbikatDofAktarici::tumunuAktar($t);
        $this->dofOnerileri = $t->fresh()->dof_onerileri ?? $this->dofOnerileri;

        if ($sonuc['eklenen'] > 0) {
            Notification::make()
                ->title("{$sonuc['eklenen']} tatbikat bulgusu DÖF Havuzuna aktarıldı")
                ->body($sonuc['mevcut'] > 0 ? "{$sonuc['mevcut']} satır daha önce aktarılmıştı." : null)
                ->success()
                ->send();
        } else {
            Notification::make()
                ->title($sonuc['mevcut'] > 0 ? 'Tüm DÖF satırları zaten havuzda kayıtlı' : 'Aktarılacak eksiklik veya DÖF satırı yok')
                ->info()
                ->send();
        }
    }

    public function yeniKayit(): void
    {
        $firmaId = $this->firmaId;
        $this->reset();
        $this->mount();
        $this->firmaId = $firmaId;
        unset($this->firma, $this->calisanlar, $this->gecmisTutanaklar, $this->kayitlar, $this->ozet);
        $this->yetkilileriDoldur();
    }

    /*
    |--------------------------------------------------------------------------
    | Senaryo
    |--------------------------------------------------------------------------
    */

    #[Computed]
    public function kombinasyonlar(): array
    {
        return config('isg.tatbikat.kombinasyonlar', []);
    }

    /** Senaryo kartı tıklanınca seçime eklenir / seçimden çıkar (çoklu seçim). */
    public function senaryoSec(string $anahtar): void
    {
        if (! isset($this->senaryolar()[$anahtar])) {
            return;
        }

        $this->secilenSenaryolar = in_array($anahtar, $this->secilenSenaryolar, true)
            ? array_values(array_diff($this->secilenSenaryolar, [$anahtar]))
            : [...$this->secilenSenaryolar, $anahtar];

        $this->senaryolarDegisti();
    }

    /** Hızlı düğmeler: "Standart Yangın & Tahliye", "Deprem Sonrası Yangın & Tahliye", "Özel Kombinasyon". */
    public function hazirKombinasyon(string $ad): void
    {
        $kombinasyon = $this->kombinasyonlar()[$ad] ?? null;

        if ($kombinasyon === null) {
            return;
        }

        $this->secilenSenaryolar = $kombinasyon['senaryolar'];
        $this->senaryolarDegisti();
    }

    /**
     * Seçim değişince: anahtar, başlık, metin (elle değiştirilmediyse), hedef süre (değiştirilmediyse),
     * kontrol listesi soruları ve gerekli acil durum ekipleri güncellenir.
     */
    private function senaryolarDegisti(): void
    {
        $this->secilenSenaryolar = TatbikatTutanagiModel::siraliSenaryolar($this->secilenSenaryolar);
        $this->senaryoAnahtari = $this->secilenSenaryolar ? implode(',', $this->secilenSenaryolar) : null;

        $sablon = TatbikatTutanagiModel::senaryoSablonu($this->secilenSenaryolar);
        if (blank($this->senaryoMetni) || $this->senaryoMetni === $this->otomatikMetin) {
            $this->senaryoMetni = $this->otomatikMetin = $sablon ? $this->senaryoMetniUret($sablon) : null;
        } elseif ($sablon) {
            Notification::make()->title('Senaryo metni elle düzenlendiği için değiştirilmedi')
                ->body('Seçime göre yeni metin için "Metni seçime göre yeniden oluştur" düğmesini kullanın.')->warning()->send();
        }

        if ($this->hedefTahliyeDk === null || $this->hedefTahliyeDk === $this->otomatikHedef) {
            $this->hedefTahliyeDk = $this->otomatikHedef = TatbikatTutanagiModel::onerilenHedefDk($this->secilenSenaryolar);
        }

        $this->degerlendirmeleriGuncelle();
        $this->ekipleriTamamla(bildir: false);
    }

    public function metniYenidenOlustur(): void
    {
        $sablon = TatbikatTutanagiModel::senaryoSablonu($this->secilenSenaryolar);
        $this->senaryoMetni = $this->otomatikMetin = $sablon ? $this->senaryoMetniUret($sablon) : null;
    }

    /**
     * Kontrol listesi = genel sorular + seçili senaryoların kritik soruları. Verilen cevaplar ve
     * uzmanın eklediği özel sorular korunur; seçimden çıkan senaryonun soruları kaldırılır.
     */
    private function degerlendirmeleriGuncelle(): void
    {
        $cevaplar = collect($this->degerlendirmeler)->mapWithKeys(fn ($d) => [(string) ($d['soru'] ?? '') => $d['cevap'] ?? null]);
        $tumSenaryoSorulari = TatbikatTutanagiModel::senaryoSorulari(array_keys($this->senaryolar()));
        $genel = config('isg.tatbikat.degerlendirme_sorulari', []);
        $ozel = $cevaplar->keys()->reject(fn ($s) => in_array($s, $genel, true) || in_array($s, $tumSenaryoSorulari, true));

        $this->degerlendirmeler = collect([...$genel, ...TatbikatTutanagiModel::senaryoSorulari($this->secilenSenaryolar), ...$ozel->all()])
            ->unique()->values()
            ->map(fn ($s) => ['soru' => $s, 'cevap' => $cevaplar[$s] ?? null])->all();
    }

    /** Seçili senaryoların gerektirdiği ekipleri firmanın Acil Durum Ekipleri'nden ekler. */
    private function ekipleriTamamla(bool $bildir): void
    {
        $sonuc = TatbikatTutanagiModel::ekipleriTamamla($this->ekipler, $this->secilenSenaryolar, $this->firma);
        $this->ekipler = $sonuc['ekipler'];

        if ($sonuc['eklenen']) {
            Notification::make()->title('Görev alan ekiplere eklendi: '.implode(', ', $sonuc['eklenen']))->success()->send();
        }
        if ($bildir && $sonuc['eksik']) {
            Notification::make()->title('Eksik ekip: '.implode(', ', $sonuc['eksik']))
                ->body('Seçilen senaryolarda bu ekipler görev almalıdır. Firmanın Acil Durum Ekipleri\'nde tanımlı değiller; ekibi tanımlayın veya burada elle ekleyin.')
                ->warning()->send();
        }
    }

    private function senaryoMetniUret(string $sablon): string
    {
        return TatbikatTutanagiModel::senaryoMetniDoldur(
            $sablon, $this->firma, $this->tatbikatYeri,
            $this->toplanmaAlani ?: $this->firma?->acilDurumPlani?->toplanma_yeri,
        );
    }

    /** Yer / toplanma alanı sonradan yazılırsa, elle değiştirilmemiş senaryo metni yenilenir. */
    public function updatedTatbikatYeri(): void
    {
        $this->otomatikMetniYenile();
    }

    public function updatedToplanmaAlani(): void
    {
        $this->otomatikMetniYenile();
    }

    public function updatedBaslamaSaati(): void
    {
        $this->sureyiHesapla();
    }

    public function updatedBitisSaati(): void
    {
        $this->sureyiHesapla();
    }

    /** Başlama ve bitiş saati girildiğinde toplam/gerçekleşen tahliye süresini (dk) otomatik hesaplar. */
    private function sureyiHesapla(): void
    {
        if (! preg_match('/^(\d{1,2}):(\d{2})/', (string) $this->baslamaSaati, $b)
            || ! preg_match('/^(\d{1,2}):(\d{2})/', (string) $this->bitisSaati, $s)) {
            return;
        }

        $baslangicDk = ((int) $b[1] * 60) + (int) $b[2];
        $bitisDk = ((int) $s[1] * 60) + (int) $s[2];
        $fark = $bitisDk - $baslangicDk;

        if ($fark < 0) {
            $fark += 24 * 60;
        }

        if ($fark > 0) {
            $this->tahliyeDk = $fark;
        }
    }

    private function otomatikMetniYenile(): void
    {
        $sablon = TatbikatTutanagiModel::senaryoSablonu($this->secilenSenaryolar);

        if ($sablon && $this->otomatikMetin !== null && $this->senaryoMetni === $this->otomatikMetin) {
            $this->senaryoMetni = $this->otomatikMetin = $this->senaryoMetniUret($sablon);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Ekipler
    |--------------------------------------------------------------------------
    */

    /** "4. Görev Alan Ekipler": Acil Durum Ekipleri modülündeki tüm aktif ekip üyelerini tek tıkla aktarır. */
    public function ekipleriOtomatikGetir(): void
    {
        if (! $this->firma) {
            Notification::make()->title('Önce firma seçin')->warning()->send();

            return;
        }

        $ekipler = \App\Support\AcilEkipDurumu::ekipler($this->firma);
        $mevcutAnahtarlar = collect($this->ekipler)
            ->map(fn ($e) => mb_strtolower(trim((string) ($e['ad_soyad'] ?? ''))).'|'.mb_strtolower(trim((string) ($e['ekip'] ?? ''))))
            ->all();

        $eklenen = 0;
        foreach ($ekipler as $ekip) {
            $ekipAdi = TatbikatTutanagiModel::ekipEtiketi($ekip->tur) ?: $ekip->ad;
            foreach ($ekip->uyeler as $uye) {
                if (\App\Support\AcilEkipDurumu::pasifUyeMi($uye)) {
                    continue;
                }
                $ad = trim((string) $uye->ad_soyad);
                if ($ad === '') {
                    continue;
                }
                $anahtar = mb_strtolower($ad).'|'.mb_strtolower(trim($ekipAdi));
                if (in_array($anahtar, $mevcutAnahtarlar, true)) {
                    continue;
                }
                $this->ekipler[] = ['ad_soyad' => $ad, 'ekip' => $ekipAdi];
                $mevcutAnahtarlar[] = $anahtar;
                $eklenen++;
            }
        }

        if ($eklenen > 0) {
            Notification::make()->success()->title("{$eklenen} ekip üyesi Acil Durum Ekipleri'nden aktarıldı")->send();
        } else {
            Notification::make()->info()->title('Aktarılacak yeni aktif ekip üyesi bulunamadı')
                ->body('Tüm aktif destek elemanları listede zaten mevcut veya Acil Durum Ekipleri boş.')
                ->send();
        }
    }

    public function ekipHizliEkle(int $calisanId, string $ekipTipi): void
    {
        $c = $this->calisanlar->firstWhere('id', $calisanId);

        if ($c) {
            $this->ekipler[] = ['ad_soyad' => $c->ad_soyad, 'ekip' => $ekipTipi];
        }
    }

    public function ekipEkle(): void
    {
        if (blank($this->yeniEkipAd)) {
            return;
        }

        $this->ekipler[] = ['ad_soyad' => $this->yeniEkipAd, 'ekip' => $this->yeniEkipTipi];
        $this->reset('yeniEkipAd', 'yeniEkipTipi');
    }

    public function ekipSil(int $index): void
    {
        unset($this->ekipler[$index]);
        $this->ekipler = array_values($this->ekipler);
    }

    /*
    |--------------------------------------------------------------------------
    | Değerlendirmeler
    |--------------------------------------------------------------------------
    */

    public function degerlendirmeCevapla(int $index, string $cevap): void
    {
        if (! isset($this->degerlendirmeler[$index])) {
            return;
        }

        $this->degerlendirmeler[$index]['cevap'] = $cevap;
    }

    public function ozelSoruEkle(): void
    {
        if (blank($this->yeniOzelSoru)) {
            return;
        }

        $this->degerlendirmeler[] = ['soru' => $this->yeniOzelSoru, 'cevap' => null];
        $this->reset('yeniOzelSoru');
    }

    public function degerlendirmeSil(int $index): void
    {
        unset($this->degerlendirmeler[$index]);
        $this->degerlendirmeler = array_values($this->degerlendirmeler);
    }

    /*
    |--------------------------------------------------------------------------
    | Eksiklikler
    |--------------------------------------------------------------------------
    */

    public function eksiklikEkle(): void
    {
        if (blank($this->yeniEksiklik)) {
            return;
        }

        $this->eksiklikler[] = $this->yeniEksiklik;
        $this->reset('yeniEksiklik');
    }

    public function eksiklikSil(int $index): void
    {
        unset($this->eksiklikler[$index]);
        $this->eksiklikler = array_values($this->eksiklikler);
    }

    /*
    |--------------------------------------------------------------------------
    | DÖF önerileri
    |--------------------------------------------------------------------------
    */

    public function dofOnerisiEkle(): void
    {
        if (blank($this->yeniDofFaaliyet)) {
            return;
        }

        $this->dofOnerileri[] = ['faaliyet' => $this->yeniDofFaaliyet, 'sorumlu' => $this->yeniDofSorumlu, 'tarih' => $this->yeniDofTarih];
        $this->reset('yeniDofFaaliyet', 'yeniDofSorumlu', 'yeniDofTarih');
    }

    public function dofOnerisiSil(int $index): void
    {
        unset($this->dofOnerileri[$index]);
        $this->dofOnerileri = array_values($this->dofOnerileri);
    }

    /*
    |--------------------------------------------------------------------------
    | Katılımcılar
    |--------------------------------------------------------------------------
    */

    public function katilimciHizliEkle(int $calisanId): void
    {
        $c = $this->calisanlar->firstWhere('id', $calisanId);

        if ($c) {
            $this->katilimcilar[] = ['ad_soyad' => $c->ad_soyad, 'tc' => $c->tc, 'gorev' => $c->gorev];
        }
    }

    public function tumCalisanlariKatilimciEkle(): void
    {
        $mevcutAdlar = collect($this->katilimcilar)
            ->pluck('ad_soyad')
            ->map(fn ($a) => mb_strtolower(trim((string) $a), 'UTF-8'))
            ->all();

        foreach ($this->calisanlar as $c) {
            if (! in_array(mb_strtolower(trim($c->ad_soyad), 'UTF-8'), $mevcutAdlar, true)) {
                $this->katilimcilar[] = ['ad_soyad' => $c->ad_soyad, 'tc' => $c->tc, 'gorev' => $c->gorev];
            }
        }
    }

    public function katilimciEkle(): void
    {
        if (blank($this->yeniKatilimciAd)) {
            return;
        }

        $this->katilimcilar[] = ['ad_soyad' => $this->yeniKatilimciAd, 'tc' => $this->yeniKatilimciTc, 'gorev' => $this->yeniKatilimciGorev];
        $this->reset('yeniKatilimciAd', 'yeniKatilimciTc', 'yeniKatilimciGorev');
    }

    public function katilimciSil(int $index): void
    {
        unset($this->katilimcilar[$index]);
        $this->katilimcilar = array_values($this->katilimcilar);
    }

    /*
    |--------------------------------------------------------------------------
    | Fotoğraflar
    |--------------------------------------------------------------------------
    */

    public function fotoSil(int $index): void
    {
        unset($this->yeniFotograflar[$index]);
        $this->yeniFotograflar = array_values($this->yeniFotograflar);
    }

    /*
    |--------------------------------------------------------------------------
    | Kaydet & PDF
    |--------------------------------------------------------------------------
    */

    /** Tahliye kontrol sorusu (config degerlendirme_sorulari) metninin ayırt edici kısmı. */
    private const TAHLIYE_SORUSU = 'Tahliye planlanan sürede';

    private const GECIKME_EKSIKLIGI = 'Tahliye süresinde gecikme yaşandı';

    /**
     * Kaydetmeden önce tutanak tutarlılığı (02.11.2026):
     * - tahliye süresi boşsa başlama–bitiş farkı yazılır;
     * - "Tahliye planlanan sürede tamamlandı mı?" hedefe göre cevaplanır (boşsa Evet/Hayır, hedef aşıldıysa Hayır);
     * - Hayır ise "gecikme" eksikliği ve sorumlu + 30 gün terminli DÖF eklenir (bir kez);
     * - yangın türünde söndürme ekibi tabloda yoksa firmanın Acil Durum Ekipleri'nden eklenir;
     * - işveren / İGU adı boşsa firmadaki tanımlı yetkililerden doldurulur.
     */
    private function tutarlilikUygula(): void
    {
        $gecici = new TatbikatTutanagiModel([
            'senaryo_anahtari' => $this->senaryoAnahtari, 'baslama_saati' => $this->baslamaSaati, 'bitis_saati' => $this->bitisSaati,
            'tahliye_dk' => $this->tahliyeDk, 'hedef_tahliye_dk' => $this->hedefTahliyeDk, 'ekipler' => $this->ekipler,
            'isveren_vekili' => $this->isverenVekili, 'is_guvenligi_uzmani' => $this->isGuvenligiUzmani,
        ]);
        $gecici->setRelation('firma', $this->firma);

        $this->tahliyeDk = $this->tahliyeDk ?: $gecici->toplamSureDk();
        $gecici->tahliye_dk = $this->tahliyeDk;
        $tuttu = $gecici->hedefTuttuMu();

        foreach ($this->degerlendirmeler as $i => $d) {
            if (! str_contains((string) ($d['soru'] ?? ''), self::TAHLIYE_SORUSU)) {
                continue;
            }
            if ($tuttu === false) {
                $this->degerlendirmeler[$i]['cevap'] = 'hayir';
            } elseif ($tuttu === true && blank($d['cevap'] ?? null)) {
                $this->degerlendirmeler[$i]['cevap'] = 'evet';
            }

            if (($this->degerlendirmeler[$i]['cevap'] ?? null) === 'hayir') {
                $this->gecikmeDofEkle();
            }
        }

        $this->ekipleriTamamla(bildir: true);

        $this->isverenVekili = $this->isverenVekili ?: $gecici->isverenAdi();
        $this->isGuvenligiUzmani = $this->isGuvenligiUzmani ?: $gecici->iguAdi();
    }

    private function gecikmeDofEkle(): void
    {
        $hedef = $this->hedefTahliyeDk ?: TatbikatTutanagiModel::onerilenHedefDk($this->secilenSenaryolar);
        $eksiklik = self::GECIKME_EKSIKLIGI.($this->tahliyeDk && $hedef ? " (gerçekleşen {$this->tahliyeDk} dk / hedef {$hedef} dk)." : '.');

        if (! collect($this->eksiklikler)->contains(fn ($e) => str_starts_with((string) $e, self::GECIKME_EKSIKLIGI))) {
            $this->eksiklikler[] = $eksiklik;
        }

        if (! collect($this->dofOnerileri)->contains(fn ($d) => str_starts_with((string) ($d['faaliyet'] ?? ''), 'Tahliye gecikmesinin'))) {
            $this->dofOnerileri[] = [
                'faaliyet' => 'Tahliye gecikmesinin nedenleri (alarm duyulabilirliği, kaçış yolu engelleri, yönlendirme) giderilecek; çalışanlara tahliye eğitimi tekrarlanacak ve tahliye tatbikatı yinelenecek.',
                'sorumlu' => $this->tatbikatKoordinatoru ?: 'Acil Durum Koordinatörü',
                'tarih' => Carbon::parse($this->tatbikatTarihi ?: today())->addDays(30)->toDateString(),
            ];
        }
    }

    private function kaydet(): ?TatbikatTutanagiModel
    {
        if (! $this->firma) {
            Notification::make()->title('Önce firma seçin')->danger()->send();

            return null;
        }

        if ($this->tahliyeDk === null && filled($this->baslamaSaati) && filled($this->bitisSaati)) {
            $this->sureyiHesapla();
        }

        if ($this->durum !== 'planlandi') {
            $this->tutarlilikUygula();
        }

        // Eksiklik / DÖF önerisi olan yapılmış tatbikat "takip gerekiyor" olur.
        if ($this->durum === 'yapildi' && (filled($this->eksiklikler) || filled($this->dofOnerileri))) {
            $this->durum = 'takip';
            Notification::make()->title('Durum "Yapıldı — takip gerekiyor" olarak ayarlandı')->body('Tespit edilen eksiklik / DÖF önerisi var.')->warning()->send();
        }

        $mevcut = $this->duzenlenenId ? $this->firma->tatbikatTutanaklari()->find($this->duzenlenenId) : null;

        $t = $mevcut ?? new TatbikatTutanagiModel;
        $mevcutFotolarKayit = $this->duzenlenenId
            ? collect($this->mevcutFotograflar)
                ->map(fn ($f) => filled($f['aciklama'] ?? null) ? ['yol' => $f['yol'], 'aciklama' => trim((string) $f['aciklama'])] : $f['yol'])
                ->values()
                ->all()
            : [];

        $yeniKaydedilenFotolar = \App\Support\GuvenliFoto::cokluYukle($this->yeniFotograflar, 'tatbikat-foto');

        $t->fill([
            'firma_id' => $this->firma->id,
            'durum' => $this->durum,
            'toplanma_alani' => $this->toplanmaAlani,
            'katilimci_sayisi' => $this->katilimciSayisi ?: null,
            'senaryo_anahtari' => $this->senaryoAnahtari,
            'senaryo_metni' => $this->senaryoMetni,
            'tatbikat_tarihi' => $this->tatbikatTarihi,
            'tatbikat_yeri' => $this->tatbikatYeri,
            'baslama_saati' => $this->baslamaSaati,
            'bitis_saati' => $this->bitisSaati,
            'tahliye_dk' => $this->tahliyeDk,
            'hedef_tahliye_dk' => $this->hedefTahliyeDk ?: null,
            'haberli_tatbikat' => $this->haberliTatbikat,
            'yillik_plan_dahilinde' => $this->yillikPlanDahilinde,
            'isveren_vekili' => $this->isverenVekili,
            'is_guvenligi_uzmani' => $this->isGuvenligiUzmani,
            'tatbikat_koordinatoru' => $this->tatbikatKoordinatoru,
            'isyeri_hekimi_imzasi' => $this->isyeriHekimiImzasi,
            'belge_tarihi' => $this->belgeTarihi,
            'ekipler' => $this->ekipler,
            'degerlendirmeler' => $this->degerlendirmeler,
            'gozlem' => $this->gozlem,
            'eksiklikler' => $this->eksiklikler,
            'dof_onerileri' => $this->dofOnerileri,
            'katilimcilar' => $this->katilimcilar,
            'fotograflar' => [...$mevcutFotolarKayit, ...$yeniKaydedilenFotolar],
        ]);
        $t->save();

        // Canlı kapalı döngü senkronizasyonu: yapılmış tatbikat Yıllık Çalışma Planı ve ADEP'e işlenir.
        if ($t->yapildiMi() && $t->tatbikat_tarihi) {
            $yil = (int) $t->tatbikat_tarihi->format('Y');
            $yillikPlan = YillikPlanModel::firmaYilIcin($this->firma, $yil);
            YillikPlanGerceklesme::isle($yillikPlan);

            $adep = AcilDurumPlaniModel::firmaIcin($this->firma);
            $uyg = $adep->uygulama ?? [];
            $uyg['son_tatbikat'] = $t->tatbikat_tarihi->toDateString();
            $uyg['sonraki_tatbikat'] = $t->sonrakiTatbikatTarihi()?->toDateString();
            $uyg['tutanak_ref'] = $t->belgeNo();
            $adep->forceFill(['uygulama' => $uyg])->save();
        }

        $this->duzenlenenId = $t->id;
        $this->mevcutFotograflar = collect($t->fotograflar ?? [])
            ->map(function ($f) {
                $yol = TatbikatTutanagiModel::fotoYolu($f);

                return $yol ? ['yol' => $yol, 'aciklama' => TatbikatTutanagiModel::fotoAciklama($f)] : null;
            })
            ->filter()
            ->values()
            ->all();
        $this->yeniFotograflar = [];
        unset($this->gecmisTutanaklar, $this->kayitlar, $this->ozet, $this->periyotOzeti);

        return $t;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('kaydet')
                ->label(fn () => $this->duzenlenenId ? 'Değişiklikleri Kaydet' : 'Kaydet')
                ->icon('heroicon-o-check')
                ->color('primary')
                ->visible(fn () => $this->firma !== null)
                ->action(function (): void {
                    if ($t = $this->kaydet()) {
                        Notification::make()->title('Tatbikat kaydedildi')->body($t->belgeNo().' · '.$t->senaryoEtiketi().' — '.$t->durumEtiketi())->success()->send();
                    }
                }),

            Action::make('yeni_kayit')
                ->label('Yeni Tatbikat')
                ->icon('heroicon-o-plus')
                ->color('gray')
                ->visible(fn () => $this->duzenlenenId !== null)
                ->action(fn () => $this->yeniKayit()),

            \App\Filament\Support\CanliImzaAksiyonu::make('tatbikat', fn () => $this->firma),

            ActionGroup::make([
                Action::make('pdf')
                    ->label('Tatbikat Tutanağı (PDF)')
                    ->icon('heroicon-o-document-arrow-down')
                    ->color('danger')
                    ->action(function () {
                        $t = $this->kaydet();

                        return $t ? TatbikatTutanagiUretici::pdf($t, $this->canliImza) : null;
                    }),

                Action::make('word')
                    ->label('Tatbikat Tutanağı (Word .docx)')
                    ->icon('heroicon-o-document-text')
                    ->color('info')
                    ->action(function () {
                        $t = $this->kaydet();

                        return $t ? TatbikatTutanagiUretici::word($t, $this->canliImza) : null;
                    }),

                Action::make('imzaFoyuPdf')
                    ->label('Katılımcı İmza Föyü (PDF)')
                    ->icon('heroicon-o-clipboard-document-list')
                    ->color('success')
                    ->action(function () {
                        $t = $this->kaydet();

                        return $t ? TatbikatTutanagiUretici::imzaFoyuPdf($t) : null;
                    }),

                Action::make('whatsapp')
                    ->label('WhatsApp ile İşverene Gönder')
                    ->icon('heroicon-o-chat-bubble-left-right')
                    ->color('success')
                    ->visible(fn () => $this->firma && \App\Support\IsverenWhatsApp::telefon($this->firma) !== null)
                    ->action(function (): void {
                        $t = $this->kaydet();
                        if (! $t) {
                            return;
                        }
                        $hedef = $t->hedefTahliyeDk();
                        $sure = $t->gerceklesenTahliyeDk();
                        $sonraki = $t->sonrakiTatbikatTarihi()?->format('d.m.Y') ?? '—';
                        $mesaj = "Sayın {$this->firma->unvan} Yetkilisi,\n\n"
                            ."Acil Durum Tatbikat Tutanağı özeti ({$t->belgeNo()}):\n"
                            ."• Senaryo: {$t->senaryoEtiketi()}\n"
                            ."• Tarih: ".($t->tatbikat_tarihi?->format('d.m.Y') ?? '—')." · Durum: {$t->durumEtiketi()}\n"
                            ."• Tahliye Süresi: ".($sure ? $sure.' dk' : '—').($hedef ? " (Hedef: {$hedef} dk)" : '')."\n"
                            ."• Katılımcı: {$t->katilimciSayisi()} kişi · DÖF Önerisi: ".count($t->dof_onerileri ?? [])."\n"
                            ."• Sonraki Zorunlu Tatbikat: {$sonraki}\n\nMEHSE İSG";
                        $url = \App\Support\IsverenWhatsApp::url($this->firma, $mesaj);
                        $this->js('window.open('.json_encode($url).', "_blank")');
                    }),
            ])
                ->label('Çıktı Al')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('success')
                ->button()
                ->visible(fn () => $this->firma !== null),
        ];
    }

    public function gecmisImzaFoyu(int $id)
    {
        $t = $this->firma?->tatbikatTutanaklari()->find($id);

        return $t ? TatbikatTutanagiUretici::imzaFoyuPdf($t) : null;
    }

    public function gecmisPdf(int $id)
    {
        $t = $this->firma?->tatbikatTutanaklari()->find($id);

        return $t ? TatbikatTutanagiUretici::pdf($t) : null;
    }

    public function gecmisSil(int $id): void
    {
        $this->kayit($id)->delete();

        if ($this->duzenlenenId === $id) {
            $this->duzenlenenId = null;
        }

        unset($this->gecmisTutanaklar, $this->kayitlar, $this->ozet);
        Notification::make()->title('Kayıt silindi')->success()->send();
    }

    public function kayitPdf(int $id)
    {
        return TatbikatTutanagiUretici::pdf($this->kayit($id));
    }

    public function kayitWord(int $id)
    {
        return TatbikatTutanagiUretici::word($this->kayit($id));
    }
}
