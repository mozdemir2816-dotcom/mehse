<?php

namespace App\Filament\Pages;

use App\Support\HapBolum1Servisi;
use App\Support\HapEkipVeTatbikatServisi;
use App\Support\HapFiloVeKanServisi;
use App\Support\HapFormIndirmeServisi;
use App\Support\HapIkPersonelServisi;
use App\Support\HapKolaylikServisi;
use App\Support\HapKrizVeAltyapiServisi;
use App\Support\HapOfisGorevleriServisi;
use App\Support\HapOyeTebligServisi;
use App\Support\HapRehberVeArsivServisi;
use App\Support\HapWordTabloServisi;
use App\Support\HapYeniYilSihirbaziServisi;
use App\Support\HapYonetimServisi;
use App\Support\HapYoraVeBakimServisi;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\File;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\WithFileUploads;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;
use UnitEnum;

/**
 * Bursa Şehir Hastanesi HAP (Hastane Afet ve Acil Durum Planı) Yıllık Yönetim Paneli.
 * Yalnızca sahip hesap ve sahip tarafından Kullanıcı Yönetimi üzerinden özel olarak
 * "HAP Tam Yetki" verilen aktif kullanıcılar erişir (SinirliErisim kasıtlı kullanılmaz).
 */
class HapYonetimi extends Page
{
    use WithFileUploads;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return (bool) ($user && $user->hapErisimiVarMi());
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess();
    }

    protected string $view = 'filament.pages.hap-yonetimi';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-building-office-2';

    protected static string|UnitEnum|null $navigationGroup = '2. Zorunlu Plan ve Dokümanlar';

    protected static ?int $navigationSort = 5;

    protected static ?string $slug = 'hap-yonetimi';

    protected static ?string $title = 'HAP — Hastane Afet ve Acil Durum Planı';

    protected static ?string $navigationLabel = 'HAP (Hastane Afet Planı)';

    public const SEKMELER = [
        'ofis' => '0. Ofis Görevlerim',
        'ayarlar' => '1. Yıllık Ayarlar',
        'oye' => '2. OYE & Şema',
        'sorumlular' => '3. Birim Sorumluları',
        'fiziki' => '4. Yatak & Fiziki',
        'envanter' => '5. Personel & Envanter',
        'bolum1' => '6. Bölüm 1 Tabloları',
        'mevzuat' => '7. Mevzuat & Komisyon',
        'ekipler' => '8. Ekipler, Eğitim & Tatbikat',
        'teblig' => '9. OYE Görev & Tebliğ',
        'kriz' => '10. Canlı OYM & Kriz',
        'altyapi' => '11. 72 Saat & Protokoller',
        'eylem' => '12. Eylem, KAISER & EBYS',
        'eksikler' => '13. Eksikler & Teyit',
        'cikti' => '14. Devir, Excel & Word',
        'word' => '15. Word Tablo Takibi',
        'sihirbaz' => '16. Yeni Yıl Sihirbazı',
    ];

    #[Url(as: 'sekme', history: true, except: 'ofis')]
    public string $aktifSekme = 'ofis';

    /** Ofis Görevlerim: görev notları (kod => not) ve personel değişikliği bildirimi */
    public array $ofisNotlar = [];

    public bool $ofisDegisimIdari = false;

    public string $ofisDegisimKisi = '';

    public string $ofisDegisimEski = '';

    public string $ofisDegisimYeni = '';

    public string $ofisDegisimNeden = '';

    public string $ofisYeniDegisiklikKonu = '';

    /** @var array<string, mixed> */
    public array $veri = [];

    /** OYE Tebliğ Merkezinde seçili yönetici ve senaryo */
    public string $seciliOyeId = 'OYE-01';

    public string $seciliSenaryo = 'tumu';

    /** @var array<string, mixed> İmzalı tebliğ föyü yüklemeleri (anahtar: "OYE-01_asil") */
    public array $imzaliFoylar = [];

    /** Canlı OYM Karar Günlüğü (Form-04) hızlı giriş alanları */
    public string $yeniKararPozisyon = 'HAP Başkanı';

    public string $yeniKararBirim = 'OYM';

    public string $yeniKararMetin = '';

    /** Master Excel (.xlsx) içe aktarma ve fark önizleme durumu */
    public $yuklenecekExcel = null;

    /** @var array<int, array{sekme: string, alan: string, eski: string, yeni: string}> */
    public array $excelFarkOnizleme = [];

    /** @var array<string, mixed>|null */
    public ?array $excelBekleyenVeri = null;

    /** Birimlere EBYS Veri Talep Yazısı seçili birim kodu */
    public string $seciliTalepBirimi = 'ik';

    /** Bölüm 1 Asansör envanteri (92 asansör) filtreleri */
    public string $asansorBlokFiltre = 'TUMU';

    public string $asansorArama = '';

    /** Modül 1 Bina Acil Durum Ekipleri filtreleri */
    public string $ekipTurFiltre = 'TUMU';

    public string $ekipArama = '';

    /** Tatbikat senaryosuna göre otomatik form & sorumlu dağıtım matrisi */
    public string $seciliTatbikatSenaryo = 'sel';

    public string $tatbikatFormGorunum = 'kisiye';

    /** Modül 2 İK Personel, Branş & GSM/KVKK Excel denetimi */
    public string $ikBransArama = '';

    public $yuklenecekIkExcel = null;

    public $yuklenecekGsmExcel = null;

    /** @var array<string, mixed> */
    public array $gsmDenetimSonucu = [];

    /** Modül 5 & 6: Form-47 Rehber, Evrak Kasası ve Yönetici Değişikliği Sihirbazı */
    public string $rehberArama = '';

    public string $evrakYili = '2027';

    public string $evrakKategori = 'Kroki & Harita (EK 4-D / EK 4-R)';

    public string $evrakBaslik = '';

    public $yuklenecekEvrak = null;

    public string $degisimOyeId = 'OYE-01';

    public string $degisimRol = 'asil';

    public string $degisimYeniAd = '';

    public string $degisimYeniUnvan = '';

    public string $degisimYeniTel = '';

    public string $degisimYeniEmail = '';

    public string $degisimNedeni = 'İdari görev değişikliği (Yönetmelik Md. 15/1)';

    public string $sonDegisimEbys = '';

    /** Yeni veya güncellenmiş .docx şablonu yüklemek için. */
    public $yuklenecekModul = null;

    /** @var array<int, array<string, mixed>> Son Word üretim özeti */
    public array $sonUretimOzeti = [];

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);

        $this->veri = HapYonetimServisi::veriOku();
        if (! array_key_exists($this->aktifSekme, self::SEKMELER)) {
            $this->aktifSekme = 'ofis';
        }
    }

    /** @return array<string, mixed> */
    #[Computed]
    public function ofisGorevleri(): array
    {
        return HapOfisGorevleriServisi::liste($this->veri);
    }

    private function isleyenAdi(): string
    {
        return (string) (auth()->user()?->name ?: 'HAP Ofisi');
    }

    public function ofisGorevIsaretle(string $kod): void
    {
        try {
            $this->veri = HapOfisGorevleriServisi::isaretle($this->veri, $kod, (string) ($this->ofisNotlar[$kod] ?? ''), $this->isleyenAdi());
            $yapildi = (bool) ($this->veri['ofis_gorevleri'][$kod]['yapildi'] ?? false);
            $baslik = (string) (HapOfisGorevleriServisi::tanimlar()[$kod]['baslik'] ?? $kod);
            $this->veri = HapYonetimServisi::veriKaydet($this->veri, 'Ofis Görevi '.($yapildi ? 'Tamamlandı' : 'Geri Alındı'), $baslik);
            unset($this->ofisGorevleri, $this->mevzuat);
            Notification::make()->title($yapildi ? 'Görev tamamlandı olarak işaretlendi' : 'Görev yeniden bekliyor')->body($baslik)->success()->send();
        } catch (Throwable $e) {
            Notification::make()->title('İşaretlenemedi')->body($e->getMessage())->danger()->send();
        }
    }

    public function ofisEkipDegisikligiBildir(): void
    {
        if ($this->ofisDegisimIdari) {
            // Md. 15/1: idari (OYE/şema) değişikliği anında işlenir — mevcut sihirbaz
            $this->aktifSekme = 'oye';
            Notification::make()->title('İdari görev değişikliği anında işlenir')
                ->body('OYE sekmesindeki Yönetici Değişikliği Sihirbazı ile kaydedin; Tablo 2 ve tebliğ kendiliğinden güncellenir.')
                ->info()->send();

            return;
        }

        try {
            $this->veri = HapOfisGorevleriServisi::ekipDegisikligiEkle($this->veri, [
                'kisi' => $this->ofisDegisimKisi,
                'eski_gorev' => $this->ofisDegisimEski,
                'yeni_gorev' => $this->ofisDegisimYeni,
                'neden' => $this->ofisDegisimNeden,
            ]);
            $this->veri = HapYonetimServisi::veriKaydet($this->veri, 'Ekip Değişikliği Bildirildi (Md. 15/1)', $this->ofisDegisimKisi);
            $this->ofisDegisimKisi = $this->ofisDegisimEski = $this->ofisDegisimYeni = $this->ofisDegisimNeden = '';
            unset($this->ofisGorevleri);
            Notification::make()->title('Ekip değişikliği bekleyen listeye eklendi')->body('Temmuz / Ocak toplu güncellemesinde Tablo 2’ye işlenecek.')->success()->send();
        } catch (Throwable $e) {
            Notification::make()->title('Eklenemedi')->body($e->getMessage())->warning()->send();
        }
    }

    public function ofisEkipDegisikligiSil(int $index): void
    {
        $liste = (array) ($this->veri['bekleyen_ekip_degisiklikleri'] ?? []);
        if (! isset($liste[$index])) {
            return;
        }
        $kisi = (string) ($liste[$index]['kisi'] ?? '');
        unset($liste[$index]);
        $this->veri['bekleyen_ekip_degisiklikleri'] = array_values($liste);
        $this->veri = HapYonetimServisi::veriKaydet($this->veri, 'Bekleyen Ekip Değişikliği Silindi', $kisi);
        unset($this->ofisGorevleri);
    }

    public function ofisEkipDegisiklikleriniIsle(): void
    {
        $sonuc = HapOfisGorevleriServisi::ekipDegisiklikleriniIsle($this->veri, $this->isleyenAdi());
        if ($sonuc['sayi'] === 0) {
            Notification::make()->title('Bekleyen ekip değişikliği yok')->info()->send();

            return;
        }
        $this->veri = HapYonetimServisi::veriKaydet($sonuc['veri'], 'Ekip Değişiklikleri Tablo 2’ye İşlendi (Md. 15/1)', "{$sonuc['sayi']} değişiklik");
        unset($this->ofisGorevleri);
        Notification::make()->title("{$sonuc['sayi']} değişiklik Tablo 2’ye işlendi")->body('Değişiklik çizelgesini inceleme makamına bildirmeyi unutmayın.')->success()->send();
    }

    public function ofisDegisiklikEkle(): void
    {
        $konu = trim($this->ofisYeniDegisiklikKonu);
        if ($konu === '') {
            Notification::make()->title('Değişikliğin konusunu yazın')->warning()->send();

            return;
        }
        $liste = (array) ($this->veri['degisiklik_kayitlari'] ?? []);
        $liste[] = [
            'no' => count($liste) + 1,
            'konu' => $konu,
            'tarih' => now()->timezone('Europe/Istanbul')->format('d.m.Y'),
            'isleyen' => $this->isleyenAdi(),
        ];
        $this->veri['degisiklik_kayitlari'] = $liste;
        $this->veri = HapYonetimServisi::veriKaydet($this->veri, 'Tablo 2 Değişiklik Kaydı Eklendi', $konu);
        $this->ofisYeniDegisiklikKonu = '';
    }

    public function ofisDegisiklikSil(int $index): void
    {
        $liste = (array) ($this->veri['degisiklik_kayitlari'] ?? []);
        if (! isset($liste[$index])) {
            return;
        }
        $konu = (string) ($liste[$index]['konu'] ?? '');
        unset($liste[$index]);
        $liste = array_values($liste);
        foreach ($liste as $i => $satir) {
            $liste[$i]['no'] = $i + 1;
        }
        $this->veri['degisiklik_kayitlari'] = $liste;
        $this->veri = HapYonetimServisi::veriKaydet($this->veri, 'Tablo 2 Değişiklik Kaydı Silindi', $konu);
    }

    // ───────────────────────── Word Tablo Takibi ─────────────────────────

    public string $wordSablon = '';

    public string $wordArama = '';

    public bool $wordYalnizOneri = true;

    public string $wordYeniAd = '';

    public int $wordYeniPeriyot = 6;

    public string $wordYeniSorumlu = '';

    public ?string $wordDuzenlenenId = null;

    /** @var array<int, array{durum: string, kaynak: ?int, hucreler: array<int, string>}> */
    public array $wordSatirlar = [];

    public string $wordMetinEski = '';

    public string $wordMetinYeni = '';

    public ?int $wordMetinSayisi = null;

    public function wordSablonYolu(): ?string
    {
        $adlar = array_column($this->sablonlar, 'ad');
        if ($adlar === []) {
            return null;
        }
        if (! in_array($this->wordSablon, $adlar, true)) {
            $this->wordSablon = (string) $adlar[0];
        }

        return HapYonetimServisi::sablonKlasoru().DIRECTORY_SEPARATOR.basename($this->wordSablon);
    }

    /** @return array{taranmis: bool, toplam: int, liste: list<array<string, mixed>>} */
    #[Computed]
    public function wordDizin(): array
    {
        $yol = $this->wordSablonYolu();
        $dizin = $yol !== null ? HapWordTabloServisi::dizin($yol, false) : [];
        $takipte = [];
        foreach ($this->wordTakip['tablolar'] as $t) {
            if (($t['sablon'] ?? '') === $this->wordSablon) {
                $takipte[(int) $t['sira']] = true;
            }
        }

        $ara = mb_strtolower(trim($this->wordArama), 'UTF-8');
        $liste = [];
        foreach ($dizin as $d) {
            if (isset($takipte[$d['sira']])) {
                continue;
            }
            $metin = mb_strtolower($d['baslik'].' '.$d['metin_ozet'], 'UTF-8');
            if ($ara !== '') {
                if (! str_contains($metin, $ara) && (string) $d['sira'] !== $ara) {
                    continue;
                }
            } elseif ($this->wordYalnizOneri) {
                $uygun = false;
                foreach (HapWordTabloServisi::ONERI_KELIMELERI as $k) {
                    if (str_contains($metin, $k)) {
                        $uygun = true;
                        break;
                    }
                }
                if (! $uygun) {
                    continue;
                }
            }
            $liste[] = $d;
            if (count($liste) >= 60) {
                break;
            }
        }

        return ['taranmis' => $dizin !== [], 'toplam' => count($dizin), 'liste' => $liste];
    }

    /** @return array{tablolar: array<string, array<string, mixed>>, metin_degisiklikleri: list<array<string, mixed>>} */
    #[Computed]
    public function wordTakip(): array
    {
        return HapWordTabloServisi::takipOku();
    }

    private function wordTazele(): void
    {
        unset($this->wordTakip, $this->wordDizin, $this->ofisGorevleri);
    }

    public function wordSablonuTara(): void
    {
        $yol = $this->wordSablonYolu();
        if ($yol === null) {
            Notification::make()->title('Önce “14. Devir, Excel & Word” sekmesinden HAP Word şablonu yükleyin')->warning()->send();

            return;
        }
        try {
            $dizin = HapWordTabloServisi::dizin($yol);
            $this->wordTazele();
            Notification::make()->title(count($dizin).' tablo bulundu')->body('Takip etmek istediğiniz tabloyu listeden “Takibe al” ile seçin.')->success()->send();
        } catch (Throwable $e) {
            Notification::make()->title('Şablon taranamadı')->body($e->getMessage())->danger()->send();
        }
    }

    public function wordTabloTakibeAl(int $sira): void
    {
        $yol = $this->wordSablonYolu();
        if ($yol === null) {
            return;
        }
        try {
            $kayit = HapWordTabloServisi::takibeAl($yol, $sira, $this->wordYeniAd, $this->wordYeniPeriyot, $this->wordYeniSorumlu);
            $this->wordYeniAd = '';
            $this->wordTazele();
            $this->wordTabloDuzenle($kayit['id']);
            Notification::make()->title('Tablo takibe alındı')->body($kayit['ad'])->success()->send();
        } catch (Throwable $e) {
            Notification::make()->title('Takibe alınamadı')->body($e->getMessage())->warning()->send();
        }
    }

    public function wordTabloDuzenle(?string $id): void
    {
        $t = $id !== null ? ($this->wordTakip['tablolar'][$id] ?? null) : null;
        $this->wordDuzenlenenId = $t !== null ? $id : null;
        $this->wordSatirlar = $t !== null ? array_values((array) $t['satirlar']) : [];
    }

    /** Düzenlenen tablonun sütun sayısı (en geniş satır). */
    public function wordSutunSayisi(): int
    {
        $n = 1;
        foreach ($this->wordSatirlar as $s) {
            $n = max($n, count((array) ($s['hucreler'] ?? [])));
        }

        return $n;
    }

    public function wordSatirEkle(): void
    {
        if ($this->wordDuzenlenenId === null) {
            return;
        }
        $son = end($this->wordSatirlar);
        $hucre = $son !== false ? count((array) $son['hucreler']) : $this->wordSutunSayisi();
        $this->wordSatirlar[] = ['durum' => 'yeni', 'kaynak' => null, 'hucreler' => array_fill(0, max(1, $hucre), '')];
    }

    public function wordSatirSilToggle(int $index): void
    {
        if (! isset($this->wordSatirlar[$index])) {
            return;
        }
        $durum = $this->wordSatirlar[$index]['durum'] ?? 'orijinal';
        if ($durum === 'yeni') {
            unset($this->wordSatirlar[$index]);
            $this->wordSatirlar = array_values($this->wordSatirlar);
        } else {
            $this->wordSatirlar[$index]['durum'] = $durum === 'silindi' ? 'orijinal' : 'silindi';
        }
    }

    public function wordTabloKaydet(bool $gozdenGecirildi = true): void
    {
        $takip = HapWordTabloServisi::takipOku();
        $id = $this->wordDuzenlenenId;
        if ($id === null || ! isset($takip['tablolar'][$id])) {
            return;
        }
        $t = $takip['tablolar'][$id];
        $satirlar = [];
        foreach ($this->wordSatirlar as $s) {
            $satirlar[] = [
                'durum' => in_array($s['durum'] ?? '', ['orijinal', 'silindi', 'yeni'], true) ? $s['durum'] : 'orijinal',
                'kaynak' => isset($s['kaynak']) && $s['kaynak'] !== null ? (int) $s['kaynak'] : null,
                'hucreler' => array_map(fn ($h) => (string) $h, array_values((array) ($s['hucreler'] ?? []))),
            ];
        }
        $t['satirlar'] = $satirlar;
        if ($gozdenGecirildi) {
            $t['son_guncelleme'] = now()->timezone('Europe/Istanbul')->format('d.m.Y');
        }
        $takip['tablolar'][$id] = $t;
        HapWordTabloServisi::takipKaydet($takip);
        $this->wordTazele();

        $sayi = HapWordTabloServisi::degisiklikSayisi($t);
        $this->veri = HapYonetimServisi::veriKaydet(
            $this->veri,
            'Word Tablosu Güncellendi',
            "{$t['ad']}: {$sayi['hucre']} hücre, {$sayi['eklenen']} yeni satır, {$sayi['silinen']} silinen satır."
        );
        Notification::make()->title('Tablo kaydedildi')
            ->body("{$sayi['hucre']} hücre değişikliği, {$sayi['eklenen']} yeni, {$sayi['silinen']} silinen satır. Word indirirken yerine yazılır.")
            ->success()->send();
    }

    public function wordTabloAyarKaydet(string $id, string $ad, int $periyot, string $sorumlu): void
    {
        $takip = HapWordTabloServisi::takipOku();
        if (! isset($takip['tablolar'][$id])) {
            return;
        }
        $takip['tablolar'][$id]['ad'] = trim($ad) !== '' ? trim($ad) : $takip['tablolar'][$id]['ad'];
        $takip['tablolar'][$id]['periyot_ay'] = in_array($periyot, [1, 3, 6, 12], true) ? $periyot : 6;
        $takip['tablolar'][$id]['sorumlu'] = trim($sorumlu);
        HapWordTabloServisi::takipKaydet($takip);
        $this->wordTazele();
    }

    public function wordTabloOrijinaleDon(): void
    {
        $t = $this->wordDuzenlenenId !== null ? ($this->wordTakip['tablolar'][$this->wordDuzenlenenId] ?? null) : null;
        if ($t === null) {
            return;
        }
        $this->wordSatirlar = array_map(
            fn (array $h, int $i) => ['durum' => 'orijinal', 'kaynak' => $i, 'hucreler' => $h],
            (array) $t['orijinal'],
            array_keys((array) $t['orijinal'])
        );
        Notification::make()->title('Şablondaki hâline döndürüldü')->body('Kalıcı olması için “Kaydet”e basın.')->info()->send();
    }

    public function wordTabloTakiptenCikar(string $id): void
    {
        $takip = HapWordTabloServisi::takipOku();
        $ad = (string) ($takip['tablolar'][$id]['ad'] ?? '');
        unset($takip['tablolar'][$id]);
        HapWordTabloServisi::takipKaydet($takip);
        if ($this->wordDuzenlenenId === $id) {
            $this->wordTabloDuzenle(null);
        }
        $this->wordTazele();
        Notification::make()->title('Takipten çıkarıldı')->body($ad.' — Word’de şablondaki hâli kalır.')->success()->send();
    }

    public function wordMetinSay(): void
    {
        $yol = $this->wordSablonYolu();
        $eski = $this->wordMetinEski;
        if ($yol === null || trim($eski) === '') {
            $this->wordMetinSayisi = null;

            return;
        }
        try {
            $this->wordMetinSayisi = HapWordTabloServisi::metinSay(HapWordTabloServisi::sablonMetni($yol), $eski);
        } catch (Throwable $e) {
            $this->wordMetinSayisi = null;
            Notification::make()->title('Şablon okunamadı')->body($e->getMessage())->danger()->send();
        }
    }

    public function wordMetinEkle(): void
    {
        if (trim($this->wordMetinEski) === '') {
            Notification::make()->title('Değişecek eski metni yazın')->warning()->send();

            return;
        }
        $this->wordMetinSay();
        if ($this->wordMetinSayisi === 0) {
            Notification::make()->title('Bu metin şablonda bulunamadı')->body('Word’deki yazımı birebir (büyük/küçük harf, boşluk) kopyalayın.')->warning()->send();

            return;
        }
        $takip = HapWordTabloServisi::takipOku();
        $takip['metin_degisiklikleri'][] = [
            'eski' => $this->wordMetinEski,
            'yeni' => $this->wordMetinYeni,
            'adet' => $this->wordMetinSayisi,
            'aktif' => true,
            'tarih' => now()->timezone('Europe/Istanbul')->format('d.m.Y'),
            'isleyen' => $this->isleyenAdi(),
        ];
        HapWordTabloServisi::takipKaydet($takip);
        $this->wordMetinEski = $this->wordMetinYeni = '';
        $this->wordMetinSayisi = null;
        $this->wordTazele();
        Notification::make()->title('Metin değişikliği eklendi')->body('Word indirirken uygulanır.')->success()->send();
    }

    public function wordMetinAktifToggle(int $index): void
    {
        $takip = HapWordTabloServisi::takipOku();
        if (isset($takip['metin_degisiklikleri'][$index])) {
            $takip['metin_degisiklikleri'][$index]['aktif'] = empty($takip['metin_degisiklikleri'][$index]['aktif']);
            HapWordTabloServisi::takipKaydet($takip);
            $this->wordTazele();
        }
    }

    public function wordMetinSil(int $index): void
    {
        $takip = HapWordTabloServisi::takipOku();
        unset($takip['metin_degisiklikleri'][$index]);
        $takip['metin_degisiklikleri'] = array_values($takip['metin_degisiklikleri']);
        HapWordTabloServisi::takipKaydet($takip);
        $this->wordTazele();
    }

    // ───────────────────────── Yeni Yıl Sihirbazı ─────────────────────────

    /** Adım notları (adım kodu => not) */
    public array $sihirbazNotlar = [];

    /** İstatistik paragrafı yeni metinleri (md5(eski) => yeni metin) */
    public array $sihirbazIstatistik = [];

    public bool $sihirbazOnizlemeAcik = false;

    /** Tam plan şablonunun düz metni (gösterge/istatistik/önizleme sayımı için). */
    private function sihirbazSablonMetni(): string
    {
        $adlar = array_column($this->sablonlar, 'ad');
        if ($adlar === []) {
            return '';
        }
        $ad = collect($adlar)->first(fn ($a) => str_contains((string) $a, 'Tam_Plan')) ?? $adlar[0];
        try {
            return HapWordTabloServisi::sablonMetni(HapYonetimServisi::sablonKlasoru().DIRECTORY_SEPARATOR.basename((string) $ad));
        } catch (Throwable) {
            return '';
        }
    }

    /** @return array<string, mixed> */
    #[Computed]
    public function sihirbaz(): array
    {
        $metin = $this->sihirbazSablonMetni();
        $py = HapYeniYilSihirbaziServisi::planYili($this->veri);
        $kayitli = HapYeniYilSihirbaziServisi::istatistikMetinleri();
        $istatistik = [];
        foreach (HapYeniYilSihirbaziServisi::istatistikParagraflari($metin, $py) as $p) {
            $anahtar = md5($p['metin']);
            $istatistik[] = $p + ['anahtar' => $anahtar, 'yeni' => $kayitli[$p['metin']] ?? ''];
        }

        return [
            'plan_yili' => $py,
            'sablon_var' => $metin !== '',
            'durum' => HapYeniYilSihirbaziServisi::durum($this->veri),
            'eksik' => HapYeniYilSihirbaziServisi::eksikAdimlar($this->veri),
            'gostergeler' => HapYeniYilSihirbaziServisi::gostergeListesi($this->veri, $metin),
            'istatistik' => $istatistik,
            'onizleme' => $this->sihirbazOnizlemeAcik ? HapYeniYilSihirbaziServisi::onizleme($this->veri, $metin) : [],
        ];
    }

    public function sihirbazIsaretle(string $adim, string $durum): void
    {
        if (! isset(HapYeniYilSihirbaziServisi::ADIMLAR[$adim])) {
            return;
        }
        $this->veri = HapYeniYilSihirbaziServisi::adimIsaretle($this->veri, $adim, $durum, $this->isleyenAdi(), (string) ($this->sihirbazNotlar[$adim] ?? ''));
        $ad = HapYeniYilSihirbaziServisi::ADIMLAR[$adim]['ad'];
        $etiket = ['guncellendi' => 'güncellendi', 'degismedi' => 'değişmedi', '' => 'işareti kaldırıldı'][$durum] ?? $durum;
        $this->veri = HapYonetimServisi::veriKaydet($this->veri, 'Yeni Yıl Sihirbazı', "{$ad}: {$etiket}");
        unset($this->sihirbaz);
        Notification::make()->title("{$ad}: {$etiket}")
            ->body($durum === 'guncellendi' ? 'Tablo 2 (Değişiklik ve Güncelleme Kayıt Çizelgesi) satırı eklendi; Word çıktısına yazılır.' : null)
            ->success()->send();
    }

    public function sihirbazGostergeKaydet(): void
    {
        $degisen = [];
        foreach (HapYeniYilSihirbaziServisi::GOSTERGELER as $kod => $g) {
            $v = data_get($this->veri, $g['yol']);
            if ($v === null || $v === '') {
                continue;
            }
            if (! is_numeric($v) || (int) $v <= 0) {
                Notification::make()->title($g['ad'].': geçerli bir sayı girin')->warning()->send();

                return;
            }
            data_set($this->veri, $g['yol'], (int) $v);
            if ((int) $v !== (int) $g['baz']) {
                $degisen[] = $g['ad'].' '.$g['baz'].' → '.(int) $v;
            }
        }
        $this->veri = HapYonetimServisi::veriKaydet($this->veri, 'Yıllık Göstergeler Kaydedildi', $degisen !== [] ? implode('; ', $degisen) : 'Tüm göstergeler planla aynı.');
        unset($this->sihirbaz);
        Notification::make()->title('Göstergeler kaydedildi')
            ->body($degisen !== [] ? count($degisen).' gösterge planda geçtiği her yerde Word çıktısına yazılacak.' : 'Hiçbir gösterge değişmedi; Word metni olduğu gibi kalır.')
            ->success()->send();
    }

    public function sihirbazIstatistikKaydet(string $anahtar): void
    {
        $metin = $this->sihirbazSablonMetni();
        $hedef = null;
        foreach (HapYeniYilSihirbaziServisi::istatistikParagraflari($metin, HapYeniYilSihirbaziServisi::planYili($this->veri)) as $p) {
            if (md5($p['metin']) === $anahtar) {
                $hedef = $p['metin'];
                break;
            }
        }
        if ($hedef === null) {
            return;
        }
        $sonuc = HapYeniYilSihirbaziServisi::istatistikKaydet($hedef, (string) ($this->sihirbazIstatistik[$anahtar] ?? ''), $this->isleyenAdi(), $metin);
        unset($this->sihirbaz);
        $mesaj = [
            'eklendi' => 'Yeni metin kaydedildi; Word indirirken bu paragrafın yerine yazılır.',
            'guncellendi' => 'Yeni metin güncellendi.',
            'silindi' => 'Paragraf şablondaki hâline döndü.',
            'bulunamadi' => 'Paragraf şablonda bulunamadı.',
            'yok' => 'Değişiklik yok.',
        ][$sonuc['durum']] ?? '';
        Notification::make()->title('İstatistik paragrafı')->body($mesaj)->{$sonuc['durum'] === 'bulunamadi' ? 'warning' : 'success'}()->send();
    }

    public function sihirbazOnizlemeDegistir(): void
    {
        $this->sihirbazOnizlemeAcik = ! $this->sihirbazOnizlemeAcik;
        unset($this->sihirbaz);
    }

    public function sekmeSec(string $sekme): void
    {
        if (array_key_exists($sekme, self::SEKMELER)) {
            $this->aktifSekme = $sekme;
        }
    }

    /** @return array<int, array{durum: string, mesaj: string}> */
    #[Computed]
    public function dogrulamalar(): array
    {
        return HapYonetimServisi::dogrula($this->veri);
    }

    /** @return array<string, mixed> */
    #[Computed]
    public function mevzuat(): array
    {
        return HapYonetimServisi::mevzuatOzeti($this->veri);
    }

    /** @return array<int, array{etiket: string, madde: string, tarih: string, kalan_gun: int, durum: string}> */
    #[Computed]
    public function yasalGeriSayimlar(): array
    {
        return HapYonetimServisi::yasalGeriSayimlar($this->veri);
    }

    /** @return array<int, array{ad: string, boyut_kb: int, tarih: string}> */
    #[Computed]
    public function arsivler(): array
    {
        return HapYonetimServisi::arsivListesi();
    }

    /** @return array<string, mixed> */
    #[Computed]
    public function oyeGorevKarti(): array
    {
        return HapOyeTebligServisi::gorevKartiHazirla($this->veri, $this->seciliOyeId, $this->seciliSenaryo);
    }

    /** @return array<string, mixed> */
    #[Computed]
    public function analiz72Saat(): array
    {
        return HapKrizVeAltyapiServisi::yetmisIkiSaatAnalizi($this->veri);
    }

    /** @return array<int, array<string, mixed>> */
    #[Computed]
    public function protokollerAnaliz(): array
    {
        return HapKrizVeAltyapiServisi::protokolDurumlari($this->veri);
    }

    /** @return array<int, array<string, mixed>> */
    #[Computed]
    public function kaiserSatirlari(): array
    {
        return HapKolaylikServisi::kaiserHesapla($this->veri);
    }

    /** @return array<string, array<string, mixed>> */
    #[Computed]
    public function birimTalepleri(): array
    {
        return HapKolaylikServisi::birimTalepListesi($this->veri);
    }

    /** @return array<string, mixed> */
    #[Computed]
    public function bolum1Ozet(): array
    {
        return HapBolum1Servisi::ozetVeDenetim($this->veri);
    }

    /** @return array<string, mixed> */
    #[Computed]
    public function ekipTatbikatAnaliz(): array
    {
        return HapEkipVeTatbikatServisi::analiz($this->veri);
    }

    /** @return array<string, mixed> */
    #[Computed]
    public function tatbikatFormMatrisi(): array
    {
        return HapEkipVeTatbikatServisi::tatbikatFormMatrisi($this->veri, $this->seciliTatbikatSenaryo);
    }

    /** @return array<string, mixed> */
    #[Computed]
    public function ikOzet(): array
    {
        return HapIkPersonelServisi::ozet($this->veri);
    }

    /** @return array<string, mixed> */
    #[Computed]
    public function yoraBakimAnaliz(): array
    {
        return HapYoraVeBakimServisi::analiz($this->veri);
    }

    /** @return array<string, mixed> */
    #[Computed]
    public function filoKanAnaliz(): array
    {
        return HapFiloVeKanServisi::analiz($this->veri);
    }

    /** @return array<string, mixed> */
    #[Computed]
    public function rehberAnaliz(): array
    {
        return HapRehberVeArsivServisi::rehberAnalizi($this->veri);
    }

    /** @return array<int, array{ad: string, boyut_kb: int, boyut_mb: float, guncelleme: string}> */
    #[Computed]
    public function sablonlar(): array
    {
        return HapYonetimServisi::sablonListesi();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('kaydet')
                ->label('Verileri Kaydet')
                ->icon('heroicon-o-check')
                ->color('primary')
                ->action(fn () => $this->kaydet()),

            Action::make('icNushaIndir')
                ->label('İç Nüsha Word İndir')
                ->icon('heroicon-o-document-arrow-down')
                ->color('success')
                ->action(fn () => $this->anaCiktiIndir(false)),

            Action::make('kvkkIndir')
                ->label('KVKK Maskeli İndir')
                ->icon('heroicon-o-shield-check')
                ->color('warning')
                ->action(fn () => $this->anaCiktiIndir(true)),

            Action::make('masterExcel')
                ->label('Master Excel')
                ->icon('heroicon-o-table-cells')
                ->color('gray')
                ->action(fn () => $this->masterExcelIndir()),
        ];
    }

    /**
     * Komisyon listesini Word planındaki HAP Hazırlama Komisyonu tablosuna göre eşitler
     * (Word gerçek kaynak — kullanıcı kararı 21.12.2026). Yalnız forma işler; kalıcı olması için Kaydet gerekir.
     */
    public function komisyonuWordeEsitle(): void
    {
        $sablon = collect(HapYonetimServisi::sablonListesi())->pluck('ad')->first(fn ($ad) => str_contains((string) $ad, 'Tam_Plan'));
        if ($sablon === null) {
            Notification::make()->title('Tam plan Word şablonu bulunamadı')->danger()->send();

            return;
        }
        try {
            $word = HapWordTabloServisi::komisyonTablosu(HapWordTabloServisi::belgeOku(HapYonetimServisi::sablonKlasoru().DIRECTORY_SEPARATOR.$sablon));
        } catch (Throwable $e) {
            Notification::make()->title('Word okunamadı')->body($e->getMessage())->danger()->send();

            return;
        }
        if ($word === []) {
            Notification::make()->title('Word’de komisyon tablosu bulunamadı')->body('“No | Adı Soyadı | Görevi | İmza” başlıklı tablo aranır.')->warning()->send();

            return;
        }
        $sonuc = HapWordTabloServisi::komisyonuEsitle((array) ($this->veri['hap_komisyonu'] ?? []), $word);
        if ($sonuc['degisiklikler'] === []) {
            Notification::make()->title('Komisyon listesi Word ile aynı')->success()->send();

            return;
        }
        $this->veri['hap_komisyonu'] = $sonuc['komisyon'];
        $satirlar = array_map(fn ($d) => '• '.$d['gorev'].': '.($d['eski'] !== '' ? $d['eski'] : '—').' → '.($d['yeni'] !== '' ? $d['yeni'] : '— (boş)'), $sonuc['degisiklikler']);
        Notification::make()->title(count($sonuc['degisiklikler']).' satır Word’e göre güncellendi — kalıcı olması için “Komisyon Listesini Kaydet”e basın')
            ->body(new HtmlString(implode('<br>', array_map('e', $satirlar))))
            ->warning()->persistent()->send();
    }

    public function kaydet(): void
    {
        $py = trim((string) ($this->veri['yillik_ayarlar']['plan_yili'] ?? '2027'));
        $this->veri = HapYonetimServisi::veriKaydet(
            $this->veri,
            'Master Veri Güncellendi',
            "HAP {$py} yıllık ayarlar, OYE, birim sorumluları, fiziki/envanter ve eksik listesi kaydedildi."
        );

        Notification::make()
            ->title('HAP verileri kaydedildi')
            ->body("Plan Yılı {$py} master havuzu güncellendi.")
            ->success()
            ->send();
    }

    public function uyariTemizle(int $index): void
    {
        if (! isset($this->veri['oye_ekibi'][$index])) {
            return;
        }

        $gorev = (string) ($this->veri['oye_ekibi'][$index]['gorev'] ?? '');
        $this->veri['oye_ekibi'][$index]['uyari'] = '';
        $this->veri = HapYonetimServisi::veriKaydet(
            $this->veri,
            'OYE Uyarısı Doğrulandı',
            "{$gorev} iletişim/rol uyarısı doğrulandı olarak işaretlendi."
        );

        Notification::make()
            ->title('Uyarı doğrulandı')
            ->body("{$gorev} kaydındaki teyit uyarısı temizlendi.")
            ->success()
            ->send();
    }

    public function sorumluEkle(): void
    {
        $liste = is_array($this->veri['sema_sorumlulari'] ?? null) ? $this->veri['sema_sorumlulari'] : [];
        $sonrakiNo = str_pad((string) (count($liste) + 1), 2, '0', STR_PAD_LEFT);
        $liste[] = [
            'id' => "SRM-{$sonrakiNo}",
            'bolum' => 'Operasyon',
            'gorev' => '',
            'asil' => '',
            'yedek' => '',
        ];
        $this->veri['sema_sorumlulari'] = $liste;
    }

    public function sorumluSil(int $index): void
    {
        if (! isset($this->veri['sema_sorumlulari'][$index])) {
            return;
        }

        unset($this->veri['sema_sorumlulari'][$index]);
        $this->veri['sema_sorumlulari'] = array_values($this->veri['sema_sorumlulari']);
    }

    public function eksikDurumDegistir(int $index): void
    {
        if (! isset($this->veri['eksikler_listesi'][$index])) {
            return;
        }

        $yeniDurum = empty($this->veri['eksikler_listesi'][$index]['tamamlandi']);
        $this->veri['eksikler_listesi'][$index]['tamamlandi'] = $yeniDurum;
        $kod = (string) ($this->veri['eksikler_listesi'][$index]['kod'] ?? 'EKS');
        $this->veri = HapYonetimServisi::veriKaydet(
            $this->veri,
            $yeniDurum ? 'Denetim Eksiği Kapatıldı' : 'Denetim Eksiği Yeniden Açıldı',
            "{$kod} maddesi ".($yeniDurum ? 'tamamlandı olarak işaretlendi.' : 'bekliyor durumuna alındı.')
        );

        Notification::make()
            ->title($yeniDurum ? "{$kod} tamamlandı" : "{$kod} yeniden açıldı")
            ->success()
            ->send();
    }

    public function eksikEkle(): void
    {
        $liste = is_array($this->veri['eksikler_listesi'] ?? null) ? $this->veri['eksikler_listesi'] : [];
        $sonrakiNo = str_pad((string) (count($liste) + 1), 2, '0', STR_PAD_LEFT);
        $liste[] = [
            'kod' => "EKS-{$sonrakiNo}",
            'oncelik' => 'ORTA',
            'konum' => '',
            'aciklama' => '',
            'aksiyon' => '',
            'tamamlandi' => false,
        ];
        $this->veri['eksikler_listesi'] = $liste;
    }

    public function eksikSil(int $index): void
    {
        if (! isset($this->veri['eksikler_listesi'][$index])) {
            return;
        }

        unset($this->veri['eksikler_listesi'][$index]);
        $this->veri['eksikler_listesi'] = array_values($this->veri['eksikler_listesi']);
    }

    public function afetTimiEkle(): void
    {
        $liste = is_array($this->veri['afet_timleri'] ?? null) ? $this->veri['afet_timleri'] : [];
        $no = count($liste) + 1;
        $liste[] = [
            'tim' => "{$no}. Ekip",
            'hekim' => '',
            'toplam_personel' => 5,
            'sertifikali_personel' => 0,
            'eksik_notu' => '',
        ];
        $this->veri['afet_timleri'] = $liste;
    }

    public function afetTimiSil(int $index): void
    {
        if (! isset($this->veri['afet_timleri'][$index])) {
            return;
        }

        unset($this->veri['afet_timleri'][$index]);
        $this->veri['afet_timleri'] = array_values($this->veri['afet_timleri']);
    }

    public function takvimDurumDegistir(int $index): void
    {
        if (! isset($this->veri['mevzuat_takvimi'][$index])) {
            return;
        }

        $mevcut = (string) ($this->veri['mevzuat_takvimi'][$index]['durum'] ?? 'Bekliyor');
        $yeni = $mevcut === 'Tamamlandı' ? 'Bekliyor' : 'Tamamlandı';
        $this->veri['mevzuat_takvimi'][$index]['durum'] = $yeni;
        $donem = (string) ($this->veri['mevzuat_takvimi'][$index]['donem'] ?? '');
        $this->veri = HapYonetimServisi::veriKaydet(
            $this->veri,
            'Mevzuat Takvimi Güncellendi',
            "{$donem} adımı '{$yeni}' olarak işaretlendi."
        );

        Notification::make()
            ->title("{$donem}: {$yeni}")
            ->success()
            ->send();
    }

    public function tebligDurumGuncelle(string $oyeId, string $rol, string $durum): void
    {
        if (! in_array($rol, ['asil', 'yedek'], true)) {
            return;
        }
        $tarih = $durum === 'Tebliğ Edilmedi' ? '' : now()->timezone('Europe/Istanbul')->format('d.m.Y');
        $this->veri['oye_teblig_kayitlari'][$oyeId]["{$rol}_durum"] = $durum;
        $this->veri['oye_teblig_kayitlari'][$oyeId]["{$rol}_tarih"] = $tarih;
        // Hangi senaryonun ve hangi içerik sürümünün tebliğ edildiği saklanır (içerik değişirse yeniden tebliğ uyarısı)
        $this->veri['oye_teblig_kayitlari'][$oyeId]["{$rol}_senaryo"] = $durum === 'Tebliğ Edilmedi' ? '' : $this->seciliSenaryo;
        $this->veri['oye_teblig_kayitlari'][$oyeId]["{$rol}_surum"] = $durum === 'Tebliğ Edilmedi' ? '' : HapOyeTebligServisi::icerikSurumu($oyeId);

        $this->veri = HapYonetimServisi::veriKaydet(
            $this->veri,
            'OYE Tebliğ Durumu Güncellendi',
            "{$oyeId} ({$rol}) tebliğ durumu '{$durum}' olarak kaydedildi."
        );

        Notification::make()
            ->title("{$oyeId} tebliğ durumu kaydedildi")
            ->body(strtoupper($rol).": {$durum}")
            ->success()
            ->send();
    }

    /** Livewire: imzalı tebliğ föyü seçildiği anda kaydedilir (anahtar: "OYE-01_asil"). */
    public function updatedImzaliFoylar(mixed $dosya, string $anahtar): void
    {
        [$oyeId, $rol] = array_pad(explode('_', $anahtar, 2), 2, '');
        try {
            $this->validate(
                ["imzaliFoylar.{$anahtar}" => ['required', 'file', 'mimes:pdf,png,jpg,jpeg', 'max:20480']],
                ["imzaliFoylar.{$anahtar}.mimes" => 'İmzalı föy PDF, PNG veya JPG olmalı.', "imzaliFoylar.{$anahtar}.max" => 'Dosya en fazla 20 MB olabilir.']
            );
            $this->veri = HapOyeTebligServisi::imzaliFoyKaydet(
                $this->veri, $oyeId, $rol, $dosya->getRealPath(), (string) $dosya->getClientOriginalExtension(), $this->seciliSenaryo
            );
            Notification::make()->title('İmzalı tebliğ föyü kaydedildi')->body("{$oyeId} ({$rol}) — durum 'İmzalandı' yapıldı; dosya Evrak Kasası'na da eklendi.")->success()->send();
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable $e) {
            Notification::make()->title('İmzalı föy kaydedilemedi')->body($e->getMessage())->danger()->send();
        } finally {
            unset($this->imzaliFoylar[$anahtar]);
        }
    }

    public function imzaliFoyIndir(string $oyeId, string $rol): ?StreamedResponse
    {
        try {
            $dosya = (string) ($this->veri['oye_teblig_kayitlari'][$oyeId]["{$rol}_dosya"] ?? '');
            $yol = HapRehberVeArsivServisi::guvenliEvrakYolu($dosya);

            return response()->streamDownload(function () use ($yol): void {
                readfile($yol);
            }, basename($yol));
        } catch (Throwable $e) {
            Notification::make()->title('İmzalı föy indirilemedi')->body($e->getMessage())->danger()->send();

            return null;
        }
    }

    public function tebligPdfIndir(?string $oyeId = null, ?string $senaryo = null): ?StreamedResponse
    {
        try {
            $hedefOye = $oyeId ?: $this->seciliOyeId;
            $hedefSen = $senaryo ?: $this->seciliSenaryo;
            $sonuc = HapOyeTebligServisi::tebligPdfUret($this->veri, $hedefOye, $hedefSen);

            $this->veri = HapYonetimServisi::veriKaydet(
                $this->veri,
                'OYE Tebliğ Föyü PDF Üretildi',
                "{$sonuc['indir_ad']} indirildi."
            );

            $yol = $sonuc['yol'];
            $ad = $sonuc['indir_ad'];

            return response()->streamDownload(function () use ($yol): void {
                if (is_file($yol)) {
                    readfile($yol);
                    @unlink($yol);
                }
            }, $ad, ['Content-Type' => 'application/pdf']);
        } catch (Throwable $e) {
            Notification::make()->title('Tebliğ PDF üretilemedi')->body($e->getMessage())->danger()->send();

            return null;
        }
    }

    public function topluTebligZipIndir(?string $senaryo = null): ?StreamedResponse
    {
        try {
            $hedefSen = $senaryo ?: $this->seciliSenaryo;
            $sonuc = HapOyeTebligServisi::topluTebligZipUret($this->veri, $hedefSen);

            $this->veri = HapYonetimServisi::veriKaydet(
                $this->veri,
                'Toplu OYE Tebliğ Paketi Üretildi',
                "{$sonuc['adet']} yönetici için {$sonuc['indir_ad']} paketlendi."
            );

            $yol = $sonuc['yol'];
            $ad = $sonuc['indir_ad'];

            return response()->streamDownload(function () use ($yol): void {
                if (is_file($yol)) {
                    readfile($yol);
                    @unlink($yol);
                }
            }, $ad, ['Content-Type' => 'application/zip']);
        } catch (Throwable $e) {
            Notification::make()->title('Toplu tebliğ paketi üretilemedi')->body($e->getMessage())->danger()->send();

            return null;
        }
    }

    /** EK 1-C tekil resmi form (Form-01 .. Form-49) tek tıkla A4 PDF indir. */
    public function ek1cFormPdfIndir(string $formKodu, ?string $oyeId = null, ?string $senaryo = null, ?string $yedekAd = null): ?StreamedResponse
    {
        try {
            $sonuc = HapFormIndirmeServisi::formPdfUret(
                $this->veri,
                $formKodu,
                $oyeId,
                $senaryo,
                $yedekAd
            );

            return $this->pdfStream($sonuc['yol'], $sonuc['indir_ad']);
        } catch (Throwable $e) {
            Notification::make()->title("{$formKodu} PDF indirilemedi")->body($e->getMessage())->danger()->send();

            return null;
        }
    }

    /** Seçili OYE yöneticisinin tüm formlarını tek ZIP paketinde indir. */
    public function uyeFormlariZipIndir(?string $oyeId = null, ?string $senaryo = null): ?StreamedResponse
    {
        try {
            $sonuc = HapFormIndirmeServisi::uyeFormlariZipUret(
                $this->veri,
                $oyeId ?: $this->seciliOyeId,
                $senaryo ?: $this->seciliSenaryo
            );
            $yol = $sonuc['yol'];
            $ad = $sonuc['indir_ad'];

            return response()->streamDownload(function () use ($yol): void {
                if (is_file($yol)) {
                    readfile($yol);
                    @unlink($yol);
                }
            }, $ad, ['Content-Type' => 'application/zip']);
        } catch (Throwable $e) {
            Notification::make()->title('Form paketi üretilemedi')->body($e->getMessage())->danger()->send();

            return null;
        }
    }

    public function yeniYilaDevret(): void
    {
        try {
            $sonuc = HapYonetimServisi::yeniYilaDevret($this->veri);
            $this->veri = $sonuc['veri'];
            unset($this->arsivler, $this->yasalGeriSayimlar, $this->mevzuat, $this->dogrulamalar);

            Notification::make()
                ->title("HAP {$sonuc['yeni_yil']} yılına devredildi")
                ->body("Önceki yıl {$sonuc['arsiv_dosya']} olarak arşivlendi; tarihler ve takvim yeni yıla hazırlandı.")
                ->success()
                ->send();
        } catch (Throwable $e) {
            Notification::make()->title('Yıllık devir başarısız')->body($e->getMessage())->danger()->send();
        }
    }

    public function arsivdenYukle(string $dosyaAdi): void
    {
        try {
            $this->veri = HapYonetimServisi::arsivdenYukle($dosyaAdi);
            unset($this->arsivler, $this->yasalGeriSayimlar, $this->mevzuat, $this->dogrulamalar);

            Notification::make()
                ->title('Arşiv geri yüklendi')
                ->body("{$dosyaAdi} verileri aktif çalışma alanına alındı.")
                ->success()
                ->send();
        } catch (Throwable $e) {
            Notification::make()
                ->title('Arşiv yüklenemedi')
                ->body($e->getMessage())
                ->danger()
                ->send();
        }
    }

    // --- MODÜL 1: CANLI OYM KRİZ & TATBİKAT KOMUTA MODU ---

    public function olayAktiveEt(): void
    {
        $simdi = now()->timezone('Europe/Istanbul')->format('d.m.Y H:i');
        $olay = (array) ($this->veri['aktif_olay'] ?? []);
        $olay['aktif'] = true;
        $olay['baslangic_zamani'] = $olay['baslangic_zamani'] ?: $simdi;
        $olay['bitis_zamani'] = '';
        if (trim((string) ($olay['olay_adi'] ?? '')) === '') {
            $olay['olay_adi'] = ($olay['tur'] ?? 'Tatbikat').' — '.$simdi;
        }
        $gunluk = is_array($olay['karar_gunlugu'] ?? null) ? $olay['karar_gunlugu'] : [];
        array_unshift($gunluk, [
            'saat' => $simdi,
            'pozisyon' => 'HAP Başkanı',
            'birim' => 'OYM',
            'karar' => "AMP AKTİVE EDİLDİ ({$olay['amp_seviyesi']} · {$olay['renk_kodu']}). OYE göreve çağrıldı.",
        ]);
        $olay['karar_gunlugu'] = $gunluk;
        $this->veri['aktif_olay'] = $olay;

        $this->veri = HapYonetimServisi::veriKaydet(
            $this->veri,
            'Canlı OYM / AMP Aktivasyonu',
            "{$olay['olay_adi']} ({$olay['amp_seviyesi']}) başlatıldı."
        );

        Notification::make()->title('AMP Aktivasyonu Başlatıldı')->body($olay['olay_adi'])->warning()->send();
    }

    public function olaySonlandir(): void
    {
        $simdi = now()->timezone('Europe/Istanbul')->format('d.m.Y H:i');
        $olay = (array) ($this->veri['aktif_olay'] ?? []);
        $olay['aktif'] = false;
        $olay['bitis_zamani'] = $simdi;
        $gunluk = is_array($olay['karar_gunlugu'] ?? null) ? $olay['karar_gunlugu'] : [];
        array_unshift($gunluk, [
            'saat' => $simdi,
            'pozisyon' => 'HAP Başkanı',
            'birim' => 'OYM',
            'karar' => 'AMP SONLANDIRILDI (Form-32). Kademeli normalleşme ve Form-33 raporlama başlatıldı.',
        ]);
        $olay['karar_gunlugu'] = $gunluk;
        $this->veri['aktif_olay'] = $olay;

        $this->veri = HapYonetimServisi::veriKaydet(
            $this->veri,
            'Canlı OYM / AMP Sonlandırıldı',
            ($olay['olay_adi'] ?? 'Olay')." {$simdi} itibarıyla sonlandırıldı."
        );

        Notification::make()->title('AMP Sonlandırıldı (Form-32 hazır)')->success()->send();
    }

    public function kararEkle(): void
    {
        $metin = trim($this->yeniKararMetin);
        if ($metin === '') {
            Notification::make()->title('Karar / bildirim metni giriniz')->warning()->send();

            return;
        }
        $simdi = now()->timezone('Europe/Istanbul')->format('d.m.Y H:i');
        $gunluk = is_array($this->veri['aktif_olay']['karar_gunlugu'] ?? null)
            ? $this->veri['aktif_olay']['karar_gunlugu']
            : [];
        array_unshift($gunluk, [
            'saat' => $simdi,
            'pozisyon' => trim($this->yeniKararPozisyon) ?: 'OYE',
            'birim' => trim($this->yeniKararBirim) ?: 'OYM',
            'karar' => $metin,
        ]);
        $this->veri['aktif_olay']['karar_gunlugu'] = $gunluk;
        $this->yeniKararMetin = '';

        $this->veri = HapYonetimServisi::veriKaydet($this->veri);
        Notification::make()->title('Form-04 karar kaydı eklendi')->success()->send();
    }

    public function kararSil(int $index): void
    {
        if (! isset($this->veri['aktif_olay']['karar_gunlugu'][$index])) {
            return;
        }
        unset($this->veri['aktif_olay']['karar_gunlugu'][$index]);
        $this->veri['aktif_olay']['karar_gunlugu'] = array_values($this->veri['aktif_olay']['karar_gunlugu']);
        $this->veri = HapYonetimServisi::veriKaydet($this->veri);
    }

    public function krizFormPdfIndir(string $formTipi): ?StreamedResponse
    {
        try {
            $this->veri = HapYonetimServisi::veriKaydet($this->veri);
            $sonuc = HapKrizVeAltyapiServisi::krizFormPdfUret($this->veri, $formTipi);
            $yol = $sonuc['yol'];
            $ad = $sonuc['indir_ad'];

            return response()->streamDownload(function () use ($yol): void {
                if (is_file($yol)) {
                    readfile($yol);
                    @unlink($yol);
                }
            }, $ad, ['Content-Type' => 'application/pdf']);
        } catch (Throwable $e) {
            Notification::make()->title('Kriz formu PDF üretilemedi')->body($e->getMessage())->danger()->send();

            return null;
        }
    }

    // --- MODÜL 3: EK 4-H PROTOKOL & OYM EKİPMAN YÖNETİMİ ---

    public function protokolEkle(): void
    {
        $liste = is_array($this->veri['protokoller'] ?? null) ? $this->veri['protokoller'] : [];
        $liste[] = ['ad' => '', 'kurum' => '', 'imza_tarihi' => '', 'bitis_tarihi' => '', 'durum' => 'Tarih Girilmeli'];
        $this->veri['protokoller'] = $liste;
    }

    public function protokolSil(int $index): void
    {
        if (! isset($this->veri['protokoller'][$index])) {
            return;
        }
        unset($this->veri['protokoller'][$index]);
        $this->veri['protokoller'] = array_values($this->veri['protokoller']);
    }

    // --- MODÜL 4: YILLIK HAP EYLEM PLANI & DAĞITIM ÇİZELGESİ ---

    public function eylemEkle(): void
    {
        $liste = is_array($this->veri['yillik_eylem_plani'] ?? null) ? $this->veri['yillik_eylem_plani'] : [];
        $no = str_pad((string) (count($liste) + 1), 2, '0', STR_PAD_LEFT);
        $liste[] = ['kod' => "EYL-{$no}", 'kategori' => 'İyileştirme', 'faaliyet' => '', 'sorumlu' => '', 'termin' => '', 'durum' => 'Planlandı'];
        $this->veri['yillik_eylem_plani'] = $liste;
    }

    public function eylemSil(int $index): void
    {
        if (! isset($this->veri['yillik_eylem_plani'][$index])) {
            return;
        }
        unset($this->veri['yillik_eylem_plani'][$index]);
        $this->veri['yillik_eylem_plani'] = array_values($this->veri['yillik_eylem_plani']);
    }

    public function dagitimEkle(): void
    {
        $liste = is_array($this->veri['dagitim_cizelgesi'] ?? null) ? $this->veri['dagitim_cizelgesi'] : [];
        $liste[] = ['tip' => 'İç Dağıtım', 'birim' => '', 'adet' => 1, 'basili' => true, 'dijital' => true, 'not' => ''];
        $this->veri['dagitim_cizelgesi'] = $liste;
    }

    public function dagitimSil(int $index): void
    {
        if (! isset($this->veri['dagitim_cizelgesi'][$index])) {
            return;
        }
        unset($this->veri['dagitim_cizelgesi'][$index]);
        $this->veri['dagitim_cizelgesi'] = array_values($this->veri['dagitim_cizelgesi']);
    }

    public function eylemPlaniPdfIndir(): ?StreamedResponse
    {
        try {
            $this->veri = HapYonetimServisi::veriKaydet(
                $this->veri,
                'Yıllık HAP Eylem Planı & Tablo 1–2 PDF Üretildi',
                '15 Ocak KHHB teslim eki (Yıllık Eylem Planı + 72 Saat Özeti + Tablo 1 & Tablo 2) indirildi.'
            );
            $sonuc = HapKrizVeAltyapiServisi::eylemPlaniVeCizelgePdfUret($this->veri);
            $yol = $sonuc['yol'];
            $ad = $sonuc['indir_ad'];

            return response()->streamDownload(function () use ($yol): void {
                if (is_file($yol)) {
                    readfile($yol);
                    @unlink($yol);
                }
            }, $ad, ['Content-Type' => 'application/pdf']);
        } catch (Throwable $e) {
            Notification::make()->title('Eylem Planı PDF üretilemedi')->body($e->getMessage())->danger()->send();

            return null;
        }
    }

    // --- KOLAYLIK 1: MASTER EXCEL İÇE AKTARMA (FARK ÖNİZLEMELİ) ---

    public function excelOnizle(): void
    {
        $this->validate([
            'yuklenecekExcel' => ['required', 'file', 'mimes:xlsx', 'max:20480'],
        ], [
            'yuklenecekExcel.required' => 'Lütfen bir Master Excel (.xlsx) dosyası seçin.',
            'yuklenecekExcel.mimes' => 'Yalnızca .xlsx uzantılı Excel dosyaları yüklenebilir.',
        ]);

        try {
            $sonuc = HapKolaylikServisi::excelFarkAnalizi($this->yuklenecekExcel->getRealPath(), $this->veri);
            $this->excelFarkOnizleme = $sonuc['farklar'];
            $this->excelBekleyenVeri = $sonuc['yeni_veri'];
            $this->yuklenecekExcel = null;

            if ($this->excelFarkOnizleme === []) {
                $this->excelBekleyenVeri = null;
                Notification::make()->title('Değişiklik bulunamadı')->body('Yüklenen Excel mevcut verilerle birebir aynı.')->info()->send();

                return;
            }

            Notification::make()
                ->title(count($this->excelFarkOnizleme).' alan değişikliği tespit edildi')
                ->body('Aşağıdaki fark tablosunu inceleyip "Değişiklikleri Onayla ve Uygula" düğmesine basın.')
                ->success()
                ->send();
        } catch (Throwable $e) {
            Notification::make()->title('Excel okunamadı')->body($e->getMessage())->danger()->send();
        }
    }

    public function excelFarklariUygula(): void
    {
        if (! is_array($this->excelBekleyenVeri)) {
            return;
        }
        $adet = count($this->excelFarkOnizleme);
        $this->veri = HapYonetimServisi::veriKaydet(
            $this->excelBekleyenVeri,
            'Master Excel İçe Aktarıldı',
            "{$adet} alan değişikliği Master Excel yüklemesi ile güncellendi."
        );
        $this->excelFarkOnizleme = [];
        $this->excelBekleyenVeri = null;
        unset($this->dogrulamalar, $this->mevzuat, $this->analiz72Saat, $this->kaiserSatirlari);

        Notification::make()->title("{$adet} değişiklik uygulandı ve kaydedildi")->success()->send();
    }

    public function excelOnizlemeIptal(): void
    {
        $this->excelFarkOnizleme = [];
        $this->excelBekleyenVeri = null;
    }

    // --- KOLAYLIK 2 & 3 & 4: EK 3-A/3-B, TOPLANTI TUTANAĞI, EBYS TALEP, KAISER PDF ---

    public function ek3OnayPdfIndir(): ?StreamedResponse
    {
        try {
            $this->veri = HapYonetimServisi::veriKaydet($this->veri);
            $sonuc = HapKolaylikServisi::ek3OnayPdfUret($this->veri);

            return $this->pdfStream($sonuc['yol'], $sonuc['indir_ad']);
        } catch (Throwable $e) {
            Notification::make()->title('EK 3-A/3-B PDF üretilemedi')->body($e->getMessage())->danger()->send();

            return null;
        }
    }

    public function komisyonTutanagiPdfIndir(): ?StreamedResponse
    {
        try {
            $this->veri = HapYonetimServisi::veriKaydet(
                $this->veri,
                'Komisyon Toplantı Tutanağı PDF Üretildi (Md. 10/5)',
                'Toplantı No: '.($this->veri['komisyon_tutanagi']['toplanti_no'] ?? '')
            );
            $sonuc = HapKolaylikServisi::komisyonTutanagiPdfUret($this->veri);

            return $this->pdfStream($sonuc['yol'], $sonuc['indir_ad']);
        } catch (Throwable $e) {
            Notification::make()->title('Toplantı tutanağı üretilemedi')->body($e->getMessage())->danger()->send();

            return null;
        }
    }

    public function birimTalepPdfIndir(?string $birimKodu = null): ?StreamedResponse
    {
        try {
            $sonuc = HapKolaylikServisi::birimTalepPdfUret($this->veri, $birimKodu ?: $this->seciliTalepBirimi);

            return $this->pdfStream($sonuc['yol'], $sonuc['indir_ad']);
        } catch (Throwable $e) {
            Notification::make()->title('Birim talep PDF üretilemedi')->body($e->getMessage())->danger()->send();

            return null;
        }
    }

    public function kaiserSatirEkle(): void
    {
        $liste = is_array($this->veri['kaiser_tehlikeler'] ?? null) ? $this->veri['kaiser_tehlikeler'] : [];
        $liste[] = ['kategori' => 'Doğal', 'tehlike' => '', 'olasilik' => 1, 'insan' => 1, 'mal' => 1, 'is' => 1, 'hazirlik' => 1, 'ic' => 1, 'dis' => 1];
        $this->veri['kaiser_tehlikeler'] = $liste;
    }

    public function kaiserSatirSil(int $index): void
    {
        if (! isset($this->veri['kaiser_tehlikeler'][$index])) {
            return;
        }
        unset($this->veri['kaiser_tehlikeler'][$index]);
        $this->veri['kaiser_tehlikeler'] = array_values($this->veri['kaiser_tehlikeler']);
    }

    public function kaiserPdfIndir(): ?StreamedResponse
    {
        try {
            $this->veri = HapYonetimServisi::veriKaydet(
                $this->veri,
                'EK 2-C KAISER Risk Analizi PDF Üretildi',
                'Güncel '.($this->veri['yillik_ayarlar']['plan_yili'] ?? '2027').' KAISER tehlike puanlaması dışa aktarıldı.'
            );
            $sonuc = HapKolaylikServisi::kaiserPdfUret($this->veri);

            return $this->pdfStream($sonuc['yol'], $sonuc['indir_ad']);
        } catch (Throwable $e) {
            Notification::make()->title('KAISER PDF üretilemedi')->body($e->getMessage())->danger()->send();

            return null;
        }
    }

    // --- BÖLÜM 1 FİZİKİ, KLİNİK & ENVANTER TABLOLARI (12 BAŞLIK) ---

    public function yoneticiEkle(): void
    {
        $liste = is_array($this->veri['bolum1_tablolar']['hastane_yonetimi'] ?? null)
            ? $this->veri['bolum1_tablolar']['hastane_yonetimi']
            : [];
        $liste[] = ['no' => count($liste) + 1, 'ad_soyad' => '', 'gorev' => ''];
        $this->veri['bolum1_tablolar']['hastane_yonetimi'] = $liste;
    }

    public function yoneticiSil(int $index): void
    {
        if (! isset($this->veri['bolum1_tablolar']['hastane_yonetimi'][$index])) {
            return;
        }
        unset($this->veri['bolum1_tablolar']['hastane_yonetimi'][$index]);
        $this->veri['bolum1_tablolar']['hastane_yonetimi'] = array_values($this->veri['bolum1_tablolar']['hastane_yonetimi']);
    }

    public function ybuSatirEkle(): void
    {
        $liste = is_array($this->veri['bolum1_tablolar']['yogun_bakimlar'] ?? null)
            ? $this->veri['bolum1_tablolar']['yogun_bakimlar']
            : [];
        $liste[] = ['adi' => '', 'seviye' => '3.Basamak', 'konum' => '', 'yatak' => 0, 'ventilator' => 0];
        $this->veri['bolum1_tablolar']['yogun_bakimlar'] = $liste;
    }

    public function ybuSatirSil(int $index): void
    {
        if (! isset($this->veri['bolum1_tablolar']['yogun_bakimlar'][$index])) {
            return;
        }
        unset($this->veri['bolum1_tablolar']['yogun_bakimlar'][$index]);
        $this->veri['bolum1_tablolar']['yogun_bakimlar'] = array_values($this->veri['bolum1_tablolar']['yogun_bakimlar']);
    }

    public function suTankEkle(): void
    {
        $liste = is_array($this->veri['bolum1_tablolar']['su_depolari'] ?? null)
            ? $this->veri['bolum1_tablolar']['su_depolari']
            : [];
        $liste[] = ['no' => count($liste) + 1, 'bina' => 'TSB', 'depo' => '', 'kapasite_m3' => 0, 'tur' => 'Kullanım'];
        $this->veri['bolum1_tablolar']['su_depolari'] = $liste;
    }

    public function suTankSil(int $index): void
    {
        if (! isset($this->veri['bolum1_tablolar']['su_depolari'][$index])) {
            return;
        }
        unset($this->veri['bolum1_tablolar']['su_depolari'][$index]);
        $this->veri['bolum1_tablolar']['su_depolari'] = array_values($this->veri['bolum1_tablolar']['su_depolari']);
    }

    public function asansorEkle(): void
    {
        $liste = is_array($this->veri['bolum1_tablolar']['asansorler'] ?? null)
            ? $this->veri['bolum1_tablolar']['asansorler']
            : [];
        $blok = $this->asansorBlokFiltre !== 'TUMU' ? $this->asansorBlokFiltre : 'A BLOK';
        $liste[] = ['blok' => $blok, 'asansor_no' => '', 'mac_tel' => '', 'seri_no' => '', 'kimlik_no' => '', 'mahal' => '', 'gorevi' => 'Sedye Asansörü', 'katlar' => ''];
        $this->veri['bolum1_tablolar']['asansorler'] = $liste;
    }

    public function asansorSil(int $index): void
    {
        if (! isset($this->veri['bolum1_tablolar']['asansorler'][$index])) {
            return;
        }
        unset($this->veri['bolum1_tablolar']['asansorler'][$index]);
        $this->veri['bolum1_tablolar']['asansorler'] = array_values($this->veri['bolum1_tablolar']['asansorler']);
    }

    public function bolum1PdfIndir(): ?StreamedResponse
    {
        try {
            $this->veri = HapYonetimServisi::veriKaydet($this->veri, 'Bölüm 1 Raporu PDF Üretildi', 'Hastane Yönetimi, Tablo 3–4, Yatak/YBÜ/Su/KBRN ve 92 Asansör raporu indirildi.');
            $sonuc = HapBolum1Servisi::bolum1PdfUret($this->veri);

            return $this->pdfStream($sonuc['yol'], $sonuc['indir_ad']);
        } catch (Throwable $e) {
            Notification::make()->title('Bölüm 1 PDF üretilemedi')->body($e->getMessage())->danger()->send();

            return null;
        }
    }

    public function bolum1ExcelIndir(): ?StreamedResponse
    {
        try {
            $this->veri = HapYonetimServisi::veriKaydet($this->veri, 'Bölüm 1 Excel Dışa Aktarıldı', '8 sekmeli Bölüm 1 fiziki/klinik/envanter Excel indirildi.');
            $sonuc = HapBolum1Servisi::bolum1ExcelUret($this->veri);
            $yol = $sonuc['yol'];
            $ad = $sonuc['indir_ad'];

            return response()->streamDownload(function () use ($yol): void {
                if (is_file($yol)) {
                    readfile($yol);
                    @unlink($yol);
                }
            }, $ad, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
        } catch (Throwable $e) {
            Notification::make()->title('Bölüm 1 Excel üretilemedi')->body($e->getMessage())->danger()->send();

            return null;
        }
    }

    // --- MODÜL 1: BİNA ACİL DURUM EKİPLERİ, EĞİTİM (FORM-45), TATBİKAT (FORM-46) & DÖF ---

    public function acilEkipUyeEkle(): void
    {
        $liste = is_array($this->veri['acil_durum_ekipleri'] ?? null) ? $this->veri['acil_durum_ekipleri'] : [];
        $tur = $this->ekipTurFiltre !== 'TUMU' ? $this->ekipTurFiltre : 'Söndürme Ekibi';
        $liste[] = [
            'ekip_turu' => $tur,
            'blok_kat' => '',
            'ad_soyad' => '',
            'unvan_birim' => '',
            'gorev' => 'Üye',
            'telefon' => '',
            'egitim_tarihi' => now()->format('Y-m-d'),
            'sertifika_bitis' => now()->addYears($tur === 'İlk Yardım Ekibi' ? 3 : 1)->format('Y-m-d'),
        ];
        $this->veri['acil_durum_ekipleri'] = $liste;
    }

    public function acilEkipUyeSil(int $index): void
    {
        if (! isset($this->veri['acil_durum_ekipleri'][$index])) {
            return;
        }
        unset($this->veri['acil_durum_ekipleri'][$index]);
        $this->veri['acil_durum_ekipleri'] = array_values($this->veri['acil_durum_ekipleri']);
    }

    public function egitimKayitEkle(): void
    {
        $liste = is_array($this->veri['egitim_kayitlari'] ?? null) ? $this->veri['egitim_kayitlari'] : [];
        $liste[] = [
            'tarih' => now()->format('Y-m-d'),
            'egitim_adi' => '',
            'tur' => 'Temel Afet Bilinci & HAP Tanıtım',
            'egitmen_kurum' => 'Bursa Şehir Hastanesi Eğitim Birimi',
            'hedef_grup' => 'Tüm Personel',
            'katilimci_sayisi' => 0,
            'belge_durumu' => 'Planlandı',
        ];
        $this->veri['egitim_kayitlari'] = $liste;
    }

    public function egitimKayitSil(int $index): void
    {
        if (! isset($this->veri['egitim_kayitlari'][$index])) {
            return;
        }
        unset($this->veri['egitim_kayitlari'][$index]);
        $this->veri['egitim_kayitlari'] = array_values($this->veri['egitim_kayitlari']);
    }

    public function tatbikatKayitEkle(): void
    {
        $liste = is_array($this->veri['tatbikat_kayitlari'] ?? null) ? $this->veri['tatbikat_kayitlari'] : [];
        $py = (string) ($this->veri['yillik_ayarlar']['plan_yili'] ?? '2027');
        $liste[] = [
            'yil' => $py,
            'tarih' => "{$py}-06-15",
            'tur' => 'Saha (Fonksiyonel) Tatbikatı',
            'senaryo' => '',
            'duyuru_tarihi' => "{$py}-06-05",
            'il_saglik_bildirim' => 'Planlandı',
            'katilimci_sayisi' => 0,
            'sure_dk' => 120,
            'durum' => 'Planlandı',
            'gozlemci_ozet' => '',
        ];
        $this->veri['tatbikat_kayitlari'] = $liste;
    }

    public function tatbikatKayitSil(int $index): void
    {
        if (! isset($this->veri['tatbikat_kayitlari'][$index])) {
            return;
        }
        unset($this->veri['tatbikat_kayitlari'][$index]);
        $this->veri['tatbikat_kayitlari'] = array_values($this->veri['tatbikat_kayitlari']);
    }

    public function tatbikatDofEkle(): void
    {
        $liste = is_array($this->veri['tatbikat_doflari'] ?? null) ? $this->veri['tatbikat_doflari'] : [];
        $liste[] = [
            'kod' => 'DOF-'.str_pad((string) (count($liste) + 1), 2, '0', STR_PAD_LEFT),
            'kaynak_tatbikat' => '',
            'tespit_edilen_aksaklik' => '',
            'iyilestirme_faaliyeti' => '',
            'sorumlu_birim' => '',
            'termin' => now()->addDays(30)->format('Y-m-d'),
            'durum' => 'Açık',
            'kapanis_tarihi' => '',
        ];
        $this->veri['tatbikat_doflari'] = $liste;
    }

    public function tatbikatDofSil(int $index): void
    {
        if (! isset($this->veri['tatbikat_doflari'][$index])) {
            return;
        }
        unset($this->veri['tatbikat_doflari'][$index]);
        $this->veri['tatbikat_doflari'] = array_values($this->veri['tatbikat_doflari']);
    }

    public function tatbikatDofDurumDegistir(int $index): void
    {
        if (! isset($this->veri['tatbikat_doflari'][$index])) {
            return;
        }
        $kapali = ($this->veri['tatbikat_doflari'][$index]['durum'] ?? '') === 'Kapatıldı';
        $this->veri['tatbikat_doflari'][$index]['durum'] = $kapali ? 'Açık' : 'Kapatıldı';
        $this->veri['tatbikat_doflari'][$index]['kapanis_tarihi'] = $kapali ? '' : now()->timezone('Europe/Istanbul')->format('d.m.Y');
        $kod = (string) ($this->veri['tatbikat_doflari'][$index]['kod'] ?? 'DÖF');
        $this->veri = HapYonetimServisi::veriKaydet($this->veri, 'Tatbikat DÖF Güncellendi', "{$kod} durumu güncellendi.");
        unset($this->ekipTatbikatAnaliz);
    }

    public function ekipTatbikatPdfIndir(string $tip = 'tumu'): ?StreamedResponse
    {
        try {
            $this->veri = HapYonetimServisi::veriKaydet($this->veri, 'Ekipler & Form-45/46/DÖF PDF Üretildi', "Kapsam: {$tip}");
            $sonuc = HapEkipVeTatbikatServisi::raporPdfUret($this->veri, $tip);

            return $this->pdfStream($sonuc['yol'], $sonuc['indir_ad']);
        } catch (Throwable $e) {
            Notification::make()->title('PDF üretilemedi')->body($e->getMessage())->danger()->send();

            return null;
        }
    }

    public function ekipTatbikatExcelIndir(): ?StreamedResponse
    {
        try {
            $this->veri = HapYonetimServisi::veriKaydet($this->veri, 'Ekipler & Tatbikat Excel Üretildi', '4 sekmeli Excel dışa aktarıldı.');
            $sonuc = HapEkipVeTatbikatServisi::excelUret($this->veri);
            $yol = $sonuc['yol'];
            $ad = $sonuc['indir_ad'];

            return response()->streamDownload(function () use ($yol): void {
                if (is_file($yol)) {
                    readfile($yol);
                    @unlink($yol);
                }
            }, $ad, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
        } catch (Throwable $e) {
            Notification::make()->title('Excel üretilemedi')->body($e->getMessage())->danger()->send();

            return null;
        }
    }

    public function tatbikatSenaryosunuYukle(string $senaryoMetni): void
    {
        $this->seciliTatbikatSenaryo = HapEkipVeTatbikatServisi::senaryoMetnindenKod($senaryoMetni);
        unset($this->tatbikatFormMatrisi);

        $ad = $this->tatbikatFormMatrisi['senaryo']['ad'] ?? $this->seciliTatbikatSenaryo;
        Notification::make()
            ->title("Tatbikat form matrisi güncellendi: {$ad}")
            ->body('Aşağıdaki "Tatbikat Senaryosuna Göre Otomatik Form & Sorumlu Matrisi" bölümünden tüm formları görebilirsiniz.')
            ->info()
            ->send();
    }

    public function tatbikatFormMatrisiPdfIndir(): ?StreamedResponse
    {
        try {
            $sonuc = HapEkipVeTatbikatServisi::tatbikatFormMatrisiPdfUret($this->veri, $this->seciliTatbikatSenaryo);

            return $this->pdfStream($sonuc['yol'], $sonuc['indir_ad']);
        } catch (Throwable $e) {
            Notification::make()->title('Tatbikat form matrisi PDF üretilemedi')->body($e->getMessage())->danger()->send();

            return null;
        }
    }

    // --- MODÜL 2: İK PERSONEL, 183 BRANŞ, 6 AYLIK EXCEL & BOZUK GSM / KVKK ---

    public function ikOzetiEnvantereEsitle(): void
    {
        $this->veri = HapIkPersonelServisi::ozetiEnvantereEsitle($this->veri);
        $this->veri = HapYonetimServisi::veriKaydet($this->veri, 'İK Personel Toplamları Eşitlendi', '8.1.26–8.1.28 İK toplamları Sekme 5 envanter alanlarına aktarıldı.');
        unset($this->ikOzet, $this->dogrulamalar);
        Notification::make()->title('İK toplamları Sekme 5 ile eşitlendi')->success()->send();
    }

    public function ikExcelIndir(): ?StreamedResponse
    {
        try {
            $sonuc = HapIkPersonelServisi::ikExcelUret($this->veri);
            $yol = $sonuc['yol'];
            $ad = $sonuc['indir_ad'];

            return response()->streamDownload(function () use ($yol): void {
                if (is_file($yol)) {
                    readfile($yol);
                    @unlink($yol);
                }
            }, $ad, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
        } catch (Throwable $e) {
            Notification::make()->title('İK Excel üretilemedi')->body($e->getMessage())->danger()->send();

            return null;
        }
    }

    public function ikPdfIndir(): ?StreamedResponse
    {
        try {
            $this->veri = HapYonetimServisi::veriKaydet($this->veri, 'İK Personel & Branş PDF Üretildi', '8.1.26–8.1.28 personel dağılım raporu indirildi.');
            $sonuc = HapIkPersonelServisi::ikPdfUret($this->veri);

            return $this->pdfStream($sonuc['yol'], $sonuc['indir_ad']);
        } catch (Throwable $e) {
            Notification::make()->title('İK PDF üretilemedi')->body($e->getMessage())->danger()->send();

            return null;
        }
    }

    public function ikIstatistikExcelYukle(): void
    {
        $this->validate([
            'yuklenecekIkExcel' => ['required', 'file', 'mimes:xlsx', 'max:20480'],
        ], [
            'yuklenecekIkExcel.required' => 'Lütfen 5 sekmeli İK Excel (.xlsx) dosyasını seçin.',
            'yuklenecekIkExcel.mimes' => 'Yalnızca .xlsx uzantılı Excel dosyaları yüklenebilir.',
        ]);

        try {
            $sonuc = HapIkPersonelServisi::ikIstatistikExcelIceAktar($this->yuklenecekIkExcel->getRealPath(), $this->veri);
            $this->veri = HapYonetimServisi::veriKaydet($sonuc['veri'], '6 Aylık İK Excel İçe Aktarıldı', $sonuc['ozet_mesaj']);
            $this->yuklenecekIkExcel = null;
            unset($this->ikOzet, $this->dogrulamalar);

            Notification::make()->title('İK verileri güncellendi')->body($sonuc['ozet_mesaj'])->success()->send();
        } catch (Throwable $e) {
            Notification::make()->title('İK Excel okunamadı')->body($e->getMessage())->danger()->send();
        }
    }

    public function gsmDenetleVeKvkkIndir(): ?StreamedResponse
    {
        $this->validate([
            'yuklenecekGsmExcel' => ['required', 'file', 'mimes:xlsx', 'max:30720'],
        ], [
            'yuklenecekGsmExcel.required' => 'Lütfen personel iletişim Excel (.xlsx) dosyasını seçin.',
            'yuklenecekGsmExcel.mimes' => 'Yalnızca .xlsx uzantılı Excel dosyaları yüklenebilir.',
        ]);

        try {
            $py = (string) ($this->veri['yillik_ayarlar']['plan_yili'] ?? '2027');
            $sonuc = HapIkPersonelServisi::gsmDenetleVeKvkkExcelUret($this->yuklenecekGsmExcel->getRealPath(), $py);
            $this->yuklenecekGsmExcel = null;
            $this->gsmDenetimSonucu = [
                'toplam_satir' => $sonuc['toplam_satir'],
                'gecerli_gsm' => $sonuc['gecerli_gsm'],
                'eksik_gsm' => $sonuc['eksik_gsm'],
                'hatali_gsm' => $sonuc['hatali_gsm'],
            ];

            $hataliSayi = count($sonuc['hatali_gsm']);
            Notification::make()
                ->title("GSM Denetimi Tamamlandı ({$hataliSayi} hatalı)")
                ->body("{$sonuc['toplam_satir']} satır tarandı; KVKK maskeli Excel indiriliyor.")
                ->color($hataliSayi > 0 ? 'warning' : 'success')
                ->send();

            $yol = $sonuc['kvkk_yol'];
            $ad = $sonuc['kvkk_ad'];

            return response()->streamDownload(function () use ($yol): void {
                if (is_file($yol)) {
                    readfile($yol);
                    @unlink($yol);
                }
            }, $ad, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
        } catch (Throwable $e) {
            Notification::make()->title('GSM denetimi başarısız')->body($e->getMessage())->danger()->send();

            return null;
        }
    }

    // --- MODÜL 3: YORA (FORM-48/49) & PERİYODİK BAKIM / NDK / SKT TAKVİMİ ---

    public function yoraKayitEkle(): void
    {
        $liste = is_array($this->veri['yora_kayitlari'] ?? null) ? $this->veri['yora_kayitlari'] : [];
        $liste[] = [
            'blok_birim' => '',
            'kategori' => 'Dolap, Raf & Arşiv Sabitleme',
            'risk_sorun' => '',
            'onlem_sabitleme' => '',
            'sorumlu' => 'Teknik Hizmetler / BRS-İSS',
            'termin' => now()->addDays(60)->format('Y-m-d'),
            'durum' => 'Planlandı',
        ];
        $this->veri['yora_kayitlari'] = $liste;
    }

    public function yoraKayitSil(int $index): void
    {
        if (! isset($this->veri['yora_kayitlari'][$index])) {
            return;
        }
        unset($this->veri['yora_kayitlari'][$index]);
        $this->veri['yora_kayitlari'] = array_values($this->veri['yora_kayitlari']);
    }

    public function bakimSktEkle(): void
    {
        $liste = is_array($this->veri['periyodik_bakim_skt'] ?? null) ? $this->veri['periyodik_bakim_skt'] : [];
        $liste[] = [
            'kod' => 'BKM-'.str_pad((string) (count($liste) + 1), 2, '0', STR_PAD_LEFT),
            'kategori' => 'Jeneratör & UPS Yük Testi',
            'ekipman_sistem' => '',
            'periyot' => 'Yıllık',
            'sorumlu_birim' => 'Teknik Hizmetler / BRS-İSS',
            'son_tarih' => now()->format('Y-m-d'),
            'sonraki_tarih' => now()->addYear()->format('Y-m-d'),
            'not' => '',
        ];
        $this->veri['periyodik_bakim_skt'] = $liste;
    }

    public function bakimSktSil(int $index): void
    {
        if (! isset($this->veri['periyodik_bakim_skt'][$index])) {
            return;
        }
        unset($this->veri['periyodik_bakim_skt'][$index]);
        $this->veri['periyodik_bakim_skt'] = array_values($this->veri['periyodik_bakim_skt']);
    }

    public function yoraBakimPdfIndir(string $tip = 'tumu'): ?StreamedResponse
    {
        try {
            $this->veri = HapYonetimServisi::veriKaydet($this->veri, 'YORA & Periyodik Bakım PDF Üretildi', "Kapsam: {$tip}");
            $sonuc = HapYoraVeBakimServisi::raporPdfUret($this->veri, $tip);

            return $this->pdfStream($sonuc['yol'], $sonuc['indir_ad']);
        } catch (Throwable $e) {
            Notification::make()->title('YORA/Bakım PDF üretilemedi')->body($e->getMessage())->danger()->send();

            return null;
        }
    }

    public function yoraBakimExcelIndir(): ?StreamedResponse
    {
        try {
            $sonuc = HapYoraVeBakimServisi::excelUret($this->veri);
            $yol = $sonuc['yol'];
            $ad = $sonuc['indir_ad'];

            return response()->streamDownload(function () use ($yol): void {
                if (is_file($yol)) {
                    readfile($yol);
                    @unlink($yol);
                }
            }, $ad, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
        } catch (Throwable $e) {
            Notification::make()->title('YORA/Bakım Excel üretilemedi')->body($e->getMessage())->danger()->send();

            return null;
        }
    }

    // --- MODÜL 4: ARAÇ FİLOSU (8 ARAÇ + 13 ŞOFÖR + 13 İÇ ARAÇ) & KAN MERKEZİ ---

    public function aracEkle(): void
    {
        $liste = is_array($this->veri['arac_filosu']['araclar'] ?? null) ? $this->veri['arac_filosu']['araclar'] : [];
        $liste[] = [
            'arac_adi' => '',
            'plaka' => '',
            'kullanim_amaci' => 'Hizmet Aracı',
            'muayene_bitis' => now()->addYear()->format('Y-m-d'),
            'sigorta_bitis' => now()->addYear()->format('Y-m-d'),
        ];
        $this->veri['arac_filosu']['araclar'] = $liste;
    }

    public function aracSil(int $index): void
    {
        if (! isset($this->veri['arac_filosu']['araclar'][$index])) {
            return;
        }
        unset($this->veri['arac_filosu']['araclar'][$index]);
        $this->veri['arac_filosu']['araclar'] = array_values($this->veri['arac_filosu']['araclar']);
    }

    public function soforEkle(): void
    {
        $liste = is_array($this->veri['arac_filosu']['soforler'] ?? null) ? $this->veri['arac_filosu']['soforler'] : [];
        $liste[] = [
            'sira' => count($liste) + 1,
            'ad_soyad' => '',
            'mezuniyet' => 'Lise',
            'meslek' => 'Şoför',
            'telefon' => '',
            'ehliyet' => 'B',
        ];
        $this->veri['arac_filosu']['soforler'] = $liste;
    }

    public function soforSil(int $index): void
    {
        if (! isset($this->veri['arac_filosu']['soforler'][$index])) {
            return;
        }
        unset($this->veri['arac_filosu']['soforler'][$index]);
        $this->veri['arac_filosu']['soforler'] = array_values($this->veri['arac_filosu']['soforler']);
    }

    public function filoKanPdfIndir(bool $kvkk = false): ?StreamedResponse
    {
        try {
            $sonuc = HapFiloVeKanServisi::raporPdfUret($this->veri, $kvkk);

            return $this->pdfStream($sonuc['yol'], $sonuc['indir_ad']);
        } catch (Throwable $e) {
            Notification::make()->title('Filo & Kan Merkezi PDF üretilemedi')->body($e->getMessage())->danger()->send();

            return null;
        }
    }

    public function filoKanExcelIndir(): ?StreamedResponse
    {
        try {
            $sonuc = HapFiloVeKanServisi::excelUret($this->veri);
            $yol = $sonuc['yol'];
            $ad = $sonuc['indir_ad'];

            return response()->streamDownload(function () use ($yol): void {
                if (is_file($yol)) {
                    readfile($yol);
                    @unlink($yol);
                }
            }, $ad, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
        } catch (Throwable $e) {
            Notification::make()->title('Filo & Kan Merkezi Excel üretilemedi')->body($e->getMessage())->danger()->send();

            return null;
        }
    }

    // --- MODÜL 5 & 6: FORM-47 REHBER, EVRAK KASASI & YÖNETİCİ DEĞİŞİKLİĞİ SİHİRBAZI ---

    public function rehberSatirEkle(): void
    {
        $liste = is_array($this->veri['dis_kurum_rehberi'] ?? null) ? $this->veri['dis_kurum_rehberi'] : [];
        $liste[] = ['kurum' => '', 'telefon' => '', 'ozellik' => 'Sabit Telefon', 'son_teyit' => now()->format('Y-m-d')];
        $this->veri['dis_kurum_rehberi'] = $liste;
    }

    public function rehberSatirSil(int $index): void
    {
        if (! isset($this->veri['dis_kurum_rehberi'][$index])) {
            return;
        }
        unset($this->veri['dis_kurum_rehberi'][$index]);
        $this->veri['dis_kurum_rehberi'] = array_values($this->veri['dis_kurum_rehberi']);
    }

    public function form47PdfIndir(): ?StreamedResponse
    {
        try {
            $sonuc = HapRehberVeArsivServisi::form47PdfUret($this->veri);

            return $this->pdfStream($sonuc['yol'], $sonuc['indir_ad']);
        } catch (Throwable $e) {
            Notification::make()->title('Form-47 PDF üretilemedi')->body($e->getMessage())->danger()->send();

            return null;
        }
    }

    public function evrakKasasinaYukle(): void
    {
        $this->validate([
            'evrakBaslik' => ['required', 'string', 'min:3', 'max:200'],
            'yuklenecekEvrak' => ['required', 'file', 'mimes:pdf,png,jpg,jpeg,docx,xlsx', 'max:25600'],
        ], [
            'evrakBaslik.required' => 'Belge veya kroki başlığını giriniz.',
            'yuklenecekEvrak.required' => 'Lütfen yüklenecek dosyayı seçin.',
            'yuklenecekEvrak.mimes' => 'PDF, PNG, JPG, DOCX veya XLSX yüklenebilir.',
        ]);

        $klasor = HapRehberVeArsivServisi::evrakKlasoru();
        File::ensureDirectoryExists($klasor);

        $ext = strtolower((string) $this->yuklenecekEvrak->getClientOriginalExtension());
        $temizAd = preg_replace('/[^A-Za-z0-9._-]/', '_', (string) $this->yuklenecekEvrak->getClientOriginalName()) ?: "evrak.{$ext}";
        $dosyaAdi = now()->format('Ymd_His').'_'.$temizAd;
        $hedef = $klasor.DIRECTORY_SEPARATOR.$dosyaAdi;
        File::copy($this->yuklenecekEvrak->getRealPath(), $hedef);

        $liste = is_array($this->veri['evrak_kasasi'] ?? null) ? $this->veri['evrak_kasasi'] : [];
        array_unshift($liste, [
            'yil' => trim($this->evrakYili) ?: (string) ($this->veri['yillik_ayarlar']['plan_yili'] ?? '2027'),
            'kategori' => $this->evrakKategori,
            'baslik' => trim($this->evrakBaslik),
            'dosya' => $dosyaAdi,
            'boyut_kb' => (int) ceil((int) File::size($hedef) / 1024),
            'tarih' => now()->timezone('Europe/Istanbul')->format('d.m.Y H:i'),
        ]);
        $this->veri['evrak_kasasi'] = $liste;
        $this->veri = HapYonetimServisi::veriKaydet($this->veri, 'Evrak Kasasına Belge Yüklendi', "{$this->evrakBaslik} ({$dosyaAdi})");

        $this->yuklenecekEvrak = null;
        $this->evrakBaslik = '';

        Notification::make()->title('Belge kasaya yüklendi')->success()->send();
    }

    public function evrakIndir(int $index): ?StreamedResponse
    {
        try {
            $kayit = $this->veri['evrak_kasasi'][$index] ?? null;
            if (! is_array($kayit) || empty($kayit['dosya'])) {
                return null;
            }
            $yol = HapRehberVeArsivServisi::guvenliEvrakYolu((string) $kayit['dosya']);
            $ad = (string) $kayit['dosya'];

            return response()->streamDownload(function () use ($yol): void {
                if (is_file($yol)) {
                    readfile($yol);
                }
            }, $ad);
        } catch (Throwable $e) {
            Notification::make()->title('Belge indirilemedi')->body($e->getMessage())->danger()->send();

            return null;
        }
    }

    public function evrakSil(int $index): void
    {
        $kayit = $this->veri['evrak_kasasi'][$index] ?? null;
        if (! is_array($kayit)) {
            return;
        }
        if (! empty($kayit['dosya'])) {
            HapRehberVeArsivServisi::evrakSil((string) $kayit['dosya']);
        }
        unset($this->veri['evrak_kasasi'][$index]);
        $this->veri['evrak_kasasi'] = array_values($this->veri['evrak_kasasi']);
        $this->veri = HapYonetimServisi::veriKaydet($this->veri, 'Evrak Kasasından Belge Silindi', (string) ($kayit['baslik'] ?? ''));
    }

    public function yoneticiDegisikligiUygula(): void
    {
        try {
            $sonuc = HapRehberVeArsivServisi::yoneticiDegisikligiUygula($this->veri, [
                'oye_id' => $this->degisimOyeId,
                'rol' => $this->degisimRol,
                'yeni_ad' => $this->degisimYeniAd,
                'yeni_unvan' => $this->degisimYeniUnvan,
                'yeni_tel' => $this->degisimYeniTel,
                'yeni_email' => $this->degisimYeniEmail,
                'neden' => $this->degisimNedeni,
            ]);

            $this->veri = HapYonetimServisi::veriKaydet($sonuc['veri'], 'OYE Yönetici Değişikliği (Md. 15/1)', $sonuc['ozet']);
            $this->sonDegisimEbys = $sonuc['ebys_metin'];
            $this->degisimYeniAd = '';
            $this->degisimYeniUnvan = '';
            $this->degisimYeniTel = '';
            $this->degisimYeniEmail = '';

            Notification::make()->title('Yönetici değişikliği kaydedildi')->body($sonuc['ozet'])->success()->send();
        } catch (Throwable $e) {
            Notification::make()->title('Değişiklik uygulanamadı')->body($e->getMessage())->danger()->send();
        }
    }

    private function pdfStream(string $yol, string $ad): StreamedResponse
    {
        return response()->streamDownload(function () use ($yol): void {
            if (is_file($yol)) {
                readfile($yol);
                @unlink($yol);
            }
        }, $ad, ['Content-Type' => 'application/pdf']);
    }

    public function modulYukle(): void
    {
        $this->validate([
            'yuklenecekModul' => ['required', 'file', 'mimes:docx', 'max:204800'],
        ], [
            'yuklenecekModul.required' => 'Lütfen bir Word (.docx) şablon dosyası seçin.',
            'yuklenecekModul.mimes' => 'Yalnızca .docx uzantılı Word dosyaları yüklenebilir.',
            'yuklenecekModul.max' => 'Dosya boyutu en fazla 200 MB olabilir.',
        ]);

        $orijinalAd = basename((string) $this->yuklenecekModul->getClientOriginalName());
        $guvenliAd = preg_replace('/[^A-Za-z0-9._-]/', '_', $orijinalAd) ?: ('HAP_Sablon_'.now()->format('Ymd_His').'.docx');
        if (! str_ends_with(strtolower($guvenliAd), '.docx')) {
            $guvenliAd .= '.docx';
        }

        $hedefKlasor = HapYonetimServisi::sablonKlasoru();
        File::ensureDirectoryExists($hedefKlasor);
        $hedefYol = $hedefKlasor.DIRECTORY_SEPARATOR.$guvenliAd;

        File::copy($this->yuklenecekModul->getRealPath(), $hedefYol);
        $this->yuklenecekModul = null;
        unset($this->sablonlar);

        $this->veri = HapYonetimServisi::veriKaydet(
            $this->veri,
            'Word Şablonu Yüklendi',
            "{$guvenliAd} şablon klasörüne eklendi."
        );

        Notification::make()
            ->title('Word şablonu eklendi')
            ->body("{$guvenliAd} artık çıktılara dahil edilecek.")
            ->success()
            ->send();
    }

    /** Tek şablon varsa doğrudan .docx, birden fazla şablon varsa toplu .zip indirir. */
    /** Word üretiminde takipteki tabloların sonucunu bildirir; bulunamayan tablo sessizce geçilmez. */
    private function tabloRaporuBildir(array $rapor): void
    {
        if (($rapor['tablo'] ?? 0) > 0) {
            Notification::make()->title("Word tabloları güncellendi: {$rapor['tablo']} tablo")
                ->body("{$rapor['hucre']} hücre, {$rapor['satir_eklenen']} yeni satır, {$rapor['satir_silinen']} silinen satır yerine yazıldı.")
                ->success()->send();
        }
        if (($rapor['cizelge_kayit'] ?? 0) > 0 || ($rapor['tatbikat_hucre'] ?? 0) > 0 || ($rapor['plan_eki'] ?? 0) > 0 || ($rapor['baslik_duzeltme'] ?? 0) > 0) {
            Notification::make()->title('mehse verisi Word’e işlendi')
                ->body('Tablo 2’ye '.($rapor['cizelge_kayit'] ?? 0).' değişiklik kaydı, Form-44’e '.($rapor['tatbikat_hucre'] ?? 0).' tatbikat tarihi yazıldı; plana '.($rapor['plan_eki'] ?? 0).' mevzuat paragrafı eklendi; '.($rapor['baslik_duzeltme'] ?? 0).' başlık numarası düzeltildi. İçindekiler Word açılırken güncellenir (Word sorarsa “Evet” deyin).')
                ->success()->send();
        }
        if (! empty($rapor['bilgiler'])) {
            Notification::make()->title('Word’de güncellenmeyen alan var')
                ->body(implode(' ', (array) $rapor['bilgiler']))
                ->warning()->persistent()->send();
        }
        if (! empty($rapor['uyarilar'])) {
            Notification::make()->title('Bazı takip tabloları Word’e yazılamadı')
                ->body(implode(' ', (array) $rapor['uyarilar']))
                ->danger()->persistent()->send();
        }
    }

    /** Yeni Yıl Sihirbazı adımları bitmeden Word üretilirse hatırlatır (üretimi engellemez). */
    private function sihirbazEksikUyar(): void
    {
        $eksik = HapYeniYilSihirbaziServisi::eksikAdimlar($this->veri);
        if ($eksik === []) {
            return;
        }
        Notification::make()
            ->title('Yeni Yıl Sihirbazı: '.count($eksik).' adım işaretlenmedi')
            ->body('Kontrol edilmemiş: '.implode(', ', $eksik).'. Word yine de üretildi; “16. Yeni Yıl Sihirbazı” sekmesinden tamamlayın.')
            ->warning()->send();
    }

    public function anaCiktiIndir(bool $kvkk = false): ?StreamedResponse
    {
        $sablonlar = $this->sablonlar;
        if (count($sablonlar) === 1) {
            return $this->tekModulIndir($sablonlar[0]['ad'], $kvkk);
        }

        return $this->topluZipIndir($kvkk);
    }

    public function tekModulIndir(string $dosyaAdi, bool $kvkk = false): ?StreamedResponse
    {
        try {
            $sonuc = HapYonetimServisi::wordUret($dosyaAdi, $this->veri, $kvkk);
            $this->sonUretimOzeti = [[
                'dosya' => $sonuc['indir_ad'],
                'duzeltme' => $sonuc['duzeltme'],
                'kvkk_maske' => $sonuc['kvkk_maske'],
                'tablo_rapor' => $sonuc['tablo_rapor'],
            ]];
            $this->tabloRaporuBildir($sonuc['tablo_rapor']);
            $this->sihirbazEksikUyar();

            $tip = $kvkk ? 'KVKK Maskeli Word Üretildi' : 'İç Nüsha Word Üretildi';
            $this->veri = HapYonetimServisi::veriKaydet(
                $this->veri,
                $tip,
                "{$sonuc['indir_ad']} üretildi ({$sonuc['duzeltme']} alan eşleştirme, {$sonuc['kvkk_maske']} KVKK maskeleme)."
            );

            $yol = $sonuc['yol'];
            $indirAd = $sonuc['indir_ad'];

            return response()->streamDownload(function () use ($yol): void {
                if (is_file($yol)) {
                    readfile($yol);
                    @unlink($yol);
                }
            }, $indirAd, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            ]);
        } catch (Throwable $e) {
            Notification::make()
                ->title('Word dosyası üretilemedi')
                ->body($e->getMessage())
                ->danger()
                ->send();

            return null;
        }
    }

    public function topluZipIndir(bool $kvkk = false): ?StreamedResponse
    {
        try {
            $sonuc = HapYonetimServisi::topluZipUret($this->veri, $kvkk);
            $this->sonUretimOzeti = $sonuc['ozet'];
            foreach ($sonuc['ozet'] as $o) {
                $this->tabloRaporuBildir((array) ($o['tablo_rapor'] ?? []));
            }
            $this->sihirbazEksikUyar();

            $toplamDuzeltme = array_sum(array_column($sonuc['ozet'], 'duzeltme'));
            $toplamMaske = array_sum(array_column($sonuc['ozet'], 'kvkk_maske'));
            $modulSayisi = count($sonuc['ozet']);
            $tip = $kvkk ? 'Dış Paylaşım (KVKK Maskeli ZIP)' : 'İç Nüsha (Toplu Word ZIP)';

            $this->veri = HapYonetimServisi::veriKaydet(
                $this->veri,
                $tip,
                "{$modulSayisi} Word dosyası paketlendi ({$toplamDuzeltme} alan güncelleme, {$toplamMaske} KVKK maskeleme)."
            );

            $yol = $sonuc['yol'];
            $indirAd = $sonuc['indir_ad'];

            return response()->streamDownload(function () use ($yol): void {
                if (is_file($yol)) {
                    readfile($yol);
                    @unlink($yol);
                }
            }, $indirAd, [
                'Content-Type' => 'application/zip',
            ]);
        } catch (Throwable $e) {
            Notification::make()
                ->title('ZIP paketi üretilemedi')
                ->body($e->getMessage())
                ->danger()
                ->send();

            return null;
        }
    }

    public function masterExcelIndir(): ?StreamedResponse
    {
        try {
            $sonuc = HapYonetimServisi::masterExcelUret($this->veri);
            $this->veri = HapYonetimServisi::veriKaydet(
                $this->veri,
                'Master Excel Dışa Aktarıldı',
                "{$sonuc['indir_ad']} indirildi."
            );

            $yol = $sonuc['yol'];
            $indirAd = $sonuc['indir_ad'];

            return response()->streamDownload(function () use ($yol): void {
                if (is_file($yol)) {
                    readfile($yol);
                    @unlink($yol);
                }
            }, $indirAd, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]);
        } catch (Throwable $e) {
            Notification::make()
                ->title('Excel üretilemedi')
                ->body($e->getMessage())
                ->danger()
                ->send();

            return null;
        }
    }
}
