<?php

namespace App\Services\Ai;

use App\Models\AiProviderSetting;
use Throwable;

/**
 * Finds OpenAI-compatible providers declared in the local .env file.
 *
 * The rule is generic: a provider is a {PREFIX}_BASE_URL plus an optional
 * {PREFIX}_API_KEY or {PREFIX}_TOKEN. There is no vendor switch, so any new
 * standard provider is picked up by adding the two environment keys.
 */
class EnvProviderDiscovery
{
    /**
     * Read .env into key => value. Values stay in memory and are never printed.
     *
     * @return array<string,string>
     */
    public function parse(): array
    {
        $path = base_path('.env');

        if (! is_file($path)) {
            return [];
        }

        $values = [];

        foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $line = trim($line);

            if ($line === '' || str_starts_with($line, '#') || ! str_contains($line, '=')) {
                continue;
            }

            [$key, $value] = explode('=', $line, 2);
            $key = trim($key);
            $value = trim($value);

            if ($value !== '' && ($value[0] === '"' || $value[0] === "'")) {
                $value = trim($value, "\"'");
            }

            $values[$key] = $value;
        }

        return $values;
    }

    /**
     * @param array<string,string>|null $values
     * @return array<int,array{slug:string,name:string,base_url:string,api_key:?string}>
     */
    public function discover(?array $values = null): array
    {
        $values ??= $this->parse();
        $found = [];

        // Keys that end in _BASE_URL but are not an AI provider endpoint.
        $skip = ['APP', 'ASSET', 'VITE', 'SESSION', 'CACHE', 'DB', 'MAIL', 'LOG', 'FILESYSTEM'];

        foreach ($values as $key => $value) {
            if (! preg_match('/^(.*?)_BASE_URL$/', (string) $key, $match)) {
                continue;
            }

            $prefix = $match[1];

            if (in_array($prefix, $skip, true) || trim($value) === '') {
                continue;
            }

            $apiKey = $this->findKey($values, $prefix);

            $found[$prefix] = [
                'slug' => $prefix,
                'name' => $this->nameFor($prefix),
                'base_url' => $this->normalizeBase($value),
                'api_key' => $apiKey,
            ];
        }

        return array_values($found);
    }

    /**
     * @param array<int,array{slug:string,name:string,base_url:string,api_key:?string}>|null $providers
     * @return array{created:int,existing:int,ids:array<int,int>}
     */
    public function sync(?array $providers = null): array
    {
        $providers ??= $this->discover();
        $created = 0;
        $existing = 0;
        $ids = [];

        foreach ($providers as $provider) {
            $row = AiProviderSetting::query()->where('base_url', $provider['base_url'])->first();

            if ($row === null) {
                $row = new AiProviderSetting();
                $row->fill([
                    'name' => $provider['name'],
                    'provider' => 'env',
                    'base_url' => $provider['base_url'],
                    'model' => (string) config('ai.model', 'auto'),
                    'temperature' => 0.7,
                    'max_tokens' => 1024,
                    'is_active' => false,
                    'is_default' => false,
                ]);

                if ($provider['api_key'] !== null) {
                    $row->api_key = $provider['api_key'];
                }

                try {
                    $row->save();
                    $created++;
                } catch (Throwable) {
                    // A malformed env value must not abort the whole sync.
                    $row = null;
                }
            } else {
                $existing++;
            }

            if ($row !== null) {
                $ids[] = (int) $row->id;
            }
        }

        return ['created' => $created, 'existing' => $existing, 'ids' => $ids];
    }

    private function findKey(array $values, string $prefix): ?string
    {
        foreach ([$prefix.'_API_KEY', $prefix.'_TOKEN'] as $exact) {
            if (isset($values[$exact]) && trim((string) $values[$exact]) !== '') {
                return trim((string) $values[$exact]);
            }
        }

        // AI_GATEWAY_TOKEN style: any <PREFIX>_*_TOKEN / <PREFIX>_*_API_KEY.
        foreach ($values as $key => $value) {
            if (str_starts_with((string) $key, $prefix.'_')
                && preg_match('/_(API_KEY|TOKEN)$/', (string) $key) === 1
                && trim((string) $value) !== '') {
                return trim((string) $value);
            }
        }

        return null;
    }

    private function normalizeBase(string $base): string
    {
        $base = rtrim(trim($base), '/');
        $path = trim((string) parse_url($base, PHP_URL_PATH), '/');

        // An OpenAI-compatible base needs a version path; a bare host is
        // completed to /v1 exactly like the provider form does.
        return $path === '' ? $base.'/v1' : $base;
    }

    private function nameFor(string $prefix): string
    {
        if ($prefix === 'AI') {
            return 'Our API (env)';
        }

        return ucfirst(strtolower($prefix)).' (env)';
    }
}
