<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Meta WhatsApp Business Cloud API gönderim günlüğü (`whatsapp_loglari`).
 *
 * KVKK gereği bu tabloda sağlık tanısı, tetkik sonucu, EK-2 içeriği veya T.C. kimlik no saklanmaz;
 * yalnızca gönderim durumu, tür, şablon adı ve Meta mesaj kimliği tutulur.
 */
class WhatsAppLogu extends Model
{
    protected $table = 'whatsapp_loglari';

    public const DURUM_GONDERILDI = 'gonderildi';

    public const DURUM_BASARISIZ = 'basarisiz';

    public const DURUM_ATLANDI = 'atlandi';

    public const TURLER = [
        'dof' => 'DÖF Termin',
        'teblig' => 'İşveren Tebliği',
        'egitim' => 'Eğitim Yenileme',
        'periyodik' => 'Periyodik Kontrol',
        'muayene' => 'Periyodik Muayene',
        'test' => 'Test Mesajı',
    ];

    protected $guarded = ['id'];

    protected $casts = [
        'firma_id' => 'integer',
    ];

    public function firma(): BelongsTo
    {
        return $this->belongsTo(Firma::class, 'firma_id')->withoutGlobalScope('gorunurluk');
    }

    /** Aynı gün aynı dedup anahtarıyla gönderilmiş veya atlanmış kayıt varsa mükerrer gönderimi engeller. */
    public static function bugunIslendiMi(string $dedupAnahtari, ?Carbon $gun = null): bool
    {
        $referans = ($gun ? $gun->copy() : now('Europe/Istanbul'));
        $baslangic = $referans->copy()->startOfDay()->utc();
        $bitis = $referans->copy()->endOfDay()->utc();

        return static::query()
            ->where('dedup_anahtari', $dedupAnahtari)
            ->whereIn('durum', [self::DURUM_GONDERILDI, self::DURUM_ATLANDI])
            ->whereBetween('created_at', [$baslangic, $bitis])
            ->exists();
    }

    public function turEtiketi(): string
    {
        return self::TURLER[$this->tur] ?? ucfirst((string) $this->tur);
    }

    public static function telefonMaskele(?string $telefon): string
    {
        $temiz = preg_replace('/\D+/', '', (string) $telefon) ?? '';
        if (strlen($temiz) < 7) {
            return $telefon ? '***' : '—';
        }

        return substr($temiz, 0, 5).'***'.substr($temiz, -4);
    }
}
