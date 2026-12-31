<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KurtarmaEkipmanKontrolu extends Model
{
    use HasFactory;

    protected $table = 'kurtarma_ekipman_kontrolleri';

    protected $guarded = ['id'];

    protected $casts = [
        'zorunlu_mu' => 'boolean',
        'adet' => 'integer',
        'son_kontrol_tarihi' => 'date',
    ];

    public const DURUMLAR = [
        'var' => 'Var (Hazır)',
        'eksik' => 'Eksik',
        'gerekmiyor' => 'Gerekmiyor',
    ];

    protected static function booted(): void
    {
        static::saved(function (KurtarmaEkipmanKontrolu $kontrol): void {
            $kontrol->kurtarmaPlani?->hazirlikDurumunuGuncelle();
        });

        static::deleted(function (KurtarmaEkipmanKontrolu $kontrol): void {
            $kontrol->kurtarmaPlani?->hazirlikDurumunuGuncelle();
        });
    }

    public function kurtarmaPlani(): BelongsTo
    {
        return $this->belongsTo(KurtarmaPlani::class, 'kurtarma_plani_id');
    }
}
