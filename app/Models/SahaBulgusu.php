<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;
use LogicException;

/**
 * Saha bulgusu — saha kontrollerinin ORTAK kaydı ("tek bulgu, çok çıktı",
 * 08.10.2026): tek uygunsuzluk, 5×5 risk, aksiyon, sorumlu/termin, foto
 * kanıt. Saha Gözlem Raporu, DÖF ve Tespit-Öneri Defteri çıktıları bu
 * kayıtlardan üretilir; eski madde yapılarıyla dönüşüm BulguDonusturucu'da.
 */
class SahaBulgusu extends Model
{
    public const STATUS_PENDING_APPROVAL = 'PENDING_APPROVAL';

    public const STATUS_REJECTED = 'REJECTED';

    /** DÖF'ün durumları; DÖF'teki "tamamlandi" / "CLOSED" = "kapandi". */
    public const DURUMLAR = [
        'acik' => 'Açık',
        'devam_ediyor' => 'Devam ediyor',
        self::STATUS_PENDING_APPROVAL => 'Onay Bekliyor',
        self::STATUS_REJECTED => 'Reddedildi',
        'ertelendi' => 'Ertelendi',
        'kapandi' => 'Kapandı',
    ];

    public const ONCELIKLER = [
        'kritik' => 'Kritik',
        'yuksek' => 'Yüksek',
        'orta' => 'Orta',
        'dusuk' => 'Düşük',
    ];

    public const ONCELIK_RENK = [
        'kritik' => '#b91c1c',
        'yuksek' => '#c2410c',
        'orta' => '#a16207',
        'dusuk' => '#15803d',
    ];

    /** ISO 45001 Kontrol Hiyerarşisi (F1 — kapalı devre DÖF). */
    public const KONTROL_HIYERARSISI = [
        'eliminasyon' => 'Eliminasyon (Ortadan Kaldırma)',
        'ikame' => 'İkame (Daha Güvenli ile Değiştirme)',
        'muhendislik' => 'Mühendislik Kontrolü',
        'idari' => 'İdari Kontrol / Talimat / Eğitim',
        'kkd' => 'Kişisel Koruyucu Donanım (KKD)',
    ];

    public const KONTROL_HIYERARSISI_KISA = [
        'eliminasyon' => 'Eliminasyon',
        'ikame' => 'İkame',
        'muhendislik' => 'Mühendislik',
        'idari' => 'İdari',
        'kkd' => 'KKD',
    ];

    public const KONTROL_HIYERARSISI_RENK = [
        'eliminasyon' => '#047857',
        'ikame' => '#0d9488',
        'muhendislik' => '#2563eb',
        'idari' => '#b45309',
        'kkd' => '#7c3aed',
    ];

    protected $table = 'saha_bulgulari';

    protected $guarded = ['id'];

    protected $attributes = ['durum' => 'acik', 'kaynak' => 'manuel', 'olasilik' => 3, 'siddet' => 3];

    protected $casts = [
        'olasilik' => 'integer',
        'siddet' => 'integer',
        'hedef_olasilik' => 'integer',
        'hedef_siddet' => 'integer',
        'etkinlik_puani' => 'integer',
        'kaynak_kayit_id' => 'integer',
        'kaynak_sira' => 'integer',
        'enlem' => 'float',
        'boylam' => 'float',
        'termin' => 'date',
        'kapanis_tarihi' => 'date',
        'closed_at' => 'datetime',
        'closed_by' => 'integer',
        'isveren_kapanis_talebi_at' => 'datetime',
        'submitted_for_approval_at' => 'datetime',
        'isveren_ret_gecmisi' => 'array',
        'fotograflar' => 'array',
    ];

    protected static function booted(): void
    {
        static::creating(function (SahaBulgusu $b): void {
            $b->bulgu_no ??= \App\Support\BelgeNumarasi::sonraki(static::class, 'bulgu_no', 'SB-'.now()->format('Y').'-', 4);
        });

        // Kural 1 & 2: CLOSED/kapandi geçişinde closed_at, closed_by ve kapanış fotoğrafı zorunlu;
        // bir kez kapatılan kayıt artık hiçbir şekilde güncellenemez.
        static::updating(function (SahaBulgusu $b): void {
            if ($b->orijinalKapaliMi()) {
                throw new LogicException('Kapatılmış (CLOSED) saha gözlem / DÖF kayıtları düzenlenemez veya yeniden açılamaz.');
            }
        });

        static::saving(function (SahaBulgusu $b): void {
            if (strtolower((string) $b->durum) === 'closed') {
                $b->durum = 'kapandi';
            }

            if ($b->durum === 'kapandi' && (! $b->exists || ! $b->orijinalKapaliMi())) {
                // [K2 · 10.12.2026] Oturumdaki uzman kapatıyorsa zaman ve kapatan kişi otomatik doldurulur;
                // oturumsuz (komut/kuyruk) kapanışta alanlar yine zorunludur.
                $oturumdaki = auth('web')->user();
                if (blank($b->closed_at) && $oturumdaki instanceof User) {
                    $b->closed_at = now();
                }
                if (blank($b->closed_by) && $oturumdaki instanceof User) {
                    $b->closed_by = $oturumdaki->id;
                    $b->closed_by_name ??= $oturumdaki->name;
                }

                if (blank($b->closed_at)) {
                    throw new LogicException('Kayıt Kapatıldı (CLOSED) durumuna geçirilirken kapanış zamanı (closed_at) zorunludur.');
                }

                if (blank($b->closed_by)) {
                    throw new LogicException('Kayıt Kapatıldı (CLOSED) durumuna geçirilirken kapatan kullanıcı (closed_by) zorunludur.');
                }

                if (blank($b->kapanis_kaniti_dosya) && blank($b->employer_proof_photo_path)) {
                    throw new LogicException('Kayıt Kapatıldı (CLOSED) durumuna geçirilirken kapanış fotoğrafı zorunludur.');
                }

                if (blank($b->kapanis_kaniti_dosya) && filled($b->employer_proof_photo_path)) {
                    $b->kapanis_kaniti_dosya = $b->employer_proof_photo_path;
                }

                $b->kapanis_tarihi ??= $b->closed_at->toDateString();

                if (blank($b->closed_by_name)) {
                    $b->closed_by_name = User::query()->whereKey($b->closed_by)->value('name');
                }
            }
        });

        static::created(function (SahaBulgusu $b): void {
            \App\Support\DenetimKaydedici::kaydet('Saha Bulguları / DÖF', 'olusturdu', ($b->bulgu_no ?: 'Bulgu').': '.\Illuminate\Support\Str::limit((string) $b->uygunsuzluk, 120), $b->firma_id, static::class, $b->id);
        });

        // Kapatma / yeniden açma bağlı DÖF maddelerine ve kaynak Risk Maddesine (kapalı devre) yansır.
        static::updated(function (SahaBulgusu $b): void {
            if ($b->wasChanged('durum')) {
                \App\Support\BulguHavuzu::dofaYansit($b);
                if ($b->kaynak_tablo === 'risk_maddeleri' && $b->kaynak_kayit_id) {
                    $rm = RiskMaddesi::with('riskDegerlendirmesi')->find($b->kaynak_kayit_id);
                    if ($rm && ! $rm->riskDegerlendirmesi?->kilitliMi()) {
                        $yeniDurum = $b->durum === 'kapandi' ? 'kapali' : ($b->durum === 'devam_ediyor' ? 'devam' : 'acik');
                        $not = $b->durum === 'kapandi'
                            ? trim(($rm->aciklama ? $rm->aciklama.' · ' : '').'DÖF ('.$b->bulgu_no.') '.now()->format('d.m.Y').' tarihinde kapatıldı.')
                            : $rm->aciklama;
                        $rm->update(['durum' => $yeniDurum, 'aciklama' => $not]);
                    }
                }
                $islem = $b->durum === 'kapandi' ? 'onayladi' : 'guncelledi';
                \App\Support\DenetimKaydedici::kaydet('Saha Bulguları / DÖF', $islem, ($b->bulgu_no ?: 'Bulgu').' durumu → '.(self::DURUMLAR[$b->durum] ?? $b->durum), $b->firma_id, static::class, $b->id);
            }
        });

        static::deleting(function (SahaBulgusu $b): void {
            if ($b->orijinalKapaliMi() || $b->kapaliMi()) {
                throw new LogicException('Kapatılmış (CLOSED) saha gözlem / DÖF kayıtları silinemez; kalıcı arşivde saklanır.');
            }

            \App\Support\DenetimKaydedici::kaydet('Saha Bulguları / DÖF', 'sildi', ($b->bulgu_no ?: 'Bulgu').' silindi', $b->firma_id, static::class, $b->id);
            foreach ($b->fotograflar ?? [] as $yol) {
                if (Storage::disk('public')->exists($yol)) {
                    Storage::disk('public')->delete($yol);
                }
            }
        });
    }

    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    /** Kayıtta zaten bulunan kapanış kanıtı (işveren onay kanıtı → uzman kanıtı → eski işveren talebi). */
    public function mevcutKanitYolu(): ?string
    {
        return $this->employer_proof_photo_path ?: ($this->kapanis_kaniti_dosya ?: ($this->isveren_kapanis_dosya ?: null));
    }

    public function kapaliMi(): bool
    {
        return in_array(strtolower((string) $this->durum), ['kapandi', 'closed'], true);
    }

    public function orijinalKapaliMi(): bool
    {
        return in_array(strtolower((string) $this->getOriginal('durum')), ['kapandi', 'closed'], true);
    }

    public function kontrolHiyerarsisiEtiketi(bool $kisa = true): ?string
    {
        if (! $this->kontrol_hiyerarsisi) {
            return null;
        }

        return $kisa
            ? (self::KONTROL_HIYERARSISI_KISA[$this->kontrol_hiyerarsisi] ?? $this->kontrol_hiyerarsisi)
            : (self::KONTROL_HIYERARSISI[$this->kontrol_hiyerarsisi] ?? $this->kontrol_hiyerarsisi);
    }

    public function artikRiskSkoru(): ?int
    {
        if (! $this->hedef_olasilik || ! $this->hedef_siddet) {
            return null;
        }

        return (int) $this->hedef_olasilik * (int) $this->hedef_siddet;
    }

    public function onayBekliyorMu(): bool
    {
        return $this->durum === self::STATUS_PENDING_APPROVAL;
    }

    public function reddedildiMi(): bool
    {
        return $this->durum === self::STATUS_REJECTED;
    }

    public function isverenKanitYukleyebilirMi(): bool
    {
        return in_array($this->durum, ['acik', 'devam_ediyor', self::STATUS_REJECTED], true);
    }

    public function isverenOnayiBekliyorMu(): bool
    {
        return ($this->onayBekliyorMu() || $this->isveren_kapanis_talebi_at !== null) && ! $this->kapaliMi();
    }

    public function kanitFotoUrl(): ?string
    {
        if (filled($this->employer_proof_photo_path)) {
            return route('mehse.dof-kanit.goster', ['bulgu' => $this->id]);
        }

        if (filled($this->isveren_kapanis_dosya)) {
            return \Illuminate\Support\Facades\Storage::disk('public')->url($this->isveren_kapanis_dosya);
        }

        return null;
    }

    public function firma(): BelongsTo
    {
        return $this->belongsTo(Firma::class);
    }

    public function skor(): int
    {
        return (int) $this->olasilik * (int) $this->siddet;
    }

    public static function seviye(int $skor): string
    {
        return match (true) {
            $skor <= 4 => 'Düşük',
            $skor <= 9 => 'Orta',
            $skor <= 15 => 'Yüksek',
            default => 'Çok Yüksek',
        };
    }

    public function seviyeEtiketi(): string
    {
        return static::seviye($this->skor());
    }

    /** 5×5 skordan öncelik — seviye() ile aynı bantlar (≤4 / ≤9 / ≤15 / üstü). */
    public static function skordanOncelik(int $skor): string
    {
        return match (true) {
            $skor <= 4 => 'dusuk',
            $skor <= 9 => 'orta',
            $skor <= 15 => 'yuksek',
            default => 'kritik',
        };
    }

    /**
     * Yalnız önceliği bilinen madde (DÖF, Tespit-Öneri) için temsilî 5×5 değer:
     * skordanOncelik() aynı önceliği geri verir.
     *
     * @return array{0: int, 1: int} olasılık, şiddet
     */
    public static function onceliktenRisk(string $oncelik): array
    {
        return match ($oncelik) {
            'kritik' => [4, 5],
            'yuksek' => [3, 4],
            'dusuk' => [2, 2],
            default => [3, 3],
        };
    }

    /** Elle verilmiş öncelik, yoksa 5×5 skordan. */
    public function oncelikAnahtari(): string
    {
        return array_key_exists((string) $this->oncelik, static::ONCELIKLER)
            ? $this->oncelik
            : static::skordanOncelik($this->skor());
    }

    public function oncelikEtiketi(): string
    {
        return static::ONCELIKLER[$this->oncelikAnahtari()];
    }

    public function oncelikRengi(): string
    {
        return static::ONCELIK_RENK[$this->oncelikAnahtari()];
    }

    public function acikMi(): bool
    {
        return in_array($this->durum, ['acik', 'devam_ediyor', self::STATUS_PENDING_APPROVAL, self::STATUS_REJECTED], true);
    }

    public function terminGectiMi(): bool
    {
        return $this->acikMi() && $this->termin?->lt(today());
    }

    public function konumLinki(): ?string
    {
        return $this->enlem !== null && $this->boylam !== null
            ? 'https://www.google.com/maps?q='.$this->enlem.','.$this->boylam
            : null;
    }
}
