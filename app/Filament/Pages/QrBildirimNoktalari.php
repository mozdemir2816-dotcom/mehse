<?php

namespace App\Filament\Pages;

use App\Models\Firma;
use App\Models\QrBildirimNoktasi;
use App\Models\User;
use App\Support\KomutaFirma;
use App\Support\QrBildirimKoduUretici;
use App\Support\WhatsAppCloudServisi;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * QR Kodlu Ramak Kala ve Tehlikeli Durum Bildirim Noktaları Yönetim Ekranı.
 * Her firma + bölüm için benzersiz /bildir/{token} URL'si ve indirilebilir SVG/PNG QR kod üretir.
 */
class QrBildirimNoktalari extends Page
{
    protected string $view = 'filament.pages.qr-bildirim-noktalari';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-qr-code';

    protected static string|UnitEnum|null $navigationGroup = 'Günlük Saha İşi';

    protected static ?int $navigationSort = 5;

    protected static ?string $slug = 'qr-bildirim-noktalari';

    protected static ?string $title = 'QR Ramak Kala & Tehlike Bildirimi';

    protected static ?string $navigationLabel = 'QR Ramak Kala';

    #[Url(as: 'firma')]
    public ?int $firmaId = null;

    public string $bolum = '';

    public string $aciklama = '';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->aktif;
    }

    public function mount(): void
    {
        if ($firmaId = request()->integer('firma') ?: KomutaFirma::baslangic($this->firmalar)) {
            $this->firmaId = $firmaId;
        }
    }

    public function updatedFirmaId(): void
    {
        KomutaFirma::sec($this->firmaId);
        unset($this->firma, $this->noktalar);
    }

    #[Computed]
    public function tabloHazirMi(): bool
    {
        return Schema::hasTable('qr_bildirim_noktalari');
    }

    #[Computed]
    public function firmalar(): array
    {
        return Firma::query()
            ->orderBy('unvan')
            ->secenekler()
            ->all();
    }

    #[Computed]
    public function firma(): ?Firma
    {
        return $this->firmaId ? Firma::query()->find($this->firmaId) : null;
    }

    /** @return Collection<int, QrBildirimNoktasi> */
    #[Computed]
    public function noktalar(): Collection
    {
        if (! $this->tabloHazirMi || ! $this->firma) {
            return collect();
        }

        return QrBildirimNoktasi::query()
            ->where('firma_id', $this->firma->id)
            ->latest('id')
            ->get();
    }

    #[Computed]
    public function whatsappHazirMi(): bool
    {
        return WhatsAppCloudServisi::yapilandirilmisMi();
    }

    public function noktaOlustur(): void
    {
        if (! $this->firma) {
            Notification::make()->title('Önce bir firma seçin')->warning()->send();

            return;
        }

        $this->validate([
            'bolum' => ['required', 'string', 'min:2', 'max:140'],
            'aciklama' => ['nullable', 'string', 'max:255'],
        ], [
            'bolum.required' => 'Bölüm / saha alanı adı zorunludur.',
        ]);

        $nokta = QrBildirimNoktasi::create([
            'firma_id' => $this->firma->id,
            'bolum' => trim($this->bolum),
            'aciklama' => trim($this->aciklama) ?: null,
            'aktif' => true,
            'created_by' => Filament::auth()->id(),
        ]);

        $this->reset(['bolum', 'aciklama']);
        unset($this->noktalar);

        Notification::make()
            ->title($nokta->bolum.' için QR bildirim noktası oluşturuldu')
            ->body($nokta->bildirimUrl())
            ->success()
            ->send();
    }

    public function durumDegistir(int $id): void
    {
        $nokta = $this->firmaNoktasi($id);
        if (! $nokta) {
            return;
        }

        $nokta->update(['aktif' => ! $nokta->aktif]);
        unset($this->noktalar);

        Notification::make()
            ->title($nokta->aktif ? 'QR noktası aktifleştirildi' : 'QR noktası pasifleştirildi')
            ->success()
            ->send();
    }

    public function tokenYenile(int $id): void
    {
        $nokta = $this->firmaNoktasi($id);
        if (! $nokta) {
            return;
        }

        $nokta->update(['token' => QrBildirimNoktasi::benzersizTokenUret()]);
        unset($this->noktalar);

        Notification::make()
            ->title('Token ve QR kodu yenilendi')
            ->body('Eski QR kodu artık geçersizdir; yeni SVG/PNG çıktısını indirip asabilirsiniz.')
            ->warning()
            ->send();
    }

    public function sil(int $id): void
    {
        $nokta = $this->firmaNoktasi($id);
        if (! $nokta) {
            return;
        }

        $nokta->delete();
        unset($this->noktalar);
        Notification::make()->title('QR bildirim noktası silindi')->success()->send();
    }

    public function svgIndir(int $id)
    {
        $nokta = $this->firmaNoktasi($id);
        if (! $nokta) {
            return null;
        }

        $svg = QrBildirimKoduUretici::svg($nokta->bildirimUrl());
        $dosya = 'qr-bildir-'.Str::slug(($this->firma?->unvan ?: 'firma').'-'.$nokta->bolum).'.svg';

        return response()->streamDownload(static function () use ($svg): void {
            echo $svg;
        }, $dosya, ['Content-Type' => 'image/svg+xml']);
    }

    public function pngIndir(int $id)
    {
        $nokta = $this->firmaNoktasi($id);
        if (! $nokta) {
            return null;
        }

        $png = QrBildirimKoduUretici::png($nokta->bildirimUrl());
        $dosya = 'qr-bildir-'.Str::slug(($this->firma?->unvan ?: 'firma').'-'.$nokta->bolum).'.png';

        return response()->streamDownload(static function () use ($png): void {
            echo $png;
        }, $dosya, ['Content-Type' => 'image/png']);
    }

    private function firmaNoktasi(int $id): ?QrBildirimNoktasi
    {
        if (! $this->firma) {
            return null;
        }

        return QrBildirimNoktasi::query()
            ->where('firma_id', $this->firma->id)
            ->find($id);
    }
}
