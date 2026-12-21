<?php

namespace App\Support;

/**
 * Renders a short header label as a pre-rotated PNG (returned as a data URI)
 * instead of rotating text with CSS transform/position inside a table cell.
 *
 * DomPDF's table layout cannot be trusted with a CSS-rotated <span> in a
 * header cell once a row has a lot of columns: the span's pre-rotation
 * layout box still reserves its full (un-rotated) width, blowing columns
 * out unless it's taken out of flow with position:absolute - and DomPDF's
 * positioning of absolutely-placed descendants inside table cells is
 * itself unreliable at scale (confirmed to sometimes paint several labels
 * in a wide row on top of each other, or hide them under a sibling cell's
 * background). A plain <img> with its real (already-rotated) width/height
 * has none of that: it's ordinary in-flow content, so the table sizes the
 * column from its real pixel width like any other cell, with no special
 * positioning behaviour involved at all.
 */
class RotatedLabelImage
{
    /** @var array<string, string> */
    protected static array $cache = [];

    public static function dataUri(string $text, int $fontSize = 9, int $padding = 2): string
    {
        $key = $text.'|'.$fontSize.'|'.$padding;

        if (isset(self::$cache[$key])) {
            return self::$cache[$key];
        }

        $font = base_path('vendor/dompdf/dompdf/lib/fonts/DejaVuSans-Bold.ttf');
        $angle = 90;

        $bbox = imagettfbbox($fontSize, $angle, $font, $text);
        $xs = [$bbox[0], $bbox[2], $bbox[4], $bbox[6]];
        $ys = [$bbox[1], $bbox[3], $bbox[5], $bbox[7]];
        $minX = min($xs);
        $maxX = max($xs);
        $minY = min($ys);
        $maxY = max($ys);

        $width = max((int) ceil($maxX - $minX) + $padding * 2, 1);
        $height = max((int) ceil($maxY - $minY) + $padding * 2, 1);

        $image = imagecreatetruecolor($width, $height);
        imagesavealpha($image, true);
        $transparent = imagecolorallocatealpha($image, 0, 0, 0, 127);
        imagefill($image, 0, 0, $transparent);

        $textColor = imagecolorallocate($image, 31, 41, 55);

        $x = $padding - $minX;
        $y = $padding - $minY;

        imagettftext($image, $fontSize, $angle, (int) $x, (int) $y, $textColor, $font, $text);

        ob_start();
        imagepng($image);
        $pngData = ob_get_clean();
        imagedestroy($image);

        return self::$cache[$key] = 'data:image/png;base64,'.base64_encode($pngData);
    }
}
