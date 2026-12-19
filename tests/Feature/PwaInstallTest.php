<?php

namespace Tests\Feature;

use Tests\TestCase;

class PwaInstallTest extends TestCase
{
    public function test_manifest_declares_installable_pwa(): void
    {
        $manifest = json_decode(
            (string) file_get_contents(public_path('manifest.json')),
            true
        );

        $this->assertSame('FlowEra', $manifest['short_name']);
        $this->assertSame('/chat', $manifest['start_url']);
        $this->assertSame('/', $manifest['scope']);
        $this->assertSame('standalone', $manifest['display']);
        $this->assertSame('#004CB1', $manifest['theme_color']);
        $this->assertNotEmpty($manifest['background_color']);

        $icons = collect($manifest['icons'])
            ->mapWithKeys(fn ($icon) => [$icon['sizes'] . ':' . $icon['purpose'] => $icon['src']]);

        // Chrome requires a real 192 and 512 icon whose declared sizes
        // match the served image; maskable avoids cropped Android icons.
        $this->assertSame('/pwa/icon-192.png', $icons['192x192:any']);
        $this->assertSame('/pwa/icon-512.png', $icons['512x512:any']);
        $this->assertSame('/pwa/icon-512-maskable.png', $icons['512x512:maskable']);
    }

    public function test_pwa_icons_are_served_at_exact_sizes(): void
    {
        if (! function_exists('imagecreatefrompng')) {
            $this->markTestSkipped('GD extension is not available.');
        }

        foreach ([192, 512] as $size) {
            $response = $this->get("/pwa/icon-{$size}.png");
            $response->assertOk();
            $response->assertHeader('Content-Type', 'image/png');
            $image = imagecreatefromstring($response->getContent());
            $this->assertSame($size, imagesx($image));
            $this->assertSame($size, imagesy($image));
        }

        $maskable = $this->get('/pwa/icon-512-maskable.png');
        $maskable->assertOk();
        $image = imagecreatefromstring($maskable->getContent());
        $this->assertSame(512, imagesx($image));
        $this->assertSame(512, imagesy($image));

        $this->get('/pwa/icon-999.png')->assertNotFound();
    }

    public function test_layout_captures_install_prompt_and_registers_service_worker(): void
    {
        $layout = (string) file_get_contents(resource_path('views/layouts/app.blade.php'));

        $this->assertStringContainsString('<link rel="manifest" href="/manifest.json">', $layout);
        $this->assertStringContainsString('rel="apple-touch-icon" sizes="180x180" href="/pwa/icon-180.png"', $layout);
        $this->assertStringContainsString("addEventListener('beforeinstallprompt'", $layout);
        $this->assertStringContainsString('window.installFloweraPwa', $layout);
        $this->assertStringContainsString("navigator.serviceWorker.register('/sw.js', { scope: '/' })", $layout);
        // The old duplicated sound function inside the install handler
        // must not come back.
        $this->assertSame(1, substr_count($layout, 'window.previewFloweraSound = function'));
    }

    public function test_service_worker_precaches_pwa_shell_and_offline_fallback(): void
    {
        $sw = (string) file_get_contents(public_path('sw.js'));

        $this->assertStringContainsString("'/pwa/icon-192.png'", $sw);
        $this->assertStringContainsString("'/pwa/icon-512-maskable.png'", $sw);
        $this->assertStringContainsString('FlowEra sedang offline', $sw);
        $this->assertStringContainsString("self.addEventListener('fetch'", $sw);
        $this->assertStringContainsString("self.addEventListener('push'", $sw);
    }
}
