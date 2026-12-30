<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\SinirliErisim;
use App\Models\Firma;
use App\Models\KkdMatrisi;
use App\Support\JsaRamsMotoru;
use App\Support\KkdMatrisiUretici;
use App\Support\KkdSecimMotoru;
use App\Support\KomutaFirma;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * KKD Seçim Matrisi — iş kalemi × KKD türü. Sektörel katalogdan iş kalemi
 * eklenir (varsayılan KKD gereklilikleriyle) veya serbest satır girilir; her
 * hücre elle düzenlenir. Firma bazlı tek kayıt.
 */
class KkdSecimMatrisi extends Page
{
    use SinirliErisim;

    protected string $view = 'filament.pages.kkd-secim-matrisi';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-shield-exclamation';

    protected static string|UnitEnum|null $navigationGroup = 'Saha Dışı Kayıtlar';

    /** Menüde gizli — ana sayfasının sekme şeridinden açılır (App\Support\SayfaAileleri). */
    protected static bool $shouldRegisterNavigation = false;

    protected static ?int $navigationSort = 91;

    protected static ?string $slug = 'kkd-secim-matrisi';

    protected static ?string $title = 'KKD Seçim Matrisi';

    protected static ?string $navigationLabel = 'KKD Seçim Matrisi';

    #[Url(as: 'firma')]
    public ?int $firmaId = null;

    /** @var array<int, array<string, mixed>> */
    public array $satirlar = [];

    public ?string $genelNot = null;

    public ?string $yeniIsKalemi = null;

    /** Bu firma için geçerli faaliyet bölümleri (referans paneli filtresi); boş = tümü. */
    public array $gecerliBolumler = [];

    // Tehlike Bazlı KKD Sihirbazı + Etiket Okuyucu (Label Decoder)
    public bool $sihirbazAcik = false;

    public string $sihirbazSekme = 'tehlikeler'; // tehlikeler | donanim | etiket

    public string $sihirbazIsAdi = '';

    /** @var array<int, string> */
    public array $seciliTehlikeler = [];

    /** @var array<string, mixed> */
    public array $sihirbazParametreler = [];

    public string $etiketKodu = '';

    public function mount(): void
    {
        $this->sihirbazParametreler = KkdSecimMotoru::varsayilanParametreler();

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
    public function matris(): ?KkdMatrisi
    {
        return $this->firma ? KkdMatrisi::firmaIcin($this->firma) : null;
    }

    #[Computed]
    public function sutunlar(): array
    {
        return config('isg.kkd_matris.sutunlar', []);
    }

    #[Computed]
    public function durumlar(): array
    {
        return config('isg.kkd_matris.durumlar', []);
    }

    #[Computed]
    public function katalog(): array
    {
        return config('isg.kkd_matris.is_kalemleri', []);
    }

    /** @return array<int, string> Teknik standart referansındaki tüm faaliyet bölümleri. */
    #[Computed]
    public function faaliyetBolumleri(): array
    {
        return collect(config('kkd_teknik_standartlar.satirlar', []))
            ->pluck('faaliyet_bolumu')
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Teknik standart referansı — gecerliBolumler boşsa tümü, doluysa sadece
     * seçili faaliyet bölümleri. Firma her inşaat aşamasını yapmıyor olabilir.
     *
     * @return array<string, array<int, array<string, string>>>
     */
    #[Computed]
    public function teknikStandartlar(): array
    {
        return collect(config('kkd_teknik_standartlar.satirlar', []))
            ->when($this->gecerliBolumler, fn ($c) => $c->whereIn('faaliyet_bolumu', $this->gecerliBolumler))
            ->groupBy('faaliyet_bolumu')
            ->all();
    }

    #[Computed]
    public function standartRehberi(): array
    {
        return config('kkd_teknik_standartlar.standart_rehberi', []);
    }

    /** Tehlike Sihirbazı canlı KKD + EN/ISO + CE Kategori + Uyumluluk sonucu. */
    #[Computed]
    public function sihirbazSonucu(): array
    {
        return KkdSecimMotoru::hesapla($this->seciliTehlikeler, $this->sihirbazParametreler);
    }

    /** Sihirbazda seçilen tehlikelere göre canlı çalışan SVG silüeti. */
    #[Computed]
    public function sihirbazCalisanSvg(): string
    {
        return JsaRamsMotoru::kkdCalisanSvg($this->sihirbazSonucu['svg_kkdler']);
    }

    /** Canlı KKD Etiket Okuyucu çözümleme sonucu. */
    #[Computed]
    public function etiketSonucu(): array
    {
        return KkdSecimMotoru::etiketOku($this->etiketKodu);
    }

    /** Mevcut KKD Matrisi satırları için otomatik Birlikte Kullanım uyarıları. */
    #[Computed]
    public function matrisUyumlulukUyarilari(): array
    {
        return KkdSecimMotoru::matrisUyumlulukNotlari($this->satirlar);
    }

    public function hazirIsYukle(string $kod): void
    {
        $is = KkdSecimMotoru::HAZIR_ISLER[$kod] ?? null;
        if (! $is) {
            return;
        }

        $this->sihirbazIsAdi = $is['ad'];
        $this->seciliTehlikeler = $is['tehlikeler'];
        $this->sihirbazParametreler = array_merge(KkdSecimMotoru::varsayilanParametreler(), $is['parametreler']);
        $this->sihirbazAcik = true;
        $this->sihirbazSekme = 'donanim';
        unset($this->sihirbazSonucu, $this->sihirbazCalisanSvg);
    }

    public function tehlikeToggle(string $kod): void
    {
        if (in_array($kod, $this->seciliTehlikeler, true)) {
            $this->seciliTehlikeler = array_values(array_diff($this->seciliTehlikeler, [$kod]));
        } else {
            $this->seciliTehlikeler[] = $kod;
            $this->seciliTehlikeler = array_values(array_unique($this->seciliTehlikeler));
        }
        unset($this->sihirbazSonucu, $this->sihirbazCalisanSvg);
    }

    public function sihirbaziSifirla(): void
    {
        $this->sihirbazIsAdi = '';
        $this->seciliTehlikeler = [];
        $this->sihirbazParametreler = KkdSecimMotoru::varsayilanParametreler();
        $this->sihirbazSekme = 'tehlikeler';
        unset($this->sihirbazSonucu, $this->sihirbazCalisanSvg);
    }

    public function etiketOrnekYukle(string $kod): void
    {
        $this->etiketKodu = $kod;
        $this->sihirbazAcik = true;
        $this->sihirbazSekme = 'etiket';
        unset($this->etiketSonucu);
    }

    /** Tehlike Sihirbazının hesapladığı KKD ve EN standart kodlarını doğrudan KKD Seçim Matrisine iş kalemi satırı olarak aktarır. */
    public function sihirbazdanMatriseAktar(): void
    {
        if (! $this->firma) {
            Notification::make()->title('Önce bir firma seçin')->danger()->send();

            return;
        }

        $sonuc = $this->sihirbazSonucu;
        if (empty($sonuc['donanimlar'])) {
            Notification::make()->title('Önce en az bir tehlike veya hazır iş seçin')->warning()->send();

            return;
        }

        $ad = trim($this->sihirbazIsAdi) !== '' ? trim($this->sihirbazIsAdi) : 'Sihirbaz İşi #'.(count($this->satirlar) + 1);
        $satir = $sonuc['matris_satiri'];
        $satir['is_kalemi'] = $ad;

        $mevcutIdx = collect($this->satirlar)->search(fn (array $s) => ($s['is_kalemi'] ?? '') === $ad);
        if ($mevcutIdx !== false) {
            $this->satirlar[$mevcutIdx] = $satir;
        } else {
            $this->satirlar[] = $satir;
        }

        $this->kaydet(sessiz: true);

        Notification::make()
            ->title("\"{$ad}\" KKD Matrisine aktarıldı")
            ->body(count($sonuc['donanimlar']).' zorunlu KKD ve EN/ISO standart kodu matris satırına kaydedildi.')
            ->success()
            ->send();
    }

    public function bolumToggle(string $bolum): void
    {
        $this->gecerliBolumler = in_array($bolum, $this->gecerliBolumler, true)
            ? array_values(array_diff($this->gecerliBolumler, [$bolum]))
            : [...$this->gecerliBolumler, $bolum];

        $this->kaydet(sessiz: true);
    }

    public function updatedFirmaId(): void
    {
        KomutaFirma::sec($this->firmaId);
        unset($this->firma, $this->matris);

        $matris = $this->matris();
        $this->satirlar = $matris?->satirlar ?? [];
        $this->genelNot = $matris?->genel_not;
        $this->gecerliBolumler = $matris?->gecerli_bolumler ?? [];
    }

    public function katalogdanEkle(string $grup, string $ad): void
    {
        if (collect($this->satirlar)->contains('is_kalemi', $ad)) {
            Notification::make()->title('"'.$ad.'" zaten listede')->warning()->send();

            return;
        }

        $this->satirlar[] = KkdMatrisiUretici::satirOlustur($grup, $ad);

        Notification::make()
            ->title('"'.$ad.'" eklendi')
            ->body('Aşağıdaki KKD Matrisi tablosuna eklendi — kalıcı olması için "Kaydet"e basmayı unutmayın.')
            ->success()->send();
    }

    public function serbestEkle(): void
    {
        if (blank($this->yeniIsKalemi)) {
            Notification::make()->title('İş kalemi adı gerekli')->danger()->send();

            return;
        }

        $satir = ['is_kalemi' => $this->yeniIsKalemi, 'grup' => 'Serbest'];
        foreach (array_keys($this->sutunlar) as $sutun) {
            $satir[$sutun] = '';
        }

        $this->satirlar[] = $satir;

        Notification::make()
            ->title('"'.$this->yeniIsKalemi.'" eklendi')
            ->body('Aşağıdaki KKD Matrisi tablosuna eklendi — kalıcı olması için "Kaydet"e basmayı unutmayın.')
            ->success()->send();

        $this->reset('yeniIsKalemi');
    }

    public function hucreDegistir(int $index, string $sutun): void
    {
        $durumlar = array_keys($this->durumlar());
        $mevcut = $this->satirlar[$index][$sutun] ?? 'gerekmez';
        $sira = array_search($mevcut, $durumlar, true);
        $sonraki = $durumlar[($sira === false ? 0 : $sira + 1) % count($durumlar)];

        $this->satirlar[$index][$sutun] = $sonraki;
        $this->kaydet(sessiz: true);
    }

    public function satirSil(int $index): void
    {
        unset($this->satirlar[$index]);
        $this->satirlar = array_values($this->satirlar);
        $this->kaydet(sessiz: true);
    }

    /** Matristeki iş kalemini kaydedip ilgili KKD standardı dolu olarak KKD Zimmet Formu'nu açar. */
    public function kkdFormunaGec(int $index): void
    {
        if (! $this->firma) {
            Notification::make()->title('Önce bir firma seçin')->danger()->send();

            return;
        }

        $this->kaydet(sessiz: true);

        $isKalemi = trim((string) ($this->satirlar[$index]['is_kalemi'] ?? ''));

        $this->redirect(KkdFormu::getUrl(array_filter([
            'firma' => $this->firmaId,
            'is_kalemi' => $isKalemi !== '' ? $isKalemi : null,
        ])));
    }

    public function kaydet(bool $sessiz = false): void
    {
        $matris = $this->matris();

        if (! $matris) {
            Notification::make()->title('Önce bir firma seçin')->danger()->send();

            return;
        }

        $matris->update(['satirlar' => $this->satirlar, 'genel_not' => $this->genelNot, 'gecerli_bolumler' => $this->gecerliBolumler]);
        $this->satirlar = $matris->fresh()->satirlar ?? [];

        if (! $sessiz) {
            Notification::make()->title('KKD seçim matrisi kaydedildi')->success()->send();
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('sihirbaz')
                ->label('🧪 Tehlike Sihirbazı & Etiket Okuyucu')
                ->color('warning')
                ->visible(fn () => $this->firma !== null)
                ->action(fn () => $this->sihirbazAcik = ! $this->sihirbazAcik),

            Action::make('kaydet')
                ->label('Kaydet')
                ->icon('heroicon-o-check')
                ->visible(fn () => $this->firma !== null)
                ->action(fn () => $this->kaydet()),

            Action::make('pdf')
                ->label('PDF Matris')
                ->icon('heroicon-o-document-arrow-down')
                ->color('gray')
                ->visible(fn () => filled($this->satirlar))
                ->action(function () {
                    try {
                        $this->kaydet(sessiz: true);

                        return KkdMatrisiUretici::pdf($this->matris());
                    } catch (\Throwable $e) {
                        report($e);
                        Notification::make()
                            ->title('PDF üretilemedi')
                            ->body($e->getMessage())
                            ->danger()->send();

                        return null;
                    }
                }),

            Action::make('word')
                ->label('Word (.docx)')
                ->icon('heroicon-o-document-text')
                ->color('info')
                ->visible(fn () => filled($this->satirlar))
                ->action(function () {
                    $this->kaydet(sessiz: true);

                    return KkdMatrisiUretici::word($this->matris());
                }),

            Action::make('excel')
                ->label('Excel (.xlsx)')
                ->icon('heroicon-o-table-cells')
                ->color('success')
                ->visible(fn () => filled($this->satirlar))
                ->action(function () {
                    $this->kaydet(sessiz: true);

                    return KkdMatrisiUretici::excel($this->matris());
                }),
        ];
    }
}
