<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\User;
use App\Services\DocumentStore;
use App\Support\DocxFile;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DocumentsTest extends TestCase
{
    use RefreshDatabase;

    private function staff(array $permissions = ['documents.manage']): User
    {
        return User::factory()->create(['is_admin' => true, 'role' => Permissions::ROLE_ADMIN, 'permissions' => $permissions]);
    }

    /** A different, valid .docx every time (a blank one plus a marker part). */
    private function docx(string $marker): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'dt');
        file_put_contents($tmp, DocxFile::blank());
        $zip = new \ZipArchive;
        $zip->open($tmp);
        $zip->addFromString('docProps/marker.txt', $marker);
        $zip->close();
        $bytes = file_get_contents($tmp);
        unlink($tmp);

        return $bytes;
    }

    private function save(User $user, Document $doc, string $bytes, string $query = '')
    {
        return $this->actingAs($user)->call('POST', route('admin.documents.save', $doc).$query, [], [], [], ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json'], $bytes);
    }

    public function test_create_blank_and_upload_a_real_docx_and_reject_anything_else(): void
    {
        Storage::fake('private');
        $a = $this->staff();

        $this->actingAs($a)->post(route('admin.documents.store'), ['title' => 'Blank one'])->assertRedirect();
        $blank = Document::firstOrFail();
        $this->assertSame(1, $blank->current_version);
        Storage::disk('private')->assertExists('documents/'.$blank->id.'/v1.docx');

        $upload = UploadedFile::fake()->createWithContent('Proposal.docx', $this->docx('x'));
        $this->actingAs($a)->post(route('admin.documents.store'), ['file' => $upload])->assertRedirect();
        $this->assertSame('Proposal', Document::latest('id')->first()->title);

        $fake = UploadedFile::fake()->createWithContent('evil.docx', "MZ not really a word file at all, just text pretending to be one, padded out well past one hundred bytes of length.");
        $this->actingAs($a)->post(route('admin.documents.store'), ['file' => $fake])->assertSessionHasErrors('file');
        $this->assertSame(2, Document::count());
    }

    public function test_every_save_is_a_version_unchanged_autosaves_are_skipped_and_old_autosaves_pruned(): void
    {
        Storage::fake('private');
        config(['wordcraft.keep_autosaves' => 3]);
        $a = $this->staff();
        $doc = app(DocumentStore::class)->create($a, 'Notes', $this->docx('v1'));

        $r = $this->save($a, $doc, $this->docx('v2'), '?kind=manual&base=1')->assertOk()->assertJson(['saved' => true, 'version' => 2]);
        $this->assertStringNotContainsString('documents/', $r->getContent(), 'storage paths must never reach the browser');

        $this->save($a, $doc, $this->docx('v2'), '?kind=autosave&base=2')->assertOk()->assertJson(['saved' => false, 'version' => 2]);

        foreach (range(3, 8) as $n) {
            $this->save($a, $doc->refresh(), $this->docx('v'.$n), '?kind=autosave&base='.($n - 1))->assertOk();
        }
        $doc->refresh();
        $this->assertSame(8, $doc->current_version);
        $this->assertSame(3, $doc->versions()->where('kind', 'autosave')->count());
        $this->assertSame(2, $doc->versions()->whereIn('kind', ['create', 'manual'])->count(), 'manual saves and the original are never pruned');
    }

    public function test_a_stale_editor_cannot_overwrite_a_newer_version(): void
    {
        Storage::fake('private');
        $a = $this->staff();
        $doc = app(DocumentStore::class)->create($a, 'Shared draft', $this->docx('v1'));
        $this->save($a, $doc, $this->docx('theirs'), '?kind=manual&base=1')->assertOk();

        $this->save($a, $doc->refresh(), $this->docx('mine'), '?kind=manual&base=1')->assertStatus(409)->assertJson(['error' => 'conflict', 'current_version' => 2]);
        $this->assertSame(2, $doc->refresh()->current_version);
    }

    public function test_only_valid_docx_bytes_are_accepted_when_saving(): void
    {
        Storage::fake('private');
        $a = $this->staff();
        $doc = app(DocumentStore::class)->create($a, 'Safe', $this->docx('v1'));

        $this->save($a, $doc, str_repeat('not a document ', 20), '?base=1')->assertStatus(422);
        $this->assertSame(1, $doc->refresh()->current_version);
    }

    public function test_access_follows_ownership_and_sharing(): void
    {
        Storage::fake('private');
        $owner = $this->staff();
        $stranger = $this->staff();
        $viewer = $this->staff();
        $editor = $this->staff();
        $noAccess = User::factory()->create();
        $doc = app(DocumentStore::class)->create($owner, 'Private', $this->docx('v1'));

        $this->actingAs($stranger)->get(route('admin.documents.show', $doc))->assertForbidden();
        $this->actingAs($stranger)->get(route('admin.documents.file', $doc))->assertForbidden();
        $this->actingAs($noAccess)->get(route('admin.documents.index'))->assertForbidden();
        $this->actingAs($this->staff([]))->get(route('admin.documents.index'))->assertForbidden();

        $this->actingAs($owner)->post(route('admin.documents.share', $doc), ['email' => $viewer->email, 'role' => 'view'])->assertSessionHasNoErrors();
        $this->actingAs($owner)->post(route('admin.documents.share', $doc), ['email' => $editor->email, 'role' => 'edit'])->assertSessionHasNoErrors();

        $this->actingAs($viewer)->get(route('admin.documents.file', $doc))->assertOk()->assertHeader('X-Document-Version', '1');
        $this->save($viewer, $doc, $this->docx('x'), '?base=1')->assertForbidden();
        $this->save($editor, $doc, $this->docx('edit'), '?kind=manual&base=1')->assertOk();
        $this->actingAs($viewer)->post(route('admin.documents.share', $doc), ['email' => $stranger->email, 'role' => 'view'])->assertForbidden();
        $this->actingAs($editor)->delete(route('admin.documents.destroy', $doc))->assertForbidden();

        // A customer cannot be given access, even by the owner.
        $customer = User::factory()->create();
        $this->actingAs($owner)->post(route('admin.documents.share', $doc), ['email' => $customer->email, 'role' => 'view'])->assertStatus(422);
    }

    public function test_download_restore_and_delete(): void
    {
        Storage::fake('private');
        $a = $this->staff();
        $doc = app(DocumentStore::class)->create($a, 'Report', $this->docx('first'));
        $this->save($a, $doc, $this->docx('second'), '?kind=manual&base=1')->assertOk();

        $this->actingAs($a)->get(route('admin.documents.download', [$doc, 1]))->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename="Report (v1).docx"');

        $this->actingAs($a)->post(route('admin.documents.restore', [$doc, 1]))->assertRedirect();
        $doc->refresh();
        $this->assertSame(3, $doc->current_version);
        $this->assertSame('restore', $doc->versions()->first()->kind);

        $this->actingAs($a)->get(route('admin.documents.versions', $doc))->assertOk()->assertJsonCount(3)->assertJsonMissing(['path']);

        $this->actingAs($a)->delete(route('admin.documents.destroy', $doc))->assertRedirect(route('admin.documents.index'));
        $this->assertSame(0, Document::count());
        Storage::disk('private')->assertMissing('documents/'.$doc->id.'/v1.docx');
    }

    public function test_installer_refuses_a_zip_whose_checksum_does_not_match(): void
    {
        $dir = sys_get_temp_dir().'/wc-test-'.uniqid();
        config(['wordcraft.dir' => $dir]);
        $zip = tempnam(sys_get_temp_dir(), 'wz');
        file_put_contents($zip, 'not the official release');

        $this->artisan('wordcraft:install', ['--from' => $zip])->assertFailed();
        $this->assertDirectoryDoesNotExist($dir);
        unlink($zip);
    }
}
