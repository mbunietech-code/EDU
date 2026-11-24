<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Api\Admin\Concerns\FinanceAccess;
use App\Http\Controllers\Controller;
use App\Models\FinanceCapitalEntry;
use App\Models\FinanceLoanRepayment;
use App\Services\DeletionService;
use App\Services\Finance\LoanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Loan repayments for the app. Moved out of the old Finance HR controller when
 * staff, contracts and payroll left Finance for the HR module (same URLs).
 */
class FinanceLoanController extends Controller
{
    use FinanceAccess;

    public function loans(Request $request, LoanService $loans): JsonResponse
    {
        $this->finance($request);

        // Loans of the books, and ones from before the Finance start date still owed on it.
        $brought = $loans->broughtForward()->map(fn ($l) => $l['loan']->id)->all();
        $entries = FinanceCapitalEntry::where('is_loan', true)->withSum('repayments', 'amount')->latest()->get()
            ->filter(fn ($e) => \App\Support\FinanceStart::keeps(\App\Support\FinanceDates::capital($e)) || in_array($e->id, $brought, true));

        return response()->json(['data' => [
            'totals' => $loans->totals(),
            'loans' => $entries->map(fn (FinanceCapitalEntry $e) => $this->loanRow($e))->values(),
        ]]);
    }

    public function loan(Request $request, FinanceCapitalEntry $capitalEntry): JsonResponse
    {
        $this->finance($request);
        abort_unless($capitalEntry->is_loan, 404);

        $capitalEntry->load('repayments.creator:id,name');

        return response()->json(['data' => $this->loanRow($capitalEntry) + [
            'repayments' => $capitalEntry->repayments->map(fn (FinanceLoanRepayment $r) => [
                'id' => $r->id,
                'amount' => (float) $r->amount,
                'paid_at' => $r->paid_at?->toDateString(),
                'method' => $r->method,
                'reference' => $r->reference,
                'notes' => $r->notes,
                'recorded_by' => $r->creator?->name,
            ])->values(),
        ]]);
    }

    public function repay(Request $request, FinanceCapitalEntry $capitalEntry, LoanService $loans): JsonResponse
    {
        $this->finance($request);
        abort_unless($capitalEntry->is_loan, 404);

        [$rules, $messages] = $loans->repaymentRules($capitalEntry);
        $loans->repay($capitalEntry, $request->validate($rules, $messages), $request->user()->id);

        return response()->json([
            'data' => $this->loanRow($capitalEntry->fresh()),
            'message' => $capitalEntry->isFullyRepaid() ? 'Repayment recorded. The loan is fully repaid.' : 'Repayment recorded.',
        ], 201);
    }

    public function destroyRepayment(Request $request, FinanceCapitalEntry $capitalEntry, FinanceLoanRepayment $repayment, DeletionService $deletion): JsonResponse
    {
        $this->finance($request);
        abort_unless((int) $repayment->finance_capital_entry_id === (int) $capitalEntry->id, 404);
        \App\Support\FinanceStart::guard(\App\Support\FinanceDates::repayment($repayment), 'reason');

        $data = $request->validate(['reason' => ['required', 'string', 'max:2000']]);
        $deletion->delete($repayment, $data['reason']);

        return response()->json(['message' => 'Repayment removed.']);
    }

    protected function loanRow(FinanceCapitalEntry $e): array
    {
        return [
            'id' => $e->id,
            'label' => $e->label,
            'source' => $e->source,
            'amount' => (float) $e->amount,
            'repaid' => $e->repaidAmount(),
            'outstanding' => $e->outstandingAmount(),
            'fully_repaid' => $e->isFullyRepaid(),
            'recorded_at' => $e->created_at?->toDateString(),
            'notes' => $e->notes,
        ];
    }
}
