<?php

namespace Tests\Feature;

use App\Models\ResearchFileAnnotation;
use App\Models\ResearchFileViewLog;
use App\Models\ResearchRequest;
use App\Models\ResearchRequestFile;
use App\Models\ResearchRequestStage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Secure reader: drafts and final work are view-only (no download) until the
 * request is completed; the page bytes only go to the reader's own request;
 * notes pinned on pages become one revision request; every open is logged.
 */
class ResearchSecureViewerTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;

    private ResearchRequest $rr;

    private ResearchRequestFile $draft;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Storage::fake(ResearchRequestFile::DISK);

        $this->customer = User::factory()->create();
        $this->rr = ResearchRequest::create([
            'user_id' => $this->customer->id, 'reference' => 'RR-VIEW-1', 'title' => 'Viewer', 'research_type' => 'proposal',
            'academic_level' => 'bachelor', 'description' => 'x', 'status' => ResearchRequest::ACTIVE,
            'stage_id' => ResearchRequestStage::byKey(ResearchRequestStage::DRAFT_READY)?->id,
        ]);
        Storage::disk(ResearchRequestFile::DISK)->put('t/draft.pdf', "%PDF-1.4\n%%EOF");
        $this->draft = ResearchRequestFile::create([
            'research_request_id' => $this->rr->id, 'user_id' => $this->customer->id, 'kind' => 'draft', 'is_internal' => false,
            'path' => 't/draft.pdf', 'original_name' => 'draft.pdf', 'mime' => 'application/pdf', 'size' => 20,
        ]);
    }

    public function test_draft_cannot_be_downloaded_but_can_be_opened_in_the_reader(): void
    {
        $this->actingAs($this->customer)->get(route('user.research-requests.file', [$this->rr, $this->draft]))->assertForbidden();
        $this->actingAs($this->customer)->get(route('user.research-requests.viewer', [$this->rr, $this->draft]))->assertOk()->assertSee('mbunietech');
        $this->assertSame(1, ResearchFileViewLog::where('action', 'open')->count());
    }

    public function test_stream_only_answers_the_reader_and_only_the_owner(): void
    {
        $url = route('user.research-requests.viewer.stream', [$this->rr, $this->draft]);

        $this->actingAs($this->customer)->get($url)->assertForbidden();
        $this->assertSame(1, ResearchFileViewLog::where('action', 'blocked')->count());

        $ok = $this->actingAs($this->customer)->get($url, ['X-Secure-Viewer' => '1', 'Sec-Fetch-Dest' => 'empty'])->assertOk();
        foreach (['no-store', 'no-cache', 'private'] as $directive) {
            $this->assertStringContainsString($directive, $ok->headers->get('Cache-Control'));
        }

        $this->actingAs($this->customer)->get($url, ['X-Secure-Viewer' => '1', 'Sec-Fetch-Dest' => 'document'])->assertForbidden();

        $this->actingAs(User::factory()->create())->get($url, ['X-Secure-Viewer' => '1'])->assertNotFound();
    }

    public function test_notes_become_one_revision_request(): void
    {
        $this->actingAs($this->customer)->postJson(route('user.research-requests.viewer.notes.store', [$this->rr, $this->draft]), [
            'page' => 2, 'x_pct' => 40, 'y_pct' => 20, 'body' => 'Add more sources here',
        ])->assertCreated();

        $this->actingAs($this->customer)->postJson(route('user.research-requests.viewer.notes.send', $this->rr))
            ->assertOk()->assertJsonStructure(['message', 'redirect']);

        $this->rr->refresh();
        $this->assertSame(1, $this->rr->revision_count);
        $this->assertNotNull(ResearchFileAnnotation::first()->sent_at);
        $this->assertStringContainsString('page 2', $this->rr->messages()->latest('id')->value('body'));
    }

    public function test_final_work_downloads_only_after_completion(): void
    {
        $this->draft->forceFill(['kind' => 'final'])->save();
        $this->actingAs($this->customer)->get(route('user.research-requests.file', [$this->rr, $this->draft]))->assertForbidden();

        $this->rr->forceFill(['status' => ResearchRequest::COMPLETED])->save();
        $this->actingAs($this->customer)->get(route('user.research-requests.file', [$this->rr, $this->draft]))->assertOk();
    }
}
