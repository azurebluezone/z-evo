<?php

namespace App\Services\Ai;

interface ProviderAdapter
{
    public function healthy(): bool;

    public function complete(array $payload, ?callable $onDelta = null): array;
}
