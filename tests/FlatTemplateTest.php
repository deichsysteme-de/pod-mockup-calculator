<?php

namespace Deichsysteme\MockupCalculator\Tests;

use PHPUnit\Framework\TestCase;
use Deichsysteme\MockupCalculator\FlatTemplate;
use Deichsysteme\MockupCalculator\Image;
use Deichsysteme\MockupCalculator\Look;
use Deichsysteme\MockupCalculator\PrintFile;

/**
 * Tests flat templates: print area, looks, masks, perspective and loading from a directory.
 */
final class FlatTemplateTest extends TestCase
{
    /**
     * Creates a single-color photo, so that every look can be verified by calculation.
     *
     * @param int $rgb  Fill color as 0xRRGGBB.
     * @param int $size Width and height in pixels.
     *
     * @return \GdImage
     */
    private function photo(int $rgb, int $size = 100): \GdImage
    {
        $img = imagecreatetruecolor($size, $size);
        imagefill($img, 0, 0, $rgb);

        return $img;
    }

    /**
     * Creates a template on a 100 x 100 photo with a print area of 60 x 40 pixels at (20, 30).
     *
     * @param Look                                 $look    Look of the template.
     * @param null|\GdImage                        $mask    Optional mask.
     * @param null|list<array{0: float, 1: float}> $corners Corners that replace the default print area.
     *
     * @return FlatTemplate
     */
    private function template(Look $look, ?\GdImage $mask = null, ?array $corners = null): FlatTemplate
    {
        return new FlatTemplate(
            $this->photo(0xC8B08C),
            $corners ?? FlatTemplate::rect(['left' => 20, 'top' => 30, 'width' => 60, 'height' => 40]),
            [600, 400],
            $look,
            $mask,
        );
    }

    public function test_print_lands_only_inside_the_area(): void
    {
        $out = $this->template(new Look('opaque', strength: 1.0))->render(PrintFile::blank(60, 40, '#ff0000'));

        $this->assertSame(0xFF0000, imagecolorat($out, 20, 30));
        $this->assertSame(0xFF0000, imagecolorat($out, 79, 69));
        $this->assertSame(0xC8B08C, imagecolorat($out, 19, 30));
        $this->assertSame(0xC8B08C, imagecolorat($out, 80, 69));
        $this->assertSame(0xC8B08C, imagecolorat($out, 50, 29));
    }

    public function test_transparent_parts_of_the_print_leave_the_photo_alone(): void
    {
        $print = Image::transparent(60, 40);
        imagefilledrectangle($print, 0, 0, 29, 39, 0x000000);
        $out = $this->template(new Look('opaque', strength: 1.0))->render($print);

        $this->assertSame(0x000000, imagecolorat($out, 25, 50));
        $this->assertSame(0xC8B08C, imagecolorat($out, 70, 50));
    }

    public function test_engraving_burns_dark_parts_brown_and_ignores_white(): void
    {
        $print = PrintFile::blank(60, 40, '#ffffff');
        imagefilledrectangle($print, 0, 0, 29, 39, 0x000000);
        $out = $this->template(new Look('burn', factors: [0.5, 0.4, 0.25]))->render($print);

        // Black means full depth: every channel is multiplied by its factor.
        $this->assertSame((100 << 16) | (70 << 8) | 35, imagecolorat($out, 25, 50));
        // White engraves nothing.
        $this->assertSame(0xC8B08C, imagecolorat($out, 70, 50));
    }

    public function test_engraving_on_slate_lightens_towards_the_given_colour(): void
    {
        $template = new FlatTemplate(
            $this->photo(0x202020), FlatTemplate::rect(['left' => 0, 'top' => 0, 'width' => 100, 'height' => 100]), [100, 100],
            new Look('lighten', color: [200, 200, 200], strength: 0.5),
        );
        $out = $template->render(PrintFile::blank(100, 100, '#000000'));

        // Halfway from 32 to 200.
        $this->assertSame(0x747474, imagecolorat($out, 50, 50));
    }

    public function test_multiply_keeps_the_grain_of_the_photo(): void
    {
        $out = $this->template(new Look('multiply'))->render(PrintFile::blank(60, 40, '#804020'));

        $this->assertSame((100 << 16) | (44 << 8) | 18, imagecolorat($out, 50, 50));
    }

    public function test_mask_stops_the_print_at_the_edge_of_the_product(): void
    {
        // Mask: only the left half is product (white, opaque). The right half is transparent.
        $mask = Image::transparent(100, 100);
        imagefilledrectangle($mask, 0, 0, 49, 99, 0xFFFFFF);
        $out = $this->template(new Look('opaque', strength: 1.0), $mask)->render(PrintFile::blank(60, 40, '#0000ff'));

        $this->assertSame(0x0000FF, imagecolorat($out, 40, 50));
        $this->assertSame(0xC8B08C, imagecolorat($out, 60, 50));
    }

    public function test_black_and_white_masks_work_like_transparent_ones(): void
    {
        $mask = imagecreatetruecolor(100, 100);
        imagefilledrectangle($mask, 0, 0, 49, 99, 0xFFFFFF);
        $out = $this->template(new Look('opaque', strength: 1.0), $mask)->render(PrintFile::blank(60, 40, '#0000ff'));

        $this->assertSame(0x0000FF, imagecolorat($out, 40, 50));
        $this->assertSame(0xC8B08C, imagecolorat($out, 60, 50));
    }

    public function test_four_corners_put_the_print_into_perspective(): void
    {
        // Trapezoid, narrow at the top and wide at the bottom, like a board seen at an angle from the front.
        $corners = [[40.0, 20.0], [60.0, 20.0], [90.0, 80.0], [10.0, 80.0]];
        // Print file: left half red, right half blue.
        $print = PrintFile::blank(200, 200, '#ff0000');
        imagefilledrectangle($print, 100, 0, 199, 199, 0x0000FF);
        $out = $this->template(new Look('opaque', strength: 1.0), null, $corners)->render($print);

        // The center line stays in the center, at the top and at the bottom.
        $this->assertSame(0xFF0000, imagecolorat($out, 45, 22));
        $this->assertSame(0x0000FF, imagecolorat($out, 55, 22));
        $this->assertSame(0xFF0000, imagecolorat($out, 20, 78));
        $this->assertSame(0x0000FF, imagecolorat($out, 80, 78));
        // Next to the trapezoid the photo is unchanged.
        $this->assertSame(0xC8B08C, imagecolorat($out, 20, 22));
        $this->assertSame(0xC8B08C, imagecolorat($out, 5, 78));
    }

    public function test_a_large_print_file_is_averaged_down_instead_of_picked_apart(): void
    {
        // A fine checkerboard in the print file, much finer than the photo resolves, must become an even gray.
        $print = imagecreatetruecolor(1200, 800);
        for ($y = 0; $y < 800; $y += 4) {
            for ($x = 0; $x < 1200; $x += 4) {
                imagefilledrectangle($print, $x, $y, $x + 3, $y + 3, (intdiv($x, 4) + intdiv($y, 4)) % 2 ? 0xFFFFFF : 0x000000);
            }
        }
        $out = $this->template(new Look('opaque', strength: 1.0))->render($print);

        foreach ([[30, 40], [50, 50], [70, 60]] as [$x, $y]) {
            $grey = imagecolorat($out, $x, $y) & 0xFF;
            $this->assertEqualsWithDelta(127, $grey, 25, "Pixel {$x}/{$y} flickers");
        }
    }

    public function test_loads_from_a_folder_with_area_or_corners(): void
    {
        $dir = sys_get_temp_dir().'/pod-mockup-flat-'.bin2hex(random_bytes(4));
        mkdir($dir);
        Image::save($this->photo(0xC8B08C), "{$dir}/photo.jpg");
        file_put_contents("{$dir}/template.json", json_encode([
            'type' => 'flat', 'name' => 'Sample', 'photo' => 'photo.jpg',
            'area' => ['left' => 10, 'top' => 10, 'width' => 80, 'height' => 40],
            'look' => ['mode' => 'burn', 'factors' => [0.5, 0.4, 0.3]],
        ]));

        $template = FlatTemplate::load($dir);

        $this->assertSame('Sample', $template->name());
        $this->assertSame([320, 160], $template->printSize());
        $this->assertSame('burn', $template->look()->mode);
        $this->assertSame([[10.0, 10.0], [90.0, 10.0], [90.0, 50.0], [10.0, 50.0]], $template->corners);

        array_map('unlink', glob("{$dir}/*"));
        rmdir($dir);
    }
}
