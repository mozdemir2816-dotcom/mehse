<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use RuntimeException;
use ZipArchive;

/**
 * HAP Word şablonundaki tabloları tarar, takibe alınan tabloları okur ve Word üretiminde yalnız değişen
 * hücreleri (ve eklenen/silinen satırları) şablon biçimini bozmadan yerine yazar.
 *
 * - document.xml ~139 MB: bütün belgeye regex uygulanmaz; strpos ile akış taraması yapılır.
 * - Tablo kimliği: üst düzey tablo sırası + parmak izi (ilk iki satırın metni). Sıra tutmazsa parmak iziyle aranır.
 * - Resim, iç içe tablo, alan kodu veya içerik denetimi olan hücre kilitlidir; asla yazılmaz.
 * - Takip verisi ayrı dosyada (word_takip.json) tutulur; Livewire durumunu büyütmez.
 */
class HapWordTabloServisi
{
    private const KILIT_ISARETLERI = ['<w:drawing', '<w:pict', '<w:object', '<w:fldSimple', '<w:instrText', '<w:sdt', '<w:txbxContent'];

    public const ONERI_KELIMELERI = ['tatbikat', 'inceleme tarihi', '72 saat', 'ekipman', 'jeneratör', 'malzeme', 'cihaz', 'telsiz', 'stok', 'yelek', 'biyomedikal', 'araç', 'oksijen', 'yakıt'];

    // ───────────────────────── Takip verisi (ayrı dosya) ─────────────────────────

    public static function takipYolu(): string
    {
        return HapYonetimServisi::anaKlasor().DIRECTORY_SEPARATOR.'word_takip.json';
    }

    /** @return array{tablolar: array<string, array<string, mixed>>, metin_degisiklikleri: list<array<string, mixed>>} */
    public static function takipOku(): array
    {
        $yol = self::takipYolu();
        $ham = is_file($yol) ? json_decode((string) file_get_contents($yol), true) : null;
        $ham = is_array($ham) ? $ham : [];

        return [
            'tablolar' => is_array($ham['tablolar'] ?? null) ? $ham['tablolar'] : [],
            'metin_degisiklikleri' => is_array($ham['metin_degisiklikleri'] ?? null) ? array_values($ham['metin_degisiklikleri']) : [],
        ];
    }

    public static function takipKaydet(array $takip): void
    {
        File::ensureDirectoryExists(HapYonetimServisi::anaKlasor());
        file_put_contents(self::takipYolu(), json_encode($takip, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /**
     * Şablondan tabloyu okuyup takibe alır.
     *
     * @return array<string, mixed> takibe alınan kayıt
     */
    public static function takibeAl(string $sablonYolu, int $sira, string $ad, int $periyotAy, string $sorumlu = ''): array
    {
        $takip = self::takipOku();
        foreach ($takip['tablolar'] as $t) {
            if ((int) ($t['sira'] ?? -1) === $sira && ($t['sablon'] ?? '') === basename($sablonYolu)) {
                throw new RuntimeException('Bu tablo zaten takipte: '.($t['ad'] ?? ''));
            }
        }

        $okunan = self::tabloOku(self::belgeOku($sablonYolu), $sira);
        $baslik = '';
        foreach (self::dizin($sablonYolu) as $d) {
            if ($d['sira'] === $sira) {
                $baslik = $d['baslik'];
            }
        }

        $id = 'WT'.substr(md5($sira.'|'.$okunan['parmak_izi'].'|'.microtime()), 0, 10);
        $kayit = [
            'id' => $id,
            'ad' => trim($ad) !== '' ? trim($ad) : ($baslik !== '' ? $baslik : "Tablo {$sira}"),
            'sira' => $sira,
            'parmak_izi' => $okunan['parmak_izi'],
            'baslik' => $baslik,
            'sablon' => basename($sablonYolu),
            'periyot_ay' => in_array($periyotAy, [1, 3, 6, 12], true) ? $periyotAy : 6,
            'sorumlu' => trim($sorumlu),
            'alinma_tarihi' => now()->timezone('Europe/Istanbul')->format('d.m.Y'),
            'son_guncelleme' => '',
            'orijinal' => $okunan['orijinal'],
            'kilitli' => $okunan['kilitli'],
            'satirlar' => array_map(
                fn (array $h, int $i) => ['durum' => 'orijinal', 'kaynak' => $i, 'hucreler' => $h],
                $okunan['orijinal'],
                array_keys($okunan['orijinal'])
            ),
        ];

        $takip['tablolar'][$id] = $kayit;
        self::takipKaydet($takip);

        return $kayit;
    }

    /** Değişen hücre, silinen ve eklenen satır sayısı. @return array{hucre: int, silinen: int, eklenen: int} */
    public static function degisiklikSayisi(array $tablo): array
    {
        $hucre = $silinen = $eklenen = 0;
        foreach ((array) ($tablo['satirlar'] ?? []) as $s) {
            if (($s['durum'] ?? '') === 'yeni') {
                $eklenen++;

                continue;
            }
            if (($s['durum'] ?? '') === 'silindi') {
                $silinen++;

                continue;
            }
            $k = (int) ($s['kaynak'] ?? -1);
            foreach ((array) ($s['hucreler'] ?? []) as $j => $metin) {
                if (empty($tablo['kilitli'][$k][$j]) && (string) $metin !== (string) ($tablo['orijinal'][$k][$j] ?? '')) {
                    $hucre++;
                }
            }
        }

        return ['hucre' => $hucre, 'silinen' => $silinen, 'eklenen' => $eklenen];
    }

    /** Periyodu dolan veya hiç güncellenmemiş takip tablosu mu? */
    public static function suresiDoldu(array $tablo): bool
    {
        $son = trim((string) ($tablo['son_guncelleme'] ?? ''));
        if ($son === '') {
            return true;
        }
        try {
            $tarih = Carbon::createFromFormat('d.m.Y', $son, 'Europe/Istanbul')->startOfDay();
        } catch (\Throwable) {
            return true;
        }

        return $tarih->addMonths(max(1, (int) ($tablo['periyot_ay'] ?? 6)))->isPast();
    }

    // ───────────────────────── Şablon tarama ve önbellek ─────────────────────────

    public static function belgeOku(string $sablonYolu): string
    {
        $zip = new ZipArchive;
        if (! is_file($sablonYolu) || $zip->open($sablonYolu) !== true) {
            throw new RuntimeException('Word şablonu açılamadı: '.basename($sablonYolu));
        }
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();
        if (! is_string($xml) || $xml === '') {
            throw new RuntimeException('Şablonda word/document.xml bulunamadı.');
        }

        return $xml;
    }

    private static function onbellekAnahtari(string $sablonYolu): string
    {
        return md5(basename($sablonYolu).'|'.filesize($sablonYolu).'|'.filemtime($sablonYolu));
    }

    private static function onbellekKlasoru(): string
    {
        return HapYonetimServisi::anaKlasor().DIRECTORY_SEPARATOR.'onbellek';
    }

    /**
     * Önbellekli tablo dizini (yoksa şablonu tarar, metni de çıkarır).
     *
     * @return list<array<string, mixed>>
     */
    public static function dizin(string $sablonYolu, bool $tara = true): array
    {
        $anahtar = self::onbellekAnahtari($sablonYolu);
        $dizinYolu = self::onbellekKlasoru().DIRECTORY_SEPARATOR."tablo_dizini_{$anahtar}.json";
        if (is_file($dizinYolu)) {
            $d = json_decode((string) file_get_contents($dizinYolu), true);
            if (is_array($d)) {
                return $d;
            }
        }
        if (! $tara) {
            return [];
        }

        @ini_set('memory_limit', '1024M');
        @set_time_limit(300);
        $xml = self::belgeOku($sablonYolu);
        $dizin = self::tara($xml);
        File::ensureDirectoryExists(self::onbellekKlasoru());
        file_put_contents($dizinYolu, json_encode($dizin, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        file_put_contents(self::onbellekKlasoru().DIRECTORY_SEPARATOR."sablon_metni_{$anahtar}.txt", self::metinCikar($xml));

        return $dizin;
    }

    public static function sablonMetni(string $sablonYolu): string
    {
        self::dizin($sablonYolu);
        $yol = self::onbellekKlasoru().DIRECTORY_SEPARATOR.'sablon_metni_'.self::onbellekAnahtari($sablonYolu).'.txt';

        return is_file($yol) ? (string) file_get_contents($yol) : '';
    }

    /** @return list<array{sira: int, parmak_izi: string, baslik: string, ilk_satir: string, satir: int, sutun: int, metin_ozet: string}> */
    public static function tara(string $xml): array
    {
        $dizin = [];
        foreach (self::tabloAraliklari($xml) as $sira => [$bas, $son]) {
            $tablo = substr($xml, $bas, $son - $bas);
            $satirlar = self::elemanlar($tablo, 'w:tr');
            $metinler = [];
            $sutun = 0;
            foreach ($satirlar as [$rb, $rs]) {
                $satir = substr($tablo, $rb, $rs - $rb);
                $hucreler = array_map(
                    fn (array $h) => self::tekSatir(self::hucreMetni(substr($satir, $h[0], $h[1] - $h[0]))),
                    self::elemanlar($satir, 'w:tc')
                );
                $sutun = max($sutun, count($hucreler));
                $metinler[] = $hucreler;
                if (count($metinler) >= 6 && mb_strlen(implode(' ', array_merge(...$metinler)), 'UTF-8') > 600) {
                    break;
                }
            }

            $dizin[] = [
                'sira' => $sira,
                'parmak_izi' => self::parmakIziMetinden($metinler),
                'baslik' => self::oncekiBaslik($xml, $bas),
                'ilk_satir' => mb_substr(implode(' | ', $metinler[0] ?? []), 0, 200, 'UTF-8'),
                'satir' => count($satirlar),
                'sutun' => $sutun,
                'metin_ozet' => mb_substr(implode(' ', array_map(fn ($r) => implode(' ', $r), $metinler)), 0, 600, 'UTF-8'),
            ];
        }

        return $dizin;
    }

    /** Belgedeki tüm paragraf metinleri, her paragraf bir satır (metin sayımı için). */
    public static function metinCikar(string $xml): string
    {
        $parcalar = [];
        $pos = 0;
        $len = strlen($xml);
        while ($pos < $len) {
            $son = strpos($xml, '</w:p>', $pos);
            if ($son === false) {
                break;
            }
            $parca = substr($xml, $pos, $son - $pos);
            $pos = $son + 6;
            $bas = strrpos($parca, '<w:p>');
            $bas2 = strrpos($parca, '<w:p ');
            $bas = max($bas === false ? -1 : $bas, $bas2 === false ? -1 : $bas2);
            if ($bas < 0 || strpos($parca, '<w:t', $bas) === false) {
                continue;
            }
            $metin = self::paragrafMetni(substr($parca, $bas));
            if ($metin !== '') {
                $parcalar[] = $metin;
            }
        }

        return implode("\n", $parcalar)."\n";
    }

    public static function metinSay(string $metin, string $aranan): int
    {
        return $aranan === '' ? 0 : substr_count($metin, $aranan);
    }

    // ───────────────────────── Okuma ─────────────────────────

    /** @return array{orijinal: list<list<string>>, kilitli: list<list<bool>>, parmak_izi: string} */
    public static function tabloOku(string $xml, int $sira): array
    {
        $araliklar = self::tabloAraliklari($xml);
        if (! isset($araliklar[$sira])) {
            throw new RuntimeException("Şablonda {$sira} sıralı tablo yok.");
        }
        [$bas, $son] = $araliklar[$sira];

        return self::tabloIcerigi(substr($xml, $bas, $son - $bas));
    }

    /** @return array{orijinal: list<list<string>>, kilitli: list<list<bool>>, parmak_izi: string} */
    private static function tabloIcerigi(string $tablo): array
    {
        $orijinal = $kilitli = [];
        foreach (self::elemanlar($tablo, 'w:tr') as [$rb, $rs]) {
            $satir = substr($tablo, $rb, $rs - $rb);
            $m = $k = [];
            foreach (self::elemanlar($satir, 'w:tc') as [$hb, $hs]) {
                $hucre = substr($satir, $hb, $hs - $hb);
                $m[] = self::hucreMetni($hucre);
                $k[] = self::hucreKilitliMi($hucre);
            }
            $orijinal[] = $m;
            $kilitli[] = $k;
        }

        $ilkIki = array_map(fn (array $r) => array_map([self::class, 'tekSatir'], $r), array_slice($orijinal, 0, 2));

        return ['orijinal' => $orijinal, 'kilitli' => $kilitli, 'parmak_izi' => self::parmakIziMetinden($ilkIki)];
    }

    // ───────────────────────── Uygulama (Word üretimi) ─────────────────────────

    /**
     * @param  array<int|string, array<string, mixed>>  $takipTablolari
     * @return array{xml: string, rapor: array{tablo: int, hucre: int, satir_eklenen: int, satir_silinen: int, uyarilar: list<string>}}
     */
    public static function uygula(string $xml, array $takipTablolari): array
    {
        $rapor = ['tablo' => 0, 'hucre' => 0, 'satir_eklenen' => 0, 'satir_silinen' => 0, 'uyarilar' => []];
        if ($takipTablolari === []) {
            return ['xml' => $xml, 'rapor' => $rapor];
        }

        $araliklar = self::tabloAraliklari($xml);
        $parmakIzleri = null;
        $degisimler = [];
        $kullanilan = [];

        foreach ($takipTablolari as $t) {
            $ad = (string) ($t['ad'] ?? 'Tablo');
            $sayi = self::degisiklikSayisi($t);
            if ($sayi['hucre'] + $sayi['silinen'] + $sayi['eklenen'] === 0) {
                continue;
            }

            $sira = (int) ($t['sira'] ?? -1);
            $hedef = null;
            if (isset($araliklar[$sira]) && self::araliktanParmakIzi($xml, $araliklar[$sira]) === ($t['parmak_izi'] ?? '')) {
                $hedef = $sira;
            } else {
                $parmakIzleri ??= array_map(fn (array $a) => self::araliktanParmakIzi($xml, $a), $araliklar);
                $bulunan = array_keys($parmakIzleri, (string) ($t['parmak_izi'] ?? ''), true);
                if (count($bulunan) === 1) {
                    $hedef = $bulunan[0];
                }
            }

            if ($hedef === null || isset($kullanilan[$hedef])) {
                $rapor['uyarilar'][] = "“{$ad}” tablosu şablonda bulunamadı (sıra {$sira}); Word’e yazılmadı.";

                continue;
            }
            $kullanilan[$hedef] = true;

            [$bas, $son] = $araliklar[$hedef];
            [$yeniTablo, $sayac] = self::tabloyuYenidenKur(substr($xml, $bas, $son - $bas), $t);
            $degisimler[] = [$bas, $son, $yeniTablo];
            $rapor['tablo']++;
            $rapor['hucre'] += $sayac['hucre'];
            $rapor['satir_eklenen'] += $sayac['eklenen'];
            $rapor['satir_silinen'] += $sayac['silinen'];
        }

        if ($degisimler === []) {
            return ['xml' => $xml, 'rapor' => $rapor];
        }

        usort($degisimler, fn (array $a, array $b) => $a[0] <=> $b[0]);
        $parcalar = [];
        $son = 0;
        foreach ($degisimler as [$b, $s, $yeni]) {
            $parcalar[] = substr($xml, $son, $b - $son);
            $parcalar[] = $yeni;
            $son = $s;
        }
        $parcalar[] = substr($xml, $son);

        return ['xml' => implode('', $parcalar), 'rapor' => $rapor];
    }

    /** @return array{0: string, 1: array{hucre: int, eklenen: int, silinen: int}} */
    private static function tabloyuYenidenKur(string $tablo, array $t): array
    {
        $satirAraliklari = self::elemanlar($tablo, 'w:tr');
        $sayac = ['hucre' => 0, 'eklenen' => 0, 'silinen' => 0];
        if ($satirAraliklari === []) {
            return [$tablo, $sayac];
        }

        $kaynakDurum = [];
        $yeniSatirlar = [];
        foreach ((array) ($t['satirlar'] ?? []) as $s) {
            if (($s['durum'] ?? '') === 'yeni') {
                $yeniSatirlar[] = (array) ($s['hucreler'] ?? []);
            } elseif (isset($s['kaynak'])) {
                $kaynakDurum[(int) $s['kaynak']] = $s;
            }
        }

        $parcalar = [substr($tablo, 0, $satirAraliklari[0][0])];
        $sonSatirXml = '';
        foreach ($satirAraliklari as $i => [$rb, $rs]) {
            if ($i > 0) {
                $parcalar[] = substr($tablo, $satirAraliklari[$i - 1][1], $rb - $satirAraliklari[$i - 1][1]);
            }
            $satir = substr($tablo, $rb, $rs - $rb);
            $sonSatirXml = $satir;
            $durum = $kaynakDurum[$i] ?? null;

            if ($durum !== null && ($durum['durum'] ?? '') === 'silindi') {
                $sayac['silinen']++;

                continue;
            }

            if ($durum !== null) {
                $degisen = [];
                foreach ((array) ($durum['hucreler'] ?? []) as $j => $metin) {
                    if (empty($t['kilitli'][$i][$j]) && (string) $metin !== (string) ($t['orijinal'][$i][$j] ?? '')) {
                        $degisen[(int) $j] = (string) $metin;
                    }
                }
                if ($degisen !== []) {
                    [$satir, $n] = self::satirHucreleriniYaz($satir, $degisen, false);
                    $sayac['hucre'] += $n;
                }
            }
            $parcalar[] = $satir;
        }

        foreach ($yeniSatirlar as $hucreler) {
            $kopya = preg_replace(['/\sw14:(?:paraId|textId)="[^"]*"/', '/<w:vMerge(?:\s[^>]*)?\/>/'], '', $sonSatirXml) ?? $sonSatirXml;
            $hepsi = [];
            $hucreSayisi = count(self::elemanlar($kopya, 'w:tc'));
            for ($j = 0; $j < $hucreSayisi; $j++) {
                $hepsi[$j] = (string) ($hucreler[$j] ?? '');
            }
            [$kopya] = self::satirHucreleriniYaz($kopya, $hepsi, true);
            $parcalar[] = $kopya;
            $sayac['eklenen']++;
        }

        $parcalar[] = substr($tablo, end($satirAraliklari)[1]);

        return [implode('', $parcalar), $sayac];
    }

    /** @param array<int, string> $degisen @return array{0: string, 1: int} */
    private static function satirHucreleriniYaz(string $satir, array $degisen, bool $kilitliyiDeYaz): array
    {
        $hucreler = self::elemanlar($satir, 'w:tc');
        $parcalar = [];
        $son = 0;
        $n = 0;
        foreach ($hucreler as $j => [$hb, $hs]) {
            if (! array_key_exists($j, $degisen)) {
                continue;
            }
            $hucre = substr($satir, $hb, $hs - $hb);
            if (! $kilitliyiDeYaz && self::hucreKilitliMi($hucre)) {
                continue;
            }
            $parcalar[] = substr($satir, $son, $hb - $son);
            $parcalar[] = self::hucreyeYaz($hucre, $degisen[$j]);
            $son = $hs;
            $n++;
        }
        $parcalar[] = substr($satir, $son);

        return [implode('', $parcalar), $n];
    }

    /** Hücrenin ilk paragraf ve ilk run biçimini koruyarak metni yazar; diğer paragraflar kaldırılır. */
    private static function hucreyeYaz(string $hucre, string $metin): string
    {
        preg_match('/^<w:tc(?:\s[^>]*)?>/', $hucre, $m);
        $tcAc = $m[0] ?? '<w:tc>';
        $kalan = substr($hucre, strlen($tcAc));

        $tcPr = '';
        if (preg_match('/^\s*(<w:tcPr\/>|<w:tcPr(?:\s[^>]*)?>.*?<\/w:tcPr>)/s', $kalan, $m)) {
            $tcPr = $m[1];
        }

        $pAc = '<w:p>';
        $pPr = '';
        $rPr = '';
        $paragraflar = self::elemanlar($hucre, 'w:p');
        if ($paragraflar !== []) {
            $p = substr($hucre, $paragraflar[0][0], $paragraflar[0][1] - $paragraflar[0][0]);
            if (preg_match('/^<w:p(?:\s[^>]*?)?\/?>/', $p, $m)) {
                $pAc = str_ends_with($m[0], '/>') ? substr($m[0], 0, -2).'>' : $m[0];
            }
            if (preg_match('/^<w:p(?:\s[^>]*?)?>\s*(<w:pPr\/>|<w:pPr(?:\s[^>]*)?>.*?<\/w:pPr>)/s', $p, $m)) {
                $pPr = $m[1];
            }
            if (preg_match('/<w:r(?:\s[^>]*)?>\s*(<w:rPr>.*?<\/w:rPr>)/s', $p, $m)) {
                $rPr = $m[1];
            } elseif ($pPr !== '' && preg_match('/<w:rPr>.*?<\/w:rPr>/s', $pPr, $m)) {
                $rPr = $m[0];
            }
        }

        $run = '';
        if ($metin !== '') {
            $satirlar = array_map(
                fn (string $s) => '<w:t xml:space="preserve">'.htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8').'</w:t>',
                explode("\n", str_replace(["\r\n", "\r"], "\n", $metin))
            );
            $run = '<w:r>'.$rPr.implode('<w:br/>', $satirlar).'</w:r>';
        }

        return $tcAc.$tcPr.$pAc.$pPr.$run.'</w:p></w:tc>';
    }

    // ───────────────────────── Otomatik bölümler (mehse verisinden) ─────────────────────────

    /**
     * Kılavuz Tablo 2 "Değişiklik ve Güncelleme Kayıt Çizelgesi"ni mehse kayıtlarıyla doldurur.
     * Numaralı veri satırlarına sırayla yazar; kayıt fazlaysa son satırın biçimiyle satır ekler.
     * Kayıt yoksa belgeye dokunmaz. İmza sütunu boş bırakılır (elle imzalanır).
     *
     * @param  list<array<string, mixed>>  $kayitlar
     * @return array{xml: string, kayit: int, uyarilar: list<string>}
     */
    public static function degisiklikCizelgesiYaz(string $xml, array $kayitlar): array
    {
        $kayitlar = array_values(array_filter($kayitlar, fn ($k) => trim((string) ($k['konu'] ?? '')) !== ''));
        if ($kayitlar === []) {
            return ['xml' => $xml, 'kayit' => 0, 'uyarilar' => []];
        }

        $bulunan = self::tabloBul($xml, function (array $ilk): bool {
            $metin = mb_strtolower(implode(' ', array_merge(...$ilk)), 'UTF-8');

            return str_contains($metin, 'değişiklik ve güncelleme kayıt') || str_contains($metin, 'değişikliğin işlendiği');
        }, 60);
        if ($bulunan === null) {
            return ['xml' => $xml, 'kayit' => 0, 'uyarilar' => ['Tablo 2 (Değişiklik ve Güncelleme Kayıt Çizelgesi) şablonda bulunamadı; değişiklik kayıtları Word’e yazılmadı.']];
        }
        [$bas, $son] = $bulunan;
        $icerik = self::tabloIcerigi(substr($xml, $bas, $son - $bas));

        $veriSatirlari = [];
        foreach ($icerik['orijinal'] as $i => $r) {
            if ($i >= 2 && preg_match('/^\d+$/', trim((string) ($r[0] ?? ''))) && count($r) >= 5) {
                $veriSatirlari[] = $i;
            }
        }
        if ($veriSatirlari === []) {
            return ['xml' => $xml, 'kayit' => 0, 'uyarilar' => ['Tablo 2’de numaralı satır bulunamadı; değişiklik kayıtları Word’e yazılmadı.']];
        }

        $hucreler = function (array $k, int $sira, int $sutun): array {
            $isleyen = trim((string) ($k['isleyen'] ?? ''));
            $ad = $isleyen;
            $gorev = trim((string) ($k['gorev'] ?? ''));
            if ($gorev === '' && preg_match('/^(.*?)\s*\(([^()]*)\)\s*$/u', $isleyen, $m)) {
                $ad = trim($m[1]);
                $gorev = trim($m[2]);
            }
            $h = [(string) $sira, trim((string) $k['konu']), trim((string) ($k['tarih'] ?? '')), $gorev, $ad];

            return array_slice(array_pad($h, $sutun, ''), 0, $sutun);
        };

        $satirlar = array_map(
            fn (array $h, int $i) => ['durum' => 'orijinal', 'kaynak' => $i, 'hucreler' => $h],
            $icerik['orijinal'],
            array_keys($icerik['orijinal'])
        );
        foreach ($veriSatirlari as $n => $i) {
            $sutun = count($icerik['orijinal'][$i]);
            $satirlar[$i]['hucreler'] = isset($kayitlar[$n])
                ? self::imzaKoru($hucreler($kayitlar[$n], $n + 1, $sutun), $icerik['orijinal'][$i])
                : array_merge([(string) ($n + 1)], array_fill(0, $sutun - 1, ''));
        }
        $sonSutun = count($icerik['orijinal'][end($veriSatirlari)]);
        for ($n = count($veriSatirlari); $n < count($kayitlar); $n++) {
            $satirlar[] = ['durum' => 'yeni', 'kaynak' => null, 'hucreler' => $hucreler($kayitlar[$n], $n + 1, $sonSutun)];
        }

        $t = ['orijinal' => $icerik['orijinal'], 'kilitli' => $icerik['kilitli'], 'satirlar' => $satirlar];
        [$yeniTablo] = self::tabloyuYenidenKur(substr($xml, $bas, $son - $bas), $t);

        return ['xml' => substr($xml, 0, $bas).$yeniTablo.substr($xml, $son), 'kayit' => count($kayitlar), 'uyarilar' => []];
    }

    /**
     * Şablona dokunmadan plan metnine eklenen paragraflar (21.12.2026 Word denetimi O2, O3;
     * metinler kullanıcı onayıyla eklendi). Her biri, metni şununla başlayan paragrafın ARKASINA
     * aynı paragraf biçimiyle konur. Belgede "kontrol" ifadesi zaten varsa tekrar eklenmez.
     */
    public const PLAN_EKLERI = [
        'guncelleme_yontemi' => [
            'sonrasina' => 'HAP Hazırlama Komisyonu tarafından hazırlanan planlar HAP Başkanı tarafından onaylanarak',
            'kontrol' => 'Ocak ve Temmuz aylarında toplu olarak işlenir',
            'metin' => 'Personel birimi, HAP’ta görevi bulunan personelin ayrılma, görev yeri veya unvan değişikliğini HAP Ofisine yazılı olarak bildirir. İdari görevlerdeki değişiklikler plana derhal, ekip içi değişiklikler ise Ocak ve Temmuz aylarında toplu olarak işlenir. Her değişiklik “Değişiklik ve Güncelleme Kayıt Çizelgesi”ne (Tablo 2) kaydedilir. Plan her yıl 15 Ocak’a kadar güncellenerek inceleme makamına gönderilir; yıl içinde bir afet veya acil durum yaşanması hâlinde bu tarih beklenmeden güncellenir. (Yönetmelik Md. 15)',
        ],
        'tatbikat_usulu' => [
            'sonrasina' => 'Hastanemiz tarafından hazırlanan HAP Planı içinde yapılacak tatbikatlar öncesi',
            'kontrol' => 'Her yıl farklı bir senaryo uygulanır',
            'metin' => 'Masa başı ve saha tatbikatlarının tarihleri her yılın Ocak ayının ilk haftasında İl Sağlık Müdürlüğü Afetlerde Sağlık Hizmetleri Birimi ile birlikte belirlenir ve bildirilir. Her yıl farklı bir senaryo uygulanır. Tatbikatlarda Birim ve inceleme makamı yetkilileri hazır bulunur; tatbikat standart değerlendirme formuyla değerlendirilir ve tatbikat raporu Birime gönderilir. (Yönetmelik Md. 16)',
        ],
    ];

    /**
     * PLAN_EKLERI paragraflarını belgeye ekler.
     *
     * @param  array<string, array{sonrasina: string, kontrol: string, metin: string}>|null  $ekler
     * @return array{xml: string, eklenen: int, uyarilar: list<string>}
     */
    public static function planEkleriniYaz(string $xml, ?array $ekler = null): array
    {
        $eklenen = 0;
        $uyarilar = [];
        foreach ($ekler ?? self::PLAN_EKLERI as $ek) {
            if (str_contains($xml, self::xmlKacis($ek['kontrol']))) {
                continue;
            }
            $yer = self::paragrafBul($xml, $ek['sonrasina']);
            if ($yer === null) {
                $uyarilar[] = 'Plan eki yerleştirilemedi (“'.mb_substr($ek['sonrasina'], 0, 50, 'UTF-8').'…” paragrafı bulunamadı).';

                continue;
            }
            [, $son, $paragraf] = $yer;
            $pPr = preg_match('/<w:pPr>.*?<\/w:pPr>/s', $paragraf, $m) ? $m[0] : '';
            $pPr = (string) preg_replace(['/<w:sectPr\b.*?<\/w:sectPr>/s', '/<w:numPr>.*?<\/w:numPr>/s'], '', $pPr);
            $rPr = preg_match('/<w:r(?:\s[^>]*)?>\s*(<w:rPr>.*?<\/w:rPr>)/s', $paragraf, $m) ? $m[1] : '';
            $yeni = '<w:p>'.$pPr.'<w:r>'.$rPr.'<w:t xml:space="preserve">'.self::xmlKacis($ek['metin']).'</w:t></w:r></w:p>';
            $xml = substr($xml, 0, $son).$yeni.substr($xml, $son);
            $eklenen++;
        }

        return ['xml' => $xml, 'eklenen' => $eklenen, 'uyarilar' => $uyarilar];
    }

    /**
     * Metni verilen ifadeyle başlayan ilk düz paragrafı bulur (metin kutusu/iç içe paragraf hariç).
     *
     * @return array{0: int, 1: int, 2: string}|null [başlangıç, bitiş (</w:p> sonrası), paragraf XML]
     */
    private static function paragrafBul(string $xml, string $baslangic): ?array
    {
        $hedef = self::tekSatir($baslangic);
        $bosluk = mb_strpos($hedef, ' ', 0, 'UTF-8');
        $ilkKelime = self::xmlKacis($bosluk === false ? $hedef : mb_substr($hedef, 0, $bosluk, 'UTF-8'));
        $ara = 0;
        while (($p = strpos($xml, $ilkKelime, $ara)) !== false) {
            $ara = $p + 1;
            $bas = self::paragrafBasi($xml, $p);
            $sonEtiket = strpos($xml, '</w:p>', $p);
            if ($bas < 0 || $sonEtiket === false) {
                continue;
            }
            $son = $sonEtiket + 6;
            if ($son - $bas > 500000) {
                continue;
            }
            $paragraf = substr($xml, $bas, $son - $bas);
            if (str_contains($paragraf, '<w:txbxContent') || preg_match('/<w:p[ >]/', substr($paragraf, 4))) {
                continue;
            }
            preg_match_all('/<w:t(?:\s[^>]*)?>(.*?)<\/w:t>/s', $paragraf, $m);
            $metin = self::tekSatir(html_entity_decode(implode('', $m[1]), ENT_QUOTES | ENT_XML1, 'UTF-8'));
            if (str_starts_with($metin, $hedef)) {
                return [$bas, $son, $paragraf];
            }
            $ara = $son;
        }

        return null;
    }

    /** $p konumunu içeren paragrafın başı (geriye en fazla 300 KB bakılır; bulunamazsa -1). */
    private static function paragrafBasi(string $xml, int $p): int
    {
        $pencere = min($p, 300000);
        $parca = substr($xml, $p - $pencere, $pencere);
        $a1 = strrpos($parca, '<w:p>');
        $a2 = strrpos($parca, '<w:p ');
        $yer = max($a1 === false ? -1 : $a1, $a2 === false ? -1 : $a2);

        return $yer < 0 ? -1 : $p - $pencere + $yer;
    }

    private static function xmlKacis(string $s): string
    {
        return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    // ───────────────────────── Başlık numarası düzeltmeleri (21.12.2026, kullanıcı onayıyla) ─────────────────────────

    /**
     * Şablondaki başlık numarası hataları (bkz. masaüstü HAP_Baslik_Numaralari_Duzeltme_Listesi_21-12-2026.md).
     * Şablon değişmez; düzeltme yalnız Word çıktısına uygulanır.
     *
     * Her satır: [eski numara ('' = Word otomatik numarası, '+' = numarasız başlık), başlık başı, yeni numara (null = değişmez, '' = numarayı kaldır), yeni stil (null = değişmez), tam eşleşme]
     * Başlık satırları BELGE SIRASIYLA verilir; her biri bir öncekinden sonra aranır (aynı adlı başlıklar böyle ayrılır).
     * Başlık stili taşımayan paragraflar STIL_EKSIK_BASLIKLAR'dadır.
     */
    public const BASLIK_DUZELTMELERI = [
        // Birinci Bölüm — 8.1.4 atlanmış, "Acil Durum Aydınlatmaları" yanlış numarada
        ['', 'Hastanenin yatak durumu', '8.1.4', null, false],
        ['', 'Poliklinik Dağılımı', '8.1.5', null, true],
        ['', 'Ameliyathaneler (Branşlara göre)', '8.1.6', null, false],
        ['', 'Yoğun bakım yatak sayısı ve seviyeleri', '8.1.7', null, true],
        ['', 'Jeneratör', '8.1.8', null, true],
        ['', 'UPS', '8.1.9', null, true],
        ['', 'Yangın söndürme sistemleri', '8.1.10', null, true],
        ['', 'Heliport', '8.1.11', null, true],
        ['', 'Toplanma Alanları', '8.1.12', null, true],
        ['', 'Tahliye Alanları', '8.1.13', null, true],
        ['', 'Su Deposu', '8.1.14', null, true],
        ['', 'KBRN ÜNİTİ', '8.1.15', null, true],
        ['', 'Triyaj Alanları', '8.1.16', null, true],
        ['', 'Operasyon Alanları', '8.1.17', null, true],
        ['', 'Morg', '8.1.18', null, true],
        ['8.1.20', 'Afet Depoları', '8.1.19', null, false],
        ['', 'Asansörler ve sedye taşınabilen asansörler', '8.1.20', null, true],
        ['', 'Acil Durum Aydınlatmaları', '8.1.21', null, true],
        // Aynı otomatik listede kalanlar: numaraları değişmesin diye metne çevrilir (değerler aynı)
        ['', 'Trafo', '8.1.22', null, true],
        ['', 'Güvenlik giriş noktaları', '8.1.23', null, true],
        ['', 'Tıbbi, evsel nitelikli, tehlikeli, radyoaktif', '8.1.24', null, false],
        ['', 'Hastanede hizmet veren departman', '8.1.25', null, false],
        ['', 'Doktor dağılımı ve sayıları', '8.1.26', null, true],
        ['', 'Mevcut Durum Analizi', '8.1.27', null, true],
        ['', 'Personel durumu', '8.1.28', null, true],
        // İkinci Bölüm
        ['1', 'ACİL MÜDAHELE PLANI', '1. ', null, false],
        ['3.2.', 'Hastane Olay Yönetimi Araçları', '3.2', null, false],
        ['6.2', 'Yeni ve Özel Alanların Açılması', '6.3', null, false],
        ['7.2.', 'Hastane Afet Triyaj Alanındaki Faaliyetler', '7.2', null, false],
        ['8.', 'ACİL SERVİS VE HASTANE İÇİ HASTA TRAFİK AKIŞI', '8. ', null, false],
        ['13.', 'ÖLÜ VE KAYIPLARLA İLGİLİ İŞLEMLER', '13. ', null, false],
        // Olaya Özel Plan 2 — Kimyasal
        ['+', 'KBRN', '2.4', null, true],
        ['2.3.1', 'KBRN Genel Talimatı', '2.4.1', null, false],
        ['', 'Giyinme Bölümünde Yapılacaklar', '2.4.2', null, false],
        ['2.4', 'Hastanede Kimyasal Olaylara Hazırlık', '2.5', 'DZEY2', false],
        ['2.5', 'Dekontaminasyon Alanı ve Uygulamasında', '2.6', 'DZEY2', false],
        // Olaya Özel Plan 3 — Tahliye (otomatik liste 4…26 yerine 3.x)
        ['', 'HASTANEDE TAHLİYE GEREKTİREN DURUMLAR', '3.', null, false],
        ['', 'Tahliye ile ilgili Standart Operasyon Prosedürlerinin Esasları', '3.4', null, false],
        ['', 'Bursa Şehir Hastanesiacil Durum ve Afetlerde Tesis Tahliye Planı', '3.5', null, false],
        ['', 'Afet Koordinasyon Merkezinin Yeri', '3.5.1', null, true],
        ['', 'Afet Koordinasyon Merkezinde Bulunacak Malzemeler', '3.5.2', null, true],
        ['', 'Afet Koordinasyon Merkezinde Görevli Yöneticiler', '3.5.3', null, true],
        ['', 'Tahliye Komisyonu', '3.5.4', null, true],
        ['', 'Hastanede Afet Durumu İlan Edilecek Olaylar', '3.5.5', null, true],
        ['', 'Acil Müdahale Seti Bulunan Yerler', '3.5.6', null, true],
        ['', 'Hasta Transferinde Araçlar', '3.5.7', null, true],
        ['', 'Hastaların Tahliyesi', '3.5.8', null, true],
        ['', 'Hasta Olmayanların Tahliyesi', '3.5.9', null, true],
        ['', 'Ekipman Ve Malzemelerin Tahliyesi', '3.5.10', null, true],
        ['', 'Güvenlik Giriş Noktaları', '3.5.11', null, true],
        ['', 'Tahliye Sorumluları ve Nöbetçilerin Desteklenmesi', '3.5.12', null, true],
        ['', 'Genel Kurallar', '3.5.13', null, true],
        ['', 'Tahliye Kararının Verilmesi', '3.5.14', null, true],
        ['', 'Bekleme Esnasında Yapılması Gerekenler', '3.5.15', null, true],
        ['', 'Tahliye ve Geçiş', '3.5.16', null, true],
        ['', 'Yaralı toplama, toplama noktaları, tahliye alanları', '3.5.17', null, true],
        ['', 'Tahliye', '3.5.18', null, true],
        ['', 'Tahliye Yöntemleri', '3.5.18.1', null, true],
        ['', 'Hastane Binasının Tahliyesi', '3.5.19', null, true],
        ['', 'Ana Tahliye Planı', '3.5.19.1', null, true],
        // Olaya Özel Plan 4 ve 5 — ana başlıklar
        ['', 'HASTANENİN İŞ SÜREKLİLİĞİNDE KESİNTİ', '4.', null, true],
        ['', 'HASTANE PANDEMİ MÜDAHALE YÖNETİMİ', '5.', null, true],
        // Olaya Özel Plan 5 — Pandemi
        ['5.3', 'Pandemi (Salgın Hastalık) Müdahale Planlaması Hazırlıkları', null, 'DZEY2', false],
        ['1', 'Hastane Salgın Hastalık Müdahale Yönetiminin Organizasyonu', '5.5.1', null, false],
        ['2.', 'Hastane Kapasitesinin Değerlendirilmesi ve Artırılması', '5.6', null, false],
        ['5.6', 'Hastane Pandemi (Salgın Hastalık) Planı Uygulama Örnekleri', '5.12', 'DZEY2', false],
        ['5.6.1', 'Pandemi (Salgın Hastalık) Müdahalesinin', '5.12.1', null, false],
        // Olaya Özel Plan 6 ve 7 — Deprem, Sel
        ['6.4.5', 'Deprem Anı Yönlendirmesi', '6.5', null, false],
        ['6.4.6', 'Depremin Erken Teşhis ve Tespiti', '6.6', null, false],
        ['7.6.4', 'Erken Teşhis Ve Tespiti', '7.7', null, false],
        // Olaya Özel Plan 8 — Sabotaj
        ['8.', 'Sabotaj Halinde Yapılması Gerekenler', '8.2', null, false],
        ['', 'Sabotaj Şekilleri ve Alınması Gereken Tedbirler', '8.5.1', null, false],
        ['', 'SABOTAJ Uygulamasında Dikkat Edilecek Hususlar', '8.6', null, false],
        ['', 'Sabotajlara Karşı Alınacak Önlemler', '8.7', null, false],
        ['6.', 'Koruma ve Önleme Tedbirleri', '8.8', null, false],
        ['6.1', 'Hazırlık Bakımından', '8.8.1', null, false],
        ['6.2', 'Teknik Bakımdan', '8.8.2', null, false],
        ['6.3', 'Koruma Bakımından', '8.8.3', null, false],
        ['6.4', 'Koruma Grupları ve Görevleri', '8.8.4', null, false],
        ['6.5', 'Alınan İhbar Neticesinde', '8.8.5', null, false],
        ['6.7', 'Bomba ve Tehditlere Karşı Alınacak Tedbirler', '8.9', null, false],
        ['6.8', 'Tehdit haberinin alınması', '8.9.1', null, false],
        ['6.9', 'Tahliye', '8.9.2', null, true],
        ['6.10', 'Toplu Eylemler Karşısında Uygulanacak Hareket Tarzı', '8.10', null, false],
        ['6.11', 'Tabii Afet Hallerinde Yardım Yükümlülüğü', '8.11', null, false],
        ['6.12', 'İlgili Kurum, Kuruluş ve Genel Kollukla İrtibat', '8.12', null, false],
        // Olaya Özel Plan 13 — Göç
        ['13.1', 'Olay Yönetim Ekibi Tarafından Müdahalenin Yönetimi', '13.2', null, false],
        ['13.2', 'Hastanede Göçmen Başvurularında', '13.3', null, false],
    ];

    /** Numarası doğru ama başlık stili verilmemiş (İçindekiler’de görünmeyen) paragraflar: [numara, başlık başı, stil]. */
    public const STIL_EKSIK_BASLIKLAR = [
        ['7.2.2', 'Alandaki Personel', 'DZEY3'],
        ['7.2.4', 'Sağlık Görevlileri ve Taşıyıcı Personel', 'DZEY3'],
        ['7.4.4', 'Acil Servis Personelinin ve Acil Dışından Destek Personelin', 'DZEY3'],
        ['1.2', 'Hastanede Yangın Durumunda Personel Müdahale Algoritması', 'DZEY2'],
        ['5.10', 'Hastanede Enfeksiyondan Korunma ve Kontrol Önlemleri', 'DZEY2'],
        ['7.6.2', 'Olay Sırasında', 'DZEY3'],
        ['8.4', 'Olay Yönetim Ekibi Tarafından Müdahalenin Yönetimi', 'DZEY2'],
    ];

    /**
     * Başlık olmayan ama düzeltilen başlıklarla aynı otomatik listede duran paragraflar: listeden çıkarılır
     * (yoksa liste numarası kayar). [metin başı, yeni numara ('' = numarasız)]
     */
    public const LISTEDEN_CIKAR = [
        ['Tahliye Görevlileri; Hastaların güvenli yerlere transferi', ''],
        ['Tahliye Standart Operasyon Prosedürü Ek 1-B SOP No 23', ''],
    ];

    /**
     * Başlık numarası ve stil düzeltmelerini uygular.
     *
     * @return array{xml: string, duzeltilen: int, bulunamayan: list<string>}
     */
    public static function basliklariDuzelt(string $xml, string $numaralamaXml = '', ?array $duzeltmeler = null, ?array $stilEksik = null, ?array $listedenCikar = null): array
    {
        $listedenCikar ??= self::LISTEDEN_CIKAR;
        $duzeltmeler ??= self::BASLIK_DUZELTMELERI;
        $stilEksik ??= self::STIL_EKSIK_BASLIKLAR;
        $basliklar = self::baslikParagraflari($xml);
        $islemler = [];
        $bulunamayan = [];
        $imlec = 0;
        foreach ($duzeltmeler as [$eski, $baslik, $yeni, $stil, $tam]) {
            $bulundu = false;
            for ($k = $imlec; $k < count($basliklar); $k++) {
                $b = $basliklar[$k];
                $otomatik = $b['numarali'];
                if ($eski === '' ? ! $otomatik : $otomatik) {
                    continue;
                }
                $hedef = self::eslesmeAnahtari(($eski === '+' ? '' : $eski).' '.$baslik);
                if ($tam ? $b['anahtar'] !== $hedef : ! str_starts_with($b['anahtar'], $hedef)) {
                    continue;
                }
                $islemler[] = [$b['bas'], $b['son'], self::paragrafiDuzelt($b['xml'], $eski, $yeni, $stil, $numaralamaXml)];
                $imlec = $k + 1;
                $bulundu = true;
                break;
            }
            if (! $bulundu) {
                $bulunamayan[] = trim(ltrim($eski, '+').' '.$baslik);
            }
        }
        foreach ($listedenCikar as [$baslik, $yeni]) {
            $yer = self::stilsizParagrafBul($xml, '', $baslik, true);
            if ($yer === null) {
                $bulunamayan[] = $baslik;

                continue;
            }
            $islemler[] = [$yer[0], $yer[1], self::paragrafiDuzelt($yer[2], '', $yeni, null, $numaralamaXml)];
        }
        foreach ($stilEksik as [$no, $baslik, $stil]) {
            $yer = self::stilsizParagrafBul($xml, $no, $baslik);
            if ($yer === null) {
                $bulunamayan[] = $no.' '.$baslik;

                continue;
            }
            $islemler[] = [$yer[0], $yer[1], self::paragrafiDuzelt($yer[2], $no, null, $stil, $numaralamaXml)];
        }

        // 139 MB’lık belgeyi her düzeltmede yeniden kopyalamamak için parçaları tek seferde birleştir
        usort($islemler, fn ($a, $b) => $a[0] <=> $b[0]);
        $parcalar = [];
        $imlec = 0;
        foreach ($islemler as [$bas, $son, $yeniParagraf]) {
            if ($bas < $imlec) {
                continue; // aynı paragrafa ikinci düzeltme gelmez
            }
            $parcalar[] = substr($xml, $imlec, $bas - $imlec);
            $parcalar[] = $yeniParagraf;
            $imlec = $son;
        }
        $parcalar[] = substr($xml, $imlec);

        return ['xml' => implode('', $parcalar), 'duzeltilen' => count($islemler), 'bulunamayan' => $bulunamayan];
    }

    /** @return list<array{bas: int, son: int, xml: string, anahtar: string, numarali: bool}> */
    private static function baslikParagraflari(string $xml): array
    {
        $liste = [];
        $ara = 0;
        while (preg_match('/<w:pStyle w:val="(?:DZEY[123]|Dzey4)"\/>/', $xml, $m, PREG_OFFSET_CAPTURE, $ara)) {
            $p = $m[0][1];
            $ara = $p + 1;
            $bas = self::paragrafBasi($xml, $p);
            $sonEtiket = strpos($xml, '</w:p>', $p);
            if ($bas < 0 || $sonEtiket === false) {
                continue;
            }
            $son = $sonEtiket + 6;
            $paragraf = substr($xml, $bas, $son - $bas);
            if (str_contains($paragraf, '<w:txbxContent') || preg_match('/<w:p[ >]/', substr($paragraf, 4))) {
                continue;
            }
            $liste[] = [
                'bas' => $bas, 'son' => $son, 'xml' => $paragraf,
                'anahtar' => self::eslesmeAnahtari(self::paragrafDuzMetni($paragraf)),
                'numarali' => (bool) preg_match('/<w:numId w:val="[1-9]\d*"\/>/', $paragraf),
            ];
            $ara = $son;
        }

        return $liste;
    }

    /** @return array{0: int, 1: int, 2: string}|null */
    private static function stilsizParagrafBul(string $xml, string $no, string $baslik, ?bool $numarali = null): ?array
    {
        // Word metni run’lara bölebilir: aramayı başlığın en uzun kelimesiyle yap
        $kelimeler = preg_split('/[^\p{L}\p{N}]+/u', $baslik, -1, PREG_SPLIT_NO_EMPTY) ?: [$baslik];
        usort($kelimeler, fn ($a, $b) => mb_strlen($b, 'UTF-8') <=> mb_strlen($a, 'UTF-8'));
        $hedef = self::eslesmeAnahtari($no.' '.$baslik);
        foreach (array_slice($kelimeler, 0, 3) as $kelime) {
            $yer = self::stilsizParagrafAra($xml, self::xmlKacis($kelime), $hedef, $numarali);
            if ($yer !== null) {
                return $yer;
            }
        }

        return null;
    }

    /** @return array{0: int, 1: int, 2: string}|null */
    private static function stilsizParagrafAra(string $xml, string $parca, string $hedef, ?bool $numarali): ?array
    {
        $ara = 0;
        while (($p = strpos($xml, $parca, $ara)) !== false) {
            $ara = $p + 1;
            $bas = self::paragrafBasi($xml, $p);
            $sonEtiket = strpos($xml, '</w:p>', $p);
            if ($bas < 0 || $sonEtiket === false || $sonEtiket + 6 - $bas > 200000) {
                continue;
            }
            $paragraf = substr($xml, $bas, $sonEtiket + 6 - $bas);
            $listede = (bool) preg_match('/<w:numId w:val="[1-9]\d*"\/>/', $paragraf);
            if (preg_match('/<w:pStyle w:val="(?:T\d|DZEY[123]|Dzey4)"/', $paragraf) || preg_match('/<w:p[ >]/', substr($paragraf, 4)) || ($numarali !== null && $listede !== $numarali)) {
                continue;
            }
            if (str_starts_with(self::eslesmeAnahtari(self::paragrafDuzMetni($paragraf)), $hedef)) {
                return [$bas, $sonEtiket + 6, $paragraf];
            }
        }

        return null;
    }

    /** Tek paragrafın numarasını ve/veya stilini değiştirir. */
    private static function paragrafiDuzelt(string $p, string $eski, ?string $yeni, ?string $stil, string $numaralamaXml): string
    {
        if (! str_contains($p, '<w:pPr>')) {
            $p = (string) preg_replace('/^(<w:p(?:\s[^>]*)?>)/', '$1<w:pPr></w:pPr>', $p, 1);
        }
        if ($stil !== null) {
            $p = str_contains($p, '<w:pStyle ')
                ? (string) preg_replace('/<w:pStyle w:val="[^"]*"\/>/', '<w:pStyle w:val="'.$stil.'"/>', $p, 1)
                : str_replace('<w:pPr>', '<w:pPr><w:pStyle w:val="'.$stil.'"/>', $p);
        }
        if ($yeni === null) {
            return $p;
        }
        if ($eski === '+') {
            $rPr = preg_match('/<w:r(?:\s[^>]*)?>\s*(<w:rPr>.*?<\/w:rPr>)/s', $p, $m) ? $m[1] : '';

            return (string) preg_replace('/<\/w:pPr>/', '</w:pPr><w:r>'.$rPr.'<w:t xml:space="preserve">'.self::xmlKacis($yeni).'</w:t></w:r><w:r>'.$rPr.'<w:tab/></w:r>', $p, 1);
        }
        if ($eski === '') {
            // Otomatik numara: listeden çıkar, numarayı metin olarak yaz; liste girintisi korunur
            $girinti = '';
            if (preg_match('/<w:numPr>.*?<w:ilvl w:val="(\d+)"\/>.*?<w:numId w:val="(\d+)"\/>.*?<\/w:numPr>|<w:numPr>.*?<w:numId w:val="(\d+)"\/>.*?<\/w:numPr>/s', $p, $m)) {
                $numId = $m[2] !== '' ? $m[2] : ($m[3] ?? '');
                $ilvl = $m[1] !== '' ? $m[1] : '0';
                $girinti = self::listeGirintisi($numaralamaXml, $numId, $ilvl);
            }
            $p = (string) preg_replace('/<w:numPr>.*?<\/w:numPr>/s', '', $p, 1);
            if ($girinti !== '' && ! preg_match('/<w:pPr>.*?<w:ind\b.*?<\/w:pPr>/s', $p)) {
                $p = (string) preg_replace('/(<w:pPr>(?:<w:pStyle [^>]*\/>)?)/', '$1'.$girinti, $p, 1);
            }
            if ($yeni === '') {
                return $p;
            }
            $rPr = preg_match('/<w:r(?:\s[^>]*)?>\s*(<w:rPr>.*?<\/w:rPr>)/s', $p, $m) ? $m[1] : '';
            $numara = '<w:r>'.$rPr.'<w:t xml:space="preserve">'.self::xmlKacis($yeni).'</w:t></w:r><w:r>'.$rPr.'<w:tab/></w:r>';

            return (string) preg_replace('/<\/w:pPr>/', '</w:pPr>'.$numara, $p, 1);
        }

        // Elle yazılmış numara: paragrafın başındaki "eski" karakterleri (run’lara bölünmüş olabilir) "yeni" ile değiştir
        $kalan = mb_strlen($eski, 'UTF-8');
        $ilk = true;

        return (string) preg_replace_callback('/(<w:t(?:\s[^>]*)?>)(.*?)(<\/w:t>)/s', function (array $m) use (&$kalan, &$ilk, $yeni) {
            if ($kalan <= 0) {
                return $m[0];
            }
            $metin = html_entity_decode($m[2], ENT_QUOTES | ENT_XML1, 'UTF-8');
            $bosluk = $ilk ? (string) preg_replace('/^(\s*).*$/su', '$1', $metin) : '';
            $govde = mb_substr($metin, mb_strlen($bosluk, 'UTF-8'), null, 'UTF-8');
            $al = min($kalan, mb_strlen($govde, 'UTF-8'));
            $kalan -= $al;
            $yeniMetin = ($ilk ? $bosluk.$yeni : '').mb_substr($govde, $al, null, 'UTF-8');
            $ilk = false;
            $acilis = str_contains($m[1], 'xml:space') ? $m[1] : '<w:t xml:space="preserve">';

            return $acilis.self::xmlKacis($yeniMetin).$m[3];
        }, $p);
    }

    /** numbering.xml’den listenin o düzeyindeki girinti (w:ind) öğesi. */
    private static function listeGirintisi(string $numaralamaXml, string $numId, string $ilvl): string
    {
        if ($numaralamaXml === '' || ! preg_match('/<w:num w:numId="'.preg_quote($numId, '/').'"[^>]*>.*?<w:abstractNumId w:val="(\d+)"\/>/s', $numaralamaXml, $m)) {
            return '';
        }
        if (! preg_match('/<w:abstractNum [^>]*w:abstractNumId="'.$m[1].'"[^>]*>(.*?)<\/w:abstractNum>/s', $numaralamaXml, $a)
            || ! preg_match('/<w:lvl [^>]*w:ilvl="'.preg_quote($ilvl, '/').'"[^>]*>(.*?)<\/w:lvl>/s', $a[1], $l)
            || ! preg_match('/<w:ind\b[^>]*\/>/', $l[1], $ind)) {
            return '';
        }

        return $ind[0];
    }

    private static function paragrafDuzMetni(string $p): string
    {
        preg_match_all('/<w:t(?:\s[^>]*)?>(.*?)<\/w:t>/s', $p, $m);

        return html_entity_decode(implode('', $m[1]), ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    /** Yalnız harf ve rakamlar, Türkçe küçük harf: "6.2  Yeni…" = "62yeni…". */
    private static function eslesmeAnahtari(string $s): string
    {
        return (string) preg_replace('/[^\p{L}\p{N}]+/u', '', self::kucukHarf($s));
    }

    // ───────────────────────── Word → mehse eşitleme (Word gerçek kaynak, kullanıcı kararı 21.12.2026) ─────────────────────────

    /**
     * Şablondaki HAP Hazırlama Komisyonu tablosunu (No | Adı Soyadı | Görevi | İmza) okur.
     *
     * @return list<array{ad: string, gorev: string}>
     */
    public static function komisyonTablosu(string $xml): array
    {
        $bulunan = self::tabloBul($xml, function (array $ilk): bool {
            $baslik = array_map(fn ($h) => self::kucukHarf($h), $ilk[0] ?? []);

            return in_array('adı soyadı', $baslik, true) && in_array('görevi', $baslik, true) && in_array('imza', $baslik, true);
        }, 80);
        if ($bulunan === null) {
            return [];
        }
        $icerik = self::tabloIcerigi(substr($xml, $bulunan[0], $bulunan[1] - $bulunan[0]));
        $uyeler = [];
        foreach (array_slice($icerik['orijinal'], 1) as $r) {
            $ad = self::tekSatir((string) ($r[1] ?? ''));
            if ($ad !== '') {
                $uyeler[] = ['ad' => $ad, 'gorev' => self::tekSatir((string) ($r[2] ?? ''))];
            }
        }

        return $uyeler;
    }

    /** Diğer üye satırlarının görev öneki (Word’de olup Md. 8 zorunlu unvanlarına denk gelmeyen üyeler). */
    public const DIGER_UYE_ONEKI = 'Diğer üye — ';

    /**
     * mehse komisyon listesini Word tablosuna göre eşitler. Md. 8 unvanı Word görevine eşlenir;
     * eşi olmayan unvanda mehse’deki kişi Word komisyonunda varsa korunur, yoksa boşaltılır.
     * Word’de olup hiçbir unvana düşmeyen üyeler "Diğer üye" satırı olarak eklenir.
     * Kişi değişen satırın sertifika durumu "Teyit Edilecek"e döner.
     *
     * @param  list<array<string, mixed>>  $komisyon
     * @param  list<array{ad: string, gorev: string}>  $word
     * @return array{komisyon: list<array<string, mixed>>, degisiklikler: list<array{gorev: string, eski: string, yeni: string}>}
     */
    public static function komisyonuEsitle(array $komisyon, array $word): array
    {
        $kurallar = [
            [['başhekim yardımcı'], fn ($g) => str_contains($g, 'başhekim yardımcı')],
            [['başhekim'], fn ($g) => str_starts_with($g, 'başhekim') && ! str_contains($g, 'yardımcı')],
            [['idari ve mali'], fn ($g) => str_contains($g, 'idari ve mali') && ! self::yardimciMi($g)],
            [['hasta hizmetleri'], fn ($g) => (str_contains($g, 'hasta hizmetleri') || str_contains($g, 'otelcilik') || str_contains($g, 'destek ve kalite hizmetleri müdür')) && ! self::yardimciMi($g)],
            [['sağlık bakım'], fn ($g) => str_contains($g, 'sağlık bakım') && ! self::yardimciMi($g)],
            [['acil', 'hekim'], fn ($g) => str_contains($g, 'acil') && str_contains($g, 'hekim')],
            [['acil', 'hemşire'], fn ($g) => str_contains($g, 'acil') && str_contains($g, 'hemşire')],
            [['ameliyathane', 'hekim'], fn ($g) => str_contains($g, 'ameliyathane') && str_contains($g, 'hekim')],
            [['ameliyathane', 'hemşire'], fn ($g) => str_contains($g, 'ameliyathane') && str_contains($g, 'hemşire')],
            [['yoğun bakım', 'hekim'], fn ($g) => str_contains($g, 'yoğun bakım') && str_contains($g, 'hekim')],
            [['yoğun bakım', 'hemşire'], fn ($g) => str_contains($g, 'yoğun bakım') && str_contains($g, 'hemşire')],
            [['halk sağlığı'], fn ($g) => str_contains($g, 'halk sağlığı')],
            [['güvenlik'], fn ($g) => str_contains($g, 'güvenlik') && ! str_contains($g, 'iş güvenliği')],
            [['döner sermaye'], fn ($g) => str_contains($g, 'döner sermaye')],
            [['enfeksiyon'], fn ($g) => str_contains($g, 'enfeksiyon')],
            [['hap ofis'], fn ($g) => str_contains($g, 'hap ofis') || str_contains($g, 'hap sekret')],
            [['kalite direktör'], fn ($g) => str_contains($g, 'kalite direktör')],
            [['sivil savunma'], fn ($g) => str_contains($g, 'sivil savunma')],
            [['iş sağlığı'], fn ($g) => str_contains($g, 'isg') || str_contains($g, 'iş sağlığı') || str_contains($g, 'iş güvenliği') || str_contains($g, 'işyeri hekim')],
        ];
        $kullanilan = [];
        $wordKisiler = [];
        foreach ($word as $i => $u) {
            $wordKisiler[self::kisiAnahtari($u['ad'])] = $i;
        }

        $eskiDigerler = [];
        $sonuc = [];
        $degisiklikler = [];
        foreach ($komisyon as $k) {
            $gorev = (string) ($k['zorunlu_gorev'] ?? '');
            if (str_starts_with($gorev, self::DIGER_UYE_ONEKI)) {
                $eskiDigerler[self::kisiAnahtari((string) ($k['ad_soyad'] ?? ''))] = $k;

                continue;
            }
            $g = self::kucukHarf($gorev);
            $eski = trim((string) ($k['ad_soyad'] ?? ''));
            $kural = null;
            foreach ($kurallar as [$anahtarlar, $kosul]) {
                if (array_filter($anahtarlar, fn ($a) => ! str_contains($g, $a)) === []) {
                    $kural = $kosul;
                    break;
                }
            }
            $eslesen = [];
            if ($kural !== null) {
                foreach ($word as $i => $u) {
                    if (! isset($kullanilan[$i]) && $kural(self::kucukHarf($u['gorev']))) {
                        $eslesen[] = $i;
                    }
                }
            }
            if ($eslesen !== []) {
                $yeni = implode(' / ', array_map(fn ($i) => $word[$i]['ad'], $eslesen));
                foreach ($eslesen as $i) {
                    $kullanilan[$i] = true;
                }
                $bulunan = $eslesen;
            } else {
                // Word’de bu unvan yok: mehse’deki kişi(ler) Word komisyonunda varsa korunur
                $kalan = [];
                $bulunan = [];
                foreach (array_filter(array_map('trim', explode('/', $eski))) as $kisi) {
                    $i = $wordKisiler[self::kisiAnahtari($kisi)] ?? null;
                    if ($i !== null) {
                        $kalan[] = $word[$i]['ad'];
                        $kullanilan[$i] = true;
                        $bulunan[] = $i;
                    }
                }
                $yeni = implode(' / ', $kalan);
            }
            if (self::kisiKumesi($yeni) !== self::kisiKumesi($eski)) {
                $degisiklikler[] = ['gorev' => $gorev, 'eski' => $eski, 'yeni' => $yeni];
                $k['sertifika'] = $yeni === '' ? 'Eksik / Girilecek' : 'Teyit Edilecek';
            }
            $k['ad_soyad'] = $yeni;
            // Kişinin Word komisyon tablosundaki görevi (EK 3-B imza listesinde kullanılır)
            $k['word_gorevler'] = [];
            foreach ($bulunan as $i) {
                $k['word_gorevler'][$word[$i]['ad']] = $word[$i]['gorev'];
            }
            $sonuc[] = $k;
        }

        foreach ($word as $i => $u) {
            if (isset($kullanilan[$i])) {
                continue;
            }
            $eskiSatir = $eskiDigerler[self::kisiAnahtari($u['ad'])] ?? null;
            if ($eskiSatir === null) {
                $degisiklikler[] = ['gorev' => self::DIGER_UYE_ONEKI.$u['gorev'], 'eski' => '', 'yeni' => $u['ad']];
            }
            $sonuc[] = [
                'zorunlu_gorev' => self::DIGER_UYE_ONEKI.$u['gorev'],
                'ad_soyad' => $u['ad'],
                'egitim_turu' => $eskiSatir['egitim_turu'] ?? 'HAP Uygulayıcı (3 Gün)',
                'sertifika' => $eskiSatir['sertifika'] ?? 'Teyit Edilecek',
                'word_gorevler' => [$u['ad'] => $u['gorev']],
            ];
        }
        foreach ($eskiDigerler as $anahtar => $k) {
            if (! isset($wordKisiler[$anahtar])) {
                $degisiklikler[] = ['gorev' => (string) $k['zorunlu_gorev'], 'eski' => (string) ($k['ad_soyad'] ?? ''), 'yeni' => ''];
            }
        }
        foreach ($sonuc as $n => &$k) {
            $k = ['no' => $n + 1] + $k;
        }
        unset($k);

        return ['komisyon' => $sonuc, 'degisiklikler' => $degisiklikler];
    }

    /** "A / B" ile "B / A" aynı kişi kümesidir. */
    private static function kisiKumesi(string $adlar): string
    {
        $k = array_map(fn ($a) => self::kisiAnahtari($a), array_filter(array_map('trim', explode('/', $adlar))));
        sort($k);

        return implode('|', $k);
    }

    private static function yardimciMi(string $g): bool
    {
        return str_contains($g, 'yardımcı') || str_contains($g, 'yard.') || preg_match('/\byrd\b/u', $g) === 1;
    }

    /** Türkçe küçük harf (İ→i, I→ı). */
    private static function kucukHarf(string $s): string
    {
        return mb_strtolower(str_replace(['İ', 'I'], ['i', 'ı'], self::tekSatir($s)), 'UTF-8');
    }

    /** Unvan ve parantez atılmış, büyük/küçük harf duyarsız kişi anahtarı ("Doç.Dr. Canan DEMİR" = "Canan Demir"). */
    private static function kisiAnahtari(string $ad): string
    {
        $ad = (string) preg_replace('/\([^)]*\)/u', ' ', $ad);
        $ad = (string) preg_replace('/(?<!\p{L})(Prof|Doç|Dr|Uzm|Op|Yrd|Öğr|Gör)(?!\p{L})\.?/u', ' ', $ad);

        return self::kucukHarf(str_replace('.', ' ', $ad));
    }

    /** İmza sütunundaki mevcut içerik (taranmış imza vb.) korunur. */
    private static function imzaKoru(array $yeni, array $eski): array
    {
        if (count($yeni) >= 6) {
            $yeni[5] = (string) ($eski[5] ?? '');
        }

        return $yeni;
    }

    /**
     * Ek 1-C Form-44 (Eğitim-Tatbikat Planı) masa başı ve saha tatbikatı tarih hücrelerine mehse’deki
     * tarihleri yazar; hücredeki saat satırı korunur. Tarih girilmemişse dokunmaz, uyarı döner.
     *
     * @return array{xml: string, hucre: int, uyarilar: list<string>}
     */
    public static function tatbikatTarihleriYaz(string $xml, string $masabasi, string $saha): array
    {
        $uyarilar = [];
        $hedefler = [];
        foreach (['masabaşı' => [$masabasi, 'Masa başı'], 'uygulama tatbikat' => [$saha, 'Saha (uygulama)']] as $anahtar => [$tarihMetni, $etiket]) {
            $tarih = self::tarihNormalize($tarihMetni);
            if ($tarih === null) {
                $uyarilar[] = "{$etiket} tatbikatı tarihi mehse’de girilmedi (“1. Yıllık Ayarlar”); Form-44’te eski tarih duruyor.";

                continue;
            }
            $hedefler[$anahtar] = $tarih;
        }
        if ($hedefler === []) {
            return ['xml' => $xml, 'hucre' => 0, 'uyarilar' => $uyarilar];
        }

        $bulunan = self::tabloBul($xml, function (array $ilk, string $tablo): bool {
            return mb_stripos($tablo, 'Masabaşı tatbikatı', 0, 'UTF-8') !== false || mb_stripos($tablo, 'Uygulama tatbikatı', 0, 'UTF-8') !== false;
        });
        if ($bulunan === null) {
            $uyarilar[] = 'Form-44 tatbikat satırları şablonda bulunamadı.';

            return ['xml' => $xml, 'hucre' => 0, 'uyarilar' => $uyarilar];
        }
        [$bas, $son] = $bulunan;
        $icerik = self::tabloIcerigi(substr($xml, $bas, $son - $bas));
        $satirlar = array_map(
            fn (array $h, int $i) => ['durum' => 'orijinal', 'kaynak' => $i, 'hucreler' => $h],
            $icerik['orijinal'],
            array_keys($icerik['orijinal'])
        );
        $n = 0;
        foreach ($icerik['orijinal'] as $i => $r) {
            $konu = mb_strtolower(implode(' ', array_slice($r, 0, 2)), 'UTF-8');
            foreach ($hedefler as $anahtar => $tarih) {
                if (! str_contains($konu, $anahtar)) {
                    continue;
                }
                foreach ($r as $j => $h) {
                    if (preg_match('/^\s*\d{1,2}[.\/]\d{1,2}[.\/]\d{4}/u', $h)) {
                        $yeni = (string) preg_replace('/^\s*\d{1,2}[.\/]\d{1,2}[.\/]\d{4}/u', $tarih, $h, 1);
                        if ($yeni !== $h) {
                            $satirlar[$i]['hucreler'][$j] = $yeni;
                            $n++;
                        }
                        break;
                    }
                }
            }
        }
        if ($n === 0) {
            return ['xml' => $xml, 'hucre' => 0, 'uyarilar' => $uyarilar];
        }
        [$yeniTablo] = self::tabloyuYenidenKur(substr($xml, $bas, $son - $bas), ['orijinal' => $icerik['orijinal'], 'kilitli' => $icerik['kilitli'], 'satirlar' => $satirlar]);

        return ['xml' => substr($xml, 0, $bas).$yeniTablo.substr($xml, $son), 'hucre' => $n, 'uyarilar' => $uyarilar];
    }

    /** "12.03.2027", "12/03/2027" → "12/03/2027"; tarih değilse null. */
    private static function tarihNormalize(string $metin): ?string
    {
        if (! preg_match('/(\d{1,2})[.\/-](\d{1,2})[.\/-](\d{4})/', $metin, $m) || ! checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
            return null;
        }

        return sprintf('%02d/%02d/%04d', (int) $m[1], (int) $m[2], (int) $m[3]);
    }

    /**
     * word/settings.xml’e "açılışta alanları güncelle" ekler (İçindekiler sayfa numaraları yenilenir).
     * Öğe, şemadaki sırasına (hdrShapeDefaults/footnotePr/compat… öncesi) konur; varsa eklenmez.
     */
    public static function alanGuncellemeEkle(string $ayarXml): string
    {
        if (str_contains($ayarXml, '<w:updateFields')) {
            return $ayarXml;
        }
        $sonrakiler = ['<w:hdrShapeDefaults', '<w:footnotePr', '<w:endnotePr', '<w:compat', '<w:docVars', '<w:rsids', '<m:mathPr', '<w:attachedSchema', '<w:themeFontLang', '<w:clrSchemeMapping', '<w:doNotIncludeSubdocsInStats', '<w:doNotAutoCompressPictures', '<w:forceUpgrade', '<w:captions', '<w:readModeInkLockDown', '<w:smartTagType', '<sl:schemaLibrary', '<w:shapeDefaults', '<w:doNotEmbedSmartTags', '<w:decimalSymbol', '<w:listSeparator', '</w:settings>'];
        $yer = null;
        foreach ($sonrakiler as $etiket) {
            $p = strpos($ayarXml, $etiket);
            if ($p !== false && ($yer === null || $p < $yer)) {
                $yer = $p;
            }
        }
        if ($yer === null) {
            return $ayarXml;
        }

        return substr($ayarXml, 0, $yer).'<w:updateFields w:val="true"/>'.substr($ayarXml, $yer);
    }

    /**
     * İlk satırlarına (veya tablo XML’ine) göre koşulu sağlayan ilk üst düzey tabloyu bulur.
     *
     * @param  callable(list<list<string>>, string): bool  $kosul
     * @return array{0: int, 1: int}|null
     */
    private static function tabloBul(string $xml, callable $kosul, ?int $enFazla = null): ?array
    {
        foreach (self::tabloAraliklari($xml) as $sira => [$bas, $son]) {
            if ($enFazla !== null && $sira >= $enFazla) {
                break;
            }
            $tablo = substr($xml, $bas, $son - $bas);
            $ilk = [];
            foreach (array_slice(self::elemanlar($tablo, 'w:tr'), 0, 3) as [$rb, $rs]) {
                $satir = substr($tablo, $rb, $rs - $rb);
                $ilk[] = array_map(fn (array $h) => self::tekSatir(self::hucreMetni(substr($satir, $h[0], $h[1] - $h[0]))), self::elemanlar($satir, 'w:tc'));
            }
            if ($ilk !== [] && $kosul($ilk, $tablo)) {
                return [$bas, $son];
            }
        }

        return null;
    }

    // ───────────────────────── XML yardımcıları ─────────────────────────

    /** Üst düzey tablo aralıkları [başlangıç, bitiş). @return list<array{0: int, 1: int}> */
    public static function tabloAraliklari(string $xml, int $baslangic = 0): array
    {
        $sonuc = [];
        $pos = $baslangic;
        while (($bas = self::etiketBul($xml, 'w:tbl', $pos)) !== null) {
            $derinlik = 1;
            $p = $bas + 6;
            while ($derinlik > 0) {
                $ac = self::etiketBul($xml, 'w:tbl', $p);
                $kapa = strpos($xml, '</w:tbl>', $p);
                if ($kapa === false) {
                    return $sonuc;
                }
                if ($ac !== null && $ac < $kapa) {
                    $derinlik++;
                    $p = $ac + 6;
                } else {
                    $derinlik--;
                    $p = $kapa + 8;
                }
            }
            $sonuc[] = [$bas, $p];
            $pos = $p;
        }

        return $sonuc;
    }

    /**
     * Verilen parça içindeki (iç içe tablolar hariç) üst düzey eleman aralıkları — doğrusal süre.
     * Parça bir tablo/satır/hücre ise dış etiketin kendisi atlanır.
     *
     * @return list<array{0: int, 1: int}>
     */
    private static function elemanlar(string $xml, string $etiket): array
    {
        $pos = 0;
        if (preg_match('/^<(w:tbl|w:tr|w:tc)(?:\s[^>]*)?>/', $xml, $m)) {
            $pos = strlen($m[0]);
        }
        $icTablolar = self::tabloAraliklari($xml, $pos);
        $icSayi = count($icTablolar);
        $kapa = "</{$etiket}>";
        $kapaLen = strlen($kapa);
        $sonuc = [];
        $i = 0;

        while (($e = self::etiketBul($xml, $etiket, $pos)) !== null) {
            while ($i < $icSayi && $icTablolar[$i][1] <= $e) {
                $i++;
            }
            if ($i < $icSayi && $icTablolar[$i][0] <= $e) {
                $pos = $icTablolar[$i][1]; // iç içe tablonun içindeki eleman: atla

                continue;
            }

            $acilis = strpos($xml, '>', $e);
            if ($acilis === false) {
                break;
            }
            if ($xml[$acilis - 1] === '/') {
                $sonuc[] = [$e, $acilis + 1]; // <w:p/>
                $pos = $acilis + 1;

                continue;
            }

            $p = $acilis + 1;
            $j = $i;
            while (true) {
                $k = strpos($xml, $kapa, $p);
                if ($k === false) {
                    return $sonuc;
                }
                while ($j < $icSayi && $icTablolar[$j][1] <= $k) {
                    $j++;
                }
                if ($j < $icSayi && $icTablolar[$j][0] < $k) {
                    $p = $icTablolar[$j][1]; // kapanış iç tablonun içinde

                    continue;
                }
                break;
            }
            $sonuc[] = [$e, $k + $kapaLen];
            $pos = $k + $kapaLen;
        }

        return $sonuc;
    }

    /** "<etiket>" ya da "<etiket " / "<etiket/" (ör. <w:tr> ama <w:trPr> değil). */
    private static function etiketBul(string $xml, string $etiket, int $pos): ?int
    {
        $ara = '<'.$etiket;
        $n = strlen($ara);
        while (($p = strpos($xml, $ara, $pos)) !== false) {
            $c = $xml[$p + $n] ?? '';
            if ($c === '>' || $c === ' ' || $c === '/') {
                return $p;
            }
            $pos = $p + $n;
        }

        return null;
    }

    private static function hucreMetni(string $hucre): string
    {
        $metinler = [];
        foreach (self::elemanlar($hucre, 'w:p') as [$b, $s]) {
            $metinler[] = self::paragrafMetni(substr($hucre, $b, $s - $b));
        }

        return implode("\n", $metinler);
    }

    private static function paragrafMetni(string $p): string
    {
        if (! preg_match_all('/<w:t(?:\s[^>]*)?>(.*?)<\/w:t>|<w:tab\/>|<w:br(?:\s[^>]*)?\/>|<w:cr\/>/s', $p, $m, PREG_SET_ORDER)) {
            return '';
        }
        $metin = '';
        foreach ($m as $x) {
            if (isset($x[1]) && str_starts_with($x[0], '<w:t')) {
                $metin .= html_entity_decode($x[1], ENT_QUOTES | ENT_XML1, 'UTF-8');
            } elseif (str_starts_with($x[0], '<w:tab')) {
                $metin .= "\t";
            } else {
                $metin .= "\n";
            }
        }

        return $metin;
    }

    private static function hucreKilitliMi(string $hucre): bool
    {
        foreach (self::KILIT_ISARETLERI as $isaret) {
            if (str_contains($hucre, $isaret)) {
                return true;
            }
        }

        return self::etiketBul($hucre, 'w:tbl', 0) !== null;
    }

    private static function tekSatir(string $s): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $s));
    }

    /** @param list<list<string>> $satirlar */
    private static function parmakIziMetinden(array $satirlar): string
    {
        $ilkIki = array_slice($satirlar, 0, 2);

        return md5(implode("\n", array_map(fn (array $r) => implode(' | ', $r), $ilkIki)));
    }

    /** @param array{0: int, 1: int} $aralik */
    private static function araliktanParmakIzi(string $xml, array $aralik): string
    {
        $tablo = substr($xml, $aralik[0], $aralik[1] - $aralik[0]);
        $satirlar = [];
        foreach (array_slice(self::elemanlar($tablo, 'w:tr'), 0, 2) as [$rb, $rs]) {
            $satir = substr($tablo, $rb, $rs - $rb);
            $satirlar[] = array_map(fn (array $h) => self::tekSatir(self::hucreMetni(substr($satir, $h[0], $h[1] - $h[0]))), self::elemanlar($satir, 'w:tc'));
        }

        return self::parmakIziMetinden($satirlar);
    }

    private static function oncekiBaslik(string $xml, int $tabloBasi): string
    {
        $pencere = substr($xml, max(0, $tabloBasi - 8000), min(8000, $tabloBasi));
        $kes = strrpos($pencere, '</w:tbl>');
        if ($kes !== false) {
            $pencere = substr($pencere, $kes + 8);
        }
        $paragraflar = explode('</w:p>', $pencere);
        for ($i = count($paragraflar) - 1; $i >= 0; $i--) {
            $metin = self::tekSatir(self::paragrafMetni($paragraflar[$i]));
            if ($metin !== '') {
                return mb_substr($metin, 0, 160, 'UTF-8');
            }
        }

        return '';
    }
}
