<?php

/**
 * This file is part of the POD Mockup Calculator.
 *
 * @copyright 2026 Deichsysteme, Christian Renneberg
 * @license   MIT
 * @link      https://deichsysteme.de
 */

declare(strict_types=1);

namespace Deichsysteme\MockupCalculator;

use GdImage;
use RuntimeException;

/**
 * Builds a print file from a single motif.
 *
 * The print file is a canvas with the aspect ratio of the print area, with the motif placed on it. Callers that
 * already have finished print files (from a shop designer or an image editor) do not need this class and can pass
 * their files to Template::render() directly.
 */
final class PrintFile
{
    /**
     * Creates an empty print file.
     *
     * @param int                                       $width      Width in pixels.
     * @param int                                       $height     Height in pixels.
     * @param null|string|array{0: int, 1: int, 2: int} $background Background color as "#rrggbb" or [r, g, b], for
     *                                                              all-over prints such as blankets. Null leaves the
     *                                                              print file transparent.
     *
     * @return GdImage
     *
     * @throws RuntimeException If the background color cannot be parsed.
     */
    public static function blank(int $width, int $height, string|array|null $background = null): GdImage
    {
        $img = Image::transparent($width, $height);
        if ($background !== null) {
            [$r, $g, $b] = Image::rgb($background);
            imagefill($img, 0, 0, imagecolorallocate($img, $r, $g, $b));
        }

        return $img;
    }

    /**
     * Creates a print file for a template, with the motif as large as possible inside the motif box of the template.
     *
     * @param Template                                  $template   Template that provides the print size and the
     *                                                              motif box.
     * @param GdImage                                   $motif      Motif to place.
     * @param int                                       $longSide   Longest side of the print file in pixels. 1500 to
     *                                                              2400 are sufficient for a product image. Use
     *                                                              Template::printSize() for the file sent to the
     *                                                              print provider.
     * @param null|string|array{0: int, 1: int, 2: int} $tint       Recolors a single-color motif, as "#rrggbb" or
     *                                                              [r, g, b]. Null keeps the colors of the motif.
     * @param null|string|array{0: int, 1: int, 2: int} $background Background color of the print file. Null leaves
     *                                                              it transparent.
     *
     * @return GdImage
     *
     * @throws RuntimeException If a color cannot be parsed.
     */
    public static function forTemplate(Template $template, GdImage $motif, int $longSide = 2000, string|array|null $tint = null, string|array|null $background = null): GdImage
    {
        [$pw, $ph] = $template->printSize();
        $scale = $longSide / max($pw, $ph);
        $canvas = self::blank(max(1, (int) round($pw * $scale)), max(1, (int) round($ph * $scale)), $background);

        return self::place($canvas, $tint !== null ? self::tint($motif, $tint) : $motif, $template->motifBox());
    }

    /**
     * Places a motif centered in a box of the print file, as large as it fits.
     *
     * The aspect ratio of the motif is preserved.
     *
     * @param GdImage                                                  $canvas Print file to draw on. It is modified.
     * @param GdImage                                                  $motif  Motif to place.
     * @param array{cx: float, cy: float, width: float, height: float} $box    Center and size of the box as fractions
     *                                                                         of the print file.
     *
     * @return GdImage The canvas that was passed in.
     */
    public static function place(GdImage $canvas, GdImage $motif, array $box = ['cx' => 0.5, 'cy' => 0.5, 'width' => 0.9, 'height' => 0.9]): GdImage
    {
        $cw = imagesx($canvas);
        $ch = imagesy($canvas);
        $scale = min($box['width'] * $cw / imagesx($motif), $box['height'] * $ch / imagesy($motif));
        $w = max(1, (int) round(imagesx($motif) * $scale));
        $h = max(1, (int) round(imagesy($motif) * $scale));
        // Scale to the target size first, then composite: this keeps the transparency of the motif when the print
        // file itself is transparent.
        $scaled = Image::resize($motif, $w, $h);
        $x = (int) round($box['cx'] * $cw - $w / 2);
        $y = (int) round($box['cy'] * $ch - $h / 2);
        // With blending enabled, GD also composites correctly onto a transparent canvas (the motif wins there).
        imagealphablending($canvas, true);
        imagecopy($canvas, $scaled, $x, $y, 0, 0, $w, $h);
        imagealphablending($canvas, false);

        return $canvas;
    }

    /**
     * Recolors a single-color motif (black on transparent).
     *
     * Shape and soft edges are kept because every pixel keeps its alpha value. Only the color changes.
     *
     * @param GdImage                              $motif Motif to recolor. It is left unchanged.
     * @param string|array{0: int, 1: int, 2: int} $color New color as "#rrggbb" or [r, g, b].
     *
     * @return GdImage A new image of the same size.
     *
     * @throws RuntimeException If the color cannot be parsed.
     */
    public static function tint(GdImage $motif, string|array $color): GdImage
    {
        [$r, $g, $b] = Image::rgb($color);
        $w = imagesx($motif);
        $h = imagesy($motif);
        $out = Image::transparent($w, $h);
        $cache = [];
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $a = (imagecolorat($motif, $x, $y) >> 24) & 0x7F;
                if ($a === 127) {
                    continue;
                }
                imagesetpixel($out, $x, $y, $cache[$a] ??= imagecolorallocatealpha($out, $r, $g, $b, $a));
            }
        }

        return $out;
    }
}
