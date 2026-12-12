<?php

namespace Tests\Feature;

use App\Models\ContactMessage;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use App\Notifications\Admin\NewContactMessage;
use App\Notifications\Admin\NewOrder;
use App\Notifications\Admin\NewPaymentProof;
use App\Notifications\Admin\TaskUpdated;
use App\Notifications\User\OrderCreated;
use App\Notifications\User\PaymentApproved;
use App\Notifications\User\PaymentRejected;
use App\Notifications\User\ResearchRequestUpdated;
use App\Services\NotificationSeen;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Seeing a thing reads its notification: for every admin when staff look, for yourself when a customer does. */
class NotificationSeenByTeamTest extends TestCase
{
    use RefreshDatabase;

    private User $a;

    private User $b;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->a = $this->superAdmin();
        $this->b = $this->superAdmin();
        $this->customer = User::factory()->create(['is_admin' => false]);
    }

    private function superAdmin(): User
    {
        return User::factory()->create(['is_admin' => true, 'role' => Permissions::ROLE_SUPER_ADMIN, 'permissions' => null]);
    }

    private function order(): Order
    {
        return $this->customer->orders()->create([
            'order_number' => 'MBT-'.Str::upper(Str::random(6)),
            'product_id' => Product::factory()->create()->id,
            'amount' => 500,
            'status' => 'pending',
        ]);
    }

    private function payment(Order $order): Payment
    {
        return Payment::create([
            'order_id' => $order->id, 'user_id' => $order->user_id, 'amount' => 500,
            'payment_method' => 'bank', 'transaction_reference' => Str::random(8), 'status' => 'pending',
        ]);
    }

    private function stored(User $user, string $type, array $data): DatabaseNotification
    {
        return DatabaseNotification::query()->create([
            'id' => (string) Str::uuid(), 'type' => $type, 'notifiable_type' => User::class,
            'notifiable_id' => $user->id, 'data' => $data,
        ]);
    }

    public function test_every_mapped_action_is_a_real_route(): void
    {
        $actions = collect(Route::getRoutes()->getRoutes())->map(fn ($r) => $r->getActionName())->flip();

        foreach (array_keys(NotificationSeen::ACTIONS) as $action) {
            $this->assertTrue($actions->has($action), $action.' is not routed');
        }
    }

    public function test_one_admin_opening_a_record_reads_it_for_all_admins(): void
    {
        $order = $this->order();
        $other = $this->order();
        $payment = $this->payment($order);

        $proofB = $this->stored($this->b, NewPaymentProof::class, ['payment_id' => $payment->id, 'message' => 'Proof']);
        $orderB = $this->stored($this->b, NewOrder::class, ['order_id' => $order->id, 'message' => 'Order']);
        $untouched = $this->stored($this->b, NewOrder::class, ['order_id' => $other->id, 'message' => 'Other order']);
        $customers = $this->stored($this->customer, OrderCreated::class, ['order_id' => $order->id, 'message' => 'Yours']);

        // A has no copy of their own; looking is still enough.
        $this->actingAs($this->a)->get(route('admin.payments.show', $payment))->assertOk();

        $this->assertNotNull($proofB->fresh()->read_at);
        $this->assertNotNull($orderB->fresh()->read_at);
        $this->assertNull($untouched->fresh()->read_at);
        $this->assertNull($customers->fresh()->read_at, 'a customer\'s own notice is theirs to see');
    }

    public function test_contact_message_read_on_the_web_or_in_the_app_reads_it_for_all(): void
    {
        foreach (['web', 'app'] as $where) {
            $message = ContactMessage::create(['name' => 'N', 'email' => 'n@example.com', 'subject' => $where, 'message' => 'Hi']);
            $theirs = $this->stored($this->b, NewContactMessage::class, ['contact_message_id' => $message->id, 'message' => $where]);

            if ($where === 'web') {
                $this->actingAs($this->a)->get(route('admin.contact-messages.show', $message))->assertOk();
            } else {
                Sanctum::actingAs($this->a);
                $this->getJson("/api/admin/contact-messages/{$message->id}")->assertOk();
            }

            $this->assertNotNull($theirs->fresh()->read_at, $where);
        }
    }

    public function test_an_admin_without_the_permission_clears_nothing_for_the_others(): void
    {
        $order = $this->order();
        $theirs = $this->stored($this->b, NewOrder::class, ['order_id' => $order->id, 'message' => 'Order']);
        $limited = User::factory()->create(['is_admin' => true, 'role' => Permissions::ROLE_ADMIN, 'permissions' => []]);

        $this->actingAs($limited)->get(route('admin.orders.show', $order))->assertForbidden();

        $this->assertNull($theirs->fresh()->read_at);
    }

    public function test_the_app_reads_a_customers_own_notices_only(): void
    {
        $order = $this->order();
        $payment = $this->payment($order);
        $mine = $this->stored($this->customer, OrderCreated::class, ['order_id' => $order->id, 'message' => 'Created']);
        $paid = $this->stored($this->customer, PaymentApproved::class, ['payment_id' => $payment->id, 'message' => 'Approved']);
        $staff = $this->stored($this->b, NewOrder::class, ['order_id' => $order->id, 'message' => 'Order']);

        Sanctum::actingAs($this->customer);
        $this->getJson("/api/orders/{$order->id}")->assertOk();

        $this->assertNotNull($mine->fresh()->read_at);
        $this->assertNotNull($paid->fresh()->read_at, 'the order page shows the payment too');
        $this->assertNull($staff->fresh()->read_at);
    }

    public function test_marking_read_in_the_app_is_shared_but_personal_alerts_are_not(): void
    {
        $mine = $this->stored($this->a, NewOrder::class, ['order_id' => 1, 'message' => 'Same']);
        $theirs = $this->stored($this->b, NewOrder::class, ['order_id' => 1, 'message' => 'Same']);
        $myTask = $this->stored($this->a, TaskUpdated::class, ['task_id' => 1, 'message' => 'Task changed']);
        $theirTask = $this->stored($this->b, TaskUpdated::class, ['task_id' => 1, 'message' => 'Task changed']);

        Sanctum::actingAs($this->a);
        $this->postJson('/api/notifications/read-all')->assertOk();

        $this->assertNotNull($mine->fresh()->read_at);
        $this->assertNotNull($theirs->fresh()->read_at);
        $this->assertNotNull($myTask->fresh()->read_at);
        $this->assertNull($theirTask->fresh()->read_at);
    }

    public function test_alerts_already_dealt_with_are_closed_on_the_schedule(): void
    {
        $open = $this->order();
        $done = $this->order();
        $done->update(['status' => 'confirmed']);
        $waiting = $this->stored($this->b, NewOrder::class, ['order_id' => $open->id, 'message' => 'Waiting']);
        $handled = $this->stored($this->b, NewOrder::class, ['order_id' => $done->id, 'message' => 'Handled']);
        $deleted = $this->stored($this->b, NewContactMessage::class, ['contact_message_id' => 999, 'message' => 'Gone']);

        $this->assertSame(2, app(NotificationSeen::class)->settleHandled());

        $this->assertNull($waiting->fresh()->read_at);
        $this->assertNotNull($handled->fresh()->read_at);
        $this->assertNotNull($deleted->fresh()->read_at);
    }

    public function test_news_closes_after_a_day_but_what_waits_for_action_stays(): void
    {
        $news = $this->stored($this->customer, PaymentApproved::class, ['payment_id' => 1, 'message' => 'Approved']);
        $progress = $this->stored($this->customer, ResearchRequestUpdated::class, ['event' => 'stage', 'message' => 'Moved on']);
        $quote = $this->stored($this->customer, ResearchRequestUpdated::class, ['event' => 'quote', 'message' => 'Price']);
        $rejected = $this->stored($this->customer, PaymentRejected::class, ['payment_id' => 2, 'message' => 'Rejected']);
        $toCheck = $this->stored($this->a, NewPaymentProof::class, ['payment_id' => 3, 'message' => 'Proof']);

        $this->travel(23)->hours();
        $this->assertSame(0, app(NotificationSeen::class)->closeOldNews());

        $this->travel(2)->hours();
        $this->assertSame(2, app(NotificationSeen::class)->closeOldNews());

        $this->assertNotNull($news->fresh()->read_at);
        $this->assertNotNull($progress->fresh()->read_at);
        $this->assertNull($quote->fresh()->read_at);
        $this->assertNull($rejected->fresh()->read_at);
        $this->assertNull($toCheck->fresh()->read_at);
    }

    public function test_the_old_research_review_link_opens_the_edit_page(): void
    {
        $this->actingAs($this->a)->get('/my-research/5')->assertRedirect(route('research.contributor.edit', 5));
    }
}
