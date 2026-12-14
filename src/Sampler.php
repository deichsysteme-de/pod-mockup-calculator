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

/**
 * Reads color and opacity of a print file at arbitrary fractional positions.
 *
 * Sampling is bilinear between the four neighboring pixels and weighted by opacity, so that a transparent neighbor
 * does not tint the edge of a motif.
 *
 * After at() the result is available in $r, $g, $b (0 to 255) and $a (0 to 1). Properties are used instead of a
 * return value because at() runs once per rendered pixel and allocating an array per call slows rendering noticeably.
 */
final class Sampler
{
    /**
     * Red channel of the last sample, 0 to 255, not premultiplied with the opacity.
     */
    public float $r = 0.0;

    /**
     * Green channel of the last sample, 0 to 255, not premultiplied with the opacity.
     */
    public float $g = 0.0;

    /**
     * Blue channel of the last sample, 0 to 255, not premultiplied with the opacity.
     */
    public float $b = 0.0;

    /**
     * Opacity of the last sample, 0 (transparent) to 1 (opaque).
     */
    public float $a = 0.0;

    /**
     * Width of the sampled image in pixels.
     */
    public readonly int $width;

    /**
     * Height of the sampled image in pixels.
     */
    public readonly int $height;

    /**
     * Pixels in row-major order, in GD format: 0xAARRGGBB with AA from 0 (opaque) to 127 (transparent).
     *
     * @var list<int>
     */
    private array $px = [];

    /**
     * Reads all pixels of an image into memory.
     *
     * @param GdImage $image True-color or palette image to sample from.
     */
    public function __construct(GdImage $image)
    {
        $this->width = imagesx($image);
        $this->height = imagesy($image);
        $true = imageistruecolor($image);
        for ($y = 0; $y < $this->height; $y++) {
            for ($x = 0; $x < $this->width; $x++) {
                $p = imagecolorat($image, $x, $y);
                if (! $true) {
                    $c = imagecolorsforindex($image, $p);
                    $p = ($c['alpha'] << 24) | ($c['red'] << 16) | ($c['green'] << 8) | $c['blue'];
                }
                $this->px[] = $p;
            }
        }
    }

    /**
     * Samples the image at a position and stores the result in $r, $g, $b and $a.
     *
     * Positions outside the image are clamped to its border. Where the sample is fully transparent, the color is set
     * to white.
     *
     * @param float $x Horizontal position in pixels of the image. The center of the first pixel is at 0.
     * @param float $y Vertical position in pixels of the image. The center of the first pixel is at 0.
     *
     * @return void
     */
    public function at(float $x, float $y): void
    {
        $x = max(0.0, min($this->width - 1.0, $x));
        $y = max(0.0, min($this->height - 1.0, $y));
        $x0 = (int) $x;
        $y0 = (int) $y;
        $ax = $x - $x0;
        $ay = $y - $y0;
        $x1 = $x0 + 1 < $this->width ? $x0 + 1 : $x0;
        $row0 = $y0 * $this->width;
        $row1 = ($y0 + 1 < $this->height ? $y0 + 1 : $y0) * $this->width;

        // The four neighbors are written out instead of looped over because this method runs once per pixel.
        $p = $this->px[$row0 + $x0];
        $w = (1 - $ax) * (1 - $ay) * (127 - (($p >> 24) & 0x7F)) / 127;
        $a = $w;
        $r = $w * (($p >> 16) & 0xFF);
        $g = $w * (($p >> 8) & 0xFF);
        $b = $w * ($p & 0xFF);

        $p = $this->px[$row0 + $x1];
        $w = $ax * (1 - $ay) * (127 - (($p >> 24) & 0x7F)) / 127;
        $a += $w;
        $r += $w * (($p >> 16) & 0xFF);
        $g += $w * (($p >> 8) & 0xFF);
        $b += $w * ($p & 0xFF);

        $p = $this->px[$row1 + $x0];
        $w = (1 - $ax) * $ay * (127 - (($p >> 24) & 0x7F)) / 127;
        $a += $w;
        $r += $w * (($p >> 16) & 0xFF);
        $g += $w * (($p >> 8) & 0xFF);
        $b += $w * ($p & 0xFF);

        $p = $this->px[$row1 + $x1];
        $w = $ax * $ay * (127 - (($p >> 24) & 0x7F)) / 127;
        $a += $w;
        $r += $w * (($p >> 16) & 0xFF);
        $g += $w * (($p >> 8) & 0xFF);
        $b += $w * ($p & 0xFF);

        $this->a = $a;
        if ($a > 1e-6) {
            $this->r = $r / $a;
            $this->g = $g / $a;
            $this->b = $b / $a;
        } else {
            $this->r = $this->g = $this->b = 255.0;
        }
    }
}
