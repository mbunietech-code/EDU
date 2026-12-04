<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->get('/profile');

        $response->assertOk();
    }

    public function test_profile_information_can_be_updated(): void
    {
        $user = User::factory()->create(['email' => 'before@example.com']);

        $this->actingAs($user)
            ->patch('/profile', ['name' => 'Test User', 'email' => 'ignored@example.com'])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        // The email has its own form, which asks for the password.
        $this->assertDatabaseHas('users', ['id' => $user->id, 'name' => 'Test User', 'email' => 'before@example.com']);
    }

    public function test_email_changes_only_with_the_current_password(): void
    {
        $user = User::factory()->create(['email' => 'before@example.com']);

        $this->actingAs($user)->patch(route('user.settings.email'), ['email' => 'after@example.com', 'email_password' => 'wrong'])
            ->assertSessionHasErrors('email_password');
        $this->assertSame('before@example.com', $user->fresh()->email);

        $this->actingAs($user)->patch(route('user.settings.email'), ['email' => 'after@example.com', 'email_password' => 'password'])
            ->assertSessionHasNoErrors();
        $this->assertSame('after@example.com', $user->fresh()->email);
    }

    public function test_password_can_be_updated(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile/password', [
                'current_password' => 'password',
                'password' => 'new-password-123',
                'password_confirmation' => 'new-password-123',
            ]);

        $response->assertSessionHasNoErrors();

        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('new-password-123', $user->fresh()->password));
    }
}