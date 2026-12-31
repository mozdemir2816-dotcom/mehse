<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Personel İSG Yetkinlik Kaydı (Çalışan × 18 Yetkinlik Matrisi).
 */
class CalisanYetkinlik extends Model
{
    protected $table = 'calisan_yetkinlikleri';

    protected $guarded = ['id'];

    protected $casts = [
        'zorunlu_mu' => 'boolean',
        'tamamlanma_tarihi' => 'date',
        'gecerlilik_bitis' => 'date',
    ];

    public function firma(): BelongsTo
    {
        return $this->belongsTo(Firma::class);
    }

    public function calisan(): BelongsTo
    {
        return $this->belongsTo(Calisan::class);
    }
}
