<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Tebliğ Kanıt Ekleri — public olmayan (local) diskte SHA-256 özetiyle saklanır.
 * Bağlı tebliğ gönderildikten sonra ek güncellenemez veya silinemez.
 */
class TebligEki extends Model
{
    protected $table = 'teblig_ekleri';

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected $casts = [
        'file_size' => 'integer',
        'created_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(function (TebligEki $ek): void {
            if ($ek->teblig && ! $ek->teblig->taslakMi()) {
                throw new LogicException('Gönderilmiş tebliğin ekleri değiştirilemez.');
            }
        });

        static::deleting(function (TebligEki $ek): void {
            if ($ek->teblig && ! $ek->teblig->taslakMi()) {
                throw new LogicException('Gönderilmiş tebliğin ekleri silinemez.');
            }
        });
    }

    public function teblig(): BelongsTo
    {
        return $this->belongsTo(Teblig::class, 'teblig_id');
    }
}
