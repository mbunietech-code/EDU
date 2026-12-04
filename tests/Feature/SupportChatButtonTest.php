<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The floating support / AI button was removed: no signed-in page brings it back. */
class SupportChatButtonTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_and_admin_pages_have_no_floating_button(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => false]))
            ->get(route('dashboard'))->assertOk()->assertDontSee('mb-chat-fab', false);

        $this->actingAs(User::factory()->create(['is_admin' => true, 'role' => Permissions::ROLE_SUPER_ADMIN, 'permissions' => null]))
            ->get(route('admin.dashboard'))->assertOk()->assertDontSee('mb-chat-fab', false);
    }
}
