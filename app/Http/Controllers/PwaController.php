<?php

namespace App\Http\Controllers;

use Illuminate\Http\Response;

class PwaController extends Controller
{
    /**
     * Serve correctly sized PWA icons generated from the master logo.
     *
     * The repository only carries one 2048x2048 master icon, while
     * browsers require the manifest sizes to match the real image
     * (192x192 and 512x512, plus a maskable variant). Generating the
     * sizes here keeps them exact without committing binary copies.
     * Results are cached on disk so shared hosting only pays the
     * resize cost once per size.
     */
    public function icon(int $size, bool $maskable = false): Response
    {
        abort_unless(in_array($size, [180, 192, 512], true), 404);

        $source = public_path('images/icon.png');
        abort_unless(is_file($source), 404);

        $cacheDir = storage_path('app/pwa-icons');
        $cacheFile = $cacheDir . DIRECTORY_SEPARATOR
            . 'icon-' . $size . ($maskable ? '-maskable' : '') . '.png';

        if (is_file($cacheFile) && filemtime($cacheFile) >= filemtime($source)) {
            return $this->pngResponse((string) file_get_contents($cacheFile));
        }

        if (! function_exists('imagecreatefrompng')) {
            // Without GD we cannot resize; serve the master icon so the
            // URL still resolves instead of breaking the manifest.
            return $this->pngResponse((string) file_get_contents($source));
        }

        $master = @imagecreatefrompng($source);
        abort_unless($master !== false, 404);

        $canvas = imagecreatetruecolor($size, $size);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);

        if ($maskable) {
            // Maskable icons are cropped to a circle/squircle by the OS:
            // fill the whole canvas with the brand colour and keep the
            // logo inside the central safe zone (~80%).
            [$r, $g, $b] = [0, 76, 177]; // #004CB1 theme colour
            $bg = imagecolorallocatealpha($canvas, $r, $g, $b, 0);
            imagefilledrectangle($canvas, 0, 0, $size, $size, $bg);
            $inner = (int) round($size * 0.8);
            $offset = (int) round(($size - $inner) / 2);
            imagecopyresampled(
                $canvas, $master,
                $offset, $offset, 0, 0,
                $inner, $inner, imagesx($master), imagesy($master)
            );
        } else {
            $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
            imagefilledrectangle($canvas, 0, 0, $size, $size, $transparent);
            imagecopyresampled(
                $canvas, $master,
                0, 0, 0, 0,
                $size, $size, imagesx($master), imagesy($master)
            );
        }

        ob_start();
        imagepng($canvas, null, 6);
        $png = (string) ob_get_clean();
        imagedestroy($canvas);
        imagedestroy($master);

        if (! is_dir($cacheDir)) {
            @mkdir($cacheDir, 0775, true);
        }
        if (is_dir($cacheDir) && is_writable($cacheDir)) {
            @file_put_contents($cacheFile, $png, LOCK_EX);
        }

        return $this->pngResponse($png);
    }

    private function pngResponse(string $png): Response
    {
        return response($png, 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'public, max-age=604800, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
