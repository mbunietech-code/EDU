<?php

namespace Tests\Feature;

use App\Hr\Services\PeopleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HrBlankSalaryTest extends TestCase
{
    use RefreshDatabase;

    /** Adding a person with the salary boxes left empty used to fail with a 500. */
    public function test_a_person_can_be_added_without_a_salary(): void
    {
        $person = app(PeopleService::class)->save([
            'first_name' => 'Asha', 'last_name' => 'Juma', 'worker_type' => 'employee', 'status' => 'active',
            'basic_salary' => null, 'allowances' => null,
        ], null, true);

        $this->assertSame(0.0, (float) $person->fresh()->basic_salary);
        $this->assertSame(0.0, (float) $person->fresh()->allowances);
    }
}
