<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VaultThrottleTest extends TestCase
{
    use RefreshDatabase;

    /** Requests elsewhere must not use up the vault PIN limit. */
    public function test_vault_pin_limit_counts_only_pin_attempts(): void
    {
        $this->withoutMiddleware(\Illuminate\Auth\Middleware\Authorize::class);
        $this->actingAs(User::factory()->create(['role' => 'admin', 'permissions' => null]));

        $pin = fn () => $this->post(route('admin.vault.pin.verify'), ['pin' => '000000'])->status();

        for ($i = 0; $i < 10; $i++) {
            $this->assertNotSame(429, $pin());
        }
        $this->assertSame(429, $pin(), 'the PIN is still protected against guessing');

        $this->assertNotSame(429, $this->post(route('admin.vault.pin.set'), [])->status());
    }
}
