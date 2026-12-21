<?php

namespace App\Support;

use App\Models\AcilDurumPlani;
use App\Models\AcilEkip;
use App\Models\AtamaYazisi;
use App\Models\Calisan;
use App\Models\CalisanTemsilcisiSecimi;
use App\Models\EgitimKatilim;
use App\Models\EgitimKaydi;
use App\Models\Firma;
use App\Models\IsbasiEgitimTutanagi;
use App\Models\IsEkipmani;
use App\Models\IseDonusBelgesi;
use App\Models\IsIzinFormu;
use App\Models\IsKazasiRaporu;
use App\Models\KurulToplantisi;
use App\Models\MuayeneFormu;
use App\Models\OlayKaydi;
use App\Models\OnayliDefterNushasi;
use App\Models\RiskDegerlendirmesi;
use App\Models\RiskMaddesi;
use App\Models\RiskSablonu;
use App\Models\SahaDenetimi;
use App\Models\TatbikatTutanagi;
use App\Models\TespitOneriDefteri;
use App\Models\YillikPlan;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Kontrol Merkezi "Firma / Çalışan Asistanı" hesapları — isgpratik 135-136.jpg.
 * Portföy genelinde 12 yasal kriterin firma bazlı tamamlanma oranı ve çalışan
 * eksikleri. Modülü olmayan kriterler 0/N döner (`hazir=false`).
 */
class PortfoyKarne
{
    /** Kısa süreli portföy önbellek süresi (saniye). Testlerde atlanır. */
    private const ONBELLEK_SURESI = 60;

    /**
     * 10.12.2026 (O6 devamı): portföy = sahibi olunan + atanan firmalar (User::calismaFirmaIdleri).
     * Önceden yalnız firmalar.user_id sayılıyordu; atanan uzmanın karnesi boş çıkıyordu.
     */
    private static function firmaSorgusu(int $userId): \Illuminate\Database\Eloquent\Builder
    {
        $kullanici = \App\Models\User::find($userId);

        return Firma::query()->whereIn('id', $kullanici ? $kullanici->calismaFirmaIdleri() : []);
    }

    /** Kullanıcının portföy karne önbelleğini temizler. */
    public static function onbellegiTemizle(?int $userId, ?int $firmaId = null): void
    {
        if (! $userId) {
            return;
        }

        Cache::forget("portfoy_karne:ozet:{$userId}:all");
        Cache::forget("portfoy_karne:kriterler:{$userId}:all");
        Cache::forget("portfoy_karne:matris:{$userId}");
        if ($firmaId) {
            Cache::forget("portfoy_karne:ozet:{$userId}:{$firmaId}");
            Cache::forget("portfoy_karne:kriterler:{$userId}:{$firmaId}");
        }
    }

    /** Üretim ortamında 60 sn önbellekli, testlerde doğrudan taze hesaplama. */
    private static function onbellekli(string $anahtar, \Closure $hesapla): mixed
    {
        if (app()->runningUnitTests()) {
            return $hesapla();
        }

        return Cache::remember($anahtar, self::ONBELLEK_SURESI, $hesapla);
    }

    /**
     * N+1 önleyici toplu veri yükleyici: tüm aktif firmaların 20+ kriter kanıtını
     * firma başına 25 sorgu yerine sabit ~20 toplu `whereIn` sorgusuyla belleğe alır.
     *
     * @param  \Illuminate\Support\Collection<int, Firma>  $firmalar
     * @return array<string, mixed>
     */
    private static function topluVeriYukle(Collection $firmalar): array
    {
        $ids = $firmalar->pluck('id')->all();
        if ($ids === []) {
            return [];
        }

        $periyodikDisi = EkipmanKatalogu::periyodikOlmayanKategoriler();

        return [
            'risk' => RiskDegerlendirmesi::query()->whereIn('firma_id', $ids)->get(['firma_id', 'rapor_tarihi', 'gecerlilik_tarihi'])->groupBy('firma_id'),
            'adep' => AcilDurumPlani::query()->whereIn('firma_id', $ids)->get(['firma_id', 'konular', 'rapor_tarihi', 'gecerlilik_tarihi', 'ekipler'])->keyBy('firma_id'),
            'acil_ekip_var' => AcilEkip::query()->whereIn('firma_id', $ids)->whereHas('uyeler')->distinct()->pluck('firma_id')->flip()->all(),
            'atamalar' => AtamaYazisi::query()->whereIn('firma_id', $ids)
                ->whereIn('rol_anahtari', ['sondurme_ekibi', 'kurtarma_ekibi', 'koruma_ekibi', 'ilkyardim_ekibi', 'calisan_temsilcisi'])
                ->get(['firma_id', 'rol_anahtari', 'tarih'])->groupBy('firma_id'),
            'tatbikat' => TatbikatTutanagi::query()->whereIn('firma_id', $ids)->whereIn('durum', TatbikatTutanagi::YAPILMIS)->get(['firma_id', 'tatbikat_tarihi'])->groupBy('firma_id'),
            'kurul' => KurulToplantisi::query()->whereIn('firma_id', $ids)->where('durum', 'tamamlandi')->get(['firma_id', 'tarih'])->groupBy('firma_id'),
            'is_izin_var' => IsIzinFormu::query()->whereIn('firma_id', $ids)->distinct()->pluck('firma_id')->flip()->all(),
            'saha_denetim_var' => SahaDenetimi::query()->whereIn('firma_id', $ids)->distinct()->pluck('firma_id')->flip()->all(),
            'is_kazasi' => IsKazasiRaporu::query()->whereIn('firma_id', $ids)->get(['firma_id', 'kaza_tarihi'])->groupBy('firma_id'),
            'olay' => OlayKaydi::query()->whereIn('firma_id', $ids)->get(['firma_id', 'olay_tipi', 'olay_tarihi'])->groupBy('firma_id'),
            'muayene_var' => MuayeneFormu::query()->whereIn('firma_id', $ids)->distinct()->pluck('firma_id')->flip()->all(),
            'temsilci_secimi' => CalisanTemsilcisiSecimi::query()->whereIn('firma_id', $ids)->get()->keyBy('firma_id'),
            'tespit_oneri' => TespitOneriDefteri::query()->whereIn('firma_id', $ids)->get(['firma_id', 'maddeler'])->keyBy('firma_id'),
            'onayli_defter_son' => OnayliDefterNushasi::query()->whereIn('firma_id', $ids)->whereNotNull('onay_tarihi')
                ->selectRaw('firma_id, MAX(onay_tarihi) as son_tarih')->groupBy('firma_id')->pluck('son_tarih', 'firma_id')->all(),
            'ekipman' => IsEkipmani::query()->whereIn('firma_id', $ids)->whereNotIn('kategori', $periyodikDisi)
                ->get(['firma_id', 'aktif', 'son_muayene_tarihi', 'sonuc'])->groupBy('firma_id'),
            'yillik_plan' => YillikPlan::query()->whereIn('firma_id', $ids)->get(['firma_id', 'yil', 'faaliyetler', 'egitimler', 'degerlendirmeler'])->groupBy('firma_id'),
            'egitim_katilim' => EgitimKatilim::query()->whereIn('firma_id', $ids)->get(['firma_id', 'belge_tarihi'])->groupBy('firma_id'),
            'egitim_kaydi' => EgitimKaydi::query()
                ->join('calisanlar', 'calisanlar.id', '=', 'egitim_kayitlari.calisan_id')
                ->whereIn('calisanlar.firma_id', $ids)
                ->where('egitim_kayitlari.tur', 'is_sagligi_guvenligi_egitimi')
                ->get(['calisanlar.firma_id as firma_id', 'egitim_kayitlari.tarih'])
                ->groupBy('firma_id'),
            'ise_donus' => IseDonusBelgesi::query()->whereIn('firma_id', $ids)->get(['firma_id', 'ise_donus_tarihi', 'kontrol_muayene_tarihi', 'belge_tarihi', 'created_at'])->groupBy('firma_id'),
            'isbasi' => IsbasiEgitimTutanagi::query()->whereIn('firma_id', $ids)->get(['firma_id', 'egitim_tarihi', 'belge_tarihi', 'created_at'])->groupBy('firma_id'),
        ];
    }

    /** Toplu bellekteki veriden firmanın son iş kazası tarihini okur (0 ek SQL sorgu). */
    private static function topluSonKazaTarihi(int $firmaId, array $veri): ?Carbon
    {
        $kazalar = $veri['is_kazasi']->get($firmaId, collect());
        $olayKazalar = $veri['olay']->get($firmaId, collect())->where('olay_tipi', 'is_kazasi');

        if ($kazalar->isEmpty() && $olayKazalar->isEmpty()) {
            return null;
        }

        $tarihler = collect([
            $kazalar->max('kaza_tarihi'),
            $olayKazalar->max('olay_tarihi'),
        ])->filter();

        return $tarihler->isEmpty() ? Carbon::create(1900) : Carbon::parse($tarihler->max());
    }

    /** Toplu bellekteki veriden koşul kontrolü (0 ek SQL sorgu). */
    private static function topluKosulKarsilarMi(Firma $firma, ?string $kosul, ?string $anahtar, array $veri): bool
    {
        if ($anahtar === 'igu_atamasi' && $firma->igu_hizmeti_yok) {
            return false;
        }
        if ($anahtar === 'hekim_atamasi' && $firma->hekim_hizmeti_yok) {
            return false;
        }

        return match ($kosul) {
            'elli_calisan' => (int) $firma->calisan_sayisi >= 50,
            'ekipman_var' => $veri['ekipman']->get($firma->id, collect())->isNotEmpty(),
            'gecen_yil_atali' => ! $firma->sozlesme_baslangic || $firma->sozlesme_baslangic->year < now()->year,
            'kaza_var' => static::topluSonKazaTarihi($firma->id, $veri) !== null,
            default => true,
        };
    }

    /** Toplu bellekteki veriden kriter değerlendirmesi (`gercekModulVarMi` ile birebir özdeş, 0 ek SQL sorgu). */
    private static function topluModulVarMi(Firma $firma, string $anahtar, array $veri): ?bool
    {
        $fid = $firma->id;

        $gecerliKoleksiyon = fn (Collection $kayitlar, string $tarihAlani, ?int $ay, ?string $gecerlilikAlani = null): bool => $ay === null
            ? $kayitlar->isNotEmpty()
            : $kayitlar->contains(fn ($r) => static::tarihGecerliMi($r->{$tarihAlani}, $ay, $gecerlilikAlani ? $r->{$gecerlilikAlani} : null));

        $kazaSonrasi = function (Collection $kayitlar, array $tarihSutunlari) use ($fid, $veri): bool {
            $kaza = static::topluSonKazaTarihi($fid, $veri);
            if ($kaza === null) {
                return $kayitlar->isNotEmpty();
            }

            return $kayitlar->contains(function ($kayit) use ($kaza, $tarihSutunlari): bool {
                foreach ($tarihSutunlari as $sutun) {
                    if ($kayit->{$sutun}) {
                        return Carbon::parse($kayit->{$sutun})->startOfDay()->gte($kaza->copy()->startOfDay());
                    }
                }

                return Carbon::parse($kayit->created_at)->gte($kaza);
            });
        };

        return match ($anahtar) {
            'risk_degerlendirmesi' => $gecerliKoleksiyon(
                $veri['risk']->get($fid, collect()),
                'rapor_tarihi',
                ArsivKurali::ay('risk_degerlendirmesi', $firma),
                'gecerlilik_tarihi',
            ),
            'acil_durum_plani' => ($adep = $veri['adep']->get($fid)) !== null
                && filled($adep->konular)
                && static::tarihGecerliMi($adep->rapor_tarihi, ArsivKurali::ay('acil_durum_plani', $firma), $adep->gecerlilik_tarihi),
            'acil_durum_destek' => isset($veri['acil_ekip_var'][$fid])
                || collect($veri['adep']->get($fid)?->ekipler ?? [])
                    ->only(array_keys(config('isg.acil_durum.ekipler', [])))
                    ->flatten()->filter()->isNotEmpty()
                || $veri['atamalar']->get($fid, collect())
                    ->whereIn('rol_anahtari', ['sondurme_ekibi', 'kurtarma_ekibi', 'koruma_ekibi', 'ilkyardim_ekibi'])
                    ->isNotEmpty(),
            'acil_durum_tatbikat' => $gecerliKoleksiyon(
                $veri['tatbikat']->get($fid, collect()),
                'tatbikat_tarihi',
                ArsivKurali::ay('tatbikat', $firma) ?? 12,
            ),
            'isg_kurulu' => $gecerliKoleksiyon(
                $veri['kurul']->get($fid, collect()),
                'tarih',
                ArsivKurali::ay('kurul_tutanagi', $firma),
            ),
            'calisma_izin_formu' => isset($veri['is_izin_var'][$fid]),
            'saha_denetim_formu' => isset($veri['saha_denetim_var'][$fid]),
            'is_kazasi_bildirimi' => $veri['is_kazasi']->get($fid, collect())->isNotEmpty(),
            'olay_ramak_kala_kaydi' => $veri['olay']->get($fid, collect())->isNotEmpty(),
            'saglik_raporu' => isset($veri['muayene_var'][$fid]),
            'calisan_temsilcisi' => $veri['atamalar']->get($fid, collect())
                ->where('rol_anahtari', 'calisan_temsilcisi')
                ->contains(fn ($a) => $a->tarih === null || Carbon::parse($a->tarih)->startOfDay()->gte(now()->subYears(5)->startOfDay()))
                || (($secim = $veri['temsilci_secimi']->get($fid)) !== null
                    && ($secim->secilenAdaylar() !== [] || $secim->secilen_aday_index !== null)
                    && ! $secim->gecerlilikOzeti()['doldu']),
            'igu_atamasi' => $firma->igu_id !== null,
            'hekim_atamasi' => $firma->isyeri_hekimi_id !== null,
            'tespit_oneri' => filled($veri['tespit_oneri']->get($fid)?->maddeler),
            'onayli_defter_nushalari' => isset($veri['onayli_defter_son'][$fid])
                && Carbon::parse($veri['onayli_defter_son'][$fid])
                    ->addMonths((int) config('isg.onayli_defter.periyot_ay', 3))
                    ->gte(Carbon::today()),
            'periyodik_kontrol_raporu' => (function () use ($fid, $veri): bool {
                $aktif = $veri['ekipman']->get($fid, collect())->where('aktif', true);

                return $aktif->contains(fn ($e) => $e->son_muayene_tarihi !== null && $e->sonuc !== 'uygun_degil')
                    && ! $aktif->contains(fn ($e) => $e->sonuc === 'uygun_degil');
            })(),
            'yillik_calisma_plani' => (function () use ($fid, $veri): bool {
                $yil = ArsivKurali::beklenenYil('yillik_calisma_plani') ?? (int) now()->year;

                return $veri['yillik_plan']->get($fid, collect())->where('yil', $yil)->contains(
                    fn (YillikPlan $p) => collect($p->faaliyetler ?? [])
                        ->contains(fn (array $madde) => collect($madde['aylar'] ?? [])->contains(fn ($durum) => $durum !== 'bos'))
                );
            })(),
            'yillik_egitim_plani' => (function () use ($fid, $veri): bool {
                $yil = ArsivKurali::beklenenYil('yillik_egitim_plani') ?? (int) now()->year;

                return $veri['yillik_plan']->get($fid, collect())->where('yil', $yil)->contains(
                    fn (YillikPlan $p) => collect($p->egitimler ?? [])
                        ->contains(fn (array $madde) => collect($madde['aylar'] ?? [])->contains(fn ($durum) => $durum !== 'bos'))
                );
            })(),
            'yillik_degerlendirme' => $veri['yillik_plan']->get($fid, collect())->contains(
                fn (YillikPlan $p) => collect($p->degerlendirmeler ?? [])->contains(fn (array $d) => filled($d['tarih'] ?? null))
            ),
            'egitim_katilim_formu' => $gecerliKoleksiyon($veri['egitim_katilim']->get($fid, collect()), 'belge_tarihi', ArsivKurali::ay('egitim_katilim', $firma))
                || $gecerliKoleksiyon($veri['egitim_kaydi']->get($fid, collect()), 'tarih', ArsivKurali::ay('egitim_katilim', $firma)),
            'ise_donus_muayenesi' => $kazaSonrasi($veri['ise_donus']->get($fid, collect()), ['ise_donus_tarihi', 'kontrol_muayene_tarihi', 'belge_tarihi']),
            'kaza_sonrasi_isbasi_egitimi' => $kazaSonrasi($veri['isbasi']->get($fid, collect()), ['egitim_tarihi', 'belge_tarihi']),
            default => null,
        };
    }

    /** Verilen firma koleksiyonu + toplu bellekten kriter listesini üretir. */
    private static function kriterleriHesapla(Collection $firmalar, int $userId, array $veri): array
    {
        $toplam = $firmalar->count();

        return array_map(function (array $kriter) use ($firmalar, $toplam, $veri): array {
            $kapsam = $firmalar->filter(fn (Firma $f) => static::topluKosulKarsilarMi($f, $kriter['kosul'] ?? null, $kriter['anahtar'] ?? null, $veri));
            $kapsamSayi = $kapsam->count();

            $tamam = ($kriter['hazir'] && $kapsamSayi > 0)
                ? $kapsam->filter(fn (Firma $f) => static::topluModulVarMi($f, $kriter['anahtar'], $veri) === true)->count()
                : 0;

            return [
                'anahtar' => $kriter['anahtar'],
                'ad' => $kriter['ad'],
                'ikon' => $kriter['ikon'],
                'tamam' => $tamam,
                'toplam' => $kapsamSayi ?: $toplam,
                'kapsam' => $kapsamSayi,
                'yuzde' => $kapsamSayi > 0 ? (int) round($tamam / $kapsamSayi * 100) : 0,
                'hazir' => (bool) $kriter['hazir'],
                'takip' => $kriter['takip'],
            ];
        }, static::firmaTakipKriterleri($userId));
    }

    /** @return array<string, int|float> portföy (veya seçili firma) özeti */
    public static function ozet(int $userId, ?int $firmaId = null): array
    {
        return static::onbellekli("portfoy_karne:ozet:{$userId}:".($firmaId ?? 'all'), function () use ($userId, $firmaId): array {
            $firmalar = static::firmaSorgusu($userId)
                ->where('aktif', true)
                ->when($firmaId, fn ($q) => $q->whereKey($firmaId))
                ->get();
            $toplam = $firmalar->count();
            $veri = static::topluVeriYukle($firmalar);

            $riskOlan = $firmalar->filter(fn (Firma $f) => $veri['risk']->get($f->id, collect())->isNotEmpty())->count();

            $takipKriterleri = static::firmaTakipKriterleri($userId);
            $tamUyumlu = $firmalar->filter(function (Firma $f) use ($takipKriterleri, $veri): bool {
                foreach ($takipKriterleri as $kriter) {
                    if (! $kriter['hazir'] || $kriter['takip']) {
                        continue;
                    }
                    if (! static::topluKosulKarsilarMi($f, $kriter['kosul'] ?? null, $kriter['anahtar'] ?? null, $veri)) {
                        continue;
                    }
                    if (static::topluModulVarMi($f, $kriter['anahtar'], $veri) !== true) {
                        return false;
                    }
                }

                return true;
            })->count();

            $kriterler = static::kriterleriHesapla($firmalar, $userId, $veri);
            $hazirKriterler = array_filter($kriterler, fn ($k) => $k['hazir'] && ! $k['takip'] && $k['kapsam'] > 0);
            $uyumYuzde = $hazirKriterler
                ? round(array_sum(array_column($hazirKriterler, 'yuzde')) / count($hazirKriterler))
                : 0;

            $calisanEksikleri = static::calisanKaydiEksikFirmalar($firmalar);

            return [
                'firma' => $toplam,
                'calisan' => (int) Calisan::query()->whereIn('firma_id', $firmalar->modelKeys())
                    ->where('aktif', true)->whereNull('isten_cikis')->count(),
                'calisan_bildirilen' => (int) $firmalar->sum('calisan_sayisi'),
                'risk_olan' => $riskOlan,
                'evrak_eksigi' => $toplam - $tamUyumlu,
                'calisan_uyarili' => count($calisanEksikleri),
                'tam_uyumlu' => $tamUyumlu,
                'uyum_yuzde' => $uyumYuzde,
            ];
        });
    }

    /**
     * Çalışan kaydı eksik firmalar: kayıtlı aktif çalışan bildirilen sayıdan az, ya da
     * aktif çalışanlardan TC'si boş olan var (eğitim ve muayene takibi bu bilgilerle hesaplanır).
     *
     * @return array<int, array{id: int, unvan: string, kayitli: int, bildirilen: int, tc_bos: int, giris_bos: int}>
     */
    public static function calisanKaydiEksikFirmalar(\Illuminate\Database\Eloquent\Collection $firmalar): array
    {
        $sayim = Calisan::query()->whereIn('firma_id', $firmalar->modelKeys())
            ->where('aktif', true)->whereNull('isten_cikis')
            ->selectRaw("firma_id, COUNT(*) as kayitli, SUM(tc IS NULL OR tc = '') as tc_bos, SUM(ise_giris IS NULL) as giris_bos")
            ->groupBy('firma_id')->get()->keyBy('firma_id');

        return $firmalar->map(function (Firma $f) use ($sayim): ?array {
            $s = $sayim[$f->id] ?? null;
            $satir = [
                'id' => $f->id,
                'unvan' => (string) $f->unvan,
                'kayitli' => (int) ($s->kayitli ?? 0),
                'bildirilen' => (int) $f->calisan_sayisi,
                'tc_bos' => (int) ($s->tc_bos ?? 0),
                'giris_bos' => (int) ($s->giris_bos ?? 0),
            ];

            // İşe giriş tarihi boşluğu çok yaygın; tek başına uyarı sebebi sayılmaz, tabloda bilgi olarak görünür.
            return $satir['kayitli'] < $satir['bildirilen'] || $satir['tc_bos'] ? $satir : null;
        })->filter()->values()->all();
    }

    /**
     * 12 kriterin portföydeki tamamlanma oranı.
     *
     * @return array<int, array{anahtar:string, ad:string, ikon:string, tamam:int, toplam:int, yuzde:int, hazir:bool}>
     */
    public static function kriterler(int $userId, ?int $firmaId = null): array
    {
        return static::onbellekli("portfoy_karne:kriterler:{$userId}:".($firmaId ?? 'all'), function () use ($userId, $firmaId): array {
            $firmalar = static::firmaSorgusu($userId)
                ->where('aktif', true)
                ->when($firmaId, fn ($q) => $q->whereKey($firmaId))
                ->get();

            return static::kriterleriHesapla($firmalar, $userId, static::topluVeriYukle($firmalar));
        });
    }

    /**
     * UX2 (07.12.2026): Kontrol Merkezi "sistemde hazırlanan kayıt" sayar, Arşiv "yüklenmiş imzalı belge" sayar —
     * ikisi farklı şeyi ölçer. Aynı kriterin iki yüzünü yan yana göstermek için Arşiv karşılığı burada hesaplanır.
     *
     * @return array<string, array{tamam: int, kapsam: int}> kriter anahtarı => Arşiv'de yürürlükte imzalı belge olan / kapsamdaki firma
     */
    public static function arsivKarsiligi(int $userId, ?int $firmaId = null): array
    {
        // Kontrol Merkezi kriteri => Arşiv kategorisi (yalnız birebir karşılığı olanlar).
        $eslesme = [
            'risk_degerlendirmesi' => 'risk_degerlendirmesi',
            'yillik_calisma_plani' => 'yillik_calisma_plani',
            'yillik_egitim_plani' => 'yillik_egitim_plani',
            'acil_durum_plani' => 'acil_durum_plani',
            'egitim_katilim_formu' => 'egitim_katilim',
            'tespit_oneri' => 'tespit_oneri',
            'calisan_temsilcisi' => 'calisan_temsilcisi',
        ];

        $firmalar = static::firmaSorgusu($userId)->where('aktif', true)
            ->when($firmaId, fn ($q) => $q->whereKey($firmaId))
            ->get();
        if ($firmalar->isEmpty()) {
            return [];
        }

        $matris = ArsivKurali::matris($firmalar, \App\Models\ArsivDosya::query()->whereIn('firma_id', $firmalar->modelKeys())->get());
        $sonuc = [];
        foreach ($eslesme as $kriter => $kategori) {
            $kapsam = $firmalar->filter(fn (Firma $f) => ! in_array($matris[$f->id][$kategori]['durum'] ?? 'muaf', ['muaf', 'takipsiz'], true));
            $sonuc[$kriter] = [
                'kapsam' => $kapsam->count(),
                'tamam' => $kapsam->filter(fn (Firma $f) => in_array($matris[$f->id][$kategori]['durum'], ['tamam', 'yaklasan'], true))->count(),
            ];
        }

        return $sonuc;
    }

    public static function firmaKriterKarsilarMi(Firma $firma, string $anahtar): bool
    {
        return static::gercekModulVarMi($firma, $anahtar) === true;
    }

    /**
     * K2 (23.11.2026): süresi geçmemiş kayıt var mı? Açık "geçerlilik" sütunu doluysa o esas
     * alınır; yoksa tarih + $ay ay bugünden sonra olmalı. Tarihi boş kayıt geçerli sayılmaz
     * (ne zaman yapıldığı bilinmeyen belge güncel kabul edilemez). $ay null → süresiz, varlık yeter.
     *
     * @param  \Illuminate\Database\Eloquent\Builder|\Illuminate\Database\Eloquent\Relations\Relation  $sorgu
     */
    public static function gecerliKayitVarMi($sorgu, string $tarihAlani, ?int $ay, ?string $gecerlilikAlani = null): bool
    {
        if ($ay === null) {
            return (clone $sorgu)->exists();
        }

        $bugun = now()->startOfDay();
        $esik = $bugun->copy()->subMonthsNoOverflow($ay);

        return (clone $sorgu)
            ->where(function ($q) use ($tarihAlani, $gecerlilikAlani, $bugun, $esik): void {
                if ($gecerlilikAlani) {
                    $q->whereDate($gecerlilikAlani, '>=', $bugun)
                        ->orWhere(fn ($q2) => $q2->whereNull($gecerlilikAlani)->whereDate($tarihAlani, '>', $esik));
                } else {
                    $q->whereDate($tarihAlani, '>', $esik);
                }
            })
            ->exists();
    }

    /** Tek kayıt için aynı kural: geçerlilik tarihi doluysa o, değilse tarih + $ay ay. */
    public static function tarihGecerliMi($tarih, ?int $ay, $gecerlilik = null): bool
    {
        $bugun = now()->startOfDay();

        if ($gecerlilik) {
            return Carbon::parse($gecerlilik)->startOfDay()->gte($bugun);
        }
        if (! $tarih) {
            return false;
        }

        return $ay === null || Carbon::parse($tarih)->startOfDay()->gt($bugun->copy()->subMonthsNoOverflow($ay));
    }

    /**
     * Bir kriterin 'kosul' alanına göre firma kapsam/muafiyet kontrolü —
     * `kriterler()`, `firmaKriterMatrisi()`, `firmaChecklistDetay()`,
     * `firmaTamUyumluMu()` ve `eksikFirmalar()` aynı tanımı kullanır.
     * Şart yoksa (null) her firma kapsamdadır.
     */
    private static function kosulKarsilarMi(Firma $firma, ?string $kosul, ?string $anahtar = null): bool
    {
        // F4: "Bu hizmeti biz vermiyoruz" muafiyeti — sözleşme dışı hizmetler uyum puanını düşürmez.
        if ($anahtar === 'igu_atamasi' && $firma->igu_hizmeti_yok) {
            return false;
        }
        if ($anahtar === 'hekim_atamasi' && $firma->hekim_hizmeti_yok) {
            return false;
        }

        return match ($kosul) {
            'elli_calisan' => (int) $firma->calisan_sayisi >= 50,
            // Yalnız periyodik muayeneye tabi ekipman (atölye makineleri rapor gerektirmez).
            'ekipman_var' => $firma->isEkipmanlari()->whereNotIn('kategori', EkipmanKatalogu::periyodikOlmayanKategoriler())->exists(),
            // Yıllık değerlendirme yalnız firma geçen yıldan beri atalıysa beklenir;
            // sözleşme başlangıcı girilmemişse bilinmediği için kapsamda sayılır.
            'gecen_yil_atali' => ! $firma->sozlesme_baslangic || $firma->sozlesme_baslangic->year < now()->year,
            'kaza_var' => static::sonKazaTarihi($firma) !== null,
            default => true,
        };
    }

    /**
     * Kriter anahtarına karşılık gelen gerçek mehse modülünü kontrol eder — hem
     * `firmaKriterKarsilarMi()` hem `firmaKriterMatrisi()` bunu kullanır, böylece
     * "gerçek modül" tanımı tek yerde kalır. Modülü henüz kurulmamış (veya kasıtlı
     * olarak hep manuel kalan — ör. 'diger_evrak') kriterler için null döner;
     * çağıran o zaman manuel Evrak Kaydı'na bakar.
     */
    private static function gercekModulVarMi(Firma $firma, string $anahtar): ?bool
    {
        return match ($anahtar) {
            // K2 (23.11.2026): salt "kayıt var" değil, süresi geçmemiş kayıt aranır. Süreler
            // config/arsiv.php kurallarından (ArsivKurali::ay) — Arşiv ile aynı kaynak.
            // RA: gecerlilik_tarihi (rapor_tarihi + 2/4/6 yıl, model otomatik doldurur) bugünden sonra.
            'risk_degerlendirmesi' => static::gecerliKayitVarMi($firma->riskDegerlendirmeleri(), 'rapor_tarihi', ArsivKurali::ay('risk_degerlendirmesi', $firma), 'gecerlilik_tarihi'),
            // AcilDurumPlani::firmaIcin() ilk ziyarette otomatik bir taslak kaydı açar
            // (rapor_tarihi atanır) — bu yüzden salt "kayıt var" yeterli kanıt değil,
            // konular (acil durum sayfaları) gerçekten seçilmiş olmalı; ayrıca süresi (2/4/6 yıl) geçmemiş olmalı.
            'acil_durum_plani' => filled($firma->acilDurumPlani?->konular)
                && static::tarihGecerliMi($firma->acilDurumPlani->rapor_tarihi, ArsivKurali::ay('acil_durum_plani', $firma), $firma->acilDurumPlani->gecerlilik_tarihi),
            // Destek elemanları (söndürme/kurtarma/koruma/ilk yardım) ya doğrudan
            // Acil Durum Planı'nın kendi "Ekip Üyeleri" alanına ya da Atama
            // Yazıları'ndaki ilgili "ekip" rollerine girilmiş olabilir.
            'acil_durum_destek' => collect($firma->acilDurumPlani?->ekipListesi() ?? [])->flatten()->isNotEmpty()
                || $firma->atamaYazilari()
                    ->whereIn('rol_anahtari', ['sondurme_ekibi', 'kurtarma_ekibi', 'koruma_ekibi', 'ilkyardim_ekibi'])
                    ->exists(),
            // Tatbikat yılda en az bir kez (Acil Durumlar Yönetmeliği) — son 12 ayda yapılmış olmalı.
            'acil_durum_tatbikat' => static::gecerliKayitVarMi(
                $firma->tatbikatTutanaklari()->whereIn('durum', \App\Models\TatbikatTutanagi::YAPILMIS),
                'tatbikat_tarihi', ArsivKurali::ay('tatbikat', $firma) ?? 12,
            ),
            // Kurul: çok tehlikeli 1, tehlikeli 2, az tehlikeli 3 ayda bir (İSG Kurulları Yönetmeliği) — yalnız tamamlanan toplantılar.
            'isg_kurulu' => static::gecerliKayitVarMi($firma->kurulToplantilari()->where('durum', 'tamamlandi'), 'tarih', ArsivKurali::ay('kurul_tutanagi', $firma)),
            'calisma_izin_formu' => $firma->isIzinFormlari()->exists(),
            'saha_denetim_formu' => $firma->sahaDenetimleri()->exists(),
            'is_kazasi_bildirimi' => $firma->isKazasiRaporlari()->exists(),
            'olay_ramak_kala_kaydi' => $firma->olayKayitlari()->exists(),
            'saglik_raporu' => $firma->muayeneFormlari()->exists(),
            // Doğrudan atama (Atama Yazıları) veya seçim süreci sonucu (Çalışan Temsilcisi Seçimi) — 5 yıllık geçerlilik (Tebliğ md.8/5).
            'calisan_temsilcisi' => $firma->atamaYazilari()
                ->where('rol_anahtari', 'calisan_temsilcisi')
                ->where(fn ($q) => $q->whereNull('tarih')->orWhereDate('tarih', '>=', now()->subYears(5)))
                ->exists()
                || ($firma->calisanTemsilcisiSecimi !== null
                    && ($firma->calisanTemsilcisiSecimi->secilenAdaylar() !== [] || $firma->calisanTemsilcisiSecimi->secilen_aday_index !== null)
                    && ! $firma->calisanTemsilcisiSecimi->gecerlilikOzeti()['doldu']),
            'igu_atamasi' => $firma->igu_id !== null,
            'hekim_atamasi' => $firma->isyeri_hekimi_id !== null,
            'tespit_oneri' => filled($firma->tespitOneriDefteri?->maddeler),
            // Salt "en az bir nüsha var mı" değil, en son yüklemeden itibaren
            // periyot (varsayılan 3 ay) geçmemiş mi de aranır — süresi dolan
            // firma "eksik" sayılır ki kullanıcı yeni nüsha yüklemeye teşvik olsun.
            'onayli_defter_nushalari' => in_array(OnayliDefterNushasi::durum($firma->id), ['gecerli', 'yaklasan'], true),
            // F2 güvenlik kuralı: Sonucu 'uygun_degil' olan periyodik kontrol raporu belgeyi
            // tamamlamış sayılmaz — uygunsuzluk giderilene kadar kategori eksik görünür.
            'periyodik_kontrol_raporu' => $firma->isEkipmanlari()
                ->where('aktif', true)
                ->whereNotIn('kategori', EkipmanKatalogu::periyodikOlmayanKategoriler())
                ->whereNotNull('son_muayene_tarihi')
                ->where('sonuc', '!=', 'uygun_degil')
                ->exists()
                && ! $firma->isEkipmanlari()
                    ->where('aktif', true)
                    ->whereNotIn('kategori', EkipmanKatalogu::periyodikOlmayanKategoriler())
                    ->where('sonuc', 'uygun_degil')
                    ->exists(),
            'yillik_calisma_plani' => static::yillikPlanAyMatrisiDoluMu($firma, 'faaliyetler'),
            'yillik_egitim_plani' => static::yillikPlanAyMatrisiDoluMu($firma, 'egitimler'),
            'yillik_degerlendirme' => static::yillikPlanDegerlendirmeDoluMu($firma),
            // Temel İSG eğitimi: eğitim katılım formu veya çalışan eğitim kaydı.
            // Firma düzeyinde: tekrar süresi (1/2/3 yıl) içinde yapılmış en az bir eğitim.
            // Çalışan bazında süre kontrolü ayrı madde (K3).
            'egitim_katilim_formu' => static::gecerliKayitVarMi($firma->egitimKatilimlari(), 'belge_tarihi', ArsivKurali::ay('egitim_katilim', $firma))
                || static::gecerliKayitVarMi(
                    \App\Models\EgitimKaydi::query()
                        ->whereIn('calisan_id', $firma->calisanlar()->select('id'))
                        ->where('tur', 'is_sagligi_guvenligi_egitimi'),
                    'tarih', ArsivKurali::ay('egitim_katilim', $firma),
                ),
            'ise_donus_muayenesi' => static::kazaSonrasiKayitVarMi($firma, $firma->iseDonusBelgeleri(), ['ise_donus_tarihi', 'kontrol_muayene_tarihi', 'belge_tarihi']),
            'kaza_sonrasi_isbasi_egitimi' => static::kazaSonrasiKayitVarMi($firma, $firma->isbasiEgitimTutanaklari(), ['egitim_tarihi', 'belge_tarihi']),
            default => null,
        };
    }

    /**
     * Yıllık Çalışma/Eğitim Planı'nda ($alan: 'faaliyetler'/'egitimler') en az bir
     * ay 'bos' dışında işaretlenmiş mi (herhangi bir yıl) — kayıt sayfa ilk
     * açıldığında boş şablonla otomatik oluştuğu için salt "kayıt var" yeterli
     * kanıt değil, gerçekten işaretlenmiş olması aranır.
     */
    private static function yillikPlanAyMatrisiDoluMu(Firma $firma, string $alan): bool
    {
        // UX2 (07.12.2026): "herhangi bir yıl" değil, içinde bulunulan yılın planı aranır — Arşiv'deki
        // beklenen yıl kuralıyla (ArsivKurali::beklenenYil) aynı; eski yıl planı güncel sayılmaz.
        $yil = ArsivKurali::beklenenYil($alan === 'egitimler' ? 'yillik_egitim_plani' : 'yillik_calisma_plani') ?? (int) now()->year;

        return $firma->yillikPlanlar->where('yil', $yil)->contains(
            fn (YillikPlan $p) => collect($p->{$alan} ?? [])
                ->contains(fn (array $madde) => collect($madde['aylar'] ?? [])->contains(fn ($durum) => $durum !== 'bos'))
        );
    }

    /** Yıllık Değerlendirme Raporu'nda en az bir maddeye tarih girilmiş mi (herhangi bir yıl). */
    private static function yillikPlanDegerlendirmeDoluMu(Firma $firma): bool
    {
        return $firma->yillikPlanlar->contains(
            fn (YillikPlan $p) => collect($p->degerlendirmeler ?? [])->contains(fn (array $d) => filled($d['tarih'] ?? null))
        );
    }

    /** Firmadaki en son iş kazası tarihi (iş kazası raporu veya olay kaydı); kaza yoksa null. */
    public static function sonKazaTarihi(Firma $firma): ?Carbon
    {
        $tarihler = collect([
            $firma->isKazasiRaporlari()->max('kaza_tarihi'),
            $firma->olayKayitlari()->where('olay_tipi', 'is_kazasi')->max('olay_tarihi'),
        ])->filter();

        $varMi = $firma->isKazasiRaporlari()->exists()
            || $firma->olayKayitlari()->where('olay_tipi', 'is_kazasi')->exists();

        if (! $varMi) {
            return null;
        }

        // Tarihsiz kaza kaydı da "kaza var" sayılır; o zaman herhangi bir kayıt yeter.
        return $tarihler->isEmpty() ? Carbon::create(1900) : Carbon::parse($tarihler->max());
    }

    /**
     * Kaza sonrası beklenen kayıt (işe dönüş, işbaşı eğitimi) son kazadan
     * sonra yapılmış mı — tarih sütunlarından ilki dolu olan esas alınır.
     *
     * @param  array<int, string>  $tarihSutunlari
     */
    private static function kazaSonrasiKayitVarMi(Firma $firma, $iliski, array $tarihSutunlari): bool
    {
        $kaza = static::sonKazaTarihi($firma);

        if ($kaza === null) {
            return $iliski->exists();
        }

        return $iliski->get()->contains(function ($kayit) use ($kaza, $tarihSutunlari): bool {
            foreach ($tarihSutunlari as $sutun) {
                if ($kayit->{$sutun}) {
                    return Carbon::parse($kayit->{$sutun})->startOfDay()->gte($kaza->copy()->startOfDay());
                }
            }

            return Carbon::parse($kayit->created_at)->gte($kaza);
        });
    }

    /**
     * Portföy kriterlerinin 3 mantıksal grubu (Komuta Merkezi, 29.10.2026). Listede olmayan / yeni eklenen
     * kriter son gruba düşer; boş grup gösterilmez.
     */
    public const KRITER_GRUPLARI = [
        'temel' => [
            'ad' => 'Temel Yasal Belgeler',
            'ikon' => 'heroicon-o-document-check',
            'anahtarlar' => [
                'risk_degerlendirmesi', 'yillik_calisma_plani', 'yillik_egitim_plani', 'yillik_degerlendirme',
                'igu_atamasi', 'hekim_atamasi', 'acil_durum_plani', 'acil_durum_destek', 'acil_durum_tatbikat', 'egitim_katilim_formu',
            ],
        ],
        'saha' => [
            'ad' => 'Saha & Kurul Süreçleri',
            'ikon' => 'heroicon-o-building-office-2',
            'anahtarlar' => [
                'isg_kurulu', 'calisan_temsilcisi', 'onayli_defter_nushalari', 'tespit_oneri',
                'periyodik_kontrol_raporu', 'calisma_izin_formu', 'saha_denetim_formu',
            ],
        ],
        'saglik' => [
            'ad' => 'Sağlık & Takip',
            'ikon' => 'heroicon-o-heart',
            'anahtarlar' => [
                'ise_donus_muayenesi', 'kaza_sonrasi_isbasi_egitimi', 'is_kazasi_bildirimi', 'olay_ramak_kala_kaydi',
                'meslek_hastaligi_bildirimi', 'saglik_raporu', 'diger_evrak',
            ],
        ],
    ];

    /**
     * `kriterler()` çıktısını gruplara böler; her grup için ölçülen (hazır ve "yalnız takip" olmayan) kriterlerin
     * firma kapsamına göre ağırlıklı tamamlanma yüzdesi ve eksiği olan kriter sayısı.
     *
     * @param  array<int, array<string, mixed>>  $kriterler
     * @return array<string, array{ad: string, ikon: string, kriterler: array<int, array<string, mixed>>, yuzde: int, tamam: int, kapsam: int, eksik_kriter: int}>
     */
    public static function grupla(array $kriterler): array
    {
        $gruplar = [];
        foreach (self::KRITER_GRUPLARI as $kod => $grup) {
            $gruplar[$kod] = ['ad' => $grup['ad'], 'ikon' => $grup['ikon'], 'kriterler' => []];
        }
        $sonGrup = array_key_last(self::KRITER_GRUPLARI);

        foreach ($kriterler as $kriter) {
            $hedef = $sonGrup;
            foreach (self::KRITER_GRUPLARI as $kod => $grup) {
                if (in_array($kriter['anahtar'], $grup['anahtarlar'], true)) {
                    $hedef = $kod;
                    break;
                }
            }
            $gruplar[$hedef]['kriterler'][] = $kriter;
        }

        foreach ($gruplar as $kod => &$grup) {
            if (! $grup['kriterler']) {
                unset($gruplar[$kod]);

                continue;
            }

            $olculen = array_filter($grup['kriterler'], fn (array $k) => $k['hazir'] && ! $k['takip']);
            $tamam = (int) array_sum(array_column($olculen, 'tamam'));
            $kapsam = (int) array_sum(array_column($olculen, 'kapsam'));

            $grup['tamam'] = $tamam;
            $grup['kapsam'] = $kapsam;
            $grup['yuzde'] = $kapsam > 0 ? (int) round($tamam / $kapsam * 100) : 0;
            $grup['eksik_kriter'] = count(array_filter($olculen, fn (array $k) => $k['kapsam'] > $k['tamam']));
        }
        unset($grup);

        return $gruplar;
    }

    /**
     * Firma Takip'in sütun listesi: config'teki sabit kriterler, kullanıcının
     * Ayarlar > Kontrol Merkezi'nde takip dışı bıraktıkları hariç.
     *
     * @return array<int, array{anahtar:string, ad:string, ikon?:string, hazir:bool, kosul?:string}>
     */
    public static function firmaTakipKriterleri(int $userId): array
    {
        $haric = KullaniciAyarlari::kontrolHaric($userId);
        $takip = KullaniciAyarlari::kontrolYalnizTakip($userId);

        return array_values(array_map(
            fn (array $k): array => [...$k, 'takip' => in_array($k['anahtar'], $takip, true)],
            array_filter(
                config('isg.kontrol_merkezi.kriterler', []),
                fn (array $k): bool => ! in_array($k['anahtar'], $haric, true),
            ),
        ));
    }

    /**
     * Profilim "OSGB / Firma Takip" — firma × kriter matrisi (isgpratik 141-142).
     *
     * @return array<int, array{firma: Firma, hucreler: array<string, bool>, oran: int}>
     */
    public static function firmaKriterMatrisi(int $userId): array
    {
        return static::onbellekli("portfoy_karne:matris:{$userId}", function () use ($userId): array {
            $kriterler = static::firmaTakipKriterleri($userId);
            $firmalar = static::firmaSorgusu($userId)
                ->where('aktif', true)
                ->orderBy('unvan')
                ->get();
            $veri = static::topluVeriYukle($firmalar);

            return $firmalar
                ->map(function (Firma $firma) use ($kriterler, $veri): array {
                    $hucreler = [];
                    $karsilanan = 0;
                    $hazirSayi = 0;

                    foreach ($kriterler as $k) {
                        $muaf = ! static::topluKosulKarsilarMi($firma, $k['kosul'] ?? null, $k['anahtar'] ?? null, $veri);
                        $var = $muaf || static::topluModulVarMi($firma, $k['anahtar'], $veri) === true;

                        $hucreler[$k['anahtar']] = $var;

                        if ($k['hazir'] && ! $muaf && ! $k['takip']) {
                            $hazirSayi++;
                            $karsilanan += $var ? 1 : 0;
                        }
                    }

                    return [
                        'firma' => $firma,
                        'hucreler' => $hucreler,
                        'oran' => $hazirSayi > 0 ? (int) round($karsilanan / $hazirSayi * 100) : 0,
                    ];
                })
                ->all();
        });
    }

    /**
     * Firma Takip — tek bir firmanın "Firma Checklist" satırları (isgpratik
     * 141-142.jpg'deki vade tarihli evrak listesi). Kontrol Merkezi'nin
     * otomatik tamam/eksik durumuna, kullanıcının elle girdiği vade tarihi
     * ekler: henüz tamamlanmamış bir kriterde vade 30 gün içindeyse "yakin",
     * geçmişse veya hiç girilmemişse "eksik" — tamamlanan kriterler vade
     * tarihinden bağımsız her zaman "tamamlandi" sayılır.
     *
     * NOT: isgpratik referansındaki İGU/İşyeri Hekimi "gerekli dakika / atanmış
     * dakika" kapsam karşılaştırması BİLİNÇLİ OLARAK eklenmedi — bu hesaplama
     * OSGB Yönetmeliği Ek-2'deki resmi süre tablosuna dayanır ve doğru
     * kaynak/güncel değerler olmadan tahmini bir sayı üretmek "resmi belgede
     * gerçek şablon kullan" ilkesine aykırı olur (bkz. MIMARI.md).
     *
     * @return array<int, array{anahtar: string, ad: string, tamam: bool, vade_tarihi: ?Carbon, durum: string}>
     */
    public static function firmaChecklistDetay(Firma $firma): array
    {
        $kriterler = static::firmaTakipKriterleri($firma->user_id);
        $vadeler = $firma->checklistVadeleri()->get()->keyBy('kriter_anahtari');

        return collect($kriterler)->map(function (array $k) use ($firma, $vadeler): array {
            $muaf = ! static::kosulKarsilarMi($firma, $k['kosul'] ?? null, $k['anahtar'] ?? null);
            $tamam = $muaf || (bool) $k['hazir'] && static::gercekModulVarMi($firma, $k['anahtar']) === true;
            $vadeTarihi = $vadeler->get($k['anahtar'])?->vade_tarihi;

            // Onaylı Defter için vade elle girilmez — en son yüklemeden otomatik türetilir.
            if ($k['anahtar'] === 'onayli_defter_nushalari' && ! $vadeTarihi) {
                $vadeTarihi = OnayliDefterNushasi::vadeTarihi($firma->id);
            }

            $durum = match (true) {
                $tamam => 'tamamlandi',
                // Olay bazlı kayıt (iş kazası vb.) yoksa eksik değil, yalnız takip.
                $k['takip'] => 'takip',
                $vadeTarihi && $vadeTarihi->isFuture() && now()->startOfDay()->diffInDays($vadeTarihi->copy()->startOfDay(), false) <= KullaniciAyarlari::esik('kontrol_vade') => 'yakin',
                default => 'eksik',
            };

            return [
                'anahtar' => $k['anahtar'],
                'ad' => $k['ad'],
                'kategori' => $k['kategori'] ?? 'Diğer Belge & Yazışma',
                'hazir' => (bool) $k['hazir'],
                'takip' => $k['takip'],
                'tamam' => $tamam,
                'muaf' => $muaf,
                'vade_tarihi' => $vadeTarihi,
                'durum' => $durum,
            ];
        })->all();
    }

    /**
     * Genel Bakış — Çalışan Dağılımı (firma başına aktif çalışan). isgpratik 6.jpg.
     *
     * @return array<string, int>
     */
    /**
     * Portföy genelinde yasal ilkyardımcı ihtiyacı — İlkyardım Yönetmeliği md.19
     * (çok tehlikeli: her 10 çalışana 1, tehlikeli: 15'e 1, az tehlikeli: 20'ye 1).
     * Firma.calisan_sayisi (bildirilen toplam) esas alınır — Calisan (isim) kaydı
     * eksik olsa da doğru sayı çıksın diye (bkz. ozet()'teki aynı gerekçe).
     */
    public static function ilkyardimciIhtiyaci(int $userId): int
    {
        $oran = ['cok_tehlikeli' => 10, 'tehlikeli' => 15, 'az_tehlikeli' => 20];

        return Firma::query()
            ->calismaPortfoyu($userId)
            ->where('aktif', true)
            ->get()
            ->sum(fn (Firma $f) => (int) ceil(max(0, (int) $f->calisan_sayisi) / ($oran[$f->tehlike_sinifi] ?? 20)));
    }

    /**
     * "Performans Profili" — 5 eksenli portföy sağlık özeti (isgpratik profil
     * ekranı). Yalnız GERÇEK modülü olan (hazır=true) kriterlerin ortalaması
     * alınır — henüz kurulmamış (hazır=false) kriterler eksende 0'a çekip
     * yanıltıcı olmasın diye dahil edilmez.
     *
     * @return array<string, int> eksen adı => yüzde (0-100)
     */
    public static function performansEksenleri(int $userId): array
    {
        $kriterler = collect(static::kriterler($userId))->keyBy('anahtar');

        $ortalama = fn (array $anahtarlar): int => (int) round(
            collect($anahtarlar)
                ->map(fn (string $a) => $kriterler[$a]['yuzde'] ?? null)
                ->filter(fn (?int $v) => $v !== null)
                ->avg() ?? 0
        );

        $toplamFirma = Firma::query()->calismaPortfoyu($userId)->where('aktif', true)->count();
        $calisansizFirma = Firma::query()
            ->calismaPortfoyu($userId)->where('aktif', true)
            ->whereDoesntHave('calisanlar', fn ($q) => $q->where('aktif', true))
            ->count();
        $calisanKapsami = $toplamFirma > 0 ? (int) round((($toplamFirma - $calisansizFirma) / $toplamFirma) * 100) : 0;

        return [
            'Evrak Uyumu' => $ortalama(['yillik_calisma_plani', 'yillik_egitim_plani', 'yillik_degerlendirme', 'tespit_oneri']),
            'Çalışan Kapsamı' => $calisanKapsami,
            'Eğitim Durumu' => $ortalama(['egitim_katilim_formu']),
            'Risk Yönetimi' => $ortalama(['risk_degerlendirmesi', 'saha_denetim_formu']),
            'Acil Durum' => $ortalama(['acil_durum_tatbikat']),
        ];
    }

    /**
     * Bir kriteri henüz karşılamayan aktif firmalar — form/belge sayfalarında
     * "Eksik Olan Firmalar" hızlı erişim listesi için (kullanıcı tek tek firma
     * açıp kontrol etmek zorunda kalmasın).
     *
     * @return Collection<int, Firma>
     */
    public static function eksikFirmalar(int $userId, string $kriterAnahtari, ?int $firmaId = null): Collection
    {
        $kriter = collect(config('isg.kontrol_merkezi.kriterler'))->firstWhere('anahtar', $kriterAnahtari);

        // Yalnız takip edilen kriterde "eksik firma" yoktur.
        if (in_array($kriterAnahtari, KullaniciAyarlari::kontrolYalnizTakip($userId), true)) {
            return collect();
        }

        $firmalar = Firma::query()
            ->calismaPortfoyu($userId)
            ->where('aktif', true)
            ->when($firmaId, fn ($q) => $q->whereKey($firmaId))
            ->orderBy('unvan')
            ->get();

        if ($firmalar->isEmpty()) {
            return collect();
        }

        $veri = static::topluVeriYukle($firmalar);

        return $firmalar
            ->filter(fn (Firma $f) => static::topluKosulKarsilarMi($f, $kriter['kosul'] ?? null, $kriterAnahtari, $veri))
            ->reject(fn (Firma $f) => static::topluModulVarMi($f, $kriterAnahtari, $veri) === true)
            ->values();
    }

    /**
     * Bir yasal kriterin eksik olduğu firma için doğrudan ilgili modül/evrak hazırlama sayfasının adresini döner.
     */
    public static function kriterSayfaUrl(string $kriterAnahtari, int $firmaId): string
    {
        return match ($kriterAnahtari) {
            'risk_degerlendirmesi' => \App\Filament\Pages\RiskSihirbazi::getUrl(['firma' => $firmaId]),
            'yillik_calisma_plani' => \App\Filament\Pages\YillikPlan\YillikCalismaPlani::getUrl(['firma' => $firmaId]),
            'yillik_egitim_plani' => \App\Filament\Pages\YillikPlan\YillikEgitimPlani::getUrl(['firma' => $firmaId]),
            'yillik_degerlendirme' => \App\Filament\Pages\YillikPlan\YillikDegerlendirmeRaporu::getUrl(['firma' => $firmaId]),
            'acil_durum_plani' => \App\Filament\Pages\AcilDurumPlani::getUrl(['firma' => $firmaId]),
            'acil_durum_destek' => \App\Filament\Pages\AcilDurumEkipleri::getUrl(['firma' => $firmaId]),
            'acil_durum_tatbikat' => \App\Filament\Pages\TatbikatTutanagi::getUrl(['firma' => $firmaId]),
            'isg_kurulu' => \App\Filament\Pages\KurulToplantisi::getUrl(['firma' => $firmaId]),
            'calisan_temsilcisi' => \App\Filament\Pages\AtamaYazilari::getUrl(['firma' => $firmaId, 'rol' => 'calisan_temsilcisi']),
            'tespit_oneri' => \App\Filament\Pages\TespitOneriDefteri::getUrl(['firma' => $firmaId]),
            'egitim_katilim_formu' => \App\Filament\Pages\EgitimKatilim::getUrl(['firma' => $firmaId]),
            'ise_donus_muayenesi' => \App\Filament\Pages\IseDonusBelgesi::getUrl(['firma' => $firmaId]),
            'kaza_sonrasi_isbasi_egitimi' => \App\Filament\Pages\IsbasiEgitim::getUrl(['firma' => $firmaId]),
            'periyodik_kontrol_raporu' => \App\Filament\Pages\PeriyodikKontrol::getUrl(['firma' => $firmaId]),
            'calisma_izin_formu' => \App\Filament\Pages\IsIzinFormu::getUrl(['firma' => $firmaId]),
            'saha_denetim_formu' => \App\Filament\Pages\SahaDenetimi::getUrl(['firma' => $firmaId]),
            'is_kazasi_bildirimi' => \App\Filament\Pages\IsKazasiRaporu::getUrl(['firma' => $firmaId]),
            'olay_ramak_kala_kaydi' => \App\Filament\Pages\OlayKayitlari::getUrl(['firma' => $firmaId]),
            'meslek_hastaligi_bildirimi' => \App\Filament\Pages\MeslekHastaligiBildirimi::getUrl(['firma' => $firmaId]),
            'saglik_raporu' => \App\Filament\Pages\MuayeneFormu::getUrl(['firma' => $firmaId]),
            'onayli_defter_nushalari' => \App\Filament\Pages\OnayliDefterNushalari::getUrl(['firma' => $firmaId]),
            default => \App\Filament\Resources\Firmas\FirmaResource::getUrl('edit', ['record' => $firmaId]),
        };
    }

    public static function calisanDagilimi(int $userId): array
    {
        return Firma::query()
            ->calismaPortfoyu($userId)
            ->where('aktif', true)
            ->withCount(['calisanlar as aktif_calisan' => fn ($q) => $q->where('aktif', true)])
            ->orderByDesc('aktif_calisan')
            ->orderBy('unvan')
            ->get()
            ->mapWithKeys(fn (Firma $f) => [$f->unvan => (int) $f->aktif_calisan])
            ->all();
    }

    /**
     * Genel Bakış — günlük aktivite (son N gün). isgpratik 6.jpg: trend + heatmap.
     * Risk değerlendirmesi / madde / şablon / firma / çalışan eklemeleri sayılır.
     *
     * @return array<string, int> 'Y-m-d' => adet   (bugüne kadar, sıralı)
     */
    public static function aktiviteGunluk(int $userId, int $gun = 90): array
    {
        $baslangic = now()->subDays($gun - 1)->startOfDay();

        $tarihler = [];
        for ($i = 0; $i < $gun; $i++) {
            $tarihler[$baslangic->copy()->addDays($i)->toDateString()] = 0;
        }

        $ekle = function (Collection $tarihKolonu) use (&$tarihler): void {
            foreach ($tarihKolonu as $tarih) {
                $g = Carbon::parse($tarih)->toDateString();
                if (array_key_exists($g, $tarihler)) {
                    $tarihler[$g]++;
                }
            }
        };

        $ekle(RiskDegerlendirmesi::query()
            ->whereHas('firma', fn ($q) => $q->calismaPortfoyu($userId))
            ->where('created_at', '>=', $baslangic)->pluck('created_at'));

        $ekle(RiskMaddesi::query()
            ->whereHas('riskDegerlendirmesi.firma', fn ($q) => $q->calismaPortfoyu($userId))
            ->where('created_at', '>=', $baslangic)->pluck('created_at'));

        $ekle(RiskSablonu::query()->where('user_id', $userId)
            ->where('created_at', '>=', $baslangic)->pluck('created_at'));

        $ekle(Firma::query()->calismaPortfoyu($userId)
            ->where('created_at', '>=', $baslangic)->pluck('created_at'));

        $ekle(Calisan::query()->whereHas('firma', fn ($q) => $q->calismaPortfoyu($userId))
            ->where('created_at', '>=', $baslangic)->pluck('created_at'));

        return $tarihler;
    }

    /** Profilim başlık kartları + Genel Bakış (isgpratik 5.jpg). */
    public static function profilOzeti(int $userId): array
    {
        $firmalar = Firma::query()->calismaPortfoyu($userId)->where('aktif', true)->get();

        $tehlikeDagilimi = collect(config('isg.tehlike_siniflari'))
            ->mapWithKeys(fn ($ad, $anahtar) => [$ad => $firmalar->where('tehlike_sinifi', $anahtar)->count()])
            ->all();

        $onemliEsik = (int) config('isg.onemli_risk_esigi', 140);
        $onemliRisk = RiskMaddesi::query()
            ->whereHas('riskDegerlendirmesi.firma', fn ($q) => $q->calismaPortfoyu($userId))
            ->where('puan', '>', $onemliEsik)
            ->count();

        $calisansizFirma = Firma::query()
            ->calismaPortfoyu($userId)
            ->where('aktif', true)
            ->whereDoesntHave('calisanlar', fn ($q) => $q->where('aktif', true))
            ->count();

        $ozet = static::ozet($userId);

        return [
            'firma' => $firmalar->count(),
            // Firmaya kayıtlı Çalışan (isim) sayısı + firmanın bildirdiği toplam sayı birlikte döner.
            'calisan' => (int) $firmalar->sum('calisan_sayisi'),
            'calisan_kayitli' => $ozet['calisan'],
            'risk_degerlendirmesi' => RiskDegerlendirmesi::query()
                ->whereHas('firma', fn ($q) => $q->calismaPortfoyu($userId))->count(),
            'risk_eksik_firma' => max(0, $firmalar->count() - $ozet['risk_olan']),
            'risk_sablonu' => RiskSablonu::query()->where('user_id', $userId)->count(),
            'onemli_risk' => $onemliRisk,
            'calisansiz_firma' => $calisansizFirma,
            'evrak_eksigi' => $ozet['evrak_eksigi'],
            'tehlike_dagilimi' => $tehlikeDagilimi,
            'uyum_yuzde' => $ozet['uyum_yuzde'],
        ];
    }

    /**
     * Profilim: en çok çalışanı ve kritik riski olan firmalar (öncelik = çalışan × kritik risk maddesi;
     * eşitlikte önce çalışan sayısı). Kritik = puanı `isg.onemli_risk_esigi` üstünde (Profilim sayaçlarıyla aynı kural).
     *
     * @return array<int, array{id: int, unvan: string, calisan: int, kritik_risk: int}>
     */
    public static function oncelikliFirmalar(int $userId, int $limit = 5): array
    {
        $firmalar = Firma::query()
            ->calismaPortfoyu($userId)
            ->where('aktif', true)
            ->get(['id', 'unvan', 'calisan_sayisi']);

        if ($firmalar->isEmpty()) {
            return [];
        }

        $esik = (int) config('isg.onemli_risk_esigi', 140);

        $kritik = RiskMaddesi::query()
            ->join('risk_degerlendirmeleri', 'risk_degerlendirmeleri.id', '=', 'risk_maddeleri.risk_degerlendirmesi_id')
            ->whereIn('risk_degerlendirmeleri.firma_id', $firmalar->modelKeys())
            ->where('risk_maddeleri.puan', '>', $esik)
            ->selectRaw('risk_degerlendirmeleri.firma_id as firma_id, COUNT(*) as adet')
            ->groupBy('risk_degerlendirmeleri.firma_id')
            ->pluck('adet', 'firma_id');

        return $firmalar
            ->map(fn (Firma $f) => [
                'id' => $f->id,
                'unvan' => (string) $f->unvan,
                'calisan' => (int) $f->calisan_sayisi,
                'kritik_risk' => (int) ($kritik[$f->id] ?? 0),
            ])
            ->sortBy([
                fn (array $a, array $b) => ($b['calisan'] * $b['kritik_risk']) <=> ($a['calisan'] * $a['kritik_risk']),
                fn (array $a, array $b) => $b['calisan'] <=> $a['calisan'],
                fn (array $a, array $b) => $a['unvan'] <=> $b['unvan'],
            ])
            ->take($limit)
            ->values()
            ->all();
    }

    /**
     * [DB2] Verilen firma koleksiyonu için tam uyumlu firma ID'lerini tek toplu yükleme ile döner
     * (`OsgbKadroAnalizi::uzmanKarneleri` içindeki N+1 `firmaTamUyumluMu` çağrılarını önler).
     *
     * @return array<int, true>
     */
    public static function topluUyumluFirmaIdleri(int $userId, Collection $firmalar): array
    {
        if ($firmalar->isEmpty()) {
            return [];
        }

        $kriterler = static::firmaTakipKriterleri($userId);
        $veri = static::topluVeriYukle($firmalar);
        $uyumlular = [];

        foreach ($firmalar as $firma) {
            $tam = true;
            foreach ($kriterler as $kriter) {
                if (! $kriter['hazir'] || $kriter['takip']) {
                    continue;
                }
                if (! static::topluKosulKarsilarMi($firma, $kriter['kosul'] ?? null, $kriter['anahtar'] ?? null, $veri)) {
                    continue;
                }
                if (static::topluModulVarMi($firma, $kriter['anahtar'], $veri) !== true) {
                    $tam = false;
                    break;
                }
            }
            if ($tam) {
                $uyumlular[$firma->id] = true;
            }
        }

        return $uyumlular;
    }

    /**
     * [DB2] `firmaChecklistDetay()` çıktısını çoklu firma için tek toplu bellek yüklemesi ile üretir
     * (`GorevDurumu::gorevler()` içindeki firma başı ~20 SQL N+1 sorgusunu ortadan kaldırır).
     *
     * @return array<int, array<int, array{anahtar: string, ad: string, kategori: string, hazir: bool, takip: bool, tamam: bool, muaf: bool, vade_tarihi: ?Carbon, durum: string}>>
     */
    public static function topluFirmaChecklistDetay(int $userId, Collection $firmalar): array
    {
        if ($firmalar->isEmpty()) {
            return [];
        }

        $ids = $firmalar->pluck('id')->all();
        $kriterler = static::firmaTakipKriterleri($userId);
        $veri = static::topluVeriYukle($firmalar);
        $vadelerGrup = \App\Models\FirmaChecklistVadesi::query()
            ->whereIn('firma_id', $ids)
            ->get()
            ->groupBy('firma_id');
        $periyotAy = (int) config('isg.onayli_defter.periyot_ay', 3);
        $esik = KullaniciAyarlari::esik('kontrol_vade');

        $sonuc = [];
        foreach ($firmalar as $firma) {
            $vadeler = $vadelerGrup->get($firma->id, collect())->keyBy('kriter_anahtari');
            $satirlar = [];

            foreach ($kriterler as $k) {
                $muaf = ! static::topluKosulKarsilarMi($firma, $k['kosul'] ?? null, $k['anahtar'] ?? null, $veri);
                $tamam = $muaf || ((bool) $k['hazir'] && static::topluModulVarMi($firma, $k['anahtar'], $veri) === true);
                $vadeTarihi = $vadeler->get($k['anahtar'])?->vade_tarihi;

                if ($k['anahtar'] === 'onayli_defter_nushalari' && ! $vadeTarihi && isset($veri['onayli_defter_son'][$firma->id])) {
                    $vadeTarihi = Carbon::parse($veri['onayli_defter_son'][$firma->id])->addMonths($periyotAy);
                }

                $durum = match (true) {
                    $tamam => 'tamamlandi',
                    $k['takip'] => 'takip',
                    $vadeTarihi && $vadeTarihi->isFuture() && now()->startOfDay()->diffInDays($vadeTarihi->copy()->startOfDay(), false) <= $esik => 'yakin',
                    default => 'eksik',
                };

                $satirlar[] = [
                    'anahtar' => $k['anahtar'],
                    'ad' => $k['ad'],
                    'kategori' => $k['kategori'] ?? 'Diğer Belge & Yazışma',
                    'hazir' => (bool) $k['hazir'],
                    'takip' => $k['takip'],
                    'tamam' => $tamam,
                    'muaf' => $muaf,
                    'vade_tarihi' => $vadeTarihi,
                    'durum' => $durum,
                ];
            }

            $sonuc[$firma->id] = $satirlar;
        }

        return $sonuc;
    }

    public static function firmaTamUyumluMu(Firma $firma): bool
    {
        foreach (static::firmaTakipKriterleri($firma->user_id) as $kriter) {
            if (! $kriter['hazir'] || $kriter['takip']) {
                continue;
            }

            // 'kosul'lu kriterler kapsam dışı firmalarda muaf — aksi halde bu
            // firmalar şartı hiç karşılayamayacağı için asla "tam uyumlu" sayılmaz.
            $muaf = ! static::kosulKarsilarMi($firma, $kriter['kosul'] ?? null, $kriter['anahtar'] ?? null);
            if ($muaf) {
                continue;
            }

            if (! static::firmaKriterKarsilarMi($firma, $kriter['anahtar'])) {
                return false;
            }
        }

        return true;
    }

    /**
     * Portföy genelinde (veya tek firmada) İlk Yardımcı ve Acil Durum Destek Elemanı
     * (Söndürme / Kurtarma / Koruma) yasal kontenjan ve açık tablosu.
     *
     * @return array<int, array{
     *     id: int,
     *     unvan: string,
     *     tehlike_etiketi: string,
     *     calisan: int,
     *     ilkyardim_gereken: int,
     *     ilkyardim_atanan: int,
     *     ilkyardim_eksik: int,
     *     destek_birim_gereken: int,
     *     destek_toplam_gereken: int,
     *     destek_atanan: int,
     *     destek_eksik: int,
     *     url: string,
     * }>
     */
    public static function ekipKontenjanTablosu(int $userId, ?int $firmaId = null): array
    {
        $ilkyardimOran = ['cok_tehlikeli' => 10, 'tehlikeli' => 15, 'az_tehlikeli' => 20];
        $destekOran = ['cok_tehlikeli' => 30, 'tehlikeli' => 40, 'az_tehlikeli' => 50];

        return Firma::query()
            ->calismaPortfoyu($userId)
            ->where('aktif', true)
            ->when($firmaId, fn ($q) => $q->whereKey($firmaId))
            ->withCount(['calisanlar as aktif_calisan' => fn ($q) => $q->where('aktif', true)])
            ->with(['acilEkipler.uyeler'])
            ->orderBy('unvan')
            ->get()
            ->map(function (Firma $f) use ($ilkyardimOran, $destekOran): array {
                $calisan = max((int) $f->aktif_calisan, (int) $f->calisan_sayisi);
                $iyOran = $ilkyardimOran[$f->tehlike_sinifi] ?? 20;
                $dOran = $destekOran[$f->tehlike_sinifi] ?? 50;

                $iyGereken = $calisan > 0 ? (int) ceil($calisan / $iyOran) : 0;
                $birimGereken = $calisan > 0 ? (int) ceil($calisan / $dOran) : 0;

                $ekipler = $f->acilEkipler->keyBy('tur');
                $iyAsilUyeler = $ekipler->get('ilk_yardim')?->uyeler?->where('uyelik', 'asil') ?? collect();
                $iyAtanan = $iyAsilUyeler->count();
                $iyGecerliBelge = $iyAsilUyeler->filter(fn ($u) => in_array($u->belgeDurumu(), ['gecerli', 'yaklasan'], true))->count();

                $destekAtanan = 0;
                $destekGecerliBelge = 0;
                $destekEksik = 0;
                foreach (['sondurme', 'kurtarma', 'koruma'] as $tur) {
                    $uyeler = $ekipler->get($tur)?->uyeler?->where('uyelik', 'asil') ?? collect();
                    $atanan = $uyeler->count();
                    $destekAtanan += $atanan;
                    $destekGecerliBelge += $uyeler->filter(fn ($u) => in_array($u->belgeDurumu(), ['gecerli', 'yaklasan'], true))->count();
                    $destekEksik += max(0, $birimGereken - $atanan);
                }

                return [
                    'id' => $f->id,
                    'unvan' => $f->secimEtiketi(),
                    'tehlike_etiketi' => $f->tehlikeSinifiEtiketi(),
                    'calisan' => $calisan,
                    'ilkyardim_gereken' => $iyGereken,
                    'ilkyardim_atanan' => $iyAtanan,
                    'ilkyardim_gecerli_belge' => $iyGecerliBelge,
                    'ilkyardim_belge_eksik' => max(0, $iyGereken - $iyGecerliBelge),
                    'ilkyardim_eksik' => max(0, $iyGereken - $iyAtanan),
                    'destek_birim_gereken' => $birimGereken,
                    'destek_toplam_gereken' => $birimGereken * 3,
                    'destek_atanan' => $destekAtanan,
                    'destek_gecerli_belge' => $destekGecerliBelge,
                    'destek_eksik' => $destekEksik,
                    'url' => \App\Filament\Pages\AcilDurumEkipleri::getUrl(['firma' => $f->id]),
                ];
            })
            ->all();
    }

    /**
     * K3: belge kaydını firmanın çalışanına bağlar. Sıra: calisan_id → TC → ad.
     * Ad yalnız kayıtta TC yoksa ve o ad firmada tek kişiye aitse kullanılır
     * (aynı adlı iki çalışan yanlış eşleşmesin). Türkçe büyük/küçük harf ve boşluk farkı yok sayılır.
     *
     * @param  \Illuminate\Support\Collection<int, Calisan>  $calisanlar
     * @return \Closure(mixed, mixed, mixed): ?int
     */
    public static function calisanEslestirici(Collection $calisanlar): \Closure
    {
        $normalAd = fn (?string $a): string => preg_replace('/\s+/u', ' ', trim(mb_strtolower(
            strtr((string) $a, ['I' => 'ı', 'İ' => 'i']), 'UTF-8'
        )));
        $normalTc = fn ($tc): string => preg_replace('/\D/', '', (string) $tc);

        $idler = $calisanlar->pluck('id')->flip();
        $tcIle = $calisanlar->filter(fn (Calisan $c) => strlen($normalTc($c->tc)) === 11)
            ->mapWithKeys(fn (Calisan $c) => [$normalTc($c->tc) => $c->id]);
        $adIle = $calisanlar->groupBy(fn (Calisan $c) => $normalAd($c->ad_soyad))
            ->filter(fn ($grup, $ad) => $ad !== '' && $grup->count() === 1)
            ->map(fn ($grup) => $grup->first()->id);

        return function ($id, $tc, $ad) use ($idler, $tcIle, $adIle, $normalAd, $normalTc): ?int {
            if ($id && $idler->has((int) $id)) {
                return (int) $id;
            }
            $tc = $normalTc($tc);
            if (strlen($tc) === 11) {
                return $tcIle[$tc] ?? null;   // TC var ama firmada yoksa adla tahmin edilmez
            }

            return $adIle[$normalAd($ad)] ?? null;
        };
    }

    /** Tek firma için çalışan eksikleri (Çalışan Asistanı sekmesi). */
    public static function calisanKarne(Firma $firma): array
    {
        $calisanlar = $firma->calisanlar()->where('aktif', true)->orderBy('ad_soyad')->get();

        $genc = $calisanlar->filter(function (Calisan $c): bool {
            return $c->dogum_tarihi
                && Carbon::parse($c->dogum_tarihi)->age < 18;
        });

        // K3 (23.11.2026): eşleşme çalışan kimliği → TC → (yalnız TC'siz kayıtta, firmada tekil) ad;
        // ve "kayıt var" yerine geçerlilik süresi. Eskiden ada göre eşleşip tarihe bakmıyordu.
        $bugun = now()->startOfDay();
        $eslestir = static::calisanEslestirici($calisanlar);

        // Sağlık: EK-2 muayene formu (önerilen kontrol tarihi ya da muayene + 1/3/5 yıl) ve
        // Sağlık Gözetimi satırları (sonraki_tarih; model kaydederken hesaplar).
        $saglikYil = (int) config('isg.saglik_periyodik_yili.'.($firma->tehlike_sinifi ?: 'cok_tehlikeli'), 1);
        $muayeneSonu = [];   // calisan_id => geçerlilik sonu (en geç olan)
        $isle = function (array &$hedef, ?int $id, ?Carbon $son): void {
            if ($id && $son && (! isset($hedef[$id]) || $son->gt($hedef[$id]))) {
                $hedef[$id] = $son;
            }
        };

        foreach ($firma->muayeneFormlari()->get(['calisan_id', 'calisan_tc', 'calisan_ad_soyad', 'muayene_tarihi', 'onerilen_kontrol_tarihi']) as $m) {
            $id = $eslestir($m->calisan_id, $m->calisan_tc, $m->calisan_ad_soyad);
            $tarih = $m->muayene_tarihi;
            $son = $m->onerilen_kontrol_tarihi
                ? Carbon::parse($m->onerilen_kontrol_tarihi)
                : ($tarih ? Carbon::parse($tarih)->addYears($saglikYil) : null);
            $isle($muayeneSonu, $id, $son);
        }

        foreach (\App\Models\SaglikGozetimi::where('firma_id', $firma->id)->value('satirlar') ?? [] as $s) {
            // 6331 m.15: Yalnız hekimce "Uygun" veya "Şartlı" onaylanmış periyodik/işe giriş muayeneleri geçerlidir;
            // "uygun_degil" veya "bekliyor" sonuçlu kayıtlar asla geçerli muayene sayılmaz.
            $sonucDegeri = (string) ($s['sonuc'] ?? '');
            if ($sonucDegeri !== '' && ! in_array($sonucDegeri, ['uygun', 'sartli'], true)) {
                continue;
            }
            $id = $eslestir($s['calisan_id'] ?? null, null, $s['calisan_adi'] ?? null);
            $son = filled($s['sonraki_tarih'] ?? null) ? Carbon::parse($s['sonraki_tarih'])
                : (filled($s['tarih'] ?? null) ? Carbon::parse($s['tarih'])->addYears($saglikYil) : null);
            $isle($muayeneSonu, $id, $son);
        }

        // Eğitim: temel İSG eğitim kaydı + eğitim katılım formunda başarılı katılımcılar; tekrar süresi 1/2/3 yıl.
        $egitimYil = (int) config('isg.egitim_yenileme_yili.'.($firma->tehlike_sinifi ?: 'cok_tehlikeli'), 1);
        $egitimSonu = [];

        $kayitlar = \App\Models\EgitimKaydi::whereIn('calisan_id', $calisanlar->pluck('id'))
            ->where('tur', 'is_sagligi_guvenligi_egitimi')
            ->whereNotNull('tarih')
            ->get(['calisan_id', 'tarih']);
        foreach ($kayitlar as $k) {   // fn() diziyi kopyalar; referansla güncellemek için döngü
            $isle($egitimSonu, (int) $k->calisan_id, Carbon::parse($k->tarih)->addYears($egitimYil));
        }

        foreach ($firma->egitimKatilimlari()->get(['belge_tarihi', 'gun_tarihleri', 'katilimcilar']) as $k) {
            $tarih = $k->belge_tarihi ?? collect($k->gun_tarihleri ?? [])->filter()->max();
            if (! $tarih) {
                continue;
            }
            $son = Carbon::parse($tarih)->addYears($egitimYil);
            foreach ($k->belgeAlacakKatilimcilar() as $kisi) {
                $isle($egitimSonu, $eslestir($kisi['calisan_id'] ?? null, $kisi['tc'] ?? null, $kisi['ad_soyad'] ?? null), $son);
            }
        }

        $gecerli = fn (array $sonlar, Calisan $c): bool => isset($sonlar[$c->id]) && $sonlar[$c->id]->gte($bugun);

        $muayeneEksik = $calisanlar->reject(fn (Calisan $c) => $gecerli($muayeneSonu, $c))->values();
        $egitimEksik = $calisanlar->reject(fn (Calisan $c) => $gecerli($egitimSonu, $c))->values();
        // Kayıt var ama süresi dolmuş olanlar (listede "süresi doldu" diye ayrılır).
        $muayeneSuresiDolan = $muayeneEksik->filter(fn (Calisan $c) => isset($muayeneSonu[$c->id]))->pluck('id')->all();
        $egitimSuresiDolan = $egitimEksik->filter(fn (Calisan $c) => isset($egitimSonu[$c->id]))->pluck('id')->all();

        $tcEksik = $calisanlar->filter(fn (Calisan $c) => blank($c->tc))->values();
        $mykEksik = $calisanlar->filter(function (Calisan $c) use ($bugun): bool {
            if (! $c->agir_tehlikeli_iste) {
                return false;
            }
            if (blank($c->myk_belge_no)) {
                return true;
            }

            return $c->myk_gecerlilik && Carbon::parse($c->myk_gecerlilik)->lt($bugun);
        })->values();

        return [
            'toplam' => $calisanlar->count(),
            'genc' => $genc->values(),
            'agir_tehlikeli' => $calisanlar->where('agir_tehlikeli_iste', true)->count(),
            'muayene_eksik' => $muayeneEksik,
            'egitim_eksik' => $egitimEksik,
            'muayene_suresi_dolan' => $muayeneSuresiDolan,
            'egitim_suresi_dolan' => $egitimSuresiDolan,
            'tc_eksik' => $tcEksik,
            'myk_eksik' => $mykEksik,
            'moduller_bekliyor' => [],
        ];
    }

    /**
     * İSG Komuta Merkezi 4. Sekme: "⚡ Hızlı Evrak Matrisi" — seçili firmanın
     * tüm Firma Evrakları (durum rozeti, vade ve doğrudan oluşturma/düzenleme
     * bağlantısıyla) ve Çalışan Evrakları (kayıt adedi ve 1-tıkla hazırlama
     * bağlantısıyla) tek ekranda.
     *
     * @return array{
     *     ozet: array{tamam: int, eksik: int, muaf: int, oran: int},
     *     firma_evraklari: array<int, array<string, mixed>>,
     *     calisan_evraklari: array<int, array{ad: string, aciklama: string, adet: int, url: string, ikon: string}>,
     * }
     */
    public static function hizliEvrakMatrisi(Firma $firma): array
    {
        $detay = collect(static::firmaChecklistDetay($firma))
            ->map(fn (array $k): array => [
                ...$k,
                'url' => static::kriterSayfaUrl($k['anahtar'], $firma->id),
            ])
            ->values();

        $olculen = $detay->filter(fn (array $k) => $k['hazir'] && ! $k['takip'] && ! $k['muaf']);
        $tamamSayisi = $olculen->where('tamam', true)->count();
        $eksikSayisi = $olculen->where('tamam', false)->count();
        $muafSayisi = $detay->where('muaf', true)->count();
        $oran = $olculen->isNotEmpty() ? (int) round(($tamamSayisi / $olculen->count()) * 100) : 100;

        $egitimKayitAdet = $firma->egitimKatilimlari()->count();
        $sertifikaAdet = \App\Models\EgitimKaydi::whereIn('calisan_id', $firma->calisanlar()->select('id'))->count();
        $isbasiAdet = $firma->isbasiEgitimTutanaklari()->count();
        $muayeneAdet = $firma->muayeneFormlari()->count();
        $kkdAdet = $firma->kkdZimmetFormlari()->count() + $firma->kkdZimmetleri()->count();
        $talimatAdet = $firma->talimatlar()->count();
        $cezaAdet = $firma->cezaTebligTutanaklari()->count() + $firma->ipcTebligleri()->count();

        $calisanEvraklari = [
            [
                'ad' => 'Eğitim Katılım Formu',
                'aciklama' => 'Temel İSG eğitimi yoklama ve imzalı katılımcı çizelgesi',
                'adet' => $egitimKayitAdet,
                'url' => \App\Filament\Pages\EgitimKatilim::getUrl(['firma' => $firma->id]),
                'ikon' => 'heroicon-o-academic-cap',
            ],
            [
                'ad' => 'Eğitim Değerlendirme Sınavı (10 Soru)',
                'aciklama' => 'Çoktan seçmeli eğitim ölçme-değerlendirme sınav kâğıdı ve cevap anahtarı',
                'adet' => $egitimKayitAdet,
                'url' => \App\Filament\Pages\EgitimKatilim::getUrl(['firma' => $firma->id]),
                'ikon' => 'heroicon-o-clipboard-document-check',
            ],
            [
                'ad' => 'İSG Eğitim Belgesi / Sertifikası',
                'aciklama' => '6331 m.17 ve Ek-1 uyumlu çalışan İSG eğitim katılım belgesi',
                'adet' => $sertifikaAdet + $egitimKayitAdet,
                'url' => \App\Filament\Pages\EgitimKatilim::getUrl(['firma' => $firma->id]),
                'ikon' => 'heroicon-o-check-badge',
            ],
            [
                'ad' => 'İşbaşı Oryantasyon Eğitimi Tutanağı',
                'aciklama' => 'Yeni işe başlayan çalışana verilen en az 2 saatlik pratik işbaşı eğitimi',
                'adet' => $isbasiAdet,
                'url' => \App\Filament\Pages\IsbasiEgitim::getUrl(['firma' => $firma->id]),
                'ikon' => 'heroicon-o-user-plus',
            ],
            [
                'ad' => 'İşe Giriş / Periyodik Muayene Formu (EK-2)',
                'aciklama' => 'İşyeri hekimi sağlık gözetimi, anamnez, aşı ve fizik muayene formu',
                'adet' => $muayeneAdet,
                'url' => \App\Filament\Pages\MuayeneFormu::getUrl(['firma' => $firma->id]),
                'ikon' => 'heroicon-o-heart',
            ],
            [
                'ad' => 'KKD Zimmet ve Teslim Tutanağı',
                'aciklama' => 'EN standartlı kişisel koruyucu donanım zimmet ve taahhüt formu',
                'adet' => $kkdAdet,
                'url' => \App\Filament\Pages\KkdFormu::getUrl(['firma' => $firma->id]),
                'ikon' => 'heroicon-o-shield-check',
            ],
            [
                'ad' => 'Güvenli Çalışma Talimatı & Tebellüğ',
                'aciklama' => 'Makine / görev bazlı çalışma talimatı ve çalışan tebellüğ imzası',
                'adet' => $talimatAdet,
                'url' => \App\Filament\Pages\TalimatOlustur::getUrl(['firma' => $firma->id]),
                'ikon' => 'heroicon-o-document-text',
            ],
            [
                'ad' => 'Çalışana İhtar / Ceza & İşverene İPC Tebliği',
                'aciklama' => '4857 m.25/II-ı uyarınca çalışana ihtar veya 6331 m.26 İPC işveren tebliği',
                'adet' => $cezaAdet,
                'url' => \App\Filament\Pages\CezaTeblig::getUrl(['firma' => $firma->id]),
                'ikon' => 'heroicon-o-exclamation-triangle',
            ],
        ];

        return [
            'ozet' => [
                'tamam' => $tamamSayisi,
                'eksik' => $eksikSayisi,
                'muaf' => $muafSayisi,
                'oran' => $oran,
            ],
            'firma_evraklari' => $detay->all(),
            'calisan_evraklari' => $calisanEvraklari,
        ];
    }
}
