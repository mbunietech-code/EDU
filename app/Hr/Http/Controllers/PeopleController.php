<?php

namespace App\Hr\Http\Controllers;

use App\Hr\Models\Contract;
use App\Hr\Models\Department;
use App\Hr\Models\Document;
use App\Hr\Models\EmploymentType;
use App\Hr\Models\PayGroup;
use App\Hr\Models\Person;
use App\Hr\Models\Position;
use App\Hr\Models\Team;
use App\Hr\Services\PayrollService;
use App\Hr\Services\PeopleService;
use App\Hr\Support\Audit;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class PeopleController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $type = $request->input('type');
        $q = Person::with(['department', 'position', 'manager', 'user'])->visibleTo($user)
            ->when($type, fn ($w) => $w->where('worker_type', $type))
            ->when($request->input('department'), fn ($w, $d) => $w->where('finance_department_id', $d))
            ->when($request->input('status'), fn ($w, $s) => $w->where('status', $s), fn ($w) => $w->where('status', '!=', 'exited'))
            ->when(trim((string) $request->input('q')), fn ($w, $s) => $w->where(fn ($x) => $x->where('first_name', 'like', "%$s%")->orWhere('last_name', 'like', "%$s%")->orWhere('staff_number', 'like', "%$s%")->orWhere('email', 'like', "%$s%")));
        $people = $q->orderBy('first_name')->paginate(20)->withQueryString();
        $counts = Person::visibleTo($user)->where('status', '!=', 'exited')->selectRaw('worker_type, COUNT(*) c')->groupBy('worker_type')->pluck('c', 'worker_type');

        return view('hr.people.index', compact('people', 'counts', 'type') + ['departments' => $this->departments()]);
    }

    public function show(Request $request, Person $person)
    {
        $this->assertCanActOn($person->id, 'hr.people.view');
        $person->load(['department', 'position', 'manager', 'team', 'payGroup', 'contracts', 'documents', 'leaveRequests.type', 'assignments.asset', 'trainings.program', 'certificates', 'skills', 'benefits.plan', 'reports']);
        $canSalary = $request->user()->hrCan('hr.salary.view') || (int) $request->user()->person?->id === $person->id;
        if ($canSalary && (int) $request->user()->person?->id !== $person->id) {
            Audit::log('person.salary_viewed', $person, 'Salary data viewed: '.$person->fullName());
        }
        $history = \App\Hr\Models\AuditLog::where('subject_type', 'person')->where('subject_id', $person->id)->latest('id')->take(15)->get();
        $salaryChanges = \App\Hr\Models\SalaryChange::where('staff_id', $person->id)->latest('id')->get();

        return view('hr.people.show', compact('person', 'canSalary', 'history', 'salaryChanges'));
    }

    public function create(Request $request)
    {
        $person = new Person(['worker_type' => 'employee', 'status' => 'active', 'hire_date' => today()]);

        if ($userId = $request->integer('user_id')) {
            $user = User::find($userId);
            if ($user) {
                $person->user_id = $user->id;
                $person->email = $user->email;
            }
        }

        return view('hr.people.form', ['person' => $person] + $this->formOptions($person));
    }

    public function store(Request $request, PeopleService $svc)
    {
        $p = $svc->save($this->data($request), null, $request->user()->hrCan('hr.salary.view'));

        return $this->done("{$p->fullName()} added as {$p->staff_number}.", route('hr.people.show', $p));
    }

    public function edit(Person $person)
    {
        return view('hr.people.form', ['person' => $person] + $this->formOptions($person));
    }

    public function update(Request $request, Person $person, PeopleService $svc)
    {
        $svc->save($this->data($request, $person), $person, false);

        return $this->done('Profile updated.', route('hr.people.show', $person));
    }

    public function status(Request $request, Person $person, PeopleService $svc)
    {
        $data = $request->validate(['status' => ['required', Rule::in(array_keys(Person::STATUSES))], 'reason' => ['required', 'string', 'max:500']]);
        $svc->changeStatus($person, $data['status'], $data['reason']);

        return $this->done('Status changed.');
    }

    public function unlink(Person $person, PeopleService $svc)
    {
        $svc->unlinkUser($person);

        return $this->done('Team account unlinked. The HR record and the login account are both kept.');
    }

    public function destroy(Person $person, PeopleService $svc)
    {
        try {
            $svc->deletePerson($person);
        } catch (\App\Hr\Support\HrException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('hr.people.index')->with('success', 'Person removed from the HR directory.');
    }

    public function salary(Request $request, Person $person, PayrollService $pay)
    {
        $data = $request->validate(['new_basic' => ['required', 'numeric', 'min:0'], 'new_allowances' => ['nullable', 'numeric', 'min:0'], 'effective_from' => ['required', 'date'], 'reason' => ['required', 'string', 'max:500']]);
        $pay->requestSalaryChange($person, $data);

        return $this->done('Salary change sent to an HR approver (maker-checker).');
    }

    public function import(Request $request, PeopleService $svc)
    {
        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt', 'max:2048']]);
        $r = $svc->import($request->file('file')->getRealPath());

        return back()->with('success', "{$r['created']} people imported.")->with('error', $r['skipped'] ? implode(' ', array_slice($r['skipped'], 0, 5)) : null);
    }

    /** Export of permitted fields only (no salary, ID or bank numbers). */
    public function export(Request $request)
    {
        $rows = [['Person ID', 'Name', 'Worker type', 'Department', 'Position', 'Manager', 'Email', 'Phone', 'Hire date', 'Status']];
        foreach (Person::with(['department', 'position', 'manager'])->visibleTo($request->user())->orderBy('staff_number')->get() as $p) {
            $rows[] = [$p->staff_number, $p->fullName(), $p->workerTypeLabel(), $p->department?->name, $p->position?->name, $p->manager?->fullName(), $p->email, $p->phone, $p->hire_date?->toDateString(), $p->status];
        }
        Audit::log('person.exported', null, 'People directory exported (permitted fields)');

        return $this->csv('people-'.today()->toDateString().'.csv', $rows);
    }

    public function org(Request $request)
    {
        $tab = $request->input('tab', 'chart');
        $departments = Department::with(['head', 'parent'])->withCount(['people' => fn ($q) => $q->active()])->orderBy('name')->get();
        $teams = Team::with(['department', 'lead'])->withCount('members')->orderBy('name')->get();
        $positions = Position::with(['department', 'reportsTo'])->orderBy('name')->get();
        $people = Person::with(['position', 'department'])->active()->get();
        $roots = $people->whereNull('manager_staff_id')->values();

        return view('hr.org.index', compact('tab', 'departments', 'teams', 'positions', 'people', 'roots') + ['peopleOptions' => $this->peopleOptions()]);
    }

    public function saveDepartment(Request $request, PeopleService $svc, ?Department $department = null)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:150'], 'code' => ['nullable', 'string', 'max:20'], 'head_staff_id' => ['nullable', 'integer', 'exists:finance_staff,id'],
            'parent_id' => ['nullable', 'integer', 'exists:finance_departments,id'], 'description' => ['nullable', 'string', 'max:500']]);
        $svc->saveDepartment($data, $department);

        return $this->done('Department saved.');
    }

    public function saveTeam(Request $request, PeopleService $svc)
    {
        $svc->saveTeam($request->validate(['name' => ['required', 'string', 'max:120'], 'finance_department_id' => ['nullable', 'integer'], 'lead_staff_id' => ['nullable', 'integer', 'exists:finance_staff,id'], 'description' => ['nullable', 'string', 'max:500']]));

        return $this->done('Team saved.');
    }

    public function savePosition(Request $request, PeopleService $svc)
    {
        $svc->savePosition($request->validate(['name' => ['required', 'string', 'max:150'], 'finance_department_id' => ['nullable', 'integer'], 'salary_grade' => ['nullable', 'string', 'max:40'], 'reports_to_position_id' => ['nullable', 'integer', 'exists:finance_positions,id']]));

        return $this->done('Position saved.');
    }

    public function assignManager(Request $request, PeopleService $svc)
    {
        $data = $request->validate(['staff_id' => ['required', 'integer', 'exists:finance_staff,id'], 'manager_staff_id' => ['nullable', 'integer', 'exists:finance_staff,id']]);
        $p = Person::findOrFail($data['staff_id']);
        $svc->save(['manager_staff_id' => $data['manager_staff_id']], $p);

        return $this->done('Reporting line updated. Approvals for '.$p->fullName().' now route to the new manager.');
    }

    public function documents(Request $request)
    {
        $tab = $request->input('tab', 'register');
        $docs = Document::with(['staff', 'uploader'])->where('status', $tab === 'archive' ? 'archived' : 'active')
            ->when($request->input('q'), fn ($q, $s) => $q->where(fn ($w) => $w->where('title', 'like', "%$s%")->orWhere('code', 'like', "%$s%")))
            ->when($request->input('category'), fn ($q, $c) => $q->where('category', $c))->latest('id')->paginate(20)->withQueryString();
        $contracts = Contract::with(['staff', 'position'])->when($tab === 'expiry', fn ($q) => $q->where('status', 'active')->whereNotNull('end_date')->whereDate('end_date', '<=', today()->addDays(60)))
            ->when($tab === 'signatures', fn ($q) => $q->whereIn('signature_status', ['requested', 'not_requested'])->where('status', 'active'))->latest('start_date')->paginate(20)->withQueryString();
        $stats = [
            'active' => Contract::where('status', 'active')->count(),
            'expiring' => Contract::where('status', 'active')->whereNotNull('end_date')->whereBetween('end_date', [today(), today()->addDays(30)])->count(),
            'signature' => Contract::where('status', 'active')->where('signature_status', 'requested')->count(),
        ];

        return view('hr.documents.index', compact('tab', 'docs', 'contracts', 'stats') + ['peopleOptions' => $this->peopleOptions(), 'positions' => Position::orderBy('name')->pluck('name', 'id')->all()]);
    }

    public function upload(Request $request, PeopleService $svc)
    {
        $data = $request->validate(['title' => ['required', 'string', 'max:200'], 'category' => ['required', 'in:contract,id,certificate,policy_ack,letter,other'],
            'staff_id' => ['nullable', 'integer', 'exists:finance_staff,id'], 'contract_id' => ['nullable', 'integer'], 'expires_on' => ['nullable', 'date'],
            'confidential' => ['nullable', 'boolean'], 'file' => ['required', 'file', 'max:5120', 'mimes:pdf,jpg,jpeg,png,docx']]);
        $svc->storeDocument($data, $request->file('file'));

        return $this->done('Document uploaded.');
    }

    public function newVersion(Request $request, Document $document, PeopleService $svc)
    {
        $request->validate(['file' => ['required', 'file', 'max:5120', 'mimes:pdf,jpg,jpeg,png,docx'], 'expires_on' => ['nullable', 'date']]);
        $svc->storeDocument(['expires_on' => $request->input('expires_on'), 'confidential' => $document->confidential], $request->file('file'), $document);

        return $this->done('New version uploaded. The old one stays in history.');
    }

    public function archive(Document $document)
    {
        $document->update(['status' => 'archived']);
        Audit::log('document.archived', $document, "Document {$document->code} archived (no hard delete)");

        return $this->done('Archived. It can still be found under Archive.');
    }

    public function download(Request $request, Document $document)
    {
        $u = $request->user();
        $own = (int) $u->person?->id === (int) $document->staff_id && ! $document->confidential;
        abort_unless($u->hrCan('hr.documents') || $own, 403);
        abort_unless($document->path && Storage::disk('local')->exists($document->path), 404, 'No file stored for this record.');
        Audit::log('document.downloaded', $document, "Document {$document->code} downloaded");

        $raw = Storage::disk('local')->get($document->path);
        $body = str_ends_with($document->path, '.enc') ? \Illuminate\Support\Facades\Crypt::decrypt($raw, false) : $raw;

        return response()->streamDownload(fn () => print($body), $document->original_name ?? $document->code, ['Content-Type' => 'application/octet-stream']);
    }

    public function storeContract(Request $request, PeopleService $svc)
    {
        $svc->saveContract($request->validate(['finance_staff_id' => ['required', 'integer', 'exists:finance_staff,id'], 'contract_type' => ['required', 'string', 'max:40'],
            'finance_position_id' => ['nullable', 'integer'], 'start_date' => ['required', 'date'], 'end_date' => ['nullable', 'date', 'after:start_date'],
            'probation_end_date' => ['nullable', 'date'], 'basic_salary' => ['nullable', 'numeric', 'min:0'], 'leave_entitlement_days' => ['nullable', 'integer', 'min:0'], 'notes' => ['nullable', 'string', 'max:1000']]));

        return $this->done('Contract created.');
    }

    public function renewContract(Request $request, Contract $contract, PeopleService $svc)
    {
        $data = $request->validate(['start_date' => ['required', 'date'], 'end_date' => ['nullable', 'date', 'after:start_date'], 'basic_salary' => ['nullable', 'numeric', 'min:0']]);
        $svc->saveContract($data, $contract);

        return $this->done('Contract renewed as a new version.');
    }

    public function signature(Request $request, Contract $contract, PeopleService $svc)
    {
        $data = $request->validate(['status' => ['required', 'in:requested,signed,declined']]);
        $svc->setSignature($contract, $data['status']);

        return $this->done('Signature status recorded.');
    }

    private function formOptions(?Person $p = null): array
    {
        return [
            'departments' => $this->departments(), 'positions' => Position::orderBy('name')->pluck('name', 'id')->all(),
            'managers' => Person::active()->when($p, fn ($q) => $q->where('id', '!=', $p->id))->orderBy('first_name')->get()->mapWithKeys(fn ($m) => [$m->id => $m->fullName()])->all(),
            'teams' => Team::orderBy('name')->pluck('name', 'id')->all(), 'payGroups' => PayGroup::orderBy('name')->pluck('name', 'id')->all(),
            'users' => User::query()
                ->where('is_guest', 0)
                ->where(fn ($q) => $q->where('is_admin', 1)->orWhereIn('role', ['admin', 'super_admin'])
                    ->when($p?->user_id, fn ($w) => $w->orWhere('id', $p->user_id)))
                ->orderBy('name')->get()
                ->mapWithKeys(fn ($u) => [$u->id => $u->name.' ('.$u->email.')'])->all(),
        ];
    }

    private function data(Request $request, ?Person $p = null): array
    {
        return $request->validate([
            'first_name' => ['required', 'string', 'max:80'], 'middle_name' => ['nullable', 'string', 'max:80'], 'last_name' => ['required', 'string', 'max:80'],
            'gender' => ['nullable', 'in:female,male,other'], 'date_of_birth' => ['nullable', 'date', 'before:today'], 'national_id' => ['nullable', 'string', 'max:40'],
            'phone' => ['nullable', 'string', 'max:40'], 'email' => ['nullable', 'email', 'max:150'], 'address' => ['nullable', 'string', 'max:255'], 'region' => ['nullable', 'string', 'max:80'],
            'emergency_contact' => ['nullable', 'string', 'max:120'], 'emergency_contact_phone' => ['nullable', 'string', 'max:40'],
            'worker_type' => ['required', Rule::in(array_keys(config('hr.worker_types')))], 'finance_department_id' => ['nullable', 'integer', 'exists:finance_departments,id'],
            'finance_position_id' => ['nullable', 'integer', 'exists:finance_positions,id'], 'manager_staff_id' => ['nullable', 'integer', 'exists:finance_staff,id'],
            'hr_team_id' => ['nullable', 'integer'], 'pay_group_id' => ['nullable', 'integer'], 'work_location' => ['nullable', 'string', 'max:120'],
            'hire_date' => ['nullable', 'date'], 'engagement_end_date' => ['nullable', 'date'], 'status' => ['required', Rule::in(array_keys(Person::STATUSES))],
            'bank_name' => ['nullable', 'string', 'max:120'], 'bank_account_number' => ['nullable', 'string', 'max:60'], 'mobile_money' => ['nullable', 'string', 'max:40'],
            'tax_number' => ['nullable', 'string', 'max:40'], 'pension_number' => ['nullable', 'string', 'max:40'], 'notes' => ['nullable', 'string', 'max:2000'],
            'user_id' => ['nullable', 'integer', 'exists:users,id', Rule::unique('finance_staff', 'user_id')->ignore($p?->id)],
            'basic_salary' => ['nullable', 'numeric', 'min:0'], 'allowances' => ['nullable', 'numeric', 'min:0'],
        ]);
    }
}
