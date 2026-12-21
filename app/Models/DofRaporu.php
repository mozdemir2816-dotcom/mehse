<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * DÖF Oluştur (Çoklu DÖF) raporu — isgpratik 158.jpg.
 */
class DofRaporu extends Model
{
    protected $table = 'dof_raporlari';

    protected $guarded = ['id'];

    protected $casts = [
        'rapor_tarihi' => 'date',
        'maddeler' => 'array',
    ];

    /** Kapatılmış (kalıcı arşiv / salt okunur) kabul edilen madde durumları. */
    public const KAPALI_DURUMLAR = ['tamamlandi', 'kapandi', 'CLOSED'];

    protected static function booted(): void
    {
        static::saving(function (DofRaporu $d): void {
            $d->belge_no ??= \App\Support\BelgeNumarasi::sonraki(static::class, 'belge_no', 'DOF-'.now()->format('Y').'-', 3);
        });

        static::updating(function (DofRaporu $d): void {
            $hamEski = $d->getRawOriginal('maddeler');
            $eskiMaddeler = is_string($hamEski) ? (json_decode($hamEski, true) ?: []) : (is_array($hamEski) ? $hamEski : []);
            $yeniMaddeler = is_array($d->maddeler) ? $d->maddeler : [];

            foreach ($eskiMaddeler as $idx => $eski) {
                if (! is_array($eski) || ! in_array((string) ($eski['durum'] ?? ''), self::KAPALI_DURUMLAR, true)) {
                    continue;
                }

                $eskiBulguId = $eski['bulgu_id'] ?? null;
                $yeni = null;
                if ($eskiBulguId !== null) {
                    foreach ($yeniMaddeler as $aday) {
                        if (is_array($aday) && ($aday['bulgu_id'] ?? null) == $eskiBulguId) {
                            $yeni = $aday;
                            break;
                        }
                    }
                }
                if ($yeni === null && is_array($yeniMaddeler[$idx] ?? null)) {
                    $yeni = $yeniMaddeler[$idx];
                }

                if (! is_array($yeni) || ! in_array((string) ($yeni['durum'] ?? ''), self::KAPALI_DURUMLAR, true)) {
                    throw new \LogicException('Kapatılmış (CLOSED) DÖF maddesi yeniden açılamaz veya silinemez.');
                }

                foreach (['tespit', 'kapatma_foto', 'kapatma_notu', 'closed_at', 'closed_by'] as $alan) {
                    if (($eski[$alan] ?? null) !== ($yeni[$alan] ?? null)) {
                        throw new \LogicException('Kapatılmış (CLOSED) DÖF maddesi düzenlenemez.');
                    }
                }
            }
        });

        static::deleting(function (DofRaporu $d): void {
            $maddeler = is_array($d->maddeler) ? $d->maddeler : [];
            foreach ($maddeler as $m) {
                if (is_array($m) && in_array((string) ($m['durum'] ?? ''), self::KAPALI_DURUMLAR, true)) {
                    throw new \LogicException('Kapatılmış (CLOSED) DÖF maddesi içeren rapor silinemez.');
                }
            }
        });

        // Maddeler ortak saha bulgularına bağlanır, madde durumu bulguya geçer.
        static::saved(fn (DofRaporu $d) => \App\Support\BulguHavuzu::esle($d));
    }

    public function firma(): BelongsTo
    {
        return $this->belongsTo(Firma::class);
    }

    public function sourceNearMiss(): BelongsTo
    {
        return $this->belongsTo(RamakKalaBildirimi::class, 'source_near_miss_id');
    }

    public function olusturan(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function teblig(): HasOne
    {
        return $this->hasOne(Teblig::class, 'source_dof_id');
    }

    public static function oncelikEtiketi(?string $anahtar): string
    {
        return config('isg.dof.oncelikler.'.$anahtar, $anahtar ?? '—');
    }

    public static function durumEtiketi(?string $anahtar): string
    {
        return config('isg.dof.durumlar.'.$anahtar, $anahtar ?? '—');
    }

    /*
    |--------------------------------------------------------------------------
    | PDF künye / imza / tablo varsayılanları (02.11.2026)
    |--------------------------------------------------------------------------
    | Boş alanlar firmadaki tanımlı kişilerden ve akıllı varsayılanlardan dolar;
    | kayıttaki değer her zaman önceliklidir.
    */

    public const VARSAYILAN_ALAN = 'Şantiye / İşletme Geneli';

    public const VARSAYILAN_SORUMLU = 'İşveren / Saha Sorumlusu';

    /** Öncelik → rapor tarihine eklenecek gün (null = Derhal). */
    public const TERMIN_GUN = ['kritik' => null, 'yuksek' => 3, 'orta' => 7, 'dusuk' => 30];

    /** Gözetim yapan İGU: ad, tam unvan, kısa unvan ("A Sınıfı İGU"), belge no. */
    public function gozetimYapanBilgisi(): array
    {
        $u = \App\Support\FirmaImza::uzman($this->firma);

        return [
            ...$u,
            'ad' => $this->gozetim_yapan ?: $u['ad'],
            'belge_no' => $this->gozetim_yapan_sertifika_no ?: $u['belge_no'],
        ];
    }

    /** İşveren / işveren vekili adı (imza kutusu). */
    public function isverenAdi(): ?string
    {
        return $this->isveren_vekili_adi ?: \App\Support\FirmaImza::isveren($this->firma);
    }

    /** Künyedeki "Sorumlu Kişi": kayıttaki ad, yoksa firma yetkilisi. */
    public function sorumluKisiAdi(): ?string
    {
        $genel = ['işveren', 'işveren vekili', 'işveren / işveren vekili', 'işveren/işveren vekili'];
        $ad = trim((string) $this->sorumlu_kisi);

        // Kayıtta isim yerine genel ifade varsa firma yetkilisinin adı basılır.
        // Türkçe "İ" mb_strtolower'da "i̇" (i + nokta) olur; önce düz "i"ye çevrilir.
        $kucuk = mb_strtolower(strtr($ad, ['İ' => 'i', 'I' => 'ı']), 'UTF-8');

        return ($ad !== '' && ! in_array(preg_replace('/\s+/u', ' ', $kucuk), $genel, true)) ? $ad : $this->isverenAdi();
    }

    public function alanBolgeMetni(): string
    {
        return trim((string) $this->alan_bolge) ?: self::VARSAYILAN_ALAN;
    }

    public function gozetimAraligiMetni(): string
    {
        return trim((string) $this->gozetim_tarih_araligi) ?: ($this->rapor_tarihi ?? now())->format('d.m.Y');
    }

    /** Madde sorumlusu: boşsa "İşveren / Saha Sorumlusu". */
    public static function maddeSorumlusu(array $m): string
    {
        return trim((string) ($m['sorumlu'] ?? '')) ?: self::VARSAYILAN_SORUMLU;
    }

    /** Madde termini: girilmişse tarih; boşsa önceliğe göre Derhal / rapor tarihi + 3 / 7 / 30 gün. */
    public function maddeTermini(array $m): string
    {
        if (filled($m['termin'] ?? null)) {
            return \Illuminate\Support\Carbon::parse($m['termin'])->format('d.m.Y');
        }

        $oncelik = $m['oncelik'] ?? 'orta';
        $gun = array_key_exists($oncelik, self::TERMIN_GUN) ? self::TERMIN_GUN[$oncelik] : 7;   // kritik → null = Derhal

        return $gun === null ? 'Derhal' : ($this->rapor_tarihi ?? now())->copy()->addDays($gun)->format('d.m.Y');
    }
}
