<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MbunieTechSsoTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'test-shared-secret';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.mbunietech' => ['url' => 'https://mt.test', 'secret' => self::SECRET, 'files_url' => 'https://files.test/auth/sso']]);
    }

    private function claims(string $location, string $url = 'https://mt.test/auth/sso'): array
    {
        $this->assertStringStartsWith($url.'?token=', $location);
        parse_str(parse_url($location, PHP_URL_QUERY), $query);
        [$header, $payload, $signature] = explode('.', $query['token']);
        $expected = rtrim(strtr(base64_encode(hash_hmac('sha256', "$header.$payload", self::SECRET, true)), '+/', '-_'), '=');
        $this->assertSame($expected, $signature);

        return json_decode(base64_decode(strtr($payload, '-_', '+/')), true);
    }

    public function test_launch_needs_a_sign_in(): void
    {
        $this->get('/sso/launch?target=mt')->assertRedirect(route('login'));
    }

    public function test_launch_sends_a_signed_token_for_an_ordinary_user(): void
    {
        $user = User::factory()->create(['status' => 'active', 'email_verified_at' => now()]);

        $claims = $this->claims($this->actingAs($user)->get('/sso/launch?target=mt')->headers->get('Location'));

        $this->assertSame('mt', $claims['aud']);
        $this->assertSame(strtolower($user->email), $claims['sub']);
        $this->assertSame('user', $claims['role']);
        $this->assertLessThanOrEqual(90, $claims['exp'] - $claims['iat']);
    }

    public function test_unverified_email_and_unknown_target_get_no_token(): void
    {
        $unverified = User::factory()->create(['status' => 'active', 'email_verified_at' => null]);
        $location = (string) $this->actingAs($unverified)->get('/sso/launch?target=mt')->headers->get('Location');
        $this->assertStringNotContainsString('mt.test', $location);

        $user = User::factory()->create(['status' => 'active', 'email_verified_at' => now()]);
        $this->actingAs($user)->get('/sso/launch?target=other')->assertNotFound();
    }

    public function test_an_account_made_without_the_email_code_gets_no_token(): void
    {
        $user = User::factory()->create(['status' => 'active', 'email_verified_at' => now()]);
        \App\Models\ActivityLog::log('registered_without_code', 'User', $user->id);

        $this->actingAs($user)->get('/sso/launch?target=mt')->assertForbidden();
    }

    public function test_file_sharing_takes_administrators_only(): void
    {
        $user = User::factory()->create(['status' => 'active', 'email_verified_at' => now()]);
        $this->actingAs($user)->get('/sso/launch?target=files')->assertForbidden();

        $admin = User::factory()->create(['status' => 'active', 'email_verified_at' => now()]);
        $admin->forceFill(['is_admin' => true])->save();
        $location = (string) $this->actingAs($admin)->get('/sso/launch?target=files')->headers->get('Location');
        $claims = $this->claims($location, 'https://files.test/auth/sso');

        $this->assertSame('files', $claims['aud']);
        $this->assertContains($claims['role'], ['admin', 'super_admin']);
    }

    public function test_logout_needs_a_valid_signature_and_our_own_address(): void
    {
        $user = User::factory()->create(['status' => 'active', 'email_verified_at' => now()]);
        $link = function (string $redirect, int $exp, ?string $sig = null) {
            $sig ??= hash_hmac('sha256', "logout\n{$redirect}\n{$exp}", self::SECRET);

            return '/sso/logout?'.http_build_query(compact('redirect', 'exp', 'sig'));
        };

        $this->actingAs($user)->get($link('https://mt.test/login', time() + 300, 'wrong'))->assertForbidden();
        $this->actingAs($user)->get($link('https://evil.test/login', time() + 300))->assertForbidden();
        $this->actingAs($user)->get($link('https://mt.test/login', time() - 1))->assertForbidden();
        $this->assertAuthenticated();

        $this->actingAs($user)->get($link('https://mt.test/login', time() + 300))->assertRedirect('https://mt.test/login');
        $this->assertGuest();
    }
}
