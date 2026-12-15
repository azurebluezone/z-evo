<?php

namespace App\Services\Ai;

use App\Models\AiAction;
use App\Models\Coupon;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use RuntimeException;

class AiActionExecutor
{
    public const ALLOWED = ['create_coupon'];

    public function execute(AiAction $action): array
    {
        if ($action->status !== 'approved') {
            throw new RuntimeException('action_not_approved');
        }

        if (! in_array($action->action_type, self::ALLOWED, true)) {
            throw new RuntimeException('action_not_allowed');
        }

        return match ($action->action_type) {
            'create_coupon' => $this->createCoupon((array) $action->payload_json),
            default => throw new RuntimeException('action_not_allowed'),
        };
    }

    private function createCoupon(array $payload): array
    {
        $code = strtoupper(trim((string) ($payload['code'] ?? '')));

        if (preg_match('/^[A-Z0-9\-]{4,32}$/', $code) !== 1) {
            throw new InvalidArgumentException('coupon_code_invalid');
        }

        if (Coupon::query()->where('code', $code)->exists()) {
            throw new InvalidArgumentException('coupon_code_exists');
        }

        $type = (string) ($payload['type'] ?? 'percent');

        if (! in_array($type, ['percent', 'fixed'], true)) {
            throw new InvalidArgumentException('coupon_type_invalid');
        }

        $value = (float) ($payload['value'] ?? 0);

        if ($value <= 0) {
            throw new InvalidArgumentException('coupon_value_invalid');
        }

        $coupon = Coupon::query()->create([
            'code' => $code,
            'type' => $type,
            'value' => $value,
            'min_amount' => (float) ($payload['min_amount'] ?? 0),
            'max_discount' => (float) ($payload['max_discount'] ?? 0),
            'start_at' => isset($payload['start_at']) ? Carbon::parse((string) $payload['start_at']) : null,
            'end_at' => isset($payload['end_at']) ? Carbon::parse((string) $payload['end_at']) : null,
            'usage_limit' => (int) ($payload['usage_limit'] ?? 0),
            'used_count' => 0,
            'status' => 1,
        ]);

        return ['coupon_id' => $coupon->id, 'code' => $coupon->code];
    }
}
