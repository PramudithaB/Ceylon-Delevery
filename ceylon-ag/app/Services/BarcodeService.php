<?php

namespace App\Services;

use Picqer\Barcode\BarcodeGeneratorSVG;

/**
 * Code 128 barcodes as inline SVG: sharp at any print size, including 203/300 dpi thermal printers.
 */
class BarcodeService
{
    public function svg(string $code, float $widthFactor = 2, float $height = 60): string
    {
        $svg = (new BarcodeGeneratorSVG)->getBarcode($code, BarcodeGeneratorSVG::TYPE_CODE_128, $widthFactor, $height);

        // Drop the XML prolog so the SVG can sit inside HTML, and let CSS size it.
        $svg = preg_replace('/^<\?xml[^>]*>\s*(<!DOCTYPE[^>]*>\s*)?/i', '', $svg);

        return preg_replace('/<svg /', '<svg preserveAspectRatio="none" ', $svg, 1);
    }
}
