<?php

/**
 * This file is part of the POD Mockup Calculator.
 *
 * @copyright 2026 Deichsysteme, Christian Renneberg
 * @license   MIT
 * @link      https://deichsysteme.de
 */

declare(strict_types=1);

namespace Deichsysteme\MockupCalculator\Calibration;

use Deichsysteme\MockupCalculator\Scene;
use GdImage;
use RuntimeException;

/**
 * Computes the UV map of a scene from the eight captures of the test patterns.
 *
 * - A pixel is printed where white and black differ clearly. The transition is soft.
 * - Per color channel and pixel, a bit is set if the capture is brighter than the midpoint between white and black.
 *   The midpoint compensates for light, shadow and color cast of the scene.
 * - The Gray code is converted back into positions, outliers are discarded and the result is smoothed slightly,
 *   which yields intermediate values instead of steps.
 */
final class Decoder
{
    /**
     * Decodes the captures in a directory into a scene.
     *
     * The opacity of a pixel is derived from the contrast between the white and the black capture, averaged over the
     * three channels: a mean difference of 30 or less counts as unprinted and 80 or more as fully printed, with a
     * linear transition in between. Positions that deviate by more than three steps from their smoothed neighborhood
     * (folds, reflections) are excluded from the final smoothing pass.
     *
     * The white capture becomes the base image of the scene and the blank capture, if present, its blank photo.
     *
     * The PHP memory limit is raised to 1024M if the configured limit is lower. An unlimited (-1) or higher limit is
     * left unchanged.
     *
     * @param string               $dir  Directory with the captures white, black, code0 to code5 and, if available,
     *                                   blank, as .png, .jpg, .jpeg or .webp. All captures must show the same frame
     *                                   and have the same size.
     * @param int                  $size Width of the resulting scene in pixels.
     * @param array<string, mixed> $meta Metadata for template.json ("name", "print", "look", "motif" and others).
     *
     * @return Scene
     *
     * @throws RuntimeException If one of the eight required captures is missing or cannot be decoded.
     */
    public static function decode(string $dir, int $size = 900, array $meta = []): Scene
    {
        $limit = trim((string) ini_get('memory_limit'));
        $bytes = (float) $limit * match (strtoupper(substr($limit, -1))) {
            'G' => 1024 ** 3,
            'M' => 1024 ** 2,
            'K' => 1024,
            default => 1,
        };
        if ($limit !== '-1' && $bytes < 1024 ** 3) {
            @ini_set('memory_limit', '1024M');
        }
        $img = [];
        foreach (GrayCode::NAMES as $name) {
            $img[$name] = self::image(self::file($dir, $name) ?? "{$dir}/{$name}.png", $size);
        }
        $blankFile = self::file($dir, GrayCode::BLANK);
        $blank = $blankFile ? self::image($blankFile, $size) : null;
        $w = imagesx($img['white']);
        $h = imagesy($img['white']);
        $n = $w * $h;
        $codes = [];
        for ($j = 0; $j < 6; $j++) {
            $codes[$j] = [$img["code{$j}"], GrayCode::channels($j)];
        }

        $gu = array_fill(0, $n, 0.0);
        $gv = array_fill(0, $n, 0.0);
        $weight = array_fill(0, $n, 0.0);
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $white = imagecolorat($img['white'], $x, $y);
                $black = imagecolorat($img['black'], $x, $y);
                $mid = [];
                $contrast = 0;
                foreach ([16, 8, 0] as $c => $shift) {
                    $wc = ($white >> $shift) & 0xFF;
                    $bc = ($black >> $shift) & 0xFF;
                    $mid[$c] = ($wc + $bc) / 2;
                    $contrast += $wc - $bc;
                }
                $alpha = ($contrast / 3 - 30) / 50;
                if ($alpha <= 0) {
                    continue;
                }
                $u = 0;
                $v = 0;
                foreach ($codes as [$image, $channels]) {
                    $px = imagecolorat($image, $x, $y);
                    foreach ($channels as $c => [$axis, $bit]) {
                        if ((($px >> (16 - 8 * $c)) & 0xFF) > $mid[$c]) {
                            if ($axis === 'u') {
                                $u |= 1 << $bit;
                            } else {
                                $v |= 1 << $bit;
                            }
                        }
                    }
                }
                $i = $y * $w + $x;
                $gu[$i] = GrayCode::decode($u) + 0.5;
                $gv[$i] = GrayCode::decode($v) + 0.5;
                $weight[$i] = min(1.0, $alpha);
            }
        }

        // Smooth within the print area only (weighted). Outliers such as folds and reflections are excluded from
        // the second pass.
        $su = self::smooth($gu, $weight, $w, $h);
        $sv = self::smooth($gv, $weight, $w, $h);
        $trusted = $weight;
        for ($i = 0; $i < $n; $i++) {
            if ($weight[$i] > 0 && (abs($gu[$i] - $su[$i]) > 3 || abs($gv[$i] - $sv[$i]) > 3)) {
                $trusted[$i] = 0.0;
            }
        }
        $su = self::smooth($gu, $trusted, $w, $h);
        $sv = self::smooth($gv, $trusted, $w, $h);
        unset($gu, $gv, $trusted);

        $index = $us = $vs = $alphas = [];
        $scale = 65536 / GrayCode::STEPS;
        for ($i = 0; $i < $n; $i++) {
            if ($weight[$i] <= 0 || is_nan($su[$i]) || is_nan($sv[$i])) {
                continue;
            }
            $index[] = $i;
            $us[] = (int) max(0, min(65535, round($su[$i] * $scale)));
            $vs[] = (int) max(0, min(65535, round($sv[$i] * $scale)));
            $alphas[] = (int) round($weight[$i] * 255);
        }

        return new Scene($img['white'], $index, $us, $vs, $alphas, ['type' => 'scene'] + $meta, $blank);
    }

    /**
     * Finds the capture of a test pattern in a directory.
     *
     * The extension is not fixed because every tool exports differently. The extensions png, jpg, jpeg and webp are
     * tried in this order.
     *
     * @param string $dir  Directory with the captures.
     * @param string $name Name of the test pattern, without extension.
     *
     * @return null|string Path of the file, or null if there is none.
     */
    public static function file(string $dir, string $name): ?string
    {
        foreach (['png', 'jpg', 'jpeg', 'webp'] as $ext) {
            if (is_file("{$dir}/{$name}.{$ext}")) {
                return "{$dir}/{$name}.{$ext}";
            }
        }

        return null;
    }

    /**
     * Loads a capture, composites it onto white and scales it to the target width.
     *
     * Compositing onto white is needed because some scenes come with a transparent background. The aspect ratio is
     * preserved.
     *
     * @param string $file Path of the capture.
     * @param int    $size Target width in pixels.
     *
     * @return GdImage
     *
     * @throws RuntimeException If the file does not exist or cannot be decoded.
     */
    public static function image(string $file, int $size): GdImage
    {
        $src = is_file($file) ? @imagecreatefromstring((string) file_get_contents($file)) : false;
        if (! $src) {
            throw new RuntimeException("Capture is missing: {$file}");
        }
        $w = $size;
        $h = (int) round(imagesy($src) * $size / imagesx($src));
        $dst = imagecreatetruecolor($w, $h);
        imagefill($dst, 0, 0, 0xFFFFFF);
        imagealphablending($dst, true);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $w, $h, imagesx($src), imagesy($src));

        return $dst;
    }

    /**
     * Applies a weighted blur to a field of values.
     *
     * Values and weights are filtered with repeated box filters (three passes approximate a Gaussian) and then
     * divided. Pixels without any weight nearby receive NAN.
     *
     * @param array<int, float> $values  Values in row-major order.
     * @param array<int, float> $weights Weight per value, 0 to 1.
     * @param int               $w       Width of the field.
     * @param int               $h       Height of the field.
     * @param int               $radius  Radius of the box filter in pixels.
     * @param int               $passes  Number of box filter passes.
     *
     * @return array<int, float>
     */
    private static function smooth(array $values, array $weights, int $w, int $h, int $radius = 2, int $passes = 3): array
    {
        $n = $w * $h;
        $a = [];
        for ($i = 0; $i < $n; $i++) {
            $a[$i] = $values[$i] * $weights[$i];
        }
        $b = $weights;
        for ($p = 0; $p < $passes; $p++) {
            self::box($a, $w, $h, $radius);
            self::box($b, $w, $h, $radius);
        }
        for ($i = 0; $i < $n; $i++) {
            $a[$i] = $b[$i] > 1e-6 ? $a[$i] / $b[$i] : NAN;
        }

        return $a;
    }

    /**
     * Applies a box filter horizontally and then vertically, in place.
     *
     * Each pass replaces a value by the sum over the window of 2 * $r + 1 entries, computed as a running sum. The
     * window is truncated at the border and the sum is not normalized.
     *
     * @param array<int, float> $data Field in row-major order. It is modified.
     * @param int               $w    Width of the field.
     * @param int               $h    Height of the field.
     * @param int               $r    Radius of the filter in pixels.
     *
     * @return void
     */
    private static function box(array &$data, int $w, int $h, int $r): void
    {
        $line = [];
        for ($y = 0; $y < $h; $y++) {
            $o = $y * $w;
            $sum = 0.0;
            for ($x = 0; $x < min($r, $w); $x++) {
                $sum += $data[$o + $x];
            }
            for ($x = 0; $x < $w; $x++) {
                if ($x + $r < $w) {
                    $sum += $data[$o + $x + $r];
                }
                if ($x - $r - 1 >= 0) {
                    $sum -= $data[$o + $x - $r - 1];
                }
                $line[$x] = $sum;
            }
            for ($x = 0; $x < $w; $x++) {
                $data[$o + $x] = $line[$x];
            }
        }
        for ($x = 0; $x < $w; $x++) {
            $sum = 0.0;
            for ($y = 0; $y < min($r, $h); $y++) {
                $sum += $data[$y * $w + $x];
            }
            for ($y = 0; $y < $h; $y++) {
                if ($y + $r < $h) {
                    $sum += $data[($y + $r) * $w + $x];
                }
                if ($y - $r - 1 >= 0) {
                    $sum -= $data[($y - $r - 1) * $w + $x];
                }
                $line[$y] = $sum;
            }
            for ($y = 0; $y < $h; $y++) {
                $data[$y * $w + $x] = $line[$y];
            }
        }
    }
}
