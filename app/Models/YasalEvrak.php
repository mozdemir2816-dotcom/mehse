<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Yasal Evrak & Sözleşme Takibi — işyeri ruhsatı, kira/hizmet sözleşmesi,
 * ortam ölçüm raporu, periyodik kontrol raporu ve sertifikalar için
 * otomatik kalan gün geri sayımı ve hızlı yenileme kaydı.
 */
class YasalEvrak extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $table = 'yasal_evraklar';

    protected $guarded = ['id'];

    protected $attributes = [
        'kategori' => 'diger',
        'hatirlatma_gun' => 30,
        'durum' => 'aktif',
    ];

    protected $casts = [
        'baslangic_tarihi' => 'date',
        'bitis_tarihi' => 'date',
        'hatirlatma_gun' => 'integer',
    ];

    public const KATEGORILER = [
        'ruhsat' => 'Ruhsat',
        'sozlesme' => 'Sözleşme',
        'ortam_olcum' => 'Ortam Ölçüm Raporu',
        'periyodik_kontrol' => 'Periyodik Kontrol Raporu',
        'sertifika' => 'Sertifika / Belge',
        'diger' => 'Diğer',
    ];

    public const DURUMLAR = [
        'aktif' => 'Aktif',
        'arsivlendi' => 'Arşivlendi',
    ];

    protected static function booted(): void
    {
        static::creating(function (YasalEvrak $evrak): void {
            if (! $evrak->olusturan_id && auth()->id()) {
                $evrak->olusturan_id = auth()->id();
            }
            $evrak->hatirlatma_gun = max(0, (int) ($evrak->hatirlatma_gun ?? 30));
            $evrak->durum ??= 'aktif';
        });
    }

    public function firma(): BelongsTo
    {
        return $this->belongsTo(Firma::class);
    }

    public function olusturan(): BelongsTo
    {
        return $this->belongsTo(User::class, 'olusturan_id');
    }

    public function scopeAktif(Builder $query): Builder
    {
        return $query->where('durum', 'aktif');
    }

    public function kategoriEtiketi(): string
    {
        return self::KATEGORILER[$this->kategori] ?? $this->kategori ?? 'Diğer';
    }

    public function durumEtiketi(): string
    {
        return self::DURUMLAR[$this->durum] ?? $this->durum ?? 'Aktif';
    }

    /**
     * Bitiş tarihine kalan gün sayısı (süresi geçmişse negatif). SQLite ve MySQL bağımsızdır.
     */
    public function kalanGun(?Carbon $referans = null): int
    {
        $bugun = ($referans ?? Carbon::today())->copy()->startOfDay();
        $bitis = ($this->bitis_tarihi instanceof Carbon ? $this->bitis_tarihi : Carbon::parse($this->bitis_tarihi))->copy()->startOfDay();

        return (int) $bugun->diffInDays($bitis, false);
    }

    /**
     * @return 'suresi_doldu'|'yaklasiyor'|'gecerli'
     */
    public function takipDurumu(?Carbon $referans = null): string
    {
        $kalan = $this->kalanGun($referans);
        $esik = max(0, (int) ($this->hatirlatma_gun ?? 30));

        if ($kalan < 0) {
            return 'suresi_doldu';
        }

        if ($kalan <= $esik) {
            return 'yaklasiyor';
        }

        return 'gecerli';
    }

    /**
     * @return array{kod: string, etiket: string, renk: string, kalan_gun: int}
     */
    public function durumRozeti(?Carbon $referans = null): array
    {
        $kalan = $this->kalanGun($referans);
        $kod = $this->takipDurumu($referans);

        return match ($kod) {
            'suresi_doldu' => [
                'kod' => 'suresi_doldu',
                'etiket' => 'Süresi Doldu ('.abs($kalan).' gün)',
                'renk' => 'danger',
                'kalan_gun' => $kalan,
            ],
            'yaklasiyor' => [
                'kod' => 'yaklasiyor',
                'etiket' => 'Yaklaşıyor ('.$kalan.' gün)',
                'renk' => 'warning',
                'kalan_gun' => $kalan,
            ],
            default => [
                'kod' => 'gecerli',
                'etiket' => 'Geçerli ('.$kalan.' gün)',
                'renk' => 'success',
                'kalan_gun' => $kalan,
            ],
        };
    }

    /** Hızlı yenileme: yeni bitiş tarihi (ve opsiyonel başlangıç/belge no) ile belgeyi günceller. */
    public function yenile(Carbon|string $yeniBitis, Carbon|string|null $yeniBaslangic = null, ?string $yeniBelgeNo = null): void
    {
        $veri = [
            'bitis_tarihi' => $yeniBitis instanceof Carbon ? $yeniBitis->toDateString() : $yeniBitis,
            'durum' => 'aktif',
        ];

        if ($yeniBaslangic !== null && $yeniBaslangic !== '') {
            $veri['baslangic_tarihi'] = $yeniBaslangic instanceof Carbon ? $yeniBaslangic->toDateString() : $yeniBaslangic;
        }

        if ($yeniBelgeNo !== null && trim($yeniBelgeNo) !== '') {
            $veri['belge_no'] = trim($yeniBelgeNo);
        }

        $this->update($veri);
    }
}
