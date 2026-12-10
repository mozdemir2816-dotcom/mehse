<?php

namespace App\Filament\Isyeri\Pages;

use App\Models\Firma;
use App\Models\IsIzinFormu;
use App\Models\IsyeriHesabi;
use App\Models\OnBilgilendirme;
use App\Models\SahaBulgusu;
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
     * İGU'nun panele gönderdiği ön bilgilendirme yazıları (Ön Bilgilendirme / Tebliğ).
     *
     * @return Collection<int, OnBilgilendirme>
     */
    #[Computed]
    public function bilgilendirmeler(): Collection
    {
        return OnBilgilendirme::where('firma_id', $this->firma->id)
            ->whereNotNull('isyerine_gonderildi_at')
            ->latest('bildirim_tarihi')->latest('id')
            ->get();
    }

    private function bilgilendirme(int $id): ?OnBilgilendirme
    {
        return OnBilgilendirme::where('firma_id', $this->firma->id)->whereNotNull('isyerine_gonderildi_at')->find($id);
    }

    public function bilgilendirmeIndir(int $id)
    {
        $b = $this->bilgilendirme($id);

        if (! $b || ! Storage::disk('local')->exists($b->dosya_yolu)) {
            Notification::make()->title('Dosya bulunamadı')->danger()->send();

            return null;
        }

        return Storage::disk('local')->download($b->dosya_yolu, $b->dosya_adi);
    }

    /** İşveren yazıyı okuduğunu onaylar — tebliğ kaydı (yalnız bir kez). */
    public function tebellugAction(): Action
    {
        return Action::make('tebellug')
            ->modalHeading('Okudum, tebellüğ ettim')
            ->modalDescription('Bu yazıyı okuduğunuzu ve içeriğinden haberdar olduğunuzu onaylarsınız; onay tarihi ve adınız İSG uzmanınızın kaydına işlenir.')
            ->modalSubmitActionLabel('Onaylıyorum')
            ->schema([
                TextInput::make('ad')->label('Adınız soyadınız / göreviniz')->required()->maxLength(150),
            ])
            ->action(function (array $data, array $arguments): void {
                $b = $this->bilgilendirme((int) ($arguments['id'] ?? 0));

                if ($b && ! $b->isyeri_okundu_at) {
                    $ip = \App\Support\GercekIp::al(request());
                    $ua = mb_substr((string) request()?->userAgent(), 0, 500);
                    $hash = $b->dosya_sha256;
                    if (blank($hash) && filled($b->dosya_yolu) && Storage::disk('local')->exists($b->dosya_yolu)) {
                        $tam = Storage::disk('local')->path($b->dosya_yolu);
                        if (is_readable($tam)) {
                            $hash = hash_file('sha256', $tam) ?: null;
                        }
                    }

                    $guncelle = [
                        'isyeri_okundu_at' => now(),
                        'isyeri_onaylayan' => trim($data['ad']),
                    ];

                    if (\Illuminate\Support\Facades\Schema::hasColumn('on_bilgilendirmeler', 'isyeri_onay_ip')) {
                        $guncelle['isyeri_onay_ip'] = $ip;
                        $guncelle['isyeri_onay_ua'] = $ua;
                        $guncelle['isyeri_hesabi_id'] = Filament::auth()->id();
                        $guncelle['dosya_sha256'] = $hash;
                    }

                    $b->update($guncelle);

                    \App\Support\DenetimKaydedici::kaydet(
                        'Ön Bilgilendirme / Tebliğ',
                        'onayladi',
                        $b->konu.' — Tebellüğ eden: '.trim($data['ad']).' (IP: '.($ip ?: '—').')',
                        $b->firma_id,
                        OnBilgilendirme::class,
                        $b->id,
                    );
                    \App\Models\ErisimKaydi::kaydet(
                        'tebellug_onay',
                        $this->firma,
                        $b->konu,
                        'Onaylayan: '.trim($data['ad']).' | SHA-256: '.($hash ?: '—'),
                    );
                }

                unset($this->bilgilendirmeler);
                Notification::make()->title('Tebellüğ onayınız IP ve zaman damgasıyla kaydedildi')->success()->send();
            });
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
