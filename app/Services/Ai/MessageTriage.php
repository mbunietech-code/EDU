<?php

namespace App\Services\Ai;

use App\Models\ActivityLog;
use App\Models\Setting;
use App\Services\BeemSmsService;
use App\Support\AiAssistantSettings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * DeepSeek reads the new customer messages (support chat, contact form, research-request messages) and decides
 * which ones need a person urgently. For those, ONE short SMS goes to the admin alert phones (Beem), the same
 * numbers the system alerts already use. Customers are never texted from here.
 *
 * What is sent out: only the words of the message, with emails and phone numbers masked and no names, to
 * DeepSeek; and a one-line reason with a link, to the admins. Limits: a daily cap on SMS, one alert per
 * conversation per 30 minutes, nothing older than 6 hours. On a local machine (APP_ENV=local) no SMS is sent:
 * the text is only written to the activity log.
 */
class MessageTriage
{
    private const MAX_AGE_HOURS = 6;
    private const BATCH = 10;
    private const CURSOR_KEY = 'ai_triage_cursor';

    public function __construct(
        private AiAssistantSettings $settings,
        private DeepSeekClient $deepseek,
        private BeemSmsService $sms,
    ) {
    }

    /** @return array{status:string,checked:int,urgent:int,sms:string} */
    public function run(): array
    {
        $out = ['status' => 'idle', 'checked' => 0, 'urgent' => 0, 'sms' => 'none'];

        $phones = $this->phones();
        if (! $this->settings->smsTriageEnabled() || ! $this->settings->hasKey() || $phones === [] || ! $this->sms->isConfigured()) {
            return ['status' => 'off (switch, DeepSeek key, Beem or alert phones missing)'] + $out;
        }

        $cursor = $this->cursor();
        if ($cursor === null) {                       // first run: start from now, never text about old messages
            $this->saveCursor($this->latestIds());

            return ['status' => 'started'] + $out;
        }

        $items = $this->collect($cursor);
        if ($items === []) {
            $this->saveCursor($this->latestIds());

            return $out;
        }
        $out['checked'] = count($items);

        try {
            $verdicts = $this->ask(array_slice($items, 0, self::BATCH));
        } catch (Throwable $e) {
            report($e);

            return ['status' => 'DeepSeek failed, will retry'] + $out;   // cursor stays: retried next time
        }
        $this->saveCursor($this->latestIds());

        $urgent = [];
        foreach (array_slice($items, 0, self::BATCH) as $item) {
            $v = $verdicts[$item['id']] ?? null;
            if ($v && ! empty($v['urgent']) && Cache::add('ai-triage:'.$item['group'], 1, 1800)) {
                $urgent[] = ['item' => $item, 'reason' => Str::limit(trim((string) ($v['reason'] ?? 'Anahitaji jibu')), 70, '')];
            }
        }
        $out['urgent'] = count($urgent);
        if ($urgent === []) {
            return ['status' => 'ok'] + $out;
        }

        $out['sms'] = $this->alert($urgent, $phones);

        return ['status' => 'ok'] + $out;
    }

    /** @return list<string> */
    private function phones(): array
    {
        $numbers = preg_split('~[\s,;]+~', (string) Setting::get('alert_phones', ''), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_filter(array_map([$this->sms, 'normalize'], $numbers)));
    }

    /** @return array{chat:int,contact:int,research:int}|null */
    private function cursor(): ?array
    {
        $raw = json_decode((string) Setting::get(self::CURSOR_KEY, ''), true);

        return is_array($raw) && isset($raw['chat'], $raw['contact'], $raw['research']) ? $raw : null;
    }

    private function saveCursor(array $ids): void
    {
        Setting::set(self::CURSOR_KEY, json_encode($ids), 'string', 'ai_assistant');
    }

    /** @return array{chat:int,contact:int,research:int} */
    private function latestIds(): array
    {
        return [
            'chat' => (int) DB::table('chat_messages')->max('id'),
            'contact' => Schema::hasTable('contact_messages') ? (int) DB::table('contact_messages')->max('id') : 0,
            'research' => Schema::hasTable('research_request_messages') ? (int) DB::table('research_request_messages')->max('id') : 0,
        ];
    }

    /**
     * New customer messages that still wait for a person, as plain text with contact details masked.
     *
     * @return list<array{id:string,group:string,kind:string,ref:int,text:string}>
     */
    private function collect(array $cursor): array
    {
        $since = now()->subHours(self::MAX_AGE_HOURS);
        $items = [];

        // Support chat: a conversation counts once, and only if nobody answered after the customer's last message.
        $rows = DB::table('chat_messages')->where('id', '>', $cursor['chat'])->where('is_from_admin', false)
            ->where('is_deleted', false)->where('type', 'text')->whereNotNull('body')->where('created_at', '>=', $since)
            ->orderBy('id')->get(['conversation_id', 'id', 'body'])->groupBy('conversation_id');
        foreach ($rows as $conversationId => $messages) {
            $lastId = $messages->max('id');
            if (DB::table('chat_messages')->where('conversation_id', $conversationId)->where('is_from_admin', true)->where('id', '>', $lastId)->exists()) {
                continue;
            }
            $items[] = ['id' => 'chat:'.$conversationId, 'group' => 'chat:'.$conversationId, 'kind' => 'chat', 'ref' => (int) $conversationId,
                'text' => $this->mask($messages->pluck('body')->take(-4)->implode(' | '))];
        }

        if (Schema::hasTable('contact_messages')) {
            foreach (DB::table('contact_messages')->where('id', '>', $cursor['contact'])->where('created_at', '>=', $since)->orderBy('id')->get() as $m) {
                $items[] = ['id' => 'contact:'.$m->id, 'group' => 'contact:'.$m->id, 'kind' => 'contact', 'ref' => (int) $m->id,
                    'text' => $this->mask(trim(($m->subject ? $m->subject.': ' : '').$m->message))];
            }
        }

        if (Schema::hasTable('research_request_messages')) {
            $rr = DB::table('research_request_messages')->where('id', '>', $cursor['research'])->where('is_from_admin', false)->where('is_internal', false)
                ->where('created_at', '>=', $since)->orderBy('id')->get()->groupBy('research_request_id');
            foreach ($rr as $requestId => $messages) {
                $items[] = ['id' => 'research:'.$requestId, 'group' => 'research:'.$requestId, 'kind' => 'research', 'ref' => (int) $requestId,
                    'text' => $this->mask($messages->pluck('body')->take(-3)->implode(' | '))];
            }
        }

        return $items;
    }

    /** Emails and phone numbers never leave the server. */
    private function mask(string $text): string
    {
        $text = preg_replace('~[\w.+\-]+@[\w\-]+\.[\w.\-]+~u', '[email]', $text) ?? $text;
        $text = preg_replace('~\+?\d[\d\s\-().]{7,}\d~', '[phone]', $text) ?? $text;

        return Str::limit(trim(preg_replace('~\s+~u', ' ', $text) ?? $text), 600, '...');
    }

    /**
     * One DeepSeek call for the whole batch.
     *
     * @param  list<array{id:string,text:string}>  $items
     * @return array<string,array{urgent:bool,reason:string}>
     */
    private function ask(array $items): array
    {
        $system = 'You triage customer messages for MbunieHub, which sells AI-tool subscriptions, a VPN, software and research help in Tanzania. '
            .'Messages may be in Swahili or English. For EACH item decide whether a staff member must act urgently: a payment problem or payment not confirmed, '
            .'an account or subscription that does not work, an angry customer or a complaint, a security problem, a deadline today. '
            .'Greetings, thanks, general questions and chit-chat are NOT urgent. '
            .'Answer ONLY with a JSON array, one object per item: {"id":"<same id>","urgent":true|false,"reason":"<at most 60 characters, in Swahili, no names or contact details>"}.';
        $user = collect($items)->map(fn ($i) => $i['id'].': '.$i['text'])->implode("\n");

        $result = $this->deepseek->stream((string) $this->settings->apiKey(), 'deepseek-chat',
            [['role' => 'system', 'content' => $system], ['role' => 'user', 'content' => $user]], [], null, 800);

        $json = (string) $result['content'];
        $from = strpos($json, '[');
        $to = strrpos($json, ']');
        $rows = $from !== false && $to !== false ? json_decode(substr($json, $from, $to - $from + 1), true) : null;
        if (! is_array($rows)) {
            throw new \RuntimeException('DeepSeek did not return a usable answer.');
        }

        $verdicts = [];
        foreach ($rows as $row) {
            if (is_array($row) && isset($row['id'])) {
                $verdicts[(string) $row['id']] = ['urgent' => (bool) ($row['urgent'] ?? false), 'reason' => (string) ($row['reason'] ?? '')];
            }
        }

        return $verdicts;
    }

    /** One SMS for the whole run, within the daily cap. Returns what happened. */
    private function alert(array $urgent, array $phones): string
    {
        $key = 'ai-triage-sms:'.now()->toDateString();
        if ((int) Cache::get($key, 0) >= $this->settings->smsDailyCap()) {
            return 'daily cap reached';
        }

        $lines = collect($urgent)->take(3)->map(fn ($u) => $u['reason'])->implode('; ');
        $more = count($urgent) > 3 ? ' (+'.(count($urgent) - 3).')' : '';
        $link = $this->link($urgent[0]['item']);
        $message = 'MbunieHub dharura: '.$lines.$more.'. '.$link;

        if (app()->environment('local')) {
            ActivityLog::log('ai_triage_sms_skipped_local', null, null, ['would_send' => $message, 'to' => count($phones).' phone(s)']);

            return 'not sent (local machine)';
        }

        try {
            $this->sms->send($phones, $message);
        } catch (Throwable $e) {
            report($e);

            return 'SMS failed';
        }
        Cache::put($key, (int) Cache::get($key, 0) + 1, now()->endOfDay());
        ActivityLog::log('ai_triage_sms_sent', null, null, ['urgent' => count($urgent), 'to' => count($phones).' phone(s)']);

        return 'sent';
    }

    private function link(array $item): string
    {
        return match ($item['kind']) {
            'chat' => route('admin.chat.show', $item['ref']),
            'research' => route('admin.research-requests.show', $item['ref']),
            default => route('admin.contact-messages.index'),
        };
    }
}
