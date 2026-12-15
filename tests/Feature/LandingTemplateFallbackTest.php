<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\LandingPage;
use App\Models\Template;
use App\Support\LandingTemplateView;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * A legacy template row (seeded before the design registry) has no Blade view.
 * A published landing page or campaign must still render: the resolver uses the
 * configured fallback design, with that design's assets and one order form.
 */
class LandingTemplateFallbackTest extends TestCase
{
    use DatabaseTransactions;

    private function fallbackViewName(): string
    {
        return (string) config('landing_templates.fallback');
    }

    private function missingViewTemplate(): Template
    {
        return Template::create([
            'name' => 'Legacy Missing View',
            'description' => 'Seeded before the design registry; no Blade file exists.',
            'view_name' => 'legacy-missing-'.Str::lower(Str::random(10)),
            'is_active' => false,
            'config' => ['extra_fields' => ['old_price', 'new_price']],
        ]);
    }

    private function landingPageFor(Template $template): LandingPage
    {
        return LandingPage::create([
            'title' => 'Legacy Offer',
            'slug' => 'legacy-offer-'.Str::lower(Str::random(10)),
            'template_id' => $template->id,
            'status' => 1,
            'cta_text' => 'Order Now',
            'cta_link' => route('landing.order'),
            'extra_fields' => ['old_price' => 1290, 'new_price' => 990],
        ]);
    }

    public function test_resolver_returns_the_template_view_when_it_exists(): void
    {
        $design = Template::query()->where('view_name', $this->fallbackViewName())->firstOrFail();

        $resolved = LandingTemplateView::resolve($design);

        $this->assertSame('templates.'.$design->view_name, $resolved['view']);
        $this->assertSame($design->id, $resolved['template']->id);
    }

    public function test_resolver_falls_back_when_the_template_view_is_missing(): void
    {
        $resolved = LandingTemplateView::resolve($this->missingViewTemplate());

        $this->assertSame('templates.'.$this->fallbackViewName(), $resolved['view']);
        $this->assertSame($this->fallbackViewName(), $resolved['template']->view_name);
    }

    public function test_landing_page_with_a_missing_template_view_renders_the_fallback_design(): void
    {
        $page = $this->landingPageFor($this->missingViewTemplate());

        $response = $this->get('/landing-pages/'.$page->slug);

        $response->assertOk();
        $html = $response->getContent();
        $this->assertStringContainsString('data-landing-template="'.$this->fallbackViewName().'"', $html);
        $this->assertSame(1, substr_count($html, 'data-purpose="system-order-form"'));
        $this->assertStringContainsString('name="phone"', $html);
    }

    public function test_campaign_with_a_missing_template_view_renders_the_fallback_design(): void
    {
        $campaign = Campaign::query()->where('status', 1)->firstOrFail();
        $campaign->update(['template_id' => $this->missingViewTemplate()->id]);

        $response = $this->get('/campaign/'.$campaign->slug);

        $response->assertOk();
        $html = $response->getContent();
        $this->assertStringContainsString('data-landing-template="'.$this->fallbackViewName().'"', $html);
        $this->assertSame(1, substr_count($html, 'data-purpose="system-order-form"'));
    }
}
