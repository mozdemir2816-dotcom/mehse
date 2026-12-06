<?php

namespace App\Support;

use App\Models\Firma;
use App\Models\TatbikatTutanagi;
use Illuminate\Support\Carbon;

/**
 * İşyerlerinde Acil Durumlar Hakkında Yönetmelik Md.13 tatbikat periyodu hesaplayıcısı:
 *  - Maden işyerleri (NACE 05–09): en geç 6 ayda bir (Md.13/2).
 *  - Diğer tüm işyerleri: en geç yılda bir (12 ay — Md.13/1).
 */
class TatbikatPeriyodu
{
    public static function madenMi(?Firma $firma): bool
    {
        $nace = preg_replace('/\D/', '', (string) ($firma?->nace_kodu ?? ''));

        return strlen($nace) >= 2 && in_array(substr($nace, 0, 2), ['05', '06', '07', '08', '09'], true);
    }

    public static function periyotAy(?Firma $firma): int
    {
        return self::madenMi($firma) ? 6 : 12;
    }

    public static function periyotEtiketi(?Firma $firma): string
    {
        return self::madenMi($firma)
            ? '6 ayda bir (Maden işyeri — Md.13/2)'
            : 'Yılda en az bir (Md.13/1)';
    }

    /**
     * Firmanın en son yapılan tatbikatına göre bir sonraki zorunlu tatbikat tarihini ve
     * kalan gün / gecikme durumunu döndürür.
     *
     * @return array{
     *     maden: bool,
     *     periyot_ay: int,
     *     periyot_etiketi: string,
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
            'son_tatbikat' => $son,
            'sonraki_tatbikat' => $sonraki,
            'kalan_gun' => $kalan,
            'gecikti' => $gecikti,
            'yaklasiyor' => $yaklasiyor,
            'uyumlu' => $uyumlu,
        ];
    }
}
