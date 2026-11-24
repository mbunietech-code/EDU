<?php

namespace App\Digital\Http\Controllers;

use App\Digital\Models\Channel;
use App\Digital\Models\Conversation;
use App\Digital\Models\Lead;
use App\Digital\Services\AudienceService;
use App\Digital\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AudienceController extends Controller
{
    // ---------- 08 Audience & community ----------

    public function community(Request $request)
    {
        $tab = $request->input('tab', 'open');
        $u = $request->user();
        $list = Conversation::with(['channel', 'assignee'])
            ->when($tab === 'open', fn ($q) => $q->whereIn('status', ['open', 'assigned', 'escalated']))
            ->when($tab === 'mine', fn ($q) => $q->where('assigned_to', $u->id)->where('status', '!=', 'resolved'))
            ->when($tab === 'escalated', fn ($q) => $q->where('status', 'escalated'))
            ->when($tab === 'resolved', fn ($q) => $q->where('status', 'resolved'))
            ->when($request->input('kind'), fn ($q, $k) => $q->where('kind', $k))
            ->when($request->input('sentiment'), fn ($q, $s) => $q->where('sentiment', $s))
            ->orderByRaw("CASE priority WHEN 'high' THEN 0 WHEN 'normal' THEN 1 ELSE 2 END")->orderBy('sla_due_at')->paginate(20)->withQueryString();
        $open = $request->integer('open') ? Conversation::with(['replies.user', 'channel', 'assignee'])->find($request->integer('open')) : $list->first()?->load(['replies.user', 'channel', 'assignee']);
        $stats = ['open' => Conversation::whereIn('status', ['open', 'assigned', 'escalated'])->count(), 'overdue' => Conversation::where('status', '!=', 'resolved')->where('sla_due_at', '<', now())->count(),
            'negative' => Conversation::where('status', '!=', 'resolved')->where('sentiment', 'negative')->count(),
            'avgResponse' => round((float) Conversation::whereNotNull('responded_at')->get()->avg(fn ($c) => $c->received_at->diffInMinutes($c->responded_at)) / 60, 1)];

        return view('dm.community.index', compact('tab', 'list', 'open', 'stats') + ['channels' => $this->channelOptions(), 'team' => $this->teamOptions()]);
    }

    public function logConversation(Request $request, AudienceService $svc)
    {
        $data = $request->validate(['channel_id' => ['nullable', 'integer', 'exists:dm_channels,id'], 'kind' => ['required', 'in:comment,message,mention'], 'author' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:5000'], 'sentiment' => ['required', 'in:positive,neutral,negative'], 'priority' => ['required', 'in:low,normal,high'], 'received_at' => ['nullable', 'date', 'before_or_equal:now'],
            'tags' => ['nullable', 'string', 'max:200']]);
        $data['tags'] = array_values(array_filter(array_map('trim', explode(',', (string) ($data['tags'] ?? '')))));
        $c = $svc->logConversation($data);

        return $this->done('Logged in the inbox.', route('dm.community.index', ['open' => $c->id]));
    }

    public function assign(Request $request, Conversation $conversation, AudienceService $svc)
    {
        $svc->assign($conversation, $request->integer('user_id') ?: null);

        return $this->done('Assigned.');
    }

    public function reply(Request $request, Conversation $conversation, AudienceService $svc)
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:5000'], 'internal' => ['nullable', 'boolean']]);
        $svc->reply($conversation, $data['body'], $request->boolean('internal'));

        return $this->done($request->boolean('internal') ? 'Note added.' : 'Reply recorded. Post it on the platform: messaging APIs are not connected.');
    }

    public function tag(Request $request, Conversation $conversation)
    {
        $tags = array_values(array_filter(array_map('trim', explode(',', (string) $request->validate(['tags' => ['nullable', 'string', 'max:200']])['tags']))));
        $conversation->update(['tags' => $tags, 'sentiment' => $request->input('sentiment', $conversation->sentiment)]);
        Audit::log('community.tagged', $conversation, "Tags on {$conversation->code}: ".implode(', ', $tags));

        return $this->done('Tags saved.');
    }

    public function escalate(Request $request, Conversation $conversation, AudienceService $svc)
    {
        $svc->escalate($conversation, $request->validate(['reason' => ['required', 'string', 'max:500']])['reason']);

        return $this->done('Escalated to the DMO.');
    }

    public function resolve(Request $request, Conversation $conversation, AudienceService $svc)
    {
        $svc->resolve($conversation, $request->boolean('reopen'));

        return $this->done($request->boolean('reopen') ? 'Reopened.' : 'Marked resolved.');
    }

    // ---------- 09 Leads & inquiries ----------

    public function leads(Request $request)
    {
        $view = $request->input('view', 'board');
        $q = Lead::with(['channel', 'campaign', 'assignee'])->where('anonymised', false)
            ->when($request->input('q'), fn ($w, $s) => $w->where(fn ($x) => $x->where('name', 'like', "%$s%")->orWhere('code', 'like', "%$s%")->orWhere('interest', 'like', "%$s%")->orWhere('phone', 'like', "%$s%")))
            ->when($request->input('campaign'), fn ($w, $c) => $w->where('campaign_id', $c))->when($request->input('mine'), fn ($w) => $w->where('assigned_to', $request->user()->id));
        $leads = (clone $q)->latest('id')->get();
        $bySource = Lead::selectRaw("COALESCE(source_label, 'Unknown') s, COUNT(*) n")->groupBy('s')->pluck('n', 's');
        $due = Lead::where('anonymised', false)->whereNotIn('stage', ['won', 'lost'])->whereDate('next_follow_up_on', '<=', today())->count();
        $expired = Lead::where('anonymised', false)->whereDate('retain_until', '<', today())->count();

        return view('dm.leads.index', compact('view', 'leads', 'bySource', 'due', 'expired') + ['channels' => $this->channelOptions(), 'campaigns' => $this->campaignOptions(false), 'team' => $this->teamOptions(),
            'conversion' => ($n = Lead::count()) ? round(Lead::where('stage', 'won')->count() / $n * 100, 1) : null]);
    }

    public function storeLead(Request $request, AudienceService $svc)
    {
        $l = $svc->addLead($request->validate(['name' => ['required', 'string', 'max:150'], 'phone' => ['nullable', 'string', 'max:40'], 'email' => ['nullable', 'email', 'max:150'],
            'channel_id' => ['nullable', 'integer', 'exists:dm_channels,id'], 'source_label' => ['nullable', 'string', 'max:60'], 'campaign_id' => ['nullable', 'integer', 'exists:dm_campaigns,id'],
            'interest' => ['nullable', 'string', 'max:150'], 'value' => ['nullable', 'numeric', 'min:0'], 'assigned_to' => ['nullable', 'integer', 'exists:users,id'],
            'next_follow_up_on' => ['nullable', 'date'], 'notes' => ['nullable', 'string', 'max:2000'], 'consent' => ['nullable', 'accepted'], 'consent_source' => ['nullable', 'string', 'max:120']]));

        return $this->done("Lead {$l->code} added.", route('dm.leads.show', $l));
    }

    public function showLead(Lead $lead)
    {
        abort_if($lead->anonymised, 404);
        Audit::log('lead.viewed', $lead, "Lead {$lead->code} opened");

        return view('dm.leads.show', ['lead' => $lead->load(['activities.user', 'channel', 'campaign', 'assignee']), 'team' => $this->teamOptions()]);
    }

    public function stage(Request $request, Lead $lead, AudienceService $svc)
    {
        $data = $request->validate(['stage' => ['required', Rule::in(array_keys(config('digital.lead_stages')))], 'note' => ['nullable', 'string', 'max:500'], 'value' => ['nullable', 'numeric', 'min:0']]);
        if (isset($data['value'])) {
            $lead->update(['value' => $data['value']]);
        }
        $svc->move($lead, $data['stage'], $data['note'] ?? null);

        return $request->expectsJson() ? response()->json(['ok' => true]) : $this->done('Stage updated.');
    }

    public function followUp(Request $request, Lead $lead, AudienceService $svc)
    {
        $data = $request->validate(['kind' => ['required', 'in:note,call,whatsapp,email,meeting'], 'body' => ['required', 'string', 'max:2000'], 'next_follow_up_on' => ['nullable', 'date', 'after_or_equal:today']]);
        $svc->followUp($lead, $data['kind'], $data['body'], $data['next_follow_up_on'] ?? null);

        return $this->done('Follow-up logged.');
    }

    public function assignLead(Request $request, Lead $lead)
    {
        $lead->update(['assigned_to' => $request->validate(['assigned_to' => ['nullable', 'integer', 'exists:users,id']])['assigned_to'] ?? null]);
        Audit::log('lead.assigned', $lead, "Lead {$lead->code} assigned");

        return $this->done('Assigned.');
    }

    /** Controlled export (p.20): DMO only, consented leads only, audited. */
    public function exportLeads(Request $request)
    {
        $rows = [['Ref', 'Name', 'Phone', 'Email', 'Source', 'Campaign', 'Interest', 'Stage', 'Value', 'Consent at', 'Retain until']];
        $leads = Lead::with('campaign')->where('anonymised', false)->where('consent', true)->orderBy('id')->get();
        foreach ($leads as $l) {
            $rows[] = [$l->code, $l->name, $l->phone, $l->email, $l->source_label, $l->campaign?->name, $l->interest, $l->stage, (float) $l->value, $l->consent_at?->toDateString(), $l->retain_until?->toDateString()];
        }
        Audit::log('lead.exported', null, $leads->count().' leads exported by '.$request->user()->name);

        return $this->csv('leads-'.today()->toDateString().'.csv', $rows);
    }

    public function anonymise(Lead $lead, AudienceService $svc)
    {
        $svc->anonymise($lead);

        return $this->done('Personal details removed; the anonymous record stays in reports.', route('dm.leads.index'));
    }
}
