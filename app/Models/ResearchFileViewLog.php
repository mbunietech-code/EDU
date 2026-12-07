<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;

/** One row per time a customer opens or streams a protected research file. */
class ResearchFileViewLog extends Model
{
    public $timestamps = false;

    protected $fillable = ['research_request_id', 'research_request_file_id', 'user_id', 'action', 'ip', 'user_agent', 'created_at'];

    protected $casts = ['created_at' => 'datetime'];

    public static function record(Request $request, ResearchRequestFile $file, string $action): void
    {
        static::create([
            'research_request_id' => $file->research_request_id,
            'research_request_file_id' => $file->id,
            'user_id' => $request->user()?->id,
            'action' => $action,
            'ip' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 255),
            'created_at' => now(),
        ]);
    }

    public function file(): BelongsTo
    {
        return $this->belongsTo(ResearchRequestFile::class, 'research_request_file_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
