<?php

namespace App\Digital\Services;

use App\Digital\Models\Campaign;
use App\Digital\Models\Metric;
use App\Digital\Support\Audit;
use App\Digital\Support\DigitalException;
use App\Digital\Support\Numbering;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Campaigns (p.09). Officers draft; the DMO activates, pauses and closes. */
class CampaignService
{
    public const OBJECTIVES = ['awareness' => 'Awareness', 'engagement' => 'Engagement', 'traffic' => 'Website traffic', 'leads' => 'Leads', 'enrolments' => 'Course enrolments', 'sales' => 'Sales'];

    public const KPIS = ['reach' => 'Reach', 'impressions' => 'Impressions', 'engagements' => 'Engagements', 'clicks' => 'Clicks', 'conversions' => 'Conversions', 'leads' => 'Leads'];

    public function __construct(private ApprovalService $approvals)
    {
    }

    public function save(array $data, ?Campaign $c = null): Campaign
    {
        if (! empty($data['starts_on']) && ! empty($data['ends_on']) && $data['ends_on'] < $data['starts_on']) {
            throw new DigitalException('The end date is before the start date.');
        }
        $isNew = ! $c;
        $c ??= new Campaign(['code' => Numbering::next('CMP'), 'status' => 'draft', 'created_by' => auth()->id(), 'owner_user_id' => auth()->id()]);
        if ($c->status === 'closed') {
            throw new DigitalException('Closed campaigns cannot be edited.');
        }
        $c->fill(array_intersect_key($data, array_flip(['name', 'objective', 'starts_on', 'ends_on', 'budget_planned', 'target_kpi', 'target_value', 'notes'])));
        $c->channel_ids = array_values(array_map('intval', $data['channel_ids'] ?? $c->channel_ids ?? []));
        $c->team_user_ids = array_values(array_map('intval', $data['team_user_ids'] ?? $c->team_user_ids ?? []));
        $c->save();
        Audit::log($isNew ? 'campaign.created' : 'campaign.updated', $c, "Campaign {$c->code}: {$c->name}");

        return $c;
    }

    /** DMO activates directly; an officer's draft goes to the review queue. */
    public function activate(Campaign $c): string
    {
        if (! in_array($c->status, ['draft', 'paused'], true)) {
            throw new DigitalException('Only draft or paused campaigns can be activated.');
        }
        if (auth()->user()->dmCan('digital.campaigns.manage')) {
            $c->update(['status' => 'active']);
            Audit::log('campaign.activated', $c, "Campaign {$c->code} activated");

            return 'Campaign is active.';
        }
        $c->update(['status' => 'in_review']);
        $this->approvals->submit('campaign', $c, "Campaign {$c->code} · {$c->name}");

        return 'Sent to the DMO for approval.';
    }

    public function setStatus(Campaign $c, string $status): void
    {
        $allowed = ['pause' => ['active'], 'close' => ['active', 'paused', 'draft']];
        if (! in_array($c->status, $allowed[$status] ?? [], true)) {
            throw new DigitalException("A {$c->status} campaign cannot be {$status}d.");
        }
        $c->update($status === 'close' ? ['status' => 'closed', 'closed_at' => now()] : ['status' => 'paused']);
        Audit::log('campaign.'.$status, $c, "Campaign {$c->code} {$status}d");
    }

    public function duplicate(Campaign $c): Campaign
    {
        return DB::transaction(function () use ($c) {
            $copy = $this->save(['name' => $c->name.' (copy)', 'objective' => $c->objective, 'budget_planned' => $c->budget_planned, 'target_kpi' => $c->target_kpi,
                'target_value' => $c->target_value, 'notes' => $c->notes, 'channel_ids' => $c->channel_ids, 'team_user_ids' => $c->team_user_ids]);
            $copy->update(['duplicated_from_id' => $c->id]);

            return $copy;
        });
    }

    /** Results from recorded metrics, leads and approved spend. */
    public function results(Campaign $c): array
    {
        $m = Metric::where('campaign_id', $c->id)->selectRaw('COALESCE(SUM(reach),0) reach, COALESCE(SUM(impressions),0) impressions, COALESCE(SUM(engagements),0) engagements, COALESCE(SUM(clicks),0) clicks, COALESCE(SUM(conversions),0) conversions')->first();
        $spend = (float) $c->spend()->whereIn('status', ['approved', 'reconciled'])->sum('amount');
        $leads = $c->leads()->count();
        $won = $c->leads()->where('stage', 'won')->count();
        $value = (float) $c->leads()->where('stage', 'won')->sum('value');
        $r = ['reach' => (int) $m->reach, 'impressions' => (int) $m->impressions, 'engagements' => (int) $m->engagements, 'clicks' => (int) $m->clicks,
            'conversions' => (int) $m->conversions, 'leads' => $leads, 'won' => $won, 'value' => $value, 'spend' => $spend,
            'cpl' => $leads ? round($spend / $leads) : null, 'roi' => $spend > 0 ? round(($value - $spend) / $spend * 100, 1) : null];
        $r['progress'] = $c->target_kpi && (float) $c->target_value > 0 ? min(100, round(($r[$c->target_kpi] ?? 0) / (float) $c->target_value * 100)) : null;

        return $r;
    }

    /** Officers see campaigns they own or are on; DMO/viewers see all (p.20 "assigned scope"). */
    public function visibleTo(User $u)
    {
        return Campaign::query()->when(! $u->dmCan('digital.analytics.all') && ! $u->dmCan('digital.campaigns.manage'),
            fn ($q) => $q->where(function ($w) use ($u) {
                $w->where('owner_user_id', $u->id);
                foreach (['[%d]', '[%d,%%', '%%,%d,%%', '%%,%d]'] as $p) {   // exact id inside the JSON array
                    $w->orWhere('team_user_ids', 'like', sprintf($p, $u->id));
                }
            }));
    }
}
