<?php

namespace Deichsysteme\MockupCalculator\Tests;

use PHPUnit\Framework\TestCase;
use Deichsysteme\MockupCalculator\Calibration\Capture;
use Deichsysteme\MockupCalculator\Calibration\Decoder;
use Deichsysteme\MockupCalculator\Calibration\GrayCode;
use Deichsysteme\MockupCalculator\Calibration\Source;
use Deichsysteme\MockupCalculator\PrintFile;

/**
 * Tests calibration end to end on a synthetic scene.
 *
 * The scene is a shaded cylinder (like a mug) in front of a gray background. The source "photographs" every test
 * pattern on the cylinder. Because the true mapping is known, the tests can check whether decoding recovers it.
 */
final class CalibrationTest extends TestCase
{
    private const SIZE = 300;

    /**
     * Returns the true position in the print file for a pixel of the synthetic scene.
     *
     * @param int $x Horizontal pixel position.
     * @param int $y Vertical pixel position.
     *
     * @return null|array{0: float, 1: float, 2: float} u and v (0 to 1) and the light at that pixel (0.6 to 1), or
     *                                                  null next to the product.
     */
    public static function truth(int $x, int $y): ?array
    {
        if ($x < 60 || $x >= 240 || $y < 50 || $y >= 250) {
            return null;
        }
        $across = 2 * ($x + 0.5 - 60) / 180 - 1;

        return [
            // The camera sees 60 percent of the unrolled print area. The curvature compresses it toward the rim.
            0.2 + 0.6 * (0.5 + asin($across) / M_PI),
            ($y + 0.5 - 50) / 200,
            // Light from the front: darker toward the rim.
            0.6 + 0.4 * sqrt(max(0.0, 1 - $across * $across)),
        ];
    }

    /**
     * Creates a source that renders test patterns onto the synthetic cylinder.
     *
     * @return Source
     */
    private function source(): Source
    {
        return new class implements Source
        {
            public function render(string $png, string $name): array
            {
                $pattern = imagecreatefromstring($png);
                $pw = imagesx($pattern);
                $ph = imagesy($pattern);
                $shot = imagecreatetruecolor(300, 300);
                imagefill($shot, 0, 0, 0x808080);
                for ($y = 0; $y < 300; $y++) {
                    for ($x = 0; $x < 300; $x++) {
                        $at = CalibrationTest::truth($x, $y);
                        if (! $at) {
                            continue;
                        }
                        [$u, $v, $light] = $at;
                        $p = imagecolorat($pattern, min($pw - 1, (int) ($u * $pw)), min($ph - 1, (int) ($v * $ph)));
                        if ((($p >> 24) & 0x7F) > 100) {
                            // Blank product: white material in the same light.
                            $p = 0xFFFFFF;
                        }
                        imagesetpixel($shot, $x, $y,
                            ((int) ((($p >> 16) & 0xFF) * $light) << 16) | ((int) ((($p >> 8) & 0xFF) * $light) << 8) | (int) (($p & 0xFF) * $light));
                    }
                }
                ob_start();
                imagepng($shot);

                return ['cylinder' => (string) ob_get_clean()];
            }
        };
    }

    public function test_gray_code_round_trips_and_neighbours_differ_in_one_bit(): void
    {
        for ($n = 0; $n < GrayCode::STEPS; $n++) {
            $this->assertSame($n, GrayCode::decode(GrayCode::encode($n)));
            if ($n > 0) {
                $diff = GrayCode::encode($n) ^ GrayCode::encode($n - 1);
                $this->assertSame(0, $diff & ($diff - 1), "Step {$n} differs from its neighbor in more than one bit");
            }
        }
    }

    public function test_patterns_are_written_in_the_size_asked_for(): void
    {
        $dir = sys_get_temp_dir().'/pod-mockup-patterns-'.bin2hex(random_bytes(4));
        $files = GrayCode::write($dir, 270, 105);

        $this->assertCount(9, $files);
        foreach ($files as $file) {
            $this->assertSame([270, 105], array_slice(getimagesize($file), 0, 2));
        }
        // Six stripe images with three color channels each provide 18 bits for the 2 x 8 bits needed.
        $this->assertCount(16, GrayCode::bitPlan());

        array_map('unlink', $files);
        rmdir($dir);
    }

    public function test_decoding_the_shots_finds_the_true_mapping(): void
    {
        $dir = sys_get_temp_dir().'/pod-mockup-calibration-'.bin2hex(random_bytes(4));
        $keys = Capture::run($this->source(), 512, 512, $dir);
        $this->assertSame(['cylinder'], $keys);

        $scene = Decoder::decode("{$dir}/cylinder", self::SIZE, ['name' => 'Cylinder', 'print' => [2000, 2000]]);

        $this->assertSame(self::SIZE, $scene->width());
        $this->assertNotNull($scene->blank);
        // Exactly the product is printed (a few pixels may be missing at the soft edge).
        $this->assertEqualsWithDelta(180 * 200, count($scene->index), 180 * 200 * 0.03);

        $worst = 0.0;
        $checked = 0;
        foreach ($scene->index as $k => $i) {
            $x = $i % self::SIZE;
            $y = intdiv($i, self::SIZE);
            // At the outermost rim the curvature compresses the area so much that one step spans several pixels.
            if ($x < 80 || $x >= 220 || $y < 60 || $y >= 240) {
                continue;
            }
            [$u, $v] = self::truth($x, $y);
            $worst = max($worst, abs($scene->u[$k] / 65536 - $u), abs($scene->v[$k] / 65536 - $v));
            $checked++;
        }
        $this->assertGreaterThan(20000, $checked);
        // Eight bits per axis resolve 1/256. With smoothing, the error may reach two steps.
        $this->assertLessThan(2 / 256, $worst);

        // The rendered result: the print file is red on the left and blue on the right. The boundary is at
        // u = 0.5, which is the center of the image.
        $print = PrintFile::blank(400, 400, '#ff0000');
        imagefilledrectangle($print, 200, 0, 399, 399, 0x0000FF);
        $out = $scene->render($print);
        $left = imagecolorat($out, 120, 150);
        $right = imagecolorat($out, 180, 150);
        $this->assertGreaterThan(140, ($left >> 16) & 0xFF);
        $this->assertLessThan(10, $left & 0xFF);
        $this->assertGreaterThan(140, $right & 0xFF);
        $this->assertLessThan(10, ($right >> 16) & 0xFF);
        // The background next to the product stays unchanged.
        $this->assertSame(0x808080, imagecolorat($out, 20, 150) & 0xFFFFFF);
        // The light of the scene is preserved: brighter in the center than at the rim.
        $this->assertGreaterThan((imagecolorat($out, 65, 150) >> 16) & 0xFF, ($left >> 16) & 0xFF);

        foreach (glob("{$dir}/cylinder/*") as $file) {
            unlink($file);
        }
        rmdir("{$dir}/cylinder");
        rmdir($dir);
    }

    public function test_shots_may_be_jpeg(): void
    {
        $dir = sys_get_temp_dir().'/pod-mockup-jpg-'.bin2hex(random_bytes(4));
        mkdir($dir);
        foreach (GrayCode::NAMES as $name) {
            $shots = $this->source()->render(GrayCode::png($name, 512, 512), $name);
            imagejpeg(imagecreatefromstring($shots['cylinder']), "{$dir}/{$name}.jpg", 92);
        }

        $scene = Decoder::decode($dir, self::SIZE);

        $this->assertNull($scene->blank);
        $this->assertEqualsWithDelta(180 * 200, count($scene->index), 180 * 200 * 0.03);

        array_map('unlink', glob("{$dir}/*"));
        rmdir($dir);
    }
}
