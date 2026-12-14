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
use InvalidArgumentException;
use RuntimeException;

/**
 * Provides shortcuts for the most common tasks.
 *
 *     $image = Mockup::render('templates/tasse', 'print-file.png');       // finished print file
 *     $image = Mockup::renderMotif('templates/tasse', 'skyline.png');     // single motif, fitted into the template
 *     Image::save($image, 'mug.jpg');
 */
final class Mockup
{
    /**
     * Loads a template from a directory.
     *
     * The "type" key of template.json selects the kind: "flat" loads a FlatTemplate and "scene" loads a Scene. If
     * template.json does not exist, scene.json is read instead (the file name used by older scenes). If "type" is
     * missing, the directory is treated as a scene when it contains map.bin and as a flat template otherwise.
     *
     * @param string $dir Template directory. Trailing slashes are ignored.
     *
     * @return Template
     *
     * @throws RuntimeException         If the JSON file is missing or invalid, the type is unknown or the template
     *                                  files cannot be read.
     * @throws InvalidArgumentException If the print area of a flat template is invalid.
     */
    public static function load(string $dir): Template
    {
        $dir = rtrim($dir, '/\\');
        $file = is_file("{$dir}/template.json") ? "{$dir}/template.json" : "{$dir}/scene.json";
        $data = json_decode((string) @file_get_contents($file), true);
        if (! is_array($data)) {
            throw new RuntimeException("No readable template.json found in {$dir}.");
        }
        // Older scenes do not state a type. They are recognized by their map file.
        $type = $data['type'] ?? (is_file("{$dir}/map.bin") ? 'scene' : 'flat');

        return match ($type) {
            'scene' => Scene::load($dir, $data),
            'flat' => FlatTemplate::load($dir, $data),
            default => throw new RuntimeException("Unknown template type \"{$type}\" in {$file} (flat or scene)."),
        };
    }

    /**
     * Renders a finished print file into a template.
     *
     * @param string|Template $template Template directory or a loaded template.
     * @param string|GdImage  $print    Image file or image. It covers the whole print area.
     *
     * @return GdImage The rendered image.
     *
     * @throws RuntimeException         If the template or the print file cannot be loaded.
     * @throws InvalidArgumentException If the print area of a flat template is invalid.
     */
    public static function render(string|Template $template, string|GdImage $print): GdImage
    {
        $template = is_string($template) ? self::load($template) : $template;

        return $template->render(is_string($print) ? Image::load($print) : $print);
    }

    /**
     * Renders a single motif (logo, skyline, lettering) into a template.
     *
     * The motif is placed in the motif box of the template, on a print file with a long side of 2000 pixels.
     *
     * @param string|Template                           $template   Template directory or a loaded template.
     * @param string|GdImage                            $motif      Image file or image of the motif.
     * @param null|string|array{0: int, 1: int, 2: int} $tint       Recolors a single-color motif, as "#rrggbb" or
     *                                                              [r, g, b]. Null keeps the colors of the motif.
     * @param null|string|array{0: int, 1: int, 2: int} $background Background color of the print file (all-over
     *                                                              print). Null leaves the print file transparent.
     *
     * @return GdImage The rendered image.
     *
     * @throws RuntimeException         If the template or the motif cannot be loaded or a color cannot be parsed.
     * @throws InvalidArgumentException If the print area of a flat template is invalid.
     */
    public static function renderMotif(string|Template $template, string|GdImage $motif, string|array|null $tint = null, string|array|null $background = null): GdImage
    {
        $template = is_string($template) ? self::load($template) : $template;
        $motif = is_string($motif) ? Image::load($motif) : $motif;

        return $template->render(PrintFile::forTemplate($template, $motif, 2000, $tint, $background));
    }
}
