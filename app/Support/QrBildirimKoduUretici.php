<?php

namespace App\Support;

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

/**
 * Public /bildir/{token} bağlantısı için yüksek çözünürlüklü indirilebilir SVG ve PNG QR kod üreticisi.
 */
class QrBildirimKoduUretici
{
    /** Ham SVG XML çıktısı (vektörel baskı / poster / pano için). */
    public static function svg(string $url): string
    {
        return (string) (new QRCode(new QROptions([
            'outputType' => QROutputInterface::MARKUP_SVG,
            'outputBase64' => false,
            'eccLevel' => EccLevel::M,
            'addQuietzone' => true,
            'quietzoneSize' => 3,
            'scale' => 8,
            'svgAddXmlHeader' => true,
        ])))->render($url);
    }

    /** Arayüzde önizleme için base64 data URI (image/svg+xml). */
    public static function svgDataUri(string $url): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode(self::svg($url));
    }

    /** İndirilebilir yüksek çözünürlüklü PNG ikili verisi (GD). */
    public static function png(string $url, int $scale = 12): string
    {
        return (string) (new QRCode(new QROptions([
            'outputType' => QROutputInterface::GDIMAGE_PNG,
            'outputBase64' => false,
            'eccLevel' => EccLevel::M,
            'addQuietzone' => true,
            'quietzoneSize' => 3,
            'scale' => $scale,
        ])))->render($url);
    }
}
