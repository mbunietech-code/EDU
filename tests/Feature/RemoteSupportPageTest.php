<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\RemoteSupportSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class RemoteSupportPageTest extends TestCase
{
    use RefreshDatabase;

    private const CLOSE_TO_DISCONNECT = 'To disconnect, close the support app on your computer.';

    private const STILL_OPEN = 'If the support app is still open on your computer, close it now to disconnect.';

    private function open(string $status, string $locale = 'en'): \Illuminate\Testing\TestResponse
    {
        config(['remote_support.meshcentral_url' => 'https://remote.example.test']);

        $customer = User::factory()->create(['is_admin' => false]);
        $session = RemoteSupportSession::create([
            'conversation_id' => Conversation::create(['user_id' => $customer->id])->id,
            'user_id' => $customer->id,
            'admin_id' => User::factory()->create(['is_admin' => true])->id,
            'token' => Str::random(48),
            'code' => Str::upper(Str::random(6)),
            'status' => $status,
            'provider' => 'meshcentral',
            'expires_at' => now()->addMinutes(30),
        ]);

        return $this->actingAs($customer)->withSession(['ui_locale' => $locale])
            ->get(route('remote-support.show', $session->token))
            ->assertOk();
    }

    public function test_pending_request_says_the_support_app_must_be_closed_to_stop(): void
    {
        $this->open(RemoteSupportSession::STATUS_PENDING)
            ->assertSee('To stop at any time, close the support app on your computer.');
    }

    public function test_allowed_session_warns_that_ending_it_does_not_close_the_app(): void
    {
        $this->open(RemoteSupportSession::STATUS_ALLOWED)
            ->assertSee(self::CLOSE_TO_DISCONNECT)
            ->assertSee('it does not close the app');
    }

    public function test_ended_and_expired_sessions_remind_the_customer_to_close_the_app(): void
    {
        $this->open(RemoteSupportSession::STATUS_ENDED)->assertSee(self::STILL_OPEN);
        $this->open(RemoteSupportSession::STATUS_EXPIRED)->assertSee(self::STILL_OPEN);
    }

    public function test_the_disconnect_warning_is_translated(): void
    {
        $this->open(RemoteSupportSession::STATUS_ALLOWED, 'sw')->assertSee('Ili kukata muunganiko, funga programu ya usaidizi');
        $this->open(RemoteSupportSession::STATUS_ALLOWED, 'zh')->assertSee('要断开连接，请关闭电脑上的支持程序。');
    }
}
