<?php

namespace Tests\Feature;

// use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    /**
     * Beranda butuh login: tamu dialihkan ke halaman login.
     */
    public function test_tamu_dialihkan_ke_halaman_login(): void
    {
        $response = $this->get('/');

        $response->assertRedirect(route('login'));
    }
}
