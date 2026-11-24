<?php

namespace App\Digital\Http\Controllers;

use App\Digital\Models\Campaign;
use App\Digital\Models\Channel;
use App\Digital\Models\Lead;
use App\Digital\Models\Metric;
use App\Digital\Models\Post;
use App\Digital\Models\ReportTemplate;
use App\Digital\Models\Spend;
use App\Digital\Services\AnalyticsService;
use App\Digital\Services\CampaignService;
use App\Digital\Support\Audit;
use App\Digital\Support\DigitalException;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class InsightController extends Controller
{
    // ---------- 10 Analytics ----------

    public function analytics(Request $request, AnalyticsService $an, CampaignService $campaigns)
    {
        $u = $request->user();
        $f = $this->range($request);
        if ($f['campaign'] && ! $campaigns->visibleTo($u)->whereKey($f['campaign'])->exists()) {
            abort(403, 'This campaign is outside your assigned scope.');
        }
        $metric = in_array($request->input('metric'), AnalyticsService::FIELDS, true) ? $request->input('metric') : 'engagements';
        $prevF = $an->previous($f);

        return view('dm.analytics', [
            'f' => $f, 'metric' => $metric, 'totals' => $an->totals($u, $f), 'prev' => $an->totals($u, $prevF), 'prevF' => $prevF,
            'series' => $an->series($u, $f, $metric), 'prevSeries' => $request->boolean('compare') ? array_values($an->series($u, $prevF, $metric)) : null,
            'byChannel' => $an->byChannel($u, $f), 'top' => $an->topPosts($u, $f), 'roi' => $u->dmCan('digital.analytics.all') ? $an->roi($f) : null,
            'lastSync' => $an->lastSync(), 'channels' => $this->channelOptions(), 'campaigns' => $campaigns->visibleTo($u)->orderByDesc('id')->pluck('name', 'id')->all(),
            'posts' => Post::where('status', 'published')->latest('published_at')->take(50)->get(['id', 'code', 'title']),
            'recent' => Metric::with(['channel', 'post'])->latest('id')->take(8)->get(),
        ]);
    }

    public function storeMetric(Request $request)
    {
        $data = $request->validate(['date' => ['required', 'date', 'before_or_equal:today'], 'channel_id' => ['required', 'integer', 'exists:dm_channels,id'],
            'post_id' => ['nullable', 'integer', 'exists:dm_posts,id'], 'campaign_id' => ['nullable', 'integer', 'exists:dm_campaigns,id'],
            'reach' => ['nullable', 'integer', 'min:0'], 'impressions' => ['nullable', 'integer', 'min:0'], 'engagements' => ['nullable', 'integer', 'min:0'],
            'clicks' => ['nullable', 'integer', 'min:0'], 'conversions' => ['nullable', 'integer', 'min:0'], 'followers' => ['nullable', 'integer', 'min:0']]);
        if (! empty($data['post_id']) && empty($data['campaign_id'])) {
            $data['campaign_id'] = Post::find($data['post_id'])?->campaign_id;
        }
        $m = Metric::updateOrCreate(['date' => $data['date'], 'channel_id' => $data['channel_id'], 'post_id' => $data['post_id'] ?? null],
            collect($data)->except(['date', 'channel_id', 'post_id'])->map(fn ($v) => $v ?? 0)->all() + ['source' => 'manual', 'entered_by' => $request->user()->id, 'followers' => $data['followers'] ?? null]);
        if (! empty($data['followers'])) {
            Channel::whereKey($data['channel_id'])->update(['followers' => $data['followers'], 'last_sync_at' => now()]);
        }
        Audit::log('metrics.entered', $m, 'Metrics entered for '.$m->date->toDateString());

        return $this->done('Metrics saved (source: manual entry).');
    }

    /** CSV: date,channel (name or id),post code (optional),reach,impressions,engagements,clicks,conversions */
    public function importMetrics(Request $request)
    {
        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt', 'max:2048']]);
        $rows = array_map(fn ($l) => str_getcsv($l, ',', '"', '\\'), preg_split('/\r\n|\n|\r/', trim(file_get_contents($request->file('file')->getRealPath()))));
        $head = array_map(fn ($h) => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', $h))), array_shift($rows) ?? []);
        foreach (['date', 'channel'] as $need) {
            if (! in_array($need, $head, true)) {
                throw new DigitalException("The CSV needs a \"{$need}\" column.");
            }
        }
        $channels = Channel::all();
        $ok = 0;
        $errors = [];
        DB::transaction(function () use ($rows, $head, $channels, $request, &$ok, &$errors) {
            foreach ($rows as $i => $r) {
                if (count(array_filter($r, fn ($v) => trim((string) $v) !== '')) === 0) {
                    continue;
                }
                $row = array_combine($head, array_pad(array_slice($r, 0, count($head)), count($head), null));
                $ch = $channels->first(fn ($c) => (string) $c->id === trim((string) $row['channel']) || strcasecmp($c->name, trim((string) $row['channel'])) === 0 || strcasecmp($c->handle ?? '', trim((string) $row['channel'])) === 0);
                $date = rescue(fn () => Carbon::parse($row['date'])->toDateString(), null, false);
                if (! $ch || ! $date || $date > today()->toDateString()) {
                    $errors[] = 'Row '.($i + 2).': '.(! $ch ? 'unknown channel' : 'bad or future date');
                    continue;
                }
                $post = ! empty($row['post']) ? Post::where('code', trim($row['post']))->first() : null;
                Metric::updateOrCreate(['date' => $date, 'channel_id' => $ch->id, 'post_id' => $post?->id], collect(AnalyticsService::FIELDS)->mapWithKeys(fn ($k) => [$k => max(0, (int) ($row[$k] ?? 0))])->all()
                    + ['campaign_id' => $post?->campaign_id, 'source' => 'csv', 'entered_by' => $request->user()->id]);
                $ok++;
            }
        });
        Audit::log('metrics.imported', null, "{$ok} metric rows imported from CSV".($errors ? ', '.count($errors).' skipped' : ''));

        return back()->with($errors ? 'error' : 'success', "{$ok} row(s) imported.".($errors ? ' Skipped: '.implode('; ', array_slice($errors, 0, 5)) : ''));
    }

    public function exportAnalytics(Request $request, AnalyticsService $an)
    {
        $f = $this->range($request);
        $rows = [['Analytics', $f['from'].' to '.$f['to']], ['Source', 'Recorded metrics (manual or CSV). Attribution and ROI are estimates.'], [], ['Date', 'Channel', 'Post', 'Reach', 'Impressions', 'Engagements', 'Clicks', 'Conversions', 'Source']];
        foreach ($an->scope($request->user(), $f)->with(['channel', 'post'])->orderBy('date')->get() as $m) {
            $rows[] = [$m->date->toDateString(), $m->channel?->name, $m->post?->code, $m->reach, $m->impressions, $m->engagements, $m->clicks, $m->conversions, $m->source];
        }
        Audit::log('analytics.exported', null, 'Analytics exported '.$f['from'].' to '.$f['to']);

        return $this->csv('digital-analytics-'.$f['to'].'.csv', $rows);
    }

    // ---------- 13 Reports ----------

    public function reports(Request $request)
    {
        return view('dm.reports.index', ['templates' => ReportTemplate::with('creator')->latest('id')->get(), 'campaigns' => $this->campaignOptions(false)]);
    }

    private function period(Request $request): array
    {
        $type = in_array($request->input('type'), ['daily', 'weekly', 'monthly', 'campaign', 'executive'], true) ? $request->input('type') : 'weekly';
        $campaign = $request->integer('campaign') ? Campaign::find($request->integer('campaign')) : null;
        [$from, $to] = match ($type) {
            'daily' => [$request->date('from') ?? today()->subDay(), $request->date('from') ?? today()->subDay()],
            'weekly' => [$request->date('from') ?? today()->subDays(6), $request->date('to') ?? today()],
            'monthly' => [($request->date('from') ?? today())->copy()->startOfMonth(), ($request->date('from') ?? today())->copy()->endOfMonth()],
            'campaign' => [$campaign?->starts_on ?? today()->subDays(29), $campaign?->ends_on ?? today()],
            default => [$request->date('from') ?? today()->subDays(29), $request->date('to') ?? today()],
        };
        if ($type === 'campaign' && ! $campaign) {
            throw new DigitalException('Choose a campaign for a campaign report.');
        }

        return [$type, ['from' => Carbon::parse($from)->toDateString(), 'to' => Carbon::parse($to)->toDateString(), 'channel' => null, 'campaign' => $campaign?->id], $campaign];
    }

    private function build(Request $request, AnalyticsService $an): array
    {
        [$type, $f, $campaign] = $this->period($request);
        $u = $request->user();

        return [
            'type' => $type, 'f' => $f, 'campaign' => $campaign, 'totals' => $an->totals($u, $f), 'prev' => $an->totals($u, $an->previous($f)),
            'byChannel' => $an->byChannel($u, $f), 'top' => $an->topPosts($u, $f, 8), 'roi' => $an->roi($f),
            'posts' => Post::where('status', 'published')->whereBetween('published_at', [$f['from'].' 00:00:00', $f['to'].' 23:59:59'])->when($campaign, fn ($q) => $q->where('campaign_id', $campaign->id))->count(),
            'spend' => Spend::with('campaign')->whereIn('status', ['approved', 'reconciled'])->whereBetween('date', [$f['from'], $f['to']])->when($campaign, fn ($q) => $q->where('campaign_id', $campaign->id))->get(),
            'leadStages' => Lead::whereBetween('created_at', [$f['from'].' 00:00:00', $f['to'].' 23:59:59'])->when($campaign, fn ($q) => $q->where('campaign_id', $campaign->id))->selectRaw('stage, COUNT(*) n')->groupBy('stage')->pluck('n', 'stage'),
            'generatedBy' => $u->name, 'generatedAt' => now(),
        ];
    }

    public function viewReport(Request $request, AnalyticsService $an)
    {
        $data = $this->build($request, $an);
        Audit::log('report.generated', null, ucfirst($data['type']).' report '.$data['f']['from'].' to '.$data['f']['to']);

        return view('dm.reports.view', $data + ['query' => $request->only(['type', 'from', 'to', 'campaign'])]);
    }

    public function downloadReport(Request $request, string $format, AnalyticsService $an)
    {
        $d = $this->build($request, $an);
        $name = 'digital-'.$d['type'].'-report-'.$d['f']['to'];
        Audit::log('report.downloaded', null, ucfirst($d['type'])." report downloaded as {$format}");
        if ($format === 'pdf') {
            return Pdf::loadView('dm.reports.pdf', $d)->download($name.'.pdf');
        }
        $rows = [['MbunieHub Digital Marketing', ucfirst($d['type']).' report'], ['Period', $d['f']['from'].' to '.$d['f']['to']], ['Currency', 'TZS'],
            ['Data sources', 'Recorded metrics (manual/CSV), approved spend, leads'], ['Limitations', 'No live platform API; attribution and ROI are estimates'], [], ['Metric', 'This period', 'Previous period']];
        foreach (AnalyticsService::FIELDS as $k) {
            $rows[] = [ucfirst($k), $d['totals'][$k], $d['prev'][$k]];
        }
        $rows[] = ['Spend (approved)', $d['roi']['spend'], ''];
        $rows[] = ['Leads', $d['roi']['leads'], ''];
        $rows[] = ['Converted', $d['roi']['won'], ''];
        $rows[] = ['Estimated ROI %', $d['roi']['roi'] ?? '—', ''];
        $rows[] = [];
        $rows[] = ['Channel', 'Reach', 'Engagements', 'Clicks'];
        foreach ($d['byChannel'] as $n => $v) {
            $rows[] = [$n, $v['reach'], $v['engagements'], $v['clicks']];
        }

        return $this->csv($name.'.csv', $rows);
    }

    public function saveTemplate(Request $request)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'type' => ['required', 'in:daily,weekly,monthly,campaign,executive'], 'campaign' => ['nullable', 'integer', 'exists:dm_campaigns,id']]);
        $t = ReportTemplate::create(['name' => $data['name'], 'type' => $data['type'], 'filters' => array_filter(['campaign' => $data['campaign'] ?? null]), 'created_by' => $request->user()->id]);
        Audit::log('report.template', $t, 'Report template saved: '.$t->name);

        return $this->done('Template saved.');
    }
}
