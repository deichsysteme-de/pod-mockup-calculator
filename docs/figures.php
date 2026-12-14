<?php

/**
 * This file is part of the POD Mockup Calculator.
 *
 * Renders every figure of the documentation into docs/figures from the bundled example templates, so each figure
 * shows what the code computes. Usage: php docs/figures.php
 *
 * The calibration captures shown for the scenes are reproductions: each test pattern is rendered through the
 * finished position map. The original captures were not kept after calibration.
 *
 * @copyright 2026 Deichsysteme, Christian Renneberg
 * @license   MIT
 * @link      https://deichsysteme.de
 */

use Deichsysteme\MockupCalculator\Calibration\GrayCode;
use Deichsysteme\MockupCalculator\FlatTemplate;
use Deichsysteme\MockupCalculator\Image;
use Deichsysteme\MockupCalculator\Look;
use Deichsysteme\MockupCalculator\Mockup;
use Deichsysteme\MockupCalculator\PrintFile;
use Deichsysteme\MockupCalculator\Scene;

require __DIR__.'/../vendor/autoload.php';

$templates = __DIR__.'/../templates';
$out = __DIR__.'/figures';
if (! is_dir($out)) {
    mkdir($out, 0775, true);
}
$skyline = Image::load(__DIR__.'/../examples/motive/altes-land.png');

/** Crops a region and scales it to a fixed width. */
$crop = function (GdImage $image, int $x, int $y, int $w, int $h, int $width = 440): GdImage {
    $dst = imagecreatetruecolor($width, (int) round($width * $h / $w));
    imagecopyresampled($dst, $image, 0, 0, $x, $y, $width, imagesy($dst), $w, $h);

    return $dst;
};

/** Puts a print file on a checkerboard so that transparent areas are visible. */
$onChecker = function (GdImage $print, int $width = 440): GdImage {
    $h = (int) round($width * imagesy($print) / imagesx($print));
    $dst = imagecreatetruecolor($width, $h);
    for ($y = 0; $y < $h; $y += 12) {
        for ($x = 0; $x < $width; $x += 12) {
            imagefilledrectangle($dst, $x, $y, $x + 11, $y + 11, (intdiv($x, 12) + intdiv($y, 12)) % 2 ? 0xFFFFFF : 0xE6E6E6);
        }
    }
    imagealphablending($dst, true);
    imagecopyresampled($dst, $print, 0, 0, 0, 0, $width, $h, imagesx($print), imagesy($print));

    return $dst;
};

/** Draws a caption below a tile, with a TrueType font when one is installed. */
$font = current(array_filter([
    'C:/Windows/Fonts/consola.ttf',
    '/usr/share/fonts/truetype/dejavu/DejaVuSansMono.ttf',
    '/System/Library/Fonts/Menlo.ttc',
], 'is_file')) ?: null;
$caption = function (GdImage $sheet, string $text, int $x, int $y) use ($font): void {
    if ($font !== null && function_exists('imagettftext')) {
        imagettftext($sheet, 11, 0, $x, $y + 13, 0x333333, $font, $text);
    } else {
        imagestring($sheet, 3, $x, $y, $text, 0x333333);
    }
};

/**
 * Arranges labelled tiles on a white sheet.
 *
 * @param  array<string, GdImage>  $tiles  caption => image, all of the same size
 */
$sheet = function (array $tiles, int $columns, int $gap = 10) use ($caption): GdImage {
    $first = reset($tiles);
    $tw = imagesx($first);
    $th = imagesy($first);
    $rows = (int) ceil(count($tiles) / $columns);
    $img = imagecreatetruecolor($columns * $tw + ($columns + 1) * $gap, $rows * ($th + 22) + ($rows + 1) * $gap);
    imagefill($img, 0, 0, 0xFFFFFF);
    $i = 0;
    foreach ($tiles as $label => $tile) {
        $x = $gap + ($i % $columns) * ($tw + $gap);
        $y = $gap + intdiv($i, $columns) * ($th + 22 + $gap);
        imagecopy($img, $tile, $x, $y, 0, 0, $tw, $th);
        imagerectangle($img, $x - 1, $y - 1, $x + $tw, $y + $th, 0xBBBBBB);
        $caption($img, (string) $label, $x, $y + $th + 4);
        $i++;
    }

    return $img;
};

/**
 * Print file that makes the mapping visible: square cells with inscribed circles. Squares turn into general
 * quadrilaterals and circles into ellipses wherever the surface is curved, folded or seen at an angle.
 */
$grid = function (int $width, int $height): GdImage {
    $img = imagecreatetruecolor($width, $height);
    imagefill($img, 0, 0, 0xFFFFFF);
    $cell = (int) round(min($width, $height) / 8);
    $line = max(2, (int) round($cell / 22));
    for ($y = 0; $y < $height; $y += $cell) {
        for ($x = 0; $x < $width; $x += $cell) {
            $odd = (intdiv($x, $cell) + intdiv($y, $cell)) % 2;
            imagefilledrectangle($img, $x, $y, $x + $cell - 1, $y + $cell - 1, $odd ? 0xDCE9F5 : 0xFFFFFF);
            imagesetthickness($img, $line);
            imagearc($img, $x + intdiv($cell, 2), $y + intdiv($cell, 2), (int) ($cell * 0.62), (int) ($cell * 0.62), 0, 360, 0xD1495B);
        }
    }
    imagesetthickness($img, 1);
    for ($x = 0; $x <= $width; $x += $cell) {
        imagefilledrectangle($img, $x - intdiv($line, 2), 0, $x + intdiv($line, 2), $height, 0x1F3A5F);
    }
    for ($y = 0; $y <= $height; $y += $cell) {
        imagefilledrectangle($img, 0, $y - intdiv($line, 2), $width, $y + intdiv($line, 2), 0x1F3A5F);
    }
    imagefilledrectangle($img, 0, 0, $width - 1, $line, 0x1F3A5F);
    imagefilledrectangle($img, 0, $height - 1 - $line, $width - 1, $height - 1, 0x1F3A5F);
    imagefilledrectangle($img, 0, 0, $line, $height - 1, 0x1F3A5F);
    imagefilledrectangle($img, $width - 1 - $line, 0, $width - 1, $height - 1, 0x1F3A5F);

    return $img;
};

/**
 * Region around the printed part of a scene, with a margin, in 4:3.
 *
 * @return array{0: int, 1: int, 2: int, 3: int}
 */
$around = function (Scene $scene, float $margin = 0.3): array {
    $w = $scene->width();
    $xs = array_map(fn (int $i): int => $i % $w, $scene->index);
    $ys = array_map(fn (int $i): int => intdiv($i, $w), $scene->index);
    $cx = (min($xs) + max($xs)) / 2;
    $cy = (min($ys) + max($ys)) / 2;
    $bw = max(max($xs) - min($xs), (max($ys) - min($ys)) * 4 / 3) * (1 + $margin);
    $bw = min($bw, $w, $scene->height() * 4 / 3);
    $bh = $bw * 3 / 4;
    $x = (int) max(0, min($w - $bw, $cx - $bw / 2));
    $y = (int) max(0, min($scene->height() - $bh, $cy - $bh / 2));

    return [$x, $y, (int) $bw, (int) $bh];
};

// --- The nine pattern files that are rendered into a scene ---------------------------------------------------------
$tiles = [];
foreach ([...GrayCode::NAMES, GrayCode::BLANK] as $name) {
    $tiles["{$name}.png"] = $name === GrayCode::BLANK
        ? $onChecker(GrayCode::image($name, 250, 97), 250)
        : GrayCode::image($name, 250, 97);
}
Image::save($sheet($tiles, 3), "{$out}/patterns.png");

// --- Calibrated scenes: captures, position map, distortion grid, result ---------------------------------------------
$scenes = [
    'tasse' => ['margin' => 0.3, 'print' => fn (Scene $s): GdImage => PrintFile::forTemplate($s, $skyline)],
    'kuscheldecke-sofa' => ['margin' => 3.0, 'print' => function (Scene $s) use ($skyline): GdImage {
        $print = PrintFile::blank(1800, 1200, '#7a2e2e');

        return PrintFile::place($print, PrintFile::tint($skyline, '#f6ecd9'), ['cx' => 0.5, 'cy' => 0.5, 'width' => 0.82, 'height' => 0.7]);
    }],
    'tshirt-schwarz' => ['margin' => 1.6, 'print' => fn (Scene $s): GdImage => PrintFile::forTemplate($s, $skyline, 2000, '#f6ecd9')],
];
foreach ($scenes as $key => $options) {
    /** @var Scene $scene */
    $scene = Mockup::load("{$templates}/{$key}");
    $region = $around($scene, $options['margin']);
    [$pw, $ph] = $scene->printSize();
    $patternHeight = (int) round(1000 * $ph / $pw);

    $tiles = [];
    foreach ([...GrayCode::NAMES, GrayCode::BLANK] as $name) {
        $capture = $scene->render(GrayCode::image($name, 1000, $patternHeight));
        $tiles["{$name}.png"] = $crop($capture, ...[...$region, 208]);
    }
    $tiles['decoded position map'] = $crop($scene->mapImage(), ...[...$region, 208]);
    Image::save($sheet($tiles, 5), "{$out}/{$key}-captures.jpg", 90);

    Image::save($crop($scene->blank ?? $scene->base, ...$region), "{$out}/{$key}-empty.jpg", 88);
    Image::save($crop($scene->mapImage(), ...$region), "{$out}/{$key}-map.jpg", 88);
    Image::save($crop($scene->render($grid(1600, (int) round(1600 * $ph / $pw))), ...$region), "{$out}/{$key}-grid.jpg", 90);
    $print = $options['print']($scene);
    Image::save($onChecker($print), "{$out}/{$key}-print.png");
    Image::save($crop($scene->render($print), ...$region), "{$out}/{$key}-result.jpg", 90);
}

// --- Flat template: photo with print area, mask, print file, result -------------------------------------------------
$round = Mockup::load("{$templates}/schneidebrett-rund");
$photo = Image::copy($round->photo);
imagesetthickness($photo, 4);
imagepolygon($photo, array_merge(...array_map(fn (array $p): array => [(int) $p[0], (int) $p[1]], $round->corners)), 0xE0312B);
Image::save($crop($photo, 60, 60, 904, 904, 330), "{$out}/flat-area.jpg", 88);
$mask = imagecreatetruecolor(1024, 1024);
imagefill($mask, 0, 0, 0x222222);
imagealphablending($mask, true);
imagecopy($mask, $round->mask, 0, 0, 0, 0, 1024, 1024);
Image::save($crop($mask, 60, 60, 904, 904, 330), "{$out}/flat-mask.png");
$print = PrintFile::forTemplate($round, $skyline, 1400);
Image::save($onChecker($print, 330), "{$out}/flat-print.png");
Image::save($crop($round->render($print), 60, 60, 904, 904, 330), "{$out}/flat-result.jpg", 90);

// --- Looks: one motif, four processes --------------------------------------------------------------------------------
$board = Mockup::load("{$templates}/fruehstuecksbrett");
$slate = Mockup::load("{$templates}/schieferschild");
$looks = [
    'burn' => [$board, $board->look(), null],
    'multiply' => [$board, new Look(Look::MULTIPLY), '#1f4e79'],
    'lighten' => [$slate, $slate->look(), null],
    'opaque' => [$slate, new Look(Look::OPAQUE, strength: 0.94), '#f2c230'],
];
foreach ($looks as $mode => [$template, $look, $tint]) {
    $variant = new FlatTemplate($template->photo, $template->corners, $template->printSize(), $look, $template->mask, $template->motifBox());
    $image = $variant->render(PrintFile::forTemplate($variant, $skyline, 1600, $tint));
    $box = $template === $board ? [124, 210, 780, 546] : [70, 330, 884, 417];
    Image::save($crop($image, ...[...$box, 330]), "{$out}/look-{$mode}.jpg", 90);
}

echo implode("\n", array_map('basename', glob("{$out}/*"))), "\n";
