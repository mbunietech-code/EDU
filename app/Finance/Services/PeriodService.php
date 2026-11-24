<?php

namespace App\Finance\Services;

use App\Finance\Models\FiscalPeriod;
use App\Finance\Models\GlAccount;
use App\Finance\Models\JournalEntry;
use App\Finance\Support\Accounts;
use App\Finance\Support\Audit;
use App\Finance\Support\FinanceException;
use App\Finance\Support\FinanceSettings;
use App\Finance\Support\Money;

/** Period locks and year-end close (blueprint p.15, p.20, phase 4). */
class PeriodService
{
    public function __construct(private LedgerService $ledger)
    {
    }

    public function close(FiscalPeriod $p, ?string $note): void
    {
        if (! $p->isOpen()) {
            throw new FinanceException('This period is already closed.');
        }
        $pending = JournalEntry::where('status', 'pending_approval')->whereBetween('entry_date', [$p->starts_on, $p->ends_on])->count();
        if ($pending) {
            throw new FinanceException("{$pending} journal(s) in {$p->name} are still waiting for approval. Approve or return them first.");
        }
        $p->update(['status' => 'closed', 'closed_by' => auth()->id(), 'closed_at' => now(), 'close_note' => $note]);
        Audit::log('period.closed', $p, "Period {$p->name} closed".($note ? ": {$note}" : ''));
    }

    public function reopen(FiscalPeriod $p, string $reason): void
    {
        if ($p->isOpen()) {
            throw new FinanceException('This period is already open.');
        }
        if (trim($reason) === '') {
            throw new FinanceException('Give a reason to reopen a closed period.');
        }
        $p->update(['status' => 'open', 'close_note' => 'Reopened: '.$reason]);
        Audit::log('period.reopened', $p, "Period {$p->name} reopened: {$reason}");
        Audit::exception('period_reopened', "Closed period {$p->name} reopened: {$reason}", $p, 'medium');
    }

    /**
     * Year-end close: moves the year's profit or loss into retained earnings
     * with a closing entry dated the last day of the fiscal year.
     */
    public function closeYear(int $year): JournalEntry
    {
        [$start, $end] = FinanceSettings::fiscalYearRange($year);
        if (JournalEntry::where('source_type', 'year_end')->where('source_id', $year)->where('status', 'posted')->exists()) {
            throw new FinanceException("Fiscal year {$year} has already been closed into retained earnings.");
        }
        $mov = $this->ledger->movements($start->toDateString(), $end->toDateString(), GlAccount::whereIn('type', ['revenue', 'expense'])->pluck('id')->all());
        $lines = [];
        $net = 0.0;
        foreach ($mov as $id => $v) {
            if (Money::equals($v, 0)) {
                continue;
            }
            $lines[] = $v > 0 ? ['account' => $id, 'credit' => $v] : ['account' => $id, 'debit' => -$v];
            $net += $v;
        }
        if (! $lines) {
            throw new FinanceException('There is no revenue or expense to close for this year.');
        }
        // $net > 0 means a loss (expenses exceeded revenue).
        $lines[] = $net > 0 ? ['account' => Accounts::id('retained_earnings'), 'debit' => $net] : ['account' => Accounts::id('retained_earnings'), 'credit' => -$net];

        return $this->ledger->post([
            'date' => $end->toDateString(), 'memo' => "Year-end close FY{$year}: profit/loss to retained earnings",
            'source_type' => 'year_end', 'source_id' => $year,
        ], $lines);
    }
}
