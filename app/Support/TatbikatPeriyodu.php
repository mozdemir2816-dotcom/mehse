<?php

namespace App\Support;

use App\Models\Firma;
use App\Models\TatbikatTutanagi;
use Illuminate\Support\Carbon;

/**
 * İşyerlerinde Acil Durumlar Hakkında Yönetmelik (31.12.2026 değişikliği dahil)
 * tatbikat periyodu ve OED kapsam hesaplayıcısı:
 *  - Maden işyerleri (NACE 05–09): en geç 6 ayda bir (Md.13/2).
 *  - Yangın Tatbikatı: her yıl (en geç 12 ayda bir).
 *  - Diğer Acil Durum Tatbikatları: tehlike sınıfına göre
 *    Çok Tehlikeli 2 yılda bir, Tehlikeli 4 yılda bir, Az Tehlikeli 6 yılda bir.
 *  - OED (Otomatik Eksternal Defibrilatör): çalışan sayısı ≥ 100 işyerlerinde zorunlu kapsam.
 */
class TatbikatPeriyodu
{
    public static function madenMi(?Firma $firma): bool
    {
        $nace = preg_replace('/\D/', '', (string) ($firma?->nace_kodu ?? ''));

        return strlen($nace) >= 2 && in_array(substr($nace, 0, 2), ['05', '06', '07', '08', '09'], true);
    }

    /** Yangın tatbikatı / maden periyodu (ay): maden 6 ay, diğer tüm işyerleri 12 ay. */
    public static function periyotAy(?Firma $firma): int
    {
        return self::madenMi($firma) ? 6 : 12;
    }

    /** Diğer acil durum tatbikatları periyodu (yıl): Çok Tehlikeli 2, Tehlikeli 4, Az Tehlikeli 6 yıl. */
    public static function digerPeriyotYil(?Firma $firma): int
    {
        return match ($firma?->tehlike_sinifi) {
            'cok_tehlikeli' => 2,
            'tehlikeli' => 4,
            default => 6,
        };
    }

    public static function yanginEtiketi(?Firma $firma): string
    {
        return self::madenMi($firma)
            ? '6 Ayda Bir (Maden — Md.13/2)'
            : 'Her Yıl (En Geç 12 Ayda Bir)';
    }

    public static function digerEtiketi(?Firma $firma): string
    {
        if (self::madenMi($firma)) {
            return '6 Ayda Bir (Maden — Md.13/2)';
        }

        $yil = self::digerPeriyotYil($firma);
        $sinif = $firma ? $firma->tehlikeSinifiEtiketi() : 'Az Tehlikeli';

        return "{$yil} Yılda Bir ({$sinif})";
    }

    public static function periyotEtiketi(?Firma $firma): string
    {
        return self::madenMi($firma)
            ? '6 ayda bir (Maden işyeri — Md.13/2)'
            : 'Yangın: Her yıl (12 ay) · Diğer acil durumlar: '.self::digerPeriyotYil($firma).' yılda bir (31.12.2026 ADHY)';
    }

    /** 31.12.2026 ADHY değişikliği: 100 ve üzeri çalışanlı işyerlerinde OED kapsamı. */
    public static function oedZorunluMu(?Firma $firma): bool
    {
        return (int) ($firma?->calisan_sayisi ?? 0) >= 100;
    }

    /**
     * 31.12.2026 ADHY OED kademeli yürürlük tarihi:
     *  - 500+ çalışan: 01.01.2027
     *  - 200–499 çalışan: 01.01.2028
     *  - 100–199 çalışan: 01.01.2029
     *  - <100 çalışan: kapsam dışı (null)
     */
    public static function oedYururlukTarihi(?Firma $firma): ?string
    {
        $calisan = (int) ($firma?->calisan_sayisi ?? 0);

        return match (true) {
            $calisan >= 500 => '01.01.2027',
            $calisan >= 200 => '01.01.2028',
            $calisan >= 100 => '01.01.2029',
            default => null,
        };
    }

    /** OED kademeli yürürlük bilgi notu. */
    public static function oedKademeNotu(?Firma $firma): string
    {
        $calisan = (int) ($firma?->calisan_sayisi ?? 0);

        return match (true) {
            $calisan >= 500 => '500 ve üzeri çalışan: 01.01.2027 itibarıyla zorunlu (kademeli yürürlük: 500+ → 01.01.2027, 200–499 → 01.01.2028, 100–199 → 01.01.2029)',
            $calisan >= 200 => '200–499 çalışan: 01.01.2028 itibarıyla zorunlu (kademeli yürürlük: 500+ → 01.01.2027, 200–499 → 01.01.2028, 100–199 → 01.01.2029)',
            $calisan >= 100 => '100–199 çalışan: 01.01.2029 itibarıyla zorunlu (kademeli yürürlük: 500+ → 01.01.2027, 200–499 → 01.01.2028, 100–199 → 01.01.2029)',
            default => '100 çalışan altı olduğu için OED bulundurma zorunluluğu kapsam dışındadır.',
        };
    }

    /**
     * Firmanın en son yapılan tatbikatına göre bir sonraki zorunlu tatbikat tarihini ve
     * kalan gün / gecikme durumunu döndürür.
     *
     * @return array{
     *     maden: bool,
     *     periyot_ay: int,
     *     periyot_etiketi: string,
     *     yangin_etiketi: string,
     *     diger_periyot_yil: int,
     *     diger_etiketi: string,
     *     oed_zorunlu: bool,
     *     son_tatbikat: ?Carbon,
     *     sonraki_tatbikat: ?Carbon,
     *     kalan_gun: ?int,
     *     gecikti: bool,
     *     yaklasiyor: bool,
     *     uyumlu: bool
     * }
     */
    public static function firmaOzeti(?Firma $firma, ?Carbon $sonTatbikatOverride = null): array
    {
        $maden = self::madenMi($firma);
        $ay = $maden ? 6 : 12;
        $bugun = Carbon::today();

        $son = $sonTatbikatOverride;
        if (! $son && $firma) {
            $max = TatbikatTutanagi::query()
                ->where('firma_id', $firma->id)
                ->where(fn ($q) => $q->whereNull('durum')->orWhereIn('durum', [...TatbikatTutanagi::YAPILMIS, 'tamamlandi']))
                ->whereNotNull('tatbikat_tarihi')
                ->max('tatbikat_tarihi');
            $son = $max ? Carbon::parse($max) : null;
        }

        $sonraki = $son ? $son->copy()->addMonths($ay) : null;
        $kalan = $sonraki ? (int) $bugun->diffInDays($sonraki, false) : null;
        $gecikti = $sonraki !== null && $sonraki->lt($bugun);
        $yaklasiyor = $kalan !== null && $kalan >= 0 && $kalan <= 30;
        $uyumlu = $son !== null && ! $gecikti;

        return [
            'maden' => $maden,
            'periyot_ay' => $ay,
            'periyot_etiketi' => self::periyotEtiketi($firma),
            'yangin_etiketi' => self::yanginEtiketi($firma),
            'diger_periyot_yil' => self::digerPeriyotYil($firma),
            'diger_etiketi' => self::digerEtiketi($firma),
            'oed_zorunlu' => self::oedZorunluMu($firma),
            'son_tatbikat' => $son,
            'sonraki_tatbikat' => $sonraki,
            'kalan_gun' => $kalan,
            'gecikti' => $gecikti,
            'yaklasiyor' => $yaklasiyor,
            'uyumlu' => $uyumlu,
        ];
    }
}
