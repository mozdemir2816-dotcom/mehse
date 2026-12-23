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
use App\Support\IsverenOzetServisi;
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

    /** @return array<string, mixed> */
    #[Computed]
    public function portalOzeti(): array
    {
        return IsverenOzetServisi::hesapla($this->firma);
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

    /** İşveren DÖF kapanış kanıtı gönderir — doğrudan kapatmaz, İGU onayına (PENDING_APPROVAL) düşer. */
    public function dofKanitGonderAction(): Action
    {
        return Action::make('dofKanitGonder')
            ->modalHeading('Giderildi — Uzman Onayına Gönder')
            ->modalDescription('Uygunsuzluğun giderildiğini gösteren fotoğrafı kameradan veya galeriden yükleyin. İSG uzmanınız inceleyip onayladıktan sonra DÖF kapatılacaktır.')
            ->modalSubmitActionLabel('Giderildi — Uzman Onayına Gönder')
            ->schema([
                FileUpload::make('dosya')
                    ->label('Kanıt Fotoğrafı (JPG / PNG / WEBP, maks. 5 MB)')
                    ->helperText('Mobil cihazlarda doğrudan kamera veya galeri ile çekim yapabilirsiniz.')
                    ->disk(\App\Support\DofOnayServisi::OZEL_DISK)
                    ->directory(fn () => \App\Support\DofOnayServisi::OZEL_KLASOR.'/'.$this->firma->id.'/isyeri')
                    ->visibility('private')
                    ->image()
                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                    ->maxSize(5120)
                    ->required(),
                Textarea::make('not')
                    ->label('Kısa Açıklama Notu (İsteğe bağlı)')
                    ->placeholder('Örn: Korkuluk takıldı, uyarı levhası asıldı.')
                    ->rows(3)
                    ->maxLength(2000),
                TextInput::make('gonderen')
                    ->label('Gönderen Yetkili (İsteğe bağlı)')
                    ->default(fn (): string => (string) (Filament::auth()->user()?->ad_soyad ?? ''))
                    ->maxLength(150),
            ])
            ->action(function (array $data, array $arguments): void {
                $hesap = Filament::auth()->user();
                abort_unless($hesap instanceof IsyeriHesabi && $hesap->aktif, 403);

                $bulgu = SahaBulgusu::query()->find((int) ($arguments['id'] ?? 0));
                abort_unless($bulgu && (int) $bulgu->firma_id === (int) $hesap->firma_id, 403, 'Bu DÖF kaydına erişim yetkiniz yok.');

                if (! $bulgu->isverenKanitYukleyebilirMi()) {
                    Notification::make()
                        ->title($bulgu->onayBekliyorMu() ? 'Bu DÖF zaten uzman onayında' : 'Kanıt yüklenebilecek açık bulgu bulunamadı')
                        ->danger()
                        ->send();

                    return;
                }

                \App\Support\DofOnayServisi::isverenKanitKaydet(
                    $bulgu,
                    $hesap,
                    (string) $data['dosya'],
                    (string) ($data['not'] ?? ''),
                    (string) ($data['gonderen'] ?? ''),
                );

                unset($this->acikBulgular, $this->portalOzeti);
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
        if (! $this->evraklar && FirmaEvrakZipUretici::ekDenetimBelgeleri($this->firma) === []) {
            return null;
        }

        return FirmaEvrakZipUretici::denetimDosyasiZip($this->firma);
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
