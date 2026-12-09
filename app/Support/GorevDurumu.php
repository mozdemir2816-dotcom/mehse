<?php

namespace App\Support;

use App\Filament\Pages\AcilDurumEkipleri;
use App\Filament\Pages\AcilDurumPlani;
use App\Filament\Pages\CalisanTemsilcisiSecimi;
use App\Filament\Pages\EgitimKatilim;
use App\Filament\Pages\EgitimYenilemeTakibi;
use App\Filament\Pages\HizliSahaBulgusu;
use App\Filament\Pages\IsbasiEgitim;
use App\Filament\Pages\IseDonusBelgesi;
use App\Filament\Pages\IsIzinFormu;
use App\Filament\Pages\KkdTakip;
use App\Filament\Pages\KurulToplantisi;
use App\Filament\Pages\MeslekHastaligiBildirimi;
use App\Filament\Pages\OlayKayitlari;
use App\Filament\Pages\OnayliDefterNushalari;
use App\Filament\Pages\OrtamOlcumleri;
use App\Filament\Pages\PeriyodikKontrol;
use App\Filament\Pages\SaglikGozetimi;
use App\Filament\Pages\SahaDenetimi;
use App\Filament\Pages\TatbikatTutanagi;
use App\Filament\Pages\TespitOneriDefteri;
use App\Filament\Pages\YillikPlan\YillikCalismaPlani;
use App\Filament\Pages\YillikPlan\YillikDegerlendirmeRaporu;
use App\Filament\Pages\YillikPlan\YillikEgitimPlani;
use App\Filament\Resources\Calisans\CalisanResource;
use App\Filament\Resources\Firmas\FirmaResource;
use App\Filament\Resources\RiskDegerlendirmesis\RiskDegerlendirmesiResource;
use App\Models\Firma;
use App\Models\IsEkipmani;
use App\Models\KkdZimmet;
use App\Models\RiskDegerlendirmesi;
use App\Models\OrtamOlcumu;
use App\Models\SaglikGozetimi as SaglikGozetimiModel;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Ana Sayfa — görev durumu (isgsuite "Ana sayfa — görev durumum"): uzmanın
 * tüm işyerlerindeki yapılan, yapılmayan, yaklaşan ve süresi geçen
 * faaliyetleri tek listede toplar. Kayıt üretmez; her görev ilgili modüle
 * yönlendirir. Kaynaklar: Kontrol Merkezi kriterleri (vade tarihiyle),
 * periyodik kontrol vizeleri, KKD yenilemeleri, ortam ölçümleri, sağlık
 * gözetimi, temel eğitim (Yenileme Takibi) ve açık DÖF maddeleri.
 */
class GorevDurumu
{
    public const DURUMLAR = [
        'gecikmis' => 'Günü geçen',
        'yaklasan' => 'Yaklaşan',
        'yapilmayan' => 'Yapılmayan',
        'yapilan' => 'Yapılan',
    ];

    /** Kontrol Merkezi kriteri → ilgili sayfa ve yasal dayanak. */
    private const KRITER_SAYFALARI = [
        'risk_degerlendirmesi' => [RiskDegerlendirmesiResource::class, '6331 sayılı Kanun Md.10 — risk değerlendirmesi'],
        'yillik_calisma_plani' => [YillikCalismaPlani::class, 'İSG Hizmetleri Yönetmeliği — yıllık çalışma planı'],
        'acil_durum_plani' => [AcilDurumPlani::class, '6331 sayılı Kanun Md.11 — acil durum planları'],
        'acil_durum_destek' => [AcilDurumPlani::class, 'İşyerlerinde Acil Durumlar Hakkında Yönetmelik — destek elemanları'],
        'acil_durum_tatbikat' => [TatbikatTutanagi::class, 'İşyerlerinde Acil Durumlar Hakkında Yönetmelik — tatbikat'],
        'isg_kurulu' => [KurulToplantisi::class, '6331 sayılı Kanun Md.22 — iş sağlığı ve güvenliği kurulu'],
        'yillik_egitim_plani' => [YillikEgitimPlani::class, 'İSG Eğitimleri Yönetmeliği — eğitim planı'],
        'yillik_degerlendirme' => [YillikDegerlendirmeRaporu::class, 'İSG Hizmetleri Yönetmeliği — yıllık değerlendirme raporu'],
        'calisan_temsilcisi' => [CalisanTemsilcisiSecimi::class, '6331 sayılı Kanun Md.20 — çalışan temsilcisi'],
        'igu_atamasi' => [null, '6331 sayılı Kanun Md.6 — iş güvenliği uzmanı görevlendirmesi'],
        'hekim_atamasi' => [null, '6331 sayılı Kanun Md.6 — işyeri hekimi görevlendirmesi'],
        'tespit_oneri' => [TespitOneriDefteri::class, 'Onaylı defter — tespit ve öneriler'],
        'egitim_katilim_formu' => [EgitimKatilim::class, '6331 sayılı Kanun Md.17 — çalışanların eğitimi'],
        'ise_donus_muayenesi' => [IseDonusBelgesi::class, 'İş kazası sonrası işe dönüş muayenesi'],
        'kaza_sonrasi_isbasi_egitimi' => [IsbasiEgitim::class, 'İSG Eğitimleri Yönetmeliği Md.11 — iş kazası sonrası bilgilendirme eğitimi'],
        'periyodik_kontrol_raporu' => [PeriyodikKontrol::class, 'İş Ekipmanlarının Kullanımında Sağlık ve Güvenlik Şartları Yönetmeliği'],
        'calisma_izin_formu' => [IsIzinFormu::class, 'Tehlikeli işlerde çalışma izni'],
        'saha_denetim_formu' => [SahaDenetimi::class, 'İşyeri gözetimi ve saha denetimi'],
        'is_kazasi_bildirimi' => [OlayKayitlari::class, '6331 sayılı Kanun Md.14 — iş kazası kayıt ve bildirimi'],
        'olay_ramak_kala_kaydi' => [OlayKayitlari::class, '6331 sayılı Kanun Md.14 — ramak kala olayları'],
        'meslek_hastaligi_bildirimi' => [MeslekHastaligiBildirimi::class, '6331 sayılı Kanun Md.14 — meslek hastalığı bildirimi'],
        'saglik_raporu' => [SaglikGozetimi::class, '6331 sayılı Kanun Md.15 — sağlık gözetimi'],
        'onayli_defter_nushalari' => [OnayliDefterNushalari::class, 'Onaylı defter nüshaları'],
    ];

    public static function yaklasanGun(): int
    {
        return (int) config('isg.ana_sayfa.yaklasan_gun', 14);
    }

    /** Ana sayfa kokpiti ve görev panosunun paylaştığı kısa süreli önbellek (saniye). */
    public const ONBELLEK_SN = 120;

    /**
     * Ana sayfa için görevler: kokpitteki "Kritik Görevler" kartı ile görev panosu aynı listeyi okur
     * (02.11.2026: kart 9 / pano 2 gösteriyordu). Hesap ~1,3 sn sürdüğü için sayfa başına bir kez yapılır.
     */
    public static function gorevlerOnbellekli(User $kullanici): Collection
    {
        return \Illuminate\Support\Facades\Cache::remember(static::onbellekAnahtari($kullanici), static::ONBELLEK_SN, fn () => static::gorevler($kullanici));
    }

    public static function onbellegiTemizle(User $kullanici): void
    {
        \Illuminate\Support\Facades\Cache::forget(static::onbellekAnahtari($kullanici));
    }

    private static function onbellekAnahtari(User $kullanici): string
    {
        return 'ana-sayfa-gorevler:'.$kullanici->id;
    }

    /**
     * @return Collection<int, array{firma_id: int, firma: string, baslik: string, aciklama: string, dayanak: ?string, termin: ?Carbon, durum: string, modul: string, url: ?string}>
     */
    public static function gorevler(User $kullanici): Collection
    {
        $firmalar = Firma::query()->where('user_id', $kullanici->id)->where('aktif', true)->orderBy('unvan')->get();

        if ($firmalar->isEmpty()) {
            return collect();
        }

        // [DB2] Firma başına ~25 tekrarlı SQL yerine tek toplu ön yükleme.
        $ids = $firmalar->modelKeys();
        $checklistler = PortfoyKarne::topluFirmaChecklistDetay($kullanici->id, $firmalar);
        $onbellek = [
            'calisan_sayim' => \App\Models\Calisan::query()
                ->whereIn('firma_id', $ids)
                ->where('aktif', true)
                ->whereNull('isten_cikis')
                ->selectRaw('firma_id, COUNT(*) as adet')
                ->groupBy('firma_id')
                ->pluck('adet', 'firma_id')
                ->all(),
            'ekipman_vizeleri' => IsEkipmani::query()
                ->whereIn('firma_id', $ids)
                ->where('aktif', true)
                ->whereNotNull('sonraki_vize_tarihi')
                ->get(['firma_id', 'sonraki_vize_tarihi'])
                ->groupBy('firma_id'),
            'kkd_zimmetler' => KkdZimmet::query()
                ->whereIn('firma_id', $ids)
                ->where('durum', 'teslim_edildi')
                ->get()
                ->groupBy('firma_id'),
            'ortam_olcumleri' => OrtamOlcumu::query()
                ->whereIn('firma_id', $ids)
                ->get(['firma_id', 'olcumler'])
                ->keyBy('firma_id'),
            'saglik_gozetimleri' => SaglikGozetimiModel::query()
                ->whereIn('firma_id', $ids)
                ->get(['firma_id', 'satirlar'])
                ->keyBy('firma_id'),
        ];

        $gorevler = collect();
        foreach ($firmalar as $firma) {
            $gorevler = $gorevler
                ->merge(static::kriterGorevleri($firma, $checklistler[$firma->id] ?? null))
                ->merge(static::tarihliGorevler($firma, $onbellek));
        }

        $sira = array_flip(array_keys(static::DURUMLAR));

        return $gorevler
            ->sortBy(fn (array $g) => [$sira[$g['durum']], $g['termin']?->timestamp ?? PHP_INT_MAX, $g['firma']])
            ->values();
    }

    /** @param  Collection<int, array<string, mixed>>  $gorevler */
    public static function ozet(Collection $gorevler): array
    {
        $say = $gorevler->countBy('durum');
        $toplam = $gorevler->count();

        return [
            'gecikmis' => $say['gecikmis'] ?? 0,
            'yaklasan' => $say['yaklasan'] ?? 0,
            'yapilmayan' => $say['yapilmayan'] ?? 0,
            'yapilan' => $say['yapilan'] ?? 0,
            'tamamlanma' => $toplam ? (int) round(($say['yapilan'] ?? 0) * 100 / $toplam) : 0,
        ];
    }

    /**
     * Aylık görevlendirme süresi: İSG Hizmetleri Yönetmeliği'ne göre her aktif
     * işyeri için çalışan × (10/20/40 dk) toplamı, normal aylık kapasiteye
     * (varsayılan 195 saat = haftalık 45 saat) oranı. Belge sınıfına uymayan
     * işyerleri ayrıca listelenir (C: az tehlikeli, B: + tehlikeli, A: tümü).
     *
     * @return array{kullanilan_dk: int, kapasite_dk: int, kalan_dk: int, yuzde: int, isyeri: int, sinif_uygunsuz: array<int, string>}
     */
    public static function sureOzeti(User $kullanici): array
    {
        $firmalar = Firma::query()->where('user_id', $kullanici->id)->where('aktif', true)->get(['id', 'unvan', 'calisan_sayisi', 'tehlike_sinifi', 'katip_aylik_dk']);

        $kullanilan = (int) $firmalar->sum(fn (Firma $f) => $f->iguAylikDk());
        $kapasite = (int) config('isg.ana_sayfa.aylik_kapasite_saat', 195) * 60;

        $izinli = config('isg.ana_sayfa.sinif_tehlike.'.$kullanici->unvan);

        return [
            'kullanilan_dk' => $kullanilan,
            'kapasite_dk' => $kapasite,
            'kalan_dk' => max(0, $kapasite - $kullanilan),
            'yuzde' => $kapasite ? (int) min(999, round($kullanilan * 100 / $kapasite)) : 0,
            'isyeri' => $firmalar->count(),
            'sinif_uygunsuz' => $izinli === null ? [] : $firmalar
                ->filter(fn (Firma $f) => $f->tehlike_sinifi && ! in_array($f->tehlike_sinifi, $izinli, true))
                ->pluck('unvan')->values()->all(),
        ];
    }

    /** Durum raporu (düz metin) — OSGB'ye / işverene iletilebilir. */
    public static function durumRaporu(User $kullanici): string
    {
        $gorevler = static::gorevler($kullanici);
        $o = static::ozet($gorevler);
        $sure = static::sureOzeti($kullanici);

        $satirlar = [
            'ANA SAYFA — GÖREV DURUMU RAPORU',
            $kullanici->name.' · '.config('isg.uzman_unvanlari.'.$kullanici->unvan, '').' · '.$sure['isyeri'].' işyeri',
            'Rapor tarihi: '.now()->format('d.m.Y H:i'),
            '',
            sprintf('Günü geçen: %d · Yaklaşan (%d gün): %d · Yapılmayan: %d · Yapılan: %d · Tamamlanma: %%%d',
                $o['gecikmis'], static::yaklasanGun(), $o['yaklasan'], $o['yapilmayan'], $o['yapilan'], $o['tamamlanma']),
            sprintf('Aylık görevlendirme süresi: %s kullanılan / %s kalan', static::saatDk($sure['kullanilan_dk']), static::saatDk($sure['kalan_dk'])),
        ];

        foreach (static::DURUMLAR as $durum => $ad) {
            $grup = $gorevler->where('durum', $durum);
            $satirlar[] = '';
            $satirlar[] = '== '.mb_strtoupper($ad).' ('.$grup->count().') ==';
            foreach ($grup as $g) {
                $satirlar[] = '- ['.$g['firma'].'] '.$g['baslik'].($g['termin'] ? ' · termin '.$g['termin']->format('d.m.Y') : '').' — '.$g['aciklama'];
            }
        }

        return implode("\r\n", $satirlar)."\r\n";
    }

    public static function saatDk(int $dk): string
    {
        return intdiv($dk, 60).' saat '.($dk % 60).' dk';
    }

    /** @return array<int, array<string, mixed>> */
    private static function kriterGorevleri(Firma $firma, ?array $checklist = null): array
    {
        $yaklasan = static::yaklasanGun();

        return collect($checklist ?? PortfoyKarne::firmaChecklistDetay($firma))
            // Firmayı kapsamayan (muaf) kriter görev değildir; "yapılan" sayılırsa
            // tamamlanma oranı Evrak uyumundan yüksek görünür.
            ->filter(fn (array $k) => $k['hazir'] && ! $k['takip'] && ! $k['muaf'])
            ->map(function (array $k) use ($firma, $yaklasan): array {
                [$sayfa, $dayanak] = static::KRITER_SAYFALARI[$k['anahtar']] ?? [null, null];
                $vade = $k['vade_tarihi'];
                $kalan = $vade ? (int) now()->startOfDay()->diffInDays($vade->copy()->startOfDay(), false) : null;

                $durum = match (true) {
                    $k['tamam'] => 'yapilan',
                    $kalan !== null && $kalan < 0 => 'gecikmis',
                    $kalan !== null && $kalan <= $yaklasan => 'yaklasan',
                    default => 'yapilmayan',
                };

                return static::gorev($firma, $k['ad'], match ($durum) {
                    'yapilan' => 'Kayıt mevcut.',
                    'gecikmis' => 'Vade tarihi geçti, kayıt yok.',
                    'yaklasan' => 'Vade yaklaşıyor, kayıt yok.',
                    default => 'Bu işyeri için kayıt bulunamadı.',
                }, $dayanak, $vade, $durum, $k['kategori'], static::sayfaUrl($sayfa, $firma));
            })
            ->values()->all();
    }

    /** Tarihli takipler: tek tek kayıt yerine işyeri başına toplu görev. */
    public static function tarihliGorevler(Firma $firma, ?array $onbellek = null): array
    {
        $gorevler = [];
        $bugun = Carbon::today();
        $sinir = $bugun->copy()->addDays(static::yaklasanGun());

        $ekle = function (string $baslik, Collection $tarihler, string $birim, ?string $dayanak, string $modul, ?string $url) use (&$gorevler, $firma, $bugun, $sinir): void {
            $gecmis = $tarihler->filter(fn (Carbon $t) => $t->lt($bugun));
            $yakin = $tarihler->filter(fn (Carbon $t) => $t->gte($bugun) && $t->lte($sinir));

            if ($gecmis->isNotEmpty()) {
                $gorevler[] = static::gorev($firma, $baslik, $gecmis->count().' '.$birim.' süresi geçmiş.', $dayanak, $gecmis->min(), 'gecikmis', $modul, $url);
            }
            if ($yakin->isNotEmpty()) {
                $gorevler[] = static::gorev($firma, $baslik, $yakin->count().' '.$birim.' '.static::yaklasanGun().' gün içinde doluyor.', $dayanak, $yakin->min(), 'yaklasan', $modul, $url);
            }
        };

        // Çalışan listesi (13.11.2026): eğitim, sağlık gözetimi ve temsilci takibi çalışan kaydıyla
        // hesaplanır; liste yoksa diğer görevler eksik/yanıltıcı kalır — kök sebep ayrı görev olarak gösterilir.
        $bildirilen = (int) $firma->calisan_sayisi;
        $kayitli = $onbellek !== null
            ? (int) ($onbellek['calisan_sayim'][$firma->id] ?? 0)
            : $firma->calisanlar()->where('aktif', true)->whereNull('isten_cikis')->count();
        if ($bildirilen > 0 && $kayitli < $bildirilen) {
            $gorevler[] = static::gorev(
                $firma,
                $kayitli === 0 ? 'Çalışan listesi girilmemiş' : 'Çalışan listesi eksik',
                ($kayitli === 0
                    ? "Firma {$bildirilen} çalışan bildiriyor, hiç çalışan kaydı yok"
                    : "Firma {$bildirilen} çalışan bildiriyor, {$kayitli} çalışan kayıtlı")
                    .' — eğitim, sağlık gözetimi ve temsilci takibi bu listeyle yapılır (Excel\'den toplu eklenebilir).',
                '6331 sayılı Kanun md.15, md.17 — sağlık gözetimi ve eğitim takibi',
                null,
                'yapilmayan',
                'Firmalar & Çalışanlar',
                static::sayfaUrl(CalisanResource::class, $firma),
            );
        }

        // Risk değerlendirmesi revizyonu (Risk Değ. Yönetmeliği md.12): rapordan sonra kaza / ramak kala /
        // meslek hastalığı / yeni ekipman varsa yenileme gerekir (13.11.2026).
        if ($rd = RiskDegerlendirmesi::gecerliOlan($firma->id)) {
            if ($gerekce = $rd->revizyonGerekceleri()) {
                $gorevler[] = static::gorev(
                    $firma,
                    'Risk değerlendirmesi revizyonu',
                    $rd->belge_no.' ('.$rd->rapor_tarihi?->format('d.m.Y').') sonrasında '.implode(', ', $gerekce).' kaydedildi — değerlendirme gözden geçirilmeli.',
                    'Risk Değerlendirmesi Yönetmeliği md.12',
                    null,
                    'yapilmayan',
                    'Risk ve DÖF',
                    static::sayfaUrl(RiskDegerlendirmesiResource::class, $firma),
                );
            }
        }

        $ekipmanVizeleri = $onbellek !== null
            ? $onbellek['ekipman_vizeleri']->get($firma->id, collect())->pluck('sonraki_vize_tarihi')
            : IsEkipmani::query()->where('firma_id', $firma->id)->where('aktif', true)->whereNotNull('sonraki_vize_tarihi')->pluck('sonraki_vize_tarihi');
        $ekle('Periyodik kontrol', $ekipmanVizeleri->map(fn ($t) => Carbon::parse($t)),
            'ekipmanın vizesi', 'İş Ekipmanları Yönetmeliği — periyodik kontrol', 'Periyodik Kontrol & Ölçüm', static::sayfaUrl(PeriyodikKontrol::class, $firma));

        $kkdKayitlari = $onbellek !== null
            ? $onbellek['kkd_zimmetler']->get($firma->id, collect())
            : KkdZimmet::query()->where('firma_id', $firma->id)->where('durum', 'teslim_edildi')->get();
        $ekle('KKD yenileme', $kkdKayitlari->map(fn (KkdZimmet $z) => $z->vade())->filter()->values(),
            'KKD zimmetinin', 'KKD Kullanımı Hakkında Yönetmelik', 'KKD', static::sayfaUrl(KkdTakip::class, $firma));

        $olcumSatirlari = $onbellek !== null
            ? ($onbellek['ortam_olcumleri']->get($firma->id)?->olcumler ?? [])
            : (OrtamOlcumu::query()->where('firma_id', $firma->id)->value('olcumler') ?? []);
        $ekle('Ortam ölçümü', collect($olcumSatirlari)
            ->pluck('sonraki_olcum_tarihi')->filter()->map(fn ($t) => Carbon::parse($t)),
            'ölçümün', 'İşyeri ortam ölçümleri', 'Periyodik Kontrol & Ölçüm', static::sayfaUrl(OrtamOlcumleri::class, $firma));

        $saglikSatirlari = $onbellek !== null
            ? ($onbellek['saglik_gozetimleri']->get($firma->id)?->satirlar ?? [])
            : (SaglikGozetimiModel::query()->where('firma_id', $firma->id)->value('satirlar') ?? []);
        $ekle('Sağlık gözetimi', collect($saglikSatirlari)
            ->pluck('sonraki_tarih')->filter()->map(fn ($t) => Carbon::parse($t)),
            'tetkikin', '6331 sayılı Kanun Md.15 — sağlık gözetimi', 'Sağlık Gözetimi', static::sayfaUrl(SaglikGozetimi::class, $firma));

        // Saha bulguları + bulguya bağlanmamış eski DÖF maddeleri (tek kaynak, çift sayılmaz)
        $ekle('DÖF', BulguHavuzu::aksiyonlar($firma->id)
            ->filter(fn (array $a) => $a['acik'] && $a['termin'])
            ->map(fn (array $a) => $a['termin']->copy()->startOfDay())->values(),
            'açık bulgu / DÖF maddesinin termin', 'Düzeltici / önleyici faaliyet takibi', 'Risk ve DÖF', static::sayfaUrl(HizliSahaBulgusu::class, $firma));

        // Temel eğitim — Yenileme Takibi ile aynı hesap
        $egitim = collect(EgitimTakibi::satirlar($firma));
        $eksik = $egitim->where('durum', 'kayit_yok');
        $dolmus = $egitim->where('durum', 'dolmus');
        $yakin = $egitim->where('durum', 'yaklasan')->filter(fn (array $s) => $s['yenileme']?->lte($sinir));
        $egitimUrl = static::sayfaUrl(EgitimYenilemeTakibi::class, $firma);
        $dayanak = 'İSG Eğitimleri Yönetmeliği (RG 02.04.2026)';

        if ($dolmus->isNotEmpty()) {
            $gorevler[] = static::gorev($firma, 'Temel eğitim yenileme', $dolmus->count().' çalışanın temel eğitim süresi dolmuş.', $dayanak, $dolmus->min('yenileme'), 'gecikmis', 'Eğitimler', $egitimUrl);
        }
        if ($eksik->isNotEmpty()) {
            $gecikenIlk = $eksik->filter(fn (array $s) => $s['ilk_son_tarih']?->lt($bugun));
            $gorevler[] = static::gorev(
                $firma,
                'Eğitim kaydı eksik',
                $eksik->count().' aktif çalışan için doğrulanmış temel eğitim bulunamadı'.($gecikenIlk->isNotEmpty() ? ' ('.$gecikenIlk->count().' kişide işe girişten 3 ay geçti)' : '').'.',
                $dayanak,
                $eksik->pluck('ilk_son_tarih')->filter()->min(),
                $gecikenIlk->isNotEmpty() ? 'gecikmis' : 'yapilmayan',
                'Eğitimler',
                $egitimUrl,
            );
        }
        if ($yakin->isNotEmpty()) {
            $gorevler[] = static::gorev($firma, 'Temel eğitim yenileme', $yakin->count().' çalışanın eğitim yenilemesi yaklaşıyor.', $dayanak, $yakin->min('yenileme'), 'yaklasan', 'Eğitimler', $egitimUrl);
        }

        // İSG Kurulu: üye atama yazısı ve kurul eğitimi (üye atanınca / değişince Kurul sayfasında otomatik hazırlanır)
        if (KurulAtamaEgitim::uyeler($firma)->isNotEmpty()) {
            $kurulUrl = static::sayfaUrl(KurulToplantisi::class, $firma);
            $atama = KurulAtamaEgitim::atamaDurumu($firma);
            $kurulEgitim = KurulAtamaEgitim::egitimDurumu($firma);

            if (! $atama['guncel']) {
                $gorevler[] = static::gorev($firma, 'İSG Kurulu atama yazısı', $atama['var'] ? 'Kurul üyeleri son atama yazısından farklı — atama yazısı güncellenmeli.' : 'Kurul üyeleri için atama yazısı hazırlanmadı.', 'İSG Kurulları Hakkında Yönetmelik', null, 'yapilmayan', 'İSG Kurulu', $kurulUrl);
            }

            if ($kurulEgitim['eksik']->isNotEmpty()) {
                $gorevler[] = static::gorev($firma, 'İSG Kurulu eğitimi', $kurulEgitim['eksik']->count().' kurul üyesine İSG Kurulu eğitimi verilmeli.', 'İSG Kurulları Hakkında Yönetmelik', null, 'yapilmayan', 'İSG Kurulu', $kurulUrl);
            }
        }

        // Acil durum ekipleri: atama yazısı güncel mi, ekip eğitimi (ekip üyesi değişince Acil Durum Ekipleri sayfasında otomatik hazırlanır)
        $acilEkipler = EkipAtamaEgitim::acilEkipler($firma);

        if ($acilEkipler->isNotEmpty()) {
            $ekipUrl = static::sayfaUrl(AcilDurumEkipleri::class, $firma);
            $atamaYok = $acilEkipler->filter(fn ($e) => ! EkipAtamaEgitim::acilAtamaDurumu($e)['guncel']);
            $egitimYok = $acilEkipler->mapWithKeys(fn ($e) => [$e->ad => EkipAtamaEgitim::acilEgitimDurumu($e)['eksik']->count()])->filter();

            if ($atamaYok->isNotEmpty()) {
                $gorevler[] = static::gorev($firma, 'Acil durum ekibi atama yazıları', $atamaYok->pluck('ad')->implode(', ').' için atama yazısı hazırlanmadı / güncel değil.', 'İşyerlerinde Acil Durumlar Hakkında Yönetmelik md.11', null, 'yapilmayan', 'Acil Durum Ekipleri', $ekipUrl);
            }

            if ($egitimYok->isNotEmpty()) {
                $gorevler[] = static::gorev($firma, 'Acil durum ekibi eğitimi', $egitimYok->sum().' ekip üyesine eğitim verilmeli ('.$egitimYok->map(fn ($n, $ad) => "{$ad}: {$n}")->implode(', ').').', 'İşyerlerinde Acil Durumlar Hakkında Yönetmelik md.11 / İlkyardım Yönetmeliği', null, 'yapilmayan', 'Acil Durum Ekipleri', $ekipUrl);
            }
        }

        // Çalışan temsilcisi: atama yazısı ve eğitim
        $temsilciler = EkipAtamaEgitim::temsilciler($firma);

        if ($temsilciler->isNotEmpty()) {
            $temsilciUrl = static::sayfaUrl(CalisanTemsilcisiSecimi::class, $firma);
            $atamasiz = $temsilciler->reject(fn ($t) => EkipAtamaEgitim::temsilciAtamaVar($firma, $t['ad_soyad']));
            $egitimsiz = EkipAtamaEgitim::temsilciEgitimDurumu($firma)['eksik'];

            if ($atamasiz->isNotEmpty()) {
                $gorevler[] = static::gorev($firma, 'Çalışan temsilcisi atama yazısı', $atamasiz->pluck('ad_soyad')->implode(', ').' için atama yazısı hazırlanmadı.', '6331 sayılı Kanun md.20', null, 'yapilmayan', 'Çalışan Temsilcisi', $temsilciUrl);
            }

            if ($egitimsiz->isNotEmpty()) {
                $gorevler[] = static::gorev($firma, 'Çalışan temsilcisi eğitimi', $egitimsiz->pluck('ad_soyad')->implode(', ').' için çalışan temsilcisi eğitimi verilmeli.', '6331 sayılı Kanun md.20', null, 'yapilmayan', 'Çalışan Temsilcisi', $temsilciUrl);
            }
        }

        return $gorevler;
    }

    private static function gorev(Firma $firma, string $baslik, string $aciklama, ?string $dayanak, ?Carbon $termin, string $durum, string $modul, ?string $url): array
    {
        return [
            'firma_id' => $firma->id,
            'firma' => $firma->unvan,
            'baslik' => $baslik,
            'aciklama' => $aciklama,
            'dayanak' => $dayanak,
            'termin' => $termin,
            'kalan_gun' => $termin ? (int) now()->startOfDay()->diffInDays($termin->copy()->startOfDay(), false) : null,
            'durum' => $durum,
            'modul' => $modul,
            'url' => $url,
        ];
    }

    private static function sayfaUrl(?string $sayfa, Firma $firma): ?string
    {
        try {
            if ($sayfa === null) {
                return FirmaResource::getUrl('edit', ['record' => $firma]);
            }

            return is_subclass_of($sayfa, \Filament\Resources\Resource::class)
                ? $sayfa::getUrl('index')
                : $sayfa::getUrl(['firma' => $firma->id]);
        } catch (Throwable) {
            return null;
        }
    }

    private static function tarih(mixed $deger): ?Carbon
    {
        try {
            return Carbon::parse($deger);
        } catch (Throwable) {
            return null;
        }
    }
}
