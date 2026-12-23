<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductPriceDisplayTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_product_page_shows_yuan_first_then_shillings_and_dollars(): void
    {
        $product = Product::factory()->create(['status' => 'published', 'type' => 'subscription']);
        Plan::factory()->create(['product_id' => $product->id, 'price' => 30000]);

        $this->actingAs(\App\Models\User::factory()->create(['email_verified_at' => now()]))
            ->get(route('public.products.show', $product))->assertOk()
            ->assertSeeInOrder(['text-green-700">&yen;', 'text-gray-900">TZS 30,000', 'USD'], false);
    }
}
