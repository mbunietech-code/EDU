<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

/** "Remember me" must not bring a staff member back after their session is gone: that is the idle rule's way round. */
class IdleLogoutRememberMeTest extends TestCase
{
    use RefreshDatabase;

    private const NOTICE = 'You were signed out after 10 minutes without activity. Please sign in again.';

    /** Sign in with "Remember me", then lose the session (laptop shut for hours): only the cookie is left. */
    private function comeBackWithOnlyTheRememberCookie(User $user): void
    {
        $name = Auth::guard('web')->getRecallerName();
        $cookie = $this->post(route('login'), ['email' => $user->email, 'password' => 'password', 'remember' => 'on'])
            ->assertRedirect()->getCookie($name);
        $this->assertAuthenticatedAs($user);

        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->withCookie($name, $cookie->getValue());
    }

    public function test_signing_in_with_remember_me_works_as_before(): void
    {
        $staff = User::factory()->create(['is_admin' => true]);
        $this->post(route('login'), ['email' => $staff->email, 'password' => 'password', 'remember' => 'on']);
        $this->app['auth']->forgetGuards();

        $this->get(route('admin.dashboard'))->assertOk();
        $this->assertAuthenticatedAs($staff);
    }

    public function test_a_staff_member_is_not_brought_back_by_the_remember_cookie(): void
    {
        $staff = User::factory()->create(['is_admin' => true]);
        $this->comeBackWithOnlyTheRememberCookie($staff);

        $this->get(route('admin.dashboard'))
            ->assertRedirect(route('login'))
            ->assertSessionHas('status', self::NOTICE)
            ->assertCookieExpired(Auth::guard('web')->getRecallerName());
        $this->assertGuest();
    }

    public function test_background_requests_are_refused_too(): void
    {
        $staff = User::factory()->create(['is_admin' => true]);
        $this->comeBackWithOnlyTheRememberCookie($staff);

        // JSON requests in tests carry cookies only when asked to.
        $this->withCredentials()->getJson(route('session.idle'))->assertStatus(401)->assertJson(['idle' => true]);
        $this->assertGuest();
    }

    /** A page that fails after the cookie signed them in, before the idle check runs, must not open a way in. */
    public function test_a_missing_page_does_not_let_the_remember_cookie_through(): void
    {
        $staff = User::factory()->create(['is_admin' => true]);
        $this->comeBackWithOnlyTheRememberCookie($staff);

        $this->get(route('public.products.show', 'no-such-product'))->assertNotFound();
        $this->app['auth']->forgetGuards();
        $this->defaultCookies = [];

        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_ordinary_members_are_still_remembered(): void
    {
        $member = User::factory()->create();
        $this->comeBackWithOnlyTheRememberCookie($member);

        $this->get(route('dashboard'))->assertOk();
        $this->assertAuthenticatedAs($member);
    }
}
