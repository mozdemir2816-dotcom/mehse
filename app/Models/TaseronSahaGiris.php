<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

/**
 * Taşeron Çalışanı Saha Giriş / Çıkış Kaydı ("Şu An Sahada Kim Var?" + Belge Kapısı).
 */
class TaseronSahaGiris extends Model
{
    protected $table = 'taseron_saha_girisleri';

    protected $guarded = ['id'];

    protected $casts = [
        'giris_zamani' => 'datetime',
        'cikis_zamani' => 'datetime',
        'eksik_onayi_verildi' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::creating(function (TaseronSahaGiris $g): void {
            $calisan = $g->calisan()->with('taseron.firma')->first();
            if ($calisan) {
                $g->taseron_id ??= $calisan->taseron_id;
                $g->firma_id ??= $calisan->taseron?->firma_id;

                $durum = $calisan->sahaGirisDurumu();
                $g->belge_durumu = $durum['giris_yapabilir'] ? 'uygun' : 'belgesi_eksik';

                // Belge Kapısı: eksik veya süresi geçmiş belgesi olan çalışan, sorumlu onay kutusu
                // işaretlenmeden sahaya "İçeride" olarak kaydedilemez.
                if (! $durum['giris_yapabilir'] && ! $g->eksik_onayi_verildi) {
                    throw ValidationException::withMessages([
                        'taseron_calisani_id' => $calisan->ad_soyad.' — Belgesi Eksik / Giriş Engelli: '.implode('; ', $durum['eksikler']).'. Giriş açmak için sorumlu onay kutusunu işaretleyin.',
                    ]);
                }
            }

            $g->giris_zamani ??= now();
            if (! $g->kaydeden_id && auth()->id()) {
                $g->kaydeden_id = auth()->id();
            }
        });
    }

    public function firma(): BelongsTo
    {
        return $this->belongsTo(Firma::class);
    }

    public function taseron(): BelongsTo
    {
        return $this->belongsTo(Taseron::class);
    }

    public function calisan(): BelongsTo
    {
        return $this->belongsTo(TaseronCalisani::class, 'taseron_calisani_id');
    }

    public function kaydeden(): BelongsTo
    {
        return $this->belongsTo(User::class, 'kaydeden_id');
    }

    public function scopeIceride(Builder $query): Builder
    {
        return $query->whereNull('cikis_zamani');
    }

    public function icerideMi(): bool
    {
        return $this->cikis_zamani === null;
    }

    public function cikisYap(): void
    {
        $this->update(['cikis_zamani' => now()]);
    }
}
