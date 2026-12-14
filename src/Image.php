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
 * Loads, saves and resizes GD images.
 *
 * Images are handled in true color. Loaded and newly created images keep their alpha channel.
 */
final class Image
{
    /**
     * Loads an image file in any format supported by GD.
     *
     * Palette images are converted to true color. Alpha blending is switched off and the alpha channel is marked to
     * be saved.
     *
     * @param string $file Path of the image file.
     *
     * @return GdImage
     *
     * @throws RuntimeException If the file does not exist or cannot be decoded.
     */
    public static function load(string $file): GdImage
    {
        $img = is_file($file) ? @imagecreatefromstring((string) file_get_contents($file)) : false;
        if (! $img) {
            throw new RuntimeException("Image is missing or corrupt: {$file}");
        }
        if (! imageistruecolor($img)) {
            imagepalettetotruecolor($img);
        }
        imagealphablending($img, false);
        imagesavealpha($img, true);

        return $img;
    }

    /**
     * Saves an image in the format given by the file extension.
     *
     * The extension .png writes PNG (compression level 6) and .webp writes WebP. Any other extension, including
     * .jpg and .jpeg, writes JPEG. A missing target directory is created.
     *
     * @param GdImage $image   Image to save.
     * @param string  $file    Target path.
     * @param int     $quality Quality for JPEG and WebP, 0 to 100. Ignored for PNG.
     *
     * @return void
     *
     * @throws RuntimeException If the directory cannot be created or the image cannot be written.
     */
    public static function save(GdImage $image, string $file, int $quality = 88): void
    {
        $dir = dirname($file);
        if (! is_dir($dir) && ! mkdir($dir, 0775, true) && ! is_dir($dir)) {
            throw new RuntimeException("Directory {$dir} cannot be created.");
        }
        $ok = match (strtolower(pathinfo($file, PATHINFO_EXTENSION))) {
            'png' => imagepng($image, $file, 6),
            'webp' => imagewebp($image, $file, $quality),
            default => imagejpeg($image, $file, $quality),
        };
        if (! $ok) {
            throw new RuntimeException("Image cannot be saved: {$file}");
        }
    }

    /**
     * Creates an empty, fully transparent image.
     *
     * @param int $width  Width in pixels.
     * @param int $height Height in pixels.
     *
     * @return GdImage
     */
    public static function transparent(int $width, int $height): GdImage
    {
        $img = imagecreatetruecolor($width, $height);
        imagealphablending($img, false);
        imagesavealpha($img, true);
        imagefill($img, 0, 0, imagecolorallocatealpha($img, 255, 255, 255, 127));

        return $img;
    }

    /**
     * Resamples an image to a fixed size.
     *
     * Downscaling averages over the source area, so fine lines stay stable instead of flickering. The aspect ratio
     * is not preserved. Both dimensions are raised to at least 1 pixel.
     *
     * @param GdImage $image  Source image.
     * @param int     $width  Target width in pixels.
     * @param int     $height Target height in pixels.
     *
     * @return GdImage A new image. The source is left unchanged.
     */
    public static function resize(GdImage $image, int $width, int $height): GdImage
    {
        $out = self::transparent(max(1, $width), max(1, $height));
        imagecopyresampled($out, $image, 0, 0, 0, 0, max(1, $width), max(1, $height), imagesx($image), imagesy($image));

        return $out;
    }

    /**
     * Creates a true-color copy of an image.
     *
     * @param GdImage $image Source image.
     *
     * @return GdImage
     */
    public static function copy(GdImage $image): GdImage
    {
        $out = imagecreatetruecolor(imagesx($image), imagesy($image));
        imagealphablending($out, false);
        imagecopy($out, $image, 0, 0, 0, 0, imagesx($image), imagesy($image));

        return $out;
    }

    /**
     * Converts a color given as "#rrggbb" or [r, g, b] into its three channels.
     *
     * The leading "#" of the hexadecimal notation is optional.
     *
     * @param string|array{0: int, 1: int, 2: int} $color Hexadecimal color string or channel values, 0 to 255.
     *
     * @return array{0: int, 1: int, 2: int} Red, green and blue, 0 to 255.
     *
     * @throws RuntimeException If a string is given that is not a six-digit hexadecimal color.
     */
    public static function rgb(string|array $color): array
    {
        if (is_array($color)) {
            return [(int) $color[0], (int) $color[1], (int) $color[2]];
        }
        $hex = ltrim($color, '#');
        if (! preg_match('/^[0-9a-f]{6}$/i', $hex)) {
            throw new RuntimeException("Color \"{$color}\" cannot be parsed (expected #rrggbb).");
        }

        return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    }
}
