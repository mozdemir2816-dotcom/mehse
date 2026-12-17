<?php

namespace App\Filament\Isyeri\Pages;

use App\Models\ArsivDosya;
use App\Models\ErisimKaydi;
use App\Models\Firma;
use App\Models\IsgKatipSozlesmesi;
use App\Models\IsKazasiRaporu;
use App\Models\IsyeriHesabi;
use App\Models\OnayliDefterNushasi;
use App\Support\FirmaEvrakZipUretici;
use App\Support\SgkBildirimSayaci;
use BackedEnum;
use Carbon\CarbonInterface;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Computed;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/**
 * İşveren (/isyeri) — Denetim Klasörü (PDF / ZIP İndirme).
 * Yalnızca oturumdaki firmanın KVKK tıbbi verilerden arındırılmış tüm resmi İSG belgelerini PDF veya toplu ZIP sunar.
 */
class IsyeriDenetimKlasoru extends Page
{
    protected string $view = 'filament.isyeri.pages.isyeri-denetim-klasoru';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-archive-box-arrow-down';

    protected static string|UnitEnum|null $navigationGroup = '5. Tebliğ ve Raporlama';

    protected static ?string $navigationLabel = 'Denetim Klasörü (PDF)';

    protected static ?string $title = 'Denetim Klasörü (PDF & Teftiş Paketi)';

    protected static ?string $slug = 'denetim-klasoru';

    protected static ?int $navigationSort = 2;

    #[Computed]
    public function firma(): Firma
    {
        /** @var IsyeriHesabi $hesap */
        $hesap = Filament::auth()->user();

        return Firma::with(['igu', 'isyeriHekimi'])->findOrFail($hesap->firma_id);
    }

    /** @return array<int, array{anahtar: string, tip: string, tarih: CarbonInterface}> */
    #[Computed]
    public function evraklar(): array
    {
        return FirmaEvrakZipUretici::liste($this->firma);
    }

    public function pdfIndir(string $anahtar): ?StreamedResponse
    {
        $yanit = FirmaEvrakZipUretici::pdf($this->firma, $anahtar);

        if (! $yanit) {
            Notification::make()->title('Belge bulunamadı')->danger()->send();
        }

        return $yanit;
    }

    public function zipIndir(): ?StreamedResponse
    {
        if ($this->evraklar === [] && FirmaEvrakZipUretici::ekDenetimBelgeleri($this->firma) === []) {
            Notification::make()->title('İndirilecek belge bulunmuyor')->warning()->send();

            return null;
        }

        // ErisimKaydi::kaydet() doğrudan FirmaEvrakZipUretici::denetimDosyasiZip() içinde tek sefer kaydedilir (çift log önlendi).
        return FirmaEvrakZipUretici::denetimDosyasiZip($this->firma);
    }

    /** @return Collection<int, array{id: int, tarih: string, kazazede: string, sgk_son_gun: string, bildirildi: bool, gecikti: bool}> */
    #[Computed]
    public function isKazalari(): Collection
    {
        if (! Schema::hasTable('is_kazasi_raporlari')) {
            return collect();
        }

        return IsKazasiRaporu::where('firma_id', $this->firma->id)
            ->latest('kaza_tarihi')
            ->latest('id')
            ->limit(20)
            ->get()
            ->map(function (IsKazasiRaporu $k): array {
                $sonGun = $k->kaza_tarihi ? SgkBildirimSayaci::isGunuEkle(\Illuminate\Support\Carbon::parse($k->kaza_tarihi), 3) : null;
                $bildirildi = (bool) $k->sgk_bildirimi_yapildi || filled($k->sgk_bildirim_tarihi);

                return [
                    'id' => $k->id,
                    'tarih' => $k->kaza_tarihi?->format('d.m.Y') ?? '—',
                    'kazazede' => (string) ($k->kazazede_ad_soyad ?: 'Çalışan'),
                    'sgk_son_gun' => $sonGun?->format('d.m.Y') ?? '—',
                    'bildirildi' => $bildirildi,
                    'gecikti' => ! $bildirildi && $sonGun !== null && $sonGun->isPast() && ! $sonGun->isToday(),
                ];
            });
    }

    /** @return Collection<int, OnayliDefterNushasi> */
    #[Computed]
    public function onayliDefterler(): Collection
    {
        if (! Schema::hasTable('onayli_defter_nushalari')) {
            return collect();
        }

        return OnayliDefterNushasi::where('firma_id', $this->firma->id)
            ->latest('onay_tarihi')
            ->latest('id')
            ->limit(20)
            ->get();
    }

    /** @return Collection<int, IsgKatipSozlesmesi> */
    #[Computed]
    public function katipSozlesmeleri(): Collection
    {
        if (! Schema::hasTable('isg_katip_sozlesmeleri')) {
            return collect();
        }

        return IsgKatipSozlesmesi::where('firma_id', $this->firma->id)
            ->aktif()
            ->orderBy('sozlesme_tipi')
            ->get();
    }

    /** @return Collection<int, ArsivDosya> */
    #[Computed]
    public function arsivDosyalari(): Collection
    {
        if (! Schema::hasTable('arsiv_dosyalari')) {
            return collect();
        }

        return ArsivDosya::query()
            ->where('firma_id', $this->firma->id)
            ->where('aktif', true)
            ->latest('id')
            ->limit(30)
            ->get()
            ->reject(function (ArsivDosya $d): bool {
                $kat = mb_strtolower((string) $d->kategori, 'UTF-8');

                return str_contains($kat, 'saglik') || str_contains($kat, 'muayene') || str_contains($kat, 'tahlil') || str_contains($kat, 'ek2');
            })
            ->values();
    }

    public function onayliDefterIndir(int $id): ?StreamedResponse
    {
        $n = OnayliDefterNushasi::where('firma_id', $this->firma->id)->find($id);
        if (! $n || ! filled($n->dosya_yolu) || ! Storage::disk('public')->exists($n->dosya_yolu)) {
            Notification::make()->title('Onaylı defter dosyası bulunamadı')->danger()->send();

            return null;
        }

        return Storage::disk('public')->download($n->dosya_yolu, $n->dosya_adi ?: basename($n->dosya_yolu));
    }

    public function arsivIndir(int $id): ?StreamedResponse
    {
        $d = ArsivDosya::where('firma_id', $this->firma->id)->where('aktif', true)->find($id);
        if (! $d || ! filled($d->dosya_yolu) || ! Storage::disk('public')->exists($d->dosya_yolu)) {
            Notification::make()->title('Arşiv dosyası bulunamadı')->danger()->send();

            return null;
        }
        $kat = mb_strtolower((string) $d->kategori, 'UTF-8');
        if (str_contains($kat, 'saglik') || str_contains($kat, 'muayene') || str_contains($kat, 'tahlil') || str_contains($kat, 'ek2')) {
            abort(403);
        }

        return Storage::disk('public')->download($d->dosya_yolu, $d->dosya_adi ?: basename($d->dosya_yolu));
    }
}
