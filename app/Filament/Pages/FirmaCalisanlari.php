<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\SinirliErisim;
use App\Models\Calisan;
use App\Models\Firma;
use App\Support\CalisanExcelIceAktarici;
use App\Support\CalisanListesiUretici;
use App\Support\SgkIseGirisOkuyucu;
use BackedEnum;
use Carbon\Carbon;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use UnitEnum;

/**
 * Tek Firma Çalışan Listesi — İSG Studio `/calisanlar#calisan-dosya` sadeliğinde:
 * 1) 3'lü Toplu Ekleme: Excel/CSV Yükle · Toplu Metin/Tablo Yapıştır · SGK İşe Giriş PDF Yükle
 * 2) 4 Sütunlu Tekil "+ Yeni çalışan ekle" (13 alan + 3308 genç işçi notu)
 * 3) Canlı arama, durum filtresi, hızlı düzenleme/pasif yapma ve Excel/PDF dışa aktarım.
 */
class FirmaCalisanlari extends Page
{
    use SinirliErisim;
    use WithFileUploads;

    protected string $view = 'filament.pages.firma-calisanlari';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-users';

    protected static string|UnitEnum|null $navigationGroup = 'Firmalar';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'firma-calisanlari';

    protected static ?string $title = 'Çalışan Listesi';

    protected static ?string $navigationLabel = 'Çalışan Listesi';

    public static function canAccess(): bool
    {
        $kullanici = Filament::auth()->user();

        return $kullanici instanceof \App\Models\User
            && (bool) ($kullanici->aktif ?? true)
            && ! $kullanici->hekimMi()
            && ($kullanici->sayfaErisimiVarMi('firma-calisanlari') || $kullanici->sayfaErisimiVarMi('calisan'));
    }

    public const EGITIM_DURUMLARI = [
        '' => 'Seçilmedi',
        'Okuryazar değil' => 'Okuryazar değil',
        'Okuryazar' => 'Okuryazar',
        'İlkokul' => 'İlkokul',
        'Ortaokul' => 'Ortaokul',
        'Lise' => 'Lise',
        'Ön lisans' => 'Ön lisans',
        'Lisans' => 'Lisans',
        'Yüksek lisans / doktora' => 'Yüksek lisans / doktora',
    ];

    #[Url(as: 'firma')]
    public ?int $firmaId = null;

    // Açılır paneller
    public bool $topluAcik = true;

    public string $topluSekme = 'excel'; // excel | metin | sgk

    public bool $yeniFormAcik = false;

    // --- Toplu: Excel ---
    public ?TemporaryUploadedFile $excelDosyasi = null;

    public bool $eksikleriPasifeAl = false;

    /** @var array<int, string> */
    public array $topluHatalar = [];

    public ?string $topluOzet = null;

    // --- Toplu: Metin / Tablo Yapıştır ---
    public string $topluMetin = '';

    // --- Toplu: SGK İşe Giriş PDF ---
    /** @var array<int, TemporaryUploadedFile> */
    public array $sgkDosyalari = [];

    // --- Tekil "+ Yeni çalışan ekle" / Düzenle formu ---
    public ?int $duzenlenenId = null;

    public ?string $tcNo = null;

    public string $ad = '';

    public string $soyad = '';

    public ?string $dogumTarihi = null;

    public string $cinsiyet = '';

    public ?string $iseGirisTarihi = null;

    public ?string $meslekKodu = null;

    public string $egitimDurumu = '';

    public ?string $sicilNo = null;

    public ?string $telefon = null;

    public ?string $gorevi = null;

    public ?string $bolumu = null;

    public ?string $sube = null;

    public ?string $kanGrubu = null;

    public bool $mesleki3308 = false;

    public bool $agirTehlikeli = false;

    // --- Liste filtreleri ---
    public string $arama = '';

    public string $durumFiltre = 'aktif'; // aktif | pasif | tumu

    /** @var array<int, int|string> */
    public array $seciliIdler = [];

    public function topluDurumDegistir(bool $aktifYap): void
    {
        if (! $this->firma || ! $this->seciliIdler) {
            return;
        }

        $idler = array_map('intval', $this->seciliIdler);
        $adet = Calisan::where('firma_id', $this->firma->id)->whereIn('id', $idler)->update(['aktif' => $aktifYap]);
        $this->seciliIdler = [];
        Notification::make()->title($adet.' çalışan '.($aktifYap ? 'aktife alındı' : 'pasife alındı'))->success()->send();
        unset($this->calisanlar, $this->aktifSayi);
    }

    public function mount(): void
    {
        if ($firmaId = request()->integer('firma') ?: \App\Support\KomutaFirma::baslangic($this->firmalar)) {
            $this->firmaId = $firmaId;
            \App\Support\KomutaFirma::sec($this->firmaId);
        }
    }

    public function updatedFirmaId(): void
    {
        \App\Support\KomutaFirma::sec($this->firmaId);
        $this->formTemizle();
        $this->topluHatalar = [];
        $this->topluOzet = null;
        unset($this->firma, $this->calisanlar, $this->aktifSayi, $this->mevcutBolumler);
    }

    #[Computed]
    public function firmalar(): array
    {
        return Firma::query()
            ->calismaPortfoyu()
            ->where('aktif', true)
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
    public function aktifSayi(): int
    {
        return $this->firma ? $this->firma->calisanlar()->where('aktif', true)->count() : 0;
    }

    /** @return array<int, string> */
    #[Computed]
    public function mevcutBolumler(): array
    {
        if (! $this->firma) {
            return [];
        }

        return $this->firma->calisanlar()
            ->whereNotNull('departman')
            ->where('departman', '!=', '')
            ->distinct()
            ->orderBy('departman')
            ->pluck('departman')
            ->all();
    }

    /** @return Collection<int, Calisan> */
    #[Computed]
    public function calisanlar(): Collection
    {
        if (! $this->firma) {
            return collect();
        }

        $q = trim($this->arama);

        return $this->firma->calisanlar()
            ->when($this->durumFiltre === 'aktif', fn ($s) => $s->where('aktif', true))
            ->when($this->durumFiltre === 'pasif', fn ($s) => $s->where('aktif', false))
            ->when($q !== '', function ($s) use ($q): void {
                $t = '%'.$q.'%';
                $s->where(fn ($sub) => $sub
                    ->where('ad_soyad', 'like', $t)
                    ->orWhere('tc', 'like', $t)
                    ->orWhere('gorev', 'like', $t)
                    ->orWhere('departman', 'like', $t)
                    ->orWhere('telefon', 'like', $t));
            })
            ->orderByDesc('aktif')
            ->orderBy('ad_soyad')
            ->get();
    }

    #[Computed]
    public function topluMetinSatirSayisi(): int
    {
        return count(static::topluMetinAyristir($this->topluMetin));
    }

    /*
    |--------------------------------------------------------------------------
    | 1. Excel Şablonu & Excel/CSV Toplu Yükleme
    |--------------------------------------------------------------------------
    */

    public function sablonIndir()
    {
        return CalisanExcelIceAktarici::sablonIndir();
    }

    public function excelYukle(): void
    {
        if (! $this->firma) {
            Notification::make()->title('Önce bir firma seçin')->danger()->send();

            return;
        }

        if (! $this->excelDosyasi) {
            Notification::make()->title('Lütfen bir .xlsx / .xls / .csv dosyası seçin')->warning()->send();

            return;
        }

        $this->validate([
            'excelDosyasi' => ['file', 'mimes:xlsx,xls,csv,txt', 'max:15360'],
        ], [
            'excelDosyasi.mimes' => 'Yalnızca .xlsx, .xls veya .csv dosyaları yüklenebilir.',
            'excelDosyasi.max' => 'Excel dosyası en fazla 15 MB olabilir.',
        ]);

        $sonuc = CalisanExcelIceAktarici::iceAktar($this->excelDosyasi->getRealPath(), $this->firma->id, $this->eksikleriPasifeAl);
        $this->topluHatalar = $sonuc['hatalar'];
        $this->topluOzet = "{$sonuc['basarili']} çalışan eklendi/güncellendi"
            .($sonuc['pasife'] > 0 ? ", {$sonuc['pasife']} çalışan pasife alındı" : '')
            .(count($sonuc['hatalar']) > 0 ? ', '.count($sonuc['hatalar']).' satırda uyarı/hata.' : '.');

        $this->excelDosyasi = null;
        $this->yenile();

        if ($sonuc['basarili'] > 0) {
            Notification::make()->title('Excel yüklemesi tamamlandı')->body($this->topluOzet)->success()->send();
        } else {
            Notification::make()->title('Excel\'den kayıt aktarılamadı')->body($sonuc['hatalar'][0] ?? 'Dosya içeriğini kontrol edin.')->danger()->send();
        }
    }

    /*
    |--------------------------------------------------------------------------
    | 2. Toplu Metin / Tablo Yapıştırarak Ekleme
    |--------------------------------------------------------------------------
    */

    /**
     * Yapıştırılan çok satırlı metni çalışan dizisine çevirir.
     * Desteklenen ayraçlar: Tab (\t), noktalı virgül (;), virgül (,) veya tek başına Ad Soyad.
     * Sütun sırası: Ad Soyad | TC (11 hane, otomatik tanınır) | Görev | Bölüm | Telefon | İşe Giriş
     *
     * @return array<int, array{ad_soyad: string, tc: ?string, gorev: ?string, departman: ?string, telefon: ?string, ise_giris: ?string}>
     */
    public static function topluMetinAyristir(string $metin): array
    {
        $satirlar = preg_split("/\r?\n/", trim($metin)) ?: [];
        $sonuc = [];

        foreach ($satirlar as $ham) {
            $ham = trim($ham);
            if ($ham === '') {
                continue;
            }

            // Ayraç tespiti: önce Tab, sonra ; sonra ,
            $parcalar = match (true) {
                str_contains($ham, "\t") => array_map('trim', explode("\t", $ham)),
                str_contains($ham, ';') => array_map('trim', explode(';', $ham)),
                str_contains($ham, ',') => array_map('trim', explode(',', $ham)),
                default => [$ham],
            };

            // Başlık satırını otomatik atla
            $ilkKucuk = mb_strtolower($parcalar[0] ?? '', 'UTF-8');
            if (in_array($ilkKucuk, ['ad soyad', 'adı soyadı', 'adi soyadi', 'ad', 'isim', 'tc', 't.c. kimlik no', 'tc kimlik no'], true)) {
                continue;
            }

            $adSoyad = '';
            $tc = null;
            $gorev = null;
            $departman = null;
            $telefon = null;
            $iseGiris = null;

            // Eğer ilk sütun 11 haneli TC ise ikinci sütun Ad Soyad'dır
            $ilkRakam = preg_replace('/\D+/', '', $parcalar[0] ?? '');
            if (strlen($ilkRakam) === 11 && isset($parcalar[1]) && $parcalar[1] !== '') {
                $tc = $ilkRakam;
                $adSoyad = $parcalar[1];
                $kalan = array_slice($parcalar, 2);
            } else {
                $adSoyad = $parcalar[0] ?? '';
                $kalan = array_slice($parcalar, 1);
            }

            $adSoyad = trim(preg_replace('/\s+/', ' ', $adSoyad));
            if ($adSoyad === '') {
                continue;
            }

            $metinAlanlar = [];
            foreach ($kalan as $p) {
                if ($p === '') {
                    continue;
                }
                $rakam = preg_replace('/\D+/', '', $p);
                if ($tc === null && strlen($rakam) === 11 && preg_match('/^\d{11}$/', $rakam)) {
                    $tc = $rakam;

                    continue;
                }
                if ($telefon === null && strlen($rakam) >= 10 && strlen($rakam) <= 12 && preg_match('/^(0?5\d{9}|905\d{9})$/', $rakam)) {
                    $telefon = $p;

                    continue;
                }
                if ($iseGiris === null && preg_match('/^(\d{2}[.\/-]\d{2}[.\/-]\d{4}|\d{4}-\d{2}-\d{2})$/', $p)) {
                    try {
                        $iseGiris = Carbon::parse(str_replace('/', '.', $p))->toDateString();

                        continue;
                    } catch (\Throwable) {
                    }
                }
                $metinAlanlar[] = $p;
            }

            $gorev = $metinAlanlar[0] ?? null;
            $departman = $metinAlanlar[1] ?? null;

            $sonuc[] = [
                'ad_soyad' => $adSoyad,
                'tc' => $tc,
                'gorev' => $gorev,
                'departman' => $departman,
                'telefon' => $telefon,
                'ise_giris' => $iseGiris,
            ];
        }

        return $sonuc;
    }

    public function topluMetinEkle(): void
    {
        if (! $this->firma) {
            Notification::make()->title('Önce bir firma seçin')->danger()->send();

            return;
        }

        $satirlar = static::topluMetinAyristir($this->topluMetin);
        if ($satirlar === []) {
            Notification::make()->title('Eklenecek geçerli satır bulunamadı')->warning()->send();

            return;
        }

        $eklenen = 0;
        $guncellenen = 0;
        $mevcutlar = $this->firma->calisanlar()->get();

        foreach ($satirlar as $s) {
            $mevcut = null;
            if ($s['tc']) {
                $mevcut = $mevcutlar->firstWhere('tc', $s['tc']);
            }
            if (! $mevcut) {
                $norm = mb_strtolower($s['ad_soyad'], 'UTF-8');
                $mevcut = $mevcutlar->first(fn (Calisan $c) => mb_strtolower(trim((string) $c->ad_soyad), 'UTF-8') === $norm);
            }

            $veri = array_filter([
                'ad_soyad' => $s['ad_soyad'],
                'tc' => $s['tc'],
                'gorev' => $s['gorev'],
                'departman' => $s['departman'],
                'telefon' => $s['telefon'],
                'ise_giris' => $s['ise_giris'],
            ], fn ($v) => $v !== null && $v !== '');

            if ($mevcut) {
                $mevcut->update([...$veri, 'aktif' => true]);
                $guncellenen++;
            } else {
                $yeni = Calisan::create([
                    'firma_id' => $this->firma->id,
                    'aktif' => true,
                    ...$veri,
                ]);
                $mevcutlar->push($yeni);
                $eklenen++;
            }
        }

        $this->topluMetin = '';
        $this->topluHatalar = [];
        $this->topluOzet = "{$eklenen} yeni çalışan eklendi".($guncellenen > 0 ? ", {$guncellenen} mevcut çalışan güncellendi." : '.');
        $this->yenile();

        Notification::make()->title('Toplu ekleme tamamlandı')->body($this->topluOzet)->success()->send();
    }

    /*
    |--------------------------------------------------------------------------
    | 3. SGK İşe Giriş Bildirgesi PDF Toplu Yükleme
    |--------------------------------------------------------------------------
    */

    public function sgkPdfYukle(): void
    {
        if (! $this->firma) {
            Notification::make()->title('Önce bir firma seçin')->danger()->send();

            return;
        }

        if ($this->sgkDosyalari === []) {
            Notification::make()->title('En az bir SGK İşe Giriş Bildirgesi PDF seçin')->warning()->send();

            return;
        }

        $yollar = collect($this->sgkDosyalari)->map(fn ($f) => $f->getRealPath())->filter()->values()->all();
        $cikarilan = SgkIseGirisOkuyucu::dosyalardanCikar($yollar);

        if ($cikarilan === []) {
            Notification::make()->title('SGK PDF\'inden çalışan bilgisi okunamadı')->warning()->send();

            return;
        }

        $sonuc = SgkIseGirisOkuyucu::firmayaKaydet($this->firma, $cikarilan);
        $this->sgkDosyalari = [];
        $eklenen = (int) ($sonuc['eklenen'] ?? 0);
        $guncellenen = (int) ($sonuc['guncellenen'] ?? 0);
        $this->topluOzet = "SGK PDF'inden {$eklenen} yeni çalışan eklendi, {$guncellenen} kayıt güncellendi.";
        $this->yenile();

        Notification::make()->title('SGK İşe Giriş aktarımı tamamlandı')->body($this->topluOzet)->success()->send();
    }

    /*
    |--------------------------------------------------------------------------
    | 4. Tekil "+ Yeni çalışan ekle" / Düzenle / Pasife Al / Sil
    |--------------------------------------------------------------------------
    */

    public function calisanKaydet(bool $yeniAc = false): void
    {
        if (! $this->firma) {
            Notification::make()->title('Önce bir firma seçin')->danger()->send();

            return;
        }

        $ad = trim($this->ad);
        $soyad = trim($this->soyad);
        $adSoyad = trim($ad.' '.$soyad);

        if ($adSoyad === '') {
            Notification::make()->title('Adı alanı zorunludur')->danger()->send();

            return;
        }

        $tc = preg_replace('/\D+/', '', (string) $this->tcNo);
        if ($tc !== '' && strlen($tc) !== 11) {
            Notification::make()->title('T.C. Kimlik No 11 haneli olmalıdır')->danger()->send();

            return;
        }

        $notParcalari = [];
        if (filled($this->sicilNo)) {
            $notParcalari[] = 'Sicil No: '.trim((string) $this->sicilNo);
        }
        if (filled($this->meslekKodu)) {
            $notParcalari[] = 'Meslek Kodu: '.trim((string) $this->meslekKodu);
        }
        if (filled($this->egitimDurumu)) {
            $notParcalari[] = 'Eğitim: '.$this->egitimDurumu;
        }
        if ($this->mesleki3308) {
            $notParcalari[] = '3308 s.K. mesleki/teknik eğitim mezunu';
        }

        $veri = [
            'firma_id' => $this->firma->id,
            'ad_soyad' => $adSoyad,
            'tc' => $tc !== '' ? $tc : null,
            'dogum_tarihi' => $this->dogumTarihi ?: null,
            'cinsiyet' => in_array($this->cinsiyet, ['kadin', 'erkek'], true) ? $this->cinsiyet : null,
            'ise_giris' => $this->iseGirisTarihi ?: null,
            'gorev' => trim((string) $this->gorevi) ?: (trim((string) $this->meslekKodu) ?: null),
            'departman' => trim((string) $this->bolumu) ?: null,
            'sube' => trim((string) $this->sube) ?: null,
            'kan_grubu' => trim((string) $this->kanGrubu) ?: null,
            'telefon' => trim((string) $this->telefon) ?: null,
            'agir_tehlikeli_iste' => $this->agirTehlikeli,
            'notlar' => $notParcalari !== [] ? implode(' · ', $notParcalari) : null,
            'aktif' => true,
        ];

        if ($this->duzenlenenId && $kayit = $this->firma->calisanlar()->find($this->duzenlenenId)) {
            $guncelle = $veri;
            // Düzenlemede mevcut aktif/pasif durumunu koru; ek not alanları boşsa eski notları ezme.
            $guncelle['aktif'] = (bool) $kayit->aktif;
            if ($notParcalari === [] && filled($kayit->notlar)) {
                $guncelle['notlar'] = $kayit->notlar;
            }
            $kayit->update($guncelle);
            $mesaj = "{$adSoyad} güncellendi";
        } else {
            Calisan::create($veri);
            $mesaj = "{$adSoyad} çalışan listesine eklendi";
        }

        $this->formTemizle();
        $this->yeniFormAcik = $yeniAc;
        $this->yenile();

        Notification::make()->title($mesaj)->success()->send();
    }

    public function duzenle(int $id): void
    {
        $c = $this->firma?->calisanlar()->find($id);
        if (! $c) {
            return;
        }

        $parcalar = preg_split('/\s+/', trim((string) $c->ad_soyad)) ?: [''];
        $soyad = count($parcalar) > 1 ? array_pop($parcalar) : '';
        $ad = implode(' ', $parcalar);

        $this->duzenlenenId = $c->id;
        $this->tcNo = $c->tc;
        $this->ad = $ad;
        $this->soyad = $soyad;
        $this->dogumTarihi = $c->dogum_tarihi?->toDateString();
        $this->cinsiyet = (string) ($c->cinsiyet ?? '');
        $this->iseGirisTarihi = $c->ise_giris?->toDateString();
        $this->telefon = $c->telefon;
        $this->gorevi = $c->gorev;
        $this->bolumu = $c->departman;
        $this->sube = $c->sube;
        $this->kanGrubu = $c->kan_grubu;
        $this->agirTehlikeli = (bool) $c->agir_tehlikeli_iste;
        $this->mesleki3308 = str_contains((string) $c->notlar, '3308');
        $this->yeniFormAcik = true;
    }

    public function formTemizle(): void
    {
        $this->reset(
            'duzenlenenId', 'tcNo', 'ad', 'soyad', 'dogumTarihi', 'cinsiyet',
            'iseGirisTarihi', 'meslekKodu', 'egitimDurumu', 'sicilNo',
            'telefon', 'gorevi', 'bolumu', 'sube', 'kanGrubu', 'mesleki3308', 'agirTehlikeli'
        );
    }

    public function durumDegistir(int $id): void
    {
        if ($c = $this->firma?->calisanlar()->find($id)) {
            $yeni = ! $c->aktif;
            $c->update([
                'aktif' => $yeni,
                'isten_cikis' => $yeni ? null : ($c->isten_cikis ?: now()->toDateString()),
            ]);
            $this->yenile();
            Notification::make()->title($c->ad_soyad.' '.($yeni ? 'aktif edildi' : 'pasife alındı'))->success()->send();
        }
    }

    public function sil(int $id): void
    {
        if ($c = $this->firma?->calisanlar()->find($id)) {
            $ad = $c->ad_soyad;
            $c->delete();
            $this->yenile();
            Notification::make()->title("{$ad} silindi")->success()->send();
        }
    }

    public function excelIndir()
    {
        return $this->firma ? CalisanListesiUretici::excel($this->firma, $this->durumFiltre) : null;
    }

    public function pdfIndir()
    {
        return $this->firma ? CalisanListesiUretici::pdf($this->firma, $this->durumFiltre) : null;
    }

    private function yenile(): void
    {
        unset($this->calisanlar, $this->aktifSayi, $this->mevcutBolumler);
    }
}
