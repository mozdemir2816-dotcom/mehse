<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * İSG Ceza ve Tebliğ Tutanağı — isgpratik 79-80.jpg.
 */
class CezaTebligTutanagi extends Model
{
    use HasFactory;

    protected $table = 'ceza_teblig_tutanaklari';

    protected $guarded = ['id'];

    protected $casts = [
        'tutanak_tarihi' => 'date',
        'ise_giris_tarihi' => 'date',
        'olay_tarihi' => 'date',
        'teblig_tarihi' => 'date',
        'taniklar' => 'array',
        'ihlaller' => 'array',
        'fotograflar' => 'array',
    ];

    protected static function booted(): void
    {
        static::saving(function (CezaTebligTutanagi $t): void {
            $t->tutanak_no ??= \App\Support\BelgeNumarasi::sonraki(static::class, 'tutanak_no', 'CT-'.now()->format('Y').'-', 3);
        });
    }

    public function firma(): BelongsTo
    {
        return $this->belongsTo(Firma::class);
    }

    public function istihdamSekliEtiketi(): string
    {
        return match ($this->istihdam_sekli) {
            'alt_isveren' => 'Alt İşveren (Taşeron) Çalışanı',
            'gecici_gorevli' => 'Geçici Görevli Çalışan',
            default => 'Kadrolu Çalışan',
        };
    }

    public function yaptirimEtiketi(): string
    {
        return \App\Support\IsgVerisi::al('ceza_teblig.yaptirimlar.'.$this->yaptirim.'.ad', $this->yaptirim) ?? '—';
    }
}
