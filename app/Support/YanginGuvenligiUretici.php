<?php

namespace App\Support;

use App\Models\YanginGuvenligiDegerlendirmesi;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Yangın Güvenliği Genel Durum Değerlendirme Raporu PDF'i (dompdf, A4 dikey)
 * ve Kalorifik Yangın Yükü Analizi Excel (.xlsx) çıktısı.
 */
class YanginGuvenligiUretici
{
    public static function pdf(YanginGuvenligiDegerlendirmesi $d): StreamedResponse
    {
        $d->loadMissing('firma');

        $pdf = Pdf::loadView('pdf.yangin-guvenligi', [
            'kayit' => $d,
            'firma' => $d->firma,
        ])->setPaper('a4');

        $ad = 'yangin-guvenligi-degerlendirme-raporu-'.Str::slug($d->firma?->unvan ?? 'firma').'.pdf';

        return response()->streamDownload(fn () => print ($pdf->output()), $ad, ['Content-Type' => 'application/pdf']);
    }

    /**
     * Kalorifik Yangın Yükü Analizi 3 sekmeli Excel (.xlsx) çıktısı.
     */
    public static function yanginYukuExcel(YanginGuvenligiDegerlendirmesi $d): StreamedResponse
    {
        $d->loadMissing('firma');
        $analiz = $d->yanginYukuAnalizi() ?? YanginYukuHesaplayici::tumAnaliz([]);

        $kitap = new Spreadsheet;

        // 1. Sekme: Mahal Özeti
        $s1 = $kitap->getActiveSheet();
        $s1->setTitle('Mahal Ozeti');
        $s1->fromArray([
            ['MEHSE — KALORİFİK YANGIN YÜKÜ ANALİZİ (TS EN 1991-1-2 · JRC 2014)'],
            ['Firma:', $d->firma?->unvan ?? '—', 'Tarih:', now()->format('d.m.Y')],
            ['Toplam Alan (m²):', $analiz['toplam_alan_m2'], 'Ortalama Yoğunluk (MJ/m²):', $analiz['ortalama_yogunluk_mj_m2']],
            [],
            ['Mahal / Kompartıman', 'Kat', 'Mekan Türü', 'Alan (m²)', 'Toplam Kütle (kg)', 'Toplam Enerji (MJ)', 'Yoğunluk (MJ/m²)', 'Tasarım qf,d (MJ/m²)', 'Kuru Odun (kg/m²)', 'Pik Yoğunluk (MJ/m²)', 'JRC Ort. (MJ/m²)'],
        ], null, 'A1');

        $satir = 6;
        foreach ($analiz['mahaller'] as $m) {
            $s1->fromArray([
                $m['ad'],
                $m['kat'],
                $m['mekan_etiket'],
                $m['alan_m2'],
                $m['toplam_kutle_kg'],
                $m['toplam_mj'],
                $m['yogunluk_mj_m2'],
                $m['tasarim_qfd_mj_m2'],
                $m['odun_esdegeri_kg_m2'],
                $m['pik_yogunluk_mj_m2'] ?? '',
                $m['referans_ort_mj_m2'],
            ], null, 'A'.$satir++);
        }

        // 2. Sekme: Malzeme Detayları
        $s2 = $kitap->createSheet();
        $s2->setTitle('Malzeme Detaylari');
        $s2->fromArray([
            ['Mahal', 'Malzeme / Eşya', 'Grup', 'Miktar', 'Birim', 'Azami (Pik)', 'Birim Kütle (kg)', 'Toplam Kütle (kg)', 'Kalorifik Değer (MJ/kg)', 'Toplam Enerji (MJ)', 'Pay (%)'],
        ], null, 'A1');
        $r2 = 2;
        foreach ($analiz['mahaller'] as $m) {
            foreach ($m['katki_sirali'] as $k) {
                $s2->fromArray([
                    $m['ad'],
                    $k['ad'],
                    $k['grup'],
                    $k['miktar'],
                    $k['birim'],
                    $k['azami_miktar'] ?? '',
                    $k['birim_kutle'],
                    $k['kutle_kg'],
                    $k['mj_kg'],
                    $k['enerji_mj'],
                    $k['pay_yuzde'],
                ], null, 'A'.$r2++);
            }
        }

        // 3. Sekme: Mühendislik ve BYKHY Önerileri
        $s3 = $kitap->createSheet();
        $s3->setTitle('Oneriler');
        $s3->fromArray([['Mahal', 'Öncelik', 'Başlık', 'Öneri / Tespit']], null, 'A1');
        $r3 = 2;
        foreach ($analiz['oneriler'] as $o) {
            $s3->fromArray([
                $o['mahal'] ?? '',
                strtoupper($o['oncelik'] ?? 'orta'),
                $o['baslik'] ?? '',
                $o['madde'] ?? '',
            ], null, 'A'.$r3++);
        }

        $ad = 'yangin-yuku-analizi-'.Str::slug($d->firma?->unvan ?? 'firma').'.xlsx';

        return response()->streamDownload(function () use ($kitap): void {
            (new Xlsx($kitap))->save('php://output');
        }, $ad, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
