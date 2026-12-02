<?php

namespace App\Models;

use App\Support\SaglikGuvenlikPlaniUretici;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Yapı İşlerinde İSG Yönetmeliği (m.5, m.7, m.8, Ek-1, Ek-2, Ek-3) kapsamında
 * firmaya kayıtlı, revize edilebilir Sağlık ve Güvenlik Planı (SGP).
 */
class SaglikGuvenlikPlani extends Model
{
    use HasFactory;

    protected $table = 'saglik_guvenlik_planlari';

    protected $guarded = ['id'];

    protected $casts = [
        'hazirlama_tarihi' => 'date',
        'proje_baslama_tarihi' => 'date',
        'proje_bitis_tarihi' => 'date',
        'ek3_zorunlu' => 'boolean',
        'alt_isverenler' => 'array',
        'kendi_namina_calisanlar' => 'array',
        'fazlar' => 'array',
    ];

    protected static function booted(): void
    {
        static::saving(function (SaglikGuvenlikPlani $sgp): void {
            $sure = max(1, (int) ($sgp->tahmini_sure_gun ?: 90));
            $calisan = max(1, (int) ($sgp->azami_calisan ?: 1));
            $yevmiye = max(1, (int) ($sgp->toplam_yevmiye ?: ($sure * $calisan)));
            $sgp->tahmini_sure_gun = $sure;
            $sgp->azami_calisan = $calisan;
            $sgp->toplam_yevmiye = $yevmiye;
            $sgp->ek3_zorunlu = SaglikGuvenlikPlaniUretici::ek3BildirimZorunluMu($sure, $calisan, $yevmiye);
        });
    }

    public function firma(): BelongsTo
    {
        return $this->belongsTo(Firma::class);
    }

    public static function sonrakiDokumanNo(Firma $firma): string
    {
        $onEk = 'SGP-'.now()->format('Y').'-';
        $enBuyuk = static::where('firma_id', $firma->id)->where('dokuman_no', 'like', $onEk.'%')->pluck('dokuman_no')
            ->map(fn (string $no) => (int) substr($no, strlen($onEk)))->max();

        return $onEk.str_pad((string) ((int) $enBuyuk + 1), 3, '0', STR_PAD_LEFT);
    }

    public function arsivMi(): bool
    {
        return $this->durum === 'arsiv';
    }
}
