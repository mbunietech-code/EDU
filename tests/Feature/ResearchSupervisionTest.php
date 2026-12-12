<?php

namespace Tests\Feature;

use App\Models\ResearchRequest;
use App\Models\ResearchRequestFile;
use App\Models\ResearchRequestStage;
use App\Models\User;
use App\Notifications\Admin\ResearchRequestActivity;
use App\Services\ResearchRequestService;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** An instructor supervises assigned research work without learning who the student is. */
class ResearchSupervisionTest extends TestCase
{
    use RefreshDatabase;

    private User $student;

    private User $coordinator;

    private User $instructor;

    private ResearchRequest $rr;

    private ResearchRequestService $service;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        Storage::fake(ResearchRequestFile::DISK);

        $this->service = app(ResearchRequestService::class);
        $this->student = User::factory()->create(['name' => 'Zawadi Mwakyusa', 'email' => 'zawadi@example.test']);
        $this->coordinator = $this->admin(['research_requests.view', 'research_requests.manage']);
        $this->instructor = $this->admin(['research_requests.supervise']);

        $this->rr = $this->service->create($this->student, [
            'title' => 'Proposal by Zawadi Mwakyusa',
            'research_type' => 'proposal',
            'description' => 'My name is Zawadi, write to zawadi@example.test. I need a proposal.',
            'academic_level' => 'bachelor',
        ], [UploadedFile::fake()->create('Mwakyusa_brief.pdf', 10, 'application/pdf')]);
        $this->service->assign($this->rr, $this->coordinator, $this->instructor);
        $this->service->customerMessage($this->rr, $this->student, 'Hello, Zawadi here');
    }

    private function admin(array $permissions): User
    {
        return User::factory()->create(['is_admin' => true, 'role' => Permissions::ROLE_ADMIN, 'permissions' => $permissions]);
    }

    public function test_instructor_sees_the_work_but_never_the_student(): void
    {
        $this->actingAs($this->instructor);

        foreach ([route('admin.research-supervision.index'), route('admin.research-supervision.show', $this->rr)] as $url) {
            $this->get($url)->assertOk()->assertSee($this->rr->reference)
                ->assertDontSee('Zawadi')->assertDontSee('Mwakyusa')->assertDontSee('zawadi@example.test');
        }
        $this->get(route('admin.research-supervision.show', $this->rr))->assertSee('student-file-')->assertSee('[student] here');

        $file = $this->rr->files()->firstOrFail();
        $download = $this->get(route('admin.research-supervision.file', [$this->rr, $file]))->assertOk();
        $this->assertStringContainsString('student-file-'.$file->id.'.pdf', $download->headers->get('content-disposition'));
    }

    public function test_instructor_notifications_hide_the_student(): void
    {
        Notification::assertSentTo($this->instructor, ResearchRequestActivity::class, function ($n) {
            $data = $n->toDatabase($this->instructor);
            $text = $data['title'].' '.$data['message'];

            return ! str_contains($text, 'Zawadi') && ! str_contains($text, 'Mwakyusa')
                && $data['url'] === route('admin.research-supervision.show', $this->rr->id);
        });
    }

    public function test_instructor_is_kept_out_of_the_named_pages_and_others_work(): void
    {
        $this->actingAs($this->instructor);
        $this->get(route('admin.research-requests.index'))->assertForbidden();
        $this->get(route('admin.research-requests.show', $this->rr))->assertForbidden();

        $this->actingAs($this->admin(['research_requests.supervise']));
        $this->get(route('admin.research-supervision.show', $this->rr))->assertNotFound();
        $this->post(route('admin.research-supervision.message', $this->rr), ['body' => 'Hi'])->assertNotFound();

        $this->actingAs($this->admin(['orders.view']));
        $this->get(route('admin.research-supervision.index'))->assertForbidden();
    }

    public function test_instructor_replies_delivers_and_moves_the_work_forward(): void
    {
        $this->actingAs($this->instructor);
        $this->post(route('admin.research-supervision.message', $this->rr), ['body' => 'I will guide you'])->assertSessionHas('success');
        $this->post(route('admin.research-supervision.deliver', $this->rr), [
            'kind' => 'draft', 'files' => [UploadedFile::fake()->create('draft.pdf', 10, 'application/pdf')],
        ])->assertSessionHas('success');

        $stage = ResearchRequestStage::byKey(ResearchRequestStage::IN_PROGRESS);
        $this->post(route('admin.research-supervision.stage', $this->rr), ['stage_id' => $stage->id, 'progress' => 60])->assertSessionHas('success');
        $this->assertSame(60, $this->rr->fresh()->progress);

        // Closing the work (which unlocks downloads) is not the instructor's call.
        $closed = ResearchRequestStage::byKey(ResearchRequestStage::CLOSED);
        $this->post(route('admin.research-supervision.stage', $this->rr), ['stage_id' => $closed->id])->assertSessionHasErrors('stage_id');
        $this->post(route('admin.research-supervision.stage', $this->rr), ['stage_id' => $stage->id, 'progress' => 100])->assertSessionHasErrors('progress');
    }

    public function test_coordinator_is_asked_to_choose_an_instructor_once_the_price_is_accepted(): void
    {
        $this->service->assign($this->rr, $this->coordinator, null);
        $this->service->sendQuote($this->rr->fresh(), $this->coordinator, 100000, 'TZS');
        $this->service->answerQuote($this->rr->fresh(), $this->student, true);

        $this->actingAs($this->coordinator)->get(route('admin.research-requests.show', $this->rr))
            ->assertOk()->assertSee('Choose an instructor')->assertSee('(student name hidden)');
        Notification::assertSentTo($this->coordinator, ResearchRequestActivity::class,
            fn ($n) => str_contains($n->message, 'Choose an instructor'));
    }
}
