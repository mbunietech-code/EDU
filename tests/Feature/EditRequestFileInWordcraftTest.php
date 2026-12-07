<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\ResearchRequest;
use App\Models\ResearchRequestFile;
use App\Models\User;
use App\Support\DocxFile;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class EditRequestFileInWordcraftTest extends TestCase
{
    use RefreshDatabase;

    private function staff(array $perms): User
    {
        return User::factory()->create(['is_admin' => true, 'role' => Permissions::ROLE_ADMIN, 'permissions' => $perms]);
    }

    private function file(string $name, string $bytes): array
    {
        Storage::fake('private');
        $rr = ResearchRequest::create(['user_id' => User::factory()->create()->id, 'title' => 'T', 'research_type' => 'proposal', 'academic_level' => 'degree', 'description' => 'x']);
        $path = 'research-requests/'.$rr->id.'/abc.'.pathinfo($name, PATHINFO_EXTENSION);
        Storage::disk('private')->put($path, $bytes);
        $f = ResearchRequestFile::create(['research_request_id' => $rr->id, 'user_id' => $rr->user_id, 'kind' => 'draft', 'is_internal' => false, 'path' => $path, 'original_name' => $name, 'mime' => 'x', 'size' => strlen($bytes)]);

        return [$rr, $f];
    }

    public function test_a_copy_opens_in_the_editor_and_the_original_is_untouched(): void
    {
        $bytes = DocxFile::blank();
        [$rr, $f] = $this->file('Chapter one.docx', $bytes);
        $team = $this->staff(['documents.manage', 'research_requests.manage']);

        $res = $this->actingAs($team)->post(route('admin.research-requests.file.edit', [$rr, $f]));
        $doc = Document::firstOrFail();
        $res->assertRedirect(route('admin.documents.show', $doc));

        $this->assertSame($team->id, $doc->owner_id);
        $this->assertSame($rr->id, $doc->research_request_id);
        $this->assertStringContainsString('Chapter one', $doc->title);
        $this->assertSame($bytes, Storage::disk('private')->get($f->path));
    }

    public function test_needs_both_permissions_and_a_real_docx(): void
    {
        [$rr, $f] = $this->file('a.docx', DocxFile::blank());
        $this->actingAs($this->staff(['research_requests.manage']))->post(route('admin.research-requests.file.edit', [$rr, $f]))->assertForbidden();
        $this->actingAs($this->staff(['documents.manage']))->post(route('admin.research-requests.file.edit', [$rr, $f]))->assertForbidden();

        $team = $this->staff(['documents.manage', 'research_requests.manage']);
        [$rr2, $pdf] = $this->file('a.pdf', '%PDF-1.4');
        $this->actingAs($team)->post(route('admin.research-requests.file.edit', [$rr2, $pdf]))->assertStatus(422);
        [$rr3, $fake] = $this->file('broken.docx', 'not a zip');
        $this->actingAs($team)->post(route('admin.research-requests.file.edit', [$rr3, $fake]))->assertRedirect()->assertSessionHas('error');
        $this->assertSame(0, Document::count());
    }
}
