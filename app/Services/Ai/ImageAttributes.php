<?php

namespace App\Services\Ai;

use RuntimeException;

class ImageAttributes
{
    public function analyze(string $absolutePath): array
    {
        $raw = @file_get_contents($absolutePath);
        $image = $raw === false ? false : @imagecreatefromstring($raw);

        if ($image === false) {
            throw new RuntimeException('image_unreadable');
        }

        $width = imagesx($image);
        $height = imagesy($image);
        $sampleWidth = 48;
        $sampleHeight = 48;
        $sample = imagecreatetruecolor($sampleWidth, $sampleHeight);
        imagecopyresampled($sample, $image, 0, 0, 0, 0, $sampleWidth, $sampleHeight, $width, $height);

        $counts = [];
        $total = 0;
        $edge = 0;
        $previous = null;

        for ($y = 0; $y < $sampleHeight; $y++) {
            for ($x = 0; $x < $sampleWidth; $x++) {
                $rgb = imagecolorat($sample, $x, $y);
                $red = ($rgb >> 16) & 0xFF;
                $green = ($rgb >> 8) & 0xFF;
                $blue = $rgb & 0xFF;
                $gray = (int) round(0.299 * $red + 0.587 * $green + 0.114 * $blue);

                if ($previous !== null) {
                    $edge += abs($gray - $previous);
                }

                $previous = $gray;
                $total++;
                $name = $this->name($red, $green, $blue);

                if ($name === null) {
                    continue;
                }

                $counts[$name] = ($counts[$name] ?? 0) + 1;
            }
        }

        imagedestroy($sample);
        imagedestroy($image);

        arsort($counts);
        $color = $counts === [] ? null : (string) array_key_first($counts);
        $best = $counts === [] ? 0 : (int) reset($counts);
        $confidence = $total > 0 ? min(1.0, ($best / max(1, $total)) * 2.5) : 0.0;
        $edgeDensity = $total > 1 ? $edge / ($total - 1) / 255 : 0.0;

        return [
            'type' => 'image',
            'color' => $color,
            'pattern' => $edgeDensity > 0.12 ? 'patterned' : 'solid',
            'style' => null,
            'category_guess' => null,
            'confidence' => round($confidence, 3),
            'source' => 'local_pixels',
            'aspect_ratio' => $height > 0 ? round($width / $height, 3) : null,
        ];
    }

    private function name(int $red, int $green, int $blue): ?string
    {
        $max = max($red, $green, $blue);
        $min = min($red, $green, $blue);
        $delta = $max - $min;
        $lightness = ($max + $min) / 2;
        $saturation = $delta === 0 ? 0.0 : ($lightness > 127 ? $delta / (510 - $max) : $delta / $max);

        if ($lightness < 22) {
            return 'black';
        }

        if ($lightness > 242 && $saturation < 0.10) {
            return 'white';
        }

        if ($saturation < 0.08) {
            return $lightness > 190 ? 'beige' : 'gray';
        }

        if ($max === $red) {
            $hue = (($green - $blue) / $delta) % 6;
        } elseif ($max === $green) {
            $hue = (($blue - $red) / $delta) + 2;
        } else {
            $hue = (($red - $green) / $delta) + 4;
        }

        $hue = ($hue * 60 + 360) % 360;

        if ($hue < 15 || $hue >= 345) {
            return $lightness > 150 ? 'pink' : 'red';
        }

        if ($hue < 45) {
            return $lightness < 90 ? 'brown' : 'orange';
        }

        if ($hue < 70) {
            return 'yellow';
        }

        if ($hue < 160) {
            return 'green';
        }

        if ($hue < 195) {
            return 'teal';
        }

        if ($hue < 250) {
            return $lightness < 80 ? 'navy' : 'blue';
        }

        if ($hue < 290) {
            return 'purple';
        }

        return $lightness > 150 ? 'pink' : 'red';
    }
}
