<?php

namespace App\Finance\Services;

use App\Finance\Models\FiscalPeriod;
use App\Finance\Models\GlAccount;
use App\Finance\Models\JournalEntry;
use App\Finance\Models\JournalLine;
use App\Finance\Support\Audit;
use App\Finance\Support\FinanceException;
use App\Finance\Support\FinanceSettings;
use App\Finance\Support\Money;
use App\Finance\Support\Numbering;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The general ledger is the single source of truth (blueprint p.23 rule 02).
 * Every posting is double-entry, balanced, dated inside an open fiscal
 * period, and carries a source document reference, actor and timestamp.
 */
class LedgerService
{
    /**
     * Post a balanced journal entry.
     *
     * @param  array{date:string|\DateTimeInterface, memo:string, source_type?:string, source_id?:int, reference?:string, manual?:bool}  $header
     * @param  list<array{account:int, debit?:float, credit?:float, description?:string, money_account_id?:int|null, department_id?:int|null, party_type?:string|null, party_id?:int|null}>  $lines
     */
    public function post(array $header, array $lines, string $status = 'posted'): JournalEntry
    {
        $date = Carbon::parse($header['date'])->startOfDay();
        $lines = $this->normalise($lines);
        $this->assertBalanced($lines);
        $period = $this->openPeriodFor($date);

        return DB::transaction(function () use ($header, $lines, $date, $period, $status) {
            $total = array_sum(array_column($lines, 'debit'));
            $entry = JournalEntry::create([
                'number' => Numbering::next('JE', (int) $date->year),
                'entry_date' => $date->toDateString(),
                'fiscal_period_id' => $period->id,
                'memo' => mb_substr($header['memo'], 0, 255),
                'source_type' => $header['source_type'] ?? 'manual',
                'source_id' => $header['source_id'] ?? null,
                'reference' => $header['reference'] ?? null,
                'status' => $status,
                'total' => Money::round($total),
                'is_manual' => (bool) ($header['manual'] ?? false),
                'created_by' => auth()->id(),
                'approved_by' => $status === 'posted' ? ($header['approved_by'] ?? auth()->id()) : null,
                'posted_at' => $status === 'posted' ? now() : null,
            ]);

            foreach ($lines as $l) {
                JournalLine::create([
                    'journal_entry_id' => $entry->id,
                    'gl_account_id' => $l['account'],
                    'debit' => $l['debit'],
                    'credit' => $l['credit'],
                    'description' => $l['description'] ?? null,
                    'money_account_id' => $l['money_account_id'] ?? null,
                    'finance_department_id' => $l['department_id'] ?? null,
                    'party_type' => $l['party_type'] ?? null,
                    'party_id' => $l['party_id'] ?? null,
                ]);
            }

            Audit::log($status === 'posted' ? 'journal.posted' : 'journal.drafted', $entry,
                "{$entry->number} {$entry->memo} · ".Money::format($total), ['source' => $entry->source_type, 'source_id' => $entry->source_id]);

            return $entry;
        });
    }

    /** Posts a manual journal that was saved as pending approval. */
    public function postPending(JournalEntry $entry, int $approverId): JournalEntry
    {
        if ($entry->status !== 'pending_approval') {
            throw new FinanceException('Only journals awaiting approval can be posted.');
        }
        $this->openPeriodFor($entry->entry_date);
        $lines = $entry->lines->map(fn ($l) => ['account' => $l->gl_account_id, 'debit' => (float) $l->debit, 'credit' => (float) $l->credit])->all();
        $this->assertBalanced($this->normalise($lines));

        $entry->update(['status' => 'posted', 'approved_by' => $approverId, 'posted_at' => now()]);
        Audit::log('journal.posted', $entry, "{$entry->number} approved and posted");

        return $entry;
    }

    /**
     * Reverse a posted entry with a reason. The original is never edited
     * or deleted; a mirror entry is posted and both are linked.
     */
    public function reverse(JournalEntry $entry, string $reason, ?string $date = null): JournalEntry
    {
        if (! $entry->isPosted()) {
            throw new FinanceException('Only posted journal entries can be reversed.');
        }
        if (trim($reason) === '') {
            throw new FinanceException('A reason is required to reverse a journal entry.');
        }

        return DB::transaction(function () use ($entry, $reason, $date) {
            $lines = $entry->lines->map(fn (JournalLine $l) => [
                'account' => $l->gl_account_id,
                'debit' => (float) $l->credit,
                'credit' => (float) $l->debit,
                'description' => 'Reversal: '.($l->description ?? $entry->memo),
                'money_account_id' => $l->money_account_id,
                'department_id' => $l->finance_department_id,
                'party_type' => $l->party_type,
                'party_id' => $l->party_id,
            ])->all();

            $reversal = $this->post([
                'date' => $date ?? today()->toDateString(),
                'memo' => 'Reversal of '.$entry->number.': '.$reason,
                'source_type' => 'reversal',
                'source_id' => $entry->id,
                'reference' => $entry->number,
            ], $lines);

            $reversal->update(['reversal_of_id' => $entry->id]);
            $entry->update(['status' => 'reversed', 'reversed_by_entry_id' => $reversal->id, 'reversal_reason' => $reason]);
            Audit::log('journal.reversed', $entry, "{$entry->number} reversed by {$reversal->number}: {$reason}");

            return $reversal;
        });
    }

    /** Finds the fiscal period for a date, creating the year's periods if none exist yet. */
    public function openPeriodFor(\DateTimeInterface|string $date): FiscalPeriod
    {
        $period = FiscalPeriod::forDate($date);
        if (! $period) {
            $this->ensureFiscalYear(FinanceSettings::fiscalYearOf($date));
            $period = FiscalPeriod::forDate($date);
        }
        if (! $period->isOpen()) {
            Audit::exception('period_locked', "Posting blocked: period {$period->name} is closed.", $period, 'high');
            throw new FinanceException("Period {$period->name} is closed. Ask the Head of Finance to reopen it, or post in an open period.");
        }

        return $period;
    }

    public function ensureFiscalYear(int $year): void
    {
        [$start] = FinanceSettings::fiscalYearRange($year);
        for ($i = 0; $i < 12; $i++) {
            $s = $start->copy()->addMonthsNoOverflow($i)->startOfMonth();
            $e = $s->copy()->endOfMonth();
            FiscalPeriod::firstOrCreate(
                ['starts_on' => $s->toDateString(), 'ends_on' => $e->toDateString()],
                ['name' => $s->format('M Y'), 'fiscal_year' => $year, 'status' => 'open']
            );
        }
    }

    /**
     * Balance of one ledger account (debit-positive), optionally between dates.
     */
    public function balance(int $accountId, ?string $from = null, ?string $to = null): float
    {
        $q = JournalLine::query()
            ->join('finance_journal_entries as e', 'e.id', '=', 'finance_journal_lines.journal_entry_id')
            ->whereIn('e.status', ['posted', 'reversed'])
            ->where('finance_journal_lines.gl_account_id', $accountId);
        if ($from) {
            $q->whereDate('e.entry_date', '>=', $from);
        }
        if ($to) {
            $q->whereDate('e.entry_date', '<=', $to);
        }

        return Money::round($q->sum(DB::raw('finance_journal_lines.debit - finance_journal_lines.credit')));
    }

    /**
     * Net movement per account between dates: [account_id => debit - credit].
     *
     * @return array<int,float>
     */
    public function movements(?string $from, ?string $to, ?array $accountIds = null, ?int $departmentId = null, bool $excludeYearEnd = false): array
    {
        $q = JournalLine::query()
            ->join('finance_journal_entries as e', 'e.id', '=', 'finance_journal_lines.journal_entry_id')
            ->whereIn('e.status', ['posted', 'reversed'])
            ->when($excludeYearEnd, fn ($q) => $q->where(fn ($w) => $w->whereNull('e.source_type')->orWhere('e.source_type', '!=', 'year_end')))
            ->selectRaw('finance_journal_lines.gl_account_id as aid, SUM(finance_journal_lines.debit) as d, SUM(finance_journal_lines.credit) as c')
            ->groupBy('finance_journal_lines.gl_account_id');
        if ($from) {
            $q->whereDate('e.entry_date', '>=', $from);
        }
        if ($to) {
            $q->whereDate('e.entry_date', '<=', $to);
        }
        if ($accountIds !== null) {
            $q->whereIn('finance_journal_lines.gl_account_id', $accountIds);
        }
        if ($departmentId) {
            $q->where('finance_journal_lines.finance_department_id', $departmentId);
        }

        return $q->get()->mapWithKeys(fn ($r) => [(int) $r->aid => Money::round((float) $r->d - (float) $r->c)])->all();
    }

    /** @return list<array{account:int,debit:float,credit:float}> */
    private function normalise(array $lines): array
    {
        $out = [];
        foreach ($lines as $l) {
            $d = Money::round($l['debit'] ?? 0);
            $c = Money::round($l['credit'] ?? 0);
            if ($d < 0 || $c < 0) {
                throw new FinanceException('Journal amounts cannot be negative.');
            }
            if ($d > 0 && $c > 0) {
                throw new FinanceException('A journal line is either a debit or a credit, not both.');
            }
            if ($d == 0.0 && $c == 0.0) {
                continue; // zero lines are dropped (e.g. no tax)
            }
            if (empty($l['account'])) {
                throw new FinanceException('Every journal line needs an account.');
            }
            $out[] = array_merge($l, ['debit' => $d, 'credit' => $c]);
        }

        $ids = array_unique(array_column($out, 'account'));
        $valid = GlAccount::whereIn('id', $ids)->where('is_postable', true)->where('is_active', true)->pluck('id')->all();
        if (count($valid) !== count($ids)) {
            throw new FinanceException('One of the accounts is a header, inactive or missing. Pick a postable account.');
        }

        return $out;
    }

    private function assertBalanced(array $lines): void
    {
        if (count($lines) < 2) {
            throw new FinanceException('A journal entry needs at least two lines.');
        }
        $d = array_sum(array_column($lines, 'debit'));
        $c = array_sum(array_column($lines, 'credit'));
        if (! Money::equals($d, $c)) {
            throw new FinanceException('Debits ('.Money::format($d).') and credits ('.Money::format($c).') must be equal.');
        }
    }
}
