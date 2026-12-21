<?php

namespace App\Support;

use App\Filament\Pages;
use App\Filament\Resources\Firmas\FirmaResource;
use App\Models\CalisanTemsilcisiSecimi;
use App\Models\Firma;
use App\Models\MadenSgDokumani;
use App\Models\SaglikGuvenlikPlani;
use App\Models\SivilSavunmaPlani;

/**
 * Tek firma için 14 Kalem Canlı Mevzuat Yükümlülükleri Motoru,
 * 6 Adımlı İlk Kurulum Rehberi, 5'li KPI ve 18 Kartlık Çalışma Durumu hesaplayıcısı.
 *
 * Tüm eşikler 6331 s.K., İGU Yön., İşyeri Hekimi Yön., Acil Durumlar Yön. (31615 RG),
 * İlkyardım Yön., Eğitim Yön. ve İSG Kurulları Yön. hükümlerine göre hesaplanır.
 */
final class MevzuatYukumlulukMotoru
{
    public static function dkMetin(int $dk): string
    {
        if ($dk <= 0) {
            return '0 dk';
        }

        $sa = intdiv($dk, 60);
        $kalan = $dk % 60;

        if ($sa === 0) {
            return "{$kalan} dk";
        }

        return $kalan > 0 ? "{$sa} sa {$kalan} dk" : "{$sa} sa";
    }

    /** @return array<string, mixed> */
    public static function hesapla(Firma $firma): array
    {
        $firma->loadMissing(['igu', 'isyeriHekimi', 'dsp', 'acilDurumPlani', 'acilDurumKrokisi', 'calisanTemsilcisiSecimi', 'saglikGozetimi', 'periyodikKontrol', 'ortamOlcumu']);

        $aktifCalisan = $firma->calisanlar()->where('aktif', true)->count();
        $calisan = $aktifCalisan > 0 ? $aktifCalisan : (int) $firma->calisan_sayisi;
        $sinif = $firma->tehlike_sinifi ?: 'az_tehlikeli';
        $sinifEtiket = $firma->tehlikeSinifiEtiketi();

        $nace = preg_replace('/\D/', '', (string) ($firma->nace_kodu ?? '')) ?? '';
        $faaliyet = mb_strtolower((string) ($firma->nace_aciklama ?? ''), 'UTF-8');
        $madenMi = preg_match('/^(05|06|07|08|09)/', $nace) === 1 || str_contains($faaliyet, 'maden') || str_contains($faaliyet, 'ocak');
        $insaatMi = preg_match('/^(41|42|43)/', $nace) === 1 || str_contains($faaliyet, 'inşaat') || str_contains($faaliyet, 'yapı') || str_contains($faaliyet, 'şantiye');

        // 1) İGU / Hekim / DSP yasal süreleri
        $iguOran = match ($sinif) {
            'cok_tehlikeli' => 40,
            'tehlikeli' => 20,
            default => 10,
        };
        $hekimOran = match ($sinif) {
            'cok_tehlikeli' => 15,
            'tehlikeli' => 10,
            default => 5,
        };
        $iguDk = $calisan * $iguOran;
        $hekimDk = $calisan * $hekimOran;

        $tamSureliHekim = (bool) ($firma->tam_sureli_hekim ?? false);
        $dspZorunlu = $sinif === 'cok_tehlikeli' && $calisan >= 10 && ! $tamSureliHekim;
        $dspOran = match (true) {
            ! $dspZorunlu => 0,
            $calisan >= 250 => 20,
            $calisan >= 50 => 15,
            default => 10,
        };
        $dspDk = $calisan * $dspOran;

        $iguSinif = match ($sinif) {
            'cok_tehlikeli' => 'A sınıfı (veya geçiş dönemi yetkili)',
            'tehlikeli' => 'en az B sınıfı',
            default => 'en az C sınıfı',
        };

        // 2) Acil durum destek elemanı & ilkyardımcı
        $acilEkipler = AcilEkipDurumu::ekipler($firma);
        $destekOran = match ($sinif) {
            'cok_tehlikeli' => 30,
            'tehlikeli' => 40,
            default => 50,
        };
        $destekZorunlu = ($calisan > 0 && $calisan < 10)
            ? 1
            : max(1, (int) ceil(max(1, $calisan) / $destekOran)) * 3;
        $destekAtanan = $acilEkipler
            ->whereIn('tur', ['sondurme', 'kurtarma', 'koruma'])
            ->sum(fn ($e) => $e->uyeler->where('uyelik', '!=', 'yedek')->count());

        $ilkyardimKnt = AcilEkipDurumu::ilkyardimciKontenjani($firma, $acilEkipler);

        // 3) Çalışan temsilcisi & İSG kurulu
        $temsilciZorunlu = $calisan >= 2 ? CalisanTemsilcisiSecimi::zorunluTemsilciSayisi($calisan) : 0;
        $secim = $firma->calisanTemsilcisiSecimi;
        $temsilciAtanan = $secim ? count($secim->secilenAdaylar()) : 0;
        if ($temsilciAtanan === 0) {
            $temsilciAtanan = $firma->atamaYazilari()->where('rol_anahtari', 'calisan_temsilcisi')->count() > 0 ? 1 : 0;
        }
        // 6331 m.22/2 & Kurul Yön. m.4/2: 6 aydan uzun süren alt işveren çalışanları da ≥50 kurul hesabına dahil edilir
        $aktifListeCalisan = $firma->calisanlar()->where('aktif', true)->count();
        $uzunSureliAltIsverenCalisan = \Illuminate\Support\Facades\Schema::hasTable('taseronlar')
            ? $firma->taseronlar()
                ->where('aktif', true)
                ->where('tur', 'alt_isveren')
                ->withCount(['calisanlar as aktif_calisan_sayisi' => fn ($q) => $q->where('aktif', true)])
                ->get(['id', 'sozlesme_baslangic', 'sozlesme_bitis'])
                ->filter(function ($t): bool {
                    if (! $t->sozlesme_baslangic || ! $t->sozlesme_bitis) {
                        return false;
                    }

                    return $t->sozlesme_baslangic->diffInDays($t->sozlesme_bitis, false) > 180;
                })
                ->sum(fn ($t) => max(0, (int) ($t->aktif_calisan_sayisi ?? 0)))
            : 0;
        $toplamKurulCalisan = max($calisan, $aktifListeCalisan) + $uzunSureliAltIsverenCalisan;
        $kurulZorunlu = $toplamKurulCalisan >= 50;
        $kurulToplantisiSayisi = $firma->kurulToplantilari()->count();

        // 4) Temel sayılar
        $rdSayisi = $firma->riskDegerlendirmeleri()->count();
        $egitimSayisi = $firma->egitimKatilimlari()->count();
        $isbasiSayisi = $firma->isbasiEgitimTutanaklari()->count();
        $ekipmanSayisi = $firma->isEkipmanlari()->count();
        $kimyasalSayisi = $firma->kimyasalUrunler()->count();
        $pkdSayisi = $firma->pkdKayitlari()->count();
        $adepVar = $firma->acilDurumPlani !== null;
        $krokiVar = $firma->acilDurumKrokisi !== null;
        $tatbikatSayisi = $firma->tatbikatTutanaklari()->count();
        $tatbikatBuYil = $firma->tatbikatTutanaklari()->whereYear('tatbikat_tarihi', now()->year)->count();
        $yillikPlanSayisi = $firma->yillikPlanlar()->count();
        $dofSayisi = $firma->dofRaporlari()->count();
        $acikBulgu = $firma->sahaBulgulari()->where('durum', '!=', 'kapandi')->count();
        $kazaSayisi = $firma->isKazasiRaporlari()->count();
        $olaySayisi = $firma->olayKayitlari()->count();
        $ptwSayisi = $firma->isIzinFormlari()->count();
        $taseronSayisi = $firma->taseronlar()->count();
        $kkdSayisi = $firma->kkdZimmetleri()->count();
        $atamaSayisi = $firma->atamaYazilari()->count();
        $muayeneSayisi = $firma->muayeneFormlari()->count();
        $saglikSatir = count($firma->saglikGozetimi?->satirlar ?? []);
        $sgpSayisi = \Illuminate\Support\Facades\Schema::hasTable('saglik_guvenlik_planlari')
            ? SaglikGuvenlikPlani::where('firma_id', $firma->id)->count()
            : 0;
        $sspSayisi = \Illuminate\Support\Facades\Schema::hasTable('sivil_savunma_planlari')
            ? SivilSavunmaPlani::where('firma_id', $firma->id)->count()
            : 0;
        $madenSgdSayisi = \Illuminate\Support\Facades\Schema::hasTable('maden_sg_dokumanlari')
            ? MadenSgDokumani::where('firma_id', $firma->id)->count()
            : 0;

        // Aylık ziyaret / saha denetimi özeti (gerçek sütun: saha_denetimleri.denetim_tarihi + ziyaret_programlari.ziyaretler JSON)
        $buAyDenetim = $firma->sahaDenetimleri()
            ->whereYear('denetim_tarihi', now()->year)
            ->whereMonth('denetim_tarihi', now()->month)
            ->count();

        $buAyZiyaret = 0;
        $buAyZiyaretDk = 0;
        $yilProgrami = $firma->ziyaretProgramlari()->where('yil', now()->year)->first();
        if ($yilProgrami && is_array($yilProgrami->ziyaretler)) {
            $ayGirdileri = \App\Models\ZiyaretProgrami::ayGirdileri($yilProgrami->ziyaretler[now()->month - 1] ?? null);
            foreach ($ayGirdileri as $g) {
                if (($g['durum'] ?? '') === 'tamamlandi') {
                    $buAyZiyaret++;
                    $saat = (float) str_replace(',', '.', (string) ($g['sure_saat'] ?? 0));
                    if ($saat > 0) {
                        $buAyZiyaretDk += (int) round($saat * 60);
                    }
                }
            }
        }
        if (\Illuminate\Support\Facades\Schema::hasTable('saha_ziyaret_kanitlari')) {
            $kanitSorgu = \Illuminate\Support\Facades\DB::table('saha_ziyaret_kanitlari')
                ->where('firma_id', $firma->id)
                ->whereYear('ziyaret_tarihi', now()->year)
                ->whereMonth('ziyaret_tarihi', now()->month);
            $buAyZiyaret += (int) (clone $kanitSorgu)->count();
            $buAyZiyaretDk += (int) $kanitSorgu->sum('sure_dk');
        }
        $buAyToplamZiyaret = $buAyDenetim + $buAyZiyaret;

        // Periyot metinleri
        $egitimSaat = match ($sinif) {
            'cok_tehlikeli' => 'İlk ≥ 16 ders saati (yıllık tekrar ≥ 8 sa)',
            'tehlikeli' => 'İlk ≥ 12 ders saati (2 yılda bir ≥ 8 sa)',
            default => 'İlk ≥ 8 ders saati (3 yılda bir ≥ 8 sa)',
        };
        $muayenePeriyot = match ($sinif) {
            'cok_tehlikeli' => 'Yılda 1 (18 yaş altı ve gebe: 6 ayda 1)',
            'tehlikeli' => 'En geç 3 yılda 1 (özel grup: 6 ayda 1)',
            default => 'En geç 5 yılda 1 (özel grup: 6 ayda 1)',
        };
        $adepPeriyot = match ($sinif) {
            'cok_tehlikeli' => 'En geç 2 yılda bir',
            'tehlikeli' => 'En geç 4 yılda bir',
            default => 'En geç 6 yılda bir',
        };
        $tatbikatPeriyot = $madenMi ? 'En geç 6 ayda 1 (maden)' : 'En geç 12 ayda bir (Ek-2 form)';
        $kurulPeriyot = match ($sinif) {
            'cok_tehlikeli' => 'Ayda en az 1 toplantı',
            'tehlikeli' => 'En geç 2 ayda 1 toplantı',
            default => 'En geç 3 ayda 1 toplantı',
        };

        $fid = ['firma' => $firma->id];

        // 14 Kalem Mevzuat Yükümlülükleri
        $yukumlulukler = [
            [
                'no' => 1,
                'baslik' => 'İş güvenliği uzmanı',
                'gereklilik' => 'Ayda en az '.static::dkMetin($iguDk)." ({$iguOran} dk/çalışan); {$iguSinif}",
                'durum_metin' => $firma->igu ? 'Atanmış: '.$firma->igu->ad_soyad : 'Atanmamış',
                'durum' => $firma->igu ? 'tam' : 'eksik',
                'dayanak' => 'İGU Yön. m.12, m.7/2, m.7/4',
                'url' => FirmaResource::getUrl('edit', ['record' => $firma]),
            ],
            [
                'no' => 2,
                'baslik' => 'İşyeri hekimi',
                'gereklilik' => 'Ayda en az '.static::dkMetin($hekimDk)." ({$hekimOran} dk/çalışan)",
                'durum_metin' => $firma->isyeriHekimi ? 'Atanmış: '.$firma->isyeriHekimi->ad_soyad : 'Atanmamış',
                'durum' => $firma->isyeriHekimi ? 'tam' : 'eksik',
                'dayanak' => 'İşyeri Hekimi Yön. m.12',
                'url' => FirmaResource::getUrl('edit', ['record' => $firma]),
            ],
            [
                'no' => 3,
                'baslik' => 'Diğer sağlık personeli (DSP)',
                'gereklilik' => $dspZorunlu ? 'Ayda en az '.static::dkMetin($dspDk)." ({$dspOran} dk/çalışan)" : 'Aranmaz (Çok Tehlikeli 10+ çalışanda zorunlu)',
                'durum_metin' => ! $dspZorunlu ? 'Zorunlu değil' : ($firma->dsp ? 'Atanmış: '.$firma->dsp->ad_soyad : 'Atanmamış'),
                'durum' => ! $dspZorunlu ? 'muaf' : ($firma->dsp ? 'tam' : 'eksik'),
                'dayanak' => 'İSG Hizmetleri Yön. m.5; İYH Yön. m.19',
                'url' => FirmaResource::getUrl('edit', ['record' => $firma]),
            ],
            [
                'no' => 4,
                'baslik' => 'Acil durum destek elemanı',
                'gereklilik' => $calisan > 0 && $calisan < 10
                    ? 'Üç ekibin tamamı için en az 1 kişi (10 altı işyeri)'
                    : "Söndürme / Kurtarma / Koruma — her {$destekOran} çalışana 1 (toplam {$destekZorunlu})",
                'durum_metin' => "Atanmış: {$destekAtanan}/{$destekZorunlu}",
                'durum' => $destekAtanan >= $destekZorunlu ? 'tam' : 'eksik',
                'dayanak' => 'Acil Durumlar Yön. m.11/1, m.11/4',
                'url' => Pages\AcilDurumEkipleri::getUrl($fid),
            ],
            [
                'no' => 5,
                'baslik' => 'İlkyardımcı',
                'gereklilik' => "En az {$ilkyardimKnt['zorunlu']} ilkyardımcı (her {$ilkyardimKnt['oran']} çalışana 1); belge 3 yıl geçerli",
                'durum_metin' => "Geçerli: {$ilkyardimKnt['gecerli_belgeli']}/{$ilkyardimKnt['zorunlu']} (Atanan: {$ilkyardimKnt['mevcut_asil']})",
                'durum' => $ilkyardimKnt['uygun'] ? 'tam' : 'eksik',
                'dayanak' => 'İlkyardım Yön. m.19/1, m.23/1-a',
                'url' => Pages\AcilDurumEkipleri::getUrl($fid),
            ],
            [
                'no' => 6,
                'baslik' => 'Temel İSG eğitimi',
                'gereklilik' => $egitimSaat,
                'durum_metin' => $egitimSayisi > 0 ? "{$egitimSayisi} eğitim tutanağı kayıtlı" : 'Kayıt yok',
                'durum' => $egitimSayisi > 0 ? 'tam' : 'eksik',
                'dayanak' => '6331 m.17; Eğitim Yön. m.13, m.14',
                'url' => Pages\EgitimKatilim::getUrl($fid),
            ],
            [
                'no' => 7,
                'baslik' => 'Periyodik sağlık muayenesi',
                'gereklilik' => $muayenePeriyot,
                'durum_metin' => ($muayeneSayisi + $saglikSatir) > 0 ? "{$muayeneSayisi} EK-2 · {$saglikSatir} takip satırı" : 'Kayıt yok',
                'durum' => ($muayeneSayisi + $saglikSatir) > 0 ? 'tam' : 'eksik',
                'dayanak' => '6331 m.15/1-b, m.15/2; İYH Yön. m.9/2-c-3',
                'url' => Pages\SaglikGozetimi::getUrl($fid),
            ],
            [
                'no' => 8,
                'baslik' => 'İşe başlama (oryantasyon) eğitimi',
                'gereklilik' => 'Fiilen çalışmaya başlamadan önce en az 2 saat',
                'durum_metin' => $isbasiSayisi > 0 ? "{$isbasiSayisi} işbaşı tutanağı" : 'Kayıt yok',
                'durum' => $isbasiSayisi > 0 ? 'tam' : 'bilgi',
                'dayanak' => 'Eğitim Yön. m.7/5',
                'url' => Pages\IsbasiEgitim::getUrl($fid),
            ],
            [
                'no' => 9,
                'baslik' => 'Çalışan temsilcisi',
                'gereklilik' => $temsilciZorunlu > 0 ? "En az {$temsilciZorunlu} kişi (5 yıl görev süresi)" : '2+ çalışanda zorunlu',
                'durum_metin' => $temsilciZorunlu === 0 ? 'Zorunlu değil' : "Atanmış: {$temsilciAtanan}/{$temsilciZorunlu}",
                'durum' => $temsilciZorunlu === 0 ? 'muaf' : ($temsilciAtanan >= $temsilciZorunlu ? 'tam' : 'eksik'),
                'dayanak' => '6331 m.20/1; Çalışan Temsilcisi Tebliği',
                'url' => Pages\CalisanTemsilcisiSecimi::getUrl($fid),
            ],
            [
                'no' => 10,
                'baslik' => 'İSG Kurulu',
                'gereklilik' => $kurulZorunlu ? "Zorunlu (50+ çalışan) — {$kurulPeriyot}" : 'Zorunlu değil (50 çalışanın altında)',
                'durum_metin' => ! $kurulZorunlu ? 'Zorunlu değil' : ($kurulToplantisiSayisi > 0 ? "{$kurulToplantisiSayisi} toplantı kaydı" : 'Kurul toplantısı yok'),
                'durum' => ! $kurulZorunlu ? 'muaf' : ($kurulToplantisiSayisi > 0 ? 'tam' : 'eksik'),
                'dayanak' => '6331 m.22; İSG Kurulları Yön. m.4, m.9',
                'url' => Pages\KurulToplantisi::getUrl($fid),
            ],
            [
                'no' => 11,
                'baslik' => 'Acil durum planı yenileme',
                'gereklilik' => $adepPeriyot,
                'durum_metin' => $adepVar ? 'Plan kayıtlı' : 'Hazırlanmadı',
                'durum' => $adepVar ? 'tam' : 'eksik',
                'dayanak' => '6331 m.11; Acil Durumlar Yön. m.12, m.14/2',
                'url' => Pages\AcilDurumPlani::getUrl($fid),
            ],
            [
                'no' => 12,
                'baslik' => 'Acil durum tatbikatı',
                'gereklilik' => $tatbikatPeriyot,
                'durum_metin' => $tatbikatBuYil > 0 ? now()->year." yılında {$tatbikatBuYil} tatbikat" : ($tatbikatSayisi > 0 ? 'Bu yıl tatbikat yok' : 'Kayıt yok'),
                'durum' => $tatbikatBuYil > 0 ? 'tam' : 'eksik',
                'dayanak' => 'Acil Durumlar Yön. m.13/1-2; BYKHY m.129',
                'url' => Pages\TatbikatTutanagi::getUrl($fid),
            ],
            [
                'no' => 13,
                'baslik' => 'İş kazası ve meslek hastalığı bildirimi',
                'gereklilik' => 'SGK\'ya 3 iş günü içinde; kolluğa derhâl',
                'durum_metin' => ($kazaSayisi + $olaySayisi) > 0 ? "{$kazaSayisi} kaza · {$olaySayisi} olay kaydı" : 'Kaza / olay kaydı yok',
                'durum' => 'bilgi',
                'dayanak' => '6331 m.14/2-a; 5510 m.13/2-a',
                'url' => Pages\IsKazasiRaporu::getUrl($fid),
            ],
            [
                'no' => 14,
                'baslik' => 'Çalışma izin sistemi (PTW)',
                'gereklilik' => 'Yüksekte, sıcak, kapalı alan, kazı, LOTO veya PKD/SGD kapsamı işlerde yazılı izin',
                'durum_metin' => $ptwSayisi > 0 ? "{$ptwSayisi} çalışma izni" : 'Kayıt yok',
                'durum' => $ptwSayisi > 0 ? 'tam' : 'bilgi',
                'dayanak' => '6331 m.4/1-d; PKD Yön. Ek-2 m.1.2; Maden Yön. Ek-1 m.1.9',
                'url' => Pages\IsIzinFormu::getUrl($fid),
            ],
        ];

        // 6 Adımlı İlk Kurulum Rehberi
        $firmaTam = filled($firma->unvan) && filled($firma->tehlike_sinifi) && (filled($firma->sgk_sicil_no) || filled($firma->adres));
        $ilkAdimlar = [
            ['no' => 1, 'baslik' => 'Firma bilgileri', 'dayanak' => 'Künye, NACE, SGK, İGU/Hekim', 'tamam' => $firmaTam, 'url' => FirmaResource::getUrl('edit', ['record' => $firma])],
            ['no' => 2, 'baslik' => 'Çalışan listesi', 'dayanak' => "{$aktifCalisan} kayıtlı çalışan", 'tamam' => $aktifCalisan > 0, 'url' => Pages\FirmaCalisanlari::getUrl($fid)],
            ['no' => 3, 'baslik' => 'Risk değerlendirmesi', 'dayanak' => '6331 m.10', 'tamam' => $rdSayisi > 0, 'url' => Pages\RiskSihirbazi::getUrl($fid)],
            ['no' => 4, 'baslik' => 'Acil durum planı', 'dayanak' => '6331 m.11', 'tamam' => $adepVar, 'url' => Pages\AcilDurumPlani::getUrl($fid)],
            ['no' => 5, 'baslik' => 'Eğitim kayıtları', 'dayanak' => '6331 m.17', 'tamam' => $egitimSayisi > 0, 'url' => Pages\EgitimKatilim::getUrl($fid)],
            ['no' => 6, 'baslik' => 'Ekipman listesi', 'dayanak' => 'İş Ekipmanları Yön. Ek-III', 'tamam' => $ekipmanSayisi > 0, 'url' => Pages\FirmaEkipmanlari::getUrl($fid)],
        ];

        // 18 Kartlık "Çalışmaların Durumu" Panosu
        $calismalar = [
            [
                'baslik' => 'Risk Değerlendirmesi',
                'kategori' => 'Değerlendirme',
                'durum_etiket' => $rdSayisi > 0 ? "{$rdSayisi} değerlendirme" : 'Veri girilmemiş',
                'durum_renk' => $rdSayisi > 0 ? 'success' : 'warning',
                'ozet' => '5×5 Matris, Fine-Kinney, JSA, HAZOP (6331 m.10)',
                'url' => Pages\RiskSihirbazi::getUrl($fid),
            ],
            [
                'baslik' => $madenMi ? 'Maden SGD & ÖFK' : ($insaatMi ? 'Yapı İşleri SGP' : 'Yapı SGP / Maden SGD'),
                'kategori' => 'Sektörel Doküman',
                'durum_etiket' => ($sgpSayisi + $madenSgdSayisi) > 0 ? ($sgpSayisi + $madenSgdSayisi).' kayıt' : ($insaatMi || $madenMi ? 'Hazırlanmalı' : 'İsteğe bağlı'),
                'durum_renk' => ($sgpSayisi + $madenSgdSayisi) > 0 ? 'success' : (($insaatMi || $madenMi) ? 'warning' : 'gray'),
                'ozet' => $madenMi ? 'Maden SGD, 7 Yönerge & ÖFK Zimmet' : 'Yapı İşleri Sağlık & Güvenlik Planı (Ek-3)',
                'url' => $madenMi ? Pages\MadenIsg::getUrl($fid) : Pages\SaglikGuvenlikPlani::getUrl($fid),
            ],
            [
                'baslik' => 'Kimyasal Envanter',
                'kategori' => 'Değerlendirme',
                'durum_etiket' => $kimyasalSayisi > 0 ? "{$kimyasalSayisi} kimyasal" : 'Veri girilmemiş',
                'durum_renk' => $kimyasalSayisi > 0 ? 'success' : 'gray',
                'ozet' => 'GBF / SDS envanteri ve kimyasal risk değerlendirmesi',
                'url' => Pages\FirmaKimyasallari::getUrl($fid),
            ],
            [
                'baslik' => 'Patlamadan Korunma (PKD)',
                'kategori' => 'Değerlendirme',
                'durum_etiket' => $pkdSayisi > 0 ? "{$pkdSayisi} PKD kaydı" : 'Kayıt yok',
                'durum_renk' => $pkdSayisi > 0 ? 'success' : 'gray',
                'ozet' => 'ATEX / Zone sınıflandırma ve patlama riski',
                'url' => Pages\PkdSicili::getUrl($fid),
            ],
            [
                'baslik' => 'Yıllık Plan & Rapor',
                'kategori' => 'Planlama',
                'durum_etiket' => $yillikPlanSayisi > 0 ? "{$yillikPlanSayisi} plan/rapor" : 'Hazırlama dönemi',
                'durum_renk' => $yillikPlanSayisi > 0 ? 'success' : 'warning',
                'ozet' => 'Yıllık Çalışma Planı, Eğitim Planı & Değerlendirme',
                'url' => Pages\YillikPlan\YillikCalismaPlani::getUrl($fid),
            ],
            [
                'baslik' => 'Acil Durum Planı (ADEP)',
                'kategori' => 'Acil Durum',
                'durum_etiket' => $adepVar ? 'Hazır' : 'Veri girilmemiş',
                'durum_renk' => $adepVar ? 'success' : 'warning',
                'ozet' => 'Senaryolar, toplanma alanı ve ekipler (6331 m.11)',
                'url' => Pages\AcilDurumPlani::getUrl($fid),
            ],
            [
                'baslik' => 'Acil Durum Krokisi',
                'kategori' => 'Acil Durum',
                'durum_etiket' => $krokiVar ? 'Kroki mevcut' : 'Kayıt yok',
                'durum_renk' => $krokiVar ? 'success' : 'gray',
                'ozet' => 'Kaçış yolları, YSC, ilkyardım ve kesme noktaları',
                'url' => Pages\AcilDurumKrokisi::getUrl($fid),
            ],
            [
                'baslik' => 'Sivil Savunma Planı',
                'kategori' => 'Acil Durum',
                'durum_etiket' => $sspSayisi > 0 ? "{$sspSayisi} plan" : 'Kayıt yok',
                'durum_renk' => $sspSayisi > 0 ? 'success' : 'gray',
                'ozet' => '7126 s.K. — 7 yasal servis, sığınak, PDF & Word',
                'url' => Pages\SivilSavunmaPlani::getUrl($fid),
            ],
            [
                'baslik' => 'Tatbikat Kayıtları',
                'kategori' => 'Acil Durum',
                'durum_etiket' => $tatbikatBuYil > 0 ? now()->year.": {$tatbikatBuYil} tatbikat" : 'Kayıt yok',
                'durum_renk' => $tatbikatBuYil > 0 ? 'success' : 'warning',
                'ozet' => 'Yıllık yangın / tahliye tatbikat tutanağı (Ek-2)',
                'url' => Pages\TatbikatTutanagi::getUrl($fid),
            ],
            [
                'baslik' => 'Eğitim Kayıtları',
                'kategori' => 'Kayıt & Takip',
                'durum_etiket' => $egitimSayisi > 0 ? "{$egitimSayisi} tutanak" : 'Kayıt yok',
                'durum_renk' => $egitimSayisi > 0 ? 'success' : 'warning',
                'ozet' => 'Temel, işbaşı, yenileme, LMS ve 3\'lü saha paketi',
                'url' => Pages\EgitimKatilim::getUrl($fid),
            ],
            [
                'baslik' => 'Sağlık Gözetimi & EK-2',
                'kategori' => 'Kayıt & Takip',
                'durum_etiket' => ($muayeneSayisi + $saglikSatir) > 0 ? "{$muayeneSayisi} EK-2 · {$saglikSatir} tetkik" : 'Kayıt yok',
                'durum_renk' => ($muayeneSayisi + $saglikSatir) > 0 ? 'success' : 'warning',
                'ozet' => 'Periyodik tetkik, EK-2, revir ICD-10, ecza ve aşı',
                'url' => Pages\SaglikGozetimi::getUrl($fid),
            ],
            [
                'baslik' => 'İş Kazası / Ramak Kala',
                'kategori' => 'Kayıt & Takip',
                'durum_etiket' => ($kazaSayisi + $olaySayisi) > 0 ? "{$kazaSayisi} kaza · {$olaySayisi} olay" : 'Kayıt yok',
                'durum_renk' => $kazaSayisi > 0 ? 'danger' : 'gray',
                'ozet' => '5 Neden, 6M, SGK 3 iş günü üst yazısı & dönüş eğitimi',
                'url' => Pages\IsKazasiRaporu::getUrl($fid),
            ],
            [
                'baslik' => 'DÖF & Saha Bulguları',
                'kategori' => 'Kayıt & Takip',
                'durum_etiket' => $acikBulgu > 0 ? "{$acikBulgu} açık bulgu · {$dofSayisi} DÖF" : ($dofSayisi > 0 ? "{$dofSayisi} DÖF" : '0 açık'),
                'durum_renk' => $acikBulgu > 0 ? 'danger' : ($dofSayisi > 0 ? 'success' : 'gray'),
                'ozet' => 'Saha uygunsuzlukları, DÖF PDF/Word ve WhatsApp',
                'url' => Pages\DofOlustur::getUrl($fid),
            ],
            [
                'baslik' => 'Ekipman Periyodik Kontrol',
                'kategori' => 'Kayıt & Takip',
                'durum_etiket' => $ekipmanSayisi > 0 ? "{$ekipmanSayisi} ekipman" : 'Veri girilmemiş',
                'durum_renk' => $ekipmanSayisi > 0 ? 'success' : 'warning',
                'ozet' => 'EK-III kaldırma, basınçlı kap, elektrik/topraklama',
                'url' => Pages\PeriyodikKontrol::getUrl($fid),
            ],
            [
                'baslik' => 'İSG Kurulu',
                'kategori' => 'Kayıt & Takip',
                'durum_etiket' => ! $kurulZorunlu ? 'Zorunlu değil (<50)' : ($kurulToplantisiSayisi > 0 ? "{$kurulToplantisiSayisi} toplantı" : 'Toplantı yok'),
                'durum_renk' => ! $kurulZorunlu ? 'gray' : ($kurulToplantisiSayisi > 0 ? 'success' : 'warning'),
                'ozet' => 'Karar tutanağı, şerh, SHA-256 sürüm & kurul sınavı',
                'url' => Pages\KurulToplantisi::getUrl($fid),
            ],
            [
                'baslik' => 'Çalışma İzinleri (PTW)',
                'kategori' => 'Kayıt & Takip',
                'durum_etiket' => $ptwSayisi > 0 ? "{$ptwSayisi} izin" : '0 izin',
                'durum_renk' => $ptwSayisi > 0 ? 'info' : 'gray',
                'ozet' => 'Sıcak iş, yüksekte çalışma, kapalı alan, LOTO, kazı',
                'url' => Pages\IsIzinFormu::getUrl($fid),
            ],
            [
                'baslik' => 'Ortam Ölçümleri & KKD',
                'kategori' => 'Kayıt & Takip',
                'durum_etiket' => $kkdSayisi > 0 || $firma->ortamOlcumu ? "{$kkdSayisi} KKD zimmeti" : 'Kayıt yok',
                'durum_renk' => ($kkdSayisi > 0 || $firma->ortamOlcumu) ? 'success' : 'gray',
                'ozet' => 'Gürültü, toz, aydınlatma, termal konfor & KKD teslim',
                'url' => Pages\KkdTakip::getUrl($fid),
            ],
            [
                'baslik' => 'Görevlendirme & Alt İşveren',
                'kategori' => 'Kayıt & Takip',
                'durum_etiket' => "{$atamaSayisi} atama · {$taseronSayisi} alt işveren",
                'durum_renk' => $atamaSayisi > 0 ? 'success' : 'warning',
                'ozet' => 'Temsilci seçimi, destek ekipleri, 4 ekip sınavı & taşeron',
                'url' => Pages\AtamaYazilari::getUrl($fid),
            ],
        ];

        $toplamBelge = $rdSayisi + $egitimSayisi + $yillikPlanSayisi + ($adepVar ? 1 : 0) + ($krokiVar ? 1 : 0)
            + $tatbikatSayisi + $dofSayisi + $kurulToplantisiSayisi + $atamaSayisi + $sgpSayisi + $sspSayisi + $madenSgdSayisi + $pkdSayisi;
        $tamamlananYukumluluk = collect($yukumlulukler)->whereIn('durum', ['tam', 'muaf'])->count();

        return [
            'calisan' => $calisan,
            'aktif_calisan' => $aktifCalisan,
            'sinif' => $sinif,
            'sinif_etiket' => $sinifEtiket,
            'maden_mi' => $madenMi,
            'insaat_mi' => $insaatMi,
            'sureler' => [
                'igu_dk' => $iguDk,
                'igu_metin' => static::dkMetin($iguDk),
                'igu_oran' => $iguOran,
                'hekim_dk' => $hekimDk,
                'hekim_metin' => static::dkMetin($hekimDk),
                'hekim_oran' => $hekimOran,
                'dsp_dk' => $dspDk,
                'dsp_metin' => $dspZorunlu ? static::dkMetin($dspDk) : 'Aranmaz',
                'dsp_zorunlu' => $dspZorunlu,
                'bu_ay_ziyaret' => $buAyToplamZiyaret,
                'bu_ay_ziyaret_dk' => $buAyZiyaretDk,
            ],
            'kpi' => [
                'belge_sayisi' => $toplamBelge,
                'tamamlanan_yukumluluk' => $tamamlananYukumluluk,
                'toplam_yukumluluk' => count($yukumlulukler),
                'calisan_aktif' => $aktifCalisan,
                'calisan_bildirilen' => (int) $firma->calisan_sayisi,
                'ekipman' => $ekipmanSayisi,
                'kimyasal' => $kimyasalSayisi,
                'acik_bulgu' => $acikBulgu,
                'dof' => $dofSayisi,
                'kaza_olay' => $kazaSayisi + $olaySayisi,
            ],
            'ilk_adimlar' => $ilkAdimlar,
            'ilk_adim_tamam' => collect($ilkAdimlar)->where('tamam', true)->count(),
            'yukumlulukler' => $yukumlulukler,
            'calismalar' => $calismalar,
        ];
    }
}
