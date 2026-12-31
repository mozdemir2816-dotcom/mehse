<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\SinirliErisim;
use App\Models\Calisan;
use App\Models\CalisanYetkinlik;
use App\Models\Firma;
use App\Support\KomutaFirma;
use App\Support\YetkinlikMatrisiMotoru;
use App\Support\YetkinlikMatrisiUretici;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Schema;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\WithFileUploads;
use UnitEnum;

/**
 * Personel İSG Yetkinlik Matrisi (Faz 2.2) — Çalışan × 18 Yetkinlik,
 * 16 Hazır Rol Şablonu, Canlı Acil Durum Ekip Yeterlilik Doğrulayıcısı,
 * RG 02.04.2026 / 33212 periyotları ve Kronolojik Yenileme Takvimi.
 */
class YetkinlikMatrisi extends Page
{
    use SinirliErisim;
    use WithFileUploads;

    protected string $view = 'filament.pages.yetkinlik-matrisi';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-squares-2x2';

    protected static string|UnitEnum|null $navigationGroup = 'Eğitimler';

    /** Menüde gizli — Eğitim Yönetim Merkezi sekme şeridinden açılır (App\Support\SayfaAileleri). */
    protected static bool $shouldRegisterNavigation = false;

    protected static ?int $navigationSort = 5;

    protected static ?string $slug = 'yetkinlik-matrisi';

    protected static ?string $title = 'Personel İSG Yetkinlik Matrisi (18 Yetkinlik)';

    protected static ?string $navigationLabel = 'Yetkinlik Matrisi';

    #[Url(as: 'firma')]
    public ?int $firmaId = null;

    #[Url(as: 'sekme')]
    public string $sekme = 'matris';

    public string $arama = '';

    public string $gorevFiltre = 'tumu';

    public string $yetkinlikFiltre = 'tumu';

    public string $durumFiltre = 'tumu';

    // --- 16 Hazır Rol Şablonu Atama ---
    public ?int $rolCalisanId = null;

    public string $rolKodu = 'genel_uretim';

    // --- Hücre Hızlı Düzenleyici ---
    public ?int $duzenleCalisanId = null;

    public ?string $duzenleKod = null;

    public bool $duzenleZorunlu = true;

    public ?string $duzenleTamamlanma = null;

    public ?string $duzenleBitis = null;

    public ?string $duzenleBelgeNo = null;

    public ?string $duzenleKurum = null;

    public ?string $duzenleNot = null;

    public $duzenleDosya = null;

    public ?string $duzenleMevcutDosya = null;

    public function mount(): void
    {
        if (! $this->firmaId && ($firmaId = KomutaFirma::baslangic($this->firmalar))) {
            $this->firmaId = $firmaId;
        }
    }

    public function updatedFirmaId(): void
    {
        KomutaFirma::sec($this->firmaId);
        $this->hucreKapat();
        $this->rolCalisanId = null;
        $this->gorevFiltre = 'tumu';
        $this->yetkinlikFiltre = 'tumu';
        unset($this->firma, $this->matris, $this->filtrelenmisSatirlar, $this->gorevSecenekleri, $this->gorunenYetkinlikler);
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

    /** @return array<string, mixed>|null */
    #[Computed]
    public function matris(): ?array
    {
        return $this->firma ? YetkinlikMatrisiMotoru::matris($this->firma) : null;
    }

    /** @return array<int, string> */
    #[Computed]
    public function gorevSecenekleri(): array
    {
        return collect($this->matris['satirlar'] ?? [])
            ->pluck('gorev')
            ->filter(fn ($g) => is_string($g) && trim($g) !== '' && trim($g) !== '—')
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    /** @return array<string, array<string, mixed>> */
    #[Computed]
    public function gorunenYetkinlikler(): array
    {
        if ($this->yetkinlikFiltre !== 'tumu' && array_key_exists($this->yetkinlikFiltre, YetkinlikMatrisiMotoru::YETKINLIKLER)) {
            return [$this->yetkinlikFiltre => YetkinlikMatrisiMotoru::YETKINLIKLER[$this->yetkinlikFiltre]];
        }

        return YetkinlikMatrisiMotoru::YETKINLIKLER;
    }

    /** @return array<int, array<string, mixed>> */
    #[Computed]
    public function filtrelenmisSatirlar(): array
    {
        $satirlar = $this->matris['satirlar'] ?? [];
        $aranan = mb_strtolower(trim($this->arama), 'UTF-8');
        $odakKod = $this->yetkinlikFiltre !== 'tumu' && array_key_exists($this->yetkinlikFiltre, YetkinlikMatrisiMotoru::YETKINLIKLER)
            ? $this->yetkinlikFiltre
            : null;

        return array_values(array_filter($satirlar, function (array $s) use ($aranan, $odakKod): bool {
            if ($aranan !== '' && ! str_contains(mb_strtolower($s['ad_soyad'].' '.$s['gorev'], 'UTF-8'), $aranan)) {
                return false;
            }

            if ($this->gorevFiltre !== 'tumu' && ($s['gorev'] ?? '') !== $this->gorevFiltre) {
                return false;
            }

            $hucreler = $odakKod ? [$s['hucreler'][$odakKod]] : $s['hucreler'];

            if ($this->durumFiltre === 'eksik_gecmis') {
                return collect($hucreler)->contains(fn (array $h) => in_array($h['durum'], ['eksik', 'dolmus'], true));
            }

            if ($this->durumFiltre === 'yaklasan') {
                return collect($hucreler)->contains(fn (array $h) => $h['durum'] === 'yaklasan');
            }

            return true;
        }));
    }

    public function rolSablonuUygula(): void
    {
        if (! $this->firma || ! Schema::hasTable('calisan_yetkinlikleri')) {
            return;
        }

        if (! array_key_exists($this->rolKodu, YetkinlikMatrisiMotoru::ROL_SABLONLARI)) {
            return;
        }

        $hedefler = $this->rolCalisanId
            ? Calisan::query()->where('firma_id', $this->firma->id)->where('id', $this->rolCalisanId)->where('aktif', true)->get()
            : Calisan::query()->where('firma_id', $this->firma->id)->where('aktif', true)->get();

        if ($hedefler->isEmpty()) {
            Notification::make()->title('Uygulanacak aktif çalışan bulunamadı')->warning()->send();

            return;
        }

        $toplam = 0;
        foreach ($hedefler as $c) {
            $toplam += YetkinlikMatrisiMotoru::rolSablonuUygula($c, $this->rolKodu);
        }

        unset($this->matris, $this->filtrelenmisSatirlar);
        $rolAdi = YetkinlikMatrisiMotoru::ROL_SABLONLARI[$this->rolKodu]['ad'];
        Notification::make()
            ->title("'{$rolAdi}' rol şablonu uygulandı")
            ->body($hedefler->count()." çalışan için {$toplam} zorunlu yetkinlik tanımlandı.")
            ->success()
            ->send();
    }

    public function hucreAc(int $calisanId, string $kod): void
    {
        if (! $this->firma || ! array_key_exists($kod, YetkinlikMatrisiMotoru::YETKINLIKLER)) {
            return;
        }

        $satir = collect($this->matris['satirlar'] ?? [])->firstWhere('calisan_id', $calisanId);
        if (! $satir) {
            return;
        }

        $h = $satir['hucreler'][$kod];
        $this->duzenleCalisanId = $calisanId;
        $this->duzenleKod = $kod;
        $this->duzenleZorunlu = (bool) $h['zorunlu'];
        $this->duzenleTamamlanma = $h['tamamlanma_tarihi']?->toDateString();
        $this->duzenleBitis = $h['bitis_tarihi']?->toDateString();
        $this->duzenleBelgeNo = $h['belge_no'];
        $this->duzenleKurum = $h['kurum'];
        $this->duzenleNot = $h['not'];
        $this->duzenleMevcutDosya = $h['dosya_yolu'] ?? null;
        $this->duzenleDosya = null;
    }

    public function hucreKapat(): void
    {
        $this->reset(
            'duzenleCalisanId', 'duzenleKod', 'duzenleZorunlu',
            'duzenleTamamlanma', 'duzenleBitis', 'duzenleBelgeNo', 'duzenleKurum', 'duzenleNot',
            'duzenleDosya', 'duzenleMevcutDosya',
        );
    }

    public function hucreKaydet(): void
    {
        if (! $this->firma || ! $this->duzenleCalisanId || ! $this->duzenleKod || ! Schema::hasTable('calisan_yetkinlikleri')) {
            return;
        }

        $calisan = Calisan::query()
            ->where('firma_id', $this->firma->id)
            ->findOrFail($this->duzenleCalisanId);

        $veri = [
            'firma_id' => $this->firma->id,
            'zorunlu_mu' => $this->duzenleZorunlu,
            'tamamlanma_tarihi' => $this->duzenleTamamlanma ?: null,
            'gecerlilik_bitis' => $this->duzenleBitis ?: null,
            'belge_no' => trim((string) $this->duzenleBelgeNo) ?: null,
            'kurum' => trim((string) $this->duzenleKurum) ?: null,
            'not' => trim((string) $this->duzenleNot) ?: null,
        ];

        if ($this->duzenleDosya && Schema::hasColumn('calisan_yetkinlikleri', 'dosya_yolu')) {
            $this->validate([
                'duzenleDosya' => ['file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:5120'],
            ]);
            $veri['dosya_yolu'] = $this->duzenleDosya->store('yetkinlik-belgeleri/'.$this->firma->id, 'public');
        }

        CalisanYetkinlik::updateOrCreate(
            ['calisan_id' => $calisan->id, 'yetkinlik_kodu' => $this->duzenleKod],
            $veri,
        );

        $this->hucreKapat();
        unset($this->matris, $this->filtrelenmisSatirlar);

        Notification::make()->title('Yetkinlik kaydı güncellendi')->success()->send();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('pdf')
                ->label('PDF Matris')
                ->icon('heroicon-o-document-arrow-down')
                ->color('danger')
                ->visible(fn () => $this->firma !== null)
                ->action(fn () => YetkinlikMatrisiUretici::pdf($this->firma, $this->matris)),
            Action::make('word')
                ->label('Word')
                ->icon('heroicon-o-document-text')
                ->color('info')
                ->visible(fn () => $this->firma !== null)
                ->action(fn () => YetkinlikMatrisiUretici::word($this->firma, $this->matris)),
            Action::make('excel')
                ->label('Excel (3 Sekme)')
                ->icon('heroicon-o-table-cells')
                ->color('success')
                ->visible(fn () => $this->firma !== null)
                ->action(fn () => YetkinlikMatrisiUretici::excel($this->firma, $this->matris)),
        ];
    }
}
