<?php

namespace App\Services\Ai;

use App\Models\AiAction;
use App\Models\AiRequest;
use InvalidArgumentException;

/**
 * Provider-originated actions never execute directly. A model can only ask
 * for an allowed write, and that request waits as a pending admin approval.
 */
class AiActionProposalService
{
    public function propose(string $type, array $payload, ?AiRequest $request = null): AiAction
    {
        if (! in_array($type, AiActionExecutor::ALLOWED, true)) {
            throw new InvalidArgumentException('action_not_allowed');
        }

        if (! is_array($payload) || $payload === []) {
            throw new InvalidArgumentException('action_payload_invalid');
        }

        return AiAction::query()->create([
            'action_type' => $type,
            'payload_json' => $payload,
            'request_id' => $request?->id,
            'status' => 'pending',
        ]);
    }

    /**
     * The approval screen has to say what will happen in shop language, not
     * only print a JSON blob. One summarizer for both the queue and the
     * confirmation page keeps the two screens in agreement.
     *
     * @return array{title:string,lines:array<int,string>}
     */
    public function summarize(AiAction $action): array
    {
        $payload = is_array($action->payload_json) ? $action->payload_json : [];

        if ($action->action_type === 'create_coupon') {
            $code = strtoupper(trim((string) ($payload['code'] ?? '')));
            $type = (string) ($payload['type'] ?? 'percent') === 'fixed' ? 'fixed' : 'percent';
            $value = (float) ($payload['value'] ?? 0);

            $amount = $type === 'percent'
                ? rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.').'% off'
                : number_format($value, 2).' BDT off';

            $lines = [$amount];

            if ((float) ($payload['min_amount'] ?? 0) > 0) {
                $lines[] = 'Minimum spend '.number_format((float) $payload['min_amount'], 2).' BDT';
            }

            if ((int) ($payload['usage_limit'] ?? 0) > 0) {
                $lines[] = 'Limited to '.(int) $payload['usage_limit'].' uses';
            }

            if (! empty($payload['end_at'])) {
                $lines[] = 'Expires '.$payload['end_at'];
            }

            return [
                'title' => 'Coupon '.($code !== '' ? $code : '(code missing)'),
                'lines' => $lines,
            ];
        }

        return [
            'title' => ucfirst(str_replace('_', ' ', $action->action_type)),
            'lines' => [],
        ];
    }
}
