<?php

namespace App\Support;

use App\Models\AcilDurumPlani;
use App\Models\AtamaYazisi;
use App\Models\DofRaporu;
use App\Models\EgitimKatilim;
use App\Models\IsEkipmani;
use App\Models\KimyasalUrun;
use App\Models\KkdZimmet;
use App\Models\KurulToplantisi;
use App\Models\MuayeneFormu;
use App\Models\OlayKaydi;
use App\Models\OrtamOlcumu;
use App\Models\RiskDegerlendirmesi;
use App\Models\SaglikGozetimi;
use App\Models\SahaDenetimi;
use App\Models\TatbikatTutanagi;
use App\Models\YillikPlan;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Yıllık Çalışma Planı "G" (Gerçekleşti) otomasyonu — 14 MEHSE modülünden canlı senkron.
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
                            ->orWhere('ekipman_adi', 'like', '%'.$k.'%');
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
            // 7. Temel İSG Eğitim Katılımı
            'egitim' => [['temel isg egitimlerinin'], fn (YillikPlan $p) => $aylar(EgitimKatilim::query()->where('firma_id', $p->firma_id)
                ->whereYear('belge_tarihi', $p->yil)->pluck('belge_tarihi'))],
            // 8. Risk Değerlendirmesi (YENİ)
            'risk' => [['risk degerlendirmesinin gozden'], fn (YillikPlan $p) => $aylar(RiskDegerlendirmesi::query()->where('firma_id', $p->firma_id)
                ->whereNotNull('rapor_tarihi')->whereYear('rapor_tarihi', $p->yil)->pluck('rapor_tarihi'))],
            // 9. Acil Durum Planı (YENİ)
            'adep' => [['acil durum planinin gozden'], fn (YillikPlan $p) => $aylar(AcilDurumPlani::query()->where('firma_id', $p->firma_id)
                ->whereNotNull('rapor_tarihi')->whereYear('rapor_tarihi', $p->yil)->pluck('rapor_tarihi'))],
            // 10. Periyodik İş Ekipmanı Kontrolleri — Kaldırma / Basınçlı Kap / Yangın / Elektrik (YENİ)
            'kaldirma' => [['kaldirma ve iletme'], fn (YillikPlan $p) => $ekipmanAylari($p, ['kaldirma', 'vinc', 'forklift', 'transpalet', 'asansor']) ?: $ekipmanAylari($p)],
            'basincli' => [['basincli kap'], fn (YillikPlan $p) => $ekipmanAylari($p, ['basincli', 'kompresor', 'kazan', 'hidrofor'])],
            'yangin_ekipman' => [['yangin sonduruculer'], fn (YillikPlan $p) => $ekipmanAylari($p, ['yangin', 'hidrant', 'sprinkler'])],
            'elektrik_pk' => [['topraklama ve yildirimdan'], fn (YillikPlan $p) => $ekipmanAylari($p, ['elektrik', 'topraklama', 'paratoner'])],
            // 11. Sağlık Muayeneleri — MuayeneFormu + SaglikGozetimi (YENİ)
            'saglik' => [['periyodik saglik muayeneleri', 'ise giris saglik muayeneleri'], function (YillikPlan $p) use ($aylar): array {
                $tarihler = MuayeneFormu::query()
                    ->where('firma_id', $p->firma_id)
                    ->whereNotNull('muayene_tarihi')
                    ->whereYear('muayene_tarihi', $p->yil)
                    ->pluck('muayene_tarihi');

                $gozetimTarihleri = collect();
                foreach (SaglikGozetimi::query()->where('firma_id', $p->firma_id)->get(['satirlar']) as $sg) {
                    foreach ((array) ($sg->satirlar ?? []) as $s) {
                        if (! empty($s['tarih']) && str_starts_with((string) $s['tarih'], (string) $p->yil.'-')) {
                            $gozetimTarihleri->push($s['tarih']);
                        }
                    }
                }

                return $aylar($tarihler->merge($gozetimTarihleri));
            }],
            // 12. Ortam Ölçümleri (YENİ)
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
            // 13. Kimyasal Envanter & GBF/SDS (YENİ)
            'kimyasal' => [['kimyasal envanter'], fn (YillikPlan $p) => $aylar(KimyasalUrun::query()->where('firma_id', $p->firma_id)
                ->whereNotNull('sds_tarihi')->whereYear('sds_tarihi', $p->yil)->pluck('sds_tarihi'))],
            // 14. Görevlendirme / Atama Yazıları — Çalışan Temsilcisi & Acil Durum Ekipleri (YENİ)
            'atama' => [['calisan temsilcisi ve destek', 'acil durum ekipleri ve gorevlendirmelerin'], fn (YillikPlan $p) => $aylar(AtamaYazisi::query()->where('firma_id', $p->firma_id)
                ->whereNotNull('tarih')->whereYear('tarih', $p->yil)->pluck('tarih'))],
        ];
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
