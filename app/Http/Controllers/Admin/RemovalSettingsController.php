<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BackgroundRemovalSetting;
use App\Models\RemovalAttemptLog;
use App\Models\RemovalProvider;
use App\Services\RemovalProviderChain;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Toastr;

/**
 * Removal Settings: the row-based external provider list for background
 * removal. The local PHP route is not configured here; this page only manages
 * the ordered fallback rows and their audit trail.
 */
class RemovalSettingsController extends Controller
{
    public function __construct(private RemovalProviderChain $chain) {}

    public function index()
    {
        return view('backEnd.removal-settings.index', [
            'providers' => RemovalProvider::query()->ordered()->get(),
            'logs' => RemovalAttemptLog::query()->latest('id')->limit(20)->get(),
            'testResult' => session('removal_test'),
            'settings' => BackgroundRemovalSetting::current(),
            'types' => RemovalProvider::TYPES,
        ]);
    }

    public function create()
    {
        return view('backEnd.removal-settings.form', [
            'provider' => new RemovalProvider([
                'enabled' => true,
                'sort_order' => $this->nextSortOrder(),
                'timeout_seconds' => 45,
            ]),
        ]);
    }

    public function store(Request $request)
    {
        RemovalProvider::query()->create($this->validated($request));

        Toastr::success('Removal provider saved', 'Saved');

        return redirect()->route('admin.removal-settings.index');
    }

    public function edit(RemovalProvider $provider)
    {
        return view('backEnd.removal-settings.form', [
            'provider' => $provider,
        ]);
    }

    public function update(Request $request, RemovalProvider $provider)
    {
        $data = $this->validated($request, $provider);

        // A blank key field means "keep the saved key": the page never shows
        // the key, so it cannot round-trip it. fill() leaves it untouched when
        // the key is absent from $data.
        $provider->fill($data)->save();

        Toastr::success('Removal provider updated', 'Saved');

        return redirect()->route('admin.removal-settings.index');
    }

    public function destroy(RemovalProvider $provider)
    {
        $name = $provider->name;
        $provider->delete();

        Toastr::success($name.' was removed from the chain', 'Deleted');

        return redirect()->route('admin.removal-settings.index');
    }

    public function toggle(RemovalProvider $provider)
    {
        $provider->enabled = ! $provider->enabled;
        $provider->save();

        Toastr::success($provider->name.' is now '.($provider->enabled ? 'enabled' : 'disabled'), 'Updated');

        return redirect()->route('admin.removal-settings.index');
    }

    public function test(Request $request, RemovalProvider $provider)
    {
        $result = $this->chain->testProvider($provider);

        if ($request->expectsJson()) {
            return response()->json($result, $result['ok'] ? 200 : 422);
        }

        return redirect()->route('admin.removal-settings.index')->with('removal_test', [
            'provider' => $provider->name,
            'ok' => $result['ok'],
            'message' => $result['message'],
        ]);
    }

    private function validated(Request $request, ?RemovalProvider $provider = null): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:80',
            'base_url' => 'required|url|max:255',
            'api_key' => 'nullable|string|max:2000',
        ]);

        if (str_contains($data['base_url'], '?') || str_contains($data['base_url'], '#')) {
            throw ValidationException::withMessages([
                'base_url' => 'Enter the root address only; the query string is added by the code.',
            ]);
        }

        $data['base_url'] = rtrim($data['base_url'], '/');

        // The form carries three fields; the request shape is derived here so
        // the admin never picks a header, sort position or timeout.
        $type = RemovalProvider::typeFromBaseUrl($data['base_url']);
        $data['provider_type'] = $type;
        $data['header_name'] = RemovalProvider::defaultHeaderFor($type);
        $data['timeout_seconds'] = 45;
        $data['sort_order'] = $provider?->sort_order ?? $this->nextSortOrder();
        $data['enabled'] = $provider?->enabled ?? true;

        if (array_key_exists('api_key', $data) && trim((string) $data['api_key']) === '') {
            unset($data['api_key']);
        }

        return $data;
    }

    private function nextSortOrder(): int
    {
        return ((int) RemovalProvider::query()->max('sort_order')) + 10;
    }
}
