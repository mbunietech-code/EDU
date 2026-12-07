<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A "change this here" note a customer pins on a page of a draft / final file. */
class ResearchFileAnnotation extends Model
{
    protected $fillable = ['research_request_id', 'research_request_file_id', 'user_id', 'page', 'x_pct', 'y_pct', 'body', 'sent_at'];

    protected $casts = [
        'page' => 'integer',
        'x_pct' => 'float',
        'y_pct' => 'float',
        'sent_at' => 'datetime',
    ];

    public function file(): BelongsTo
    {
        return $this->belongsTo(ResearchRequestFile::class, 'research_request_file_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
