<?php

namespace App\Jobs;

use App\Models\AiRequest;
use App\Services\Ai\VisualSearchService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class RunVisualQuery implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 90;

    public function __construct(public string $requestUid)
    {
        $this->onConnection((string) config('ai.queue_connection', 'sync'));
        $this->onQueue((string) config('ai.queue_name', 'ai'));
    }

    public function handle(VisualSearchService $service): void
    {
        $row = AiRequest::where('request_uid', $this->requestUid)->first();

        if ($row === null || in_array($row->status, ['done', 'failed', 'cancelled'], true)) {
            return;
        }

        $service->process($row);
    }
}
