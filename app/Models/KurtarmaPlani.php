<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * İSG Kurtarma Planı — 8 kritik kurtarma senaryosu (yüksekte askıda kalma,
 * kapalı alan, kazı göçüğü, makine sıkışması, elektrik, su/boğulma, yangın,
 * kimyasal bulaşma) için ekip rolleri, 28 ekipmanlık hazırlık kapısı ve İş İzin
 * Formu (PTW) entegrasyonu.
 */
class KurtarmaPlani extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $table = 'kurtarma_planlari';

    protected $guarded = ['id'];

    protected $casts = [
        'hedef_mudahale_dakika' => 'integer',
        'eksik_ekipman_sayisi' => 'integer',
        'dis_yardim_kurumlari' => 'array',
        'yapilmayacaklar' => 'array',
        'tatbikat_tarihi' => 'date',
        'imza_durumu' => 'array',
        'aktif_mi' => 'boolean',
    ];

    public const HAZIRLIK_DURUMLARI = [
        'onaylandi' => 'Onaylandı (Uygulanabilir)',
        'hazir' => 'Hazır (Uygulanabilir)',
        'eksik_ekipman' => 'Eksik Ekipman — Uygulanamaz',
        'taslak' => 'Taslak',
    ];

    public const RISK_SEVIYELERI = [
        'kritik' => 'Kritik',
        'yuksek' => 'Yüksek',
        'orta' => 'Orta',
    ];

    protected static function booted(): void
    {
        static::creating(function (KurtarmaPlani $plan): void {
            if (blank($plan->plan_kodu)) {
                $plan->plan_kodu = static::yeniPlanKodu();
            }
            $plan->risk_seviyesi ??= 'kritik';
            $plan->hazirlik_durumu ??= 'taslak';
            $plan->aktif_mi ??= true;
        });
    }

    /** Soft-deleted kayıtlar dahil benzersiz KP-YYYY-0001 kodu üretir. */
    public static function yeniPlanKodu(): string
    {
        $onEk = 'KP-'.now()->format('Y').'-';
        $sonKod = static::withTrashed()
            ->where('plan_kodu', 'like', $onEk.'%')
            ->orderByDesc('plan_kodu')
            ->value('plan_kodu');

        $sonSayi = 0;
        if (is_string($sonKod) && preg_match('/(\d+)$/', $sonKod, $m)) {
            $sonSayi = (int) $m[1];
        }

        return $onEk.str_pad((string) ($sonSayi + 1), 4, '0', STR_PAD_LEFT);
    }

    public function firma(): BelongsTo
    {
        return $this->belongsTo(Firma::class);
    }

    public function isIzinFormu(): BelongsTo
    {
        return $this->belongsTo(IsIzinFormu::class, 'is_izin_formu_id');
    }

    public function olusturan(): BelongsTo
    {
        return $this->belongsTo(User::class, 'olusturan_id');
    }

    public function ekipUyeleri(): HasMany
    {
        return $this->hasMany(KurtarmaEkipUyesi::class, 'kurtarma_plani_id');
    }

    public function ekipmanKontrolleri(): HasMany
    {
        return $this->hasMany(KurtarmaEkipmanKontrolu::class, 'kurtarma_plani_id');
    }

    /**
     * Ekipman kontrol tablosundan bloklayıcı hazırlık kapısını yeniden hesaplar ve kaydeder.
     */
    public function hazirlikDurumunuGuncelle(): self
    {
        $kontroller = $this->ekipmanKontrolleri()->get(['zorunlu_mu', 'durum']);
        $eksikSayisi = $kontroller
            ->filter(fn (KurtarmaEkipmanKontrolu $k): bool => (bool) $k->zorunlu_mu && $k->durum === 'eksik')
            ->count();

        $durum = match (true) {
            $eksikSayisi > 0 => 'eksik_ekipman',
            $kontroller->isEmpty() => 'taslak',
            $this->hazirlik_durumu === 'onaylandi' => 'onaylandi',
            default => 'hazir',
        };

        $this->eksik_ekipman_sayisi = $eksikSayisi;
        $this->hazirlik_durumu = $durum;
        $this->saveQuietly();

        return $this;
    }

    public function liderAtanmisMi(): bool
    {
        if (filled($this->imza_durumu['lider']['ad'] ?? null)) {
            return true;
        }

        return $this->ekipUyeleri()
            ->where('rol_kodu', 'kurtarma_lideri')
            ->where('ad_soyad', '!=', '')
            ->exists();
    }

    public function hazirlikSkoru(): int
    {
        $kontroller = $this->ekipmanKontrolleri()->get(['zorunlu_mu', 'durum']);
        $zorunlular = $kontroller->filter(fn (KurtarmaEkipmanKontrolu $k): bool => (bool) $k->zorunlu_mu && $k->durum !== 'gerekmiyor');
        if ($zorunlular->isEmpty()) {
            return 0;
        }

        $hazirlar = $zorunlular->filter(fn (KurtarmaEkipmanKontrolu $k): bool => $k->durum === 'var')->count();

        return (int) round(($hazirlar / $zorunlular->count()) * 100);
    }

    public function blokluMu(): bool
    {
        return $this->eksik_ekipman_sayisi > 0 || $this->hazirlik_durumu === 'eksik_ekipman';
    }

    public function blokMesaji(): ?string
    {
        if (! $this->blokluMu()) {
            return null;
        }

        $n = max(1, (int) $this->eksik_ekipman_sayisi);

        return "{$n} zorunlu kurtarma ekipmanı EKSİK işaretlendi; bu kurtarma planı mevcut hâliyle uygulanamaz ve çalışma başlatılamaz!";
    }

    /** Senaryo yapılandırma meta bilgisini döndürür. */
    public function senaryoBilgisi(): ?array
    {
        return config('kurtarma_senaryolari.senaryolar.'.$this->senaryo_kodu);
    }
}
