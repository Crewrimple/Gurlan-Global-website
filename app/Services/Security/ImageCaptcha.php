<?php

namespace App\Services\Security;

use GdImage;
use Illuminate\Support\Facades\Session;
use RuntimeException;

/**
 * Self-hosted image captcha: the server draws a short distorted code, keeps a hash of it in the
 * visitor's session and checks the typed answer once (a code can never be reused).
 */
class ImageCaptcha
{
    public const SESSION_KEY = 'contact.captcha';

    public const LIFETIME_MINUTES = 10;

    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    private const LENGTH = 5;

    private const WIDTH = 190;

    private const HEIGHT = 62;

    /**
     * Create a fresh code, remember it in the session and return it (for drawing).
     */
    public function issue(): string
    {
        $code = '';

        for ($i = 0; $i < self::LENGTH; $i++) {
            $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        Session::put(self::SESSION_KEY, [
            'hash' => $this->hash($code),
            'expires' => now()->addMinutes(self::LIFETIME_MINUTES)->timestamp,
        ]);

        return $code;
    }

    /**
     * Check an answer and forget the code, so the same image cannot be solved twice.
     */
    public function verify(?string $answer): bool
    {
        $stored = Session::pull(self::SESSION_KEY);

        if (! is_array($stored) || ! is_string($answer) || ($stored['expires'] ?? 0) < now()->timestamp) {
            return false;
        }

        $normalized = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $answer) ?? '');

        if (strlen($normalized) !== self::LENGTH) {
            return false;
        }

        return hash_equals((string) ($stored['hash'] ?? ''), $this->hash($normalized));
    }

    private function hash(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }

    /**
     * Render the code as a PNG with per-character rotation, a wave distortion and noise.
     */
    public function render(string $code): string
    {
        if (! function_exists('imagecreatetruecolor')) {
            throw new RuntimeException('GD is not available.');
        }

        $width = self::WIDTH;
        $height = self::HEIGHT;
        $image = imagecreatetruecolor($width, $height);
        imageantialias($image, true);

        $paper = imagecolorallocate($image, 244, 248, 247);
        imagefilledrectangle($image, 0, 0, $width, $height, $paper);

        for ($i = 0; $i < 4; $i++) {
            $line = imagecolorallocatealpha($image, random_int(20, 90), random_int(90, 140), random_int(60, 110), random_int(80, 105));
            imagesetthickness($image, random_int(1, 2));
            imagearc($image, random_int(0, $width), random_int(0, $height), random_int($width, $width * 2), random_int(30, $height * 2), random_int(0, 360), random_int(0, 360), $line);
        }

        imagesetthickness($image, 1);

        for ($i = 0; $i < 90; $i++) {
            $dot = imagecolorallocatealpha($image, random_int(10, 80), random_int(80, 150), random_int(60, 120), random_int(40, 90));
            imagesetpixel($image, random_int(0, $width - 1), random_int(0, $height - 1), $dot);
        }

        $font = $this->fontPath();
        $count = strlen($code);
        $cell = ($width - 24) / $count;

        for ($i = 0; $i < $count; $i++) {
            $char = $code[$i];
            $color = match (random_int(0, 2)) {
                0 => imagecolorallocate($image, 13, 62, 41),
                1 => imagecolorallocate($image, 23, 23, 23),
                default => imagecolorallocate($image, 29, 122, 87),
            };

            if ($font !== null) {
                $size = random_int(26, 30);
                $angle = random_int(-16, 16);
                $box = imagettfbbox($size, $angle, $font, $char);
                $textWidth = abs($box[4] - $box[0]);
                $x = (int) round(12 + $i * $cell + ($cell - $textWidth) / 2);
                imagettftext($image, $size, $angle, $x, random_int(40, 50), $color, $font, $char);
            } else {
                $x = (int) round(12 + $i * $cell + ($cell - 24) / 2);
                $this->drawBuiltinChar($image, $char, $x, random_int(8, 22));
            }
        }

        $image = $this->wave($image);

        $border = imagecolorallocatealpha($image, 13, 62, 41, 95);
        imagerectangle($image, 0, 0, $width - 1, $height - 1, $border);

        ob_start();
        imagepng($image, null, 6);
        $png = (string) ob_get_clean();
        imagedestroy($image);

        return $png;
    }

    private function fontPath(): ?string
    {
        if (! function_exists('imagettftext')) {
            return null;
        }

        foreach (['kramz-assets/fonts/Gilroy-ExtraBold.otf', 'kramz-assets/fonts/suisse-intl-regular.ttf'] as $relative) {
            $path = public_path($relative);

            if (is_file($path)) {
                return $path;
            }
        }

        return null;
    }

    private function drawBuiltinChar(GdImage $image, string $char, int $x, int $y): void
    {
        $glyph = imagecreatetruecolor(10, 16);
        $transparent = imagecolorallocatealpha($glyph, 0, 0, 0, 127);
        imagefill($glyph, 0, 0, $transparent);
        imagesavealpha($glyph, true);
        imagestring($glyph, 5, 0, 0, $char, imagecolorallocate($glyph, 13, 62, 41));
        imagecopyresampled($image, $glyph, $x, $y, 0, 0, 24, 36, 10, 16);
        imagedestroy($glyph);
    }

    /**
     * Shift every column up or down along a sine wave so the characters bend.
     */
    private function wave(GdImage $source): GdImage
    {
        $width = imagesx($source);
        $height = imagesy($source);
        $target = imagecreatetruecolor($width, $height);
        $paper = imagecolorallocate($target, 244, 248, 247);
        imagefilledrectangle($target, 0, 0, $width, $height, $paper);

        $amplitude = random_int(2, 4);
        $period = random_int(34, 56);
        $phase = random_int(0, 628) / 100;

        for ($x = 0; $x < $width; $x++) {
            $shift = (int) round(sin($x / $period * 2 * M_PI + $phase) * $amplitude);
            imagecopy($target, $source, $x, $shift, $x, 0, 1, $height);
        }

        imagedestroy($source);

        return $target;
    }
}
