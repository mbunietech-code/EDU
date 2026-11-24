<?php

namespace App\Services\Finance;

use App\Finance\Models\ExpenseCategory;
use App\Finance\Support\Audit;
use App\Finance\Support\Numbering;
use App\Models\FinanceExpense;
use Illuminate\Support\Facades\DB;

/**
 * A bought product account or a company asset records its own expense in the new Finance, once
 * per source (found again by source_type + source_id). The expense is a DRAFT: nothing is posted
 * and no money moves until someone chooses the paying account, attaches the receipt and a second
 * person approves it (maker-checker), exactly like an expense typed by hand.
 */
class AutoExpenseService
{
    private const CATEGORY = 'Internet, hosting and software';

    /**
     * @param  array{label: string, amount: float, spent_at: mixed, expense_type?: ?string, category?: ?string,
     *               description?: ?string, product_id?: ?int, money_account_id?: ?int}  $attrs
     */
    public function record(string $sourceType, int $sourceId, array $attrs, ?int $userId): FinanceExpense
    {
        if ($existing = $this->find($sourceType, $sourceId)) {
            return $existing;
        }

        $category = ExpenseCategory::where('name', self::CATEGORY)->first() ?? ExpenseCategory::where('name', 'General')->first();

        return DB::transaction(function () use ($sourceType, $sourceId, $attrs, $userId, $category) {
            $expense = new FinanceExpense();
            $expense->forceFill([
                'number' => Numbering::next('EXP'),
                'label' => $attrs['label'],
                'amount' => round((float) $attrs['amount'], 2),
                'spent_at' => $attrs['spent_at'],
                'category' => $category?->name,
                'expense_category_id' => $category?->id,
                'gl_account_id' => $category?->gl_account_id,
                'expense_type' => 'operating',
                'payment_mode' => 'paid',
                'money_account_id' => $attrs['money_account_id'] ?? null,
                'product_id' => $attrs['product_id'] ?? null,
                'description' => $attrs['description'] ?? null,
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'status' => 'draft',
                'created_by' => $userId,
            ])->save();
            Audit::log('expense.saved', $expense, "Expense {$expense->number} drafted from {$sourceType}#{$sourceId} · ".number_format((float) $expense->amount, 2));

            return $expense;
        });
    }

    public function find(string $sourceType, int $sourceId): ?FinanceExpense
    {
        return FinanceExpense::where('source_type', $sourceType)->where('source_id', $sourceId)->first();
    }

    /** Remove the draft of a source that was undone. Posted or submitted expenses are never touched. */
    public function forget(string $sourceType, int $sourceId): void
    {
        $expense = $this->find($sourceType, $sourceId);
        if ($expense && $expense->status === 'draft') {
            $expense->delete();
        }
    }
}
