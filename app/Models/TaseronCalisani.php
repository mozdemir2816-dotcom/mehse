<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/** Taşeron çalışanı — ana personel listesine (calisanlar) eklenmez. */
class TaseronCalisani extends Model
{
    protected $table = 'taseron_calisanlari';

    protected $guarded = ['id'];

    protected $attributes = ['aktif' => true];

    protected $casts = [
        'ise_giris' => 'date',
        'isg_egitim_tarihi' => 'date',
        'egitim_bitis_tarihi' => 'date',
        'saglik_raporu_tarihi' => 'date',
        'muayene_bitis_tarihi' => 'date',
        'myk_belge_bitis_tarihi' => 'date',
        'aktif' => 'boolean',
    ];

    public function taseron(): BelongsTo
    {
        return $this->belongsTo(Taseron::class);
    }

    public function sahaGirisleri(): HasMany
    {
        return $this->hasMany(TaseronSahaGiris::class, 'taseron_calisani_id')->orderByDesc('giris_zamani');
    }

    /** Eğitimin geçerli olduğu son gün — doğrudan girilen bitiş tarihi varsa onu, yoksa tehlike sınıfı periyodunu kullanır. */
    public function egitimBitis(): ?Carbon
    {
        if ($this->egitim_bitis_tarihi) {
            return $this->egitim_bitis_tarihi->copy()->startOfDay();
        }

        $yil = config('isg.egitim_yenileme_yili.'.$this->taseron?->etkinTehlikeSinifi(), 1);

        return $this->isg_egitim_tarihi?->copy()->addYears($yil)->startOfDay();
    }

    /** Sağlık raporunun geçerli olduğu son gün — doğrudan girilen bitiş tarihi varsa onu, yoksa periyodik muayene yılını kullanır. */
    public function saglikBitis(): ?Carbon
    {
        if ($this->muayene_bitis_tarihi) {
            return $this->muayene_bitis_tarihi->copy()->startOfDay();
        }

        $yil = config('isg.saglik_periyodik_yili.'.$this->taseron?->etkinTehlikeSinifi(), 1);

        return $this->saglik_raporu_tarihi?->copy()->addYears($yil)->startOfDay();
    }

    public function egitimGecerliMi(?Carbon $referans = null): bool
    {
        $bitis = $this->egitimBitis();
        if (! $bitis) {
            return false;
        }

        $bugun = ($referans ?? Carbon::today())->copy()->startOfDay();

        return $bitis->greaterThanOrEqualTo($bugun);
    }

    public function saglikGecerliMi(?Carbon $referans = null): bool
    {
        $bitis = $this->saglikBitis();
        if (! $bitis) {
            return false;
        }

        $bugun = ($referans ?? Carbon::today())->copy()->startOfDay();

        return $bitis->greaterThanOrEqualTo($bugun);
    }

    /** MYK belgesi opsiyoneldir; tarih girilmişse süresi dolmamış olmalıdır. */
    public function mykGecerliMi(?Carbon $referans = null): bool
    {
        if (! $this->myk_belge_bitis_tarihi) {
            return true;
        }

        $bugun = ($referans ?? Carbon::today())->copy()->startOfDay();

        return $this->myk_belge_bitis_tarihi->copy()->startOfDay()->greaterThanOrEqualTo($bugun);
    }

    /**
     * Taşeron saha giriş belge kapısı değerlendirmesi.
     *
     * @return array{giris_yapabilir: bool, durum_kodu: 'giris_yapabilir'|'belgesi_eksik', etiket: string, eksikler: array<int, string>}
     */
    public function sahaGirisDurumu(?Carbon $referans = null): array
    {
        $bugun = ($referans ?? Carbon::today())->copy()->startOfDay();
        $eksikler = [];

        $egitimBitis = $this->egitimBitis();
        if (! $egitimBitis) {
            $eksikler[] = 'Temel İSG eğitimi kaydı eksik';
        } elseif ($egitimBitis->lt($bugun)) {
            $eksikler[] = 'Temel İSG eğitimi süresi doldu ('.$egitimBitis->format('d.m.Y').')';
        }

        $muayeneBitis = $this->saglikBitis();
        if (! $muayeneBitis) {
            $eksikler[] = 'Sağlık muayenesi kaydı eksik';
        } elseif ($muayeneBitis->lt($bugun)) {
            $eksikler[] = 'Sağlık muayenesi süresi doldu ('.$muayeneBitis->format('d.m.Y').')';
        }

        if ($this->myk_belge_bitis_tarihi && $this->myk_belge_bitis_tarihi->copy()->startOfDay()->lt($bugun)) {
            $eksikler[] = 'MYK belgesi süresi doldu ('.$this->myk_belge_bitis_tarihi->format('d.m.Y').')';
        }

        $uygun = $eksikler === [];

        return [
            'giris_yapabilir' => $uygun,
            'durum_kodu' => $uygun ? 'giris_yapabilir' : 'belgesi_eksik',
            'etiket' => $uygun ? 'Giriş Yapabilir' : 'Belgesi Eksik / Giriş Engelli',
            'eksikler' => $eksikler,
        ];
    }

    /** "12345678901" → "123******01"; zaten maskeliyse dokunmaz. */
    public static function maskele(?string $tc): ?string
    {
        $tc = $tc !== null ? trim($tc) : null;

        if (blank($tc)) {
            return null;
        }

        return preg_match('/^\d{11}$/', $tc) ? substr($tc, 0, 3).'******'.substr($tc, -2) : $tc;
    }
}
