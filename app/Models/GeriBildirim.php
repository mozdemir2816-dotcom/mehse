<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/** Panel içi "Görüş / Hata bildir" kaydı — yalnız sahip hesap listeler (GeriBildirimResource). */
class GeriBildirim extends Model
{
    protected $table = 'geri_bildirimler';

    protected $guarded = ['id'];

    public const TURLER = [
        'hata' => 'Hata',
        'oneri' => 'Öneri',
        'soru' => 'Soru',
    ];

    public const DURUMLAR = [
        'yeni' => 'Yeni',
        'inceleniyor' => 'İnceleniyor',
        'cozuldu' => 'Çözüldü',
    ];

    /** Ekran görüntüleri özel diskte durur; herkese açık adresi yoktur. */
    public const DISK = 'local';

    public const KLASOR = 'geri-bildirim';

    /** Kullanıcı başına saatlik gönderim sınırı (yanlışlıkla tekrar / kötüye kullanım). */
    public const SAATLIK_SINIR = 10;

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function turEtiketi(): string
    {
        return self::TURLER[$this->tur] ?? $this->tur;
    }

    protected static function booted(): void
    {
        // Kayıt silinince ekran görüntüsü de silinir (KVKK: gereksiz veri tutulmaz).
        static::deleted(function (self $kayit): void {
            if ($kayit->ekran_goruntusu) {
                Storage::disk(self::DISK)->delete($kayit->ekran_goruntusu);
            }
        });
    }
}
