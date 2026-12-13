<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\CurrencyRateService;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ManualExchangeRateTest extends TestCase
{
    use RefreshDatabase;

    public function test_rates_typed_in_finance_replace_the_internet_ones(): void
    {
        Cache::flush();
        Http::fake(['api.exchangerate-api.com/*' => Http::response(['rates' => ['USD' => 0.0004, 'CNY' => 0.0027]])]);
        $this->actingAs(User::factory()->create(['is_admin' => true, 'role' => Permissions::ROLE_SUPER_ADMIN]))
            ->withSession(['fin_unlocked_at' => time()]);

        $this->assertSame(0.0004, app(CurrencyRateService::class)->rates()['USD']);
        $this->get(route('fin.settings.index', ['tab' => 'currencies']))->assertOk()->assertSee('Still taken from the internet');

        $this->put(route('fin.settings.rates'), ['usd' => 2700, 'cny' => 400])->assertSessionHas('success');

        $service = app(CurrencyRateService::class);
        $this->assertEqualsWithDelta(10.0, $service->convert(27000, 'USD'), 0.001);
        $this->assertEqualsWithDelta(10.0, $service->convert(4000, 'CNY'), 0.001);
        $this->get(route('fin.settings.index', ['tab' => 'currencies']))->assertSee('Set by hand')->assertSee('2700');

        // A slip of the finger is refused: card payments are charged with these.
        $this->put(route('fin.settings.rates'), ['usd' => 270, 'cny' => 400])->assertSessionHasErrors('usd');
        $this->assertEqualsWithDelta(10.0, $service->convert(27000, 'USD'), 0.001);
    }
}
