<?php

namespace App\Digital\Services;

use App\Digital\Models\BudgetLine;
use App\Digital\Models\BudgetRequest;
use App\Digital\Models\Campaign;
use App\Digital\Models\Spend;
use App\Digital\Models\VendorBill;
use App\Digital\Support\Audit;
use App\Digital\Support\DigitalException;
use App\Digital\Support\Numbering;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Ads budgets and spend (p.10). Marketing plans, records spend and approves it as marketing;
 * Finance authorises every disbursement. Requests and vendor bills go to the Finance API.
 */
class BudgetService
{
    public function __construct(private ApprovalService $approvals, private NotificationService $notify)
    {
    }

    public function planLine(Campaign $c, array $data): BudgetLine
    {
        $line = BudgetLine::updateOrCreate(['campaign_id' => $c->id, 'channel_id' => $data['channel_id'] ?? null, 'month' => $data['month'].'-01'], ['planned' => $data['planned']]);
        $c->update(['budget_planned' => $c->budgetLines()->sum('planned')]);
        Audit::log('budget.planned', $c, "Budget plan {$c->code} ".$data['month'].': '.dm_money($data['planned']));

        return $line;
    }

    /** Recorded spend waits for marketing approval; the DMO's own entry is approved and logged. */
    public function recordSpend(array $data): Spend
    {
        return DB::transaction(function () use ($data) {
            $s = Spend::create(['code' => Numbering::next('SPD'), 'campaign_id' => $data['campaign_id'] ?? null, 'channel_id' => $data['channel_id'] ?? null, 'date' => $data['date'],
                'amount' => $data['amount'], 'description' => $data['description'], 'reference' => $data['reference'] ?? null, 'status' => 'recorded', 'created_by' => auth()->id()]);
            Audit::log('spend.recorded', $s, "Spend {$s->code}: ".dm_money($s->amount));
            $this->approvals->submit('spend', $s, "Spend {$s->code} · {$s->description} · ".dm_money($s->amount));

            return $s;
        });
    }

    public function reconcile(Spend $s, string $reference): void
    {
        if ($s->status !== 'approved') {
            throw new DigitalException('Only approved spend can be reconciled.');
        }
        $s->update(['status' => 'reconciled', 'reconciled_reference' => $reference, 'reconciled_at' => now()]);
        Audit::log('spend.reconciled', $s, "Spend {$s->code} reconciled with {$reference}");
    }

    public function sendRequest(BudgetRequest $r): string
    {
        if (! in_array($r->status, ['draft', 'returned'], true)) {
            throw new DigitalException('This request was already sent.');
        }
        $payload = ['source_reference' => $r->code, 'title' => $r->title, 'amount' => (float) $r->amount, 'needed_by' => $r->needed_by?->toDateString(),
            'purpose' => $r->purpose, 'requested_by_name' => auth()->user()->name];
        $resp = $this->call('post', '/budget-requests', $payload);
        if ($resp === null) {
            $r->update(['status' => 'sent', 'sent_at' => now(), 'finance_status' => 'not_connected', 'message' => 'Finance API key not set: marked sent in this database only.']);
        } else {
            $r->update(['status' => 'sent', 'sent_at' => now(), 'finance_number' => $resp['number'] ?? null, 'finance_status' => $resp['status'] ?? null,
                'synced_at' => now(), 'message' => 'Received by Finance as '.($resp['number'] ?? '?').'.']);
        }
        Audit::log('budget.request_sent', $r, "Budget request {$r->code} sent to Finance: ".dm_money($r->amount));

        return $r->message;
    }

    public function refresh(BudgetRequest $r): string
    {
        $resp = $this->call('get', '/budget-requests/'.urlencode($r->code));
        if ($resp === null) {
            return 'Finance API key not set.';
        }
        $before = $r->finance_status;
        $status = $resp['status'] ?? $before;
        $r->update(['finance_status' => $status, 'finance_number' => $resp['number'] ?? $r->finance_number, 'synced_at' => now(),
            'status' => in_array($status, ['approved', 'rejected', 'returned'], true) ? $status : 'sent',
            'message' => $resp['decision_note'] ?? $r->message]);
        if ($status !== $before && in_array($status, ['approved', 'rejected', 'returned'], true)) {
            $this->notify->notify($this->notify->holders('digital.budget'), 'finance', "Finance {$status} {$r->code}: {$r->title}", route('dm.budgets.index', ['tab' => 'requests']));
        }

        return 'Finance status: '.$status;
    }

    public function sendBill(VendorBill $b): string
    {
        if ($b->status !== 'draft') {
            throw new DigitalException('This bill was already sent.');
        }
        $resp = $this->call('post', '/vendor-bills', ['source_reference' => $b->code, 'supplier_name' => $b->supplier_name, 'bill_date' => $b->bill_date->toDateString(),
            'due_date' => ($b->due_date ?? $b->bill_date->copy()->addDays(30))->toDateString(), 'lines' => $b->lines]);
        $b->update(['status' => 'sent', 'sent_at' => now(), 'finance_reference' => $resp['number'] ?? null,
            'message' => $resp === null ? 'Finance API key not set: marked sent in this database only.' : 'Draft bill '.($resp['number'] ?? '?').' created in Finance for checking and payment.']);
        Audit::log('bill.sent', $b, "Vendor bill {$b->code} ({$b->supplier_name}) sent to Finance: ".dm_money($b->total));

        return $b->message;
    }

    /** null when the key is not configured; throws a safe message on failure. */
    private function call(string $method, string $path, array $payload = []): ?array
    {
        if (! ($key = config('services.finance.key'))) {
            return null;
        }
        try {
            $resp = Http::timeout(15)->acceptJson()->withHeaders(['X-Finance-Key' => $key])->{$method}(rtrim(config('services.finance.url'), '/').$path, $payload);
        } catch (ConnectionException) {
            throw new DigitalException('Could not reach the Finance system. Nothing was sent; try again later.');
        }
        if (! $resp->successful()) {
            throw new DigitalException('Finance did not accept it (HTTP '.$resp->status().').'.($resp->status() === 422 ? ' Check the amounts and dates.' : ''));
        }

        return (array) $resp->json();
    }
}
