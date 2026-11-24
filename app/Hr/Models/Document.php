<?php

namespace App\Hr\Models;

class Document extends HrModel
{
    protected $table = 'hr_documents';

    protected $casts = [
        'expires_on' => 'date',
        'confidential' => 'boolean',
    ];

    public function uploader(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'uploaded_by');
    }

    public function contract(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Contract::class, 'contract_id');
    }
}
