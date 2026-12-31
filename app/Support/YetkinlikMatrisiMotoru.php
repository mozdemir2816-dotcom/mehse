<?php

namespace App\Support;

use App\Models\Calisan;
use App\Models\CalisanYetkinlik;
use App\Models\Firma;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * Personel İSG Yetkinlik Matrisi Motoru (Faz 2.2 — Öner Daş P1 Entegrasyonu).
 *
 * - 18 İSG Yetkinliği (RG 02.04.2026 / 33212 periyotları & 6331 dayanakları)
 * - 16 Hazır Görev Rol Şablonu
 * - MEHSE'deki mevcut Eğitim, Sağlık Muayenesi (KVKK-güvenli), MYK/SRC/Operatörlük,
 *   Acil Durum Ekip Üyeliği ve KKD Zimmet kayıtlarıyla otomatik senkronizasyon
 * - Canlı Acil Durum Ekip Yeterlilik Doğrulayıcısı (ADHY m.11 + İlkyardım Yön. m.19)
 * - Kronolojik Yenileme Takvimi (geciken & ≤90 gün yaklaşan yetkinlikler)
 */
class YetkinlikMatrisiMotoru
{
    public const YAKLASMA_GUN = 30;

    public const TAKVIM_UFUK_GUN = 90;

    /** 18 İSG Yetkinliği */
    public const YETKINLIKLER = [
        'ise_baslama' => [
            'ad' => 'İşe Başlama / Oryantasyon',
            'kisa' => 'İşe Başlama',
            'periyot_ay' => null, // tek seferlik (süresiz)
            'suresiz' => true,
            'dayanak' => 'İSG Eğitimleri Yön. m.6 (İşe başlamadan önce en az 2 saat)',
        ],
        'temel_isg' => [
            'ad' => 'Temel İSG Eğitimi',
            'kisa' => 'Temel İSG',
            'periyot_ay' => 'tehlike_egitim', // RG 02.04.2026/33212: Çok:12ay/16sa, Tehlikeli:24ay/12sa, Az:36ay/8sa
            'suresiz' => false,
            'dayanak' => '6331 m.17 & RG 02.04.2026/33212 (1 / 2 / 3 yıl)',
        ],
        'saglik_muayene' => [
            'ad' => 'Periyodik Sağlık Muayenesi (EK-2)',
            'kisa' => 'Sağlık EK-2',
            'periyot_ay' => 'tehlike_muayene', // Çok:12ay, Tehlikeli:36ay, Az:60ay
            'suresiz' => false,
            'dayanak' => '6331 m.15 & İşyeri Hekimi Yön. m.9/2-c (1 / 3 / 5 yıl)',
        ],
        'myk_mesleki' => [
            'ad' => 'MYK / Mesleki Yeterlilik Belgesi',
            'kisa' => 'MYK',
            'periyot_ay' => 60,
            'suresiz' => false,
            'dayanak' => '5544 s.K. & 6331 m.17/3 (Tehlikeli/Çok Tehlikeli meslekler)',
        ],
        'ilkyardim' => [
            'ad' => 'Sertifikalı İlkyardımcı',
            'kisa' => 'İlkyardım',
            'periyot_ay' => 36,
            'suresiz' => false,
            'dayanak' => 'İlkyardım Yönetmeliği m.19 (3 yılda bir güncelleme)',
        ],
        'sondurme_ekibi' => [
            'ad' => 'Yangın Söndürme Ekibi',
            'kisa' => 'Söndürme',
            'periyot_ay' => 12,
            'suresiz' => false,
            'dayanak' => 'ADHY m.11 & 31.12.2026 Değişikliği (Yıllık tatbikat)',
        ],
        'kurtarma_ekibi' => [
            'ad' => 'Arama / Kurtarma / Tahliye Ekibi',
            'kisa' => 'Kurtarma',
            'periyot_ay' => 12,
            'suresiz' => false,
            'dayanak' => 'ADHY m.11 (Destek elemanı görevlendirme & eğitim)',
        ],
        'koruma_ekibi' => [
            'ad' => 'Koruma / Haberleşme Ekibi',
            'kisa' => 'Koruma',
            'periyot_ay' => 12,
            'suresiz' => false,
            'dayanak' => 'ADHY m.11 (Destek elemanı görevlendirme)',
        ],
        'yuksekte_calisma' => [
            'ad' => 'Yüksekte Çalışma Eğitimi',
            'kisa' => 'Yüksekte Ç.',
            'periyot_ay' => 12,
            'suresiz' => false,
            'dayanak' => 'Yapı İşlerinde İSG Yön. & 6331 m.17 (Uygulamalı yıllık yenileme)',
        ],
        'kapali_alan' => [
            'ad' => 'Kapalı / Kısıtlı Alan Çalışması',
            'kisa' => 'Kapalı Alan',
            'periyot_ay' => 12,
            'suresiz' => false,
            'dayanak' => '6331 m.17 (Gaz ölçümü, gözcü & kurtarma yetkinliği)',
        ],
        'loto_eked' => [
            'ad' => 'Enerji İzolasyonu (LOTO / EKED)',
            'kisa' => 'LOTO',
            'periyot_ay' => 24,
            'suresiz' => false,
            'dayanak' => 'İş Ekipmanları Yön. (Kilitleme-etiketleme yetkisi)',
        ],
        'operatorluk_vinc' => [
            'ad' => 'Forklift / Vinç / İş Makinesi Operatörlüğü',
            'kisa' => 'Operatörlük',
            'periyot_ay' => 60,
            'suresiz' => false,
            'dayanak' => 'MEB Operatörlük Belgesi & İş Ekipmanları Yön.',
        ],
        'src_psikoteknik' => [
            'ad' => 'SRC & Psikoteknik Belgesi',
            'kisa' => 'SRC/Psiko',
            'periyot_ay' => 60,
            'suresiz' => false,
            'dayanak' => 'Karayolları Taşıma Yön. (5 yılda bir)',
        ],
        'sicak_calisma' => [
            'ad' => 'Sıcak İş / Kaynak & Yangın Gözcülüğü',
            'kisa' => 'Sıcak İş',
            'periyot_ay' => 12,
            'suresiz' => false,
            'dayanak' => 'Binaların Yangından Korunması Yön. & PTW',
        ],
        'elektrik_ekat' => [
            'ad' => 'Yetkili Elektrikçi / EKAT',
            'kisa' => 'EKAT/Elek.',
            'periyot_ay' => 60,
            'suresiz' => false,
            'dayanak' => 'Elektrik Kuvvetli Akım Tesisleri Yönetmeliği',
        ],
        'kimyasal_gbf' => [
            'ad' => 'Kimyasal Güvenlik & GBF (SDS) Eğitimi',
            'kisa' => 'Kimyasal',
            'periyot_ay' => 24,
            'suresiz' => false,
            'dayanak' => 'Kimyasal Maddelerle Çalışmalarda İSG Yön. m.9',
        ],
        'hijyen_belgesi' => [
            'ad' => 'MEB Hijyen Eğitimi Belgesi',
            'kisa' => 'Hijyen',
            'periyot_ay' => null,
            'suresiz' => true,
            'dayanak' => 'Hijyen Eğitimi Yönetmeliği (05.07.2013/28698 RG)',
        ],
        'kkd_kullanim' => [
            'ad' => 'KKD Doğru Kullanım & Zimmet Onayı',
            'kisa' => 'KKD',
            'periyot_ay' => 12,
            'suresiz' => false,
            'dayanak' => 'KKD\'lerin İşyerlerinde Kullanılması Hk. Yön. m.8',
        ],
    ];

    /** 16 Hazır Görev Rol Şablonu */
    public const ROL_SABLONLARI = [
        'ofis_idari' => [
            'ad' => 'Ofis / İdari Personel',
            'yetkinlikler' => ['ise_baslama', 'temel_isg', 'saglik_muayene'],
        ],
        'genel_uretim' => [
            'ad' => 'Genel Üretim / Atölye Operatörü',
            'yetkinlikler' => ['ise_baslama', 'temel_isg', 'saglik_muayene', 'myk_mesleki', 'kkd_kullanim'],
        ],
        'kaynakci' => [
            'ad' => 'Kaynakçı / Sıcak İş Operatörü',
            'yetkinlikler' => ['ise_baslama', 'temel_isg', 'saglik_muayene', 'myk_mesleki', 'sicak_calisma', 'kkd_kullanim'],
        ],
        'elektrikci' => [
            'ad' => 'Bakım Elektrikçisi / Yetkili Elektrikçi',
            'yetkinlikler' => ['ise_baslama', 'temel_isg', 'saglik_muayene', 'myk_mesleki', 'elektrik_ekat', 'loto_eked', 'yuksekte_calisma', 'kkd_kullanim'],
        ],
        'mekanik_bakim' => [
            'ad' => 'Mekanik Bakım Teknisyeni (LOTO)',
            'yetkinlikler' => ['ise_baslama', 'temel_isg', 'saglik_muayene', 'myk_mesleki', 'loto_eked', 'sicak_calisma', 'kkd_kullanim'],
        ],
        'yuksekte_montaj' => [
            'ad' => 'Yüksekte Çalışan / Çelik Montaj / İskele',
            'yetkinlikler' => ['ise_baslama', 'temel_isg', 'saglik_muayene', 'myk_mesleki', 'yuksekte_calisma', 'kkd_kullanim'],
        ],
        'kapali_alan_ekibi' => [
            'ad' => 'Kapalı Alan / Tank / Kuyu Çalışanı',
            'yetkinlikler' => ['ise_baslama', 'temel_isg', 'saglik_muayene', 'kapali_alan', 'loto_eked', 'kimyasal_gbf', 'kkd_kullanim'],
        ],
        'forklift_vinc_operatoru' => [
            'ad' => 'Forklift / Vinç / İş Makinesi Operatörü',
            'yetkinlikler' => ['ise_baslama', 'temel_isg', 'saglik_muayene', 'operatorluk_vinc', 'src_psikoteknik', 'kkd_kullanim'],
        ],
        'sofor_lojistik' => [
            'ad' => 'Şoför / Lojistik / Sevkiyat Personeli',
            'yetkinlikler' => ['ise_baslama', 'temel_isg', 'saglik_muayene', 'src_psikoteknik', 'kkd_kullanim'],
        ],
        'kimyasal_depo' => [
            'ad' => 'Kimyasal / Boyahane / Laboratuvar',
            'yetkinlikler' => ['ise_baslama', 'temel_isg', 'saglik_muayene', 'kimyasal_gbf', 'kkd_kullanim'],
        ],
        'gida_yemekhane' => [
            'ad' => 'Gıda Üretim / Mutfak / Yemekhane',
            'yetkinlikler' => ['ise_baslama', 'temel_isg', 'saglik_muayene', 'hijyen_belgesi', 'kkd_kullanim'],
        ],
        'santiye_kalip_demir' => [
            'ad' => 'Şantiye Kalıp / Demir / İnşaat Ustası',
            'yetkinlikler' => ['ise_baslama', 'temel_isg', 'saglik_muayene', 'myk_mesleki', 'yuksekte_calisma', 'kkd_kullanim'],
        ],
        'temizlik_destek' => [
            'ad' => 'Temizlik & Tesis Destek Personeli',
            'yetkinlikler' => ['ise_baslama', 'temel_isg', 'saglik_muayene', 'kimyasal_gbf', 'hijyen_belgesi', 'kkd_kullanim'],
        ],
        'guvenlik_gorevlisi' => [
            'ad' => 'Özel Güvenlik / Kapı Kontrol',
            'yetkinlikler' => ['ise_baslama', 'temel_isg', 'saglik_muayene', 'ilkyardim', 'koruma_ekibi'],
        ],
        'formen_saha_sefi' => [
            'ad' => 'Formen / Vardiya Amiri / Saha Şefi',
            'yetkinlikler' => ['ise_baslama', 'temel_isg', 'saglik_muayene', 'loto_eked', 'yuksekte_calisma', 'sondurme_ekibi', 'kurtarma_ekibi', 'kkd_kullanim'],
        ],
        'acil_durum_destek' => [
            'ad' => 'Acil Durum Destek Elemanı / İlkyardımcı',
            'yetkinlikler' => ['ise_baslama', 'temel_isg', 'saglik_muayene', 'ilkyardim', 'sondurme_ekibi', 'kurtarma_ekibi', 'koruma_ekibi'],
        ],
    ];

    /** RG 02.04.2026 / 33212 & 6331 tehlike sınıfına göre geçerlilik süresi (ay) */
    public static function periyotAyi(string $yetkinlikKodu, ?string $tehlikeSinifi): ?int
    {
        $meta = self::YETKINLIKLER[$yetkinlikKodu] ?? null;
        if (! $meta) {
            return null;
        }

        $p = $meta['periyot_ay'];
        if ($p === 'tehlike_egitim') {
            return IsIzinUygunlukKontrol::egitimGecerlilikYili($tehlikeSinifi) * 12;
        }
        if ($p === 'tehlike_muayene') {
            return IsIzinUygunlukKontrol::muayeneGecerlilikYili($tehlikeSinifi) * 12;
        }

        return is_int($p) ? $p : null;
    }

    /** RG 02.04.2026 / 33212 temel İSG eğitim saat & periyot bilgisi */
    public static function rg2026EgitimOzeti(?string $tehlikeSinifi): string
    {
        return match ($tehlikeSinifi) {
            'cok_tehlikeli' => 'Çok Tehlikeli: Yılda 1 kez · En az 16 saat (RG 02.04.2026/33212)',
            'tehlikeli' => 'Tehlikeli: 2 yılda 1 kez · En az 12 saat (RG 02.04.2026/33212)',
            default => 'Az Tehlikeli: 3 yılda 1 kez · En az 8 saat (RG 02.04.2026/33212)',
        };
    }

    /**
     * Bir firmanın tam Çalışan × 18 Yetkinlik Matrisini, Acil Durum Ekip Yeterliliğini
     * ve Kronolojik Yenileme Takvimini tek seferde (N+1 olmadan) hesaplar.
     */
    public static function matris(Firma $firma, ?Carbon $referans = null): array
    {
        $bugun = ($referans ?? Carbon::today())->copy()->startOfDay();
        $sinif = $firma->tehlike_sinifi ?: 'tehlikeli';

        $calisanlar = $firma->calisanlar()
            ->where('aktif', true)
            ->with([
                'egitimKayitlari:id,calisan_id,tur,tarih',
                // KVKK: yalnızca tarih ve tür seçilir; tıbbi not/tanı ASLA okunmaz.
                'muayeneFormlari:id,calisan_id,muayene_tarihi,muayene_turu',
                'acilEkipUyelikleri.ekip',
                'kkdZimmetleri:id,calisan_id,durum,teslim_tarihi,yenileme_tarihi,son_kullanma',
            ])
            ->orderBy('ad_soyad')
            ->get();

        $kayitHaritasi = Schema::hasTable('calisan_yetkinlikleri')
            ? CalisanYetkinlik::query()
                ->where('firma_id', $firma->id)
                ->get()
                ->groupBy('calisan_id')
                ->map(fn (Collection $g) => $g->keyBy('yetkinlik_kodu'))
            : collect();

        $satirlar = [];
        $toplamZorunlu = 0;
        $uygunZorunlu = 0;
        $gecikmisSayisi = 0;
        $eksikSayisi = 0;
        $yaklasanSayisi = 0;
        $yenilemeTakvimi = [];

        foreach ($calisanlar as $c) {
            $uygunluk = IsIzinUygunlukKontrol::calisanDurumu($c, $sinif, $bugun);
            $cKayitlar = $kayitHaritasi->get($c->id, collect());
            $hucreler = [];

            foreach (self::YETKINLIKLER as $kod => $meta) {
                /** @var CalisanYetkinlik|null $manuel */
                $manuel = $cKayitlar->get($kod);
                $hucre = static::hucreHesapla($c, $kod, $meta, $manuel, $uygunluk, $sinif, $bugun);
                $hucreler[$kod] = $hucre;

                if ($hucre['zorunlu']) {
                    $toplamZorunlu++;
                    if (in_array($hucre['durum'], ['gecerli', 'yaklasan'], true)) {
                        $uygunZorunlu++;
                    }
                    if ($hucre['durum'] === 'dolmus') {
                        $gecikmisSayisi++;
                    } elseif ($hucre['durum'] === 'eksik') {
                        $eksikSayisi++;
                    } elseif ($hucre['durum'] === 'yaklasan') {
                        $yaklasanSayisi++;
                    }
                }

                if ($hucre['bitis_tarihi'] && $hucre['kalan_gun'] !== null && $hucre['kalan_gun'] <= self::TAKVIM_UFUK_GUN) {
                    $yenilemeTakvimi[] = [
                        'calisan_id' => (int) $c->id,
                        'ad_soyad' => (string) $c->ad_soyad,
                        'gorev' => $c->gorev,
                        'yetkinlik_kodu' => $kod,
                        'yetkinlik_adi' => $meta['ad'],
                        'bitis_tarihi' => $hucre['bitis_tarihi'],
                        'kalan_gun' => (int) $hucre['kalan_gun'],
                        'durum' => $hucre['durum'],
                        'kaynak' => $hucre['kaynak'],
                    ];
                }
            }

            $cZorunlu = collect($hucreler)->where('zorunlu', true);
            $cUygun = $cZorunlu->whereIn('durum', ['gecerli', 'yaklasan'])->count();
            $cOran = $cZorunlu->count() > 0 ? (int) round(($cUygun / $cZorunlu->count()) * 100) : 100;

            $satirlar[] = [
                'calisan_id' => (int) $c->id,
                'ad_soyad' => (string) $c->ad_soyad,
                'gorev' => $c->gorev ?: '—',
                'uyum_yuzde' => $cOran,
                'hucreler' => $hucreler,
            ];
        }

        usort($yenilemeTakvimi, fn (array $a, array $b) => [$a['kalan_gun'], $a['ad_soyad']] <=> [$b['kalan_gun'], $b['ad_soyad']]);

        $ekipYeterlilik = static::acilEkipYeterlilik($firma, $calisanlar->count(), $satirlar);
        $genelUyum = $toplamZorunlu > 0 ? (int) round(($uygunZorunlu / $toplamZorunlu) * 100) : 100;

        return [
            'tehlike_sinifi' => $sinif,
            'rg_egitim_ozeti' => static::rg2026EgitimOzeti($sinif),
            'calisan_sayisi' => $calisanlar->count(),
            'satirlar' => $satirlar,
            'ekip_yeterlilik' => $ekipYeterlilik,
            'yenileme_takvimi' => $yenilemeTakvimi,
            'ozet' => [
                'genel_uyum' => $genelUyum,
                'toplam_zorunlu' => $toplamZorunlu,
                'uygun_zorunlu' => $uygunZorunlu,
                'gecikmis' => $gecikmisSayisi,
                'eksik' => $eksikSayisi,
                'yaklasan' => $yaklasanSayisi,
            ],
        ];
    }

    /**
     * ADHY m.11 + İlkyardım Yön. m.19 canlı ekip yeterlilik doğrulayıcısı.
     *
     * @param  array<int, array<string, mixed>>  $satirlar
     * @return array<string, array{ad: string, gereken: int, mevcut: int, eksik: int, yeterli: bool, kural: string}>
     */
    public static function acilEkipYeterlilik(Firma $firma, int $aktifCalisanSayisi, array $satirlar): array
    {
        $n = max($aktifCalisanSayisi, (int) ($firma->calisan_sayisi ?? 0), 1);
        $sinif = $firma->tehlike_sinifi ?: 'tehlikeli';

        $destekBolen = match ($sinif) {
            'cok_tehlikeli' => 30,
            'tehlikeli' => 40,
            default => 50,
        };
        $ilkyardimBolen = match ($sinif) {
            'cok_tehlikeli' => 10,
            'tehlikeli' => 15,
            default => 20,
        };

        $gerekenDestek = (int) ceil($n / $destekBolen);
        $gerekenIlkyardim = (int) ceil($n / $ilkyardimBolen);

        $say = function (string $kod) use ($satirlar): int {
            $adet = 0;
            foreach ($satirlar as $s) {
                if (in_array($s['hucreler'][$kod]['durum'] ?? '', ['gecerli', 'yaklasan'], true)) {
                    $adet++;
                }
            }

            return $adet;
        };

        $kalemler = [
            'sondurme_ekibi' => ['ad' => 'Söndürme Ekibi', 'gereken' => $gerekenDestek, 'kural' => "Her {$destekBolen} çalışana 1 (ADHY m.11)"],
            'kurtarma_ekibi' => ['ad' => 'Kurtarma / Tahliye Ekibi', 'gereken' => $gerekenDestek, 'kural' => "Her {$destekBolen} çalışana 1 (ADHY m.11)"],
            'koruma_ekibi' => ['ad' => 'Koruma / Haberleşme Ekibi', 'gereken' => $gerekenDestek, 'kural' => "Her {$destekBolen} çalışana 1 (ADHY m.11)"],
            'ilkyardim' => ['ad' => 'Sertifikalı İlkyardımcı', 'gereken' => $gerekenIlkyardim, 'kural' => "Her {$ilkyardimBolen} çalışana 1 (İlkyardım Yön. m.19)"],
        ];

        $sonuc = [];
        foreach ($kalemler as $kod => $k) {
            $mevcut = $say($kod);
            $eksik = max(0, $k['gereken'] - $mevcut);
            $sonuc[$kod] = [
                'ad' => $k['ad'],
                'gereken' => $k['gereken'],
                'mevcut' => $mevcut,
                'eksik' => $eksik,
                'yeterli' => $eksik === 0,
                'kural' => $k['kural'],
            ];
        }

        return $sonuc;
    }

    /**
     * Çalışana 16 hazır rol şablonundan birini uygular (zorunlu yetkinlikleri oluşturur/günceller).
     */
    public static function rolSablonuUygula(Calisan $calisan, string $rolKodu): int
    {
        $sablon = self::ROL_SABLONLARI[$rolKodu] ?? null;
        if (! $sablon) {
            return 0;
        }

        $eklenen = 0;
        foreach ($sablon['yetkinlikler'] as $yKod) {
            if (! array_key_exists($yKod, self::YETKINLIKLER)) {
                continue;
            }
            $kayit = CalisanYetkinlik::firstOrNew([
                'calisan_id' => $calisan->id,
                'yetkinlik_kodu' => $yKod,
            ]);
            $kayit->firma_id = $calisan->firma_id;
            $kayit->zorunlu_mu = true;
            $kayit->save();
            $eklenen++;
        }

        return $eklenen;
    }

    /** @return array<string, mixed> */
    private static function hucreHesapla(
        Calisan $c,
        string $kod,
        array $meta,
        ?CalisanYetkinlik $manuel,
        array $uygunluk,
        string $sinif,
        Carbon $bugun,
    ): array {
        // Temel İSG, Sağlık Muayenesi ve İşe Başlama varsayılan olarak tüm çalışanlarda zorunludur
        $varsayilanZorunlu = in_array($kod, ['ise_baslama', 'temel_isg', 'saglik_muayene'], true);
        $zorunlu = $manuel !== null ? (bool) $manuel->zorunlu_mu : $varsayilanZorunlu;

        $tamamlanma = $manuel?->tamamlanma_tarihi?->copy()->startOfDay();
        $bitis = $manuel?->gecerlilik_bitis?->copy()->startOfDay();
        $kaynak = $manuel && ($tamamlanma || $bitis) ? 'Matris Kaydı' : null;

        // Manuel tarih yoksa mevcut MEHSE modüllerinden otomatik senkronize et
        if (! $tamamlanma && ! $bitis) {
            [$tamamlanma, $bitis, $kaynak, $otoZorunlu] = static::mevcutSistemdenOku($c, $kod, $uygunluk);
            if ($manuel === null && $otoZorunlu) {
                $zorunlu = true;
            }
        }

        // Bitiş tarihi yoksa ve süresiz değilse tamamlanma tarihinden periyotla türet
        if ($tamamlanma && ! $bitis && ! ($meta['suresiz'] ?? false)) {
            $periyotAy = static::periyotAyi($kod, $sinif);
            if ($periyotAy !== null) {
                $bitis = $tamamlanma->copy()->addMonthsNoOverflow($periyotAy);
            }
        }

        // Durum kararı
        if (! $tamamlanma && ! $bitis) {
            return [
                'kod' => $kod,
                'zorunlu' => $zorunlu,
                'durum' => $zorunlu ? 'eksik' : 'muaf',
                'etiket' => $zorunlu ? 'Eksik' : '—',
                'tamamlanma_tarihi' => null,
                'bitis_tarihi' => null,
                'kalan_gun' => null,
                'belge_no' => $manuel?->belge_no,
                'kurum' => $manuel?->kurum,
                'dosya_yolu' => $manuel?->dosya_yolu,
                'not' => $manuel?->not,
                'kaynak' => $kaynak,
            ];
        }

        if ($meta['suresiz'] ?? false) {
            return [
                'kod' => $kod,
                'zorunlu' => $zorunlu,
                'durum' => 'gecerli',
                'etiket' => 'Geçerli (Süresiz)',
                'tamamlanma_tarihi' => $tamamlanma,
                'bitis_tarihi' => null,
                'kalan_gun' => null,
                'belge_no' => $manuel?->belge_no,
                'kurum' => $manuel?->kurum,
                'dosya_yolu' => $manuel?->dosya_yolu,
                'not' => $manuel?->not,
                'kaynak' => $kaynak,
            ];
        }

        $kalan = $bitis ? (int) $bugun->diffInDays($bitis, false) : null;
        $durum = match (true) {
            $kalan === null => 'gecerli',
            $kalan < 0 => 'dolmus',
            $kalan <= self::YAKLASMA_GUN => 'yaklasan',
            default => 'gecerli',
        };

        $etiket = match ($durum) {
            'dolmus' => abs((int) $kalan).'g geçti',
            'yaklasan' => ((int) $kalan).'g kaldı',
            default => $bitis ? $bitis->format('d.m.Y') : 'Geçerli',
        };

        return [
            'kod' => $kod,
            'zorunlu' => $zorunlu,
            'durum' => $durum,
            'etiket' => $etiket,
            'tamamlanma_tarihi' => $tamamlanma,
            'bitis_tarihi' => $bitis,
            'kalan_gun' => $kalan,
            'belge_no' => $manuel?->belge_no,
            'kurum' => $manuel?->kurum,
            'dosya_yolu' => $manuel?->dosya_yolu,
            'not' => $manuel?->not,
            'kaynak' => $kaynak,
        ];
    }

    /**
     * Çalışan 360° Özlük Kartı (ViewCalisan) için tek çalışanın zorunlu veya kayıtlı yetkinlik listesini üretir (KVKK-güvenli).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function calisanYetkinlikOzeti(Calisan $calisan, ?Carbon $referans = null): array
    {
        $bugun = ($referans ?? Carbon::today())->copy()->startOfDay();
        $sinif = $calisan->firma?->tehlike_sinifi ?: 'tehlikeli';
        $uygunluk = IsIzinUygunlukKontrol::calisanDurumu($calisan, $sinif, $bugun);

        $manuelMap = Schema::hasTable('calisan_yetkinlikleri')
            ? ($calisan->relationLoaded('yetkinlikler')
                ? $calisan->yetkinlikler->keyBy('yetkinlik_kodu')
                : CalisanYetkinlik::query()->where('calisan_id', $calisan->id)->get()->keyBy('yetkinlik_kodu'))
            : collect();

        $liste = [];
        foreach (self::YETKINLIKLER as $kod => $meta) {
            /** @var CalisanYetkinlik|null $manuel */
            $manuel = $manuelMap->get($kod);
            $h = static::hucreHesapla($calisan, $kod, $meta, $manuel, $uygunluk, $sinif, $bugun);
            if (! $h['zorunlu'] && $h['durum'] === 'muaf') {
                continue;
            }
            $liste[] = [
                ...$h,
                'ad' => $meta['ad'],
                'kisa' => $meta['kisa'],
                'dayanak' => $meta['dayanak'],
            ];
        }

        return $liste;
    }

    /** @return array{0: ?Carbon, 1: ?Carbon, 2: ?string, 3: bool} */
    private static function mevcutSistemdenOku(Calisan $c, string $kod, array $uygunluk): array
    {
        $roller = (array) ($c->rol_etiketleri ?? []);

        return match ($kod) {
            'ise_baslama' => [
                $c->ise_giris?->copy()->startOfDay(),
                null,
                $c->ise_giris ? 'İşe Giriş Kaydı' : null,
                true,
            ],
            'temel_isg' => [
                $uygunluk['egitim']['son_tarih'],
                $uygunluk['egitim']['bitis_tarihi'],
                $uygunluk['egitim']['son_tarih'] ? 'Eğitim Kayıtları' : null,
                true,
            ],
            'saglik_muayene' => [
                $uygunluk['muayene']['son_tarih'],
                $uygunluk['muayene']['bitis_tarihi'],
                $uygunluk['muayene']['son_tarih'] ? 'EK-2 Muayene (KVKK)' : null,
                true,
            ],
            'myk_mesleki' => [
                null,
                $c->myk_gecerlilik?->copy()->startOfDay(),
                $c->myk_gecerlilik ? 'Çalışan Kartı (MYK)' : null,
                (bool) $c->agir_tehlikeli_iste || $c->myk_gecerlilik !== null,
            ],
            'operatorluk_vinc' => [
                null,
                $c->operatorluk_gecerlilik?->copy()->startOfDay(),
                $c->operatorluk_gecerlilik ? 'Çalışan Kartı (Operatörlük)' : null,
                $c->operatorluk_gecerlilik !== null || in_array('forklift', $roller, true) || in_array('vinc', $roller, true),
            ],
            'src_psikoteknik' => [
                null,
                collect([$c->src_gecerlilik, $c->psikoteknik_gecerlilik])->filter()->sort()->first()?->copy()->startOfDay(),
                ($c->src_gecerlilik || $c->psikoteknik_gecerlilik) ? 'Çalışan Kartı (SRC/Psiko)' : null,
                $c->src_gecerlilik !== null || $c->psikoteknik_gecerlilik !== null,
            ],
            'ilkyardim' => static::acilEkipKaydiOku($c, ['ilk_yardim', 'ilkyardim']),
            'sondurme_ekibi' => static::acilEkipKaydiOku($c, ['sondurme']),
            'kurtarma_ekibi' => static::acilEkipKaydiOku($c, ['kurtarma', 'tahliye']),
            'koruma_ekibi' => static::acilEkipKaydiOku($c, ['koruma', 'haberlesme']),
            'kkd_kullanim' => static::kkdKaydiOku($c),
            default => [null, null, null, false],
        };
    }

    /** @param array<int, string> $turler @return array{0: ?Carbon, 1: ?Carbon, 2: ?string, 3: bool} */
    private static function acilEkipKaydiOku(Calisan $c, array $turler): array
    {
        $uye = $c->acilEkipUyelikleri->first(function ($u) use ($turler): bool {
            $tur = mb_strtolower((string) ($u->ekip?->tur ?? ''), 'UTF-8');

            return in_array($tur, $turler, true);
        });

        if (! $uye) {
            return [null, null, null, false];
        }

        $tamamlanma = $uye->belge_tarihi?->copy()->startOfDay() ?? $uye->created_at?->copy()->startOfDay();
        $bitis = $uye->belgeBitisTarihi()?->copy()->startOfDay() ?? $tamamlanma?->copy()->addYear();

        return [$tamamlanma, $bitis, 'Acil Durum Ekipleri', true];
    }

    /** @return array{0: ?Carbon, 1: ?Carbon, 2: ?string, 3: bool} */
    private static function kkdKaydiOku(Calisan $c): array
    {
        $aktif = $c->kkdZimmetleri->where('durum', 'teslim_edildi')->sortByDesc('teslim_tarihi')->first();
        if (! $aktif) {
            return [null, null, null, false];
        }

        $teslim = $aktif->teslim_tarihi?->copy()->startOfDay();
        $vade = $aktif->vade()?->copy()->startOfDay() ?? $teslim?->copy()->addYear();

        return [$teslim, $vade, 'KKD Zimmeti', true];
    }
}
