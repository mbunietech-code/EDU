<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SameLogoEverywhereTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_and_customer_sidebars_show_the_same_packaged_logo_and_a_real_favicon(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'role' => Permissions::ROLE_SUPER_ADMIN]);
        $customer = User::factory()->create();

        foreach ([[$admin, 'admin.dashboard'], [$customer, 'dashboard']] as [$who, $route]) {
            $html = $this->actingAs($who)->get(route($route))->assertOk()->getContent();
            $this->assertStringContainsString('images/mbuniehub-logo.png', $html, $route);
            $this->assertStringContainsString('rel="icon" href="', $html, $route);
            $this->assertStringNotContainsString('>M</span>', $html, 'no invented "M" box');
        }

        $this->assertGreaterThan(500, filesize(public_path('favicon.ico')), 'favicon.ico must not be empty');
    }
}
