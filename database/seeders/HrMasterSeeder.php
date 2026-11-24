<?php

namespace Database\Seeders;

use App\Hr\Models\LeaveType;
use App\Hr\Models\OnboardingTemplate;
use App\Hr\Models\PayGroup;
use App\Hr\Models\PublicHoliday;
use App\Hr\Models\ShiftTemplate;
use App\Hr\Support\HrSettings;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Master data every HR install needs (leave types, holidays, shifts, pay groups, onboarding templates).
 * No users are created. Safe to run again.
 * Statutory figures and leave entitlements are defaults to confirm before go-live.
 */
class HrMasterSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            ['ANNUAL', 'Annual leave', 28, true, ['employee'], false],
            ['SICK', 'Sick leave', 63, true, ['employee', 'contractor', 'intern'], true],
            ['MATERNITY', 'Maternity leave', 84, true, ['employee'], true],
            ['PATERNITY', 'Paternity leave', 3, true, ['employee'], false],
            ['COMPASS', 'Compassionate leave', 4, true, ['employee', 'contractor'], false],
            ['STUDY', 'Study leave', 5, true, ['employee', 'intern'], false],
            ['UNPAID', 'Unpaid leave', 0, false, null, false],
        ] as [$code, $name, $days, $paid, $types, $doc]) {
            LeaveType::updateOrCreate(['code' => $code], ['name' => $name, 'days_per_year' => $days, 'paid' => $paid, 'worker_types' => $types, 'requires_document' => $doc, 'is_active' => true]);
        }

        // Fixed-date Tanzanian public holidays for 2026 plus Easter. Islamic holidays depend on the moon: add them yearly.
        foreach ([
            '2026-01-01' => "New Year's Day", '2026-01-12' => 'Zanzibar Revolution Day', '2026-04-03' => 'Good Friday', '2026-04-06' => 'Easter Monday',
            '2026-04-07' => 'Karume Day', '2026-04-26' => 'Union Day', '2026-05-01' => 'Workers Day', '2026-07-07' => 'Saba Saba',
            '2026-08-08' => 'Nane Nane', '2026-10-14' => 'Nyerere Day', '2026-12-09' => 'Independence Day', '2026-12-25' => 'Christmas Day', '2026-12-26' => 'Boxing Day',
        ] as $date => $name) {
            PublicHoliday::updateOrCreate(['date' => $date], ['name' => $name]);
        }

        foreach ([['Office day', 'D', '08:00', '17:00'], ['Early support', 'E', '07:00', '15:00'], ['Late support', 'L', '13:00', '21:00'], ['Weekend cover', 'W', '09:00', '14:00']] as [$n, $c, $s, $e]) {
            ShiftTemplate::updateOrCreate(['code' => $c], ['name' => $n, 'starts_at' => $s, 'ends_at' => $e, 'is_active' => true]);
        }

        foreach ([
            ['Monthly salaried staff', ['employee'], 'monthly', 'salary', true],
            ['Contractors (invoice)', ['contractor', 'freelancer'], 'monthly', 'invoice', false],
            ['Interns (stipend)', ['intern'], 'monthly', 'stipend', false],
            ['Tutors (per session)', ['tutor'], 'monthly', 'hourly', false],
        ] as [$n, $types, $f, $basis, $stat]) {
            PayGroup::updateOrCreate(['name' => $n], ['worker_types' => $types, 'frequency' => $f, 'pay_basis' => $basis, 'statutory' => $stat]);
        }

        $templates = [
            'employee' => ['Employee onboarding', [['Contract signed and filed', 'hr', 0], ['Bank and NSSF details captured', 'hr', 2], ['Laptop and accounts ready', 'it', 1], ['Team introduction and buddy', 'manager', 1], ['Policies acknowledged', 'employee', 5], ['30-day check-in', 'manager', 30]]],
            'contractor' => ['Contractor onboarding', [['Service agreement signed', 'hr', 0], ['Scoped system access', 'it', 1], ['Deliverables agreed', 'manager', 3]]],
            'intern' => ['Intern onboarding', [['Placement letter signed', 'hr', 0], ['Supervisor assigned', 'manager', 1], ['Learning plan agreed', 'manager', 5], ['Data protection training', 'employee', 7]]],
            'tutor' => ['Tutor onboarding', [['Tutor agreement signed', 'hr', 0], ['Teaching account on MbunieHub', 'it', 1], ['First class observed', 'manager', 14]]],
        ];
        foreach ($templates as $type => [$name, $tasks]) {
            $t = OnboardingTemplate::updateOrCreate(['worker_type' => $type, 'name' => $name], ['is_active' => true]);
            if (! $t->tasks()->exists()) {
                foreach ($tasks as $i => [$title, $owner, $days]) {
                    $t->tasks()->create(['title' => $title, 'owner' => $owner, 'due_days' => $days, 'mandatory' => true, 'sort' => $i]);
                }
            }
        }

        if (! DB::table('finance_employment_types')->exists()) {
            foreach ([['Permanent', 'PERM'], ['Fixed term', 'FIXED'], ['Internship', 'INTERN'], ['Consultancy', 'CONSULT']] as [$n, $c]) {
                DB::table('finance_employment_types')->insert(['name' => $n, 'code' => $c, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
            }
        }

        foreach (HrSettings::DEFAULTS as $k => $v) {
            if (! \App\Hr\Models\Setting::where('key', $k)->exists()) {
                HrSettings::set($k, $v);
            }
        }
    }
}
