<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Toolbox Saha Oturumu Katılımcı Yoklama & Dijital Onay Kaydı.
 */
class ToolboxKatilimci extends Model
{
    protected $table = 'toolbox_katilimcilari';

    protected $guarded = ['id'];

    protected $casts = [
        'katildi' => 'boolean',
    ];

    public function oturum(): BelongsTo
    {
        return $this->belongsTo(ToolboxOturumu::class, 'toolbox_oturumu_id');
    }

    public function calisan(): BelongsTo
    {
        return $this->belongsTo(Calisan::class);
    }
}
