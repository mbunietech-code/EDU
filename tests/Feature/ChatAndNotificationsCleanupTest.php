<?php

namespace Tests\Feature;

use App\Models\ChatMessage;
use App\Models\Conversation;
use App\Models\User;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Chat: copy, links and who may delete; notifications: seen ones hide, delete one or all. */
class ChatAndNotificationsCleanupTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['is_admin' => true, 'role' => Permissions::ROLE_SUPER_ADMIN, 'permissions' => null]);
        $this->client = User::factory()->create(['is_admin' => false]);
    }

    public function test_each_side_deletes_only_its_own_messages_and_only_for_a_few_minutes(): void
    {
        $conversation = Conversation::create(['user_id' => $this->client->id]);
        $say = fn (bool $fromAdmin, string $body) => ChatMessage::create(['conversation_id' => $conversation->id, 'is_from_admin' => $fromAdmin, 'type' => 'text', 'body' => $body]);
        $fromClient = $say(false, 'My email is me@example.com');
        $fromAdmin = $say(true, 'Open https://mbuniehub.com/user/orders');

        // The thread knows who may delete what, and renders links and the copy button.
        foreach ([[$this->admin, 'admin'], [$this->client, 'user']] as [$viewer, $side]) {
            $this->actingAs($viewer)->get(route("{$side}.chat.show", $conversation))->assertOk()
                ->assertSee('"deletable":true', false)->assertSee('"deletable":false', false)
                ->assertSee('linkify(m.body)', false)->assertSee('Copy message');
        }

        // Neither side may remove what the other wrote: it is the record of a dispute.
        $this->actingAs($this->client)->deleteJson(route('user.chat.destroy', [$conversation, $fromAdmin]))->assertForbidden();
        $this->actingAs($this->admin)->deleteJson(route('admin.chat.destroy', [$conversation, $fromClient]))->assertForbidden();
        $this->assertFalse((bool) $fromAdmin->fresh()->is_deleted);
        $this->assertFalse((bool) $fromClient->fresh()->is_deleted);

        $this->actingAs($this->client)->deleteJson(route('user.chat.destroy', [$conversation, $fromClient]))
            ->assertOk()->assertJsonPath('message.deleted', true);
        $this->actingAs($this->admin)->deleteJson(route('admin.chat.destroy', [$conversation, $fromAdmin]))
            ->assertOk()->assertJsonPath('message.deleted', true);

        // After the window the message stays.
        $oldFromClient = $say(false, 'Old from client');
        $oldFromAdmin = $say(true, 'Old from admin');
        $this->travel(6)->minutes();
        $this->actingAs($this->client)->deleteJson(route('user.chat.destroy', [$conversation, $oldFromClient]))->assertStatus(422);
        $this->actingAs($this->admin)->deleteJson(route('admin.chat.destroy', [$conversation, $oldFromAdmin]))->assertStatus(422);
        $this->assertFalse((bool) $oldFromClient->fresh()->is_deleted);
        $this->assertFalse((bool) $oldFromAdmin->fresh()->is_deleted);
    }

    public function test_read_notifications_are_kept_but_hidden_and_can_be_deleted_one_or_all(): void
    {
        foreach ([$this->admin, $this->client] as $user) {
            $side = $user->is_admin ? 'admin' : 'user';
            $ids = collect(['First', 'Second', 'Third'])->map(fn ($m) => $user->notifications()->create([
                'id' => (string) Str::uuid(), 'type' => 'test', 'data' => ['message' => $m],
            ])->id);

            // Reading hides it from the list but keeps the row.
            $this->actingAs($user)->post(route("{$side}.notifications.mark-read", $ids[0]))->assertRedirect();
            $this->assertSame(3, $user->notifications()->count());
            $this->actingAs($user)->get(route("{$side}.notifications.index"))->assertOk()->assertSee('Second')->assertDontSee('First')->assertSee('Delete all');
            $this->actingAs($user)->get(route("{$side}.notifications.index", ['show' => 'seen']))->assertOk()
                ->assertViewHas('notifications', fn ($list) => $list->pluck('data.message')->all() === ['First']);

            $this->actingAs($user)->delete(route("{$side}.notifications.destroy", $ids[0]))->assertRedirect();
            $this->assertSame(2, $user->notifications()->count());

            $this->actingAs($user)->delete(route("{$side}.notifications.destroy-all"))->assertRedirect();
            $this->assertSame(0, $user->notifications()->count());
        }
    }

    public function test_nobody_can_delete_someone_elses_notification(): void
    {
        $theirs = $this->admin->notifications()->create(['id' => (string) Str::uuid(), 'type' => 'test', 'data' => ['message' => 'Admin only']]);

        $this->actingAs($this->client)->delete(route('user.notifications.destroy', $theirs->id))->assertNotFound();
        $this->actingAs($this->client)->delete(route('user.notifications.destroy-all'))->assertRedirect();
        $this->assertSame(1, $this->admin->notifications()->count());
    }
}
