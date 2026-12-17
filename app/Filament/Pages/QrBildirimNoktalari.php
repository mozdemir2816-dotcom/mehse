<?php

namespace App\Filament\Pages;

use App\Models\Firma;
use App\Models\QrBildirimNoktasi;
use App\Models\RamakKalaBildirimi;
use App\Models\User;
use App\Support\KomutaFirma;
use App\Support\QrBildirimKoduUretici;
use App\Support\RamakKalaDofDonusturucu;
use App\Support\WhatsAppCloudServisi;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use LogicException;
use UnitEnum;

/**
 * QR Kodlu Ramak Kala ve Tehlikeli Durum Bildirim Noktaları Yönetim Ekranı.
 * Her firma + bölüm için benzersiz /bildir/{token} URL'si ve indirilebilir SVG/PNG QR kod üretir.
 */
class QrBildirimNoktalari extends Page
{
    protected string $view = 'filament.pages.qr-bildirim-noktalari';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-qr-code';

    protected static string|UnitEnum|null $navigationGroup = '3. Saha Denetim ve DÖF';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'qr-bildirim-noktalari';

    protected static ?string $title = 'QR Ramak Kala & Tehlike Bildirimi';

    protected static ?string $navigationLabel = 'QR Ramak Kala Bildirimleri';

    /** Yeni (henüz DÖF'e dönüştürülmemiş / incelenmemiş) QR Ramak Kala bildirim sayısı rozeti. */
    public static function getNavigationBadge(): ?string
    {
        if (! Schema::hasTable('ramak_kala_bildirimleri')) {
            return null;
        }

        $firmaIdleri = Firma::query()->pluck('id');
        if ($firmaIdleri->isEmpty()) {
            return null;
        }

        $sayi = RamakKalaBildirimi::query()
            ->whereIn('company_id', $firmaIdleri)
            ->where('status', RamakKalaBildirimi::STATUS_NEW)
            ->count();

        return $sayi > 0 ? (string) $sayi : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Yeni QR Ramak Kala / Tehlikeli Durum bildirimi';
    }

    #[Url(as: 'firma')]
    public ?int $firmaId = null;

    public string $bolum = '';

    public string $aciklama = '';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->aktif && ! $user->hekimMi();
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
        unset($this->firma, $this->noktalar, $this->gelenBildirimler);
    }

    /** @return Collection<int, RamakKalaBildirimi> */
    #[Computed]
    public function gelenBildirimler(): Collection
    {
        if (! $this->firma || ! Schema::hasTable('ramak_kala_bildirimleri')) {
            return collect();
        }

        return RamakKalaBildirimi::query()
            ->where('company_id', $this->firma->id)
            ->with(['dof', 'qrNoktasi', 'donusturen'])
            ->latest('id')
            ->get();
    }

    /** Yalnızca henüz dönüştürülmemiş QR Ramak Kala / Tehlikeli Durum kayıtlarını tek tıkla Resmi DÖF'e dönüştürür. */
    public function dofeDonusturAction(): Action
    {
        return Action::make('dofeDonustur')
            ->label("Resmi DÖF'e Dönüştür")
            ->modalHeading(function (array $arguments): string {
                $r = $this->firmaBildirimi((int) ($arguments['id'] ?? 0));

                return "Resmi DÖF'e Dönüştür".($r ? ' — '.$r->takip_no : '');
            })
            ->modalDescription('Bildirimdeki firma, bölüm, açıklama ve fotoğraf yeni DÖF kaydına otomatik kopyalanacaktır. Aşağıdaki bilgileri belirleyip tek tıkla resmi DÖF ve işveren tebliğini oluşturun.')
            ->modalSubmitActionLabel("Resmi DÖF'ü Oluştur ve Aç")
            ->fillForm(function (array $arguments): array {
                $r = $this->firmaBildirimi((int) ($arguments['id'] ?? 0));

                return [
                    'termin' => now()->addDays(7)->toDateString(),
                    'oncelik' => $r?->aciliyet ?: 'yuksek',
                    'sorumlu' => $this->firma?->isveren_vekili ?: ($this->firma?->isveren_ad ?: ''),
                    'teblig_olustur' => true,
                ];
            })
            ->schema([
                DatePicker::make('termin')
                    ->label('Termin Tarihi')
                    ->required(),
                Select::make('oncelik')
                    ->label('Öncelik / Risk Seviyesi')
                    ->options(config('isg.dof.oncelikler', [
                        'dusuk' => 'Düşük',
                        'orta' => 'Orta',
                        'yuksek' => 'Yüksek',
                        'kritik' => 'Kritik',
                    ]))
                    ->required(),
                TextInput::make('sorumlu')
                    ->label('Sorumlu Kişi')
                    ->placeholder('Örn: Üretim Müdürü / Saha Sorumlusu')
                    ->required()
                    ->maxLength(160),
                Checkbox::make('teblig_olustur')
                    ->label('İşverene resmi tebliğ oluştur ve bildir')
                    ->helperText('İşaretliyse aynı işlem içinde SHA-256 kilitli işveren tebliği oluşturulur; sistem içi, e-posta ve WhatsApp bildirimi otomatik iletilir.')
                    ->default(true),
            ])
            ->action(function (array $data, array $arguments) {
                $bildirim = $this->firmaBildirimi((int) ($arguments['id'] ?? 0));
                if (! $bildirim) {
                    Notification::make()->title('Bildirim kaydı bulunamadı')->danger()->send();

                    return null;
                }

                $uzman = Filament::auth()->user();
                if (! $uzman instanceof User) {
                    abort(403);
                }

                try {
                    $dof = RamakKalaDofDonusturucu::donustur($bildirim, $uzman, [
                        'termin' => (string) $data['termin'],
                        'oncelik' => (string) $data['oncelik'],
                        'sorumlu' => (string) $data['sorumlu'],
                        'teblig_olustur' => (bool) ($data['teblig_olustur'] ?? true),
                    ], request());
                } catch (AuthorizationException) {
                    abort(403);
                } catch (LogicException $e) {
                    unset($this->gelenBildirimler);
                    Notification::make()->title('Zaten dönüştürüldü')->body($e->getMessage())->warning()->send();

                    return null;
                }

                unset($this->gelenBildirimler);
                $tebligNotu = $dof->teblig
                    ? " · İşveren Tebliği gönderildi ({$dof->teblig->teblig_no})"
                    : '';

                Notification::make()
                    ->title($bildirim->takip_no.' resmi DÖF kaydına dönüştürüldü ('.$dof->belge_no.')'.$tebligNotu)
                    ->success()
                    ->send();

                return $this->redirect(DofOlustur::getUrl(['firma' => $dof->firma_id, 'kayit' => $dof->id]));
            });
    }

    private function firmaBildirimi(int $id): ?RamakKalaBildirimi
    {
        if (! $this->firma || ! Schema::hasTable('ramak_kala_bildirimleri')) {
            return null;
        }

        return RamakKalaBildirimi::query()
            ->where('company_id', $this->firma->id)
            ->find($id);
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

    public function afisPdfIndir(int $id)
    {
        $nokta = $this->firmaNoktasi($id);
        if (! $nokta) {
            return null;
        }

        $url = $nokta->bildirimUrl();
        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.qr-ramak-kala-afisi', [
            'nokta' => $nokta,
            'firma' => $this->firma,
            'url' => $url,
            'qrUri' => QrBildirimKoduUretici::svgDataUri($url),
        ])->setPaper('a4', 'portrait');

        $dosya = 'qr-afis-'.Str::slug(($this->firma?->unvan ?: 'firma').'-'.$nokta->bolum).'.pdf';

        return response()->streamDownload(static function () use ($pdf): void {
            echo $pdf->output();
        }, $dosya, ['Content-Type' => 'application/pdf']);
    }

    public function bildirimIncele(int $id): void
    {
        if (! $this->firma) {
            return;
        }
        $kayit = RamakKalaBildirimi::query()->where('company_id', $this->firma->id)->find($id);
        if (! $kayit || $kayit->status !== RamakKalaBildirimi::STATUS_NEW) {
            return;
        }
        $kayit->update(['status' => RamakKalaBildirimi::STATUS_IN_REVIEW]);
        unset($this->gelenBildirimler);
        Notification::make()->title($kayit->takip_no.' incelemeye alındı')->info()->send();
    }

    public function bildirimKapat(int $id): void
    {
        if (! $this->firma) {
            return;
        }
        $kayit = RamakKalaBildirimi::query()->where('company_id', $this->firma->id)->find($id);
        if (! $kayit || in_array($kayit->status, [RamakKalaBildirimi::STATUS_CONVERTED_TO_DOF, RamakKalaBildirimi::STATUS_CLOSED], true)) {
            return;
        }
        $kayit->update(['status' => RamakKalaBildirimi::STATUS_CLOSED]);
        unset($this->gelenBildirimler);
        Notification::make()->title($kayit->takip_no.' kapatıldı (arşiv)')->success()->send();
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
