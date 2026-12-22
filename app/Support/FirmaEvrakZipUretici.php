<?php

namespace App\Support;

use App\Models\Firma;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

/**
 * Firmalar listesindeki "Evrakları İndir" aksiyonu — bir firma için üretilmiş
 * TÜM belgeleri (RaporKayitlari ile aynı kaynak: config isg.raporlar.kaynaklar)
 * kullanıcı seçtiği alt kümeyle tek bir ZIP'te toplar. Tek tek indirmek
 * yerine — "toplu indirmiş olayım, tek tek uğraşmayayım" isteğiyle eklendi.
 */
class FirmaEvrakZipUretici
{
    /** KVKK m.6 & 6331 m.15/5 kapsamında özel nitelikli sağlık verisi taşıyan belge sınıfları. */
    public const SAGLIK_SINIFLARI = [
        \App\Models\MuayeneFormu::class,
        \App\Models\SaglikGozetimi::class,
        \App\Models\IseDonusBelgesi::class,
        \App\Models\MeslekHastaligiBildirimi::class,
    ];

    /** @return array<string, string> "ModelSınıfı:id" => "Tip — dd.mm.Y HH:mm" (checkbox seçenekleri) */
    public static function secenekler(Firma $firma): array
    {
        return static::elleSecilebilirSatirlar($firma)
            ->mapWithKeys(fn (array $s) => [static::anahtar($s) => $s['tip'].' — '.$s['tarih']->format('d.m.Y H:i')
                .($s['kayit'] instanceof \App\Models\RiskDegerlendirmesi && ! static::yururluktekiRiskMi($s['kayit']) ? ' · TASLAK' : '')])
            ->all();
    }

    /** @return array<int, array{anahtar: string, tip: string, tarih: CarbonInterface}> en yeni üstte (İşyeri paneli listesi) */
    public static function liste(Firma $firma): array
    {
        return static::firmaSatirlari($firma)
            ->sortByDesc(fn (array $s) => $s['tarih'])
            ->map(fn (array $s) => ['anahtar' => static::anahtar($s), 'tip' => $s['tip'], 'tarih' => $s['tarih']])
            ->values()->all();
    }

    /** Tek evrakın PDF'i — anahtar bu firmaya ait değilse null (başka firmanın evrakı indirilemez). */
    public static function pdf(Firma $firma, string $anahtar): ?StreamedResponse
    {
        $s = static::firmaSatirlari($firma)->first(fn (array $s) => static::anahtar($s) === $anahtar);

        if (! $s) {
            return null;
        }

        $s['kayit']->load('firma');

        return $s['kaynak']['uretici']::{$s['kaynak']['pdf_metod']}($s['kayit']);
    }

    public static function zip(Firma $firma, array $secilenAnahtarlar): StreamedResponse
    {
        $zipYolu = tempnam(sys_get_temp_dir(), 'mehse-evrak').'.zip';
        $zip = new ZipArchive;
        $zip->open($zipYolu, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        foreach (static::icerikler($firma, $secilenAnahtarlar) as $ad => $icerik) {
            $zip->addFromString($ad, $icerik);
        }

        $zip->close();

        $dosyaAdi = Str::slug($firma->unvan).'-evraklar.zip';

        return response()->streamDownload(function () use ($zipYolu) {
            echo file_get_contents($zipYolu);
            @unlink($zipYolu);
        }, $dosyaAdi);
    }

    /**
     * Tek tık "Denetim Dosyası (ZIP)" — KVKK m.6 gereği SAĞLIK KAYITLARI HARİÇ tüm
     * işyeri İSG belgelerini + SHA-256 doğrulama özetli `00_ICINDEKILER_SHA256.txt`
     * manifestini tek arşivde sunar.
     */
    public static function denetimDosyasiZip(Firma $firma): StreamedResponse
    {
        $saglikSiniflari = [
            \App\Models\MuayeneFormu::class,
            \App\Models\SaglikGozetimi::class,
            \App\Models\IseDonusBelgesi::class,
            \App\Models\MeslekHastaligiBildirimi::class,
        ];

        $satirlar = static::firmaSatirlari($firma, yalnizYururluktekiRisk: true)
            ->reject(fn (array $s) => in_array(get_class($s['kayit']), $saglikSiniflari, true))
            ->reject(fn (array $s) => $s['kayit'] instanceof \App\Models\RiskDegerlendirmesi && ! static::yururluktekiRiskMi($s['kayit']));

        $anahtarlar = $satirlar->map(fn (array $s) => static::anahtar($s))->values()->all();
        $dosyalar = $anahtarlar !== [] ? static::icerikler($firma, $anahtarlar) : [];
        $dosyalar = array_merge($dosyalar, static::ekDenetimBelgeleri($firma));

        // 00_ICINDEKILER_SHA256.txt manifest
        $manifestSatirlari = [
            'MEHSE İSG — DENETİM DOSYASI (KVKK m.6 UYARINCA SAĞLIK KAYITLARI HARİÇ)',
            '========================================================================',
            'İşyeri Unvanı   : '.($firma->unvan ?: '—'),
            'SGK Sicil No    : '.($firma->sgk_sicil_no ?: '—'),
            'NACE / Tehlike  : '.($firma->nace_kodu ?: '—').' / '.$firma->tehlikeSinifiEtiketi(),
            'Oluşturma Zamanı: '.now()->format('d.m.Y H:i:s'),
            'Toplam Belge    : '.count($dosyalar).' PDF dosyası',
            'KVKK Notu       : Özel nitelikli sağlık verileri (EK-2, revir, tetkik, meslek hastalığı) 6331 m.15/5 & KVKK m.6 gereği bu teftiş paketine dahil edilmemiştir.',
            '',
            'DOSYA LİSTESİ VE SHA-256 DOĞRULAMA ÖZETLERİ',
            '------------------------------------------------------------------------',
        ];

        $zipYolu = tempnam(sys_get_temp_dir(), 'mehse-denetim').'.zip';
        $zip = new ZipArchive;
        $zip->open($zipYolu, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        $sira = 1;
        foreach ($dosyalar as $ad => $icerik) {
            $zip->addFromString($ad, $icerik);
            $hash = hash('sha256', $icerik);
            $boyutKb = number_format(strlen($icerik) / 1024, 1, ',', '.');
            $manifestSatirlari[] = sprintf('%02d. %-48s | %8s KB | SHA256: %s', $sira++, $ad, $boyutKb, $hash);
        }

        if ($dosyalar === []) {
            $manifestSatirlari[] = '(Bu firmada henüz üretilmiş denetim belgesi bulunmuyor.)';
        }

        $zip->addFromString('00_ICINDEKILER_SHA256.txt', implode("\r\n", $manifestSatirlari)."\r\n");
        $zip->close();

        \App\Models\ErisimKaydi::kaydet('denetim_zip', $firma, $firma->unvan, count($dosyalar).' belge + SHA-256 manifest');

        $dosyaAdi = Str::slug($firma->unvan ?: 'firma').'-denetim-dosyasi-'.now()->format('Y-m-d').'.zip';

        return response()->streamDownload(function () use ($zipYolu) {
            echo file_get_contents($zipYolu);
            @unlink($zipYolu);
        }, $dosyaAdi);
    }

    /**
     * [M3] Kuyruk işi (FirmaEvrakPaketiHazirlaJob) için ZIP arşivini doğrudan hedef dosya yoluna yazar.
     *
     * @param  array<int, string>  $secilenAnahtarlar
     * @return int Arşive eklenen PDF sayısı
     */
    public static function dosyayaYaz(Firma $firma, array $secilenAnahtarlar, string $hedefYol, bool $denetimDosyasi = false, ?\App\Models\User $isteyen = null): int
    {
        $zip = new ZipArchive;
        $zip->open($hedefYol, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        $anahtarlar = $secilenAnahtarlar;
        if ($denetimDosyasi || empty($anahtarlar)) {
            $anahtarlar = static::firmaSatirlari($firma, $isteyen, yalnizYururluktekiRisk: $denetimDosyasi)
                ->when($denetimDosyasi, fn (Collection $c) => $c
                    ->reject(fn (array $s) => in_array(get_class($s['kayit']), self::SAGLIK_SINIFLARI, true))
                    ->reject(fn (array $s) => $s['kayit'] instanceof \App\Models\RiskDegerlendirmesi && ! static::yururluktekiRiskMi($s['kayit'])))
                ->map(fn (array $s) => static::anahtar($s))
                ->values()
                ->all();
        }

        $dosyalar = static::icerikler($firma, $anahtarlar, $isteyen);
        if ($denetimDosyasi) {
            $dosyalar = array_merge($dosyalar, static::ekDenetimBelgeleri($firma));
        }
        $manifestSatirlari = [
            'MEHSE İSG — ARKA PLAN EVRAK PAKETİ DOĞRULAMA MANİFESTİ',
            'Firma: '.$firma->unvan,
            'Üretim Tarihi: '.now()->format('d.m.Y H:i'),
            'Toplam Belge: '.count($dosyalar),
            str_repeat('-', 72),
        ];

        foreach ($dosyalar as $ad => $icerik) {
            $zip->addFromString($ad, $icerik);
            $manifestSatirlari[] = strtoupper(hash('sha256', $icerik)).'  '.$ad;
        }

        $zip->addFromString('00_ICINDEKILER_SHA256.txt', implode("\r\n", $manifestSatirlari)."\r\n");
        $zip->close();

        return count($dosyalar);
    }

    /**
     * Denetim Klasörü ZIP paketine dahil edilen ek 6331 belgeleri (KVKK m.6 gereği gizli tıbbi veriler hariç):
     * SGP, SSP, Maden SGD, Kimyasal/MSDS Envanteri, Acil Durum Krokisi, Acil Ekip Tebellüğ, Çalışan Temsilcisi Tutanağı,
     * PKD Künyeleri, KVKK Uyumlu İşveren Hekim Kanaat PDF'leri, Onaylı Defter Nüshaları, İSG-KATİP Sözleşme Özeti,
     * Arşiv Dosyaları (akredite raporlar) ve Resmi İşveren Tebliğleri (DISPUTED dahil).
     *
     * @return array<string, string>
     */
    public static function ekDenetimBelgeleri(Firma $firma): array
    {
        $ekler = [];

        if (\Illuminate\Support\Facades\Schema::hasTable('saglik_guvenlik_planlari')) {
            if ($sgp = \App\Models\SaglikGuvenlikPlani::where('firma_id', $firma->id)->latest('id')->first()) {
                $ekler['yapi-isleri-sgp-rev'.$sgp->revizyon_no.'.pdf'] = static::streamToString(SaglikGuvenlikPlaniUretici::kayittanPdf($sgp));
            }
        }
        if (\Illuminate\Support\Facades\Schema::hasTable('sivil_savunma_planlari')) {
            if ($ssp = \App\Models\SivilSavunmaPlani::where('firma_id', $firma->id)->latest('id')->first()) {
                $ekler['sivil-savunma-plani-rev'.$ssp->revizyon_no.'.pdf'] = static::streamToString(SivilSavunmaPlaniUretici::pdf($ssp));
            }
        }
        if (\Illuminate\Support\Facades\Schema::hasTable('maden_sg_dokumanlari')) {
            if ($maden = \App\Models\MadenSgDokumani::where('firma_id', $firma->id)->latest('id')->first()) {
                $ekler['maden-sgd-rev'.$maden->revizyon_no.'.pdf'] = static::streamToString(MadenSgdUretici::sgdPdf($maden));
            }
        }
        if (\Illuminate\Support\Facades\Schema::hasTable('kimyasal_urunler')
            && \App\Models\KimyasalUrun::where('firma_id', $firma->id)->where('aktif', true)->exists()
        ) {
            $ekler['kimyasal-msds-envanteri.pdf'] = static::streamToString(KimyasalEnvanterUretici::pdf($firma));
        }
        if (\Illuminate\Support\Facades\Schema::hasTable('acil_durum_krokileri')) {
            if ($kroki = \App\Models\AcilDurumKrokisi::where('firma_id', $firma->id)->latest('id')->first()) {
                $ekler['acil-durum-krokisi.pdf'] = static::streamToString(AcilDurumKrokisiUretici::pdf($kroki));
            }
        }
        if (\Illuminate\Support\Facades\Schema::hasTable('acil_ekipleri')) {
            $ekipler = \App\Models\AcilEkip::where('firma_id', $firma->id)->whereHas('uyeler')->with('uyeler')->get();
            if ($ekipler->isNotEmpty()) {
                $ekler['acil-durum/ekipler-tebellug-listesi.pdf'] = static::streamToString(AcilEkipUretici::tebellugPdf($firma, $ekipler));
            }
        }
        if (\Illuminate\Support\Facades\Schema::hasTable('calisan_temsilcisi_secimleri')) {
            if ($secim = \App\Models\CalisanTemsilcisiSecimi::where('firma_id', $firma->id)->latest('id')->first()) {
                $ekler['calisan-temsilcisi-atama-tutanagi.pdf'] = static::streamToString(CalisanTemsilcisiSecimiUretici::tutanakPdf($secim));
            }
        }
        if (\Illuminate\Support\Facades\Schema::hasTable('pkd_kayitlari')) {
            $pkdler = \App\Models\PkdKaydi::where('firma_id', $firma->id)->latest('id')->limit(10)->get();
            foreach ($pkdler as $pkd) {
                $ad = Str::slug(($pkd->dokuman_no ?: 'pkd').'-'.($pkd->bolum ?: $pkd->id));
                $ekler['pkd/'.$ad.'.pdf'] = static::streamToString(PkdUretici::kunyePdf($pkd));
            }
        }
        // KVKK m.6 & 6331 m.15/5 uyumlu İşveren Hekim Kanaat PDF'leri (yalnızca işe uygunluk kanaati — tıbbi anamnez/tetkik yok)
        if (\Illuminate\Support\Facades\Schema::hasTable('muayene_formlari')) {
            $kanaatler = \App\Models\MuayeneFormu::query()
                ->where('firma_id', $firma->id)
                ->whereNotNull('sonuc_kanaati')
                ->where('sonuc_kanaati', '!=', '')
                ->latest('muayene_tarihi')
                ->latest('id')
                ->limit(40)
                ->get()
                ->unique(fn ($m) => $m->calisan_id ?: mb_strtolower(trim((string) $m->calisan_ad_soyad)));
            foreach ($kanaatler as $m) {
                $ad = Str::slug(($m->calisan_ad_soyad ?: 'calisan').'-'.$m->id);
                $ekler['hekim-kanaat/kanaat-'.$ad.'.pdf'] = static::streamToString(MuayeneFormuUretici::kanaatPdf($m));
            }
        }
        // Onaylı Defter Nüshaları (taranmış/imzalı yüklemeler)
        if (\Illuminate\Support\Facades\Schema::hasTable('onayli_defter_nushalari')) {
            $nushalar = \App\Models\OnayliDefterNushasi::where('firma_id', $firma->id)->orderBy('nusha_no')->limit(30)->get();
            foreach ($nushalar as $n) {
                if (filled($n->dosya_yolu) && \Illuminate\Support\Facades\Storage::disk('public')->exists($n->dosya_yolu)) {
                    $uzanti = pathinfo($n->dosya_adi ?: $n->dosya_yolu, PATHINFO_EXTENSION) ?: 'pdf';
                    $ad = Str::slug(($n->defter_turu ?: 'defter').'-nusha-'.$n->nusha_no.'-'.$n->id).'.'.$uzanti;
                    $ekler['onayli-defter/'.$ad] = (string) \Illuminate\Support\Facades\Storage::disk('public')->get($n->dosya_yolu);
                }
            }
        }
        // İSG-KATİP Aktif Hizmet Sözleşmeleri Özeti
        if (\Illuminate\Support\Facades\Schema::hasTable('isg_katip_sozlesmeleri')) {
            $sozlesmeler = \App\Models\IsgKatipSozlesmesi::where('firma_id', $firma->id)->aktif()->orderBy('sozlesme_tipi')->get();
            if ($sozlesmeler->isNotEmpty()) {
                $satirlar = [
                    'İSG-KATİP AKTİF HİZMET SÖZLEŞMELERİ ÖZETİ — '.($firma->unvan ?: 'Firma'),
                    str_repeat('=', 72),
                ];
                foreach ($sozlesmeler as $s) {
                    $satirlar[] = sprintf(
                        '%s | %s | Süre: %s | Başlangıç: %s | Bitiş: %s | Durum: %s',
                        $s->sozlesme_tipi ?: ($s->sozlesme_adi ?: 'Hizmet'),
                        $s->kisi_ad ?: '—',
                        $s->calisma_suresi ?: '—',
                        $s->baslangic_tarihi?->format('d.m.Y') ?: '—',
                        $s->bitis_tarihi?->format('d.m.Y') ?: 'Süresiz',
                        $s->statu ?: '—',
                    );
                }
                $ekler['isg-katip/aktif-sozlesmeler.txt'] = implode("\r\n", $satirlar)."\r\n";
            }
        }
        // Yüklenmiş Arşiv Dosyaları & Akredite Raporlar (KVKK: sağlık kategorileri hariç, maks 10 MB / 25 dosya)
        if (\Illuminate\Support\Facades\Schema::hasTable('arsiv_dosyalari')) {
            $arsivler = \App\Models\ArsivDosya::query()
                ->where('firma_id', $firma->id)
                ->where('aktif', true)
                ->where(fn ($q) => $q->where('asama', \App\Models\ArsivDosya::DOSYADA)->orWhereNull('asama'))
                ->latest('id')
                ->limit(25)
                ->get();
            foreach ($arsivler as $d) {
                $kat = mb_strtolower((string) $d->kategori, 'UTF-8');
                if (str_contains($kat, 'saglik') || str_contains($kat, 'muayene') || str_contains($kat, 'tahlil') || str_contains($kat, 'ek2')) {
                    continue;
                }
                if (filled($d->dosya_yolu) && \Illuminate\Support\Facades\Storage::disk('public')->exists($d->dosya_yolu)) {
                    $boyut = \Illuminate\Support\Facades\Storage::disk('public')->size($d->dosya_yolu);
                    if ($boyut > 0 && $boyut <= 10 * 1024 * 1024) {
                        $uzanti = pathinfo($d->dosya_adi ?: $d->dosya_yolu, PATHINFO_EXTENSION) ?: 'pdf';
                        $ad = Str::slug(($d->kategori ?: 'arsiv').'-'.($d->baslik ?: pathinfo((string) $d->dosya_adi, PATHINFO_FILENAME)).'-'.$d->id).'.'.$uzanti;
                        $ekler['arsiv/'.$ad] = (string) \Illuminate\Support\Facades\Storage::disk('public')->get($d->dosya_yolu);
                    }
                }
            }
        }
        // Resmi İşveren Tebliğleri (DISPUTED dahil — sağlık tebliğleri KVKK gereği hariç)
        if (\Illuminate\Support\Facades\Schema::hasTable('tebligler')) {
            $tebligler = \App\Models\Teblig::query()
                ->where('company_id', $firma->id)
                ->whereIn('status', ['SENT', 'VIEWED', 'ACKNOWLEDGED', 'DISPUTED'])
                ->where('category', '!=', 'SAGLIK_UYARI')
                ->latest('id')
                ->limit(25)
                ->get();

            foreach ($tebligler as $teblig) {
                $arsivYol = TebligBelgesiUretici::arsivYolu($teblig);
                $icerik = $teblig->status === 'ACKNOWLEDGED' && \Illuminate\Support\Facades\Storage::disk('local')->exists($arsivYol)
                    ? (string) \Illuminate\Support\Facades\Storage::disk('local')->get($arsivYol)
                    : TebligBelgesiUretici::pdfIcerigi($teblig);
                $ekler['tebligler/'.Str::slug($teblig->teblig_no ?: 'teblig-'.$teblig->id).'.pdf'] = $icerik;
            }
        }

        return $ekler;
    }

    private static function streamToString(StreamedResponse $yanit): string
    {
        ob_start();
        $yanit->sendContent();

        return (string) ob_get_clean();
    }

    /**
     * Seçilen kayıtlı evrakların PDF içerikleri (FirmaEvrakPaketi de kullanır).
     *
     * @return array<string, string> dosya adı => PDF
     */
    public static function icerikler(Firma $firma, array $secilenAnahtarlar, ?\App\Models\User $isteyen = null): array
    {
        $secilenler = static::elleSecilebilirSatirlar($firma, $isteyen)
            ->filter(fn (array $s) => in_array(static::anahtar($s), $secilenAnahtarlar, true));

        $cikti = [];
        $kullanilanAdlar = [];

        foreach ($secilenler as $s) {
            $kaynak = $s['kaynak'];
            $uretici = $kaynak['uretici'];
            $metod = $kaynak['pdf_metod'];

            // RaporKayitlari::hepsi() firma'yı yalnız id/unvan ile (liste görünümü
            // için) eager-load eder — PDF üreticiler firmanın TÜM alanlarına
            // (tehlike_sinifi vb.) ihtiyaç duyar, bu yüzden burada tazelenir.
            $s['kayit']->load('firma');

            // 200+ maddeli büyük risk raporlarında senkron timeout'u önlemek için disk önbelleğini kullan;
            // hastane şablonlu raporlarda her zaman HastaneRiskPdfUretici çalıştır.
            if ($s['kayit'] instanceof \App\Models\RiskDegerlendirmesi) {
                $rd = $s['kayit'];
                if ($rd->hastaneMi()) {
                    $icerik = static::streamToString(HastaneRiskPdfUretici::pdf($rd));
                } elseif ($rd->pdfHazirMi()) {
                    $icerik = (string) \Illuminate\Support\Facades\Storage::disk('local')->get($rd->pdfDosyasi());
                } else {
                    $icerik = static::streamToString($uretici::{$metod}($rd));
                }
            } else {
                /** @var StreamedResponse $yanit */
                $yanit = $uretici::{$metod}($s['kayit']);

                ob_start();
                $yanit->sendContent();
                $icerik = ob_get_clean();
            }

            $temelAd = Str::slug($s['tip'].'-'.$s['tarih']->format('Y-m-d-His'));
            $ad = $temelAd.'.pdf';
            $sira = 1;
            while (in_array($ad, $kullanilanAdlar, true)) {
                $ad = $temelAd.'-'.(++$sira).'.pdf';
            }
            $kullanilanAdlar[] = $ad;

            $cikti[$ad] = $icerik;
        }

        return $cikti;
    }

    /** @return Collection<int, array> */
    private static function firmaSatirlari(Firma $firma, ?\App\Models\User $isteyen = null, bool $yalnizYururluktekiRisk = true): Collection
    {
        // [H2] Doğrudan firma_id bazlı limitsiz sorgu — 100+ kayıtlı portföylerde belge kaybını önler.
        $satirlar = collect(RaporKayitlari::firmaIcin($firma, $yalnizYururluktekiRisk));

        // [G2] KVKK m.6 & 6331 m.15/5 (varsayılan-reddet):
        // İşveren (IsyeriHesabi), çalışan (Calisan) ve hekim/DSP olmayan kullanıcılar tıbbi belgelere erişemez.
        if (! self::tibbiVeriYetkiliMi($isteyen)) {
            $satirlar = $satirlar->reject(fn (array $s) => in_array(get_class($s['kayit']), self::SAGLIK_SINIFLARI, true));
        }

        return $satirlar;
    }

    /**
     * Uzmanın elle seçip indirdiği evraklar: taslak risk değerlendirmesi dahil, arşivlenen hariç.
     * İşveren listesi, tek PDF ve teftiş/denetim yolları bunu kullanmaz; onlar yalnız yürürlüktekini görür.
     */
    private static function elleSecilebilirSatirlar(Firma $firma, ?\App\Models\User $isteyen = null): Collection
    {
        return static::firmaSatirlari($firma, $isteyen, yalnizYururluktekiRisk: false)
            ->reject(fn (array $s) => $s['kayit'] instanceof \App\Models\RiskDegerlendirmesi && $s['kayit']->durum === 'arsiv');
    }

    private static function yururluktekiRiskMi(\App\Models\RiskDegerlendirmesi $rd): bool
    {
        return $rd->durum !== 'arsiv' && ($rd->durum === 'yayinlandi' || $rd->kilitliMi());
    }

    public static function tibbiVeriYetkiliMi(?\App\Models\User $isteyen = null): bool
    {
        if ($isteyen instanceof \App\Models\User) {
            return $isteyen->tibbiVeriGorebilirMi();
        }

        if (auth('isyeri')->check() || auth('calisan')->check()) {
            return false;
        }

        $webUser = auth('web')->user();
        if ($webUser instanceof \App\Models\User) {
            return $webUser->tibbiVeriGorebilirMi();
        }

        // Oturumsuz / queue worker bağlamında KVKK m.6 gereği varsayılan-reddet.
        return false;
    }

    private static function anahtar(array $satir): string
    {
        return get_class($satir['kayit']).':'.$satir['kayit']->id;
    }
}
