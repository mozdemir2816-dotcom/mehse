<?php

namespace App\Support;

use App\Models\Calisan;
use App\Models\EgitimKatilim;
use App\Models\Firma;
use App\Models\IsbasiEgitimTutanagi;
use App\Models\IseDonusBelgesi;
use App\Models\IsKazasiRaporu;
use App\Models\Sertifika;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Çalışan bazlı temel İSG eğitimi yenileme takibi (isgsuite "Yenileme Takibi"
 * + "Bugün ne yapmalıyım"). Son temel eğitim tarihi üç kaynaktan bulunur:
 *  - Eğitim kayıtları (Profilim > Eğitimler, tür is_sagligi_guvenligi_egitimi)
 *  - Yüz yüze Eğitim Katılım formları (genel başlık) — TC, yoksa ad soyad eşleşmesi
 * Yenileme = son tarih + tehlike sınıfı periyodu (isg.egitim_yenileme_yili).
 * İşbaşı eğitimi ayrıca İşbaşı Eğitim Tutanakları'ndan kontrol edilir.
 * Hiçbir kayıt otomatik "tamamlandı" yapılmaz; yalnız okunur.
 */
class EgitimTakibi
{
    public const TEMEL_TUR = 'is_sagligi_guvenligi_egitimi';

    /** Ad soyad karşılaştırması için Türkçe uyumlu normalleştirme. */
    public static function adAnahtari(?string $ad): string
    {
        $ad = str_replace(['İ', 'I'], ['i', 'ı'], (string) $ad);

        return preg_replace('/\s+/u', ' ', trim(mb_strtolower($ad))) ?? '';
    }

    public static function tcAnahtari(?string $tc): string
    {
        return preg_replace('/\D/', '', (string) $tc) ?? '';
    }

    /**
     * `ilk_son_tarih`: hiç temel eğitimi olmayanın yasal son günü (işe giriş + 3 ay, Yön. 02.04.2026 Md.8).
     * `dorduncu_bekleniyor`: uzaktan eğitimi (1–3. konular) bitmiş ama tehlikeli / çok tehlikeli
     * işyerinde yüz yüze 4. konu henüz verilmemiş.
     *
     * @return Collection<int, array{calisan: Calisan, son_egitim: ?Carbon, kaynak: ?string, yenileme: ?Carbon, kalan_gun: ?int, durum: string, isbasi: bool, ilk_son_tarih: ?Carbon, ilk_kalan_gun: ?int, dorduncu_bekleniyor: bool}>
     */
    public static function satirlar(Firma $firma): Collection
    {
        $calisanlar = $firma->calisanlar()->where('aktif', true)->with(['egitimKayitlari', 'egitimAtamalari' => fn ($q) => $q->where('durum', 'tamamlandi')])->orderBy('ad_soyad')->get();
        $sonAy = (int) config('isg.uzaktan_egitim.temel_egitim_son_ay', 3);
        $dorduncuYuzYuze = in_array($firma->tehlike_sinifi, config('isg.uzaktan_egitim.yuz_yuze_dorduncu_konu', []), true);
        $yil = config('isg.egitim_yenileme_yili.'.$firma->tehlike_sinifi);
        $esik = KullaniciAyarlari::esik('egitim');

        // Yüz yüze / karma katılım formlarından: tc / ad anahtarı → en son tarih
        // RG 02.04.2026 Md.12/3: Tehlikeli / Çok Tehlikeli sınıfta yalnız "uzaktan" oturum
        // 4. Bölüm yüz yüze olmadan tam temel eğitim sayılmaz.
        $katilimTc = [];
        $katilimAd = [];
        $oturumlar = [];   // kişi → [tarih damgası, saat]; bölünmüş oturumların saatleri toplanır
        $formlar = EgitimKatilim::query()->where('firma_id', $firma->id)->where('baslik_anahtari', 'genel')->get()
            ->sortBy(fn (EgitimKatilim $k) => static::katilimTarihi($k)?->timestamp ?? 0);
        foreach ($formlar as $k) {
            if ($dorduncuYuzYuze && ($k->egitim_sekli ?? null) === 'uzaktan') {
                continue;
            }
            $tarih = static::katilimTarihi($k);
            if (! $tarih) {
                continue;
            }
            $saat = $k->konu_secimleri['saat'] ?? null;
            $asgari = static::asgariSaat($firma, $k);
            $pencere = $tarih->copy()->subMonths($sonAy)->timestamp;
            foreach ($k->belgeAlacakKatilimcilar() as $kisi) {  // katılmayan / başarısız sayılmaz
                $tc = static::tcAnahtari($kisi['tc'] ?? null);
                $ad = static::adAnahtari($kisi['ad_soyad'] ?? null);

                // Saati boş form (elle doldurulacak) sayılır; saati yazılı form yasal süreyi doldurmalı.
                if (is_numeric($saat)) {
                    $anahtar = $tc !== '' ? $tc : $ad;
                    $oturumlar[$anahtar][] = [$tarih->timestamp, (float) $saat];
                    $toplam = array_sum(array_map(fn (array $o) => $o[0] >= $pencere ? $o[1] : 0, $oturumlar[$anahtar]));
                    if ($toplam < $asgari) {
                        continue;
                    }
                }
                if ($tc !== '' && (! isset($katilimTc[$tc]) || $tarih->gt($katilimTc[$tc]))) {
                    $katilimTc[$tc] = $tarih;
                }
                if ($ad !== '' && (! isset($katilimAd[$ad]) || $tarih->gt($katilimAd[$ad]))) {
                    $katilimAd[$ad] = $tarih;
                }
            }
        }

        // Temel İSG sertifikaları (tip = 'isg') da yenileme takibine yansır
        // Not: Canlı veritabanında 'belge_tarihi' sütunu bulunmayabileceğinden açık sütun seçimi yapılmaz.
        foreach (Sertifika::query()->where('firma_id', $firma->id)->where('tip', 'isg')->get() as $s) {
            if ($dorduncuYuzYuze && ($s->sekil ?? null) === 'uzaktan') {
                continue;
            }
            $sonTarihHam = collect($s->egitim_tarihleri ?? [])->filter()->sort()->last();
            $sTarih = $sonTarihHam ? Carbon::parse($sonTarihHam) : ($s->belge_tarihi ?? $s->created_at);
            if (! $sTarih) {
                continue;
            }
            foreach ($s->katilimcilar ?? [] as $kisi) {
                $tc = static::tcAnahtari($kisi['tc'] ?? null);
                $ad = static::adAnahtari($kisi['ad_soyad'] ?? null);
                if ($tc !== '' && (! isset($katilimTc[$tc]) || $sTarih->gt($katilimTc[$tc]))) {
                    $katilimTc[$tc] = $sTarih;
                }
                if ($ad !== '' && (! isset($katilimAd[$ad]) || $sTarih->gt($katilimAd[$ad]))) {
                    $katilimAd[$ad] = $sTarih;
                }
            }
        }

        // İşbaşı tutanakları
        $isbasiTc = [];
        $isbasiAd = [];
        foreach (IsbasiEgitimTutanagi::query()->where('firma_id', $firma->id)->get(['calisan_ad_soyad', 'calisan_tc']) as $t) {
            if (($tc = static::tcAnahtari($t->calisan_tc)) !== '') {
                $isbasiTc[$tc] = true;
            }
            $isbasiAd[static::adAnahtari($t->calisan_ad_soyad)] = true;
        }

        // Yön. m.6/4: İş kazası sonrası ek eğitim takibi (çalışan ID / TC / ad → en son kaza tarihi)
        $kazaId = [];
        $kazaTc = [];
        $kazaAd = [];
        foreach (IsKazasiRaporu::query()->where('firma_id', $firma->id)->whereNotNull('kaza_tarihi')->get(['calisan_id', 'kazazede_tc', 'kazazede_ad_soyad', 'kaza_tarihi']) as $kaza) {
            $kt = Carbon::parse($kaza->kaza_tarihi)->startOfDay();
            if ($kaza->calisan_id && (! isset($kazaId[$kaza->calisan_id]) || $kt->gt($kazaId[$kaza->calisan_id]))) {
                $kazaId[$kaza->calisan_id] = $kt;
            }
            if (($tc = static::tcAnahtari($kaza->kazazede_tc)) !== '' && (! isset($kazaTc[$tc]) || $kt->gt($kazaTc[$tc]))) {
                $kazaTc[$tc] = $kt;
            }
            if (($ad = static::adAnahtari($kaza->kazazede_ad_soyad)) !== '' && (! isset($kazaAd[$ad]) || $kt->gt($kazaAd[$ad]))) {
                $kazaAd[$ad] = $kt;
            }
        }

        // Yön. m.6/5: 6 ay (180 gün) ve üzeri çalışma arası sonrası işe dönüş yenileme eğitimi
        $uzunAraId = [];
        foreach (IseDonusBelgesi::query()->where('firma_id', $firma->id)->whereNotNull('calisan_id')->get(['calisan_id', 'devamsizlik_baslangic', 'devamsizlik_bitis', 'ise_donus_tarihi', 'belge_tarihi']) as $idb) {
            if (($idb->devamsizlikGunu() ?? 0) < 180) {
                continue;
            }
            $dt = ($idb->ise_donus_tarihi ?? $idb->belge_tarihi)?->copy()->startOfDay();
            if ($dt && (! isset($uzunAraId[$idb->calisan_id]) || $dt->gt($uzunAraId[$idb->calisan_id]))) {
                $uzunAraId[$idb->calisan_id] = $dt;
            }
        }

        return $calisanlar->map(function (Calisan $c) use ($katilimTc, $katilimAd, $isbasiTc, $isbasiAd, $kazaId, $kazaTc, $kazaAd, $uzunAraId, $yil, $esik, $sonAy, $dorduncuYuzYuze): array {
            $tc = static::tcAnahtari($c->tc);
            $ad = static::adAnahtari($c->ad_soyad);

            $sonTemelKayitTarihi = $c->egitimKayitlari
                ->where('tur', static::TEMEL_TUR)
                ->pluck('tarih')
                ->filter()
                ->sortByDesc(fn ($t) => $t->timestamp)
                ->first();

            $adaylar = collect([
                ['tarih' => $sonTemelKayitTarihi, 'kaynak' => 'Eğitim kaydı'],
                ['tarih' => ($tc !== '' ? ($katilimTc[$tc] ?? null) : null) ?? ($katilimAd[$ad] ?? null), 'kaynak' => 'Yüz yüze katılım'],
            ])->filter(fn ($a) => $a['tarih'] !== null)->sortByDesc(fn ($a) => $a['tarih']->timestamp);

            $son = $adaylar->first();
            $yenileme = $son && $yil ? $son['tarih']->copy()->addYears($yil) : null;
            $kalan = $yenileme ? (int) now()->startOfDay()->diffInDays($yenileme, false) : null;
            $ilkSon = ! $son && $c->ise_giris ? Carbon::parse($c->ise_giris)->addMonths($sonAy) : null;
            $sonUzaktan = $c->egitimAtamalari->max('tamamlandi_at');

            $sonTarihGun = $son ? $son['tarih']->copy()->startOfDay() : null;
            $sonKaza = $kazaId[$c->id] ?? ($tc !== '' ? ($kazaTc[$tc] ?? null) : null) ?? ($kazaAd[$ad] ?? null);
            $sonUzunAra = $uzunAraId[$c->id] ?? null;
            $tekrarNedenleri = [];
            if ($sonKaza && (! $sonTarihGun || $sonKaza->gt($sonTarihGun))) {
                $tekrarNedenleri[] = 'İş kazası sonrası ek eğitim gerekli (Yön. m.6/4)';
            }
            if ($sonUzunAra && (! $sonTarihGun || $sonUzunAra->gt($sonTarihGun))) {
                $tekrarNedenleri[] = '6 ay+ çalışma arası sonrası yenileme gerekli (Yön. m.6/5)';
            }

            return [
                'calisan' => $c,
                'son_egitim' => $son['tarih'] ?? null,
                'kaynak' => $son['kaynak'] ?? null,
                'yenileme' => $yenileme,
                'kalan_gun' => $kalan,
                'durum' => match (true) {
                    ! $son => 'kayit_yok',
                    $kalan !== null && $kalan < 0 => 'dolmus',
                    $kalan !== null && $kalan <= $esik => 'yaklasan',
                    default => 'gecerli',
                },
                'isbasi' => ($tc !== '' && isset($isbasiTc[$tc])) || isset($isbasiAd[$ad]),
                'ilk_son_tarih' => $ilkSon,
                'ilk_kalan_gun' => $ilkSon ? (int) now()->startOfDay()->diffInDays($ilkSon, false) : null,
                'dorduncu_bekleniyor' => $dorduncuYuzYuze && $sonUzaktan && (! $son || $son['tarih']->lt($sonUzaktan->copy()->startOfDay())),
                'tekrar_gerekli' => $tekrarNedenleri !== [],
                'tekrar_nedeni' => $tekrarNedenleri ? implode(' · ', $tekrarNedenleri) : null,
            ];
        });
    }

    /** Formun sayılması için gereken ders saati (Yön. m.11: ilk 8/12/16, tekrar 8; uzaktan/karma oturumda o kısmın payı). */
    public static function asgariSaat(Firma $firma, EgitimKatilim $k): int
    {
        $tur = $k->egitim_turu === 'tekrar' ? 'tekrar' : 'ilk';

        if (in_array($k->egitim_sekli, ['uzaktan', 'karma'], true)) {
            $dagilim = YillikEgitimPlanlayici::bolumDagilimi($firma, 'karma_lms');

            return (int) round($k->egitim_sekli === 'uzaktan' ? $dagilim["{$tur}_online"] : $dagilim["{$tur}_yuz_yuze"]);
        }

        if ($tur === 'tekrar') {
            return 8;
        }

        return match ($firma->tehlike_sinifi) {
            'cok_tehlikeli' => 16,
            'tehlikeli' => 12,
            default => 8,
        };
    }

    /** Katılım formunun eğitim tarihi — gün tarihlerinin sonuncusu, yoksa belge tarihi. */
    public static function katilimTarihi(EgitimKatilim $k): ?Carbon
    {
        $gunler = collect($k->gun_tarihleri ?? [])->filter()->map(fn ($g) => Carbon::parse($g))->sort();

        return $gunler->last() ?? $k->belge_tarihi;
    }

    /** @param  Collection<int, array<string, mixed>>  $satirlar */
    public static function ozet(Collection $satirlar): array
    {
        $toplam = $satirlar->count();
        $say = $satirlar->countBy('durum');
        $uygun = ($say['gecerli'] ?? 0) + ($say['yaklasan'] ?? 0);

        return [
            'toplam' => $toplam,
            'kayit_yok' => $say['kayit_yok'] ?? 0,
            'dolmus' => $say['dolmus'] ?? 0,
            'yaklasan' => $say['yaklasan'] ?? 0,
            'gecerli' => $say['gecerli'] ?? 0,
            'isbasi_eksik' => $satirlar->where('isbasi', false)->count(),
            'uyum' => $toplam ? (int) round($uygun * 100 / $toplam) : null,
        ];
    }
}
