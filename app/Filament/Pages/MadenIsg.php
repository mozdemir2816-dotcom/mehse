<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\SinirliErisim;
use App\Models\Firma;
use App\Models\MadenSgDokumani;
use App\Support\AcilEkipDurumu;
use App\Support\MadenSgdUretici;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Maden İşyerleri İSG Modülü — Sağlık ve Güvenlik Dokümanı (SGD),
 * Maden yönerge şablonları ve Oksijenli Ferdi Kurtarıcı (ÖFK) Seri/Lot/SKT Zimmeti.
 */
class MadenIsg extends Page
{
    use SinirliErisim;

    protected string $view = 'filament.pages.maden-isg';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-cube-transparent';

    protected static string|UnitEnum|null $navigationGroup = 'Risk & Tehlike';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?int $navigationSort = 94;

    protected static ?string $slug = 'maden-isg';

    protected static ?string $title = 'Maden İşyerleri İSG (SGD / Yönerge / ÖFK)';

    protected static ?string $navigationLabel = 'Maden İSG (SGD)';

    public static function canAccess(): bool
    {
        $kullanici = Filament::auth()->user();

        if (! $kullanici || ($kullanici instanceof \App\Models\User && $kullanici->hekimMi())) {
            return false;
        }

        return $kullanici->sayfaErisimiVarMi('risk-sihirbazi');
    }

    #[Url(as: 'firma')]
    public ?int $firmaId = null;

    public ?int $duzenlenenId = null;

    public string $revizyonNo = '00';

    public string $durum = 'taslak';

    public string $ocakTuru = 'acik_ocak';

    public ?string $ocakAdi = null;

    public ?string $ruhsatNo = null;

    public ?string $daimiNezaretci = null;

    public ?string $teknikNezaretci = null;

    public ?string $iguAdi = null;

    public ?string $isyeriHekimiAdi = null;

    public ?string $isverenAdi = null;

    public ?int $calisanSayisi = null;

    public ?string $hazirlamaTarihi = null;

    public ?string $gecerlilikTarihi = null;

    public ?string $havalandirmaPlani = null;

    public ?string $gazOlcumPlani = null;

    public ?string $tahkimatPlani = null;

    public ?string $patlayiciPlani = null;

    public ?string $siginmaOdasiBilgisi = null;

    public ?string $hayatHattiBilgisi = null;

    /** @var array<int, array{kod?: string, baslik: string, dayanak: string, icerik: string}> */
    public array $yonergeler = [];

    /** @var array<int, array{seri_no: string, marka_model: string, lot_no: string, uretim_tarihi: ?string, skt: ?string, calisan: string, durum: string}> */
    public array $ofkEnvanter = [];

    public ?string $notlar = null;

    public function mount(): void
    {
        $this->hazirlamaTarihi = now()->toDateString();
        $this->gecerlilikTarihi = now()->addYears(2)->toDateString();

        if ($firmaId = request()->integer('firma') ?: \App\Support\KomutaFirma::baslangic($this->firmalar)) {
            $this->firmaId = $firmaId;
            $this->updatedFirmaId();
        }
    }

    #[Computed]
    public function firmalar(): array
    {
        return Firma::query()
            ->where('user_id', Filament::auth()->id())
            ->orderBy('unvan')
            ->secenekler()
            ->all();
    }

    #[Computed]
    public function firma(): ?Firma
    {
        return $this->firmaId
            ? Firma::where('user_id', Filament::auth()->id())->with(['igu', 'isyeriHekimi'])->find($this->firmaId)
            : null;
    }

    /** @return Collection<int, MadenSgDokumani> */
    #[Computed]
    public function kayitliDokumanlar(): Collection
    {
        return $this->firma
            ? MadenSgDokumani::query()->where('firma_id', $this->firma->id)->latest('id')->get()
            : collect();
    }

    #[Computed]
    public function ofkOzet(): array
    {
        return MadenSgdUretici::ofkOzeti($this->ofkEnvanter);
    }

    public function updatedFirmaId(): void
    {
        \App\Support\KomutaFirma::sec($this->firmaId);
        unset($this->firma, $this->kayitliDokumanlar);

        if (! $this->firma) {
            return;
        }

        if ($son = $this->kayitliDokumanlar->first()) {
            $this->dokumanYukle($son);

            return;
        }

        $this->yeniDokumanHazirla();
    }

    public function yeniDokumanHazirla(): void
    {
        $this->duzenlenenId = null;
        $this->revizyonNo = '00';
        $this->durum = 'taslak';
        $this->ocakTuru = 'acik_ocak';
        $this->hazirlamaTarihi = now()->toDateString();
        $this->gecerlilikTarihi = now()->addYears(2)->toDateString();

        $f = $this->firma;
        $this->ocakAdi = $f?->unvan;
        $this->ruhsatNo = null;
        $this->daimiNezaretci = null;
        $this->teknikNezaretci = null;
        $this->iguAdi = $f?->igu?->ad_soyad;
        $this->isyeriHekimiAdi = $f?->isyeriHekimi?->ad_soyad;
        $this->isverenAdi = $f?->isveren_vekili ?: $f?->isveren_ad;
        $this->calisanSayisi = $f ? AcilEkipDurumu::calisanSayisi($f) : null;

        $this->sablonDoldur();
        $this->ofkEnvanter = [];
        $this->notlar = null;
    }

    public function sablonDoldur(): void
    {
        $planlar = MadenSgdUretici::varsayilanPlanlar($this->ocakTuru);
        $this->havalandirmaPlani = $planlar['havalandirma_plani'];
        $this->gazOlcumPlani = $planlar['gaz_olcum_plani'];
        $this->tahkimatPlani = $planlar['tahkimat_plani'];
        $this->patlayiciPlani = $planlar['patlayici_plani'];
        $this->siginmaOdasiBilgisi = $planlar['siginma_odasi_bilgisi'];
        $this->hayatHattiBilgisi = $planlar['hayat_hatti_bilgisi'];
        $this->yonergeler = MadenSgdUretici::varsayilanYonergeler($this->ocakTuru);
    }

    public function dokumanYukle(MadenSgDokumani $d): void
    {
        $this->duzenlenenId = $d->id;
        $this->revizyonNo = $d->revizyon_no ?: '00';
        $this->durum = $d->durum ?: 'taslak';
        $this->ocakTuru = $d->ocak_turu ?: 'acik_ocak';
        $this->ocakAdi = $d->ocak_adi;
        $this->ruhsatNo = $d->ruhsat_no;
        $this->daimiNezaretci = $d->daimi_nezaretci;
        $this->teknikNezaretci = $d->teknik_nezaretci;
        $this->iguAdi = $d->igu_adi;
        $this->isyeriHekimiAdi = $d->isyeri_hekimi_adi;
        $this->isverenAdi = $d->isveren_adi;
        $this->calisanSayisi = $d->calisan_sayisi;
        $this->hazirlamaTarihi = $d->hazirlama_tarihi?->toDateString();
        $this->gecerlilikTarihi = $d->gecerlilik_tarihi?->toDateString();
        $this->havalandirmaPlani = $d->havalandirma_plani;
        $this->gazOlcumPlani = $d->gaz_olcum_plani;
        $this->tahkimatPlani = $d->tahkimat_plani;
        $this->patlayiciPlani = $d->patlayici_plani;
        $this->siginmaOdasiBilgisi = $d->siginma_odasi_bilgisi;
        $this->hayatHattiBilgisi = $d->hayat_hatti_bilgisi;
        $this->yonergeler = $d->yonergeler ?: MadenSgdUretici::varsayilanYonergeler($this->ocakTuru);
        $this->ofkEnvanter = $d->ofk_envanter ?: [];
        $this->notlar = $d->notlar;
    }

    public function dokumanSec(int $id): void
    {
        if ($this->firma && $d = MadenSgDokumani::query()->where('firma_id', $this->firma->id)->find($id)) {
            $this->dokumanYukle($d);
            Notification::make()->title($d->belge_no.' (Rev.'.$d->revizyon_no.') yüklendi')->success()->send();
        }
    }

    public function dokumanSil(int $id): void
    {
        if (! $this->firma) {
            return;
        }

        MadenSgDokumani::query()->where('firma_id', $this->firma->id)->find($id)?->delete();
        if ($this->duzenlenenId === $id) {
            $this->duzenlenenId = null;
        }
        unset($this->kayitliDokumanlar);
        Notification::make()->title('Maden SGD kaydı silindi')->success()->send();
    }

    public function ofkEkle(): void
    {
        $this->ofkEnvanter[] = [
            'seri_no' => '',
            'marka_model' => 'Dräger Oxy 3000 / MSA SSR 30/100',
            'lot_no' => '',
            // Tarihler cihaz etiketinden elle girilir; varsayılan tarih uydurulmaz.
            'uretim_tarihi' => null,
            'skt' => null,
            'calisan' => '',
            'durum' => 'Aktif',
        ];
    }

    public function ofkSil(int $index): void
    {
        unset($this->ofkEnvanter[$index]);
        $this->ofkEnvanter = array_values($this->ofkEnvanter);
    }

    public function yonergeEkle(): void
    {
        $this->yonergeler[] = ['kod' => 'ozel', 'baslik' => '', 'dayanak' => 'Maden İSG Yön.', 'icerik' => ''];
    }

    public function yonergeSil(int $index): void
    {
        unset($this->yonergeler[$index]);
        $this->yonergeler = array_values($this->yonergeler);
    }

    private function kaydet(bool $yeniRevizyon = false): ?MadenSgDokumani
    {
        if (! $this->firma) {
            Notification::make()->title('Önce bir firma seçin')->danger()->send();

            return null;
        }

        $mevcut = $this->duzenlenenId
            ? MadenSgDokumani::query()->where('firma_id', $this->firma->id)->find($this->duzenlenenId)
            : null;

        $veri = [
            'firma_id' => $this->firma->id,
            'user_id' => Filament::auth()->id(),
            'revizyon_no' => $yeniRevizyon && $mevcut ? $mevcut->sonrakiRevizyon() : ($this->revizyonNo ?: '00'),
            'durum' => $this->durum ?: 'taslak',
            'ocak_turu' => $this->ocakTuru ?: 'acik_ocak',
            'ocak_adi' => $this->ocakAdi ?: $this->firma->unvan,
            'ruhsat_no' => $this->ruhsatNo,
            'daimi_nezaretci' => $this->daimiNezaretci,
            'teknik_nezaretci' => $this->teknikNezaretci,
            'igu_adi' => $this->iguAdi,
            'isyeri_hekimi_adi' => $this->isyeriHekimiAdi,
            'isveren_adi' => $this->isverenAdi,
            'calisan_sayisi' => $this->calisanSayisi,
            'hazirlama_tarihi' => $this->hazirlamaTarihi ?: now()->toDateString(),
            'gecerlilik_tarihi' => $this->gecerlilikTarihi,
            'havalandirma_plani' => $this->havalandirmaPlani,
            'gaz_olcum_plani' => $this->gazOlcumPlani,
            'tahkimat_plani' => $this->tahkimatPlani,
            'patlayici_plani' => $this->patlayiciPlani,
            'siginma_odasi_bilgisi' => $this->siginmaOdasiBilgisi,
            'hayat_hatti_bilgisi' => $this->hayatHattiBilgisi,
            'yonergeler' => collect($this->yonergeler)->filter(fn ($y) => filled(trim((string) ($y['baslik'] ?? ''))))->values()->all(),
            'ofk_envanter' => collect($this->ofkEnvanter)->filter(fn ($o) => filled(trim((string) ($o['seri_no'] ?? ''))))->values()->all(),
            'notlar' => $this->notlar,
        ];

        if ($mevcut && ! $yeniRevizyon) {
            $mevcut->update($veri);
            $kayit = $mevcut->fresh();
        } else {
            if ($yeniRevizyon && $mevcut) {
                $mevcut->update(['durum' => 'arsiv']);
            }
            $kayit = MadenSgDokumani::create($veri);
            $this->duzenlenenId = $kayit->id;
            $this->revizyonNo = $kayit->revizyon_no;
        }

        unset($this->kayitliDokumanlar);

        return $kayit;
    }

    public function dokumanPdf(int $id)
    {
        $d = $this->firma ? MadenSgDokumani::query()->where('firma_id', $this->firma->id)->find($id) : null;

        return $d ? MadenSgdUretici::sgdPdf($d) : null;
    }

    public function dokumanWord(int $id)
    {
        $d = $this->firma ? MadenSgDokumani::query()->where('firma_id', $this->firma->id)->find($id) : null;

        return $d ? MadenSgdUretici::sgdWord($d) : null;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('kaydet')
                ->label('Kaydet')
                ->icon('heroicon-o-check')
                ->color('primary')
                ->visible(fn () => $this->firma !== null)
                ->action(function (): void {
                    if ($k = $this->kaydet(false)) {
                        Notification::make()->title('Maden SGD kaydedildi')->body("{$k->belge_no} (Rev.{$k->revizyon_no})")->success()->send();
                    }
                }),

            Action::make('yeniRevizyon')
                ->label('Yeni Revizyon')
                ->icon('heroicon-o-document-duplicate')
                ->color('warning')
                ->visible(fn () => $this->firma !== null && $this->duzenlenenId !== null)
                ->action(function (): void {
                    if ($k = $this->kaydet(true)) {
                        Notification::make()->title('Yeni SGD revizyonu kaydedildi')->body("{$k->belge_no} (Rev.{$k->revizyon_no})")->success()->send();
                    }
                }),

            Action::make('sgdPdf')
                ->label('SGD (PDF)')
                ->icon('heroicon-o-document-arrow-down')
                ->color('danger')
                ->visible(fn () => $this->firma !== null)
                ->action(fn () => ($k = $this->kaydet(false)) ? MadenSgdUretici::sgdPdf($k) : null),

            Action::make('sgdWord')
                ->label('SGD (Word)')
                ->icon('heroicon-o-document-text')
                ->color('info')
                ->visible(fn () => $this->firma !== null)
                ->action(fn () => ($k = $this->kaydet(false)) ? MadenSgdUretici::sgdWord($k) : null),

            Action::make('yonergelerPdf')
                ->label('📘 7 Yönerge (PDF)')
                ->icon('heroicon-o-book-open')
                ->color('gray')
                ->visible(fn () => $this->firma !== null)
                ->action(fn () => ($k = $this->kaydet(false)) ? MadenSgdUretici::yonergelerPdf($k) : null),

            Action::make('ofkZimmetPdf')
                ->label('🫁 ÖFK Zimmet (PDF)')
                ->icon('heroicon-o-shield-check')
                ->color('success')
                ->visible(fn () => $this->firma !== null)
                ->action(fn () => ($k = $this->kaydet(false)) ? MadenSgdUretici::ofkZimmetPdf($k) : null),
        ];
    }
}
