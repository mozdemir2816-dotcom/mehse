<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;

/**
 * KVKK Hesap Verebilirlik & 2 Yıllık Değiştirilemez Erişim Defteri.
 * Sağlık/kaza görüntüleme, firma atölyesi erişimi ve denetim ZIP indirmelerini kaydeder.
 */
class ErisimKaydi extends Model
{
    protected $table = 'erisim_defteri';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = [
        'created_at' => 'datetime',
    ];

    public const ISLEMLER = [
        'firma_anasayfa' => 'Firma Anasayfası Görüntüleme',
        'denetim_zip' => 'Denetim Dosyası (ZIP) İndirme',
        'isveren_karnesi' => 'İşveren Uyum Karnesi (PDF)',
        'saglik_goruntule' => 'Sağlık Kaydı Görüntüleme',
        'kaza_goruntule' => 'İş Kazası / Olay Görüntüleme',
        'csv_aktar' => 'Erişim Defteri CSV İndirme',
        'paylasim_pdf' => 'İmzalı Bağlantı ile PDF İndirme',
        'tebellug_onay' => 'İşveren Ön Bilgilendirme Tebellüğ Onayı',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function firma(): BelongsTo
    {
        return $this->belongsTo(Firma::class);
    }

    public function islemEtiketi(): string
    {
        return self::ISLEMLER[$this->islem] ?? $this->islem;
    }

    /** Hata fırlatmadan erişim kaydı düşer (tablo henüz kurulmadıysa sessizce geçer). */
    public static function kaydet(string $islem, ?Firma $firma = null, ?string $hedef = null, ?string $detay = null): void
    {
        try {
            if (! Schema::hasTable('erisim_defteri')) {
                return;
            }

            $user = auth()->user();

            static::create([
                'user_id' => $user?->id,
                'firma_id' => $firma?->id,
                'kullanici_adi' => $user?->name,
                'islem' => $islem,
                'hedef' => $hedef ?: $firma?->unvan,
                'detay' => $detay,
                'ip_adresi' => \App\Support\GercekIp::al(request()),
                'created_at' => now(),
            ]);
        } catch (\Throwable) {
            // Denetim kaydı ana akışı asla kesmemeli
        }
    }
}
