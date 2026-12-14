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
 * Describes a product view that print files can be rendered into.
 *
 * A template holds everything that is prepared once per product (and per view), so that any number of motifs can be
 * rendered into it afterwards. There are two kinds: FlatTemplate for flat surfaces (a photo plus a print area) and
 * Scene for calibrated scenes (every printed pixel knows which position of the print file it shows).
 */
interface Template
{
    /**
     * Returns the display name of the template.
     *
     * @return string
     */
    public function name(): string;

    /**
     * Returns the width of the rendered image in pixels.
     *
     * @return int
     */
    public function width(): int;

    /**
     * Returns the height of the rendered image in pixels.
     *
     * @return int
     */
    public function height(): int;

    /**
     * Returns the size of the print file in pixels, as the print provider requires it.
     *
     * Rendering only depends on the aspect ratio. The print file passed to render() may be smaller.
     *
     * @return array{0: int, 1: int} Width and height.
     */
    public function printSize(): array;

    /**
     * Returns the box in which a single motif is placed so that it is clearly visible in the image.
     *
     * Center and size are fractions of the print area in the range [0, 1].
     *
     * @return array{cx: float, cy: float, width: float, height: float}
     */
    public function motifBox(): array;

    /**
     * Returns the look that describes how the print affects the surface.
     *
     * @return Look
     */
    public function look(): Look;

    /**
     * Renders a print file into the template.
     *
     * @param GdImage $print Print file that covers the whole print area. It is transparent where nothing is printed.
     *
     * @return GdImage The rendered image, width() by height() pixels.
     */
    public function render(GdImage $print): GdImage;
}
