<?php

namespace App\Support;

use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Saha Gözlem Raporu — "Excel'den bulgu ekle" (13.11.2026). Hazır İstemler'in
 * saha gözlem istemiyle Gemini'de (fotoğraflar sohbete eklenerek) hazırlanan
 * tabloyu okur; her satır, fotoğraftan yapay zekâ analiziyle gelmiş gibi
 * GeminiSahaAnalizi::normalize'dan geçer (Fine-Kinney ölçeğe yuvarlanır,
 * risk derecesi skordan hesaplanır). Maddeler sayfada yine tek tek onaylanır.
 */
class SahaBulguExcelOkuyucu
{
    /** Başlıkta aranan kelimeler (normalize edilmiş) => alan; ilk eşleşen kazanır. */
    private const SUTUNLAR = [
        'isaretx' => 'isaret_x',
        'isarety' => 'isaret_y',
        'isaretcap' => 'isaret_cap',
        'fotografno' => 'foto_no',
        'fotono' => 'foto_no',
        'fotografsira' => 'foto_no',
        'fotograftakikonum' => 'fotograftaki_konum',
        'konum' => 'fotograftaki_konum',
        'bina' => 'bina_bolge',
        'bolge' => 'bina_bolge',
        'bolum' => 'bina_bolge',
        'kategori' => 'kategori',
        'tespit' => 'tespit',
        'uygunsuzluk' => 'tespit',
        'oneri' => 'oneriler',
        'onlem' => 'oneriler',
        'yasal' => 'yasal_gerekce',
        'mevzuat' => 'yasal_gerekce',
        'olasilik' => 'olasilik',
        'frekans' => 'frekans',
        'siddet' => 'siddet',
    ];

    /**
     * @return array{bulgular: array<int, array<string, mixed>>, atlanan: int}
     */
    public static function oku(string $yol, ?string $uzanti = null): array
    {
        $uzanti = strtolower($uzanti ?: pathinfo($yol, PATHINFO_EXTENSION));

        if ($uzanti === 'csv') {
            return static::satirlardanOku(MetinTabloOkuyucu::dosyadan($yol));
        }

        $sayfa = IOFactory::load($yol)->getSheet(0);
        $tablo = $sayfa->toArray(null, true, false, false);
        // Maddenin satırına yapıştırılmış fotoğraflar (satır no => yol).
        $resimler = DofTabloOkuyucu::satirResimleri($sayfa, 'saha-analiz-foto');

        return static::satirlardanOku($tablo, $resimler);
    }

    /**
     * Yapıştırılan CSV / TSV / Markdown tablosunu okur.
     *
     * @return array{bulgular: array<int, array<string, mixed>>, atlanan: int}
     */
    public static function okuMetin(string $metin): array
    {
        return static::satirlardanOku(MetinTabloOkuyucu::metinden($metin));
    }

    /**
     * @param  array<int, array<int, mixed>>  $tablo
     * @param  array<int, string>  $resimler
     * @return array{bulgular: array<int, array<string, mixed>>, atlanan: int}
     */
    private static function satirlardanOku(array $tablo, array $resimler = []): array
    {
        $harita = null;
        $bulgular = [];
        $atlanan = 0;

        foreach ($tablo as $sira => $satir) {
            $metinler = array_map(fn ($h) => trim((string) $h), $satir);

            // Başlık satırı "Tespit" sütununu içeren ilk satırdır; üstündeki rapor başlığı,
            // tarih vb. satırlar atlanır (13.12.2026 — Gemini Excel dosyasına başlık ekliyor).
            if ($harita === null) {
                $bulunan = static::baslikHaritasi($metinler);
                $harita = isset($bulunan['tespit']) ? $bulunan : null;

                continue;
            }

            $al = fn (string $alan) => isset($harita[$alan]) ? ($metinler[$harita[$alan]] ?? '') : '';
            $tespit = $al('tespit');

            // Boş satır ya da parça parça yapıştırmada araya giren başlık satırı.
            if ($tespit === '' || static::norm($tespit) === 'tespit' || static::norm($tespit) === 'uygunsuzluk') {
                continue;
            }

            if (mb_strlen($tespit) < 5) {
                $atlanan++;

                continue;
            }

            $sayi = fn (string $alan) => ($v = str_replace(',', '.', $al($alan))) !== '' && is_numeric($v) ? (float) $v : null;

            $bulgu = GeminiSahaAnalizi::normalize([
                'bina_bolge' => $al('bina_bolge') ?: null,
                'fotograftaki_konum' => $al('fotograftaki_konum') ?: null,
                'kategori' => $al('kategori') ?: null,
                'tespit' => $tespit,
                'oneriler' => array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n|\s*•\s*|\s+\|\s+/u', $al('oneriler'))))),
                'yasal_gerekce' => $al('yasal_gerekce') ?: null,
                'olasilik' => $sayi('olasilik'),
                'frekans' => $sayi('frekans'),
                'siddet' => $sayi('siddet'),
            ]);

            // Gemini'ye eklenen fotoğrafın sırası (1, 2, 3…) — yüklemede o fotoğraf maddeye bağlanır.
            $bulgu['foto_no'] = static::fotoNo($al('foto_no'));
            // Gemini'nin verdiği işaret (yüzde): yüklemede fotoğrafa kırmızı çember çizilir.
            $bulgu['isaret'] = $sayi('isaret_x') !== null && $sayi('isaret_y') !== null
                ? ['x' => $sayi('isaret_x'), 'y' => $sayi('isaret_y'), 'cap' => $sayi('isaret_cap')]
                : null;
            $bulgu['foto_yolu'] = $resimler[$sira + 1] ?? null;   // toArray A1'den başlar
            $bulgular[] = $bulgu;
        }

        if ($harita === null || ! isset($harita['tespit'])) {
            throw new \RuntimeException('"Tespit" sütunu bulunamadı — tablonun ilk satırı başlık satırı olmalı.');
        }

        return ['bulgular' => $bulgular, 'atlanan' => $atlanan];
    }

    /**
     * Yüklenen fotoğrafları Fotoğraf No'ya eşler: no => yol. Tüm dosya adlarında
     * farklı bir sayı (1–100) varsa ("1.jpg", "foto 3.jpg") ada göre; yoksa yükleme
     * sırasına göre (1. fotoğraf = 1).
     *
     * @param  array<int, string>  $yollar  yükleme sırasıyla
     * @param  array<string, string>  $adlar  yol => özgün dosya adı
     * @return array<int, string>
     */
    public static function fotoEsle(array $yollar, array $adlar = []): array
    {
        $yollar = array_values(array_filter($yollar));
        $adaGore = [];

        foreach ($yollar as $yol) {
            $no = static::fotoNo(pathinfo((string) ($adlar[$yol] ?? ''), PATHINFO_FILENAME));

            // Telefon adları (IMG_20261114_1234) numara sayılmaz: yalnız 1–100.
            if ($no === null || $no > 100 || isset($adaGore[$no])) {
                $adaGore = null;

                break;
            }

            $adaGore[$no] = $yol;
        }

        if ($adaGore) {
            return $adaGore;
        }

        return $yollar ? array_combine(range(1, count($yollar)), $yollar) : [];
    }

    /**
     * Tabloda Fotoğraf No dolu olduğu hâlde fotoğraf bağlanamayan madde varsa
     * kullanıcıya gösterilecek uyarı; yoksa null (14.11.2026 — fotoğraf pencerede
     * seçilmeden gönderilince maddeler sessizce fotoğrafsız ekleniyordu).
     */
    public static function fotoUyarisi(int $eksik, int $yuklenen): ?string
    {
        if ($eksik < 1) {
            return null;
        }

        return $yuklenen === 0
            ? "Tabloda {$eksik} maddede Fotoğraf No var ama pencerede fotoğraf seçilmedi; bu maddeler fotoğrafsız eklendi. "
                .'Fotoğrafı maddeye elle ekleyin ya da eklenen maddeleri silip Excel ile fotoğrafları aynı pencerede seçerek yeniden aktarın.'
            : "{$eksik} maddenin Fotoğraf No'suna karşılık gelen fotoğraf bulunamadı ({$yuklenen} fotoğraf seçildi); bu maddeler fotoğrafsız eklendi. "
                .'Fotoğraf sayısını ve sırasını (ya da 1.jpg, 2.jpg… adlarını) kontrol edin.';
    }

    /** "3", "Fotoğraf 3", "3, 5" → 3 (ilk sayı); yoksa null. */
    public static function fotoNo(string $metin): ?int
    {
        return preg_match('/\d+/', $metin, $m) && (int) $m[0] > 0 ? (int) $m[0] : null;
    }

    /** @return array<string, int>|null alan => sütun indeksi */
    private static function baslikHaritasi(array $baslik): ?array
    {
        $harita = [];

        foreach ($baslik as $i => $h) {
            $n = static::norm($h);

            if ($n === '') {
                continue;
            }

            foreach (self::SUTUNLAR as $kelime => $alan) {
                if (str_contains($n, $kelime) && ! isset($harita[$alan])) {
                    $harita[$alan] = $i;

                    break;
                }
            }
        }

        return $harita ?: null;
    }

    private static function norm(string $metin): string
    {
        $metin = mb_strtolower(strtr($metin, ['İ' => 'i', 'I' => 'ı']));

        return preg_replace('/[^a-z0-9]/', '', strtr($metin, ['ç' => 'c', 'ğ' => 'g', 'ı' => 'i', 'ö' => 'o', 'ş' => 's', 'ü' => 'u'])) ?? '';
    }
}
