<?php

namespace App\Models;

use App\Support\EgitimKonulari;
use App\Support\YillikPlanSablonu;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Yıllık Planlar — isgpratik 86-90.jpg. Firma + yıl başına bir kayıt, 3
 * sekme: Çalışma Planı / Eğitim Planı (ikisi de ay durum matrisli) /
 * Değerlendirme Raporu (satır bazlı serbest metin, ay matrisi yok).
 */
class YillikPlan extends Model
{
    use HasFactory;

    protected $table = 'yillik_planlar';

    protected $guarded = ['id'];

    protected $casts = [
        'yil' => 'integer',
        'baslangic_ayi' => 'integer',
        'faaliyetler' => 'array',
        'egitimler' => 'array',
        'degerlendirmeler' => 'array',
    ];

    public function firma(): BelongsTo
    {
        return $this->belongsTo(Firma::class);
    }

    public static function firmaYilIcin(Firma $firma, int $yil): self
    {
        $plan = static::firstOrNew(['firma_id' => $firma->id, 'yil' => $yil]);

        if (! $plan->exists) {
            // Tek şablon (config/yillik_plan_sablonu.php); 4. bölüm inşaat firmalarında dolu.
            $icerik = YillikPlanSablonu::icerik($firma, $yil);

            $plan->faaliyetler = $icerik['faaliyetler'];
            $plan->egitimler = $icerik['egitimler'];
            // Kullanıcının İSG Yıllık Değerlendirme Raporu şablonu (36 satır) — kayıtlardan dolu gelir.
            $plan->degerlendirmeler = \App\Support\YillikDegerlendirmeVerisi::planiDoldur($firma, $yil, [])['satirlar'];
            $plan->save();
            // Plan açılmadan önce girilmiş eğitimler de "tamamlandı" işlenir.
            EgitimKonulari::kayitlariPlanaIsle($plan);
        } elseif (YillikPlanSablonu::eskiYapidaMi($plan)) {
            // Eski genel varsayılanlarla açılmış plan — kullanıcı kararıyla (01.10.2026)
            // çalışma + eğitim satırları bir kez yeni şablona çevrilir. Değerlendirme
            // sekmesine dokunulmaz.
            $icerik = YillikPlanSablonu::icerik($firma, $yil);
            $plan->update(['faaliyetler' => $icerik['faaliyetler'], 'egitimler' => $icerik['egitimler']]);
            EgitimKonulari::kayitlariPlanaIsle($plan);
        } elseif (EgitimKonulari::cevrilmeliMi($plan->egitimler ?? [])) {
            // Temel konular ortak ana listeye (kodlu) bir kez çevrilir (25.10.2026); ay durumları korunur
            // ve o yıl girilmiş eğitim kayıtları plana işlenir.
            $plan->update(['egitimler' => EgitimKonulari::planSatirlariniCevir($plan->egitimler ?? [])]);
            EgitimKonulari::kayitlariPlanaIsle($plan);
        }

        // 50 çalışan altı işyerinde İSG Kurulu zorunlu değil (30.10.2026): otomatik planlı ama gerçekleşmemiş kurul ayları boşaltılır;
        // kullanıcının elle işaretlediği veya gerçekleşmiş (tamamlandı) aylara dokunulmaz.
        if ($plan->exists && ($firma->calisan_sayisi ?? 0) < 50) {
            $faaliyetler = $plan->faaliyetler ?? [];
            $degisti = false;

            foreach ($faaliyetler as $i => $f) {
                if (($f['ana_konu'] ?? null) !== 'İSG KURULU' || ! in_array('planlandi', $f['aylar'] ?? [], true)) {
                    continue;
                }

                $elleAylar = is_array($f['elle_aylar'] ?? null) ? $f['elle_aylar'] : [];
                $yeniAylar = $f['aylar'];
                foreach ($yeniAylar as $ai => $d) {
                    if ($d === 'planlandi' && empty($elleAylar[$ai])) {
                        $yeniAylar[$ai] = 'bos';
                        $degisti = true;
                    }
                }
                $faaliyetler[$i]['aylar'] = $yeniAylar;
            }

            if ($degisti) {
                $plan->update(['faaliyetler' => $faaliyetler]);
            }
        }

        return $plan;
    }

    /**
     * Varsayılan maddelere 12 aylık durum dizisi ekler. `varsayilan_aylar`
     * (0-11) verilenler otomatik "Planlandı" işaretlenir — ancak atanmış uzman
     * öncesindeki ($kilitAy) aylar boş bırakılır: kullanıcı veri girmeden plan
     * dolu gelsin, sonra gerekirse düzeltsin.
     *
     * @param  array<int, array<string, mixed>>  $maddeler
     * @return array<int, array<string, mixed>>
     */
    public static function maddeAylarIle(array $maddeler, int $kilitAy = 0): array
    {
        return collect($maddeler)
            ->map(function (array $m) use ($kilitAy): array {
                $aylar = array_fill(0, 12, 'bos');

                foreach ($m['varsayilan_aylar'] ?? [] as $ay) {
                    if ($ay >= $kilitAy && $ay <= 11) {
                        $aylar[$ay] = 'planlandi';
                    }
                }

                return [...$m, 'aylar' => $aylar];
            })
            ->all();
    }

    /**
     * Excel'deki P/G sütunlarının ekran karşılığı: ay durumu tek değerde tutulur
     * (bos / planlandi / tamamlandi = P+G). P hücresi planı açar/kapatır, G hücresi
     * "Gerçekleşti"yi açar/kapatır (plansız yapılan iş de G ile işaretlenebilir).
     */
    public static function hucreDurumu(string $mevcut, string $hucre): string
    {
        if ($hucre === 'G') {
            return $mevcut === 'tamamlandi' ? 'planlandi' : 'tamamlandi';
        }

        return $mevcut === 'bos' ? 'planlandi' : 'bos';
    }

    /**
     * Gecikme sınırı: bu aydan ÖNCEKİ (0–11) aylarda P'de kalmış hücre gecikmiştir.
     * Geçmiş yıl: 12 (hepsi), gelecek yıl: 0 (hiçbiri), bu yıl: içinde bulunulan ay.
     */
    public function gecikmeAyIndeksi(): int
    {
        return match (true) {
            $this->yil < (int) now()->format('Y') => 12,
            $this->yil > (int) now()->format('Y') => 0,
            default => (int) now()->format('n') - 1,
        };
    }

    /**
     * Çalışma + eğitim planının P/G özeti. Vadesi gelmiş hücreler (gecikme sınırından önceki
     * aylar) ile G olan hücreler "planlanan" sayılır; oran = gerçekleşen / planlanan.
     *
     * @return array{planlanan: int, gerceklesen: int, geciken: int, oran: int|null}
     */
    public function gerceklesmeOzeti(): array
    {
        $sinir = $this->gecikmeAyIndeksi();
        $planlanan = $gerceklesen = $geciken = 0;

        foreach (['faaliyetler', 'egitimler'] as $alan) {
            foreach (($this->{$alan} ?? []) as $satir) {
                foreach (($satir['aylar'] ?? []) as $ay => $durum) {
                    if ($durum === 'tamamlandi') {
                        $planlanan++;
                        $gerceklesen++;
                    } elseif ($durum === 'planlandi' && $ay < $sinir) {
                        $planlanan++;
                        $geciken++;
                    }
                }
            }
        }

        return [
            'planlanan' => $planlanan,
            'gerceklesen' => $gerceklesen,
            'geciken' => $geciken,
            'oran' => $planlanan > 0 ? (int) round(100 * $gerceklesen / $planlanan) : null,
        ];
    }

    /** 50 çalışan altı işyerinde boş bırakılan İSG KURULU satırı için yönetmelik dayanaklı muafiyet açıklaması. */
    public const KURUL_MUAF_ACIKLAMA = "6331 s.K. md.22 ve İSG Kurulları Hk. Yönetmelik md.4 gereği 50'den az çalışanı bulunan işyerinde İSG Kurulu kurma zorunluluğu bulunmamaktadır.";

    /** Satırın genel durumu — Excel "Durum" sütunu ve ekran aynı metni kullanır. */
    public static function faaliyetDurumu(array $aylar): string
    {
        $degerler = collect($aylar);

        return match (true) {
            $degerler->contains('tamamlandi') && ! $degerler->contains('planlandi') => 'Gerçekleşti',
            $degerler->contains('tamamlandi') => 'Devam Ediyor',
            $degerler->contains('planlandi') => 'Planlandı',
            default => '—',
        };
    }

    /** 50'den az çalışanı olan işyerinde boş bırakılan İSG KURULU satırı yönetmelikçe muaf mı? */
    public static function kurulMuafMi(array $faaliyet, ?Firma $firma): bool
    {
        if (! $firma || (int) ($firma->calisan_sayisi ?? 0) >= 50) {
            return false;
        }

        if (trim((string) ($faaliyet['ana_konu'] ?? '')) !== 'İSG KURULU') {
            return false;
        }

        return ! collect($faaliyet['aylar'] ?? [])->contains(
            fn ($d) => in_array($d, ['planlandi', 'tamamlandi'], true)
        );
    }

    /**
     * Bir ayın (0–11) ziyaret yapılacaklar listesi: çalışma + eğitim planında o
     * ay P (veya G) olan satırlar. Ziyaret Programı ve ana sayfa widget'ı kullanır.
     *
     * @return array<int, array{alan: string, index: int, baslik: string, grup: string, sorumlu: ?string, gerceklesti: bool}>
     */
    public function ayinYapilacaklari(int $ay): array
    {
        $kategoriler = config('isg.yillik_plan.egitim_kategorileri', []);
        $liste = [];

        foreach (['faaliyetler', 'egitimler'] as $alan) {
            foreach (($this->{$alan} ?? []) as $i => $m) {
                $durum = $m['aylar'][$ay] ?? 'bos';
                if ($durum === 'bos') {
                    continue;
                }

                $liste[] = [
                    'alan' => $alan,
                    'index' => $i,
                    'baslik' => (string) ($alan === 'faaliyetler' ? ($m['faaliyet'] ?? '') : ($m['konu'] ?? '')),
                    'grup' => $alan === 'faaliyetler'
                        ? (string) ($m['ana_konu'] ?? 'ÇALIŞMA PLANI')
                        : 'EĞİTİM — '.($kategoriler[$m['kategori'] ?? ''] ?? 'Diğer'),
                    'sorumlu' => $m['sorumlu'] ?? $m['egitici'] ?? null,
                    'gerceklesti' => $durum === 'tamamlandi',
                ];
            }
        }

        return $liste;
    }

    /** Yapılacaklar listesinden "Gerçekleşti" işaretini açar/kapatır (planlı satır P olarak kalır). */
    public function gerceklestiDegistir(string $alan, int $index, int $ay): void
    {
        if (! in_array($alan, ['faaliyetler', 'egitimler'], true) || $ay < 0 || $ay > 11) {
            return;
        }

        $satirlar = $this->{$alan} ?? [];
        if (! isset($satirlar[$index])) {
            return;
        }

        static::elleDurumYaz($satirlar[$index], $ay, static::hucreDurumu($satirlar[$index]['aylar'][$ay] ?? 'bos', 'G'));
        $this->update([$alan => $satirlar]);
    }

    /**
     * Elle yapılan hücre değişikliği. G elle kaldırıldıysa ayrıca not edilir: elle_aylar elle P
     * koyunca da açıldığı için, otomasyonun G'yi geri koymaması gereken ayları o ayırt edemez.
     *
     * @param  array<string, mixed>  $satir
     */
    public static function elleDurumYaz(array &$satir, int $ay, string $yeni): void
    {
        if (($satir['aylar'][$ay] ?? 'bos') === 'tamamlandi' && $yeni !== 'tamamlandi') {
            $satir['g_kaldirildi'][$ay] = true;
        } elseif ($yeni === 'tamamlandi') {
            unset($satir['g_kaldirildi'][$ay]);
        }

        $satir['aylar'][$ay] = $yeni;
        $satir['elle_aylar'][$ay] = true;
    }

    /** Tamamlanan saha ziyareti: saha gözetimi faaliyetinin o ayı "gerçekleşti" olur (yalnız işaretler, geri almaz). */
    public function sahaGozetimiGerceklesti(int $ay): void
    {
        $satirlar = $this->faaliyetler ?? [];
        $degisti = false;

        foreach ($satirlar as $i => $f) {
            if ($ay >= 0 && $ay <= 11 && str_contains((string) ($f['faaliyet'] ?? ''), 'Saha gözetimi') && ($f['aylar'][$ay] ?? 'bos') !== 'tamamlandi' && empty($f['g_kaldirildi'][$ay])) {
                $satirlar[$i]['aylar'][$ay] = 'tamamlandi';
                $satirlar[$i]['elle_aylar'][$ay] = true;
                $degisti = true;
            }
        }

        if ($degisti) {
            $this->update(['faaliyetler' => $satirlar]);
        }
    }

    /** Belge numarası (ör. YCP-2026-0014). */
    public function belgeNo(string $tur = 'calisma'): string
    {
        $onek = match ($tur) {
            'egitim' => 'YEP',
            'degerlendirme' => 'YDR',
            default => 'YCP',
        };

        return sprintf('%s-%d-%04d', $onek, (int) $this->yil, (int) ($this->id ?: $this->firma_id ?: 1));
    }

    /** Yıllık Çalışma Planı için deterministik SHA-256 belge doğrulama özeti. */
    public function calismaBelgeHash(): string
    {
        $satirlar = collect($this->faaliyetler ?? [])->map(fn (array $f) => implode(':', [
            trim((string) ($f['ana_konu'] ?? '')),
            trim((string) ($f['faaliyet'] ?? '')),
            implode(',', (array) ($f['aylar'] ?? [])),
        ]))->implode(';');

        return hash('sha256', implode('|', [
            'MEHSE-YCP-V1',
            (string) $this->id,
            (string) $this->firma_id,
            (string) $this->yil,
            $satirlar,
        ]));
    }

    /**
     * 50+ çalışanlı işyerlerinde İSG Kurulları Yönetmeliği md.8/1-ç uyarınca
     * Kurul toplantı onay bilgisi (son tamamlanan kurul toplantısı).
     */
    public function kurulOnayOzeti(): ?string
    {
        $firma = $this->firma;
        if (! $firma || (int) ($firma->calisan_sayisi ?? 0) < 50) {
            return null;
        }

        $toplantilar = KurulToplantisi::query()
            ->where('firma_id', $firma->id)
            ->where('durum', 'tamamlandi')
            ->whereBetween('tarih', [($this->yil - 1).'-11-01', ($this->yil + 1).'-02-28'])
            ->latest('tarih')
            ->get();

        // Öncelik: gündem/karar metninde "yıllık", "plan" veya "değerlendirme" geçen toplantı (Kurul Yön. md.8/1-ç)
        $toplanti = $toplantilar->first(function (KurulToplantisi $k): bool {
            $metin = mb_strtolower(
                json_encode([$k->gundem ?? null, $k->kararlar ?? null, $k->notlar ?? null], JSON_UNESCAPED_UNICODE) ?: '',
                'UTF-8',
            );

            return str_contains($metin, 'yıllık') || str_contains($metin, 'plan') || str_contains($metin, 'değerlendirme');
        }) ?? $toplantilar->first();

        if (! $toplanti) {
            return '50+ çalışanlı işyeri — İSG Kurulu karar/onayı bekleniyor (Kurul Yön. md.8/1-ç)';
        }

        $no = $toplanti->toplanti_no ?: ('#'.$toplanti->id);
        $tarih = $toplanti->tarih?->format('d.m.Y') ?: '—';

        return "İSG Kurulu Onayı: Toplantı {$no} ({$tarih})";
    }

    /**
     * Yalnız Yıllık Çalışma Planı'na özel detaylı analitik (Eğitim Planı karışmaz):
     * KPI, 12 aylık Planlanan/Gerçekleşen/Geciken çubuk grafik verisi,
     * Ana Konu ilerleme çubukları ve Sorumlu dağılımı.
     *
     * @return array<string, mixed>
     */
    public function calismaAnalizi(): array
    {
        $sinir = $this->gecikmeAyIndeksi();
        $ayAdlari = ['Oca', 'Şub', 'Mar', 'Nis', 'May', 'Haz', 'Tem', 'Ağu', 'Eyl', 'Eki', 'Kas', 'Ara'];
        $aylik = [];
        for ($a = 0; $a < 12; $a++) {
            $aylik[$a] = ['ay' => $a, 'ad' => $ayAdlari[$a], 'planlanan' => 0, 'gerceklesen' => 0, 'geciken' => 0, 'oran' => null];
        }

        $planlananToplam = 0;
        $vadesiGelen = 0;
        $gerceklesen = 0;
        $geciken = 0;
        $katHarita = [];
        $sorumluHarita = [
            'İGU' => ['planlanan' => 0, 'gerceklesen' => 0, 'geciken' => 0],
            'İşyeri Hekimi' => ['planlanan' => 0, 'gerceklesen' => 0, 'geciken' => 0],
            'İşveren' => ['planlanan' => 0, 'gerceklesen' => 0, 'geciken' => 0],
            'Teknik / Diğer' => ['planlanan' => 0, 'gerceklesen' => 0, 'geciken' => 0],
        ];

        foreach (($this->faaliyetler ?? []) as $f) {
            $kat = trim((string) ($f['ana_konu'] ?? 'GENEL')) ?: 'GENEL';
            $katHarita[$kat] ??= ['ad' => $kat, 'satir' => 0, 'planlanan' => 0, 'vadesi_gelen' => 0, 'gerceklesen' => 0, 'geciken' => 0, 'oran' => null];
            $katHarita[$kat]['satir']++;

            $sMetin = mb_strtolower(str_replace(['İ', 'I'], ['i', 'ı'], (string) ($f['sorumlu'] ?? '')), 'UTF-8');
            $roller = [];
            if (str_contains($sMetin, 'igu') || str_contains($sMetin, 'uzman')) {
                $roller[] = 'İGU';
            }
            if (str_contains($sMetin, 'hekim')) {
                $roller[] = 'İşyeri Hekimi';
            }
            if (str_contains($sMetin, 'işveren')) {
                $roller[] = 'İşveren';
            }
            if ($roller === []) {
                $roller[] = 'Teknik / Diğer';
            }

            foreach (($f['aylar'] ?? []) as $ay => $durum) {
                if ($ay < 0 || $ay > 11 || $durum === 'bos') {
                    continue;
                }

                $planlananToplam++;
                $aylik[$ay]['planlanan']++;
                $katHarita[$kat]['planlanan']++;
                foreach ($roller as $r) {
                    $sorumluHarita[$r]['planlanan']++;
                }

                if ($durum === 'tamamlandi') {
                    $vadesiGelen++;
                    $gerceklesen++;
                    $aylik[$ay]['gerceklesen']++;
                    $katHarita[$kat]['vadesi_gelen']++;
                    $katHarita[$kat]['gerceklesen']++;
                    foreach ($roller as $r) {
                        $sorumluHarita[$r]['gerceklesen']++;
                    }
                } elseif ($durum === 'planlandi' && $ay < $sinir) {
                    $vadesiGelen++;
                    $geciken++;
                    $aylik[$ay]['geciken']++;
                    $katHarita[$kat]['vadesi_gelen']++;
                    $katHarita[$kat]['geciken']++;
                    foreach ($roller as $r) {
                        $sorumluHarita[$r]['geciken']++;
                    }
                }
            }
        }

        $maxAylik = 1;
        foreach ($aylik as $a => $row) {
            $aylik[$a]['oran'] = $row['planlanan'] > 0 ? (int) round(100 * $row['gerceklesen'] / $row['planlanan']) : null;
            if ($row['planlanan'] > $maxAylik) {
                $maxAylik = $row['planlanan'];
            }
        }

        foreach ($katHarita as $k => $row) {
            $baz = $row['vadesi_gelen'] > 0 ? $row['vadesi_gelen'] : $row['planlanan'];
            $katHarita[$k]['oran'] = $baz > 0 ? (int) round(100 * $row['gerceklesen'] / $baz) : null;
        }

        return [
            'satir_sayisi' => count($this->faaliyetler ?? []),
            'planlanan_toplam' => $planlananToplam,
            'vadesi_gelen' => $vadesiGelen,
            'gerceklesen' => $gerceklesen,
            'geciken' => $geciken,
            'oran' => $vadesiGelen > 0 ? (int) round(100 * $gerceklesen / $vadesiGelen) : ($planlananToplam > 0 ? 0 : null),
            'yillik_oran' => $planlananToplam > 0 ? (int) round(100 * $gerceklesen / $planlananToplam) : null,
            'max_aylik' => $maxAylik,
            'aylik' => array_values($aylik),
            'kategoriler' => array_values($katHarita),
            'sorumlular' => $sorumluHarita,
        ];
    }

    /** Yıllık Eğitim Planı için deterministik SHA-256 belge doğrulama özeti. */
    public function egitimBelgeHash(): string
    {
        $satirlar = collect($this->egitimler ?? [])->map(fn (array $e) => implode(':', [
            trim((string) ($e['kategori'] ?? '')),
            trim((string) ($e['konu'] ?? '')),
            trim((string) ($e['yontem'] ?? 'yuz_yuze')),
            trim((string) ($e['egitim_yeri'] ?? '')),
            (string) ($e['sure_saat'] ?? ''),
            implode(',', (array) ($e['aylar'] ?? [])),
        ]))->implode(';');

        return hash('sha256', implode('|', [
            'MEHSE-YEP-V1',
            (string) $this->id,
            (string) $this->firma_id,
            (string) $this->yil,
            $satirlar,
        ]));
    }

    /** Yıllık Değerlendirme Raporu için deterministik SHA-256 belge doğrulama özeti. */
    public function degerlendirmeBelgeHash(): string
    {
        $satirlar = collect($this->degerlendirmeler ?? [])->map(fn (array $d) => implode(':', [
            trim((string) ($d['anahtar'] ?? '')),
            trim((string) ($d['tarih'] ?? '')),
            trim((string) ($d['calisma'] ?? '')),
            trim((string) ($d['sonuc'] ?? '')),
        ]))->implode(';');

        return hash('sha256', implode('|', [
            'MEHSE-YDR-V1',
            (string) $this->id,
            (string) $this->firma_id,
            (string) $this->yil,
            $satirlar,
        ]));
    }

    /**
     * Yalnız Yıllık Eğitim Planı'na özel detaylı analitik (Çalışma Planı karışmaz):
     * KPI, 12 aylık eğitim dağılımı, 5 bölüm ilerleme çubukları ve Online/Yüz Yüze/Karma kırılımı.
     *
     * @return array<string, mixed>
     */
    public function egitimAnalizi(): array
    {
        $sinir = $this->gecikmeAyIndeksi();
        $ayAdlari = ['Oca', 'Şub', 'Mar', 'Nis', 'May', 'Haz', 'Tem', 'Ağu', 'Eyl', 'Eki', 'Kas', 'Ara'];
        $katEtiketleri = config('isg.yillik_plan.egitim_kategorileri', [
            'genel' => 'Genel Konular',
            'saglik' => 'Sağlık Konuları',
            'teknik' => 'Teknik Konular',
            'ise_ozgu' => 'İşe ve İşyerine Özgü',
            'diger' => 'Diğer Konular',
        ]);

        $aylik = [];
        for ($a = 0; $a < 12; $a++) {
            $aylik[$a] = ['ay' => $a, 'ad' => $ayAdlari[$a], 'planlanan' => 0, 'gerceklesen' => 0, 'geciken' => 0, 'oran' => null];
        }

        $katHarita = [];
        foreach ($katEtiketleri as $kod => $ad) {
            $katHarita[$kod] = [
                'kod' => $kod,
                'ad' => $ad,
                'satir' => 0,
                'planlanan' => 0,
                'vadesi_gelen' => 0,
                'gerceklesen' => 0,
                'geciken' => 0,
                'saat' => 0.0,
                'oran' => null,
            ];
        }

        $yontemHarita = [
            'uzaktan' => ['ad' => 'Online (Uzaktan)', 'satir' => 0, 'saat' => 0.0],
            'yuz_yuze' => ['ad' => 'Yüz Yüze', 'satir' => 0, 'saat' => 0.0],
            'karma' => ['ad' => 'Karma (Online + Yüz Yüze)', 'satir' => 0, 'saat' => 0.0],
        ];

        $planlananToplam = 0;
        $vadesiGelen = 0;
        $gerceklesen = 0;
        $geciken = 0;
        $toplamSaat = 0.0;
        $onlineSaat = 0.0;
        $yuzYuzeSaat = 0.0;

        foreach (($this->egitimler ?? []) as $e) {
            $kat = array_key_exists((string) ($e['kategori'] ?? ''), $katHarita) ? (string) $e['kategori'] : 'diger';
            $yontem = array_key_exists((string) ($e['yontem'] ?? ''), $yontemHarita) ? (string) $e['yontem'] : 'yuz_yuze';
            $sure = (float) ($e['sure_saat'] ?? 0);
            $on = (float) ($e['online_saat'] ?? ($yontem === 'uzaktan' ? $sure : ($yontem === 'karma' ? round($sure / 2, 2) : 0.0)));
            $yy = (float) ($e['yuz_yuze_saat'] ?? ($yontem === 'yuz_yuze' ? $sure : max(0.0, round($sure - $on, 2))));

            $katHarita[$kat]['satir']++;
            $katHarita[$kat]['saat'] = round($katHarita[$kat]['saat'] + $sure, 2);
            $yontemHarita[$yontem]['satir']++;
            $yontemHarita[$yontem]['saat'] = round($yontemHarita[$yontem]['saat'] + $sure, 2);

            $toplamSaat = round($toplamSaat + $sure, 2);
            $onlineSaat = round($onlineSaat + $on, 2);
            $yuzYuzeSaat = round($yuzYuzeSaat + $yy, 2);

            foreach (($e['aylar'] ?? []) as $ay => $durum) {
                if ($ay < 0 || $ay > 11 || $durum === 'bos') {
                    continue;
                }

                $planlananToplam++;
                $aylik[$ay]['planlanan']++;
                $katHarita[$kat]['planlanan']++;

                if ($durum === 'tamamlandi') {
                    $vadesiGelen++;
                    $gerceklesen++;
                    $aylik[$ay]['gerceklesen']++;
                    $katHarita[$kat]['vadesi_gelen']++;
                    $katHarita[$kat]['gerceklesen']++;
                } elseif ($durum === 'planlandi' && $ay < $sinir) {
                    $vadesiGelen++;
                    $geciken++;
                    $aylik[$ay]['geciken']++;
                    $katHarita[$kat]['vadesi_gelen']++;
                    $katHarita[$kat]['geciken']++;
                }
            }
        }

        $maxAylik = 1;
        foreach ($aylik as $a => $row) {
            $aylik[$a]['oran'] = $row['planlanan'] > 0 ? (int) round(100 * $row['gerceklesen'] / $row['planlanan']) : null;
            if ($row['planlanan'] > $maxAylik) {
                $maxAylik = $row['planlanan'];
            }
        }

        foreach ($katHarita as $k => $row) {
            $baz = $row['vadesi_gelen'] > 0 ? $row['vadesi_gelen'] : $row['planlanan'];
            $katHarita[$k]['oran'] = $baz > 0 ? (int) round(100 * $row['gerceklesen'] / $baz) : null;
        }

        return [
            'satir_sayisi' => count($this->egitimler ?? []),
            'planlanan_toplam' => $planlananToplam,
            'vadesi_gelen' => $vadesiGelen,
            'gerceklesen' => $gerceklesen,
            'geciken' => $geciken,
            'oran' => $vadesiGelen > 0 ? (int) round(100 * $gerceklesen / $vadesiGelen) : ($planlananToplam > 0 ? 0 : null),
            'yillik_oran' => $planlananToplam > 0 ? (int) round(100 * $gerceklesen / $planlananToplam) : null,
            'toplam_saat' => $toplamSaat,
            'online_saat' => $onlineSaat,
            'yuz_yuze_saat' => $yuzYuzeSaat,
            'max_aylik' => $maxAylik,
            'aylik' => array_values($aylik),
            'kategoriler' => array_values($katHarita),
            'yontemler' => $yontemHarita,
        ];
    }

    /** Yıllık Değerlendirme Raporu özet istatistikleri. */
    public function degerlendirmeAnalizi(): array
    {
        $tum = collect($this->degerlendirmeler ?? []);
        $calismalar = $tum->where('tur', '!=', 'genel');
        $geneller = $tum->where('tur', 'genel');
        $otomatik = $tum->filter(fn ($d) => ! empty($d['otomatik']))->count();
        $elle = $tum->filter(fn ($d) => empty($d['otomatik']) && ! empty($d['elle']))->count();
        $sablon = max(0, $tum->count() - $otomatik - $elle);
        $dolu = $otomatik + $elle;

        return [
            'toplam' => $tum->count(),
            'calisma_sayisi' => $calismalar->count(),
            'genel_sayisi' => $geneller->count(),
            'otomatik' => $otomatik,
            'elle' => $elle,
            'sablon' => $sablon,
            'doluluk_orani' => $tum->count() > 0 ? (int) round(100 * $dolu / $tum->count()) : 0,
        ];
    }
}
