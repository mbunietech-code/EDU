<?php

namespace App\Digital\Services;

use App\Digital\Models\Conversation;
use App\Digital\Models\ConversationReply;
use App\Digital\Models\Lead;
use App\Digital\Models\LeadActivity;
use App\Digital\Support\Audit;
use App\Digital\Support\DigitalException;
use App\Digital\Support\DmSettings;
use App\Digital\Support\Numbering;
use Illuminate\Support\Facades\DB;

/** Audience inbox (p.11) and leads (p.12): consent, retention and access rules for personal data. */
class AudienceService
{
    public function __construct(private NotificationService $notify)
    {
    }

    // ---------- Audience & community ----------

    public function logConversation(array $data): Conversation
    {
        $received = isset($data['received_at']) ? \Illuminate\Support\Carbon::parse($data['received_at']) : now();
        $hours = ['high' => 4, 'normal' => DmSettings::int('community_sla_hours'), 'low' => 48][$data['priority'] ?? 'normal'];
        $c = Conversation::create(['code' => Numbering::next('MSG'), 'channel_id' => $data['channel_id'] ?? null, 'kind' => $data['kind'] ?? 'comment', 'author' => $data['author'],
            'body' => $data['body'], 'sentiment' => $data['sentiment'] ?? 'neutral', 'priority' => $data['priority'] ?? 'normal', 'status' => 'open',
            'tags' => $data['tags'] ?? [], 'received_at' => $received, 'sla_due_at' => $received->copy()->addHours($hours)]);
        Audit::log('community.logged', $c, "Message {$c->code} from {$c->author} logged");

        return $c;
    }

    public function assign(Conversation $c, ?int $userId): void
    {
        $c->update(['assigned_to' => $userId, 'status' => $userId ? 'assigned' : 'open']);
        if ($userId && $userId !== auth()->id()) {
            $this->notify->notify($userId, 'community', "Message {$c->code} assigned to you", route('dm.community.index', ['open' => $c->id]));
        }
        Audit::log('community.assigned', $c, "Message {$c->code} assigned");
    }

    /** The reply is recorded here; it is posted on the platform by hand until messaging APIs and consent allow. */
    public function reply(Conversation $c, string $body, bool $internal = false): void
    {
        if ($c->status === 'resolved') {
            throw new DigitalException('Reopen the conversation before replying.');
        }
        ConversationReply::create(['conversation_id' => $c->id, 'user_id' => auth()->id(), 'kind' => $internal ? 'note' : 'reply', 'body' => $body, 'created_at' => now()]);
        if (! $internal && ! $c->responded_at) {
            $c->update(['responded_at' => now()]);
        }
        Audit::log('community.'.($internal ? 'note' : 'reply'), $c, ($internal ? 'Note on ' : 'Reply recorded on ').$c->code);
    }

    public function escalate(Conversation $c, string $reason): void
    {
        $c->update(['status' => 'escalated', 'priority' => 'high']);
        ConversationReply::create(['conversation_id' => $c->id, 'user_id' => auth()->id(), 'kind' => 'note', 'body' => 'Escalated: '.$reason, 'created_at' => now()]);
        $this->notify->notify($this->notify->holders('digital.content.approve'), 'community', "Escalated: {$c->code} from {$c->author}", route('dm.community.index', ['open' => $c->id]), 'warning', $reason);
        Audit::log('community.escalated', $c, "Message {$c->code} escalated: {$reason}");
    }

    public function resolve(Conversation $c, bool $reopen = false): void
    {
        $c->update($reopen ? ['status' => $c->assigned_to ? 'assigned' : 'open', 'resolved_at' => null] : ['status' => 'resolved', 'resolved_at' => now()]);
        Audit::log($reopen ? 'community.reopened' : 'community.resolved', $c, "Message {$c->code} ".($reopen ? 'reopened' : 'resolved'));
    }

    // ---------- Leads ----------

    public function addLead(array $data): Lead
    {
        if (empty($data['consent'])) {
            throw new DigitalException('Record the person\'s consent before saving their contact details.');
        }
        if (empty($data['phone']) && empty($data['email'])) {
            throw new DigitalException('Add a phone number or an email.');
        }
        foreach (['phone', 'email'] as $f) {
            if (! empty($data[$f]) && Lead::where($f, $data[$f])->whereNotIn('stage', ['won', 'lost'])->where('anonymised', false)->exists()) {
                throw new DigitalException("An open lead already has this {$f}. Add a follow-up there instead.");
            }
        }

        return DB::transaction(function () use ($data) {
            $l = Lead::create(array_intersect_key($data, array_flip(['name', 'phone', 'email', 'channel_id', 'source_label', 'campaign_id', 'interest', 'value', 'assigned_to', 'next_follow_up_on', 'notes', 'consent_source']))
                + ['code' => Numbering::next('LEAD'), 'stage' => 'new', 'consent' => true, 'consent_at' => now(), 'created_by' => auth()->id(),
                    'retain_until' => today()->addMonths(DmSettings::int('lead_retention_months'))]);
            $this->activity($l, 'note', 'Lead created'.($l->source_label ? ' from '.$l->source_label : ''));
            if ($l->assigned_to && $l->assigned_to !== auth()->id()) {
                $this->notify->notify($l->assigned_to, 'lead', "New lead assigned: {$l->name}", route('dm.leads.show', $l));
            }
            Audit::log('lead.created', $l, "Lead {$l->code} added");

            return $l;
        });
    }

    public function move(Lead $l, string $stage, ?string $note = null): void
    {
        if (! isset(config('digital.lead_stages')[$stage])) {
            throw new DigitalException('Unknown stage.');
        }
        if ($l->anonymised) {
            throw new DigitalException('This lead was anonymised.');
        }
        if ($stage === 'lost' && trim((string) $note) === '') {
            throw new DigitalException('Say why the lead was lost.');
        }
        $before = $l->stage;
        $l->update(['stage' => $stage, 'converted_at' => $stage === 'won' ? now() : ($stage === $before ? $l->converted_at : null), 'lost_reason' => $stage === 'lost' ? $note : null]);
        $this->activity($l, 'stage', config('digital.lead_stages')[$before].' → '.config('digital.lead_stages')[$stage].($note ? ': '.$note : ''));
        Audit::log('lead.stage', $l, "Lead {$l->code}: {$before} → {$stage}");
    }

    public function followUp(Lead $l, string $kind, string $body, ?string $next): void
    {
        $this->activity($l, $kind, $body);
        $l->update(['next_follow_up_on' => $next, 'stage' => $l->stage === 'new' ? 'contacted' : $l->stage]);
    }

    /** Retention (p.12): past retain_until, personal fields are blanked but the anonymous record stays for reports. */
    public function anonymise(Lead $l): void
    {
        $l->update(['name' => 'Anonymised lead', 'phone' => null, 'email' => null, 'notes' => null, 'anonymised' => true]);
        LeadActivity::where('lead_id', $l->id)->update(['body' => '[removed]']);
        Audit::log('lead.anonymised', $l, "Lead {$l->code} anonymised");
    }

    private function activity(Lead $l, string $kind, string $body): void
    {
        LeadActivity::create(['lead_id' => $l->id, 'user_id' => auth()->id(), 'kind' => $kind, 'body' => $body, 'created_at' => now()]);
    }
}
