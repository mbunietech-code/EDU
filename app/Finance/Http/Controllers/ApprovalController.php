<?php

namespace App\Finance\Http\Controllers;

use App\Finance\Models\Approval;
use App\Finance\Models\ApprovalRule;
use App\Finance\Models\ControlException;
use App\Finance\Models\SpendingLimit;
use App\Finance\Services\ApprovalService;
use App\Finance\Support\Audit;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;

class ApprovalController extends Controller
{
    public function index(Request $request, ApprovalService $approvals)
    {
        $approvals->escalateOverdue();
        $tab = $request->input('tab', 'queue');
        $user = $request->user();
        $type = $request->input('type');

        $queue = Approval::with('requester')->where('status', 'pending')->when($type, fn ($q) => $q->where('approvable_type', $type))
            ->orderBy('requested_at')->get()->map(function ($a) use ($approvals, $user) {
                [$ok, $why] = $approvals->check($user, $a);

                return ['approval' => $a, 'can' => $ok, 'why' => $why];
            });
        $history = $tab === 'history' ? Approval::with(['requester', 'decider'])->where('status', '!=', 'pending')
            ->when($type, fn ($q) => $q->where('approvable_type', $type))->latest('decided_at')->paginate(20)->withQueryString() : null;
        $rules = ApprovalRule::orderBy('document_type')->orderBy('min_amount')->get();
        $limits = SpendingLimit::with('user')->get();
        $exceptions = $tab === 'exceptions' ? ControlException::with(['user', 'resolver'])->when($request->input('status', 'open') !== 'all', fn ($q) => $q->where('status', $request->input('status', 'open')))
            ->latest('id')->paginate(20)->withQueryString() : null;
        $openExceptions = ControlException::where('status', 'open')->count();
        $decidedToday = Approval::whereDate('decided_at', today())->count();
        $financeUsers = User::where('is_admin', true)->orderBy('name')->get()->filter(fn ($u) => $u->hasFinanceAccess());

        return view('finance.approvals.index', compact('tab', 'queue', 'history', 'rules', 'limits', 'exceptions', 'openExceptions', 'decidedToday', 'financeUsers', 'type'));
    }

    public function show(Approval $approval, ApprovalService $approvals)
    {
        $doc = $approvals->document($approval);
        $url = $this->documentUrl($approval);
        $history = Approval::with(['requester', 'decider'])->where('approvable_type', $approval->approvable_type)->where('approvable_id', $approval->approvable_id)->latest('id')->get();

        return $url && $approval->status === 'pending' && ! request()->boolean('stay') ? redirect($url) : view('finance.approvals.show', compact('approval', 'doc', 'url', 'history'));
    }

    public function decide(Request $request, Approval $approval, ApprovalService $approvals)
    {
        $data = $request->validate(['action' => ['required', 'in:approve,reject,return'], 'comment' => ['nullable', 'string', 'max:1000']]);
        $approvals->decide($approval, $data['action'], $data['comment'] ?? null);
        Cache::forget('fin.alerts.'.$request->user()->id);
        $verb = ['approve' => 'approved', 'reject' => 'rejected', 'return' => 'returned for changes'][$data['action']];

        return $this->done("{$approval->title} {$verb}.".($data['action'] === 'approve' ? ' Ledger postings were made where applicable.' : ''));
    }

    public function storeRule(Request $request)
    {
        $data = $this->ruleData($request);
        $r = ApprovalRule::create($data);
        Audit::log('control.rule_created', $r, 'Approval rule added for '.$r->document_type);

        return $this->done('Approval rule added.');
    }

    public function updateRule(Request $request, ApprovalRule $rule)
    {
        $before = $rule->toArray();
        $rule->update($this->ruleData($request) + ['is_active' => $request->boolean('is_active')]);
        Audit::log('control.rule_updated', $rule, 'Approval rule changed for '.$rule->document_type, ['before' => $before]);

        return $this->done('Approval rule updated.');
    }

    public function storeLimit(Request $request)
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'document_type' => ['required', Rule::in(array_merge(['*'], array_keys(config('finance.documents'))))],
            'max_amount' => ['required', 'numeric', 'min:0'],
        ]);
        $l = SpendingLimit::updateOrCreate(['user_id' => $data['user_id'], 'document_type' => $data['document_type']], ['max_amount' => $data['max_amount']]);
        Audit::log('control.limit_set', $l, 'Approval limit set for '.$l->user->name.': '.fin_money($l->max_amount).' on '.$l->document_type);

        return $this->done('Approval limit saved.');
    }

    public function deleteLimit(SpendingLimit $limit)
    {
        Audit::log('control.limit_removed', $limit, 'Approval limit removed for '.$limit->user?->name);
        $limit->delete();

        return $this->done('Limit removed.');
    }

    public function resolve(Request $request, ControlException $exception)
    {
        $data = $request->validate(['resolution' => ['required', 'string', 'max:1000']]);
        $exception->update(['status' => 'resolved', 'resolved_by' => $request->user()->id, 'resolved_at' => now(), 'resolution' => $data['resolution']]);
        Audit::log('control.exception_resolved', $exception, 'Control exception resolved: '.$data['resolution']);

        return $this->done('Exception marked resolved.');
    }

    private function ruleData(Request $request): array
    {
        return $request->validate([
            'document_type' => ['required', Rule::in(array_merge(['*'], array_keys(config('finance.documents'))))],
            'min_amount' => ['required', 'numeric', 'min:0'],
            'max_amount' => ['nullable', 'numeric', 'gte:min_amount'],
            'approver_permission' => ['required', Rule::in(['finance.approve', 'finance.payroll.manage', 'finance.settings.manage', 'auto'])],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
    }

    private function documentUrl(Approval $a): ?string
    {
        $id = $a->approvable_id;

        return match ($a->approvable_type) {
            'capital' => route('fin.capital.show', $id),
            'purchase_request' => route('fin.purchases.requests.show', $id),
            'purchase_order' => route('fin.purchases.orders.show', $id),
            'bill' => route('fin.payables.bills.show', $id),
            'payment_batch' => route('fin.purchases.batches.show', $id),
            'expense' => route('fin.expenses.show', $id),
            'journal' => route('fin.ledger.journals.show', $id),
            'payroll' => route('fin.payroll.show', $id),
            'budget' => route('fin.budgets.show', $id),
            'tax_filing' => route('fin.tax.show', $id),
            default => null, // transfer, bank change, credit note, revision, request: decided on the approval page
        };
    }
}
