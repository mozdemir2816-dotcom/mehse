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
        return IsgKatipSozlesmesi::query()
            ->where('user_id', Filament::auth()->id())
            ->with('firma:id,unvan')
            ->orderByDesc('baslangic_tarihi')
            ->get();
    }

    #[Computed]
    public function sonIceAktarim(): ?string
    {
        return $this->tumu->max('son_iceaktarim_at')?->diffForHumans();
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

                return [
                    'anahtar' => $anahtar,
                    'ad' => $grup->first()->kisi_ad,
                    'sertifika' => $grup->first()->sertifika_tipi,
                    'toplam' => $grup->count(),
                    'aktif' => $aktifler->count(),
                    'firmalar' => $aktifler->pluck('hizmet_alan_unvan')->filter()->unique()->values(),
                    'sureler' => $aktifler->countBy('calisma_suresi')->filter(fn ($v, $k) => filled($k)),
                    'onay_bekleyen' => $grup->filter->onayBekliyorMu()->count(),
                    'suresi_gecmis' => $aktifler->filter->suresiGecmisMi()->count(),
                    'suresi_yaklasan' => $aktifler->filter(fn ($s) => $s->suresiYaklasiyorMu($this->yaklasanGun) && ! $s->suresiGecmisMi())->count(),
                    'en_yakin_bitis' => $aktifler->pluck('bitis_tarihi')->filter()->sort()->first(),
                ];
            })
            ->sortByDesc(fn ($k) => $k['suresi_gecmis'] * 1000 + $k['suresi_yaklasan'] * 100 + $k['onay_bekleyen'])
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
                        ->options(fn () => Firma::query()->orderBy('unvan')->pluck('unvan', 'id')->all())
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
                    $firma = filled($data['firma_id'] ?? null) ? Firma::query()->find((int) $data['firma_id']) : null;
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
