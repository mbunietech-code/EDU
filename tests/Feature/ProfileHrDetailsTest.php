<?php

namespace Tests\Feature;

use App\Hr\Models\Approval;
use App\Hr\Services\PeopleService;
use App\Models\User;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Staff ask to change their HR details; HR or a super admin approves before anything moves. */
class ProfileHrDetailsTest extends TestCase
{
    use RefreshDatabase;

    private function linked(User $user, string $first = 'Asha')
    {
        $person = app(PeopleService::class)->save(['first_name' => $first, 'last_name' => 'Juma', 'worker_type' => 'employee', 'status' => 'active', 'user_id' => $user->id]);

        return $person->fresh();
    }

    private function officer(): User
    {
        return User::factory()->create(['is_admin' => true, 'role' => Permissions::ROLE_ADMIN, 'permissions' => ['hr.access', 'hr.people.manage']]);
    }

    public function test_changes_wait_for_approval(): void
    {
        $user = User::factory()->create();
        $person = $this->linked($user);

        $this->actingAs($user)->get(route('user.profile.edit'))->assertOk()->assertSee('My HR details')->assertSee('Send for approval');
        $this->patch(route('user.profile.hr'), ['phone' => '0700000001', 'bank_account_number' => '111', 'basic_salary' => 999999])
            ->assertSessionHas('success', 'Sent to HR for approval.');
        $this->assertNull($person->fresh()->phone);
        $this->assertStringNotContainsString('0700000001', (string) DB::table('hr_requests')->value('details'));
        $this->get(route('user.profile.edit'))->assertSee('Waiting for HR to approve')->assertSee('0700000001');

        // Sending again withdraws the first request: only the new one can be approved.
        $this->patch(route('user.profile.hr'), ['phone' => '0700000002', 'bank_account_number' => '111']);
        $this->assertSame(['cancelled', 'pending'], Approval::orderBy('id')->pluck('status')->all());

        $approval = Approval::where('status', 'pending')->firstOrFail();
        $this->actingAs($this->officer())->get(route('hr.approvals.index'))->assertOk()->assertSee('0700000002')->assertSee('Bank account number');
        $this->post(route('hr.approvals.decide', $approval), ['action' => 'approve'])->assertSessionHas('success');

        $person->refresh();
        $this->assertSame(['0700000002', '111'], [$person->phone, $person->bank_account_number]);
        $this->assertSame(0.0, (float) $person->basic_salary);
    }

    public function test_nobody_approves_their_own_and_a_rejection_changes_nothing(): void
    {
        $officer = $this->officer();
        $person = $this->linked($officer);
        $this->actingAs($officer)->put(route('hr.me.details'), ['first_name' => 'Zed', 'last_name' => 'Juma']);
        $approval = Approval::firstOrFail();

        $this->post(route('hr.approvals.decide', $approval), ['action' => 'approve']);
        $this->assertSame('pending', $approval->fresh()->status);

        $this->actingAs($this->officer())->post(route('hr.approvals.decide', $approval), ['action' => 'reject', 'comment' => 'Bring your ID']);
        $this->assertSame('Asha', $person->fresh()->first_name);
        $this->actingAs($officer)->get(route('user.profile.edit'))->assertSee('Bring your ID');
    }

    public function test_an_unlinked_login_gets_no_form(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]))->get(route('user.profile.edit'))
            ->assertOk()->assertSee('not linked to an HR record')->assertDontSee('Send for approval');

        $this->actingAs(User::factory()->create())->get(route('user.profile.edit'))->assertOk()->assertDontSee('My HR details');
    }
}
