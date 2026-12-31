<?php

namespace App\Support;

/**
 * COSHH Essentials Kimyasal Maruziyet Modelleme Motoru (Faz 3.2).
 *
 * - 33 CLP Sağlık H-Kodu (H300–H373) → otomatik Tehlike Grubu (A–E), Deri/Göz S-Grubu ve CMR tespiti
 * - Kaynama Noktası (BP) × Proses Sıcaklığı (T) → otomatik Uçuculuk hesabı
 *   (BP < 2T + 10: Yüksek · BP > 5T + 50: Düşük · arası: Orta)
 * - Doymuş Buhar Konsantrasyonu (SVC = Pa / 101325 × 10^6 ppm) & OEL katı analizi
 * - Kontrol Yaklaşımı 4 (Özel Uzman Değerlendirmesi) bloklayıcı hazırlık kapısı
 */
class CoshhMaruziyetMotoru
{
    public const ATMOSFER_BASINCI_PA = 101325.0;

    private const GRUP_ONCELIK = ['A' => 1, 'B' => 2, 'C' => 3, 'D' => 4, 'E' => 5];

    /** 33 Sağlık H-Kodu (H300–H373) → COSHH Tehlike Grubu (A–E), S-Grubu (Deri/Göz) & CMR */
    public const H_KODLARI = [
        'H300' => ['grup' => 'D', 's_grubu' => false, 'cmr' => false, 'tanim' => 'Yutulması halinde öldürücüdür'],
        'H301' => ['grup' => 'C', 's_grubu' => false, 'cmr' => false, 'tanim' => 'Yutulması halinde toksiktir'],
        'H302' => ['grup' => 'B', 's_grubu' => false, 'cmr' => false, 'tanim' => 'Yutulması halinde zararlıdır'],
        'H304' => ['grup' => 'C', 's_grubu' => false, 'cmr' => false, 'tanim' => 'Solunum yoluna nüfuzu ve yutulması halinde öldürücü olabilir'],
        'H310' => ['grup' => 'D', 's_grubu' => true, 'cmr' => false, 'tanim' => 'Cilt ile teması halinde öldürücüdür'],
        'H311' => ['grup' => 'C', 's_grubu' => true, 'cmr' => false, 'tanim' => 'Cilt ile teması halinde toksiktir'],
        'H312' => ['grup' => 'B', 's_grubu' => true, 'cmr' => false, 'tanim' => 'Cilt ile teması halinde zararlıdır'],
        'H314' => ['grup' => 'C', 's_grubu' => true, 'cmr' => false, 'tanim' => 'Ciddi cilt yanıklarına ve göz hasarına yol açar'],
        'H315' => ['grup' => 'A', 's_grubu' => true, 'cmr' => false, 'tanim' => 'Cilt tahrişine yol açar'],
        'H317' => ['grup' => 'C', 's_grubu' => true, 'cmr' => false, 'tanim' => 'Alerjik cilt reaksiyonlarına yol açabilir'],
        'H318' => ['grup' => 'C', 's_grubu' => true, 'cmr' => false, 'tanim' => 'Ciddi göz hasarına yol açar'],
        'H319' => ['grup' => 'A', 's_grubu' => true, 'cmr' => false, 'tanim' => 'Ciddi göz tahrişine yol açar'],
        'H330' => ['grup' => 'D', 's_grubu' => false, 'cmr' => false, 'tanim' => 'Solunması halinde öldürücüdür'],
        'H331' => ['grup' => 'C', 's_grubu' => false, 'cmr' => false, 'tanim' => 'Solunması halinde toksiktir'],
        'H332' => ['grup' => 'B', 's_grubu' => false, 'cmr' => false, 'tanim' => 'Solunması halinde zararlıdır'],
        'H334' => ['grup' => 'E', 's_grubu' => false, 'cmr' => false, 'tanim' => 'Solunması halinde nefes alma zorlukları, astım veya alerjiye yol açabilir'],
        'H335' => ['grup' => 'B', 's_grubu' => false, 'cmr' => false, 'tanim' => 'Solunum yolu tahrişine yol açabilir'],
        'H336' => ['grup' => 'A', 's_grubu' => false, 'cmr' => false, 'tanim' => 'Rehavete veya baş dönmesine yol açabilir'],
        'H340' => ['grup' => 'E', 's_grubu' => false, 'cmr' => true, 'tanim' => 'Genetik hasara yol açabilir (Mutajen Kat.1)'],
        'H341' => ['grup' => 'E', 's_grubu' => false, 'cmr' => true, 'tanim' => 'Genetik hasara yol açma şüphesi var (Mutajen Kat.2)'],
        'H350' => ['grup' => 'E', 's_grubu' => false, 'cmr' => true, 'tanim' => 'Kansere yol açabilir (Kanserojen Kat.1)'],
        'H350i' => ['grup' => 'E', 's_grubu' => false, 'cmr' => true, 'tanim' => 'Solunması halinde kansere yol açabilir'],
        'H351' => ['grup' => 'D', 's_grubu' => false, 'cmr' => true, 'tanim' => 'Kansere yol açma şüphesi var (Kanserojen Kat.2)'],
        'H360' => ['grup' => 'D', 's_grubu' => false, 'cmr' => true, 'tanim' => 'Doğmamış çocukta hasara veya üremeye zarar verebilir'],
        'H360D' => ['grup' => 'D', 's_grubu' => false, 'cmr' => true, 'tanim' => 'Doğmamış çocukta hasara yol açabilir'],
        'H360F' => ['grup' => 'D', 's_grubu' => false, 'cmr' => true, 'tanim' => 'Üremeye zarar verebilir'],
        'H360FD' => ['grup' => 'D', 's_grubu' => false, 'cmr' => true, 'tanim' => 'Üremeye ve doğmamış çocuğa zarar verebilir'],
        'H361' => ['grup' => 'C', 's_grubu' => false, 'cmr' => true, 'tanim' => 'Doğmamış çocukta hasara veya üremeye zarar verme şüphesi var'],
        'H362' => ['grup' => 'C', 's_grubu' => false, 'cmr' => false, 'tanim' => 'Emzirilen çocuklara zarar verebilir'],
        'H370' => ['grup' => 'C', 's_grubu' => false, 'cmr' => false, 'tanim' => 'Organlarda hasara yol açar (BHOT Tek 1)'],
        'H371' => ['grup' => 'B', 's_grubu' => false, 'cmr' => false, 'tanim' => 'Organlarda hasara yol açabilir (BHOT Tek 2)'],
        'H372' => ['grup' => 'C', 's_grubu' => false, 'cmr' => false, 'tanim' => 'Uzun süreli/tekrarlı maruziyetle organlarda hasara yol açar (BHOT Tekrar 1)'],
        'H373' => ['grup' => 'B', 's_grubu' => false, 'cmr' => false, 'tanim' => 'Uzun süreli/tekrarlı maruziyetle organlarda hasara yol açabilir (BHOT Tekrar 2)'],
    ];

    /**
     * Seçilen H-kodlarından baskın COSHH Tehlike Grubunu (A–E), S-Grubunu (Deri/Göz) ve CMR durumunu hesaplar.
     *
     * @param  array<int, string>  $kodlar
     * @return array{tehlike_grubu: string, s_grubu: bool, cmr: bool, baskin_kod: ?string, gecerli_kodlar: array<int, string>}
     */
    public static function hKodlarindanGrup(array $kodlar): array
    {
        $gecerliler = array_values(array_unique(array_filter(
            $kodlar,
            fn ($k) => is_string($k) && array_key_exists($k, self::H_KODLARI),
        )));

        $enYuksekGrup = 'A';
        $enYuksekPuan = 0;
        $baskinKod = null;
        $sGrubu = false;
        $cmr = false;

        foreach ($gecerliler as $kod) {
            $meta = self::H_KODLARI[$kod];
            $puan = self::GRUP_ONCELIK[$meta['grup']] ?? 1;
            if ($puan > $enYuksekPuan) {
                $enYuksekPuan = $puan;
                $enYuksekGrup = $meta['grup'];
                $baskinKod = $kod;
            }
            if ($meta['s_grubu']) {
                $sGrubu = true;
            }
            if ($meta['cmr']) {
                $cmr = true;
            }
        }

        return [
            'tehlike_grubu' => $enYuksekGrup,
            's_grubu' => $sGrubu,
            'cmr' => $cmr,
            'baskin_kod' => $baskinKod,
            'gecerli_kodlar' => $gecerliler,
        ];
    }

    /**
     * COSHH Essentials Kaynama Noktası (BP) × Proses Sıcaklığı (T) uçuculuk hesabı:
     *  - BP < 2T + 10 → yüksek uçuculuk
     *  - BP > 5T + 50 → düşük uçuculuk
     *  - arası        → orta uçuculuk
     *
     * @return array{ucuculuk: 'dusuk'|'orta'|'yuksek', etiket: string, esik_yuksek: float, esik_dusuk: float, aciklama: string}|null
     */
    public static function ucuculukHesapla(?float $kaynamaNoktasiC, ?float $prosesSicakligiC): ?array
    {
        if ($kaynamaNoktasiC === null || $prosesSicakligiC === null) {
            return null;
        }

        $esikYuksek = (2.0 * $prosesSicakligiC) + 10.0;
        $esikDusuk = (5.0 * $prosesSicakligiC) + 50.0;

        if ($kaynamaNoktasiC < $esikYuksek) {
            return [
                'ucuculuk' => 'yuksek',
                'etiket' => 'Yüksek Uçuculuk',
                'esik_yuksek' => round($esikYuksek, 1),
                'esik_dusuk' => round($esikDusuk, 1),
                'aciklama' => "BP ({$kaynamaNoktasiC}°C) < 2T+10 ({$esikYuksek}°C) → Yüksek uçuculuk",
            ];
        }

        if ($kaynamaNoktasiC > $esikDusuk) {
            return [
                'ucuculuk' => 'dusuk',
                'etiket' => 'Düşük Uçuculuk',
                'esik_yuksek' => round($esikYuksek, 1),
                'esik_dusuk' => round($esikDusuk, 1),
                'aciklama' => "BP ({$kaynamaNoktasiC}°C) > 5T+50 ({$esikDusuk}°C) → Düşük uçuculuk",
            ];
        }

        return [
            'ucuculuk' => 'orta',
            'etiket' => 'Orta Uçuculuk',
            'esik_yuksek' => round($esikYuksek, 1),
            'esik_dusuk' => round($esikDusuk, 1),
            'aciklama' => "{$esikYuksek}°C ≤ BP ({$kaynamaNoktasiC}°C) ≤ {$esikDusuk}°C → Orta uçuculuk",
        ];
    }

    /**
     * Doymuş Buhar Konsantrasyonu (SVC) ve Mesleki Maruziyet Sınır Değeri (OEL) katı:
     *  SVC (ppm) = (Buhar Basıncı Pa / 101325) × 10^6
     *
     * @return array{svc_ppm: float, oel_kati: ?float, seviye: string, uyari: string}|null
     */
    public static function svcVeOelHesapla(?float $buharBasinciPa, ?float $oelPpm = null): ?array
    {
        if ($buharBasinciPa === null || $buharBasinciPa < 0) {
            return null;
        }

        $svcPpm = round(($buharBasinciPa / self::ATMOSFER_BASINCI_PA) * 1_000_000.0, 1);
        $oelKati = ($oelPpm !== null && $oelPpm > 0) ? round($svcPpm / $oelPpm, 1) : null;

        if ($oelKati === null) {
            return [
                'svc_ppm' => $svcPpm,
                'oel_kati' => null,
                'seviye' => 'bilgi',
                'uyari' => 'Doymuş buhar konsantrasyonu: '.number_format($svcPpm, 1, ',', '.').' ppm (OEL girilirse sınır katı hesaplanır).',
            ];
        }

        $katFmt = number_format($oelKati, 1, ',', '.');
        [$seviye, $uyari] = match (true) {
            $oelKati >= 100.0 => ['kritik', "Kritik buharlaşma riski: SVC, OEL sınırının {$katFmt}× katı — kapalı sistem / mühendislik muhafazası ve ortam ölçümü zorunludur."],
            $oelKati >= 10.0 => ['yuksek', "Yüksek buharlaşma riski: SVC, OEL sınırının {$katFmt}× katı — yerel egzoz havalandırması (LEV) gereklidir."],
            $oelKati >= 1.0 => ['orta', "Orta risk: SVC, OEL sınırının {$katFmt}× katı — genel/yerel havalandırma kontrol edilmelidir."],
            default => ['dusuk', "Düşük buharlaşma riski: SVC ({$katFmt}× OEL) sınır değerin altında."],
        };

        return [
            'svc_ppm' => $svcPpm,
            'oel_kati' => $oelKati,
            'seviye' => $seviye,
            'uyari' => $uyari,
        ];
    }

    /**
     * Kontrol Yaklaşımı 4 bloklayıcı özel değerlendirme kapısı ve tam satır özeti.
     *
     * @param  array<string, mixed>  $satir
     * @return array{
     *     h_ozet: ?array<string, mixed>,
     *     ucuculuk_ozet: ?array<string, mixed>,
     *     svc_ozet: ?array<string, mixed>,
     *     yaklasim: int,
     *     ca4_blokaj: bool,
     *     ca4_mesaj: ?string
     * }
     */
    public static function satirAnaliz(array $satir, int $yaklasim): array
    {
        $hKodlari = is_array($satir['h_kodlari'] ?? null) ? $satir['h_kodlari'] : [];
        $hOzet = $hKodlari !== [] ? static::hKodlarindanGrup($hKodlari) : null;

        $bp = is_numeric($satir['kaynama_noktasi_c'] ?? null) ? (float) $satir['kaynama_noktasi_c'] : null;
        $t = is_numeric($satir['proses_sicakligi_c'] ?? null) ? (float) $satir['proses_sicakligi_c'] : null;
        $ucuculukOzet = static::ucuculukHesapla($bp, $t);

        $vp = is_numeric($satir['buhar_basinci_pa'] ?? null) ? (float) $satir['buhar_basinci_pa'] : null;
        $oel = is_numeric($satir['oel_ppm'] ?? null) ? (float) $satir['oel_ppm'] : null;
        $svcOzet = static::svcVeOelHesapla($vp, $oel);

        $ca4Blokaj = $yaklasim >= 4;
        $ca4Mesaj = $ca4Blokaj
            ? 'KONTROL YAKLAŞIMI 4 — Standart havalandırma/KKD tek başına yeterli değildir. İkame, tam kapalı sistem, iş hijyeni ölçümü ve yetkili uzman özel değerlendirmesi (CMR ise 40 yıl sağlık/maruziyet kaydı) zorunludur.'
            : null;

        return [
            'h_ozet' => $hOzet,
            'ucuculuk_ozet' => $ucuculukOzet,
            'svc_ozet' => $svcOzet,
            'yaklasim' => $yaklasim,
            'ca4_blokaj' => $ca4Blokaj,
            'ca4_mesaj' => $ca4Mesaj,
        ];
    }
}
