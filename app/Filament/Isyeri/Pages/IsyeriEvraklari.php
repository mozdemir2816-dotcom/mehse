<?php

namespace App\Filament\Isyeri\Pages;

use App\Models\Firma;
use App\Models\IsIzinFormu;
use App\Models\IsyeriHesabi;
use App\Models\SahaBulgusu;
use App\Models\Teblig;
use App\Support\CalisanDosyasiUretici;
use App\Support\CalisanListesiUretici;
use App\Support\FirmaEvrakZipUretici;
use BackedEnum;
use Carbon\CarbonInterface;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Computed;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * İşyeri paneli ana sayfası — giriş yapan işyeri hesabının firmasına ait
 * künye, İSG profesyonelleri, özet ve evrak listesi. Salt-okunur: yalnız
 * görüntüleme ve indirme; hiçbir kayıt değiştirilemez. Firma her zaman
 * oturumdaki hesaptan gelir — istemciden firma id'si alınmaz.
 */
class IsyeriEvraklari extends Page
{
    protected string $view = 'filament.isyeri.pages.isyeri-evraklari';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-folder-open';

    protected static ?string $title = 'Firma Evraklarım';

    protected static ?string $slug = '/';

    public static function getNavigationLabel(): string
    {
        return 'Dashboard (Firma Özeti)';
    }

    #[Computed]
    public function firma(): Firma
    {
        /** @var IsyeriHesabi $hesap */
        $hesap = Filament::auth()->user();

        return Firma::with(['igu', 'isyeriHekimi'])->findOrFail($hesap->firma_id);
    }

    /** @return array<int, array{seviye: 'kirmizi'|'sari', baslik: string, detay: string, kalan_gun: ?int, tarih: ?string}> */
    #[Computed]
    public function sureUyarilari(): array
    {
        return \App\Support\Firma6331SureUyarilari::hesapla($this->firma);
    }

    /** @return array<int, array{anahtar: string, tip: string, tarih: CarbonInterface}> */
    #[Computed]
    public function evraklar(): array
    {
        return FirmaEvrakZipUretici::liste($this->firma);
    }

    /** @return array<string, int> */
    #[Computed]
    public function ozet(): array
    {
        $izinler = IsIzinFormu::where('firma_id', $this->firma->id)->get(['id', 'durum', 'baslangic', 'bitis']);

        return [
            'calisan' => $this->firma->calisanlar()->where('aktif', true)->count(),
            'evrak' => count($this->evraklar),
            'aktif_izin' => $izinler->filter(fn (IsIzinFormu $f) => $f->aktifMi())->count(),
        ];
    }

    /**
     * İşverenin onayını bekleyen resmi (SHA-256 + IP loglu) İSG Tebliğleri.
     * 15.12.2026: Eski paralel OnBilgilendirme akışı kapatılıp tek İşveren Tebliğ Kutusu'nda birleştirildi.
     *
     * @return Collection<int, Teblig>
     */
    #[Computed]
    public function bekleyenTebligler(): Collection
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('tebligler')) {
            return collect();
        }

        return Teblig::query()
            ->where('company_id', $this->firma->id)
            ->whereIn('status', ['SENT', 'VIEWED'])
            ->latest('sent_at')
            ->latest('id')
            ->take(10)
            ->get();
    }

    /** Firmanın açık saha bulguları / DÖF maddeleri — işveren kapanış kanıtı yükleyip İGU onayına sunar (F1). */
    #[Computed]
    public function acikBulgular(): Collection
    {
        return SahaBulgusu::query()
            ->where('firma_id', $this->firma->id)
            ->where('durum', '!=', 'kapandi')
            ->orderByRaw('termin IS NULL, termin ASC')
            ->latest('id')
            ->take(25)
            ->get();
    }

    /** İşveren DÖF kapanış kanıtı gönderir — doğrudan kapatmaz, İGU onayına düşer (F1). */
    public function dofKanitGonderAction(): Action
    {
        return Action::make('dofKanitGonder')
            ->modalHeading('DÖF Kapanış Kanıtı Gönder')
            ->modalDescription('Uygunsuzluğu giderdiğinize dair fotoğraf veya belge yükleyin. İSG uzmanınız doğrulayıp onayladıktan sonra DÖF kapatılacaktır.')
            ->modalSubmitActionLabel('Uzman Onayına Gönder')
            ->schema([
                TextInput::make('gonderen')->label('Adınız Soyadınız / Göreviniz')->required()->maxLength(150),
                Textarea::make('not')->label('Yapılan Düzeltici İşlem')->rows(3)->required(),
                // [O1 · 10.12.2026] Eski akış kanıtı herkese açık diske yazıp kaydı "devam_ediyor" yapıyordu;
                // artık DÖF sayfasıyla aynı tek akış: gizli disk + Onay Bekliyor + uzmana bildirim.
                FileUpload::make('dosya')
                    ->label('Kapanış Kanıtı Fotoğrafı')
                    ->disk(\App\Support\DofOnayServisi::OZEL_DISK)
                    ->directory(fn () => \App\Support\DofOnayServisi::OZEL_KLASOR.'/'.$this->firma->id.'/isyeri')
                    ->visibility('private')
                    ->image()
                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                    ->maxSize(5120)
                    ->required(),
            ])
            ->action(function (array $data, array $arguments): void {
                $hesap = Filament::auth()->user();
                abort_unless($hesap instanceof IsyeriHesabi && $hesap->aktif, 403);

                $bulgu = SahaBulgusu::query()
                    ->where('firma_id', $this->firma->id)
                    ->find((int) ($arguments['id'] ?? 0));

                if (! $bulgu || ! $bulgu->isverenKanitYukleyebilirMi()) {
                    Notification::make()
                        ->title($bulgu?->onayBekliyorMu() ? 'Bu DÖF zaten uzman onayında' : 'Kanıt yüklenebilecek açık bulgu bulunamadı')
                        ->danger()
                        ->send();

                    return;
                }

                \App\Support\DofOnayServisi::isverenKanitKaydet(
                    $bulgu,
                    $hesap,
                    (string) $data['dosya'],
                    (string) $data['not'],
                    (string) ($data['gonderen'] ?? ''),
                );

                unset($this->acikBulgular);
                Notification::make()
                    ->title('Kanıt İSG uzmanınıza iletildi')
                    ->body($bulgu->bulgu_no.' Onay Bekliyor durumuna alındı; uzmanınıza bildirim gönderildi.')
                    ->success()
                    ->send();
            });
    }

    public function evrakIndir(string $anahtar): ?StreamedResponse
    {
        $yanit = FirmaEvrakZipUretici::pdf($this->firma, $anahtar);

        if (! $yanit) {
            Notification::make()->title('Evrak bulunamadı')->danger()->send();
        }

        return $yanit;
    }

    public function tumunuIndir(): ?StreamedResponse
    {
        if (! $this->evraklar) {
            return null;
        }

        \App\Models\ErisimKaydi::kaydet(
            'denetim_zip',
            $this->firma,
            'İşveren Denetim Klasörü (ZIP)',
            count($this->evraklar).' evrak (KVKK tıbbi veri filtrelenmiş)',
        );

        return FirmaEvrakZipUretici::zip($this->firma, array_column($this->evraklar, 'anahtar'));
    }

    public function personelListesi(): StreamedResponse
    {
        return CalisanListesiUretici::pdf($this->firma, 'aktif');
    }

    public function personelDosyasi(): StreamedResponse
    {
        return CalisanDosyasiUretici::excel($this->firma, 'aktif');
    }
}
