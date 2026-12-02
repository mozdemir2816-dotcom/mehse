<?php

namespace App\Support;

use App\Models\Firma;
use App\Models\IsEkipmani;
use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Ekipman & Periyodik Kontrol — bir firmaya Excel/CSV'den toplu iş ekipmanı
 * yükleme. Yalnız "Ekipman Adı *" zorunludur; EK-III kalemi, kategori veya tip
 * belirtilmişse katalogla eşleştirilir; yasal standart, periyot, Exproof, kusur
 * ve EKİPNET bilgileri otomatik işlenir.
 */
class EkipmanExcelIceAktarici
{
    private const ALAN_ESLESME = [
        'ekipmanaditanimi' => 'ekipman_adi',
        'ekipmanadi' => 'ekipman_adi',
        'ekipmantanimi' => 'ekipman_adi',
        'ekipman' => 'ekipman_adi',
        'makineadi' => 'ekipman_adi',
        'ekiiikalemi' => 'ek3_kalemi',
        'ek3kalemi' => 'ek3_kalemi',
        'ek3' => 'ek3_kalemi',
        'ekiii' => 'ek3_kalemi',
        'kategori' => 'kategori',
        'ekipmankategorisi' => 'kategori',
        'ekipmantipi' => 'tip',
        'ekipmanturu' => 'tip',
        'tip' => 'tip',
        'turu' => 'tip',
        'serinoplaka' => 'seri_no',
        'serino' => 'seri_no',
        'serinosasiplaka' => 'seri_no',
        'plaka' => 'seri_no',
        'markamodel' => 'marka_model',
        'marka' => 'marka',
        'markasi' => 'marka',
        'model' => 'model',
        'modeli' => 'model',
        'imalatyili' => 'uretim_yili',
        'uretimyili' => 'uretim_yili',
        'yil' => 'uretim_yili',
        'bulundugubolumkonum' => 'konum',
        'konum' => 'konum',
        'bulundugukonumbolum' => 'konum',
        'bolum' => 'bolum',
        'bolumu' => 'bolum',
        'lokasyon' => 'lokasyon',
        'yer' => 'lokasyon',
        'azamibasinc' => 'azami_basinc',
        'basinc' => 'azami_basinc',
        'azamiisletmebasinci' => 'azami_basinc',
        'kapasite' => 'kapasite',
        'kapasiteisletmedegeri' => 'kapasite',
        'kaldirmakapasitesi' => 'kapasite',
        'periyotay' => 'muayene_periyodu_ay',
        'periyot' => 'muayene_periyodu_ay',
        'muayeneperiyoduay' => 'muayene_periyodu_ay',
        'sonmuayenetarihiggaayyyy' => 'son_muayene_tarihi',
        'sonmuayenetarihi' => 'son_muayene_tarihi',
        'sonperiyodikmuayene' => 'son_muayene_tarihi',
        'kontroltarihi' => 'son_muayene_tarihi',
        'muayeneyapankurumkisi' => 'muayene_yapan',
        'muayeneyapan' => 'muayene_yapan',
        'kontroleden' => 'muayene_yapan',
        'kontroluyapanyetkili' => 'muayene_yapan',
        'raporno' => 'rapor_no',
        'ekipnetno' => 'ekipnet_no',
        'ekipnetkayitno' => 'ekipnet_no',
        'ekipnet' => 'ekipnet_no',
        'sonuc' => 'sonuc',
        'sonkontrolunsonucu' => 'sonuc',
        'kusurderecesi' => 'kusur_derecesi',
        'kusur' => 'kusur_derecesi',
        'kusurgiderildi' => 'kusur_giderildi',
        'exproof' => 'exproof',
        'exproofmu' => 'exproof',
        'exproofetiketi' => 'exproof_etiketi',
        'notlar' => 'serbest_not',
        'not' => 'serbest_not',
    ];

    public const SABLON_BASLIKLARI = [
        'Ekipman Adı *',
        'EK-III Kalemi',
        'Ekipman Türü',
        'Marka',
        'Model',
        'Seri No',
        'İmalat Yılı',
        'Bölüm',
        'Lokasyon',
        'Son Muayene Tarihi (GG.AA.YYYY)',
        'Muayene Periyodu (Ay)',
        'Azami Basınç',
        'Kapasite',
        'Sonuç',
        'Kusur Derecesi',
        'Kontrolü Yapan Yetkili',
        'EKİPNET No',
        'Exproof',
        'Exproof Etiketi',
    ];

    /**
     * @return array{basarili: int, guncellenen: int, hatalar: array<int, string>}
     */
    public static function iceAktar(string $dosyaYolu, Firma $firma): array
    {
        ExcelBellek::artir();

        $reader = IOFactory::createReaderForFile($dosyaYolu);
        $reader->setReadDataOnly(true);

        $satirlar = $reader->load($dosyaYolu)
            ->getActiveSheet()
            ->toArray(null, true, false, false);

        if (count($satirlar) < 2) {
            return ['basarili' => 0, 'guncellenen' => 0, 'hatalar' => ['Dosyada veri satırı bulunamadı.']];
        }

        $sutunlar = static::sutunEslestir(array_shift($satirlar));

        if (! in_array('ekipman_adi', $sutunlar, true)) {
            return [
                'basarili' => 0,
                'guncellenen' => 0,
                'hatalar' => ['"Ekipman Adı *" sütunu bulunamadı. Şablonu indirip sütun adlarını kontrol edin.'],
            ];
        }

        $kategoriHaritasi = static::kategoriHaritasi();
        $tipHaritasi = static::tipHaritasi();
        $ek3Kalemler = EkipmanEk3Meta::kalemler();
        $basarili = 0;
        $guncellenen = 0;
        $hatalar = [];

        foreach ($satirlar as $i => $satir) {
            $satirNo = $i + 2;

            if (static::satirBosMu($satir)) {
                continue;
            }

            $veri = static::satiriEslestir($satir, $sutunlar);

            if (blank($veri['ekipman_adi'] ?? null)) {
                $hatalar[] = "Satır {$satirNo}: Ekipman Adı boş, atlandı.";

                continue;
            }

            try {
                $tipNorm = static::normalize($veri['tip'] ?? $veri['ekipman_adi']);
                $tanimliTip = $tipHaritasi[$tipNorm] ?? null;

                $ek3Kod = EkipmanEk3Meta::metindenKodBul($veri['ek3_kalemi'] ?? null)
                    ?? EkipmanEk3Meta::metindenKodBul($veri['kategori'] ?? null)
                    ?? EkipmanEk3Meta::metindenKodBul($veri['tip'] ?? null)
                    ?? EkipmanEk3Meta::metindenKodBul($veri['ekipman_adi']);

                $ek3Bilgi = $ek3Kod ? ($ek3Kalemler[$ek3Kod] ?? null) : null;

                $kategoriAnahtar = $kategoriHaritasi[static::normalize($veri['kategori'] ?? '')]
                    ?? ($ek3Bilgi['kategori'] ?? ($tanimliTip['kategori'] ?? 'kaldirma_iletme'));

                $kategoriAdi = config("isg.periyodik_kontrol.kategoriler.{$kategoriAnahtar}.ad", 'Kaldırma & İletme Araçları');
                $periyotAy = (int) (($veri['muayene_periyodu_ay'] ?? null) ?: ($ek3Bilgi['periyot_ay'] ?? ($tanimliTip['periyot_ay'] ?? 12)));
                $sonMuayene = $veri['son_muayene_tarihi'] ?? null;

                $markaModel = $veri['marka_model'] ?? null;
                if (blank($markaModel) && (filled($veri['marka'] ?? null) || filled($veri['model'] ?? null))) {
                    $markaModel = collect([$veri['marka'] ?? null, $veri['model'] ?? null])->filter()->implode(' / ');
                }

                $konum = $veri['konum'] ?? null;
                if (blank($konum) && (filled($veri['bolum'] ?? null) || filled($veri['lokasyon'] ?? null))) {
                    $konum = collect([$veri['bolum'] ?? null, $veri['lokasyon'] ?? null])->filter()->implode(' / ');
                }

                $kapasiteBirlesik = collect([$veri['azami_basinc'] ?? null, $veri['kapasite'] ?? null])
                    ->filter()
                    ->implode(' · ') ?: null;

                $sonuc = static::sonucCoz($veri['sonuc'] ?? null, $sonMuayene !== null);
                $kusur = static::kusurCoz($veri['kusur_derecesi'] ?? null);
                if ($kusur === 'agir' && blank($veri['kusur_giderildi'] ?? null)) {
                    $sonuc = 'uygun_degil';
                }

                $exproof = static::exproofCoz($veri['exproof'] ?? null);

                $notlar = EkipmanEk3Meta::birlestir([
                    'ek3_kalemi' => $ek3Kod ?? EkipmanEk3Meta::kategoridenKod($kategoriAnahtar, $veri['tip'] ?? null),
                    'exproof' => $exproof,
                    'exproof_etiketi' => $veri['exproof_etiketi'] ?? '',
                    'kusur_derecesi' => $kusur,
                    'kusur_giderildi' => $veri['kusur_giderildi'] ?? null,
                    'ekipnet_no' => $veri['ekipnet_no'] ?? '',
                    'azami_basinc' => $veri['azami_basinc'] ?? '',
                    'kapasite_degeri' => $veri['kapasite'] ?? '',
                    'bolum' => $veri['bolum'] ?? '',
                    'lokasyon' => $veri['lokasyon'] ?? '',
                ], $veri['serbest_not'] ?? null);

                $kayitVerisi = [
                    'firma_id' => $firma->id,
                    'kategori' => $kategoriAnahtar,
                    'kategori_adi' => $kategoriAdi,
                    'ekipman_adi' => $veri['ekipman_adi'],
                    'tip' => $ek3Bilgi['tip'] ?? ($tanimliTip['ad'] ?? ($veri['tip'] ?? $veri['ekipman_adi'])),
                    'seri_no' => $veri['seri_no'] ?? null,
                    'marka_model' => $markaModel,
                    'uretim_yili' => isset($veri['uretim_yili']) ? (int) $veri['uretim_yili'] : null,
                    'konum' => $konum,
                    'kapasite' => $kapasiteBirlesik,
                    'yasal_standart' => $tanimliTip['standart'] ?? ($ek3Bilgi['standart'] ?? null),
                    'deney_test' => $tanimliTip['deney'] ?? null,
                    'muayene_periyodu_ay' => max(1, $periyotAy),
                    'son_muayene_tarihi' => $sonMuayene,
                    'muayene_yapan' => $veri['muayene_yapan'] ?? null,
                    'rapor_no' => $veri['rapor_no'] ?? ($veri['ekipnet_no'] ?? null),
                    'sonuc' => $sonuc,
                    'ozel_notlar' => $notlar,
                    'aktif' => true,
                ];

                $mevcut = filled($kayitVerisi['seri_no'])
                    ? IsEkipmani::where('firma_id', $firma->id)->where('seri_no', $kayitVerisi['seri_no'])->first()
                    : IsEkipmani::where('firma_id', $firma->id)->where('ekipman_adi', $kayitVerisi['ekipman_adi'])->first();

                if ($mevcut) {
                    $mevcut->update(array_filter($kayitVerisi, fn ($v) => $v !== null));
                    $guncellenen++;
                } else {
                    IsEkipmani::create($kayitVerisi);
                    $basarili++;
                }
            } catch (Throwable $e) {
                $hatalar[] = "Satır {$satirNo}: {$e->getMessage()}";
            }
        }

        return ['basarili' => $basarili, 'guncellenen' => $guncellenen, 'hatalar' => $hatalar];
    }

    public static function sablonIndir(): StreamedResponse
    {
        $kitap = new Spreadsheet;
        $sayfa = $kitap->getActiveSheet();
        $sayfa->setTitle('EKİPMAN LİSTESİ');
        $sayfa->fromArray(static::SABLON_BASLIKLARI, null, 'A1');

        $sayfa->fromArray([
            'Dizel Forklift 3 Ton',
            'T2_KALDIRMA_ILETME',
            'Forklift',
            'Linde',
            'H30D',
            'FRK-2024-001',
            '2024',
            'Lojistik',
            'Ana Depo',
            now()->subMonths(2)->format('d.m.Y'),
            '12',
            '',
            '3000 kg',
            'Uygun',
            '',
            'TÜRKAK Akredite Muayene A.Ş.',
            'K19004521',
            'Hayır',
            '',
        ], null, 'A2');

        $sayfa->fromArray([
            'Vidalı Kompresör & Hava Tankı 500 Lt',
            'T1_BASINCLI_KAP',
            'Kompresör & Hava Tankı',
            'Atlas Copco',
            'GX7',
            'KMP-2023-088',
            '2023',
            'Üretim',
            'Kompresör Odası',
            now()->subMonths(4)->format('d.m.Y'),
            '12',
            '10 bar',
            '500 Litre',
            'Uygun',
            '',
            'TÜRKAK Akredite Muayene A.Ş.',
            'K19004522',
            'Evet',
            'Ex II 2G Ex db IIB T4',
        ], null, 'A3');

        $sonSutun = Coordinate::stringFromColumnIndex(count(static::SABLON_BASLIKLARI));
        $sayfa->getStyle("A1:{$sonSutun}1")->getFont()->setBold(true);
        $sayfa->getStyle("A1:{$sonSutun}1")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('CCFBF1');
        $sayfa->getStyle('F:F')->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
        $sayfa->getStyle('Q:Q')->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
        $sayfa->freezePane('A2');

        for ($c = 1; $c <= count(static::SABLON_BASLIKLARI); $c++) {
            $sayfa->getColumnDimension(Coordinate::stringFromColumnIndex($c))->setAutoSize(true);
        }

        $yazici = new Xlsx($kitap);

        return response()->streamDownload(function () use ($yazici) {
            $yazici->save('php://output');
        }, 'ekipman-toplu-yukleme-sablonu.xlsx');
    }

    /** @return array<int, string|null> */
    private static function sutunEslestir(array $baslikSatiri): array
    {
        $sutunlar = [];

        foreach ($baslikSatiri as $i => $baslik) {
            $sutunlar[$i] = self::ALAN_ESLESME[static::normalize((string) $baslik)] ?? null;
        }

        return $sutunlar;
    }

    /** @return array<string, mixed> */
    private static function satiriEslestir(array $satir, array $sutunlar): array
    {
        $veri = [];

        foreach ($sutunlar as $i => $alan) {
            if ($alan === null) {
                continue;
            }

            $deger = is_string($satir[$i] ?? null) ? trim($satir[$i]) : ($satir[$i] ?? null);

            if ($deger === '' || $deger === null) {
                continue;
            }

            $veri[$alan] = match ($alan) {
                'son_muayene_tarihi', 'kusur_giderildi' => static::tarihCoz($deger),
                'muayene_periyodu_ay' => (int) preg_replace('/\D/', '', (string) $deger) ?: 12,
                'uretim_yili' => (int) preg_replace('/\D/', '', (string) $deger) ?: null,
                default => is_string($deger) ? $deger : (string) $deger,
            };
        }

        return $veri;
    }

    private static function sonucCoz(?string $deger, bool $tarihVar): string
    {
        $n = static::normalize((string) $deger);

        return match (true) {
            str_contains($n, 'uygundegil') || str_contains($n, 'kullanilamaz') || str_contains($n, 'red') => 'uygun_degil',
            str_contains($n, 'sartli') || str_contains($n, 'kismi') => 'sartli',
            str_contains($n, 'uygun') => 'uygun',
            str_contains($n, 'bekliyor') => 'bekliyor',
            default => $tarihVar ? 'uygun' : 'bekliyor',
        };
    }

    private static function kusurCoz(?string $deger): string
    {
        $n = static::normalize((string) $deger);

        return match (true) {
            str_contains($n, 'agir') => 'agir',
            str_contains($n, 'hafif') => 'hafif',
            default => '',
        };
    }

    private static function exproofCoz(?string $deger): string
    {
        $n = static::normalize((string) $deger);

        return match (true) {
            in_array($n, ['evet', 'e', '1', 'true', 'var', 'ex'], true) => 'evet',
            in_array($n, ['hayir', 'h', '0', 'false', 'yok'], true) => 'hayir',
            default => '',
        };
    }

    private static function tarihCoz(mixed $deger): ?string
    {
        try {
            if (is_numeric($deger)) {
                return Date::excelToDateTimeObject((float) $deger)->format('Y-m-d');
            }

            return Carbon::parse((string) $deger)->toDateString();
        } catch (Throwable) {
            return null;
        }
    }

    /** @return array<string, string> */
    private static function kategoriHaritasi(): array
    {
        $harita = [];

        foreach (config('isg.periyodik_kontrol.kategoriler', []) as $anahtar => $bilgi) {
            $harita[static::normalize($anahtar)] = $anahtar;
            $harita[static::normalize($bilgi['ad'] ?? '')] = $anahtar;
        }

        return $harita;
    }

    /** @return array<string, array{kategori: string, ad: string, standart: ?string, deney: ?string, periyot_ay: int}> */
    private static function tipHaritasi(): array
    {
        $harita = [];

        foreach (config('isg.periyodik_kontrol.tipler', []) as $kategori => $tipler) {
            foreach ($tipler as $t) {
                $harita[static::normalize($t['ad'])] = [
                    'kategori' => $kategori,
                    'ad' => $t['ad'],
                    'standart' => $t['standart'] ?? null,
                    'deney' => $t['deney'] ?? null,
                    'periyot_ay' => (int) ($t['periyot_ay'] ?? 12),
                ];
            }
        }

        return $harita;
    }

    private static function satirBosMu(array $satir): bool
    {
        return collect($satir)->every(fn ($h) => blank(is_string($h) ? trim($h) : $h));
    }

    private static function normalize(string $metin): string
    {
        $metin = strtr($metin, [
            'Ç' => 'c', 'ç' => 'c', 'Ğ' => 'g', 'ğ' => 'g', 'İ' => 'i', 'I' => 'i', 'ı' => 'i',
            'Ö' => 'o', 'ö' => 'o', 'Ş' => 's', 'ş' => 's', 'Ü' => 'u', 'ü' => 'u',
        ]);
        $metin = mb_strtolower($metin);

        return preg_replace('/[^a-z0-9]/', '', $metin) ?? '';
    }
}
