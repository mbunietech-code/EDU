<?php

namespace App\Digital\Http\Controllers;

use App\Digital\Models\BudgetLine;
use App\Digital\Models\BudgetRequest;
use App\Digital\Models\Campaign;
use App\Digital\Models\Channel;
use App\Digital\Models\Event;
use App\Digital\Models\Spend;
use App\Digital\Models\VendorBill;
use App\Digital\Services\BudgetService;
use App\Digital\Services\CampaignService;
use App\Digital\Support\Audit;
use App\Digital\Support\Numbering;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class GrowthController extends Controller
{
    // ---------- 06 Campaigns ----------

    public function campaigns(Request $request, CampaignService $svc)
    {
        $u = $request->user();
        $status = $request->input('status');
        $list = $svc->visibleTo($u)->with('owner')->when($status, fn ($q, $s) => $q->where('status', $s))
            ->when($request->input('q'), fn ($q, $s) => $q->where(fn ($w) => $w->where('name', 'like', "%$s%")->orWhere('code', 'like', "%$s%")))
            ->orderByRaw("CASE status WHEN 'active' THEN 0 WHEN 'in_review' THEN 1 WHEN 'draft' THEN 2 WHEN 'paused' THEN 3 ELSE 4 END")->latest('id')->paginate(15)->withQueryString();
        $results = $list->getCollection()->mapWithKeys(fn ($c) => [$c->id => $svc->results($c)]);

        return view('dm.campaigns.index', compact('list', 'results', 'status') + ['channels' => Channel::all()->keyBy('id'), 'channelOptions' => $this->channelOptions(), 'team' => $this->teamOptions(),
            'counts' => $svc->visibleTo($u)->selectRaw('status, COUNT(*) n')->groupBy('status')->pluck('n', 'status')]);
    }

    public function showCampaign(Request $request, Campaign $campaign, CampaignService $svc)
    {
        abort_unless($svc->visibleTo($request->user())->whereKey($campaign->id)->exists(), 403, 'This campaign is outside your assigned scope.');
        $campaign->load(['owner', 'posts', 'leads', 'budgetLines.channel', 'spend', 'budgetRequests']);

        return view('dm.campaigns.show', ['c' => $campaign, 'r' => $svc->results($campaign), 'channels' => Channel::all()->keyBy('id'), 'channelOptions' => $this->channelOptions(),
            'team' => $this->teamOptions(), 'events' => Event::where('campaign_id', $campaign->id)->orderBy('date')->get(),
            'timeline' => \App\Digital\Models\AuditLog::where('subject_type', 'campaign')->where('subject_id', $campaign->id)->latest('id')->take(15)->get()]);
    }

    public function compare(Request $request, CampaignService $svc)
    {
        $ids = array_slice(array_map('intval', (array) $request->input('ids', [])), 0, 4);
        $list = $svc->visibleTo($request->user())->whereIn('id', $ids)->get();
        $all = $svc->visibleTo($request->user())->orderByDesc('id')->pluck('name', 'id');

        return view('dm.campaigns.compare', ['list' => $list, 'results' => $list->mapWithKeys(fn ($c) => [$c->id => $svc->results($c)]), 'all' => $all, 'ids' => $ids]);
    }

    public function saveCampaign(Request $request, CampaignService $svc, ?Campaign $campaign = null)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:150'], 'objective' => ['required', Rule::in(array_keys(CampaignService::OBJECTIVES))],
            'starts_on' => ['nullable', 'date'], 'ends_on' => ['nullable', 'date'], 'budget_planned' => ['nullable', 'numeric', 'min:0'],
            'target_kpi' => ['nullable', Rule::in(array_keys(CampaignService::KPIS))], 'target_value' => ['nullable', 'numeric', 'min:0'], 'notes' => ['nullable', 'string', 'max:5000'],
            'channel_ids' => ['nullable', 'array'], 'channel_ids.*' => ['integer', 'exists:dm_channels,id'], 'team_user_ids' => ['nullable', 'array'], 'team_user_ids.*' => ['integer', 'exists:users,id']]);
        if ($campaign) {
            abort_unless($request->user()->dmCan('digital.campaigns.manage') || (int) $campaign->owner_user_id === (int) $request->user()->id, 403);
        }
        $c = $svc->save($data + ['budget_planned' => $data['budget_planned'] ?? 0], $campaign);

        return $this->done('Campaign saved.', route('dm.campaigns.show', $c));
    }

    public function activate(Campaign $campaign, CampaignService $svc)
    {
        return $this->done($svc->activate($campaign));
    }

    public function campaignStatus(Request $request, Campaign $campaign, CampaignService $svc)
    {
        $svc->setStatus($campaign, $request->validate(['action' => ['required', 'in:pause,close']])['action']);

        return $this->done('Campaign updated.');
    }

    public function duplicate(Campaign $campaign, CampaignService $svc)
    {
        $copy = $svc->duplicate($campaign);

        return $this->done('Copy created as a draft.', route('dm.campaigns.show', $copy));
    }

    // ---------- 07 Ads budgets & spend ----------

    public function budgets(Request $request)
    {
        $tab = $request->input('tab', 'plan');
        $year = (int) $request->input('year', today()->year);
        $plan = BudgetLine::with(['campaign', 'channel'])->whereYear('month', $year)->orderBy('month')->get();
        $spend = Spend::with(['campaign', 'channel', 'approver'])->whereYear('date', $year)->when($request->input('campaign'), fn ($q, $c) => $q->where('campaign_id', $c))->latest('date')->get();
        $months = collect(range(1, 12))->mapWithKeys(fn ($m) => [\Illuminate\Support\Carbon::create($year, $m, 1)->format('M') => [
            'planned' => (float) $plan->filter(fn ($l) => $l->month->month === $m)->sum('planned'),
            'actual' => (float) $spend->whereIn('status', ['approved', 'reconciled'])->filter(fn ($s) => $s->date->month === $m)->sum('amount'),
        ]]);
        $byCampaign = Campaign::whereIn('id', $plan->pluck('campaign_id')->merge($spend->pluck('campaign_id'))->filter()->unique())->get()->map(fn ($c) => [
            'c' => $c, 'planned' => (float) $plan->where('campaign_id', $c->id)->sum('planned'), 'actual' => (float) $spend->where('campaign_id', $c->id)->whereIn('status', ['approved', 'reconciled'])->sum('amount'),
        ]);

        return view('dm.budgets.index', compact('tab', 'year', 'plan', 'spend', 'months', 'byCampaign') + [
            'requests' => BudgetRequest::with('campaign')->latest('id')->get(), 'bills' => VendorBill::with('campaign')->latest('id')->get(),
            'campaigns' => $this->campaignOptions(), 'channelOptions' => $this->channelOptions(), 'financeConfigured' => (bool) config('services.finance.key'),
        ]);
    }

    public function exportBudgets(Request $request)
    {
        $year = (int) $request->input('year', today()->year);
        $rows = [['Ref', 'Date', 'Campaign', 'Channel', 'Description', 'Amount (TZS)', 'Status', 'Reconciled with']];
        foreach (Spend::with(['campaign', 'channel'])->whereYear('date', $year)->orderBy('date')->get() as $s) {
            $rows[] = [$s->code, $s->date->toDateString(), $s->campaign?->name, $s->channel?->name, $s->description, (float) $s->amount, $s->status, $s->reconciled_reference];
        }
        Audit::log('budget.exported', null, "Spend {$year} exported");

        return $this->csv("digital-spend-{$year}.csv", $rows);
    }

    public function planLine(Request $request, BudgetService $svc)
    {
        $data = $request->validate(['campaign_id' => ['required', 'integer', 'exists:dm_campaigns,id'], 'channel_id' => ['nullable', 'integer', 'exists:dm_channels,id'],
            'month' => ['required', 'date_format:Y-m'], 'planned' => ['required', 'numeric', 'min:0']]);
        $svc->planLine(Campaign::findOrFail($data['campaign_id']), $data);

        return $this->done('Budget line saved.');
    }

    public function recordSpend(Request $request, BudgetService $svc)
    {
        $svc->recordSpend($request->validate(['campaign_id' => ['nullable', 'integer', 'exists:dm_campaigns,id'], 'channel_id' => ['nullable', 'integer', 'exists:dm_channels,id'],
            'date' => ['required', 'date', 'before_or_equal:today'], 'amount' => ['required', 'numeric', 'min:1'], 'description' => ['required', 'string', 'max:255'], 'reference' => ['nullable', 'string', 'max:120']]));

        return $this->done('Spend recorded and sent for marketing approval.');
    }

    public function reconcile(Request $request, Spend $spend, BudgetService $svc)
    {
        $svc->reconcile($spend, $request->validate(['reference' => ['required', 'string', 'max:120']])['reference']);

        return $this->done('Reconciled.');
    }

    public function storeRequest(Request $request)
    {
        $data = $request->validate(['campaign_id' => ['nullable', 'integer', 'exists:dm_campaigns,id'], 'title' => ['required', 'string', 'max:200'], 'amount' => ['required', 'numeric', 'min:1'],
            'needed_by' => ['nullable', 'date', 'after_or_equal:today'], 'purpose' => ['nullable', 'string', 'max:2000']]);
        $r = BudgetRequest::create($data + ['code' => Numbering::next('BUD'), 'status' => 'draft', 'created_by' => $request->user()->id]);
        Audit::log('budget.request_created', $r, "Budget request {$r->code}: ".dm_money($r->amount));
        if ($request->input('after') === 'send') {
            return $this->done(app(BudgetService::class)->sendRequest($r));
        }

        return $this->done('Request saved as draft.');
    }

    public function sendRequest(BudgetRequest $budgetRequest, BudgetService $svc)
    {
        return $this->done($svc->sendRequest($budgetRequest));
    }

    public function refreshRequest(BudgetRequest $budgetRequest, BudgetService $svc)
    {
        return $this->done($svc->refresh($budgetRequest));
    }

    public function storeBill(Request $request)
    {
        $data = $request->validate(['campaign_id' => ['nullable', 'integer', 'exists:dm_campaigns,id'], 'supplier_name' => ['required', 'string', 'max:150'], 'bill_date' => ['required', 'date'],
            'due_date' => ['nullable', 'date', 'after_or_equal:bill_date'], 'lines' => ['required', 'array', 'min:1'], 'lines.*.description' => ['nullable', 'string', 'max:255'],
            'lines.*.quantity' => ['nullable', 'numeric', 'min:0'], 'lines.*.unit_cost' => ['nullable', 'numeric', 'min:0']]);
        $lines = collect($data['lines'])->filter(fn ($l) => ! empty($l['description']) && (float) ($l['quantity'] ?? 0) > 0)
            ->map(fn ($l) => ['description' => $l['description'], 'quantity' => (float) $l['quantity'], 'unit_cost' => (float) ($l['unit_cost'] ?? 0)])->values()->all();
        if (! $lines) {
            return back()->withInput()->with('error', 'Add at least one line with a description and quantity.');
        }
        $b = VendorBill::create(['code' => Numbering::next('VB'), 'campaign_id' => $data['campaign_id'] ?? null, 'supplier_name' => $data['supplier_name'], 'bill_date' => $data['bill_date'],
            'due_date' => $data['due_date'] ?? null, 'lines' => $lines, 'total' => collect($lines)->sum(fn ($l) => round($l['quantity'] * $l['unit_cost'], 2)), 'status' => 'draft', 'created_by' => $request->user()->id]);
        Audit::log('bill.created', $b, "Vendor bill {$b->code} ({$b->supplier_name}): ".dm_money($b->total));

        return $this->done('Vendor bill saved. Send it to Finance for checking and payment.');
    }

    public function sendBill(VendorBill $bill, BudgetService $svc)
    {
        return $this->done($svc->sendBill($bill));
    }
}
