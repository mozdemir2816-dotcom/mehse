<?php

namespace App\Models;

use App\Support\AcilDurumKonuSecici;
use App\Support\AcilEkipDurumu;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Acil Durum Eylem Planı — firma başına bir kayıt. Konu sayfaları, destek
 * ekipleri ve kapak çerçevesi seçilir; `AcilDurumPlaniUretici` PDF üretir.
 */
class AcilDurumPlani extends Model
{
    use HasFactory;

    protected $table = 'acil_durum_planlari';

    protected $guarded = ['id'];

    protected $casts = [
        'rapor_tarihi' => 'date',
        'gecerlilik_tarihi' => 'date',
        'toplanma_revizyon_tarihi' => 'date',
        'ortak_alan_koordinasyonu' => 'boolean',
        'konular' => 'array',
        'uygulanmayan_senaryolar' => 'array',
        'ekipler' => 'array',
        'uygulama' => 'array',
    ];

    protected static function booted(): void
    {
        static::saving(function (AcilDurumPlani $p): void {
            $p->dokuman_no ??= \App\Support\BelgeNumarasi::sonraki(static::class, 'dokuman_no', 'AD-'.now()->format('Y').'-', 2);
            $p->kapak_cercevesi ??= 'klasik';

            // Yangın, iş kazası ve elektrik çarpması her planda (01.11.2026).
            $p->konular = empty($p->konular)
                ? AcilDurumKonuSecici::firmaIcin($p->firma)
                : AcilDurumKonuSecici::zorunluEkle($p->konular);

            // [H4] 6331 otomatik vade: ilk kayıtta veya rapor_tarihi değiştiğinde (elle değiştirilmediyse) 2/4/6 yıl olarak yeniden hesapla.
            $vadeYenile = ! $p->gecerlilik_tarihi
                || ($p->isDirty('rapor_tarihi') && ! $p->isDirty('gecerlilik_tarihi'));

            if ($p->rapor_tarihi && $vadeYenile) {
                $sinif = $p->firma?->tehlike_sinifi ?? 'az_tehlikeli';
                $yil = (int) config('isg.acil_durum.gecerlilik_yili.'.$sinif, 6);
                $p->gecerlilik_tarihi = Carbon::parse($p->rapor_tarihi)->addYears($yil);
            }
        });
    }

    public function firma(): BelongsTo
    {
        return $this->belongsTo(Firma::class);
    }

    /** Seçili konuların ad listesi (config sırasında). */
    public function konuAdlari(): array
    {
        return collect(config('isg.acil_durum.konular'))
            ->whereIn('anahtar', $this->konular ?? [])
            ->pluck('ad')
            ->all();
    }

    /**
     * Ekip anahtarı => isimler. Acil Durum Ekipleri sayfasında üyesi olan
     * ekip, plandaki elle yazılmış isimlerin yerine geçer.
     *
     * @return array<string, array<int, string>>
     */
    public function ekipListesi(): array
    {
        $kayitli = $this->firma ? AcilEkipDurumu::planListesi($this->firma) : [];
        $ekipler = array_replace($this->ekipler ?? [], $kayitli);

        return collect(config('isg.acil_durum.ekipler'))
            ->mapWithKeys(fn ($ad, $anahtar) => [$anahtar => array_values(array_filter($ekipler[$anahtar] ?? []))])
            ->all();
    }

    /**
     * Plan PDF'indeki görevli listesi (Acil Durumlar Yön. Md.12/1-f-4 ve
     * Md.11/9: adı soyadı, unvanı, sorumluluk alanı, iletişim; varsa yedek).
     * Acil Durum Ekipleri sayfasında üyesi olan ekip ayrıntılı gelir; yoksa
     * plandaki elle yazılmış isimler yalnız adla listelenir.
     *
     * @return array<string, array<int, array{ad: string, gorev: ?string, bolum: ?string, telefon: ?string, yedek: bool, lider: bool, vardiya: ?string}>>
     */
    public function ekipDetaylari(?array $anahtarlar = null): array
    {
        $anahtarlar ??= array_keys(config('isg.acil_durum.ekipler'));
        $kayitli = [];
        $normAd = static fn (?string $ad): string => mb_strtolower(preg_replace('/\s+/u', ' ', trim((string) $ad)) ?? '', 'UTF-8');
        $calisanTel = [];

        if ($this->firma) {
            foreach ($this->firma->calisanlar()->whereNotNull('telefon')->get(['ad_soyad', 'telefon']) as $c) {
                $tel = trim((string) $c->telefon);
                $k = $normAd($c->ad_soyad);
                if ($k !== '' && $tel !== '') {
                    $calisanTel[$k] ??= $tel;
                }
            }

            foreach (AcilEkipDurumu::ekipler($this->firma) as $ekip) {
                $ekip->uyeler->loadMissing('calisan:id,ad_soyad,telefon');
                $anahtar = $ekip->turBilgisi()['plan'] ?? null;

                foreach ($anahtar ? $ekip->uyeler : [] as $u) {
                    if (AcilEkipDurumu::pasifUyeMi($u)) {
                        continue;
                    }
                    $tel = trim((string) ($u->telefon ?? ''))
                        ?: trim((string) ($u->calisan?->telefon ?? ''))
                        ?: ($calisanTel[$normAd($u->ad_soyad)] ?? null);

                    $kayitli[$anahtar][] = [
                        'ad' => $u->ad_soyad, 'gorev' => $u->gorev, 'bolum' => $u->bolum, 'telefon' => $tel ?: null,
                        'yedek' => $u->uyelik === 'yedek', 'lider' => (bool) $u->lider, 'vardiya' => $u->vardiya,
                        'belge_no' => $u->belge_no, 'belge_bitis' => $u->belge_bitis,
                    ];
                }
            }
        }

        return collect($anahtarlar)->mapWithKeys(fn ($anahtar) => [
            $anahtar => $kayitli[$anahtar] ?? collect($this->ekipler[$anahtar] ?? [])->filter()->map(fn ($isim) => [
                'ad' => $isim, 'gorev' => null, 'bolum' => null, 'telefon' => $calisanTel[$normAd($isim)] ?? null,
                'yedek' => false, 'lider' => false, 'vardiya' => null,
                'belge_no' => null, 'belge_bitis' => null,
            ])->values()->all(),
        ])->all();
    }

    /** Planın tahliye planı görseli: yüklenen görsel, yoksa kaydedilmiş kroki görüntüsü (tam yol). */
    public function tahliyeGorselYolu(): ?string
    {
        if ($this->tahliye_plani_gorseli) {
            foreach ([storage_path('app/public/'.$this->tahliye_plani_gorseli), public_path('storage/'.$this->tahliye_plani_gorseli)] as $yol) {
                if (is_file($yol)) {
                    return $yol;
                }
            }
        }

        $kroki = AcilDurumKrokisi::query()->where('firma_id', $this->firma_id)->first();
        $yol = $kroki?->gorsel_yolu ? storage_path('app/public/'.$kroki->gorsel_yolu) : null;

        return $yol && is_file($yol) ? $yol : null;
    }

    public static function firmaIcin(Firma $firma): self
    {
        $plan = static::firstOrNew(['firma_id' => $firma->id]);

        if (! $plan->exists) {
            $plan->rapor_tarihi = now();
            $plan->save();
        }

        return $plan;
    }

    /** ADEP için deterministik SHA-256 belge bütünlük doğrulama özeti. */
    public function belgeHash(): string
    {
        return hash('sha256', implode('|', [
            'MEHSE-ADEP-V1',
            (string) $this->id,
            (string) $this->firma_id,
            (string) ($this->dokuman_no ?? ''),
            (string) ($this->revizyon_no ?? '00'),
            (string) ($this->rapor_tarihi?->toDateString() ?? ''),
            (string) ($this->gecerlilik_tarihi?->toDateString() ?? ''),
            (string) ($this->toplanma_yeri ?? ''),
            json_encode($this->konular ?? []),
            json_encode($this->ekipListesi()),
        ]));
    }

    /** @return array<string, mixed> */
    public function tatbikatPeriyodu(): array
    {
        return \App\Support\TatbikatPeriyodu::firmaOzeti($this->firma);
    }
}
