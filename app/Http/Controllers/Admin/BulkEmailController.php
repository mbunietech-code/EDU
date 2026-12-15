<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\BulkEmail;
use App\Models\Product;
use App\Models\User;
use App\Services\BulkEmailAudience;
use App\Services\BulkEmailSender;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BulkEmailController extends Controller
{
    public function __construct(private BulkEmailAudience $audience, private BulkEmailSender $sender)
    {
    }

    public function index(): View
    {
        return view('admin.bulk-emails.index', [
            'campaigns' => BulkEmail::query()->with('creator:id,name')->latest('id')->paginate(15),
            'perMinute' => (int) config('bulkmail.per_minute', 2),
        ]);
    }

    public function create(): View
    {
        return $this->form();
    }

    /** Count and show who the filters reach, without sending anything. */
    public function preview(Request $request): View
    {
        $filters = $this->filters($request);
        $people = $this->audience->users($filters);

        return $this->form([
            'count' => (clone $people)->count(),
            'sample' => (clone $people)->orderBy('id')->limit(15)->get(['id', 'name', 'email']),
            'limit' => (int) config('bulkmail.max_recipients', 5000),
        ]);
    }

    /** The real message, to the admin only, to see how it looks. */
    public function test(Request $request): RedirectResponse
    {
        $data = $this->message($request);

        try {
            $this->sender->deliver(['subject' => '[Test] '.$data['subject'], 'body' => $data['body']], $request->user()->email, $request->user()->name, $request->user());
        } catch (\Throwable $e) {
            report($e);

            return back()->withInput()->with('error', 'The test email was not sent: '.$e->getMessage());
        }

        return back()->withInput()->with('success', 'A test copy was sent to '.$request->user()->email.'.');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->message($request);
        $filters = $this->filters($request);

        if ((clone $this->audience->users($filters))->count() === 0) {
            return back()->withInput()->with('error', 'Nobody matches these filters, so nothing was started.');
        }

        $campaign = $this->sender->start($request->user(), $data['subject'], $data['body'], $filters, $this->audience);
        $total = $campaign->recipients()->count();
        ActivityLog::log('bulk_email_started', 'BulkEmail', $campaign->id, ['subject' => $campaign->subject, 'recipients' => $total, 'audience' => $campaign->audience]);

        return redirect()->route('admin.bulk-emails.show', $campaign)->with('success', "Started: {$total} emails will go out a few every minute.");
    }

    public function show(Request $request, BulkEmail $bulkEmail): View
    {
        $status = (string) $request->input('status');

        return view('admin.bulk-emails.show', [
            'campaign' => $bulkEmail->load('creator:id,name'),
            'counts' => $bulkEmail->counts(),
            'recipients' => $bulkEmail->recipients()->when(in_array($status, ['pending', 'sent', 'failed', 'skipped'], true), fn ($q) => $q->where('status', $status))
                ->orderBy('id')->paginate(30)->withQueryString(),
            'status' => $status,
            'perMinute' => (int) config('bulkmail.per_minute', 2),
        ]);
    }

    public function cancel(BulkEmail $bulkEmail): RedirectResponse
    {
        abort_unless(in_array($bulkEmail->status, ['sending', 'paused'], true), 422);
        $bulkEmail->update(['status' => 'cancelled', 'finished_at' => now()]);
        ActivityLog::log('bulk_email_cancelled', 'BulkEmail', $bulkEmail->id, ['subject' => $bulkEmail->subject]);

        return back()->with('success', 'Stopped. Emails already sent stay sent; the rest will not go out.');
    }

    public function resume(BulkEmail $bulkEmail): RedirectResponse
    {
        abort_unless($bulkEmail->status === 'paused', 422);
        $bulkEmail->recipients()->where('status', 'failed')->update(['status' => 'pending', 'error' => null]);
        $bulkEmail->update(['status' => 'sending', 'paused_reason' => null]);

        return back()->with('success', 'Sending again. Emails that failed will be tried once more.');
    }

    private function filters(Request $request): array
    {
        return $this->audience->normalize($request->validate(BulkEmailAudience::rules()) + ['verified_only' => $request->boolean('verified_only')]);
    }

    private function message(Request $request): array
    {
        return $request->validate([
            'subject' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:10000'],
        ]);
    }

    private function form(array $extra = []): View
    {
        return view('admin.bulk-emails.create', $extra + [
            'products' => Product::query()->orderBy('name')->get(['id', 'name']),
            'countries' => User::query()->where('is_admin', false)->whereNotNull('country')->where('country', '!=', '')->distinct()->orderBy('country')->pluck('country'),
            'count' => null, 'sample' => collect(), 'limit' => 0,
            'perMinute' => (int) config('bulkmail.per_minute', 2),
        ]);
    }
}
