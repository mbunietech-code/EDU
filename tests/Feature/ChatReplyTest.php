<?php

namespace Tests\Feature;

use App\Models\ChatMessage;
use App\Models\Conversation;
use App\Models\User;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChatReplyTest extends TestCase
{
    use RefreshDatabase;

    public function test_both_sides_can_quote_a_message_of_their_own_conversation_only(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'role' => Permissions::ROLE_ADMIN, 'permissions' => ['chat.view', 'chat.manage']]);
        $customer = User::factory()->create(['name' => 'Asha']);
        $conversation = Conversation::create(['user_id' => $customer->id]);
        $other = Conversation::create(['user_id' => User::factory()->create()->id]);
        $price = $conversation->messages()->create(['is_from_admin' => true, 'type' => 'text', 'body' => 'The price is 20,000']);
        $secret = $other->messages()->create(['is_from_admin' => false, 'type' => 'text', 'body' => 'Private words']);

        $send = fn (array $data) => $this->actingAs($customer)->postJson(route('user.chat.store', $conversation), ['type' => 'text'] + $data)->assertOk();

        $send(['body' => 'Is that per month?', 'reply_to_id' => $price->id])
            ->assertJsonPath('message.replyTo.name', 'Support')
            ->assertJsonPath('message.replyTo.text', 'The price is 20,000');

        $send(['body' => 'Nosy', 'reply_to_id' => $secret->id])->assertJsonPath('message.replyTo', null);
        $this->assertNull(ChatMessage::where('body', 'Nosy')->value('reply_to_id'));

        $question = ChatMessage::where('body', 'Is that per month?')->first();
        $this->actingAs($admin)->postJson(route('admin.chat.store', $conversation), ['type' => 'text', 'body' => 'Yes', 'reply_to_id' => $question->id])
            ->assertOk()->assertJsonPath('message.replyTo.name', 'Asha');

        $this->actingAs($customer)->get(route('user.chat.show', $conversation))->assertOk()->assertSee('Cancel reply');
        $this->actingAs($admin)->get(route('admin.chat.show', $conversation))->assertOk()->assertSee('canReply: true', false);

        // A deleted message is never quoted with its old text.
        $price->update(['is_deleted' => true, 'body' => null]);
        $send(['body' => 'Which one?', 'reply_to_id' => $price->id])->assertJsonPath('message.replyTo.text', 'This message was deleted');
    }
}
