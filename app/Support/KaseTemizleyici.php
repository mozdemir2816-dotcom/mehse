<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

/**
 * Yüklenen kaşe veya imza görselinin beyaz / açık gri arka planını (RGB ≥ esik)
 * şeffaf PNG'ye dönüştürür ve kenar boşluklarını otomatik kırpar (PHP GD).
 */
class KaseTemizleyici
{
    public static function temizleVeKirp(string $relativePath, int $esik = 232): bool
    {
        if (! function_exists('imagecreatefromstring') || ! Storage::disk('public')->exists($relativePath)) {
            return false;
        }

        $tamYol = Storage::disk('public')->path($relativePath);
        $ham = @file_get_contents($tamYol);
        if (! $ham) {
            return false;
        }

        $kaynak = @imagecreatefromstring($ham);
        if (! $kaynak) {
            return false;
        }

        $w = imagesx($kaynak);
        $h = imagesy($kaynak);
        if ($w <= 0 || $h <= 0) {
            imagedestroy($kaynak);

            return false;
        }

        $hedef = imagecreatetruecolor($w, $h);
        imagealphablending($hedef, false);
        imagesavealpha($hedef, true);
        $seffaf = imagecolorallocatealpha($hedef, 0, 0, 0, 127);
        imagefilledrectangle($hedef, 0, 0, $w, $h, $seffaf);

        $minX = $w;
        $minY = $h;
        $maxX = 0;
        $maxY = 0;
        $dolu = false;

        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $rgba = imagecolorat($kaynak, $x, $y);
                $a = ($rgba >> 24) & 0x7F;
                $r = ($rgba >> 16) & 0xFF;
                $g = ($rgba >> 8) & 0xFF;
                $b = $rgba & 0xFF;

                // Zaten şeffaf veya beyaz/açık gri arka plan → tamamen şeffaf yap
                if ($a >= 120 || ($r >= $esik && $g >= $esik && $b >= $esik)) {
                    imagesetpixel($hedef, $x, $y, $seffaf);
                } else {
                    $renk = imagecolorallocatealpha($hedef, $r, $g, $b, $a);
                    imagesetpixel($hedef, $x, $y, $renk);
                    $dolu = true;
                    if ($x < $minX) {
                        $minX = $x;
                    }
                    if ($y < $minY) {
                        $minY = $y;
                    }
                    if ($x > $maxX) {
                        $maxX = $x;
                    }
                    if ($y > $maxY) {
                        $maxY = $y;
                    }
                }
            }
        }

        imagedestroy($kaynak);

        if ($dolu) {
            $pad = 4;
            $cx = max(0, $minX - $pad);
            $cy = max(0, $minY - $pad);
            $cw = min($w - $cx, ($maxX - $minX + 1) + ($pad * 2));
            $ch = min($h - $cy, ($maxY - $minY + 1) + ($pad * 2));

            $kirpilan = imagecreatetruecolor($cw, $ch);
            imagealphablending($kirpilan, false);
            imagesavealpha($kirpilan, true);
            $seffaf2 = imagecolorallocatealpha($kirpilan, 0, 0, 0, 127);
            imagefilledrectangle($kirpilan, 0, 0, $cw, $ch, $seffaf2);
            imagecopy($kirpilan, $hedef, 0, 0, $cx, $cy, $cw, $ch);
            imagedestroy($hedef);
            $hedef = $kirpilan;
        }

        imagepng($hedef, $tamYol, 6);
        imagedestroy($hedef);

        return true;
    }
}
