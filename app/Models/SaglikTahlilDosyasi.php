<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * KVKK m.6 Gizli Tıbbi Tahlil / Tetkik Dosyası (PDF / Görsel).
 *
 * Dosyalar yalnızca `local` (public olmayan) disk altında saklanır ve
 * yalnız ilgili firmaya atanmış `isyeri_hekimi` rolü tarafından indirilebilir.
 */
class SaglikTahlilDosyasi extends Model
{
    protected $table = 'saglik_tahlil_dosyalari';

    protected $guarded = ['id'];

    protected $casts = [
        'boyut' => 'integer',
    ];

    public const TETKIK_TURLERI = [
        'kan_idrar' => 'Kan / İdrar Biyokimya',
        'akciger' => 'PA Akciğer Grafisi / Radyoloji',
        'odyometri' => 'Odyometri (İşitme Testi)',
        'sft' => 'SFT (Solunum Fonksiyon)',
        'ekg' => 'EKG / Kardiyoloji',
        'portor' => 'Portör / Seroloji',
        'ek2_tarama' => 'İmzalı EK-2 / Rapor Taraması',
        'diger' => 'Diğer Tetkik / Tahlil',
    ];

    protected static function booted(): void
    {
        static::deleting(function (SaglikTahlilDosyasi $dosya): void {
            if (filled($dosya->dosya_yolu) && Storage::disk('local')->exists($dosya->dosya_yolu)) {
                Storage::disk('local')->delete($dosya->dosya_yolu);
            }
        });
    }

    public function firma(): BelongsTo
    {
        return $this->belongsTo(Firma::class);
    }

    public function calisan(): BelongsTo
    {
        return $this->belongsTo(Calisan::class);
    }

    public function muayeneFormu(): BelongsTo
    {
        return $this->belongsTo(MuayeneFormu::class);
    }

    public function yukleyen(): BelongsTo
    {
        return $this->belongsTo(User::class, 'yukleyen_user_id');
    }

    public function indirmeUrl(): string
    {
        return route('mehse.saglik-tahlil.indir', ['dosya' => $this->id]);
    }
}
