<?php

namespace Tests\Feature;

use App\Models\AiAction;
use App\Models\Coupon;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class AiApprovalTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\AiPermissionSeeder::class);
    }

    private function admin(): User
    {
        return User::query()->whereHas('roles', fn ($q) => $q->where('name', 'Admin'))->firstOrFail();
    }

    private function pendingAction(string $code): AiAction
    {
        return AiAction::query()->create([
            'action_type' => 'create_coupon',
            'payload_json' => [
                'code' => $code,
                'type' => 'percent',
                'value' => 10,
                'min_amount' => 500,
            ],
            'status' => 'pending',
        ]);
    }

    private function tokenFrom(string $html): string
    {
        preg_match('/name="token" value="([^"]+)"/', $html, $matches);
        $this->assertNotEmpty($matches[1] ?? null, 'The approval page did not render a signed token.');

        return $matches[1];
    }

    public function test_pending_action_requires_token_and_executes_only_once(): void
    {
        $action = $this->pendingAction('P5ONCE');
        $admin = $this->admin();

        $response = $this->actingAs($admin)->post(route('admin.ai.approvals.approve', $action));
        $response->assertOk();
        $token = $this->tokenFrom((string) $response->getContent());

        $this->assertSame('approved', $action->refresh()->status);

        $this->post(route('admin.ai.approvals.execute', $action), ['token' => $token])
            ->assertRedirect(route('admin.ai.approvals.index'))
            ->assertSessionHas('success');

        $action->refresh();
        $this->assertSame('executed', $action->status);
        $this->assertSame('P5ONCE', Coupon::query()->where('code', 'P5ONCE')->value('code'));

        $this->post(route('admin.ai.approvals.execute', $action), ['token' => $token])
            ->assertRedirect(route('admin.ai.approvals.index'))
            ->assertSessionHas('error');

        $this->assertSame(1, Coupon::query()->where('code', 'P5ONCE')->count());
    }

    public function test_expired_token_is_rejected(): void
    {
        $action = $this->pendingAction('P5EXPIRED');
        $admin = $this->admin();

        $response = $this->actingAs($admin)->post(route('admin.ai.approvals.approve', $action));
        $token = $this->tokenFrom((string) $response->getContent());

        $this->travel(31)->minutes();

        $this->post(route('admin.ai.approvals.execute', $action), ['token' => $token])
            ->assertRedirect(route('admin.ai.approvals.index'))
            ->assertSessionHas('error');

        $this->assertSame('approved', $action->refresh()->status);
        $this->assertFalse(Coupon::query()->where('code', 'P5EXPIRED')->exists());

        $this->travelBack();
    }

    public function test_token_is_bound_to_one_action(): void
    {
        $first = $this->pendingAction('P5BOUNDA');
        $second = $this->pendingAction('P5BOUNDB');
        $admin = $this->admin();

        $response = $this->actingAs($admin)->post(route('admin.ai.approvals.approve', $first));
        $token = $this->tokenFrom((string) $response->getContent());

        $this->post(route('admin.ai.approvals.execute', $second), ['token' => $token])
            ->assertRedirect(route('admin.ai.approvals.index'))
            ->assertSessionHas('error');

        $this->assertSame('pending', $second->refresh()->status);
        $this->assertFalse(Coupon::query()->where('code', 'P5BOUNDB')->exists());
    }

    public function test_reject_requires_a_reason_and_closes_the_action(): void
    {
        $action = $this->pendingAction('P5REJECT');
        $admin = $this->admin();

        $this->actingAs($admin)
            ->post(route('admin.ai.approvals.reject', $action), ['reason' => 'no'])
            ->assertSessionHasErrors('reason');

        $this->post(route('admin.ai.approvals.reject', $action), ['reason' => 'Not safe for this campaign.'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $action->refresh();
        $this->assertSame('rejected', $action->status);
        $this->assertSame('Not safe for this campaign.', $action->reject_reason);
    }

    public function test_bulk_approval_is_rejected(): void
    {
        $action = $this->pendingAction('P5BULK');

        $this->actingAs($this->admin())
            ->post(route('admin.ai.approvals.approve', $action), ['ids' => [$action->id]])
            ->assertStatus(422);
    }
}
