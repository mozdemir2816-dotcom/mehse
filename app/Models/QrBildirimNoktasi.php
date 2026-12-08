<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Firma & Bölüm Bazlı QR Ramak Kala / Tehlikeli Durum Bildirim Noktası.
 * Her nokta benzersiz bir token (/bildir/{token}) ve indirilebilir SVG/PNG QR kodu taşır.
 */
class QrBildirimNoktasi extends Model
{
    protected $table = 'qr_bildirim_noktalari';

    protected $guarded = ['id'];

    protected $casts = [
        'aktif' => 'boolean',
        'bildirim_sayisi' => 'integer',
        'son_bildirim_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (QrBildirimNoktasi $n): void {
            if (blank($n->token)) {
                $n->token = static::benzersizTokenUret();
            }
        });
    }

    public static function benzersizTokenUret(): string
    {
        do {
            $token = Str::random(24);
        } while (static::query()->where('token', $token)->exists());

        return $token;
    }

    public function firma(): BelongsTo
    {
        return $this->belongsTo(Firma::class);
    }

    public function bildirimUrl(): string
    {
        return route('qr.bildir.goster', ['token' => $this->token]);
    }
}
