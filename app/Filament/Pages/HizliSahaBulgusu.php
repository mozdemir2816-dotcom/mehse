<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\AileAnaSayfasi;
use App\Filament\Concerns\SinirliErisim;
use App\Filament\Support\DosyaKabul;
use App\Models\Firma;
use App\Models\SahaBulgusu;
use App\Support\BulguDonusturucu;
use App\Support\BulguHavuzu;
use App\Support\DofOnayServisi;
use App\Support\DofTabloOkuyucu;
use App\Support\GeminiSahaAnalizi;
use App\Support\SahaBulgusuUretici;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\WithFileUploads;
use UnitEnum;

/**
 * Saha Bulguları — saha kontrollerinin TEK GİRİŞ NOKTASI ("tek bulgu, çok
 * çıktı", 08.10.2026; önceki adı Hızlı Saha Bulgusu, isgsuite "Hızlı bulgu").
 * Bulgu girişi: elle, fotoğraftan AI, açıklamadan AI, Word/Excel'den aktar
 * (DÖF tablosu formatı — başka yapay zekaya hazırlatılan rapor). Kayıt: yer +
 * GPS, 75 tehlike kategorisi, uygunsuzluk, mevcut önlem, yasal gerekçe, 5×5
 * risk (öncelik skordan ya da elle), aksiyon / sorumlu / termin, 5 fotoğraf.
 * Durumlar açık / devam ediyor / ertelendi / kapandı; seçilen bulgular DÖF'e
 * aktarılır. Adres (slug) eski bağlantılar bozulmasın diye aynı kaldı.
 */
class HizliSahaBulgusu extends Page
{
    use AileAnaSayfasi;
    use SinirliErisim;
    use WithFileUploads;
    use \App\Filament\Concerns\WhatsAppGonderir;

    protected string $view = 'filament.pages.hizli-saha-bulgusu';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-camera';

    /** Sol menüde üst düzey giriş (30.10.2026): "Genel" grubundan çıkarıldı, Ana Sayfa'nın hemen altında. */
    protected static string|UnitEnum|null $navigationGroup = '3. Saha Denetim ve DÖF';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'hizli-saha-bulgusu';

    protected static ?string $title = 'Saha Bulguları';

    protected static ?string $navigationLabel = 'Saha Gözlem & DÖF';

    // --- Form ---
    #[Url(as: 'firma')]
    public ?int $firmaId = null;

    /** Son Word/Excel aktarımında fotoğrafa çember çizilen madde sayısı (bildirim için). */
    protected int $isaretlenen = 0;

    /** Son aktarımda Fotoğraf No dolu ama fotoğraf bağlanamayan madde sayısı ve seçilen fotoğraf sayısı. */
    protected int $fotosuz = 0;

    protected int $yuklenenFoto = 0;

    public ?string $bolum = null;

    public ?string $gozlemKonumu = null;

    public ?float $enlem = null;

    public ?float $boylam = null;

    public ?string $kategori = null;

    public ?string $tehlike = null;

    public ?string $uygunsuzluk = null;

    public ?string $mevcutOnlemler = null;

    public ?string $yasalGerekce = null;

    public int $olasilik = 3;

    public int $siddet = 3;

    /** Boş = 5×5 skordan otomatik. */
    public ?string $oncelik = null;

    /** ISO 45001 Kontrol Hiyerarşisi (F1). */
    public ?string $kontrolHiyerarsisi = null;

    public ?string $aksiyon = null;

    public ?string $sorumlu = null;

    public ?string $termin = null;

    /** @var array<int, mixed> */
    public array $yeniFotograflar = [];

    /** "AI ile doldur" sırasında diske yazılmış fotoğraflar (kayıtta yeniden yüklenmez). */
    public array $kaydedilenFotolar = [];

    /** Fotoğraf işaretleme penceresinden gelen (kırmızı çemberli) resim; bkz. fotoIsaretliUygula(). */
    public $isaretliFoto = null;

    public string $kaynak = 'manuel';

    /** Açıklamadan AI için serbest metin. */
    public ?string $aciklamaMetni = null;

    /** AI'ın forma yazılan ilk tespit dışında bulduğu tespitler (toplu eklenebilir). */
    public array $aiEkTespitler = [];

    /** AiDofAnalizServisi tarafından üretilen son yapılandırılmış DÖF + Fine-Kinney önerisi (yalnız önizleme, otomatik kaydetmez). */
    public ?array $aiDofOneri = null;

    // --- Liste ---
    #[Url(as: 'sekme')]
    public ?string $listeDurum = 'acik';

    /** Tek seferde çizilen bulgu üst sınırı (100+ kayıtta DOM yavaşlamasın). */
    public int $listeLimit = 25;

    /** @var array<int, int|string> DÖF'e toplu aktarım için seçili bulgu id'leri */
    public array $secili = [];

    public function mount(): void
    {
        $sekmeParam = request()->query('sekme');
        if (is_string($sekmeParam) && $sekmeParam !== '') {
            if ($sekmeParam === 'onay_bekliyor') {
                $sekmeParam = SahaBulgusu::STATUS_PENDING_APPROVAL;
            }
            if (in_array($sekmeParam, ['acik', SahaBulgusu::STATUS_PENDING_APPROVAL, 'ertelendi', 'kapandi'], true)) {
                $this->listeDurum = $sekmeParam;
            }
        }

        if ($firmaId = request()->integer('firma')) {
            if (array_key_exists($firmaId, $this->firmalar)) {
                $this->firmaId = $firmaId;
            }
        }

        // Ziyaret Modu "uygunsuz" işareti: plan maddesi taslak olarak gelir (yalnız kendi firması).
        if ($taslak = session()->pull('hizli_bulgu_taslak')) {
            if (array_key_exists((int) $taslak['firma_id'], $this->firmalar)) {
                $this->firmaId = (int) $taslak['firma_id'];
                $this->uygunsuzluk = $taslak['uygunsuzluk'] ?? null;
                $this->bolum = $taslak['bolum'] ?? null;
            }
        }

        // Saha modülü ortak firma bağlamı (App\Support\KomutaFirma): başka sayfada seçilen firma burada açılır.
        $this->firmaId ??= \App\Support\KomutaFirma::baslangic($this->firmalar);

        // Adresten / taslaktan gelen firma da ortak bağlama yazılır (üstteki firma bilgi çubuğu için).
        if ($this->firmaId) {
            \App\Support\KomutaFirma::sec($this->firmaId);
        }
    }

    #[Computed]
    public function firmalar(): array
    {
        return Firma::calismaPortfoyu()->orderBy('unvan')->secenekler()->all();
    }

    /** Bulguya bağlanmamış eski DÖF / Tespit-Öneri maddesi sayısı. */
    #[Computed]
    public function baglanmamisSayisi(): int
    {
        return BulguHavuzu::baglanmamisMaddeSayisi((int) Filament::auth()->id());
    }

    /** Seçili firmadaki önceki bulguların bölümleri — hızlı seçim önerisi. @return array<int, string> */
    #[Computed]
    public function bolumOnerileri(): array
    {
        return $this->firmaId && array_key_exists($this->firmaId, $this->firmalar)
            ? SahaBulgusu::query()->where('firma_id', $this->firmaId)->whereNotNull('bolum')->distinct()->orderBy('bolum')->pluck('bolum')->all()
            : [];
    }

    private function bulguSorgusu()
    {
        return SahaBulgusu::query()
            ->whereIn('firma_id', array_keys($this->firmalar))
            ->when($this->firmaId, fn ($q) => $q->where('firma_id', $this->firmaId))
            ->when($this->listeDurum === 'acik', fn ($q) => $q->whereIn('durum', ['acik', 'devam_ediyor', SahaBulgusu::STATUS_REJECTED]))
            ->when($this->listeDurum === SahaBulgusu::STATUS_PENDING_APPROVAL, fn ($q) => $q->where('durum', SahaBulgusu::STATUS_PENDING_APPROVAL))
            ->when($this->listeDurum && ! in_array($this->listeDurum, ['acik', SahaBulgusu::STATUS_PENDING_APPROVAL], true), fn ($q) => $q->where('durum', $this->listeDurum));
    }

    #[Computed]
    public function bulguToplamSayisi(): int
    {
        return $this->bulguSorgusu()->count();
    }

    /** @return Collection<int, SahaBulgusu> */
    #[Computed]
    public function bulgular(): Collection
    {
        return $this->bulguSorgusu()
            ->with('firma')
            ->latest('id')
            ->limit($this->listeLimit)
            ->get();
    }

    public function dahaFazlaGoster(): void
    {
        $this->listeLimit += 25;
        unset($this->bulgular);
    }

    public function tumunuGoster(): void
    {
        $this->listeLimit = max(500, $this->bulguToplamSayisi);
        unset($this->bulgular);
    }

    /** @return array{toplam: int, acik: int, ertelenen: int, kritik: int, gecikmis: int, kapandi: int, basari: int} */
    #[Computed]
    public function ozet(): array
    {
        $hepsi = SahaBulgusu::query()
            ->whereIn('firma_id', array_keys($this->firmalar))
            ->when($this->firmaId, fn ($q) => $q->where('firma_id', $this->firmaId))
            ->get();
        $acikListe = $hepsi->whereIn('durum', ['acik', 'devam_ediyor', SahaBulgusu::STATUS_REJECTED]);
        $ertelenen = $hepsi->where('durum', 'ertelendi')->count();
        $kapandi = $hepsi->where('durum', 'kapandi')->count();
        $acikTumu = $hepsi->filter->acikMi();

        return [
            'toplam' => $hepsi->count(),
            'acik' => $acikListe->count(),
            'ertelenen' => $ertelenen,
            'kritik' => $acikTumu->filter(fn (SahaBulgusu $b) => $b->oncelikAnahtari() === 'kritik')->count(),
            'gecikmis' => $acikTumu->filter->terminGectiMi()->count(),
            'kapandi' => $kapandi,
            // Başarı oranı = kapatılan / toplam bulgu.
            'basari' => $hepsi->count() > 0 ? (int) round($kapandi / $hepsi->count() * 100) : 0,
        ];
    }

    /** İSG Uzmanı onayı bekleyen (PENDING_APPROVAL) DÖF sayısı. */
    #[Computed]
    public function onayBekleyenSayisi(): int
    {
        return SahaBulgusu::query()
            ->whereIn('firma_id', array_keys($this->firmalar))
            ->when($this->firmaId, fn ($q) => $q->where('firma_id', $this->firmaId))
            ->where('durum', SahaBulgusu::STATUS_PENDING_APPROVAL)
            ->count();
    }

    /** Listedeki hızlı kapatma notları (bulgu id => not). */
    public array $kapatNotlari = [];

    /** Listedeki hızlı kapatma fotoğrafları (bulgu id => UploadedFile). */
    public array $kapatFotolari = [];

    /** Sekme değişimi: Açık Kayıtlar ('acik'), Onay Bekleyenler ('PENDING_APPROVAL'), Ertelenen ('ertelendi'), Kapatılanlar Arşiv ('kapandi'). */
    public function sekmeSec(string $sekme): void
    {
        if ($sekme === 'onay_bekliyor') {
            $sekme = SahaBulgusu::STATUS_PENDING_APPROVAL;
        }

        if (! in_array($sekme, ['acik', SahaBulgusu::STATUS_PENDING_APPROVAL, 'ertelendi', 'kapandi'], true)) {
            return;
        }

        $this->listeDurum = $sekme;
        $this->listeLimit = 25;
        $this->secili = [];
        $this->yenile();
    }

    /** İşverenin yüklediği düzeltme kanıtını tek tıkla onaylar, CLOSED olarak kilitler ve arşive alır. */
    public function onaylaVeKapat(int $id): void
    {
        $b = $this->bulgu($id);
        /** @var \App\Models\User $uzman */
        $uzman = Filament::auth()->user();

        DofOnayServisi::uzmanOnaylaVeKapat($b, $uzman);
        $this->yenile();

        Notification::make()
            ->title('Düzeltme kanıtı onaylandı ve DÖF kapatıldı')
            ->body("{$b->bulgu_no} kalıcı arşive (CLOSED) kilitlendi ve işverene bildirim gönderildi.")
            ->success()
            ->send();
    }

    /** Satırdan hızlı kapatma: not + kapanış fotoğrafı + closed_at + closed_by zorunludur. */
    public function hizliKapat(int $id): void
    {
        $b = $this->bulgu($id);
        abort_if($b->kapaliMi(), 403, 'Kapatılmış (CLOSED) kayıt düzenlenemez.');

        $not = trim((string) ($this->kapatNotlari[$id] ?? ''));

        if (mb_strlen($not) < 3) {
            Notification::make()->title('Kapatma notu yazın')->body('Yapılan düzeltmeyi kısaca belirtin.')->warning()->send();

            return;
        }

        $fotoDosya = $this->kapatFotolari[$id] ?? null;
        $kanitYolu = null;

        if ($fotoDosya) {
            $this->validate([
                "kapatFotolari.{$id}" => ['image', 'max:10240'],
            ], [
                "kapatFotolari.{$id}.image" => 'Kapanış kanıtı geçerli bir fotoğraf dosyası olmalıdır.',
            ]);
            $kanitYolu = $fotoDosya->store('dof-kanit', 'public');
        } elseif (filled($b->mevcutKanitYolu())) {
            $kanitYolu = $b->mevcutKanitYolu();
        }

        if (blank($kanitYolu)) {
            Notification::make()
                ->title('Kapanış fotoğrafı zorunludur')
                ->body('Kayıt kapatılırken giderildiğini gösteren kapanış fotoğrafı yüklenmelidir.')
                ->danger()
                ->send();

            return;
        }

        $simdi = now();
        $b->update([
            'durum' => 'kapandi',
            'kapanis_tarihi' => $simdi->toDateString(),
            'closed_at' => $simdi,
            'closed_by' => Filament::auth()->id(),
            'closed_by_name' => Filament::auth()->user()?->name,
            'kapanis_kaniti_dosya' => $kanitYolu,
            'kapanis_notu' => $not,
        ]);

        unset($this->kapatNotlari[$id], $this->kapatFotolari[$id]);
        $this->yenile();

        Notification::make()
            ->title('Bulgu kalıcı olarak kapatıldı ve arşive alındı')
            ->body('Kapatılan kayıt kilitlenmiştir; Kapatılanlar (Arşiv) sekmesinden PDF alınabilir.')
            ->success()
            ->send();
    }

    public function updated(string $alan): void
    {
        if ($alan === 'firmaId') {
            \App\Support\KomutaFirma::sec($this->firmaId);
        }

        if (in_array($alan, ['firmaId', 'listeDurum'], true)) {
            $this->listeLimit = 25;
            unset($this->bulgular, $this->bulguToplamSayisi, $this->ozet, $this->onayBekleyenSayisi, $this->bolumOnerileri);
            $this->secili = [];
        }
    }

    private function yenile(): void
    {
        unset($this->bulgular, $this->bulguToplamSayisi, $this->ozet, $this->onayBekleyenSayisi, $this->bolumOnerileri);
    }

    /** Tarayıcıdan gelen GPS koordinatı (Konum al düğmesi). */
    public function konumAyarla(float $enlem, float $boylam): void
    {
        $this->enlem = round($enlem, 7);
        $this->boylam = round($boylam, 7);
    }

    public function fotoSil(int $index): void
    {
        unset($this->yeniFotograflar[$index]);
        $this->yeniFotograflar = array_values($this->yeniFotograflar);
    }

    /**
     * Tarayıcıda çember çizilmiş fotoğrafı kaydeder ve taslaktaki orijinalin yerine koyar
     * ('yeni' = henüz yazılmamış yükleme, 'kayitli' = diske yazılmış). Fotoğraf sayısı değişmez.
     */
    public function fotoIsaretliUygula(string $tur, int $index): void
    {
        $this->validate(['isaretliFoto' => ['required', 'image', 'max:15360']], [], ['isaretliFoto' => 'işaretli fotoğraf']);

        $yol = $this->isaretliFoto->store('saha-bulgu-foto', 'public');
        $this->reset('isaretliFoto');

        if ($tur === 'yeni' && isset($this->yeniFotograflar[$index])) {
            unset($this->yeniFotograflar[$index]);
            $this->yeniFotograflar = array_values($this->yeniFotograflar);
            $this->kaydedilenFotolar[] = $yol;
        } elseif ($tur === 'kayitli' && isset($this->kaydedilenFotolar[$index])) {
            $this->kaydedilenFotolar[$index] = $yol;
        } else {
            Storage::disk('public')->delete($yol);
        }
    }

    private function fotoSayisi(): int
    {
        return count($this->kaydedilenFotolar) + count($this->yeniFotograflar);
    }

    /** Yeni seçilen fotoğrafları diske yazar (bir kez). */
    private function fotolariYaz(): void
    {
        foreach ($this->yeniFotograflar as $f) {
            $this->kaydedilenFotolar[] = $f->store('saha-bulgu-foto', 'public');
        }
        $this->yeniFotograflar = [];
    }

    private function aiBaglami(): ?string
    {
        return collect([$this->bolum ? 'Bölüm: '.$this->bolum : null, $this->kategori ? 'Odak tehlike: '.$this->kategori : null])->filter()->implode('. ') ?: null;
    }

    /** AI tespitini (GeminiSahaAnalizi) forma yazar. */
    private function aiTespitiniFormaYaz(array $t): void
    {
        $this->uygunsuzluk = $t['tespit'];
        $this->aksiyon = implode("\n", $t['oneriler'] ?? []);
        $this->yasalGerekce = $t['yasal_gerekce'] ?? $this->yasalGerekce;
        $this->siddet = max(1, min(5, 6 - (int) ($t['risk_derecesi'] ?? 3)));
        $this->oncelik = null;
        $this->tehlike ??= filled($t['kategori'] ?? null) ? $t['kategori'] : null;
        $this->kategori ??= static::kategoriEslestir($t['kategori'] ?? '');
        $this->gozlemKonumu ??= $t['bina_bolge'] ?? null;
        $this->kaynak = 'ai';
    }

    /** Kaydedince bulgunun gideceği yerler (kayıttan sonra da kalır: sahada art arda giriş). */
    /** 02.11.2026: varsayılan seçili; sayfadan atmaz, bulguyu bekleyen DÖF taslağına ekler. */
    public bool $dagitDof = true;

    public bool $dagitDefter = false;

    /**
     * "AI ile Analiz Et (Doldur)" — AiDofAnalizServisi ile fotoğraf ve/veya kısa nottan
     * yapılandırılmış tehlike, mevzuat dayanağı, DÖF aksiyonu, Fine-Kinney (maks. şiddet 40)
     * ve önerilen termin gününü forma doldurur; veritabanına otomatik kaydetmez.
     */
    public function aiDofAnalizEt(): void
    {
        $not = trim((string) ($this->aciklamaMetni ?: $this->uygunsuzluk));
        if ($this->fotoSayisi() === 0 && $not === '') {
            Notification::make()
                ->title('Fotoğraf veya kısa not gerekli')
                ->body('AI analizi için en az bir saha fotoğrafı ekleyin ya da kısa bir not yazın.')
                ->warning()
                ->send();

            return;
        }

        if ($this->yeniFotograflar !== []) {
            $this->fotolariYaz();
        }

        $fotoTamYol = null;
        if (! empty($this->kaydedilenFotolar[0])) {
            $aday = Storage::disk('public')->path($this->kaydedilenFotolar[0]);
            if (is_file($aday)) {
                $fotoTamYol = $aday;
            }
        }

        $sonuc = app(\App\Services\AiDofAnalizServisi::class)->analizEt($fotoTamYol, $not, $this->aiBaglami());
        $fk = $sonuc['fine_kinney'];
        $skor = (float) $fk['skor'];

        $this->aiDofOneri = $sonuc;
        $this->tehlike = $sonuc['tehlike_basligi'];
        $this->uygunsuzluk = filled($not)
            ? $sonuc['tehlike_basligi'].' — '.$not
            : $sonuc['tehlike_basligi'];
        $this->yasalGerekce = $sonuc['mevzuat_dayanagi'];
        $this->aksiyon = $sonuc['duzeltici_onleyici_faaliyet'];
        $this->termin = now()->addDays((int) $sonuc['onerilen_termin_gun'])->toDateString();
        $this->oncelik = match (true) {
            $skor >= 400 => 'kritik',
            $skor >= 200 => 'yuksek',
            $skor >= 70 => 'orta',
            default => 'dusuk',
        };
        $this->olasilik = match (true) {
            $fk['olasilik'] >= 6 => 5,
            $fk['olasilik'] >= 3 => 4,
            $fk['olasilik'] >= 1 => 3,
            $fk['olasilik'] >= 0.5 => 2,
            default => 1,
        };
        $this->siddet = match (true) {
            $fk['siddet'] >= 30 => 5,
            $fk['siddet'] >= 15 => 4,
            $fk['siddet'] >= 7 => 3,
            $fk['siddet'] >= 3 => 2,
            default => 1,
        };
        $this->kaynak = $sonuc['ai_aktif'] ? 'ai' : 'manuel';

        $bildirim = Notification::make()
            ->title($sonuc['ai_aktif'] ? 'AI DÖF önerisi forma dolduruldu' : 'Kural tabanlı DÖF önerisi dolduruldu')
            ->body($sonuc['uyari'] ?: "Fine-Kinney: {$fk['skor']} ({$fk['risk_sinifi']}) · Önerilen termin: {$sonuc['onerilen_termin_gun']} gün. İnceleyip 'Bulguyu Kaydet' ile onaylayın.");

        $sonuc['ai_aktif'] ? $bildirim->success()->send() : $bildirim->warning()->send();
    }

    /**
     * "✨ Yapay Zekâ ile Değerlendir": fotoğraf varsa fotoğraftan, yoksa yazılan nottan taslak üretir
     * (tehlike, olasılık/şiddet, yasal gerekçe forma yazılır; kaydetmeden önce kontrol edilir).
     */
    public function aiDegerlendir(): void
    {
        if ($this->fotoSayisi() > 0) {
            $this->aiIleDoldur();

            return;
        }

        if (filled($this->aciklamaMetni)) {
            $this->aciklamadanDoldur();

            return;
        }

        Notification::make()->title('Fotoğraf ekleyin ya da gördüğünüzü yazın')->body('AI değerlendirmesi için en az biri gerekir.')->warning()->send();
    }

    /** Fotoğraftan AI taslağı: ilk tespit forma, diğerleri toplu eklemeye hazır. */
    public function aiIleDoldur(): void
    {
        if ($this->fotoSayisi() === 0) {
            Notification::make()->title('Önce fotoğraf ekleyin')->danger()->send();

            return;
        }

        if (! GeminiSahaAnalizi::aktifMi()) {
            Notification::make()->title('Yapay zeka kullanılamıyor')->body('Gemini API anahtarı tanımlı değil — alanları elle doldurun.')->warning()->send();

            return;
        }

        $this->fotolariYaz();
        $sonuc = GeminiSahaAnalizi::analizEt($this->kaydedilenFotolar, $this->aiBaglami());

        if (! $sonuc) {
            Notification::make()->title('AI tespit üretemedi')->body('Alanları elle doldurun.')->warning()->send();

            return;
        }

        $this->aiTespitiniFormaYaz($sonuc[0]);
        $this->aiEkTespitler = array_values(array_slice($sonuc, 1));

        Notification::make()
            ->title('AI taslağı dolduruldu')
            ->body($this->aiEkTespitler ? count($sonuc).' tespit bulundu; ilki forma yazıldı. Diğerlerini "Kalan tespitleri ekle" ile ekleyebilirsiniz.' : 'Kontrol edip kaydedin.')
            ->success()
            ->send();
    }

    /** Açıklamadan AI taslağı (fotoğraf olmadan, sahada yazılan kısa nottan). */
    public function aciklamadanDoldur(): void
    {
        if (mb_strlen(trim((string) $this->aciklamaMetni)) < 5) {
            Notification::make()->title('Gördüğünüzü birkaç kelimeyle yazın')->danger()->send();

            return;
        }

        if (! GeminiSahaAnalizi::aktifMi()) {
            Notification::make()->title('Yapay zeka kullanılamıyor')->body('Gemini API anahtarı tanımlı değil — alanları elle doldurun.')->warning()->send();

            return;
        }

        $t = GeminiSahaAnalizi::aciklamadanUret($this->aciklamaMetni, $this->aiBaglami());

        if (! $t) {
            Notification::make()->title('AI tespit üretemedi')->body('Alanları elle doldurun.')->warning()->send();

            return;
        }

        $this->aiTespitiniFormaYaz($t);
        $this->aciklamaMetni = null;

        Notification::make()->title('AI taslağı dolduruldu')->body('Kontrol edip kaydedin.')->success()->send();
    }

    /** AI'ın bulduğu diğer tespitleri, aynı yer ve fotoğraflarla ayrı bulgular olarak kaydeder. */
    public function kalanTespitleriEkle(): void
    {
        if (! $this->firmaId || ! array_key_exists($this->firmaId, $this->firmalar) || ! $this->aiEkTespitler) {
            return;
        }

        foreach ($this->aiEkTespitler as $t) {
            $alanlar = BulguDonusturucu::gozlemMaddesinden([
                'tespit' => $t['tespit'],
                'oneriler_metni' => implode("\n", $t['oneriler'] ?? []),
                'yasal_gerekce' => $t['yasal_gerekce'] ?? null,
                'bina_bolge' => $t['bina_bolge'] ?? null,
                'kategori' => static::kategoriEslestir($t['kategori'] ?? ''),
                'risk_derecesi' => $t['risk_derecesi'] ?? 3,
                'kaynak' => 'foto',
            ]);

            SahaBulgusu::create([
                ...$alanlar,
                'firma_id' => $this->firmaId,
                'bolum' => $this->bolum,
                'gozlem_konumu' => $alanlar['bolum'] ?? $this->gozlemKonumu,
                'tehlike' => $t['kategori'] ?? null,
                'fotograflar' => array_values(array_filter([$t['foto_yolu'] ?? null])) ?: $this->kaydedilenFotolar,
                'kaydeden' => Filament::auth()->user()?->name,
            ]);
        }

        Notification::make()->title(count($this->aiEkTespitler).' bulgu daha eklendi')->success()->send();
        $this->aiEkTespitler = [];
        $this->yenile();
    }

    /** AI kategori metnini 75'lik listeden en yakın başlığa eşler (içerme). */
    public static function kategoriEslestir(string $metin): ?string
    {
        $m = mb_strtolower(trim($metin));

        if ($m === '') {
            return null;
        }

        return collect(config('isg.saha_tehlike_kategorileri'))
            ->first(fn (string $k) => str_contains($m, mb_strtolower($k)) || str_contains(mb_strtolower($k), $m));
    }

    public function kaydet(): void
    {
        $this->validate([
            'firmaId' => ['required', 'integer'],
            'uygunsuzluk' => ['required', 'string', 'min:5'],
            'olasilik' => ['required', 'integer', 'between:1,5'],
            'siddet' => ['required', 'integer', 'between:1,5'],
            'oncelik' => ['nullable', 'in:'.implode(',', array_keys(SahaBulgusu::ONCELIKLER))],
            'termin' => ['nullable', 'date'],
            'yeniFotograflar.*' => ['image', 'max:15360'],
        ], [], ['firmaId' => 'işyeri', 'uygunsuzluk' => 'uygunsuzluk tanımı']);

        abort_unless(array_key_exists($this->firmaId, $this->firmalar), 403);

        if ($this->fotoSayisi() > (int) config('isg.saha_bulgu.max_foto', 5)) {
            Notification::make()->title('En fazla '.config('isg.saha_bulgu.max_foto', 5).' fotoğraf')->danger()->send();

            return;
        }

        $this->fotolariYaz();

        $b = SahaBulgusu::create([
            'firma_id' => $this->firmaId,
            'kaynak' => $this->kaynak,
            'bolum' => $this->bolum,
            'gozlem_konumu' => $this->gozlemKonumu,
            'enlem' => $this->enlem,
            'boylam' => $this->boylam,
            'kategori' => $this->kategori,
            'tehlike' => $this->tehlike,
            'uygunsuzluk' => trim($this->uygunsuzluk),
            'mevcut_onlemler' => $this->mevcutOnlemler,
            'yasal_gerekce' => $this->yasalGerekce,
            'olasilik' => $this->olasilik,
            'siddet' => $this->siddet,
            'oncelik' => $this->oncelik ?: null,
            'kontrol_hiyerarsisi' => $this->kontrolHiyerarsisi ?: null,
            'aksiyon' => $this->aksiyon,
            'sorumlu' => $this->sorumlu,
            'termin' => $this->termin ?: null,
            'fotograflar' => $this->kaydedilenFotolar,
            'kaydeden' => Filament::auth()->user()?->name,
        ]);

        // Firma ve bölüm sonraki bulgu için kalsın (sahada aynı alanda devam).
        $this->reset('gozlemKonumu', 'enlem', 'boylam', 'kategori', 'tehlike', 'uygunsuzluk', 'mevcutOnlemler', 'yasalGerekce', 'aksiyon', 'sorumlu', 'termin', 'yeniFotograflar', 'kaydedilenFotolar', 'kaynak', 'olasilik', 'siddet', 'oncelik', 'kontrolHiyerarsisi');
        $this->yenile();

        $mesaj = $b->bulgu_no.' — risk '.$b->skor().' ('.$b->oncelikEtiketi().')';

        // Çoklu dağıtım: "Onaylı Deftere Yaz" bulguyu firmanın Tespit-Öneri defterine ekler.
        if ($this->dagitDefter) {
            $defter = \App\Models\TespitOneriDefteri::firmaIcin($b->firma);
            $defter->update(['maddeler' => [...($defter->maddeler ?? []), BulguDonusturucu::tespitOneriMaddesi($b)]]);
            $mesaj .= ' · deftere yazıldı';
        }

        // "DÖF Listesine Ekle" (02.11.2026): sahada art arda bulgu girerken sayfadan atmaz; bulgu
        // fotoğraflarıyla bekleyen DÖF taslağına eklenir (aynı işyerinde birikir), DÖF Oluştur açılınca gelir.
        $bildirim = Notification::make()->title('Bulgu kaydedildi')->success();

        if ($this->dagitDof) {
            $bekleyen = $this->dofTaslaginaEkle($b);
            $mesaj .= ' · DÖF taslağına eklendi ('.$bekleyen.' madde bekliyor)';
            $bildirim->actions([
                Action::make('dofAc')->label('DÖF Oluştur\'u aç ('.$bekleyen.')')->url(DofOlustur::getUrl())->button()->color('primary'),
            ]);
        }

        $bildirim->body($mesaj)->send();
    }

    /** Bulguyu oturumdaki bekleyen DÖF taslağına ekler (başka işyerinin taslağı varsa yenisiyle değişir); bekleyen madde sayısı. */
    private function dofTaslaginaEkle(SahaBulgusu $b): int
    {
        $taslak = session('dof_aktarim');
        $madde = BulguDonusturucu::dofMaddesi($b, bolumOnEki: true);

        if (is_array($taslak) && ($taslak['firma_id'] ?? null) === $b->firma_id && ! isset($taslak['tablo'])) {
            $taslak['maddeler'][] = $madde;
            $taslak['kaynak'] = 'Saha Bulguları';
        } else {
            $taslak = ['firma_id' => $b->firma_id, 'kaynak' => 'Saha Bulgusu '.$b->bulgu_no, 'maddeler' => [$madde]];
        }

        session(['dof_aktarim' => $taslak]);

        return count($taslak['maddeler']);
    }

    private function bulgu(int $id): SahaBulgusu
    {
        return SahaBulgusu::query()->whereIn('firma_id', array_keys($this->firmalar))->findOrFail($id);
    }

    public function kapatAction(): Action
    {
        return Action::make('kapat')
            ->label('Kapat')
            ->modalHeading(fn (array $arguments) => 'Kapalı Devre DÖF Kapanışı — '.$this->bulgu($arguments['id'])->bulgu_no)
            ->fillForm(function (array $arguments): array {
                $b = $this->bulgu($arguments['id']);

                return [
                    'kapanis_tarihi' => now()->toDateString(),
                    'kontrol_hiyerarsisi' => $b->kontrol_hiyerarsisi ?: 'muhendislik',
                    'hedef_olasilik' => $b->hedef_olasilik ?: 1,
                    'hedef_siddet' => $b->hedef_siddet ?: max(1, (int) $b->siddet - 1),
                    'etkinlik_puani' => $b->etkinlik_puani ?: 4,
                    'kapanis_notu' => $b->employer_note ?: ($b->isveren_kapanis_notu ?: $b->kapanis_notu),
                ];
            })
            ->schema(fn (array $arguments): array => [
                DatePicker::make('kapanis_tarihi')->label('Kapanış tarihi')->required(),
                Select::make('kontrol_hiyerarsisi')
                    ->label('Kontrol Hiyerarşisi (ISO 45001)')
                    ->options(SahaBulgusu::KONTROL_HIYERARSISI)
                    ->required(),
                Select::make('hedef_olasilik')
                    ->label('Kapanış Sonrası Artık Olasılık (1–5)')
                    ->options(config('isg.saha_bulgu.olasilik'))
                    ->required(),
                Select::make('hedef_siddet')
                    ->label('Kapanış Sonrası Artık Şiddet (1–5)')
                    ->options(config('isg.saha_bulgu.siddet'))
                    ->required(),
                Select::make('etkinlik_puani')
                    ->label('Önlem Etkinlik Puanı (1–5)')
                    ->options([
                        5 => '5 · Çok Etkin (Kök neden giderildi)',
                        4 => '4 · Etkin (Risk kabul edilebilir)',
                        3 => '3 · Orta (İzleme gerektirir)',
                        2 => '2 · Zayıf (Ek önlem gerekebilir)',
                        1 => '1 · Yetersiz',
                    ])
                    ->required(),
                FileUpload::make('kapanis_kaniti_dosya')
                    ->label('Kapanış Fotoğrafı (Zorunlu)')
                    ->helperText('Kayıt Kapatıldı (CLOSED) durumuna geçerken giderildiğini gösteren kapanış fotoğrafı zorunludur. İşveren kanıt fotoğrafı yüklediyse ayrıca yüklemeniz gerekmez.')
                    ->disk('public')
                    ->directory('dof-kanit')
                    ->image()
                    ->required(function () use ($arguments): bool {
                        $b = $this->bulgu((int) ($arguments['id'] ?? 0));

                        return blank($b->employer_proof_photo_path) && blank($b->isveren_kapanis_dosya);
                    })
                    ->maxSize(10240),
                Textarea::make('kapanis_notu')->label('Yapılan düzeltme ve doğrulama notu')->rows(3)->required(),
            ])
            ->action(function (array $data, array $arguments): void {
                $b = $this->bulgu((int) $arguments['id']);
                abort_if($b->kapaliMi(), 403, 'Kapatılmış (CLOSED) kayıt tekrar kapatılamaz veya düzenlenemez.');

                $kanit = $data['kapanis_kaniti_dosya'] ?? ($b->employer_proof_photo_path ?: $b->isveren_kapanis_dosya);

                if (blank($kanit)) {
                    Notification::make()
                        ->title('Kapanış fotoğrafı zorunludur')
                        ->body('Kayıt kapatılırken kapanış fotoğrafı yüklenmelidir.')
                        ->danger()
                        ->send();

                    return;
                }

                /** @var \App\Models\User $uzman */
                $uzman = Filament::auth()->user();
                DofOnayServisi::uzmanOnaylaVeKapat($b, $uzman, [
                    ...$data,
                    'kapanis_kaniti_dosya' => $kanit,
                ]);
                $this->yenile();

                Notification::make()
                    ->title('DÖF doğrulandı, kilitlendi ve arşive alındı')
                    ->body('Artık risk: '.$b->fresh()->artikRiskSkoru().' · Etkinlik: '.$data['etkinlik_puani'].'/5 · Kapatılan kayıt düzenlenemez ve silinemez.')
                    ->success()
                    ->send();
            });
    }

    /** Açık / reddedilen saha bulgusunu modal üzerinden düzenler (CLOSED kayıtlar düzenlenemez — 403). */
    public function duzenleAction(): Action
    {
        return Action::make('duzenle')
            ->modalHeading('Saha Bulgusunu Düzenle')
            ->modalDescription('Yalnızca açık veya reddedilmiş bulgular düzenlenebilir; kapatılmış (CLOSED) arşiv kayıtları kilitlidir.')
            ->modalSubmitActionLabel('Değişiklikleri Kaydet')
            ->fillForm(function (array $arguments): array {
                $b = $this->bulgu((int) ($arguments['id'] ?? 0));
                abort_if($b->kapaliMi(), 403, 'Kapatılmış (CLOSED) kayıt düzenlenemez.');

                return [
                    'bolum' => $b->bolum,
                    'gozlem_konumu' => $b->gozlem_konumu,
                    'uygunsuzluk' => $b->uygunsuzluk,
                    'aksiyon' => $b->aksiyon,
                    'oncelik' => $b->oncelikAnahtari(),
                    'sorumlu' => $b->sorumlu,
                    'termin' => $b->termin?->toDateString(),
                ];
            })
            ->schema([
                TextInput::make('bolum')->label('Bölüm / Saha Alanı')->maxLength(150),
                TextInput::make('gozlem_konumu')->label('Gözlem Konumu')->maxLength(200),
                Textarea::make('uygunsuzluk')->label('Uygunsuzluk / Tespit')->rows(3)->required(),
                Textarea::make('aksiyon')->label('Düzeltici / Önleyici Aksiyon')->rows(3),
                Select::make('oncelik')->label('Öncelik / Risk Seviyesi')->options(SahaBulgusu::ONCELIKLER)->required(),
                TextInput::make('sorumlu')->label('Sorumlu Kişi / Birim')->maxLength(150),
                DatePicker::make('termin')->label('Termin Tarihi'),
            ])
            ->action(function (array $data, array $arguments): void {
                $b = $this->bulgu((int) ($arguments['id'] ?? 0));
                abort_if($b->kapaliMi(), 403, 'Kapatılmış (CLOSED) kayıt düzenlenemez.');

                $b->update([
                    'bolum' => filled($data['bolum'] ?? null) ? trim((string) $data['bolum']) : null,
                    'gozlem_konumu' => filled($data['gozlem_konumu'] ?? null) ? trim((string) $data['gozlem_konumu']) : null,
                    'uygunsuzluk' => trim((string) $data['uygunsuzluk']),
                    'aksiyon' => filled($data['aksiyon'] ?? null) ? trim((string) $data['aksiyon']) : null,
                    'oncelik' => (string) $data['oncelik'],
                    'sorumlu' => filled($data['sorumlu'] ?? null) ? trim((string) $data['sorumlu']) : null,
                    'termin' => $data['termin'] ?: null,
                ]);
                $this->yenile();

                Notification::make()
                    ->title('Saha bulgusu güncellendi')
                    ->body($b->bulgu_no.' kaydedildi.')
                    ->success()
                    ->send();
            });
    }

    /** İşyeri portalından gelen kapanış kanıtı talebini zorunlu gerekçeyle reddeder (REJECTED) ve işverene bildirir. */
    public function isverenKanitReddetAction(): Action
    {
        return Action::make('isverenKanitReddet')
            ->modalHeading('Reddet / Tekrar Düzeltme İste')
            ->modalDescription('Zorunlu ret gerekçesi işveren ekranında kırmızı uyarı kutusunda görünecek ve e-posta / sistem bildirimi gönderilecektir.')
            ->schema([
                Textarea::make('ret_nedeni')->label('Ret Gerekçesi (Zorunlu)')->rows(3)->required(),
            ])
            ->modalSubmitActionLabel('Reddet ve Tekrar Düzeltme İste')
            ->action(function (array $data, array $arguments): void {
                $b = $this->bulgu((int) ($arguments['id'] ?? 0));
                /** @var \App\Models\User $uzman */
                $uzman = Filament::auth()->user();

                DofOnayServisi::uzmanReddet($b, $uzman, (string) $data['ret_nedeni']);
                $this->yenile();

                Notification::make()
                    ->title('Kanıt reddedildi — Tekrar düzeltme istendi')
                    ->body('Kayıt REJECTED durumuna alındı ve ret gerekçesi işverene bildirildi.')
                    ->warning()
                    ->send();
            });
    }

    /** Eski çağrılar için geriye uyumlu yardımcı. */
    public function isverenKanitReddet(int $id, string $neden = 'Kanıt yetersiz, ek fotoğraf/belge gerekli.'): void
    {
        $b = $this->bulgu($id);
        /** @var \App\Models\User $uzman */
        $uzman = Filament::auth()->user();

        DofOnayServisi::uzmanReddet($b, $uzman, $neden);
        $this->yenile();
        Notification::make()->title('İşveren kapanış talebi reddedildi')->body('Kayıt REJECTED durumuna alındı; işyeri yeni kanıt yükleyebilir.')->warning()->send();
    }

    /**
     * DÖF Yaşlandırma (0-7 / 8-15 / 16-30 / 30+ gün) + Sorumlu / Bölüm Performans Analizi (K4).
     *
     * @return array{yaslandirma: array<string, int>, sorumlular: array<int, array{ad: string, acik: int, kapali: int, oran: int}>, toplam_acik: int, toplam_kapali: int}
     */
    #[Computed]
    public function dofYaslandirma(): array
    {
        $tum = SahaBulgusu::query()
            ->whereIn('firma_id', array_keys($this->firmalar))
            ->when($this->firmaId, fn ($q) => $q->where('firma_id', $this->firmaId))
            ->get(['durum', 'created_at', 'sorumlu', 'bolum']);

        $yas = ['0_7' => 0, '8_15' => 0, '16_30' => 0, '30_ustu' => 0];
        $bugun = now()->startOfDay();

        foreach ($tum->where('durum', '!=', 'kapandi') as $b) {
            $gun = $b->created_at ? (int) $b->created_at->startOfDay()->diffInDays($bugun) : 0;
            if ($gun <= 7) {
                $yas['0_7']++;
            } elseif ($gun <= 15) {
                $yas['8_15']++;
            } elseif ($gun <= 30) {
                $yas['16_30']++;
            } else {
                $yas['30_ustu']++;
            }
        }

        $sorumlular = $tum->groupBy(fn (SahaBulgusu $b) => trim((string) $b->sorumlu) ?: 'Atanmamış')
            ->map(function (Collection $g, string $ad): array {
                $acik = $g->where('durum', '!=', 'kapandi')->count();
                $kapali = $g->where('durum', 'kapandi')->count();
                $t = $acik + $kapali;

                return [
                    'ad' => $ad,
                    'acik' => $acik,
                    'kapali' => $kapali,
                    'oran' => $t > 0 ? (int) round(($kapali / $t) * 100) : 0,
                ];
            })
            ->sortByDesc('acik')
            ->take(6)
            ->values()
            ->all();

        return [
            'yaslandirma' => $yas,
            'sorumlular' => $sorumlular,
            'toplam_acik' => $tum->where('durum', '!=', 'kapandi')->count(),
            'toplam_kapali' => $tum->where('durum', 'kapandi')->count(),
        ];
    }

    /** Açık / devam ediyor / ertelendi arası geçiş (kapatılmış CLOSED kayıtlar değiştirilemez). */
    public function durumDegistir(int $id, string $durum): void
    {
        abort_unless(in_array($durum, ['acik', 'devam_ediyor', 'ertelendi'], true), 422);

        $b = $this->bulgu($id);
        abort_if($b->kapaliMi(), 403, 'Kapatılmış (CLOSED) kayıt düzenlenemez veya yeniden açılamaz.');

        $b->update(['durum' => $durum, 'kapanis_tarihi' => null]);
        $this->yenile();
    }

    public function yenidenAc(int $id): void
    {
        $b = $this->bulgu($id);
        abort_if($b->kapaliMi(), 403, 'Kapatılmış (CLOSED) kayıt yeniden açılamaz.');

        $this->durumDegistir($id, 'acik');
    }

    /** Seçili bulguları (ya da tek bulguyu) fotoğraflarıyla DÖF Oluştur ekranına taşır. */
    public function dofeAktar(?int $id = null)
    {
        $idler = $id ? [$id] : array_map('intval', $this->secili);
        $bulgular = SahaBulgusu::query()->whereIn('firma_id', array_keys($this->firmalar))->whereIn('id', $idler)->orderBy('id')->get();

        if ($bulgular->isEmpty()) {
            Notification::make()->title('Önce bulgu seçin')->warning()->send();

            return null;
        }

        if ($bulgular->pluck('firma_id')->unique()->count() > 1) {
            Notification::make()->title('Tek DÖF raporunda tek işyeri olur')->body('Seçimi tek işyerinin bulgularıyla sınırlayın.')->warning()->send();

            return null;
        }

        session(['dof_aktarim' => [
            'firma_id' => $bulgular->first()->firma_id,
            'kaynak' => $bulgular->count() === 1 ? 'Saha Bulgusu '.$bulgular->first()->bulgu_no : 'Saha Bulguları',
            'maddeler' => $bulgular->map(fn (SahaBulgusu $b) => BulguDonusturucu::dofMaddesi($b, bolumOnEki: true))->all(),
        ]]);

        return $this->redirect(DofOlustur::getUrl());
    }

    /** Açık bulgu / DÖF maddesi için işverene WhatsApp hatırlatması (02.11.2026). */
    public function whatsappHatirlat(int $id): void
    {
        $b = $this->bulgu($id);

        $this->whatsappAc(\App\Support\IsverenWhatsApp::url($b->firma, \App\Support\IsverenWhatsApp::bulguHatirlatmasi($b)), 'Hatırlatma');
    }

    public function pdf(int $id)
    {
        return SahaBulgusuUretici::pdf($this->bulgu($id));
    }

    public function sil(int $id): void
    {
        $b = $this->bulgu($id);
        abort_if($b->kapaliMi(), 403, 'Kapatılmış (CLOSED) kayıt silinemez; kalıcı arşivde saklanır.');

        $b->delete();
        $this->secili = array_values(array_diff($this->secili, [$id, (string) $id]));
        $this->yenile();
    }

    /**
     * Word/Excel'den aktar — DÖF tablosu formatı (Tespit / Öneri sütunları;
     * başka yapay zekaya hazırlatılan rapor). Her satır bir bulgu olur,
     * künyedeki Alan / Bölge bulgunun bölümüne yazılır.
     *
     * @return int eklenen bulgu sayısı
     */
    public function dosyadanAktar(string $yol, string $adi, array $fotolar = [], array $fotoAdlari = []): int
    {
        abort_unless($this->firmaId && array_key_exists($this->firmaId, $this->firmalar), 403);

        try {
            $sonuc = DofTabloOkuyucu::oku(Storage::disk('local')->path($yol), pathinfo($adi, PATHINFO_EXTENSION));
        } catch (\Throwable $e) {
            report($e);
            $sonuc = ['bilgi' => [], 'maddeler' => []];
        } finally {
            Storage::disk('local')->delete($yol);
        }

        return $this->sonucBulgulariniKaydet($sonuc, $fotolar, $fotoAdlari);
    }

    /**
     * Yapıştırılan CSV / Markdown tablosundaki DÖF satırlarını bulgu olarak kaydeder.
     *
     * @return int eklenen bulgu sayısı
     */
    public function metindenAktar(string $metin, array $fotolar = [], array $fotoAdlari = []): int
    {
        abort_unless($this->firmaId && array_key_exists($this->firmaId, $this->firmalar), 403);

        try {
            $sonuc = DofTabloOkuyucu::okuMetin($metin);
        } catch (\Throwable $e) {
            report($e);
            $sonuc = ['bilgi' => [], 'maddeler' => []];
        }

        return $this->sonucBulgulariniKaydet($sonuc, $fotolar, $fotoAdlari);
    }

    /**
     * @param  array{bilgi: array<string, string>, maddeler: array<int, array<string, mixed>>}  $sonuc
     */
    private function sonucBulgulariniKaydet(array $sonuc, array $fotolar = [], array $fotoAdlari = []): int
    {
        // 14.11.2026: Fotoğraf No'ya göre yüklenen fotoğraf bağlanır; Gemini işaret
        // verdiyse uygunsuzluğun yeri kopyada madde numarasıyla çemberlenir.
        $fotolar = array_values(array_filter($fotolar));
        $esles = \App\Support\SahaBulguExcelOkuyucu::fotoEsle($fotolar, $fotoAdlari);
        $this->isaretlenen = 0;
        $this->fotosuz = 0;
        $this->yuklenenFoto = count($fotolar);

        foreach ($sonuc['maddeler'] as $i => $m) {
            if (empty($m['foto_yolu']) && ($m['foto_no'] ?? null)) {
                $m['foto_yolu'] = $esles[$m['foto_no']] ?? null;
                $this->fotosuz += $m['foto_yolu'] ? 0 : 1;
            }

            if (! empty($m['foto_yolu']) && ! empty($m['isaret'])) {
                $isaretli = \App\Support\FotoIsaretleyici::cember($m['foto_yolu'], $m['isaret']['x'], $m['isaret']['y'], $m['isaret']['cap'], 'public', $i + 1);
                $this->isaretlenen += $isaretli ? 1 : 0;
                $m['foto_yolu'] = $isaretli ?: $m['foto_yolu'];
            }

            $sonuc['maddeler'][$i] = $m;
        }

        // Bulguya bağlanmayan yüklemeler (işaretli kopyası alınmış orijinal dahil) silinir.
        Storage::disk('public')->delete(array_diff($fotolar, array_column($sonuc['maddeler'], 'foto_yolu')));

        foreach ($sonuc['maddeler'] as $m) {
            $alanlar = BulguDonusturucu::dofMaddesinden($m);
            // 10.12.2026: Dosyada "kapandı" yazsa da kapanış fotoğrafı/kapatan bilgisi olmadan
            // kayıt kapalı açılamaz (önceden tüm içe aktarım 500 veriyordu) — BulguHavuzu ile aynı kural.
            if (($alanlar['durum'] ?? 'acik') === 'kapandi') {
                $alanlar['durum'] = 'acik';
                $alanlar['kapanis_tarihi'] = null;
            }

            SahaBulgusu::create([
                ...$alanlar,
                'firma_id' => $this->firmaId,
                'kaynak' => 'dosya',
                'bolum' => $sonuc['bilgi']['alanBolge'] ?? $this->bolum,
                'kaydeden' => Filament::auth()->user()?->name,
            ]);
        }

        $this->yenile();

        return count($sonuc['maddeler']);
    }

    protected function getHeaderActions(): array
    {
        return [
            \App\Support\TopluTespitDofUretici::filamentAction(
                fn (): ?Firma => $this->firmaId ? Firma::query()->find($this->firmaId) : null,
            ),

            Action::make('qrRiskPosteri')
                ->label('QR Risk Bildirim Posteri (PDF)')
                ->icon('heroicon-o-qr-code')
                ->color('warning')
                ->outlined()
                ->visible(fn () => $this->firmaId !== null)
                ->action(function () {
                    $firma = Firma::calismaPortfoyu()->find($this->firmaId);

                    return $firma ? \App\Support\FirmaRiskBildirimQrUretici::pdf($firma) : null;
                }),

            // 4. aşama — 3. aşamadan önceki DÖF / Tespit-Öneri maddeleri (canlıda shell yok)
            Action::make('eskileriBagla')
                ->label(fn () => 'Eski kayıtları bulgulara bağla ('.$this->baglanmamisSayisi.')')
                ->icon('heroicon-o-link')
                ->color('warning')
                ->visible(fn () => $this->baglanmamisSayisi > 0)
                ->requiresConfirmation()
                ->modalHeading('Eski DÖF ve Tespit-Öneri maddelerini bağla')
                ->modalDescription(fn () => $this->baglanmamisSayisi.' eski DÖF / Tespit-Öneri maddesi Saha Bulguları\'na eklenecek; DÖF maddesinin durumu (açık / tamamlandı) korunur, sonra iki taraf birlikte güncellenir. Eski Saha Gözlem Raporları belge olarak kalır. İşlem tekrar çalıştırılabilir, kopya oluşturmaz.')
                ->modalSubmitActionLabel('Bağla')
                ->action(function (): void {
                    $acilan = BulguHavuzu::eskileriBagla((int) Filament::auth()->id());
                    unset($this->baglanmamisSayisi);
                    $this->yenile();
                    Notification::make()->title($acilan.' bulgu eklendi')->success()->send();
                }),

            Action::make('dosyadanAktar')
                ->label("Word/Excel'den Aktar")
                ->icon('heroicon-o-document-arrow-up')
                ->color('gray')
                ->visible(fn () => $this->firmaId !== null)
                ->modalHeading("Word/Excel/CSV veya tablodan bulgu aktar")
                ->modalDescription('DÖF tablosu formatındaki Word/Excel/CSV dosyasını yükleyin ya da Gemini\'nin verdiği CSV / Markdown tabloyu doğrudan yapıştırın — her satır seçili işyerine ayrı bir bulgu olarak eklenir, fotoğraflar dahil.')
                ->schema([
                    DosyaKabul::uygula(FileUpload::make('dosya')->storeFileNamesIn('dosya_adi')
                        ->label('Word (.docx), Excel (.xlsx/.xls) veya CSV (.csv) dosyası')
                        ->disk('local')->directory('bulgu-aktarim'), ['docx', 'xlsx', 'xls', 'csv'])
                        ->maxSize(20480)
                        ->required(fn (Get $get): bool => blank($get('metin')))
                        ->validationMessages(['required' => 'Word/Excel/CSV dosyası yükleyin veya aşağıdaki kutuya tablo metnini yapıştırın.']),
                    Textarea::make('metin')
                        ->label('Veya Tablo / CSV Metnini Yapıştır')
                        ->rows(5)
                        ->placeholder("Fotoğraf No,Tespit,Öneri,Öncelik,Sorumlu,Termin,Dayanak,İşaret X,İşaret Y,İşaret Çap\n1,Korkuluk eksik,Korkuluk kurulmalı,Kritik,İşveren,...")
                        ->helperText('Dosya yüklemek yerine Gemini\'nin verdiği CSV ya da "|" Markdown tablosunu doğrudan buraya yapıştırabilirsiniz.'),
                    FileUpload::make('fotograflar')
                        ->label('Fotoğraflar (isteğe bağlı)')
                        ->helperText('Tablodaki "Fotoğraf No"ya göre maddelere yerleşir. Dosya adları numaralıysa (1.jpg, 2.jpg…) numaraya, değilse sıraya bakılır. Tabloda "İşaret X / Y / Çap" varsa uygunsuzluğun yeri fotoğrafta numaralı çemberle işaretlenir.')
                        ->storeFileNamesIn('fotograf_adlari')
                        ->image()
                        ->multiple()
                        ->reorderable()
                        ->appendFiles()
                        ->maxFiles(20)
                        ->maxSize(10240)
                        ->disk('public')->directory('saha-bulgu-foto'),
                ])
                ->action(function (array $data): void {
                    $dosya = (string) ($data['dosya'] ?? '');
                    $metin = trim((string) ($data['metin'] ?? ''));
                    $fotolar = (array) ($data['fotograflar'] ?? []);
                    $fotoAdlari = (array) ($data['fotograf_adlari'] ?? []);

                    $sayi = $dosya !== ''
                        ? $this->dosyadanAktar($dosya, (string) ($data['dosya_adi'] ?? $dosya), $fotolar, $fotoAdlari)
                        : ($metin !== '' ? $this->metindenAktar($metin, $fotolar, $fotoAdlari) : 0);

                    $sayi > 0
                        ? Notification::make()->title($sayi.' bulgu eklendi')->body(($this->isaretlenen ? $this->isaretlenen.' maddede uygunsuzluğun yeri fotoğrafta numaralı çemberle işaretlendi. ' : '').'DÖF raporu için listeden seçip "Seçilenleri DÖF\'e Aktar"ı kullanın.')->success()->send()
                        : Notification::make()->title('Dosyada bulgu tablosu bulunamadı')->body('Tabloda "Tespit" ve "Öneri / Düzeltici Faaliyet" başlıklı sütunlar olmalı.')->danger()->send();

                    if ($sayi > 0 && $uyari = \App\Support\SahaBulguExcelOkuyucu::fotoUyarisi($this->fotosuz, $this->yuklenenFoto)) {
                        Notification::make()->title('Bazı bulgular fotoğrafsız eklendi')->body($uyari)->warning()->persistent()->send();
                    }
                }),

            Action::make('excel')
                ->label('Excel')
                ->icon('heroicon-o-table-cells')
                ->color('gray')
                ->visible(fn () => $this->bulgular->isNotEmpty())
                ->action(fn () => SahaBulgusuUretici::excel($this->bulgular)),
        ];
    }
}
