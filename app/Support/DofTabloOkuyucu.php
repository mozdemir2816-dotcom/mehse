<?php

namespace App\Support;

use Carbon\Carbon;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelTarih;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\MemoryDrawing;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use ZipArchive;

/**
 * Kullanıcının bilgisayarda hazırladığı DÖF tablosunu (Word .docx ya da Excel
 * .xlsx/.xls) DÖF Oluştur sayfasının maddelerine çevirir; böylece çıktı
 * sistemin kendi DÖF PDF düzeninde alınır.
 *
 * Başlık satırı sütun adlarından bulunur (Tespit/Uygunsuzluk, Öncelik, Öneri/
 * Düzeltici Faaliyet, Sorumlu, Termin, Durum, Foto) — sütun sırası serbesttir.
 * Üst bilgi tablosundaki "Etiket | Değer" çiftleri (Alan / Bölge, Gözetim
 * Yapan, Sertifika No...) sayfanın rapor alanlarına aktarılır. Hücreye gömülü
 * fotoğraf varsa ilgili maddenin fotoğrafı olur.
 */
class DofTabloOkuyucu
{
    /** Sütun anahtarı => başlıkta aranan kelimeler (sıra önemli: ilk eşleşen kazanır). */
    private const SUTUNLAR = [
        // Gemini'nin verdiği uygunsuzluk yeri (yüzde) — aktarımda fotoğrafa çember çizilir (14.11.2026).
        'isaret_x' => ['işaret x'],
        'isaret_y' => ['işaret y'],
        'isaret_cap' => ['işaret çap'],
        'tespit' => ['tespit', 'uygunsuzluk', 'bulgu'],
        'oneri' => ['öneri', 'düzeltici', 'faaliyet', 'önlem'],
        'oncelik' => ['öncelik', 'risk'],
        'sorumlu' => ['sorumlu'],
        'termin' => ['termin', 'tarih'],
        'durum' => ['durum'],
        'foto_no' => ['fotoğraf no', 'foto no', 'fotoğraf sıra', 'fotoğraf numara'],
        'foto' => ['foto', 'görsel', 'resim'],
        'dayanak' => ['dayanak', 'mevzuat'],   // Tespit Öneri Defteri
    ];

    /** Üst bilgi etiketi => DofOlustur özelliği. */
    private const BILGILER = [
        'alan' => 'alanBolge',
        'bölge' => 'alanBolge',
        'gözetim tarih' => 'gozetimTarihAraligi',
        'rapor tarih' => 'raporTarihi',
        'gözetim yapan' => 'gozetimYapan',
        'sertifika' => 'gozetimYapanSertifikaNo',
        'sorumlu kişi' => 'sorumluKisi',
        'işveren vekili' => 'isverenVekiliAdi',
        'öncelik' => 'varsayilanOncelik',
    ];

    /**
     * @return array{bilgi: array<string, string>, maddeler: array<int, array<string, mixed>>}
     */
    public static function oku(string $yol, ?string $uzanti = null): array
    {
        $uzanti = strtolower($uzanti ?: pathinfo($yol, PATHINFO_EXTENSION));
        if ($uzanti === 'docx') {
            return static::cozumle(static::wordTablolari($yol));
        }

        if ($uzanti === 'csv') {
            return static::metinSatirlariniCozumle(MetinTabloOkuyucu::dosyadan($yol));
        }

        // Excel: maddelerin bulunduğu sayfadan sonraki sayfalar (Gemini'nin eklediği "Özet & Grafik"
        // gibi) okunmaz; yoksa oradaki "İşveren / İşveren Vekili | 3" satırı üst bilgiye karışıyordu (13.12.2026).
        $sonuc = ['bilgi' => [], 'maddeler' => []];

        foreach (static::excelTablolari($yol) as $sayfa) {
            $parca = static::cozumle([$sayfa]);
            $sonuc['bilgi'] += $parca['bilgi'];
            array_push($sonuc['maddeler'], ...$parca['maddeler']);

            if ($sonuc['maddeler']) {
                break;
            }
        }

        return $sonuc;
    }

    /**
     * Yapıştırılan CSV / TSV / Markdown tablosunu DÖF maddelerine çevirir.
     *
     * @return array{bilgi: array<string, string>, maddeler: array<int, array<string, mixed>>}
     */
    public static function okuMetin(string $metin): array
    {
        return static::metinSatirlariniCozumle(MetinTabloOkuyucu::metinden($metin));
    }

    /**
     * @param  array<int, array<int, string>>  $satirlar
     * @return array{bilgi: array<string, string>, maddeler: array<int, array<string, mixed>>}
     */
    private static function metinSatirlariniCozumle(array $satirlar): array
    {
        if (! $satirlar) {
            return ['bilgi' => [], 'maddeler' => []];
        }

        $tablo = array_map(
            fn (array $satir) => array_map(fn (string $h) => ['metin' => $h, 'resim' => null], $satir),
            $satirlar,
        );

        return static::cozumle([$tablo]);
    }

    /**
     * Yüklenen fotoğrafları tablodaki Fotoğraf No'ya göre maddelere bağlar (dosya adındaki numara,
     * yoksa sıra); Gemini işaret verdiyse uygunsuzluğun yerine madde numaralı çember çizer;
     * raporda kullanılmayan yüklemeleri siler. "Word/Excel'den Aktar" ile "Hazır Rapor Yükle"
     * ortak kullanır (13.12.2026 — Hazır Rapor Yükle fotoğrafları bağlamıyordu).
     *
     * @param  array{bilgi: array, maddeler: array<int, array<string, mixed>>}  $sonuc
     * @param  array<int, string>  $fotolar  public diskteki yollar
     * @param  array<string, string>  $adlar  yol => özgün dosya adı
     * @return array{bilgi: array, maddeler: array, isaretlenen: int, fotosuz: int}
     */
    public static function fotograflariBagla(array $sonuc, array $fotolar, array $adlar = [], int $ilkNo = 1): array
    {
        $fotolar = array_values(array_filter($fotolar));
        $esles = SahaBulguExcelOkuyucu::fotoEsle($fotolar, $adlar);
        $sonuc['isaretlenen'] = 0;
        $sonuc['fotosuz'] = 0;

        foreach ($sonuc['maddeler'] as $i => $m) {
            // Excel/Word satırına yapıştırılmış fotoğraf varsa o korunur.
            $foto = ($m['foto_no'] ?? null) ? ($esles[$m['foto_no']] ?? null) : null;

            if ($foto && empty($m['foto_yolu'])) {
                $sonuc['maddeler'][$i]['foto_yolu'] = $foto;
            }

            if (($m['foto_no'] ?? null) && empty($sonuc['maddeler'][$i]['foto_yolu'])) {
                $sonuc['fotosuz']++;
            }

            $yol = $sonuc['maddeler'][$i]['foto_yolu'] ?? null;
            if ($yol && ! empty($m['isaret'])) {
                $isaretli = FotoIsaretleyici::cember($yol, $m['isaret']['x'], $m['isaret']['y'], $m['isaret']['cap'], 'public', $ilkNo + $i);
                if ($isaretli) {
                    $sonuc['maddeler'][$i]['foto_yolu'] = $isaretli;
                    $sonuc['isaretlenen']++;
                }
            }
        }

        // Raporda kullanılmayan yüklemeler silinir (işaretli kopyası alınmış orijinal dahil).
        Storage::disk('public')->delete(array_values(array_diff($fotolar, array_map(
            fn (array $m) => $m['foto_yolu'] ?? null, $sonuc['maddeler'],
        ))));

        return $sonuc;
    }

    /**
     * @param  array<int, array<int, array<int, array{metin: string, resim: ?string}>>>  $tablolar
     * @return array{bilgi: array<string, string>, maddeler: array<int, array<string, mixed>>}
     */
    public static function cozumle(array $tablolar): array
    {
        $bilgi = [];
        $maddeler = [];

        foreach ($tablolar as $satirlar) {
            $harita = null;

            foreach ($satirlar as $satir) {
                if ($harita === null) {
                    if ($bulunan = static::baslikHaritasi($satir)) {
                        $harita = $bulunan;

                        continue;
                    }

                    static::bilgiTopla($satir, $bilgi);

                    continue;
                }

                $madde = static::maddeOlustur($satir, $harita);

                if ($madde) {
                    $maddeler[] = $madde;
                }
            }

            // Başlıksız 2 sütunlu numaralı öneri tablosu ("1. Konu Başlığı | Öneri/Tedbir metni")
            if ($harita === null && ($ikiSutun = static::numaraliIkiSutunluMaddeler($satirlar, $bilgi['varsayilanOncelik'] ?? ''))) {
                array_push($maddeler, ...$ikiSutun);
            }
        }

        unset($bilgi['varsayilanOncelik']);

        return ['bilgi' => $bilgi, 'maddeler' => $maddeler];
    }

    /**
     * 2 sütunlu numaralı Word/Excel öneri tablolarını çözümler:
     *   1) "1. Yüksekte Çalışma ve Panel Montajı" | "Çatı ve yan panel montajında..."
     *   2) "1" | "Kuyu ve Yüksekte Çalışma Güvenliği: Tüm katlardaki..."
     * En az 2 numaralı satır eşleşmedikçe boş döner (künye ve imza tablolarını asla yanlış okumaz).
     *
     * @param  array<int, array<int, array{metin: string, resim: ?string}>>  $satirlar
     * @return array<int, array<string, mixed>>
     */
    private static function numaraliIkiSutunluMaddeler(array $satirlar, string $varsayilanOncelik = ''): array
    {
        $adaylar = [];
        $oncelik = static::oncelik($varsayilanOncelik);

        foreach ($satirlar as $satir) {
            $hucreler = array_values($satir);
            if (count($hucreler) !== 2) {
                continue;
            }

            $sol = trim((string) ($hucreler[0]['metin'] ?? ''));
            $sag = trim((string) ($hucreler[1]['metin'] ?? ''));

            if ($sol === '' || mb_strlen($sol) > 200 || mb_strlen($sag) < 20) {
                continue;
            }

            $tespit = '';
            $oneri = $sag;

            if (preg_match('/^\d+\s*[\.\)\-:]\s*(.+)$/us', $sol, $m)) {
                $tespit = trim($m[1]);
            } elseif (preg_match('/^\d+\s*[\.\)\-:]?$/u', $sol)) {
                if (preg_match('/^([^:\n]{3,160}):\s*(.+)$/us', $sag, $cm)) {
                    $tespit = trim($cm[1]);
                    $oneri = trim($cm[2]);
                } else {
                    $tespit = Str::limit($sag, 120);
                }
            } else {
                continue;
            }

            if ($tespit === '') {
                continue;
            }

            $resim = $hucreler[0]['resim'] ?? $hucreler[1]['resim'] ?? null;

            $adaylar[] = [
                'tespit' => $tespit,
                'oncelik' => $oncelik,
                'oneri' => $oneri,
                'sorumlu' => null,
                'termin' => null,
                'durum' => 'acik',
                'foto_yolu' => $resim,
                'dayanak' => null,
                'foto_no' => null,
                'isaret' => null,
            ];
        }

        return count($adaylar) >= 2 ? $adaylar : [];
    }

    /** @return array<string, int>|null sütun anahtarı => hücre indeksi */
    private static function baslikHaritasi(array $satir): ?array
    {
        $harita = [];

        foreach ($satir as $i => $hucre) {
            $metin = static::kucuk($hucre['metin']);

            if ($metin === '' || mb_strlen($metin) > 60) {
                continue;
            }

            foreach (self::SUTUNLAR as $anahtar => $kelimeler) {
                if (isset($harita[$anahtar])) {
                    continue;
                }

                foreach ($kelimeler as $kelime) {
                    if (str_contains($metin, $kelime)) {
                        $harita[$anahtar] = $i;

                        continue 3;
                    }
                }
            }
        }

        // 13.12.2026: "Öncelik" sütunu varsa her zaman o kullanılır; "Risk Skoru / Puanı" gibi sayısal
        // sütun "risk" kelimesiyle önceliğe eşlenmez (Gemini'nin eklediği Risk Skoru sütunu).
        foreach ($satir as $i => $hucre) {
            $metin = static::kucuk($hucre['metin']);
            if (str_contains($metin, 'öncelik')) {
                $harita['oncelik'] = $i;
                break;
            }
            if (isset($harita['oncelik']) && $harita['oncelik'] === $i && preg_match('/skor|puan/u', $metin)) {
                unset($harita['oncelik']);
            }
        }

        return isset($harita['tespit'], $harita['oneri']) ? $harita : null;
    }

    private static function bilgiTopla(array $satir, array &$bilgi): void
    {
        $hucreler = array_values($satir);

        for ($i = 0; $i < count($hucreler) - 1; $i++) {
            $etiket = static::kucuk($hucreler[$i]['metin']);
            $deger = trim($hucreler[$i + 1]['metin']);

            if ($etiket === '' || $deger === '' || mb_strlen($etiket) > 40) {
                continue;
            }

            foreach (self::BILGILER as $kelime => $alan) {
                if (str_contains($etiket, $kelime) && ! isset($bilgi[$alan])) {
                    $bilgi[$alan] = in_array($alan, ['raporTarihi'], true)
                        ? (static::tarih($deger) ?? $deger)
                        : $deger;
                    $i++;

                    break;
                }
            }
        }
    }

    private static function maddeOlustur(array $satir, array $harita): ?array
    {
        $al = fn (string $anahtar) => isset($harita[$anahtar]) ? trim($satir[$harita[$anahtar]]['metin'] ?? '') : '';

        $tespit = $al('tespit');

        if ($tespit === '') {
            return null;
        }

        $resim = null;

        foreach ($satir as $hucre) {
            if (! empty($hucre['resim'])) {
                $resim = $hucre['resim'];

                break;
            }
        }

        return [
            'tespit' => $tespit,
            'oncelik' => static::oncelik($al('oncelik')),
            'oneri' => $al('oneri') ?: null,
            'sorumlu' => $al('sorumlu') ?: null,
            'termin' => static::tarih($al('termin')),
            'durum' => static::durum($al('durum')),
            'foto_yolu' => $resim,
            'dayanak' => $al('dayanak') ?: null,
            // Gemini'ye eklenen fotoğrafın sırası — aktarımda yüklenen fotoğraflardan o maddeye bağlanır.
            'foto_no' => SahaBulguExcelOkuyucu::fotoNo($al('foto_no')),
            'isaret' => FotoIsaretleyici::degerler($al('isaret_x'), $al('isaret_y'), $al('isaret_cap')),
        ];
    }

    public static function oncelik(string $metin): string
    {
        $m = static::kucuk($metin);

        return match (true) {
            $m === '' => 'orta',
            str_contains($m, 'çok') || str_contains($m, 'kritik') || str_contains($m, 'acil') || str_contains($m, 'derhal') => 'kritik',
            str_contains($m, 'yüksek') => 'yuksek',
            str_contains($m, 'düşük') => 'dusuk',
            default => 'orta',
        };
    }

    public static function durum(string $metin): string
    {
        $m = static::kucuk($metin);

        return match (true) {
            str_contains($m, 'devam') => 'devam_ediyor',
            str_contains($m, 'tamam') || str_contains($m, 'kapa') => 'tamamlandi',
            str_contains($m, 'ertel') => 'ertelendi',
            default => 'acik',
        };
    }

    /** "13.10.2026", "2026-10-13" ya da Excel seri sayısı → Y-m-d. */
    public static function tarih(string $metin): ?string
    {
        $metin = trim($metin);

        if ($metin === '') {
            return null;
        }

        if (is_numeric($metin) && (float) $metin > 20000 && (float) $metin < 80000) {
            return Carbon::instance(ExcelTarih::excelToDateTimeObject((float) $metin))->toDateString();
        }

        foreach (['d.m.Y', 'd/m/Y', 'Y-m-d', 'd-m-Y', 'd.m.y'] as $bicim) {
            try {
                $t = Carbon::createFromFormat('!'.$bicim, $metin);

                if ($t && $t->format($bicim) === $metin) {
                    return $t->toDateString();
                }
            } catch (\Throwable) {
            }
        }

        return null;
    }

    private static function kucuk(string $metin): string
    {
        return trim(mb_strtolower(str_replace(['I', 'İ'], ['ı', 'i'], $metin)));
    }

    /*
    |--------------------------------------------------------------------------
    | Word
    |--------------------------------------------------------------------------
    */

    private static function wordTablolari(string $yol): array
    {
        $zip = new ZipArchive;

        if ($zip->open($yol) !== true) {
            return [];
        }

        $xml = $zip->getFromName('word/document.xml');
        $iliskiler = static::wordIliskileri((string) $zip->getFromName('word/_rels/document.xml.rels'));

        if (! $xml) {
            $zip->close();

            return [];
        }

        $dom = new DOMDocument;
        $dom->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT);
        $xp = new DOMXPath($dom);
        $xp->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
        $xp->registerNamespace('a', 'http://schemas.openxmlformats.org/drawingml/2006/main');
        $xp->registerNamespace('r', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships');
        $xp->registerNamespace('v', 'urn:schemas-microsoft-com:vml');

        $tablolar = [];

        foreach ($xp->query('//w:tbl[not(ancestor::w:tbl)]') as $tbl) {
            $satirlar = [];

            foreach ($xp->query('w:tr', $tbl) as $tr) {
                $hucreler = [];

                foreach ($xp->query('w:tc', $tr) as $tc) {
                    $paragraflar = [];

                    foreach ($xp->query('.//w:p', $tc) as $p) {
                        $metin = '';

                        foreach ($xp->query('.//w:t|.//w:tab|.//w:br', $p) as $n) {
                            /** @var DOMElement $n */
                            $metin .= match ($n->localName) {
                                't' => $n->textContent,
                                'tab' => ' ',
                                default => "\n",
                            };
                        }

                        $paragraflar[] = $metin;
                    }

                    $resim = null;
                    // DrawingML (Word, python-docx) ya da VML (eski uyumluluk modu, PhpWord)
                    $blip = $xp->query('.//a:blip/@r:embed|.//v:imagedata/@r:id', $tc)->item(0);

                    if ($blip && isset($iliskiler[$blip->nodeValue])) {
                        $resim = static::resimKaydet($zip->getFromName('word/'.$iliskiler[$blip->nodeValue]), $iliskiler[$blip->nodeValue]);
                    }

                    $hucreler[] = [
                        'metin' => trim(implode("\n", array_filter($paragraflar, fn ($p) => trim($p) !== ''))),
                        'resim' => $resim,
                    ];
                }

                $satirlar[] = $hucreler;
            }

            $tablolar[] = $satirlar;
        }

        $zip->close();

        return $tablolar;
    }

    /** @return array<string, string> rId => media/image1.png */
    private static function wordIliskileri(string $xml): array
    {
        if ($xml === '') {
            return [];
        }

        $dom = new DOMDocument;
        $dom->loadXML($xml, LIBXML_NONET);
        $sonuc = [];

        foreach ($dom->getElementsByTagName('Relationship') as $r) {
            if (str_ends_with($r->getAttribute('Type'), '/image')) {
                $sonuc[$r->getAttribute('Id')] = ltrim($r->getAttribute('Target'), '/');
            }
        }

        return $sonuc;
    }

    /*
    |--------------------------------------------------------------------------
    | Excel
    |--------------------------------------------------------------------------
    */

    private static function excelTablolari(string $yol): array
    {
        $kitap = IOFactory::load($yol);
        $tablolar = [];

        foreach ($kitap->getAllSheets() as $sayfa) {
            // Satıra gömülü fotoğraflar (satır numarası => resim yolu)
            $resimler = static::satirResimleri($sayfa);

            $satirlar = [];

            foreach ($sayfa->getRowIterator() as $satir) {
                $hucreler = [];
                $hucreIt = $satir->getCellIterator();
                $hucreIt->setIterateOnlyExistingCells(false);

                foreach ($hucreIt as $hucre) {
                    $deger = $hucre->getValue();

                    if (is_numeric($deger) && ExcelTarih::isDateTime($hucre)) {
                        $deger = Carbon::instance(ExcelTarih::excelToDateTimeObject((float) $deger))->format('d.m.Y');
                    } else {
                        $deger = (string) $hucre->getFormattedValue();
                    }

                    $hucreler[] = ['metin' => trim($deger), 'resim' => null];
                }

                $no = $satir->getRowIndex();

                if (isset($resimler[$no]) && $hucreler) {
                    $hucreler[count($hucreler) - 1]['resim'] = $resimler[$no];
                }

                $satirlar[] = $hucreler;
            }

            $tablolar[] = $satirlar;
        }

        return $tablolar;
    }

    /**
     * Excel sayfasına yapıştırılmış fotoğraflar: satır numarası => kaydedilen yol
     * (public diski). Fotoğrafın sol üst köşesinin düştüğü satır esas alınır;
     * Saha Gözlem "Excel'den Bulgu Ekle" de kullanır (14.11.2026).
     *
     * @return array<int, string>
     */
    public static function satirResimleri(Worksheet $sayfa, string $klasor = 'dof-foto'): array
    {
        $resimler = [];

        foreach ($sayfa->getDrawingCollection() as $cizim) {
            $satirNo = (int) preg_replace('/\D/', '', $cizim->getCoordinates());

            if (isset($resimler[$satirNo])) {
                continue;
            }

            // .xlsx'ten okunan resmin yolu "zip://…xlsx#xl/media/image1.png" — is_file()
            // bunu tanımaz (14.11.2026'ya kadar Excel'e yapıştırılan fotoğraflar gelmiyordu).
            if ($cizim instanceof Drawing && ($icerik = @file_get_contents($cizim->getPath())) !== false) {
                $yol = static::resimKaydet($icerik, $cizim->getPath(), $klasor);
            } elseif ($cizim instanceof MemoryDrawing) {
                ob_start();
                imagepng($cizim->getImageResource());
                $yol = static::resimKaydet((string) ob_get_clean(), 'resim.png', $klasor);
            } else {
                $yol = null;
            }

            if ($yol) {
                $resimler[$satirNo] = $yol;
            }
        }

        return $resimler;
    }

    private static function resimKaydet(string|false $icerik, string $adi, string $klasor = 'dof-foto'): ?string
    {
        $uzanti = strtolower(pathinfo($adi, PATHINFO_EXTENSION));

        if (! $icerik || ! in_array($uzanti, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true)) {
            return null;
        }

        $yol = $klasor.'/'.Str::random(32).'.'.$uzanti;
        Storage::disk('public')->put($yol, $icerik);

        return $yol;
    }
}
