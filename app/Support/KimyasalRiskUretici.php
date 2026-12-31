<?php

namespace App\Support;

use App\Models\KimyasalRiskDegerlendirmesi;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\SimpleType\Jc;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Kimyasal Risk Değerlendirmesi — PDF (A4 yatay) & COSHH Essentials Word (.docx) çıktıları.
 */
class KimyasalRiskUretici
{
    public static function pdf(KimyasalRiskDegerlendirmesi $d): StreamedResponse
    {
        $d->loadMissing('firma');

        $pdf = Pdf::loadView('pdf.kimyasal-risk', [
            'kayit' => $d,
            'firma' => $d->firma,
            'gruplar' => config('isg.kimyasal_risk.tehlike_gruplari'),
            'yaklasimlar' => config('isg.kimyasal_risk.yaklasimlar'),
            'miktarlar' => config('isg.kimyasal_risk.miktarlar'),
            'ucuculuk' => config('isg.kimyasal_risk.ucuculuk'),
        ])->setPaper('a4', 'landscape');

        $ad = 'kimyasal-risk-degerlendirmesi-'.Str::slug($d->firma?->unvan ?? 'firma').'.pdf';

        return response()->streamDownload(fn () => print ($pdf->output()), $ad);
    }

    /** Faz 3.2 — COSHH Essentials (H-kodları, S-Grubu, Uçuculuk, SVC/OEL, Yaklaşım 4) Word (.docx) raporu. */
    public static function word(KimyasalRiskDegerlendirmesi $d): StreamedResponse
    {
        $d->loadMissing('firma');
        $firma = $d->firma;

        $word = new PhpWord;
        $word->setDefaultFontName('DejaVu Sans');
        $word->setDefaultFontSize(8.8);

        $sec = $word->addSection([
            'orientation' => 'landscape',
            'marginTop' => 600, 'marginBottom' => 600,
            'marginLeft' => 650, 'marginRight' => 650,
        ]);

        $sec->addText('KİMYASAL MARUZİYET MODELLEME & COSHH ESSENTIALS RİSK DEĞERLENDİRMESİ', ['bold' => true, 'size' => 12.5, 'color' => '0F172A'], ['alignment' => Jc::CENTER]);
        $sec->addText(
            ($firma?->unvan ?: '—').' · Değerlendirme Tarihi: '.($d->degerlendirme_tarihi?->format('d.m.Y') ?? now()->format('d.m.Y')),
            ['size' => 8.5, 'color' => '475569'],
            ['alignment' => Jc::CENTER],
        );
        $sec->addTextBreak(1);

        $word->addTableStyle('CoshhTablo', ['borderSize' => 6, 'borderColor' => 'CBD5E1', 'cellMargin' => 55]);
        $t = $sec->addTable('CoshhTablo');
        $t->addRow();
        foreach ([
            ['Kimyasal / Alan', 2200],
            ['H-Kodları & Grup', 2000],
            ['Uçuculuk / BP×T', 1800],
            ['SVC (ppm) & OEL Katı', 2000],
            ['Yaklaşım', 950],
            ['Önlemler & CA-4 Durumu', 3450],
        ] as [$b, $g]) {
            $t->addCell($g, ['bgColor' => '0F172A'])->addText($b, ['bold' => true, 'color' => 'FFFFFF', 'size' => 8]);
        }

        $ca4Var = false;
        foreach (($d->satirlar ?? []) as $s) {
            $yaklasim = (int) ($s['kontrol_yaklasimi'] ?? 1);
            if ($yaklasim >= 4) {
                $ca4Var = true;
            }
            $hListe = is_array($s['h_kodlari'] ?? null) && $s['h_kodlari'] !== [] ? implode(', ', $s['h_kodlari']) : '—';
            $grupEtiket = 'Grup '.($s['tehlike_grubu'] ?? 'A').(! empty($s['deri_goz_yolu']) ? ' + S' : '').(! empty($s['cmr']) ? ' [CMR]' : '');

            $bpT = (is_numeric($s['kaynama_noktasi_c'] ?? null) && is_numeric($s['proses_sicakligi_c'] ?? null))
                ? ($s['ucuculuk'] ?? '—')." (BP {$s['kaynama_noktasi_c']}°C / T {$s['proses_sicakligi_c']}°C)"
                : (string) ($s['ucuculuk'] ?? '—');

            $svcMetin = is_numeric($s['svc_ppm'] ?? null)
                ? number_format((float) $s['svc_ppm'], 1, ',', '.').' ppm'
                    .(is_numeric($s['oel_kati'] ?? null) ? ' ('.number_format((float) $s['oel_kati'], 1, ',', '.').'× OEL)' : '')
                : '—';

            $onlem = (string) ($s['alinan_onlemler'] ?: '—');
            if ($yaklasim >= 4) {
                $onlem .= ' | [CA-4 ÖZEL DEĞERLENDİRME: '.(! empty($s['uzman_degerlendirme_onayi']) ? 'Onaylandı' : 'ONAY BEKLİYOR').']';
            }

            $t->addRow();
            $t->addCell(2200)->addText(($s['kimyasal_adi'] ?? '—').(! empty($s['kullanim_alani']) ? "\n(".$s['kullanim_alani'].')' : ''), ['bold' => true, 'size' => 8]);
            $t->addCell(2000)->addText($grupEtiket."\n".$hListe, ['size' => 7.8]);
            $t->addCell(1800)->addText($bpT, ['size' => 7.8]);
            $t->addCell(2000)->addText($svcMetin, ['size' => 7.8, 'color' => is_numeric($s['oel_kati'] ?? null) && (float) $s['oel_kati'] >= 100 ? 'B91C1C' : '0F172A']);
            $t->addCell(950)->addText('Yaklaşım '.$yaklasim, ['bold' => true, 'size' => 8, 'color' => $yaklasim >= 4 ? 'B91C1C' : ($yaklasim === 3 ? 'C2410C' : '047857')], ['alignment' => Jc::CENTER]);
            $t->addCell(3450)->addText($onlem, ['size' => 7.8]);
        }

        if ($ca4Var) {
            $sec->addTextBreak(1);
            $sec->addText('⚠️ KONTROL YAKLAŞIMI 4 UYARISI: Yaklaşım 4 sınıfındaki kimyasallar için standart havalandırma/KKD tek başına yeterli değildir; ikame, tam kapalı sistem, iş hijyeni ölçümü ve yetkili uzman özel değerlendirmesi zorunludur.', ['bold' => true, 'size' => 8.5, 'color' => 'B91C1C']);
        }

        if (filled($d->genel_not)) {
            $sec->addTextBreak(1);
            $sec->addText('Genel Not: '.$d->genel_not, ['size' => 8.5, 'color' => '334155']);
        }

        $dosya = 'kimyasal-coshh-maruziyet-'.Str::slug($firma?->unvan ?? 'firma').'.docx';

        return response()->streamDownload(function () use ($word): void {
            $writer = IOFactory::createWriter($word, 'Word2007');
            $writer->save('php://output');
        }, $dosya, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ]);
    }
}
