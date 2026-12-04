<?php

namespace Tests\Feature\Auth;

use App\Models\PendingRegistration;
use App\Notifications\Auth\EmailVerificationCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_screen_can_be_rendered(): void
    {
        $response = $this->get('/register');

        $response->assertStatus(200);
    }

    public function test_new_users_register_with_the_code_sent_by_email(): void
    {
        Notification::fake();
        // The form checks DNS, so the address needs a domain that really receives mail.
        $email = 'new.member@gmail.com';

        $this->post('/register', [
            'name' => 'Test User',
            'email' => $email,
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertRedirect(route('register.verify'));

        // No account until the code comes back.
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => $email]);

        $code = null;
        Notification::assertSentTo(PendingRegistration::where('email', $email)->firstOrFail(), EmailVerificationCode::class, function ($notification) use (&$code) {
            $code = $notification->code;

            return true;
        });

        $this->post(route('register.verify.store'), ['code' => $code])->assertSessionHasNoErrors();

        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', ['email' => $email]);
    }
}
