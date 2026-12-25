<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Permissions;
use App\Support\RegistrationSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class RegistrationOtpSwitchTest extends TestCase
{
    use RefreshDatabase;

    private array $form = [
        'name' => 'Asha Juma', 'email' => 'asha@gmail.com',
        'password' => 'Str0ng!Passw0rd#9', 'password_confirmation' => 'Str0ng!Passw0rd#9',
    ];

    public function test_admin_can_switch_the_code_off_and_people_get_straight_in(): void
    {
        Notification::fake();
        $admin = User::factory()->create(['is_admin' => true, 'role' => Permissions::ROLE_ADMIN, 'permissions' => ['settings.manage']]);

        $this->assertTrue(RegistrationSettings::otpRequired());
        $this->actingAs($admin)->get(route('admin.settings.index'))->assertOk()->assertSee('Switch code off');
        $this->post(route('admin.settings.registration.update'), ['otp' => 0])->assertRedirect();
        $this->assertFalse(RegistrationSettings::otpRequired());
        $this->get(route('admin.settings.index'))->assertSee('Switch code on');
        auth()->logout();

        $this->post('/register', $this->form)->assertRedirect(route('dashboard', absolute: false));

        $user = User::where('email', 'asha@gmail.com')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->email_verified_at);
        $this->assertFalse((bool) $user->is_admin);
        Notification::assertNothingSent();
    }

    public function test_the_code_is_still_asked_for_by_default_and_customers_cannot_change_it(): void
    {
        Notification::fake();

        $this->actingAs(User::factory()->create())->post(route('admin.settings.registration.update'), ['otp' => 0]);
        $this->assertTrue(RegistrationSettings::otpRequired());
        auth()->logout();

        $this->post('/register', $this->form)->assertRedirect(route('register.verify'));
        $this->assertDatabaseMissing('users', ['email' => 'asha@gmail.com']);
        $this->assertGuest();
    }
}
