<?php

namespace App\Console\Commands;

use App\Services\Ai\VisionService;
use Illuminate\Console\Command;

class PruneVisionImages extends Command
{
    protected $signature = 'ai:vision-prune';

    protected $description = 'Delete vision images older than the retention window.';

    public function handle(VisionService $vision): int
    {
        $deleted = $vision->purgeExpired();
        $this->line('VISION_PRUNE_OK deleted='.$deleted);

        return self::SUCCESS;
    }
}
