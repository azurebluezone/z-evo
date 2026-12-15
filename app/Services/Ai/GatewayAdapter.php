<?php

namespace App\Services\Ai;

class GatewayAdapter implements ProviderAdapter
{
    public function __construct(private GatewayClient $client)
    {
    }

    public function healthy(): bool
    {
        return $this->client->health();
    }

    public function complete(array $payload, ?callable $onDelta = null): array
    {
        return $this->client->chat($payload, $onDelta);
    }
}
