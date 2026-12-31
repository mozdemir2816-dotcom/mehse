<?php

namespace App\Support;

use App\Models\Calisan;
use App\Models\CezaTebligTutanagi;
use App\Models\Firma;
use App\Models\IsIzinFormu;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * İş İzni (PTW) "Şart Tamamlanmadan İş Başlamaz" Uygunluk ve Blokaj Motoru.
 *
 * Seçilen her çalışan için:
 *  - Temel İSG Eğitimi (Çok Tehlikeli: 1 yıl · Tehlikeli: 2 yıl · Az Tehlikeli: 3 yıl)
 *  - Periyodik Sağlık Muayenesi (Çok Tehlikeli: 1 yıl · Tehlikeli: 3 yıl · Az Tehlikeli: 5 yıl)
 * geçerliliklerini hesaplar. Eksik veya süresi dolmuş belge varsa iznin
 * "Onaylandı / Açık" durumuna geçmesini bloklar (Taslak kayda izin verir).
 *
 * Aynı hesap kuralları Çalışan 360° Özlük Kartı ve "Kimin neyi eksik?" filtrelerinin de tek kaynağıdır.
 */
class IsIzinUygunlukKontrol
{
    public const YAKLASMA_GUN = 30;

    public const DURUM_ETIKETLERI = [
        'gecerli' => 'Geçerli',
        'yaklasan' => 'Yaklaşıyor (≤30 gün)',
        'dolmus' => 'Süresi Doldu',
        'eksik' => 'Eksik',
    ];

    /** Temel İSG Eğitimi geçerlilik süresi (yıl) — Çalışanların İSG Eğitimlerinin Usul ve Esasları Hk. Yön. */
    public static function egitimGecerlilikYili(?string $tehlikeSinifi): int
    {
        return match ($tehlikeSinifi) {
            'cok_tehlikeli' => 1,
            'tehlikeli' => 2,
            default => 3,
        };
    }

    /** Periyodik Sağlık Muayenesi geçerlilik süresi (yıl) — İşyeri Hekimi Yön. m.9/2-c. */
    public static function muayeneGecerlilikYili(?string $tehlikeSinifi): int
    {
        return match ($tehlikeSinifi) {
            'cok_tehlikeli' => 1,
            'tehlikeli' => 3,
            default => 5,
        };
    }

    /**
     * Tek çalışanın Temel İSG Eğitimi, Periyodik Sağlık Muayenesi ve KKD uygunluk özeti.
     *
     * @return array{
     *     calisan_id: int,
     *     ad_soyad: string,
     *     gorev: ?string,
     *     tehlike_sinifi: string,
     *     uygun: bool,
     *     egitim: array{son_tarih: ?Carbon, bitis_tarihi: ?Carbon, periyot_yil: int, kalan_gun: ?int, durum: string, etiket: string, uygun: bool, mesaj: ?string},
     *     muayene: array{son_tarih: ?Carbon, bitis_tarihi: ?Carbon, periyot_yil: int, kalan_gun: ?int, durum: string, etiket: string, uygun: bool, mesaj: ?string},
     *     engeller: array<int, string>
     * }
     */
    public static function calisanDurumu(Calisan $calisan, ?string $tehlikeSinifi = null, ?Carbon $referans = null): array
    {
        $bugun = ($referans ?? Carbon::today())->copy()->startOfDay();
        $sinif = $tehlikeSinifi ?? $calisan->firma?->tehlike_sinifi ?? 'tehlikeli';

        $egitimYil = static::egitimGecerlilikYili($sinif);
        $muayeneYil = static::muayeneGecerlilikYili($sinif);

        // 1) Temel İSG Eğitimi: temel İSG kaydı varsa öncelikli, yoksa en son eğitim kaydı
        $egitimKayitlari = $calisan->relationLoaded('egitimKayitlari')
            ? $calisan->egitimKayitlari
            : $calisan->egitimKayitlari()->get(['id', 'calisan_id', 'tur', 'tarih']);

        $temelEgitimler = $egitimKayitlari->filter(function ($e) {
            $t = mb_strtolower((string) ($e->tur ?? ''), 'UTF-8');

            return str_contains($t, 'temel') || $t === 'isg' || $t === 'genel_isg';
        });
        $egitimKaynak = $temelEgitimler->isNotEmpty() ? $temelEgitimler : $egitimKayitlari;
        $sonEgitimHam = $egitimKaynak->whereNotNull('tarih')->sortByDesc('tarih')->first()?->tarih;
        $sonEgitim = $sonEgitimHam ? Carbon::parse($sonEgitimHam)->startOfDay() : null;

        $egitim = static::belgeDegerlendir(
            adSoyad: $calisan->ad_soyad,
            belgeAdi: 'Temel İSG Eğitimi',
            sonTarih: $sonEgitim,
            periyotYil: $egitimYil,
            bugun: $bugun,
        );

        // 2) Periyodik Sağlık Muayenesi (EK-2)
        $muayeneler = $calisan->relationLoaded('muayeneFormlari')
            ? $calisan->muayeneFormlari
            : $calisan->muayeneFormlari()->get(['id', 'calisan_id', 'muayene_tarihi', 'muayene_turu']);

        $sonMuayeneHam = $muayeneler->whereNotNull('muayene_tarihi')->sortByDesc('muayene_tarihi')->first()?->muayene_tarihi;
        $sonMuayene = $sonMuayeneHam ? Carbon::parse($sonMuayeneHam)->startOfDay() : null;

        $muayene = static::belgeDegerlendir(
            adSoyad: $calisan->ad_soyad,
            belgeAdi: 'Periyodik Sağlık Muayenesi',
            sonTarih: $sonMuayene,
            periyotYil: $muayeneYil,
            bugun: $bugun,
        );

        $engeller = array_values(array_filter([$egitim['mesaj'], $muayene['mesaj']]));

        return [
            'calisan_id' => (int) $calisan->id,
            'ad_soyad' => (string) $calisan->ad_soyad,
            'gorev' => $calisan->gorev,
            'tehlike_sinifi' => $sinif,
            'uygun' => $egitim['uygun'] && $muayene['uygun'],
            'egitim' => $egitim,
            'muayene' => $muayene,
            'engeller' => $engeller,
        ];
    }

    /**
     * Seçilen çalışan ID'leri için toplu uygunluk kontrolü (canlı rozetler & blokaj).
     *
     * @param  array<int, int|string>  $calisanIdleri
     * @return array{
     *     uygun: bool,
     *     secili_sayisi: int,
     *     egitim_uygun: bool,
     *     muayene_uygun: bool,
     *     egitim_engelleri: array<int, string>,
     *     muayene_engelleri: array<int, string>,
     *     sicak_is_engelleri: array<int, string>,
     *     engeller: array<int, string>,
     *     satirlar: array<int, array<string, mixed>>
     * }
     */
    public static function calisanlariKontrolEt(?Firma $firma, array $calisanIdleri, ?Carbon $referans = null): array
    {
        $idler = array_values(array_unique(array_filter(array_map('intval', $calisanIdleri))));

        if (! $firma || $idler === []) {
            return [
                'uygun' => true,
                'secili_sayisi' => 0,
                'egitim_uygun' => true,
                'muayene_uygun' => true,
                'egitim_engelleri' => [],
                'muayene_engelleri' => [],
                'sicak_is_engelleri' => [],
                'engeller' => [],
                'satirlar' => [],
            ];
        }

        $calisanlar = Calisan::query()
            ->where('firma_id', $firma->id)
            ->whereIn('id', $idler)
            ->with([
                'egitimKayitlari:id,calisan_id,tur,tarih',
                'muayeneFormlari:id,calisan_id,muayene_tarihi,muayene_turu',
            ])
            ->orderBy('ad_soyad')
            ->get();

        $satirlar = [];
        $egitimEngelleri = [];
        $muayeneEngelleri = [];

        foreach ($calisanlar as $c) {
            $d = static::calisanDurumu($c, $firma->tehlike_sinifi, $referans);
            $satirlar[] = $d;

            if (! $d['egitim']['uygun'] && $d['egitim']['mesaj']) {
                $egitimEngelleri[] = $d['egitim']['mesaj'];
            }
            if (! $d['muayene']['uygun'] && $d['muayene']['mesaj']) {
                $muayeneEngelleri[] = $d['muayene']['mesaj'];
            }
        }

        $engeller = array_merge($egitimEngelleri, $muayeneEngelleri);

        return [
            'uygun' => $engeller === [],
            'secili_sayisi' => count($satirlar),
            'egitim_uygun' => $egitimEngelleri === [],
            'muayene_uygun' => $muayeneEngelleri === [],
            'egitim_engelleri' => $egitimEngelleri,
            'muayene_engelleri' => $muayeneEngelleri,
            'sicak_is_engelleri' => [],
            'engeller' => $engeller,
            'satirlar' => $satirlar,
        ];
    }

    /**
     * Kayıtlı bir İş İzin Formu için tam uygunluk ve blokaj kontrolü:
     *  - Seçili tüm çalışanların Temel İSG Eğitimi + Periyodik Sağlık Muayenesi
     *  - Sıcak iş izninde (formda aktifse) Yangın Gözcüsü + Yangın Söndürücü zorunlu onayları
     */
    public static function formuKontrolEt(IsIzinFormu $form, ?Carbon $referans = null): array
    {
        $form->loadMissing('firma');
        $idler = collect($form->calisanlar ?? [])
            ->map(fn ($c) => is_array($c) ? (int) ($c['id'] ?? 0) : (int) $c)
            ->filter()
            ->values()
            ->all();

        $sonuc = static::calisanlariKontrolEt($form->firma, $idler, $referans);

        $sicakIsEngelleri = [];
        if (in_array('sicak_is', (array) ($form->izin_turleri ?? []), true) && is_array($form->kontroller['_sicak_is'] ?? null)) {
            $si = $form->kontroller['_sicak_is'];
            if (empty($si['yangin_gozcusu'])) {
                $sicakIsEngelleri[] = 'Sıcak iş izni: "Yangın gözcüsü görevli" zorunlu onayı işaretlenmemiş.';
            }
            if (empty($si['yangin_sondurucu'])) {
                $sicakIsEngelleri[] = 'Sıcak iş izni: "Yangın söndürücü hazır" zorunlu onayı işaretlenmemiş.';
            }
        }

        if ($sicakIsEngelleri !== []) {
            $sonuc['sicak_is_engelleri'] = $sicakIsEngelleri;
            $sonuc['engeller'] = array_merge($sonuc['engeller'], $sicakIsEngelleri);
            $sonuc['uygun'] = false;
        }

        return $sonuc;
    }

    /**
     * "Kimin neyi eksik?" — Temel İSG Eğitimi eksik veya tehlike sınıfına göre süresi geçmiş çalışanlar.
     * SQLite (test) ve MySQL (canlı) ile birebir uyumludur.
     */
    public static function egitimEksikVeyaGecmisSorgusu(Builder $query, ?Carbon $referans = null): Builder
    {
        $bugun = ($referans ?? Carbon::today())->copy()->startOfDay();
        $esikCok = $bugun->copy()->subYears(static::egitimGecerlilikYili('cok_tehlikeli'))->toDateString();
        $esikTeh = $bugun->copy()->subYears(static::egitimGecerlilikYili('tehlikeli'))->toDateString();
        $esikAz = $bugun->copy()->subYears(static::egitimGecerlilikYili('az_tehlikeli'))->toDateString();

        return $query->where(function (Builder $w) use ($esikCok, $esikTeh, $esikAz): void {
            $w->where(function (Builder $q) use ($esikCok): void {
                $q->whereHas('firma', fn (Builder $f) => $f->where('tehlike_sinifi', 'cok_tehlikeli'))
                    ->whereDoesntHave('egitimKayitlari', fn (Builder $e) => $e->whereDate('tarih', '>=', $esikCok));
            })->orWhere(function (Builder $q) use ($esikTeh): void {
                $q->whereHas('firma', fn (Builder $f) => $f->where('tehlike_sinifi', 'tehlikeli'))
                    ->whereDoesntHave('egitimKayitlari', fn (Builder $e) => $e->whereDate('tarih', '>=', $esikTeh));
            })->orWhere(function (Builder $q) use ($esikAz): void {
                $q->whereHas('firma', fn (Builder $f) => $f->where(fn (Builder $s) => $s->whereNull('tehlike_sinifi')->orWhereNotIn('tehlike_sinifi', ['cok_tehlikeli', 'tehlikeli'])))
                    ->whereDoesntHave('egitimKayitlari', fn (Builder $e) => $e->whereDate('tarih', '>=', $esikAz));
            });
        });
    }

    /**
     * "Kimin neyi eksik?" — Periyodik Sağlık Muayenesi eksik veya tehlike sınıfına göre süresi geçmiş çalışanlar.
     */
    public static function muayeneEksikVeyaGecmisSorgusu(Builder $query, ?Carbon $referans = null): Builder
    {
        $bugun = ($referans ?? Carbon::today())->copy()->startOfDay();
        $esikCok = $bugun->copy()->subYears(static::muayeneGecerlilikYili('cok_tehlikeli'))->toDateString();
        $esikTeh = $bugun->copy()->subYears(static::muayeneGecerlilikYili('tehlikeli'))->toDateString();
        $esikAz = $bugun->copy()->subYears(static::muayeneGecerlilikYili('az_tehlikeli'))->toDateString();

        return $query->where(function (Builder $w) use ($esikCok, $esikTeh, $esikAz): void {
            $w->where(function (Builder $q) use ($esikCok): void {
                $q->whereHas('firma', fn (Builder $f) => $f->where('tehlike_sinifi', 'cok_tehlikeli'))
                    ->whereDoesntHave('muayeneFormlari', fn (Builder $m) => $m->whereDate('muayene_tarihi', '>=', $esikCok));
            })->orWhere(function (Builder $q) use ($esikTeh): void {
                $q->whereHas('firma', fn (Builder $f) => $f->where('tehlike_sinifi', 'tehlikeli'))
                    ->whereDoesntHave('muayeneFormlari', fn (Builder $m) => $m->whereDate('muayene_tarihi', '>=', $esikTeh));
            })->orWhere(function (Builder $q) use ($esikAz): void {
                $q->whereHas('firma', fn (Builder $f) => $f->where(fn (Builder $s) => $s->whereNull('tehlike_sinifi')->orWhereNotIn('tehlike_sinifi', ['cok_tehlikeli', 'tehlikeli'])))
                    ->whereDoesntHave('muayeneFormlari', fn (Builder $m) => $m->whereDate('muayene_tarihi', '>=', $esikAz));
            });
        });
    }

    /**
     * "Kimin neyi eksik?" — Aktif KKD zimmetlerinde yenileme veya son kullanma tarihi geçmiş ya da ≤30 gün kalanlar.
     */
    public static function kkdYenilemesiGelenSorgusu(Builder $query, ?Carbon $referans = null): Builder
    {
        $esik = ($referans ?? Carbon::today())->copy()->addDays(self::YAKLASMA_GUN)->toDateString();

        return $query->whereHas('kkdZimmetleri', function (Builder $k) use ($esik): void {
            $k->where('durum', 'teslim_edildi')
                ->where(function (Builder $w) use ($esik): void {
                    $w->whereDate('yenileme_tarihi', '<=', $esik)
                        ->orWhereDate('son_kullanma', '<=', $esik);
                });
        });
    }

    /**
     * Çalışana ait İSG Ceza / Uyarı ve Tebliğ Tutanaklarını (aynı firmada TC veya Ad Soyad eşleşmesiyle) döner.
     *
     * @return Collection<int, CezaTebligTutanagi>
     */
    public static function cezaTutanaklari(Calisan $calisan): Collection
    {
        $tc = trim((string) ($calisan->tc ?? ''));
        $ad = mb_strtolower(trim((string) $calisan->ad_soyad), 'UTF-8');

        return CezaTebligTutanagi::query()
            ->where('firma_id', $calisan->firma_id)
            ->orderByDesc('olay_tarihi')
            ->orderByDesc('tutanak_tarihi')
            ->get()
            ->filter(function (CezaTebligTutanagi $t) use ($tc, $ad): bool {
                $tTc = trim((string) ($t->calisan_tc ?? ''));
                if ($tc !== '' && $tTc !== '' && $tc === $tTc) {
                    return true;
                }

                return $ad !== '' && mb_strtolower(trim((string) ($t->calisan_ad_soyad ?? '')), 'UTF-8') === $ad;
            })
            ->values();
    }

    /**
     * Çalışan 360° Özlük Kartı için tek ekranda toplanan özet veri paketi.
     */
    public static function calisan360Ozeti(Calisan $calisan, ?Carbon $referans = null): array
    {
        $bugun = ($referans ?? Carbon::today())->copy()->startOfDay();
        $calisan->loadMissing([
            'firma:id,unvan,tehlike_sinifi',
            'egitimKayitlari',
            'muayeneFormlari',
            'kkdZimmetleri',
            'acilEkipUyelikleri.ekip',
            'kurulUyelikleri',
        ]);

        $uygunluk = static::calisanDurumu($calisan, $calisan->firma?->tehlike_sinifi, $bugun);

        $egitimler = $calisan->egitimKayitlari->sortByDesc('tarih')->values();
        $muayeneler = $calisan->muayeneFormlari->sortByDesc('muayene_tarihi')->values();
        $kkdler = $calisan->kkdZimmetleri->sortByDesc('teslim_tarihi')->values();

        $aktifKkd = $kkdler->filter(fn ($z) => $z->aktifMi())->values();
        $yenilemeGecmisKkd = $aktifKkd->filter(function ($z) use ($bugun): bool {
            $vade = $z->vade();

            return $vade !== null && $vade->copy()->startOfDay()->lt($bugun);
        })->values();
        $yenilemeYaklasanKkd = $aktifKkd->filter(function ($z) use ($bugun): bool {
            $vade = $z->vade();
            if ($vade === null) {
                return false;
            }
            $kalan = (int) $bugun->diffInDays($vade->copy()->startOfDay(), false);

            return $kalan >= 0 && $kalan <= self::YAKLASMA_GUN;
        })->values();

        $cezalar = static::cezaTutanaklari($calisan);

        return [
            'uygunluk' => $uygunluk,
            'egitimler' => $egitimler,
            'muayeneler' => $muayeneler,
            'kkdler' => $kkdler,
            'aktif_kkd_sayisi' => $aktifKkd->count(),
            'gecmis_kkd_sayisi' => $yenilemeGecmisKkd->count(),
            'yaklasan_kkd_sayisi' => $yenilemeYaklasanKkd->count(),
            'cezalar' => $cezalar,
            'mesleki_belgeler' => $calisan->meslekiBelgeler(),
        ];
    }

    /**
     * @return array{son_tarih: ?Carbon, bitis_tarihi: ?Carbon, periyot_yil: int, kalan_gun: ?int, durum: string, etiket: string, uygun: bool, mesaj: ?string}
     */
    private static function belgeDegerlendir(
        string $adSoyad,
        string $belgeAdi,
        ?Carbon $sonTarih,
        int $periyotYil,
        Carbon $bugun,
    ): array {
        if (! $sonTarih) {
            return [
                'son_tarih' => null,
                'bitis_tarihi' => null,
                'periyot_yil' => $periyotYil,
                'kalan_gun' => null,
                'durum' => 'eksik',
                'etiket' => self::DURUM_ETIKETLERI['eksik'],
                'uygun' => false,
                'mesaj' => "{$adSoyad} — {$belgeAdi} kaydı eksik",
            ];
        }

        $bitis = $sonTarih->copy()->addYears($periyotYil);
        $kalan = (int) $bugun->diffInDays($bitis, false);

        if ($kalan < 0) {
            return [
                'son_tarih' => $sonTarih,
                'bitis_tarihi' => $bitis,
                'periyot_yil' => $periyotYil,
                'kalan_gun' => $kalan,
                'durum' => 'dolmus',
                'etiket' => self::DURUM_ETIKETLERI['dolmus'],
                'uygun' => false,
                'mesaj' => "{$adSoyad} — {$belgeAdi} süresi doldu ({$bitis->format('d.m.Y')})",
            ];
        }

        $durum = $kalan <= self::YAKLASMA_GUN ? 'yaklasan' : 'gecerli';

        return [
            'son_tarih' => $sonTarih,
            'bitis_tarihi' => $bitis,
            'periyot_yil' => $periyotYil,
            'kalan_gun' => $kalan,
            'durum' => $durum,
            'etiket' => self::DURUM_ETIKETLERI[$durum],
            'uygun' => true,
            'mesaj' => null,
        ];
    }
}
