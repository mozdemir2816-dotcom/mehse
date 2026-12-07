<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * Patlamadan Korunma Dokümanı (PKD) künyesi — bölüm / proses bazında zone,
 * tutuşturucu kaynak ve önlem kaydı; dosya `public` diskte pkd/{firma_id}/.
 */
class PkdKaydi extends Model
{
    protected $table = 'pkd_kayitlari';

    protected $guarded = ['id'];

    protected $attributes = ['durum' => 'taslak', 'ortam_turu' => 'gaz_buhar_sis'];

    protected $casts = [
        'dokuman_tarihi' => 'date',
        'sonraki_gozden_gecirme' => 'date',
        'zonelar' => 'array',
        'tutusturucular' => 'array',
        'onlemler' => 'array',
    ];

    protected static function booted(): void
    {
        static::deleting(function (PkdKaydi $p): void {
            if ($p->dosya_yolu && Storage::disk('public')->exists($p->dosya_yolu)) {
                Storage::disk('public')->delete($p->dosya_yolu);
            }
        });
    }

    public function firma(): BelongsTo
    {
        return $this->belongsTo(Firma::class);
    }

    public function durumEtiketi(): string
    {
        return config('isg.pkd.durumlar.'.$this->durum, $this->durum);
    }

    public function ortamEtiketi(): string
    {
        return config('isg.pkd.ortam_turleri.'.$this->ortam_turu, $this->ortam_turu ?? '—');
    }

    /** @return array<int, string> */
    public function etiketler(string $alan): array
    {
        return collect($this->{$alan} ?? [])
            ->map(fn ($k) => config("isg.pkd.{$alan}.{$k}", $k))
            ->values()
            ->all();
    }

    public function dosyaVarMi(): bool
    {
        return filled($this->dosya_yolu);
    }

    /** gecikmis | yaklasan | guncel | tarihsiz (arşiv / taslak hariç tutulmaz) */
    public function incelemeDurumu(): string
    {
        if (! $this->sonraki_gozden_gecirme) {
            return 'tarihsiz';
        }

        $kalan = (int) now()->startOfDay()->diffInDays($this->sonraki_gozden_gecirme, false);

        return match (true) {
            $kalan < 0 => 'gecikmis',
            $kalan <= (int) config('isg.pkd.yaklasan_gun', 30) => 'yaklasan',
            default => 'guncel',
        };
    }

    /** Takip gerektiren: revizyon durumu veya inceleme tarihi geçmiş aktif doküman. */
    public function takipGerekiyorMu(): bool
    {
        return $this->durum === 'revizyon'
            || ($this->durum !== 'arsiv' && $this->incelemeDurumu() === 'gecikmis');
    }

    /**
     * ATEX 2014/34/AB (Muhtemel Patlayıcı Ortamda Kullanılan Teçhizat Yönetmeliği) uyarınca
     * tanımlı tehlikeli bölgelere (Zone 0/1/2/20/21/22) karşılık gelen zorunlu ekipman kategorileri.
     *
     * @return array<int, array{zone: string, kategori: string, aciklama: string}>
     */
    public function atexKategorileri(): array
    {
        $harita = [
            'zone_0' => ['kategori' => 'Kategori 1G (Ex ia / EPL Ga)', 'aciklama' => 'Sürekli veya uzun süreli gaz/buhar patlayıcı ortamı'],
            'zone_1' => ['kategori' => 'Kategori 2G veya 1G (EPL Gb)', 'aciklama' => 'Normal çalışmada ara sıra gaz/buhar patlayıcı ortamı'],
            'zone_2' => ['kategori' => 'Kategori 3G, 2G veya 1G (EPL Gc)', 'aciklama' => 'Kısa süreli/arıza halinde gaz/buhar patlayıcı ortamı'],
            'zone_20' => ['kategori' => 'Kategori 1D (EPL Da)', 'aciklama' => 'Sürekli veya uzun süreli yanıcı toz bulutu ortamı'],
            'zone_21' => ['kategori' => 'Kategori 2D veya 1D (EPL Db)', 'aciklama' => 'Normal çalışmada ara sıra yanıcı toz ortamı'],
            'zone_22' => ['kategori' => 'Kategori 3D, 2D veya 1D (EPL Dc)', 'aciklama' => 'Kısa süreli/arıza halinde yanıcı toz ortamı'],
        ];

        $sonuc = [];
        foreach ((array) ($this->zonelar ?? []) as $z) {
            $anahtar = strtolower(trim((string) $z));
            if (isset($harita[$anahtar])) {
                $sonuc[] = ['zone' => $anahtar, ...$harita[$anahtar]];
            }
        }

        return $sonuc;
    }

    /**
     * PKD tehlikeli bölge sınıfları ile firmanın kayıtlı Exproof iş ekipmanları çapraz kontrolü.
     *
     * @return array{zone_var: bool, exproof_sayisi: int, uyumlu: bool, uyari: ?string}
     */
    public function exproofEkipmanUyumOzeti(): array
    {
        $zoneVar = $this->atexKategorileri() !== [];
        $exproofSayisi = $this->firma_id
            ? IsEkipmani::query()->where('firma_id', $this->firma_id)->where('aktif', true)->get()
                ->filter(fn (IsEkipmani $e) => (\App\Support\EkipmanEk3Meta::oku($e)['exproof'] ?? '') === 'evet')
                ->count()
            : 0;

        $uyumlu = ! $zoneVar || $exproofSayisi > 0;

        return [
            'zone_var' => $zoneVar,
            'exproof_sayisi' => $exproofSayisi,
            'uyumlu' => $uyumlu,
            'uyari' => $uyumlu ? null : 'PKD kapsamında patlayıcı bölge (Zone) tanımlı ancak firmada Exproof sertifikalı ekipman kaydı bulunamadı (ATEX 2014/34/AB).',
        ];
    }
}
