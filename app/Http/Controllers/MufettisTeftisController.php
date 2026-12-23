<?php

namespace App\Http\Controllers;

use App\Models\AcilDurumPlani;
use App\Models\CalisanTemsilcisiSecimi;
use App\Models\DofRaporu;
use App\Models\EgitimKatilim;
use App\Models\IsKazasiRaporu;
use App\Models\KkdZimmet;
use App\Models\OnayliDefterNushasi;
use App\Models\OrtamOlcumu;
use App\Models\SahaBulgusu;
use App\Models\TatbikatTutanagi;
use App\Models\Teblig;
use App\Models\TeftisPaylasimi;
use App\Models\YillikPlan;
use App\Support\FirmaEvrakZipUretici;
use App\Support\GercekIp;
use App\Support\PortfoyKarne;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

/**
 * Çalışma Bakanlığı Müfettişi / Denetçi için süreli, salt-okunur ve erişim loglu teftiş ekranı (C21).
 * KVKK m.6 & 6331 m.15/5 gereği özel nitelikli tıbbi veriler kesinlikle açılmaz.
 */
class MufettisTeftisController extends Controller
{
    public function goster(string $token, Request $request): Response
    {
        $paylasim = $this->gecerliPaylasim($token);

        if (! $paylasim) {
            return response()->view('mufettis-teftis', [
                'paylasim' => TeftisPaylasimi::where('token', $token)->first(),
                'gecerli' => false,
            ], 403);
        }

        $this->erisimLogla($paylasim, $request, 'goruntuleme');

        $firma = $paylasim->firma;
        $checklist = PortfoyKarne::firmaChecklistDetay($firma);

        // KVKK: sağlık/muayene/tahlil arşiv dosyaları müfettiş özetinde de filtrelenir
        $arsivler = $firma->arsivDosyalari()
            ->where('aktif', true)
            ->latest('id')
            ->limit(40)
            ->get()
            ->reject(function ($a): bool {
                $kat = mb_strtolower((string) $a->kategori, 'UTF-8');

                return str_contains($kat, 'saglik') || str_contains($kat, 'muayene') || str_contains($kat, 'tahlil') || str_contains($kat, 'ek2');
            })
            ->take(25)
            ->values();

        $egitimler = $firma->egitimKatilimlari()->latest('id')->limit(10)->get()->map(function (EgitimKatilim $eg): array {
            $toplamDk = 0;
            foreach ((array) ($eg->konu_secimleri ?? []) as $grup) {
                if (is_array($grup)) {
                    foreach ($grup as $kalem) {
                        if (is_array($kalem) && isset($kalem['dakika'])) {
                            $toplamDk += (int) $kalem['dakika'];
                        }
                    }
                }
            }
            $sure = $toplamDk > 0
                ? round($toplamDk / 60, 1).' saat'
                : ($eg->sure_gun ? ($eg->sure_gun * 8).' saat ('.$eg->sure_gun.' gün)' : '—');

            return [
                'kayit' => $eg,
                'baslik' => method_exists($eg, 'basliklarEtiketi') ? ($eg->basliklarEtiketi() ?: 'Temel İSG Eğitimi') : 'Temel İSG Eğitimi',
                'tarih' => ($eg->belge_tarihi ?? $eg->created_at)?->format('d.m.Y') ?: '—',
                'sure' => $sure,
                'katilimci' => $eg->katilimciSayisi(),
            ];
        });

        $indirilebilirEvraklar = collect(FirmaEvrakZipUretici::liste($firma))
            ->reject(function (array $e): bool {
                [$sinif] = explode(':', $e['anahtar'], 2);

                return in_array($sinif, FirmaEvrakZipUretici::SAGLIK_SINIFLARI, true);
            })
            ->take(30)
            ->values()
            ->all();

        $ortamSonucEtiketleri = (array) config('isg.ortam_olcum.sonuclar', []);
        $ortamOlcumleri = Schema::hasTable('ortam_olcumleri')
            ? OrtamOlcumu::where('firma_id', $firma->id)
                ->latest('updated_at')
                ->latest('id')
                ->get()
                ->flatMap(fn (OrtamOlcumu $kayit) => collect((array) ($kayit->olcumler ?? []))->map(function (array $satir) use ($ortamSonucEtiketleri): array {
                    $sonuc = (string) ($satir['sonuc'] ?? 'bekliyor');
                    $tarihHam = $satir['olcum_tarihi'] ?? null;
                    $tarihCarbon = filled($tarihHam) ? \Illuminate\Support\Carbon::parse($tarihHam) : null;

                    return [
                        'parametre' => (string) ($satir['parametre'] ?? 'Ortam Ölçümü'),
                        'bolum' => (string) ($satir['bolge'] ?? ($satir['bolum'] ?? '—')),
                        'olcum_tarihi' => $tarihCarbon?->format('d.m.Y') ?: '—',
                        'sira_tarih' => $tarihCarbon?->timestamp ?? 0,
                        'sonuc' => $sonuc,
                        'sonuc_etiketi' => (string) ($ortamSonucEtiketleri[$sonuc] ?? ucfirst($sonuc)),
                    ];
                }))
                ->sortByDesc('sira_tarih')
                ->take(15)
                ->values()
            : collect();

        return response()->view('mufettis-teftis', [
            'paylasim' => $paylasim,
            'gecerli' => true,
            'firma' => $firma,
            'checklist' => $checklist,
            'riskler' => $firma->riskDegerlendirmeleri()
                ->where('durum', '!=', 'arsiv')
                ->where(fn ($w) => $w->where('durum', 'yayinlandi')->orWhereNotNull('kilitli_at'))
                ->latest('id')
                ->limit(5)
                ->get(),
            'egitimler' => $egitimler,
            'ekipmanlar' => $firma->isEkipmanlari()->orderBy('ekipman_adi')->limit(30)->get(),
            'kurullar' => $firma->kurulToplantilari()->latest('tarih')->latest('id')->limit(6)->get(),
            'arsivler' => $arsivler,
            'adepler' => Schema::hasTable('acil_durum_planlari') ? AcilDurumPlani::where('firma_id', $firma->id)->latest('id')->limit(3)->get() : collect(),
            'tatbikatlar' => Schema::hasTable('tatbikat_tutanaklari') ? TatbikatTutanagi::where('firma_id', $firma->id)->latest('tatbikat_tarihi')->latest('id')->limit(5)->get() : collect(),
            'yillikPlanlar' => Schema::hasTable('yillik_planlar') ? YillikPlan::where('firma_id', $firma->id)->latest('yil')->latest('id')->limit(6)->get() : collect(),
            'temsilciSecim' => Schema::hasTable('calisan_temsilcisi_secimleri') ? CalisanTemsilcisiSecimi::where('firma_id', $firma->id)->latest('id')->first() : null,
            'ortamOlcumleri' => $ortamOlcumleri,
            'kkdSayisi' => Schema::hasTable('kkd_zimmetleri') ? KkdZimmet::where('firma_id', $firma->id)->where('durum', 'teslim_edildi')->count() : 0,
            'kazalar' => Schema::hasTable('is_kazasi_raporlari') ? IsKazasiRaporu::where('firma_id', $firma->id)->latest('kaza_tarihi')->latest('id')->limit(10)->get() : collect(),
            'acikDofSayisi' => Schema::hasTable('saha_bulgulari') ? SahaBulgusu::where('firma_id', $firma->id)->where('durum', '!=', 'kapandi')->count() : 0,
            'kapaliDofSayisi' => Schema::hasTable('saha_bulgulari') ? SahaBulgusu::where('firma_id', $firma->id)->where('durum', 'kapandi')->count() : 0,
            'dofRaporlari' => Schema::hasTable('dof_raporlari') ? DofRaporu::where('firma_id', $firma->id)->latest('id')->limit(5)->get() : collect(),
            'onayliDefterler' => Schema::hasTable('onayli_defter_nushalari') ? OnayliDefterNushasi::where('firma_id', $firma->id)->latest('onay_tarihi')->latest('id')->limit(10)->get() : collect(),
            'tebligler' => Schema::hasTable('tebligler')
                ? Teblig::where('company_id', $firma->id)->whereIn('status', ['SENT', 'VIEWED', 'ACKNOWLEDGED', 'DISPUTED'])->where('category', '!=', 'SAGLIK_UYARI')->latest('sent_at')->limit(15)->get()
                : collect(),
            'indirilebilirEvraklar' => $indirilebilirEvraklar,
        ]);
    }

    public function denetimZip(string $token, Request $request): Response
    {
        $paylasim = $this->gecerliPaylasim($token);
        abort_unless($paylasim, 403);

        $this->erisimLogla($paylasim, $request, 'denetim_zip');

        return FirmaEvrakZipUretici::denetimDosyasiZip($paylasim->firma);
    }

    public function pdfIndir(string $token, string $anahtar, Request $request): Response
    {
        $paylasim = $this->gecerliPaylasim($token);
        abort_unless($paylasim, 403);

        $cozulen = base64_decode(strtr($anahtar, '-_', '+/'), true) ?: $anahtar;
        [$sinif] = explode(':', $cozulen, 2);
        abort_if(in_array($sinif, FirmaEvrakZipUretici::SAGLIK_SINIFLARI, true), 403);

        $yanit = FirmaEvrakZipUretici::pdf($paylasim->firma, $cozulen);
        abort_unless($yanit, 404);

        $this->erisimLogla($paylasim, $request, 'pdf:'.$cozulen);

        return $yanit;
    }

    private function gecerliPaylasim(string $token): ?TeftisPaylasimi
    {
        $paylasim = TeftisPaylasimi::query()
            ->with([
                'firma' => fn ($q) => $q->withoutGlobalScope('gorunurluk')->with(['igu', 'isyeriHekimi', 'dsp']),
                'user',
            ])
            ->where('token', $token)
            ->first();

        if (! $paylasim || ! $paylasim->gecerliMi() || ! $paylasim->firma || ! $paylasim->firma->aktif) {
            return null;
        }

        return $paylasim;
    }

    private function erisimLogla(TeftisPaylasimi $paylasim, Request $request, string $islem): void
    {
        $kayitlar = array_slice((array) ($paylasim->erisim_kayitlari ?? []), -29);
        $kayitlar[] = [
            'tarih' => now()->timezone('Europe/Istanbul')->format('d.m.Y H:i:s'),
            'ip' => GercekIp::al($request),
            'islem' => $islem,
            'ajan' => mb_substr((string) $request->userAgent(), 0, 120),
        ];

        $paylasim->forceFill([
            'erisim_sayisi' => $paylasim->erisim_sayisi + 1,
            'son_erisim_at' => now(),
            'erisim_kayitlari' => $kayitlar,
        ])->save();
    }
}
