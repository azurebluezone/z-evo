<?php

namespace App\Console\Commands;

use App\Models\AiRequest;
use App\Services\Ai\VisionService;
use Illuminate\Console\Command;

class AiRetentionPrune extends Command
{
    protected $signature = 'ai:retention-prune {--days= : Request retention window in days}';

    protected $description = 'Delete expired AI request logs and vision images';

    public function handle(VisionService $vision): int
    {
        $days = (int) ($this->option('days') ?: config('ai.retention_days', 90));
        $days = max(1, $days);
        $cutoff = now()->subDays($days);

        $requests = AiRequest::query()->where('created_at', '<', $cutoff)->delete();
        $images = $vision->purgeExpired();

        $this->info('AI_RETENTION_PRUNED requests='.$requests.' images='.$images.' days='.$days);

        return self::SUCCESS;
    }
}
