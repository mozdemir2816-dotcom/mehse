<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** İşverene gönderilen online eğitim hatırlatması kaydı (App\Support\OnlineEgitimIsverenHatirlatma). */
class EgitimIsverenHatirlatmasi extends Model
{
    protected $table = 'egitim_isveren_hatirlatmalari';

    protected $guarded = ['id'];

    protected $casts = [
        'otomatik' => 'boolean',
        'kisi_sayisi' => 'integer',
    ];

    public function firma(): BelongsTo
    {
        return $this->belongsTo(Firma::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
