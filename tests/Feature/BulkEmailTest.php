<?php

namespace Tests\Feature;

use App\Mail\BulkEmailMessage;
use App\Models\BulkEmail;
use App\Models\BulkEmailOptOut;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\BulkEmailAudience;
use App\Services\BulkEmailSender;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class BulkEmailTest extends TestCase
{
    use RefreshDatabase;

    private int $n = 0;

    private function customer(string $name, array $extra = []): User
    {
        return User::factory()->create(array_merge(['name' => $name, 'email' => strtolower(str_replace(' ', '.', $name)).'@example.test', 'email_verified_at' => now()], $extra));
    }

    private function buy(User $u, Product $p, float $amount = 10000, int $daysAgo = 1, string $status = 'confirmed'): Order
    {
        $o = Order::create(['user_id' => $u->id, 'product_id' => $p->id, 'order_number' => 'B-'.(++$this->n), 'amount' => $amount, 'status' => $status]);
        $o->forceFill(['created_at' => now()->subDays($daysAgo)])->save();

        return $o;
    }

    private function product(string $name): Product
    {
        return Product::create(['name' => $name, 'slug' => strtolower($name), 'price' => 1000, 'is_active' => true]);
    }

    private function emails(array $filters): array
    {
        return app(BulkEmailAudience::class)->users($filters)->orderBy('id')->pluck('email')->all();
    }

    public function test_filters_pick_the_right_customers_and_never_staff(): void
    {
        $gpt = $this->product('ChatGPT');
        $claude = $this->product('Claude');
        $a = $this->customer('Ann Buyer');
        $b = $this->customer('Ben Lapsed');
        $c = $this->customer('Cy Never');
        $this->customer('Dee Unverified', ['email_verified_at' => null]);
        $this->customer('Eve Suspended', ['status' => 'suspended']);
        $this->customer('Fay Staff', ['is_admin' => true]);
        $this->customer('Gus Out');
        BulkEmailOptOut::create(['email' => 'gus.out@example.test', 'created_at' => now()]);
        $this->buy($a, $gpt, 20000, 3);
        $this->buy($b, $claude, 50000, 200);
        $this->buy($a, $claude, 0, 1, 'pending');

        $this->assertSame(['ann.buyer@example.test', 'ben.lapsed@example.test', 'cy.never@example.test'], $this->emails([]));
        $this->assertSame(['ann.buyer@example.test'], $this->emails(['product_ids' => [$gpt->id]]));
        $this->assertSame(['ben.lapsed@example.test'], $this->emails(['product_ids' => [$claude->id]]));
        $this->assertSame(['cy.never@example.test'], $this->emails(['purchase' => 'never']));
        $this->assertSame(['ann.buyer@example.test'], $this->emails(['window' => 'within', 'days' => 30]));
        $this->assertSame(['ben.lapsed@example.test'], $this->emails(['window' => 'lapsed', 'days' => 90]));
        $this->assertSame(['ben.lapsed@example.test'], $this->emails(['min_spent' => 30000]));
        $this->assertContains('dee.unverified@example.test', $this->emails(['verified_only' => false]));
    }

    public function test_a_campaign_goes_out_a_few_a_minute_and_respects_unsubscribes(): void
    {
        Mail::fake();
        config(['bulkmail.per_minute' => 2]);
        $ann = $this->customer('Ann One');
        $this->customer('Ben Two');
        $this->customer('Cy Three');
        $admin = User::factory()->create(['is_admin' => true, 'role' => Permissions::ROLE_ADMIN, 'permissions' => ['bulk_email.send']]);

        $this->actingAs($admin)->post(route('admin.bulk-emails.preview'), ['verified_only' => 1])->assertOk()->assertSee('3 people');
        $this->post(route('admin.bulk-emails.test'), ['subject' => 'Hello', 'body' => 'Hi {name}'])->assertSessionHas('success');
        Mail::assertSent(BulkEmailMessage::class, fn ($m) => $m->hasTo($admin->email) && str_starts_with($m->subjectLine, '[Test]'));

        $this->post(route('admin.bulk-emails.store'), ['subject' => 'Offer', 'body' => 'Hi {name}, see https://mbuniehub.com', 'verified_only' => 1])->assertRedirect();
        $campaign = BulkEmail::firstOrFail();
        $this->get(route('admin.bulk-emails.index'))->assertOk()->assertSee('Offer')->assertSee('0 of 3 sent');
        $this->get(route('admin.bulk-emails.create'))->assertOk()->assertSee('Check who this reaches');
        $this->get('/admin/bulk-emails/preview')->assertRedirect(route('admin.bulk-emails.create'));
        $this->assertSame(3, $campaign->recipients()->count());

        $sender = app(BulkEmailSender::class);
        $this->assertSame(2, $sender->tick(2));
        $this->assertSame('sending', $campaign->fresh()->status);

        // Someone unsubscribes before their turn: they are skipped, the campaign still ends.
        $last = $campaign->recipients()->where('status', 'pending')->firstOrFail();
        $this->get(\Illuminate\Support\Facades\URL::signedRoute('bulkmail.unsubscribe', ['user' => $last->user_id]))->assertOk()->assertSee('Yes, stop the emails');
        $this->post(\Illuminate\Support\Facades\URL::signedRoute('bulkmail.unsubscribe', ['user' => $last->user_id]))->assertOk()->assertSee('no longer get');
        $this->assertSame(0, $sender->tick(2));
        $this->assertSame('done', $campaign->fresh()->status);
        $this->assertSame('skipped', $last->fresh()->status);
        Mail::assertSent(BulkEmailMessage::class, fn ($m) => $m->hasTo($ann->email) && str_contains(BulkEmailMessage::personalise($m->bodyText, 'Ann One'), 'Hi Ann,'));
        $this->get(route('admin.bulk-emails.show', $campaign))->assertOk()->assertSee('Unsubscribed');
    }

    public function test_a_broken_mail_setting_pauses_the_campaign_instead_of_failing_everyone(): void
    {
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP down'));
        foreach (['A One', 'B Two', 'C Three', 'D Four', 'E Five'] as $name) {
            $this->customer($name);
        }
        $admin = User::factory()->create(['is_admin' => true, 'role' => Permissions::ROLE_ADMIN, 'permissions' => ['bulk_email.send']]);
        $campaign = app(BulkEmailSender::class)->start($admin, 'S', 'B', [], app(BulkEmailAudience::class));

        app(BulkEmailSender::class)->tick(10);

        $this->assertSame('paused', $campaign->fresh()->status);
        $this->assertSame(3, $campaign->recipients()->where('status', 'failed')->count());
        $this->assertSame(2, $campaign->recipients()->where('status', 'pending')->count());
    }

    public function test_only_people_with_the_permission_can_open_it_and_links_cannot_be_forged(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true, 'role' => Permissions::ROLE_ADMIN, 'permissions' => ['users.view']]))
            ->get(route('admin.bulk-emails.index'))->assertForbidden();
        $this->actingAs(User::factory()->create())->post(route('admin.bulk-emails.store'), ['subject' => 'x', 'body' => 'y'])->assertForbidden();

        $victim = $this->customer('Vic Tim');
        $this->get(route('bulkmail.unsubscribe', ['user' => $victim->id]))->assertForbidden();
        $this->assertSame(0, BulkEmailOptOut::count());
    }
}
