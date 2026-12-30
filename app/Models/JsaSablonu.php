<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * JSA (İşe Özgü Risk Değerlendirmesi / Job Safety Analysis) kütüphane kaydı.
 *
 * Bir kayıt = bir iş için TAM bir analiz: başlık + doküman künyesi + tüm iş
 * adımları (`adimlar`) + notlar + imza bloğu. Firmadan bağımsızdır; çıktı
 * alınırken firma yalnız künyeye eklenir, analiz gövdesine dokunulmaz.
 *
 * @property array<int, array{sira: string, is_adimi: string, tehlikeler: string, sonuclar: string, baslangic_risk: string, kontrol_tedbirleri: string, kalinti_risk: string, sorumlu: string}> $adimlar
 * @property array<int, string> $notlar
 * @property array<int, array{rol: string, ad: ?string, imza: ?string, tarih: ?string}> $imza_rolleri
 * @property ?array<int, string> $tehlike_kategorileri Risk Kütüphanesi kategori anahtarları — bu
 *   JSA'nın kapsadığı işler; Risk Sihirbazı'nda eşleşen kategoriden madde eklenince önerilir.
 */
class JsaSablonu extends Model
{
    use HasFactory;

    protected $table = 'jsa_sablonlari';

    protected $guarded = ['id'];

    protected $casts = [
        'adimlar' => 'array',
        'notlar' => 'array',
        'imza_rolleri' => 'array',
        'tehlike_kategorileri' => 'array',
    ];

    /** Örnek şablondaki (DUVAR ÖRME) imza bloğu — Excel'de bulunamazsa varsayılan. */
    public const VARSAYILAN_IMZA_ROLLERI = [
        ['rol' => 'Hazırlayan (İSG / HSE)', 'ad' => null, 'imza' => null, 'tarih' => null],
        ['rol' => 'Gözden Geçiren (Süpervizör / Saha Mühendisi)', 'ad' => null, 'imza' => null, 'tarih' => null],
        ['rol' => 'Onaylayan (Proje Müdürü / İSG Müdürü)', 'ad' => null, 'imza' => null, 'tarih' => null],
    ];

    public const ADIM_SUTUNLARI = [
        'sira' => 'Sıra No',
        'is_adimi' => 'İş Adımı / Faaliyet',
        'tehlikeler' => 'Olası Tehlikeler',
        'sonuclar' => 'Olası Sonuçlar / Riskler',
        'baslangic_risk' => 'Başlangıç Risk Seviyesi',
        'kontrol_tedbirleri' => "Kontrol Tedbirleri (Gerekli KKD'ler Dahil)",
        'kalinti_risk' => 'Kalıntı Risk Seviyesi',
        'sorumlu' => 'Sorumlu',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Bu JSA'nın atandığı firmalar. Atanan JSA, firmanın "Evrakları İndir"
     * toplu ZIP'inde ve Profilim > Raporlar'da görünür (bkz. FirmaJsa).
     */
    public function firmalar(): BelongsToMany
    {
        return $this->belongsToMany(Firma::class, 'firma_jsa')->withTimestamps();
    }

    /** @param Builder<JsaSablonu> $query */
    public function scopeSahip(Builder $query, int $userId): void
    {
        $query->where('user_id', $userId);
    }

    /**
     * İmza bloğundaki bir rol "Hazırlayan" mı? Firma seçilince bu satır, firmaya
     * atanmış İş Güvenliği Uzmanı'nın (Firma.igu) adı + kaşesiyle doldurulur.
     */
    public static function hazirlayanRoluMu(?string $rol): bool
    {
        $n = strtr(mb_strtolower(trim((string) $rol)), ['ı' => 'i', 'İ' => 'i']);

        return str_starts_with($n, 'hazirlayan');
    }

    /** Bir risk seviyesi metnini renk anahtarına çevirir (yuksek/orta/dusuk/none). */
    public static function riskRengi(?string $seviye): string
    {
        $n = mb_strtolower(trim((string) $seviye));

        return match (true) {
            $n === '' => 'none',
            str_contains($n, 'çok yüksek') || str_contains($n, 'kritik') => 'kritik',
            str_contains($n, 'yüksek') => 'yuksek',
            str_contains($n, 'orta') => 'orta',
            str_contains($n, 'düşük') || str_contains($n, 'kabul') || str_contains($n, 'ihmal') => 'dusuk',
            default => 'none',
        };
    }

    /**
     * Sıfır migration ile `notlar._rams` içinde saklanan İş Yapım Metodu (RAMS) üst verilerini döndürür.
     *
     * @return array{belge_turu: string, yer: string, sorumlu: string, ekip_sayisi: string, kkd: array<int, string>, izinler: array<int, string>, ekipman: string, acil_durum: string, ekip_uyeleri: array<int, string>}
     */
    public function ramsMeta(): array
    {
        $ham = is_array($this->notlar) && isset($this->notlar['_rams']) && is_array($this->notlar['_rams'])
            ? $this->notlar['_rams']
            : [];

        return [
            'belge_turu' => in_array($ham['belge_turu'] ?? '', ['ikisi', 'metot', 'jsa'], true) ? $ham['belge_turu'] : 'ikisi',
            'yer' => (string) ($ham['yer'] ?? ''),
            'sorumlu' => (string) ($ham['sorumlu'] ?? ''),
            'ekip_sayisi' => (string) ($ham['ekip_sayisi'] ?? ''),
            'kkd' => array_values(array_filter((array) ($ham['kkd'] ?? []), 'is_string')),
            'izinler' => array_values(array_filter((array) ($ham['izinler'] ?? []), 'is_string')),
            'ekipman' => (string) ($ham['ekipman'] ?? ''),
            'acil_durum' => (string) ($ham['acil_durum'] ?? ''),
            'ekip_uyeleri' => array_values(array_filter(array_map('trim', (array) ($ham['ekip_uyeleri'] ?? [])), fn ($x) => $x !== '')),
        ];
    }

    /** `_rams` meta anahtarı hariç düz metin not listesi. @return array<int, string> */
    public function temizNotlar(): array
    {
        if (! is_array($this->notlar)) {
            return [];
        }

        return collect($this->notlar)
            ->reject(fn ($v, $k) => $k === '_rams' || ! is_string($v))
            ->map(fn (string $v) => trim($v))
            ->filter(fn (string $v) => $v !== '')
            ->values()
            ->all();
    }

    /** Düz notlar ile RAMS meta bilgisini tek JSON alanında birleştirir (0 migration). */
    public static function notlarVeRamsBirlestir(array $notlar, array $rams): array
    {
        $temizNotlar = array_values(array_filter(array_map('trim', array_filter($notlar, 'is_string')), fn ($x) => $x !== ''));

        $ramsDolu = filled(trim((string) ($rams['yer'] ?? '')))
            || filled(trim((string) ($rams['sorumlu'] ?? '')))
            || filled(trim((string) ($rams['ekip_sayisi'] ?? '')))
            || ! empty($rams['kkd'])
            || ! empty($rams['izinler'])
            || filled(trim((string) ($rams['ekipman'] ?? '')))
            || filled(trim((string) ($rams['acil_durum'] ?? '')))
            || ! empty($rams['ekip_uyeleri']);

        if (! $ramsDolu) {
            return $temizNotlar;
        }

        $temizNotlar['_rams'] = [
            'belge_turu' => in_array($rams['belge_turu'] ?? '', ['ikisi', 'metot', 'jsa'], true) ? $rams['belge_turu'] : 'ikisi',
            'yer' => trim((string) ($rams['yer'] ?? '')),
            'sorumlu' => trim((string) ($rams['sorumlu'] ?? '')),
            'ekip_sayisi' => trim((string) ($rams['ekip_sayisi'] ?? '')),
            'kkd' => array_values(array_unique(array_filter((array) ($rams['kkd'] ?? []), 'is_string'))),
            'izinler' => array_values(array_unique(array_filter((array) ($rams['izinler'] ?? []), 'is_string'))),
            'ekipman' => trim((string) ($rams['ekipman'] ?? '')),
            'acil_durum' => trim((string) ($rams['acil_durum'] ?? '')),
            'ekip_uyeleri' => array_values(array_filter(array_map('trim', (array) ($rams['ekip_uyeleri'] ?? [])), fn ($x) => $x !== '')),
        ];

        return $temizNotlar;
    }

    /** Bu kayıtta İş Yapım Metodu (RAMS) bilgisi var mı? */
    public function ramsVarMi(): bool
    {
        $r = $this->ramsMeta();
        if (filled($r['yer']) || filled($r['ekipman']) || filled($r['acil_durum']) || $r['kkd'] !== [] || $r['izinler'] !== [] || $r['ekip_uyeleri'] !== []) {
            return true;
        }

        return collect($this->adimlar ?? [])->contains(fn (array $a) => filled(trim((string) ($a['nasil_yapilir'] ?? ''))));
    }

    /** Kalıntı riski Yüksek (≥15) kalan adım sayısı. */
    public function yuksekKalintiRiskSayisi(): int
    {
        return collect($this->adimlar ?? [])->filter(function (array $a): bool {
            if (isset($a['kal_skor']) && is_numeric($a['kal_skor'])) {
                return (int) $a['kal_skor'] >= 15;
            }

            return in_array(static::riskRengi($a['kalinti_risk'] ?? null), ['yuksek', 'kritik'], true);
        })->count();
    }
}
