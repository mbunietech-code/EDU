<?php

namespace Tests\Feature;

use App\Hub\HubSignature;
use App\Models\Account;
use App\Models\HubSsoCode;
use App\Models\Order;
use App\Models\Plan;
use App\Models\Product;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SsoTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'vpn-shared-secret';

    private const MBUNIE_SECRET = 'mbunie-shared-secret';

    private const VERIFIER = 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk-dBjftJeZ4CVP';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'hub.system' => 'edu',
            'hub.peers' => [
                'vpn' => ['url' => 'https://vpn.test/api/hub/events', 'secret' => self::SECRET],
                'mchat' => ['url' => 'https://mchat.test/api/v1/hub/events', 'secret' => 'mchat-secret'],
                'mbunie' => ['url' => 'https://mbunie.test/api/hub/events', 'secret' => self::MBUNIE_SECRET],
            ],
        ]);
    }

    private function challenge(string $verifier = self::VERIFIER): string
    {
        return rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    }

    /** @param array<string,string> $overrides */
    private function authorizeUrl(array $overrides = []): string
    {
        return '/sso/authorize?'.http_build_query(array_merge([
            'client' => 'vpn',
            'redirect_uri' => 'mvpn://sso',
            'state' => 'xyz',
            'code_challenge' => $this->challenge(),
            'code_challenge_method' => 'S256',
        ], $overrides));
    }

    /** Signs in, authorizes and returns the code from the redirect. */
    private function issueCode(User $user, array $overrides = []): string
    {
        $location = $this->actingAs($user)->get($this->authorizeUrl($overrides))->assertRedirect()->headers->get('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $this->assertSame('xyz', $query['state']);

        return $query['code'];
    }

    private function exchange(array $body, string $source = 'vpn', string $secret = self::SECRET)
    {
        $json = json_encode($body);
        $ts = now()->timestamp;

        return $this->call('POST', '/api/hub/sso/exchange', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_HUB_SOURCE' => $source,
            'HTTP_X_HUB_TIMESTAMP' => (string) $ts,
            'HTTP_X_HUB_SIGNATURE' => HubSignature::sign($secret, $ts, $json),
        ], $json);
    }

    public function test_guest_is_sent_to_login_first(): void
    {
        $this->get($this->authorizeUrl())->assertRedirect(route('login'));
    }

    public function test_code_exchanges_once_for_the_users_identity(): void
    {
        $user = User::factory()->create(['email' => 'amina@example.com', 'email_verified_at' => now()]);
        $code = $this->issueCode($user);

        $this->exchange(['code' => $code, 'code_verifier' => self::VERIFIER, 'redirect_uri' => 'mvpn://sso'])
            ->assertOk()
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonPath('user.email', 'amina@example.com')
            ->assertJsonPath('user.email_verified', true);

        // Single use.
        $this->exchange(['code' => $code, 'code_verifier' => self::VERIFIER, 'redirect_uri' => 'mvpn://sso'])
            ->assertStatus(400)->assertJson(['error' => 'invalid_grant']);
    }

    public function test_exchange_rejects_wrong_verifier_client_redirect_or_expired_code(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $ok = ['code_verifier' => self::VERIFIER, 'redirect_uri' => 'mvpn://sso'];

        $code = $this->issueCode($user);
        $this->exchange(['code' => $code] + ['code_verifier' => str_repeat('a', 43)] + $ok)->assertStatus(400);

        $code = $this->issueCode($user);
        $this->exchange(['code' => $code] + $ok, source: 'mchat', secret: 'mchat-secret')->assertStatus(400);

        $code = $this->issueCode($user);
        $this->exchange(['code' => $code, 'code_verifier' => self::VERIFIER, 'redirect_uri' => 'mvpn://other'])->assertStatus(400);

        $code = $this->issueCode($user);
        $this->travel(3)->minutes();
        $this->exchange(['code' => $code] + $ok)->assertStatus(400);

        $this->exchange(['code' => 'x'] + $ok, secret: 'not-the-secret')->assertStatus(401);
    }

    public function test_only_registered_redirects_are_used(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);

        $this->actingAs($user)->get($this->authorizeUrl(['redirect_uri' => 'https://evil.example/cb']))->assertStatus(400);
        $this->actingAs($user)->get($this->authorizeUrl(['client' => 'unknown']))->assertStatus(400);
        $this->actingAs($user)->get($this->authorizeUrl(['redirect_uri' => 'http://127.0.0.1.evil.example/sso']))->assertStatus(400);

        // Desktop loopback on any port is fine.
        $code = $this->issueCode($user, ['redirect_uri' => 'http://127.0.0.1:53817/sso']);
        $this->assertSame('http://127.0.0.1:53817/sso', HubSsoCode::where('code_hash', hash('sha256', $code))->value('redirect_uri'));
    }

    public function test_inactive_accounts_cannot_use_sso(): void
    {
        $user = User::factory()->create(['email_verified_at' => now(), 'status' => 'suspended']);

        $this->actingAs($user)->get($this->authorizeUrl())->assertStatus(403);
    }

    public function test_mbunie_exchange_returns_the_active_ai_plan(): void
    {
        $user = User::factory()->create(['email' => 'ai@example.com', 'email_verified_at' => now()]);
        $product = Product::factory()->create(['status' => 'published']);
        $plan = Plan::factory()->create([
            'product_id' => $product->id, 'status' => 'active', 'duration_days' => 30,
            'name' => 'Plus', 'mbunie_plan_code' => 'plus',
        ]);
        $account = Account::factory()->create(['product_id' => $product->id]);
        $order = Order::factory()->create([
            'user_id' => $user->id, 'product_id' => $product->id, 'plan_id' => $plan->id,
            'amount' => $plan->price, 'status' => 'confirmed', 'confirmed_at' => now(),
        ]);
        $subscription = Subscription::create([
            'user_id' => $user->id, 'product_id' => $product->id, 'plan_id' => $plan->id,
            'account_id' => $account->id, 'order_id' => $order->id,
            'start_date' => now()->subDays(2)->toDateString(),
            'expiry_date' => now()->addDays(25)->toDateString(), 'status' => 'active',
        ]);

        $code = $this->issueCode($user, [
            'client' => 'mbunie', 'redirect_uri' => 'https://mbunie.tech/api/auth/hub/callback',
        ]);

        $this->exchange([
            'code' => $code, 'code_verifier' => self::VERIFIER,
            'redirect_uri' => 'https://mbunie.tech/api/auth/hub/callback',
        ], source: 'mbunie', secret: self::MBUNIE_SECRET)
            ->assertOk()
            ->assertJsonPath('user.email', 'ai@example.com')
            ->assertJsonPath('entitlement.plan', 'plus')
            ->assertJsonPath('entitlement.plan_name', 'Plus')
            ->assertJsonPath('entitlement.expires_at', $subscription->expiry_date->toDateString())
            ->assertJsonPath('entitlement.subscription_id', (string) $subscription->id);
    }

    public function test_mbunie_exchange_has_no_plan_without_a_mapped_subscription(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $code = $this->issueCode($user, [
            'client' => 'mbunie', 'redirect_uri' => 'https://mbunie.tech/api/auth/hub/callback',
        ]);

        $this->exchange([
            'code' => $code, 'code_verifier' => self::VERIFIER,
            'redirect_uri' => 'https://mbunie.tech/api/auth/hub/callback',
        ], source: 'mbunie', secret: self::MBUNIE_SECRET)
            ->assertOk()
            ->assertJsonPath('entitlement', null);
    }
}
