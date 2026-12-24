<?php

namespace App\Support;

use App\Models\Firma;
use App\Models\TatbikatTutanagi;
use App\Models\YillikPlan;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * 2026 → 2027 (ve genel yıl sonu) Toplu Yıllık Plan Geçiş Sihirbazı servisi.
 *
 * - Tüm aktif firmaların hedef yıl için Yıllık Çalışma Planı (YÇP), Yıllık Eğitim Planı (YEP)
 *   ve Acil Durum Tatbikat Planlaması durumunu (Hazır / Eksik) tek sorguda çıkarır.
 * - İdempotenttir: hedef yılda zaten oluşturulmuş planları ASLA ezmez; yalnızca eksik olanları
 *   bir önceki yıldan (yoksa güncel standart şablondan) üretir.
 * - Önceki yıldan devredilen satırlarda `G` (tamamlandı) işaretlerini yeni yılda taze `P`
 *   (planlandı) yapar ve `elle_aylar` ile `g_kaldirildi` kilitlerini temizler.
 */
class YillikPlanGecisServisi
{
    public const BOLUMLER = [
        'calisma' => 'Yıllık Çalışma Planı (YÇP)',
        'egitim' => 'Yıllık Eğitim Planı (YEP)',
        'tatbikat' => 'Acil Durum Tatbikat Planı',
    ];

    /** Varsayılan hedef yıl (Aralık 2026'da 2027; sonraki yıllarda mevcut yıl + 1). */
    public static function varsayilanHedefYil(): int
    {
        return max(2027, (int) now()->year + 1);
    }

    /**
     * Önceki yılın plan satırlarını yeni yıla hazırlar:
     * - Planlı/Gerçekleşti aylar yeni yılda taze `planlandi` (P) olur (sözleşme kilit ayı korunur).
     * - `elle_aylar` ve `g_kaldirildi` kilitleri temizlenir ki yeni yılda otomatik G işleme engellenmesin.
     *
     * @param  array<int, array<string, mixed>>  $satirlar
     * @return array<int, array<string, mixed>>
     */
    public static function satirlariYeniYilaHazirla(array $satirlar, int $kilitAy = 0): array
    {
        return collect($satirlar)->map(function (array $satir) use ($kilitAy): array {
            if (isset($satir['aylar']) && is_array($satir['aylar'])) {
                $aylar = array_fill(0, 12, 'bos');
                foreach ($satir['aylar'] as $ay => $durum) {
                    if ($ay >= $kilitAy && $ay <= 11 && in_array($durum, ['planlandi', 'tamamlandi', 'planlandi_gerceklesti', 'P', 'G', 'PG'], true)) {
                        $aylar[$ay] = 'planlandi';
                    }
                }
                $satir['aylar'] = $aylar;
            }

            unset($satir['elle_aylar'], $satir['g_kaldirildi']);

            return $satir;
        })->values()->all();
    }

    /**
     * Verilen aktif firmaların hedef yıl (ör. 2027) hazırlık durumunu toplu sorguyla döndürür.
     *
     * @param  Collection<int, Firma>  $firmalar
     * @return array{
     *     kaynak_yil: int,
     *     hedef_yil: int,
     *     toplam_firma: int,
     *     hazir_sayisi: int,
     *     eksik_sayisi: int,
     *     satirlar: array<int, array<string, mixed>>
     * }
     */
    public static function durumTablosu(Collection $firmalar, int $hedefYil = 2027): array
    {
        $kaynakYil = $hedefYil - 1;
        $firmaIdler = $firmalar->pluck('id')->all();

        $hedefPlanlar = $firmaIdler === []
            ? collect()
            : YillikPlan::query()
                ->whereIn('firma_id', $firmaIdler)
                ->where('yil', $hedefYil)
                ->get()
                ->keyBy('firma_id');

        $kaynakPlanlar = $firmaIdler === []
            ? collect()
            : YillikPlan::query()
                ->whereIn('firma_id', $firmaIdler)
                ->where('yil', $kaynakYil)
                ->get()
                ->keyBy('firma_id');

        $hedefTatbikatlar = $firmaIdler === []
            ? collect()
            : TatbikatTutanagi::query()
                ->whereIn('firma_id', $firmaIdler)
                ->whereYear('tatbikat_tarihi', $hedefYil)
                ->where('durum', '!=', 'iptal')
                ->pluck('firma_id')
                ->flip();

        $kaynakTatbikatlar = $firmaIdler === []
            ? collect()
            : TatbikatTutanagi::query()
                ->whereIn('firma_id', $firmaIdler)
                ->whereYear('tatbikat_tarihi', $kaynakYil)
                ->where('durum', '!=', 'iptal')
                ->pluck('firma_id')
                ->flip();

        $satirlar = [];
        $hazirSayisi = 0;
        $eksikSayisi = 0;

        foreach ($firmalar as $firma) {
            /** @var YillikPlan|null $hedefPlan */
            $hedefPlan = $hedefPlanlar->get($firma->id);
            /** @var YillikPlan|null $kaynakPlan */
            $kaynakPlan = $kaynakPlanlar->get($firma->id);

            $calismaHazir = $hedefPlan !== null && ! empty($hedefPlan->faaliyetler);
            $egitimHazir = $hedefPlan !== null && ! empty($hedefPlan->egitimler);
            $tatbikatHazir = $hedefTatbikatlar->has($firma->id);

            $kaynakCalismaVar = $kaynakPlan !== null && ! empty($kaynakPlan->faaliyetler);
            $kaynakEgitimVar = $kaynakPlan !== null && ! empty($kaynakPlan->egitimler);
            $kaynakTatbikatVar = $kaynakTatbikatlar->has($firma->id);

            $tamHazir = $calismaHazir && $egitimHazir && $tatbikatHazir;
            if ($tamHazir) {
                $hazirSayisi++;
            } else {
                $eksikSayisi++;
            }

            $eksikBolumler = [];
            if (! $calismaHazir) {
                $eksikBolumler[] = 'Çalışma';
            }
            if (! $egitimHazir) {
                $eksikBolumler[] = 'Eğitim';
            }
            if (! $tatbikatHazir) {
                $eksikBolumler[] = 'Tatbikat';
            }

            $kaynaktanDevirBekliyor = (! $calismaHazir && $kaynakCalismaVar)
                || (! $egitimHazir && $kaynakEgitimVar)
                || (! $tatbikatHazir && $kaynakTatbikatVar);

            $durumEtiketi = $tamHazir
                ? 'Hazır'
                : ($kaynaktanDevirBekliyor
                    ? "Eksik ({$kaynakYil}'dan devir bekliyor: ".implode(', ', $eksikBolumler).')'
                    : 'Eksik (Şablondan oluşturulabilir: '.implode(', ', $eksikBolumler).')');

            $satirlar[] = [
                'firma_id' => (int) $firma->id,
                'unvan' => $firma->secimEtiketi(),
                'tehlike_sinifi' => (string) ($firma->tehlike_sinifi ?: 'tehlikeli'),
                'calisma_hazir' => $calismaHazir,
                'egitim_hazir' => $egitimHazir,
                'tatbikat_hazir' => $tatbikatHazir,
                'kaynak_calisma_var' => $kaynakCalismaVar,
                'kaynak_egitim_var' => $kaynakEgitimVar,
                'kaynak_tatbikat_var' => $kaynakTatbikatVar,
                'tam_hazir' => $tamHazir,
                'durum' => $tamHazir ? 'hazir' : 'eksik',
                'eksik_bolumler' => $eksikBolumler,
                'durum_etiketi' => $durumEtiketi,
            ];
        }

        return [
            'kaynak_yil' => $kaynakYil,
            'hedef_yil' => $hedefYil,
            'toplam_firma' => count($satirlar),
            'hazir_sayisi' => $hazirSayisi,
            'eksik_sayisi' => $eksikSayisi,
            'satirlar' => $satirlar,
        ];
    }

    /**
     * Tek bir firma için seçilen bölümleri hedef yıla idempotent olarak devreder.
     * Mevcut hedef yıl planı dolu olan bölümlere ASLA dokunulmaz.
     *
     * @param  array<int, string>  $bolumler
     * @return array{
     *     firma_id: int,
     *     degisti: bool,
     *     calisma: string,
     *     egitim: string,
     *     tatbikat: string
     * }
     */
    public static function firmaDevret(
        Firma $firma,
        int $hedefYil = 2027,
        array $bolumler = ['calisma', 'egitim', 'tatbikat'],
    ): array {
        $secili = array_values(array_intersect($bolumler, array_keys(self::BOLUMLER)));
        $kaynakYil = $hedefYil - 1;
        $kilitAy = $firma->planKilitAyIndeksi($hedefYil);

        $sonuc = [
            'firma_id' => (int) $firma->id,
            'degisti' => false,
            'calisma' => 'secilmedi',
            'egitim' => 'secilmedi',
            'tatbikat' => 'secilmedi',
        ];

        $planBolumuSecili = in_array('calisma', $secili, true) || in_array('egitim', $secili, true);

        if ($planBolumuSecili) {
            $mevcut = YillikPlan::query()
                ->where('firma_id', $firma->id)
                ->where('yil', $hedefYil)
                ->first();

            $onceki = YillikPlan::query()
                ->where('firma_id', $firma->id)
                ->where('yil', $kaynakYil)
                ->first();

            $sablonIcerik = null;
            $guncellenecek = [];

            if (in_array('calisma', $secili, true)) {
                if ($mevcut !== null && ! empty($mevcut->faaliyetler)) {
                    $sonuc['calisma'] = 'korundu';
                } elseif ($onceki !== null && ! empty($onceki->faaliyetler)) {
                    $satirlar = self::satirlariYeniYilaHazirla($onceki->faaliyetler, $kilitAy);
                    $satirlar = YillikPlanSablonu::kurulPeriyodunuYerlestir($satirlar, $firma, $kilitAy);
                    $guncellenecek['faaliyetler'] = $satirlar;
                    $sonuc['calisma'] = 'devredildi';
                } else {
                    $sablonIcerik ??= YillikPlanSablonu::icerik($firma, $hedefYil);
                    $guncellenecek['faaliyetler'] = $sablonIcerik['faaliyetler'];
                    $sonuc['calisma'] = 'sablon';
                }
            }

            if (in_array('egitim', $secili, true)) {
                if ($mevcut !== null && ! empty($mevcut->egitimler)) {
                    $sonuc['egitim'] = 'korundu';
                } elseif ($onceki !== null && ! empty($onceki->egitimler)) {
                    $mod = YillikEgitimPlanlayici::moduTespitEt($onceki->egitimler, $firma);
                    $satirlar = self::satirlariYeniYilaHazirla($onceki->egitimler, $kilitAy);
                    $satirlar = YillikEgitimPlanlayici::satirlaraUygula($satirlar, $firma, $mod);
                    $guncellenecek['egitimler'] = $satirlar;
                    $sonuc['egitim'] = 'devredildi';
                } else {
                    $sablonIcerik ??= YillikPlanSablonu::icerik($firma, $hedefYil);
                    $guncellenecek['egitimler'] = $sablonIcerik['egitimler'];
                    $sonuc['egitim'] = 'sablon';
                }
            }

            if ($guncellenecek !== []) {
                if ($mevcut === null) {
                    $plan = YillikPlan::create([
                        'firma_id' => $firma->id,
                        'yil' => $hedefYil,
                        'faaliyetler' => $guncellenecek['faaliyetler'] ?? [],
                        'egitimler' => $guncellenecek['egitimler'] ?? [],
                        'degerlendirmeler' => YillikDegerlendirmeVerisi::planiDoldur($firma, $hedefYil, [])['satirlar'],
                    ]);
                } else {
                    $mevcut->update($guncellenecek);
                    $plan = $mevcut->fresh();
                }

                if (isset($guncellenecek['faaliyetler'])) {
                    YillikPlanGerceklesme::isle($plan);
                }
                if (isset($guncellenecek['egitimler'])) {
                    EgitimKonulari::kayitlariPlanaIsle($plan->fresh());
                }

                $sonuc['degisti'] = true;
            }
        }

        if (in_array('tatbikat', $secili, true)) {
            $mevcutTatbikatVar = TatbikatTutanagi::query()
                ->where('firma_id', $firma->id)
                ->whereYear('tatbikat_tarihi', $hedefYil)
                ->where('durum', '!=', 'iptal')
                ->exists();

            if ($mevcutTatbikatVar) {
                $sonuc['tatbikat'] = 'korundu';
            } else {
                $oncekiTatbikat = TatbikatTutanagi::query()
                    ->where('firma_id', $firma->id)
                    ->whereYear('tatbikat_tarihi', $kaynakYil)
                    ->where('durum', '!=', 'iptal')
                    ->latest('tatbikat_tarihi')
                    ->first();

                $hedefTarih = self::hedefTatbikatTarihi($oncekiTatbikat, $hedefYil, $kilitAy);

                TatbikatTutanagi::create([
                    'firma_id' => $firma->id,
                    'senaryo_anahtari' => $oncekiTatbikat?->senaryo_anahtari ?: 'yangin',
                    'durum' => 'planlandi',
                    'tatbikat_tarihi' => $hedefTarih->toDateString(),
                    'tatbikat_yeri' => $oncekiTatbikat?->tatbikat_yeri,
                    'toplanma_alani' => $oncekiTatbikat?->toplanma_alani ?: $firma->acilDurumPlani?->toplanma_yeri,
                    'hedef_tahliye_dk' => $oncekiTatbikat?->hedef_tahliye_dk,
                    'haberli_tatbikat' => $oncekiTatbikat?->haberli_tatbikat ?? true,
                    'yillik_plan_dahilinde' => true,
                    'isveren_vekili' => $firma->isveren_ad ?: $firma->isveren_vekili,
                    'is_guvenligi_uzmani' => $firma->igu?->ad_soyad ?: $firma->user?->name,
                ]);

                $sonuc['tatbikat'] = $oncekiTatbikat ? 'devredildi' : 'sablon';
                $sonuc['degisti'] = true;
            }
        }

        return $sonuc;
    }

    /**
     * Seçilen firmaları hedef yıla toplu olarak idempotent biçimde devreder.
     *
     * @param  Collection<int, Firma>  $firmalar
     * @param  array<int, string>  $bolumler
     * @return array{
     *     islenen_firma: int,
     *     devredilen_firma: int,
     *     korunan_firma: int,
     *     calisma_devredilen: int,
     *     egitim_devredilen: int,
     *     tatbikat_planlanan: int,
     *     korunan_bolum: int,
     *     detaylar: array<int, array<string, mixed>>
     * }
     */
    public static function topluDevret(
        Collection $firmalar,
        int $hedefYil = 2027,
        array $bolumler = ['calisma', 'egitim', 'tatbikat'],
    ): array {
        $devredilenFirma = 0;
        $korunanFirma = 0;
        $calisma = 0;
        $egitim = 0;
        $tatbikat = 0;
        $korunanBolum = 0;
        $detaylar = [];

        foreach ($firmalar as $firma) {
            $r = self::firmaDevret($firma, $hedefYil, $bolumler);
            $detaylar[] = $r;

            if ($r['degisti']) {
                $devredilenFirma++;
            } else {
                $korunanFirma++;
            }

            if (in_array($r['calisma'], ['devredildi', 'sablon'], true)) {
                $calisma++;
            } elseif ($r['calisma'] === 'korundu') {
                $korunanBolum++;
            }

            if (in_array($r['egitim'], ['devredildi', 'sablon'], true)) {
                $egitim++;
            } elseif ($r['egitim'] === 'korundu') {
                $korunanBolum++;
            }

            if (in_array($r['tatbikat'], ['devredildi', 'sablon'], true)) {
                $tatbikat++;
            } elseif ($r['tatbikat'] === 'korundu') {
                $korunanBolum++;
            }
        }

        return [
            'islenen_firma' => $firmalar->count(),
            'devredilen_firma' => $devredilenFirma,
            'korunan_firma' => $korunanFirma,
            'calisma_devredilen' => $calisma,
            'egitim_devredilen' => $egitim,
            'tatbikat_planlanan' => $tatbikat,
            'korunan_bolum' => $korunanBolum,
            'detaylar' => $detaylar,
        ];
    }

    private static function hedefTatbikatTarihi(?TatbikatTutanagi $onceki, int $hedefYil, int $kilitAy): Carbon
    {
        $minAy = max(1, min(12, $kilitAy + 1));

        if ($onceki?->tatbikat_tarihi) {
            $ay = max($minAy, (int) $onceki->tatbikat_tarihi->month);
            $gun = min((int) $onceki->tatbikat_tarihi->day, Carbon::create($hedefYil, $ay, 1)->daysInMonth);

            return Carbon::create($hedefYil, $ay, $gun);
        }

        return Carbon::create($hedefYil, max(6, $minAy), 15);
    }
}
