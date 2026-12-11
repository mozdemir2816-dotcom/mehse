<?php

namespace App\Support;

use App\Models\ArsivDosya;
use App\Models\Firma;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelTarih;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Arşiv > Uyum Tablosu için Excel ile toplu kayıt — site denetimi 22.11 madde 17 (11.12.2026).
 *
 * Şablon, Uyum Tablosu'nun aynısıdır: satırlar firmalar, sütunlar takipli belge türleri; 1. satır görünen ad,
 * 2. satır (gizli) kategori anahtarı, A sütunu (gizli) firma no. Kullanıcı elindeki belgenin TARİHİNİ hücreye
 * yazar (yıllık plan / rapor için yalnız yıl da olur). Her dolu hücre için arşive "dosyada" kayıt açılır ve
 * dosya olarak tek sayfalık "belge kaydı" PDF'i konur (asıl belge firmanın fiziksel İSG dosyasındadır).
 * Aynı firma + tür + tarih (yıllıklarda yıl) zaten varsa atlanır.
 */
class ArsivTopluExcel
{
    public const EN_COK_SATIR = 500;

    /** @return array<string, array<string, mixed>> takipli kategoriler (Uyum Tablosu ile aynı) */
    public static function kategoriler(array $haric = []): array
    {
        return collect(config('arsiv.kategoriler', []))
            ->filter(fn (array $k, string $a) => ($k['kural'] ?? 'kayit') !== 'kayit' && ! in_array($a, $haric, true))
            ->all();
    }

    public static function sablonIndir(int $userId, array $haric = []): StreamedResponse
    {
        $kategoriler = static::kategoriler($haric);
        $firmalar = Firma::query()->where('user_id', $userId)->where('aktif', true)->orderBy('unvan')->get(['id', 'unvan']);

        $kitap = new Spreadsheet;
        $sayfa = $kitap->getActiveSheet();
        $sayfa->setTitle('Uyum Tablosu');
        $sayfa->fromArray(array_merge(['Firma No', 'Firma'], array_map(fn ($k) => $k['ad'], array_values($kategoriler))), null, 'A1');
        $sayfa->fromArray(array_merge(['#', '#'], array_keys($kategoriler)), null, 'A2');
        $sayfa->getRowDimension(2)->setVisible(false);
        $sayfa->getColumnDimension('A')->setVisible(false);
        $sayfa->getColumnDimension('B')->setWidth(42);
        $sayfa->getStyle('1:1')->getFont()->setBold(true);
        $sayfa->getStyle('1:1')->getAlignment()->setWrapText(true);
        $sayfa->getRowDimension(1)->setRowHeight(48);
        $sayfa->freezePane('C3');

        $satir = 3;
        foreach ($firmalar as $f) {
            $sayfa->setCellValue('A'.$satir, $f->id);
            $sayfa->setCellValue('B'.$satir, $f->unvan);
            $satir++;
        }
        for ($i = 0; $i < count($kategoriler); $i++) {
            $sayfa->getColumnDimensionByColumn($i + 3)->setWidth(16);
        }

        $not = $kitap->createSheet()->setTitle('Nasıl doldurulur');
        $not->fromArray([
            ['Excel ile toplu arşiv kaydı'],
            ['1. Elinizdeki belgenin tarihini ilgili firma satırına ve belge sütununa yazın (gg.aa.yyyy, örn. 15.03.2026).'],
            ['2. Yıllık çalışma / eğitim planı ve yıllık değerlendirme raporu için yalnız yıl da yazabilirsiniz (örn. 2026).'],
            ['3. Boş hücreler atlanır. Gizli satır ve sütunları (firma no, belge türü kodu) silmeyin.'],
            ['4. Her dolu hücre arşive "dosyada" kaydı olarak eklenir; asıl belgenin taramasını sonradan arşive ayrıca yükleyebilirsiniz.'],
            ['5. Aynı firma, belge türü ve tarihte kayıt zaten varsa tekrar eklenmez.'],
        ], null, 'A1');
        $not->getColumnDimension('A')->setWidth(120);
        $not->getStyle('A1')->getFont()->setBold(true);
        $kitap->setActiveSheetIndex(0);

        $yazici = new Xlsx($kitap);

        return response()->streamDownload(fn () => $yazici->save('php://output'), 'arsiv-uyum-tablosu-sablonu.xlsx');
    }

    /**
     * @return array{eklenen: int, atlanan: int, hatalar: array<int, string>}
     */
    public static function iceAktar(string $yol, int $userId, array $haric = []): array
    {
        ExcelBellek::artir();
        $sonuc = ['eklenen' => 0, 'atlanan' => 0, 'hatalar' => []];

        try {
            $sayfa = IOFactory::load($yol)->getSheet(0);
        } catch (Throwable) {
            $sonuc['hatalar'][] = 'Dosya okunamadı. Sitedeki "Excel şablonu indir" ile alınan dosyayı kullanın.';

            return $sonuc;
        }

        $kategoriler = static::kategoriler($haric);
        $satirlar = $sayfa->toArray(null, false, false, false);
        $anahtarlar = $satirlar[1] ?? [];
        if (($anahtarlar[0] ?? null) !== '#' || ! array_intersect(array_keys($kategoriler), $anahtarlar)) {
            $sonuc['hatalar'][] = 'Şablon tanınmadı (gizli 2. satır silinmiş olabilir). "Excel şablonu indir" ile yeni şablon alın.';

            return $sonuc;
        }

        $firmalar = Firma::query()->where('user_id', $userId)->get()->keyBy('id');
        $mevcut = ArsivDosya::query()->whereIn('firma_id', $firmalar->keys())->where('aktif', true)->get(['firma_id', 'kategori', 'baslangic_tarihi', 'yil']);

        foreach (array_slice($satirlar, 2, self::EN_COK_SATIR, true) as $no => $satir) {
            $excelSatir = $no + 1;
            $firma = $firmalar->get((int) ($satir[0] ?? 0));
            $dolu = collect($satir)->slice(2)->filter(fn ($v) => filled($v));
            if ($dolu->isEmpty()) {
                continue;
            }
            if (! $firma) {
                $sonuc['hatalar'][] = "Satır {$excelSatir}: firma bulunamadı (".trim((string) ($satir[1] ?? '')).').';

                continue;
            }

            foreach ($dolu as $sutun => $deger) {
                $anahtar = (string) ($anahtarlar[$sutun] ?? '');
                $kategori = $kategoriler[$anahtar] ?? null;
                if (! $kategori) {
                    continue;
                }

                [$tarih, $yil] = static::tarihCoz($deger, $kategori['kural']);
                if (! $tarih && ! $yil) {
                    $sonuc['hatalar'][] = "Satır {$excelSatir}, {$kategori['ad']}: \"".trim((string) $deger).'" tarih olarak okunamadı.';

                    continue;
                }
                if ($kategori['kural'] === 'periyodik' && ! $tarih) {
                    $sonuc['hatalar'][] = "Satır {$excelSatir}, {$kategori['ad']}: bu belge için tam tarih gerekli (gg.aa.yyyy).";

                    continue;
                }

                $varMi = $mevcut->contains(fn (ArsivDosya $d) => $d->firma_id === $firma->id && $d->kategori === $anahtar
                    && ($tarih ? $d->baslangic_tarihi?->isSameDay($tarih) : (int) $d->yil === $yil));
                if ($varMi) {
                    $sonuc['atlanan']++;

                    continue;
                }

                $kayit = static::kaydet($firma, $anahtar, $kategori, $tarih, $yil);
                $mevcut->push($kayit);
                $sonuc['eklenen']++;
            }
        }

        if (count($satirlar) - 2 > self::EN_COK_SATIR) {
            $sonuc['hatalar'][] = 'İlk '.self::EN_COK_SATIR.' firma satırı işlendi; kalanı için dosyayı bölün.';
        }

        return $sonuc;
    }

    /**
     * Hücre → [tarih, yıl]. Excel tarihi (sayı), "gg.aa.yyyy", "yyyy-aa-gg" ya da yalnız yıl (yıllık türlerde).
     * Yıllık rapor tarihle girilirse raporun ait olduğu yıl bir önceki yıldır (Ocak'ta hazırlanır).
     *
     * @return array{0: ?Carbon, 1: ?int}
     */
    public static function tarihCoz(mixed $deger, string $kural): array
    {
        $metin = trim((string) $deger);
        $yillik = in_array($kural, ['yillik_plan', 'yillik_rapor'], true);

        if (preg_match('/^(19|20)\d{2}$/', $metin)) {
            return $yillik ? [null, (int) $metin] : [null, null];
        }

        $tarih = null;
        try {
            if (is_numeric($deger) && (float) $deger > 20000 && (float) $deger < 80000) {
                $tarih = Carbon::instance(ExcelTarih::excelToDateTimeObject((float) $deger))->startOfDay();
            } elseif (preg_match('/^(\d{1,2})[.\/-](\d{1,2})[.\/-](\d{4})$/', $metin, $m) && checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
                $tarih = Carbon::create((int) $m[3], (int) $m[2], (int) $m[1])->startOfDay();
            } elseif (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $metin, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
                $tarih = Carbon::create((int) $m[1], (int) $m[2], (int) $m[3])->startOfDay();
            }
        } catch (Throwable) {
            $tarih = null;
        }

        if (! $tarih || $tarih->isFuture()) {
            return [null, null];
        }

        return [$tarih, $kural === 'yillik_rapor' ? $tarih->year - 1 : $tarih->year];
    }

    private static function kaydet(Firma $firma, string $anahtar, array $kategori, ?Carbon $tarih, ?int $yil): ArsivDosya
    {
        $kategori['anahtar'] = $anahtar;
        $baslik = trim(($yil && in_array($kategori['kural'], ['yillik_plan', 'yillik_rapor'], true) ? $yil.' ' : '').ArsivKurali::kisaAd($kategori));

        $icerik = Pdf::loadView('pdf.arsiv-excel-kaydi', [
            'firma' => $firma,
            'baslik' => $baslik,
            'tarih' => $tarih,
            'yil' => $yil,
        ])->setPaper('a4')->output();

        $ad = (Str::slug($baslik) ?: 'belge').'-kaydi.pdf';
        $yolu = 'arsiv/'.$firma->id.'/'.now()->format('Y').'/'.Str::random(8).'-'.$ad;
        Storage::disk('public')->put($yolu, $icerik);

        return ArsivDosya::create([
            'firma_id' => $firma->id,
            'kategori' => $anahtar,
            'baslik' => $baslik,
            'aciklama' => 'Excel ile toplu kayıt — asıl belge firmanın İSG dosyasında.',
            'yil' => $yil,
            'baslangic_tarihi' => $tarih,
            'aktif' => true,
            'asama' => ArsivDosya::DOSYADA,
            'kaynak' => 'excel',
            'dosya_adi' => $ad,
            'dosya_yolu' => $yolu,
            'boyut' => strlen($icerik),
        ]);
    }
}
