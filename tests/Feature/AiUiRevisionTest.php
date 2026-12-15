<?php

namespace Tests\Feature;

use App\Models\AiAction;
use App\Models\AiFeature;
use App\Models\AiPersona;
use App\Models\AiProviderSetting;
use App\Models\User;
use App\Services\Ai\AiFeatureGate;
use App\Services\Ai\GatewayAdapter;
use App\Services\Ai\OpenAiCompatibleAdapter;
use App\Services\Ai\ProviderAdapter;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiUiRevisionTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\AiPermissionSeeder::class);
        AiFeatureGate::flush();
    }

    private function admin(): User
    {
        return User::query()->whereHas('roles', fn ($q) => $q->where('name', 'Admin'))->firstOrFail();
    }

    private function persona(string $status = 'published'): AiPersona
    {
        return AiPersona::query()->create([
            'key' => 'ui-revision-guide',
            'name' => 'Storefront Guide',
            'tone' => 'warm',
            'locale' => 'en',
            'brand_rules' => 'Only state what the catalogue proves.',
            'banned_claims' => 'Never promise same-day delivery.',
            'system_prompt' => 'Keep answers short.',
            'status' => $status,
            'version' => 1,
            'published_at' => $status === 'published' ? now() : null,
        ]);
    }

    public function test_every_ai_page_renders_the_shared_stat_grid(): void
    {
        $this->actingAs($this->admin());

        $persona = $this->persona();

        $pages = [
            'admin.ai.features.index' => 'Total AI Features',
            'admin.ai.personas.index' => 'Total AI Personas',
            'admin.ai.logs.index' => 'Total AI Requests',
            'admin.ai.usage.index' => 'Total AI Requests',
            'admin.ai.approvals.index' => 'Total AI Approvals',
            'admin.ai.provider.edit' => 'Total AI Providers',
        ];

        foreach ($pages as $route => $label) {
            $response = $this->get(route($route));
            $response->assertOk();
            $response->assertSee('data-admin-stat-grid', false);
            $response->assertSee($label, false);
        }

        $this->get(route('admin.ai.personas.edit', $persona))
            ->assertOk()
            ->assertSee('data-admin-stat-grid', false);
    }

    public function test_features_page_has_the_action_group_and_the_kill_switch(): void
    {
        AiFeature::query()->updateOrCreate(
            ['key' => 'ai_nl_search'],
            ['enabled' => false, 'rollout_percent' => 100, 'daily_budget_usd' => 0]
        );

        $response = $this->actingAs($this->admin())->get(route('admin.ai.features.index'));

        $response->assertOk();
        $response->assertSee('data-feature-test="ai_nl_search"', false);
        $response->assertSee('data-feature-actions', false);
        $response->assertDontSee('type="hidden" name="enabled"', false);
        // The master stop lives on this page now.
        $response->assertSee('Global AI kill switch', false);
        $response->assertSee('data-kill-switch-form', false);

        // ...and it is gone from the provider screen.
        $this->get(route('admin.ai.provider.edit'))
            ->assertOk()
            ->assertDontSee('data-kill-switch-form', false);
    }

    /**
     * Feature test button reaches the provider through the stubbed /models
     * health check and the stubbed chat completion, with no real gateway call.
     */
    public function test_feature_test_button_reaches_the_provider(): void
    {
        $feature = AiFeature::query()->updateOrCreate(
            ['key' => 'ai_nl_search'],
            ['enabled' => true, 'rollout_percent' => 100, 'daily_budget_usd' => 0]
        );

        Http::fake([
            '*/health' => Http::response(['healthy' => true], 200),
            // The adapter health check asks {base}/models, so stub it too;
            // otherwise the test reaches the real gateway and goes red on a 502.
            '*/models' => Http::response(['data' => [['id' => 'auto']]], 200),
            '*/v1/chat/completions' => Http::response([
                'choices' => [['message' => ['content' => 'OK']]],
            ], 200),
        ]);

        $this->actingAs($this->admin())
            ->post(route('admin.ai.features.test', $feature))
            ->assertRedirect()
            ->assertSessionHas('success');
    }

    public function test_persona_edit_page_uses_quill_and_published_edit_becomes_a_new_draft(): void
    {
        $persona = $this->persona('published');
        $admin = $this->admin();

        $this->actingAs($admin)
            ->get(route('admin.ai.personas.edit', $persona))
            ->assertOk()
            ->assertSee('js-quill-editor', false)
            ->assertSee('persona-edit-prompt-editor', false);

        $this->post(route('admin.ai.personas.update', $persona), [
            'key' => $persona->key,
            'name' => 'Storefront Guide Reloaded',
            'tone' => 'warm',
            'locale' => 'en',
            'brand_rules' => $persona->brand_rules,
            'banned_claims' => $persona->banned_claims,
            'system_prompt' => 'Answer in two sentences.',
        ])->assertRedirect();

        $this->assertSame('published', $persona->refresh()->status);

        $draft = AiPersona::query()
            ->where('key', $persona->key)
            ->where('version', 2)
            ->firstOrFail();

        $this->assertSame('draft', $draft->status);
        $this->assertSame('Answer in two sentences.', $draft->system_prompt);
    }

    public function test_persona_test_sends_the_persona_prompt_and_shows_the_answer(): void
    {
        $persona = $this->persona('published');

        Http::fake([
            '*/v1/chat/completions' => Http::response([
                'choices' => [['message' => ['content' => 'Assalamu alaikum. We never promise same-day delivery.']]],
            ], 200),
        ]);

        $this->actingAs($this->admin())
            ->post(route('admin.ai.personas.test', $persona), ['question' => 'Greet me.'])
            ->assertRedirect()
            ->assertSessionHas('persona_test');

        $probe = session('persona_test');
        $this->assertStringContainsString('same-day delivery', $probe['prompt']);
        $this->assertStringContainsString('Assalamu alaikum', $probe['answer']);

        Http::assertSent(function ($request) {
            $messages = $request['messages'] ?? [];

            return $request['messages'][0]['role'] === 'system'
                && str_contains($messages[0]['content'], 'Storefront Guide');
        });
    }

    public function test_openai_compatible_provider_saves_and_completes(): void
    {
        Http::fake([
            'http://127.0.0.1:5050/v1/chat/completions' => Http::response([
                'choices' => [['message' => ['content' => 'PROVIDER_OK']]],
            ], 200),
        ]);

        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.ai.provider.update'), [
            'name' => 'Our API (5050)',
            'provider' => 'openai_compatible',
            'base_url' => 'http://127.0.0.1:5050',
            'model' => 'auto',
            'temperature' => 0.7,
            'max_tokens' => 512,
        ])->assertRedirect()->assertSessionHas('success');

        $setting = AiProviderSetting::query()->where('is_active', true)->latest('id')->firstOrFail();
        $this->assertSame('openai_compatible', $setting->provider);
        $this->assertSame('http://127.0.0.1:5050/v1', $setting->base_url);
        $this->assertInstanceOf(OpenAiCompatibleAdapter::class, app(ProviderAdapter::class));

        $this->post(route('admin.ai.provider.test'), ['provider_id' => $setting->id])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertTrue($setting->refresh()->last_test_ok);
        $this->assertStringContainsString('Our API', (string) $setting->last_test_message);
    }

    public function test_admin_can_create_a_coupon_proposal_with_a_human_summary(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.ai.approvals.propose'), [
            'code' => 'SAVEUI',
            'type' => 'percent',
            'value' => 15,
            'min_amount' => 700,
            'usage_limit' => 25,
        ])->assertRedirect()->assertSessionHas('success');

        $action = AiAction::query()->where('action_type', 'create_coupon')->latest('id')->firstOrFail();
        $this->assertSame('pending', $action->status);
        $this->assertSame('SAVEUI', $action->payload_json['code']);

        $this->get(route('admin.ai.approvals.index'))
            ->assertOk()
            ->assertSee('Coupon SAVEUI', false)
            ->assertSee('15% off', false)
            ->assertSee('Minimum spend 700.00 BDT', false);
    }

    public function test_ai_pages_render_the_reference_stat_grid_markup(): void
    {
        $this->actingAs($this->admin());
        $persona = $this->persona();

        $cards = 0;

        foreach ($this->aiStatGridPages($persona) as $page => $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $cards += $this->assertReferenceStatGrid($html, $page);
        }

        $this->assertSame(32, $cards, 'Eight AI pages must render four cards each.');
    }

    public function test_ai_stat_grid_labels_follow_the_reference_pattern(): void
    {
        $this->actingAs($this->admin());
        $persona = $this->persona();

        $expected = [
            'features' => ['Total AI Features', 'Active AI Features', 'Inactive AI Features', 'Showing This Page'],
            'personas' => ['Total AI Personas', 'Published Personas', 'Draft Personas', 'Showing This Page'],
            'personas-edit' => ['Total AI Personas', 'Published Personas', 'Draft Personas', 'Showing This Page'],
            'logs' => ['Total AI Requests', 'Completed Requests', 'Failed Requests', 'Showing This Page'],
            'usage' => ['Total AI Requests', 'Completed Requests', 'Failed Requests', 'Showing This Page'],
            'approvals' => ['Total AI Approvals', 'Pending Approvals', 'Executed Approvals', 'Showing This Page'],
            'provider' => ['Total AI Providers', 'Active AI Providers', 'Inactive AI Providers', 'Showing This Page'],
            'tests' => ['Total AI Tests', 'Provider Tests', 'Persona Tests', 'Showing This Page'],
        ];

        foreach ($this->aiStatGridPages($persona) as $page => $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $labels = $this->statGridLabels($html);

            $this->assertSame($expected[$page], $labels, $page.': stat card labels');
            $this->assertStringStartsWith('Total ', $labels[0], $page.': first card starts with Total');
            $this->assertSame('Showing This Page', $labels[3], $page.': fourth card is Showing This Page');
        }
    }

    /**
     * @return array<string, string>
     */
    private function aiStatGridPages(AiPersona $persona): array
    {
        return [
            'features' => route('admin.ai.features.index'),
            'personas' => route('admin.ai.personas.index'),
            'personas-edit' => route('admin.ai.personas.edit', $persona),
            'logs' => route('admin.ai.logs.index'),
            'usage' => route('admin.ai.usage.index'),
            'approvals' => route('admin.ai.approvals.index'),
            'provider' => route('admin.ai.provider.edit'),
            'tests' => route('admin.ai.tests.index'),
        ];
    }

    private function assertReferenceStatGrid(string $html, string $page): int
    {
        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="utf-8" ?>'.$html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $xpath = new \DOMXPath($document);
        $grids = $xpath->query('//*[@data-admin-stat-grid]');

        $this->assertSame(1, $grids->length, $page.': exactly one shared stat grid');

        $grid = $grids->item(0);
        $this->assertInstanceOf(\DOMElement::class, $grid);
        $this->assertSame('div', $grid->nodeName, $page.': grid root is a div');
        $this->assertSame(['row', 'g-4', 'mb-4'], $this->classList($grid), $page.': grid root classes');

        $columns = [];

        foreach ($grid->childNodes as $child) {
            if ($child instanceof \DOMElement) {
                $columns[] = $child;
            }
        }

        $this->assertCount(4, $columns, $page.': exactly four card columns');

        foreach ($columns as $index => $column) {
            $prefix = $page.' card '.($index + 1);

            $this->assertSame('div', $column->nodeName, $prefix.': column is a div');
            $this->assertSame(['col-6', 'col-lg-3'], $this->classList($column), $prefix.': column classes');

            $card = $this->singleElement($column, 'div', $prefix.': card wrapper');
            $this->assertSame(['card', 'h-100'], $this->classList($card), $prefix.': card classes');

            $body = $this->singleElement($card, 'div', $prefix.': card body');
            $this->assertSame(['card-body'], $this->classList($body), $prefix.': card body class');

            $header = $this->singleElement($body, 'div', $prefix.': header row');
            $this->assertSame(['d-flex', 'align-items-center', 'mb-2'], $this->classList($header), $prefix.': header classes');

            $avatar = $this->singleElement($header, 'div', $prefix.': avatar');
            $this->assertSame(['avatar', 'me-3'], $this->classList($avatar), $prefix.': avatar classes');

            $badge = $this->singleElement($avatar, 'span', $prefix.': avatar badge');
            $badgeClasses = $this->classList($badge);
            $this->assertCount(3, $badgeClasses, $prefix.': badge class count');
            $this->assertSame('avatar-initial', $badgeClasses[0], $prefix.': avatar-initial');
            $this->assertSame('rounded-3', $badgeClasses[1], $prefix.': rounded-3');
            $this->assertMatchesRegularExpression('/^bg-label-(primary|success|warning|info)$/', $badgeClasses[2], $prefix.': badge tone');

            $icon = $this->singleElement($badge, 'i', $prefix.': icon');
            $iconClasses = $this->classList($icon);
            $this->assertCount(4, $iconClasses, $prefix.': icon class count');
            $this->assertSame(['icon-base', 'ri'], array_slice($iconClasses, 0, 2), $prefix.': icon base classes');
            $this->assertMatchesRegularExpression('/^ri-[a-z0-9-]+$/', $iconClasses[2], $prefix.': icon name');
            $this->assertSame('icon-24px', $iconClasses[3], $prefix.': icon size');
            $this->assertSame('true', $icon->getAttribute('aria-hidden'), $prefix.': icon aria-hidden');

            $value = $this->singleElement($header, 'h4', $prefix.': value');
            $this->assertSame(['mb-0'], $this->classList($value), $prefix.': value classes');
            $this->assertMatchesRegularExpression('/^[a-z0-9-]+$/', $value->getAttribute('data-stat'), $prefix.': data-stat slug');

            $label = $this->singleElement($body, 'h6', $prefix.': label');
            $this->assertSame(['mb-0', 'fw-normal'], $this->classList($label), $prefix.': label classes');
            $this->assertTrue($label->hasAttribute('data-stat-label'), $prefix.': data-stat-label attribute');
            $this->assertNotSame('', trim($label->textContent), $prefix.': label text');
        }

        if ($page === 'features') {
            $gridAt = strpos($html, 'data-admin-stat-grid');
            $auditAt = strpos($html, 'Recent control-panel audit');

            $this->assertNotFalse($gridAt, 'features: grid marker present');
            $this->assertNotFalse($auditAt, 'features: audit table present');
            $this->assertLessThan($auditAt, $gridAt, 'features: stat grid sits above the audit table');
        }

        return count($columns);
    }

    /**
     * @return array<int, string>
     */
    private function statGridLabels(string $html): array
    {
        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="utf-8" ?>'.$html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $xpath = new \DOMXPath($document);
        $nodes = $xpath->query('//*[@data-admin-stat-grid]//*[@data-stat-label]');

        $this->assertSame(4, $nodes->length, 'Expected four stat labels.');

        $labels = [];

        foreach ($nodes as $node) {
            $labels[] = trim($node->textContent);
        }

        return $labels;
    }

    /**
     * @return array<int, string>
     */
    private function classList(\DOMElement $element): array
    {
        $classes = preg_split('/\s+/', trim($element->getAttribute('class'))) ?: [];

        return array_values(array_filter($classes, static fn (string $class): bool => $class !== ''));
    }

    private function singleElement(\DOMElement $parent, string $tag, string $message): \DOMElement
    {
        $found = [];

        foreach ($parent->childNodes as $child) {
            if ($child instanceof \DOMElement && $child->nodeName === $tag) {
                $found[] = $child;
            }
        }

        $this->assertCount(1, $found, $message);

        return $found[0];
    }
}
