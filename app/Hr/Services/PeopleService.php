<?php

namespace App\Hr\Services;

use App\Hr\Models\Contract;
use App\Hr\Models\Department;
use App\Hr\Models\Document;
use App\Hr\Models\Person;
use App\Hr\Models\Position;
use App\Hr\Models\Team;
use App\Hr\Support\Audit;
use App\Hr\Support\HrException;
use App\Hr\Support\Numbering;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** People directory, organisation structure, contracts and documents (modules 03, 04, 07). */
class PeopleService
{
    public const FIELDS = ['first_name', 'middle_name', 'last_name', 'gender', 'date_of_birth', 'national_id', 'phone', 'alternative_phone', 'email',
        'address', 'region', 'district', 'emergency_contact', 'emergency_contact_phone', 'finance_department_id', 'finance_position_id',
        'worker_type', 'manager_staff_id', 'hr_team_id', 'pay_group_id', 'work_location', 'hire_date', 'engagement_end_date', 'status',
        'bank_name', 'bank_account_number', 'mobile_money', 'tax_number', 'pension_number', 'notes', 'user_id'];

    /** Fields a person may change for themselves, from HR or the main profile page. */
    public const SELF_FIELDS = ['phone', 'alternative_phone', 'email', 'address', 'region', 'district', 'emergency_contact', 'emergency_contact_phone'];

    public const SALARY_FIELDS = ['basic_salary', 'allowances'];

    public function nextNumber(): string
    {
        $max = Person::withTrashed()->where('staff_number', 'like', 'Mhub-%')->pluck('staff_number')
            ->map(fn ($n) => (int) substr($n, 5))->max() ?? 0;

        return 'Mhub-'.str_pad((string) ($max + 1), 3, '0', STR_PAD_LEFT);
    }

    /** Duplicate check on email, phone or national ID (blueprint: duplicates blocked). */
    public function assertNotDuplicate(array $data, ?int $ignoreId = null): void
    {
        foreach (['email' => 'email', 'national_id' => 'national ID', 'phone' => 'phone number'] as $f => $label) {
            if (! empty($data[$f]) && Person::where($f, $data[$f])->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists()) {
                throw new HrException("Another person already has this {$label}. Open their profile instead of creating a duplicate.");
            }
        }
    }

    public function save(array $data, ?Person $p = null, bool $canSalary = false): Person
    {
        $this->assertNotDuplicate($data, $p?->id);
        if (! empty($data['status']) && ! isset(Person::STATUSES[$data['status']])) {
            throw new HrException('Invalid status.');
        }
        $fill = array_intersect_key($data, array_flip(self::FIELDS));
        if ($canSalary) {
            // A salary field left blank arrives as null; the columns do not take null.
            $fill += array_map(fn ($amount) => $amount ?? 0, array_intersect_key($data, array_flip(self::SALARY_FIELDS)));
        }

        return DB::transaction(function () use ($fill, $p) {
            $isNew = ! $p;
            $p ??= new Person(['staff_number' => $this->nextNumber(), 'created_by' => auth()->id(), 'status' => 'active', 'worker_type' => 'employee']);
            if (array_key_exists('manager_staff_id', $fill) && $p->exists && $p->wouldCreateCycle($fill['manager_staff_id'] ? (int) $fill['manager_staff_id'] : null)) {
                throw new HrException('That manager reports to this person (directly or indirectly). Reporting lines cannot be circular.');
            }
            if ($p->exists && (int) ($fill['manager_staff_id'] ?? 0) === $p->id) {
                throw new HrException('A person cannot be their own manager.');
            }
            $before = $p->exists ? $p->only(['status', 'worker_type', 'finance_department_id', 'manager_staff_id']) : [];
            $p->fill($fill)->save();
            Audit::log($isNew ? 'person.created' : 'person.updated', $p, ($isNew ? 'Person added: ' : 'Person updated: ').$p->fullName().' ('.$p->staff_number.')', $before ? ['before' => $before] : []);

            return $p;
        });
    }

    public function changeStatus(Person $p, string $status, string $reason): void
    {
        if (! isset(Person::STATUSES[$status])) {
            throw new HrException('Invalid status.');
        }
        $before = $p->status;
        $p->update(['status' => $status]);
        Audit::log('person.status', $p, "{$p->fullName()}: {$before} → {$status}. {$reason}");
    }

    /**
     * CSV columns: first_name,last_name,email,phone,worker_type,department,position,hire_date
     *
     * @return array{created:int, skipped:list<string>}
     */
    public function import(string $path): array
    {
        $fh = fopen($path, 'r');
        $header = array_map(fn ($h) => strtolower(trim($h, " \xEF\xBB\xBF")), fgetcsv($fh, 0, ',', '"', '\\') ?: []);
        if (! in_array('first_name', $header, true) || ! in_array('last_name', $header, true)) {
            throw new HrException('The CSV needs first_name and last_name columns.');
        }
        $created = 0;
        $skipped = [];
        $line = 1;
        while (($cols = fgetcsv($fh, 0, ',', '"', '\\')) !== false) {
            $line++;
            if (! array_filter($cols)) {
                continue;
            }
            $r = array_combine($header, array_pad(array_slice($cols, 0, count($header)), count($header), ''));
            $type = strtolower(trim($r['worker_type'] ?? 'employee')) ?: 'employee';
            if (! isset(config('hr.worker_types')[$type])) {
                $skipped[] = "Line {$line}: unknown worker type “{$type}”.";
                continue;
            }
            try {
                $this->save([
                    'first_name' => trim($r['first_name']), 'last_name' => trim($r['last_name']), 'email' => trim($r['email'] ?? '') ?: null,
                    'phone' => trim($r['phone'] ?? '') ?: null, 'worker_type' => $type, 'hire_date' => trim($r['hire_date'] ?? '') ?: null,
                    'finance_department_id' => ! empty($r['department']) ? Department::firstOrCreate(['name' => trim($r['department'])], ['status' => 'active'])->id : null,
                    'finance_position_id' => ! empty($r['position']) ? Position::firstOrCreate(['name' => trim($r['position'])], ['status' => 'active'])->id : null,
                ]);
                $created++;
            } catch (HrException $e) {
                $skipped[] = "Line {$line}: ".$e->getMessage();
            }
        }
        fclose($fh);
        Audit::log('person.imported', null, "Bulk import: {$created} created, ".count($skipped).' skipped');

        return ['created' => $created, 'skipped' => $skipped];
    }

    public function saveDepartment(array $data, ?Department $d = null): Department
    {
        if ($d && ! empty($data['parent_id']) && (int) $data['parent_id'] === $d->id) {
            throw new HrException('A department cannot sit under itself.');
        }
        $d ??= new Department(['status' => 'active']);
        $d->fill(array_intersect_key($data, array_flip(['name', 'code', 'description', 'head_staff_id', 'parent_id', 'status'])))->save();
        Audit::log('org.department_saved', $d, 'Department saved: '.$d->name);

        return $d;
    }

    public function saveTeam(array $data, ?Team $t = null): Team
    {
        $t ??= new Team;
        $t->fill(array_intersect_key($data, array_flip(['name', 'finance_department_id', 'lead_staff_id', 'description'])))->save();
        Audit::log('org.team_saved', $t, 'Team saved: '.$t->name);

        return $t;
    }

    public function savePosition(array $data, ?Position $pos = null): Position
    {
        if (! empty($data['reports_to_position_id'])) {
            $cur = (int) $data['reports_to_position_id'];
            $seen = [$pos?->id];
            while ($cur) {
                if (in_array($cur, $seen, true)) {
                    throw new HrException('Circular reporting between positions is not allowed.');
                }
                $seen[] = $cur;
                $cur = (int) Position::whereKey($cur)->value('reports_to_position_id');
            }
        }
        $pos ??= new Position(['status' => 'active']);
        $pos->fill(array_intersect_key($data, array_flip(['name', 'code', 'finance_department_id', 'salary_grade', 'reports_to_position_id', 'description'])))->save();
        Audit::log('org.position_saved', $pos, 'Position saved: '.$pos->name);

        return $pos;
    }

    public function storeDocument(array $data, ?UploadedFile $file, ?Document $previous = null): Document
    {
        // Files are encrypted at rest (APP_KEY) on the private disk; download decrypts after the permission check.
        $path = null;
        if ($file) {
            $path = 'hr/documents/'.Str::random(32).'.enc';
            \Illuminate\Support\Facades\Storage::disk('local')->put($path, \Illuminate\Support\Facades\Crypt::encrypt(file_get_contents($file->getRealPath()), false));
        }

        return DB::transaction(function () use ($data, $file, $path, $previous) {
            if ($previous) {
                $previous->update(['status' => 'superseded']);
            }
            $doc = Document::create([
                'code' => Numbering::next('DOC'), 'staff_id' => $data['staff_id'] ?? $previous?->staff_id, 'contract_id' => $data['contract_id'] ?? $previous?->contract_id,
                'category' => $data['category'] ?? $previous?->category ?? 'other', 'title' => $data['title'] ?? $previous?->title,
                'version' => $previous ? $previous->version + 1 : 1, 'previous_id' => $previous?->id, 'path' => $path,
                'original_name' => $file?->getClientOriginalName(), 'size' => (int) $file?->getSize(), 'expires_on' => $data['expires_on'] ?? null,
                'confidential' => (bool) ($data['confidential'] ?? false), 'status' => 'active', 'uploaded_by' => auth()->id(),
            ]);
            Audit::log('document.uploaded', $doc, "Document {$doc->code} v{$doc->version}: {$doc->title}");

            return $doc;
        });
    }

    public function saveContract(array $data, ?Contract $renewOf = null): Contract
    {
        return DB::transaction(function () use ($data, $renewOf) {
            if ($renewOf) {
                $renewOf->update(['status' => 'renewed']);
            }
            $c = Contract::create([
                'finance_staff_id' => $data['finance_staff_id'] ?? $renewOf?->finance_staff_id,
                'finance_department_id' => $data['finance_department_id'] ?? $renewOf?->finance_department_id,
                'finance_position_id' => $data['finance_position_id'] ?? $renewOf?->finance_position_id,
                'contract_number' => Numbering::next('CON'), 'contract_type' => $data['contract_type'] ?? $renewOf?->contract_type ?? 'fixed_term',
                'start_date' => $data['start_date'], 'end_date' => $data['end_date'] ?? null, 'probation_end_date' => $data['probation_end_date'] ?? null,
                'basic_salary' => $data['basic_salary'] ?? $renewOf?->basic_salary ?? 0, 'leave_entitlement_days' => $data['leave_entitlement_days'] ?? $renewOf?->leave_entitlement_days,
                'status' => 'active', 'notes' => $data['notes'] ?? null, 'created_by' => auth()->id(),
                'version' => $renewOf ? $renewOf->version + 1 : 1, 'previous_contract_id' => $renewOf?->id, 'signature_status' => 'not_requested',
            ]);
            Audit::log($renewOf ? 'contract.renewed' : 'contract.created', $c, "Contract {$c->contract_number} v{$c->version}");

            return $c;
        });
    }

    public function setSignature(Contract $c, string $status): void
    {
        $c->update(['signature_status' => $status, 'signed_at' => $status === 'signed' ? now() : null]);
        Audit::log('contract.signature', $c, "Contract {$c->contract_number} signature: {$status} (recorded manually; no e-signature service)");
    }

    /** Update the safe contact fields a person may change for themselves. */
    public function updateSelf(Person $p, array $data): void
    {
        $data = array_intersect_key($data, array_flip(self::SELF_FIELDS));
        if ($data === []) {
            return;
        }
        $before = $p->only(array_keys($data));
        $p->update($data);
        Audit::log('person.self_updated', $p, "{$p->fullName()} updated their own contact details", ['before' => $before, 'after' => $data]);
    }

    /** Remove the link to a login account; both the HR record and the account stay. */
    public function unlinkUser(Person $p): void    {
        if (! $p->user_id) {
            return;
        }
        $account = $p->user?->name ?? ('account #'.$p->user_id);
        $p->update(['user_id' => null]);
        Audit::log('person.user_unlinked', $p, "{$p->fullName()} unlinked from {$account}");
    }

    /** Soft-delete an HR person. The team account must be unlinked first. */
    public function deletePerson(Person $p): void
    {
        if ($p->user_id) {
            throw new HrException('Unlink the team account first. The login account and the HR record are separate.');
        }
        Audit::log('person.deleted', $p, "Person deleted: {$p->fullName()} ({$p->staff_number})");
        $p->delete();
    }
}
