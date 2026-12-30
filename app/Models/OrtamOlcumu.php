<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * İş Hijyeni / Ortam Ölçümleri Takibi — firma başına bir kayıt. Her ölçüm satırı
 * için ölçüm tarihi + periyot girilince bir sonraki ölçüm tarihi otomatik
 * hesaplanır; ölçülen değer sınır değerle karşılaştırılıp sonuç işaretlenir.
 */
class OrtamOlcumu extends Model
{
    use HasFactory;

    protected $table = 'ortam_olcumleri';

    protected $guarded = ['id'];

    protected $casts = [
        'olcumler' => 'array',
    ];

    protected static function booted(): void
    {
        static::saving(function (OrtamOlcumu $o): void {
            $hamEski = $o->getRawOriginal('olcumler');
            $eskiListe = is_string($hamEski) ? (json_decode($hamEski, true) ?: []) : (is_array($hamEski) ? $hamEski : []);

            $o->olcumler = collect($o->olcumler ?? [])->values()->map(function (array $m, int $i) use ($eskiListe): array {
                $m = array_merge([
                    'parametre' => '', 'grup' => null, 'olcum_tipi' => 'ortam', 'bolge' => null,
                    'periyot_ay' => 24, 'olcum_tarihi' => null, 'sonraki_olcum_tarihi' => null,
                    'laboratuvar' => null, 'yetki_no' => null, 'rapor_no' => null,
                    'olculen_deger' => null, 'sinir_deger' => null, 'birim' => null,
                    'sonuc' => 'bekliyor', 'not' => null, 'gecmis' => [],
                ], $m);

                $m['periyot_ay'] = max(1, (int) ($m['periyot_ay'] ?: 24));
                $m['sonuc'] = array_key_exists($m['sonuc'], config('isg.ortam_olcum.sonuclar')) ? $m['sonuc'] : 'bekliyor';
                $m['gecmis'] = array_values((array) ($m['gecmis'] ?? []));

                // Değer + sınır sayısal ve sonuç henüz seçilmemişse otomatik belirle.
                if ($m['sonuc'] === 'bekliyor' && ($oto = static::otomatikSonuc($m['olculen_deger'], $m['sinir_deger'], $m['birim'] ?? null, $m['parametre'] ?? null))) {
                    $m['sonuc'] = $oto;
                }

                // Ölçüm tarihi / periyot değiştiğinde (sonraki tarih elle değiştirilmediyse) yeniden hesapla.
                $eski = is_array($eskiListe[$i] ?? null) ? $eskiListe[$i] : null;
                $tarihVeyaPeriyotDegisti = $eski !== null
                    && (($eski['olcum_tarihi'] ?? null) !== $m['olcum_tarihi'] || (int) ($eski['periyot_ay'] ?? 24) !== $m['periyot_ay'])
                    && ($eski['sonraki_olcum_tarihi'] ?? null) === $m['sonraki_olcum_tarihi'];

                if (! empty($m['olcum_tarihi']) && (empty($m['sonraki_olcum_tarihi']) || $tarihVeyaPeriyotDegisti)) {
                    $m['sonraki_olcum_tarihi'] = Carbon::parse($m['olcum_tarihi'])
                        ->addMonthsNoOverflow($m['periyot_ay'])->toDateString();
                }

                return $m;
            })->values()->all();

            // Kaldırılan satır veya geçmiş kayıtlarındaki yetim laboratuvar PDF'lerini temizle
            $eskiDosyalar = static::dosyaYollariniTopla($eskiListe);
            $yeniDosyalar = static::dosyaYollariniTopla($o->olcumler ?? []);
            foreach (array_diff($eskiDosyalar, $yeniDosyalar) as $yetim) {
                Storage::disk('local')->delete($yetim);
            }
        });

        static::deleting(function (OrtamOlcumu $o): void {
            foreach (static::dosyaYollariniTopla($o->olcumler ?? []) as $dosya) {
                Storage::disk('local')->delete($dosya);
            }
        });
    }

    /** @return array<int, string> */
    private static function dosyaYollariniTopla(array $olcumler): array
    {
        $yollar = [];
        foreach ($olcumler as $satir) {
            if (! is_array($satir)) {
                continue;
            }
            if (filled($satir['rapor_dosyasi'] ?? null)) {
                $yollar[] = (string) $satir['rapor_dosyasi'];
            }
            foreach ((array) ($satir['gecmis'] ?? []) as $g) {
                if (is_array($g) && filled($g['rapor_dosyasi'] ?? null)) {
                    $yollar[] = (string) $g['rapor_dosyasi'];
                }
            }
        }

        return array_values(array_unique($yollar));
    }

    /** Gürültü Yön. m.5 maruziyet sınır değeri, LEX,8h dB(A). */
    public const GURULTU_SINIR_DB = 87.0;

    public static function gurultuMu(?string $birim, ?string $parametre): bool
    {
        $birimK = mb_strtolower((string) $birim, 'UTF-8');
        $paramK = mb_strtolower((string) $parametre, 'UTF-8');

        return str_contains($birimK, 'db')
            || str_contains($paramK, 'gürültü')
            || str_contains($paramK, 'gurultu');
    }

    /**
     * Ölçülen değer sınır değerle karşılaştırılır (ikisi de sayıysa):
     * - Gürültü / dB(A) ölçümleri logaritmik ölçektedir (Gürültü Yön. m.5):
     *   > 87 dB(A) maruziyet sınır değeri → asim (daha düşük girilen sınır, ör. eski 85, eylem değeridir),
     *   ≥ 80 dB(A) (en düşük maruziyet eylem değeri) → sinir, < 80 → uygun.
     * - Diğer lineer ölçümlerde: sınırı aşan → asim, sınırın %80'i ve üstü → sinir, altı → uygun.
     * Sınırı "—" olan (ör. aydınlatma — alt sınır) ölçümlerde null döner, elle seçilir.
     */
    public static function otomatikSonuc(mixed $olculen, mixed $sinir, ?string $birim = null, ?string $parametre = null): ?string
    {
        $sayi = fn ($v) => is_numeric($v = str_replace(',', '.', trim((string) $v))) ? (float) $v : null;
        $o = $sayi($olculen);
        $s = $sayi($sinir);

        if ($o === null || $s === null || $s <= 0) {
            return null;
        }

        $birimK = mb_strtolower((string) $birim, 'UTF-8');
        $paramK = mb_strtolower((string) $parametre, 'UTF-8');

        if (static::gurultuMu($birim, $parametre)) {
            return match (true) {
                $o > max($s, static::GURULTU_SINIR_DB) => 'asim',
                $o >= 80.0 => 'sinir',
                default => 'uygun',
            };
        }

        // Aydınlatma (TS EN 12464-1): verilen sınır değer ASGARİ (alt) sınırdır.
        $aydinlatmaMu = str_contains($birimK, 'lüks')
            || str_contains($birimK, 'lux')
            || str_contains($paramK, 'aydınlatma')
            || str_contains($paramK, 'aydinlatma');

        if ($aydinlatmaMu) {
            return match (true) {
                $o < $s => 'asim',
                $o <= $s * 1.15 => 'sinir',
                default => 'uygun',
            };
        }

        // Titreşim Yön. m.5: El-Kol eylem değeri 2,5 m/s² (sınır 5), Tüm Vücut eylem değeri 0,5 m/s² (sınır 1,15).
        $titresimMu = str_contains($paramK, 'titreşim')
            || str_contains($paramK, 'titresim')
            || str_contains($birimK, 'm/s²')
            || str_contains($birimK, 'm/s2');

        if ($titresimMu) {
            $tumVucut = str_contains($paramK, 'vücut') || str_contains($paramK, 'vucut') || $s <= 1.5;
            $eylem = $tumVucut ? 0.5 : 2.5;

            return match (true) {
                $o > $s => 'asim',
                $o >= $eylem => 'sinir',
                default => 'uygun',
            };
        }

        return match (true) {
            $o > $s => 'asim',
            $o >= $s * (float) config('isg.ortam_olcum.sinir_yakin_orani', 0.8) => 'sinir',
            default => 'uygun',
        };
    }

    /**
     * Çalışanların Gürültü ile İlgili Risklerden Korunmalarına Dair Yönetmelik m.5:
     * 3 kademeli yasal maruziyet eşiği (80 / 85 / 87 dB(A)).
     *
     * @return array{kod: string, etiket: string, aksiyon: string}|null
     */
    public static function gurultuEylemSeviyesi(mixed $olculen): ?array
    {
        $temiz = str_replace(',', '.', trim((string) $olculen));
        if (! is_numeric($temiz)) {
            return null;
        }
        $db = (float) $temiz;

        return match (true) {
            $db > static::GURULTU_SINIR_DB => [
                'kod' => 'sinir_asimi',
                'etiket' => '> 87 dB(A) Maruziyet Sınır Değeri Aşıldı',
                'aksiyon' => 'Gürültü Yön. m.5/1-a: KKD zayıflatması dahil asla aşılamaz; derhal teknik/mühendislik önlemleri ve iş organizasyonu uygulanmalıdır.',
            ],
            $db >= 85.0 => [
                'kod' => 'en_yuksek_eylem',
                'etiket' => '≥ 85 dB(A) En Yüksek Maruziyet Eylem Değeri',
                'aksiyon' => 'Gürültü Yön. m.5/1-b: Kulak koruyucu KKD kullanımı ZORUNLU, gürültülü alan işaretlenmeli ve periyodik odyometri takibi yapılmalıdır.',
            ],
            $db >= 80.0 => [
                'kod' => 'en_dusuk_eylem',
                'etiket' => '≥ 80 dB(A) En Düşük Maruziyet Eylem Değeri',
                'aksiyon' => 'Gürültü Yön. m.5/1-c: Çalışanların kullanımına hazır kulak koruyucu KKD bulundurulmalı ve bilgilendirme yapılmalıdır.',
            ],
            default => [
                'kod' => 'uygun',
                'etiket' => '< 80 dB(A) Eylem Değeri Altında',
                'aksiyon' => 'Yasal gürültü eylem değerlerinin altındadır.',
            ],
        };
    }

    /** Ölçüm satırının termin durumu: olculmedi | gecikmis | yaklasan | guncel. */
    public static function terminDurumu(array $m): string
    {
        if (empty($m['olcum_tarihi'])) {
            return 'olculmedi';
        }

        if (empty($m['sonraki_olcum_tarihi'])) {
            return 'guncel';
        }

        $kalan = (int) Carbon::today()->diffInDays(Carbon::parse($m['sonraki_olcum_tarihi']), false);

        return match (true) {
            $kalan < 0 => 'gecikmis',
            $kalan <= (int) config('isg.ortam_olcum.yaklasan_gun', 60) => 'yaklasan',
            default => 'guncel',
        };
    }

    public function firma(): BelongsTo
    {
        return $this->belongsTo(Firma::class);
    }

    public static function firmaIcin(Firma $firma): self
    {
        $kayit = static::firstOrNew(['firma_id' => $firma->id]);

        if (! $kayit->exists) {
            $kayit->olcumler = [];
            $kayit->save();
        }

        return $kayit;
    }

    /** En az bir ölçüme tarih girilmiş mi (Kontrol Merkezi kriteri). */
    public function baslatilmisMi(): bool
    {
        return collect($this->olcumler ?? [])->contains(fn (array $m) => filled($m['olcum_tarihi'] ?? null));
    }

    /** Ölçümü geçmiş / verilen gün içinde dolacak ölçümler. */
    public function yaklasanlar(int $gun = 60): array
    {
        $sinir = Carbon::today()->addDays($gun);

        return collect($this->olcumler ?? [])
            ->filter(fn (array $m) => filled($m['sonraki_olcum_tarihi'] ?? null)
                && Carbon::parse($m['sonraki_olcum_tarihi'])->lte($sinir))
            ->values()->all();
    }

    public function ozet(): array
    {
        $olcumler = collect($this->olcumler ?? []);

        return [
            'toplam' => $olcumler->count(),
            'uygun' => $olcumler->where('sonuc', 'uygun')->count(),
            'bekleyen' => $olcumler->where('sonuc', 'bekliyor')->count(),
            'asim' => $olcumler->where('sonuc', 'asim')->count(),
            'yaklasan' => count($this->yaklasanlar()),
            'gecikmis' => $olcumler->filter(fn (array $m) => static::terminDurumu($m) === 'gecikmis')->count(),
            'olculmedi' => $olcumler->filter(fn (array $m) => static::terminDurumu($m) === 'olculmedi')->count(),
        ];
    }
}
