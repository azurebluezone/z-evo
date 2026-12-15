<?php

namespace App\Http\Controllers\Admin\Ai;

use App\Http\Controllers\Controller;
use App\Models\AiPersona;
use App\Models\AiProviderSetting;
use App\Services\Ai\AiAuditService;
use App\Services\Ai\BrandPersona;
use App\Services\Ai\EnvProviderDiscovery;
use App\Services\Ai\OpenAiCompatibleAdapter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class AiProviderController extends Controller
{
    public function __construct(private AiAuditService $audit)
    {
        $this->middleware('permission:ai-provider-list', ['only' => ['edit', 'create', 'editProvider', 'models']]);
        $this->middleware('permission:ai-provider-manage', ['only' => ['store', 'updateProvider', 'toggle', 'makeDefault', 'test', 'fetchModels', 'syncEnv', 'toggleModel', 'makeDefaultModel', 'destroy']]);
    }

    public function edit(): View
    {
        $providers = AiProviderSetting::query()
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->orderBy('id')
            ->get();

        return view('backEnd.ai.provider', [
            'providers' => $providers,
            'setting' => $providers->firstWhere('is_active', true) ?? $providers->first(),
            'defaultBaseUrl' => (string) config('ai.base_url'),
        ]);
    }

    public function create(): View
    {
        return view('backEnd.ai.provider-form', [
            'provider' => null,
            'defaultBaseUrl' => (string) config('ai.base_url'),
        ]);
    }

    public function editProvider(AiProviderSetting $provider): View
    {
        return view('backEnd.ai.provider-form', [
            'provider' => $provider,
            'defaultBaseUrl' => (string) config('ai.base_url'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        $provider = new AiProviderSetting();
        $this->fill($provider, $data);

        if (! AiProviderSetting::query()->where('is_active', true)->exists()) {
            $provider->is_active = true;
            $provider->is_default = true;
        }

        if ($request->boolean('is_default')) {
            $provider->is_active = true;
            $provider->is_default = true;
        }

        $provider->save();

        if ($provider->is_default) {
            $this->clearOtherDefaults($provider->id);
        } elseif (! AiProviderSetting::query()->where('is_default', true)->exists()) {
            $provider->forceFill(['is_default' => true])->save();
        }

        $this->audit->record('provider.created', 'ai_provider', $provider->id, [], $provider->only([
            'name', 'provider', 'base_url', 'model', 'is_active', 'is_default',
        ]));

        return back()->with('success', 'OpenAI-compatible provider saved. Multiple providers can stay enabled.');
    }

    public function updateProvider(Request $request, AiProviderSetting $provider): RedirectResponse
    {
        $data = $this->validated($request);
        $before = $provider->only(['name', 'provider', 'base_url', 'model', 'temperature', 'max_tokens', 'is_active', 'is_default']);

        $this->fill($provider, $data);

        if ($request->boolean('is_default')) {
            $provider->is_active = true;
            $provider->is_default = true;
        } elseif ($provider->is_default && ! $provider->is_active) {
            $provider->is_default = false;
        }

        $provider->save();

        if ($provider->is_default) {
            $this->clearOtherDefaults($provider->id);
        } elseif (! AiProviderSetting::query()->where('is_default', true)->exists()) {
            $fallback = AiProviderSetting::query()->where('is_active', true)->latest('id')->first();

            if ($fallback !== null) {
                $fallback->forceFill(['is_default' => true])->save();
            }
        }

        $this->audit->record('provider.updated', 'ai_provider', $provider->id, $before, $provider->only([
            'name', 'provider', 'base_url', 'model', 'temperature', 'max_tokens', 'is_active', 'is_default',
        ]));

        return back()->with('success', 'Provider updated.');
    }

    public function toggle(AiProviderSetting $provider): RedirectResponse
    {
        $provider->forceFill(['is_active' => ! $provider->is_active])->save();

        if (! $provider->is_active) {
            $provider->forceFill(['is_default' => false])->save();

            if (! AiProviderSetting::query()->where('is_default', true)->exists()) {
                $fallback = AiProviderSetting::query()->where('is_active', true)->latest('id')->first();
                $fallback?->forceFill(['is_default' => true])->save();
            }
        } elseif (! AiProviderSetting::query()->where('is_default', true)->exists()) {
            $provider->forceFill(['is_default' => true])->save();
        }

        $this->audit->record('provider.toggled', 'ai_provider', $provider->id, [], [
            'name' => $provider->name,
            'is_active' => $provider->is_active,
        ]);

        return back()->with('success', $provider->displayName().($provider->is_active ? ' enabled.' : ' disabled.'));
    }

    public function makeDefault(AiProviderSetting $provider): RedirectResponse
    {
        DB::transaction(function () use ($provider): void {
            AiProviderSetting::query()->update(['is_default' => false]);
            // A mass update leaves the loaded model's is_default attribute
            // stale; a query update is the only reliable write here.
            AiProviderSetting::query()->whereKey($provider->id)->update([
                'is_active' => true,
                'is_default' => true,
            ]);
        });

        $this->audit->record('provider.defaulted', 'ai_provider', $provider->id, [], [
            'name' => $provider->name,
        ]);

        return back()->with('success', $provider->displayName().' is now the default provider.');
    }

    public function test(Request $request)
    {
        $validated = $request->validate([
            'provider_id' => ['nullable', 'integer', 'exists:ai_provider_settings,id'],
            'model' => ['nullable', 'string', 'max:191'],
            'stream' => ['nullable', 'boolean'],
        ]);

        $setting = $this->selected($request);
        $label = $setting?->displayName() ?? 'Gateway';
        $model = trim((string) ($validated['model'] ?? '')) ?: ($setting?->model ?: (string) config('ai.model', 'auto'));
        $started = microtime(true);

        $ok = false;
        $answer = '';
        $reasoning = null;
        $error = null;
        $result = [];
        $streamDeltas = [];

        // The first test on a provider fetches its /v1/models list, so the
        // model dropdown is filled from the provider instead of a typed guess.
        if ($setting !== null && $setting->modelIds() === []) {
            try {
                $models = (new OpenAiCompatibleAdapter($setting))->models();
                $setting->forceFill(['models' => $models, 'models_fetched_at' => now()])->save();
            } catch (Throwable) {
                // A provider that cannot list models may still answer.
            }
        }

        $persona = AiPersona::query()->where('status', 'published')->orderByDesc('id')->first();
        $messages = app(BrandPersona::class)->greetingMessages($persona);

        try {
            $payload = [
                'model' => $model,
                'temperature' => 0.3,
                'max_tokens' => 160,
                'messages' => $messages,
            ];

            $adapter = $setting !== null
                ? new OpenAiCompatibleAdapter($setting)
                : app(\App\Services\Ai\GatewayAdapter::class);

            // The admin page asks for the real stream so it can show every
            // delta. Feature tests fake HTTP and the stream uses raw cURL,
            // which would escape that fake, so testing stays buffered.
            $wantsStream = $request->boolean('stream') && ! app()->environment('testing');

            $result = $wantsStream
                ? $adapter->complete($payload, function (string $delta) use (&$streamDeltas): void {
                    $streamDeltas[] = $delta;
                })
                : $adapter->complete($payload);

            $answer = $this->answerText($result);
            $reasoning = $this->reasoningText($result);
            $ok = $answer !== '';

            if (! $ok) {
                $error = 'The provider returned an empty answer.';
            }
        } catch (Throwable $caught) {
            $error = $this->safeError($caught);
        }

        $latency = (int) round((microtime(true) - $started) * 1000);

        if ($setting !== null) {
            $setting->forceFill([
                'last_tested_at' => now(),
                'last_test_ok' => $ok,
                'last_test_message' => Str::limit($ok ? $label.': '.$answer : $label.' failed: '.(string) $error, 250),
            ])->save();
        }

        $this->audit->record('provider.tested', 'ai_provider', $setting?->id, [], [
            'ok' => $ok,
            'provider' => $setting?->provider ?? 'gateway',
            'model' => $model,
            'answer' => $ok ? $answer : null,
            'reasoning' => $reasoning !== null,
        ]);

        $probe = [
            'provider' => $label,
            'model' => $model,
            'answer' => $ok ? $answer : null,
            'reasoning' => $reasoning,
            'stream' => $streamDeltas,
            'raw' => $result,
            'ok' => $ok,
            'error' => $error,
            'latency_ms' => $latency,
            'finish_reason' => data_get($result, 'choices.0.finish_reason'),
            'usage' => data_get($result, 'usage'),
        ];

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json($probe);
        }

        return back()
            ->with($ok ? 'success' : 'error', $ok
                ? $label.' greeted with '.$model.' in '.$latency.' ms.'
                : $label.' test failed: '.$error)
            ->with('provider_test', $probe);
    }

    public function syncEnv(EnvProviderDiscovery $discovery): RedirectResponse
    {
        $providers = $discovery->discover();
        $result = $discovery->sync($providers);

        if ($providers === []) {
            return back()->with('error', 'No OpenAI-compatible provider was found in .env.');
        }

        $this->audit->record('provider.env.synced', 'ai_provider', null, [], [
            'detected' => count($providers),
            'created' => $result['created'],
        ]);

        return back()->with('success', 'Env sync: '.count($providers).' detected, '.$result['created'].' added, '.$result['existing'].' already present.');
    }

    public function toggleModel(Request $request, AiProviderSetting $provider): RedirectResponse
    {
        $data = $request->validate([
            'model' => ['required', 'string', 'max:191'],
        ]);

        if (! in_array($data['model'], $provider->modelIds(), true)) {
            return back()->with('error', 'Unknown model for '.$provider->displayName().'.');
        }

        $provider->toggleModel($data['model']);
        $enabled = $provider->isModelEnabled($data['model']);

        $this->audit->record('provider.model.toggled', 'ai_provider', $provider->id, [], [
            'model' => $data['model'],
            'enabled' => $enabled,
        ]);

        return back()->with('success', $provider->displayName().' model '.$data['model'].' '.($enabled ? 'enabled.' : 'disabled.'));
    }

    public function makeDefaultModel(Request $request, AiProviderSetting $provider)
    {
        $data = $request->validate([
            'model' => ['required', 'string', 'max:191'],
        ]);

        if (! in_array($data['model'], $provider->modelIds(), true)) {
            return back()->with('error', 'Unknown model for '.$provider->displayName().'.');
        }

        $provider->forceFill(['model' => $data['model'], 'is_active' => true])->save();

        if (! AiProviderSetting::query()->where('is_default', true)->exists()) {
            $provider->forceFill(['is_default' => true])->save();
        }

        $this->audit->record('provider.model.default', 'ai_provider', $provider->id, [], [
            'model' => $data['model'],
        ]);

        $message = $provider->displayName().' default model set to '.$data['model'].'.';

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'status' => 'success',
                'message' => $message,
                'model' => $data['model'],
            ]);
        }

        return back()->with('success', $message);
    }

    public function destroy(AiProviderSetting $provider): RedirectResponse
    {
        $snapshot = $provider->only(['name', 'provider', 'base_url', 'model', 'is_active', 'is_default']);
        $wasDefault = (bool) $provider->is_default;

        $provider->delete();

        if ($wasDefault) {
            $fallback = AiProviderSetting::query()->where('is_active', true)->latest('id')->first();
            $fallback?->forceFill(['is_default' => true])->save();
        }

        $this->audit->record('provider.deleted', 'ai_provider', $provider->id, $snapshot, []);

        return back()->with('success', ($snapshot['name'] ?: 'Provider').' deleted.');
    }

    public function models(): View
    {
        return view('backEnd.ai.models', [
            'providers' => AiProviderSetting::query()->orderByDesc('is_default')->orderBy('name')->get(),
        ]);
    }

    public function fetchModels(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'provider_id' => ['required', 'integer', 'exists:ai_provider_settings,id'],
        ]);

        $provider = AiProviderSetting::query()->findOrFail((int) $data['provider_id']);

        try {
            $models = (new OpenAiCompatibleAdapter($provider))->models();
        } catch (Throwable $error) {
            return back()->with('error', $provider->displayName().' model list failed: '.$this->safeError($error));
        }

        $provider->forceFill([
            'models' => $models,
            'models_fetched_at' => now(),
        ])->save();

        $this->audit->record('provider.models', 'ai_provider', $provider->id, [], [
            'count' => count($models),
        ]);

        return back()->with('success', $provider->displayName().' returned '.count($models).' model(s).');
    }

    /**
     * @return array<string,mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['nullable', 'string', 'max:64'],
            'provider' => ['required', 'in:openai_compatible,env'],
            'base_url' => ['nullable', 'url', 'max:255'],
            'api_key' => ['nullable', 'string', 'max:500'],
            'model' => ['nullable', 'string', 'max:96'],
            'temperature' => ['required', 'numeric', 'min:0', 'max:2'],
            'max_tokens' => ['required', 'integer', 'min:1', 'max:8192'],
            'is_active' => ['nullable', 'boolean'],
        ]);
    }

    /**
     * @param array<string,mixed> $data
     */
    private function fill(AiProviderSetting $provider, array $data): void
    {
        $baseUrl = trim((string) ($data['base_url'] ?? ''));
        $model = trim((string) ($data['model'] ?? ''));
        $name = trim((string) ($data['name'] ?? ''));
        $kind = (string) ($data['provider'] ?? 'openai_compatible');

        if ($baseUrl === '') {
            $baseUrl = rtrim((string) config('ai.base_url'), '/').'/v1';
        }

        // An OpenAI-compatible base URL needs a version path. Accept the bare
        // host by completing it to /v1 instead of shipping a provider branch.
        if (trim((string) parse_url($baseUrl, PHP_URL_PATH), '/') === '') {
            $baseUrl = rtrim($baseUrl, '/').'/v1';
        }

        if ($model === '') {
            $model = (string) config('ai.model', 'auto');
        }

        $host = parse_url($baseUrl, PHP_URL_HOST) ?: null;

        $provider->fill([
            'name' => $name !== '' ? $name : ($kind === 'env' ? 'Env '.($host ?: 'provider') : $host),
            'provider' => $kind,
            'base_url' => rtrim($baseUrl, '/'),
            'model' => $model,
            'temperature' => (float) $data['temperature'],
            'max_tokens' => (int) $data['max_tokens'],
            'is_active' => true,
            'is_default' => $provider->is_default ?? false,
            'updated_by' => auth()->id(),
        ]);

        if (! empty($data['api_key'])) {
            $provider->api_key = (string) $data['api_key'];
        }
    }

    private function clearOtherDefaults(int $providerId): void
    {
        AiProviderSetting::query()->where('id', '!=', $providerId)->update(['is_default' => false]);
    }

    private function selected(Request $request): ?AiProviderSetting
    {
        $id = (int) $request->input('provider_id', 0);

        if ($id > 0) {
            return AiProviderSetting::query()->find($id);
        }

        return AiProviderSetting::activeOrNull();
    }

    /**
     * Ask the provider for one tiny real answer. Health-only checks pass for a
     * provider that lists models but cannot answer, so the test must complete.
     */
    private function answerText(array $data): string
    {
        $content = data_get($data, 'choices.0.message.content', '');

        if (is_array($content)) {
            $content = implode('', array_map(
                fn ($part) => is_array($part) ? (string) ($part['text'] ?? '') : (string) $part,
                $content
            ));
        }

        return trim((string) $content);
    }

    /**
     * A reasoning model may return its chain in `reasoning_content`,
     * `reasoning` or `thinking`. Missing means the model did not expose it;
     * the panel says so instead of inventing an answer.
     */
    private function reasoningText(array $data): ?string
    {
        foreach ([
            'choices.0.message.reasoning_content',
            'choices.0.message.reasoning',
            'choices.0.message.thinking',
            'choices.0.delta.reasoning_content',
            'choices.0.delta.reasoning',
        ] as $path) {
            $value = data_get($data, $path);

            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return null;
    }

    private function safeError(Throwable $error): string
    {
        $message = (string) $error->getMessage();

        if (method_exists($error, 'getResponse') && $error->getResponse()) {
            $message .= ' (HTTP '.$error->getResponse()->status().')';
        }

        return Str::limit($message !== '' ? $message : $error::class, 180);
    }
}
