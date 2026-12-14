<?php

namespace Deichsysteme\MockupCalculator\Tests;

use PHPUnit\Framework\TestCase;
use Deichsysteme\MockupCalculator\Image;
use Deichsysteme\MockupCalculator\Mockup;
use Deichsysteme\MockupCalculator\PrintFile;
use Deichsysteme\MockupCalculator\Scene;

/**
 * Tests scenes: rendering through the UV map, the blank photo, persistence and the motif box.
 */
final class SceneTest extends TestCase
{
    /**
     * Creates the smallest useful scene.
     *
     * It has 10 x 10 pixels, of which the central 6 x 6 are printed and show the print file one to one.
     *
     * @param int                  $base  Color of the printed area in the base image, as 0xRRGGBB.
     * @param null|int             $blank Color of the same area in the blank photo. Null creates no blank photo.
     * @param array<string, mixed> $meta  Additional metadata.
     *
     * @return Scene
     */
    private function scene(int $base = 0xC0C0C0, ?int $blank = null, array $meta = []): Scene
    {
        $image = imagecreatetruecolor(10, 10);
        imagefill($image, 0, 0, 0x336699);
        imagefilledrectangle($image, 2, 2, 7, 7, $base);
        $empty = null;
        if ($blank !== null) {
            $empty = imagecreatetruecolor(10, 10);
            imagefill($empty, 0, 0, 0x336699);
            imagefilledrectangle($empty, 2, 2, 7, 7, $blank);
        }
        $index = $u = $v = $alpha = [];
        for ($y = 2; $y <= 7; $y++) {
            for ($x = 2; $x <= 7; $x++) {
                $index[] = $y * 10 + $x;
                $u[] = (int) (($x - 2 + 0.5) / 6 * 65536);
                $v[] = (int) (($y - 2 + 0.5) / 6 * 65536);
                $alpha[] = 255;
            }
        }

        return new Scene($image, $index, $u, $v, $alpha, ['print' => [6, 6]] + $meta, $empty);
    }

    public function test_print_is_multiplied_with_the_white_printed_photo(): void
    {
        $print = PrintFile::blank(6, 6, '#ffffff');
        imagesetpixel($print, 0, 0, 0xFF0000);
        imagesetpixel($print, 5, 5, 0x000000);
        $out = $this->scene()->render($print);

        // Red on a light gray surface: red is kept (192 * 255 / 255), green and blue vanish.
        $this->assertSame(0xC00000, imagecolorat($out, 2, 2));
        $this->assertSame(0x000000, imagecolorat($out, 7, 7));
        // White prints nothing: the photo is kept, with light and shadow.
        $this->assertSame(0xC0C0C0, imagecolorat($out, 4, 4));
        // Nothing outside the map is ever changed.
        $this->assertSame(0x336699, imagecolorat($out, 0, 0));
    }

    public function test_transparent_print_shows_the_blank_product(): void
    {
        // Dark shirt: almost black when unprinted, light where printed in white.
        $scene = $this->scene(0xE0E0E0, 0x202020);
        $print = Image::transparent(6, 6);
        imagesetpixel($print, 0, 0, 0xFFFFFF);
        $out = $scene->render($print);

        $this->assertSame(0xE0E0E0, imagecolorat($out, 2, 2), 'white print is bright on dark fabric');
        $this->assertSame(0x202020, imagecolorat($out, 5, 5), 'the fabric is kept where nothing is printed');
    }

    public function test_engraving_works_on_the_blank_material(): void
    {
        $scene = $this->scene(0xFFFFFF, 0xC8B08C, ['look' => ['mode' => 'burn', 'factors' => [0.5, 0.4, 0.25]]]);
        $out = $scene->render(PrintFile::blank(6, 6, '#000000'));

        $this->assertSame((100 << 16) | (70 << 8) | 35, imagecolorat($out, 4, 4));
    }

    public function test_a_scene_survives_saving_and_loading(): void
    {
        $dir = sys_get_temp_dir().'/pod-mockup-scene-'.bin2hex(random_bytes(4));
        $scene = $this->scene(0xC0C0C0, 0x404040, ['name' => 'Sample', 'look' => ['mode' => 'multiply']]);
        $scene->save($dir);

        $loaded = Mockup::load($dir);

        $this->assertInstanceOf(Scene::class, $loaded);
        $this->assertSame('Sample', $loaded->name());
        $this->assertSame($scene->index, $loaded->index);
        $this->assertSame($scene->u, $loaded->u);
        $this->assertSame($scene->v, $loaded->v);
        $this->assertSame($scene->alpha, $loaded->alpha);
        $this->assertNotNull($loaded->blank);
        $this->assertSame([6, 6], $loaded->printSize());
        $this->assertSame('scene', json_decode(file_get_contents("{$dir}/template.json"), true)['type']);

        array_map('unlink', glob("{$dir}/*"));
        rmdir($dir);
    }

    public function test_older_scenes_with_scene_json_still_load(): void
    {
        $dir = sys_get_temp_dir().'/pod-mockup-legacy-'.bin2hex(random_bytes(4));
        $this->scene()->save($dir);
        rename("{$dir}/template.json", "{$dir}/scene.json");
        file_put_contents("{$dir}/scene.json", json_encode(['pixels' => 36, 'product' => 'mug', 'print' => [2700, 1050]]));

        $loaded = Mockup::load($dir);

        $this->assertInstanceOf(Scene::class, $loaded);
        $this->assertSame([2700, 1050], $loaded->printSize());

        array_map('unlink', glob("{$dir}/*"));
        rmdir($dir);
    }

    public function test_motif_goes_where_the_camera_sees_the_print_area(): void
    {
        // A map that shows only the top right quarter of the print file.
        $index = $u = $v = $alpha = [];
        for ($k = 0; $k < 100; $k++) {
            $index[] = $k;
            $u[] = (int) ((0.5 + ($k % 10 + 0.5) / 20) * 65536);
            $v[] = (int) ((intdiv($k, 10) + 0.5) / 20 * 65536);
            $alpha[] = 255;
        }
        $scene = new Scene(imagecreatetruecolor(10, 10), $index, $u, $v, $alpha, ['print' => [1000, 1000]]);

        $box = $scene->motifBox();
        $this->assertEqualsWithDelta(0.75, $box['cx'], 0.03);
        $this->assertEqualsWithDelta(0.25, $box['cy'], 0.03);
        $this->assertLessThan(0.5, $box['width']);

        // A value in template.json takes precedence.
        $this->assertSame(['cx' => 0.5, 'cy' => 0.5, 'width' => 0.3, 'height' => 0.3],
            $scene->withMeta(['motif' => ['cx' => 0.5, 'cy' => 0.5, 'width' => 0.3, 'height' => 0.3]])->motifBox());
    }

    public function test_the_print_file_is_read_no_larger_than_the_photo_can_show(): void
    {
        $scene = $this->scene()->withMeta(['print' => [6000, 6000]]);
        [$w, $h] = $scene->samplingSize();

        // 36 printed pixels: reading a print file of 36 million pixels for them would be wasteful.
        $this->assertLessThan(64, $w);
        $this->assertSame($w, $h);
        // The result is still correct: a single-color print file stays single-colored.
        $out = $scene->render(PrintFile::blank(3000, 3000, '#808080'));
        $this->assertEqualsWithDelta(0x60, imagecolorat($out, 4, 4) & 0xFF, 1);
    }
}
