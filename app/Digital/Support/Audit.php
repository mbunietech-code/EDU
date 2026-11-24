<?php

namespace App\Digital\Support;

use App\Digital\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** Append-only, hash-chained Digital Marketing activity log (sensitive views are logged too). */
final class Audit
{
    private const SENSITIVE = ['password', 'bank_account_number', 'mobile_money', 'national_id', 'access_token', 'token'];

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
                'subject_type' => $subject ? strtolower(class_basename($subject)) : null,
                'subject_id' => $subject?->getKey(),
                'summary' => mb_substr($summary, 0, 255),
                'changes' => $changes ?: null,
                'ip_address' => $request?->ip(),
                'prev_hash' => $prev,
            ]);
            $log->created_at = now();
            $log->hash = $log->computeHash();
            $log->save();

            return $log;
        });
    }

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
