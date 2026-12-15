<?php

namespace App\Http\Controllers\Admin\Ai;

use App\Http\Controllers\Controller;
use App\Models\AiAuditLog;
use App\Models\AiFeature;
use App\Models\AiSetting;
use App\Services\Ai\AiAuditService;
use App\Services\Ai\AiFeatureGate;
use App\Services\Ai\ProviderAdapter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AiFeatureController extends Controller
{
    public function __construct(private AiAuditService $audit)
    {
        $this->middleware('permission:ai-feature-list', ['only' => ['index']]);
        $this->middleware('permission:ai-feature-manage', ['only' => ['update', 'killSwitch', 'test']]);
    }

    public function index(): View
    {
        return view('backEnd.ai.features', [
            'features' => AiFeature::query()->orderBy('key')->get(),
            'audit' => AiAuditLog::query()->latest('id')->limit(12)->get(),
            // The global stop moved here from the provider screen so every
            // feature switch and the master stop sit on one page.
            'killSwitch' => AiSetting::bool('ai_kill_switch', false),
        ]);
    }

    public function update(Request $request, AiFeature $feature): RedirectResponse
    {
        $data = $request->validate([
            'form' => ['nullable', 'in:toggle,limits'],
            'enabled' => ['nullable', 'boolean'],
            'rollout_percent' => ['nullable', 'integer', 'min:0', 'max:100'],
            'daily_budget_usd' => ['nullable', 'numeric', 'min:0', 'max:100000'],
        ]);

        $before = $feature->only(['enabled', 'rollout_percent', 'daily_budget_usd']);
        $form = $data['form'] ?? 'toggle';

        if ($form === 'toggle') {
            $feature->enabled = (bool) ($data['enabled'] ?? false);
        }

        // The simple form sends the switch only. Limits stay writable for the
        // cost-cap screen and for the existing API/tests, but a plain toggle
        // never resets them.
        if ($form === 'limits' || array_key_exists('rollout_percent', $data)) {
            if ($data['rollout_percent'] !== null) {
                $feature->rollout_percent = (int) $data['rollout_percent'];
            }
        }

        if ($form === 'limits' || array_key_exists('daily_budget_usd', $data)) {
            if ($data['daily_budget_usd'] !== null) {
                $feature->daily_budget_usd = (float) $data['daily_budget_usd'];
            }
        }

        $feature->forceFill(['updated_by' => auth()->id()])->save();

        AiFeatureGate::flush();
        $this->audit->record('feature.updated', 'ai_feature', $feature->id, $before, $feature->only([
            'enabled', 'rollout_percent', 'daily_budget_usd',
        ]));

        return back()->with('success', $feature->key.' saved.');
    }

    public function test(AiFeature $feature, ProviderAdapter $provider): RedirectResponse
    {
        if (AiSetting::bool('ai_kill_switch', false)) {
            return back()->with('error', 'The kill switch is active. Turn it off before testing.');
        }

        if (! $feature->enabled) {
            return back()->with('error', 'Turn '.$feature->key.' on before testing it.');
        }

        $started = microtime(true);

        try {
            if (! $provider->healthy()) {
                return back()->with('error', 'Provider is not reachable. Check the provider connection first.');
            }

            $response = $provider->complete([
                'model' => (string) config('ai.model', 'auto'),
                'messages' => [['role' => 'user', 'content' => 'Reply with the single word OK.']],
                'temperature' => 0,
                'max_tokens' => 8,
            ]);

            $answer = trim((string) ($response['choices'][0]['message']['content'] ?? ''));
            $latency = (int) round((microtime(true) - $started) * 1000);

            $this->audit->record('feature.tested', 'ai_feature', $feature->id, [], [
                'ok' => true,
                'latency_ms' => $latency,
            ]);

            return back()->with('success', $feature->key.' answered in '.$latency.' ms: '.($answer !== '' ? $answer : 'OK'));
        } catch (\Throwable $error) {
            $this->audit->record('feature.tested', 'ai_feature', $feature->id, [], [
                'ok' => false,
                'error' => $error->getMessage(),
            ]);

            return back()->with('error', $feature->key.' test failed: '.$error->getMessage());
        }
    }

    public function killSwitch(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'enabled' => ['nullable', 'boolean'],
        ]);

        $before = ['ai_kill_switch' => AiSetting::bool('ai_kill_switch', false)];
        $enabled = (bool) ($data['enabled'] ?? false);
        AiSetting::setBool('ai_kill_switch', $enabled);

        $this->audit->record('kill_switch.toggled', 'ai_setting', 'ai_kill_switch', $before, [
            'ai_kill_switch' => $enabled,
        ]);

        return back()->with('success', $enabled
            ? 'Kill switch is active: every AI route now returns 404.'
            : 'Kill switch is off: AI routes follow the feature flags again.');
    }
}
