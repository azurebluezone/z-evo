<?php

namespace Tests\Unit;

use App\Services\ImageMetadataService;
use Tests\TestCase;

/**
 * Attachment text must come from the image, not from the file name.
 */
class ImageMetadataDeriveTest extends TestCase
{
    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }

        parent::tearDown();
    }

    public function test_derive_reads_gd_basics_and_never_uses_the_file_name(): void
    {
        $path = $this->jpeg(60, 30, [200, 30, 30]);

        $meta = ImageMetadataService::derive($path);

        $this->assertStringContainsString('Landscape', $meta['title']);
        $this->assertStringContainsString('JPEG', $meta['title']);
        $this->assertStringNotContainsString('Red Sample Photo', $meta['title']);
        $this->assertStringContainsString('60 by 30', $meta['alt_text']);
        $this->assertStringNotContainsString('Red Sample Photo', $meta['alt_text']);
        $this->assertNotSame($meta['title'], $meta['alt_text']);
        $this->assertNotSame($meta['caption'], $meta['description']);
        $this->assertStringContainsString('60 by 30', $meta['description']);
    }

    public function test_derive_reads_iptc_title_and_caption_before_gd_fallbacks(): void
    {
        if (! function_exists('iptcembed') || ! function_exists('iptcparse')) {
            $this->markTestSkipped('IPTC support is not available.');
        }

        $path = $this->jpeg(40, 40, [20, 90, 160]);

        $iptc = '';
        $add = static function (int $tag, string $value) use (&$iptc): void {
            $iptc .= "\x1c\x02".chr($tag).pack('n', strlen($value)).$value;
        };
        $add(5, 'Sunset over the river');
        $add(105, 'Golden hour');
        $add(120, 'A calm river at sunset with warm light');

        $embedded = @iptcembed($iptc, $path);

        if ($embedded === false) {
            $this->markTestSkipped('The IPTC block could not be embedded.');
        }

        file_put_contents($path, $embedded);

        $meta = ImageMetadataService::derive($path);

        $this->assertSame('Sunset over the river', $meta['title']);
        $this->assertSame('A calm river at sunset with warm light', $meta['caption']);
        $this->assertStringContainsString('40 by 40', $meta['description']);
    }

    public function test_derive_reports_the_removal_logo_metadata(): void
    {
        $path = base_path('work/removal/logo.png');

        $this->assertFileExists($path);

        $meta = ImageMetadataService::derive($path);

        $this->assertSame('Blue Landscape PNG image', $meta['title']);
        $this->assertSame('Landscape PNG image, 800 by 169 pixels, mostly Blue', $meta['alt_text']);
        $this->assertSame('Blue Landscape PNG image (800 by 169 pixels)', $meta['caption']);
        $this->assertSame('Landscape PNG image. 800 by 169 pixels. dominant colour Blue (#C8D7E8).', $meta['description']);

        $this->assertStringNotContainsString('logo', strtolower($meta['title']));
        $this->assertNotSame($meta['title'], $meta['alt_text']);
        $this->assertNotSame($meta['caption'], $meta['description']);
    }

    private function jpeg(int $width, int $height, array $rgb): string
    {
        $path = tempnam(sys_get_temp_dir(), 'imgmeta').'.jpg';
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, imagecolorallocate($image, $rgb[0], $rgb[1], $rgb[2]));
        imagejpeg($image, $path, 90);
        imagedestroy($image);
        $this->files[] = $path;

        return $path;
    }
}
