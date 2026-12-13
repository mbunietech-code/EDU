<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ThrottlePerRouteTest extends TestCase
{
    public function test_one_route_never_uses_up_another_routes_limit(): void
    {
        Route::get('/_t/busy', fn () => 'ok')->middleware('throttle:100,1');
        Route::get('/_t/strict', fn () => 'ok')->middleware('throttle:2,1');
        Route::get('/_t/item/{id}', fn () => 'ok')->middleware('throttle:2,1');

        for ($i = 0; $i < 5; $i++) {
            $this->get('/_t/busy')->assertOk();
        }

        $this->get('/_t/strict')->assertOk();
        $this->get('/_t/strict')->assertOk();
        $this->get('/_t/strict')->assertStatus(429);

        // Changing the id in the address does not reset a route's limit.
        $this->get('/_t/item/1')->assertOk();
        $this->get('/_t/item/2')->assertOk();
        $this->get('/_t/item/3')->assertStatus(429);
    }
}
