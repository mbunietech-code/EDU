<?php

namespace Tests\Feature;

use App\Livewire\Shared\NotificationBell;
use App\Models\Conversation;
use App\Models\LearningRoom;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Notifications\Admin\ErrorOccurred;
use App\Notifications\Admin\NewOrder;
use App\Notifications\ChatMessageReceived;
use App\Notifications\Learning\LiveSessionScheduled;
use App\Notifications\Learning\LiveSessionStarted;
use App\Notifications\User\OrderCreated;
use App\Services\Learning\LiveNotificationSettler;
use App\Support\NotificationTarget;
use App\Support\Permissions;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * A notification that has been seen (clicked, or its page opened) leaves the
 * bell, the lists and the counts by itself. Nothing is deleted.
 */
class SeenNotificationsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['is_admin' => true, 'role' => Permissions::ROLE_SUPER_ADMIN, 'permissions' => null]);
        $this->customer = User::factory()->create(['is_admin' => false]);

        // The admin header counts today's events; that table ships only as database/alters/0052.
        if (! Schema::hasTable('calendar_events')) {
            Schema::create('calendar_events', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->string('visibility', 20)->default('admins');
                $table->date('event_date')->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }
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

    private function stored(User $user, string $type, array $data): DatabaseNotification
    {
        return DatabaseNotification::query()->create([
            'id' => (string) Str::uuid(),
            'type' => $type,
            'notifiable_type' => User::class,
            'notifiable_id' => $user->id,
            'data' => $data,
        ]);
    }

    public function test_clicking_a_notification_opens_its_page_and_removes_it_from_the_bell(): void
    {
        $order = $this->order();
        $clicked = $this->stored($this->customer, OrderCreated::class, ['order_id' => $order->id, 'message' => 'Clicked notice']);
        $this->stored($this->customer, 'test', ['message' => 'Still new notice']);

        $this->actingAs($this->customer);
        Livewire::test(NotificationBell::class)->assertViewHas('unreadCount', 2)->assertSee('Clicked notice')
            ->assertSee(route('user.notifications.open', $clicked->id));

        $this->get(route('user.notifications.open', $clicked->id))->assertRedirect(route('user.orders.show', $order));

        Livewire::test(NotificationBell::class)->assertViewHas('unreadCount', 1)
            ->assertDontSee('Clicked notice')->assertSee('Still new notice');
        // Kept, not deleted.
        $this->assertNotNull($clicked->fresh()->read_at);
    }

    public function test_the_list_shows_only_new_ones_and_seen_ones_can_still_be_looked_up(): void
    {
        foreach ([[$this->admin, 'admin'], [$this->customer, 'user']] as [$user, $side]) {
            $seen = $this->stored($user, 'test', ['message' => "Old {$side} notice"]);
            $seen->markAsRead();
            $this->stored($user, 'test', ['message' => "New {$side} notice"]);

            $this->actingAs($user)->get(route("{$side}.notifications.index"))->assertOk()
                ->assertViewHas('notifications', fn ($list) => $list->pluck('data.message')->all() === ["New {$side} notice"]);
            $this->actingAs($user)->get(route("{$side}.notifications.index", ['show' => 'seen']))->assertOk()
                ->assertViewHas('notifications', fn ($list) => $list->pluck('data.message')->all() === ["Old {$side} notice"]);

            // Looking at the list itself is not "seeing" each one.
            $this->assertSame(1, $user->unreadNotifications()->count());
        }
    }

    public function test_a_notification_without_a_page_is_shown_once_then_gone(): void
    {
        $notice = $this->stored($this->customer, 'test', ['message' => 'Just so you know', 'url' => 'https://evil.example.com/x']);

        $this->actingAs($this->customer)->get(route('user.notifications.open', $notice->id))
            ->assertRedirect(route('user.notifications.index'))
            ->assertSessionHas('success', 'Just so you know');
        $this->assertSame(0, $this->customer->unreadNotifications()->count());
    }

    public function test_nobody_can_open_someone_elses_notification(): void
    {
        $theirs = $this->stored($this->admin, 'test', ['message' => 'Admin only']);

        $this->actingAs($this->customer)->get(route('user.notifications.open', $theirs->id))->assertNotFound();
        $this->assertNull($theirs->fresh()->read_at);
    }

    public function test_opening_the_page_a_notification_points_to_clears_it(): void
    {
        $order = $this->order();
        $other = $this->order();
        $this->admin->notify(new NewOrder($order));
        $this->admin->notify(new NewOrder($other));
        $this->customer->notify(new OrderCreated($order));

        // Background requests do not count.
        $this->actingAs($this->admin)->getJson(route('admin.orders.show', $order));
        $this->assertSame(2, $this->admin->unreadNotifications()->count());

        $this->actingAs($this->admin)->get(route('admin.orders.show', $order))->assertOk();

        $this->assertSame([$other->id], $this->admin->unreadNotifications()->get()->pluck('data.order_id')->all());
        $this->assertSame(2, $this->admin->notifications()->count());
        // Only the viewer's own: the customer has not seen anything yet.
        $this->assertSame(1, $this->customer->unreadNotifications()->count());

        $this->actingAs($this->customer)->get(route('user.orders.show', $order))->assertOk();
        $this->assertSame(0, $this->customer->unreadNotifications()->count());
    }

    public function test_a_link_with_a_query_clears_only_on_that_view(): void
    {
        $this->stored($this->admin, 'test', ['message' => 'Filtered', 'url' => route('admin.notifications.index', ['show' => 'seen'])]);

        $this->actingAs($this->admin)->get(route('admin.notifications.index'))->assertOk();
        $this->assertSame(1, $this->admin->unreadNotifications()->count());

        $this->actingAs($this->admin)->get(route('admin.notifications.index', ['show' => 'seen']))->assertOk();
        $this->assertSame(0, $this->admin->unreadNotifications()->count());
    }

    public function test_a_server_error_notice_leads_to_the_log_not_to_the_page_that_crashed(): void
    {
        $notice = $this->stored($this->admin, ErrorOccurred::class, ['type' => 'error', 'error_log_id' => 7, 'url' => url('/my-orders'), 'message' => 'Server error']);

        $this->assertSame(route('admin.error-logs.show', 7), NotificationTarget::url($notice, $this->admin));

        $this->actingAs($this->admin)->get('/my-orders');
        $this->assertNull($notice->fresh()->read_at);
    }

    public function test_the_app_lists_only_new_notifications(): void
    {
        $this->stored($this->customer, 'test', ['message' => 'One']);
        $two = $this->stored($this->customer, 'test', ['message' => 'Two']);
        Sanctum::actingAs($this->customer);

        $this->postJson("/api/notifications/{$two->id}/read")->assertOk();

        $this->getJson('/api/notifications')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.message', 'One')
            ->assertJsonPath('meta.unread', 1);
        $this->assertSame(2, $this->customer->notifications()->count());
    }

    public function test_reading_a_chat_in_the_app_clears_its_notification(): void
    {
        $conversation = Conversation::create(['user_id' => $this->customer->id]);
        $this->customer->notify(new ChatMessageReceived($conversation, 'Admin'));
        $this->admin->notify(new ChatMessageReceived($conversation, $this->customer->name));

        Sanctum::actingAs($this->customer);
        $this->getJson('/api/chat')->assertOk();
        $this->assertSame(0, $this->customer->unreadNotifications()->count());
        $this->assertSame(1, $this->admin->unreadNotifications()->count());

        Sanctum::actingAs($this->admin);
        $this->getJson("/api/admin/chat/{$conversation->id}")->assertOk();
        $this->assertSame(0, $this->admin->unreadNotifications()->count());
    }

    public function test_a_missed_class_stays_until_it_is_seen_and_only_once(): void
    {
        $room = LearningRoom::create([
            'title' => 'Biology', 'host_id' => $this->admin->id, 'created_by' => $this->admin->id,
            'status' => 'scheduled', 'access' => 'public', 'scheduled_at' => now()->addHour(), 'duration_minutes' => 60,
        ]);
        $this->customer->notify(new LiveSessionScheduled($room));
        $this->travel(1)->minutes();
        $this->customer->notify(new LiveSessionStarted($room));
        $room->update(['status' => 'completed', 'ended_at' => now()]);

        LiveNotificationSettler::settle($this->customer);

        $unread = $this->customer->unreadNotifications()->get();
        $this->assertSame(['learning.room_missed'], $unread->pluck('data.type')->all());

        $this->actingAs($this->customer)->get(route('user.notifications.open', $unread->first()->id))->assertRedirect();
        $this->assertSame(0, $this->customer->unreadNotifications()->count());
    }
}
