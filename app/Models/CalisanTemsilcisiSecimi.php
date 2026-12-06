<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Çalışan Temsilcisi Seçim süreci — isgpratik ATAMA YAZISI/ÇALIŞAN TEMSİLCİSİ
 * referansı. Firma başına bir kayıt: seçim duyurusu, aday listesi, oy pusulası
 * ve atama tutanağı hep bu kayıttan üretilir (`CalisanTemsilcisiSecimiUretici`).
 */
class CalisanTemsilcisiSecimi extends Model
{
    use HasFactory;

    protected $table = 'calisan_temsilcisi_secimleri';

    protected $guarded = ['id'];

    protected $casts = [
        'ilan_tarihi' => 'date',
        'aday_basvuru_son_tarihi' => 'date',
        'secim_tarihi' => 'date',
        'gorevlendirme_tarihi' => 'date',
        'adaylar' => 'array',
    ];

    protected static function booted(): void
    {
        static::saving(function (CalisanTemsilcisiSecimi $s): void {
            $s->dokuman_no ??= \App\Support\BelgeNumarasi::sonraki(static::class, 'dokuman_no', 'ÇT-'.now()->format('Y').'-', 2);
            $s->ilan_tarihi ??= now();

            if ($s->isyeri_calisan_sayisi === null) {
                $s->isyeri_calisan_sayisi = $s->firma?->calisanlar()->where('aktif', true)->count()
                    ?: (int) ($s->firma?->calisan_sayisi ?? 0);
            }

            if ($s->zorunlu_temsilci_sayisi === null) {
                $s->zorunlu_temsilci_sayisi = static::zorunluTemsilciSayisi($s->isyeri_calisan_sayisi);
            }
        });
    }

    public function firma(): BelongsTo
    {
        return $this->belongsTo(Firma::class);
    }

    /** @return array<int, array{ad_soyad: string, unvan: ?string, oy: ?int, secildi: bool, bas_temsilci: bool}> */
    public function adaylarListesi(): array
    {
        $ham = $this->adaylar ?? [];
        $herhangiSecili = collect($ham)->contains(fn ($a) => ! empty($a['secildi']));
        $seciliSayi = $herhangiSecili
            ? collect($ham)->filter(fn ($a) => ! empty($a['secildi']))->count()
            : ($this->secilen_aday_index !== null ? 1 : 0);
        // 6331 m.20/2: Baş temsilci yalnızca birden fazla temsilci varsa (>1) seçilir.
        $basTemsilciGecerli = $seciliSayi >= 2 || (int) ($this->zorunlu_temsilci_sayisi ?? 0) >= 2;

        return collect($ham)
            ->values()
            ->map(function ($a, int $i) use ($herhangiSecili, $basTemsilciGecerli) {
                $secildi = $herhangiSecili
                    ? ! empty($a['secildi'])
                    : ($this->secilen_aday_index !== null && $this->secilen_aday_index === $i);
                $bas = $basTemsilciGecerli && (! empty($a['bas_temsilci']) || (! $herhangiSecili && $secildi));
                $hamOy = $a['oy'] ?? ($a['oy_sayisi'] ?? null);
                $oy = ($hamOy !== null && $hamOy !== '') ? max(0, (int) $hamOy) : null;

                return [
                    'ad_soyad' => $a['ad_soyad'] ?? '',
                    'unvan' => $a['unvan'] ?? null,
                    'oy' => $oy,
                    'secildi' => $secildi,
                    'bas_temsilci' => $secildi && $bas,
                ];
            })
            ->all();
    }

    /** 6331 m.20/1–2: seçilen tüm çalışan temsilcileri (Baş Temsilci en üstte). @return array<int, array{ad_soyad: string, unvan: ?string, oy: ?int, secildi: bool, bas_temsilci: bool}> */
    public function secilenAdaylar(): array
    {
        return collect($this->adaylarListesi())
            ->filter(fn (array $a) => $a['secildi'] && filled($a['ad_soyad']))
            ->sortByDesc(fn (array $a) => $a['bas_temsilci'] ? 1 : 0)
            ->values()
            ->all();
    }

    /** @return array{ad_soyad: string, unvan: ?string, oy: ?int, secildi: bool, bas_temsilci: bool}|null */
    public function basTemsilci(): ?array
    {
        $secilenler = $this->secilenAdaylar();

        return collect($secilenler)->firstWhere('bas_temsilci', true) ?? ($secilenler[0] ?? null);
    }

    /** @return array{ad_soyad: string, unvan: ?string, oy: ?int, secildi: bool, bas_temsilci: bool}|null */
    public function secilenAday(): ?array
    {
        if ($bas = $this->basTemsilci()) {
            return $bas;
        }

        if ($this->secilen_aday_index === null) {
            return null;
        }

        return $this->adaylarListesi()[$this->secilen_aday_index] ?? null;
    }

    /**
     * 6331 sayılı Kanun md.20/1 fıkrasındaki çalışan sayısı kademelerine göre
     * zorunlu çalışan temsilcisi sayısı (1 çalışanlı işyerleri muaftır -> 0).
     */
    public static function zorunluTemsilciSayisi(int $calisanSayisi): int
    {
        return match (true) {
            $calisanSayisi < 2 => 0,
            $calisanSayisi <= 50 => 1,
            $calisanSayisi <= 100 => 2,
            $calisanSayisi <= 500 => 3,
            $calisanSayisi <= 1000 => 4,
            $calisanSayisi <= 2000 => 5,
            default => 6,
        };
    }

    /**
     * Çalışan Temsilcisi Tebliği md.8/5: görev süresi 5 yıldır.
     *
     * @return array{baslangic: ?\Illuminate\Support\Carbon, bitis: ?\Illuminate\Support\Carbon, kalan_gun: ?int, doldu: bool, yaklasiyor: bool}
     */
    public function gecerlilikOzeti(): array
    {
        $bas = $this->gorevlendirme_tarihi ?? $this->secim_tarihi;
        if (! $bas || $this->secilenAdaylar() === []) {
            return ['baslangic' => $bas, 'bitis' => null, 'kalan_gun' => null, 'doldu' => false, 'yaklasiyor' => false];
        }

        $bitis = $bas->copy()->addYears(5);
        $kalan = (int) now()->startOfDay()->diffInDays($bitis->copy()->startOfDay(), false);

        return [
            'baslangic' => $bas,
            'bitis' => $bitis,
            'kalan_gun' => $kalan,
            'doldu' => $kalan < 0,
            'yaklasiyor' => $kalan >= 0 && $kalan <= 90,
        ];
    }

    public function belgeHash(): string
    {
        return hash('sha256', implode('|', [
            'MEHSE-CTS-V1',
            (string) $this->id,
            (string) $this->firma_id,
            (string) ($this->dokuman_no ?? ''),
            (string) ($this->secim_tarihi?->toDateString() ?? ''),
            (string) ($this->gorevlendirme_tarihi?->toDateString() ?? ''),
            json_encode($this->adaylarListesi(), JSON_UNESCAPED_UNICODE),
        ]));
    }

    public static function firmaIcin(Firma $firma): self
    {
        $secim = static::firstOrNew(['firma_id' => $firma->id]);

        if (! $secim->exists) {
            $secim->save();
        }

        return $secim;
    }
}
