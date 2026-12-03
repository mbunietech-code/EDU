<?php

namespace App\Finance\Support;

use App\Finance\Models\AuditLog;
use App\Finance\Models\ControlException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** Append-only, hash-chained finance activity log. */
final class Audit
{
    /**
     * Fields never written to the audit log in clear text.
     */
    private const SENSITIVE = ['password', 'bank_account_number', 'mobile_money', 'national_id', 'key_hash', 'remember_token'];

    public static function log(string $event, ?Model $subject, string $summary, array $changes = []): AuditLog
    {
        $user = auth()->user();
        $request = app()->runningInConsole() ? null : request();

        foreach ($changes as $k => $v) {
            if (in_array($k, self::SENSITIVE, true)) {
                $changes[$k] = '[hidden]';
            }
        }

        return DB::transaction(function () use ($event, $subject, $summary, $changes, $user, $request) {
            $prev = AuditLog::query()->latest('id')->lockForUpdate()->value('hash');
            $log = new AuditLog([
                'user_id' => $user?->id,
                'user_name' => $user?->name ?? 'System',
                'event' => $event,
                'subject_type' => $subject ? self::typeOf($subject) : null,
                'subject_id' => $subject?->getKey(),
                'summary' => mb_substr($summary, 0, 255),
                'changes' => $changes ?: null,
                'ip_address' => $request?->ip(),
                'user_agent' => $request ? mb_substr((string) $request->userAgent(), 0, 255) : 'console',
                'prev_hash' => $prev,
            ]);
            $log->created_at = now();
            $log->hash = $log->computeHash();
            $log->save();

            return $log;
        }, 5);
    }

    /** Records a blocked or suspicious action for the Internal Controls page. */
    public static function exception(string $type, string $message, ?Model $subject = null, string $severity = 'medium'): void
    {
        ControlException::create([
            'type' => $type,
            'severity' => $severity,
            'message' => mb_substr($message, 0, 255),
            'subject_type' => $subject ? self::typeOf($subject) : null,
            'subject_id' => $subject?->getKey(),
            'user_id' => auth()->id(),
        ]);
        self::log('control.exception', $subject, $message, ['type' => $type]);
    }

    public static function typeOf(Model $m): string
    {
        return defined($m::class.'::DOC_TYPE') ? $m::DOC_TYPE : strtolower(class_basename($m));
    }

    /**
     * Re-computes the hash chain. Returns the id of the first broken row or null.
     */
    public static function verifyChain(): ?int
    {
        $prev = null;
        foreach (AuditLog::query()->orderBy('id')->cursor() as $row) {
            if ($row->prev_hash !== $prev || $row->computeHash() !== $row->hash) {
                return $row->id;
            }
            $prev = $row->hash;
        }

        return null;
    }
}
