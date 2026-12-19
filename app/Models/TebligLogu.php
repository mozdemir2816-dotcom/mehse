<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Değiştirilemez İspat Günlüğü (Append-Only Audit Log).
 * Yalnızca INSERT izinlidir; UPDATE ve DELETE uygulama katmanında kesinlikle engellenmiştir.
 */
class TebligLogu extends Model
{
    protected $table = 'teblig_loglari';

    public const UPDATED_AT = null;

    public const OLAY_ETIKETLERI = [
        'CREATED' => 'Taslak Oluşturuldu',
        'SENT' => 'Gönderildi ve Kilitlendi (SHA-256)',
        'EMAIL_DELIVERED' => 'E-posta Bildirimi İletildi',
        'EMAIL_FAILED' => 'E-posta Bildirimi İletilemedi (Hata)',
        'SMS_SENT' => 'SMS Bildirimi Gönderildi',
        'WHATSAPP_SENT' => 'WhatsApp Bildirimi Gönderildi',
        'VIEWED' => 'İşveren Tarafından Görüntülendi',
        'OTP_SENT' => 'Tek Kullanımlık Doğrulama Kodu (OTP) Gönderildi',
        'ACKNOWLEDGED' => 'Tebellüğ Edildi / Onaylandı',
        'DISPUTED' => 'İtiraz / Şerh Kaydedildi',
        'REMINDER_SENT' => 'Otomatik Hatırlatma Gönderildi',
        'PDF_ARCHIVED' => 'Tebliğ ve Tebellüğ Belgesi (PDF) Sunucuda Arşivlendi',
        'PDF_DOWNLOADED' => 'Tebliğ ve Tebellüğ Belgesi (PDF) İndirildi',
        'MINISTRY_ESCALATED' => '6331 m.8/2 ÇSGB Bildirim Dilekçesi / İmtina Tutanağı Üretildi',
        'CANCELLED' => 'İptal / Düzeltme Tebliği Yayınlandı',
    ];

    protected $guarded = ['id'];

    protected $casts = [
        'metadata' => 'array',
        'created_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('teblig_loglari kayıtları değiştirilemez (append-only ispat günlüğü).');
        });

        static::deleting(function (): void {
            throw new LogicException('teblig_loglari kayıtları silinemez (append-only ispat günlüğü).');
        });
    }

    public function teblig(): BelongsTo
    {
        return $this->belongsTo(Teblig::class, 'teblig_id');
    }

    public function olayEtiketi(): string
    {
        if ($this->event_type === 'EMAIL_DELIVERED' && (($this->metadata['delivered'] ?? true) === false)) {
            return self::OLAY_ETIKETLERI['EMAIL_FAILED'];
        }

        return self::OLAY_ETIKETLERI[$this->event_type] ?? $this->event_type;
    }
}
