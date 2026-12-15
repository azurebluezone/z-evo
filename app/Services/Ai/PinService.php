<?php

namespace App\Services\Ai;

use Illuminate\Http\Request;

class PinService
{
    public function mint(Request $request): string
    {
        $state = $request->session()->get('ai.pin');

        if (
            is_array($state)
            && isset($state['pin'], $state['expires_at'], $state['session'])
            && $state['expires_at'] > time()
            && hash_equals((string) $state['session'], $request->session()->getId())
        ) {
            return (string) $state['pin'];
        }

        $pin = 'pin_'.bin2hex(random_bytes(16));

        $request->session()->put('ai.pin', [
            'pin' => $pin,
            'expires_at' => time() + (int) config('ai.pin_ttl', 900),
            'session' => $request->session()->getId(),
        ]);

        return $pin;
    }

    public function verify(Request $request, string $pin): bool
    {
        $state = $request->session()->get('ai.pin');

        return is_array($state)
            && isset($state['pin'], $state['expires_at'])
            && $state['expires_at'] > time()
            && hash_equals((string) $state['pin'], $pin);
    }
}
