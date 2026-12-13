<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use App\Services\ReportService;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ValuableCustomersTest extends TestCase
{
    use RefreshDatabase;

    private function admin(array $permissions): User
    {
        return User::factory()->create(['is_admin' => true, 'role' => Permissions::ROLE_ADMIN, 'permissions' => $permissions]);
    }

    private function order(User $user, float $amount, int $daysAgo = 0, string $status = 'confirmed'): void
    {
        static $n = 0;
        $order = Order::create(['user_id' => $user->id, 'order_number' => 'T-'.(++$n), 'amount' => $amount, 'status' => $status]);
        $order->forceFill(['created_at' => now()->subDays($daysAgo)])->save();
    }

    public function test_customers_are_ranked_by_confirmed_orders(): void
    {
        $big = User::factory()->create(['name' => 'Big Spender', 'email' => 'big@example.test']);
        $often = User::factory()->create(['name' => 'Often Buyer']);
        $this->order($big, 90000, 60);
        $this->order($often, 10000);
        $this->order($often, 10000);
        $this->order($often, 500000, 0, 'pending');
        $this->order($this->admin([]), 999999);
        $this->order(User::factory()->create(['email' => 'gaomuran1@gmail.com']), 888888, 200);

        $report = app(ReportService::class)->getValuableCustomers();
        $this->assertSame([$big->id, $often->id], $report['customers']->pluck('user_id')->all());
        $this->assertSame(['customers' => 2, 'total' => 110000.0, 'repeat' => 1, 'follow_up' => 1], $report['summary']);
        $this->assertSame($often->id, app(ReportService::class)->getValuableCustomers(0, 'orders')['customers']->first()->user_id);
        $this->assertSame([$often->id], app(ReportService::class)->getValuableCustomers(30)['customers']->pluck('user_id')->all());
        // The first customer stays the same whatever the period.
        $this->assertSame($big->id, app(ReportService::class)->getValuableCustomers(30)['first']->user_id);
        $this->assertSame($big->id, app(ReportService::class)->getValuableCustomers(0, 'first')['customers']->first()->user_id);

        $this->actingAs($this->admin(['reports.view', 'users.view']))->get(route('admin.reports.customers'))
            ->assertOk()->assertSeeInOrder(['Big Spender', 'Often Buyer'])->assertSee('big@example.test')->assertSee('Follow up')->assertSee('First customer');
    }

    public function test_contacts_need_users_view_and_the_page_needs_reports_view(): void
    {
        $this->order(User::factory()->create(['name' => 'Big Spender', 'email' => 'big@example.test']), 1000);

        $this->actingAs($this->admin(['reports.view']))->get(route('admin.reports.customers'))
            ->assertOk()->assertSee('Big Spender')->assertDontSee('big@example.test');
        $this->actingAs($this->admin(['users.view']))->get(route('admin.reports.customers'))->assertForbidden();
    }
}
