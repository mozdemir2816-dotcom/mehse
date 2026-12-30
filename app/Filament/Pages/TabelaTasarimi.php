<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\SinirliErisim;
use App\Filament\Concerns\WhatsAppGonderir;
use App\Models\Firma;
use App\Models\TabelaTasarimi as TabelaTasarimiModel;
use App\Support\GeminiTabelaCevirmen;
use App\Support\IsverenWhatsApp;
use App\Support\KomutaFirma;
use App\Support\TabelaOnerisi;
use App\Support\TabelaPdfUretici;
use App\Support\TabelaSektorPaketleri;
use App\Support\TalimatUretici;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/**
 * Tabela / Güvenlik Levhası Tasarım Atölyesi (ANSI Z535 + ISO 7010 + T.C.
 * Sağlık ve Güvenlik İşaretleri Yönetmeliği Ek-2 piktogram kütüphanesi).
 * Çizim tamamen tarayıcıda (iframe, yalıtılmış HTML/JS — kendi Tailwind CDN
 * teması); kaydet butonu postMessage ile tasarım JSON'unu ve o anki
 * görünümün PNG'sini gönderir. Firma başına birden çok tasarım saklanır.
 * Acil durum senaryosuna bağlı olmadığından (ofis/büro aracı) kendi menü
 * girdisiyle "Saha Dışı Kayıtlar" grubunda, firma seçimi sayfa içinde yapılır.
 */
class TabelaTasarimi extends Page
{
    use SinirliErisim;
    use WhatsAppGonderir;

    protected string $view = 'filament.pages.tabela-tasarimi';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-rectangle-group';

    protected static string|UnitEnum|null $navigationGroup = 'Saha Dışı Kayıtlar';

    /** Menüde gizli — Tesis Güvenliği, Ekipman & Dış Paydaş Merkezi sekme şeridinden açılır (App\Support\SayfaAileleri). */
    protected static bool $shouldRegisterNavigation = false;

    protected static ?int $navigationSort = 6;

    protected static ?string $slug = 'tabela-tasarimi';

    protected static ?string $title = 'Tabela Tasarımı';

    protected static ?string $navigationLabel = 'Tabela Tasarımı';

    #[Url(as: 'firma')]
    public ?int $firmaId = null;

    #[Url(as: 'id')]
    public ?int $tasarimId = null;

    /** Risk / saha bulgusu önerisinden açılan tasarım (TabelaOnerisi::KURALLAR anahtarı); kayıtlı tasarım açıksa yok sayılır. */
    #[Url(as: 'oneri')]
    public ?string $oneri = null;

    /** @var array<int, array{baslik: string, kod: string, adet: int, tasarim: array<string, mixed>}> */
    public array $baskiListesi = [];

    /** A4 çoklu dizim: 1 (A4), 2 (A5), 4 (A6), 8 (A7), 16 (A8 etiket). */
    public int $cokluSayfaBasi = 4;

    public bool $cokluKesimCizgisi = true;

    public int $cokluKenarMm = 5;

    public bool $ralRehberAcik = false;

    public function mount(): void
    {
        $id = request()->integer('firma') ?: KomutaFirma::baslangic($this->firmalar);
        $this->firmaId = $id && array_key_exists($id, $this->firmalar) ? $id : null;

        $tasarimId = request()->integer('id');
        $this->tasarimId = $tasarimId && $this->tasarimlar->has($tasarimId) ? $tasarimId : null;

        $oneri = request()->query('oneri');
        $this->oneri = ! $this->tasarimId && is_string($oneri) && isset(TabelaOnerisi::KURALLAR[$oneri]) ? $oneri : null;
    }

    #[Computed]
    public function firmalar(): array
    {
        return Firma::query()->calismaPortfoyu()->orderBy('unvan')->secenekler()->all();
    }

    #[Computed]
    public function firma(): ?Firma
    {
        return $this->firmaId ? Firma::calismaPortfoyu()->find($this->firmaId) : null;
    }

    /** @return Collection<int, TabelaTasarimiModel> */
    #[Computed]
    public function tasarimlar(): Collection
    {
        if (! $this->firma) {
            return collect();
        }

        return TabelaTasarimiModel::where('firma_id', $this->firma->id)->orderByDesc('updated_at')->get()->keyBy('id');
    }

    public function aktifTasarim(): ?TabelaTasarimiModel
    {
        return $this->tasarimId ? $this->tasarimlar->get($this->tasarimId) : null;
    }

    /** Editöre gönderilecek tasarım durumu: kayıtlı tasarım ya da varsayılanlar. */
    public function editorVerisi(): array
    {
        $aktif = $this->aktifTasarim();

        if (! $aktif && $this->oneri && ($o = collect($this->oneriler)->firstWhere('anahtar', $this->oneri))) {
            return ['baslik' => $o['etiket'], ...$o['tasarim']];
        }

        return [
            'baslik' => $aktif?->baslik ?? '',
            ...($aktif?->tasarim ?? TabelaTasarimiModel::varsayilanTasarim()),
        ];
    }

    /**
     * Risk değerlendirmesi ve saha bulgularından türetilen levha önerileri (TabelaOnerisi).
     *
     * @return array<int, array<string, mixed>>
     */
    #[Computed]
    public function oneriler(): array
    {
        return $this->firma ? TabelaOnerisi::firmaIcin($this->firma) : [];
    }

    /** Bir öneriyi editörde açar (kayıtlı tasarım seçimi kalkar). */
    public function oneriyiAc(string $anahtar): void
    {
        if (! $this->firma || ! isset(TabelaOnerisi::KURALLAR[$anahtar])) {
            return;
        }

        $this->redirect(static::getUrl(['firma' => $this->firmaId, 'oneri' => $anahtar]));
    }

    /** Kayıtlı tasarımı gerçek vektör SVG olarak indirir (baskıya hazır; <foreignObject> kullanmaz). */
    public function svgIndir(int $id): ?StreamedResponse
    {
        $tasarim = $this->tasarimlar->get($id);

        return $tasarim ? TabelaPdfUretici::svgIndir($tasarim) : null;
    }

    /** Kayıtlı tasarımı gerçek ölçüde A4 veya A3 PDF şablonu olarak indirir. */
    public function pdfIndir(int $id, string $ebat = 'a4'): ?StreamedResponse
    {
        $tasarim = $this->tasarimlar->get($id);

        return $tasarim ? TabelaPdfUretici::pdf($tasarim, $ebat) : null;
    }

    /** Kayıtlı tasarımı WhatsApp / dijital ekran için PNG olarak indirir. */
    public function pngIndir(int $id): ?StreamedResponse
    {
        $tasarim = $this->tasarimlar->get($id);

        return $tasarim ? TabelaPdfUretici::pngIndir($tasarim) : null;
    }

    /** Kayıtlı tek tasarımı seçili çoklu dizimle (1/2/4/8/16 adet/sayfa) A4 etiket PDF olarak indirir. */
    public function tekliCokluPdf(int $id): ?StreamedResponse
    {
        $tasarim = $this->tasarimlar->get($id);
        if (! $tasarim) {
            return null;
        }

        return TabelaPdfUretici::cokluPdf(
            [['baslik' => $tasarim->baslik, 'adet' => $this->cokluSayfaBasi, 'tasarim' => (array) $tasarim->tasarim]],
            $this->cokluSayfaBasi,
            $this->cokluKesimCizgisi,
            $this->cokluKenarMm,
            $this->firma?->unvan,
            TalimatUretici::firmaLogosu($this->firma),
            'tabela-'.$tasarim->baslik,
        );
    }

    /** @return array<string, array<string, mixed>> */
    #[Computed]
    public function sektorPaketleri(): array
    {
        return TabelaSektorPaketleri::paketler();
    }

    /** @return array<int, array<string, string>> */
    #[Computed]
    public function ralRehberi(): array
    {
        return TabelaSektorPaketleri::ralRenkRehberi();
    }

    /** Kayıtlı bir tasarımı Baskı Listesi'ne ekler (varsa adedini artırır). */
    public function baskiListesineEkle(int $id): void
    {
        $t = $this->tasarimlar->get($id);
        if (! $t) {
            return;
        }

        $kod = (string) ($t->tasarim['signCode'] ?? 'MEHSE-'.$t->id);
        foreach ($this->baskiListesi as $i => $kalem) {
            if ($kalem['kod'] === $kod && $kalem['baslik'] === $t->baslik) {
                $this->baskiListesi[$i]['adet'] = min(32, (int) $kalem['adet'] + 1);
                Notification::make()->title("Baskı adedi artırıldı: {$t->baslik}")->success()->send();

                return;
            }
        }

        $this->baskiListesi[] = [
            'baslik' => $t->baslik,
            'kod' => $kod,
            'adet' => 1,
            'tasarim' => (array) $t->tasarim,
        ];
        Notification::make()->title("Baskı listesine eklendi: {$t->baslik}")->success()->send();
    }

    /** 6 hazır sektör setinden birinin tüm levhalarını tek tıkla Baskı Listesi'ne ekler. */
    public function sektorPaketiniListeyeEkle(string $paketKodu): void
    {
        $paket = TabelaSektorPaketleri::paketler()[$paketKodu] ?? null;
        if (! $paket) {
            return;
        }

        foreach ($paket['levhalar'] as $l) {
            $tasarim = $l['tasarim'];
            if ($this->firma) {
                $tasarim['companyName'] = $this->firma->unvan;
                $tasarim['showLogo'] = true;
            }
            $this->baskiListesi[] = [
                'baslik' => $l['baslik'],
                'kod' => $l['kod'],
                'adet' => $l['adet'],
                'tasarim' => $tasarim,
            ];
        }

        Notification::make()
            ->title($paket['ad'].' baskı listesine eklendi')
            ->body(count($paket['levhalar']).' levha kuyruğa alındı. Aşağıdan 1/2/4/8/16 dizimle PDF indirebilirsiniz.')
            ->success()
            ->send();
    }

    public function baskiAdetGuncelle(int $index, int $adet): void
    {
        if (isset($this->baskiListesi[$index])) {
            $this->baskiListesi[$index]['adet'] = max(1, min(32, $adet));
        }
    }

    public function baskiKalemSil(int $index): void
    {
        unset($this->baskiListesi[$index]);
        $this->baskiListesi = array_values($this->baskiListesi);
    }

    public function baskiListesiTemizle(): void
    {
        $this->baskiListesi = [];
    }

    /** Baskı Listesi'ndeki tüm levhaları seçili A4 çoklu dizim (1/2/4/8/16 + kesim çizgisi) ile tek PDF indirir. */
    public function baskiListesiPdf(): ?StreamedResponse
    {
        if ($this->baskiListesi === []) {
            Notification::make()->title('Baskı listesi boş')->body('Önce bir tasarım veya hazır sektör seti ekleyin.')->warning()->send();

            return null;
        }

        return TabelaPdfUretici::cokluPdf(
            $this->baskiListesi,
            $this->cokluSayfaBasi,
            $this->cokluKesimCizgisi,
            $this->cokluKenarMm,
            $this->firma?->unvan,
            TalimatUretici::firmaLogosu($this->firma),
            'baski-listesi-'.($this->firma?->unvan ?: 'mehse'),
        );
    }

    /** 6 hazır sektör setinden birini doğrudan A4/A3 vektör ZIP paketi olarak indirir. */
    public function sektorPaketiZip(string $paketKodu, string $ebat = 'a4'): ?StreamedResponse
    {
        return TabelaPdfUretici::sektorPaketiZip($paketKodu, $this->firma, $ebat);
    }

    /** "⚡ Önerilen Tüm Levhaları Otomatik Paketle (ZIP)" — A4 / A3 baskı PDF'i + vektör SVG (02.11.2026). */
    public function oneriPaketi(string $ebat = 'a4'): ?StreamedResponse
    {
        $yanit = $this->firma ? TabelaPdfUretici::oneriPaketi($this->firma, $ebat) : null;

        if (! $yanit) {
            Notification::make()->title('Önerilecek levha bulunamadı')->body('Firmanın risk değerlendirmesinde ya da açık saha bulgularında tanınan bir tehlike yok.')->warning()->send();
        }

        return $yanit;
    }

    /** Editördeki "🤖 AI ile Çevir": Türkçe ikaz metni → ANSI / OSHA levha İngilizcesi (iframe'e postMessage ile döner). */
    public function cevir(?string $baslik, ?string $aciklama, ?string $sinyal = null): array
    {
        return GeminiTabelaCevirmen::cevir($baslik, $aciklama, $sinyal);
    }

    /** "📲 WhatsApp ile Paylaş": açık (kayıtlı) tasarımın 30 gün geçerli PDF bağlantısı — işverene ya da tabelacıya. */
    public function whatsapp(?int $id = null): void
    {
        $tasarim = $this->tasarimlar->get($id ?? $this->tasarimId);

        if (! $tasarim) {
            Notification::make()->title('Önce tasarımı kaydedin')->body('Paylaşım bağlantısı kayıtlı tasarım için oluşturulur.')->warning()->send();

            return;
        }

        $this->whatsappAc(IsverenWhatsApp::url($this->firma, IsverenWhatsApp::tabelaMesaji($tasarim), kisiSecilir: true), 'Levha baskı dosyası');
    }

    #[Computed]
    public function editorHtml(): string
    {
        return view('tabela.editor', ['veri' => $this->editorVerisi()])->render();
    }

    public function updatedFirmaId(): void
    {
        KomutaFirma::sec($this->firmaId);
        $this->tasarimId = null;
        $this->redirect(static::getUrl($this->firmaId ? ['firma' => $this->firmaId] : []));
    }

    public function yeni(): void
    {
        $this->redirect(static::getUrl($this->firmaId ? ['firma' => $this->firmaId] : []));
    }

    public function ac(int $id): void
    {
        if (! $this->tasarimlar->has($id)) {
            return;
        }

        $this->redirect(static::getUrl(['firma' => $this->firmaId, 'id' => $id]));
    }

    public function sil(int $id): void
    {
        $tasarim = $this->tasarimlar->get($id);

        if (! $tasarim) {
            return;
        }

        if ($tasarim->gorsel_yolu) {
            Storage::disk('public')->delete($tasarim->gorsel_yolu);
        }

        $tasarim->delete();

        Notification::make()->title('Tasarım silindi')->success()->send();

        $this->redirect(static::getUrl($this->firmaId ? ['firma' => $this->firmaId] : []));
    }

    /**
     * Tarayıcıdan: başlık + tasarım verisi + o anki görünümün PNG'si (data URL).
     */
    public function kaydet(?string $baslik, array $veri, ?string $png = null): void
    {
        if (! $this->firma) {
            Notification::make()->title('Önce firma seçin')->danger()->send();

            return;
        }

        $temiz = TabelaTasarimiModel::temizle($veri);
        $aktif = $this->aktifTasarim();

        if (! $aktif) {
            $aktif = new TabelaTasarimiModel(['firma_id' => $this->firma->id]);
        }

        $aktif->forceFill([
            'baslik' => TabelaTasarimiModel::basligiTemizle($baslik),
            'tasarim' => $temiz,
        ]);

        $this->pngYaz($aktif, $png);

        $aktif->save();

        $this->tasarimId = $aktif->id;

        Notification::make()->title('Tabela tasarımı kaydedildi')->success()->send();

        $this->redirect(static::getUrl(['firma' => $this->firmaId, 'id' => $aktif->id]));
    }

    /** O anki görünümün PNG'sini (data URL, en fazla ~8 MB) diske yazar. */
    private function pngYaz(TabelaTasarimiModel $tasarim, ?string $png): void
    {
        if (! $png || ! str_starts_with($png, 'data:image/png;base64,') || strlen($png) >= 11_000_000) {
            return;
        }

        $ikili = base64_decode(substr($png, 22), true);

        if ($ikili === false || ! str_starts_with($ikili, "\x89PNG")) {
            return;
        }

        $eski = $tasarim->gorsel_yolu;
        $yol = 'tabela-tasarim/'.($tasarim->firma_id ?? $this->firmaId).'-'.now()->format('YmdHis').'.png';
        Storage::disk('public')->put($yol, $ikili);
        $tasarim->gorsel_yolu = $yol;

        if ($eski && $eski !== $yol) {
            Storage::disk('public')->delete($eski);
        }
    }

    public function gorselUrl(TabelaTasarimiModel $tasarim): ?string
    {
        return $tasarim->gorsel_yolu ? Storage::disk('public')->url($tasarim->gorsel_yolu) : null;
    }
}
