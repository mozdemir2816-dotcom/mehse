<?php

namespace App\Support;

use App\Models\AcilEkip;
use App\Models\AcilEkipUyesi;
use App\Models\Firma;
use Illuminate\Support\Collection;

/**
 * Acil Durum Ekipleri / Destek Elemanları (isgsuite acil_ekipler): ekip
 * yeterliliği (asıl üye ≥ asgari, lider, geçerli eğitim belgesi),
 * göstergeler ve kontrol önerileri.
 *
 * Durum: kritik = hiç asıl üye yok; eksik = asgariden az / lider yok /
 * süresi dolmuş belge; tam = hepsi uygun.
 */
class AcilEkipDurumu
{
    /** Ekip yönetiminin ilk kurulumda açtığı temel ekipler. */
    public const TEMEL = ['sondurme', 'kurtarma', 'koruma', 'ilk_yardim', 'tahliye', 'haberlesme'];

    public static function calisanSayisi(Firma $firma): int
    {
        return $firma->calisanlar()->where('aktif', true)->count() ?: (int) $firma->calisan_sayisi;
    }

    /** @return Collection<int, AcilEkip> */
    public static function ekipler(Firma $firma): Collection
    {
        $sira = array_flip(array_keys(config('isg.acil_durum.ekip_turleri')));

        return AcilEkip::query()->where('firma_id', $firma->id)
            ->with(['uyeler' => fn ($q) => $q->with(['calisan' => fn ($cq) => $cq->withTrashed()])->orderByDesc('lider')->orderBy('uyelik')->orderBy('ad_soyad')])
            ->get()
            ->each(fn (AcilEkip $e) => $e->setRelation('firma', $firma))
            ->sortBy(fn (AcilEkip $e) => [$sira[$e->tur] ?? 99, $e->id])
            ->values();
    }

    /** Üye, pasife alınmış veya silinmiş (işten ayrılmış) bir çalışana mı bağlı? */
    public static function pasifUyeMi(AcilEkipUyesi $u): bool
    {
        if ($u->calisan_id === null) {
            return false;
        }

        $calisan = $u->relationLoaded('calisan')
            ? $u->calisan
            : \App\Models\Calisan::withTrashed()->find($u->calisan_id);

        return $calisan === null || ! $calisan->aktif || $calisan->trashed();
    }

    /** @return array{asil: int, yedek: int, min: int, lider: ?string, durum: string, uyarilar: array<int, string>, dolmus: int, yaklasan: int, pasif_sayisi: int, pasif_uyeler: array<int, string>} */
    public static function ekipDurumu(AcilEkip $ekip, int $calisan, int $destekToplam = 0): array
    {
        $uyeler = $ekip->uyeler;
        $pasifUyeler = $uyeler->filter(fn (AcilEkipUyesi $u) => static::pasifUyeMi($u))->values();
        $aktifUyeler = $uyeler->reject(fn (AcilEkipUyesi $u) => static::pasifUyeMi($u))->values();

        $pasifSayisi = $pasifUyeler->count();
        $asil = $aktifUyeler->where('uyelik', '!=', 'yedek')->count();
        $min = $ekip->minimum($calisan);
        $lider = $aktifUyeler->firstWhere('lider', true);
        $dolmus = $aktifUyeler->filter(fn (AcilEkipUyesi $u) => $u->belgeDurumu() === 'dolmus')->count();
        $yaklasan = $aktifUyeler->filter(fn (AcilEkipUyesi $u) => $u->belgeDurumu() === 'yaklasan')->count();
        $belgesiz = $aktifUyeler->filter(fn (AcilEkipUyesi $u) => $u->belgeDurumu() === 'yok')->count();

        // İşyerlerinde Acil Durumlar Hk. Yönetmelik (01.10.2021/31615 RG) m.11/4:
        // 10'dan az çalışanı olan işyerlerinde söndürme, kurtarma ve koruma ekiplerinin tamamı
        // için toplam en az 1 destek elemanı görevlendirilmesi yeterlidir.
        $kucukIsyeriKapsaminda = $calisan > 0 && $calisan < 10
            && in_array($ekip->tur, ['sondurme', 'kurtarma', 'koruma'], true)
            && $destekToplam >= 1;

        $uyarilar = [];
        if ($pasifSayisi > 0) {
            $pasifAdlar = $pasifUyeler->pluck('ad_soyad')->implode(', ');
            $uyarilar[] = "{$pasifSayisi} pasif/işten ayrılmış çalışan ({$pasifAdlar}) asgari ekip sayısından düşüldü — yerine aktif personel atayın.";
        }

        if ($aktifUyeler->isEmpty()) {
            if (! $kucukIsyeriKapsaminda) {
                $uyarilar[] = $pasifSayisi > 0
                    ? 'Bu ekipte aktif çalışan kalmadı — acilen aktif destek elemanı atayın.'
                    : 'Bu ekibe henüz üye atanmamış — kontrol edilmesi önerilir.';
            }
        } else {
            if ($asil < $min && ! $kucukIsyeriKapsaminda) {
                $uyarilar[] = "Asıl üye {$asil}, asgari {$min}".($ekip->yasalOranMetni() ? ' ('.$ekip->yasalOranMetni().')' : '').' — '.($min - $asil).' kişi daha görevlendirilmeli.';
            }
            if (! $lider) {
                $uyarilar[] = 'Ekip lideri (sorumlusu) belirlenmemiş.';
            }
            if ($dolmus) {
                $uyarilar[] = "{$dolmus} üyenin eğitim belgesinin süresi dolmuş — eğitim yenilenmeli.";
            }
            if ($yaklasan) {
                $uyarilar[] = "{$yaklasan} üyenin belgesi 30 gün içinde doluyor.";
            }
            if ($belgesiz) {
                $uyarilar[] = "{$belgesiz} üyenin eğitim belgesi girilmemiş.";
            }
            if ($aktifUyeler->where('uyelik', 'yedek')->isEmpty()) {
                $uyarilar[] = 'Yedek üye yok — izin / vardiya durumunda ekip eksik kalabilir.';
            }
        }

        $durum = match (true) {
            $kucukIsyeriKapsaminda && $asil === 0 => 'tam',
            $asil === 0 => 'kritik',
            (! $kucukIsyeriKapsaminda && $asil < $min) || ! $lider || $dolmus > 0 => 'eksik',
            default => 'tam',
        };

        return [
            'asil' => $asil,
            'yedek' => $aktifUyeler->count() - $asil,
            'min' => $kucukIsyeriKapsaminda ? 0 : $min,
            'lider' => $lider?->ad_soyad,
            'durum' => $durum,
            'uyarilar' => $uyarilar,
            'dolmus' => $dolmus,
            'yaklasan' => $yaklasan,
            'pasif_sayisi' => $pasifSayisi,
            'pasif_uyeler' => $pasifUyeler->pluck('ad_soyad')->all(),
        ];
    }

    /** @return array<string, mixed> */
    public static function ozet(Firma $firma, ?Collection $ekipler = null): array
    {
        $ekipler ??= static::ekipler($firma);
        $calisan = static::calisanSayisi($firma);
        $destekToplam = $ekipler
            ->whereIn('tur', ['sondurme', 'kurtarma', 'koruma'])
            ->sum(fn (AcilEkip $e) => $e->uyeler->reject(fn (AcilEkipUyesi $u) => static::pasifUyeMi($u))->where('uyelik', '!=', 'yedek')->count());
        $durumlar = $ekipler->mapWithKeys(fn (AcilEkip $e) => [$e->id => static::ekipDurumu($e, $calisan, $destekToplam)]);
        $uyeler = $ekipler->flatMap->uyeler->reject(fn (AcilEkipUyesi $u) => static::pasifUyeMi($u))->values();

        $pasifUyeler = [];
        foreach ($ekipler as $e) {
            foreach ($e->uyeler as $u) {
                if (static::pasifUyeMi($u)) {
                    $pasifUyeler[] = ['ekip' => $e->ad, 'ekip_id' => $e->id, 'uye_id' => $u->id, 'ad_soyad' => $u->ad_soyad];
                }
            }
        }

        $kucukIsyeriDestekTam = $calisan > 0 && $calisan < 10 && $destekToplam >= 1;
        $oneriler = [];
        foreach (['sondurme', 'kurtarma', 'koruma', 'ilk_yardim'] as $tur) {
            if (! $ekipler->contains('tur', $tur)) {
                if ($kucukIsyeriDestekTam && in_array($tur, ['sondurme', 'kurtarma', 'koruma'], true)) {
                    continue;
                }
                $oneriler[] = config('isg.acil_durum.ekip_turleri.'.$tur.'.ad').': ekip tanımlı değil ('.($tur === 'ilk_yardim' ? 'İlkyardım Yön.' : 'Acil Durumlar Yön. Md.11').').';
            }
        }
        foreach ($ekipler as $e) {
            foreach ($durumlar[$e->id]['uyarilar'] as $u) {
                $oneriler[] = $e->ad.': '.$u;
            }
        }

        // Çok vardiyalı işyerlerinde vardiya bazlı destek/ilkyardımcı kapsam uyarısı
        $vardiyalar = $uyeler->pluck('vardiya')->filter(fn ($v) => filled($v) && ! in_array($v, ['tumu', 'Tümü'], true))->unique()->values();
        if ($vardiyalar->count() >= 2) {
            foreach ($vardiyalar as $vardiya) {
                $vIlkyardim = $ekipler->where('tur', 'ilk_yardim')->flatMap->uyeler
                    ->reject(fn (AcilEkipUyesi $u) => static::pasifUyeMi($u))
                    ->filter(fn (AcilEkipUyesi $u) => in_array($u->vardiya, [$vardiya, 'tumu', 'Tümü', null, ''], true))
                    ->count();
                if ($vIlkyardim === 0) {
                    $oneriler[] = "Vardiya ({$vardiya}): bu vardiyada görevli ilkyardımcı tanımlanmamış — vardiya bazlı kapsamı doğrulayın.";
                }
            }
        }

        return [
            'calisan' => $calisan,
            'ekip' => $ekipler->count(),
            'uye' => $uyeler->count(),
            'lider' => $uyeler->where('lider', true)->count(),
            'tam' => $durumlar->where('durum', 'tam')->count(),
            'kritik' => $durumlar->where('durum', 'kritik')->count(),
            'belge_dolan' => $durumlar->sum('dolmus'),
            'yaklasan' => $durumlar->sum('yaklasan'),
            'pasif_sayisi' => count($pasifUyeler),
            'pasif_uyeler' => $pasifUyeler,
            'durumlar' => $durumlar->all(),
            'oneriler' => $oneriler,
        ];
    }

    /**
     * "⚡ Otomatik Dağıt & Lider Ata" (02.11.2026):
     *  - Lideri olmayan ekipte ilk asıl üye (asıl yoksa ilk üye) ekip lideri yapılır.
     *  - Yedek üyesi olmayan ekibe, hiçbir ekipte görevi olmayan aktif çalışanlardan 1 yedek üye atanır
     *    (yeterli çalışan yoksa atanabildiği kadar).
     * Asıl üye sayısı ve eğitim belgeleri değiştirilmez — destek elemanlarının eğitimli olması gerekir.
     *
     * @return array{lider: int, yedek: int, yedeksiz: int}
     */
    public static function otomatikTamamla(Firma $firma): array
    {
        $ekipler = static::ekipler($firma);
        $lider = 0;
        $yedek = 0;
        $yedeksiz = 0;

        foreach ($ekipler as $e) {
            $aktif = $e->uyeler->reject(fn (AcilEkipUyesi $u) => static::pasifUyeMi($u));
            if ($aktif->isNotEmpty() && ! $aktif->contains('lider', true)) {
                $aday = $aktif->firstWhere('uyelik', '!=', 'yedek') ?? $aktif->first();
                $aday->update(['lider' => true]);
                $lider++;
            }
        }

        // Herhangi bir ekipte görevi olan çalışanlar (kayıt ya da ad ile) atanmaz.
        $tumUyeler = $ekipler->flatMap->uyeler->reject(fn (AcilEkipUyesi $u) => static::pasifUyeMi($u));
        $atanmisIdler = $tumUyeler->pluck('calisan_id')->filter()->all();
        $atanmisAdlar = $tumUyeler->map(fn ($u) => mb_strtolower(trim($u->ad_soyad)))->all();
        $bostakiler = $firma->calisanlar()->where('aktif', true)->orderBy('ad_soyad')->get()
            ->reject(fn ($c) => in_array($c->id, $atanmisIdler, true) || in_array(mb_strtolower(trim($c->ad_soyad)), $atanmisAdlar, true))
            ->values();

        foreach ($ekipler as $e) {
            $aktif = $e->uyeler->reject(fn (AcilEkipUyesi $u) => static::pasifUyeMi($u));
            if ($aktif->contains('uyelik', 'yedek')) {
                continue;
            }
            $c = $bostakiler->shift();
            if (! $c) {
                $yedeksiz++;

                continue;
            }
            $e->uyeler()->create([
                'calisan_id' => $c->id, 'ad_soyad' => $c->ad_soyad, 'gorev' => $c->gorev, 'bolum' => $c->departman,
                'telefon' => $c->telefon, 'uyelik' => 'yedek', 'lider' => false,
            ]);
            $yedek++;
        }

        return ['lider' => $lider, 'yedek' => $yedek, 'yedeksiz' => $yedeksiz];
    }

    /** Ekip içinde lideri değiştirir (tek lider). */
    public static function liderYap(AcilEkipUyesi $uye): void
    {
        AcilEkipUyesi::query()->where('acil_ekip_id', $uye->acil_ekip_id)->whereKeyNot($uye->id)->update(['lider' => false]);
        $uye->update(['lider' => true]);
    }

    /** Eksik temel ekipleri oluşturur; oluşturulan sayısını döndürür. */
    public static function temelEkipleriOlustur(Firma $firma): int
    {
        $mevcut = AcilEkip::query()->where('firma_id', $firma->id)->pluck('tur')->all();
        $n = 0;

        foreach (static::TEMEL as $tur) {
            if (! in_array($tur, $mevcut, true)) {
                AcilEkip::create(['firma_id' => $firma->id, 'tur' => $tur, 'ad' => config('isg.acil_durum.ekip_turleri.'.$tur.'.ad')]);
                $n++;
            }
        }

        return $n;
    }

    /**
     * Acil Durum Planı ekip anahtarına göre üye adları (yalnız aktif üyesi olan
     * ekipler) — plan PDF'i ve hazırlık kontrolü bunu kullanır.
     *
     * @return array<string, array<int, string>>
     */
    public static function planListesi(Firma $firma): array
    {
        $liste = [];

        foreach (static::ekipler($firma) as $e) {
            $anahtar = $e->turBilgisi()['plan'] ?? null;
            $aktif = $e->uyeler->reject(fn (AcilEkipUyesi $u) => static::pasifUyeMi($u));
            if ($anahtar && $aktif->isNotEmpty()) {
                $liste[$anahtar] = array_values(array_unique([...($liste[$anahtar] ?? []), ...$aktif->pluck('ad_soyad')->all()]));
            }
        }

        return $liste;
    }

    /**
     * İlkyardım Yönetmeliği m.19 (29.07.2015 / 29429 RG) sertifikalı ilkyardımcı kontenjan hesabı:
     *  - Çok Tehlikeli: her 10 çalışana kadar 1 ilkyardımcı
     *  - Tehlikeli:     her 15 çalışana kadar 1 ilkyardımcı
     *  - Az Tehlikeli:  her 20 çalışana kadar 1 ilkyardımcı
     *
     * @return array{calisan: int, oran: int, zorunlu: int, mevcut_asil: int, gecerli_belgeli: int, eksik: int, uygun: bool, sinif_etiket: string, mesaj: string}
     */
    public static function ilkyardimciKontenjani(Firma $firma, ?Collection $ekipler = null): array
    {
        $ekipler ??= static::ekipler($firma);
        $calisan = static::calisanSayisi($firma);
        $sinif = $firma->tehlike_sinifi ?: 'az_tehlikeli';
        $oran = match ($sinif) {
            'cok_tehlikeli' => 10,
            'tehlikeli' => 15,
            default => 20,
        };
        $zorunlu = $calisan > 0 ? max(1, (int) ceil($calisan / $oran)) : 0;

        $ilkyardimUyeleri = $ekipler->where('tur', 'ilk_yardim')->flatMap->uyeler->reject(fn (AcilEkipUyesi $u) => static::pasifUyeMi($u));
        $asilUyeler = $ilkyardimUyeleri->where('uyelik', '!=', 'yedek');
        $mevcutAsil = $asilUyeler->count();
        $gecerliBelgeli = $asilUyeler->filter(fn (AcilEkipUyesi $u) => in_array($u->belgeDurumu(), ['gecerli', 'yaklasan'], true))->count();
        $eksik = max(0, $zorunlu - $mevcutAsil);
        $belgeEksik = max(0, $zorunlu - $gecerliBelgeli);
        $uygun = $eksik === 0 && $belgeEksik === 0;

        $mesaj = match (true) {
            $eksik > 0 => "İlkyardım Yön. m.19 gereği en az {$zorunlu} sertifikalı ilkyardımcı gerekli (her {$oran} çalışana 1); {$eksik} kişi eksik.",
            $belgeEksik > 0 => "Asıl ilkyardımcı sayısı ({$mevcutAsil}/{$zorunlu}) yeterli ancak {$belgeEksik} kişinin geçerli Sağlık Bakanlığı ilkyardımcı sertifikası eksik veya süresi dolmuş.",
            default => "İlkyardımcı yasal kontenjanı tam ({$gecerliBelgeli}/{$zorunlu} geçerli sertifikalı — her {$oran} çalışana 1).",
        };

        return [
            'calisan' => $calisan,
            'oran' => $oran,
            'zorunlu' => $zorunlu,
            'mevcut_asil' => $mevcutAsil,
            'gecerli_belgeli' => $gecerliBelgeli,
            'eksik' => $eksik,
            'uygun' => $uygun,
            'sinif_etiket' => $firma->tehlikeSinifiEtiketi(),
            'mesaj' => $mesaj,
        ];
    }

    public const ASKIDA_KALMA_BASLIK = '- [Yüksekte Askıda Kalma Kurtarma Malzemeleri — Yüksekten Düşme Senaryosu]';

    /**
     * Yüksekten düşme / askıda kalma senaryosuna özel kurtarma ekipmanları
     * (config/kurtarma_senaryolari.php → yuksekte_askida_kalma ile uyumlu).
     *
     * @return array<int, array{ekipman: string, kategori: string, asgari: string, kontrol_periyodu: string, aciklama: string, kaynak: string}>
     */
    public static function askidaKalmaEkipmanlari(): array
    {
        return [
            [
                'ekipman' => 'Askı Travması Basamak Kayışı (Footloop)',
                'kategori' => 'Yüksekte Askıda Kalma',
                'asgari' => 'Yüksekte çalışan her personel için 1 çift',
                'kontrol_periyodu' => 'Kullanım öncesi + 6 Aylık',
                'aciklama' => 'Askıda kalan kazazedenin bacak dolaşımını korumak ve askı travmasını önlemek için (hedef müdahale ≤15 dk).',
                'kaynak' => 'yuksekten_dusme',
            ],
            [
                'ekipman' => 'Desender / Kontrollü İniş ve Kurtarma Kaldırma Cihazı',
                'kategori' => 'Yüksekte Askıda Kalma',
                'asgari' => 'En az 1 tam set (Kurtarma ekibi)',
                'kontrol_periyodu' => '6 Aylık / Yıllık yetkili',
                'aciklama' => 'Askıdaki personeli lanyarddan kurtarıp kontrollü hızla zemine veya güvenli platforma indirmek için.',
                'kaynak' => 'yuksekten_dusme',
            ],
            [
                'ekipman' => 'Çift Kollu Statik Kurtarma Halatı & Kenar Koruyucu Kılıf (EN 1891)',
                'kategori' => 'Yüksekte Askıda Kalma',
                'asgari' => 'Çalışma yüksekliğine uygun uzunlukta 1 set',
                'kontrol_periyodu' => 'Kullanım öncesi + 6 Aylık',
                'aciklama' => 'Keskin kenarlardan korumalı, sertifikalı statik kurtarma halatı ve halat koruyucu.',
                'kaynak' => 'yuksekten_dusme',
            ],
            [
                'ekipman' => 'Sertifikalı Ankraj Sapanı ve Kilitli Karabinalar (EN 795 / EN 362)',
                'kategori' => 'Yüksekte Askıda Kalma',
                'asgari' => 'En az 2 ankraj sapanı + 4 kilitli karabina',
                'kontrol_periyodu' => 'Kullanım öncesi + 6 Aylık',
                'aciklama' => 'Bağımsız ve taşıma gücü doğrulanmış yüksekte kurtarma ankraj noktası kurulumu için.',
                'kaynak' => 'yuksekten_dusme',
            ],
            [
                'ekipman' => 'Teleskopik Kurtarma Kancası / Kurtarma Tripodu & Boyun Ateli',
                'kategori' => 'Yüksekte Askıda Kalma',
                'asgari' => 'En az 1 set (yüksekte / şaft çalışması varsa)',
                'kontrol_periyodu' => '6 Aylık',
                'aciklama' => 'Ulaşılamayan askı noktasına uzaktan erişim ve çevresel darbe şüphesinde boyun sabitleme için.',
                'kaynak' => 'yuksekten_dusme',
            ],
        ];
    }

    /** ADEP "Acil durum ekipmanı ve KKD listesi" (ekipman_kkd) kutusuna eklenen askıda kalma malzemeleri bloğu. */
    public static function askidaKalmaMetinBlogu(): string
    {
        return implode("\n", [
            static::ASKIDA_KALMA_BASLIK,
            '- Askı travması basamak kayışı (footloop) — yüksekte çalışan her personel için',
            '- Desender / kontrollü iniş ve kurtarma kaldırma cihazı (hedef müdahale ≤15 dk)',
            '- Çift kollu statik kurtarma halatı (EN 1891) ve kenar koruyucu halat kılıfı',
            '- Sertifikalı ankraj sapanı ve kilitli karabinalar (EN 795 / EN 362)',
            '- Teleskopik kurtarma kancası / kurtarma sedyesi (Sked/sepet) ve boyun ateli',
        ]);
    }

    /** Verilen ekipman listesi metnine askıda kalma malzemelerini tekrarsız ekler. */
    public static function askidaKalmaMetneEkle(string $metin): string
    {
        $temiz = trim($metin);
        if (str_contains(mb_strtolower($temiz, 'UTF-8'), 'askı travması')) {
            return $metin;
        }

        $blok = static::askidaKalmaMetinBlogu();

        return $temiz === '' ? $blok : $temiz."\n".$blok;
    }

    /** Otomatik eklenen askıda kalma malzemeleri bloğunu (varsa) metinden temizler. */
    public static function askidaKalmaMetindenCikar(string $metin): string
    {
        $blok = static::askidaKalmaMetinBlogu();
        $sonuc = str_replace(["\r\n", "\r"], "\n", $metin);
        $sonuc = str_replace("\n".$blok, '', $sonuc);
        $sonuc = str_replace($blok."\n", '', $sonuc);
        $sonuc = str_replace($blok, '', $sonuc);

        return trim($sonuc);
    }

    /**
     * Firmanın ADEP'inde "Yüksekten Düşme" senaryosu seçili (ve uygulanabilir)
     * veya aktif "Yüksekte Askıda Kalma" Kurtarma Planı var mı?
     */
    public static function yuksektenDusmeSeciliMi(?Firma $firma): bool
    {
        if (! $firma) {
            return false;
        }

        $plan = \App\Models\AcilDurumPlani::query()
            ->where('firma_id', $firma->id)
            ->first(['konular', 'uygulanmayan_senaryolar', 'uygulama']);

        if ($plan) {
            $uygulanmayan = array_merge(
                (array) ($plan->uygulanmayan_senaryolar ?? []),
                (array) ($plan->uygulama['uygulanmayan_senaryolar'] ?? []),
            );
            if (in_array('yuksekten_dusme', (array) ($plan->konular ?? []), true) && ! in_array('yuksekten_dusme', $uygulanmayan, true)) {
                return true;
            }
        }

        if (\Illuminate\Support\Facades\Schema::hasTable('kurtarma_planlari')) {
            return \App\Models\KurtarmaPlani::query()
                ->where('firma_id', $firma->id)
                ->where('aktif_mi', true)
                ->where('senaryo_kodu', 'yuksekte_askida_kalma')
                ->exists();
        }

        return false;
    }

    /**
     * Acil Durum Kurtarma Araçları ve Ekipman Envanteri kontrol listesi
     * (İşyerlerinde Acil Durumlar Hk. Yönetmelik m.10 & 31.12.2026 değişikliği & İlkyardım Yön.).
     * $yuksektenDusmeVar=true ise Yüksekte Askıda Kalma kurtarma malzemeleri (5 kalem),
     * $oedZorunlu=true ise (≥100 çalışan) OED (AED) cihazı envantere otomatik eklenir.
     *
     * @return array<int, array{ekipman: string, kategori: string, asgari: string, kontrol_periyodu: string, aciklama: string, kaynak?: string}>
     */
    public static function kurtarmaAraclariKatalogu(
        ?string $tehlikeSinifi = null,
        bool $yuksektenDusmeVar = false,
        bool $oedZorunlu = false,
        ?string $oedYururluk = null,
    ): array {
        $yuksekRisk = in_array($tehlikeSinifi, ['tehlikeli', 'cok_tehlikeli'], true);

        $temel = [
            ['ekipman' => 'Katlanır / Faraş / Sepet Sedye & Sabitleme Kemerleri', 'kategori' => 'Kurtarma & Taşıma', 'asgari' => $yuksekRisk ? 'En az 2 adet' : 'En az 1 adet', 'kontrol_periyodu' => '3 Aylık', 'aciklama' => 'Yaralı sabitleme ve güvenli nakil için kolay erişilebilir noktada.'],
            ['ekipman' => 'İlkyardım Dolabı / Taşınabilir Acil İlkyardım Çantası', 'kategori' => 'İlkyardım', 'asgari' => 'Her kat / bölümde 1 adet', 'kontrol_periyodu' => 'Aylık (SKT kontrol)', 'aciklama' => 'Steril gazlı bez, turnike, boyunluk, atel, eldiven, makas, antiseptik.'],
            ['ekipman' => 'Yangın Battaniyesi (EN 1869)', 'kategori' => 'Yangın & Kurtarma', 'asgari' => $yuksekRisk ? 'En az 2 adet' : 'En az 1 adet', 'kontrol_periyodu' => '6 Aylık', 'aciklama' => 'Kıyafet tutuşması ve küçük yağ/kimyasal alevlenmelerde boğma amaçlı.'],
            ['ekipman' => 'Şarjlı / Pilli Acil Durum Projektörü & El Feneri (Ex-proof gerekiyorsa ATEX)', 'kategori' => 'Aydınlatma & Tahliye', 'asgari' => 'Ekip başına 2 adet', 'kontrol_periyodu' => 'Aylık', 'aciklama' => 'Elektrik kesintisi ve dumanlı ortamda arama-kurtarma için.'],
            ['ekipman' => 'Megafon / Telsiz & Düdük Seti', 'kategori' => 'Haberleşme', 'asgari' => 'En az 1 megafon + ekip düdükleri', 'kontrol_periyodu' => '3 Aylık', 'aciklama' => 'Tahliye anonsu ve toplanma alanı koordinasyonu için.'],
            ['ekipman' => 'Acil Göz ve Vücut Duşu / Yanık Jeli & Solüsyonu', 'kategori' => 'Kimyasal & İlkyardım', 'asgari' => $yuksekRisk ? 'Kimyasal/bakım alanında zorunlu' : 'İhtiyaca göre', 'kontrol_periyodu' => 'Haftalık akış / Aylık SKT', 'aciklama' => 'Kimyasal sıçrama ve termal yanıklara ilk 10 saniye müdahalesi.'],
            ['ekipman' => 'Mekanik Kurtarma Seti (Levye, Balyoz, Demir Makası, Balta, Halat)', 'kategori' => 'Kurtarma & Enkaz', 'asgari' => '1 tam set (Acil Dolabı)', 'kontrol_periyodu' => '6 Aylık', 'aciklama' => 'Sıkışma, kapı açma ve deprem sonrası enkaz müdahalesi için.'],
            ['ekipman' => 'Kaçış Maskesi / Tam Yüz Gaz Maskesi (ABEK / P3 Filtreli)', 'kategori' => 'Solunum Koruma', 'asgari' => $yuksekRisk ? 'Kurtarma ekibi kadar' : 'En az 2 adet', 'kontrol_periyodu' => '6 Aylık (Filtre SKT)', 'aciklama' => 'Duman ve tehlikeli gaz ortamından tahliye/kurtarma amaçlı.'],
            ['ekipman' => 'Ekip KKD Seti (Reflektörlü Yelek, Baret, Isıya Dayanıklı Eldiven, İş Gözlüğü)', 'kategori' => 'Ekip KKD', 'asgari' => 'Her destek elemanı için 1 set', 'kontrol_periyodu' => '6 Aylık', 'aciklama' => 'Acil durumda destek elemanlarının görünürlüğü ve kişisel güvenliği.'],
            ['ekipman' => 'Taşınabilir Yangın Söndürme Cihazları (YSC — 6 kg KKT / CO2) & Yangın Dolabı', 'kategori' => 'Yangın Müdahale', 'asgari' => 'Binaların Yangından Korunması Yön. m.99', 'kontrol_periyodu' => 'Aylık göz / 6 Aylık + Yıllık dolum', 'aciklama' => 'Basınç manometresi yeşil bölgede, pimi mühürlü ve erişimi açık.'],
            ['ekipman' => 'Emniyet Şeridi, Uyarı Konileri ve Kilitleme/Enerji Kesme Etiketleri', 'kategori' => 'Koruma & Çevre Güvenliği', 'asgari' => 'En az 2 rulo şerit + 4 koni', 'kontrol_periyodu' => '6 Aylık', 'aciklama' => 'Olay mahallini izole etme ve ikinci kazaları önleme.'],
            ['ekipman' => 'Toplanma Alanı Yoklama Panosu, Güncel Personel Listesi & Acil Dosyası', 'kategori' => 'Tahliye & Koordinasyon', 'asgari' => '1 su geçirmez dosya', 'kontrol_periyodu' => 'Aylık (Personel güncelleme)', 'aciklama' => 'Tahliye sonrası eksiksiz baş sayımı ve 112/AFAD bilgi aktarımı.'],
        ];

        if ($oedZorunlu) {
            $temel[] = [
                'ekipman' => 'OED / AED (Otomatik Eksternal Defibrilatör — 31.12.2026 ADHY)',
                'kategori' => 'İlkyardım · OED',
                'asgari' => 'En az 1 adet (≥100 çalışan'.($oedYururluk ? ' · Yürürlük: '.$oedYururluk : '').')',
                'kontrol_periyodu' => 'Aylık durum + Ped/Batarya SKT',
                'aciklama' => 'Patlayıcı/parlayıcı (ATEX) ortam dışı güvenli, görünür ve kolay erişilebilir konumda muhafaza edilir.',
                'kaynak' => 'oed_adhy2026',
            ];
        }

        return $yuksektenDusmeVar ? array_merge($temel, static::askidaKalmaEkipmanlari()) : $temel;
    }
}
