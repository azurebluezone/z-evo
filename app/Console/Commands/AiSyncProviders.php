<?php

namespace App\Console\Commands;

use App\Services\Ai\EnvProviderDiscovery;
use Illuminate\Console\Command;

class AiSyncProviders extends Command
{
    protected $signature = 'ai:sync-providers';

    protected $description = 'Detect OpenAI-compatible providers declared in .env and add the missing rows';

    public function handle(EnvProviderDiscovery $discovery): int
    {
        $providers = $discovery->discover();
        $result = $discovery->sync($providers);

        foreach ($providers as $provider) {
            // Names and base URLs only. A key is reported as set/none, never printed.
            $this->line(sprintf(
                '- %s %s key=%s',
                $provider['name'],
                $provider['base_url'],
                $provider['api_key'] !== null ? 'set' : 'none'
            ));
        }

        $this->line(sprintf(
            'ENV_SYNC_OK detected=%d created=%d existing=%d',
            count($providers),
            $result['created'],
            $result['existing']
        ));

        return self::SUCCESS;
    }
}
