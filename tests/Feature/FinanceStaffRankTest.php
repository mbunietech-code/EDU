<?php

namespace Tests\Feature;

use App\Models\FinancePosition;
use App\Models\FinanceStaff;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FinanceStaffRankTest extends TestCase
{
    use RefreshDatabase;

    private function finance()
    {
        return $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->withSession(['finance_unlocked' => true]);
    }

    private function staff(string $first, ?FinancePosition $position, string $number): FinanceStaff
    {
        return FinanceStaff::create([
            'staff_number' => $number,
            'first_name' => $first,
            'last_name' => 'Test',
            'status' => 'active',
            'basic_salary' => 0,
            'finance_position_id' => $position?->id,
        ]);
    }

    public function test_seniority_is_guessed_from_the_title(): void
    {
        $this->assertSame(20, FinancePosition::guessSeniority('Chief Executive Officer (CEO)'));
        $this->assertSame(30, FinancePosition::guessSeniority('Managing Director'));
        $this->assertSame(40, FinancePosition::guessSeniority('Deputy CEO'));
        $this->assertSame(70, FinancePosition::guessSeniority('Sales Manager'));
        $this->assertSame(100, FinancePosition::guessSeniority('Executive Assistant to CEO'));
        $this->assertSame(90, FinancePosition::guessSeniority('Accountant'));
    }
}
