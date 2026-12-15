<?php

namespace App\Jobs;

use App\Models\Product;
use App\Services\Ai\EmbeddingService;
use App\Support\MediaPath;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class IndexProductEmbedding implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 60;

    public function __construct(public int $productId)
    {
        $this->onConnection((string) config('ai.queue_connection', 'sync'));
        $this->onQueue((string) config('ai.queue_name', 'ai'));
    }

    public function handle(EmbeddingService $embeddings): void
    {
        $product = Product::query()->with('images')->find($this->productId);

        if ($product === null) {
            return;
        }

        $raw = $product->images->first()?->image;

        if ($raw === null) {
            return;
        }

        $relative = MediaPath::normalize((string) $raw);

        if ($relative === '' || MediaPath::isRemote($relative)) {
            return;
        }

        $relative = ltrim($relative, '/');

        if (str_starts_with($relative, 'public/')) {
            $relative = substr($relative, 7);
        }

        $absolute = public_path($relative);

        if (! is_file($absolute)) {
            return;
        }

        try {
            $vector = $embeddings->dhashFromPath($absolute);
            $embeddings->store('product_image', (int) $product->id, 'dhash64', $vector, hash_file('sha256', $absolute));
        } catch (Throwable) {
            return;
        }
    }
}
