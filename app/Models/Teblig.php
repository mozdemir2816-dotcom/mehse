<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * Değiştirilemez (Immutable) İşveren Tebliğ & Tebellüğ Kaydı.
 *
 * Hukuki İspat Kuralları:
 *  - status != 'DRAFT' olduktan sonra başlık, içerik, kategori, termin, firma, hash ve sent_at GÜNCELLENEMEZ.
 *  - status != 'DRAFT' olan hiçbir tebliğ SİLİNEMEZ (SoftDelete bile yok; düzeltme için yeni tebliğ yayınlanır).
 *  - Tüm zaman damgaları UTC saklanır; arayüz ve PDF çıktısında TRT (UTC+3) olarak gösterilir.
 */
class Teblig extends Model
{
    protected $table = 'tebligler';

    public const KATEGORILER = [
        'HAYATI_TEHLIKE' => 'Hayati Tehlike / İş Durdurma Uyarısı',
        'DOF_EKSIKLIK' => 'DÖF / Eksiklik Bildirimi',
        'EGITIM_UYARI' => 'Eğitim / Muayene Süre Uyarısı',
        'SAGLIK_UYARI' => 'Sağlık Gözetimi / Muayene Tebliği',
        'GENEL' => 'Genel İSG Tebliği',
    ];

    /** İşyeri Hekiminin gönderebileceği ve görüntüleyebileceği sağlık odaklı tebliğ kategorileri. */
    public const HEKIM_KATEGORILERI = [
        'SAGLIK_UYARI',
        'HAYATI_TEHLIKE',
    ];

    public const DURUMLAR = [
        'DRAFT' => 'Taslak',
        'SENT' => 'Gönderildi (Onay Bekliyor)',
        'VIEWED' => 'Görüntülendi',
        'ACKNOWLEDGED' => 'Tebellüğ Edildi',
        'DISPUTED' => 'İtiraz / Şerh Düşüldü',
    ];

    /** Gönderildikten (status != 'DRAFT') sonra kesinlikle değiştirilemeyecek sütunlar. */
    public const DEGISMEZ_ALANLAR = [
        'teblig_no',
        'company_id',
        'sender_user_id',
        'category',
        'title',
        'content',
        'content_hash',
        'due_date',
        'sent_at',
        'parent_teblig_id',
        'source_dof_id',
    ];

    protected $guarded = ['id'];

    protected $casts = [
        'due_date' => 'date',
        'sent_at' => 'datetime',
        'acknowledged_at' => 'datetime',
        'otp_expires_at' => 'datetime',
        'reminder_sent_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (Teblig $t): void {
            if (blank($t->teblig_no)) {
                $t->teblig_no = static::yeniNumara();
            }
            if (blank($t->status)) {
                $t->status = 'DRAFT';
            }
        });

        // Kural 2: Gönderilmiş bir tebliğin içeriği/özeti kesinlikle değiştirilemez!
        static::updating(function (Teblig $t): void {
            $orijinalDurum = (string) $t->getOriginal('status');

            if ($orijinalDurum !== 'DRAFT') {
                foreach (self::DEGISMEZ_ALANLAR as $alan) {
                    if ($t->isDirty($alan)) {
                        throw new LogicException("Gönderilmiş tebliğin '{$alan}' alanı değiştirilemez; düzeltme için İptal / Düzeltme Tebliği yayınlayın.");
                    }
                }
            }
        });

        // Kural 2: Gönderilmiş (status != 'DRAFT') tebliğler ne uzman ne işveren tarafından silinebilir!
        static::deleting(function (Teblig $t): void {
            if ((string) $t->getOriginal('status') !== 'DRAFT') {
                throw new LogicException('Gönderilmiş bir tebliğ silinemez; hukuki ispat kaydı korunmalıdır.');
            }
        });
    }

    public static function yeniNumara(): string
    {
        $yil = now('UTC')->format('Y');
        $onEk = 'TB-'.$yil.'-';
        $son = static::query()
            ->where('teblig_no', 'like', $onEk.'%')
            ->orderByDesc('id')
            ->value('teblig_no');

        $sira = $son ? ((int) substr((string) $son, strlen($onEk))) + 1 : 1;

        return $onEk.str_pad((string) $sira, 4, '0', STR_PAD_LEFT);
    }

    public function firma(): BelongsTo
    {
        return $this->belongsTo(Firma::class, 'company_id');
    }

    public function gonderen(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_user_id');
    }

    public function ustTeblig(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_teblig_id');
    }

    public function kaynakDof(): BelongsTo
    {
        return $this->belongsTo(DofRaporu::class, 'source_dof_id');
    }

    public function duzeltmeTebligleri(): HasMany
    {
        return $this->hasMany(self::class, 'parent_teblig_id');
    }

    public function loglar(): HasMany
    {
        return $this->hasMany(TebligLogu::class, 'teblig_id')->orderBy('id');
    }

    public function ekler(): HasMany
    {
        return $this->hasMany(TebligEki::class, 'teblig_id')->orderBy('id');
    }

    public function taslakMi(): bool
    {
        return $this->status === 'DRAFT';
    }

    public function hayatiTehlikeMi(): bool
    {
        return $this->category === 'HAYATI_TEHLIKE';
    }

    public function kategoriEtiketi(): string
    {
        return self::KATEGORILER[$this->category] ?? $this->category;
    }

    public function durumEtiketi(): string
    {
        return self::DURUMLAR[$this->status] ?? $this->status;
    }

    /** DÖF detay sayfasındaki mükerrer tebliğ rozeti için kısa durum etiketi. */
    public function kisaDurumEtiketi(): string
    {
        return match ($this->status) {
            'SENT' => 'Onay Bekliyor',
            'VIEWED' => 'Görüntülendi (Onay Bekliyor)',
            'ACKNOWLEDGED' => 'Tebellüğ Edildi',
            'DISPUTED' => 'İtiraz / Şerh Düşüldü',
            default => 'Taslak',
        };
    }

    /**
     * Başlık + içerik + gönderim zamanı (UTC ISO-8601) + ek SHA-256 hash'lerinin kanonik SHA-256 özeti.
     */
    public function icerikHashHesapla(?CarbonInterface $gonderimZamani = null): string
    {
        $zaman = ($gonderimZamani ?? $this->sent_at)?->copy()->utc()->format('Y-m-d\TH:i:s\Z') ?? '';
        $ekHashleri = $this->ekler()->orderBy('id')->pluck('file_hash')->implode(',');

        $kanonik = implode('|', [
            (string) $this->teblig_no,
            (string) $this->company_id,
            (string) $this->category,
            trim((string) $this->title),
            trim((string) $this->content),
            $zaman,
            $ekHashleri,
        ]);

        return hash('sha256', $kanonik);
    }

    /** Saklı SHA-256 hash'in mevcut içerik ve eklerle birebir örtüştüğünü doğrular. */
    public function butunlukDogrula(): bool
    {
        if (blank($this->content_hash) || ! $this->sent_at) {
            return false;
        }

        return hash_equals((string) $this->content_hash, $this->icerikHashHesapla($this->sent_at));
    }

    /** UTC zaman damgasını PDF ve arayüz için açık TRT (UTC+3) biçimine çevirir. */
    public static function trTarihSaat(?CarbonInterface $zaman): string
    {
        if (! $zaman) {
            return '—';
        }

        return $zaman->copy()->timezone('Europe/Istanbul')->format('d.m.Y H:i:s').' (TRT / UTC+3)';
    }
}
