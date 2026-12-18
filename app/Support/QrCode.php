<?php

namespace App\Support;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/**
 * Plain QR code (e.g. a link) as SVG, for PDFs and pages.
 */
class QrCode
{
    public static function svg(string $text, int $size = 300, int $margin = 0): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle($size, $margin), new SvgImageBackEnd()));

        return $writer->writeString($text, 'UTF-8', ErrorCorrectionLevel::M());
    }

    public static function dataUri(string $text, int $size = 300): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode(self::svg($text, $size));
    }
}
