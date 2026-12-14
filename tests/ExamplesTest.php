<?php

namespace Deichsysteme\MockupCalculator\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Deichsysteme\MockupCalculator\FlatTemplate;
use Deichsysteme\MockupCalculator\Image;
use Deichsysteme\MockupCalculator\Mockup;
use Deichsysteme\MockupCalculator\PrintFile;
use Deichsysteme\MockupCalculator\Scene;

/**
 * Tests loading and rendering of the shipped templates, the print file helpers and the command-line tool.
 */
final class ExamplesTest extends TestCase
{
    private const ROOT = __DIR__.'/..';

    /**
     * Provides every directory below templates/ that contains a template.json file.
     *
     * The expected class follows from the "type" key of template.json. Without that key, a directory with map.bin
     * counts as a scene.
     *
     * @return array<string, array{0: string, 1: class-string}> Directory name and expected class, keyed by name.
     */
    public static function templates(): array
    {
        $templates = [];
        foreach (glob(self::ROOT.'/templates/*/template.json') ?: [] as $file) {
            $dir = dirname($file);
            $data = json_decode((string) file_get_contents($file), true);
            $type = $data['type'] ?? (is_file("{$dir}/map.bin") ? 'scene' : 'flat');
            $templates[basename($dir)] = [basename($dir), $type === 'scene' ? Scene::class : FlatTemplate::class];
        }

        return $templates;
    }

    #[DataProvider('templates')]
    public function test_every_shipped_template_renders_the_skyline(string $key, string $class): void
    {
        $template = Mockup::load(self::ROOT."/templates/{$key}");
        $this->assertInstanceOf($class, $template);

        $empty = $template->render(Image::transparent(...$this->small($template->printSize())));
        $motif = self::ROOT.'/examples/motive/altes-land.png';
        $out = Mockup::renderMotif($template, $motif);

        $this->assertSame([$template->width(), $template->height()], [imagesx($out), imagesy($out)]);
        $share = $this->changedShare($empty, $out);
        if ($share <= 0.002) {
            // A black motif does not show on a dark product. Light ink must be visible there.
            $out = Mockup::renderMotif($template, $motif, '#f6ecd9');
            $share = $this->changedShare($empty, $out);
        }
        // The motif must be visible but change only part of the image. The rest is the photo.
        $this->assertGreaterThan(0.002, $share, 'Motif is not visible');
        $this->assertLessThan(0.25, $share, 'Motif changes too much of the image');
        // The corner of the photo stays untouched.
        $this->assertSame(imagecolorat($empty, 3, 3), imagecolorat($out, 3, 3));
    }

    public function test_shipped_templates_cover_both_kinds(): void
    {
        $classes = array_column(self::templates(), 1);

        $this->assertContains(FlatTemplate::class, $classes);
        $this->assertContains(Scene::class, $classes);
    }

    public function test_tinting_keeps_the_shape_of_the_motif(): void
    {
        $motif = Image::transparent(4, 1);
        imagesetpixel($motif, 0, 0, imagecolorallocatealpha($motif, 0, 0, 0, 0));
        imagesetpixel($motif, 1, 0, imagecolorallocatealpha($motif, 0, 0, 0, 64));
        $tinted = PrintFile::tint($motif, '#f6ecd9');

        $this->assertSame(0x00F6ECD9, imagecolorat($tinted, 0, 0));
        $this->assertSame((64 << 24) | 0xF6ECD9, imagecolorat($tinted, 1, 0));
        $this->assertSame(127, imagecolorat($tinted, 3, 0) >> 24);
    }

    public function test_a_motif_is_fitted_into_its_box(): void
    {
        $motif = imagecreatetruecolor(400, 100);
        imagefill($motif, 0, 0, 0x000000);
        $print = PrintFile::place(PrintFile::blank(1000, 500), $motif, ['cx' => 0.5, 'cy' => 0.5, 'width' => 0.5, 'height' => 0.9]);

        // 400 x 100 fits into the box of 500 x 450 as 500 x 125: limited by the width, centered.
        $this->assertSame(0, imagecolorat($print, 251, 250) >> 24);
        $this->assertSame(0, imagecolorat($print, 748, 250) >> 24);
        $this->assertSame(127, imagecolorat($print, 245, 250) >> 24);
        $this->assertSame(127, imagecolorat($print, 500, 180) >> 24);
        $this->assertSame(0, imagecolorat($print, 500, 190) >> 24);
    }

    public function test_command_line_renders_and_reports(): void
    {
        $bin = escapeshellarg(self::ROOT.'/bin/mockup');
        $php = escapeshellarg(PHP_BINARY);
        $target = sys_get_temp_dir().'/pod-mockup-cli-'.bin2hex(random_bytes(4)).'.jpg';

        exec("{$php} {$bin} info ".escapeshellarg(self::ROOT.'/templates/tasse'), $lines, $code);
        $info = json_decode(implode("\n", $lines), true);
        $this->assertSame(0, $code);
        $this->assertSame('scene', $info['type']);
        $this->assertSame([2700, 1050], $info['print']);

        exec("{$php} {$bin} render ".escapeshellarg(self::ROOT.'/templates/fruehstuecksbrett').' '
            .escapeshellarg(self::ROOT.'/examples/motive/altes-land.png').' '.escapeshellarg($target).' --motif', $lines, $code);
        $this->assertSame(0, $code);
        $this->assertSame([1024, 1024], array_slice(getimagesize($target), 0, 2));
        unlink($target);

        exec("{$php} {$bin} render missing.json nothing.png out.jpg 2>&1", $error, $code);
        $this->assertSame(1, $code);
        $this->assertStringContainsString('Error:', implode("\n", $error));
    }

    /**
     * Returns the share of pixels whose green channel differs by more than 24 between two images of the same size.
     *
     * Every second pixel in each direction is compared.
     *
     * @param \GdImage $a First image.
     * @param \GdImage $b Second image.
     *
     * @return float Share in the range [0, 1].
     */
    private function changedShare(\GdImage $a, \GdImage $b): float
    {
        $changed = 0;
        for ($y = 0; $y < imagesy($a); $y += 2) {
            for ($x = 0; $x < imagesx($a); $x += 2) {
                if (abs((imagecolorat($a, $x, $y) >> 8 & 0xFF) - (imagecolorat($b, $x, $y) >> 8 & 0xFF)) > 24) {
                    $changed++;
                }
            }
        }

        return $changed * 4 / (imagesx($a) * imagesy($a));
    }

    /**
     * Scales a print size down to a long side of 400 pixels.
     *
     * @param array{0: int, 1: int} $size Width and height in pixels.
     *
     * @return array{0: int, 1: int}
     */
    private function small(array $size): array
    {
        $scale = 400 / max($size);

        return [max(1, (int) round($size[0] * $scale)), max(1, (int) round($size[1] * $scale))];
    }
}
