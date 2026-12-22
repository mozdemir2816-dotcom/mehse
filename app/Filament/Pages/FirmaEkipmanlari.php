<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\SinirliErisim;
use App\Models\Firma;
use App\Models\IsEkipmani;
use App\Models\PeriyodikKontrol as PeriyodikKontrolModel;
use App\Support\EkipmanEk3Meta;
use App\Support\EkipmanExcelIceAktarici;
use App\Support\EkipmanKatalogu;
use App\Support\EkipmanPasaportUretici;
use App\Support\PeriyodikKontrolUretici;
use BackedEnum;
use Carbon\Carbon;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/**
 * Tek Firma Ekipman Listesi — İSG Studio `/ekipmanlar` akışının daha profesyonel
 * MEHSE sürümü:
 * 1) 4'lü canlı durum özeti + daraltılabilir başlangıç rehberi
 * 2) Toplu Ekleme: Excel/CSV Yükle · Toplu Metin/Tablo Yapıştır
 * 3) 6'lı gelişmiş arama/filtre çubuğu (Ara, EK-III, Bölüm/Lokasyon, Exproof, Sonuç, Muayene eksik)
 * 4) 2 sütunlu "+ Yeni ekipman ekle" formu (20 alan, 13 EK-III sınıfı) + Canlı QR Emniyet Etiketi Önizlemesi
 * 5) Tek tık QR Emniyet Pasaportu PDF, Excel/PDF Teftiş Paketi, satır içi Düzenle/Sil.
 */
class FirmaEkipmanlari extends Page
{
    use SinirliErisim;
    use WithFileUploads;

    /** [M8] 13 sütunlu EK-III ekipman tablosu için tam masaüstü genişliği. */
    protected Width|string|null $maxContentWidth = Width::Full;

    protected string $view = 'filament.pages.firma-ekipmanlari';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-wrench-screwdriver';

    protected static string|UnitEnum|null $navigationGroup = 'Firmalar';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'firma-ekipmanlari';

    protected static ?string $title = 'Ekipman Listesi';

    protected static ?string $navigationLabel = 'Ekipman Listesi';

    public static function canAccess(): bool
    {
        $kullanici = Filament::auth()->user();

        return $kullanici instanceof \App\Models\User
            && (bool) ($kullanici->aktif ?? true)
            && ! $kullanici->hekimMi();
    }

    #[Url(as: 'firma')]
    public ?int $firmaId = null;

    // Açılır paneller
    public bool $rehberAcik = false;

    public bool $topluAcik = false;

    public string $topluSekme = 'excel'; // excel | metin

    public bool $yeniFormAcik = true;

    public bool $onizlemeAcik = true;

    // --- Toplu: Excel ---
    public ?TemporaryUploadedFile $excelDosyasi = null;

    /** @var array<int, string> */
    public array $topluHatalar = [];

    public ?string $topluOzet = null;

    // --- Toplu: Metin / Tablo Yapıştır ---
    public string $topluMetin = '';

    // --- Tekil "+ Yeni ekipman ekle" / Düzenle formu (20 alan) ---
    public ?int $duzenlenenId = null;

    public string $ekipmanAdi = '';

    public string $ek3Kalemi = 'T2_KALDIRMA_ILETME';

    public string $ekipmanTuru = '';

    public string $exproof = ''; // '' | evet | hayir

    public string $exproofEtiketi = '';

    public string $marka = '';

    public string $model = '';

    public string $seriNo = '';

    public ?string $uretimYili = null;

    public ?string $sonMuayeneTarihi = null;

    public int $muayenePeriyoduAy = 12;

    public string $bolum = '';

    public string $lokasyon = '';

    public string $azamiBasinc = '';

    public string $kapasiteDegeri = '';

    public string $sonuc = 'bekliyor'; // bekliyor | uygun | sartli | uygun_degil

    public string $kusurDerecesi = ''; // '' | hafif | agir

    public ?string $kusurGiderildi = null;

    public string $muayeneYapan = '';

    public string $ekipnetNo = '';

    public string $akreditasyonNo = '';

    public ?string $yscSonDolum = null;

    public ?string $yscSonHidrostatik = null;

    public string $serbestNot = '';

    // --- Toplu seçim işlemleri ---
    /** @var array<int, int|string> */
    public array $seciliIdler = [];

    public ?string $topluMuayeneTarihi = null;

    public string $topluMuayeneSonuc = 'uygun';

    // --- 6'lı Liste Filtreleri ---
    public string $arama = '';

    public string $ek3Filtre = '';

    public string $yerFiltre = '';

    public string $exproofFiltre = ''; // '' | evet | hayir

    public string $sonucFiltre = ''; // '' | uygun | sartli | uygun_degil | bekliyor

    public bool $eksikFiltre = false;

    public function mount(): void
    {
        if ($firmaId = request()->integer('firma') ?: \App\Support\KomutaFirma::baslangic($this->firmalar)) {
            $this->firmaId = $firmaId;
            \App\Support\KomutaFirma::sec($this->firmaId);
        }

        $toplam = $this->firma ? $this->firma->isEkipmanlari()->where('aktif', true)->count() : 0;
        $this->rehberAcik = $toplam === 0;
        $this->topluAcik = $toplam === 0;
    }

    public function updatedFirmaId(): void
    {
        \App\Support\KomutaFirma::sec($this->firmaId);
        $this->formTemizle();
        $this->filtreTemizle();
        $this->topluHatalar = [];
        $this->topluOzet = null;
        unset($this->firma, $this->tumEkipmanlar, $this->ekipmanlar, $this->ozet, $this->mevcutBolumler);
    }

    public function updatedEk3Kalemi(string $kod): void
    {
        $bilgi = EkipmanEk3Meta::kalemler()[$kod] ?? null;
        if ($bilgi && ! $this->duzenlenenId) {
            $this->muayenePeriyoduAy = (int) $bilgi['periyot_ay'];
        }
    }

    #[Computed]
    public function firmalar(): array
    {
        return Firma::calismaPortfoyu()
            ->where('aktif', true)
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

    /** @return Collection<int, array{model: IsEkipmani, meta: array<string, mixed>, kullanilamaz: bool, vize_durum: string, kalan_gun: ?int}> */
    #[Computed]
    public function tumEkipmanlar(): Collection
    {
        if (! $this->firma) {
            return collect();
        }

        return IsEkipmani::query()
            ->where('firma_id', $this->firma->id)
            ->where('aktif', true)
            ->orderBy('ekipman_adi')
            ->get()
            ->map(function (IsEkipmani $e): array {
                $meta = EkipmanEk3Meta::oku($e);

                return [
                    'model' => $e,
                    'meta' => $meta,
                    'kullanilamaz' => EkipmanEk3Meta::kullanilamazMi($e, $meta),
                    'vize_durum' => $e->vizeDurumu(),
                    'kalan_gun' => $e->kalanGun(),
                ];
            });
    }

    /** @return Collection<int, array{model: IsEkipmani, meta: array<string, mixed>, kullanilamaz: bool, vize_durum: string, kalan_gun: ?int}> */
    #[Computed]
    public function ekipmanlar(): Collection
    {
        $liste = $this->tumEkipmanlar;

        $q = mb_strtolower(trim($this->arama), 'UTF-8');
        if ($q !== '') {
            $liste = $liste->filter(function (array $satir) use ($q): bool {
                /** @var IsEkipmani $e */
                $e = $satir['model'];
                $m = $satir['meta'];
                $metin = mb_strtolower(implode(' ', array_filter([
                    $e->ekipman_adi,
                    $e->tip,
                    $e->marka_model,
                    $e->seri_no,
                    $e->konum,
                    $e->muayene_yapan,
                    $e->rapor_no,
                    $m['ekipnet_no'] ?? '',
                    $m['bolum'] ?? '',
                    $m['lokasyon'] ?? '',
                ])), 'UTF-8');

                return str_contains($metin, $q);
            });
        }

        if ($this->ek3Filtre !== '') {
            $liste = $liste->filter(fn (array $s) => ($s['meta']['ek3_kalemi'] ?? '') === $this->ek3Filtre);
        }

        $yer = mb_strtolower(trim($this->yerFiltre), 'UTF-8');
        if ($yer !== '') {
            $liste = $liste->filter(function (array $s) use ($yer): bool {
                $m = $s['meta'];
                $alan = mb_strtolower(trim(($s['model']->konum ?? '').' '.($m['bolum'] ?? '').' '.($m['lokasyon'] ?? '')), 'UTF-8');

                return str_contains($alan, $yer);
            });
        }

        if ($this->exproofFiltre !== '') {
            $liste = $liste->filter(fn (array $s) => ($s['meta']['exproof'] ?? '') === $this->exproofFiltre);
        }

        if ($this->sonucFiltre !== '') {
            $liste = $liste->filter(fn (array $s) => $s['model']->sonuc === $this->sonucFiltre);
        }

        if ($this->eksikFiltre) {
            $liste = $liste->filter(function (array $s): bool {
                /** @var IsEkipmani $e */
                $e = $s['model'];

                return $e->son_muayene_tarihi === null || blank($e->muayene_yapan);
            });
        }

        return $liste->values();
    }

    /** @return array{toplam: int, uygun: int, yaklasan_eksik: int, kritik: int, exproof: int} */
    #[Computed]
    public function ozet(): array
    {
        $tum = $this->tumEkipmanlar;

        return [
            'toplam' => $tum->count(),
            'uygun' => $tum->filter(fn ($s) => ! $s['kullanilamaz'] && $s['vize_durum'] === 'gecerli')->count(),
            'yaklasan_eksik' => $tum->filter(fn ($s) => ! $s['kullanilamaz'] && in_array($s['vize_durum'], ['yaklasan', 'bekliyor'], true))->count(),
            'kritik' => $tum->filter(fn ($s) => $s['kullanilamaz'] || $s['vize_durum'] === 'dolmus')->count(),
            'exproof' => $tum->filter(fn ($s) => ($s['meta']['exproof'] ?? '') === 'evet')->count(),
        ];
    }

    /** @return array<int, string> */
    #[Computed]
    public function mevcutBolumler(): array
    {
        return $this->tumEkipmanlar
            ->flatMap(fn ($s) => array_filter([$s['meta']['bolum'] ?? null, $s['model']->konum]))
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    /** @return array<int, string> */
    #[Computed]
    public function tipOnerileri(): array
    {
        return collect(config('isg.periyodik_kontrol.tipler', []))
            ->flatten(1)
            ->pluck('ad')
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    #[Computed]
    public function topluMetinSatirSayisi(): int
    {
        return count($this->topluMetinCoz());
    }

    /** Canlı önizleme için bir sonraki vize tarihi. */
    #[Computed]
    public function onizlemeSonrakiVize(): ?string
    {
        if (blank($this->sonMuayeneTarihi)) {
            return null;
        }

        try {
            return Carbon::parse($this->sonMuayeneTarihi)
                ->addMonths(max(1, (int) $this->muayenePeriyoduAy))
                ->format('d.m.Y');
        } catch (\Throwable) {
            return null;
        }
    }

    /** Canlı önizleme güvenlik durumu. */
    #[Computed]
    public function onizlemeDurum(): array
    {
        if ($this->sonuc === 'uygun_degil' || ($this->kusurDerecesi === 'agir' && blank($this->kusurGiderildi))) {
            return ['kod' => 'tehlike', 'etiket' => 'KULLANILAMAZ', 'aciklama' => 'Ağır kusur / uygunsuzluk giderilene kadar kullanım dışı'];
        }

        if ($this->sonuc === 'sartli' || $this->kusurDerecesi === 'hafif') {
            return ['kod' => 'uyari', 'etiket' => 'ŞARTLI UYGUN', 'aciklama' => 'Hafif kusur — belirtilen sürede giderilmelidir'];
        }

        if ($this->sonuc === 'uygun' && filled($this->sonMuayeneTarihi)) {
            return ['kod' => 'uygun', 'etiket' => 'UYGUN · KULLANILABİLİR', 'aciklama' => 'Periyodik muayenesi geçerlidir'];
        }

        return ['kod' => 'bekliyor', 'etiket' => 'MUAYENE BEKLİYOR', 'aciklama' => 'Son periyodik muayene tarihi girilmedi'];
    }

    public function kaydet(bool $yenisiniAc = false): void
    {
        if (! $this->firma) {
            Notification::make()->title('Önce bir firma seçin.')->warning()->send();

            return;
        }

        $ad = trim($this->ekipmanAdi);
        if ($ad === '') {
            Notification::make()->title('Ekipman adı zorunludur.')->danger()->send();

            return;
        }

        $ek3Bilgi = EkipmanEk3Meta::kalemler()[$this->ek3Kalemi] ?? EkipmanEk3Meta::kalemler()['T2_KALDIRMA_ILETME'];
        $kategori = $ek3Bilgi['kategori'];
        $kategoriAdi = config("isg.periyodik_kontrol.kategoriler.{$kategori}.ad", 'Kaldırma & İletme Araçları');

        $tip = trim($this->ekipmanTuru) !== ''
            ? trim($this->ekipmanTuru)
            : ($ek3Bilgi['tip'] ?? $ad);

        $markaModel = collect([trim($this->marka), trim($this->model)])->filter()->implode(' / ') ?: null;
        $konum = collect([trim($this->bolum), trim($this->lokasyon)])->filter()->implode(' / ') ?: null;
        $kapasite = collect([trim($this->azamiBasinc), trim($this->kapasiteDegeri)])->filter()->implode(' · ') ?: null;

        // F2 kuralı: Ağır kusur giderilmemişse sonuç kesinlikle 'uygun_degil' (KULLANILAMAZ)
        $etkinSonuc = $this->sonuc;
        if ($this->kusurDerecesi === 'agir' && blank($this->kusurGiderildi)) {
            $etkinSonuc = 'uygun_degil';
        }
        if (! array_key_exists($etkinSonuc, config('isg.periyodik_kontrol.sonuclar'))) {
            $etkinSonuc = filled($this->sonMuayeneTarihi) ? 'uygun' : 'bekliyor';
        }

        $notlar = EkipmanEk3Meta::birlestir([
            'ek3_kalemi' => $this->ek3Kalemi,
            'exproof' => $this->exproof,
            'exproof_etiketi' => $this->exproofEtiketi,
            'kusur_derecesi' => $this->kusurDerecesi,
            'kusur_giderildi' => $this->kusurGiderildi,
            'ekipnet_no' => $this->ekipnetNo,
            'akreditasyon_no' => $this->akreditasyonNo,
            'ysc_son_dolum' => $this->tarihNormalize($this->yscSonDolum),
            'ysc_son_hidrostatik' => $this->tarihNormalize($this->yscSonHidrostatik),
            'azami_basinc' => $this->azamiBasinc,
            'kapasite_degeri' => $this->kapasiteDegeri,
            'bolum' => $this->bolum,
            'lokasyon' => $this->lokasyon,
        ], $this->serbestNot);

        $veri = [
            'firma_id' => $this->firma->id,
            'kategori' => $kategori,
            'kategori_adi' => $kategoriAdi,
            'tip' => $tip,
            'ekipman_adi' => $ad,
            'seri_no' => trim($this->seriNo) ?: null,
            'marka_model' => $markaModel,
            'uretim_yili' => filled($this->uretimYili) ? (int) $this->uretimYili : null,
            'konum' => $konum,
            'kapasite' => $kapasite,
            'yasal_standart' => $ek3Bilgi['standart'],
            'muayene_periyodu_ay' => max(1, (int) ($this->muayenePeriyoduAy ?: $ek3Bilgi['periyot_ay'])),
            'son_muayene_tarihi' => $this->tarihNormalize($this->sonMuayeneTarihi),
            'muayene_yapan' => trim($this->muayeneYapan) ?: null,
            'rapor_no' => trim($this->ekipnetNo) ?: null,
            'sonuc' => $etkinSonuc,
            'ozel_notlar' => $notlar,
            'aktif' => true,
        ];

        if ($this->duzenlenenId) {
            $kayit = IsEkipmani::where('firma_id', $this->firma->id)->find($this->duzenlenenId);
            if ($kayit) {
                $kayit->update($veri);
                Notification::make()->title("Ekipman güncellendi: {$ad}")->success()->send();
            }
        } else {
            $yeni = IsEkipmani::create($veri);
            Notification::make()->title("Ekipman eklendi: {$ad}")->success()->send();

            $riskDurum = EkipmanKatalogu::ekipmanRiskteVarMi($this->firma, $yeni);
            if (! $riskDurum['var']) {
                Notification::make()
                    ->title(($yeni->tip ?: $yeni->ekipman_adi).' — Risk Değerlendirmesi Uyarısı')
                    ->body('Bu ekipman için aktif risk değerlendirmesinde madde bulunmuyor.')
                    ->warning()
                    ->persistent()
                    ->actions([
                        \Filament\Actions\Action::make('ekipmanRiskEkle')
                            ->label('Kütüphaneden / AI ile Risk Ekle')
                            ->button()
                            ->url(EkipmanKatalogu::ekipmanRiskEkleUrl(
                                $this->firma,
                                $yeni,
                                $riskDurum['rd'],
                                $riskDurum['kutuphanede_var'],
                            )),
                    ])
                    ->send();
            }
        }

        $this->formTemizle();
        $this->yeniFormAcik = $yenisiniAc;
        unset($this->tumEkipmanlar, $this->ekipmanlar, $this->ozet, $this->mevcutBolumler);
    }

    public function duzenle(int $id): void
    {
        if (! $this->firma) {
            return;
        }

        $e = IsEkipmani::where('firma_id', $this->firma->id)->find($id);
        if (! $e) {
            return;
        }

        $meta = EkipmanEk3Meta::oku($e);

        $this->duzenlenenId = $e->id;
        $this->ekipmanAdi = (string) $e->ekipman_adi;
        $this->ek3Kalemi = $meta['ek3_kalemi'] ?: 'T2_KALDIRMA_ILETME';
        $this->ekipmanTuru = (string) ($e->tip ?? '');
        $this->exproof = $meta['exproof'];
        $this->exproofEtiketi = $meta['exproof_etiketi'];
        $this->marka = $meta['marka'];
        $this->model = $meta['model'];
        $this->seriNo = (string) ($e->seri_no ?? '');
        $this->uretimYili = $e->uretim_yili ? (string) $e->uretim_yili : null;
        $this->sonMuayeneTarihi = $e->son_muayene_tarihi?->format('Y-m-d');
        $this->muayenePeriyoduAy = (int) ($e->muayene_periyodu_ay ?: 12);
        $this->bolum = $meta['bolum'];
        $this->lokasyon = $meta['lokasyon'];
        $this->azamiBasinc = $meta['azami_basinc'];
        $this->kapasiteDegeri = $meta['kapasite_degeri'];
        $this->sonuc = (string) ($e->sonuc ?: 'bekliyor');
        $this->kusurDerecesi = $meta['kusur_derecesi'];
        $this->kusurGiderildi = $meta['kusur_giderildi'];
        $this->muayeneYapan = (string) ($e->muayene_yapan ?? '');
        $this->ekipnetNo = $meta['ekipnet_no'] ?: (string) ($e->rapor_no ?? '');
        $this->akreditasyonNo = $meta['akreditasyon_no'] ?? '';
        $this->yscSonDolum = $meta['ysc_son_dolum'] ?? null;
        $this->yscSonHidrostatik = $meta['ysc_son_hidrostatik'] ?? null;
        $this->serbestNot = $meta['serbest_not'];

        $this->yeniFormAcik = true;
    }

    public function sil(int $id): void
    {
        if (! $this->firma) {
            return;
        }

        $e = IsEkipmani::where('firma_id', $this->firma->id)->find($id);
        if (! $e) {
            return;
        }

        $ad = $e->ekipman_adi;
        $e->delete();

        if ($this->duzenlenenId === $id) {
            $this->formTemizle();
        }

        Notification::make()->title("Ekipman silindi: {$ad}")->success()->send();
        unset($this->tumEkipmanlar, $this->ekipmanlar, $this->ozet, $this->mevcutBolumler);
    }

    public function formTemizle(): void
    {
        $this->duzenlenenId = null;
        $this->ekipmanAdi = '';
        $this->ek3Kalemi = 'T2_KALDIRMA_ILETME';
        $this->ekipmanTuru = '';
        $this->exproof = '';
        $this->exproofEtiketi = '';
        $this->marka = '';
        $this->model = '';
        $this->seriNo = '';
        $this->uretimYili = null;
        $this->sonMuayeneTarihi = null;
        $this->muayenePeriyoduAy = 12;
        $this->bolum = '';
        $this->lokasyon = '';
        $this->azamiBasinc = '';
        $this->kapasiteDegeri = '';
        $this->sonuc = 'bekliyor';
        $this->kusurDerecesi = '';
        $this->kusurGiderildi = null;
        $this->muayeneYapan = '';
        $this->ekipnetNo = '';
        $this->akreditasyonNo = '';
        $this->yscSonDolum = null;
        $this->yscSonHidrostatik = null;
        $this->serbestNot = '';
    }

    /** Seçili ekipmanlara toplu muayene tarihi ve sonuç işler. */
    public function topluMuayeneGir(): void
    {
        if (! $this->firma || ! $this->seciliIdler) {
            return;
        }

        $tarih = $this->tarihNormalize($this->topluMuayeneTarihi) ?: now()->toDateString();
        $idler = array_map('intval', $this->seciliIdler);
        $ekipmanlar = IsEkipmani::where('firma_id', $this->firma->id)->whereIn('id', $idler)->get();

        foreach ($ekipmanlar as $e) {
            $e->update([
                'son_muayene_tarihi' => $tarih,
                'sonuc' => $this->topluMuayeneSonuc ?: 'uygun',
            ]);
        }

        $sayi = $ekipmanlar->count();
        $this->seciliIdler = [];
        Notification::make()->title("{$sayi} ekipmanın muayenesi güncellendi ({$tarih})")->success()->send();
        unset($this->tumEkipmanlar, $this->ekipmanlar, $this->ozet);
    }

    public function filtreTemizle(): void
    {
        $this->arama = '';
        $this->ek3Filtre = '';
        $this->yerFiltre = '';
        $this->exproofFiltre = '';
        $this->sonucFiltre = '';
        $this->eksikFiltre = false;
    }

    /** 1) Excel / CSV dosyasından toplu ekipman yükle. */
    public function excelYukle(): void
    {
        if (! $this->firma) {
            Notification::make()->title('Önce bir firma seçin.')->warning()->send();

            return;
        }

        if (! $this->excelDosyasi) {
            Notification::make()->title('Lütfen bir Excel (.xlsx, .xls) veya CSV dosyası seçin.')->warning()->send();

            return;
        }

        $this->validate([
            'excelDosyasi' => ['file', 'mimes:xlsx,xls,csv,txt', 'max:15360'],
        ], [
            'excelDosyasi.mimes' => 'Yalnızca .xlsx, .xls veya .csv dosyaları yüklenebilir.',
            'excelDosyasi.max' => 'Excel dosyası en fazla 15 MB olabilir.',
        ]);

        $sonuc = EkipmanExcelIceAktarici::iceAktar($this->excelDosyasi->getRealPath(), $this->firma);

        $this->excelDosyasi = null;
        $this->topluHatalar = $sonuc['hatalar'];
        $this->topluOzet = "{$sonuc['basarili']} yeni ekipman eklendi, {$sonuc['guncellenen']} mevcut kayıt güncellendi.";

        Notification::make()
            ->title('Excel içe aktarım tamamlandı')
            ->body($this->topluOzet)
            ->color($sonuc['hatalar'] ? 'warning' : 'success')
            ->send();

        unset($this->tumEkipmanlar, $this->ekipmanlar, $this->ozet, $this->mevcutBolumler);
    }

    /** 2) Toplu metin / tablo yapıştırma ile ekipman ekleme. */
    public function topluMetinEkle(): void
    {
        if (! $this->firma) {
            Notification::make()->title('Önce bir firma seçin.')->warning()->send();

            return;
        }

        $satirlar = $this->topluMetinCoz();
        if (! $satirlar) {
            Notification::make()->title('Eklenecek geçerli satır bulunamadı.')->warning()->send();

            return;
        }

        $ek3Kalemler = EkipmanEk3Meta::kalemler();
        $eklenen = 0;
        $guncellenen = 0;

        foreach ($satirlar as $s) {
            $ek3Kod = $s['ek3_kalemi'] ?? EkipmanEk3Meta::metindenKodBul($s['ekipman_adi']) ?? 'T2_KALDIRMA_ILETME';
            $ek3Bilgi = $ek3Kalemler[$ek3Kod] ?? $ek3Kalemler['T2_KALDIRMA_ILETME'];
            $kategori = $ek3Bilgi['kategori'];
            $kategoriAdi = config("isg.periyodik_kontrol.kategoriler.{$kategori}.ad", 'Kaldırma & İletme Araçları');

            $notlar = EkipmanEk3Meta::birlestir([
                'ek3_kalemi' => $ek3Kod,
                'bolum' => $s['konum'] ?? '',
            ]);

            $veri = [
                'firma_id' => $this->firma->id,
                'kategori' => $kategori,
                'kategori_adi' => $kategoriAdi,
                'tip' => $ek3Bilgi['tip'] ?? ($s['tip'] ?: $s['ekipman_adi']),
                'ekipman_adi' => $s['ekipman_adi'],
                'marka_model' => $s['marka_model'],
                'seri_no' => $s['seri_no'],
                'konum' => $s['konum'],
                'yasal_standart' => $ek3Bilgi['standart'],
                'muayene_periyodu_ay' => max(1, (int) ($s['periyot_ay'] ?: $ek3Bilgi['periyot_ay'])),
                'son_muayene_tarihi' => $s['son_muayene_tarihi'],
                'sonuc' => $s['son_muayene_tarihi'] ? 'uygun' : 'bekliyor',
                'ozel_notlar' => $notlar,
                'aktif' => true,
            ];

            $mevcut = filled($s['seri_no'])
                ? IsEkipmani::where('firma_id', $this->firma->id)->where('seri_no', $s['seri_no'])->first()
                : IsEkipmani::where('firma_id', $this->firma->id)->where('ekipman_adi', $s['ekipman_adi'])->first();

            if ($mevcut) {
                $mevcut->update(array_filter($veri, fn ($v) => $v !== null));
                $guncellenen++;
            } else {
                IsEkipmani::create($veri);
                $eklenen++;
            }
        }

        $this->topluMetin = '';
        $this->topluHatalar = [];
        $this->topluOzet = "{$eklenen} yeni ekipman eklendi, {$guncellenen} mevcut ekipman güncellendi.";

        Notification::make()
            ->title('Toplu ekipman ekleme tamamlandı')
            ->body($this->topluOzet)
            ->success()
            ->send();

        unset($this->tumEkipmanlar, $this->ekipmanlar, $this->ozet, $this->mevcutBolumler);
    }

    public function qrPasaportIndir(int $id): ?StreamedResponse
    {
        if (! $this->firma) {
            return null;
        }

        $e = IsEkipmani::where('firma_id', $this->firma->id)->find($id);
        if (! $e) {
            return null;
        }

        $meta = EkipmanEk3Meta::oku($e);

        return EkipmanPasaportUretici::pdf($e, $meta['ekipnet_no'] ?: $e->rapor_no);
    }

    public function sablonIndir(): StreamedResponse
    {
        return EkipmanExcelIceAktarici::sablonIndir();
    }

    public function excelIndir(): ?StreamedResponse
    {
        if (! $this->firma) {
            return null;
        }

        $kontrol = PeriyodikKontrolModel::firstOrCreate(['firma_id' => $this->firma->id]);

        return PeriyodikKontrolUretici::excel($kontrol);
    }

    public function pdfIndir(): ?StreamedResponse
    {
        if (! $this->firma) {
            return null;
        }

        $kontrol = PeriyodikKontrolModel::firstOrCreate(['firma_id' => $this->firma->id]);

        return PeriyodikKontrolUretici::pdf($kontrol);
    }

    /**
     * Yapıştırılan çok satırlı ekipman listesini çözer.
     * Biçim: "Ekipman Adı ; EK-III / Tür ; Marka Model ; Seri No ; Bölüm/Konum ; Son Muayene ; Periyot Ay"
     * veya yalnız "Ekipman Adı".
     *
     * @return array<int, array{ekipman_adi: string, ek3_kalemi: ?string, tip: ?string, marka_model: ?string, seri_no: ?string, konum: ?string, son_muayene_tarihi: ?string, periyot_ay: ?int}>
     */
    private function topluMetinCoz(): array
    {
        $ham = trim($this->topluMetin);
        if ($ham === '') {
            return [];
        }

        $sonuc = [];
        foreach (preg_split('/\r?\n/', $ham) as $satir) {
            $satir = trim($satir);
            if ($satir === '' || str_starts_with($satir, '#')) {
                continue;
            }

            $parcalar = array_map('trim', preg_split('/[\t;|]+/', $satir) ?: [$satir]);
            $ad = $parcalar[0] ?? '';
            if (mb_strlen($ad) < 2) {
                continue;
            }

            $ek3 = null;
            $tip = null;
            $markaModel = null;
            $seriNo = null;
            $konum = null;
            $sonMuayene = null;
            $periyotAy = null;

            foreach (array_slice($parcalar, 1) as $idx => $p) {
                if ($p === '') {
                    continue;
                }

                if ($sonMuayene === null && preg_match('/^(\d{2})[.\/-](\d{2})[.\/-](\d{4})$|^(\d{4})-(\d{2})-(\d{2})$/', $p)) {
                    $sonMuayene = $this->tarihNormalize($p);

                    continue;
                }

                if ($periyotAy === null && preg_match('/^(\d{1,2})\s*(ay)?$/iu', $p, $pm) && (int) $pm[1] >= 1 && (int) $pm[1] <= 60) {
                    $periyotAy = (int) $pm[1];

                    continue;
                }

                if ($ek3 === null && ($bulunan = EkipmanEk3Meta::metindenKodBul($p))) {
                    $ek3 = $bulunan;
                    if (! str_starts_with(strtoupper($p), 'T')) {
                        $tip = $p;
                    }

                    continue;
                }

                if ($idx === 0 && $tip === null) {
                    $tip = $p;
                } elseif ($markaModel === null) {
                    $markaModel = $p;
                } elseif ($seriNo === null) {
                    $seriNo = $p;
                } elseif ($konum === null) {
                    $konum = $p;
                }
            }

            $sonuc[] = [
                'ekipman_adi' => $ad,
                'ek3_kalemi' => $ek3,
                'tip' => $tip,
                'marka_model' => $markaModel,
                'seri_no' => $seriNo,
                'konum' => $konum,
                'son_muayene_tarihi' => $sonMuayene,
                'periyot_ay' => $periyotAy,
            ];
        }

        return $sonuc;
    }

    private function tarihNormalize(?string $deger): ?string
    {
        $deger = trim((string) $deger);
        if ($deger === '') {
            return null;
        }

        try {
            return Carbon::parse($deger)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }
}
