<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class TrustedProxyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Route::get('/_proxy', fn () => request()->ip().'|'.request()->getHost());
    }

    public function test_ip_asli_dipakai_saat_request_datang_dari_proxy_privat(): void
    {
        $res = $this->withServerVariables(['REMOTE_ADDR' => '172.18.0.5'])
            ->get('/_proxy', ['X-Forwarded-For' => '203.0.113.9', 'X-Forwarded-Host' => 'jahat.test']);

        $res->assertSee('203.0.113.9|localhost', false);
    }

    public function test_x_forwarded_for_dari_alamat_publik_diabaikan(): void
    {
        $res = $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
            ->get('/_proxy', ['X-Forwarded-For' => '203.0.113.9']);

        $res->assertSee('198.51.100.7|', false);
    }
}
