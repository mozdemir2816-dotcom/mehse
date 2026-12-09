<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Mükerrer gönderim koruması için periyodik İSG süre hatırlatma logu.
 * Aynı (remindable_type, remindable_id, milestone_days, expiry_date) dörtlüsü
 * için bildirim yalnızca bir kez gönderilir.
 */
class HatirlatmaLogu extends Model
{
    protected $table = 'hatirlatma_loglari';

    protected $guarded = ['id'];

    protected $casts = [
        'milestone_days' => 'integer',
        'expiry_date' => 'date',
        'channels' => 'array',
        'recipient_count' => 'integer',
        'sent_at' => 'datetime',
    ];

    public const ESIKLER = [30, 15, 7, 0];

    public function firma(): BelongsTo
    {
        return $this->belongsTo(Firma::class);
    }

    public static function gonderildiMi(string $tur, int $kayitId, int $esikGun, string $bitisTarihi): bool
    {
        return static::query()
            ->where('remindable_type', $tur)
            ->where('remindable_id', $kayitId)
            ->where('milestone_days', $esikGun)
            ->whereDate('expiry_date', $bitisTarihi)
            ->exists();
    }
}
