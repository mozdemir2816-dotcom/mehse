<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * QR Kod ile Gelen Ramak Kala / Tehlikeli Durum Bildirimi.
 * İSG uzmanı tarafından tek tıkla resmi DÖF kaydına dönüştürülebilir (CONVERTED_TO_DOF ↔ dof_raporlari.source_near_miss_id).
 */
class RamakKalaBildirimi extends Model
{
    public const STATUS_NEW = 'NEW';

    public const STATUS_IN_REVIEW = 'IN_REVIEW';

    public const STATUS_CONVERTED_TO_DOF = 'CONVERTED_TO_DOF';

    public const STATUS_CLOSED = 'CLOSED';

    public const DURUMLAR = [
        self::STATUS_NEW => 'Yeni Bildirim',
        self::STATUS_IN_REVIEW => 'İnceleniyor',
        self::STATUS_CONVERTED_TO_DOF => "DÖF'e Dönüştürüldü",
        self::STATUS_CLOSED => 'Kapatıldı',
    ];

    protected $table = 'ramak_kala_bildirimleri';

    protected $guarded = ['id'];

    protected $casts = [
        'anonim' => 'boolean',
        'converted_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $r): void {
            if (blank($r->takip_no)) {
                $r->takip_no = \App\Support\BelgeNumarasi::sonraki(static::class, 'takip_no', 'RK-'.now()->format('Y').'-', 4);
            }
            if (blank($r->status)) {
                $r->status = self::STATUS_NEW;
            }
        });
    }

    public function firma(): BelongsTo
    {
        return $this->belongsTo(Firma::class, 'company_id');
    }

    public function qrNoktasi(): BelongsTo
    {
        return $this->belongsTo(QrBildirimNoktasi::class, 'qr_noktasi_id');
    }

    public function dof(): BelongsTo
    {
        return $this->belongsTo(DofRaporu::class, 'dof_id');
    }

    public function sahaBulgusu(): BelongsTo
    {
        return $this->belongsTo(SahaBulgusu::class, 'saha_bulgusu_id');
    }

    public function donusturen(): BelongsTo
    {
        return $this->belongsTo(User::class, 'converted_by');
    }

    public function donusturulduMu(): bool
    {
        return $this->status === self::STATUS_CONVERTED_TO_DOF || $this->dof_id !== null;
    }

    public function turEtiketi(): string
    {
        return $this->bildirim_turu === 'ramak_kala' ? 'Ramak Kala' : 'Tehlikeli Durum';
    }

    public function durumEtiketi(): string
    {
        return self::DURUMLAR[$this->status] ?? $this->status;
    }
}
