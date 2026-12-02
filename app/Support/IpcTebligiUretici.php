<?php

namespace App\Support;

use App\Models\IpcTebligi;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\SimpleType\Jc;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * İşverene İPC (İdari Para Cezası) Tebliği PDF & Düzenlenebilir Word (.docx)
 * Önleme Raporu üretimi (6331 s.K. m.26).
 */
class IpcTebligiUretici
{
    /** @param  bool  $imzali  false = imzasız (matbu): kaşe/imza görselleri basılmaz */
    public static function pdf(IpcTebligi $t, bool $imzali = true): StreamedResponse
    {
        $t->loadMissing('firma');

        $pdf = Pdf::loadView('pdf.ipc-tebligi', [
            'imzali' => $imzali,
            'tebligi' => $t,
            'firma' => $t->firma,
        ])->setPaper('a4');

        $ad = 'ipc-tebligi-'.Str::slug($t->firma?->unvan ?: 'firma').'.pdf';

        return response()->streamDownload(fn () => print ($pdf->output()), $ad);
    }

    /**
     * 6331 s.K. m.26 İdari Para Cezası Risk, Tebliğ ve Önleme Raporu — düzenlenebilir Word (.docx).
     */
    public static function word(IpcTebligi $t): StreamedResponse
    {
        $t->loadMissing(['firma.igu', 'firma.isyeriHekimi']);
        $firma = $t->firma;

        $phpWord = new PhpWord;
        $phpWord->setDefaultFontName('Calibri');
        $phpWord->setDefaultFontSize(10);

        $section = $phpWord->addSection([
            'marginTop' => 850,
            'marginBottom' => 850,
            'marginLeft' => 950,
            'marginRight' => 950,
        ]);

        $baslik = ['bold' => true, 'size' => 13.5, 'color' => '9A3412'];
        $bolum = ['bold' => true, 'size' => 10.5, 'color' => '9A3412'];
        $kalin = ['bold' => true];
        $tabloStil = ['borderSize' => 6, 'borderColor' => '999999', 'cellMargin' => 65];

        $section->addText('6331 SAYILI KANUN İDARİ PARA CEZASI (İPC) TEBLİĞ & ÖNLEME RAPORU', $baslik, ['alignment' => Jc::CENTER, 'spaceAfter' => 40]);
        $section->addText(
            'Belge No: '.($t->belge_no ?: 'IPC').'   |   Tebliğ Tarihi: '.($t->teblig_tarihi?->format('d.m.Y') ?? now()->format('d.m.Y')),
            ['size' => 9, 'color' => '555555'],
            ['alignment' => Jc::CENTER, 'spaceAfter' => 140]
        );

        $section->addText('1. İŞYERİ VE DENETİM KÜNYESİ', $bolum, ['spaceAfter' => 60]);
        $kunye = $section->addTable($tabloStil);
        $satirlar = [
            ['İşyeri Unvanı', $firma?->unvan ?: '—'],
            ['SGK İşyeri Sicil No', $firma?->sgk_sicil_no ?: '—'],
            ['Tehlike Sınıfı / Çalışan Sayısı', ($firma?->tehlikeSinifiEtiketi() ?: '—').' / '.($firma?->calisan_sayisi ?: '—').' çalışan'],
            ['İşyeri Adresi', $firma?->adres ?: '—'],
            ['Denetim Tarihi', $t->denetim_tarihi?->format('d.m.Y') ?? '—'],
            ['Tespit Eden Kurum / Müfettiş', trim(($t->tespit_eden_kurum ?: '—').' / '.($t->mufettis_adi ?: '—'))],
            ['Raporu Hazırlayan İGU', $t->hazirlayan ?: ($firma?->igu?->ad_soyad ?: '—')],
        ];
        foreach ($satirlar as [$k, $v]) {
            $kunye->addRow();
            $kunye->addCell(3200, ['bgColor' => 'FFF7ED'])->addText($k, $kalin, ['spaceAfter' => 0]);
            $kunye->addCell(6400)->addText((string) $v, [], ['spaceAfter' => 0]);
        }

        $section->addTextBreak(1);
        $section->addText('2. TESPİT EDİLEN İHLAL MADDELERİ VE ÖNLEME EYLEM PLANI', $bolum, ['spaceAfter' => 60]);

        $ihlaller = is_array($t->ihlaller) ? $t->ihlaller : [];
        $iTablo = $section->addTable($tabloStil);
        $iTablo->addRow();
        foreach ([['#', 500], ['İhlal / 6331 m.26 Başlığı', 2800], ['Yasal Dayanak ve Açıklama', 3500], ['Önerilen Düzeltici / Önleyici Tedbir', 2800]] as [$h, $w]) {
            $iTablo->addCell($w, ['bgColor' => '9A3412'])->addText($h, ['bold' => true, 'color' => 'FFFFFF', 'size' => 9], ['spaceAfter' => 0]);
        }

        if ($ihlaller === []) {
            $iTablo->addRow();
            $iTablo->addCell(9600, ['gridSpan' => 4])->addText('Seçili İPC maddesi girilmemiş.', ['italic' => true], ['spaceAfter' => 0]);
        } else {
            foreach ($ihlaller as $idx => $ihlal) {
                $iTablo->addRow();
                $iTablo->addCell(500)->addText((string) ($idx + 1), ['bold' => true], ['alignment' => Jc::CENTER, 'spaceAfter' => 0]);
                $iTablo->addCell(2800)->addText((string) ($ihlal['baslik'] ?? '—'), $kalin, ['spaceAfter' => 0]);
                $iTablo->addCell(3500)->addText((string) ($ihlal['aciklama'] ?? '—'), ['size' => 9], ['spaceAfter' => 0]);
                $iTablo->addCell(2800)->addText('Eksikliğin ivedilikle giderilmesi, kanıt belgelerin İSG dosyasına ve Onaylı Deftere işlenmesi.', ['size' => 9], ['spaceAfter' => 0]);
            }
        }

        if (filled($t->serbest_ihlal_metni)) {
            $section->addTextBreak(1);
            $section->addText('Ek Denetim / Tebligat Açıklaması:', $kalin, ['spaceAfter' => 30]);
            $section->addText((string) $t->serbest_ihlal_metni, [], ['alignment' => Jc::BOTH, 'spaceAfter' => 80]);
        }

        $section->addTextBreak(1);
        $section->addText('3. MALİ YAPTIRIM, PEŞİN ÖDEME VE İTİRAZ SÜREÇLERİ', $bolum, ['spaceAfter' => 60]);

        $cezaStr = $t->ceza_tutari !== null ? number_format((float) $t->ceza_tutari, 2, ',', '.').' TL' : 'Belirtilmedi';
        $pesinStr = $t->pesin_odeme_tutari !== null ? number_format((float) $t->pesin_odeme_tutari, 2, ',', '.').' TL' : '—';

        $mTablo = $section->addTable($tabloStil);
        $mSatirlar = [
            ['Toplam İdari Para Cezası Tutarı', $cezaStr],
            ['%25 Peşin Ödeme Tutarı (5326 s.K. m.17/6 — 15 gün)', $pesinStr],
            ['Ödeme Durumu', $t->odeme_yapildi ? 'Ödeme Yapıldı' : 'Ödeme Bekliyor / Takip Ediliyor'],
            ['İtiraz Durumu (5326 s.K. m.27 — Sulh Ceza Hakimliği 15 gün)', $t->itiraz_edildi ? 'İtiraz Edildi'.($t->itiraz_notu ? ' — '.$t->itiraz_notu : '') : 'İtiraz Kaydı Yok'],
        ];
        foreach ($mSatirlar as [$k, $v]) {
            $mTablo->addRow();
            $mTablo->addCell(4400, ['bgColor' => 'F3F4F6'])->addText($k, $kalin, ['spaceAfter' => 0]);
            $mTablo->addCell(5200)->addText($v, [], ['spaceAfter' => 0]);
        }

        $section->addTextBreak(1);
        $section->addText(
            'Hukuki Bilgilendirme: 6331 sayılı Kanunun 26 ncı maddesi kapsamındaki idari para cezalarına karşı tebliğ tarihinden itibaren 15 gün içinde yetkili Sulh Ceza Hakimliğine itiraz edilebilir (5326 s.K. m.27). Cezanın 15 gün içinde ödenmesi halinde %25 peşin ödeme indirimi uygulanır (5326 s.K. m.17/6). Aykırılığın devamı halinde her ay tekrarlanan cezaların önlenmesi için tespit edilen hususların derhal kapatılması ve kanıtlanması esastır.',
            ['size' => 8.8, 'color' => '444444'],
            ['alignment' => Jc::BOTH, 'spaceAfter' => 180]
        );

        $imza = $section->addTable(['borderSize' => 0, 'cellMargin' => 60]);
        $imza->addRow();
        $imza->addCell(4800)->addText(
            "TEBLİĞ EDEN (İŞ GÜVENLİĞİ UZMANI)\n".($t->hazirlayan ?: ($firma?->igu?->ad_soyad ?: '........................'))."\nKaşe / İmza",
            ['size' => 9.5],
            ['alignment' => Jc::CENTER]
        );
        $imza->addCell(4800)->addText(
            "TEBELLÜĞ EDEN (İŞVEREN / VEKİLİ)\n".($firma?->isveren_vekili ?: ($firma?->isveren_ad ?: '........................'))."\nKaşe / İmza",
            ['size' => 9.5],
            ['alignment' => Jc::CENTER]
        );

        $gecici = tempnam(sys_get_temp_dir(), 'mehse-ipc-rapor').'.docx';
        IOFactory::createWriter($phpWord, 'Word2007')->save($gecici);

        $ad = 'ipc-onleme-raporu-'.Str::slug($firma?->unvan ?: 'firma').'.docx';

        return response()->streamDownload(function () use ($gecici) {
            echo file_get_contents($gecici);
            @unlink($gecici);
        }, $ad, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ]);
    }
}
