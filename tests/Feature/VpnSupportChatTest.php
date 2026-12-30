<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\User;
use App\Services\MvpnClient;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class VpnSupportChatTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'test-secret-test-secret-test-secret-123';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.mvpn.partner_secret' => self::SECRET]);
        Storage::fake('private');
    }

    public function test_an_unsigned_call_is_refused(): void
    {
        $this->postJson('/api/partner/vpn/chat/history', ['customer' => ['id' => 5]])->assertUnauthorized();
        $this->assertSame(0, Conversation::count());
    }

    public function test_a_vpn_only_customer_reaches_the_inbox_and_reads_the_reply(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'role' => Permissions::ROLE_ADMIN, 'permissions' => ['chat.view', 'chat.manage']]);
        $customer = ['id' => 5, 'contact' => 'mtu@example.com', 'info' => 'android · 1.0.30'];

        $this->vpn('send', ['customer' => $customer, 'body' => 'VPN haiunganishi'])->assertCreated();

        $conversation = Conversation::sole();
        $this->assertNull($conversation->user_id);
        $this->assertSame(1, User::count(), 'no account is opened for the customer');

        $this->actingAs($admin)->get(route('admin.chat.index'))->assertOk()->assertSee('mtu@example.com')->assertSee('VPN');
        $this->actingAs($admin)->get(route('admin.chat.show', $conversation))->assertOk()->assertSee('android · 1.0.30')->assertDontSee('Call customer');
        $this->actingAs($admin)->postJson(route('admin.chat.store', $conversation), ['type' => 'text', 'body' => 'Tunaangalia'])->assertOk();

        $this->vpn('history', ['customer' => $customer])->assertOk()
            ->assertJsonPath('messages.0.body', 'VPN haiunganishi')
            ->assertJsonPath('messages.1.body', 'Tunaangalia')
            ->assertJsonPath('messages.1.from_admin', true);
        $this->assertSame(1, Conversation::count());
    }

    public function test_a_member_continues_their_own_chat_and_can_send_a_screenshot(): void
    {
        $member = User::factory()->create();
        $existing = Conversation::create(['user_id' => $member->id]);
        $customer = ['id' => 9, 'eduhub_user_id' => $member->id];
        $png = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

        $id = $this->vpn('send', ['customer' => $customer, 'image' => $png])->assertCreated()->json('data.id');

        $this->assertSame($existing->id, Conversation::sole()->id);
        $this->vpn('file', ['customer' => $customer, 'message_id' => $id])->assertOk();
        // Someone else's id does not open it.
        $this->vpn('file', ['customer' => ['id' => 10], 'message_id' => $id])->assertNotFound();
        $this->vpn('send', ['customer' => $customer, 'image' => base64_encode('not a photo')])->assertStatus(422);
    }

    public function test_a_customer_replies_edits_and_deletes_their_own_message_for_a_short_while(): void
    {
        $customer = ['id' => 7];
        $first = $this->vpn('send', ['customer' => $customer, 'body' => 'Habari'])->assertCreated()->json('data.id');
        $this->vpn('send', ['customer' => $customer, 'body' => 'Na hii', 'reply_to_id' => $first])
            ->assertCreated()->assertJsonPath('data.reply_to.id', $first)->assertJsonPath('data.reply_to.text', 'Habari');

        $this->vpn('edit', ['customer' => $customer, 'message_id' => $first, 'body' => 'Habari za leo'])
            ->assertOk()->assertJsonPath('data.body', 'Habari za leo')->assertJsonPath('data.edited', true);
        // Another customer cannot touch it.
        $this->vpn('delete', ['customer' => ['id' => 8], 'message_id' => $first])->assertNotFound();
        $this->vpn('delete', ['customer' => $customer, 'message_id' => $first])->assertOk()->assertJsonPath('data.deleted', true);

        $late = $this->vpn('send', ['customer' => $customer, 'body' => 'Ya zamani'])->json('data.id');
        $this->travel(4)->minutes();
        $this->vpn('delete', ['customer' => $customer, 'message_id' => $late])->assertStatus(422);
        $this->vpn('edit', ['customer' => $customer, 'message_id' => $late, 'body' => 'x'])->assertStatus(422);
    }

    private function vpn(string $action, array $data)
    {
        $uri = '/api/partner/vpn/chat/'.$action;
        $body = json_encode($data);
        $ts = now()->timestamp;

        return $this->call('POST', $uri, [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_MVPN_TIMESTAMP' => (string) $ts,
            'HTTP_X_MVPN_SIGNATURE' => MvpnClient::sign(self::SECRET, $ts, 'POST', $uri, $body),
        ], $body);
    }
}
