<?php

namespace App\Digital\Services;

use App\Digital\Models\Channel;
use App\Digital\Models\Lead;
use App\Digital\Models\Metric;
use App\Digital\Models\Post;
use App\Digital\Models\Spend;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Analytics from recorded metrics (p.13). Every figure comes from dm_metrics rows that were
 * entered or imported; nothing is invented. Attribution and ROI are labelled as estimates.
 */
class AnalyticsService
{
    public const FIELDS = ['reach', 'impressions', 'engagements', 'clicks', 'conversions'];

    public function __construct(private CampaignService $campaigns)
    {
    }

    public function scope(User $u, array $f)
    {
        return Metric::query()
            ->whereBetween('date', [$f['from'], $f['to']])
            ->when($f['channel'] ?? null, fn ($q, $c) => $q->where('channel_id', $c))
            ->when($f['campaign'] ?? null, fn ($q, $c) => $q->where('campaign_id', $c))
            ->when(! $u->dmCan('digital.analytics.all'), fn ($q) => $q->whereIn('campaign_id', $this->campaigns->visibleTo($u)->pluck('id')));
    }

    public function totals(User $u, array $f): array
    {
        $row = $this->scope($u, $f)->selectRaw(collect(self::FIELDS)->map(fn ($k) => "COALESCE(SUM($k),0) as $k")->implode(', '))->first();
        $t = collect(self::FIELDS)->mapWithKeys(fn ($k) => [$k => (int) ($row->$k ?? 0)])->all();
        $t['engagement_rate'] = $t['reach'] ? round($t['engagements'] / $t['reach'] * 100, 2) : null;
        $t['ctr'] = $t['impressions'] ? round($t['clicks'] / $t['impressions'] * 100, 2) : null;

        return $t;
    }

    /** Same-length previous period for comparison. */
    public function previous(array $f): array
    {
        $from = Carbon::parse($f['from']);
        $to = Carbon::parse($f['to']);
        $days = $from->diffInDays($to) + 1;

        return ['from' => $from->copy()->subDays($days)->toDateString(), 'to' => $from->copy()->subDay()->toDateString()] + $f;
    }

    /** @return array<string, array<string,int>> label => metric sums, daily for ≤ 62 days, else weekly */
    public function series(User $u, array $f, string $field = 'engagements'): array
    {
        $from = Carbon::parse($f['from']);
        $to = Carbon::parse($f['to']);
        $weekly = $from->diffInDays($to) > 62;
        $rows = $this->scope($u, $f)->get(['date', $field]);
        $out = [];
        for ($d = $weekly ? $from->copy()->startOfWeek() : $from->copy(); $d->lte($to); $weekly ? $d->addWeek() : $d->addDay()) {
            $out[$d->format('d M')] = 0;
        }
        foreach ($rows as $r) {
            $key = ($weekly ? $r->date->copy()->startOfWeek() : $r->date)->format('d M');
            if (array_key_exists($key, $out)) {
                $out[$key] += (int) $r->$field;
            }
        }

        return $out;
    }

    public function byChannel(User $u, array $f): array
    {
        $rows = $this->scope($u, $f)->selectRaw('channel_id, '.collect(self::FIELDS)->map(fn ($k) => "COALESCE(SUM($k),0) as $k")->implode(', '))->groupBy('channel_id')->get();
        $names = Channel::pluck('name', 'id');

        return $rows->mapWithKeys(fn ($r) => [$names[$r->channel_id] ?? 'Channel #'.$r->channel_id => collect(self::FIELDS)->mapWithKeys(fn ($k) => [$k => (int) $r->$k])->all()])->all();
    }

    public function topPosts(User $u, array $f, int $n = 5)
    {
        $rows = $this->scope($u, $f)->whereNotNull('post_id')->selectRaw('post_id, COALESCE(SUM(engagements),0) eng, COALESCE(SUM(reach),0) reach, COALESCE(SUM(clicks),0) clicks')
            ->groupBy('post_id')->orderByDesc('eng')->limit($n)->get();
        $posts = Post::whereIn('id', $rows->pluck('post_id'))->get()->keyBy('id');

        return $rows->map(fn ($r) => ['post' => $posts[$r->post_id] ?? null, 'engagements' => (int) $r->eng, 'reach' => (int) $r->reach, 'clicks' => (int) $r->clicks])->filter(fn ($r) => $r['post']);
    }

    /** Estimated ROI: value of converted leads vs approved spend in the period (labelled estimate). */
    public function roi(array $f): array
    {
        $spend = (float) Spend::whereIn('status', ['approved', 'reconciled'])->whereBetween('date', [$f['from'], $f['to']])
            ->when($f['campaign'] ?? null, fn ($q, $c) => $q->where('campaign_id', $c))->sum('amount');
        $leads = Lead::whereBetween('created_at', [$f['from'].' 00:00:00', $f['to'].' 23:59:59'])->when($f['campaign'] ?? null, fn ($q, $c) => $q->where('campaign_id', $c));
        $won = (clone $leads)->where('stage', 'won');
        $value = (float) $won->sum('value');

        return ['spend' => $spend, 'leads' => (clone $leads)->count(), 'won' => (clone $won)->count(), 'value' => $value,
            'cpl' => ($n = (clone $leads)->count()) ? round($spend / $n) : null, 'roi' => $spend > 0 ? round(($value - $spend) / $spend * 100, 1) : null];
    }

    public function lastSync(): ?Carbon
    {
        $m = Metric::max('created_at');
        $c = Channel::max('last_sync_at');

        return collect([$m, $c])->filter()->map(fn ($v) => Carbon::parse($v))->max();
    }
}
