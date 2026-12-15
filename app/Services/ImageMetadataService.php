<?php

namespace App\Services;

use Illuminate\Support\Str;

/**
 * Builds attachment text from the image itself.
 *
 * Evidence order: embedded IPTC and XMP text first, then EXIF text, then GD
 * basics (format, pixel size, orientation, dominant colour). The stored file
 * name is never used as a title.
 *
 * GPS coordinates are deliberately never read.
 */
class ImageMetadataService
{
    /**
     * @return array{title:string,alt_text:string,caption:string,description:string}
     */
    public static function derive(string $absolutePath): array
    {
        $info = @getimagesize($absolutePath) ?: null;
        $mime = $info['mime'] ?? (@mime_content_type($absolutePath) ?: null);
        $format = self::format($mime, $absolutePath);
        $width = $info ? (int) $info[0] : 0;
        $height = $info ? (int) $info[1] : 0;
        $orientation = self::orientation($width, $height);

        $iptc = self::iptc($info, $absolutePath);
        $xmp = self::xmp($absolutePath);
        $exif = self::exif($absolutePath);
        $colour = self::dominantColour($absolutePath, $mime);

        $size = $width > 0 && $height > 0 ? $width.' by '.$height.' pixels' : '';
        $colourName = $colour['name'] ?? '';
        $colourHex = $colour['hex'] ?? '';

        $typeLabel = trim(
            Str::ucfirst($orientation)
            .($format !== '' ? ' '.$format : '')
            .' image'
        );

        $shape = trim(($colourName !== '' ? $colourName.' ' : '').$typeLabel);

        $embeddedTitle = self::first(
            $iptc['object_name'],
            $iptc['headline'],
            $xmp['title'],
            $exif['description'],
        );

        $title = Str::limit(self::clean($embeddedTitle !== '' ? $embeddedTitle : $shape), 150, '');

        $altParts = [$typeLabel];
        if ($size !== '') {
            $altParts[] = $size;
        }
        if ($colourName !== '') {
            $altParts[] = 'mostly '.$colourName;
        }
        $alt = self::clean(implode(', ', $altParts));

        $embeddedLong = self::first($iptc['caption'], $xmp['description'], $exif['description']);

        $caption = $embeddedLong !== ''
            ? $embeddedLong
            : $shape.($size !== '' ? ' ('.$size.')' : '');
        $caption = Str::limit(self::clean($caption), 255, '');

        $descriptionParts = [];
        if ($embeddedLong !== '') {
            $descriptionParts[] = rtrim($embeddedLong, '.');
        }
        $descriptionParts[] = $typeLabel;
        if ($size !== '') {
            $descriptionParts[] = $size;
        }
        if ($colourName !== '') {
            $descriptionParts[] = 'dominant colour '.$colourName.($colourHex !== '' ? ' ('.$colourHex.')' : '');
        }
        if ($iptc['keywords'] !== []) {
            $descriptionParts[] = 'keywords: '.implode(', ', array_slice($iptc['keywords'], 0, 8));
        }
        if ($exif['camera'] !== '') {
            $descriptionParts[] = 'camera: '.$exif['camera'];
        }
        if ($exif['date'] !== '') {
            $descriptionParts[] = 'captured '.$exif['date'];
        }

        $description = self::clean(implode('. ', $descriptionParts)).'.';

        return [
            'title' => $title !== '' ? $title : 'Image',
            'alt_text' => Str::limit($alt, 255, ''),
            'caption' => $caption !== '' ? $caption : 'Image',
            'description' => Str::limit($description !== '.' ? $description : 'Image', 2000, ''),
        ];
    }

    private static function format(?string $mime, string $path): string
    {
        $map = [
            'image/jpeg' => 'JPEG',
            'image/png' => 'PNG',
            'image/webp' => 'WebP',
            'image/gif' => 'GIF',
            'image/svg+xml' => 'SVG',
            'image/avif' => 'AVIF',
            'image/bmp' => 'BMP',
            'image/tiff' => 'TIFF',
        ];

        if ($mime !== null && isset($map[$mime])) {
            return $map[$mime];
        }

        $extension = strtoupper(pathinfo($path, PATHINFO_EXTENSION));

        return $extension === 'JPG' ? 'JPEG' : $extension;
    }

    private static function orientation(int $width, int $height): string
    {
        if ($width <= 0 || $height <= 0) {
            return '';
        }

        if ($width > $height) {
            return 'landscape';
        }

        if ($height > $width) {
            return 'portrait';
        }

        return 'square';
    }

    /**
     * @return array{object_name:string,headline:string,caption:string,keywords:array<int,string>}
     */
    private static function iptc(?array $info, string $path): array
    {
        $empty = ['object_name' => '', 'headline' => '', 'caption' => '', 'keywords' => []];

        if (! function_exists('iptcparse')) {
            return $empty;
        }

        // Some writers only expose IPTC through APP13, others embed the block
        // in a way getimagesize() does not surface; iptcparse() reads the raw
        // JPEG bytes in both cases. The block sits near the file start.
        $block = $info['APP13'] ?? null;

        if ($block === null) {
            $block = @file_get_contents($path, false, null, 0, 262144) ?: null;
        }

        if ($block === null) {
            return $empty;
        }

        $parsed = @iptcparse($block);

        if (! is_array($parsed)) {
            return $empty;
        }

        $read = static fn (string $tag): string => isset($parsed[$tag][0])
            ? self::clean((string) $parsed[$tag][0])
            : '';

        $keywords = [];

        foreach ($parsed['2#025'] ?? [] as $keyword) {
            $keyword = self::clean((string) $keyword);

            if ($keyword !== '') {
                $keywords[] = $keyword;
            }
        }

        return [
            'object_name' => $read('2#005'),
            'headline' => $read('2#105'),
            'caption' => $read('2#120'),
            'keywords' => $keywords,
        ];
    }

    /**
     * @return array{title:string,description:string}
     */
    private static function xmp(string $path): array
    {
        $empty = ['title' => '', 'description' => ''];

        $raw = @file_get_contents($path, false, null, 0, 262144);

        if ($raw === false || strpos($raw, 'http://ns.adobe.com/xap/1.0/') === false) {
            return $empty;
        }

        return [
            'title' => self::xmpValue($raw, 'dc:title'),
            'description' => self::xmpValue($raw, 'dc:description'),
        ];
    }

    private static function xmpValue(string $raw, string $tag): string
    {
        $quoted = preg_quote($tag, '#');

        if (! preg_match('#<'.$quoted.'\b[^>]*>(.*?)</'.$quoted.'>#si', $raw, $outer)) {
            return '';
        }

        $body = $outer[1];

        if (preg_match('#<rdf:li\b[^>]*>(.*?)</rdf:li>#si', $body, $inner)) {
            $body = $inner[1];
        }

        $text = html_entity_decode(strip_tags($body), ENT_QUOTES | ENT_XML1, 'UTF-8');

        return self::clean($text);
    }

    /**
     * @return array{description:string,camera:string,date:string}
     */
    private static function exif(string $path): array
    {
        $empty = ['description' => '', 'camera' => '', 'date' => ''];

        if (! function_exists('exif_read_data')) {
            return $empty;
        }

        $data = @exif_read_data($path, null, true);

        if (! is_array($data)) {
            return $empty;
        }

        $ifd0 = is_array($data['IFD0'] ?? null) ? $data['IFD0'] : [];
        $exif = is_array($data['EXIF'] ?? null) ? $data['EXIF'] : [];

        $description = self::clean(
            ($ifd0['ImageDescription'] ?? '')
            ?: self::exifText($exif['UserComment'] ?? '')
        );

        $camera = trim(
            self::clean($ifd0['Make'] ?? '').' '.self::clean($ifd0['Model'] ?? '')
        );

        $date = self::clean($exif['DateTimeOriginal'] ?? ($ifd0['DateTime'] ?? ''));

        return [
            'description' => $description,
            'camera' => $camera,
            'date' => $date,
        ];
    }

    private static function exifText(mixed $value): string
    {
        if (! is_string($value) || $value === '') {
            return '';
        }

        $encoding = substr($value, 0, 8);
        $text = substr($value, 8);

        if (str_starts_with($encoding, 'UNICODE')) {
            $converted = @mb_convert_encoding($text, 'UTF-8', 'UCS-2');

            return is_string($converted) ? $converted : '';
        }

        if (str_starts_with($encoding, 'ASCII')) {
            return $text;
        }

        return $value;
    }

    /**
     * @return array{name:string,hex:string}|array{}
     */
    private static function dominantColour(string $path, ?string $mime): array
    {
        if ($mime === null || ! str_starts_with($mime, 'image/') || $mime === 'image/svg+xml') {
            return [];
        }

        if (! function_exists('imagecreatefromstring')) {
            return [];
        }

        $raw = @file_get_contents($path);

        if ($raw === false) {
            return [];
        }

        $image = @imagecreatefromstring($raw);

        if (! $image) {
            return [];
        }

        if (function_exists('imagepalettetotruecolor') && ! imageistruecolor($image)) {
            @imagepalettetotruecolor($image);
        }

        $sampleWidth = max(1, min(16, imagesx($image)));
        $sampleHeight = max(1, min(16, imagesy($image)));
        $scaled = @imagescale($image, $sampleWidth, $sampleHeight);
        $sample = $scaled !== false ? $scaled : $image;

        $red = $green = $blue = 0;
        $count = 0;
        $width = imagesx($sample);
        $height = imagesy($sample);

        for ($x = 0; $x < $width; $x++) {
            for ($y = 0; $y < $height; $y++) {
                $rgba = imagecolorat($sample, $x, $y);
                $alpha = ($rgba >> 24) & 0x7F;

                if ($alpha > 100) {
                    continue;
                }

                $red += ($rgba >> 16) & 0xFF;
                $green += ($rgba >> 8) & 0xFF;
                $blue += $rgba & 0xFF;
                $count++;
            }
        }

        if ($scaled !== false && $scaled !== $image) {
            imagedestroy($scaled);
        }
        imagedestroy($image);

        if ($count === 0) {
            return [];
        }

        $red = (int) round($red / $count);
        $green = (int) round($green / $count);
        $blue = (int) round($blue / $count);

        return [
            'name' => self::colourName($red, $green, $blue),
            'hex' => sprintf('#%02X%02X%02X', $red, $green, $blue),
        ];
    }

    private static function colourName(int $red, int $green, int $blue): string
    {
        $r = $red / 255;
        $g = $green / 255;
        $b = $blue / 255;

        $max = max($r, $g, $b);
        $min = min($r, $g, $b);
        $lightness = ($max + $min) / 2;
        $delta = $max - $min;

        if ($delta < 0.08) {
            if ($lightness > 0.85) {
                return 'White';
            }

            if ($lightness < 0.15) {
                return 'Black';
            }

            return $lightness > 0.6 ? 'Light grey' : 'Grey';
        }

        $saturation = $lightness > 0.5
            ? $delta / (2 - $max - $min)
            : $delta / ($max + $min);

        if ($saturation < 0.15) {
            return $lightness > 0.5 ? 'Light grey' : 'Dark grey';
        }

        if ($max === $r) {
            $hue = fmod(($g - $b) / $delta, 6);
        } elseif ($max === $g) {
            $hue = ($b - $r) / $delta + 2;
        } else {
            $hue = ($r - $g) / $delta + 4;
        }

        $hue = fmod($hue * 60 + 360, 360);

        return match (true) {
            $hue < 15 || $hue >= 345 => 'Red',
            $hue < 45 => 'Orange',
            $hue < 70 => 'Yellow',
            $hue < 170 => 'Green',
            $hue < 200 => 'Teal',
            $hue < 255 => 'Blue',
            $hue < 290 => 'Purple',
            default => 'Pink',
        };
    }

    private static function first(string ...$values): string
    {
        foreach ($values as $value) {
            $value = self::clean($value);

            if ($value !== '') {
                return $value;
            }
        }

        return '';
    }

    private static function clean(?string $value): string
    {
        if ($value === null) {
            return '';
        }

        $value = str_replace("\0", '', $value);

        if ($value !== '' && ! mb_check_encoding($value, 'UTF-8')) {
            $value = mb_convert_encoding($value, 'UTF-8', 'Windows-1252');
        }

        $collapsed = preg_replace('/\s+/u', ' ', $value);

        return trim(is_string($collapsed) ? $collapsed : $value);
    }
}
