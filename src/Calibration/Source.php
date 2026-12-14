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

/**
 * Renders a print file into one or more photo scenes.
 *
 * An implementation wraps whatever produces the product photos, for example the mockup generator of Printful.
 */
interface Source
{
    /**
     * Renders a test pattern into every scene the source provides.
     *
     * @param string $png  Print file (test pattern) as PNG data.
     * @param string $name Name of the test pattern ("white", "black", "code0" to "code5" or "blank").
     *
     * @return array<string, string> Image data (PNG or JPEG) keyed by scene, for example "15756-8874".
     */
    public function render(string $png, string $name): array;
}
