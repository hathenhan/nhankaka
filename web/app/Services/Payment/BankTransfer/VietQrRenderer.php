<?php

namespace App\Services\Payment\BankTransfer;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/**
 * Draws a QR code as inline SVG on the server (no image file, no external service).
 */
final class VietQrRenderer
{
    /**
     * `<svg>` markup of the QR code, without XML declaration, sized by its viewBox.
     */
    public static function svg(string $text, int $size = 240, string $label = 'Mã QR chuyển khoản'): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle($size, 2), new SvgImageBackEnd));

        $svg = $writer->writeString($text, 'UTF-8', ErrorCorrectionLevel::M());

        // Inline use: drop the XML prolog and let CSS decide the box.
        $svg = trim((string) preg_replace('/^<\?xml[^>]*\?>\s*/', '', $svg));

        return (string) preg_replace(
            '/^<svg\b/',
            '<svg role="img" aria-label="'.e($label).'" class="vietqr"',
            $svg,
            1,
        );
    }
}
