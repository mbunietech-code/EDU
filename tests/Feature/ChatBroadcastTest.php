<?php

namespace Tests\Feature;

use App\Models\ChatMessage;
use App\Models\Conversation;
use App\Models\User;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChatBroadcastTest extends TestCase
{
    use RefreshDatabase;

    public function test_one_message_reaches_every_customer_without_answering_anyone(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'role' => Permissions::ROLE_ADMIN, 'permissions' => ['chat.view', 'chat.manage']]);
        $waiting = User::factory()->create(['name' => 'Asha']);
        $quiet = User::factory()->create(['name' => 'Juma']);

        $conversation = Conversation::create(['user_id' => $waiting->id]);
        $conversation->messages()->create(['is_from_admin' => false, 'type' => 'text', 'body' => 'Where is my account?']);

        $this->actingAs($admin)->get(route('admin.chat.create'))->assertOk()->assertSee('Send to all customers');

        $data = ['body' => 'Hello {name}', 'confirm' => '1'];
        $this->actingAs($admin)->post(route('admin.chat.broadcast'), $data)->assertRedirect(route('admin.chat.index'));
        $this->actingAs($admin)->post(route('admin.chat.broadcast'), $data)->assertSessionHasErrors('body');

        $this->assertSame(
            ['Hello Asha', 'Hello Juma'],
            ChatMessage::where('is_from_admin', true)->orderBy('body')->pluck('body')->all()
        );

        // The waiting customer is still waiting; the other one does not clutter the inbox.
        $this->assertSame([$conversation->id], Conversation::query()->adminInbox()->inboxStatus('awaiting')->pluck('id')->all());
        $this->assertSame([$conversation->id], Conversation::query()->adminInbox()->pluck('id')->all());
        $this->actingAs($admin)->get(route('admin.chat.index'))->assertOk();
    }

    public function test_confirmation_is_required_and_customers_cannot_broadcast(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'role' => Permissions::ROLE_ADMIN, 'permissions' => ['chat.view', 'chat.manage']]);

        $this->actingAs($admin)->post(route('admin.chat.broadcast'), ['body' => 'Hi'])->assertSessionHasErrors('confirm');

        $this->actingAs(User::factory()->create())->post(route('admin.chat.broadcast'), ['body' => 'Hi', 'confirm' => '1']);
        $this->assertSame(0, ChatMessage::count());
    }
}
