<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExpiredLoginFormTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_login_form_left_open_too_long_returns_to_a_fresh_login_page(): void
    {
        // Turn CSRF checking on (it is skipped while the app is "testing").
        $this->app['env'] = 'local';

        $this->post('/login', ['email' => 'asha@example.com', 'password' => 'secret-password'])
            ->assertRedirect(route('login'))
            ->assertSessionHas('status')
            ->assertSessionHasInput('email', 'asha@example.com')
            ->assertSessionMissing('_old_input.password');
    }

    public function test_other_419_pages_still_show_the_error_page(): void
    {
        $this->app['env'] = 'local';

        $this->post('/logout')->assertStatus(419);
    }
}
