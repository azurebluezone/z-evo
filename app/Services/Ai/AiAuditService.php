<?php

namespace App\Services\Ai;

use App\Models\AiAuditLog;

class AiAuditService
{
    public function record(
        string $action,
        ?string $targetType = null,
        int|string|null $targetId = null,
        array $before = [],
        array $after = []
    ): AiAuditLog {
        return AiAuditLog::query()->create([
            'actor_id' => auth()->id(),
            'action' => $action,
            'target_type' => $targetType,
            'target_id' => $targetId === null ? null : (string) $targetId,
            'before_json' => $before === [] ? null : $before,
            'after_json' => $after === [] ? null : $after,
            'ip_hash' => request()->ip() ? hash('sha256', (string) request()->ip()) : null,
        ]);
    }
}
