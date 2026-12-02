<?php

namespace App\Support;

use App\Models\Firma;
use App\Models\IsKazasiRaporu;
use App\Models\MeslekHastaligiBildirimi;
use App\Models\OlayKaydi;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\SimpleType\Jc;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Resmî Bildirim & Defter Üreticisi (ÇSGB / İŞKUR / Kolluk / Yetkili Hastane / Ramak Kala):
 * 1) 6331 m.8/2 Hayati Tehlike İŞKUR / ÇSGB Bildirim Üst Yazısı (PDF & Word)
 * 2) 5510 m.13 & 6331 m.14 Ağır/Ölümlü İş Kazası Kolluk Kuvvetleri (Polis/Jandarma) Bildirim Tutanağı (PDF)
 * 3) Meslek Hastalığı Yetkili Hastaneye Sevk Yazısı & Maruziyet Özeti (PDF)
 * 4) Yıllık Onaylı Ramak Kala Kayıt Defteri (PDF)
 * 5) Asbest İş Planı / İŞKUR Bildirimi (40 Yıl Saklama) & Biyolojik Etkenler Grup 3-4 Listesi (PDF)
 */
class ResmiBildirimUretici
{
    public static function hayatiTehlikeIskurPdf(Firma $firma, ?string $tespitOzeti = null, ?string $defterTarihi = null): StreamedResponse
    {
        $firma->loadMissing(['igu', 'isyeriHekimi']);

        $pdf = Pdf::loadView('pdf.resmi-bildirim-belge', [
            'tur' => 'iskur_hayati_tehlike',
            'baslik' => '6331 SAYILI KANUN m.8/2 — HAYATİ TEHLİKE BAKANLIK / İŞKUR BİLDİRİM ÜST YAZISI',
            'altBaslik' => 'T.C. Çalışma ve Sosyal Güvenlik Bakanlığı / Çalışma ve İş Kurumu İl Müdürlüğü\'ne',
            'firma' => $firma,
            'tarih' => now()->format('d.m.Y'),
            'veri' => [
                'tespit_ozeti' => $tespitOzeti ?: 'Onaylı Deftere işlenen ve işverene yazılı olarak bildirilen hayati tehlike arz eden hususların verilen makul süre içinde giderilmediği tespit edilmiştir.',
                'defter_tarihi' => $defterTarihi ?: now()->format('d.m.Y'),
            ],
        ])->setPaper('a4', 'portrait');

        return response()->streamDownload(fn () => print ($pdf->output()), '6331-m8-2-iskur-bildirimi-'.Str::slug($firma->unvan ?: 'firma').'.pdf');
    }

    public static function hayatiTehlikeIskurWord(Firma $firma, ?string $tespitOzeti = null): StreamedResponse
    {
        $firma->loadMissing(['igu', 'isyeriHekimi']);
        $phpWord = new PhpWord;
        $phpWord->setDefaultFontName('DejaVu Sans');
        $phpWord->setDefaultFontSize(10);

        $sec = $phpWord->addSection(['marginTop' => 900, 'marginBottom' => 900, 'marginLeft' => 1000, 'marginRight' => 1000]);
        $sec->addText('T.C. ÇALIŞMA VE SOSYAL GÜVENLİK BAKANLIĞI', ['bold' => true, 'size' => 12], ['alignment' => Jc::CENTER]);
        $sec->addText('ÇALIŞMA VE İŞ KURUMU İL MÜDÜRLÜĞÜ\'NE', ['bold' => true, 'size' => 11], ['alignment' => Jc::CENTER, 'spaceAfter' => 240]);
        $sec->addText('Tarih: '.now()->format('d.m.Y'), [], ['alignment' => Jc::END]);
        $sec->addText('Konu: 6331 Sayılı Kanun m.8/2 Gereği Hayati Tehlike Bildirimi', ['bold' => true], ['spaceBefore' => 120, 'spaceAfter' => 160]);
        $sec->addText("İşyeri Unvanı: {$firma->unvan}\nSGK Sicil No: ".($firma->sgk_sicil_no ?: '—')."\nAdres: ".($firma->adres ?: '—'), [], ['spaceAfter' => 160]);
        $sec->addText('6331 sayılı İş Sağlığı ve Güvenliği Kanunu\'nun 8 inci maddesinin 2 nci fıkrası uyarınca, yukarıda bilgileri yer alan işyerinde çalışanların hayatını tehlikeye sokan hususlar Onaylı Deftere yazılmak suretiyle işverene tebliğ edilmiş, ancak verilen makul süre içerisinde gerekli önlemlerin alınmadığı tespit edilmiştir. İşbu durum gereği yapılmak üzere bilgilerinize arz olunur.', [], ['spaceAfter' => 140]);
        $sec->addText('Tespit Özeti: '.($tespitOzeti ?: 'Onaylı defter nüshası ektedir.'), ['italic' => true], ['spaceAfter' => 260]);
        $sec->addText("Bildirimde Bulunan İSG Profesyoneli\n".($firma->igu?->ad_soyad ?: ($firma->isyeriHekimi?->ad_soyad ?: 'Ad Soyad / Belge No'))."\nİmza / Kaşe", ['bold' => true], ['alignment' => Jc::END]);

        $tmp = tempnam(sys_get_temp_dir(), 'iskur').'.docx';
        IOFactory::createWriter($phpWord, 'Word2007')->save($tmp);

        return response()->streamDownload(function () use ($tmp) {
            echo file_get_contents($tmp);
            @unlink($tmp);
        }, '6331-m8-2-iskur-bildirimi-'.Str::slug($firma->unvan ?: 'firma').'.docx');
    }

    public static function kollukBildirimPdf(IsKazasiRaporu $kaza): StreamedResponse
    {
        $kaza->loadMissing('firma.igu');
        $firma = $kaza->firma;

        $pdf = Pdf::loadView('pdf.resmi-bildirim-belge', [
            'tur' => 'kolluk_bildirimi',
            'baslik' => 'İŞ KAZASI KOLLUK KUVVETLERİNE (POLİS / JANDARMA) DERHAL BİLDİRİM TUTANAĞI',
            'altBaslik' => '5510 s.K. m.13 & 6331 s.K. m.14 Uyarınca Ağır / Ölümlü İş Kazası Bildirimi',
            'firma' => $firma,
            'tarih' => now()->format('d.m.Y H:i'),
            'veri' => ['kaza' => $kaza],
        ])->setPaper('a4', 'portrait');

        return response()->streamDownload(fn () => print ($pdf->output()), 'kolluk-bildirim-tutanagi-'.$kaza->id.'.pdf');
    }

    public static function meslekHastaligiSevkPdf(MeslekHastaligiBildirimi $bildirim): StreamedResponse
    {
        $bildirim->loadMissing('firma.isyeriHekimi');
        $firma = $bildirim->firma;

        $pdf = Pdf::loadView('pdf.resmi-bildirim-belge', [
            'tur' => 'meslek_hastaligi_sevk',
            'baslik' => 'MESLEK HASTALIĞI ŞÜPHESİ — YETKİLİ HASTANEYE SEVK VE MARUZİYET BİLGİ FORMU',
            'altBaslik' => '6331 s.K. m.14/4 · İşyeri Hekimi Ön Tanı, Maruziyet Öyküsü ve Kök Neden Özeti',
            'firma' => $firma,
            'tarih' => now()->format('d.m.Y'),
            'veri' => ['bildirim' => $bildirim],
        ])->setPaper('a4', 'portrait');

        return response()->streamDownload(fn () => print ($pdf->output()), 'meslek-hastaligi-sevk-'.$bildirim->id.'.pdf');
    }

    public static function ramakKalaDefteriPdf(Firma $firma): StreamedResponse
    {
        $firma->loadMissing(['igu', 'isyeriHekimi']);
        $kayitlar = OlayKaydi::where('firma_id', $firma->id)
            ->orderByDesc('olay_tarihi')
            ->get();

        $pdf = Pdf::loadView('pdf.resmi-bildirim-belge', [
            'tur' => 'ramak_kala_defteri',
            'baslik' => 'YILLIK RAMAK KALA VE İŞYERİ OLAY KAYIT DEFTERİ',
            'altBaslik' => '6331 Sayılı Kanun m.14/1-b Uyarınca Onaylı Kayıt Defteri',
            'firma' => $firma,
            'tarih' => now()->format('d.m.Y'),
            'veri' => ['kayitlar' => $kayitlar],
        ])->setPaper('a4', 'landscape');

        return response()->streamDownload(fn () => print ($pdf->output()), 'ramak-kala-kayit-defteri-'.Str::slug($firma->unvan ?: 'firma').'.pdf');
    }

    public static function ozelYonetmelikFormuPdf(Firma $firma, string $tur = 'asbest'): StreamedResponse
    {
        $firma->loadMissing(['igu', 'isyeriHekimi']);
        $asbestMi = $tur === 'asbest';

        $pdf = Pdf::loadView('pdf.resmi-bildirim-belge', [
            'tur' => $asbestMi ? 'asbest_bildirim' : 'biyolojik_liste',
            'baslik' => $asbestMi
                ? 'ASBEST SÖKÜM / YIKIM İŞ PLANI VE İŞKUR ÖN BİLDİRİM FORMU (40 YIL SAKLAMA)'
                : 'BİYOLOJİK ETKENLER (GRUP 3–4) MARUZ KALAN ÇALIŞAN LİSTESİ (15 / 40 YIL SAKLAMA)',
            'altBaslik' => $asbestMi
                ? 'Asbestle Çalışmalarda Sağlık ve Güvenlik Önlemleri Hk. Yön. (RG 25.01.2013 - 28539) · 0,1 lif/cm³ Sınır Değer'
                : 'Biyolojik Etkenlere Maruziyet Risklerinin Önlenmesi Hk. Yön. (RG 15.06.2013 - 28678) m.13 & m.15',
            'firma' => $firma,
            'tarih' => now()->format('d.m.Y'),
            'veri' => [
                'calisanlar' => $firma->calisanlar()->where('aktif', true)->orderBy('ad_soyad')->get(),
                'saklama_etiket' => YasalSaklama::etiket(now(), true),
            ],
        ])->setPaper('a4', 'portrait');

        $ad = ($asbestMi ? 'asbest-is-plani-iskur-' : 'biyolojik-etken-maruziyet-listesi-').Str::slug($firma->unvan ?: 'firma').'.pdf';

        return response()->streamDownload(fn () => print ($pdf->output()), $ad);
    }
}
