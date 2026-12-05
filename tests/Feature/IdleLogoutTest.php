<?php

namespace Tests\Feature;

use App\Http\Middleware\IdleLogout;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A quiet tab asks how much time is left instead of reloading; asking never counts as activity. */
class IdleLogoutTest extends TestCase
{
    use RefreshDatabase;

    private function staff(): User
    {
        return User::factory()->create(['is_admin' => true]);
    }

    private function idleFor(int $seconds): array
    {
        return ['idle_last_activity' => time() - $seconds];
    }

    public function test_asking_for_the_time_left_does_not_count_as_activity(): void
    {
        $session = $this->idleFor(500);
        $this->actingAs($this->staff())->withSession($session);

        // A slow machine may take a while over the first request: less time left, never more.
        $left = $this->getJson(route('session.idle'))->assertOk()->json('left');
        $this->assertLessThanOrEqual(IdleLogout::SECONDS - 500 + 1, $left);
        $this->assertGreaterThan(30, $left);
        $this->assertSame($session['idle_last_activity'], session('idle_last_activity'));

        // Not even when the address is opened as an ordinary page.
        $this->get(route('session.idle'))->assertOk();
        $this->assertSame($session['idle_last_activity'], session('idle_last_activity'));
    }

    public function test_a_tab_hears_about_activity_in_another_tab(): void
    {
        $this->actingAs($this->staff())->withSession($this->idleFor(550))
            ->postJson(route('session.ping'))->assertOk();

        $this->assertGreaterThan(IdleLogout::SECONDS - 5, $this->getJson(route('session.idle'))->assertOk()->json('left'));
    }

    public function test_asking_after_the_time_is_up_signs_out_and_says_why_on_the_sign_in_page(): void
    {
        $this->actingAs($this->staff())->withSession($this->idleFor(IdleLogout::SECONDS + 1))
            ->getJson(route('session.idle'))
            ->assertStatus(401)->assertJson(['idle' => true])
            ->assertSessionHas('status', 'You were signed out after 10 minutes without activity. Please sign in again.');

        $this->assertGuest();
        $this->getJson(route('session.idle'))->assertStatus(401);
    }

    public function test_the_staff_page_asks_instead_of_reloading_when_the_time_runs_down(): void
    {
        $this->actingAs($this->staff())->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('function idleGuard()', false)
            ->assertSee('session\/idle', false)
            ->assertDontSee('if (idle >= LIMIT) { window.location.reload()', false);
    }
}
