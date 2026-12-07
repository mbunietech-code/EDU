<?php

namespace Tests\Feature;

use App\Models\ResearchRequest;
use App\Models\ResearchRequestFile;
use App\Models\User;
use App\Services\DocumentStore;
use App\Support\DocxFile;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DocumentAttachPdfTest extends TestCase
{
    use RefreshDatabase;

    private function staff(array $perms): User
    {
        return User::factory()->create(['is_admin' => true, 'role' => Permissions::ROLE_ADMIN, 'permissions' => $perms]);
    }

    private function pdf(string $body = "%PDF-1.4\n1 0 obj<<>>endobj\n%%EOF"): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('x.pdf', $body);
    }

    public function test_pdf_lands_on_the_request_as_an_internal_note_the_customer_never_sees(): void
    {
        Storage::fake('private');
        $customer = User::factory()->create();
        $rr = ResearchRequest::create(['user_id' => $customer->id, 'title' => 'T', 'research_type' => 'proposal', 'academic_level' => 'degree', 'description' => 'x']);
        $team = $this->staff(['documents.manage', 'research_requests.manage', 'research_requests.view']);
        $doc = app(DocumentStore::class)->create($team, 'Proposal', DocxFile::blank());
        $stageBefore = $rr->fresh()->research_request_stage_id ?? null;

        $this->actingAs($team)->postJson(route('admin.documents.attach-pdf', $doc), ['research_request_id' => $rr->id, 'pdf' => $this->pdf()])
            ->assertOk()->assertJson(['attached' => true]);

        $file = ResearchRequestFile::firstOrFail();
        $this->assertTrue($file->is_internal);
        $this->assertSame($rr->id, $file->research_request_id);
        $this->assertStringEndsWith('.pdf', $file->path);
        Storage::disk('private')->assertExists($file->path);
        $this->assertSame(0, ResearchRequestFile::forCustomer()->count());
        $this->assertSame($stageBefore, $rr->fresh()->research_request_stage_id ?? null);
    }

    public function test_needs_manage_permission_and_a_real_pdf(): void
    {
        Storage::fake('private');
        $rr = ResearchRequest::create(['user_id' => User::factory()->create()->id, 'title' => 'T', 'research_type' => 'proposal', 'academic_level' => 'degree', 'description' => 'x']);
        $viewOnly = $this->staff(['documents.manage', 'research_requests.view']);
        $doc = app(DocumentStore::class)->create($viewOnly, 'D', DocxFile::blank());

        $this->actingAs($viewOnly)->postJson(route('admin.documents.attach-pdf', $doc), ['research_request_id' => $rr->id, 'pdf' => $this->pdf()])->assertForbidden();

        $team = $this->staff(['documents.manage', 'research_requests.manage']);
        $doc2 = app(DocumentStore::class)->create($team, 'D2', DocxFile::blank());
        $this->actingAs($team)->postJson(route('admin.documents.attach-pdf', $doc2), ['research_request_id' => $rr->id, 'pdf' => $this->pdf('not a pdf at all')])->assertStatus(422);
        $this->actingAs($team)->postJson(route('admin.documents.attach-pdf', $doc2), ['research_request_id' => 99999, 'pdf' => $this->pdf()])->assertStatus(422);
        $this->assertSame(0, ResearchRequestFile::count());
    }
}
