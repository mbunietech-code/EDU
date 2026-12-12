<?php

namespace Tests\Feature;

use App\Models\ResearchRequest;
use App\Models\ResearchRequestFile;
use App\Models\ResearchRequestStage;
use App\Models\User;
use App\Notifications\Admin\ResearchRequestActivity;
use App\Notifications\User\ResearchRequestUpdated;
use App\Services\ResearchRequestService;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** The customer proposes their own price; staff accept it or send another. */
class ResearchCounterOfferTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;

    private User $staff;

    private ResearchRequest $rr;

    private ResearchRequestService $service;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        Storage::fake(ResearchRequestFile::DISK);

        $this->service = app(ResearchRequestService::class);
        $this->customer = User::factory()->create();
        $this->staff = User::factory()->create(['is_admin' => true, 'role' => Permissions::ROLE_ADMIN, 'permissions' => ['research_requests.view', 'research_requests.manage']]);
        $this->rr = $this->service->create($this->customer, [
            'title' => 'Mobile money and small businesses',
            'research_type' => 'proposal',
            'description' => 'I need a full research proposal with background and methodology.',
            'academic_level' => 'bachelor',
        ]);
        $this->service->sendQuote($this->rr, $this->staff, 300000, 'TZS');
    }

    private function propose(float $amount)
    {
        return $this->post(route('user.research-requests.quote.counter', $this->rr), ['counter_amount' => $amount, 'reason' => 'My budget']);
    }

    public function test_customer_proposes_and_staff_accept_it(): void
    {
        $this->actingAs($this->customer)->get(route('user.research-requests.show', $this->rr))->assertSee('Propose my price');
        $this->propose(200000)->assertSessionHas('success');
        $this->assertSame('pending', $this->rr->fresh()->quote_status);
        Notification::assertSentTo($this->staff, ResearchRequestActivity::class, fn ($n) => $n->event === 'counter_offer');

        $this->actingAs($this->staff)->get(route('admin.research-requests.show', $this->rr))->assertOk()->assertSee('Customer proposes')->assertSee('My budget');
        // An amount other than the one waiting is refused.
        $this->post(route('admin.research-requests.quote.accept-counter', $this->rr), ['counter_amount' => 150000])->assertSessionHas('error');
        $this->post(route('admin.research-requests.quote.accept-counter', $this->rr), ['counter_amount' => 200000])->assertSessionHas('success');

        $rr = $this->rr->fresh();
        $this->assertSame('accepted', $rr->quote_status);
        $this->assertSame(200000.0, (float) $rr->quote_amount);
        $this->assertNull($rr->counter_amount);
        $this->assertSame(ResearchRequestStage::IN_PROGRESS, $rr->stage->key);
        Notification::assertSentTo($this->customer, ResearchRequestUpdated::class, fn ($n) => str_contains($n->message, 'was accepted'));

        // Agreed: no more bargaining.
        $this->actingAs($this->customer);
        $this->propose(100000)->assertSessionHasErrors('counter_amount');
    }

    public function test_new_price_or_answer_clears_the_proposal_and_declined_quotes_can_be_countered(): void
    {
        $this->actingAs($this->customer);
        $this->propose(200000);
        $this->service->sendQuote($this->rr->fresh(), $this->staff, 250000, 'TZS');
        $this->assertNull($this->rr->fresh()->counter_amount);

        $this->post(route('user.research-requests.quote.decline', $this->rr));
        $this->get(route('user.research-requests.show', $this->rr))->assertSee('Propose the price that works for you');
        $this->propose(220000)->assertSessionHas('success');
        $this->assertSame(220000.0, (float) $this->rr->fresh()->counter_amount);
    }

    public function test_only_the_owner_proposes_and_only_managers_accept(): void
    {
        $this->actingAs(User::factory()->create());
        $this->propose(200000)->assertNotFound();

        $this->actingAs($this->customer);
        $this->propose(300000)->assertSessionHasErrors('counter_amount');
        $this->propose(0)->assertSessionHasErrors('counter_amount');
        $this->post(route('admin.research-requests.quote.accept-counter', $this->rr), ['counter_amount' => 200000])->assertForbidden();
        $this->assertSame('pending', $this->rr->fresh()->quote_status);
    }

    public function test_app_can_propose_a_price(): void
    {
        Sanctum::actingAs($this->customer);

        $this->postJson('/api/research-requests/'.$this->rr->id.'/quote/counter', ['counter_amount' => 180000])->assertOk()
            ->assertJsonPath('data.quote.counter.amount', 180000)
            ->assertJsonPath('data.can.counter_quote', true);
    }
}
