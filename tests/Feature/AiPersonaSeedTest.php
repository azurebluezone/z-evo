<?php

namespace Tests\Feature;

use App\Models\AiPersona;
use App\Models\User;
use App\Services\Ai\BrandPersona;
use App\Services\Ai\PersonaGuard;
use Database\Seeders\AiPersonaSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class AiPersonaSeedTest extends TestCase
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

    public function test_seeder_writes_one_published_persona_with_the_required_data(): void
    {
        AiPersona::query()->where('key', AiPersonaSeeder::KEY)->delete();

        $this->seed(AiPersonaSeeder::class);

        $persona = AiPersona::query()->where('key', AiPersonaSeeder::KEY)->sole();

        $this->assertSame('published', $persona->status);
        $this->assertSame(1, $persona->version);
        $this->assertNotNull($persona->published_at);

        foreach (['name', 'tone', 'locale', 'brand_rules', 'banned_claims', 'system_prompt'] as $field) {
            $this->assertNotSame('', trim((string) $persona->{$field}), $field.' must be seeded');
        }

        // The seeded text must pass the ethics guard, otherwise an admin could
        // not edit and republish the same persona later.
        $inspect = app(PersonaGuard::class)->inspect([
            'name' => $persona->name,
            'tone' => $persona->tone,
            'brand_rules' => $persona->brand_rules,
            'banned_claims' => $persona->banned_claims,
            'system_prompt' => $persona->system_prompt,
        ]);
        $this->assertNull($inspect['blocked']);

        // A second seed never duplicates or rewrites the row.
        $this->seed(AiPersonaSeeder::class);
        $this->assertSame(1, AiPersona::query()->where('key', AiPersonaSeeder::KEY)->count());
    }

    public function test_brand_persona_loads_the_published_row_without_a_caller(): void
    {
        AiPersona::query()->where('key', AiPersonaSeeder::KEY)->delete();
        $this->seed(AiPersonaSeeder::class);

        $prompt = app(BrandPersona::class)->systemPrompt();

        // The persona data comes from the table now, not from a constant.
        $this->assertStringContainsString('Zombie Coder', $prompt);
        $this->assertStringContainsString('z_evo_brand', $prompt);
        // The immutable block is still present and still names the shop.
        $this->assertStringContainsString('AI shopping assistant', $prompt);
        $this->assertStringContainsString('Immutable ethics', $prompt);
    }

    public function test_without_a_published_persona_the_deterministic_default_is_used(): void
    {
        AiPersona::query()->update(['status' => 'archived']);

        $prompt = app(BrandPersona::class)->systemPrompt();

        $this->assertStringContainsString('Immutable ethics', $prompt);
        $this->assertStringContainsString('z_evo_default', $prompt);
        $this->assertStringContainsString('Zombie Coder', $prompt);
    }

    public function test_personas_page_shows_the_current_persona(): void
    {
        AiPersona::query()->where('key', AiPersonaSeeder::KEY)->delete();
        $this->seed(AiPersonaSeeder::class);

        $page = $this->actingAs($this->admin())->get(route('admin.ai.personas.index'));

        $page->assertOk();
        $page->assertSee('data-persona-current', false);
        $page->assertSee('Current: z_evo_brand v1', false);
        $page->assertSee('Zombie Coder', false);
        $page->assertSee('Published', false);
    }
}
