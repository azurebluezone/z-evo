<?php

namespace App\Console\Commands;

use App\Jobs\IndexProductEmbedding;
use App\Models\Product;
use Illuminate\Console\Command;

class ReindexEmbeddings extends Command
{
    protected $signature = 'ai:reindex-embeddings {--chunk=500}';

    protected $description = 'Reindex product image embeddings in chunks.';

    public function handle(): int
    {
        $chunk = max(1, (int) $this->option('chunk'));
        $count = 0;

        Product::query()->where('status', 1)->select('id')->chunkById($chunk, function ($products) use (&$count): void {
            foreach ($products as $product) {
                IndexProductEmbedding::dispatchSync((int) $product->id);
                $count++;
            }
        });

        $this->line('REINDEX_EMBEDDINGS_OK count='.$count);

        return self::SUCCESS;
    }
}
