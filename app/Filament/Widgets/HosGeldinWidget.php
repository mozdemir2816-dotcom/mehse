<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\AcilDurumKrokisi;
use App\Filament\Pages\HizliSahaBulgusu;
use App\Filament\Pages\IsverenTebligleri;
use App\Filament\Pages\KontrolMerkezi;
use App\Filament\Pages\QrBildirimNoktalari;
use App\Filament\Pages\RiskSihirbazi;
use App\Filament\Pages\SahaDenetimi;
use App\Filament\Resources\Firmas\FirmaResource;
use App\Models\Calisan;
use App\Models\Firma;
use App\Models\RamakKalaBildirimi;
use App\Models\SahaBulgusu;
use App\Models\Teblig;
use App\Models\User;
use App\Support\GorevDurumu;
use App\Support\PortfoyKarne;
use Filament\Facades\Filament;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\Schema;

/**
 * Ana sayfa kokpiti (02.11.2026): tek şeritte selamlama + unvan rozeti + hızlı işlemler + evrak uyumu
 * halkası; altında tek satır 4 kart — Aktif Portföy, İSG-KATİP kapasitesi, Sözleşme durumu, Kritik Görevler (DÖF / Saha).
 * Eski ayrık Portföy Özeti (3 kutu) ve görev panosundaki kapasite kartı / açıklama satırı buraya taşındı.
 */
class HosGeldinWidget extends Widget
{
    protected static ?int $sort = -10;

    protected string $view = 'filament.widgets.hos-geldin-widget';

    protected int|string|array $columnSpan = 'full';

    /** Sayfanın en üstü: tembel yükleme yok — açılışta boş şerit / titreme olmasın. */
    protected static bool $isLazy = false;

    public static function canView(): bool
    {
        $u = Filament::auth()->user();

        return $u instanceof User && $u->aktif && ! $u->hekimMi();
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        /** @var User $kullanici */
        $kullanici = Filament::auth()->user();
        $saat = (int) now()->format('G');

        $ozet = PortfoyKarne::ozet($kullanici->id);
        // [O6 · 10.12.2026] Sahibi olunan + atanan (kullanici_firmalar) firmalar; atanan uzman panelde 0 görmesin.
        $aktifFirmalar = Firma::query()->whereIn('id', $kullanici->calismaFirmaIdleri())->where('aktif', true);
        $firmaIdleri = (clone $aktifFirmalar)->pluck('id')->all();
        $kritik = $this->kritikGorevler($kullanici);

        return [
            'selam' => match (true) {
                $saat < 6 => 'İyi geceler',
                $saat < 12 => 'Günaydın',
                $saat < 18 => 'İyi günler',
                default => 'İyi akşamlar',
            },
            'ad' => trim((string) $kullanici->name),
            'unvan' => config('isg.uzman_unvanlari.'.$kullanici->unvan),
            'tarih' => now()->locale('tr')->translatedFormat('j F Y, l'),
            'firma' => (int) $ozet['firma'],
            'uyum' => (int) $ozet['uyum_yuzde'],
            'eylemler' => [
                ['ad' => 'Firma Ekle', 'ikon' => 'heroicon-o-plus', 'url' => FirmaResource::getUrl('index', ['action' => 'create'])],
                ['ad' => 'Risk Sihirbazı', 'ikon' => 'heroicon-o-sparkles', 'url' => RiskSihirbazi::getUrl()],
                ['ad' => 'Saha Denetimi', 'ikon' => 'heroicon-o-clipboard-document-list', 'url' => SahaDenetimi::getUrl()],
                ['ad' => 'Acil Durum / Kroki', 'ikon' => 'heroicon-o-map', 'url' => AcilDurumKrokisi::getUrl()],
            ],
            'kontrolUrl' => KontrolMerkezi::getUrl(),
            'portfoy' => [
                'firma' => count($firmaIdleri),
                'calisan' => $firmaIdleri === [] ? 0 : Calisan::query()->whereIn('firma_id', $firmaIdleri)->where('aktif', true)->count(),
                'url' => FirmaResource::getUrl('index'),
            ],
            'sure' => GorevDurumu::sureOzeti($kullanici),
            'sozlesme' => [
                'geciken' => (clone $aktifFirmalar)->whereNotNull('sozlesme_bitis')->whereDate('sozlesme_bitis', '<', today())->count(),
                'yaklasan' => (clone $aktifFirmalar)->whereNotNull('sozlesme_bitis')->whereDate('sozlesme_bitis', '>=', today())
                    ->whereDate('sozlesme_bitis', '<=', today()->addDays(30))->count(),
                // O12 (23.11.2026): bitiş tarihi girilmemiş firma "Güncel" sayılmaz — bilinmiyor.
                'tarihsiz' => (clone $aktifFirmalar)->whereNull('sozlesme_bitis')->count(),
                'url' => FirmaResource::getUrl('index'),
            ],
            'kritik' => $kritik,
            // [M1] 3 Saniyelik Operasyonel Özet KPI Kartları (sıfır N+1, tek toplu firma filtresi).
            'hizliOzet' => $this->ucSaniyeOzet($firmaIdleri, $kritik),
        ];
    }

    /**
     * [M1] 3 Saniyelik Operasyonel Özet: Acil/Süresi Geçenler, Açık DÖF'ler,
     * İşveren Onayı Bekleyen Tebliğler, Yeni QR Ramak Kala Bildirimleri.
     *
     * @param  array<int, int>  $firmaIdleri
     * @param  array{geciken: int, yaklasan: int, moduller: array<string, int>, url: string}  $kritik
     * @return array<int, array{anahtar: string, etiket: string, deger: int, alt: string, ton: string, ikon: string, url: string}>
     */
    private function ucSaniyeOzet(array $firmaIdleri, array $kritik): array
    {
        $acikDof = 0;
        $gecikenDof = 0;
        $onayBekleyenDof = 0;
        $bekleyenTeblig = 0;
        $hayatiTeblig = 0;
        $yeniRamakKala = 0;
        $incelemedeRamakKala = 0;

        if ($firmaIdleri !== []) {
            if (Schema::hasTable('saha_bulgulari')) {
                $dofOzet = SahaBulgusu::query()
                    ->whereIn('firma_id', $firmaIdleri)
                    ->where('durum', '!=', 'kapandi')
                    ->selectRaw(
                        'COUNT(*) as acik, SUM(CASE WHEN termin IS NOT NULL AND termin < ? THEN 1 ELSE 0 END) as geciken, SUM(CASE WHEN durum = ? THEN 1 ELSE 0 END) as onay_bekleyen',
                        [today()->toDateString(), SahaBulgusu::STATUS_PENDING_APPROVAL],
                    )
                    ->first();
                $acikDof = (int) ($dofOzet->acik ?? 0);
                $gecikenDof = (int) ($dofOzet->geciken ?? 0);
                $onayBekleyenDof = (int) ($dofOzet->onay_bekleyen ?? 0);
            }

            if (Schema::hasTable('tebligler')) {
                $tebligOzet = Teblig::query()
                    ->whereIn('company_id', $firmaIdleri)
                    ->whereIn('status', ['SENT', 'VIEWED'])
                    ->selectRaw("COUNT(*) as bekleyen, SUM(CASE WHEN category = 'HAYATI_TEHLIKE' THEN 1 ELSE 0 END) as hayati")
                    ->first();
                $bekleyenTeblig = (int) ($tebligOzet->bekleyen ?? 0);
                $hayatiTeblig = (int) ($tebligOzet->hayati ?? 0);
            }

            if (Schema::hasTable('ramak_kala_bildirimleri')) {
                $rkOzet = RamakKalaBildirimi::query()
                    ->whereIn('company_id', $firmaIdleri)
                    ->whereIn('status', [RamakKalaBildirimi::STATUS_NEW, RamakKalaBildirimi::STATUS_IN_REVIEW])
                    ->selectRaw("SUM(CASE WHEN status = 'NEW' THEN 1 ELSE 0 END) as yeni, SUM(CASE WHEN status = 'IN_REVIEW' THEN 1 ELSE 0 END) as incelemede")
                    ->first();
                $yeniRamakKala = (int) ($rkOzet->yeni ?? 0);
                $incelemedeRamakKala = (int) ($rkOzet->incelemede ?? 0);
            }
        }

        return [
            [
                'anahtar' => 'acil_suresi_gecen',
                'etiket' => 'Acil / Süresi Geçenler',
                'deger' => (int) $kritik['geciken'],
                'alt' => $kritik['yaklasan'] > 0 ? $kritik['yaklasan'].' yaklaşan termin' : 'Güncel takip',
                'ton' => $kritik['geciken'] > 0 ? '#E11D48' : ($kritik['yaklasan'] > 0 ? '#D97706' : '#047857'),
                'ikon' => 'heroicon-o-bell-alert',
                'url' => KontrolMerkezi::getUrl(),
            ],
            [
                'anahtar' => 'acik_dof',
                'etiket' => "Açık DÖF'ler",
                'deger' => $acikDof,
                'alt' => $gecikenDof > 0 ? $gecikenDof.' termini geçmiş' : ($acikDof > 0 ? 'Terminler güncel' : 'Açık bulgu yok'),
                'rozet' => $onayBekleyenDof > 0 ? $onayBekleyenDof.' onay bekliyor' : null,
                'ton' => $gecikenDof > 0 ? '#E11D48' : ($onayBekleyenDof > 0 ? '#EA580C' : ($acikDof > 0 ? '#0369A1' : '#047857')),
                'ikon' => 'heroicon-o-wrench-screwdriver',
                'url' => $onayBekleyenDof > 0
                    ? HizliSahaBulgusu::getUrl(['sekme' => SahaBulgusu::STATUS_PENDING_APPROVAL])
                    : HizliSahaBulgusu::getUrl(),
            ],
            [
                'anahtar' => 'bekleyen_teblig',
                'etiket' => 'Onay Bekleyen Tebliğler',
                'deger' => $bekleyenTeblig,
                'alt' => $hayatiTeblig > 0 ? $hayatiTeblig.' hayati tehlike' : ($bekleyenTeblig > 0 ? 'İşveren onayı bekleniyor' : 'Bekleyen tebliğ yok'),
                'ton' => $hayatiTeblig > 0 ? '#B91C1C' : ($bekleyenTeblig > 0 ? '#D97706' : '#047857'),
                'ikon' => 'heroicon-o-document-check',
                'url' => IsverenTebligleri::getUrl(),
            ],
            [
                'anahtar' => 'yeni_qr_ramak_kala',
                'etiket' => 'Yeni QR Ramak Kala',
                'deger' => $yeniRamakKala,
                'alt' => $incelemedeRamakKala > 0 ? $incelemedeRamakKala.' incelemede' : ($yeniRamakKala > 0 ? "DÖF'e dönüştürün" : 'Yeni bildirim yok'),
                'ton' => $yeniRamakKala > 0 ? '#EA580C' : '#047857',
                'ikon' => 'heroicon-o-qr-code',
                'url' => QrBildirimNoktalari::getUrl(),
            ],
        ];
    }

    /**
     * Görev panosuyla birebir aynı liste (GorevDurumu::gorevlerOnbellekli): günü geçen ve yaklaşan görev
     * sayıları + günü geçenlerin modül dağılımı. 02.11.2026: kart açık DÖF maddesi (9), pano firma
     * başına görev (2) sayıyordu.
     *
     * @return array{geciken: int, yaklasan: int, moduller: array<string, int>, url: string}
     */
    private function kritikGorevler(User $kullanici): array
    {
        $gorevler = GorevDurumu::gorevlerOnbellekli($kullanici);
        $ozet = GorevDurumu::ozet($gorevler);

        return [
            'geciken' => $ozet['gecikmis'],
            'yaklasan' => $ozet['yaklasan'],
            'moduller' => $gorevler->where('durum', 'gecikmis')->countBy('modul')->sortDesc()->all(),
            'url' => '#gorev-panosu',
        ];
    }
}
