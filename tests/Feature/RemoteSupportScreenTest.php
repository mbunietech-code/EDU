<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\RemoteSupportSession;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class RemoteSupportScreenTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'test-signer-secret-0123456789abcdef';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'remote_support.enabled' => true,
            'remote_support.meshcentral_url' => 'https://remote.example.test',
            'remote_support.signer_url' => 'https://remote.example.test/mbunie-signer/token',
            'remote_support.signer_secret' => self::SECRET,
        ]);

        Http::preventStrayRequests();

        // The admin header counts today's events; that table ships only as database/alters/0052.
        if (! Schema::hasTable('calendar_events')) {
            Schema::create('calendar_events', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->string('visibility', 20)->default('admins');
                $table->date('event_date')->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }
    }

    private function admin(?array $permissions = ['chat.view', 'remote_support.control'], string $role = 'admin'): User
    {
        return User::factory()->create(['is_admin' => true, 'role' => $role, 'permissions' => $permissions]);
    }

    private function remoteSession(string $status = RemoteSupportSession::STATUS_ALLOWED, int $minutes = 30): RemoteSupportSession
    {
        $customer = User::factory()->create(['is_admin' => false]);

        return RemoteSupportSession::create([
            'conversation_id' => Conversation::create(['user_id' => $customer->id])->id,
            'user_id' => $customer->id,
            'admin_id' => $this->admin()->id,
            'token' => Str::random(48),
            'code' => Str::upper(Str::random(6)),
            'status' => $status,
            'provider' => 'meshcentral',
            'expires_at' => now()->addMinutes($minutes),
        ]);
    }

    private function fakeSigner(): void
    {
        Http::fake(['remote.example.test/*' => Http::response(['token' => 'abc@def$ghi=', 'expires_in' => 120])]);
    }

    public function test_the_screen_opens_with_a_signed_one_time_login_and_is_audited(): void
    {
        $this->fakeSigner();
        $session = $this->remoteSession();
        $admin = $this->admin();

        $response = $this->actingAs($admin)->get(route('admin.chat.remote-support.screen', $session));

        $response->assertOk()
            ->assertSee('https://remote.example.test/?login=abc%40def%24ghi%3D&amp;viewmode=1&amp;hide=21', false);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));

        Http::assertSent(function ($request) use ($admin, $session) {
            $body = $request->body();
            $signature = hash_hmac('sha256', $request->header('X-Timestamp')[0]."\n".$request->header('X-Nonce')[0]."\n".$body, self::SECRET);

            return $request->header('X-Signature')[0] === $signature
                && json_decode($body, true) === ['admin' => $admin->id, 'code' => $session->code]
                && ! str_contains($body.json_encode($request->headers()), self::SECRET);
        });

        $this->assertDatabaseHas('remote_support_events', [
            'remote_support_session_id' => $session->id, 'event' => 'opened', 'actor_id' => $admin->id,
        ]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'remote_support.opened']);
    }

    public function test_super_admin_may_open_without_the_permission_being_listed(): void
    {
        $this->fakeSigner();

        $this->actingAs($this->admin([], 'super_admin'))
            ->get(route('admin.chat.remote-support.screen', $this->remoteSession()))
            ->assertOk();
    }

    public function test_the_permission_must_be_given_explicitly(): void
    {
        $session = $this->remoteSession();

        // An older "unrestricted" admin (no permission list) does not get it, nor does a chat-only admin.
        foreach ([null, ['chat.view', 'chat.manage']] as $permissions) {
            $admin = $this->admin($permissions);
            $this->actingAs($admin)->get(route('admin.chat.remote-support.screen', $session))->assertForbidden();
            $this->actingAs($admin)->get(route('admin.chat.remote-support.status', $session))->assertForbidden();
            $this->actingAs($admin)->post(route('admin.chat.remote-support.store', $session->conversation_id))->assertForbidden();
            $this->actingAs($admin)->get(route('admin.chat.show', $session->conversation_id))
                ->assertOk()->assertDontSee('Request remote support')->assertDontSee('Open screen');
        }

        Http::assertNothingSent();
    }

    public function test_a_customer_cannot_reach_the_screen(): void
    {
        $session = $this->remoteSession();

        $response = $this->actingAs($session->user)->get(route('admin.chat.remote-support.screen', $session));

        $this->assertNotSame(200, $response->getStatusCode());
        Http::assertNothingSent();
    }

    public function test_no_login_is_issued_before_consent_or_after_the_session_closes(): void
    {
        $admin = $this->admin();
        $closed = [
            $this->remoteSession(RemoteSupportSession::STATUS_PENDING),
            $this->remoteSession(RemoteSupportSession::STATUS_ENDED),
            $this->remoteSession(RemoteSupportSession::STATUS_ALLOWED, -1),
        ];

        foreach ($closed as $session) {
            $this->actingAs($admin)->get(route('admin.chat.remote-support.screen', $session))
                ->assertRedirect(route('admin.chat.show', $session->conversation_id))
                ->assertSessionHasErrors('remote_support');
        }

        Http::assertNothingSent();
    }

    public function test_a_signer_failure_is_shown_and_not_logged_as_opened(): void
    {
        Http::fake(['remote.example.test/*' => Http::response(['error' => 'unauthorized'], 401)]);
        $session = $this->remoteSession();

        $this->actingAs($this->admin())->get(route('admin.chat.remote-support.screen', $session))
            ->assertOk()->assertSee('The remote support server did not answer.')->assertDontSee('<iframe', false);

        $this->assertDatabaseMissing('remote_support_events', ['remote_support_session_id' => $session->id, 'event' => 'opened']);
    }

    public function test_the_chat_offers_the_screen_only_after_the_customer_allows(): void
    {
        $admin = $this->admin();
        $pending = $this->remoteSession(RemoteSupportSession::STATUS_PENDING);
        $allowed = $this->remoteSession();

        $this->actingAs($admin)->get(route('admin.chat.show', $pending->conversation_id))
            ->assertOk()->assertDontSee(route('admin.chat.remote-support.screen', $pending));
        $this->actingAs($admin)->get(route('admin.chat.show', $allowed->conversation_id))
            ->assertOk()->assertSee(route('admin.chat.remote-support.screen', $allowed))->assertDontSee('Open MeshCentral');
    }

    public function test_status_and_ending_from_the_screen(): void
    {
        $admin = $this->admin();
        $session = $this->remoteSession();

        $this->actingAs($admin)->getJson(route('admin.chat.remote-support.status', $session))
            ->assertOk()->assertExactJson(['status' => 'allowed', 'open' => true]);

        $this->actingAs($admin)->post(route('admin.chat.remote-support.end', $session), ['from_screen' => 1])
            ->assertRedirect(route('admin.chat.show', $session->conversation_id));

        $this->actingAs($admin)->getJson(route('admin.chat.remote-support.status', $session))
            ->assertExactJson(['status' => 'ended', 'open' => false]);
    }
}
