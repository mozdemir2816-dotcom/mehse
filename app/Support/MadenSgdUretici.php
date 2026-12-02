<?php

namespace App\Support;

use App\Models\Firma;
use App\Models\MadenSgDokumani;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Support\Str;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\SimpleType\Jc;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Maden İşyerleri Sağlık ve Güvenlik Dokümanı (SGD — PDF & Word),
 * Maden Yönerge Şablonları Kitapçığı (PDF) ve
 * Oksijenli Ferdi Kurtarıcı (ÖFK) Envanter & Zimmet Tutanağı (PDF).
 */
class MadenSgdUretici
{
    /**
     * Maden İşyerlerinde İSG Yönetmeliği kapsamındaki 7 başlıklı yönerge şablonu.
     *
     * @return array<int, array{kod: string, baslik: string, dayanak: string, icerik: string}>
     */
    public static function varsayilanYonergeler(string $ocakTuru = 'acik_ocak'): array
    {
        $yeralti = in_array($ocakTuru, ['yeralti_komur', 'yeralti_metalik'], true);

        return [
            [
                'kod' => 'havalandirma_gaz',
                'baslik' => '1. Havalandırma ve Gaz Ölçüm Yönergesi',
                'dayanak' => $yeralti ? 'Maden İSG Yön. Ek-3 m.8 & m.10 (RG 21.07.2026 değişikliği dahil)' : 'Maden İSG Yön. Ek-1 & Ek-2',
                'icerik' => $yeralti
                    ? 'Yeraltı çalışma mahallerinde oksijen oranı %19\'un altına düşemez; metan (CH4) %1\'de ateşleme yasaklanır, %1,5\'te elektrik kesilir ve %2\'de ocak derhal tahliye edilir. CO (50 ppm), CO2 (%0,5) ve H2S (8 saatlik çalışma için en çok 20 ppm) merkezi gaz izleme sensörleri ve portatif detektörlerle sağlık ve güvenlik dokümanındaki sıklıkta ölçülüp havalandırma defterine kaydedilir. Grizulu ocaklarda ana havalandırma fanına eşdeğer yedek fan bulundurulur ve yedek fanın devreye girme testi en geç ayda bir yapılıp kaydedilir; tali havalandırma fanının yedeği kuruluma hazır halde fanın yanında tutulur (RG 21.07.2026/33316).'
                    : 'Açık ocak ve kırma-eleme tesislerinde solunabilir kristal silika tozu ve egzoz gazlarına karşı ıslak delme, sulama, toz bastırma ve periyodik kişisel maruziyet ölçümleri yürütülür.',
            ],
            [
                'kod' => 'tahkimat_sev',
                'baslik' => '2. Tahkimat ve Şev Stabilitesi Yönergesi',
                'dayanak' => 'Maden İSG Yön. Ek-2 / Ek-3',
                'icerik' => $yeralti
                    ? 'Her arında jeolojik yapıya uygun tahkimat planı uygulanır; vardiya başlangıcında tavan yoklaması (kavlak sökümü) yapılmadan çalışmaya başlanmaz. Tahkimat aralığı ve malzeme standartları daimi nezaretçi onayına tabidir.'
                    : 'Açık ocak basamak yüksekliği, basamak genişliği ve genel şev açısı jeoteknik rapora uygun tutulur. Yağış, don çözülmesi ve patlatma sonrası şev yüzeyi kontrol edilmeden iş makinesi ve personel yaklaştırılmaz.',
            ],
            [
                'kod' => 'patlayici',
                'baslik' => '3. Patlayıcı Madde Nakliyat, Doldurma ve Ateşleme Yönergesi',
                'dayanak' => 'Maden İSG Yön. Ek-1 & 87/12028 Tüzük',
                'icerik' => 'Patlayıcı maddeler yalnızca ateşleyici yeterlilik belgesine sahip yetkili personelce taşınır ve doldurulur. Ateşleme öncesi emniyet mesafesi boşaltılır, sesli ikaz verilir; patlamamış delik (ateş almamış lağım) kontrol süresi dolmadan sahaya girilmez.',
            ],
            [
                'kod' => 'nakliyat_makine',
                'baslik' => '4. Nakliyat, İş Makinesi ve Konveyör Güvenliği Yönergesi',
                'dayanak' => 'Maden İSG Yön. Ek-1 & Ek-2',
                'icerik' => 'Ocak içi nakliye yollarında tek yön/geçiş üstünlüğü, kenar güvenlik bermleri (tekerlek yarıçapı yüksekliğinde), hız sınırları, geri vites sesli/ışıklı ikazları ve bant konveyör acil durdurma çekme halatları (ripcord) sürekli çalışır durumda tutulur.',
            ],
            [
                'kod' => 'siginma_hayat_hatti',
                'baslik' => '5. Sığınma Odası, Hayat Hattı ve Acil Tahliye Yönergesi',
                'dayanak' => 'Maden İSG Yön. Ek-1, Ek-3 m.18 & 6331 m.11',
                'icerik' => $yeralti
                    ? 'Yeraltı galerilerinde kesintisiz konik yön göstergeli hayat hattı tesis edilir; sığınma odası / temiz hava istasyonları en az 36 saatlik solunabilir hava, haberleşme ve ilkyardım donanımıyla hazır tutulur. Maden tatbikatları en geç 6 ayda bir yapılır.'
                    : 'Açık ocakta toplanma alanları, heyelan/kaya düşmesi tehlike zonları dışı olarak işaretlenir; telsiz haberleşme sağlanır ve acil durum tatbikatı en geç 6 ayda bir yapılır.',
            ],
            [
                'kod' => 'ofk_kullanim',
                'baslik' => '6. Oksijenli Ferdi Kurtarıcı (ÖFK) Kullanım, Bakım ve Değişim Yönergesi',
                'dayanak' => 'Maden İSG Yön. Ek Madde 1 & Ek-3 m.10.12',
                'icerik' => 'Yeraltına inen her çalışan ve ziyaretçiye EN 13794 standardına uygun, mührü sağlam, son kullanma tarihi geçmemiş, kaçış süresini karşılayacak kapasitede Oksijenli Ferdi Kurtarıcı (ÖFK) zimmetle verilir; uygulamalı takma eğitimi en geç 6 ayda bir tekrarlanır (işyeri kuralı) ve kaçış hızı/süresi hesabına göre değişim istasyonları planlanır.',
            ],
            [
                'kod' => 'yangin_su_baskini',
                'baslik' => '7. Yangın, Grizu, Kömür Tozu Patlaması ve Su Baskını Müdahale Yönergesi',
                'dayanak' => 'Maden İSG Yön. Ek-3 m.11 & m.12',
                'icerik' => 'Yangın algılama, su barajları/taş tozu barajları, alev sızdırmaz (Ex-proof) elektrik tesisatı ve su tahliye pompaları yedekli çalıştırılır. Yeraltı kömür ocaklarında su ve eski imalat birikmesine karşı ilerleme yönünde en az 25 metrelik kontrol sondajı yapılır ve her 10 metre ilerlemede (15 metre topuk kalacak şekilde) tekrarlanır; tahlisiye ekibi 7/24 hazır tutulur.',
            ],
        ];
    }

    /** @return array<string, string> */
    public static function varsayilanPlanlar(string $ocakTuru = 'acik_ocak'): array
    {
        $yeralti = in_array($ocakTuru, ['yeralti_komur', 'yeralti_metalik'], true);

        return [
            'havalandirma_plani' => $yeralti
                ? 'Ana havalandırma fanı yedek güç sistemine bağlıdır; grizulu ocaklarda eşdeğer yedek fan bulunur ve devreye girme testi en geç ayda bir kaydedilir. Tali fanın yedeği fanın yanında kuruluma hazır tutulur. Hava hızı 0,5 m/s altına düşmez; ölçümler havalandırma defterine işlenir (RG 21.07.2026/33316).'
                : 'Doğal havalandırma ile birlikte kırma-eleme ve delme noktalarında sulu toz bastırma / lokal aspirasyon uygulanır.',
            'gaz_olcum_plani' => $yeralti
                ? 'Merkezi gaz izleme sistemi (CH4, CO, O2, H2S) + her vardiya kalibrasyonlu el detektörleri ile ölçüm ve kayıt.'
                : 'Kapalı galeri, silo veya yakıt tankı bakım çalışmalarında giriş öncesi 4-gaz ölçümü yapılır.',
            'tahkimat_plani' => $yeralti
                ? 'Jeomekanik etüde uygun çelik bağ / kaya bulonu / püskürtme beton tahkimat standartları ve günlük tavan kontrolü.'
                : 'Basamak yüksekliği ve şev açıları onaylı işletme projesine uygun tutulur; günlük şev ve çatlak gözlemi yapılır.',
            'patlayici_plani' => 'Ruhsatlı depo veya günlük sevkiyat izni, yetkili ateşleyici, emniyet çemberi ve patlatma defteri kaydı.',
            'siginma_odasi_bilgisi' => $yeralti
                ? 'Tesis içi sabit/mobil sığınma odası ve temiz hava değişim istasyonları mevcuttur; aylık basınç/CO2 tutucu kontrolü yapılır.'
                : 'Açık ocak için güvenli bölgede işaretli Acil Toplanma Alanı ve ilkyardım/revir konteyneri mevcuttur.',
            'hayat_hatti_bilgisi' => $yeralti
                ? 'Tüm yeraltı kaçış yollarında konik yön göstergeli, fosforlu ve ısıya dayanıklı hayat hattı kesintisiz tesis edilmiştir.'
                : 'Açık ocak araç ve yaya kaçış yolları reflektörlü levhalarla işaretlenmiş, bariyer ve berm ile ayrılmıştır.',
        ];
    }

    /**
     * ÖFK envanter özeti: toplam, geçerli, 30 gün içinde dolan, süresi geçen, SKT girilmemiş.
     *
     * @param  array<int, array<string, mixed>>  $envanter
     * @return array{toplam: int, gecerli: int, yaklasan: int, dolmus: int, sktsiz: int}
     */
    public static function ofkOzeti(array $envanter): array
    {
        $bugun = Carbon::today();
        $gecerli = 0;
        $yaklasan = 0;
        $dolmus = 0;
        $sktsiz = 0;

        foreach ($envanter as $kalem) {
            if (empty($kalem['skt'])) {
                $sktsiz++;

                continue;
            }
            $skt = Carbon::parse((string) $kalem['skt'])->startOfDay();
            $gun = (int) $bugun->diffInDays($skt, false);
            if ($gun < 0) {
                $dolmus++;
            } elseif ($gun <= 30) {
                $yaklasan++;
            } else {
                $gecerli++;
            }
        }

        return ['toplam' => count($envanter), 'gecerli' => $gecerli, 'yaklasan' => $yaklasan, 'dolmus' => $dolmus, 'sktsiz' => $sktsiz];
    }

    public static function sgdPdf(MadenSgDokumani $doc): StreamedResponse
    {
        $doc->loadMissing(['firma.igu', 'firma.isyeriHekimi']);

        $pdf = Pdf::loadView('pdf.maden-sgd', [
            'doc' => $doc,
            'firma' => $doc->firma,
            'ofkOzet' => static::ofkOzeti($doc->ofk_envanter ?: []),
        ])->setPaper('a4');

        $ad = 'maden-sgd-'.Str::slug($doc->firma?->unvan ?: 'maden').'-rev'.$doc->revizyon_no.'.pdf';

        return response()->streamDownload(fn () => print ($pdf->output()), $ad);
    }

    public static function yonergelerPdf(MadenSgDokumani $doc): StreamedResponse
    {
        $doc->loadMissing('firma');

        $pdf = Pdf::loadView('pdf.maden-yonergeler', [
            'doc' => $doc,
            'firma' => $doc->firma,
        ])->setPaper('a4');

        $ad = 'maden-7-zorunlu-yonerge-'.Str::slug($doc->firma?->unvan ?: 'maden').'.pdf';

        return response()->streamDownload(fn () => print ($pdf->output()), $ad);
    }

    public static function ofkZimmetPdf(MadenSgDokumani $doc): StreamedResponse
    {
        $doc->loadMissing('firma');

        $pdf = Pdf::loadView('pdf.maden-ofk-zimmet', [
            'doc' => $doc,
            'firma' => $doc->firma,
            'ofkOzet' => static::ofkOzeti($doc->ofk_envanter ?: []),
        ])->setPaper('a4', 'landscape');

        $ad = 'maden-ofk-envanter-zimmet-'.Str::slug($doc->firma?->unvan ?: 'maden').'.pdf';

        return response()->streamDownload(fn () => print ($pdf->output()), $ad);
    }

    public static function sgdWord(MadenSgDokumani $doc): StreamedResponse
    {
        $doc->loadMissing(['firma.igu', 'firma.isyeriHekimi']);
        $firma = $doc->firma;

        $phpWord = new PhpWord;
        $phpWord->setDefaultFontName('Calibri');
        $phpWord->setDefaultFontSize(10);

        $section = $phpWord->addSection(['marginTop' => 800, 'marginBottom' => 800, 'marginLeft' => 900, 'marginRight' => 900]);
        $baslik = ['bold' => true, 'size' => 14, 'color' => '7C2D12'];
        $bolum = ['bold' => true, 'size' => 11, 'color' => '7C2D12'];
        $kalin = ['bold' => true];
        $tabloStil = ['borderSize' => 6, 'borderColor' => '999999', 'cellMargin' => 60];

        $section->addText('MADEN İŞYERİ SAĞLIK VE GÜVENLİK DOKÜMANI (SGD)', $baslik, ['alignment' => Jc::CENTER, 'spaceAfter' => 30]);
        $section->addText('(Maden İşyerlerinde İş Sağlığı ve Güvenliği Yönetmeliği — 19.09.2013 / 28770 RG)', ['size' => 9, 'color' => '555555'], ['alignment' => Jc::CENTER, 'spaceAfter' => 140]);

        $kunye = $section->addTable($tabloStil);
        foreach ([
            ['Belge No / Revizyon / Durum', "{$doc->belge_no} / Rev.{$doc->revizyon_no} / {$doc->durumEtiketi()}"],
            ['İşletme / Ocak Adı', $doc->ocak_adi ?: ($firma?->unvan ?: '—')],
            ['Ocak Türü / Ruhsat No', $doc->ocakTuruEtiketi().' / '.($doc->ruhsat_no ?: '—')],
            ['SGK Sicil No / Çalışan Sayısı', ($firma?->sgk_sicil_no ?: '—').' / '.($doc->calisan_sayisi ?: ($firma?->calisan_sayisi ?: '—')).' çalışan'],
            ['Daimi Nezaretçi / Teknik Nezaretçi', ($doc->daimi_nezaretci ?: '—').' / '.($doc->teknik_nezaretci ?: '—')],
            ['İSG Uzmanı / İşyeri Hekimi', ($doc->igu_adi ?: '—').' / '.($doc->isyeri_hekimi_adi ?: '—')],
            ['Hazırlama / Geçerlilik Tarihi', ($doc->hazirlama_tarihi?->format('d.m.Y') ?? '—').' / '.($doc->gecerlilik_tarihi?->format('d.m.Y') ?? '—')],
        ] as [$k, $v]) {
            $kunye->addRow();
            $kunye->addCell(3300, ['bgColor' => 'FFEDD5'])->addText($k, $kalin, ['spaceAfter' => 0]);
            $kunye->addCell(6300)->addText((string) $v, [], ['spaceAfter' => 0]);
        }

        foreach ([
            '1. HAVALANDIRMA PLANI' => $doc->havalandirma_plani,
            '2. GAZ ÖLÇÜM VE İZLEME PLANI' => $doc->gaz_olcum_plani,
            '3. TAHKİMAT VE ŞEV STABİLİTESİ PLANI' => $doc->tahkimat_plani,
            '4. PATLAYICI MADDE VE ATEŞLEME PLANI' => $doc->patlayici_plani,
            '5. SIĞINMA ODASI / TEMİZ HAVA İSTASYONU' => $doc->siginma_odasi_bilgisi,
            '6. HAYAT HATTI VE ACİL KAÇIŞ DÜZENİ' => $doc->hayat_hatti_bilgisi,
        ] as $b => $icerik) {
            $section->addTextBreak(1);
            $section->addText($b, $bolum, ['spaceAfter' => 40]);
            $section->addText(trim((string) $icerik) ?: '—', [], ['alignment' => Jc::BOTH, 'spaceAfter' => 40]);
        }

        $section->addTextBreak(1);
        $section->addText('7. MADEN İŞYERİ YÖNERGELERİ', $bolum, ['spaceAfter' => 60]);
        foreach (($doc->yonergeler ?: []) as $y) {
            $section->addText(($y['baslik'] ?? 'Yönerge').(! empty($y['dayanak']) ? ' ('.$y['dayanak'].')' : ''), $kalin, ['spaceAfter' => 20]);
            $section->addText((string) ($y['icerik'] ?? '—'), ['size' => 9.5], ['alignment' => Jc::BOTH, 'spaceAfter' => 70]);
        }

        if (! empty($doc->ofk_envanter)) {
            $section->addTextBreak(1);
            $section->addText('8. OKSİJENLİ FERDİ KURTARICI (ÖFK) ENVANTER & ZİMMET LİSTESİ', $bolum, ['spaceAfter' => 60]);
            $t = $section->addTable($tabloStil);
            $t->addRow();
            foreach ([['Seri No', 1600], ['Marka / Model', 2000], ['Lot / Parti', 1300], ['SKT', 1300], ['Zimmetli Çalışan', 2200], ['Durum', 1200]] as [$h, $w]) {
                $t->addCell($w, ['bgColor' => '7C2D12'])->addText($h, ['bold' => true, 'color' => 'FFFFFF', 'size' => 8.5], ['spaceAfter' => 0]);
            }
            foreach ($doc->ofk_envanter as $o) {
                $t->addRow();
                $t->addCell(1600)->addText((string) ($o['seri_no'] ?? '—'), $kalin, ['spaceAfter' => 0]);
                $t->addCell(2000)->addText((string) ($o['marka_model'] ?? '—'), [], ['spaceAfter' => 0]);
                $t->addCell(1300)->addText((string) ($o['lot_no'] ?? '—'), [], ['spaceAfter' => 0]);
                $t->addCell(1300)->addText(! empty($o['skt']) ? Carbon::parse((string) $o['skt'])->format('d.m.Y') : '—', [], ['spaceAfter' => 0]);
                $t->addCell(2200)->addText((string) ($o['calisan'] ?? '—'), [], ['spaceAfter' => 0]);
                $t->addCell(1200)->addText((string) ($o['durum'] ?? 'Aktif'), [], ['spaceAfter' => 0]);
            }
        }

        $section->addTextBreak(2);
        $imza = $section->addTable(['borderSize' => 0, 'cellMargin' => 60]);
        $imza->addRow();
        $imza->addCell(3200)->addText("DAİMİ NEZARETÇİ\n".($doc->daimi_nezaretci ?: '........................')."\nİmza", ['size' => 9], ['alignment' => Jc::CENTER]);
        $imza->addCell(3200)->addText("İŞ GÜVENLİĞİ UZMANI\n".($doc->igu_adi ?: '........................')."\nİmza", ['size' => 9], ['alignment' => Jc::CENTER]);
        $imza->addCell(3200)->addText("İŞVEREN / VEKİLİ\n".($doc->isveren_adi ?: '........................')."\nKaşe / İmza", ['size' => 9], ['alignment' => Jc::CENTER]);

        $gecici = tempnam(sys_get_temp_dir(), 'mehse-maden-sgd').'.docx';
        IOFactory::createWriter($phpWord, 'Word2007')->save($gecici);

        $ad = 'maden-sgd-'.Str::slug($firma?->unvan ?: 'maden').'-rev'.$doc->revizyon_no.'.docx';

        return response()->streamDownload(function () use ($gecici) {
            echo file_get_contents($gecici);
            @unlink($gecici);
        }, $ad, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ]);
    }
}
