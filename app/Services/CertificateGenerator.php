<?php

namespace App\Services;

use App\Models\Event;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Writes an attendee's name on the event's certificate template and returns a PNG.
 * Nothing is saved to disk, so a template change applies to every certificate at once.
 */
class CertificateGenerator
{
    // Fonts an admin can choose. Files live in resources/fonts.
    public const FONTS = [
        'noto-sans-bold' => 'NotoSans-Bold.ttf',
        'noto-sans-regular' => 'NotoSans-Regular.ttf',
    ];

    public const DEFAULT_SETTINGS = [
        // Position of the name, in percent of the image width and height
        'x' => 50,
        'y' => 50,
        'font_size' => 48,
        'color' => '#111827',
        // left: x is where the name starts, center: x is the middle, right: x is where it ends
        'align' => 'center',
        // The name is made smaller until it fits inside this percent of the image width
        'max_width' => 80,
        'font' => 'noto-sans-bold',
        // When true, only attendees scanned at one checkpoint or more get a certificate
        'require_scan' => false,
    ];

    private const MIN_FONT_SIZE = 10;

    public static function settingsFor(Event $event): array
    {
        return array_merge(self::DEFAULT_SETTINGS, $event->certificate_settings ?? []);
    }

    public function render(Event $event, string $name): string
    {
        if (! function_exists('imagettftext')) {
            throw new RuntimeException('The GD extension with FreeType support is required to create certificates.');
        }

        $disk = Storage::disk('public');
        $templatePath = $event->certificate_template_path;

        if (! $templatePath || ! $disk->exists($templatePath)) {
            throw new RuntimeException('The certificate template file was not found.');
        }

        $settings = self::settingsFor($event);
        $fontFile = resource_path('fonts/' . (self::FONTS[$settings['font']] ?? self::FONTS['noto-sans-bold']));

        if (! is_file($fontFile)) {
            throw new RuntimeException('The certificate font file is missing: ' . $fontFile);
        }

        $image = @imagecreatefromstring($disk->get($templatePath));

        if ($image === false) {
            throw new RuntimeException('The certificate template could not be read as an image.');
        }

        if (! imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }

        imagesavealpha($image, true);

        $imageWidth = imagesx($image);
        $imageHeight = imagesy($image);
        $text = $this->cleanName($name);

        // Shrink the font until the name fits inside the allowed width
        $maxTextWidth = $imageWidth * ((float) $settings['max_width'] / 100);
        $fontSize = (float) $settings['font_size'];
        $box = imagettfbbox($fontSize, 0, $fontFile, $text);

        while ($this->boxWidth($box) > $maxTextWidth && $fontSize > self::MIN_FONT_SIZE) {
            $fontSize--;
            $box = imagettfbbox($fontSize, 0, $fontFile, $text);
        }

        $textWidth = $this->boxWidth($box);
        $boxLeft = min($box[0], $box[6]);
        $boxTop = min($box[5], $box[7]);
        $boxBottom = max($box[1], $box[3]);

        $targetX = $imageWidth * ((float) $settings['x'] / 100);
        $targetY = $imageHeight * ((float) $settings['y'] / 100);

        $startX = match ($settings['align']) {
            'left' => $targetX - $boxLeft,
            'right' => $targetX - $textWidth - $boxLeft,
            default => $targetX - ($textWidth / 2) - $boxLeft,
        };

        // y is the vertical middle of the text, GD needs the baseline
        $baselineY = $targetY - (($boxTop + $boxBottom) / 2);

        [$red, $green, $blue] = sscanf(ltrim($settings['color'], '#'), '%02x%02x%02x');
        $color = imagecolorallocate($image, $red, $green, $blue);

        imagettftext(
            $image,
            $fontSize,
            0,
            (int) round($startX),
            (int) round($baselineY),
            $color,
            $fontFile,
            $text
        );

        ob_start();
        imagepng($image, null, 6);
        $png = (string) ob_get_clean();

        imagedestroy($image);

        return $png;
    }

    private function boxWidth(array $box): float
    {
        return max($box[2], $box[4]) - min($box[0], $box[6]);
    }

    private function cleanName(string $name): string
    {
        // Remove control characters and extra spaces
        $clean = preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?? '';
        $clean = trim(preg_replace('/\s+/u', ' ', $clean) ?? '');

        return $clean !== '' ? mb_substr($clean, 0, 100) : 'Attendee';
    }
}