<?php

namespace App\Support;

use App\Models\Firma;
use App\Models\YillikPlan;

/**
 * Yıllık çalışma + eğitim planı içeriğinin TEK kaynağı: kullanıcının VİZYON
 * firması için hazırladığı Excel'lerden birebir çıkarılan şablon
 * (config/yillik_plan_sablonu.php) — 36 faaliyet (ana konu, periyot, mevzuat,
 * kayıt notu) + 5 bölümlü eğitim planı. 4. bölüm ("İşe ve İşyerine Özgü
 * Riskler") İşe Özgü Eğitim Konuları kütüphanesinden firmanın iş kalemlerine
 * (yoksa NACE koduna) göre otomatik seçilir (IseOzguEgitimKutuphanesi). Eski genel varsayılanlar (01.10.2026) kaldırıldı;
 * eski yapıdaki kayıtlı planlar ilk açılışta bir kez bu şablona çevrilir
 * (YillikPlan::firmaYilIcin → eskiYapidaMi).
 */
class YillikPlanSablonu
{
    public static function santiyeMi(Firma $firma): bool
    {
        return filled($firma->is_kalemleri)
            || (bool) preg_match('/^4[123]/', preg_replace('/\D/', '', (string) $firma->nace_kodu));
    }

    /**
     * 4. bölüm (işe özgü) şablondan değil, İşe Özgü Eğitim Konuları
     * kütüphanesinden firmanın iş kalemleri / NACE koduna göre otomatik
     * seçilir (inşaat + iş kalemi yoksa sonuç VİZYON şablonunun 6 konusudur).
     *
     * @return array{faaliyetler: array<int, array<string, mixed>>, egitimler: array<int, array<string, mixed>>}
     */
    public static function icerik(Firma $firma, int $yil): array
    {
        $kilitAy = $firma->planKilitAyIndeksi($yil);
        $icerik = self::tamSablon($kilitAy);

        $iseOzgu = IseOzguEgitimKutuphanesi::firmaIcin($firma)
            ->map(fn (array $k) => IseOzguEgitimKutuphanesi::planSatiri($k, $kilitAy))->values()->all();

        // Kütüphaneden eşleşme çıkmadıysa NACE'si aynı diğer firmaların son planındaki 4. bölüm başlangıç olur
        // (önce tam kod, sonra sınıf, sonra bölüm); kullanıcı sonra düzenler.
        if ($iseOzgu === []) {
            $iseOzgu = IseOzguSenkron::naceOrtakSatirlar($firma, $yil, $kilitAy);
        }

        $icerik['egitimler'] = self::iseOzguYerlestir($icerik['egitimler'], $iseOzgu);
        $icerik['egitimler'] = YillikEgitimPlanlayici::satirlaraUygula($icerik['egitimler'], $firma, YillikEgitimPlanlayici::VARSAYILAN_MOD);
        $icerik['faaliyetler'] = self::kurulPeriyodunuYerlestir($icerik['faaliyetler'], $firma, $kilitAy);

        return $icerik;
    }

    /**
     * İSG Kurulu satırının ayları tehlike sınıfı periyoduna göre (çok tehlikeli: ayda 1, tehlikeli: 2 ayda 1,
     * az tehlikeli: 3 ayda 1) ve yalnız 50+ çalışanlı işyerinde yerleşir. 50 çalışan altında İSG Kurulu zorunlu olmadığından
     * satır planlanmaz: tüm aylar boş kalır (30.10.2026).
     *
     * @param  array<int, array<string, mixed>>  $faaliyetler
     * @return array<int, array<string, mixed>>
     */
    public static function kurulPeriyodunuYerlestir(array $faaliyetler, Firma $firma, int $kilitAy): array
    {
        if (($firma->calisan_sayisi ?? 0) < 50) {
            foreach ($faaliyetler as $i => $f) {
                if (($f['ana_konu'] ?? null) === 'İSG KURULU') {
                    $faaliyetler[$i]['aylar'] = array_fill(0, 12, 'bos');
                    $faaliyetler[$i]['frekans'] = '—';
                }
            }

            return $faaliyetler;
        }

        $periyot = max(1, (int) config('isg.kurul_toplantisi.periyot_ay.'.$firma->tehlike_sinifi, 3));

        foreach ($faaliyetler as $i => $f) {
            if (($f['ana_konu'] ?? null) !== 'İSG KURULU') {
                continue;
            }

            $aylar = array_fill(0, 12, 'bos');

            for ($ay = 0; $ay < 12; $ay += $periyot) {
                if ($ay >= $kilitAy) {
                    $aylar[$ay] = 'planlandi';
                }
            }

            $faaliyetler[$i]['aylar'] = $aylar;
            $faaliyetler[$i]['frekans'] = $periyot === 1 ? 'Ayda 1' : $periyot.' ayda 1';
        }

        return $faaliyetler;
    }

    /**
     * Eğitim listesindeki 4. bölümü verilen satırlarla değiştirir; satırlar
     * "Diğer Eğitimler"den önce (yoksa sona) girer.
     *
     * @param  array<int, array<string, mixed>>  $egitimler
     * @param  array<int, array<string, mixed>>  $iseOzgu
     * @return array<int, array<string, mixed>>
     */
    public static function iseOzguYerlestir(array $egitimler, array $iseOzgu): array
    {
        $digerleri = array_values(array_filter($egitimler, fn (array $e): bool => ($e['kategori'] ?? null) !== 'ise_ozgu'));
        $konum = collect($digerleri)->search(fn (array $e) => ($e['kategori'] ?? null) === 'diger');
        $konum = $konum === false ? count($digerleri) : $konum;

        array_splice($digerleri, $konum, 0, $iseOzgu);

        return $digerleri;
    }

    /**
     * Şablonun tamamı (4. bölüm dahil, firma ayrımı yapılmadan).
     *
     * @return array{faaliyetler: array<int, array<string, mixed>>, egitimler: array<int, array<string, mixed>>}
     */
    public static function tamSablon(int $kilitAy = 0): array
    {
        return [
            'faaliyetler' => YillikPlan::maddeAylarIle(config('yillik_plan_sablonu.faaliyetler', []), $kilitAy),
            // Temel konular ortak ana listeye (EgitimKonulari) çevrilir — Eğitim Katılım ile aynı kod/metin.
            'egitimler' => EgitimKonulari::planSatirlariniCevir(YillikPlan::maddeAylarIle(config('yillik_plan_sablonu.egitimler', []), $kilitAy)),
        ];
    }

    /**
     * 01.10.2026 öncesi (eski genel varsayılanlarla) oluşturulmuş plan mı?
     * Yeni şablonun faaliyetlerinde `ana_konu`, eğitimlerinde `hafta` vardır;
     * ikisi de hiç yoksa ve plan boş değilse eski yapıdadır.
     */
    public static function eskiYapidaMi(YillikPlan $plan): bool
    {
        $faaliyetler = collect($plan->faaliyetler ?? []);
        $egitimler = collect($plan->egitimler ?? []);

        if ($faaliyetler->isEmpty() && $egitimler->isEmpty()) {
            return false;
        }

        return ! $faaliyetler->contains(fn ($f) => array_key_exists('ana_konu', (array) $f))
            && ! $egitimler->contains(fn ($e) => array_key_exists('hafta', (array) $e));
    }

    /**
     * Eğitim planı Excel'inin alt bilgileri (katılanlar, toplam süre, bölüm
     * süreleri ve bölüm açıklamaları). Firma verilirse güncel YillikEgitimPlanlayici
     * dağılımından (RG 02.04.2026) dinamik üretilir; verilmezse güncel şablon döner.
     *
     * @return array{katilanlar: string, toplam_sure: string, bolum_sureleri: array<string, string>, bolum_aciklamalari: array<string, string>}
     */
    public static function egitimBilgileri(?Firma $firma = null, array $egitimler = []): array
    {
        $temel = config('yillik_plan_sablonu.egitim_bilgileri');

        if (! $firma) {
            return $temel;
        }

        $dinamik = YillikEgitimPlanlayici::excelBolumBilgileri($egitimler, $firma);

        return [
            'katilanlar' => $temel['katilanlar'] ?? 'TÜM PERSONEL',
            'toplam_sure' => $dinamik['toplam_sure'],
            'bolum_sureleri' => $dinamik['bolum_sureleri'],
            'bolum_aciklamalari' => $dinamik['bolum_aciklamalari'],
        ];
    }
}
