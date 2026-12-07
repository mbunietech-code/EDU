<?php

namespace Tests\Feature;

use App\Models\ResearchRequest;
use App\Models\User;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DocumentInsertLookupTest extends TestCase
{
    use RefreshDatabase;

    private function staff(array $perms): User
    {
        return User::factory()->create(['is_admin' => true, 'role' => Permissions::ROLE_ADMIN, 'permissions' => $perms]);
    }

    public function test_lookup_needs_the_research_requests_permission(): void
    {
        $this->actingAs($this->staff(['documents.manage']))->getJson(route('admin.documents.requests'))->assertForbidden();
        $this->actingAs(User::factory()->create())->getJson(route('admin.documents.requests'))->assertForbidden();
    }

    public function test_lookup_finds_requests_by_number_or_title_and_treats_wildcards_literally(): void
    {
        $customer = User::factory()->create(['name' => 'Asha Mushi']);
        $r = ResearchRequest::create(['user_id' => $customer->id, 'title' => 'Mobile learning study', 'research_type' => 'proposal', 'academic_level' => 'degree', 'description' => 'x']);
        $team = $this->staff(['documents.manage', 'research_requests.view']);

        $this->actingAs($team)->getJson(route('admin.documents.requests', ['q' => 'Mobile']))->assertOk()
            ->assertJsonPath('0.title', 'Mobile learning study')->assertJsonPath('0.customer', 'Asha Mushi')->assertJsonPath('0.reference', $r->fresh()->reference);
        $this->actingAs($team)->getJson(route('admin.documents.requests', ['q' => 'zzz']))->assertOk()->assertJsonCount(0);
        $this->actingAs($team)->getJson(route('admin.documents.requests', ['q' => '%']))->assertOk()->assertJsonCount(0);
    }
}
