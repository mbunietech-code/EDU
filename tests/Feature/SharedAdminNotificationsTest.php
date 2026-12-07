<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\NeedsReply;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;
use Tests\TestCase;

class SharedAdminNotificationsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true, 'role' => Permissions::ROLE_ADMIN, 'permissions' => []]);
    }

    private function note(User $u, string $message, $at = null): DatabaseNotification
    {
        return DatabaseNotification::create([
            'id' => (string) Str::uuid(), 'type' => 'App\Notifications\Admin\Thing', 'notifiable_type' => User::class, 'notifiable_id' => $u->id,
            'data' => ['message' => $message], 'created_at' => $at ?? now(), 'updated_at' => $at ?? now(),
        ]);
    }

    public function test_when_one_admin_reads_an_alert_the_same_alert_is_read_for_the_other_admins(): void
    {
        $a = $this->admin(); $b = $this->admin(); $c = $this->admin();
        $na = $this->note($a, 'Payment waiting'); $nb = $this->note($b, 'Payment waiting'); $nc = $this->note($c, 'Payment waiting');
        $other = $this->note($b, 'A different alert');
        $old = $this->note($c, 'Payment waiting', now()->subHour());

        $this->actingAs($a)->post(route('admin.notifications.mark-read', $na->id))->assertRedirect();

        $this->assertNotNull($nb->fresh()->read_at);
        $this->assertNotNull($nc->fresh()->read_at);
        $this->assertNull($other->fresh()->read_at, 'a different alert stays unread');
        $this->assertNull($old->fresh()->read_at, 'the same words an hour ago stay unread');
    }

    public function test_opening_an_alert_also_counts_as_seen_for_the_others(): void
    {
        $a = $this->admin(); $b = $this->admin();
        $na = $this->note($a, 'Customer waiting'); $nb = $this->note($b, 'Customer waiting');

        $this->actingAs($a)->get(route('admin.notifications.open', $na->id));

        $this->assertNotNull($nb->fresh()->read_at);
    }

    public function test_customers_do_not_share_notifications(): void
    {
        $x = User::factory()->create(); $y = User::factory()->create();
        $nx = $this->note($x, 'Your order'); $ny = $this->note($y, 'Your order');

        $this->actingAs($x)->post(route('user.notifications.mark-read', $nx->id));

        $this->assertNull($ny->fresh()->read_at);
    }

    public function test_closing_remarks_do_not_need_a_reply_but_questions_and_requests_do(): void
    {
        foreach (['sawa', 'Sawa sawa', 'Asante', 'asante sana!', 'ok', 'Okay, thanks', 'poa', 'Nimepata, asante', 'thank you', '👍', 'Asante sana, Mungu akubariki', 'imekuwa sawa asante'] as $t) {
            $this->assertFalse(NeedsReply::check($t), $t);
        }
        foreach (['Naomba msaada na malipo', 'sawa lakini nimelipa 5000', 'asante, je order yangu itaisha lini?', 'hello', 'sijapata account yangu', '', 'ndio'] as $t) {
            $this->assertTrue(NeedsReply::check($t), $t);
        }
        $this->assertTrue(NeedsReply::check('sawa', 'image'));
    }
}
