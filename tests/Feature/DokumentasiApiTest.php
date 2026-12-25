<?php
namespace Tests\Feature;
use Tests\TestCase;

class DokumentasiApiTest extends TestCase
{
    public function test_dokumentasi_api_page_is_public_with_integration_docs(): void
    {
        $this->get('/dokumentasi-api')->assertOk()
            ->assertSee('Dokumentasi Integrasi')
            ->assertSee('FlowEra Worker API')
            ->assertSee('/api/worker/conversations')
            ->assertSee('/api/token-tracker/report')
            ->assertSee('receiver.php')
            ->assertSee('https://flowera.rizkipanel.com/v1')
            ->assertSee('anto-general-manager')
            ->assertSee('alan-spv-digmed')
            ->assertSee('billy-staf-digmed')
            ->assertSee('/v1/chat/completions')
            ->assertSee('RIZKI-PANEL-AI-FREE')
            ->assertSee('muse-crud.zip')
            ->assertSee('muse-actions.json')
            ->assertSee('Keamanan');
        $this->get('/login')->assertOk()->assertSee('/dokumentasi-api');
        $this->get('/register')->assertOk()->assertSee('/dokumentasi-api');
        $this->get('/panduan-muse')->assertOk()->assertSee('/dokumentasi-api');
        $this->get('/aplikasi')->assertOk()->assertSee('/dokumentasi-api');
    }
}
