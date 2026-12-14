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

use RuntimeException;

/**
 * Captures the test patterns of a calibration through a source.
 *
 * All eight test patterns (and optionally the blank product) are sent through the source and the rendered scenes are
 * stored as <dir>/<scene>/<pattern>.png. Decoder then computes the UV map of each scene.
 */
final class Capture
{
    /**
     * Renders all test patterns and writes the results to disk.
     *
     * @param Source                      $source Source that renders a test pattern into its scenes.
     * @param int                         $width  Width of the test patterns in pixels.
     * @param int                         $height Height of the test patterns in pixels.
     * @param string                      $dir    Target directory. One subdirectory is created per scene.
     * @param null|callable(string): void $log    Receives one progress message per test pattern.
     * @param bool                        $blank  Whether the blank product is captured as well.
     *
     * @return list<string> Keys of the scenes that were returned for every test pattern.
     *
     * @throws RuntimeException If the source returns no scene for a test pattern or a directory cannot be created.
     */
    public static function run(Source $source, int $width, int $height, string $dir, ?callable $log = null, bool $blank = true): array
    {
        $keys = null;
        foreach ($blank ? [...GrayCode::NAMES, GrayCode::BLANK] : GrayCode::NAMES as $name) {
            $log && $log("Test pattern {$name} ({$width} x {$height})");
            $renders = $source->render(GrayCode::png($name, $width, $height), $name);
            if (! $renders) {
                throw new RuntimeException("No scene received for test pattern {$name}.");
            }
            foreach ($renders as $key => $bytes) {
                $target = $dir.'/'.$key;
                if (! is_dir($target) && ! mkdir($target, 0775, true) && ! is_dir($target)) {
                    throw new RuntimeException("Directory {$target} cannot be created.");
                }
                file_put_contents("{$target}/{$name}.png", $bytes);
            }
            $keys = $keys === null ? array_keys($renders) : array_values(array_intersect($keys, array_keys($renders)));
        }

        return array_map('strval', $keys ?? []);
    }
}
