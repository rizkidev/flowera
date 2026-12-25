<?php
namespace Tests\Feature;
use Tests\TestCase;

class AplikasiPageTest extends TestCase
{
    public function test_aplikasi_page_is_public_with_download_links(): void
    {
        $this->get('/aplikasi')->assertOk()
            ->assertSee('OpenAI App Pak Riza')
            ->assertSee('2.1.46')
            ->assertSee('https://rizkipanel.com/openai-agent/openai-software.zip')
            ->assertSee('https://rizkipanel.com/openai-agent/openai-agent-windows.zip')
            ->assertSee('https://rizkipanel.com/openai-agent/openai-cli.zip')
            ->assertSee('./install-app.sh')
            ->assertSee('./install-cli.sh')
            ->assertSee('install-cli.bat')
            ->assertSee('Hubungkan Muse lewat FlowEra')
            ->assertSee('Keamanan token');
        $this->get('/login')->assertOk()->assertSee('/aplikasi');
        $this->get('/register')->assertOk()->assertSee('/aplikasi');
        $this->get('/panduan-muse')->assertOk()->assertSee('/aplikasi');
    }
}
