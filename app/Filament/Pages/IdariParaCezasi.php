<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\SinirliErisim;
use App\Models\Firma;
use App\Support\IpcAnalizMotoru;
use App\Support\IpcAnalizUretici;
use App\Support\KomutaFirma;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * 6331 m.26 İSG İdari Para Cezası (İPC) Analizi (Faz 3.1).
 * 8 kategori / 34 madde, 2026 & 2027 (%27,83 YDO) tarife anahtarı,
 * 3/6 aylık katlanan ceza projeksiyonu, "Önce Neyi Kapatmalı?" sıralaması
 * ve firmanın MEHSE kayıtlarından tek tıkla otomatik eksik tarama.
 */
class IdariParaCezasi extends Page
{
    use SinirliErisim;

    protected string $view = 'filament.pages.idari-para-cezasi';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-scale';

    protected static string|UnitEnum|null $navigationGroup = '5. Tebliğ ve Raporlama';

    protected static ?int $navigationSort = 6;

    protected static ?string $slug = 'idari-para-cezasi';

    protected static ?string $title = 'İSG İdari Para Cezası Analizi (6331 m.26)';

    protected static ?string $navigationLabel = 'İPC Ceza Riski (6331 m.26)';

    #[Url(as: 'firma')]
    public ?int $firmaId = null;

    public int $tarifeYili = 2026;

    public string $tehlikeSinifi = 'tehlikeli';

    public int $calisanSayisi = 25;

    /** @var array<int, string> */
    public array $seciliMaddeler = [];

    /** @var array<string, int> */
    public array $kisiSayilari = [];

    /** @var array<string, int> */
    public array $aySayilari = [];

    /** @var array<int, string> */
    public array $otoTespitler = [];

    public function mount(): void
    {
        if (! $this->firmaId && ($firmaId = KomutaFirma::baslangic($this->firmalar))) {
            $this->firmaId = $firmaId;
        }
        $this->firmaBilgileriniSenkronla();
    }

    public function updatedFirmaId(): void
    {
        KomutaFirma::sec($this->firmaId);
        $this->seciliMaddeler = [];
        $this->kisiSayilari = [];
        $this->aySayilari = [];
        $this->otoTespitler = [];
        $this->firmaBilgileriniSenkronla();
        unset($this->firma, $this->analiz);
    }

    private function firmaBilgileriniSenkronla(): void
    {
        $f = $this->firma;
        if (! $f) {
            return;
        }
        $this->tehlikeSinifi = $f->tehlike_sinifi ?: 'tehlikeli';
        $this->calisanSayisi = max(1, (int) ($f->calisan_sayisi ?: $f->calisanlar()->where('aktif', true)->count() ?: 1));
    }

    #[Computed]
    public function firmalar(): array
    {
        return Firma::query()->calismaPortfoyu()->where('aktif', true)->orderBy('unvan')->secenekler()->all();
    }

    #[Computed]
    public function firma(): ?Firma
    {
        return $this->firmaId && array_key_exists($this->firmaId, $this->firmalar)
            ? Firma::find($this->firmaId)
            : null;
    }

    #[Computed]
    public function analiz(): array
    {
        return IpcAnalizMotoru::hesapla(
            tehlikeSinifi: $this->tehlikeSinifi,
            calisanSayisi: max(1, $this->calisanSayisi),
            seciliKodlar: $this->seciliMaddeler,
            kisiSayilari: $this->kisiSayilari,
            tarifeYili: $this->tarifeYili,
            aySayilari: $this->aySayilari,
        );
    }

    public function maddeToggle(string $kod): void
    {
        if (! array_key_exists($kod, IpcAnalizMotoru::MADDELER)) {
            return;
        }

        if (in_array($kod, $this->seciliMaddeler, true)) {
            $this->seciliMaddeler = array_values(array_diff($this->seciliMaddeler, [$kod]));
        } else {
            $this->seciliMaddeler[] = $kod;
            if (IpcAnalizMotoru::MADDELER[$kod]['kisi_basi'] && empty($this->kisiSayilari[$kod])) {
                $this->kisiSayilari[$kod] = 1;
            }
            if (IpcAnalizMotoru::MADDELER[$kod]['aylik'] && empty($this->aySayilari[$kod])) {
                $this->aySayilari[$kod] = 1;
            }
        }

        unset($this->analiz);
    }

    public function firmadanOtomatikDoldur(): void
    {
        if (! $this->firma) {
            Notification::make()->title('Önce bir firma seçin')->danger()->send();

            return;
        }

        $this->firmaBilgileriniSenkronla();
        $tarama = IpcAnalizMotoru::firmadanOtomatikDoldur($this->firma);

        $this->seciliMaddeler = $tarama['secili'];
        $this->kisiSayilari = $tarama['kisi_sayilari'];
        $this->otoTespitler = $tarama['tespit_ozetleri'];
        unset($this->analiz);

        Notification::make()
            ->title(count($tarama['secili']) > 0
                ? count($tarama['secili']).' olası 6331 m.26 eksik maddesi otomatik seçildi'
                : 'Seçili firmada otomatik tespit edilen kritik eksik bulunmuyor')
            ->color(count($tarama['secili']) > 0 ? 'warning' : 'success')
            ->send();
    }

    public function sifirla(): void
    {
        $this->seciliMaddeler = [];
        $this->kisiSayilari = [];
        $this->aySayilari = [];
        $this->otoTespitler = [];
        unset($this->analiz);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('otomatikDoldur')
                ->label('Firma Eksiklerinden Doldur')
                ->icon('heroicon-o-bolt')
                ->color('warning')
                ->visible(fn () => $this->firma !== null)
                ->action(fn () => $this->firmadanOtomatikDoldur()),
            Action::make('pdf')
                ->label('PDF')
                ->icon('heroicon-o-document-arrow-down')
                ->color('danger')
                ->visible(fn () => $this->firma !== null && count($this->seciliMaddeler) > 0)
                ->action(fn () => IpcAnalizUretici::pdf($this->firma, $this->analiz)),
            Action::make('word')
                ->label('Word')
                ->icon('heroicon-o-document-text')
                ->color('info')
                ->visible(fn () => $this->firma !== null && count($this->seciliMaddeler) > 0)
                ->action(fn () => IpcAnalizUretici::word($this->firma, $this->analiz)),
            Action::make('excel')
                ->label('Excel')
                ->icon('heroicon-o-table-cells')
                ->color('success')
                ->visible(fn () => $this->firma !== null && count($this->seciliMaddeler) > 0)
                ->action(fn () => IpcAnalizUretici::excel($this->firma, $this->analiz)),
        ];
    }
}
