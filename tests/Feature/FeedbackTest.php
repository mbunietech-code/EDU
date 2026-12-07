<?php

namespace Tests\Feature;

use App\Models\FeedbackReport;
use App\Models\User;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FeedbackTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_sends_feedback_with_a_webp_screenshot_and_sees_the_reply(): void
    {
        Storage::fake('private');
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('user.feedback.store'), [
            'type' => 'problem', 'message' => 'The download button stays locked at 80 percent.', 'page_url' => 'research-requests/3',
            'screenshot' => UploadedFile::fake()->image('s.png', 1400, 900),
        ])->assertSessionHasNoErrors()->assertRedirect(route('user.feedback.create'));

        $f = FeedbackReport::firstOrFail();
        $this->assertSame($user->id, $f->user_id);
        $this->assertSame('new', $f->status);
        $this->assertStringEndsWith('.webp', $f->screenshot_path);
        Storage::disk('private')->assertExists($f->screenshot_path);

        $f->update(['admin_reply' => 'It opens at 100 percent.']);
        $this->actingAs($user)->get(route('user.feedback.create'))->assertOk()->assertSee('It opens at 100 percent.');
    }

    public function test_message_is_required_and_type_must_be_known(): void
    {
        $this->actingAs(User::factory()->create())->post(route('user.feedback.store'), ['type' => 'nonsense', 'message' => 'short'])
            ->assertSessionHasErrors(['type', 'message']);
        $this->assertSame(0, FeedbackReport::count());
    }

    public function test_team_with_the_permission_reads_replies_and_resolves(): void
    {
        Storage::fake('private');
        $customer = User::factory()->create();
        $f = FeedbackReport::create(['user_id' => $customer->id, 'type' => 'suggestion', 'message' => 'Please add dark mode to the reader.']);
        $admin = User::factory()->create(['is_admin' => true, 'role' => Permissions::ROLE_ADMIN, 'permissions' => ['feedback.manage']]);

        $this->actingAs($admin)->get(route('admin.feedback.index'))->assertOk()->assertSee('Please add dark mode to the reader.');
        $this->actingAs($admin)->patch(route('admin.feedback.update', $f), ['status' => 'resolved', 'admin_reply' => 'Planned for next month.'])->assertSessionHasNoErrors();

        $f->refresh();
        $this->assertSame('resolved', $f->status);
        $this->assertNotNull($f->resolved_at);
        $this->actingAs($customer)->get(route('user.feedback.create'))->assertSee('Planned for next month.');
    }

    public function test_dashboard_lists_what_is_waiting_only_for_permitted_admins(): void
    {
        FeedbackReport::create(['user_id' => User::factory()->create()->id, 'type' => 'problem', 'message' => 'Nothing loads on my phone.']);
        $with = User::factory()->create(['is_admin' => true, 'role' => Permissions::ROLE_ADMIN, 'permissions' => ['feedback.manage']]);
        $without = User::factory()->create(['is_admin' => true, 'role' => Permissions::ROLE_ADMIN, 'permissions' => []]);

        $this->actingAs($with)->get(route('admin.dashboard'))->assertOk()->assertSee('Needs your attention')->assertSee('New customer feedback');
        $this->actingAs($without)->get(route('admin.dashboard'))->assertOk()->assertDontSee('New customer feedback');
    }

    public function test_customers_cannot_open_the_admin_inbox(): void
    {
        $f = FeedbackReport::create(['user_id' => User::factory()->create()->id, 'type' => 'praise', 'message' => 'Lovely platform, thank you.']);

        $this->actingAs(User::factory()->create())->get(route('admin.feedback.index'))->assertForbidden();
        $this->actingAs(User::factory()->create())->patch(route('admin.feedback.update', $f), ['status' => 'resolved'])->assertForbidden();
    }
}
