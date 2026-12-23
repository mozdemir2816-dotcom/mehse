<?php

namespace App\Support;

use App\Models\Calisan;
use Illuminate\Support\Collection;

/**
 * Pasif (aktif=false) veya silinmiş çalışanlara ait sağlık / eğitim satırlarını uyarılardan düşürür.
 * Kayıtlar çalışanı çoğunlukla id ile, eski satırlar yalnız adla tutar. Listede hiç bulunmayan
 * (elle yazılmış) adlar düşürülmez.
 */
class PasifCalisanlar
{
    /** @var array<int, bool> çalışan id => pasif mi */
    private array $idler = [];

    /** @var array<string, bool> "firma|ad" => o adda yalnız pasif kayıt mı */
    private array $adlar = [];

    /** @param  int|array<int, int>  $firmaIdleri */
    public static function icin(int|array $firmaIdleri): self
    {
        $s = new self;

        foreach (Calisan::withTrashed()->whereIn('firma_id', (array) $firmaIdleri)->get(['id', 'firma_id', 'ad_soyad', 'aktif', 'deleted_at']) as $c) {
            $pasif = ! $c->aktif || $c->trashed();
            $anahtar = $c->firma_id.'|'.EgitimTakibi::adAnahtari($c->ad_soyad);
            $s->idler[$c->id] = $pasif;
            $s->adlar[$anahtar] = $pasif && ($s->adlar[$anahtar] ?? true);
        }

        return $s;
    }

    public function mi(int $firmaId, mixed $calisanId, ?string $ad): bool
    {
        if ($calisanId && isset($this->idler[(int) $calisanId])) {
            return $this->idler[(int) $calisanId];
        }

        return $this->adlar[$firmaId.'|'.EgitimTakibi::adAnahtari($ad)] ?? false;
    }

    /** Sağlık gözetimi satırlarından (calisan_id / calisan_adi) pasifleri ayıklar. */
    public function suz(iterable $satirlar, int $firmaId): Collection
    {
        return collect($satirlar)->reject(fn ($s) => is_array($s) && $this->mi($firmaId, $s['calisan_id'] ?? null, $s['calisan_adi'] ?? null))->values();
    }
}
