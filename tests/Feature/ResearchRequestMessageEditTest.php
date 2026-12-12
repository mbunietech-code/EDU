<?php

namespace Tests\Feature;

use App\Models\ResearchRequest;
use App\Models\ResearchRequestFile;
use App\Models\ResearchRequestMessage;
use App\Models\User;
use App\Services\ResearchRequestService;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Editing a chat message on a research request: your own only, marked "edited". */
class ResearchRequestMessageEditTest extends TestCase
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
        $this->staff = $this->admin(['research_requests.view', 'research_requests.manage']);
        $this->rr = $this->requestFor($this->customer);
    }

    private function admin(array $permissions): User
    {
        return User::factory()->create(['is_admin' => true, 'role' => Permissions::ROLE_ADMIN, 'permissions' => $permissions]);
    }

    private function requestFor(User $customer): ResearchRequest
    {
        return $this->service->create($customer, [
            'title' => 'Mobile money and small businesses',
            'research_type' => 'proposal',
            'description' => 'I need a full research proposal with background and methodology.',
            'academic_level' => 'bachelor',
        ]);
    }

    private function fromCustomer(string $body = 'Helo team'): ResearchRequestMessage
    {
        return $this->service->customerMessage($this->rr, $this->customer, $body);
    }

    private function fromStaff(string $body = 'Helo there', bool $internal = false): ResearchRequestMessage
    {
        return $this->service->staffMessage($this->rr, $this->staff, $body, [], $internal);
    }

    private function webUpdate(ResearchRequestMessage $message, string $body, ?ResearchRequest $rr = null)
    {
        return $this->put(route('user.research-requests.message.update', [$rr ?? $this->rr, $message]), ['edit_message_id' => $message->id, 'edit_body' => $body]);
    }

    private function adminUpdate(ResearchRequestMessage $message, string $body, ?ResearchRequest $rr = null)
    {
        return $this->put(route('admin.research-requests.message.update', [$rr ?? $this->rr, $message]), ['edit_message_id' => $message->id, 'edit_body' => $body]);
    }

    private function apiUrl(ResearchRequestMessage $message, ?ResearchRequest $rr = null): string
    {
        return '/api/research-requests/'.($rr ?? $this->rr)->id.'/messages/'.$message->id;
    }

    private function assertUnchanged(ResearchRequestMessage $message): void
    {
        $fresh = $message->fresh();
        $this->assertSame($message->body, $fresh->body);
        $this->assertNull($fresh->edited_at);
    }

    public function test_customer_edits_their_own_message_and_it_is_marked_edited(): void
    {
        $message = $this->fromCustomer();
        $this->actingAs($this->customer);

        $this->get(route('user.research-requests.show', $this->rr))->assertOk()
            ->assertSee(route('user.research-requests.message.update', [$this->rr, $message]), false)
            ->assertDontSee('· edited');

        $this->webUpdate($message, 'Hello team')->assertRedirect()->assertSessionHas('success');

        $this->assertSame('Hello team', $message->fresh()->body);
        $this->assertNotNull($message->fresh()->edited_at);
        $this->get(route('user.research-requests.show', $this->rr))->assertSee('Hello team')->assertSee('· edited');
        $this->actingAs($this->staff)->get(route('admin.research-requests.show', $this->rr))->assertSee('· edited');
    }

    public function test_saving_the_same_text_does_not_mark_it_edited(): void
    {
        $message = $this->fromCustomer("Line one\nLine two");
        $this->actingAs($this->customer);

        $this->webUpdate($message, "Line one\r\nLine two");

        $this->assertNull($message->fresh()->edited_at);
    }

    public function test_staff_edit_their_own_reply_and_internal_note(): void
    {
        $reply = $this->fromStaff();
        $note = $this->fromStaff('Secret draf', internal: true);
        $this->actingAs($this->staff);

        $this->get(route('admin.research-requests.show', $this->rr))->assertOk()
            ->assertSee(route('admin.research-requests.message.update', [$this->rr, $reply]), false);

        $this->adminUpdate($reply, 'Hello there')->assertRedirect()->assertSessionHas('success');
        $this->adminUpdate($note, 'Secret draft');

        $this->assertSame('Hello there', $reply->fresh()->body);
        $this->assertSame('Secret draft', $note->fresh()->body);
        $this->assertTrue($note->fresh()->is_internal);
        $this->actingAs($this->customer)->get(route('user.research-requests.show', $this->rr))
            ->assertSee('Hello there')->assertDontSee('Secret draft');
    }

    public function test_nobody_edits_someone_elses_message(): void
    {
        $mine = $this->fromCustomer();
        $reply = $this->fromStaff();
        $note = $this->fromStaff('Staff only', internal: true);

        $this->actingAs($this->customer);
        $this->get(route('user.research-requests.show', $this->rr))
            ->assertDontSee(route('user.research-requests.message.update', [$this->rr, $reply]), false);
        $this->webUpdate($reply, 'Changed by customer')->assertForbidden();
        $this->webUpdate($note, 'Changed by customer')->assertNotFound();
        Sanctum::actingAs($this->customer);
        $this->putJson($this->apiUrl($reply), ['body' => 'Changed by customer'])->assertForbidden();
        $this->putJson($this->apiUrl($note), ['body' => 'Changed by customer'])->assertNotFound();

        $this->actingAs($this->staff);
        $this->adminUpdate($mine, 'Changed by staff')->assertForbidden();
        $this->actingAs($this->admin(['research_requests.view', 'research_requests.manage']));
        $this->adminUpdate($reply, 'Changed by a colleague')->assertForbidden();

        $this->assertUnchanged($mine);
        $this->assertUnchanged($reply);
        $this->assertUnchanged($note);
    }

    public function test_another_customer_and_a_mismatched_request_are_refused(): void
    {
        $message = $this->fromCustomer();
        $stranger = User::factory()->create();
        $theirs = $this->requestFor($stranger);

        $this->actingAs($stranger);
        $this->webUpdate($message, 'Hacked')->assertNotFound();
        $this->webUpdate($message, 'Hacked', $theirs)->assertNotFound();
        Sanctum::actingAs($stranger);
        $this->putJson($this->apiUrl($message), ['body' => 'Hacked'])->assertNotFound();
        $this->putJson($this->apiUrl($message, $theirs), ['body' => 'Hacked'])->assertNotFound();

        // A message of another request through this request's URL, even by its own author.
        $reply = $this->fromStaff();
        $this->actingAs($this->staff);
        $this->adminUpdate($reply, 'Moved', $theirs)->assertNotFound();

        $this->assertUnchanged($message);
        $this->assertUnchanged($reply);
    }

    public function test_guests_and_view_only_staff_cannot_edit(): void
    {
        $message = $this->fromCustomer();
        $reply = $this->fromStaff();

        $this->webUpdate($message, 'Hacked')->assertRedirect(route('login'));
        $this->putJson($this->apiUrl($message), ['body' => 'Hacked'])->assertUnauthorized();

        $this->staff->forceFill(['permissions' => ['research_requests.view']])->save();
        $this->actingAs($this->staff);
        $this->adminUpdate($reply, 'Changed')->assertForbidden();
        $this->get(route('admin.research-requests.show', $this->rr))
            ->assertDontSee(route('admin.research-requests.message.update', [$this->rr, $reply]), false);

        $this->assertUnchanged($message);
        $this->assertUnchanged($reply);
    }

    public function test_text_cannot_be_emptied_or_too_long_unless_a_file_remains(): void
    {
        $message = $this->fromCustomer();
        $withFile = $this->service->customerMessage($this->rr, $this->customer, 'See attached', [UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')]);
        $this->actingAs($this->customer);

        $this->webUpdate($message, '   ')->assertSessionHasErrors('edit_body');
        $this->webUpdate($message, str_repeat('a', 5001))->assertSessionHasErrors('edit_body');
        $this->assertUnchanged($message);

        $this->webUpdate($withFile, '')->assertSessionHas('success');
        $this->assertNull($withFile->fresh()->body);
        $this->assertSame(1, $withFile->files()->count());
    }

    public function test_customer_cannot_edit_once_the_request_is_closed(): void
    {
        $message = $this->fromCustomer();
        $this->service->staffCancel($this->rr, $this->staff, 'Duplicate');
        $this->actingAs($this->customer);

        $this->webUpdate($message, 'Late change')->assertSessionHasErrors('edit_body');
        Sanctum::actingAs($this->customer);
        $this->putJson($this->apiUrl($message), ['body' => 'Late change'])->assertStatus(422);

        $this->assertUnchanged($message);
    }

    public function test_sender_deletes_their_message_and_its_files(): void
    {
        $mine = $this->service->customerMessage($this->rr, $this->customer, 'Wrong file', [UploadedFile::fake()->create('wrong.pdf', 10, 'application/pdf')]);
        $file = $mine->files()->firstOrFail();
        $note = $this->fromStaff('Secret draft', internal: true);

        $this->actingAs($this->customer);
        $this->delete(route('user.research-requests.message.destroy', [$this->rr, $mine]))->assertSessionHas('success');
        $this->assertNull($mine->fresh());
        $this->assertNull($file->fresh());
        Storage::disk(ResearchRequestFile::DISK)->assertMissing($file->path);
        $this->assertDatabaseHas('deleted_records', ['entity' => 'ResearchRequestMessage', 'entity_id' => $mine->id, 'deleted_by' => $this->customer->id]);

        $this->actingAs($this->staff);
        $this->delete(route('admin.research-requests.message.destroy', [$this->rr, $note]))->assertSessionHas('success');
        $this->assertNull($note->fresh());
    }

    public function test_nobody_deletes_someone_elses_message_or_in_a_closed_request(): void
    {
        $mine = $this->fromCustomer();
        $reply = $this->fromStaff();
        $note = $this->fromStaff('Staff only', internal: true);
        $stranger = User::factory()->create();
        $theirs = $this->requestFor($stranger);

        $this->delete(route('user.research-requests.message.destroy', [$this->rr, $mine]))->assertRedirect(route('login'));

        $this->actingAs($this->customer);
        $this->delete(route('user.research-requests.message.destroy', [$this->rr, $reply]))->assertForbidden();
        $this->delete(route('user.research-requests.message.destroy', [$this->rr, $note]))->assertNotFound();

        Sanctum::actingAs($stranger);
        $this->deleteJson($this->apiUrl($mine))->assertNotFound();
        $this->deleteJson($this->apiUrl($mine, $theirs))->assertNotFound();

        $this->actingAs($this->staff);
        $this->delete(route('admin.research-requests.message.destroy', [$this->rr, $mine]))->assertForbidden();
        $this->actingAs($this->admin(['research_requests.view', 'research_requests.manage']));
        $this->delete(route('admin.research-requests.message.destroy', [$this->rr, $reply]))->assertForbidden();

        $this->service->staffCancel($this->rr, $this->staff, 'Duplicate');
        Sanctum::actingAs($this->customer);
        $this->deleteJson($this->apiUrl($mine))->assertStatus(422);

        $this->assertNotNull($mine->fresh());
        $this->assertNotNull($reply->fresh());
        $this->assertNotNull($note->fresh());
    }

    public function test_app_deletes_its_own_message(): void
    {
        $message = $this->fromCustomer();
        Sanctum::actingAs($this->customer);

        $this->deleteJson($this->apiUrl($message))->assertOk();

        $this->assertNull($message->fresh());
    }

    public function test_both_sides_reply_and_the_quote_shows(): void
    {
        $question = $this->fromStaff('Which chapter first?');

        $this->actingAs($this->customer)
            ->get(route('user.research-requests.show', $this->rr))->assertOk()->assertSee('aria-label="Reply"', false);
        $this->post(route('user.research-requests.message', $this->rr), ['body' => 'Chapter one', 'reply_to_id' => $question->id])
            ->assertSessionHas('success');
        $answer = ResearchRequestMessage::query()->latest('id')->firstOrFail();
        $this->assertSame($question->id, (int) $answer->reply_to_id);
        $this->get(route('user.research-requests.show', $this->rr))->assertSee('href="#msg-'.$question->id.'"', false);

        $this->actingAs($this->staff)
            ->post(route('admin.research-requests.message', $this->rr), ['body' => 'Noted', 'reply_to_id' => $answer->id])
            ->assertSessionHas('success');
        $this->get(route('admin.research-requests.show', $this->rr))->assertOk()->assertSee('href="#msg-'.$answer->id.'"', false);

        $this->service->deleteStaffMessage($this->rr, $this->staff, $question);
        $this->actingAs($this->customer)->get(route('user.research-requests.show', $this->rr))->assertSee('Message deleted');

        Sanctum::actingAs($this->customer);
        $this->postJson('/api/research-requests/'.$this->rr->id.'/messages', ['body' => 'From the app', 'reply_to_id' => $answer->id])
            ->assertCreated()
            ->assertJsonPath('data.reply_to.author', 'You')
            ->assertJsonPath('data.reply_to.body', 'Chapter one');
    }

    public function test_a_reply_cannot_quote_hidden_or_foreign_messages(): void
    {
        $note = $this->fromStaff('Staff only secret', internal: true);
        $theirs = $this->requestFor(User::factory()->create());
        $foreign = $this->service->staffMessage($theirs, $this->staff, 'Other request');
        $count = ResearchRequestMessage::count();
        $url = route('user.research-requests.message', $this->rr);

        $this->actingAs($this->customer);
        $this->post($url, ['body' => 'x', 'reply_to_id' => $note->id])->assertSessionHasErrors('reply_to_id');
        $this->post($url, ['body' => 'x', 'reply_to_id' => $foreign->id])->assertSessionHasErrors('reply_to_id');

        // Staff may answer a note with a note, never with something the customer reads.
        $this->actingAs($this->staff);
        $admin = route('admin.research-requests.message', $this->rr);
        $this->post($admin, ['body' => 'Public', 'reply_to_id' => $note->id])->assertSessionHasErrors('reply_to_id');
        $this->assertSame($count, ResearchRequestMessage::count());
        $this->post($admin, ['body' => 'Private', 'internal' => 1, 'reply_to_id' => $note->id])->assertSessionHas('success');

        $this->actingAs($this->customer)->get(route('user.research-requests.show', $this->rr))
            ->assertDontSee('Staff only secret')->assertDontSee('Private');
    }

    public function test_app_edits_a_message_and_sees_the_edited_flags(): void
    {
        $message = $this->fromCustomer();
        $reply = $this->fromStaff();
        Sanctum::actingAs($this->customer);

        $this->putJson($this->apiUrl($message), ['body' => 'Hello team'])->assertOk()
            ->assertJsonPath('data.body', 'Hello team')
            ->assertJsonPath('data.edited', true)
            ->assertJsonPath('data.can_edit', true);

        $this->getJson('/api/research-requests/'.$this->rr->id)->assertOk()
            ->assertJsonPath('data.messages.0.edited', true)
            ->assertJsonPath('data.messages.1.id', $reply->id)
            ->assertJsonPath('data.messages.1.edited', false)
            ->assertJsonPath('data.messages.1.can_edit', false);
    }
}
