<?php

/**
 * This file is part of the POD Mockup Calculator.
 *
 * Renders every example mockup into examples/out. Usage: php examples/render.php
 *
 * @copyright 2026 Deichsysteme, Christian Renneberg
 * @license   MIT
 * @link      https://deichsysteme.de
 */

use Deichsysteme\MockupCalculator\FlatTemplate;
use Deichsysteme\MockupCalculator\Image;
use Deichsysteme\MockupCalculator\Look;
use Deichsysteme\MockupCalculator\Mockup;
use Deichsysteme\MockupCalculator\PrintFile;

require __DIR__.'/../vendor/autoload.php';

$templates = __DIR__.'/../templates';
$out = __DIR__.'/out';
$skyline = Image::load(__DIR__.'/motive/altes-land.png');

$save = function (string $name, GdImage $image, float $start) use ($out): void {
    Image::save($image, "{$out}/{$name}.jpg", 90);
    printf("%-28s %4d x %-4d  %.2f s\n", $name, imagesx($image), imagesy($image), microtime(true) - $start);
};

// 1. One motif, one template. The template defines where the motif goes and how the material responds:
//    laser engraving on wood and slate, translucent print on the mug.
foreach (['fruehstuecksbrett', 'schneidebrett-rund', 'schieferschild', 'tasse'] as $key) {
    $start = microtime(true);
    $save($key, Mockup::renderMotif("{$templates}/{$key}", $skyline), $start);
}

// 2. Same template, different process: colour print instead of engraving. The look is replaced at runtime,
//    the template on disk stays untouched.
$start = microtime(true);
$board = Mockup::load("{$templates}/fruehstuecksbrett");
$colourPrint = new FlatTemplate(
    $board->photo, $board->corners, $board->printSize(), new Look(Look::MULTIPLY), null, $board->motifBox(),
);
$save('fruehstuecksbrett-farbdruck', $colourPrint->render(PrintFile::forTemplate($colourPrint, $skyline, 2000, '#1f4e79')), $start);

// 3. Garments. The white shirt takes the motif as translucent ink. The black shirt carries a blank.jpg
//    (unprinted garment), so transparent areas of the print file show the fabric instead of white.
foreach (['tshirt' => '#1f3a5f', 'tshirt-schwarz' => '#f6ecd9'] as $key => $tint) {
    $start = microtime(true);
    $save($key, Mockup::renderMotif("{$templates}/{$key}", $skyline, $tint), $start);
}

// 4. All-over print on fabric: the print file is composed here (background colour plus tinted motif). Folds,
//    shadows and the cushion in front of the blanket come from the calibrated scene.
foreach (['kuscheldecke-sessel' => '#23415f', 'kuscheldecke-sofa' => '#7a2e2e'] as $key => $background) {
    $start = microtime(true);
    $blanket = Mockup::load("{$templates}/{$key}");
    [$pw, $ph] = $blanket->printSize();
    $print = PrintFile::blank(1800, (int) round(1800 * $ph / $pw), $background);
    PrintFile::place($print, PrintFile::tint($skyline, '#f6ecd9'), ['cx' => 0.5, 'cy' => 0.5, 'width' => 0.82, 'height' => 0.7]);
    $save($key, $blanket->render($print), $start);
}

// 5. Beach towel hanging over a stool. The camera sees less than half of the print area, and the long side of
//    the print file runs vertically in the photo. Scene::visibleBox() reports the visible part, so the motif is
//    rotated by 90 degrees and centred there.
$start = microtime(true);
$towel = Mockup::load("{$templates}/strandtuch");
[$pw, $ph] = $towel->printSize();
$print = PrintFile::blank(1860, (int) round(1860 * $ph / $pw), '#1f4e79');
$visible = $towel->visibleBox();
$upright = imagerotate(PrintFile::tint($skyline, '#fbf6ea'), 90, imagecolorallocatealpha($print, 255, 255, 255, 127));
imagesavealpha($upright, true);
PrintFile::place($print, $upright, [
    'cx' => $visible['cx'], 'cy' => $visible['cy'], 'width' => $visible['width'] * 0.56, 'height' => $visible['height'] * 0.56,
]);
$save('strandtuch', $towel->render($print), $start);
