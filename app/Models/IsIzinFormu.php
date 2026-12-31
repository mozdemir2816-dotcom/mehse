<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * İş İzin Formu (Permit to Work) — isgpratik 76-78.jpg. İzin türüne göre ilgili
 * güvenlik önlemleri dinamik gösterilir; izin kütüphanesinden (config veya
 * IsIzinSablonu) ön doldurulabilir. Onay/kapanış yaşam döngüsü: taslak ->
 * onay bekliyor -> onaylandı (çalışma yetkisi) -> iş tamamlandı -> kapatıldı.
 */
class IsIzinFormu extends Model
{
    use HasFactory;

    protected $table = 'is_izin_formlari';

    protected $guarded = ['id'];

    protected $casts = [
        'baslangic' => 'datetime',
        'bitis' => 'datetime',
        'onay1_tarih' => 'datetime',
        'onay2_tarih' => 'datetime',
        'is_bitis_tarihi' => 'datetime',
        'saha_teslim_alindi' => 'boolean',
        'gecerlilik_saat' => 'integer',
        'izin_turleri' => 'array',
        'guvenlik_onlemleri' => 'array',
        'gerekli_kkdler' => 'array',
        'uyarilar' => 'array',
        'calisanlar' => 'array',
        'kontroller' => 'array',
    ];

    protected static function booted(): void
    {
        static::saving(function (IsIzinFormu $f): void {
            $f->izin_no ??= \App\Support\BelgeNumarasi::sonraki(static::class, 'izin_no', 'PTW-'.now()->format('Y').'-', 4);
            $f->durum ??= 'taslak';

            // Geçerlilik saati verilmiş ve bitiş boşsa başlangıçtan türet.
            if ($f->gecerlilik_saat && $f->baslangic && ! $f->bitis) {
                $f->bitis = $f->baslangic->copy()->addHours($f->gecerlilik_saat);
            }

            // "Şart tamamlanmadan iş başlamaz" blokaj kapısı: seçili çalışanda eksik/süresi dolmuş
            // eğitim veya sağlık muayenesi varken izin "onaylandi" (açık) durumuna geçirilemez (Taslak serbest).
            if ($f->durum === 'onaylandi' && (! empty($f->calisanlar) || is_array($f->kontroller['_sicak_is'] ?? null))) {
                $kontrol = \App\Support\IsIzinUygunlukKontrol::formuKontrolEt($f);
                if (! $kontrol['uygun']) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'durum' => $kontrol['engeller'],
                    ]);
                }
            }
        });
    }

    public function firma(): BelongsTo
    {
        return $this->belongsTo(Firma::class);
    }

    public function sahaDenetimi(): BelongsTo
    {
        return $this->belongsTo(SahaDenetimi::class);
    }

    public function kurtarmaPlanlari(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(KurtarmaPlani::class, 'is_izin_formu_id');
    }

    /*
    | PTW operasyon kontrolleri — ['loto' => 'bekliyor', 'gaz' => 'uygun', ...].
    | null = kontroller kullanılmamış (eski kayıtlar) → onay akışını engellemez.
    */

    /** @param  array<int, string>  $turler  @return array<string, string> */
    public static function varsayilanKontroller(array $turler): array
    {
        return collect(config('isg.is_izin.operasyon_kontrolleri'))
            ->map(fn (array $k) => $k['turler'] === [] || array_intersect($k['turler'], $turler) ? 'bekliyor' : 'gerekli_degil')
            ->all();
    }

    /** @return array<int, array{anahtar: string, ad: string, durum: string, etiket: string}> */
    public function kontrolSatirlari(): array
    {
        $durumlar = config('isg.is_izin.kontrol_durumlari');

        return collect(config('isg.is_izin.operasyon_kontrolleri'))
            ->map(function (array $k, string $anahtar) use ($durumlar) {
                $durum = $this->kontroller[$anahtar] ?? 'bekliyor';

                return ['anahtar' => $anahtar, 'ad' => $k['ad'], 'durum' => $durum, 'etiket' => $durumlar[$durum] ?? $durum];
            })
            ->values()->all();
    }

    /** @return array<int, string> verilen durumdaki kontrollerin adları */
    public function kontrolAdlari(string ...$durumlar): array
    {
        if ($this->kontroller === null) {
            return [];
        }

        return collect($this->kontrolSatirlari())
            ->filter(fn ($k) => in_array($k['durum'], $durumlar, true))
            ->pluck('ad')->all();
    }

    /** Sayısal gaz ölçümü (O2, LEL, CO, H2S, saat) ve LOTO kilit no kayıtları. @return array<string, string> */
    public function olcumVerileri(): array
    {
        $ham = is_array($this->kontroller['_olcum'] ?? null) ? $this->kontroller['_olcum'] : [];

        return array_filter(
            array_map(fn ($v) => trim((string) $v), $ham),
            fn (string $v) => $v !== '',
        );
    }

    public function gazOlcumuGerekliMi(): bool
    {
        return array_intersect($this->izin_turleri ?? [], ['sicak_is', 'kapali_alan']) !== [];
    }

    /**
     * Sıcak iş / kapalı alan izninde onaya engel olan atmosfer gaz ölçümü sorunu (yoksa null).
     * Tek kaynak güvenlik sınırları:
     *  - O₂: %19,5 – %23,5 (zorunlu)
     *  - LEL: sıcak işte %0, kapalı alanda <%10 (zorunlu, boş bırakılamaz)
     *  - CO (girilmişse): ≤ 20 ppm TWA
     *  - H₂S (girilmişse): ≤ 5 ppm TWA
     */
    public function gazOlcumEngeli(): ?string
    {
        if (! $this->gazOlcumuGerekliMi()) {
            return null;
        }

        $olcum = $this->olcumVerileri();
        $sayi = fn (string $anahtar): ?float => is_numeric($v = str_replace(',', '.', $olcum[$anahtar] ?? '')) ? (float) $v : null;
        $o2 = $sayi('gaz_o2');
        $lel = $sayi('gaz_lel');
        $co = $sayi('gaz_co');
        $h2s = $sayi('gaz_h2s');
        $sicakIs = in_array('sicak_is', $this->izin_turleri ?? [], true);

        return match (true) {
            $o2 === null || $lel === null => 'O₂ ve LEL ölçümü sayı olarak girilmemiş.',
            $o2 < 19.5 || $o2 > 23.5 => "O₂ %{$olcum['gaz_o2']} güvenli aralığın (%19,5–23,5) dışında.",
            $sicakIs && $lel !== 0.0 => "Sıcak iş izninde LEL %0 olmalıdır (ölçülen: %{$olcum['gaz_lel']}).",
            $lel < 0 || $lel >= 10 => "LEL %{$olcum['gaz_lel']} — %10'un altında olmalı.",
            filled($olcum['gaz_co'] ?? null) && ($co === null || $co < 0 || $co > 20) => "CO {$olcum['gaz_co']} ppm — güvenli sınır (≤20 ppm) aşıldı.",
            filled($olcum['gaz_h2s'] ?? null) && ($h2s === null || $h2s < 0 || $h2s > 5) => "H₂S {$olcum['gaz_h2s']} ppm — güvenli sınır (≤5 ppm) aşıldı.",
            default => null,
        };
    }

    public function lotoGerekliMi(): bool
    {
        return array_intersect($this->izin_turleri ?? [], ['loto', 'elektrik', 'bakim', 'kapali_alan']) !== [];
    }

    /** Enerji izolasyonu (EKED/LOTO) gereken işlerde kilit numarası girilmemişse engel mesajı döner. */
    public function lotoEngeli(): ?string
    {
        if (! $this->lotoGerekliMi()) {
            return null;
        }

        $olcum = $this->olcumVerileri();
        if (blank($olcum['loto_kilit_no'] ?? null)) {
            return 'EKED / LOTO kilit veya etiket numarası girilmeden LOTO / elektrik / bakım / kapalı alan iznine tam onay verilemez.';
        }

        return null;
    }

    /** @return array<int, string> izinde çalışacakların "Ad Soyad (Görev)" listesi */
    public function calisanEtiketleri(): array
    {
        return collect($this->calisanlar ?? [])
            ->map(fn (array $c) => $c['ad_soyad'].(filled($c['gorev'] ?? null) ? ' ('.$c['gorev'].')' : ''))
            ->all();
    }

    /** @return array<int, string> seçili izin türlerinin etiketleri */
    public function izinTurEtiketleri(): array
    {
        return collect($this->izin_turleri ?? [])
            ->map(fn ($t) => config('isg.is_izin.turler.'.$t, $t))
            ->all();
    }

    public function durumEtiketi(): string
    {
        return config('isg.is_izin.durumlar.'.$this->durum, $this->durum ?? '—');
    }

    public function durumRengi(): string
    {
        return match ($this->durum) {
            'onaylandi' => 'success',
            'onay_bekliyor' => 'warning',
            'reddedildi', 'iptal' => 'danger',
            'is_tamamlandi' => 'info',
            'kapatildi' => 'gray',
            default => 'gray',
        };
    }

    public function onay1Etiketi(): string
    {
        return config('isg.is_izin.onay_durumlari.'.$this->onay1_durum, $this->onay1_durum ?? '—');
    }

    public function onay2Etiketi(): string
    {
        return config('isg.is_izin.onay_durumlari.'.$this->onay2_durum, $this->onay2_durum ?? '—');
    }

    /** İki onaycı da onayladı mı? */
    public function tamOnayliMi(): bool
    {
        return $this->onay1_durum === 'onayladi' && $this->onay2_durum === 'onayladi';
    }

    /** Onaylı ve geçerlilik penceresi içinde mi (çalışma fiilen yapılabilir mi)? */
    public function aktifMi(): bool
    {
        return $this->durum === 'onaylandi'
            && (! $this->baslangic || $this->baslangic->isPast())
            && (! $this->bitis || $this->bitis->isFuture());
    }

    /** Onaylı/onay bekleyen ama geçerlilik süresi dolmuş — kapatılmalı. */
    public function suresiGectiMi(): bool
    {
        return in_array($this->durum, ['onaylandi', 'onay_bekliyor'], true)
            && $this->bitis
            && $this->bitis->isPast();
    }
}
