<?php

namespace Tests\Feature;

use App\Models\RemovalProvider;
use App\Services\BackgroundRemovalService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RemovalCleanupTest extends TestCase
{
    use DatabaseTransactions;

    private string $dir = '';

    protected function setUp(): void
    {
        parent::setUp();

        RemovalProvider::query()->delete();

        $this->dir = sys_get_temp_dir().'/removal-cleanup-'.bin2hex(random_bytes(6));

        if (! is_dir($this->dir)) {
            mkdir($this->dir, 0777, true);
        }
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir.'/*') ?: [] as $file) {
            @unlink($file);
        }

        @rmdir($this->dir);

        parent::tearDown();
    }

    public function test_seed_is_idempotent_disabled_keyless_and_has_no_remove_bg(): void
    {
        $this->seed(\Database\Seeders\RemovalProviderSeeder::class);
        $this->seed(\Database\Seeders\RemovalProviderSeeder::class);

        $rows = RemovalProvider::query()->orderBy('sort_order')->get();

        $this->assertCount(4, $rows);
        $this->assertSame(['Poof', 'PicWish', 'Clipdrop', 'AI Engine'], $rows->pluck('name')->all());
        $this->assertSame([
            'https://api.poof.bg',
            'https://techhk.aoscdn.com',
            'https://clipdrop-api.co',
            'https://background-removal-ai.p.rapidapi.com',
        ], $rows->pluck('base_url')->all());
        $this->assertSame(['poof', 'picwish', 'clipdrop', 'ai_engine'], $rows->pluck('provider_type')->all());
        $this->assertSame('x-rapidapi-key', $rows->firstWhere('name', 'AI Engine')->header_name);

        foreach ($rows as $row) {
            $this->assertFalse($row->enabled, $row->name.' must start disabled');
            $this->assertFalse($row->hasKey(), $row->name.' must start without a key');
        }

        $this->assertSame(0, RemovalProvider::query()->where('name', 'like', '%remove.bg%')->count());
    }

    public function test_provider_chain_reads_the_ai_engine_json_image_url(): void
    {
        if (! extension_loaded('gd')) {
            $this->markTestSkipped('GD is not loaded.');
        }

        $provider = RemovalProvider::query()->create([
            'name' => 'AI Engine',
            'base_url' => 'https://background-removal-ai.p.rapidapi.com',
            'provider_type' => 'ai_engine',
            'api_key' => 'rapid-key-9999',
            'header_name' => 'x-rapidapi-key',
            'enabled' => true,
            'sort_order' => 10,
            'timeout_seconds' => 20,
        ]);

        $source = $this->weakImage('weak.png');
        $target = $this->dir.'/result.png';

        Http::fake([
            'https://background-removal-ai.p.rapidapi.com/remove-background' => Http::response([
                'image_url' => 'https://images.ai-engine.net/result.png',
                'width' => 16,
                'height' => 16,
            ], 200),
            'https://images.ai-engine.net/result.png' => Http::response($this->transparentPng(), 200, ['Content-Type' => 'image/png']),
        ]);

        $result = (new BackgroundRemovalService)->process($source, $target);

        $this->assertNotNull($result);
        $this->assertSame('provider:AI Engine', $result['route']);
        $this->assertFileExists($target);

        Http::assertSent(fn ($request): bool => str_contains($request->url(), 'background-removal-ai.p.rapidapi.com')
            && $request->hasHeader('x-rapidapi-host', 'background-removal-ai.p.rapidapi.com')
            && $request->hasHeader('x-rapidapi-key', 'rapid-key-9999'));

        Http::assertSent(fn ($request): bool => $request->url() === 'https://images.ai-engine.net/result.png');
    }

    private function weakImage(string $name): string
    {
        $path = $this->dir.'/'.$name;
        $image = imagecreatetruecolor(160, 160);
        $black = imagecolorallocate($image, 0, 0, 0);
        $white = imagecolorallocate($image, 255, 255, 255);

        for ($y = 0; $y < 160; $y += 20) {
            for ($x = 0; $x < 160; $x += 20) {
                imagefilledrectangle($image, $x, $y, $x + 19, $y + 19, (($x / 20 + $y / 20) % 2 === 0) ? $black : $white);
            }
        }

        imagepng($image, $path);
        imagedestroy($image);

        return $path;
    }

    private function transparentPng(): string
    {
        $image = imagecreatetruecolor(16, 16);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefilledrectangle($image, 0, 0, 15, 15, imagecolorallocatealpha($image, 0, 0, 0, 127));
        imagefilledrectangle($image, 4, 4, 11, 11, imagecolorallocatealpha($image, 200, 30, 30, 0));

        ob_start();
        imagepng($image);
        $bytes = (string) ob_get_clean();
        imagedestroy($image);

        return $bytes;
    }
}
