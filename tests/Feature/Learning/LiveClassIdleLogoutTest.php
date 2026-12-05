<?php

namespace Tests\Feature\Learning;

use App\Http\Middleware\IdleLogout;
use App\Models\LearningRoom;
use App\Models\User;
use App\Services\Learning\RoomService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Learning\Concerns\UsesLiveServer;
use Tests\TestCase;

/** Staff are signed out after 10 idle minutes, but not while they are inside a live class. */
class LiveClassIdleLogoutTest extends TestCase
{
    use RefreshDatabase;
    use UsesLiveServer;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->useLiveServer();
    }

    /** @return array{0:User,1:LearningRoom} staff host in a running class, room */
    private function staffInClass(): array
    {
        $staff = User::factory()->create(['is_admin' => true, 'can_teach' => true]);
        $room = LearningRoom::create([
            'title' => 'Physics live',
            'host_id' => $staff->id,
            'created_by' => $staff->id,
            'status' => 'scheduled',
            'access' => 'public',
            'scheduled_at' => now()->addHour(),
            'duration_minutes' => 60,
        ]);
        app(RoomService::class)->start($room, $staff);
        app(RoomService::class)->join($room->refresh(), $staff);

        return [$staff, $room->refresh()];
    }

    private function idleFor(int $seconds): array
    {
        return ['idle_last_activity' => time() - $seconds];
    }

    public function test_the_live_class_page_carries_the_idle_guard_that_can_be_held(): void
    {
        [$staff, $room] = $this->staffInClass();

        $this->actingAs($staff)->get(route('learn.rooms.live', $room))
            ->assertOk()
            ->assertSee('function idleGuard()', false)
            ->assertSee('window.idleGuardHold?.()', false);

        // The classroom script is what holds it.
        $this->assertStringContainsString('window.idleGuardHold =', file_get_contents(resource_path('js/learning/classroom.js')));
    }

    public function test_pings_from_the_class_keep_a_staff_member_signed_in(): void
    {
        [$staff, $room] = $this->staffInClass();

        // Nearly out of time, the page pings, and the clock starts again.
        $this->actingAs($staff)->withSession($this->idleFor(IdleLogout::SECONDS - 5))
            ->postJson(route('session.ping'))->assertOk();
        $this->assertGreaterThan(time() - 60, session('idle_last_activity'));

        $this->getJson(route('learn.rooms.feed', $room))->assertOk();
        $this->assertAuthenticatedAs($staff);
    }

    public function test_background_polling_alone_does_not_keep_the_session_alive(): void
    {
        [$staff, $room] = $this->staffInClass();

        $session = $this->idleFor(300);
        $this->actingAs($staff)->withSession($session)
            ->getJson(route('learn.rooms.feed', $room))->assertOk();
        $this->assertSame($session['idle_last_activity'], session('idle_last_activity'));

        $this->withSession($this->idleFor(IdleLogout::SECONDS + 1))
            ->getJson(route('learn.rooms.feed', $room))->assertStatus(401);
        $this->assertGuest();
    }
}
