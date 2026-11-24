<?php

namespace Tests\Feature\Api;

use App\Models\FinanceCapitalEntry;
use App\Models\Setting;
use App\Models\User;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FinanceLoanApiTest extends TestCase
{
    use RefreshDatabase;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::set('finance_pin', '123456');
        $admin = User::factory()->create(['is_admin' => true, 'role' => Permissions::ROLE_SUPER_ADMIN, 'permissions' => null]);
        $this->token = $admin->createToken('app')->plainTextToken;
    }

    private function api(string $method, string $uri, array $data = [])
    {
        return $this->withHeader('Authorization', 'Bearer '.$this->token)->json($method, '/api/admin/finance'.$uri, $data);
    }

    private function unlock(): void
    {
        $this->api('POST', '/unlock', ['pin' => '123456'])->assertOk();
    }

    public function test_loans_can_be_repaid_from_the_app(): void
    {
        $this->api('GET', '/loans')->assertStatus(423);
        $this->unlock();
        $loan = FinanceCapitalEntry::create(['label' => 'Grammarly', 'amount' => 250000, 'source' => 'Rhoda', 'is_loan' => true]);

        $this->api('POST', "/loans/{$loan->id}/repayments", ['amount' => 300000, 'paid_at' => now()->toDateString()])
            ->assertStatus(422)->assertJsonValidationErrors('amount');

        $this->api('POST', "/loans/{$loan->id}/repayments", ['amount' => 100000, 'paid_at' => now()->toDateString(), 'method' => 'M-Pesa'])
            ->assertCreated()
            ->assertJsonPath('data.outstanding', 150000);

        $this->api('GET', '/loans')->assertOk()->assertJsonPath('data.totals.outstanding', 150000);

        $loanDetail = $this->api('GET', "/loans/{$loan->id}")->assertOk()->assertJsonPath('data.repayments.0.method', 'M-Pesa');
        $repaymentId = $loanDetail->json('data.repayments.0.id');

        $this->api('DELETE', "/loans/{$loan->id}/repayments/{$repaymentId}", ['reason' => 'Mistake'])->assertOk();
        $this->api('GET', "/loans/{$loan->id}")->assertJsonPath('data.outstanding', 250000);
    }

    public function test_gateway_settings_for_the_admin_app(): void
    {
        $headers = ['Authorization' => 'Bearer '.$this->token];

        $this->withHeaders($headers)->putJson('/api/admin/payment-gateways/clickpesa', [
            'enabled' => true, 'client_id' => 'cp-id', 'api_key' => 'cp-secret',
        ])->assertOk()->assertJsonPath('ready', true);

        $list = $this->withHeaders($headers)->getJson('/api/admin/payment-gateways')->assertOk();
        $clickpesa = collect($list->json('data'))->firstWhere('key', 'clickpesa');
        $this->assertTrue($clickpesa['ready']);
        $apiKey = collect($clickpesa['fields'])->firstWhere('key', 'api_key');
        $this->assertNull($apiKey['value']);
        $this->assertTrue($apiKey['is_set']);
        $this->assertStringContainsString('/api/payments/callback/clickpesa/', $clickpesa['callback_url']);

        Http::fake(['api.clickpesa.com/*' => Http::response(['token' => 'Bearer ok'])]);
        $this->withHeaders($headers)->postJson('/api/admin/payment-gateways/clickpesa/test')
            ->assertOk()->assertJsonPath('ok', true);
    }
}
