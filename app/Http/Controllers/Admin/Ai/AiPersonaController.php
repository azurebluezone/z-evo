<?php

namespace App\Http\Controllers\Admin\Ai;

use App\Http\Controllers\Controller;
use App\Models\AiPersona;
use App\Models\AiSetting;
use App\Services\Ai\AiAuditService;
use App\Services\Ai\PersonaGuard;
use App\Services\Ai\ProviderAdapter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AiPersonaController extends Controller
{
    public function __construct(private AiAuditService $audit)
    {
        $this->middleware('permission:ai-persona-list', ['only' => ['index']]);
        $this->middleware('permission:ai-persona-manage', ['only' => ['create', 'store', 'publish', 'edit', 'update', 'test']]);
    }

    public function index(): View
    {
        $personas = AiPersona::query()->orderBy('key')->orderByDesc('version')->get();

        return view('backEnd.ai.personas', [
            'personas' => $personas,
            'grouped' => $personas->groupBy('key'),
            'current' => $personas->firstWhere('status', 'published'),
        ]);
    }

    /**
     * The form lives on its own screen: the list page stays a list instead of
     * carrying an inline "new version" card above every row.
     */
    public function create(): View
    {
        return view('backEnd.ai.personas-create');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'key' => ['required', 'alpha_dash', 'max:64'],
            'name' => ['required', 'string', 'max:96'],
            'tone' => ['required', 'string', 'max:64'],
            'locale' => ['required', 'string', 'max:12'],
            'brand_rules' => ['nullable', 'string', 'max:4000'],
            'banned_claims' => ['nullable', 'string', 'max:4000'],
            'system_prompt' => ['nullable', 'string', 'max:8000'],
        ]);

        $inspect = app(PersonaGuard::class)->inspect([
            'name' => $data['name'],
            'tone' => $data['tone'],
            'brand_rules' => $data['brand_rules'] ?? '',
            'banned_claims' => $data['banned_claims'] ?? '',
            'system_prompt' => $data['system_prompt'] ?? '',
        ]);

        if ($inspect['blocked'] !== null) {
            return back()->withInput()->with(
                'error',
                'Persona blocked by the ethics guard ('.$inspect['blocked'].'). Nothing was saved.'
            );
        }

        $data = array_merge($data, $inspect['clean']);

        $version = ((int) AiPersona::query()->where('key', $data['key'])->max('version')) + 1;

        $persona = AiPersona::query()->create($data + [
            'status' => 'draft',
            'version' => $version,
            'created_by' => auth()->id(),
            'updated_by' => auth()->id(),
        ]);

        $this->audit->record('persona.created', 'ai_persona', $persona->id, [], [
            'key' => $persona->key,
            'version' => $persona->version,
        ]);

        return redirect()
            ->route('admin.ai.personas.index')
            ->with('success', 'Persona version '.$version.' saved as draft.');
    }

    public function publish(Request $request, AiPersona $persona): RedirectResponse
    {
        $request->validate([
            'confirm' => ['required', 'in:1'],
        ]);

        DB::transaction(function () use ($persona): void {
            AiPersona::query()
                ->where('key', $persona->key)
                ->where('id', '!=', $persona->id)
                ->where('status', 'published')
                ->update(['status' => 'archived']);

            $persona->forceFill([
                'status' => 'published',
                'published_at' => now(),
                'updated_by' => auth()->id(),
            ])->save();
        });

        $this->audit->record('persona.published', 'ai_persona', $persona->id, [], [
            'key' => $persona->key,
            'version' => $persona->version,
        ]);

        return back()->with('success', 'Persona '.$persona->key.' version '.$persona->version.' is now published.');
    }

    public function edit(AiPersona $persona): View
    {
        return view('backEnd.ai.personas-edit', [
            'persona' => $persona,
        ]);
    }

    /**
     * A published persona is never rewritten in place: the edit becomes the
     * next draft version, so the version that answered yesterday is still
     * inspectable. Editing an existing draft updates that draft instead.
     */
    public function update(Request $request, AiPersona $persona): RedirectResponse
    {
        $data = $request->validate([
            'key' => ['required', 'alpha_dash', 'max:64'],
            'name' => ['required', 'string', 'max:96'],
            'tone' => ['required', 'string', 'max:64'],
            'locale' => ['required', 'string', 'max:12'],
            'brand_rules' => ['nullable', 'string', 'max:4000'],
            'banned_claims' => ['nullable', 'string', 'max:4000'],
            'system_prompt' => ['nullable', 'string', 'max:8000'],
        ]);

        $inspect = app(PersonaGuard::class)->inspect([
            'name' => $data['name'],
            'tone' => $data['tone'],
            'brand_rules' => $data['brand_rules'] ?? '',
            'banned_claims' => $data['banned_claims'] ?? '',
            'system_prompt' => $data['system_prompt'] ?? '',
        ]);

        if ($inspect['blocked'] !== null) {
            return back()->withInput()->with(
                'error',
                'Persona blocked by the ethics guard ('.$inspect['blocked'].'). Nothing was saved.'
            );
        }

        $data = array_merge($data, $inspect['clean']);

        $latestVersion = (int) AiPersona::query()->where('key', $data['key'])->max('version');
        $isEditableDraft = $persona->status === 'draft'
            && $persona->key === $data['key']
            && (int) $persona->version === $latestVersion;

        if ($isEditableDraft) {
            $persona->fill($data + ['updated_by' => auth()->id()])->save();

            $this->audit->record('persona.updated', 'ai_persona', $persona->id, [], [
                'key' => $persona->key,
                'version' => $persona->version,
            ]);

            return redirect()
                ->route('admin.ai.personas.index')
                ->with('success', 'Draft persona '.$persona->key.' v'.$persona->version.' updated.');
        }

        $draft = AiPersona::query()->create($data + [
            'status' => 'draft',
            'version' => $latestVersion + 1,
            'created_by' => auth()->id(),
            'updated_by' => auth()->id(),
        ]);

        $this->audit->record('persona.versioned', 'ai_persona', $draft->id, [], [
            'key' => $draft->key,
            'version' => $draft->version,
        ]);

        return redirect()
            ->route('admin.ai.personas.edit', $draft)
            ->with('success', 'Draft version '.$draft->version.' created. Publish it when ready.');
    }

    public function test(Request $request, AiPersona $persona, ProviderAdapter $provider): RedirectResponse
    {
        $data = $request->validate([
            'question' => ['nullable', 'string', 'max:300'],
        ]);

        $question = trim((string) ($data['question'] ?? ''));
        if ($question === '') {
            $question = 'Greet a shopper and mention one promise you cannot make.';
        }

        $guard = app(PersonaGuard::class);
        $question = $guard->sanitize($question, 300);
        $blocked = $guard->disallowed($question);

        if ($blocked !== null) {
            return back()->with('error', 'Question blocked by the ethics guard ('.$blocked.').');
        }

        $prompt = $persona->preview();
        $started = microtime(true);

        if (AiSetting::bool('ai_kill_switch', false)) {
            return back()->with('error', 'The kill switch is active. Turn it off before testing a persona.');
        }

        try {
            $response = $provider->complete([
                'model' => (string) config('ai.model', 'auto'),
                'temperature' => 0.2,
                'max_tokens' => 180,
                'messages' => [
                    ['role' => 'system', 'content' => $prompt],
                    ['role' => 'user', 'content' => $question],
                ],
            ]);

            $answer = trim((string) ($response['choices'][0]['message']['content'] ?? ''));
            if ($answer === '') {
                throw new \RuntimeException('The provider returned an empty answer.');
            }

            $latency = (int) round((microtime(true) - $started) * 1000);

            $this->audit->record('persona.tested', 'ai_persona', $persona->id, [], [
                'ok' => true,
                'latency_ms' => $latency,
            ]);

            return back()
                ->with('success', 'Persona test answered in '.$latency.' ms.')
                ->with('persona_test', [
                    'key' => $persona->key,
                    'version' => $persona->version,
                    'question' => $question,
                    'prompt' => $prompt,
                    'answer' => $answer,
                    'latency_ms' => $latency,
                    'error' => null,
                ]);
        } catch (\Throwable $error) {
            $latency = (int) round((microtime(true) - $started) * 1000);

            $this->audit->record('persona.tested', 'ai_persona', $persona->id, [], [
                'ok' => false,
                'error' => $error->getMessage(),
            ]);

            return back()
                ->with('error', 'Persona test failed: '.$error->getMessage())
                ->with('persona_test', [
                    'key' => $persona->key,
                    'version' => $persona->version,
                    'question' => $question,
                    'prompt' => $prompt,
                    'answer' => null,
                    'latency_ms' => $latency,
                    'error' => $error->getMessage(),
                ]);
        }
    }
}
