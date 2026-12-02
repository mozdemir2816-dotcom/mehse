<?php

namespace App\Support;

use App\Models\IsKazasiRaporu;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\SimpleType\Jc;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * İş Kazası Raporu PDF, İşe Dönüş Eğitimi Tutanağı (PDF) ve
 * SGK 3 İş Günü Resmî Bildirim Üst Yazısı (PDF / Word) üretimi.
 */
class IsKazasiRaporuUretici
{
    /** @param  bool  $imzali  false = imzasız (matbu): kaşe/imza görselleri basılmaz */
    public static function pdf(IsKazasiRaporu $r, bool $imzali = true): StreamedResponse
    {
        $r->loadMissing('firma');

        $pdf = Pdf::loadView('pdf.is-kazasi-raporu', [
            'imzali' => $imzali,
            'rapor' => $r,
            'firma' => $r->firma,
        ])->setPaper('a4');

        $ad = 'is-kazasi-raporu-'.Str::slug($r->firma?->unvan ?? 'firma').'.pdf';

        return response()->streamDownload(fn () => print ($pdf->output()), $ad);
    }

    /**
     * İş Kazası İnceleme ve Kök Neden Analiz Raporu — düzenlenebilir Word (.docx).
     */
    public static function word(IsKazasiRaporu $r): StreamedResponse
    {
        $r->loadMissing(['firma.igu', 'firma.isyeriHekimi']);
        $firma = $r->firma;

        $phpWord = new PhpWord;
        $phpWord->setDefaultFontName('Calibri');
        $phpWord->setDefaultFontSize(10);

        $section = $phpWord->addSection(['marginTop' => 800, 'marginBottom' => 800, 'marginLeft' => 900, 'marginRight' => 900]);
        $baslik = ['bold' => true, 'size' => 13.5, 'color' => '991B1B'];
        $bolum = ['bold' => true, 'size' => 10.5, 'color' => '991B1B'];
        $kalin = ['bold' => true];
        $tabloStil = ['borderSize' => 6, 'borderColor' => '999999', 'cellMargin' => 60];

        $section->addText('İŞ KAZASI İNCELEME VE KÖK NEDEN ANALİZ RAPORU', $baslik, ['alignment' => Jc::CENTER, 'spaceAfter' => 25]);
        $section->addText(
            ($firma?->unvan ?: 'İşyeri').'  ·  Belge No: '.($r->belge_no ?: 'IKR').'  ·  Durum: '.$r->durumEtiketi(),
            ['size' => 9, 'color' => '555555'],
            ['alignment' => Jc::CENTER, 'spaceAfter' => 120]
        );

        $section->addText('1. GENEL BİLGİLER VE KAZA ÖZETİ', $bolum, ['spaceAfter' => 50]);
        $kunye = $section->addTable($tabloStil);
        foreach ([
            ['İşyeri Unvanı / SGK Sicil', ($firma?->unvan ?: '—').' / '.($firma?->sgk_sicil_no ?: '—')],
            ['Kazazede Adı Soyadı / T.C.', ($r->kazazede_ad_soyad ?: '—').' / '.($r->kazazede_tc ?: '—')],
            ['Görevi / Kıdemi', ($r->kazazede_gorev ?: '—').' / '.($r->kazazede_kidem ?: '—')],
            ['Kaza Tarihi / Saati / Yeri', ($r->kaza_tarihi?->format('d.m.Y') ?? '—').' '.($r->kaza_saati ?: '').' — '.($r->kaza_yeri ?: '—')],
            ['Kaza Türü / Ağırlık / Kayıp Gün', $r->kazaTuruEtiketi().' / '.$r->agirlikDerecesiEtiketi().' / '.($r->kayip_gun_sayisi !== null ? $r->kayip_gun_sayisi.' gün' : '—')],
            ['Kaza Oluş Özeti', $r->kaza_tanimi ?: '—'],
            ['SGK Bildirim Durumu', $r->sgk_bildirimi_yapildi ? 'Bildirildi ('.($r->sgk_bildirim_tarihi?->format('d.m.Y') ?? '—').')' : 'Bekliyor (Son: '.(static::sgkSonBildirimTarihi($r->kaza_tarihi)?->format('d.m.Y') ?? '—').')'],
        ] as [$k, $v]) {
            $kunye->addRow();
            $kunye->addCell(3200, ['bgColor' => 'FEF2F2'])->addText($k, $kalin, ['spaceAfter' => 0]);
            $kunye->addCell(6400)->addText((string) $v, [], ['spaceAfter' => 0]);
        }

        $section->addTextBreak(1);
        $section->addText('2. 5 NEDEN (5 WHYS) KÖK NEDEN ANALİZİ', $bolum, ['spaceAfter' => 50]);
        $bes = $section->addTable($tabloStil);
        foreach ($r->besNedenSatirlari() as $satir) {
            $bes->addRow();
            $bes->addCell(2800, ['bgColor' => 'F9FAFB'])->addText($satir['no'].'. '.$satir['soru'], $kalin, ['spaceAfter' => 0]);
            $bes->addCell(6800)->addText($satir['yanit'] ?: '—', [], ['spaceAfter' => 0]);
        }

        $section->addTextBreak(1);
        $section->addText('3. DÜZELTİCİ VE ÖNLEYİCİ FAALİYETLER (DÖF)', $bolum, ['spaceAfter' => 50]);
        $dofTablo = $section->addTable($tabloStil);
        $dofTablo->addRow();
        foreach ([['#', 500], ['Tip', 1300], ['Düzeltici / Önleyici Faaliyet', 4400], ['Sorumlu', 1700], ['Hedef Tarih', 1700]] as [$h, $w]) {
            $dofTablo->addCell($w, ['bgColor' => '991B1B'])->addText($h, ['bold' => true, 'color' => 'FFFFFF', 'size' => 8.5], ['spaceAfter' => 0]);
        }
        $doflar = is_array($r->dof_maddeleri) ? $r->dof_maddeleri : [];
        if ($doflar === []) {
            $dofTablo->addRow();
            $dofTablo->addCell(9600, ['gridSpan' => 5])->addText('DÖF maddesi girilmemiş.', ['italic' => true], ['spaceAfter' => 0]);
        } else {
            foreach ($doflar as $i => $d) {
                $dofTablo->addRow();
                $dofTablo->addCell(500)->addText((string) ($i + 1), $kalin, ['alignment' => Jc::CENTER, 'spaceAfter' => 0]);
                $dofTablo->addCell(1300)->addText((string) ($d['tip'] ?? '—'), [], ['spaceAfter' => 0]);
                $dofTablo->addCell(4400)->addText((string) ($d['aciklama'] ?? '—'), [], ['spaceAfter' => 0]);
                $dofTablo->addCell(1700)->addText((string) ($d['sorumlu'] ?? '—'), [], ['spaceAfter' => 0]);
                $dofTablo->addCell(1700)->addText((string) ($d['hedef_tarih'] ?? '—'), [], ['spaceAfter' => 0]);
            }
        }

        if (filled($r->kritik_notlar)) {
            $section->addTextBreak(1);
            $section->addText('4. KRİTİK NOTLAR VE GÖZLEMLER', $bolum, ['spaceAfter' => 40]);
            $section->addText((string) $r->kritik_notlar, [], ['alignment' => Jc::BOTH, 'spaceAfter' => 60]);
        }

        $section->addTextBreak(2);
        $imza = $section->addTable(['borderSize' => 0, 'cellMargin' => 60]);
        $imza->addRow();
        $imza->addCell(3200)->addText("İŞ GÜVENLİĞİ UZMANI\n".($r->rapor_hazirlayan ?: ($firma?->igu?->ad_soyad ?: '........................'))."\nİmza", ['size' => 9], ['alignment' => Jc::CENTER]);
        $imza->addCell(3200)->addText("İŞYERİ HEKİMİ\n".($r->isyeri_hekimi_adi ?: ($firma?->isyeriHekimi?->ad_soyad ?: '........................'))."\nİmza", ['size' => 9], ['alignment' => Jc::CENTER]);
        $imza->addCell(3200)->addText("İŞVEREN / VEKİLİ\n".($firma?->isveren_vekili ?: ($firma?->isveren_ad ?: '........................'))."\nKaşe / İmza", ['size' => 9], ['alignment' => Jc::CENTER]);

        $gecici = tempnam(sys_get_temp_dir(), 'mehse-ikr').'.docx';
        IOFactory::createWriter($phpWord, 'Word2007')->save($gecici);

        $ad = 'is-kazasi-raporu-'.Str::slug($firma?->unvan ?? 'firma').'.docx';

        return response()->streamDownload(function () use ($gecici) {
            echo file_get_contents($gecici);
            @unlink($gecici);
        }, $ad, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ]);
    }

    /**
     * 6331 s.K. m.14 & 5510 s.K. m.13 uyarınca kazadan sonraki 3 iş günü son bildirim tarihi.
     * Hafta sonları (Cumartesi/Pazar) atlanarak hesaplanır.
     */
    public static function sgkSonBildirimTarihi(?CarbonInterface $kazaTarihi): ?Carbon
    {
        if (! $kazaTarihi) {
            return null;
        }

        $tarih = Carbon::parse($kazaTarihi->toDateString());
        $eklenen = 0;

        while ($eklenen < 3) {
            $tarih->addDay();
            if (! $tarih->isWeekend()) {
                $eklenen++;
            }
        }

        return $tarih;
    }

    /**
     * İş Kazası Sonrası İşe Dönüş Eğitimi Tutanağı (Eğitim Yönetmeliği m.6/4).
     *
     * @param  array{egitim_tarihi?: ?string, ise_donus_tarihi?: ?string, egitim_suresi?: ?string, istirahat_baslangic?: ?string, istirahat_bitis?: ?string, ek_not?: ?string}  $ek
     */
    public static function donusEgitimiPdf(IsKazasiRaporu $r, array $ek = []): StreamedResponse
    {
        $r->loadMissing(['firma.igu', 'firma.isyeriHekimi']);

        $pdf = Pdf::loadView('pdf.is-kazasi-donus-egitimi', [
            'rapor' => $r,
            'firma' => $r->firma,
            'ek' => $ek,
        ])->setPaper('a4');

        $ad = 'is-kazasi-ise-donus-egitimi-'.Str::slug($r->kazazede_ad_soyad ?: ($r->firma?->unvan ?? 'firma')).'.pdf';

        return response()->streamDownload(fn () => print ($pdf->output()), $ad);
    }

    /**
     * SGK İl Müdürlüğü'ne İş Kazası Bildirim Üst Yazısı (PDF) — 5510 m.13 / 6331 m.14.
     */
    public static function sgkBildirimYazisiPdf(IsKazasiRaporu $r): StreamedResponse
    {
        $r->loadMissing(['firma.igu', 'firma.isyeriHekimi']);
        $sonTarih = static::sgkSonBildirimTarihi($r->kaza_tarihi);

        $pdf = Pdf::loadView('pdf.is-kazasi-sgk-bildirim', [
            'rapor' => $r,
            'firma' => $r->firma,
            'sonBildirimTarihi' => $sonTarih,
        ])->setPaper('a4');

        $ad = 'sgk-is-kazasi-bildirim-ust-yazisi-'.Str::slug($r->kazazede_ad_soyad ?: ($r->firma?->unvan ?? 'firma')).'.pdf';

        return response()->streamDownload(fn () => print ($pdf->output()), $ad);
    }

    /**
     * SGK İl Müdürlüğü'ne İş Kazası Bildirim Üst Yazısı — düzenlenebilir Word (.docx).
     */
    public static function sgkBildirimYazisiWord(IsKazasiRaporu $r): StreamedResponse
    {
        $r->loadMissing(['firma.igu', 'firma.isyeriHekimi']);
        $firma = $r->firma;
        $sonTarih = static::sgkSonBildirimTarihi($r->kaza_tarihi);

        $phpWord = new PhpWord;
        $phpWord->setDefaultFontName('Calibri');
        $phpWord->setDefaultFontSize(10.5);

        $section = $phpWord->addSection([
            'marginTop' => 900,
            'marginBottom' => 900,
            'marginLeft' => 1100,
            'marginRight' => 1100,
        ]);

        $baslikStil = ['bold' => true, 'size' => 12];
        $altBaslik = ['bold' => true, 'size' => 10.5];
        $kalin = ['bold' => true];
        $soluk = ['size' => 9, 'color' => '555555'];

        $section->addText('T.C.', $baslikStil, ['alignment' => Jc::CENTER, 'spaceAfter' => 20]);
        $section->addText('SOSYAL GÜVENLİK KURUMU BAŞKANLIĞI', $baslikStil, ['alignment' => Jc::CENTER, 'spaceAfter' => 20]);
        $section->addText(
            mb_strtoupper(($firma?->il ?: '................').' SOSYAL GÜVENLİK İL MÜDÜRLÜĞÜNE', 'UTF-8'),
            $baslikStil,
            ['alignment' => Jc::CENTER, 'spaceAfter' => 200]
        );

        $ustBilgi = $section->addTable(['borderSize' => 0, 'cellMargin' => 60, 'width' => 100 * 50]);
        $ustBilgi->addRow();
        $ustBilgi->addCell(6200)->addText('Sayı: '.($r->belge_no ?: 'İK-SGK').'   |   Konu: İş Kazası Bildirimi (5510 s.K. m.13 / 6331 s.K. m.14)', $kalin);
        $ustBilgi->addCell(2800)->addText('Tarih: '.now()->format('d.m.Y'), $kalin, ['alignment' => Jc::END]);

        $section->addTextBreak(1);

        $ilgiMetni = 'İlgi: 5510 sayılı Sosyal Sigortalar ve Genel Sağlık Sigortası Kanununun 13 üncü maddesi ve 6331 sayılı İş Sağlığı ve Güvenliği Kanununun 14 üncü maddesi.';
        $section->addText($ilgiMetni, $soluk, ['spaceAfter' => 140]);

        $kazaTarihStr = $r->kaza_tarihi?->format('d.m.Y') ?? '..../..../20..';
        $kazaSaatStr = $r->kaza_saati ?: '....:....';
        $unvan = $firma?->unvan ?: '................................................';
        $sgkNo = $firma?->sgk_sicil_no ?: '................................';

        $govde = "Müdürlüğünüzde {$sgkNo} işyeri sicil numarası ile işlem görmekte olan {$unvan} unvanlı işyerimizde çalışan {$r->kazazede_ad_soyad} (T.C. Kimlik No: ".($r->kazazede_tc ?: '....................')."), {$kazaTarihStr} tarihinde saat {$kazaSaatStr} sıralarında iş kazası geçirmiştir.";
        $section->addText($govde, [], ['alignment' => Jc::BOTH, 'spaceAfter' => 120]);

        $bildirimMetni = 'Söz konusu iş kazası, 5510 sayılı Kanunun 13 üncü maddesi ve 6331 sayılı Kanunun 14 üncü maddesi uyarınca kazadan sonraki 3 (üç) iş günü yasal süresi içerisinde (Son Yasal Bildirim Tarihi: '.($sonTarih?->format('d.m.Y') ?? '—').') Kurumunuz e-SGK İş Kazası ve Meslek Hastalığı Bildirim Sistemi üzerinden bildirilmiş olup, olaya ilişkin özet bilgiler ve inceleme evrakı bilgilerinize ve gereğine arz olunur.';
        $section->addText($bildirimMetni, [], ['alignment' => Jc::BOTH, 'spaceAfter' => 160]);

        $section->addText('İŞYERİ VE İŞ KAZASI ÖZET BİLGİLERİ', $altBaslik, ['spaceAfter' => 80]);

        $tablo = $section->addTable([
            'borderSize' => 6,
            'borderColor' => '999999',
            'cellMargin' => 70,
        ]);
        $satirlar = [
            ['İşyeri Unvanı', $unvan],
            ['SGK İşyeri Sicil No', $sgkNo],
            ['İşyeri Adresi', $firma?->adres ?: '—'],
            ['Kazazede Adı Soyadı / T.C.', trim(($r->kazazede_ad_soyad ?: '—').' / '.($r->kazazede_tc ?: '—'))],
            ['Görevi / Kıdemi', trim(($r->kazazede_gorev ?: '—').' / '.($r->kazazede_kidem ?: '—'))],
            ['Kaza Tarihi / Saati / Yeri', "{$kazaTarihStr} — {$kazaSaatStr} — ".($r->kaza_yeri ?: '—')],
            ['Kaza Türü / Ağırlık', ($r->kazaTuruEtiketi() ?: '—').' / '.($r->agirlikDerecesiEtiketi() ?: '—')],
            ['Tahmini Kayıp Gün / İstirahat', $r->kayip_gun_sayisi !== null ? $r->kayip_gun_sayisi.' gün' : 'Belirleniyor / Rapor bekleniyor'],
            ['Kaza Özeti', $r->kaza_tanimi ?: '—'],
            ['SGK e-Bildirim Durumu', $r->sgk_bildirimi_yapildi ? 'Yapıldı ('.($r->sgk_bildirim_tarihi?->format('d.m.Y') ?? 'tarih belirtilmedi').')' : '3 iş günü içinde tamamlanacak (Son: '.($sonTarih?->format('d.m.Y') ?? '—').')'],
        ];

        foreach ($satirlar as [$etiket, $deger]) {
            $tablo->addRow();
            $tablo->addCell(3200, ['bgColor' => 'F3F4F6'])->addText($etiket, $kalin, ['spaceAfter' => 0]);
            $tablo->addCell(6200)->addText((string) $deger, [], ['spaceAfter' => 0]);
        }

        $section->addTextBreak(1);
        $section->addText('EKLER:', $altBaslik, ['spaceAfter' => 40]);
        $section->addText('1. İş Kazası İnceleme ve Kök Neden Analiz Raporu (Belge No: '.($r->belge_no ?: '—').')', [], ['spaceAfter' => 20]);
        $section->addText('2. SGK e-Bildirim Çıktısı / İş Kazası Bildirim Formu', [], ['spaceAfter' => 20]);
        $section->addText('3. Varsa Tanık İfade Tutanakları ve Hastane / İş Göremezlik Raporu Fotokopisi', [], ['spaceAfter' => 200]);

        $imza = $section->addTable(['borderSize' => 0, 'cellMargin' => 60]);
        $imza->addRow();
        $imza->addCell(4700)->addText(
            "İş Güvenliği Uzmanı\n".($r->rapor_hazirlayan ?: ($firma?->igu?->ad_soyad ?: '........................'))."\nİmza",
            ['size' => 9.5],
            ['alignment' => Jc::CENTER]
        );
        $imza->addCell(4700)->addText(
            "İşveren / İşveren Vekili\n".($firma?->isveren_vekili ?: ($firma?->isveren_ad ?: '........................'))."\nKaşe / İmza",
            ['size' => 9.5],
            ['alignment' => Jc::CENTER]
        );

        $gecici = tempnam(sys_get_temp_dir(), 'mehse-sgk-yazi').'.docx';
        IOFactory::createWriter($phpWord, 'Word2007')->save($gecici);

        $ad = 'sgk-is-kazasi-bildirim-ust-yazisi-'.Str::slug($r->kazazede_ad_soyad ?: ($firma?->unvan ?? 'firma')).'.docx';

        return response()->streamDownload(function () use ($gecici) {
            echo file_get_contents($gecici);
            @unlink($gecici);
        }, $ad, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ]);
    }
}
