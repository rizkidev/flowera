<?php
namespace Tests\Feature;
use Tests\TestCase;

class PanduanMuseTest extends TestCase
{
    public function test_panduan_muse_is_public_and_linked_from_login(): void
    {
        $this->get('/panduan-muse')->assertOk()
            ->assertSee('Panduan Menghubungkan Muse')
            ->assertSee('kartu secure entry')
            ->assertSee('sudah termasuk koneksi token')
            ->assertSee('Troubleshooting');
        $this->get('/login')->assertOk()->assertSee('/panduan-muse');
        $this->get('/register')->assertOk()->assertSee('/panduan-muse');
    }
}
