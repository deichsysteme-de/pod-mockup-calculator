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
 * A calibrated scene: the template for everything that is not flat (mug, blanket, T-shirt, pillow).
 *
 * A scene consists of the photo of the product printed in white (the base image, which carries light, folds, shadows
 * and background) and the UV map. For every printed pixel the map stores the position in the print file (u and v,
 * each 0 to 65535 across the width and the height) and the opacity (0 to 255, soft at the edge of the print area).
 * The map is measured once during calibration (see Calibration\Decoder). After that, rendering a motif is a plain
 * lookup.
 *
 * On disk a scene is a directory with template.json (metadata), base.jpg, map.bin (the compressed map) and, if the
 * product was also captured unprinted, blank.jpg.
 */
final class Scene implements Template
{
    /**
     * Creates a scene from its images and its UV map.
     *
     * The four map arrays are parallel: entry k of each array describes the same pixel.
     *
     * @param GdImage              $base  Photo of the product printed in white.
     * @param list<int>            $index Pixel numbers of the printed pixels, y * width + x.
     * @param list<int>            $u     Horizontal position in the print file per pixel, 0 to 65535.
     * @param list<int>            $v     Vertical position in the print file per pixel, 0 to 65535.
     * @param list<int>            $alpha Opacity per pixel, 0 to 255.
     * @param array<string, mixed> $meta  Content of template.json ("name", "print", "look", "motif" and others).
     * @param null|GdImage         $blank The same photo with the unprinted product. It shows the fabric color where
     *                                    the motif is transparent (dark shirts). Without it, transparent parts of the
     *                                    print file count as white.
     */
    public function __construct(
        public readonly GdImage $base,
        public readonly array $index,
        public readonly array $u,
        public readonly array $v,
        public readonly array $alpha,
        public readonly array $meta = [],
        public readonly ?GdImage $blank = null,
    ) {}

    /**
     * Returns the display name of the scene.
     *
     * The name is read from the "name" key of the metadata, then from "product". If both are missing, "Scene" is
     * returned.
     *
     * @return string
     */
    public function name(): string
    {
        return (string) ($this->meta['name'] ?? $this->meta['product'] ?? 'Scene');
    }

    /**
     * Returns the width of the base image, which is the width of the rendered image.
     *
     * @return int Width in pixels.
     */
    public function width(): int
    {
        return imagesx($this->base);
    }

    /**
     * Returns the height of the base image, which is the height of the rendered image.
     *
     * @return int Height in pixels.
     */
    public function height(): int
    {
        return imagesy($this->base);
    }

    /**
     * Returns the size of the print file in pixels.
     *
     * The size is read from the "print" key of the metadata, then from "pattern" (the size of the test patterns).
     * If both are missing, 1000 by 1000 is returned.
     *
     * @return array{0: int, 1: int} Width and height.
     */
    public function printSize(): array
    {
        $print = $this->meta['print'] ?? $this->meta['pattern'] ?? [1000, 1000];

        return [(int) $print[0], (int) $print[1]];
    }

    /**
     * Returns the look built from the "look" key of the metadata.
     *
     * @return Look
     */
    public function look(): Look
    {
        return Look::fromArray($this->meta['look'] ?? []);
    }

    /**
     * Returns the box for a single motif.
     *
     * If the metadata has no "motif" key, the box is centered on the part of the print area that the camera sees and
     * covers 80 percent of its width and height. For a mug that is the side facing the camera, not the center of the
     * unrolled print area.
     *
     * @return array{cx: float, cy: float, width: float, height: float}
     */
    public function motifBox(): array
    {
        if (isset($this->meta['motif'])) {
            return $this->meta['motif'];
        }
        $box = $this->visibleBox();

        return ['cx' => $box['cx'], 'cy' => $box['cy'], 'width' => $box['width'] * 0.8, 'height' => $box['height'] * 0.8];
    }

    /**
     * Returns the part of the print area that is visible in the photo, as fractions in the range [0, 1].
     *
     * The outermost two percent of the pixels on each side are ignored: at the rim of a curved surface the print
     * area is compressed so strongly that nothing can be recognized there. An empty map yields the whole print area.
     *
     * @return array{cx: float, cy: float, width: float, height: float}
     */
    public function visibleBox(): array
    {
        $n = count($this->index);
        if ($n === 0) {
            return ['cx' => 0.5, 'cy' => 0.5, 'width' => 1.0, 'height' => 1.0];
        }
        $range = function (array $values) use ($n): array {
            sort($values);

            return [$values[(int) ($n * 0.02)] / 65536, $values[(int) ($n * 0.98)] / 65536];
        };
        [$u0, $u1] = $range($this->u);
        [$v0, $v1] = $range($this->v);

        return ['cx' => ($u0 + $u1) / 2, 'cy' => ($v0 + $v1) / 2, 'width' => max(0.01, $u1 - $u0), 'height' => max(0.01, $v1 - $v0)];
    }

    /**
     * Returns the size at which the print file is sampled.
     *
     * The print size is scaled down (never up) to about three print pixels per printed pixel of the photo, with a
     * lower limit of 16 pixels per side. A higher resolution only adds flicker, because whatever the map skips
     * between two pixels cannot appear in the image.
     *
     * @return array{0: int, 1: int} Width and height in pixels.
     */
    public function samplingSize(): array
    {
        [$pw, $ph] = $this->printSize();
        $box = $this->visibleBox();
        $pixels = 3 * count($this->index) / max(0.0001, $box['width'] * $box['height']);
        $scale = min(1.0, sqrt($pixels / max(1, $pw * $ph)));

        return [max(16, (int) round($pw * $scale)), max(16, (int) round($ph * $scale))];
    }

    /**
     * Renders a print file into the scene.
     *
     * The output starts as the blank photo, or as the base image if there is none. For each entry of the map the
     * print file is sampled at (u, v), blended with the surface according to the look and mixed into the output with
     * the opacity of the map multiplied by the opacity of the print file. The surface is the base image for the
     * multiply look or when there is no blank photo, and the blank photo otherwise. A print file larger than
     * samplingSize() is scaled down first, keeping its own aspect ratio.
     *
     * @param GdImage $print Print file that covers the whole print area. It is transparent where nothing is printed.
     *
     * @return GdImage A new image of the size of the base image.
     */
    public function render(GdImage $print): GdImage
    {
        $w = $this->width();
        $out = Image::copy($this->blank ?? $this->base);
        $look = $this->look();
        // Translucent print is computed on the photo printed in white (this is how ink looks on the material).
        // Engraving and opaque print alter the unprinted material.
        $surface = $look->mode === Look::MULTIPLY || ! $this->blank ? $this->base : $this->blank;

        [$sw, $sh] = $this->samplingSize();
        $ratio = imagesx($print) / max(1, imagesy($print));
        if (imagesx($print) > $sw || imagesy($print) > $sh) {
            // Keep the aspect ratio of the supplied file: a wrong ratio should show up as distortion instead of
            // being corrected silently.
            $print = Image::resize($print, $sw, max(1, (int) round($sw / $ratio)));
        }
        $sampler = new Sampler($print);
        $fx = $sampler->width / 65536;
        $fy = $sampler->height / 65536;

        $count = count($this->index);
        for ($k = 0; $k < $count; $k++) {
            $sampler->at($this->u[$k] * $fx - 0.5, $this->v[$k] * $fy - 0.5);
            $m = $this->alpha[$k] / 255 * $sampler->a;
            if ($m < 0.004) {
                continue;
            }
            $i = $this->index[$k];
            $x = $i % $w;
            $y = intdiv($i, $w);
            $printed = $look->blend(imagecolorat($surface, $x, $y) & 0xFFFFFF, $sampler->r, $sampler->g, $sampler->b, 1.0);
            $empty = imagecolorat($out, $x, $y);
            $rgb = 0;
            for ($shift = 16; $shift >= 0; $shift -= 8) {
                $rgb |= ((int) round((($empty >> $shift) & 0xFF) * (1 - $m) + (($printed >> $shift) & 0xFF) * $m)) << $shift;
            }
            imagesetpixel($out, $x, $y, $rgb);
        }

        return $out;
    }

    /**
     * Visualizes the UV map for checking a freshly calibrated scene.
     *
     * Red grows with the horizontal position in the print file and green with the vertical position, both shaded by
     * the brightness of the base image. Everything unprinted is shown gray and pale. The colors must run smoothly
     * across the product. Jumps and blotches are measurement errors.
     *
     * @return GdImage A new image of the size of the base image.
     */
    public function mapImage(): GdImage
    {
        $w = $this->width();
        $out = Image::copy($this->base);
        imagefilter($out, IMG_FILTER_GRAYSCALE);
        imagefilter($out, IMG_FILTER_BRIGHTNESS, 60);
        foreach ($this->index as $k => $i) {
            $x = $i % $w;
            $y = intdiv($i, $w);
            $m = $this->alpha[$k] / 255;
            $light = (imagecolorat($this->base, $x, $y) >> 8 & 0xFF) / 255;
            $under = imagecolorat($out, $x, $y);
            $r = ($this->u[$k] >> 8) * $light;
            $g = ($this->v[$k] >> 8) * $light;
            $b = 150 * $light;
            imagesetpixel($out, $x, $y,
                ((int) (($under >> 16 & 0xFF) * (1 - $m) + $r * $m) << 16)
                | ((int) (($under >> 8 & 0xFF) * (1 - $m) + $g * $m) << 8)
                | (int) (($under & 0xFF) * (1 - $m) + $b * $m));
        }

        return $out;
    }

    /**
     * Returns a scene with other photos and the same UV map.
     *
     * This serves variants taken from the same shot, for example another fabric color. The blank photo of this scene
     * is not carried over.
     *
     * @param GdImage              $base  Photo of the product printed in white.
     * @param null|GdImage         $blank Photo of the unprinted product, or null if there is none.
     * @param array<string, mixed> $meta  Metadata that is merged over the metadata of this scene.
     *
     * @return self
     */
    public function withImages(GdImage $base, ?GdImage $blank = null, array $meta = []): self
    {
        return new self($base, $this->index, $this->u, $this->v, $this->alpha, [...$this->meta, ...$meta], $blank);
    }

    /**
     * Returns a scene with additional or replaced metadata.
     *
     * @param array<string, mixed> $meta Metadata that is merged over the metadata of this scene.
     *
     * @return self
     */
    public function withMeta(array $meta): self
    {
        return new self($this->base, $this->index, $this->u, $this->v, $this->alpha, [...$this->meta, ...$meta], $this->blank);
    }

    /**
     * Saves the scene to a directory.
     *
     * Writes base.jpg, blank.jpg (if there is a blank photo), map.bin and template.json. The JPEG files are written
     * with quality 92. In template.json, "type" is set to "scene" and "pixels" to the number of map entries.
     *
     * map.bin is zlib-compressed and little-endian: width, height and entry count (32 bits each), followed by all
     * pixel numbers (32 bits each), all u values, all v values (16 bits each) and all opacities (8 bits each).
     *
     * @param string $dir Target directory. It is created if it does not exist.
     *
     * @return void
     *
     * @throws RuntimeException If the directory cannot be created.
     */
    public function save(string $dir): void
    {
        if (! is_dir($dir) && ! mkdir($dir, 0775, true) && ! is_dir($dir)) {
            throw new RuntimeException("Directory {$dir} cannot be created.");
        }
        imagejpeg($this->base, "{$dir}/base.jpg", 92);
        if ($this->blank) {
            imagejpeg($this->blank, "{$dir}/blank.jpg", 92);
        }
        $count = count($this->index);
        $data = pack('VVV', $this->width(), $this->height(), $count)
            .($count ? pack('V*', ...$this->index).pack('v*', ...$this->u).pack('v*', ...$this->v).pack('C*', ...$this->alpha) : '');
        file_put_contents("{$dir}/map.bin", gzcompress($data, 6));
        $meta = ['type' => 'scene'] + $this->meta + ['pixels' => $count];
        $meta['pixels'] = $count;
        file_put_contents("{$dir}/template.json", json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");
    }

    /**
     * Checks whether a directory contains the files of a scene (map.bin and base.jpg).
     *
     * @param string $dir Directory to check.
     *
     * @return bool
     */
    public static function exists(string $dir): bool
    {
        return is_file("{$dir}/map.bin") && is_file("{$dir}/base.jpg");
    }

    /**
     * Loads a scene from a directory.
     *
     * If no metadata is passed, it is read from template.json or, failing that, from scene.json (the file name used
     * by older scenes). The directory name is used as the name if the metadata has none. blank.jpg is loaded if it
     * exists.
     *
     * @param string                    $dir  Scene directory.
     * @param null|array<string, mixed> $meta Decoded content of template.json. Null reads the file.
     *
     * @return self
     *
     * @throws RuntimeException If base.jpg or map.bin cannot be read or the base image does not match the size
     *                          stored in the map.
     */
    public static function load(string $dir, ?array $meta = null): self
    {
        $raw = @gzuncompress((string) @file_get_contents("{$dir}/map.bin"));
        $base = @imagecreatefromjpeg("{$dir}/base.jpg");
        if ($raw === false || ! $base) {
            throw new RuntimeException("Scene {$dir} cannot be read (base.jpg and map.bin are required).");
        }
        ['w' => $w, 'h' => $h, 'n' => $n] = unpack('Vw/Vh/Vn', $raw);
        if (imagesx($base) !== $w || imagesy($base) !== $h) {
            throw new RuntimeException("Base image does not match the map of scene {$dir}.");
        }
        $offset = 12;
        $index = $n ? array_values(unpack("V{$n}", $raw, $offset)) : [];
        $offset += 4 * $n;
        $u = $n ? array_values(unpack("v{$n}", $raw, $offset)) : [];
        $offset += 2 * $n;
        $v = $n ? array_values(unpack("v{$n}", $raw, $offset)) : [];
        $offset += 2 * $n;
        $alpha = $n ? array_values(unpack("C{$n}", $raw, $offset)) : [];
        // Older scenes store their metadata in scene.json.
        $meta ??= json_decode((string) (@file_get_contents("{$dir}/template.json") ?: @file_get_contents("{$dir}/scene.json")), true) ?: [];
        $meta += ['name' => basename($dir)];
        $blank = is_file("{$dir}/blank.jpg") ? (@imagecreatefromjpeg("{$dir}/blank.jpg") ?: null) : null;

        return new self($base, $index, $u, $v, $alpha, $meta, $blank);
    }
}
