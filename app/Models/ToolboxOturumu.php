<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * 5 Dakikalık İş Başı İSG Konuşması (Toolbox Talk) Saha Oturumu.
 */
class ToolboxOturumu extends Model
{
    use SoftDeletes;

    protected $table = 'toolbox_oturumlari';

    protected $guarded = ['id'];

    protected $casts = [
        'tarih' => 'date',
        'sure_dk' => 'integer',
        'konusma_maddeleri' => 'array',
        'sorulacak_sorular' => 'array',
    ];

    public const DURUMLAR = [
        'taslak' => 'Taslak',
        'tamamlandi' => 'Tamamlandı',
    ];

    public function firma(): BelongsTo
    {
        return $this->belongsTo(Firma::class);
    }

    public function olusturan(): BelongsTo
    {
        return $this->belongsTo(User::class, 'olusturan_id');
    }

    public function katilimcilar(): HasMany
    {
        return $this->hasMany(ToolboxKatilimci::class, 'toolbox_oturumu_id');
    }

    public function durumEtiketi(): string
    {
        return self::DURUMLAR[$this->durum] ?? $this->durum;
    }
}
