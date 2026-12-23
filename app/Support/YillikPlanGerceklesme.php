<?php

namespace App\Support;

use App\Models\AcilDurumPlani;
use App\Models\AtamaYazisi;
use App\Models\DofRaporu;
use App\Models\EgitimKatilim;
use App\Models\IsbasiEgitimTutanagi;
use App\Models\IsEkipmani;
use App\Models\IsIzinFormu;
use App\Models\KimyasalUrun;
use App\Models\KkdZimmet;
use App\Models\KontrolKarti;
use App\Models\KurulToplantisi;
use App\Models\MuayeneFormu;
use App\Models\OlayKaydi;
use App\Models\OrtamOlcumu;
use App\Models\PkdKaydi;
use App\Models\RiskDegerlendirmesi;
use App\Models\SaglikGozetimi;
use App\Models\SahaDenetimi;
use App\Models\Taseron;
use App\Models\TaseronBelgesi;
use App\Models\TatbikatTutanagi;
use App\Models\ToolboxKonusmasi;
use App\Models\YillikPlan;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Yıllık Çalışma Planı "G" (Gerçekleşti) otomasyonu — MEHSE modüllerinden canlı senkron.
 * Sistemde kaydı olan faaliyetlerin gerçekleşme aylarını ilgili plan satırında yeşile (G) çevirir.
 * Yalnız ekler (mevcut G'yi geri almaz); plansız ayda yapılan kayıt da G olarak işlenir.
 */
class YillikPlanGerceklesme
{
    /** @return array<string, array{0: array<int, string>, 1: \Closure}> */
    private static function kurallar(): array
    {
        $aylar = fn (Collection $tarihler): array => $tarihler
            ->filter()
            ->map(fn ($t) => $t instanceof Carbon ? (int) $t->format('n') - 1 : (int) Carbon::parse((string) $t)->format('n') - 1)
            ->filter(fn (int $a) => $a >= 0 && $a <= 11)
            ->unique()
            ->values()
            ->all();

        $ekipmanAylari = function (YillikPlan $p, ?array $anahtarlar = null) use ($aylar): array {
            $q = IsEkipmani::query()
                ->where('firma_id', $p->firma_id)
                ->whereNotNull('son_muayene_tarihi')
                ->whereYear('son_muayene_tarihi', $p->yil);

            if ($anahtarlar !== null) {
                $q->where(function ($w) use ($anahtarlar): void {
                    foreach ($anahtarlar as $k) {
                        $w->orWhere('kategori', 'like', '%'.$k.'%')
                            ->orWhere('ekipman_adi', 'like', '%'.$k.'%')
                            ->orWhere('tip', 'like', '%'.$k.'%');
                    }
                });
            }

            return $aylar($q->pluck('son_muayene_tarihi'));
        };

        return [
            // 1. Tatbikat Tutanağı
            'tatbikat' => [['tatbikat'], fn (YillikPlan $p) => $aylar(TatbikatTutanagi::query()->where('firma_id', $p->firma_id)
                ->whereIn('durum', TatbikatTutanagi::YAPILMIS)->whereYear('tatbikat_tarihi', $p->yil)->pluck('tatbikat_tarihi'))],
            // 2. Saha Denetimi
            'saha' => [['saha gozetimi'], fn (YillikPlan $p) => $aylar(SahaDenetimi::query()->where('firma_id', $p->firma_id)
                ->whereYear('denetim_tarihi', $p->yil)->pluck('denetim_tarihi'))],
            // 3. DÖF Raporu
            'dof' => [['dof acilmasi'], fn (YillikPlan $p) => $aylar(DofRaporu::query()->where('firma_id', $p->firma_id)
                ->whereYear('rapor_tarihi', $p->yil)->pluck('rapor_tarihi'))],
            // 4. İSG Kurulu Toplantısı
            'kurul' => [['isg kurulu uyelik', 'isg kurulu toplant'], fn (YillikPlan $p) => $aylar(KurulToplantisi::query()->where('firma_id', $p->firma_id)
                ->where('durum', 'tamamlandi')->whereYear('tarih', $p->yil)->pluck('tarih'))],
            // 5. Olay / Ramak Kala / İş Kazası
            'olay' => [['kaza / ramak kala'], fn (YillikPlan $p) => $aylar(OlayKaydi::query()->where('firma_id', $p->firma_id)
                ->whereYear('olay_tarihi', $p->yil)->pluck('olay_tarihi'))],
            // 6. KKD Zimmet
            'kkd' => [['zimmetle teslimi'], fn (YillikPlan $p) => $aylar(KkdZimmet::query()->where('firma_id', $p->firma_id)
                ->whereYear('teslim_tarihi', $p->yil)->pluck('teslim_tarihi'))],
            // 6b. Satır 21 — KKD kullanımının saha denetimi -> Saha Denetimi modülü
            'kkd_denetim' => [['kkd kullaniminin saha denetimi', 'kkd denetimi'], fn (YillikPlan $p) => $aylar(SahaDenetimi::query()->where('firma_id', $p->firma_id)
                ->whereYear('denetim_tarihi', $p->yil)->pluck('denetim_tarihi'))],
            // 7. Temel İSG Eğitim Katılımı
            'egitim' => [['temel isg egitimlerinin'], fn (YillikPlan $p) => $aylar(EgitimKatilim::query()->where('firma_id', $p->firma_id)
                ->where('baslik_anahtari', 'genel')->whereYear('belge_tarihi', $p->yil)->pluck('belge_tarihi'))],
            // 7b. Satır 8 — Toolbox / kısa saha eğitimleri -> Yalnız ilgili firmanın ToolBox, toolbox eğitim veya işbaşı tutanakları
            'toolbox' => [['toolbox', 'kisa saha egitim'], function (YillikPlan $p) use ($aylar): array {
                $tarihler = collect();

                if (Schema::hasTable('toolbox_konusmalari') && Schema::hasColumn('toolbox_konusmalari', 'firma_id')) {
                    $tarihler = $tarihler->merge(
                        ToolboxKonusmasi::query()
                            ->where('firma_id', $p->firma_id)
                            ->whereYear('created_at', $p->yil)
                            ->pluck('created_at')
                    );
                }

                $tarihler = $tarihler->merge(
                    EgitimKatilim::query()
                        ->where('firma_id', $p->firma_id)
                        ->whereNotNull('baslik_anahtari')
                        ->where('baslik_anahtari', 'like', '%toolbox%')
                        ->whereNotNull('belge_tarihi')
                        ->whereYear('belge_tarihi', $p->yil)
                        ->pluck('belge_tarihi')
                );

                if (Schema::hasTable('isbasi_egitim_tutanaklari')) {
                    $isbasiTarihler = IsbasiEgitimTutanagi::query()
                        ->where('firma_id', $p->firma_id)
                        ->get(['egitim_tarihi', 'belge_tarihi'])
                        ->map(fn (IsbasiEgitimTutanagi $t) => $t->egitim_tarihi ?? $t->belge_tarihi)
                        ->filter(fn ($t) => $t && (int) $t->format('Y') === $p->yil);

                    $tarihler = $tarihler->merge($isbasiTarihler);
                }

                return $aylar($tarihler);
            }],
            // 8. Risk Değerlendirmesi
            'risk' => [['risk degerlendirmesinin gozden'], fn (YillikPlan $p) => $aylar(RiskDegerlendirmesi::query()->where('firma_id', $p->firma_id)
                ->whereNotNull('rapor_tarihi')->whereYear('rapor_tarihi', $p->yil)->pluck('rapor_tarihi'))],
            // 9. Acil Durum Planı
            'adep' => [['acil durum planinin gozden'], fn (YillikPlan $p) => $aylar(AcilDurumPlani::query()->where('firma_id', $p->firma_id)
                ->whereNotNull('rapor_tarihi')->whereYear('rapor_tarihi', $p->yil)->pluck('rapor_tarihi'))],
            // 9b. Satır 12 — Acil çıkış yolları, kapıları, yönlendirme levhaları ve acil aydınlatma -> Kontrol Kartı
            'acil_cikis_kontrol' => [['acil cikis yollari', 'acil aydinlatma'], function (YillikPlan $p) use ($aylar): array {
                if (! Schema::hasTable('kontrol_kartlari')) {
                    return [];
                }

                $anahtarlar = ['acil', 'cikis', 'tahliye', 'levha', 'isaret', 'aydinlatma', 'kapi'];
                $tarihler = KontrolKarti::query()
                    ->where('firma_id', $p->firma_id)
                    ->get(['sablon', 'alan_adi', 'konum', 'maddeler', 'kontrol_tarihi', 'belge_tarihi'])
                    ->filter(function (KontrolKarti $k) use ($p, $anahtarlar): bool {
                        $tarih = $k->kontrol_tarihi ?? $k->belge_tarihi;
                        if (! $tarih || (int) $tarih->format('Y') !== $p->yil) {
                            return false;
                        }

                        $maddeMetni = collect($k->maddeler ?? [])
                            ->map(fn ($m) => (string) (($m['baslik'] ?? '').' '.($m['kontrol'] ?? '')))
                            ->implode(' ');
                        $metin = static::sade(implode(' ', [
                            (string) $k->sablon,
                            (string) $k->alan_adi,
                            (string) $k->konum,
                            $maddeMetni,
                        ]));

                        foreach ($anahtarlar as $a) {
                            if (str_contains($metin, $a)) {
                                return true;
                            }
                        }

                        return false;
                    })
                    ->map(fn (KontrolKarti $k) => $k->kontrol_tarihi ?? $k->belge_tarihi);

                return $aylar($tarihler);
            }],
            // 10. Periyodik İş Ekipmanı Kontrolleri — Kaldırma / Basınçlı Kap / Yangın / Algılama-Alarm / Elektrik
            'kaldirma' => [['kaldirma ve iletme'], fn (YillikPlan $p) => $ekipmanAylari($p, ['kaldirma', 'vinc', 'forklift', 'transpalet', 'asansor'])],
            'basincli' => [['basincli kap'], fn (YillikPlan $p) => $ekipmanAylari($p, ['basincli', 'kompresor', 'kazan', 'hidrofor'])],
            'yangin_ekipman' => [['yangin sonduruculer'], fn (YillikPlan $p) => $ekipmanAylari($p, ['yangin', 'hidrant', 'sprinkler'])],
            // Satır 14 — Yangın algılama, ihbar, duman/ısı sensörü ve alarm sistemleri -> Periyodik Kontrol
            'yangin_algilama' => [['yangin algilama', 'alarm sistemlerinin'], fn (YillikPlan $p) => $ekipmanAylari($p, ['algilama', 'alarm', 'ihbar', 'duman', 'dedektor', 'sensor'])],
            'elektrik_pk' => [['topraklama ve yildirimdan'], fn (YillikPlan $p) => $ekipmanAylari($p, ['elektrik', 'topraklama', 'paratoner'])],
            // 11. Sağlık Muayeneleri — satır 26 (işe giriş) ve 27 (periyodik) muayene türüyle ayrılır.
            'saglik_ise_giris' => [['ise giris saglik muayeneleri'], fn (YillikPlan $p) => $aylar(static::muayeneTarihleri($p, 'ise_giris'))],
            'saglik_periyodik' => [['periyodik saglik muayeneleri'], fn (YillikPlan $p) => $aylar(static::muayeneTarihleri($p, 'periyodik'))],
            // 12. Ortam Ölçümleri
            'ortam_olcum' => [['ortam olcumleri', 'olcum ihtiyacinin'], function (YillikPlan $p) use ($aylar): array {
                $tarihler = collect();
                foreach (OrtamOlcumu::query()->where('firma_id', $p->firma_id)->get(['olcumler']) as $oo) {
                    foreach ((array) ($oo->olcumler ?? []) as $m) {
                        if (! empty($m['olcum_tarihi']) && str_starts_with((string) $m['olcum_tarihi'], (string) $p->yil.'-')) {
                            $tarihler->push($m['olcum_tarihi']);
                        }
                    }
                }

                return $aylar($tarihler);
            }],
            // 13. Kimyasal Envanter & GBF/SDS
            'kimyasal' => [['kimyasal envanter'], fn (YillikPlan $p) => $aylar(KimyasalUrun::query()->where('firma_id', $p->firma_id)
                ->whereNotNull('sds_tarihi')->whereYear('sds_tarihi', $p->yil)->pluck('sds_tarihi'))],
            // 13b. Satır 24 — Patlamadan Korunma Dokümanı (PKD) -> Patlamadan Korunma modülü
            'pkd' => [['patlamadan korunma', 'patlayici ortam'], fn (YillikPlan $p) => Schema::hasTable('pkd_kayitlari')
                ? $aylar(PkdKaydi::query()
                    ->where('firma_id', $p->firma_id)
                    ->where('durum', '!=', 'arsiv')
                    ->whereNotNull('dokuman_tarihi')
                    ->whereYear('dokuman_tarihi', $p->yil)
                    ->pluck('dokuman_tarihi'))
                : []],
            // 14. Görevlendirme / Atama Yazıları — Çalışan Temsilcisi & Acil Durum Ekipleri
            'atama' => [['calisan temsilcisi ve destek', 'acil durum ekipleri ve gorevlendirmelerin'], fn (YillikPlan $p) => $aylar(AtamaYazisi::query()->where('firma_id', $p->firma_id)
                ->whereNotNull('tarih')->whereYear('tarih', $p->yil)->pluck('tarih'))],
            // 15. Satır 33 — Alt işveren / taşeron kontrolü -> Taşeron Yönetimi modülü
            'taseron' => [['alt isveren', 'taseron'], function (YillikPlan $p) use ($aylar): array {
                if (! Schema::hasTable('taseronlar')) {
                    return [];
                }

                $taseronIdleri = Taseron::query()->where('firma_id', $p->firma_id)->pluck('id');
                if ($taseronIdleri->isEmpty()) {
                    return [];
                }

                $tarihler = Taseron::query()
                    ->whereIn('id', $taseronIdleri)
                    ->whereNotNull('sozlesme_baslangic')
                    ->whereYear('sozlesme_baslangic', $p->yil)
                    ->pluck('sozlesme_baslangic');

                if (Schema::hasTable('taseron_belgeleri')) {
                    $tarihler = $tarihler->merge(
                        TaseronBelgesi::query()
                            ->whereIn('taseron_id', $taseronIdleri)
                            ->whereYear('created_at', $p->yil)
                            ->pluck('created_at')
                    );
                }

                if (Schema::hasTable('taseron_is_izinleri') && Schema::hasTable('is_izin_formlari')) {
                    $izinIdleri = DB::table('taseron_is_izinleri')
                        ->whereIn('taseron_id', $taseronIdleri)
                        ->pluck('is_izin_formu_id');

                    if ($izinIdleri->isNotEmpty()) {
                        $tarihler = $tarihler->merge(
                            IsIzinFormu::query()
                                ->whereIn('id', $izinIdleri)
                                ->whereNotNull('baslangic')
                                ->whereYear('baslangic', $p->yil)
                                ->pluck('baslangic')
                        );
                    }
                }

                return $aylar($tarihler);
            }],
        ];
    }

    /** Muayene formu + sağlık gözetimi satırlarından, verilen türdeki muayene tarihleri. */
    private static function muayeneTarihleri(YillikPlan $p, string $tur): Collection
    {
        $tarihler = MuayeneFormu::query()
            ->where('firma_id', $p->firma_id)
            ->where('muayene_turu', $tur)
            ->whereNotNull('muayene_tarihi')
            ->whereYear('muayene_tarihi', $p->yil)
            ->pluck('muayene_tarihi')
            ->toBase();

        foreach (SaglikGozetimi::query()->where('firma_id', $p->firma_id)->get(['satirlar']) as $sg) {
            foreach ((array) ($sg->satirlar ?? []) as $s) {
                // Türü boş eski satırlar periyodik muayene sayılır.
                if (($s['tetkik_turu'] ?? 'periyodik') === $tur && str_starts_with((string) ($s['tarih'] ?? ''), $p->yil.'-')) {
                    $tarihler->push($s['tarih']);
                }
            }
        }

        return $tarihler;
    }

    /** Planı sistem kayıtlarına göre günceller; yeni G'ye dönen hücre sayısını verir. */
    public static function isle(YillikPlan $plan, bool $elleKoru = true): int
    {
        $faaliyetler = $plan->faaliyetler ?? [];
        $kurallar = static::kurallar();
        $cache = [];
        $degisen = 0;

        foreach ($faaliyetler as $i => $f) {
            $metin = static::sade(($f['ana_konu'] ?? '').' '.($f['faaliyet'] ?? ''));

            foreach ($kurallar as $kuralAdi => [$arananlar, $aylariBul]) {
                $eslesti = false;
                foreach ($arananlar as $aranan) {
                    if (str_contains($metin, $aranan)) {
                        $eslesti = true;
                        break;
                    }
                }

                if (! $eslesti) {
                    continue;
                }

                $cache[$kuralAdi] ??= $aylariBul($plan);
                $aylar = $f['aylar'] ?? array_fill(0, 12, 'bos');
                $elleAylar = is_array($f['elle_aylar'] ?? null) ? $f['elle_aylar'] : [];

                foreach ($cache[$kuralAdi] as $ay) {
                    if ($elleKoru && ! empty($elleAylar[$ay])) {
                        continue;
                    }
                    if (($aylar[$ay] ?? 'bos') !== 'tamamlandi') {
                        $aylar[$ay] = 'tamamlandi';
                        $degisen++;
                    }
                }

                $faaliyetler[$i]['aylar'] = $aylar;
                break;
            }
        }

        if ($degisen > 0) {
            $plan->update(['faaliyetler' => $faaliyetler]);
        }

        return $degisen;
    }

    private static function sade(string $metin): string
    {
        return Str::of(Str::ascii(mb_strtolower(str_replace(['İ', 'I'], ['i', 'ı'], $metin))))->toString();
    }
}
