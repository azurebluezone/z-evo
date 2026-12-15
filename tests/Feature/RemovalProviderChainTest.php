<?php

namespace Tests\Feature;

use App\Models\RemovalAttemptLog;
use App\Models\RemovalProvider;
use App\Models\User;
use App\Services\BackgroundRemovalService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RemovalProviderChainTest extends TestCase
{
    use DatabaseTransactions;

    private string $dir = '';

    protected function setUp(): void
    {
        parent::setUp();

        if (! extension_loaded('gd')) {
            $this->markTestSkipped('GD is not loaded.');
        }

        $this->dir = sys_get_temp_dir().'/removal-chain-'.bin2hex(random_bytes(6));

        if (! is_dir($this->dir)) {
            mkdir($this->dir, 0777, true);
        }

        // Start each test from an empty chain. DatabaseTransactions rolls these
        // deletes back, so real rows seeded for the admin page are untouched.
        RemovalAttemptLog::query()->delete();
        RemovalProvider::query()->delete();
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir.'/*') ?: [] as $file) {
            @unlink($file);
        }

        @rmdir($this->dir);

        parent::tearDown();
    }

    private function admin(): User
    {
        return User::query()->whereHas('roles', fn ($q) => $q->where('name', 'Admin'))->firstOrFail();
    }

    private function provider(array $overrides = []): RemovalProvider
    {
        return RemovalProvider::query()->create(array_merge([
            'name' => 'Row',
            'base_url' => 'https://row.test',
            'provider_type' => 'generic',
            'api_key' => 'test-key-0000',
            'header_name' => 'x-api-key',
            'enabled' => true,
            'sort_order' => 10,
            'timeout_seconds' => 20,
        ], $overrides));
    }

    /** White card with a red square: local PHP clears this above 60%. */
    private function localSuccessImage(string $name): string
    {
        $path = $this->dir.'/'.$name;
        $image = imagecreatetruecolor(160, 160);
        imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
        imagefilledrectangle($image, 55, 55, 105, 105, imagecolorallocate($image, 200, 30, 30));
        imagepng($image, $path);
        imagedestroy($image);

        return $path;
    }

    /** Busy checkerboard: local PHP stays below the 60% rule. */
    private function localWeakImage(string $name): string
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

    public function test_local_success_never_calls_a_provider_row(): void
    {
        $this->provider(['name' => 'Should Not Run', 'base_url' => 'https://never.test']);
        Http::fake(['https://never.test/*' => Http::response($this->transparentPng(), 200)]);

        $source = $this->localSuccessImage('local.png');
        $target = $this->dir.'/local-result.png';

        $result = (new BackgroundRemovalService)->process($source, $target);

        $this->assertNotNull($result);
        $this->assertSame('php', $result['route']);
        $this->assertFileExists($target);
        Http::assertNothingSent();

        $logs = RemovalAttemptLog::query()->orderBy('id')->get();
        $this->assertCount(1, $logs);
        $this->assertSame('Local PHP', $logs[0]->provider_name);
        $this->assertTrue($logs[0]->succeeded());
    }

    public function test_rows_are_tried_in_sort_order_and_the_first_success_stops_the_chain(): void
    {
        $this->provider(['name' => 'Bad Row', 'base_url' => 'https://bad.test', 'sort_order' => 10, 'api_key' => 'bad-key-1111']);
        $this->provider(['name' => 'Good Row', 'base_url' => 'https://good.test', 'sort_order' => 20, 'api_key' => 'good-key-2222']);
        $this->provider(['name' => 'Never Row', 'base_url' => 'https://never.test', 'sort_order' => 30, 'api_key' => 'never-key-3333']);

        $png = $this->transparentPng();

        Http::fake([
            'https://bad.test/*' => Http::response('refused', 500),
            'https://good.test/*' => Http::response($png, 200, ['Content-Type' => 'image/png']),
            'https://never.test/*' => Http::response($png, 200, ['Content-Type' => 'image/png']),
        ]);

        $source = $this->localWeakImage('weak.png');
        $target = $this->dir.'/weak-result.png';

        $result = (new BackgroundRemovalService)->process($source, $target);

        $this->assertNotNull($result);
        $this->assertSame('provider:Good Row', $result['route']);
        $this->assertFileExists($target);
        $this->assertFileExists($source);

        Http::assertSentCount(2);
        Http::assertNotSent(fn ($request): bool => str_contains($request->url(), 'never.test'));

        $logs = RemovalAttemptLog::query()->orderBy('id')->get();
        $this->assertCount(3, $logs);
        $this->assertSame(['Local PHP', 'Bad Row', 'Good Row'], $logs->pluck('provider_name')->all());
        $this->assertSame(
            [RemovalAttemptLog::FAILED, RemovalAttemptLog::FAILED, RemovalAttemptLog::SUCCESS],
            $logs->pluck('outcome')->all()
        );
        $this->assertSame(500, $logs[1]->http_status);
        $this->assertNotNull($logs[1]->reason);

        $everything = json_encode($logs->toArray());
        $this->assertStringNotContainsString('bad-key-1111', $everything);
        $this->assertStringNotContainsString('good-key-2222', $everything);
        $this->assertStringNotContainsString('never-key-3333', $everything);
    }

    public function test_every_row_failing_keeps_the_original_and_marks_the_attempts_failed(): void
    {
        $this->provider(['name' => 'Refused', 'base_url' => 'https://bad.test', 'sort_order' => 10]);
        $this->provider(['name' => 'Not An Image', 'base_url' => 'https://text.test', 'sort_order' => 20]);

        Http::fake([
            'https://bad.test/*' => Http::response('refused', 500),
            'https://text.test/*' => Http::response('this is not an image', 200, ['Content-Type' => 'text/plain']),
        ]);

        $source = $this->localWeakImage('all-fail.png');
        $target = $this->dir.'/all-fail-result.png';

        $result = (new BackgroundRemovalService)->process($source, $target);

        $this->assertNull($result, 'All rows failed, so the chain must not claim success.');
        $this->assertFileDoesNotExist($target, 'No half-cleaned result may be left behind.');
        $this->assertFileExists($source, 'The authentic original must stay.');

        $logs = RemovalAttemptLog::query()->orderBy('id')->get();
        $this->assertCount(3, $logs);
        $this->assertSame(['failed', 'failed', 'failed'], $logs->pluck('outcome')->all());
        $this->assertNotNull($logs[1]->reason);
        $this->assertNotNull($logs[2]->reason);
    }

    public function test_disabled_rows_are_skipped_entirely(): void
    {
        $this->provider(['name' => 'Disabled', 'base_url' => 'https://disabled.test', 'enabled' => false]);

        Http::fake(['https://disabled.test/*' => Http::response('ok', 200)]);

        $source = $this->localWeakImage('disabled.png');
        $target = $this->dir.'/disabled-result.png';

        $result = (new BackgroundRemovalService)->process($source, $target);

        $this->assertNull($result);
        Http::assertNothingSent();
        $this->assertSame(['Local PHP'], RemovalAttemptLog::query()->pluck('provider_name')->all());
    }

    public function test_per_row_test_reports_plain_success_or_failure_and_logs_it(): void
    {
        $good = $this->provider(['name' => 'Poof Test', 'base_url' => 'https://good.test']);
        $bad = $this->provider(['name' => 'Bad Test', 'base_url' => 'https://bad.test', 'sort_order' => 20]);

        Http::fake([
            'https://good.test/*' => Http::response($this->transparentPng(), 200, ['Content-Type' => 'image/png']),
            'https://bad.test/*' => Http::response('unauthorized', 401),
        ]);

        $this->actingAs($this->admin())
            ->post(route('admin.removal-settings.test', $good))
            ->assertRedirect(route('admin.removal-settings.index'))
            ->assertSessionHas('removal_test', fn (array $result): bool => $result['ok'] === true
                && str_starts_with($result['message'], 'Success: Poof Test'));

        $this->actingAs($this->admin())
            ->post(route('admin.removal-settings.test', $bad))
            ->assertRedirect(route('admin.removal-settings.index'))
            ->assertSessionHas('removal_test', fn (array $result): bool => $result['ok'] === false
                && $result['message'] === 'Failed: API key was rejected (HTTP 401).');

        $logs = RemovalAttemptLog::query()->orderBy('id')->get();
        $this->assertCount(2, $logs);
        $this->assertSame('Poof Test', $logs[0]->provider_name);
        $this->assertTrue($logs[0]->succeeded());
        $this->assertSame('Bad Test', $logs[1]->provider_name);
        $this->assertFalse($logs[1]->succeeded());
        $this->assertSame(401, $logs[1]->http_status);
    }
}
