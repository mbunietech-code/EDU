<?php

namespace App\Services;

use App\Mail\BulkEmailMessage;
use App\Models\BulkEmail;
use App\Models\BulkEmailOptOut;
use App\Models\BulkEmailRecipient;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;

class BulkEmailSender
{
    /** Failures in one go before a campaign pauses itself (a broken mail setting would otherwise fail everyone). */
    public const PAUSE_AFTER_FAILURES = 3;

    public static function unsubscribeUrl(User $user): string
    {
        return URL::signedRoute('bulkmail.unsubscribe', ['user' => $user->id]);
    }

    /** One copy, to one address, right now. */
    public function deliver(BulkEmail|array $campaign, string $email, ?string $name, ?User $user = null): void
    {
        [$subject, $body] = $campaign instanceof BulkEmail ? [$campaign->subject, $campaign->body] : [$campaign['subject'], $campaign['body']];
        $url = $user ? self::unsubscribeUrl($user) : url('/');

        Mail::to($email)->send(new BulkEmailMessage($subject, BulkEmailMessage::personalise($body, $name), $url));
    }

    /**
     * Send up to $budget waiting emails, oldest campaign first.
     *
     * @return int emails sent
     */
    public function tick(int $budget): int
    {
        $sent = 0;
        $dailyCap = max(1, (int) config('bulkmail.daily_cap', 50));
        $sent24 = BulkEmailRecipient::where('status', 'sent')->where('sent_at', '>=', now()->subDay())->count();
        if ($sent24 >= $dailyCap) {
            foreach (BulkEmail::where('status', 'sending')->get() as $campaign) {
                $campaign->update([
                    'status' => 'paused',
                    'paused_reason' => 'Daily bulk-email cap reached ('.$sent24.'/'.$dailyCap.') to protect registration codes. Resume later.',
                ]);
            }

            return 0;
        }

        foreach (BulkEmail::where('status', 'sending')->orderBy('id')->get() as $campaign) {
            if ($budget <= 0) {
                break;
            }
            $failures = 0;
            $batch = BulkEmailRecipient::where('bulk_email_id', $campaign->id)->where('status', 'pending')->orderBy('id')->limit($budget)->get();

            foreach ($batch as $r) {
                if ($sent24 >= $dailyCap) {
                    $campaign->update(['status' => 'paused', 'paused_reason' => 'Daily bulk-email cap reached ('.$sent24.'/'.$dailyCap.') to protect registration codes. Resume later.']);
                    break;
                }
                $budget--;
                $user = $r->user_id ? User::find($r->user_id) : null;
                if (! $user || ! $user->isActive() || BulkEmailOptOut::where('email', $r->email)->exists()) {
                    $r->update(['status' => 'skipped', 'error' => $user ? 'Unsubscribed' : 'Account is gone']);

                    continue;
                }
                try {
                    $this->deliver($campaign, $r->email, $r->name, $user);
                    $r->update(['status' => 'sent', 'sent_at' => now(), 'error' => null]);
                    $sent++;
                    $sent24++;
                    $failures = 0;
                } catch (\Throwable $e) {
                    $message = $e->getMessage();
                    $r->update(['status' => 'failed', 'error' => mb_substr($message, 0, 240)]);
                    if (str_contains($message, '451') || stripos($message, 'ratelimit') !== false) {
                        $campaign->update(['status' => 'paused', 'paused_reason' => 'Mail server rate limit reached; paused to protect registration verification emails. '.mb_substr($message, 0, 120)]);

                        break;
                    }
                    if (++$failures >= self::PAUSE_AFTER_FAILURES) {
                        $campaign->update(['status' => 'paused', 'paused_reason' => 'Paused after '.$failures.' failures in a row: '.mb_substr($message, 0, 150)]);

                        break;
                    }
                }
            }

            if ($campaign->fresh()->status === 'sending'
                && ! BulkEmailRecipient::where('bulk_email_id', $campaign->id)->where('status', 'pending')->exists()) {
                $campaign->update(['status' => 'done', 'finished_at' => now()]);
            }
        }

        return $sent;
    }

    /** Make the campaign and one row for everyone it reaches. */
    public function start(User $by, string $subject, string $body, array $filters, BulkEmailAudience $audience): BulkEmail
    {
        return DB::transaction(function () use ($by, $subject, $body, $filters, $audience) {
            $campaign = BulkEmail::create([
                'created_by' => $by->id, 'subject' => $subject, 'body' => $body, 'filters' => $audience->normalize($filters),
                'audience' => $audience->describe($filters), 'status' => 'sending',
            ]);
            $audience->users($filters)->orderBy('id')->limit((int) config('bulkmail.max_recipients', 5000))
                ->get(['id', 'name', 'email'])
                ->chunk(500)
                ->each(fn ($chunk) => BulkEmailRecipient::insert($chunk->map(fn (User $u) => [
                    'bulk_email_id' => $campaign->id, 'user_id' => $u->id, 'email' => $u->email, 'name' => $u->name, 'status' => 'pending',
                ])->all()));

            return $campaign;
        });
    }
}
