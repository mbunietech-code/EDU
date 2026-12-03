<x-hr.layout :title="$person->exists ? 'Edit person' : 'Add person'" module="people" :crumbs="[($person->exists ? $person->fullName() : 'New person') => null]">
    <x-hr.page-head :title="$person->exists ? 'Edit '.$person->fullName() : 'Add person'" subtitle="Worker type decides leave eligibility, benefits, onboarding checklist and pay group." />
    <form method="POST" action="{{ $person->exists ? route('hr.people.update', $person) : route('hr.people.store') }}" class="space-y-6">
        @csrf @if ($person->exists) @method('PUT') @endif
        <x-hr.card title="Identity">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                <x-hr.field label="First name" name="first_name" required :value="$person->first_name" />
                <x-hr.field label="Middle name" name="middle_name" :value="$person->middle_name" />
                <x-hr.field label="Last name" name="last_name" required :value="$person->last_name" />
                <x-hr.field label="Gender" name="gender" :options="['female' => 'Female', 'male' => 'Male', 'other' => 'Other']" blank="—" :value="$person->gender" />
                <x-hr.field label="Date of birth" name="date_of_birth" type="date" :value="$person->date_of_birth?->toDateString()" />
                <x-hr.field label="National ID (NIDA)" name="national_id" :value="$person->national_id" />
                <x-hr.field label="Email" name="email" type="email" :value="$person->email" />
                <x-hr.field label="Phone" name="phone" :value="$person->phone" />
                <x-hr.field label="Region" name="region" :value="$person->region" />
                <x-hr.field label="Address" name="address" :value="$person->address" class="sm:col-span-3" />
                <x-hr.field label="Emergency contact" name="emergency_contact" :value="$person->emergency_contact" />
                <x-hr.field label="Emergency phone" name="emergency_contact_phone" :value="$person->emergency_contact_phone" />
            </div>
        </x-hr.card>
        <x-hr.card title="Engagement">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                <x-hr.field label="Worker type" name="worker_type" required :options="config('hr.worker_types')" :value="$person->worker_type" />
                <x-hr.field label="Status" name="status" required :options="\App\Hr\Models\Person::STATUSES" :value="$person->status" />
                <x-hr.field label="Department" name="finance_department_id" :options="$departments" blank="—" :value="$person->finance_department_id" />
                <x-hr.field label="Position" name="finance_position_id" :options="$positions" blank="—" :value="$person->finance_position_id" />
                <x-hr.field label="Line manager" name="manager_staff_id" :options="$managers" blank="—" :value="$person->manager_staff_id" />
                <x-hr.field label="Team" name="hr_team_id" :options="$teams" blank="—" :value="$person->hr_team_id" />
                <x-hr.field label="Pay group" name="pay_group_id" :options="$payGroups" blank="—" :value="$person->pay_group_id" />
                <x-hr.field label="Work location" name="work_location" :value="$person->work_location" />
                <x-hr.field label="Start date" name="hire_date" type="date" :value="$person->hire_date?->toDateString()" />
                <x-hr.field label="Engagement end" name="engagement_end_date" type="date" :value="$person->engagement_end_date?->toDateString()" />
                <x-hr.field label="Team account (login)" name="user_id" :options="$users" blank="No linked account" :value="$person->user_id" class="sm:col-span-2"
                    hint="Link this person to their admin login so Team and HR do not repeat the same person." />
            </div>
        </x-hr.card>
        <x-hr.card title="Payment details" subtitle="Used by payroll. Shown masked to people without salary access.">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                <x-hr.field label="Bank" name="bank_name" :value="$person->bank_name" />
                <x-hr.field label="Account number" name="bank_account_number" :value="$person->bank_account_number" autocomplete="off" />
                <x-hr.field label="Mobile money" name="mobile_money" :value="$person->mobile_money" />
                <x-hr.field label="TIN" name="tax_number" :value="$person->tax_number" />
                <x-hr.field label="NSSF number" name="pension_number" :value="$person->pension_number" />
                @if (! $person->exists && hr_can('hr.salary.view'))
                    <x-hr.field label="Basic salary (TZS/month)" name="basic_salary" type="number" min="0" />
                    <x-hr.field label="Allowances (TZS/month)" name="allowances" type="number" min="0" />
                @endif
            </div>
            @if ($person->exists)<p class="mt-3 text-xs text-gray-500">Salary changes go through Payroll → salary change (maker-checker).</p>@endif
        </x-hr.card>
        <x-hr.card><x-hr.field label="Notes" name="notes" type="textarea" :value="$person->notes" />
            <div class="mt-4 flex justify-end gap-2"><x-hr.btn variant="secondary" :href="$person->exists ? route('hr.people.show', $person) : route('hr.people.index')">Cancel</x-hr.btn><x-hr.btn>Save</x-hr.btn></div>
        </x-hr.card>
    </form>
</x-hr.layout>
