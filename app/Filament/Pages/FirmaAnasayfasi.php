<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\SinirliErisim;
use App\Filament\Resources\Firmas\FirmaResource;
use App\Models\ErisimKaydi;
use App\Models\Firma;
use App\Support\FirmaEvrakZipUretici;
use App\Support\IsverenFirmaKarnesiUretici;
use App\Support\MevzuatYukumlulukMotoru;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Tek Firma Kokpiti — "Firma Anasayfası (Atölye)":
 * Firma başlığı, açılır firma modül menüsü, tek tık KVKK uyumlu Denetim Dosyası (ZIP + SHA-256),
 * 5 KPI kartı, 6 adımlı İlk Kurulum çubuğu, 14 kalem canlı Mevzuat Yükümlülükleri motoru,
 * İSG Göstergeleri ve 18 kartlık Çalışmaların Durumu panosu.
 */
class FirmaAnasayfasi extends Page
{
    use SinirliErisim;

    protected string $view = 'filament.pages.firma-anasayfasi';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-building-office-2';

    protected static string|UnitEnum|null $navigationGroup = 'Genel';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'firma-anasayfasi';

    protected static ?string $title = 'Firma Anasayfası (Atölye)';

    protected static ?string $navigationLabel = 'Firma Anasayfası';

    /** Firmaları görebilen tüm aktif kullanıcılar (İşyeri Hekimi dahil — salt okunur) Firma Anasayfasına erişebilir. */
    public static function canAccess(): bool
    {
        $kullanici = Filament::auth()->user();

        return $kullanici instanceof \App\Models\User
            && (bool) ($kullanici->aktif ?? true);
    }

    #[Url(as: 'firma')]
    public ?int $firmaId = null;

    public bool $menuAcik = false;

    public bool $gostergelerAcik = false;

    public bool $mevzuatAcik = true;

    public function mount(): void
    {
        if ($firmaId = request()->integer('firma') ?: \App\Support\KomutaFirma::baslangic($this->firmalar)) {
            $this->firmaId = $firmaId;
            \App\Support\KomutaFirma::sec($this->firmaId);
        }

        if ($this->firma) {
            ErisimKaydi::kaydet('firma_anasayfa', $this->firma, $this->firma->unvan, 'Firma Anasayfası (Atölye) görüntülendi');
        }
    }

    public function updatedFirmaId(): void
    {
        \App\Support\KomutaFirma::sec($this->firmaId);
        unset($this->firma, $this->veri, $this->firmaMenusu);

        if ($this->firma) {
            ErisimKaydi::kaydet('firma_anasayfa', $this->firma, $this->firma->unvan, 'Firma değiştirildi');
        }
    }

    #[Computed]
    public function firmalar(): array
    {
        return Firma::query()
            ->calismaPortfoyu()
            ->where('aktif', true)
            ->orderBy('unvan')
            ->secenekler()
            ->all();
    }

    #[Computed]
    public function firma(): ?Firma
    {
        return $this->firmaId
            ? Firma::query()->calismaPortfoyu()->with(['igu', 'isyeriHekimi', 'dsp'])->find($this->firmaId)
            : null;
    }

    #[Computed]
    public function veri(): ?array
    {
        return $this->firma ? MevzuatYukumlulukMotoru::hesapla($this->firma) : null;
    }

    /** Kategorize Firma Menüsü — tek firmadan kopmadan tüm MEHSE modüllerine geçiş. */
    #[Computed]
    public function firmaMenusu(): array
    {
        if (! $this->firma) {
            return [];
        }

        $fid = ['firma' => $this->firma->id];

        if (Filament::auth()->user()?->hekimMi()) {
            return [
                'Genel & Kurul' => [
                    ['ad' => 'Firma Listesi', 'url' => FirmaResource::getUrl('index')],
                    ['ad' => 'Çalışan Listesi', 'url' => \App\Filament\Resources\Calisans\CalisanResource::getUrl('index')],
                    ['ad' => 'İSG Kurulu', 'url' => KurulToplantisi::getUrl($fid)],
                    ['ad' => 'İSG-KATİP Sözleşmeleri', 'url' => IsgKatipSozlesmeleri::getUrl()],
                    ['ad' => 'İSG Profesyonelleri', 'url' => \App\Filament\Resources\IsgProfesyonelis\IsgProfesyoneliResource::getUrl('index')],
                    ['ad' => 'Dış Paydaş / Taşeron', 'url' => TaseronYonetimi::getUrl($fid)],
                ],
                'Sağlık & Olaylar' => [
                    ['ad' => 'Sağlık Gözetimi & Revir', 'url' => SaglikGozetimi::getUrl($fid)],
                    ['ad' => 'Muayene Formu (EK-2)', 'url' => MuayeneFormu::getUrl($fid)],
                    ['ad' => 'İşe Dönüş Belgesi', 'url' => IseDonusBelgesi::getUrl($fid)],
                    ['ad' => 'İş Kazası İnceleme & SGK', 'url' => IsKazasiRaporu::getUrl($fid)],
                    ['ad' => 'Kaza / Olay Kayıtları', 'url' => OlayKayitlari::getUrl($fid)],
                    ['ad' => 'İşveren Tebliğ Kutusu', 'url' => IsverenTebligleri::getUrl($fid)],
                ],
            ];
        }

        return [
            'Genel Yönetim' => [
                ['ad' => 'Firma Bilgileri', 'url' => FirmaResource::getUrl('edit', ['record' => $this->firma])],
                ['ad' => 'Çalışan Listesi & Toplu Ekle', 'url' => FirmaCalisanlari::getUrl($fid)],
                ['ad' => 'Ekipman Listesi & Toplu Ekle', 'url' => FirmaEkipmanlari::getUrl($fid)],
                ['ad' => 'Dijital İSG Dosyası', 'url' => FirmaIsgDosyasi::getUrl($fid)],
                ['ad' => 'Firma Denetim & Operasyon', 'url' => FirmaDenetimOperasyon::getUrl($fid)],
                ['ad' => 'KVKK Erişim Defteri', 'url' => ErisimDefteri::getUrl($fid)],
            ],
            'Değerlendirme & Dokümanlar' => [
                ['ad' => 'Risk Değerlendirmesi', 'url' => RiskSihirbazi::getUrl($fid)],
                ['ad' => 'Yapı İşleri SGP', 'url' => SaglikGuvenlikPlani::getUrl($fid)],
                ['ad' => 'Maden İSG (SGD / ÖFK)', 'url' => MadenIsg::getUrl($fid)],
                ['ad' => 'Kimyasal Envanter (Katalog & GBF)', 'url' => FirmaKimyasallari::getUrl($fid)],
                ['ad' => 'Patlamadan Korunma (PKD)', 'url' => PkdSicili::getUrl($fid)],
                ['ad' => 'Yıllık Çalışma Planı', 'url' => YillikPlan\YillikCalismaPlani::getUrl($fid)],
                ['ad' => 'Yıllık Eğitim Planı', 'url' => YillikPlan\YillikEgitimPlani::getUrl($fid)],
                ['ad' => 'Yıllık Değerlendirme Raporu', 'url' => YillikPlan\YillikDegerlendirmeRaporu::getUrl($fid)],
            ],
            'Acil Durum' => [
                ['ad' => 'Acil Durum Planı (ADEP)', 'url' => AcilDurumPlani::getUrl($fid)],
                ['ad' => 'Acil Durum Krokisi', 'url' => AcilDurumKrokisi::getUrl($fid)],
                ['ad' => 'Acil Durum Ekipleri', 'url' => AcilDurumEkipleri::getUrl($fid)],
                ['ad' => 'Sivil Savunma Planı (7126)', 'url' => SivilSavunmaPlani::getUrl($fid)],
                ['ad' => 'Tatbikat Tutanağı', 'url' => TatbikatTutanagi::getUrl($fid)],
                ['ad' => 'Yangın Güvenliği', 'url' => YanginGuvenligi::getUrl($fid)],
            ],
            'Kayıt & Takip' => [
                ['ad' => 'Eğitim Katılım & 3\'lü Paket', 'url' => EgitimKatilim::getUrl($fid)],
                ['ad' => 'İşbaşı Eğitimi', 'url' => IsbasiEgitim::getUrl($fid)],
                ['ad' => 'Sağlık Gözetimi & Revir', 'url' => SaglikGozetimi::getUrl($fid)],
                ['ad' => 'Muayene Formu (EK-2)', 'url' => MuayeneFormu::getUrl($fid)],
                ['ad' => 'İş Kazası İnceleme & SGK', 'url' => IsKazasiRaporu::getUrl($fid)],
                ['ad' => 'DÖF & Saha Bulguları', 'url' => DofOlustur::getUrl($fid)],
                ['ad' => 'Periyodik Kontroller', 'url' => PeriyodikKontrol::getUrl($fid)],
                ['ad' => 'İSG Kurulu', 'url' => KurulToplantisi::getUrl($fid)],
                ['ad' => 'Çalışma İzinleri (PTW)', 'url' => IsIzinFormu::getUrl($fid)],
                ['ad' => 'Ortam Ölçümleri', 'url' => OrtamOlcumleri::getUrl($fid)],
                ['ad' => 'KKD Zimmet & Stok', 'url' => KkdTakip::getUrl($fid)],
                ['ad' => 'Alt İşverenler / Taşeron', 'url' => TaseronYonetimi::getUrl($fid)],
                ['ad' => 'Görevlendirme Yazıları', 'url' => AtamaYazilari::getUrl($fid)],
                ['ad' => 'Çalışan Temsilcisi Seçimi', 'url' => CalisanTemsilcisiSecimi::getUrl($fid)],
                ['ad' => 'Ceza & İPC Tebliği (37 Fıkra)', 'url' => CezaTeblig::getUrl($fid)],
            ],
        ];
    }

    public function denetimDosyasiIndir()
    {
        if (! $this->firma) {
            Notification::make()->title('Önce bir firma seçin')->warning()->send();

            return null;
        }

        // Çok belgeli firmalarda HTTP timeout önlemi: 25+ belge varsa kuyruğa (FirmaEvrakPaketiHazirlaJob) at.
        if (count(FirmaEvrakZipUretici::liste($this->firma)) >= 25 && Filament::auth()->id()) {
            \App\Jobs\FirmaEvrakPaketiHazirlaJob::dispatch(
                $this->firma->id,
                (int) Filament::auth()->id(),
                [],
                true,
            );

            Notification::make()
                ->title('Denetim Dosyası (ZIP) arka planda hazırlanıyor')
                ->body('Çok sayıda belge bulunduğundan paket kuyruğa alındı; hazır olduğunda Bildirim Merkezi üzerinden 24 saat geçerli indirme bağlantısı iletilecektir.')
                ->info()
                ->send();

            return null;
        }

        return FirmaEvrakZipUretici::denetimDosyasiZip($this->firma);
    }

    public function isverenKarnesiIndir()
    {
        if (! $this->firma) {
            return null;
        }

        ErisimKaydi::kaydet('isveren_karnesi', $this->firma, $this->firma->unvan, 'İşveren Uyum Karnesi (PDF)');

        return IsverenFirmaKarnesiUretici::pdf($this->firma);
    }
}
