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
 * Template for flat surfaces such as cutting boards, slate, posters and coasters.
 *
 * It consists of a photo of the blank product and the print area within that photo. The print area is either a
 * rectangle or, if the product was photographed at an angle, a quadrilateral given by its four corners. An optional
 * mask (white or opaque marks the product) stops the print at the edge of the product when the print area extends
 * beyond it, for example a round board inside a square print area.
 *
 * Curved and soft products need a calibrated scene instead (see Scene).
 */
final class FlatTemplate implements Template
{
    /**
     * Homography from photo pixels to the print area, as a 3x3 matrix in row-major order.
     *
     * @var array{0: float, 1: float, 2: float, 3: float, 4: float, 5: float, 6: float, 7: float, 8: float}
     */
    private array $inverse;

    /**
     * Creates a flat template.
     *
     * The corners are given in pixels of the photo, in the order top left, top right, bottom right, bottom left. In
     * the mask, opaque white marks the product. The motif box holds center and size as fractions of the print area
     * in the range [0, 1]. Null selects a centered box of 90 percent.
     *
     * @param GdImage                                                       $photo     Photo of the blank product.
     * @param list<array{0: float, 1: float}>                               $corners   Four corners of the print area.
     * @param array{0: int, 1: int}                                         $printSize Print file size in pixels.
     * @param Look                                                          $look      Effect on the material.
     * @param null|GdImage                                                  $mask      Mask, same size as the photo.
     * @param null|array{cx: float, cy: float, width: float, height: float} $motifBox  Box for a single motif.
     * @param string                                                        $name      Display name.
     *
     * @throws InvalidArgumentException If there are not exactly four corners, the mask and the photo differ in size
     *                                  or the corners do not span a quadrilateral with an area.
     */
    public function __construct(
        public readonly GdImage $photo,
        public readonly array $corners,
        private readonly array $printSize,
        private readonly Look $look = new Look,
        public readonly ?GdImage $mask = null,
        private readonly ?array $motifBox = null,
        private readonly string $name = '',
    ) {
        if (count($corners) !== 4) {
            throw new InvalidArgumentException('The print area needs exactly four corners.');
        }
        if ($mask && (imagesx($mask) !== imagesx($photo) || imagesy($mask) !== imagesy($photo))) {
            throw new InvalidArgumentException('Mask and photo must have the same size.');
        }
        $this->inverse = self::inverse($corners);
    }

    /**
     * Converts an axis-aligned rectangle into the four corners of a print area.
     *
     * @param array{left: int|float, top: int|float, width: int|float, height: int|float} $area In photo pixels.
     *
     * @return list<array{0: float, 1: float}> Top left, top right, bottom right, bottom left.
     */
    public static function rect(array $area): array
    {
        $l = (float) $area['left'];
        $t = (float) $area['top'];
        $r = $l + $area['width'];
        $b = $t + $area['height'];

        return [[$l, $t], [$r, $t], [$r, $b], [$l, $b]];
    }

    /**
     * Loads a flat template from a directory that contains a template.json file.
     *
     * Keys read from template.json: "photo" (default "photo.jpg"), "corners" or "area" for the print area ("corners"
     * takes precedence), "print", "look", "mask", "motif" and "name" (default: the directory name). Without "print",
     * the print size is four times the length of the top and left edges of the print area in the photo, which keeps
     * the aspect ratio of the area.
     *
     * @param string                    $dir  Template directory.
     * @param null|array<string, mixed> $data Decoded content of template.json. Null reads the file.
     *
     * @return self
     *
     * @throws RuntimeException         If template.json is missing or invalid, states neither "area" nor "corners",
     *                                  or an image cannot be loaded.
     * @throws InvalidArgumentException If the print area or the mask is invalid.
     */
    public static function load(string $dir, ?array $data = null): self
    {
        $data ??= json_decode((string) @file_get_contents("{$dir}/template.json"), true);
        if (! is_array($data)) {
            throw new RuntimeException("{$dir}/template.json is missing or not valid JSON.");
        }
        $photo = Image::load($dir.'/'.($data['photo'] ?? 'photo.jpg'));
        if (isset($data['corners'])) {
            $corners = array_map(fn (array $p): array => [(float) $p[0], (float) $p[1]], array_values($data['corners']));
        } elseif (isset($data['area'])) {
            $corners = self::rect($data['area']);
        } else {
            throw new RuntimeException("{$dir}/template.json states neither \"area\" nor \"corners\".");
        }
        $print = $data['print'] ?? null;
        if (! $print) {
            // Default: aspect ratio of the area in the photo, at four times its resolution.
            $print = [(int) round(4 * self::distance($corners[0], $corners[1])), (int) round(4 * self::distance($corners[0], $corners[3]))];
        }

        return new self(
            $photo,
            $corners,
            [(int) $print[0], (int) $print[1]],
            Look::fromArray($data['look'] ?? []),
            isset($data['mask']) ? Image::load("{$dir}/{$data['mask']}") : null,
            $data['motif'] ?? null,
            (string) ($data['name'] ?? basename($dir)),
        );
    }

    /**
     * {@inheritDoc}
     */
    public function name(): string
    {
        return $this->name;
    }

    /**
     * Returns the width of the photo, which is the width of the rendered image.
     *
     * @return int Width in pixels.
     */
    public function width(): int
    {
        return imagesx($this->photo);
    }

    /**
     * Returns the height of the photo, which is the height of the rendered image.
     *
     * @return int Height in pixels.
     */
    public function height(): int
    {
        return imagesy($this->photo);
    }

    /**
     * {@inheritDoc}
     */
    public function printSize(): array
    {
        return $this->printSize;
    }

    /**
     * Returns the box for a single motif.
     *
     * If the template does not define one, a centered box of 90 percent of the print area is used.
     *
     * @return array{cx: float, cy: float, width: float, height: float}
     */
    public function motifBox(): array
    {
        return $this->motifBox ?? ['cx' => 0.5, 'cy' => 0.5, 'width' => 0.9, 'height' => 0.9];
    }

    /**
     * {@inheritDoc}
     */
    public function look(): Look
    {
        return $this->look;
    }

    /**
     * Renders a print file onto the print area of the photo.
     *
     * Each photo pixel inside the print area is projected back onto the print file, sampled bilinearly and blended
     * with the photo according to the look. The opacity of the print file is multiplied by the mask, if there is
     * one. Pixels outside the print area keep the color of the photo.
     *
     * @param GdImage $print Print file that covers the whole print area. It is transparent where nothing is printed.
     *
     * @return GdImage A new image of the size of the photo.
     */
    public function render(GdImage $print): GdImage
    {
        $out = Image::copy($this->photo);
        $c = $this->corners;

        // Scale the print file to the size it has in the photo first: GD averages over the source area when
        // downscaling. Sampling the large file directly would make fine lines flicker or vanish.
        $dw = max(1, (int) round(max(self::distance($c[0], $c[1]), self::distance($c[3], $c[2]))));
        $dh = max(1, (int) round(max(self::distance($c[0], $c[3]), self::distance($c[1], $c[2]))));
        $sampler = new Sampler(Image::resize($print, $dw, $dh));

        $x0 = max(0, (int) floor(min(array_column($c, 0))));
        $x1 = min($this->width() - 1, (int) ceil(max(array_column($c, 0))));
        $y0 = max(0, (int) floor(min(array_column($c, 1))));
        $y1 = min($this->height() - 1, (int) ceil(max(array_column($c, 1))));
        [$a, $b, $cc, $d, $e, $f, $g, $h, $i] = $this->inverse;
        $mask = $this->mask;
        $look = $this->look;

        for ($y = $y0; $y <= $y1; $y++) {
            $py = $y + 0.5;
            for ($x = $x0; $x <= $x1; $x++) {
                $px = $x + 0.5;
                // Map the pixel center back onto the print area [0, 1). For an angled shot this is a projection.
                $w = $g * $px + $h * $py + $i;
                if (abs($w) < 1e-12) {
                    continue;
                }
                $u = ($a * $px + $b * $py + $cc) / $w;
                $v = ($d * $px + $e * $py + $f) / $w;
                if ($u < 0 || $u >= 1 || $v < 0 || $v >= 1) {
                    continue;
                }
                $sampler->at($u * $dw - 0.5, $v * $dh - 0.5);
                $alpha = $sampler->a;
                if ($alpha < 0.004) {
                    continue;
                }
                if ($mask) {
                    $m = imagecolorat($mask, $x, $y);
                    // Opaque white marks the product. This covers masks with transparency and black-and-white masks.
                    $alpha *= (127 - (($m >> 24) & 0x7F)) / 127 * ((($m >> 16) & 0xFF) / 255);
                    if ($alpha < 0.004) {
                        continue;
                    }
                }
                imagesetpixel($out, $x, $y, $look->blend(imagecolorat($this->photo, $x, $y) & 0xFFFFFF, $sampler->r, $sampler->g, $sampler->b, $alpha));
            }
        }

        return $out;
    }

    /**
     * Computes the mapping from the photo onto the print area ([0, 1] x [0, 1]) as a 3x3 matrix.
     *
     * The projection from the unit square onto the quadrilateral is built first (after Heckbert) and then inverted.
     * The result is the adjugate of that projection, which equals the inverse up to a common factor.
     *
     * @param list<array{0: float, 1: float}> $q Corners of the quadrilateral: top left, top right, bottom right,
     *                                           bottom left.
     *
     * @return array{0: float, 1: float, 2: float, 3: float, 4: float, 5: float, 6: float, 7: float, 8: float}
     *
     * @throws InvalidArgumentException If the corners do not span a quadrilateral or the area is degenerate.
     */
    private static function inverse(array $q): array
    {
        [[$x0, $y0], [$x1, $y1], [$x2, $y2], [$x3, $y3]] = $q;
        $sx = $x0 - $x1 + $x2 - $x3;
        $sy = $y0 - $y1 + $y2 - $y3;
        if (abs($sx) < 1e-9 && abs($sy) < 1e-9) {
            // Parallelogram (including every rectangle): no perspective.
            [$a, $b, $c, $d, $e, $f, $g, $h] = [$x1 - $x0, $x3 - $x0, $x0, $y1 - $y0, $y3 - $y0, $y0, 0.0, 0.0];
        } else {
            $dx1 = $x1 - $x2;
            $dx2 = $x3 - $x2;
            $dy1 = $y1 - $y2;
            $dy2 = $y3 - $y2;
            $det = $dx1 * $dy2 - $dy1 * $dx2;
            if (abs($det) < 1e-9) {
                throw new InvalidArgumentException('The four corners of the print area do not span a quadrilateral.');
            }
            $g = ($sx * $dy2 - $dx2 * $sy) / $det;
            $h = ($dx1 * $sy - $sx * $dy1) / $det;
            [$a, $b, $c, $d, $e, $f] = [$x1 - $x0 + $g * $x1, $x3 - $x0 + $h * $x3, $x0, $y1 - $y0 + $g * $y1, $y3 - $y0 + $h * $y3, $y0];
        }
        if (abs($a * ($e - $f * $h) - $b * ($d - $f * $g) + $c * ($d * $h - $e * $g)) < 1e-9) {
            throw new InvalidArgumentException('The print area has no extent.');
        }

        // Adjugate of [[a, b, c], [d, e, f], [g, h, 1]]. The common factor cancels in the perspective division.
        return [
            $e - $f * $h, $c * $h - $b, $b * $f - $c * $e,
            $f * $g - $d, $a - $c * $g, $c * $d - $a * $f,
            $d * $h - $e * $g, $b * $g - $a * $h, $a * $e - $b * $d,
        ];
    }

    /**
     * Returns the Euclidean distance between two points.
     *
     * @param array{0: float, 1: float} $p First point.
     * @param array{0: float, 1: float} $q Second point.
     *
     * @return float
     */
    private static function distance(array $p, array $q): float
    {
        return hypot($q[0] - $p[0], $q[1] - $p[1]);
    }
}
