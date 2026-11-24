<?php

namespace App\Finance\Services;

use App\Finance\Models\BankStatement;
use App\Finance\Models\BankStatementLine;
use App\Finance\Models\JournalLine;
use App\Finance\Models\MoneyAccount;
use App\Finance\Support\Accounts;
use App\Finance\Support\Audit;
use App\Finance\Support\FinanceException;
use App\Finance\Support\Money;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Bank reconciliation (blueprint p.16): import a statement, match it to
 * ledger lines on the money account, investigate exceptions, close.
 * Bank feeds need a provider API; until then statements come from CSV.
 */
class ReconciliationService
{
    public function __construct(private LedgerService $ledger, private MoneyService $money)
    {
    }

    /**
     * CSV columns (header row required, case-insensitive):
     *   date, description, reference (optional), amount   (+ in / - out)
     *   or date, description, reference, debit, credit   (bank style: debit = out)
     */
    public function import(MoneyAccount $account, UploadedFile $file, array $meta): BankStatement
    {
        $this->money->assertLinked($account);
        $rows = $this->parseCsv($file->getRealPath());
        if (! $rows) {
            throw new FinanceException('No transactions were found in the file. Check the column headings.');
        }

        return DB::transaction(function () use ($account, $rows, $meta, $file) {
            $st = BankStatement::create([
                'money_account_id' => $account->id, 'period_start' => $meta['period_start'], 'period_end' => $meta['period_end'],
                'opening_balance' => Money::round($meta['opening_balance']), 'closing_balance' => Money::round($meta['closing_balance']),
                'source_file' => mb_substr($file->getClientOriginalName(), 0, 250), 'imported_by' => auth()->id(), 'status' => 'open',
            ]);
            foreach ($rows as $r) {
                BankStatementLine::create($r + ['bank_statement_id' => $st->id]);
            }
            $sum = Money::round(array_sum(array_column($rows, 'amount')));
            if (! Money::equals((float) $st->opening_balance + $sum, (float) $st->closing_balance)) {
                Audit::exception('statement_mismatch', 'Imported statement lines do not add up to the closing balance ('.$account->name.')', $st, 'medium');
            }
            Audit::log('reconciliation.imported', $st, count($rows).' statement lines imported for '.$account->name);

            return $st;
        });
    }

    /** @return list<array{txn_date:string, description:string, reference:?string, amount:float}> */
    public function parseCsv(string $path): array
    {
        $fh = fopen($path, 'r');
        if (! $fh) {
            return [];
        }
        $header = null;
        $rows = [];
        while (($cols = fgetcsv($fh, 0, ',', '"', '\\')) !== false) {
            if ($header === null) {
                $header = array_map(fn ($h) => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $h))), $cols);
                if (! in_array('date', $header, true)) {
                    fclose($fh);
                    throw new FinanceException('The CSV needs a “date” column.');
                }
                continue;
            }
            if (count(array_filter($cols, fn ($c) => trim((string) $c) !== '')) === 0) {
                continue;
            }
            $row = array_combine($header, array_pad(array_slice($cols, 0, count($header)), count($header), ''));
            $num = fn ($v) => (float) str_replace([',', ' '], '', (string) $v);
            if (isset($row['amount']) && trim($row['amount']) !== '') {
                $amount = $num($row['amount']);
            } else {
                $amount = $num($row['credit'] ?? 0) - $num($row['debit'] ?? 0);
            }
            try {
                $date = Carbon::parse(str_replace('/', '-', $row['date']))->toDateString();
            } catch (\Throwable) {
                fclose($fh);
                throw new FinanceException('Unreadable date “'.$row['date'].'”. Use YYYY-MM-DD.');
            }
            $rows[] = [
                'txn_date' => $date,
                'description' => mb_substr(trim($row['description'] ?? $row['details'] ?? $row['narration'] ?? 'Statement line'), 0, 250),
                'reference' => mb_substr(trim($row['reference'] ?? $row['ref'] ?? ''), 0, 120) ?: null,
                'amount' => Money::round($amount),
            ];
        }
        fclose($fh);

        return $rows;
    }

    /** Matches lines to unmatched ledger lines with the same amount within ±$days. */
    public function autoMatch(BankStatement $st, int $days = 3): int
    {
        $this->assertOpen($st);
        $gl = $st->moneyAccount->gl_account_id;
        $used = $this->usedJournalLineIds($st->money_account_id);
        $n = 0;
        foreach ($st->lines()->where('status', 'unmatched')->get() as $line) {
            $amount = abs((float) $line->amount);
            $q = JournalLine::query()->select('finance_journal_lines.*', 'e.entry_date as entry_date')
                ->join('finance_journal_entries as e', 'e.id', '=', 'finance_journal_lines.journal_entry_id')
                ->where('finance_journal_lines.gl_account_id', $gl)->whereIn('e.status', ['posted', 'reversed'])
                ->whereNotIn('finance_journal_lines.id', $used ?: [0])
                ->whereBetween('e.entry_date', [$line->txn_date->copy()->subDays($days)->toDateString(), $line->txn_date->copy()->addDays($days)->toDateString()]);
            (float) $line->amount >= 0 ? $q->where('finance_journal_lines.debit', $amount) : $q->where('finance_journal_lines.credit', $amount);
            $match = $q->get()->sortBy(fn ($m) => abs(Carbon::parse($m->entry_date)->diffInDays($line->txn_date)))->first();
            if ($match) {
                $line->update(['status' => 'matched', 'journal_line_id' => $match->id, 'matched_by' => auth()->id(), 'matched_at' => now()]);
                $used[] = $match->id;
                $n++;
            }
        }
        Audit::log('reconciliation.auto_matched', $st, "{$n} statement line(s) auto-matched");

        return $n;
    }

    public function match(BankStatementLine $line, int $journalLineId): void
    {
        $this->assertOpen($line->statement);
        $jl = JournalLine::findOrFail($journalLineId);
        if ((int) $jl->gl_account_id !== (int) $line->statement->moneyAccount->gl_account_id) {
            throw new FinanceException('That ledger line is not on this account.');
        }
        $sign = (float) $line->amount >= 0 ? (float) $jl->debit : -(float) $jl->credit;
        if (! Money::equals($sign, (float) $line->amount)) {
            throw new FinanceException('Amounts differ: statement '.Money::format($line->amount).' vs ledger '.Money::format($sign).'.');
        }
        if (in_array($jl->id, $this->usedJournalLineIds($line->statement->money_account_id), true)) {
            throw new FinanceException('That ledger line is already matched.');
        }
        $line->update(['status' => 'matched', 'journal_line_id' => $jl->id, 'matched_by' => auth()->id(), 'matched_at' => now()]);
    }

    public function setStatus(BankStatementLine $line, string $status, ?string $note): void
    {
        $this->assertOpen($line->statement);
        if (! in_array($status, ['unmatched', 'investigating', 'excluded'], true)) {
            throw new FinanceException('Unknown status.');
        }
        if ($status === 'excluded' && trim((string) $note) === '') {
            throw new FinanceException('Give a reason to exclude a statement line.');
        }
        $line->update(['status' => $status, 'note' => $note, 'journal_line_id' => null]);
        Audit::log('reconciliation.line_'.$status, $line->statement, "Statement line “{$line->description}” marked {$status}".($note ? ": {$note}" : ''));
    }

    /** Posts bank charges / interest that only appear on the statement, then matches. */
    public function postAdjustment(BankStatementLine $line, int $counterAccountId): void
    {
        $this->assertOpen($line->statement);
        $account = $line->statement->moneyAccount;
        $amt = abs((float) $line->amount);
        $in = (float) $line->amount > 0;
        $je = $this->ledger->post([
            'date' => $line->txn_date, 'memo' => 'Bank statement adjustment: '.$line->description, 'source_type' => 'bank_adjustment',
            'source_id' => $line->id, 'reference' => $line->reference,
        ], $in ? [
            ['account' => $account->gl_account_id, 'debit' => $amt, 'money_account_id' => $account->id],
            ['account' => $counterAccountId, 'credit' => $amt],
        ] : [
            ['account' => $counterAccountId ?: Accounts::id('bank_charges'), 'debit' => $amt],
            ['account' => $account->gl_account_id, 'credit' => $amt, 'money_account_id' => $account->id],
        ]);
        $jl = $je->lines()->where('gl_account_id', $account->gl_account_id)->first();
        $line->update(['status' => 'matched', 'journal_line_id' => $jl->id, 'matched_by' => auth()->id(), 'matched_at' => now()]);
    }

    public function summary(BankStatement $st): array
    {
        $gl = $st->moneyAccount->gl_account_id;
        $ledgerClosing = $this->ledger->balance($gl, null, $st->period_end->toDateString());
        $used = $this->usedJournalLineIds($st->money_account_id);
        $unmatchedBook = JournalLine::query()->select('finance_journal_lines.*', 'e.entry_date', 'e.number', 'e.memo')
            ->join('finance_journal_entries as e', 'e.id', '=', 'finance_journal_lines.journal_entry_id')
            ->where('finance_journal_lines.gl_account_id', $gl)->whereIn('e.status', ['posted', 'reversed'])
            ->whereBetween('e.entry_date', [$st->period_start->toDateString(), $st->period_end->toDateString()])
            ->whereNotIn('finance_journal_lines.id', $used ?: [0])->orderBy('e.entry_date')->get();
        $lines = $st->lines;
        $open = $lines->whereIn('status', ['unmatched', 'investigating'])->count();

        return [
            'statement_closing' => (float) $st->closing_balance,
            'ledger_closing' => $ledgerClosing,
            'difference' => Money::round((float) $st->closing_balance - $ledgerClosing),
            'matched' => $lines->where('status', 'matched')->count(),
            'unmatched' => $lines->where('status', 'unmatched')->count(),
            'investigating' => $lines->where('status', 'investigating')->count(),
            'excluded' => $lines->where('status', 'excluded')->count(),
            'open_lines' => $open,
            'unmatched_book' => $unmatchedBook,
            'can_close' => $open === 0 && Money::equals((float) $st->closing_balance, $ledgerClosing),
        ];
    }

    public function close(BankStatement $st, ?string $note): void
    {
        $this->assertOpen($st);
        $s = $this->summary($st);
        if (! $s['can_close']) {
            throw new FinanceException($s['open_lines'] > 0
                ? 'Match, investigate or exclude every statement line first ('.$s['open_lines'].' open).'
                : 'Statement closing balance and ledger balance differ by '.Money::format($s['difference']).'.');
        }
        $st->update(['status' => 'closed', 'closed_by' => auth()->id(), 'closed_at' => now(), 'close_note' => $note]);
        Audit::log('reconciliation.closed', $st, 'Reconciliation closed for '.$st->moneyAccount->name.' to '.$st->period_end->format('d M Y'));
    }

    /** @return list<int> */
    private function usedJournalLineIds(int $moneyAccountId): array
    {
        return BankStatementLine::query()->whereNotNull('journal_line_id')
            ->whereHas('statement', fn ($q) => $q->where('money_account_id', $moneyAccountId))->pluck('journal_line_id')->map(fn ($v) => (int) $v)->all();
    }

    private function assertOpen(BankStatement $st): void
    {
        if ($st->status !== 'open') {
            throw new FinanceException('This reconciliation is closed.');
        }
    }
}
