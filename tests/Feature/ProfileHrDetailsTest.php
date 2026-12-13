<?php

namespace Tests\Feature;

use App\Hr\Services\PeopleService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Staff without HR access keep their own HR contact details from the profile page. */
class ProfileHrDetailsTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_without_hr_access_update_their_details_on_the_profile_page(): void
    {
        $user = User::factory()->create();
        $person = app(PeopleService::class)->save(['first_name' => 'Asha', 'last_name' => 'Juma', 'worker_type' => 'employee', 'status' => 'active', 'user_id' => $user->id]);
        $person->forceFill(['user_id' => $user->id])->save();

        $this->actingAs($user)->get(route('user.profile.edit'))->assertOk()->assertSee('My HR details')->assertSee('Save HR details');
        $this->patch(route('user.profile.hr'), ['phone' => '0700000001', 'basic_salary' => 999999])->assertSessionHas('success');

        $this->assertSame('0700000001', $person->fresh()->phone);
        $this->assertSame(0.0, (float) $person->fresh()->basic_salary);
    }

    public function test_an_unlinked_login_gets_no_form(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]))->get(route('user.profile.edit'))
            ->assertOk()->assertSee('not linked to an HR record')->assertDontSee('Save HR details');

        $this->actingAs(User::factory()->create())->get(route('user.profile.edit'))->assertOk()->assertDontSee('My HR details');
    }
}
