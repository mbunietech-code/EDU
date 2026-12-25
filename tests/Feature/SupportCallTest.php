<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\LearningRoom;
use App\Models\User;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Learning\Concerns\UsesLiveServer;
use Tests\TestCase;

class SupportCallTest extends TestCase
{
    use RefreshDatabase;
    use UsesLiveServer;

    public function test_staff_can_ring_a_customer_who_only_sees_support_hub(): void
    {
        Notification::fake();
        $this->useLiveServer();

        $admin = User::factory()->create(['name' => 'Secret Staff', 'is_admin' => true, 'role' => Permissions::ROLE_ADMIN, 'permissions' => ['chat.view', 'chat.manage']]);
        $room = LearningRoom::create(['title' => 'Support & Help Desk', 'host_id' => $admin->id, 'status' => 'completed', 'access' => 'public', 'duration_minutes' => 1435]);
        config(['learning.video_help.room_id' => $room->id]);
        $customer = User::factory()->create(['name' => 'Asha']);
        $conversation = Conversation::create(['user_id' => $customer->id]);

        $this->actingAs($customer)->getJson(route('user.support-call.ringing'))->assertOk()->assertJson(['join_url' => null]);
        $this->post(route('admin.chat.call', $conversation));
        $this->assertSame(0, $conversation->messages()->count());

        $this->actingAs($admin)->get(route('admin.chat.show', $conversation))->assertOk()->assertSee('Call customer');
        $join = route('learn.rooms.live', ['room' => $room, 'live' => 1]);
        $this->post(route('admin.chat.call', $conversation))->assertRedirect($join);
        $this->assertTrue($room->fresh()->isLive());
        $this->assertStringContainsString('Support Hub is calling you', $conversation->messages()->first()->body);

        $this->assertSame('Support Hub', $room->publicName($admin));
        $this->assertSame('Asha', $room->publicName($customer));

        $this->actingAs($customer)->get(route('user.chat.show', $conversation))->assertOk()->assertSee('is calling you')->assertDontSee('Secret Staff');
        $this->getJson(route('user.support-call.ringing'))->assertJson(['join_url' => $join]);
        $this->postJson(route('user.support-call.stop'))->assertOk();
        $this->getJson(route('user.support-call.ringing'))->assertJson(['join_url' => null]);
    }
}
