<?php

namespace App\Filament\Isyeri\Pages;

use App\Models\Firma;
use App\Models\IsEkipmani;
use App\Models\IsyeriHesabi;
use App\Models\KimyasalUrun;
use App\Models\OrtamOlcumu;
use App\Support\EkipmanPasaportUretici;
use App\Support\KimyasalEnvanterUretici;
use App\Support\OrtamOlcumuUretici;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/**
 * İşveren (/isyeri) — Ekipman Periyodik Kontrolleri, Ortam Ölçümleri (İş Hijyeni) ve
 * Kimyasallar / MSDS (GBF) salt okunur takip ve PDF/belge indirme ekranı.
 * Oluşturma, düzenleme veya silme yoktur; tüm sorgular ve indirmeler yalnızca oturumdaki
 * işverenin kendi `firma_id` kaydıyla sınırlandırılır.
 */
class IsyeriTeknikTakip extends Page
{
    protected string $view = 'filament.isyeri.pages.isyeri-teknik-takip';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-wrench-screwdriver';

    protected static string|UnitEnum|null $navigationGroup = '3. Saha Denetim ve DÖF';

    protected static ?string $navigationLabel = 'Ekipman, Ortam & MSDS';

    protected static ?string $title = 'Ekipman Periyodik Kontrolleri, Ortam Ölçümleri & MSDS';

    protected static ?string $slug = 'teknik-takip';

    protected static ?int $navigationSort = 2;

    public static function getNavigationBadge(): ?string
    {
        $hesap = Filament::auth()->user();
        if (! $hesap instanceof IsyeriHesabi) {
            return null;
        }

        $ekipmanUyari = IsEkipmani::query()
            ->where('firma_id', $hesap->firma_id)
            ->where('aktif', true)
            ->get()
            ->filter(fn (IsEkipmani $e) => in_array($e->vizeDurumu(), ['dolmus', 'uygun_degil'], true))
            ->count();

        $ortamAsim = collect(OrtamOlcumu::query()->where('firma_id', $hesap->firma_id)->value('olcumler') ?? [])
            ->where('sonuc', 'asim')
            ->count();

        $toplam = $ekipmanUyari + $ortamAsim;

        return $toplam > 0 ? (string) $toplam : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    #[Computed]
    public function firma(): Firma
    {
        /** @var IsyeriHesabi $hesap */
        $hesap = Filament::auth()->user();

        return Firma::with(['igu', 'isyeriHekimi'])->findOrFail($hesap->firma_id);
    }

    /** @return Collection<int, IsEkipmani> */
    #[Computed]
    public function ekipmanlar(): Collection
    {
        return IsEkipmani::query()
            ->where('firma_id', $this->firma->id)
            ->where('aktif', true)
            ->orderByRaw('sonraki_vize_tarihi IS NULL')
            ->orderBy('sonraki_vize_tarihi')
            ->orderBy('ekipman_adi')
            ->get();
    }

    #[Computed]
    public function ortamOlcumu(): ?OrtamOlcumu
    {
        return OrtamOlcumu::query()
            ->where('firma_id', $this->firma->id)
            ->first();
    }

    /** @return array<int, array<string, mixed>> */
    #[Computed]
    public function ortamSatirlari(): array
    {
        return array_values((array) ($this->ortamOlcumu?->olcumler ?? []));
    }

    /** @return Collection<int, KimyasalUrun> */
    #[Computed]
    public function kimyasallar(): Collection
    {
        return KimyasalUrun::query()
            ->where('firma_id', $this->firma->id)
            ->where('aktif', true)
            ->orderBy('urun_adi')
            ->get();
    }

    /** @return array<string, int> */
    #[Computed]
    public function ozet(): array
    {
        $ekipman = $this->ekipmanlar;
        $ekipmanKritik = $ekipman->filter(fn (IsEkipmani $e) => in_array($e->vizeDurumu(), ['dolmus', 'uygun_degil'], true))->count();
        $ekipmanYaklasan = $ekipman->filter(fn (IsEkipmani $e) => $e->vizeDurumu() === 'yaklasan')->count();

        $ortam = collect($this->ortamSatirlari);
        $ortamAsim = $ortam->where('sonuc', 'asim')->count();
        $ortamLabPdf = $ortam->filter(fn (array $s) => filled($s['rapor_dosyasi'] ?? null))->count();

        $kim = $this->kimyasallar;
        $sdsYuklu = $kim->filter(fn (KimyasalUrun $u) => $u->sdsVarMi())->count();

        return [
            'ekipman_toplam' => $ekipman->count(),
            'ekipman_kritik' => $ekipmanKritik,
            'ekipman_yaklasan' => $ekipmanYaklasan,
            'ortam_toplam' => $ortam->count(),
            'ortam_asim' => $ortamAsim,
            'ortam_lab_pdf' => $ortamLabPdf,
            'kimyasal_toplam' => $kim->count(),
            'sds_yuklu' => $sdsYuklu,
        ];
    }

    public function ekipmanPasaportIndir(int $id): ?StreamedResponse
    {
        $ekipman = IsEkipmani::query()
            ->where('firma_id', $this->firma->id)
            ->find($id);

        if (! $ekipman) {
            Notification::make()->title('Ekipman kaydı bulunamadı')->danger()->send();

            return null;
        }

        return EkipmanPasaportUretici::pdf($ekipman);
    }

    public function ortamOlcumPdfIndir(): ?StreamedResponse
    {
        $olcum = $this->ortamOlcumu;

        if (! $olcum || empty($olcum->olcumler)) {
            Notification::make()->title('Kayıtlı ortam ölçümü bulunmuyor')->warning()->send();

            return null;
        }

        return OrtamOlcumuUretici::pdf($olcum);
    }

    public function ortamLabRaporuIndir(int $index): ?StreamedResponse
    {
        $satir = $this->ortamSatirlari[$index] ?? null;
        $yol = is_array($satir) ? trim((string) ($satir['rapor_dosyasi'] ?? '')) : '';

        if ($yol === '' || ! Storage::disk('local')->exists($yol)) {
            Notification::make()->title('Laboratuvar raporu dosyası bulunamadı')->warning()->send();

            return null;
        }

        $ad = 'lab-raporu-'.Str::slug((string) ($satir['parametre'] ?? 'olcum')).'.'.pathinfo($yol, PATHINFO_EXTENSION);

        return Storage::disk('local')->download($yol, $ad, ['X-Content-Type-Options' => 'nosniff']);
    }

    public function kimyasalEnvanterPdfIndir(): ?StreamedResponse
    {
        if ($this->kimyasallar->isEmpty()) {
            Notification::make()->title('Kayıtlı kimyasal envanteri bulunmuyor')->warning()->send();

            return null;
        }

        return KimyasalEnvanterUretici::pdf($this->firma);
    }

    public function sdsIndir(int $id): ?StreamedResponse
    {
        $urun = KimyasalUrun::query()
            ->where('firma_id', $this->firma->id)
            ->find($id);

        if (! $urun || ! $urun->sdsVarMi()) {
            Notification::make()->title('GBF / SDS dosyası bulunamadı')->warning()->send();

            return null;
        }

        $yol = (string) $urun->sds_dosya_yolu;
        $disk = Storage::disk('public')->exists($yol)
            ? 'public'
            : (Storage::disk('local')->exists($yol) ? 'local' : null);

        if (! $disk) {
            Notification::make()->title('GBF / SDS dosyası sunucuda bulunamadı')->danger()->send();

            return null;
        }

        $uzanti = pathinfo($yol, PATHINFO_EXTENSION) ?: 'pdf';
        $dosyaAdi = 'gbf-sds-'.Str::slug((string) ($urun->urun_adi ?: 'kimyasal')).'.'.$uzanti;

        return Storage::disk($disk)->download($yol, $dosyaAdi, ['X-Content-Type-Options' => 'nosniff']);
    }
}
