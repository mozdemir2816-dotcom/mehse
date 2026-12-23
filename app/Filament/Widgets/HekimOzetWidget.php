<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\IsverenTebligleri;
use App\Filament\Pages\MeslekHastaligiBildirimi;
use App\Filament\Pages\MuayeneFormu;
use App\Filament\Pages\SaglikGozetimi;
use App\Filament\Resources\Calisans\CalisanResource;
use App\Models\Calisan;
use App\Models\Firma;
use App\Models\MuayeneFormu as MuayeneFormuModel;
use App\Models\SaglikGozetimi as SaglikGozetimiModel;
use App\Models\Teblig;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Widgets\Widget;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

/**
 * İşyeri Hekimi Dashboard Özeti — yalnızca hekime atanan firmaların
 * yaklaşan ve süresi geçen periyodik muayeneleri, sağlık tebliğleri ve hızlı sağlık kısayolları.
 */
class HekimOzetWidget extends Widget
{
    protected static ?int $sort = -10;

    protected string $view = 'filament.widgets.hekim-ozet-widget';

    protected int|string|array $columnSpan = 'full';

    protected static bool $isLazy = false;

    public static function canView(): bool
    {
        $u = Filament::auth()->user();

        return $u instanceof User && $u->aktif && $u->hekimMi();
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        /** @var User $hekim */
        $hekim = Filament::auth()->user();
        $firmalar = Firma::query()->where('aktif', true)->orderBy('unvan')->get(['id', 'unvan']);
        $firmaMap = $firmalar->pluck('unvan', 'id')->all();
        $firmaIdleri = $firmalar->pluck('id')->all();

        $bugun = Carbon::today();
        $kalemler = collect();

        if ($firmaIdleri !== []) {
            $pasifler = \App\Support\PasifCalisanlar::icin($firmaIdleri);

            MuayeneFormuModel::query()
                ->whereIn('firma_id', $firmaIdleri)
                ->whereNotNull('onerilen_kontrol_tarihi')
                ->orderBy('onerilen_kontrol_tarihi')
                ->get(['id', 'firma_id', 'calisan_id', 'calisan_ad_soyad', 'muayene_turu', 'muayene_tarihi', 'onerilen_kontrol_tarihi', 'sonuc_kanaati'])
                ->reject(fn (MuayeneFormuModel $m) => $pasifler->mi($m->firma_id, $m->calisan_id, $m->calisan_ad_soyad))
                ->each(function (MuayeneFormuModel $m) use ($bugun, $firmaMap, $kalemler): void {
                    $sonraki = Carbon::parse($m->onerilen_kontrol_tarihi)->startOfDay();
                    $kalan = (int) $bugun->diffInDays($sonraki, false);
                    if ($kalan <= 30) {
                        $kalemler->push([
                            'firma_id' => (int) $m->firma_id,
                            'firma' => (string) ($firmaMap[$m->firma_id] ?? 'Firma'),
                            'calisan_id' => $m->calisan_id,
                            'ad_soyad' => (string) ($m->calisan_ad_soyad ?: 'Çalışan'),
                            'tur' => $m->muayene_turu === 'ise_giris' ? 'İşe Giriş' : 'Periyodik Muayene',
                            'sonraki' => $sonraki->format('d.m.Y'),
                            'kalan_gun' => $kalan,
                            'durum' => $kalan < 0 ? 'gecmis' : 'yaklasan',
                        ]);
                    }
                });

            SaglikGozetimiModel::query()
                ->whereIn('firma_id', $firmaIdleri)
                ->get(['firma_id', 'satirlar'])
                ->each(function (SaglikGozetimiModel $g) use ($bugun, $firmaMap, $kalemler, $pasifler): void {
                    foreach ($pasifler->suz($g->satirlar ?? [], (int) $g->firma_id) as $s) {
                        if (! is_array($s) || empty($s['sonraki_tarih'])) {
                            continue;
                        }
                        $sonraki = Carbon::parse((string) $s['sonraki_tarih'])->startOfDay();
                        $kalan = (int) $bugun->diffInDays($sonraki, false);
                        if ($kalan <= 30) {
                            $kalemler->push([
                                'firma_id' => (int) $g->firma_id,
                                'firma' => (string) ($firmaMap[$g->firma_id] ?? 'Firma'),
                                'calisan_id' => $s['calisan_id'] ?? null,
                                'ad_soyad' => (string) ($s['calisan_adi'] ?: 'Çalışan'),
                                'tur' => 'Sağlık Gözetimi',
                                'sonraki' => $sonraki->format('d.m.Y'),
                                'kalan_gun' => $kalan,
                                'durum' => $kalan < 0 ? 'gecmis' : 'yaklasan',
                            ]);
                        }
                    }
                });
        }

        $sirali = $kalemler->sortBy('kalan_gun')->values();
        $gecmis = $sirali->where('durum', 'gecmis')->count();
        $yaklasan = $sirali->where('durum', 'yaklasan')->count();
        $calisanSayisi = $firmaIdleri === [] ? 0 : Calisan::query()->whereIn('firma_id', $firmaIdleri)->where('aktif', true)->count();
        $bekleyenTeblig = ($firmaIdleri !== [] && Schema::hasTable('tebligler'))
            ? Teblig::query()
                ->whereIn('company_id', $firmaIdleri)
                ->whereIn('category', Teblig::HEKIM_KATEGORILERI)
                ->whereIn('status', ['SENT', 'VIEWED'])
                ->count()
            : 0;

        return [
            'hekimAdi' => $hekim->name,
            'tarih' => now()->locale('tr')->translatedFormat('j F Y, l'),
            'firmaSayisi' => count($firmaIdleri),
            'calisanSayisi' => $calisanSayisi,
            'gecmisSayisi' => $gecmis,
            'yaklasanSayisi' => $yaklasan,
            'bekleyenTeblig' => $bekleyenTeblig,
            'kalemler' => $sirali->take(25),
            'linkler' => [
                'muayene' => MuayeneFormu::getUrl(),
                'gozetim' => SaglikGozetimi::getUrl(),
                'calisan' => CalisanResource::getUrl('index'),
                'meslek' => MeslekHastaligiBildirimi::getUrl(),
                'teblig' => IsverenTebligleri::getUrl(),
            ],
        ];
    }
}
