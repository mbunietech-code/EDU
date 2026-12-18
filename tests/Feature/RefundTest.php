<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Order;
use App\Models\Plan;
use App\Models\Product;
use App\Models\Refund;
use App\Models\Subscription;
use App\Models\User;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class RefundTest extends TestCase
{
    use RefreshDatabase;

    private function subscription(int $daysAgo = 10): Subscription
    {
        $product = Product::factory()->create(['status' => 'published']);
        $plan = Plan::factory()->create(['product_id' => $product->id, 'duration_days' => 30, 'duration_type' => 'days']);
        $account = Account::factory()->create(['product_id' => $product->id, 'status' => 'assigned']);
        $sub = Subscription::factory()->create(['product_id' => $product->id, 'plan_id' => $plan->id, 'account_id' => $account->id, 'status' => 'active',
            'start_date' => now()->subDays($daysAgo), 'expiry_date' => now()->addDays(30 - $daysAgo)]);
        $sub->order->update(['status' => 'confirmed', 'amount' => 30000, 'plan_id' => $plan->id]);

        return $sub->fresh(['order', 'plan', 'account', 'user']);
    }

    private function admin(array $permissions): User
    {
        return User::factory()->create(['is_admin' => true, 'role' => Permissions::ROLE_ADMIN, 'permissions' => $permissions]);
    }

    public function test_the_unused_days_are_refunded_and_the_service_ends(): void
    {
        Mail::fake();
        $sub = $this->subscription(10);
        $admin = $this->admin(['subscriptions.view', 'refunds.manage']);

        // 30,000 for 30 days, asked after 10: 1,000 a day, 20,000 back.
        $this->actingAs($admin)->get(route('admin.subscriptions.show', $sub))->assertOk()->assertSee('To refund')->assertSee('TZS 20,000');
        // Asked five days ago: only 5 days used.
        $this->get(route('admin.subscriptions.show', [$sub, 'refund_date' => now()->subDays(5)->toDateString()]))->assertSee('TZS 25,000');

        $form = ['requested_on' => now()->toDateString(), 'method' => 'M-Pesa', 'reference' => 'ABC123', 'reason' => 'Customer asked'];
        $this->post(route('admin.subscriptions.refund', $sub), $form)->assertSessionHasNoErrors()->assertRedirect();

        $refund = Refund::firstOrFail();
        $this->assertEquals(20000, (float) $refund->amount);
        $this->assertSame(10, $refund->used_days);
        $this->assertSame('revoked', $sub->fresh()->status);
        $this->assertSame('available', $sub->account->fresh()->status);

        // Not twice.
        $this->post(route('admin.subscriptions.refund', $sub), $form)->assertSessionHasErrors('refund');
        $this->assertSame(1, Refund::count());
        $this->get(route('admin.subscriptions.show', $sub))->assertOk()->assertSee('ref ABC123');
    }

    public function test_a_day_used_costs_a_thirtieth_of_the_price_even_on_a_long_plan(): void
    {
        $sub = $this->subscription(6);
        $sub->plan->update(['duration_days' => 365]);
        $sub->order->update(['amount' => 50000]);
        $quotes = app(\App\Services\RefundService::class);

        $this->assertEquals(40000, $quotes->quote($sub->fresh(['order', 'plan']))['amount']);

        // After a month of a year's plan nothing is left.
        $sub->update(['start_date' => now()->subDays(45)]);
        $this->assertEquals(0, $quotes->quote($sub->fresh(['order', 'plan']))['amount']);
        $this->assertNotNull($quotes->quote($sub->fresh(['order', 'plan']))['error']);
    }

    public function test_only_admins_with_the_permission_can_refund(): void
    {
        $sub = $this->subscription();
        $form = ['requested_on' => now()->toDateString(), 'method' => 'M-Pesa', 'reference' => 'X', 'reason' => 'y'];

        $this->actingAs($this->admin(['subscriptions.view', 'subscriptions.manage']))
            ->get(route('admin.subscriptions.show', $sub))->assertOk()->assertDontSee('To refund');
        $this->post(route('admin.subscriptions.refund', $sub), $form)->assertForbidden();
        $this->actingAs($sub->user)->post(route('admin.subscriptions.refund', $sub), $form)->assertForbidden();
        $this->assertSame(0, Refund::count());
    }
}
