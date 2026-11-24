<?php

namespace App\Finance\Services;

use App\Finance\Models\Approval;
use App\Finance\Models\ApprovalRule;
use App\Finance\Models\Bill;
use App\Finance\Models\Budget;
use App\Finance\Models\BudgetRequest;
use App\Finance\Models\BudgetRevision;
use App\Finance\Models\CapitalEntry;
use App\Finance\Models\CreditNote;
use App\Finance\Models\Expense;
use App\Finance\Models\JournalEntry;
use App\Finance\Models\MoneyTransfer;
use App\Finance\Models\PaymentBatch;
use App\Finance\Models\PayrollPeriod;
use App\Finance\Models\PurchaseOrder;
use App\Finance\Models\PurchaseRequest;
use App\Finance\Models\SpendingLimit;
use App\Finance\Models\SupplierBankChange;
use App\Finance\Models\TaxObligation;
use App\Finance\Support\Audit;
use App\Finance\Support\FinanceException;
use App\Finance\Support\FinanceSettings;
use App\Finance\Support\Money;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Maker-checker approvals (blueprint p.19).
 *
 *  - the person who prepared a document can never approve it
 *  - the approver needs the permission the approval matrix requires
 *  - personal spending limits cap what one approver may approve
 *  - every decision is kept as history; nothing is overwritten
 */
class ApprovalService
{
    public const MODELS = [
        'capital' => CapitalEntry::class,
        'transfer' => MoneyTransfer::class,
        'purchase_request' => PurchaseRequest::class,
        'purchase_order' => PurchaseOrder::class,
        'bill' => Bill::class,
        'payment_batch' => PaymentBatch::class,
        'supplier_bank_change' => SupplierBankChange::class,
        'expense' => Expense::class,
        'credit_note' => CreditNote::class,
        'journal' => JournalEntry::class,
        'payroll' => PayrollPeriod::class,
        'budget' => Budget::class,
        'budget_revision' => BudgetRevision::class,
        'budget_request' => BudgetRequest::class,
        'tax_filing' => TaxObligation::class,
    ];

    /** Which service finalises an approved document. */
    private const HANDLERS = [
        'capital' => [CapitalService::class, 'approved'],
        'transfer' => [MoneyService::class, 'transferApproved'],
        'purchase_request' => [PurchaseService::class, 'requestApproved'],
        'purchase_order' => [PurchaseService::class, 'orderApproved'],
        'bill' => [PayablesService::class, 'billApproved'],
        'payment_batch' => [PayablesService::class, 'batchApproved'],
        'supplier_bank_change' => [PayablesService::class, 'bankChangeApproved'],
        'expense' => [ExpenseService::class, 'approved'],
        'credit_note' => [SalesService::class, 'creditNoteApproved'],
        'journal' => [JournalService::class, 'approved'],
        'payroll' => [PayrollService::class, 'approved'],
        'budget' => [BudgetService::class, 'budgetApproved'],
        'budget_revision' => [BudgetService::class, 'revisionApproved'],
        'budget_request' => [BudgetService::class, 'requestApproved'],
        'tax_filing' => [TaxService::class, 'approved'],
    ];

    public function submit(Model $doc, float $amount, ?string $title = null): Approval
    {
        $type = $doc::DOC_TYPE;
        if (Approval::where('approvable_type', $type)->where('approvable_id', $doc->getKey())->where('status', 'pending')->exists()) {
            throw new FinanceException('This document is already waiting for approval.');
        }

        $permission = $this->requiredPermission($type, $amount);

        return DB::transaction(function () use ($doc, $type, $amount, $title, $permission) {
            $approval = Approval::create([
                'approvable_type' => $type,
                'approvable_id' => $doc->getKey(),
                'title' => mb_substr($title ?? $doc->approvalTitle(), 0, 200),
                'amount' => Money::round($amount),
                'status' => 'pending',
                'required_permission' => $permission === 'auto' ? 'finance.approve' : $permission,
                'requested_by' => auth()->id(),
                'requested_at' => now(),
            ]);
            if ($doc->isFillable('status') || array_key_exists('status', $doc->getAttributes())) {
                $doc->forceFill(['status' => 'pending_approval'])->save();
            }
            Audit::log('approval.requested', $doc, $approval->title.' sent for approval · '.Money::format($amount));

            if ($permission === 'auto') {
                $approval->update(['status' => 'approved', 'decided_at' => now(), 'comment' => 'Auto-approved: under the matrix threshold.']);
                $this->finalise($approval, $doc, 'approved');
            }

            return $approval->fresh();
        });
    }

    public function requiredPermission(string $type, float $amount): string
    {
        $rule = ApprovalRule::where('is_active', true)
            ->whereIn('document_type', [$type, '*'])
            ->where('min_amount', '<=', $amount)
            ->where(fn ($q) => $q->whereNull('max_amount')->orWhere('max_amount', '>=', $amount))
            ->orderByRaw("CASE WHEN document_type = '*' THEN 1 ELSE 0 END")
            ->orderByDesc('min_amount')
            ->first();

        return $rule?->approver_permission ?? 'finance.approve';
    }

    /** @return array{0:bool,1:string} [allowed, reason when not] */
    public function check(User $user, Approval $approval): array
    {
        if ($approval->status !== 'pending') {
            return [false, 'This approval has already been decided.'];
        }
        if (! $user->financeCan($approval->required_permission)) {
            return [false, 'You do not have the permission this approval needs ('.$approval->required_permission.').'];
        }
        if ($this->isMaker($user, $approval)) {
            return [false, 'Maker-checker: you prepared this document, so someone else must approve it.'];
        }
        $limit = SpendingLimit::where('user_id', $user->id)->whereIn('document_type', [$approval->approvable_type, '*'])
            ->orderByRaw("CASE WHEN document_type = '*' THEN 1 ELSE 0 END")->first();
        if ($limit && (float) $approval->amount > (float) $limit->max_amount) {
            return [false, 'Above your approval limit of '.Money::format($limit->max_amount).'.'];
        }

        return [true, ''];
    }

    public function decide(Approval $approval, string $action, ?string $comment = null): Approval
    {
        $user = auth()->user();
        if (! in_array($action, ['approve', 'reject', 'return'], true)) {
            throw new FinanceException('Unknown decision.');
        }
        if (in_array($action, ['reject', 'return'], true) && trim((string) $comment) === '') {
            throw new FinanceException('Please give a reason when rejecting or returning a document.');
        }

        [$ok, $reason] = $this->check($user, $approval);
        if (! $ok) {
            $type = str_starts_with($reason, 'Maker-checker') ? 'self_approval_blocked' : (str_starts_with($reason, 'Above') ? 'limit_exceeded' : 'approval_denied');
            if ($approval->status === 'pending') {
                Audit::exception($type, $reason.' · '.$approval->title, $this->document($approval), $type === 'approval_denied' ? 'low' : 'high');
            }
            throw new FinanceException($reason);
        }

        return DB::transaction(function () use ($approval, $action, $comment, $user) {
            $doc = $this->document($approval);
            $status = ['approve' => 'approved', 'reject' => 'rejected', 'return' => 'returned'][$action];
            $approval->update(['status' => $status, 'decided_by' => $user->id, 'decided_at' => now(), 'comment' => $comment]);
            Audit::log('approval.'.$status, $doc, $approval->title.' '.$status.($comment ? ': '.$comment : ''));
            $this->finalise($approval, $doc, $status);

            return $approval;
        });
    }

    public function document(Approval $approval): Model
    {
        $class = self::MODELS[$approval->approvable_type] ?? null;
        if (! $class) {
            throw new FinanceException('Unknown document type.');
        }

        return $class::findOrFail($approval->approvable_id);
    }

    /** Marks pending approvals older than the escalation window. */
    public function escalateOverdue(): int
    {
        $days = FinanceSettings::int('escalation_days') ?: (int) config('finance.escalation_days', 3);
        $overdue = Approval::where('status', 'pending')->where('escalated', false)->where('requested_at', '<', now()->subDays($days))->get();
        foreach ($overdue as $a) {
            $a->update(['escalated' => true]);
            Audit::exception('approval_overdue', "Approval waiting more than {$days} days: {$a->title}", null, 'medium');
        }

        return $overdue->count();
    }

    private function isMaker(User $user, Approval $approval): bool
    {
        if ((int) $approval->requested_by === (int) $user->id) {
            return true;
        }
        $doc = $this->document($approval);
        foreach (['created_by', 'requested_by', 'hr_submitted_by', 'prepared_by', 'claimant_user_id'] as $col) {
            if ((int) ($doc->getAttribute($col) ?? 0) === (int) $user->id) {
                return true;
            }
        }

        return false;
    }

    private function finalise(Approval $approval, Model $doc, string $status): void
    {
        if ($status === 'approved') {
            [$class, $method] = self::HANDLERS[$approval->approvable_type];
            app($class)->{$method}($doc, $approval);

            return;
        }
        // Rejected or returned: the maker can edit (returned) or it is closed (rejected).
        $map = ['payroll' => ['rejected' => 'returned', 'returned' => 'returned']];
        $docStatus = $map[$approval->approvable_type][$status] ?? $status;
        $updates = ['status' => $docStatus];
        if ($approval->approvable_type === 'payroll') {
            $updates['return_reason'] = $approval->comment;
        }
        if ($approval->approvable_type === 'journal' && $docStatus === 'returned') {
            $updates['status'] = 'draft';
        }
        $doc->forceFill($updates)->save();
    }
}
