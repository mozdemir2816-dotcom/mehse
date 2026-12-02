<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 7126 sayılı Sivil Savunma Kanunu ve 6/3150 sayılı Tüzük uyarınca kalıcı
 * Sivil Savunma Planı kaydı (revizyon, 7 servis, sığınak/tahliye, PDF & Word).
 */
class SivilSavunmaPlani extends Model
{
    protected $table = 'sivil_savunma_planlari';

    protected $guarded = ['id'];

    public const DURUMLAR = [
        'taslak' => 'Taslak',
        'yururlukte' => 'Yürürlükte',
        'arsiv' => 'Arşiv',
    ];

    protected $casts = [
        'hazirlama_tarihi' => 'date',
        'gecerlilik_tarihi' => 'date',
        'onay_tarihi' => 'date',
        'calisan_sayisi' => 'integer',
        'vardiya_sayisi' => 'integer',
        'servisler' => 'array',
        'onemli_evraklar' => 'array',
        'acil_telefonlar' => 'array',
    ];

    protected static function booted(): void
    {
        static::saving(function (SivilSavunmaPlani $plan): void {
            $plan->belge_no ??= \App\Support\BelgeNumarasi::sonraki(static::class, 'belge_no', 'SSP-'.now()->format('Y').'-', 3);
            $plan->revizyon_no = filled($plan->revizyon_no) ? $plan->revizyon_no : '00';
        });
    }

    public function firma(): BelongsTo
    {
        return $this->belongsTo(Firma::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function durumEtiketi(): string
    {
        return self::DURUMLAR[$this->durum] ?? 'Taslak';
    }

    public function sonrakiRevizyon(): string
    {
        $mevcut = (int) preg_replace('/\D+/', '', (string) $this->revizyon_no);

        return str_pad((string) ($mevcut + 1), 2, '0', STR_PAD_LEFT);
    }
}
