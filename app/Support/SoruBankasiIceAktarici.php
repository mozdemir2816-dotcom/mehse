<?php

namespace App\Support;

use App\Models\SoruBankasiSorusu;
use DOMDocument;
use DOMElement;
use DOMXPath;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use ZipArchive;

/**
 * Soru Bankası toplu içe aktarıcı — JSON, Excel (.xlsx/.xls), CSV/Markdown tablo
 * ve düz metin ("1. Soru ... A) ... B) ... C) ... D) ... Cevap: B") biçimlerini
 * tek noktadan ayrıştırır. Genel havuzda gerekçe + kaynak zorunludur; firmaya
 * özel sorularda (`$kaynakOpsiyonel = true`) isteğe bağlıdır.
 */
class SoruBankasiIceAktarici
{
    /** İndirilebilir örnek JSON şablonu. */
    public static function sablon(): array
    {
        return [[
            'soru_kodu' => 'NACE-41.00-001',
            'konu' => 'yuksekte_calisma',
            'zorluk' => 'orta',
            'soru' => 'Yüksekte çalışmada düşmeye karşı öncelikli önlem hangisidir?',
            'secenekler' => ['Toplu koruma (korkuluk, ağ) sağlamak', 'Yalnız emniyet kemeri vermek', 'Çalışanı uyarmak', 'İşi hızlandırmak'],
            'dogru' => 'A',
            'gerekce' => 'Kontrol hiyerarşisinde toplu koruma, kişisel korumadan önce gelir.',
            'kapsam' => ['sektor' => 'insaat', 'nace' => ['41', '43.21']],
            'kaynaklar' => [['ad' => 'Yapı İşlerinde İş Sağlığı ve Güvenliği Yönetmeliği', 'url' => 'https://www.mevzuat.gov.tr/', 'madde' => 'Ek-4', 'tarih' => now()->toDateString()]],
        ]];
    }

    /** İndirilebilir örnek Excel (.xlsx) şablonu oluşturur ve geçici dosya yolunu döner. */
    public static function excelSablonu(): string
    {
        $kitap = new Spreadsheet;
        $sayfa = $kitap->getActiveSheet();
        $sayfa->setTitle('Sorular');
        $sayfa->fromArray([
            ['Soru', 'A', 'B', 'C', 'D', 'Doğru Cevap', 'Konu', 'Zorluk', 'Gerekçe', 'Kaynak', 'Soru Kodu'],
            [
                'Yüksekte çalışmada düşmeye karşı öncelikli önlem hangisidir?',
                'Toplu koruma (korkuluk, güvenlik ağı) sağlamak',
                'Yalnızca emniyet kemeri vermek',
                'Çalışanı sözlü uyarmak',
                'İşi daha hızlı tamamlamak',
                'A',
                'yuksekte_calisma',
                'orta',
                'Kontrol hiyerarşisinde toplu koruma kişisel korumadan önce gelir.',
                'Yapı İşlerinde İş Sağlığı ve Güvenliği Yönetmeliği',
                'OZEL-001',
            ],
        ], null, 'A1');

        foreach (range('A', 'K') as $kolon) {
            $sayfa->getColumnDimension($kolon)->setAutoSize(true);
        }

        $yol = tempnam(sys_get_temp_dir(), 'sb_').'.xlsx';
        (new Xlsx($kitap))->save($yol);

        return $yol;
    }

    /**
     * JSON metnini çözümler (geri uyumlu).
     *
     * @return array{kayitlar: array<int, array<string, mixed>>, hatalar: array<int, string>}
     */
    public static function cozumle(string $json, bool $kaynakOpsiyonel = false, string $varsayilanKonu = 'genel_isg'): array
    {
        $json = trim(preg_replace('/^\xEF\xBB\xBF/', '', $json));
        $veri = json_decode($json, true);

        // 13.12.2026: Gemini cevabı ```json kod bloğu ya da öncesinde açıklama satırıyla kopyalanmışsa
        // ilk [ / { ile son ] / } arası alınır.
        if (! is_array($veri) && preg_match('/[\[{].*[\]}]/su', $json, $m)) {
            $veri = json_decode($m[0], true);
        }

        if (! is_array($veri)) {
            return ['kayitlar' => [], 'hatalar' => ['Dosya geçerli bir JSON değil: '.json_last_error_msg()]];
        }
        if (! array_is_list($veri)) {
            $veri = $veri['sorular'] ?? [$veri];
        }

        return static::kayitlariDogrula($veri, $kaynakOpsiyonel, $varsayilanKonu);
    }

    /**
     * Yüklenen dosyayı (.docx, .xlsx, .xls, .csv, .json, .txt) uzantısına göre çözümler.
     *
     * @return array{kayitlar: array<int, array<string, mixed>>, hatalar: array<int, string>, bicim: string}
     */
    public static function dosyadanCozumle(string $yol, ?string $uzanti = null, bool $kaynakOpsiyonel = false, string $varsayilanKonu = 'genel_isg', ?string $cevapAnahtariMetni = null): array
    {
        $uzanti = strtolower($uzanti ?: pathinfo($yol, PATHINFO_EXTENSION));

        if ($uzanti === 'docx') {
            return static::worddenCozumle($yol, $kaynakOpsiyonel, $varsayilanKonu, $cevapAnahtariMetni) + ['bicim' => 'word'];
        }

        if ($uzanti === 'json') {
            return static::cozumle((string) file_get_contents($yol), $kaynakOpsiyonel, $varsayilanKonu) + ['bicim' => 'json'];
        }

        if ($uzanti === 'csv') {
            return static::tablodanCozumle(MetinTabloOkuyucu::dosyadan($yol), $kaynakOpsiyonel, $varsayilanKonu, $cevapAnahtariMetni) + ['bicim' => 'csv'];
        }

        if (in_array($uzanti, ['xlsx', 'xls'], true)) {
            $sayfa = IOFactory::load($yol)->getSheet(0);
            $satirlar = array_map(
                fn (array $s) => array_map(fn ($h) => trim((string) $h), $s),
                $sayfa->toArray(null, true, false, false),
            );

            return static::tablodanCozumle($satirlar, $kaynakOpsiyonel, $varsayilanKonu, $cevapAnahtariMetni) + ['bicim' => 'excel'];
        }

        return static::metindenCozumle((string) file_get_contents($yol), $kaynakOpsiyonel, $varsayilanKonu, $cevapAnahtariMetni);
    }

    /**
     * Dışarıdan girilen cevap anahtarı metnini soru no => harf (A-D) haritasına çevirir.
     * Desteklenen biçimler:
     *  - "1-C, 2-B, 3-B, ..." / "1. C\n2. B" / "1:C 2:B"
     *  - "C B B B B C B B C B" / "C,B,B,B,B,C,B,B,C,B" / "CBBBBCBBCB"
     *
     * @return array{genel: array<int, string>, on_test: array<int, string>, son_test: array<int, string>}
     */
    public static function cevapAnahtariMetniniCoz(?string $metin): array
    {
        $bos = ['genel' => [], 'on_test' => [], 'son_test' => []];
        $ham = trim((string) $metin);
        if ($ham === '') {
            return $bos;
        }

        // Başta "CEVAP ANAHTARI:" / "Cevaplar:" gibi başlık varsa ayıkla
        $ham = trim((string) preg_replace('/^(?:doğru\s+)?(?:cevap\s*anahtarı|cevap\s*anahtari|cevaplar|yanıtlar|yanitlar)\s*[:\-–—]?\s*/iu', '', $ham));

        // Numaralı çiftler: "1-C, 2-B", "1. C", "1) C", "1:C", "1 C", "1C 2B"
        if (preg_match_all('/(\d+)\s*[\.\)\-:\s]?\s*([A-Da-d])(?=$|[\s,;\/\.\)\-\|])/u', $ham, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $m) {
                $no = (int) $m[1];
                if ($no >= 1) {
                    $bos['genel'][$no] = strtoupper($m[2]);
                }
            }

            if ($bos['genel'] !== []) {
                return $bos;
            }
        }

        // Numarasız düz harf dizisi: "C B B B B C B B C B", "C,B,B..." veya "CBBBBCBBCB"
        $sadeceHarfler = preg_replace('/[\s,;\/\|\-\.\(\)]+/u', '', $ham) ?? '';
        if ($sadeceHarfler !== '' && preg_match('/^[A-Da-d]+$/', $sadeceHarfler)) {
            foreach (str_split(strtoupper($sadeceHarfler)) as $i => $harf) {
                $bos['genel'][$i + 1] = $harf;
            }
        }

        return $bos;
    }

    /**
     * Word (.docx) sınav dosyasını çözümler:
     *  - Excel benzeri (Soru | A | B | C | D | Doğru Cevap) tabloları,
     *  - Tablo hücresi veya paragraf içindeki kutucuklu/yan yana şıklı (☐ A) ... ☐ B) ...) soruları,
     *  - Dosya sonundaki tek test ya da Ön Test / Son Test "CEVAP ANAHTARI" tablolarını otomatik eşler.
     *
     * @return array{kayitlar: array<int, array<string, mixed>>, hatalar: array<int, string>}
     */
    public static function worddenCozumle(string $yol, bool $kaynakOpsiyonel = false, string $varsayilanKonu = 'genel_isg', ?string $cevapAnahtariMetni = null): array
    {
        $zip = new ZipArchive;
        if ($zip->open($yol) !== true) {
            return ['kayitlar' => [], 'hatalar' => ['Word (.docx) dosyası açılamadı.']];
        }

        $xml = $zip->getFromName('word/document.xml');
        $zip->close();

        if (! $xml) {
            return ['kayitlar' => [], 'hatalar' => ['Word dosyasının içeriği okunamadı.']];
        }

        $dom = new DOMDocument;
        $dom->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT);
        $xp = new DOMXPath($dom);
        $xp->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');

        $body = $xp->query('/w:document/w:body')->item(0);
        if (! $body) {
            return ['kayitlar' => [], 'hatalar' => ['Word belgesi boş.']];
        }

        $paragrafMetni = function (\DOMNode $node) use ($xp): string {
            $m = '';
            foreach ($xp->query('.//w:t|.//w:tab|.//w:br', $node) as $n) {
                /** @var DOMElement $n */
                $m .= match ($n->localName) {
                    't' => $n->textContent,
                    'tab' => "\t",
                    default => "\n",
                };
            }

            return trim($m);
        };

        $satirlar = [];
        $cevapAnahtari = ['genel' => [], 'on_test' => [], 'son_test' => []];
        $tabloKayitlari = [];
        $tabloHatalari = [];
        $cevapBolumunde = false;

        foreach ($body->childNodes as $child) {
            if ($child->localName === 'p') {
                $t = $paragrafMetni($child);
                if ($t === '') {
                    continue;
                }

                $norm = static::norm($t);
                if (str_contains($norm, 'cevapanahtari')) {
                    $cevapBolumunde = true;
                    $satirlar[] = 'CEVAP ANAHTARI';

                    continue;
                }

                if (! $cevapBolumunde) {
                    if ($bolum = static::bolumBasligi($t)) {
                        $satirlar[] = "[BOLUM:{$bolum}]";

                        continue;
                    }
                }

                $satirlar[] = $t;

                continue;
            }

            if ($child->localName !== 'tbl') {
                continue;
            }

            // Tablo satırlarını oku
            $matris = [];
            $hucreParagraflari = [];
            foreach ($xp->query('w:tr', $child) as $tr) {
                $rowCells = [];
                $rowParas = [];
                foreach ($xp->query('w:tc', $tr) as $tc) {
                    $pList = [];
                    foreach ($xp->query('.//w:p', $tc) as $p) {
                        $pt = $paragrafMetni($p);
                        if ($pt !== '') {
                            $pList[] = $pt;
                        }
                    }
                    $rowCells[] = trim(implode("\n", $pList));
                    $rowParas[] = $pList;
                }
                if (array_filter($rowCells, fn (string $c) => $c !== '')) {
                    $matris[] = $rowCells;
                    $hucreParagraflari[] = $rowParas;
                }
            }

            if ($matris === []) {
                continue;
            }

            // 1) Excel benzeri soru tablosu (Soru | A | B | C | D | Doğru Cevap)?
            if (static::tabloBaslikHaritasi($matris[0]) !== null) {
                $sonuc = static::tablodanCozumle($matris, $kaynakOpsiyonel, $varsayilanKonu, $cevapAnahtariMetni);
                array_push($tabloKayitlari, ...$sonuc['kayitlar']);
                array_push($tabloHatalari, ...$sonuc['hatalar']);

                continue;
            }

            // 2) Cevap Anahtarı tablosu mu? (Soru No | Ön Test Doğru Cevap | Son Test Doğru Cevap vb.)
            if (static::cevapAnahtariTablosunuOku($matris, $cevapAnahtari)) {
                $cevapBolumunde = true;

                continue;
            }

            // 3) Bölüm başlığı tablosu mu? (ÖN TEST / SON TEST)
            $tumMetin = implode(' ', array_merge(...$matris));
            if (count($matris) <= 2 && ($bolum = static::bolumBasligi($tumMetin))) {
                $cevapBolumunde = false;
                $satirlar[] = "[BOLUM:{$bolum}]";

                continue;
            }

            // 4) Normal içerik / soru hücreleri: her paragrafı sırayla ekle
            foreach ($hucreParagraflari as $rowParas) {
                foreach ($rowParas as $pList) {
                    foreach ($pList as $pt) {
                        $satirlar[] = $pt;
                    }
                }
                $satirlar[] = '';
            }
        }

        // Kullanıcı modalda ek cevap anahtarı girdiyse belge içi anahtarda eksik kalanları tamamlar.
        $disAnahtar = static::cevapAnahtariMetniniCoz($cevapAnahtariMetni);
        $cevapAnahtari['genel'] += $disAnahtar['genel'];

        $duzSonuc = $satirlar !== []
            ? static::duzMetinCozumle(implode("\n", $satirlar), $kaynakOpsiyonel, $varsayilanKonu, $cevapAnahtari)
            : ['kayitlar' => [], 'hatalar' => []];

        if ($tabloKayitlari !== [] && $duzSonuc['kayitlar'] === []) {
            return ['kayitlar' => $tabloKayitlari, 'hatalar' => $tabloHatalari];
        }

        if ($tabloKayitlari !== []) {
            return [
                'kayitlar' => [...$tabloKayitlari, ...$duzSonuc['kayitlar']],
                'hatalar' => [...$tabloHatalari, ...$duzSonuc['hatalar']],
            ];
        }

        return $duzSonuc;
    }

    /**
     * Doğrudan yapıştırılan metni (JSON, düz metin soru listesi, CSV veya Markdown tablo)
     * biçimini kendisi algılayarak çözümler.
     *
     * @return array{kayitlar: array<int, array<string, mixed>>, hatalar: array<int, string>, bicim: string}
     */
    public static function metindenCozumle(string $metin, bool $kaynakOpsiyonel = false, string $varsayilanKonu = 'genel_isg', ?string $cevapAnahtariMetni = null): array
    {
        $temiz = trim(preg_replace('/^\xEF\xBB\xBF/', '', $metin) ?? $metin);
        if ($temiz === '') {
            return ['kayitlar' => [], 'hatalar' => ['Yapıştırılan metin boş.'], 'bicim' => 'metin'];
        }

        $disAnahtar = static::cevapAnahtariMetniniCoz($cevapAnahtariMetni);

        // 1) JSON veya ```json kod bloğu
        if (str_starts_with($temiz, '[') || str_starts_with($temiz, '{') || preg_match('/```json\s*\n/i', $temiz)) {
            $jsonSonuc = static::cozumle($temiz, $kaynakOpsiyonel, $varsayilanKonu);
            if ($jsonSonuc['kayitlar'] !== [] || str_starts_with($temiz, '[') || str_starts_with($temiz, '{')) {
                return $jsonSonuc + ['bicim' => 'json'];
            }
        }

        // 2) Düz metin çoktan seçmeli soru listesi (A) / B) / C) / D) satırları içeriyorsa)
        if (static::duzMetinSoruListesiMi($temiz)) {
            return static::duzMetinCozumle($temiz, $kaynakOpsiyonel, $varsayilanKonu, $disAnahtar) + ['bicim' => 'metin'];
        }

        // 3) CSV / TSV / Markdown tablo
        $satirlar = MetinTabloOkuyucu::metinden($temiz);
        if (count($satirlar) >= 2) {
            $tabloSonuc = static::tablodanCozumle($satirlar, $kaynakOpsiyonel, $varsayilanKonu, $cevapAnahtariMetni);
            if ($tabloSonuc['kayitlar'] !== [] || ! str_contains($tabloSonuc['hatalar'][0] ?? '', 'başlık satırı bulunamadı')) {
                return $tabloSonuc + ['bicim' => 'csv'];
            }
        }

        // 4) Son deneme: düz metin olarak çözümle
        return static::duzMetinCozumle($temiz, $kaynakOpsiyonel, $varsayilanKonu, $disAnahtar) + ['bicim' => 'metin'];
    }

    /**
     * Excel / CSV / Markdown tablo satırlarını soru kayıtlarına dönüştürür.
     *
     * @param  array<int, array<int, string>>  $satirlar
     * @return array{kayitlar: array<int, array<string, mixed>>, hatalar: array<int, string>}
     */
    public static function tablodanCozumle(array $satirlar, bool $kaynakOpsiyonel = false, string $varsayilanKonu = 'genel_isg', ?string $cevapAnahtariMetni = null): array
    {
        $harita = null;
        $hamKayitlar = [];
        $disGenel = static::cevapAnahtariMetniniCoz($cevapAnahtariMetni)['genel'];

        foreach ($satirlar as $satir) {
            $hucreler = array_map(fn ($h) => trim((string) $h), $satir);
            if (! array_filter($hucreler, fn (string $h) => $h !== '')) {
                continue;
            }

            if ($harita === null) {
                $aday = static::tabloBaslikHaritasi($hucreler);
                if ($aday !== null) {
                    $harita = $aday;
                }

                continue;
            }

            $al = fn (string $alan) => isset($harita[$alan]) ? trim((string) ($hucreler[$harita[$alan]] ?? '')) : '';
            $soru = $al('soru');
            if ($soru === '' || static::norm($soru) === 'soru' || static::norm($soru) === 'sorumetni') {
                continue;
            }

            $secenekler = [$al('a'), $al('b'), $al('c'), $al('d')];
            $dogruHam = $al('dogru');
            $dogru = static::dogruIndeksCoz($dogruHam, $secenekler);
            if ($dogru === null && isset($disGenel[count($hamKayitlar) + 1])) {
                $dogru = static::dogruIndeksCoz($disGenel[count($hamKayitlar) + 1], $secenekler);
            }

            $kaynakHam = $al('kaynak');
            $kaynaklar = $kaynakHam !== ''
                ? [['ad' => $kaynakHam, 'url' => null, 'madde' => null, 'tarih' => null]]
                : [];

            $hamKayitlar[] = [
                'soru_kodu' => $al('kod') ?: null,
                'konu' => static::konuCoz($al('konu'), $varsayilanKonu),
                'zorluk' => static::zorlukCoz($al('zorluk')),
                'soru' => $soru,
                'secenekler' => $secenekler,
                'dogru_index' => $dogru,
                'gerekce' => $al('gerekce') ?: null,
                'kaynaklar' => $kaynaklar,
                'kapsam' => [
                    'sektor' => static::sektorCoz($al('sektor')),
                    'nace' => array_filter(preg_split('/[\s,;]+/', $al('nace')) ?: []),
                ],
            ];
        }

        if ($harita === null) {
            return [
                'kayitlar' => [],
                'hatalar' => ['Tabloda başlık satırı bulunamadı (Soru, A, B, C, D ve Doğru Cevap sütunları olmalı).'],
            ];
        }

        return static::kayitlariDogrula($hamKayitlar, $kaynakOpsiyonel, $varsayilanKonu);
    }

    /**
     * Düz metin soru listesini çözümler:
     *  - Ayrı satırlı ("A) ... \n B) ...") veya kutucuklu/yan yana ("☐ A) ... ☐ B) ...") şıklar,
     *  - Soru içi "Cevap: B" / "*B)" / "✓" veya belge sonundaki "CEVAP ANAHTARI" (tek test / Ön Test + Son Test),
     *  - Opsiyonel Gerekçe / Kaynak / Konu / Zorluk satırları.
     *
     * @param  array{genel?: array<int, string>, on_test?: array<int, string>, son_test?: array<int, string>}  $disCevapAnahtari
     * @return array{kayitlar: array<int, array<string, mixed>>, hatalar: array<int, string>}
     */
    public static function duzMetinCozumle(string $metin, bool $kaynakOpsiyonel = false, string $varsayilanKonu = 'genel_isg', array $disCevapAnahtari = []): array
    {
        $metin = str_replace(["\r\n", "\r"], "\n", trim($metin));
        // Kod bloğu sarmalı varsa temizle
        if (preg_match('/```[a-zA-Z0-9_-]*\s*\n(.*?)\n```/s', $metin, $m)) {
            $metin = trim($m[1]);
        }

        $satirlar = static::satirlariGenislet(explode("\n", $metin));
        $cevapAnahtari = [
            'genel' => $disCevapAnahtari['genel'] ?? [],
            'on_test' => $disCevapAnahtari['on_test'] ?? [],
            'son_test' => $disCevapAnahtari['son_test'] ?? [],
        ];

        $bloklar = [];
        $aktif = null;
        $bolum = 'genel';
        $cevapBolumu = false;
        $cevapBaslikCift = false;

        $kapat = function () use (&$aktif, &$bloklar): void {
            if ($aktif !== null && trim($aktif['soru']) !== '' && count(array_filter($aktif['secenekler'])) >= 2) {
                $bloklar[] = $aktif;
            }
            $aktif = null;
        };

        $yeniBlok = fn (string $soru, ?int $soruNo, string $bolumAdi): array => [
            'soru' => $soru,
            'soru_no' => $soruNo,
            'bolum' => $bolumAdi,
            'secenekler' => [0 => '', 1 => '', 2 => '', 3 => ''],
            'dogru_index' => null,
            'gerekce' => null,
            'kaynak' => null,
            'konu' => null,
            'zorluk' => null,
            'son_alan' => 'soru',
        ];

        foreach ($satirlar as $hamSatir) {
            $satir = trim($hamSatir);
            if ($satir === '') {
                if ($aktif !== null && count(array_filter($aktif['secenekler'])) >= 4) {
                    $kapat();
                }

                continue;
            }

            // İç bölüm işareti ([BOLUM:on_test] / [BOLUM:son_test])
            if (preg_match('/^\[BOLUM:(on_test|son_test|genel)\]$/', $satir, $bm)) {
                $kapat();
                $bolum = $bm[1];
                $cevapBolumu = false;

                continue;
            }

            // CEVAP ANAHTARI başlığı
            if (str_contains(static::norm($satir), 'cevapanahtari') && mb_strlen($satir) <= 120) {
                $kapat();
                $cevapBolumu = true;

                continue;
            }

            // Başlıksız satır içi cevap anahtarı: "1-C | 2-B | 3-B ..." veya "1-C, 2-B, 3-B..."
            if (! $cevapBolumu
                && ($aktif === null || count(array_filter($aktif['secenekler'])) >= 4)
                && preg_match('/^(?:\s*\d+\s*[\.\)\-:]\s*[A-Da-d]\s*(?:[\|,;\/\s]+|$)){2,}$/u', $satir)) {
                $kapat();
                preg_match_all('/(\d+)\s*[\.\)\-:]\s*([A-Da-d])\b/u', $satir, $matches, PREG_SET_ORDER);
                foreach ($matches as $cm) {
                    $cevapAnahtari['genel'][(int) $cm[1]] = strtoupper($cm[2]);
                }

                continue;
            }

            if ($cevapBolumu) {
                $norm = static::norm($satir);
                if (preg_match('/(?<!s)ontest/', $norm) && str_contains($norm, 'sontest')) {
                    $cevapBaslikCift = true;

                    continue;
                }
                // "1 | B | B" veya "1\tB\tB" veya "1 B B" (Ön Test + Son Test)
                if (preg_match('/^(\d+)\s*[\|\t\s]+([A-Da-d])\s*[\|\t\s]+([A-Da-d])$/u', $satir, $cm)) {
                    $cevapAnahtari['on_test'][(int) $cm[1]] = strtoupper($cm[2]);
                    $cevapAnahtari['son_test'][(int) $cm[1]] = strtoupper($cm[3]);

                    continue;
                }
                // Tekli cevap anahtarı satırı: "1-B", "1. B", "1) B", "1: B", "1 B"
                if (preg_match('/^(\d+)\s*[\.\)\-:\|\t\s]+([A-Da-d])$/u', $satir, $cm)) {
                    $hedef = $cevapBaslikCift ? 'on_test' : 'genel';
                    $cevapAnahtari[$hedef][(int) $cm[1]] = strtoupper($cm[2]);

                    continue;
                }
                // Satır içi çoklu cevap: "1-B, 2-C, 3-A..."
                if (preg_match_all('/(\d+)\s*[\.\)\-:]\s*([A-Da-d])\b/u', $satir, $matches, PREG_SET_ORDER)) {
                    foreach ($matches as $cm) {
                        $cevapAnahtari['genel'][(int) $cm[1]] = strtoupper($cm[2]);
                    }
                }

                continue;
            }

            // Bölüm başlığı (ÖN TEST / SON TEST)
            if (($aktif === null || count(array_filter($aktif['secenekler'])) >= 4) && mb_strlen($satir) <= 80 && ($yeniBolum = static::bolumBasligi($satir))) {
                $kapat();
                $bolum = $yeniBolum;

                continue;
            }

            // Form üst/alt bilgi satırlarını atla (Adı Soyadı, İmza, Puan, Açıklama vb.)
            if (($aktif === null || count(array_filter($aktif['secenekler'])) >= 4) && static::formMetaSatiriMi($satir)) {
                $kapat();

                continue;
            }

            // Seçenek satırı: A) ..., ☐ A) ..., *B) ..., (C) ..., D. ..., A - ...
            $secenekSatiri = preg_replace('/^(?:[☐□▢○●]\s*|\[\s*\]\s*)+/u', '', $satir) ?? $satir;
            if (preg_match('/^(\*)?\s*\(?([A-Da-d])\)?[\)\.\-:]\s*(.+)$/u', $secenekSatiri, $m)) {
                $harfIdx = ord(strtoupper($m[2])) - 65;
                $deger = trim($m[3]);
                $isaretliDogru = $m[1] === '*';

                if (preg_match('/(\s*[✓✔]|\s*\(doğru\)|\s*\(dogru\))$/iu', $deger)) {
                    $isaretliDogru = true;
                    $deger = trim((string) preg_replace('/(\s*[✓✔]|\s*\(doğru\)|\s*\(dogru\))$/iu', '', $deger));
                }

                if ($aktif === null) {
                    $aktif = $yeniBlok('', null, $bolum);
                }
                $aktif['secenekler'][$harfIdx] = $deger;
                if ($isaretliDogru) {
                    $aktif['dogru_index'] = $harfIdx;
                }
                $aktif['son_alan'] = 'secenek_'.$harfIdx;

                continue;
            }

            // Meta satırlar: Cevap / Doğru Cevap / Yanıt / Gerekçe / Açıklama / Kaynak / Konu / Zorluk
            if ($aktif !== null && preg_match('/^(doğru\s*cevap|dogru\s*cevap|doğru\s*şık|dogru\s*sik|doğru|dogru|cevap|yanıt|yanit)\s*[:\-=]\s*(.+)$/iu', $satir, $m)) {
                $aktif['dogru_index'] = static::dogruIndeksCoz($m[2], $aktif['secenekler']);
                $aktif['son_alan'] = 'cevap';

                continue;
            }

            if ($aktif !== null && preg_match('/^(gerekçe|gerekce|açıklama|aciklama)\s*[:\-=]\s*(.+)$/iu', $satir, $m)) {
                $aktif['gerekce'] = trim($m[2]);
                $aktif['son_alan'] = 'gerekce';

                continue;
            }

            if ($aktif !== null && preg_match('/^(kaynak|mevzuat|dayanak)\s*[:\-=]\s*(.+)$/iu', $satir, $m)) {
                $aktif['kaynak'] = trim($m[2]);
                $aktif['son_alan'] = 'kaynak';

                continue;
            }

            if ($aktif !== null && preg_match('/^(konu)\s*[:\-=]\s*(.+)$/iu', $satir, $m)) {
                $aktif['konu'] = trim($m[2]);
                $aktif['son_alan'] = 'konu';

                continue;
            }

            if ($aktif !== null && preg_match('/^(zorluk)\s*[:\-=]\s*(.+)$/iu', $satir, $m)) {
                $aktif['zorluk'] = trim($m[2]);
                $aktif['son_alan'] = 'zorluk';

                continue;
            }

            // Numaralı yeni soru başlangıcı: "1. ...", "1) ...", "Soru 1: ..."
            if (preg_match('/^(?:soru\s*)?(\d+)\s*[\.\)\-:]\s*(.+)$/iu', $satir, $nm)) {
                $kapat();
                $aktif = $yeniBlok(trim($nm[2]), (int) $nm[1], $bolum);

                continue;
            }

            // Önceki sorunun şıkları zaten dolduysa düz satır yeni soru başlangıcıdır
            if ($aktif === null || count(array_filter($aktif['secenekler'])) >= 4) {
                $kapat();
                $aktif = $yeniBlok($satir, null, $bolum);

                continue;
            }

            // Henüz şıklara geçilmediyse çok satırlı soru kökünü birleştir
            if ($aktif['son_alan'] === 'soru') {
                $aktif['soru'] = trim($aktif['soru'].' '.$satir);
            } elseif ($aktif['son_alan'] === 'gerekce') {
                $aktif['gerekce'] = trim(($aktif['gerekce'] ?? '').' '.$satir);
            }
        }

        $kapat();

        if ($bloklar === []) {
            return [
                'kayitlar' => [],
                'hatalar' => ['Yapıştırılan metinde soru bulunamadı. Örnek biçim: "1. Soru? / A) ... / B) ... / C) ... / D) ... / Cevap: B"'],
            ];
        }

        // Belge sonundaki CEVAP ANAHTARI ile eksik doğru cevapları tamamla
        $bolumSayac = [];
        foreach ($bloklar as $idx => $b) {
            $bAdi = $b['bolum'];
            $bolumSayac[$bAdi] = ($bolumSayac[$bAdi] ?? 0) + 1;
            $no = $b['soru_no'] ?? $bolumSayac[$bAdi];

            if ($b['dogru_index'] === null) {
                $harf = $cevapAnahtari[$bAdi][$no]
                    ?? $cevapAnahtari['genel'][$no]
                    ?? ($bAdi === 'genel' ? ($cevapAnahtari['on_test'][$no] ?? null) : null);

                if ($harf !== null) {
                    $bloklar[$idx]['dogru_index'] = static::dogruIndeksCoz((string) $harf, $b['secenekler']);
                }
            }
        }

        $hamKayitlar = array_map(fn (array $b): array => [
            'konu' => static::konuCoz((string) ($b['konu'] ?? ''), $varsayilanKonu),
            'zorluk' => static::zorlukCoz((string) ($b['zorluk'] ?? '')),
            'soru' => trim($b['soru']),
            'secenekler' => array_values($b['secenekler']),
            'dogru_index' => $b['dogru_index'],
            'gerekce' => $b['gerekce'],
            'kaynaklar' => filled($b['kaynak']) ? [['ad' => $b['kaynak'], 'url' => null, 'madde' => null, 'tarih' => null]] : [],
        ], $bloklar);

        return static::kayitlariDogrula($hamKayitlar, $kaynakOpsiyonel, $varsayilanKonu);
    }

    /**
     * Ham kayıt dizisini doğrular ve SoruBankasiSorusu::create() biçimine getirir.
     *
     * @param  array<int, array<string, mixed>>  $veri
     * @return array{kayitlar: array<int, array<string, mixed>>, hatalar: array<int, string>}
     */
    private static function kayitlariDogrula(array $veri, bool $kaynakOpsiyonel, string $varsayilanKonu): array
    {
        $konular = config('isg.soru_bankasi.konular');
        $sektorler = config('isg.risk_ai.sektorler');
        $kayitlar = [];
        $hatalar = [];

        foreach ($veri as $i => $r) {
            if (! is_array($r)) {
                $hatalar[] = ($i + 1).'. kayıt: geçersiz biçim';

                continue;
            }

            $no = $i + 1;
            $sec = array_values(array_map(fn ($s) => trim((string) $s), (array) ($r['secenekler'] ?? [])));
            $dogru = $r['dogru'] ?? $r['dogru_index'] ?? null;
            $dogruIndex = is_int($dogru)
                ? $dogru
                : (is_string($dogru) ? static::dogruIndeksCoz($dogru, $sec) : null);

            $kaynaklar = collect((array) ($r['kaynaklar'] ?? []))->filter(fn ($k) => is_array($k) && filled($k['ad'] ?? null))
                ->map(fn ($k) => ['ad' => trim($k['ad']), 'url' => $k['url'] ?? null, 'madde' => $k['madde'] ?? null, 'tarih' => $k['tarih'] ?? null])->values()->all();

            if ($kaynaklar === [] && filled($r['kaynak'] ?? null)) {
                $kaynaklar = [['ad' => trim((string) $r['kaynak']), 'url' => null, 'madde' => null, 'tarih' => null]];
            }

            $sektor = $r['kapsam']['sektor'] ?? null;
            $gerekce = trim((string) ($r['gerekce'] ?? $r['aciklama'] ?? ''));

            $hata = match (true) {
                blank($r['soru'] ?? null) || preg_match('/^\d+[\.\)]?$/', trim((string) ($r['soru'] ?? ''))) => 'soru metni boş veya geçersiz',
                count($sec) !== 4 || count(array_filter($sec)) !== 4 => '4 dolu seçenek gerekli',
                count(array_unique(array_map('mb_strtolower', $sec))) !== 4 => 'seçenekler birbirinden farklı olmalı',
                ! $kaynakOpsiyonel && ($dogruIndex === null || $dogruIndex < 0 || $dogruIndex > 3) => 'doğru cevap A-D olmalı',
                $kaynakOpsiyonel && $dogruIndex !== null && ($dogruIndex < 0 || $dogruIndex > 3) => 'doğru cevap A-D olmalı',
                ! $kaynakOpsiyonel && $gerekce === '' => 'doğru cevabın gerekçesi boş',
                ! $kaynakOpsiyonel && $kaynaklar === [] => 'en az bir doğrulanabilir kaynak gerekli',
                filled($r['konu'] ?? null) && ! array_key_exists($r['konu'], $konular) => 'bilinmeyen konu: '.$r['konu'],
                filled($sektor) && ! array_key_exists($sektor, $sektorler) => 'bilinmeyen sektör: '.$sektor,
                default => null,
            };

            if ($hata) {
                $hatalar[] = "{$no}. kayıt: {$hata}";

                continue;
            }

            $kayitlar[] = [
                'soru_kodu' => filled($r['soru_kodu'] ?? null) ? mb_substr(trim($r['soru_kodu']), 0, 60) : null,
                'surum' => max(1, (int) ($r['surum'] ?? 1)),
                'konu' => filled($r['konu'] ?? null) ? $r['konu'] : $varsayilanKonu,
                'zorluk' => array_key_exists($r['zorluk'] ?? '', config('isg.soru_bankasi.zorluklar')) ? $r['zorluk'] : 'orta',
                'soru' => trim($r['soru']),
                'secenekler' => $sec,
                'dogru_index' => $dogruIndex,
                'aciklama' => $gerekce !== '' ? $gerekce : null,
                'kaynaklar' => $kaynaklar ?: null,
                'kaynak' => $kaynaklar[0]['ad'] ?? null,
                'sektor_anahtari' => $sektor ?: null,
                'nace_onekleri' => SoruBankasiSorusu::naceOnekleriniHazirla(implode(',', (array) ($r['kapsam']['nace'] ?? []))),
                'inceleme_notu' => $r['inceleme_notu'] ?? null,
            ];
        }

        return ['kayitlar' => $kayitlar, 'hatalar' => $hatalar];
    }

    private static function duzMetinSoruListesiMi(string $metin): bool
    {
        $aVar = (bool) preg_match('/(?:^|\s|[☐□▢○●])\s*\*?\s*\(?A\)?[\)\.\-:]\s+\S/imu', $metin);
        $bVar = (bool) preg_match('/(?:^|\s|[☐□▢○●])\s*\*?\s*\(?B\)?[\)\.\-:]\s+\S/imu', $metin);

        return $aVar && $bVar;
    }

    /**
     * Aynı satırda yan yana duran şıkları ("☐ A) ... ☐ B) ...", "A) ...   B) ...")
     * ayrı satırlara böler.
     *
     * @param  array<int, string>  $satirlar
     * @return array<int, string>
     */
    private static function satirlariGenislet(array $satirlar): array
    {
        $sonuc = [];

        foreach ($satirlar as $satir) {
            // 1) Kutucuklu yan yana şıklar: "...☐ B) ..." veya "...□ C) ..." veya "...[ ] D) ..."
            $parcali = preg_replace('/(?<=\S)\s*(?=(?:[☐□▢○●]|\[\s*\])\s*\*?\s*\(?[A-Da-d]\)?[\)\.\-:]\s+)/u', "\n", $satir) ?? $satir;
            // 2) Sekme veya 2+ boşlukla ayrılmış yan yana şıklar: "A) xxx   B) yyy"
            $parcali = preg_replace('/(?<=\S)(?:\t+|\s{2,})(?=\*?\s*\(?[B-Db-d]\)?[\)\.\-:]\s+)/u', "\n", $parcali) ?? $parcali;

            foreach (explode("\n", $parcali) as $p) {
                $sonuc[] = $p;
            }
        }

        return $sonuc;
    }

    /** Satır "ÖN TEST" / "SON TEST" bölüm başlığıysa anahtarını döner. */
    private static function bolumBasligi(string $metin): ?string
    {
        $norm = static::norm($metin);
        $sonVar = str_contains($norm, 'sontest');
        $onVar = (bool) preg_match('/(?<!s)ontest/', $norm);

        if ($onVar && ! $sonVar) {
            return 'on_test';
        }
        if ($sonVar && ! $onVar) {
            return 'son_test';
        }

        return null;
    }

    /** Sınav kağıdı başlık / imza / ad-soyad satırı mı? */
    private static function formMetaSatiriMi(string $satir): bool
    {
        $norm = static::norm($satir);

        return str_starts_with($norm, 'adisoyadi')
            || str_starts_with($norm, 'gorevi')
            || str_starts_with($norm, 'katilimciimza')
            || str_starts_with($norm, 'egitmen')
            || str_starts_with($norm, 'aciklamaasagidaki')
            || str_starts_with($norm, 'issagligiveguvenligiegitimi')
            || str_starts_with($norm, 'konu');
    }

    /**
     * Word içindeki "CEVAP ANAHTARI" tablosunu okur:
     *   - 3 sütun: Soru No | Ön Test Doğru Cevap | Son Test Doğru Cevap
     *   - 2 sütun: Soru No | Doğru Cevap
     *
     * @param  array<int, array<int, string>>  $matris
     * @param  array{genel: array<int, string>, on_test: array<int, string>, son_test: array<int, string>}  $hedef
     */
    private static function cevapAnahtariTablosunuOku(array $matris, array &$hedef): bool
    {
        if (count($matris) < 2) {
            return false;
        }

        $baslik = array_map(fn (string $h) => static::norm($h), $matris[0]);
        $soruCol = null;
        $onCol = null;
        $sonCol = null;
        $tekCol = null;

        foreach ($baslik as $i => $b) {
            if ($soruCol === null && (str_contains($b, 'soru') || $b === 'no')) {
                $soruCol = $i;

                continue;
            }
            if (str_contains($b, 'sontest')) {
                $sonCol = $i;
            } elseif (preg_match('/(?<!s)ontest/', $b)) {
                $onCol = $i;
            } elseif (str_contains($b, 'cevap') || str_contains($b, 'dogru') || str_contains($b, 'yanit')) {
                $tekCol = $i;
            }
        }

        if ($soruCol === null || ($onCol === null && $sonCol === null && $tekCol === null)) {
            return false;
        }

        $okunan = 0;
        foreach (array_slice($matris, 1) as $satir) {
            $noHam = trim((string) ($satir[$soruCol] ?? ''));
            if (! preg_match('/\d+/', $noHam, $nm)) {
                continue;
            }
            $no = (int) $nm[0];
            if ($no < 1) {
                continue;
            }

            if ($onCol !== null && preg_match('/([A-Da-d])/u', (string) ($satir[$onCol] ?? ''), $m)) {
                $hedef['on_test'][$no] = strtoupper($m[1]);
                $okunan++;
            }
            if ($sonCol !== null && preg_match('/([A-Da-d])/u', (string) ($satir[$sonCol] ?? ''), $m)) {
                $hedef['son_test'][$no] = strtoupper($m[1]);
                $okunan++;
            }
            if ($tekCol !== null && preg_match('/([A-Da-d])/u', (string) ($satir[$tekCol] ?? ''), $m)) {
                $hedef['genel'][$no] = strtoupper($m[1]);
                $okunan++;
            }
        }

        return $okunan > 0;
    }

    /** @param  array<int, string>  $baslik */
    private static function tabloBaslikHaritasi(array $baslik): ?array
    {
        $harita = [];

        foreach ($baslik as $i => $h) {
            $n = static::norm($h);
            if ($n === '') {
                continue;
            }

            $esles = match (true) {
                in_array($n, ['soruno', 'sorunumarasi', 'sorusira', 'sorusirano', 'sira', 'sirano', 'no'], true) => null,
                $n === 'sorukodu' || $n === 'kod' => 'kod',
                str_contains($n, 'soru') => 'soru',
                in_array($n, ['a', 'sika', 'asikki', 'seceneka', 'asecenegi', 'secenek1', 'sik1'], true) => 'a',
                in_array($n, ['b', 'sikb', 'bsikki', 'secenekb', 'bsecenegi', 'secenek2', 'sik2'], true) => 'b',
                in_array($n, ['c', 'sikc', 'csikki', 'secenekc', 'csecenegi', 'secenek3', 'sik3'], true) => 'c',
                in_array($n, ['d', 'sikd', 'dsikki', 'secenekd', 'dsecenegi', 'secenek4', 'sik4'], true) => 'd',
                str_contains($n, 'dogru') || str_contains($n, 'cevap') || str_contains($n, 'yanit') => 'dogru',
                str_contains($n, 'gerekce') || str_contains($n, 'aciklama') => 'gerekce',
                str_contains($n, 'kaynak') || str_contains($n, 'mevzuat') => 'kaynak',
                str_contains($n, 'konu') => 'konu',
                str_contains($n, 'zorluk') => 'zorluk',
                str_contains($n, 'sektor') => 'sektor',
                str_contains($n, 'nace') => 'nace',
                default => null,
            };

            if ($esles !== null && ! isset($harita[$esles])) {
                $harita[$esles] = $i;
            }
        }

        return isset($harita['soru'], $harita['a'], $harita['b'], $harita['c'], $harita['d']) ? $harita : null;
    }

    /** @param  array<int, string>  $secenekler */
    private static function dogruIndeksCoz(string $ham, array $secenekler): ?int
    {
        $t = trim($ham);
        if ($t === '') {
            return null;
        }

        // "A", "B)", "C şıkkı", "D - ..."
        if (preg_match('/^\(?([A-Da-d])\)?(?:\s|$|[\)\.\-:])/u', $t, $m)) {
            return ord(strtoupper($m[1])) - 65;
        }

        // "1"–"4"
        if (preg_match('/^([1-4])$/', $t, $m)) {
            return (int) $m[1] - 1;
        }

        // Şık metninin aynısı yazıldıysa eşleştir
        $hedef = static::norm($t);
        foreach ($secenekler as $idx => $s) {
            if ($hedef !== '' && static::norm((string) $s) === $hedef) {
                return (int) $idx;
            }
        }

        return null;
    }

    private static function konuCoz(string $ham, string $varsayilan): string
    {
        $t = trim($ham);
        if ($t === '') {
            return $varsayilan;
        }

        $konular = config('isg.soru_bankasi.konular', []);
        if (array_key_exists($t, $konular)) {
            return $t;
        }

        $norm = static::norm($t);
        foreach ($konular as $anahtar => $ad) {
            if (static::norm($anahtar) === $norm || static::norm((string) $ad) === $norm) {
                return (string) $anahtar;
            }
        }

        return $varsayilan;
    }

    private static function zorlukCoz(string $ham): string
    {
        $n = static::norm($ham);

        return match (true) {
            str_contains($n, 'kolay') => 'kolay',
            str_contains($n, 'zor') => 'zor',
            default => 'orta',
        };
    }

    private static function sektorCoz(string $ham): ?string
    {
        $t = trim($ham);
        if ($t === '') {
            return null;
        }

        $sektorler = config('isg.risk_ai.sektorler', []);
        if (array_key_exists($t, $sektorler)) {
            return $t;
        }

        $norm = static::norm($t);
        foreach ($sektorler as $anahtar => $s) {
            if (static::norm((string) $anahtar) === $norm || static::norm((string) ($s['ad'] ?? '')) === $norm) {
                return (string) $anahtar;
            }
        }

        return null;
    }

    private static function norm(string $metin): string
    {
        $m = mb_strtolower(strtr($metin, ['İ' => 'i', 'I' => 'ı']));

        return preg_replace('/[^a-z0-9]/', '', strtr($m, ['ç' => 'c', 'ğ' => 'g', 'ı' => 'i', 'ö' => 'o', 'ş' => 's', 'ü' => 'u'])) ?? '';
    }
}
