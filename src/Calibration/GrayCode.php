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

use GdImage;
use RuntimeException;

/**
 * Generates the test patterns for calibration: white, black and six stripe images.
 *
 * Every position of the print file receives a 16-bit code (8 bits horizontally, 8 bits vertically) in Gray code. In
 * each stripe image, red, green and blue carry one bit each. Gray code is used because neighboring positions differ
 * in a single bit, so a blurred stripe edge shifts the decoded position by one step at most.
 */
final class GrayCode
{
    /**
     * Number of bits per axis.
     */
    public const BITS = 8;

    /**
     * Number of distinguishable positions per axis (256).
     */
    public const STEPS = 1 << self::BITS;

    /**
     * Names of the test patterns, in capture order.
     */
    public const NAMES = ['white', 'black', 'code0', 'code1', 'code2', 'code3', 'code4', 'code5'];

    /**
     * Name of the pattern for the blank product.
     *
     * The pattern is almost entirely transparent, with a single opaque pixel in the corner so that the file is not
     * empty. Its capture shows the fabric or material where the motif is transparent, which matters for dark fabrics.
     */
    public const BLANK = 'blank';

    /**
     * Converts a binary number to Gray code.
     *
     * @param int $n Non-negative binary number.
     *
     * @return int
     */
    public static function encode(int $n): int
    {
        return $n ^ ($n >> 1);
    }

    /**
     * Converts a Gray code back to a binary number.
     *
     * @param int $gray Non-negative Gray code.
     *
     * @return int
     */
    public static function decode(int $gray): int
    {
        $n = $gray;
        while ($gray >>= 1) {
            $n ^= $gray;
        }

        return $n;
    }

    /**
     * Returns all bits in capture order.
     *
     * The horizontal axis (u) comes first, then the vertical axis (v), each from the most significant bit down.
     *
     * @return list<array{0: 'u'|'v', 1: int}> Axis and bit number per entry.
     */
    public static function bitPlan(): array
    {
        $plan = [];
        foreach (['u', 'v'] as $axis) {
            for ($bit = self::BITS - 1; $bit >= 0; $bit--) {
                $plan[] = [$axis, $bit];
            }
        }

        return $plan;
    }

    /**
     * Returns the bits carried by one stripe image, one per color channel (red, green, blue).
     *
     * The last stripe image carries a single bit, because 16 bits are spread over 18 channels.
     *
     * @param int $image Number of the stripe image, 0 to 5.
     *
     * @return list<array{0: 'u'|'v', 1: int}> Axis and bit number per channel.
     */
    public static function channels(int $image): array
    {
        return array_slice(self::bitPlan(), $image * 3, 3);
    }

    /**
     * Returns a test pattern as PNG data.
     *
     * @param string $name   Name of the pattern: "white", "black", "code0" to "code5" or "blank".
     * @param int    $width  Width in pixels. Use the aspect ratio of the print file.
     * @param int    $height Height in pixels.
     *
     * @return string
     */
    public static function png(string $name, int $width, int $height): string
    {
        ob_start();
        imagepng(self::image($name, $width, $height), null, 6);

        return (string) ob_get_clean();
    }

    /**
     * Writes all test patterns as PNG files to a directory.
     *
     * The files are white, black, code0 to code5 and blank. Each of these nine files is rendered into the scene once,
     * in place of the motif.
     *
     * @param string $dir    Target directory. It is created if it does not exist.
     * @param int    $width  Width of the patterns in pixels.
     * @param int    $height Height of the patterns in pixels.
     *
     * @return list<string> Paths of the written files.
     *
     * @throws RuntimeException If the directory cannot be created.
     */
    public static function write(string $dir, int $width, int $height): array
    {
        if (! is_dir($dir) && ! mkdir($dir, 0775, true) && ! is_dir($dir)) {
            throw new RuntimeException("Directory {$dir} cannot be created.");
        }
        $files = [];
        foreach ([...self::NAMES, self::BLANK] as $name) {
            file_put_contents($files[] = "{$dir}/{$name}.png", self::png($name, $width, $height));
        }

        return $files;
    }

    /**
     * Creates a test pattern as an image.
     *
     * In a stripe image, a channel is 255 where its bit of the Gray-coded position is set and 0 otherwise. The
     * position is the pixel coordinate scaled to the range 0 to 255.
     *
     * @param string $name   Name of the pattern: "white", "black", "code0" to "code5" or "blank".
     * @param int    $width  Width in pixels.
     * @param int    $height Height in pixels.
     *
     * @return GdImage
     */
    public static function image(string $name, int $width, int $height): GdImage
    {
        $img = imagecreatetruecolor($width, $height);
        if ($name === self::BLANK) {
            imagealphablending($img, false);
            imagesavealpha($img, true);
            imagefill($img, 0, 0, imagecolorallocatealpha($img, 255, 255, 255, 127));
            imagesetpixel($img, 0, 0, imagecolorallocatealpha($img, 128, 128, 128, 0));

            return $img;
        }
        if ($name === 'white' || $name === 'black') {
            imagefill($img, 0, 0, $name === 'white' ? 0xFFFFFF : 0x000000);

            return $img;
        }
        $channels = self::channels((int) substr($name, 4));
        $gu = [];
        for ($x = 0; $x < $width; $x++) {
            $gu[$x] = self::encode(min(self::STEPS - 1, intdiv($x * self::STEPS, $width)));
        }
        for ($y = 0; $y < $height; $y++) {
            $gv = self::encode(min(self::STEPS - 1, intdiv($y * self::STEPS, $height)));
            for ($x = 0; $x < $width; $x++) {
                $rgb = 0;
                foreach ($channels as $c => [$axis, $bit]) {
                    if (((($axis === 'u' ? $gu[$x] : $gv) >> $bit) & 1) === 1) {
                        $rgb |= 0xFF << (16 - 8 * $c);
                    }
                }
                imagesetpixel($img, $x, $y, $rgb);
            }
        }

        return $img;
    }
}
