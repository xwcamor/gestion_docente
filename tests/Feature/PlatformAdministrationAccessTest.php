<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

class PlatformAdministrationAccessTest extends TestCase
{
    public function test_regular_user_cannot_open_platform_administration(): void
    {
        $user = new User();
        $user->forceFill([
            'is_active' => true,
            'is_platform_admin' => false,
        ]);

        $this->actingAs($user)
            ->get('/plataforma/instituciones')
            ->assertForbidden();
    }

    public function test_inactive_platform_administrator_cannot_open_platform_administration(): void
    {
        $user = new User();
        $user->forceFill([
            'is_active' => false,
            'is_platform_admin' => true,
        ]);

        $this->actingAs($user)
            ->get('/plataforma/instituciones')
            ->assertForbidden();
    }

    public function test_platform_administrator_flag_is_explicit(): void
    {
        $user = new User();
        $user->forceFill(['is_platform_admin' => true]);

        $this->assertTrue($user->isPlatformAdmin());

        $user->forceFill(['is_platform_admin' => false]);

        $this->assertFalse($user->isPlatformAdmin());
    }
}
