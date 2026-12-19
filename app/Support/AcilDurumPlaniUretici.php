<?php

namespace App\Support;

use App\Models\AcilDurumPlani;
use App\Models\Firma;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;
use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfParser\StreamReader;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

/**
 * Acil Durum Eylem Planı ve acil durum afişleri PDF üretimi (dompdf).
 * isgpratik 19-21, 146-154.jpg.
 */
class AcilDurumPlaniUretici
{
    public static function pdf(AcilDurumPlani $plan, bool $imzali = true): StreamedResponse
    {
        $plan->loadMissing('firma');

        $pdf = Pdf::loadView('pdf.acil-durum-plani', [
            'plan' => $plan,
            'firma' => $plan->firma,
            'hakkinda' => config('isg.acil_durum.hakkinda'),
            'imzali' => $imzali,
            'd' => AcilDurumBelgeVerisi::hazirla($plan),
        ])->setPaper('a4');

        // Md.12(2): sayfalar numaralandırılır, her sayfa paraflanır — alt bilgideki
        // imza şeridinin (İGU / hekim / işveren paraf kutuları) "Sayfa" kutusuna
        // "X / Y" basılır. Tek render, page_script ile (çift render yok).
        $pdf->render();
        $dompdf = $pdf->getDomPDF();
        $canvas = $dompdf->getCanvas();
        $metrik = $dompdf->getFontMetrics();
        $font = $metrik->getFont('DejaVu Sans', 'bold');
        $canvas->page_script(function (int $sayfa, int $toplam) use ($canvas, $font, $metrik): void {
            $metin = "{$sayfa} / {$toplam}";
            $kutuX = 32 + ($canvas->get_width() - 64) * 0.84;
            $kutuG = ($canvas->get_width() - 64) * 0.16;
            $x = $kutuX + ($kutuG - $metrik->getTextWidth($metin, $font, 9)) / 2;
            $canvas->text($x, $canvas->get_height() - 42, $metin, $font, 9, [0.1, 0.1, 0.1]);
        });

        $ad = 'acil-durum-plani-'.Str::slug($plan->firma?->unvan ?? 'firma').'.pdf';
        $icerik = $pdf->output();

        // ADHY m.14: ADEP geçmiş revizyon arşivi (kalıcı PDF snapshot — Denetim Klasörü ZIP'ine de girer)
        if ($plan->firma_id && \Illuminate\Support\Facades\Schema::hasTable('arsiv_dosyalari')) {
            try {
                $tarih = ($plan->rapor_tarihi ?? now())->format('Y-m-d');
                $belgeNo = Str::slug((string) ($plan->dokuman_no ?: 'adep-'.$plan->id));
                $yol = 'arsiv/adep-revizyon/'.$plan->firma_id.'/'.$belgeNo.'-'.$tarih.'.pdf';
                \Illuminate\Support\Facades\Storage::disk('public')->put($yol, $icerik);
                \App\Models\ArsivDosya::updateOrCreate(
                    ['firma_id' => $plan->firma_id, 'kategori' => 'adep_revizyon', 'dosya_yolu' => $yol],
                    [
                        'baslik' => 'Acil Durum Planı (ADEP) — '.($plan->dokuman_no ?: 'ADEP').' ('.($plan->rapor_tarihi ?? now())->format('d.m.Y').')',
                        'dosya_adi' => basename($yol),
                        'boyut' => strlen($icerik),
                        'baslangic_tarihi' => $plan->rapor_tarihi ?? now()->toDateString(),
                        'gecerlilik_sonu' => $plan->gecerlilik_tarihi,
                        'aktif' => true,
                        'asama' => \App\Models\ArsivDosya::DOSYADA,
                        'yil' => (int) ($plan->rapor_tarihi ?? now())->year,
                    ],
                );
            } catch (\Throwable) {
                // Arşivleme PDF indirmeyi engellemez
            }
        }

        return response()->streamDownload(fn () => print ($icerik), $ad);
    }

    public static function afis(Firma $firma, string $tip, string $ebat = 'a4'): StreamedResponse
    {
        $afis = config('isg.acil_durum.afisler.'.$tip);

        abort_if(! $afis, 404, 'Afiş bulunamadı');

        $ad = 'acil-durum-afis-'.$tip.'-'.strtoupper($ebat).'.pdf';

        if ($dosya = $afis['dosya'] ?? null) {
            $yol = resource_path('belge/acil-durum-afisleri/'.$dosya);

            if (is_file($yol)) {
                $icerik = static::hazirAfisiFirmaIleUret($yol, $firma, $ebat);

                return response()->streamDownload(fn () => print ($icerik), $ad);
            }
        }

        $pdf = Pdf::loadView('pdf.acil-durum-afis', [
            'firma' => $firma,
            'afis' => $afis,
        ])->setPaper(strtolower($ebat), 'portrait');

        return response()->streamDownload(fn () => print ($pdf->output()), $ad);
    }

    /**
     * Plan için "otomatik tanımlı" afiş tipleri — ayrı bir seçim ekranı
     * GEREKMEZ: plan zaten firmaya göre otomatik seçilen `konular` listesini
     * tutuyor (`AcilDurumKonuSecici`), afiş kataloğundaki 7 tipin anahtarları
     * bu konu anahtarlarıyla birebir örtüşüyor (örn. "kimyasal" yalnız ilgili
     * NACE + çok tehlikeli firmalarda otomatik seçilir). Kullanıcı bir konuyu
     * elle çıkarırsa (`konuToggle`) o afiş de otomatik listeden düşer.
     *
     * @return array<int, string>
     */
    public static function afisTipleri(AcilDurumPlani $plan): array
    {
        return array_values(array_intersect(
            array_keys(config('isg.acil_durum.afisler')),
            $plan->konular ?? [],
        ));
    }

    /** Firmaya otomatik tanımlı tüm afişleri (bkz. `afisTipleri`) tek ZIP'te toplu indirir. */
    public static function afisZip(Firma $firma, array $tipler, string $ebat = 'a4'): StreamedResponse
    {
        abort_if(empty($tipler), 404, 'Bu firma için tanımlı afiş yok');

        $zipYolu = tempnam(sys_get_temp_dir(), 'mehse-afis').'.zip';
        $zip = new ZipArchive;
        $zip->open($zipYolu, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        foreach ($tipler as $tip) {
            $afis = config('isg.acil_durum.afisler.'.$tip);

            if (! $afis) {
                continue;
            }

            $yanit = static::afis($firma, $tip, $ebat);

            ob_start();
            $yanit->sendContent();
            $icerik = ob_get_clean();

            $zip->addFromString(Str::slug($afis['ad']).'-'.strtoupper($ebat).'.pdf', $icerik);
        }

        $zip->close();

        $ad = 'acil-durum-afisleri-'.Str::slug($firma->unvan).'-'.strtoupper($ebat).'.zip';

        return response()->streamDownload(function () use ($zipYolu) {
            echo file_get_contents($zipYolu);
            @unlink($zipYolu);
        }, $ad);
    }

    /**
     * isgpratik referansındaki gibi hazır (grafik tabanlı) afiş dosyasının
     * ÜZERİNE firma adını sabit "yakıştırmak" yerine, her indirmede firma
     * bilgi şeridiyle YENİDEN birleştirir — statik dosyada başka bir firmanın
     * adı sabit yazılı kalmaz. Seçilen kağıt ebadına (A4/A3) göre afiş de
     * gerçekten ölçeklenir; A3 yalnızca dosya adında değişmez, fiziksel
     * olarak daha büyük ve baskıya uygun üretilir (setasign/fpdi ile sayfa
     * birleştirme — dompdf tek başına var olan bir PDF'i şablon olarak
     * içe aktaramadığı için).
     */
    private static function hazirAfisiFirmaIleUret(string $kaynakYol, Firma $firma, string $ebat): string
    {
        $a3 = strtolower($ebat) === 'a3';
        $bosluk = 3.0;

        $fpdi = new Fpdi;
        $fpdi->SetAutoPageBreak(false);

        $fpdi->setSourceFile(StreamReader::createByString(file_get_contents($kaynakYol)));
        $afisTpl = $fpdi->importPage(1);
        $kaynakBoyut = $fpdi->getTemplateSize($afisTpl);

        // Afişin kendi doğal yönü korunur (çoğu akış şeması yatay tasarlanır) —
        // dikey bir A4/A3 çerçeveye zorla sığdırmak posteri gereksiz küçültüp
        // üstte/altta boşluk bırakırdı.
        $yatay = ($kaynakBoyut['orientation'] ?? 'P') === 'L';
        $kisaKenar = $a3 ? 297.0 : 210.0;
        $uzunKenar = $a3 ? 420.0 : 297.0;
        $sayfaGenislikMm = $yatay ? $uzunKenar : $kisaKenar;
        $sayfaYukseklikMm = $yatay ? $kisaKenar : $uzunKenar;
        $seritYukseklikMm = $sayfaGenislikMm * 0.086;

        $seritPdf = Pdf::loadView('pdf.acil-durum-afis-serit', [
            'firma' => $firma,
            'cerceveKalinlik' => $a3 ? 3 : 2,
            'puntoUnvan' => $sayfaGenislikMm * 0.062,
            'puntoDetay' => $sayfaGenislikMm * 0.043,
        ])->setPaper([0, 0, static::mmToPt($sayfaGenislikMm), static::mmToPt($seritYukseklikMm)]);

        $fpdi->AddPage($yatay ? 'L' : 'P', [$sayfaGenislikMm, $sayfaYukseklikMm]);

        $fpdi->setSourceFile(StreamReader::createByString($seritPdf->output()));
        $seritTpl = $fpdi->importPage(1);
        $fpdi->useTemplate($seritTpl, 0, 0, $sayfaGenislikMm, $seritYukseklikMm);

        $ustY = $seritYukseklikMm + $bosluk;
        $kalanGenislik = $sayfaGenislikMm - ($bosluk * 2);
        $kalanYukseklik = $sayfaYukseklikMm - $ustY - $bosluk;

        $olcek = min($kalanGenislik / $kaynakBoyut['width'], $kalanYukseklik / $kaynakBoyut['height']);
        $hedefGenislik = $kaynakBoyut['width'] * $olcek;
        $hedefYukseklik = $kaynakBoyut['height'] * $olcek;

        $fpdi->useTemplate(
            $afisTpl,
            ($sayfaGenislikMm - $hedefGenislik) / 2,
            $ustY + (($kalanYukseklik - $hedefYukseklik) / 2),
            $hedefGenislik,
            $hedefYukseklik,
        );

        return $fpdi->Output('S');
    }

    private static function mmToPt(float $mm): float
    {
        return $mm * 2.8346456693;
    }
}
