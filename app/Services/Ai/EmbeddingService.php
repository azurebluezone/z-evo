<?php

namespace App\Services\Ai;

use App\Models\AiEmbedding;
use RuntimeException;

class EmbeddingService
{
    public function dhashFromPath(string $absolutePath): array
    {
        $raw = @file_get_contents($absolutePath);
        $image = $raw === false ? false : @imagecreatefromstring($raw);

        if ($image === false) {
            throw new RuntimeException('image_unreadable');
        }

        $width = 9;
        $height = 8;
        $sample = imagecreatetruecolor($width, $height);
        imagecopyresampled($sample, $image, 0, 0, 0, 0, $width, $height, imagesx($image), imagesy($image));
        imagedestroy($image);

        $vector = [];

        for ($y = 0; $y < $height; $y++) {
            $previous = null;

            for ($x = 0; $x < $width; $x++) {
                $rgb = imagecolorat($sample, $x, $y);
                $gray = (int) round(0.299 * (($rgb >> 16) & 0xFF) + 0.587 * (($rgb >> 8) & 0xFF) + 0.114 * ($rgb & 0xFF));

                if ($previous !== null) {
                    $vector[] = $gray >= $previous ? 1.0 : 0.0;
                }

                $previous = $gray;
            }
        }

        imagedestroy($sample);

        return $vector;
    }

    public function pack(array $vector): string
    {
        if ($vector === []) {
            throw new RuntimeException('empty_vector');
        }

        return pack('g*', ...array_map('floatval', $vector));
    }

    public function unpack(string $blob): array
    {
        if ($blob === '') {
            return [];
        }

        $values = unpack('g*', $blob);

        return $values === false ? [] : array_values($values);
    }

    public function cosine(array $left, array $right): float
    {
        $count = min(count($left), count($right));
        $dot = 0.0;
        $leftNorm = 0.0;
        $rightNorm = 0.0;

        for ($i = 0; $i < $count; $i++) {
            $a = (float) $left[$i];
            $b = (float) $right[$i];
            $dot += $a * $b;
            $leftNorm += $a * $a;
            $rightNorm += $b * $b;
        }

        if ($leftNorm <= 0.0 || $rightNorm <= 0.0) {
            return 0.0;
        }

        return $dot / (sqrt($leftNorm) * sqrt($rightNorm));
    }

    public function store(string $ownerType, int $ownerId, string $model, array $vector, string $checksumSource): AiEmbedding
    {
        return AiEmbedding::updateOrCreate(
            ['owner_type' => $ownerType, 'owner_id' => $ownerId, 'model' => $model],
            [
                'dim' => count($vector),
                'vector_blob' => $this->pack($vector),
                'checksum' => hash('sha256', $ownerType.'|'.$ownerId.'|'.$model.'|'.$checksumSource),
                'indexed_at' => now(),
            ],
        );
    }

    public function nearest(array $query, string $ownerType, int $limit = 5): array
    {
        $rows = AiEmbedding::query()->where('owner_type', $ownerType)->get(['owner_id', 'dim', 'vector_blob']);
        $scores = [];

        foreach ($rows as $row) {
            $vector = $this->unpack((string) $row->vector_blob);

            if (count($vector) !== count($query)) {
                continue;
            }

            $scores[(int) $row->owner_id] = $this->cosine($query, $vector);
        }

        arsort($scores);

        return array_slice($scores, 0, $limit, true);
    }
}
