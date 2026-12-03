<?php

namespace App\Digital\Http\Controllers;

use App\Digital\Models\AuditLog;
use App\Digital\Models\Campaign;
use App\Digital\Models\Lead;
use App\Digital\Models\Post;
use App\Digital\Models\Spend;
use App\Digital\Services\AnalyticsService;
use App\Digital\Services\ApprovalService;
use App\Digital\Services\PostService;
use App\Digital\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class CoreController extends Controller
{
    public function dashboard(Request $request, AnalyticsService $an, ApprovalService $approvals, PostService $posts)
    {
        $posts->processDue();
        $u = $request->user();
        $f = $this->range($request, 7);
        $month = [today()->startOfMonth()->toDateString(), today()->toDateString()];

        return view('dm.dashboard', [
            'f' => $f,
            'kpi' => [
                'scheduled' => Post::where('status', 'scheduled')->when($f['channel'], fn ($q, $c) => $q->where('channel_ids', 'like', '%'.$c.'%'))->count(),
                'campaigns' => Campaign::where('status', 'active')->count(),
                'spend' => (float) Spend::whereIn('status', ['approved', 'reconciled'])->whereBetween('date', $month)->sum('amount'),
                'leads' => Lead::whereBetween('created_at', [$f['from'].' 00:00:00', $f['to'].' 23:59:59'])->count(),
                'failed' => Post::where('status', 'failed')->count(),
            ],
            'totals' => $an->totals($u, $f),
            'prev' => $an->totals($u, $an->previous($f)),
            'trend' => $an->series($u, $f, 'engagements'),
            'reachTrend' => $an->series($u, $f, 'reach'),
            'upcoming' => Post::whereIn('status', ['scheduled', 'approved'])->whereNotNull('scheduled_at')->where('scheduled_at', '>=', now())->orderBy('scheduled_at')->take(6)->get(),
            'inbox' => $approvals->inbox($u)->take(5),
            'activity' => AuditLog::latest('id')->take(8)->get(),
            'lastSync' => $an->lastSync(),
            'channels' => $this->channelOptions(),
            'myTasks' => \App\Digital\Models\Task::where('assignee_id', $u->id)->whereIn('status', ['todo', 'doing', 'review'])->orderBy('due_on')->take(5)->get(),
        ]);
    }

    public function export(Request $request, AnalyticsService $an)
    {
        $f = $this->range($request, 7);
        $t = $an->totals($request->user(), $f);
        $rows = [['Digital Marketing snapshot', $f['from'].' to '.$f['to']], ['Source', 'Recorded metrics (manual entry or CSV import); no live platform API'], []];
        foreach ($t as $k => $v) {
            $rows[] = [ucfirst(str_replace('_', ' ', $k)), $v ?? '—'];
        }
        $rows[] = [];
        $rows[] = ['Date', 'Engagements'];
        foreach ($an->series($request->user(), $f) as $d => $v) {
            $rows[] = [$d, $v];
        }
        Audit::log('report.exported', null, 'Dashboard snapshot exported');

        return $this->csv('digital-snapshot-'.$f['to'].'.csv', $rows);
    }

    /** Global search: posts, campaigns, assets, leads (leads only with permission). */
    public function search(Request $request)
    {
        $q = trim((string) $request->input('q'));
        $u = $request->user();
        $r = ['posts' => collect(), 'campaigns' => collect(), 'assets' => collect(), 'leads' => collect(), 'content' => collect()];
        if (mb_strlen($q) >= 2) {
            $like = '%'.$q.'%';
            if ($u->dmCan('digital.content.create')) {
                $r['posts'] = Post::where(fn ($w) => $w->where('title', 'like', $like)->orWhere('caption', 'like', $like)->orWhere('code', 'like', $like))->latest('id')->take(10)->get();
                $r['content'] = \App\Digital\Models\ContentItem::where(fn ($w) => $w->where('title', 'like', $like)->orWhere('body', 'like', $like))->take(10)->get();
            }
            $r['campaigns'] = app(\App\Digital\Services\CampaignService::class)->visibleTo($u)->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('code', 'like', $like))->take(10)->get();
            $r['assets'] = \App\Digital\Models\Asset::where('status', 'active')->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('tags', 'like', $like))->take(10)->get();
            if ($u->dmCan('digital.leads')) {
                $r['leads'] = Lead::where('anonymised', false)->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('code', 'like', $like)->orWhere('interest', 'like', $like))->take(10)->get();
            }
        }

        return view('dm.search', compact('q', 'r'));
    }

    public function help()
    {
        return view('dm.help');
    }

    public function locale(Request $request)
    {
        $locale = (string) $request->input('locale');
        $request->session()->put('ui_locale', in_array($locale, ['en', 'sw', 'zh'], true) ? $locale : 'en');

        return back();
    }

    public function profile(Request $request)
    {
        return view('dm.profile', ['user' => $request->user()]);
    }

    public function password(Request $request)
    {
        $data = $request->validate(['current_password' => ['required', 'current_password'], 'password' => ['required', 'confirmed', Password::min(10)->letters()->numbers()]]);
        $request->user()->update(['password' => Hash::make($data['password'])]);
        Audit::log('auth.password', $request->user(), 'Password changed');

        return $this->done('Password updated.');
    }
}
