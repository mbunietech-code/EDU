<?php

namespace App\Hr\Services;

use App\Hr\Models\Approval;
use App\Hr\Models\HrRequest;
use App\Hr\Models\Person;
use App\Hr\Support\Audit;
use App\Hr\Support\Numbering;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Staff change their own HR details, but nothing moves until HR or a super
 * admin approves it in the HR approvals inbox. The proposed values (bank and ID
 * numbers among them) are kept encrypted on an hr_requests row.
 */
class ProfileChangeService
{
    public const TYPE = 'profile_change';

    /** Personal details a person may ask to change. Pay, position and status are HR's own. */
    public const FIELDS = [
        'first_name' => 'First name', 'middle_name' => 'Middle name', 'last_name' => 'Last name', 'gender' => 'Gender',
        'date_of_birth' => 'Date of birth', 'national_id' => 'National ID', 'phone' => 'Phone', 'alternative_phone' => 'Alternative phone',
        'email' => 'Personal email', 'address' => 'Address', 'region' => 'Region', 'district' => 'District',
        'emergency_contact' => 'Emergency contact', 'emergency_contact_phone' => 'Emergency phone', 'bank_name' => 'Bank name',
        'bank_account_number' => 'Bank account number', 'mobile_money' => 'Mobile money', 'tax_number' => 'Tax number (TIN)',
        'pension_number' => 'Pension number',
    ];

    public function __construct(private ApprovalService $approvals, private PeopleService $people)
    {
    }

    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        $text = fn (int $max) => ['nullable', 'string', 'max:'.$max];

        return [
            'first_name' => ['sometimes', 'required', 'string', 'max:80'], 'middle_name' => $text(80),
            'last_name' => ['sometimes', 'required', 'string', 'max:80'],
            'gender' => ['nullable', Rule::in(['female', 'male', 'other'])], 'date_of_birth' => ['nullable', 'date', 'before:today'],
            'national_id' => $text(40), 'phone' => $text(40), 'alternative_phone' => $text(40), 'email' => ['nullable', 'email', 'max:150'],
            'address' => $text(255), 'region' => $text(80), 'district' => $text(80), 'emergency_contact' => $text(120),
            'emergency_contact_phone' => $text(40), 'bank_name' => $text(120), 'bank_account_number' => $text(60),
            'mobile_money' => $text(40), 'tax_number' => $text(40), 'pension_number' => $text(40),
        ];
    }

    /**
     * Send what differs from the record for approval. A request still waiting is
     * withdrawn and replaced, so an approver never approves something that has
     * changed under their eyes.
     *
     * @return int number of fields sent
     */
    public function request(Person $p, array $data): int
    {
        $changes = [];
        foreach (array_intersect_key($data, self::FIELDS) as $field => $value) {
            $value = $value === null || $value === '' ? null : (string) $value;
            if ($field === 'date_of_birth' && $value !== null) {
                $value = \Illuminate\Support\Carbon::parse($value)->toDateString();
            }
            if ($value !== $this->current($p, $field)) {
                $changes[$field] = $value;
            }
        }
        if ($changes === []) {
            return 0;
        }
        $this->people->assertNotDuplicate($changes, $p->id);

        DB::transaction(function () use ($p, $changes) {
            $this->withdrawWaiting($p);
            $r = HrRequest::create([
                'code' => Numbering::next('REQ'), 'staff_id' => $p->id, 'type' => self::TYPE, 'subject' => 'Change of personal details',
                'details' => Crypt::encryptString(json_encode($changes)), 'status' => 'pending', 'requested_by' => auth()->id(),
            ]);
            $this->approvals->submit(self::TYPE, $r, 'Personal details · '.$p->fullName(), $p->id);
            Audit::log('person.change_requested', $p, $p->fullName().' asked to change: '.implode(', ', array_keys($changes)));
        });

        return count($changes);
    }

    /** Called once by the approval inbox. */
    public function decided(HrRequest $r, bool $approved): void
    {
        if ($approved) {
            $p = Person::findOrFail($r->staff_id);
            $changes = $this->changes($r);
            $this->people->assertNotDuplicate($changes, $p->id);
            $p->update($changes);
            Audit::log('person.change_applied', $p, $p->fullName().': approved changes to '.implode(', ', array_keys($changes)));
        }
        $r->forceFill(['status' => $approved ? 'approved' : 'rejected'])->save();
    }

    /** @return array<string, string|null> */
    public function changes(HrRequest $r): array
    {
        return array_intersect_key((array) json_decode(Crypt::decryptString($r->details), true), self::FIELDS);
    }

    /** @return list<array{0:string,1:?string,2:?string}> label, now, asked */
    public function diff(HrRequest $r): array
    {
        $p = Person::find($r->staff_id);

        return collect($this->changes($r))
            ->map(fn ($new, $field) => [self::FIELDS[$field], $p ? $this->current($p, $field) : null, $new])
            ->values()->all();
    }

    /** The person's latest request, for showing on their own pages. */
    public function latest(Person $p): ?HrRequest
    {
        return HrRequest::where('type', self::TYPE)->where('staff_id', $p->id)->latest('id')->first();
    }

    public function approvalFor(HrRequest $r): ?Approval
    {
        return Approval::where('approvable_type', self::TYPE)->where('approvable_id', $r->id)->latest('id')->first();
    }

    private function current(Person $p, string $field): ?string
    {
        $value = $field === 'date_of_birth' ? $p->date_of_birth?->toDateString() : $p->getAttribute($field);

        return $value === null || $value === '' ? null : (string) $value;
    }

    private function withdrawWaiting(Person $p): void
    {
        $waiting = HrRequest::where('type', self::TYPE)->where('staff_id', $p->id)->where('status', 'pending')->get();
        foreach ($waiting as $r) {
            Approval::where('approvable_type', self::TYPE)->where('approvable_id', $r->id)
                ->whereIn('status', ['pending', 'info_requested'])->update(['status' => 'cancelled']);
            $r->forceFill(['status' => 'cancelled'])->save();
        }
    }
}
