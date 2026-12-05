<?php

namespace Tests\Feature;

use App\Models\CourierFraudCheck;
use App\Models\User;
use App\Services\PathaoClient;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Regression: the fraud checker search compared the typed phone to the stored
 * phone byte-for-byte. A lookup stores 01XXXXXXXXX, so searching +8801XXXXXXXXX
 * returned an empty table even though the row existed.
 *
 * The dashboard also carried a long explanatory subtitle, and an empty Pathao
 * base URL printed the HTTP driver's "URI must include a scheme and host" text.
 */
class AdminCourierUiFixTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // The fraud screen probes live couriers; keep the suite offline.
        Http::fake();
    }

    private function admin(): User
    {
        $admin = User::query()->whereHas('roles', fn ($q) => $q->where('name', 'Admin'))->first()
            ?? User::query()->first();

        $this->assertNotNull($admin, 'No admin user exists for the authenticated page test.');

        return $admin;
    }

    public function test_fraud_search_finds_a_number_saved_without_the_country_prefix(): void
    {
        $phone = '017'.substr((string) time(), -8);

        CourierFraudCheck::query()->create([
            'phone' => $phone,
            'provider' => 'manual',
            'success_rate_percent' => 64,
            'risk_label' => 'high_risk',
            'raw_payload' => ['source' => 'test'],
            'checked_at' => now(),
        ]);

        try {
            $response = $this->actingAs($this->admin())
                ->get(route('admin.courier.fraud-checker', ['phone' => '+88'.$phone]));

            $response->assertOk();
            $response->assertSee($phone, false);
            $response->assertSee('High Risk', false);
            $response->assertSee('data-admin-subtitle', false);
            $response->assertSee('data-fraud-busy', false);
        } finally {
            CourierFraudCheck::query()->where('phone', $phone)->delete();
        }
    }

    public function test_courier_dashboard_uses_components_instead_of_the_verbose_subtitle(): void
    {
        $response = $this->actingAs($this->admin())->get(route('admin.courier.dashboard'));

        $response->assertOk();
        $response->assertDontSee('Live courier balance and counters', false);
        $response->assertSee('Courier Dashboard', false);
    }

    public function test_pathao_without_a_base_url_never_builds_a_relative_uri(): void
    {
        // Before the guard this returned "/aladdin/api/v1/issue-token" and the
        // HTTP client rejected it as "URI must include a scheme and host".
        $this->assertSame('', PathaoClient::buildUrl('', 'aladdin/api/v1/issue-token'));
        $this->assertSame(
            'https://api-hermes.pathao.com/aladdin/api/v1/issue-token',
            PathaoClient::buildUrl('https://api-hermes.pathao.com', 'aladdin/api/v1/issue-token')
        );
    }
}
