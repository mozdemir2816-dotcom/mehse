<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Maden İşyerlerinde İş Sağlığı ve Güvenliği Yönetmeliği (19.09.2013 / 28770 RG)
 * uyarınca kalıcı Sağlık ve Güvenlik Dokümanı (SGD), 7 Zorunlu Yönerge ve
 * Oksijenli Ferdi Kurtarıcı (ÖFK) Envanter / Zimmet kaydı.
 */
class MadenSgDokumani extends Model
{
    protected $table = 'maden_sg_dokumanlari';

    protected $guarded = ['id'];

    public const DURUMLAR = [
        'taslak' => 'Taslak',
        'yururlukte' => 'Yürürlükte',
        'arsiv' => 'Arşiv',
    ];

    public const OCAK_TURLERI = [
        'acik_ocak' => 'Açık İşletme (Açık Ocak)',
        'tas_ocagi' => 'Taş Ocağı / Agrega / Mermer Ocağı',
        'yeralti_komur' => 'Yeraltı Kömür Madeni (Grizulu / Kömür)',
        'yeralti_metalik' => 'Yeraltı Metalik / Endüstriyel Maden',
        'sondaj' => 'Sondajla Maden Çıkarma İşletmesi',
    ];

    protected $casts = [
        'hazirlama_tarihi' => 'date',
        'gecerlilik_tarihi' => 'date',
        'calisan_sayisi' => 'integer',
        'yonergeler' => 'array',
        'ofk_envanter' => 'array',
    ];

    protected static function booted(): void
    {
        static::saving(function (MadenSgDokumani $doc): void {
            $doc->belge_no ??= \App\Support\BelgeNumarasi::sonraki(static::class, 'belge_no', 'SGD-'.now()->format('Y').'-', 3);
            $doc->revizyon_no = filled($doc->revizyon_no) ? $doc->revizyon_no : '00';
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

    public function ocakTuruEtiketi(): string
    {
        return self::OCAK_TURLERI[$this->ocak_turu] ?? $this->ocak_turu;
    }

    public function yeraltiMi(): bool
    {
        return in_array($this->ocak_turu, ['yeralti_komur', 'yeralti_metalik'], true);
    }

    public function sonrakiRevizyon(): string
    {
        $mevcut = (int) preg_replace('/\D+/', '', (string) $this->revizyon_no);

        return str_pad((string) ($mevcut + 1), 2, '0', STR_PAD_LEFT);
    }
}
