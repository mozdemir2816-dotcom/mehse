<?php

namespace App\Support;

/**
 * Gemini / yapay zekâ çıktısındaki CSV, TSV veya Markdown ("|") tablosunu
 * satır × hücre dizisine çevirir. Dosya (.csv) ya da doğrudan yapıştırılan
 * metin için SahaBulguExcelOkuyucu ve DofTabloOkuyucu ortak kullanır.
 */
class MetinTabloOkuyucu
{
    /**
     * CSV / metin dosyasını UTF-8'e normalize ederek satırlara ayırır.
     *
     * @return array<int, array<int, string>>
     */
    public static function dosyadan(string $yol): array
    {
        if (! is_file($yol)) {
            return [];
        }

        $icerik = (string) file_get_contents($yol);

        return static::metinden($icerik);
    }

    /**
     * Yapıştırılan CSV, TSV veya Markdown tablo metnini satırlara ayırır.
     *
     * @return array<int, array<int, string>>
     */
    public static function metinden(string $metin): array
    {
        $metin = static::utf8($metin);
        // UTF-8 BOM temizliği
        $metin = preg_replace('/^\xEF\xBB\xBF/', '', $metin) ?? $metin;
        $metin = str_replace(["\r\n", "\r"], "\n", trim($metin));

        if ($metin === '') {
            return [];
        }

        // ```csv ... ``` ya da ``` ... ``` kod bloğu varsa içini al
        if (preg_match('/```[a-zA-Z0-9_-]*\s*\n(.*?)\n```/s', $metin, $eslesme)) {
            $metin = trim($eslesme[1]);
        }

        if ($metin === '') {
            return [];
        }

        $ilkSatir = static::ilkDoluSatir($metin);

        if ($ilkSatir === '') {
            return [];
        }

        if (static::markdownTablosuMu($metin, $ilkSatir)) {
            return static::markdownOku($metin);
        }

        $ayirici = static::ayiriciSec($ilkSatir);

        return static::csvOku($metin, $ayirici);
    }

    private static function utf8(string $metin): string
    {
        if ($metin === '' || mb_check_encoding($metin, 'UTF-8')) {
            return $metin;
        }

        $donusen = @mb_convert_encoding($metin, 'UTF-8', 'Windows-1254, ISO-8859-9, Windows-1252');

        return is_string($donusen) ? $donusen : $metin;
    }

    private static function ilkDoluSatir(string $metin): string
    {
        foreach (explode("\n", $metin) as $satir) {
            $t = trim($satir);
            if ($t !== '') {
                return $t;
            }
        }

        return '';
    }

    private static function markdownTablosuMu(string $metin, string $ilkSatir): bool
    {
        if (substr_count($ilkSatir, '|') >= 2) {
            return true;
        }

        foreach (array_slice(explode("\n", $metin), 0, 10) as $satir) {
            $t = trim($satir);
            if (substr_count($t, '|') >= 2) {
                return true;
            }
        }

        return false;
    }

    /** @return array<int, array<int, string>> */
    private static function markdownOku(string $metin): array
    {
        $satirlar = [];

        foreach (explode("\n", $metin) as $satir) {
            $t = trim($satir);
            if ($t === '' || ! str_contains($t, '|')) {
                continue;
            }

            // Ayraç satırını atla: | --- | :---: | ---: |
            if (preg_match('/^\|?[\s:\-]+\|[\s:\-\|]+$/', $t)) {
                continue;
            }

            $t = trim($t, '|');
            $hucreler = array_map(fn (string $h) => trim($h), explode('|', $t));
            if (array_filter($hucreler, fn (string $h) => $h !== '')) {
                $satirlar[] = $hucreler;
            }
        }

        return $satirlar;
    }

    private static function ayiriciSec(string $ilkSatir): string
    {
        $adaylar = [
            ',' => substr_count($ilkSatir, ','),
            ';' => substr_count($ilkSatir, ';'),
            "\t" => substr_count($ilkSatir, "\t"),
        ];
        arsort($adaylar);
        $enCok = array_key_first($adaylar);

        return ($enCok !== null && $adaylar[$enCok] > 0) ? $enCok : ',';
    }

    /** @return array<int, array<int, string>> */
    private static function csvOku(string $metin, string $ayirici): array
    {
        $akisi = fopen('php://temp', 'r+');
        if ($akisi === false) {
            return [];
        }

        fwrite($akisi, $metin);
        rewind($akisi);

        $satirlar = [];
        while (($satir = fgetcsv($akisi, 0, $ayirici, '"', '')) !== false) {
            $hucreler = array_map(fn ($h) => trim((string) $h), $satir);
            if (array_filter($hucreler, fn (string $h) => $h !== '')) {
                $satirlar[] = $hucreler;
            }
        }

        fclose($akisi);

        return $satirlar;
    }
}
