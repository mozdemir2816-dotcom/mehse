<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KurtarmaEkipUyesi extends Model
{
    use HasFactory;

    protected $table = 'kurtarma_ekip_uyeleri';

    protected $guarded = ['id'];

    protected $casts = [
        'yedek_mi' => 'boolean',
    ];

    public function kurtarmaPlani(): BelongsTo
    {
        return $this->belongsTo(KurtarmaPlani::class, 'kurtarma_plani_id');
    }

    public function calisan(): BelongsTo
    {
        return $this->belongsTo(Calisan::class, 'calisan_id');
    }
}
