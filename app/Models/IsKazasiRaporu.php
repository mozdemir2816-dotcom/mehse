<?php

namespace App\Models;

use App\Support\RiskSkorlama;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * İş Kazası İnceleme ve Kök Neden Analiz Raporu — 6331 s.K. + isgpratik 6 adımlı
 * sihirbaz: Genel Bilgiler → 5 Neden → Balık Kılçığı (6M) → DÖF → Foto & Notlar
 * → Önizleme. `bes_neden` sabit 5 soruya karşılık gelen yanıt dizisidir.
 */
class IsKazasiRaporu extends Model
{
    protected $table = 'is_kazasi_raporlari';

    protected $guarded = ['id'];

    protected $casts = [
        'kaza_tarihi' => 'date',
        'sgk_bildirim_tarihi' => 'date',
        'kayip_gun_sayisi' => 'integer',
        'kok_neden_kategorileri' => 'array',
        'bes_neden' => 'array',
        'balik_kilcigi' => 'array',
        'dof_maddeleri' => 'array',
        'taniklar' => 'array',
        'fotograflar' => 'array',
        'yaralanmalar' => 'array',
        'sgk_bildirimi_yapildi' => 'boolean',
        'isyeri_hekimi_dahil' => 'boolean',
        'kinney_olasilik' => 'float',
        'kinney_frekans' => 'float',
        'kinney_siddet' => 'float',
    ];

    protected static function booted(): void
    {
        static::saving(function (IsKazasiRaporu $r): void {
            $r->belge_no ??= \App\Support\BelgeNumarasi::sonraki(static::class, 'belge_no', 'IKR-'.now()->format('Y').'-', 3);
        });
    }

    public function firma(): BelongsTo
    {
        return $this->belongsTo(Firma::class);
    }

    public function calisan(): BelongsTo
    {
        return $this->belongsTo(Calisan::class);
    }

    public function kazaMaliyetleri(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(KazaMaliyeti::class, 'is_kazasi_raporu_id');
    }

    public function kazaTuruEtiketi(): string
    {
        return config('isg.is_kazasi.kaza_turleri.'.$this->kaza_turu, $this->kaza_turu ?? '—');
    }

    public function agirlikDerecesiEtiketi(): string
    {
        return config('isg.is_kazasi.agirlik_dereceleri.'.$this->agirlik_derecesi, $this->agirlik_derecesi ?? '—');
    }

    public function durumEtiketi(): string
    {
        return config('isg.is_kazasi.rapor_durumlari.'.$this->durum, $this->durum ?? 'Taslak');
    }

    /** @return array<int, string> */
    public function kokNedenEtiketleri(): array
    {
        return collect($this->kok_neden_kategorileri ?? [])
            ->map(fn ($k) => config('isg.is_kazasi.kok_neden_kategorileri.'.$k, $k))
            ->all();
    }

    /**
     * Yaralanma satırları, etiketleriyle (PDF/ekran gösterimi).
     *
     * @return array<int, array{bolge: string, tur: string, aciklama: ?string}>
     */
    public function yaralanmaSatirlari(): array
    {
        return collect($this->yaralanmalar ?? [])
            ->map(fn (array $y) => [
                'bolge' => config('isg.is_kazasi.vucut_bolgeleri.'.($y['bolge'] ?? ''), $y['bolge'] ?? '—'),
                'tur' => config('isg.is_kazasi.yaralanma_turleri.'.($y['tur'] ?? ''), $y['tur'] ?? '—'),
                'aciklama' => filled($y['aciklama'] ?? null) ? trim($y['aciklama']) : null,
            ])
            ->all();
    }

    /** Kazanın Fine-Kinney puanı (O×F×Ş) — üçü de girilmişse. */
    public function kinneySonucu(): array
    {
        return RiskSkorlama::hesapla('fine_kinney', $this->kinney_olasilik, $this->kinney_siddet, $this->kinney_frekans);
    }

    public function kinneyDoluMu(): bool
    {
        return $this->kinney_olasilik !== null && $this->kinney_frekans !== null && $this->kinney_siddet !== null;
    }

    /**
     * 5 Neden — sabit soru ile yanıtı eşleştirir (boş yanıt atlanmaz; PDF'de
     * tümü gösterilir).
     *
     * @return array<int, array{no: int, soru: string, yanit: string}>
     */
    public function besNedenSatirlari(): array
    {
        $sorular = config('isg.is_kazasi.bes_neden_sorulari', []);
        $yanitlar = $this->bes_neden ?? [];

        return collect($sorular)
            ->map(fn (string $soru, int $i) => [
                'no' => $i + 1,
                'soru' => $soru,
                'yanit' => trim((string) ($yanitlar[$i] ?? '')),
            ])
            ->all();
    }

    /**
     * Balık kılçığı 6M kategorileri — her kategori için boş olmayan neden listesi.
     *
     * @return array<int, array{anahtar: string, etiket: string, aciklama: string, nedenler: array<int, string>}>
     */
    public function balikKilcigiKategorileri(): array
    {
        $veri = $this->balik_kilcigi ?? [];

        return collect(config('isg.balik_kilcigi.kategoriler', []))
            ->map(fn (array $tanim, string $anahtar): array => [
                'anahtar' => $anahtar,
                'etiket' => $tanim['ad'],
                'aciklama' => $tanim['aciklama'],
                'nedenler' => array_values(array_filter(
                    array_map('trim', (array) ($veri[$anahtar] ?? [])),
                    fn ($n) => $n !== '',
                )),
            ])
            ->values()
            ->all();
    }

    public function balikKilcigiBulguSayisi(): int
    {
        return collect($this->balikKilcigiKategorileri())->sum(fn (array $k) => count($k['nedenler']));
    }

    /** Yalnız 6M balık kılçığı kategorilerini döndürür (meta anahtarları dışlar). @return array<string, array<int, string>> */
    public function balikKilcigiSaf(): array
    {
        $veri = $this->balik_kilcigi ?? [];
        $saf = [];
        foreach (array_keys(config('isg.balik_kilcigi.kategoriler', [])) as $anahtar) {
            $saf[$anahtar] = array_values(array_filter(
                array_map('trim', (array) ($veri[$anahtar] ?? [])),
                fn ($n) => $n !== '',
            ));
        }

        return $saf;
    }

    /** Kronolojik olay zaman çizelgesi satırları (`balik_kilcigi._zaman_cizelgesi` — 0 migration). @return array<int, array{saat: string, aciklama: string, olay_ani: bool}> */
    public function zamanCizelgesiSatirlari(): array
    {
        $veri = $this->balik_kilcigi ?? [];

        return \App\Support\KokNedenAnalizMotoru::zamanCizelgesiSirala((array) ($veri['_zaman_cizelgesi'] ?? []));
    }

    /** Paralel / ek 5 Neden kök neden zincirleri (`balik_kilcigi._ek_zincirler` — 0 migration). @return array<int, array{baslangic: string, adimlar: array<int, string>, kok_neden: string}> */
    public function ekKokNedenZincirleri(): array
    {
        $veri = $this->balik_kilcigi ?? [];
        $ham = (array) ($veri['_ek_zincirler'] ?? []);

        return collect($ham)
            ->map(function (array $z): array {
                $baslangic = trim((string) ($z['baslangic'] ?? ''));
                $adimlar = array_values(array_filter(
                    array_map('trim', (array) ($z['adimlar'] ?? [])),
                    fn ($a) => $a !== '',
                ));
                $kok = $adimlar !== [] ? end($adimlar) : $baslangic;

                return [
                    'baslangic' => $baslangic,
                    'adimlar' => $adimlar,
                    'kok_neden' => (string) $kok,
                ];
            })
            ->filter(fn (array $z) => $z['baslangic'] !== '' || $z['adimlar'] !== [])
            ->values()
            ->all();
    }

    /** DÖF aksiyonlarının 5 Basamaklı Kontrol Hiyerarşisi özeti. */
    public function kontrolHiyerarsisiOzeti(): array
    {
        return \App\Support\KokNedenAnalizMotoru::kontrolHiyerarsisiAnalizi($this->dofSatirlari());
    }

    /** @return array<int, array<string, mixed>> Doldurulmuş (açıklaması olan) DÖF maddeleri. */
    public function dofSatirlari(): array
    {
        return collect($this->dof_maddeleri ?? [])
            ->filter(fn (array $d) => filled(trim((string) ($d['aciklama'] ?? ''))))
            ->values()
            ->all();
    }

    public function dofTipEtiketi(?string $tip): string
    {
        if (in_array($tip, ['egitim', 'idari'], true)) {
            return config('isg.is_kazasi.dof_onlem_tipleri.yonetsel', '4. İdari / Yönetsel Önlem & Eğitim');
        }

        return config('isg.is_kazasi.dof_onlem_tipleri.'.$tip, $tip ?? '—');
    }

    public function dofDurumEtiketi(?string $durum): string
    {
        return config('isg.is_kazasi.dof_durumlari.'.$durum, $durum ?? '—');
    }

    /**
     * SGK bildirimi için son gün — kazadan sonraki 3 iş günü (6331 m.14, 5510 m.13).
     * Hafta sonları ve Türkiye resmi tatilleri SgkBildirimSayaci ile atlanır.
     */
    public function sgkSonTarih(): ?\Illuminate\Support\Carbon
    {
        return $this->kaza_tarihi
            ? \App\Support\SgkBildirimSayaci::isGunuEkle($this->kaza_tarihi, 3)
            : null;
    }

    /** Bildirim yasal süreden sonra mı yapıldı (ya da süre geçti ve hâlâ yapılmadı mı)? */
    public function sgkBildirimiGecikti(): bool
    {
        $son = $this->sgkSonTarih();
        if (! $son) {
            return false;
        }
        if ($this->sgk_bildirimi_yapildi) {
            return $this->sgk_bildirim_tarihi !== null && $this->sgk_bildirim_tarihi->gt($son);
        }

        return now()->startOfDay()->gt($son);
    }

    /** Zorunlu alan eksikleri (Önizleme adımı). @return array<int, string> */
    public function eksikAlanlar(): array
    {
        $eksik = [];

        if (blank($this->kaza_tarihi)) {
            $eksik[] = 'Kaza Tarihi';
        }
        if (blank($this->kazazede_ad_soyad)) {
            $eksik[] = 'Kazazede Adı';
        }
        if (blank($this->kaza_yeri)) {
            $eksik[] = 'Kaza Yeri';
        }
        if (blank($this->kaza_tanimi)) {
            $eksik[] = 'Kaza Özeti';
        }

        return $eksik;
    }
}
