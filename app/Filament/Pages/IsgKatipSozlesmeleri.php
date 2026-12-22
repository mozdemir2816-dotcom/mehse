<?php

namespace App\Filament\Pages;

use App\Models\Firma;
use App\Models\IsgKatipSozlesmesi;
use App\Support\IsgKatipSozlesmeIceAktarici;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use UnitEnum;

use App\Filament\Concerns\SinirliErisim;
/**
 * İSG-KATİP Sözleşmeleri — "Toplu Atama Sözleşmesi İndir" botunun gerçek
 * hâli (bkz. IsgKatipRobot). Devlet portalında doğrudan otomasyon yok;
 * kullanıcı İSG-KATİP > Süreç Yönetimi > İSG Hizmet Sözleşmeleri ekranındaki
 * native "Tümünü Dışa aktar" Excel'ini kendi oturumunda indirip burada
 * yükler (bkz. IsgKatipSozlesmeIceAktarici). Ana görünüm KİŞİ bazlıdır:
 * birden fazla uzman/hekim çalıştıran kullanıcı her görevlendirilen kişinin
 * aktif atama sayısını, çalıştığı firmaları ve bitiş/onay durumunu tek
 * yerden görüp planlama yapar; bir kişi seçilince altta sözleşmeleri açılır.
 */
class IsgKatipSozlesmeleri extends Page
{
    use \App\Filament\Concerns\AileAnaSayfasi;
    use SinirliErisim;

    protected string $view = 'filament.pages.isg-katip-sozlesmeleri';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-chart-bar';

    protected static string|UnitEnum|null $navigationGroup = '1. Firma ve Yasal Kimlik';

    protected static ?int $navigationSort = 4;

    /** O7 (23.11.2026): menüde görünen İSG-KATİP girişi bu (çalışan özellik); Robot sekme olarak açılır. */
    protected static bool $shouldRegisterNavigation = true;

    protected static ?string $slug = 'isg-katip-sozlesmeleri';

    protected static ?string $title = 'İSG-KATİP Sözleşmeleri';

    protected static ?string $navigationLabel = 'İSG-KATİP Sözleşmeleri';

    #[Url(as: 'kisi')]
    public ?string $seciliKisi = null;

    public int $yaklasanGun = 30;

    /** @return Collection<int, IsgKatipSozlesmesi> */
    #[Computed]
    public function tumu(): Collection
    {
        $kullanici = Filament::auth()->user();
        $portfoyFirmaIdleri = Firma::query()->calismaPortfoyu($kullanici)->pluck('id')->all();

        return IsgKatipSozlesmesi::query()
            ->where(function ($q) use ($kullanici, $portfoyFirmaIdleri): void {
                $q->where('user_id', $kullanici?->id);
                if ($portfoyFirmaIdleri !== []) {
                    $q->orWhereIn('firma_id', $portfoyFirmaIdleri);
                }
            })
            ->with('firma:id,unvan,calisan_sayisi,tehlike_sinifi')
            ->orderByDesc('baslangic_tarihi')
            ->get();
    }

    #[Computed]
    public function sonIceAktarim(): ?string
    {
        return $this->tumu->max('son_iceaktarim_at')?->diffForHumans();
    }

    /** İGU/İH/DSP aylık yasal kapasite üst sınırı: 180 saat = 10.800 dakika. */
    public const AZAMI_AYLIK_DK = 10800;

    /** "2400 dk", "1.200 dk", "40 saat", "Tam Süreli" gibi metinleri dakikaya çevirir. */
    public static function dakikaCoz(?string $metin): int
    {
        $s = mb_strtolower(trim((string) $metin), 'UTF-8');
        if ($s === '') {
            return 0;
        }
        if (str_contains($s, 'tam süreli') || str_contains($s, 'tam sureli')) {
            return self::AZAMI_AYLIK_DK;
        }
        $sayiCoz = static function (string $ham): float {
            // Türkçe binlik nokta (1.200 veya 1.200,5) -> 1200 / 1200.5
            if (preg_match('/^\d{1,3}(\.\d{3})+(,\d+)?$/', $ham)) {
                $ham = str_replace('.', '', $ham);
            }

            return (float) str_replace(',', '.', $ham);
        };
        if (preg_match('/([\d.,]+)\s*(saat|sa)\b/u', $s, $m)) {
            return (int) round($sayiCoz($m[1]) * 60);
        }
        if (preg_match('/([\d.,]+)\s*(dk|dakika)?/u', $s, $m)) {
            return (int) round($sayiCoz($m[1]));
        }

        return 0;
    }

    /** Sözleşmenin tehlike sınıfı + çalışan sayısına göre yasal minimum dakikasını döner (yoksa null). */
    public static function yasalAsgariDk(IsgKatipSozlesmesi $s): ?int
    {
        $calisan = (int) ($s->hizmet_alan_calisan_sayisi ?: $s->firma?->calisan_sayisi ?: 0);
        $sinif = $s->tehlikeSinifiAnahtari() ?: $s->firma?->tehlike_sinifi;
        if ($calisan <= 0 || ! $sinif) {
            return null;
        }
        $tip = mb_strtolower((string) ($s->sertifika_tipi ?: $s->sozlesme_tipi ?: ''), 'UTF-8');
        if (str_contains($tip, 'hekim')) {
            $oran = match ($sinif) {
                'cok_tehlikeli' => 15,
                'tehlikeli' => 10,
                default => 5,
            };

            return $calisan * $oran;
        }
        if (str_contains($tip, 'sağlık') || str_contains($tip, 'saglik') || str_contains($tip, 'dsp')) {
            if ($sinif !== 'cok_tehlikeli' || $calisan < 10) {
                return 0;
            }
            $oran = $calisan >= 250 ? 20 : ($calisan >= 50 ? 15 : 10);

            return $calisan * $oran;
        }

        $oran = match ($sinif) {
            'cok_tehlikeli' => 40,
            'tehlikeli' => 20,
            default => 10,
        };

        return $calisan * $oran;
    }

    /** @return Collection<string, array<string, mixed>> kisi anahtarı (tc veya ad) => özet */
    #[Computed]
    public function kisiler(): Collection
    {
        return $this->tumu
            ->filter(fn (IsgKatipSozlesmesi $s) => filled($s->kisi_ad))
            ->groupBy(fn (IsgKatipSozlesmesi $s) => $s->kisi_tc ?: $s->kisi_ad)
            ->map(function (Collection $grup, string $anahtar) {
                $aktifler = $grup->filter->aktifMi();
                $toplamDk = $aktifler->sum(fn (IsgKatipSozlesmesi $s) => static::dakikaCoz($s->calisma_suresi));
                $eksikSureSayisi = $aktifler->filter(function (IsgKatipSozlesmesi $s): bool {
                    $gerekli = static::yasalAsgariDk($s);
                    $tanimli = static::dakikaCoz($s->calisma_suresi);

                    return $gerekli !== null && $gerekli > 0 && $tanimli > 0 && $tanimli < $gerekli;
                })->count();

                return [
                    'anahtar' => $anahtar,
                    'ad' => $grup->first()->kisi_ad,
                    'sertifika' => $grup->first()->sertifika_tipi,
                    'toplam' => $grup->count(),
                    'aktif' => $aktifler->count(),
                    'firmalar' => $aktifler->pluck('hizmet_alan_unvan')->filter()->unique()->values(),
                    'sureler' => $aktifler->countBy('calisma_suresi')->filter(fn ($v, $k) => filled($k)),
                    'toplam_dk' => $toplamDk,
                    'kapasite_yuzde' => (int) round(($toplamDk / self::AZAMI_AYLIK_DK) * 100),
                    'kapasite_asimi' => $toplamDk > self::AZAMI_AYLIK_DK,
                    'eksik_sure' => $eksikSureSayisi,
                    'onay_bekleyen' => $grup->filter->onayBekliyorMu()->count(),
                    'suresi_gecmis' => $aktifler->filter->suresiGecmisMi()->count(),
                    'suresi_yaklasan' => $aktifler->filter(fn ($s) => $s->suresiYaklasiyorMu($this->yaklasanGun) && ! $s->suresiGecmisMi())->count(),
                    'en_yakin_bitis' => $aktifler->pluck('bitis_tarihi')->filter()->sort()->first(),
                ];
            })
            ->sortByDesc(fn ($k) => ($k['kapasite_asimi'] ? 5000 : 0) + $k['suresi_gecmis'] * 1000 + $k['eksik_sure'] * 500 + $k['suresi_yaklasan'] * 100 + $k['onay_bekleyen'])
            ->values()
            ->keyBy('anahtar');
    }

    #[Computed]
    public function secilenKisiOzet(): ?array
    {
        return $this->seciliKisi ? ($this->kisiler[$this->seciliKisi] ?? null) : null;
    }

    /** @return Collection<int, IsgKatipSozlesmesi> seçili kişinin sözleşmeleri (aktifler önce, bitişe göre) */
    #[Computed]
    public function seciliKisiSozlesmeleri(): Collection
    {
        if (! $this->seciliKisi) {
            return collect();
        }

        return $this->tumu
            ->filter(fn (IsgKatipSozlesmesi $s) => ($s->kisi_tc ?: $s->kisi_ad) === $this->seciliKisi)
            ->sortBy([
                fn ($a, $b) => (int) $b->aktifMi() <=> (int) $a->aktifMi(),
                fn ($a, $b) => ($a->bitis_tarihi?->timestamp ?? PHP_INT_MAX) <=> ($b->bitis_tarihi?->timestamp ?? PHP_INT_MAX),
            ])
            ->values();
    }

    public function kisiSec(?string $anahtar): void
    {
        $this->seciliKisi = $anahtar && $this->kisiler->has($anahtar) ? $anahtar : null;
        unset($this->secilenKisiOzet, $this->seciliKisiSozlesmeleri);
    }

    public function sozlesmeSil(int $id): void
    {
        abort_if((bool) Filament::auth()->user()?->hekimMi(), 403, 'İşyeri Hekimi İSG-KATİP sözleşmesi silemez.');

        $silinen = IsgKatipSozlesmesi::query()
            ->where('user_id', Filament::auth()->id())
            ->whereKey($id)
            ->delete();

        if ($silinen) {
            unset($this->tumu, $this->kisiler, $this->sonIceAktarim, $this->secilenKisiOzet, $this->seciliKisiSozlesmeleri);
            Notification::make()->title('İSG-KATİP sözleşmesi silindi')->success()->send();
        }
    }

    protected function getHeaderActions(): array
    {
        if ((bool) Filament::auth()->user()?->hekimMi()) {
            return [];
        }

        return [
            Action::make('sozlesmeEkle')
                ->label('Manuel Sözleşme Ekle')
                ->icon('heroicon-o-plus-circle')
                ->color('primary')
                ->modalHeading('Manuel İSG-KATİP Sözleşmesi Ekle')
                ->modalSubmitActionLabel('Sözleşmeyi Kaydet')
                ->schema([
                    Select::make('firma_id')
                        ->label('Kayıtlı Firma (opsiyonel)')
                        ->options(fn () => Firma::query()->calismaPortfoyu(Filament::auth()->user())->where('aktif', true)->orderBy('unvan')->pluck('unvan', 'id')->all())
                        ->searchable()
                        ->native(false),
                    TextInput::make('hizmet_alan_unvan')
                        ->label('Hizmet Alan İşyeri Unvanı')
                        ->helperText('Kayıtlı firma seçildiyse boş bırakabilirsiniz.')
                        ->maxLength(255),
                    Select::make('hizmet_alan_tehlike_sinifi')
                        ->label('Tehlike Sınıfı')
                        ->options([
                            'Az Tehlikeli' => 'Az Tehlikeli',
                            'Tehlikeli' => 'Tehlikeli',
                            'Çok Tehlikeli' => 'Çok Tehlikeli',
                        ])
                        ->native(false),
                    TextInput::make('kisi_ad')->label('Görevlendirilen Profesyonel (Ad Soyad)')->required()->maxLength(160),
                    TextInput::make('kisi_tc')->label('T.C. Kimlik No (opsiyonel)')->maxLength(11),
                    Select::make('sertifika_tipi')
                        ->label('Sertifika / Görev Tipi')
                        ->options([
                            'A Sınıfı İş Güvenliği Uzmanı' => 'A Sınıfı İş Güvenliği Uzmanı',
                            'B Sınıfı İş Güvenliği Uzmanı' => 'B Sınıfı İş Güvenliği Uzmanı',
                            'C Sınıfı İş Güvenliği Uzmanı' => 'C Sınıfı İş Güvenliği Uzmanı',
                            'İşyeri Hekimi' => 'İşyeri Hekimi',
                            'Diğer Sağlık Personeli' => 'Diğer Sağlık Personeli',
                        ])
                        ->required()
                        ->native(false),
                    TextInput::make('calisma_suresi')->label('Aylık Çalışma Süresi (dk / saat)')->placeholder('Örn: 480 dk')->maxLength(60),
                    DatePicker::make('baslangic_tarihi')->label('Başlangıç Tarihi')->required()->default(now()->toDateString()),
                    DatePicker::make('bitis_tarihi')->label('Bitiş Tarihi')->afterOrEqual('baslangic_tarihi'),
                    Select::make('statu')
                        ->label('Sözleşme Statüsü')
                        ->options([
                            'Sözleşme Devam Ediyor' => 'Sözleşme Devam Ediyor',
                            'Sözleşme Sonlandı' => 'Sözleşme Sonlandı',
                        ])
                        ->default('Sözleşme Devam Ediyor')
                        ->required()
                        ->native(false),
                    Select::make('onay_durumu')
                        ->label('Onay Durumu')
                        ->options([
                            'Onaylandı' => 'Onaylandı',
                            'Sözleşme Onayı Bekliyor' => 'Sözleşme Onayı Bekliyor',
                        ])
                        ->default('Onaylandı')
                        ->required()
                        ->native(false),
                ])
                ->action(function (array $data): void {
                    $firma = filled($data['firma_id'] ?? null)
                        ? Firma::query()->calismaPortfoyu(Filament::auth()->user())->where('aktif', true)->find((int) $data['firma_id'])
                        : null;
                    $unvan = trim((string) ($data['hizmet_alan_unvan'] ?? '')) ?: ($firma?->unvan ?: 'Belirtilmedi');
                    $tehlike = filled($data['hizmet_alan_tehlike_sinifi'] ?? null)
                        ? (string) $data['hizmet_alan_tehlike_sinifi']
                        : $firma?->tehlikeSinifiEtiketi();

                    $sozlesme = IsgKatipSozlesmesi::create([
                        'user_id' => Filament::auth()->id(),
                        'firma_id' => $firma?->id,
                        'katip_sozlesme_id' => 'MAN-'.strtoupper(Str::random(10)),
                        'hizmet_alan_unvan' => $unvan,
                        'hizmet_alan_tehlike_sinifi' => $tehlike,
                        'kisi_ad' => trim((string) $data['kisi_ad']),
                        'kisi_tc' => filled($data['kisi_tc'] ?? null) ? trim((string) $data['kisi_tc']) : null,
                        'sertifika_tipi' => (string) $data['sertifika_tipi'],
                        'calisma_suresi' => filled($data['calisma_suresi'] ?? null) ? trim((string) $data['calisma_suresi']) : null,
                        'baslangic_tarihi' => $data['baslangic_tarihi'],
                        'bitis_tarihi' => $data['bitis_tarihi'] ?: null,
                        'statu' => (string) $data['statu'],
                        'onay_durumu' => (string) $data['onay_durumu'],
                        'son_iceaktarim_at' => now(),
                    ]);

                    $this->seciliKisi = $sozlesme->kisi_tc ?: $sozlesme->kisi_ad;
                    unset($this->tumu, $this->kisiler, $this->sonIceAktarim, $this->secilenKisiOzet, $this->seciliKisiSozlesmeleri);

                    Notification::make()
                        ->title('İSG-KATİP sözleşmesi kaydedildi')
                        ->body($sozlesme->kisi_ad.' · '.$unvan)
                        ->success()
                        ->send();
                }),

            Action::make('yukle')
                ->label('Excel Yükle')
                ->icon('heroicon-o-arrow-up-tray')
                ->modalHeading('İSG-KATİP Sözleşmelerini Yükle')
                ->modalDescription('İSG-KATİP > Süreç Yönetimi > İSG Hizmet Sözleşmeleri ekranında "Tümünü Dışa aktar" ile indirdiğiniz Excel dosyasını buraya yükleyin. Aynı sözleşmeler tekrar yüklenirse güncellenir, çoğalmaz.')
                ->modalSubmitActionLabel('Yükle')
                ->schema([
                    FileUpload::make('dosya')
                        ->label('Excel dosyası (.xlsx)')
                        ->required()
                        ->disk('local')->directory('isg-katip/gecici')
                        ->acceptedFileTypes(['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/vnd.ms-excel'])
                        ->maxSize(20480),
                ])
                ->action(function (array $data): void {
                    $disk = Storage::disk('local');
                    $userId = (int) Filament::auth()->id();
                    $firmaBellekAdet = 0;
                    try {
                        $tamYol = $disk->path($data['dosya']);
                        $sonuc = IsgKatipSozlesmeIceAktarici::iceAktar($tamYol, $userId);
                        // Birleşik akış: aynı İSG-KATİP Excel'i Firma ekleme/otomatik doldurma belleğine de aktarılır.
                        try {
                            $katipListe = \App\Support\KatipSozlesmeIceAktarici::dosyaOku($tamYol);
                            if ($katipListe !== []) {
                                \App\Support\KatipSozlesmeIceAktarici::listeKaydet($userId, $katipListe);
                                $firmaBellekAdet = count($katipListe);
                            }
                        } catch (\Throwable) {
                            // Farklı sütun düzeninde yalnız sözleşme aktarımı devam eder.
                        }
                    } finally {
                        $disk->delete($data['dosya']);
                    }

                    unset($this->tumu, $this->kisiler, $this->sonIceAktarim, $this->secilenKisiOzet, $this->seciliKisiSozlesmeleri);

                    if ($sonuc['basarili'] === 0 && $sonuc['hatalar']) {
                        Notification::make()->title('Hiçbir satır içe aktarılamadı')->body(implode("\n", array_slice($sonuc['hatalar'], 0, 5)))->danger()->persistent()->send();

                        return;
                    }

                    $ekBilgi = [];
                    if ($firmaBellekAdet > 0) {
                        $ekBilgi[] = $firmaBellekAdet.' işyeri Firma otomatik doldurma listesine senkronize edildi.';
                    }
                    if ($sonuc['hatalar']) {
                        $ekBilgi[] = count($sonuc['hatalar']).' satırda sorun oluştu: '.implode(' ', array_slice($sonuc['hatalar'], 0, 3));
                    }

                    Notification::make()
                        ->title($sonuc['basarili'].' sözleşme içe aktarıldı')
                        ->body($ekBilgi ? implode(' ', $ekBilgi) : null)
                        ->success()
                        ->send();
                }),
        ];
    }
}
