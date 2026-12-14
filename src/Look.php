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

use InvalidArgumentException;

/**
 * Describes how a print or engraving process affects the surface of the material.
 *
 * Each pixel is computed from the color of the photo, the color of the print file at that position and the opacity
 * of the print file. Four modes are available:
 *
 * - multiply: The ink lies translucently on the material (print on white, on light wood, on fabric). White prints
 *   nothing. Light, shadow and grain of the photo are preserved because the surface is only darkened.
 * - burn: Laser engraving on wood. Dark parts of the motif are engraved. The wood darkens to brown ($factors is the
 *   share of red, green and blue that remains at full depth) and the grain stays visible.
 * - lighten: Engraving on slate or anodized metal. The material lightens toward $color where it is engraved.
 * - opaque: Opaque print (UV print with white ink on a dark surface). The ink replaces the material almost
 *   completely.
 */
final class Look
{
    /**
     * Translucent print that darkens the surface.
     */
    public const MULTIPLY = 'multiply';

    /**
     * Engraving that darkens the surface by per-channel factors.
     */
    public const BURN = 'burn';

    /**
     * Engraving that lightens the surface toward a fixed color.
     */
    public const LIGHTEN = 'lighten';

    /**
     * Opaque print that replaces the surface color.
     */
    public const OPAQUE = 'opaque';

    /**
     * Creates a look.
     *
     * @param string                              $mode     One of the mode constants of this class.
     * @param array{0: float, 1: float, 2: float} $factors  Used by burn: share of red, green and blue that remains
     *                                                      at full engraving depth, each 0 to 1.
     * @param array{0: int, 1: int, 2: int}       $color    Used by lighten: color the material lightens toward,
     *                                                      channels 0 to 255.
     * @param float                               $strength Used by lighten: how far the material moves toward
     *                                                      $color. Used by opaque: how opaque the print is.
     *                                                      Range 0 to 1.
     *
     * @throws InvalidArgumentException If $mode is not a known mode.
     */
    public function __construct(
        public readonly string $mode = self::MULTIPLY,
        public readonly array $factors = [0.55, 0.38, 0.22],
        public readonly array $color = [196, 198, 196],
        public readonly float $strength = 1.0,
    ) {
        if (! in_array($mode, [self::MULTIPLY, self::BURN, self::LIGHTEN, self::OPAQUE], true)) {
            throw new InvalidArgumentException("Unknown look mode \"{$mode}\" (multiply, burn, lighten, opaque).");
        }
    }

    /**
     * Creates a look from the "look" section of a template.json file.
     *
     * Missing keys fall back to the constructor defaults. The exception is "strength" in opaque mode, which defaults
     * to 0.94.
     *
     * @param array<string, mixed> $data Keys "mode", "factors", "color" and "strength", all optional.
     *
     * @return self
     *
     * @throws InvalidArgumentException If the mode is not a known mode.
     */
    public static function fromArray(array $data): self
    {
        $mode = (string) ($data['mode'] ?? self::MULTIPLY);

        return new self(
            $mode,
            array_map('floatval', array_values($data['factors'] ?? [0.55, 0.38, 0.22])),
            array_map('intval', array_values($data['color'] ?? [196, 198, 196])),
            // Let a trace of the material show through: a fully opaque print looks pasted on.
            (float) ($data['strength'] ?? ($mode === self::OPAQUE ? 0.94 : 1.0)),
        );
    }

    /**
     * Returns the look in the format of the "look" section of template.json.
     *
     * Only the keys that the mode uses are included.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return match ($this->mode) {
            self::BURN => ['mode' => $this->mode, 'factors' => $this->factors],
            self::LIGHTEN => ['mode' => $this->mode, 'color' => $this->color, 'strength' => $this->strength],
            self::OPAQUE => ['mode' => $this->mode, 'strength' => $this->strength],
            default => ['mode' => $this->mode],
        };
    }

    /**
     * Computes one pixel of the rendered image.
     *
     * With s as a channel of the surface, i as the same channel of the print file and a as the opacity, the result
     * per channel is:
     *
     * - multiply: s * (1 - a * (1 - i / 255))
     * - burn: s * (1 - d * (1 - factor)), with the depth d = a * (1 - luma / 255)
     * - lighten: s + d * strength * (color - s), with the same depth d
     * - opaque: s + a * strength * (i - s)
     *
     * The luma of the print color is 0.299 * red + 0.587 * green + 0.114 * blue.
     *
     * @param int   $surface Color of the photo as 0xRRGGBB.
     * @param float $ir      Red channel of the print file, 0 to 255, not premultiplied with the opacity.
     * @param float $ig      Green channel of the print file, 0 to 255, not premultiplied.
     * @param float $ib      Blue channel of the print file, 0 to 255, not premultiplied.
     * @param float $alpha   Opacity, 0 to 1: the opacity of the print file multiplied by the mask or by the soft edge
     *                       of the print area.
     *
     * @return int The resulting color as 0xRRGGBB.
     */
    public function blend(int $surface, float $ir, float $ig, float $ib, float $alpha): int
    {
        $r = ($surface >> 16) & 0xFF;
        $g = ($surface >> 8) & 0xFF;
        $b = $surface & 0xFF;

        switch ($this->mode) {
            case self::BURN:
                $depth = $alpha * (1 - ($ir * 0.299 + $ig * 0.587 + $ib * 0.114) / 255);
                $r *= 1 - $depth * (1 - $this->factors[0]);
                $g *= 1 - $depth * (1 - $this->factors[1]);
                $b *= 1 - $depth * (1 - $this->factors[2]);
                break;
            case self::LIGHTEN:
                $depth = $alpha * (1 - ($ir * 0.299 + $ig * 0.587 + $ib * 0.114) / 255) * $this->strength;
                $r += $depth * ($this->color[0] - $r);
                $g += $depth * ($this->color[1] - $g);
                $b += $depth * ($this->color[2] - $b);
                break;
            case self::OPAQUE:
                $w = $alpha * $this->strength;
                $r += $w * ($ir - $r);
                $g += $w * ($ig - $g);
                $b += $w * ($ib - $b);
                break;
            default:
                $r *= 1 - $alpha * (1 - $ir / 255);
                $g *= 1 - $alpha * (1 - $ig / 255);
                $b *= 1 - $alpha * (1 - $ib / 255);
        }

        return ((int) round($r) << 16) | ((int) round($g) << 8) | (int) round($b);
    }
}
