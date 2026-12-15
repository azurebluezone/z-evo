<?php

namespace App\Services\Ai;

use App\Models\AiAction;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use RuntimeException;

class AiApprovalToken
{
    private const TTL_MINUTES = 30;

    public function issue(AiAction $action): string
    {
        $expires = now()->addMinutes(self::TTL_MINUTES);
        $nonce = Str::random(48);
        $payload = $action->id.'|'.$expires->getTimestamp().'|'.$nonce;
        $token = base64_encode($payload.'|'.$this->signature($payload));

        $action->forceFill([
            'status' => 'approved',
            'approved_by' => auth()->id(),
            'approved_at' => now(),
            'approval_token_hash' => hash('sha256', $token),
            'approval_expires_at' => $expires,
            'approval_used_at' => null,
            'reject_reason' => null,
        ])->save();

        return $token;
    }

    public function verify(AiAction $action, string $token): bool
    {
        if ($action->status !== 'approved' || $action->approval_used_at !== null) {
            return false;
        }

        if ($action->approval_expires_at === null || Carbon::now()->greaterThan($action->approval_expires_at)) {
            return false;
        }

        $decoded = base64_decode($token, true);

        if (! is_string($decoded) || substr_count($decoded, '|') < 3) {
            return false;
        }

        [$id, $expires, $nonce, $signature] = explode('|', $decoded, 4);
        $payload = $id.'|'.$expires.'|'.$nonce;

        if ((int) $id !== (int) $action->id) {
            return false;
        }

        if (! hash_equals($this->signature($payload), $signature)) {
            return false;
        }

        return hash_equals((string) $action->approval_token_hash, hash('sha256', $token));
    }

    public function consume(AiAction $action): void
    {
        $action->forceFill([
            'approval_used_at' => now(),
            'approval_token_hash' => null,
        ])->save();
    }

    private function signature(string $payload): string
    {
        return hash_hmac('sha256', $payload, (string) config('app.key'));
    }
}
