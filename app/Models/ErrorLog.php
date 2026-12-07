<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ErrorLog extends Model
{
    protected $fillable = [
        'fingerprint', 'level', 'exception', 'message', 'file', 'line',
        'url', 'method', 'user_id', 'ip', 'trace', 'context',
        'occurrences', 'first_seen_at', 'last_seen_at', 'resolved_at', 'resolved_by',
    ];

    protected $casts = [
        'context' => 'array',
        'first_seen_at' => 'datetime',
        'last_seen_at' => 'datetime',
        'resolved_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function scopeUnresolved($query)
    {
        return $query->whereNull('resolved_at');
    }

    public function isResolved(): bool
    {
        return $this->resolved_at !== null;
    }

    /**
     * Unresolved count, safe to call before the table exists.
     */
    public static function openCount(): int
    {
        try {
            if (! \Illuminate\Support\Facades\Schema::hasTable('error_logs')) {
                return 0;
            }

            return static::whereNull('resolved_at')->count();
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * Plain-language reading of this error: what kind it is, what it means, and whether it needs action.
     * 'fix' = a real fault to repair, 'watch' = look if it keeps coming back, 'noise' = usually harmless.
     *
     * @return array{kind:string,priority:string,meaning:string}
     */
    public function diagnosis(): array
    {
        $m = strtolower((string) $this->message);
        $c = strtolower((string) $this->exception);
        $has = fn (string ...$needles) => collect($needles)->contains(fn ($n) => str_contains($m, $n) || str_contains($c, $n));

        if ($has('base table or view not found', 'unknown column', 'column not found', "doesn't exist")) {
            return ['kind' => 'Database not updated', 'priority' => 'fix', 'meaning' => 'The code expects a table or column that the live database does not have yet. A SQL alter from database/alters was not applied after the last upload. Apply it from Admin, Database.'];
        }
        if ($has('duplicate entry', 'integrity constraint')) {
            return ['kind' => 'Duplicate data', 'priority' => 'watch', 'meaning' => 'Something tried to save a record that already exists (often a double click or two requests at once). Usually harmless unless it repeats.'];
        }
        if ($has('deadlock', 'serialization failure', 'lock wait timeout')) {
            return ['kind' => 'Database busy', 'priority' => 'noise', 'meaning' => 'Two requests touched the same rows at the same moment and one was turned back. The visitor can try again. Only a concern if it happens many times a day.'];
        }
        if ($has('too many connections', 'server has gone away', 'connection refused', 'connection timed out', 'lost connection', 'could not be established')) {
            return ['kind' => 'Server or database unreachable', 'priority' => 'watch', 'meaning' => 'The site could not reach the database or another service for a moment. Often a short hosting hiccup. If it repeats, check the hosting.'];
        }
        if ($has('maximum execution time', 'allowed memory size', 'timed out', 'timeout')) {
            return ['kind' => 'Too slow or too heavy', 'priority' => 'watch', 'meaning' => 'A request took too long or used too much memory (large upload, report or video work). The page the visitor saw failed.'];
        }
        if ($has('curl error', 'guzzlehttp', 'connectexception', 'could not resolve host', 'ssl')) {
            return ['kind' => 'Outside service failed', 'priority' => 'watch', 'meaning' => 'A payment, SMS, email, video or other outside service did not answer. Usually their side or a network blip.'];
        }
        if ($has('disk', 'no space left', 'permission denied', 'failed to open stream', 'unable to create', 'storage')) {
            return ['kind' => 'Files and storage', 'priority' => 'fix', 'meaning' => 'The server could not read or write a file (full disk, wrong permissions or a missing folder). Check storage permissions and free space.'];
        }
        if ($has('broken pipe', 'client disconnected', 'connection reset', 'aborted')) {
            return ['kind' => 'Visitor left', 'priority' => 'noise', 'meaning' => 'The visitor closed the page or lost their connection while it was loading. Nothing is wrong with the site.'];
        }
        if ($has('undefined', 'call to ', 'syntax error', 'trait method', 'class "', 'must be of type', 'null', 'view [')) {
            return ['kind' => 'Code fault', 'priority' => 'fix', 'meaning' => 'A mistake in the code. A visitor hit a broken page. This one needs a fix: open it and read the file and line shown.'];
        }

        return ['kind' => 'Unclassified', 'priority' => 'watch', 'meaning' => 'Not a known type. Read the message and the file and line; if it appears once and never again it can be resolved.'];
    }

    /** Short "ClassName" without namespace. */
    public function shortException(): string
    {
        return class_basename($this->exception);
    }

    public function location(): string
    {
        return $this->file ? $this->file.($this->line ? ':'.$this->line : '') : '-';
    }
}
