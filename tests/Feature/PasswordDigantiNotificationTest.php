<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\PasswordDigantiNotification;
use Tests\TestCase;

class PasswordDigantiNotificationTest extends TestCase
{
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->make(['name' => 'Rina']);
    }

    public function test_bawaan_menyebut_link_reset(): void
    {
        $html = (string) (new PasswordDigantiNotification)->toMail($this->user)->render();

        $this->assertStringContainsString('baru saja diganti lewat link reset', $html);
    }

    public function test_cara_kustom_masuk_ke_kalimat_email(): void
    {
        $html = (string) (new PasswordDigantiNotification('lewat halaman ganti password'))->toMail($this->user)->render();

        $this->assertStringContainsString('baru saja diganti lewat halaman ganti password', $html);
        $this->assertStringNotContainsString('link reset', $html);
    }
}
