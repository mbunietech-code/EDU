<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A customer's problem report, suggestion or praise, with the team's reply. */
class FeedbackReport extends Model
{
    public const DISK = 'private';

    public const TYPES = [
        'problem' => 'Something is not working',
        'suggestion' => 'An idea or suggestion',
        'praise' => 'Something you like',
        'other' => 'Something else',
    ];

    public const NEW = 'new';

    public const SEEN = 'seen';

    public const RESOLVED = 'resolved';

    protected $fillable = ['user_id', 'type', 'page_url', 'message', 'screenshot_path', 'user_agent', 'status', 'admin_reply', 'resolved_at'];

    protected $casts = ['resolved_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? ucfirst($this->type);
    }

    public static function newCount(): int
    {
        try {
            return static::where('status', self::NEW)->count();
        } catch (\Throwable) {
            return 0; // table not created yet (alter not applied)
        }
    }
}
