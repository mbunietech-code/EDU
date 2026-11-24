<?php

namespace App\Finance\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Invoice extends FinanceModel
{
    use HasAttachments;

    public const ATTACH_TYPE = 'invoice';

    public const OPEN_STATUSES = ['issued', 'partially_paid'];

    protected $table = 'finance_invoices';

    protected $casts = ['issue_date' => 'date', 'due_date' => 'date', 'sent_at' => 'datetime', 'subtotal' => 'decimal:2',
        'tax_total' => 'decimal:2', 'total' => 'decimal:2', 'amount_paid' => 'decimal:2', 'credited' => 'decimal:2'];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(DocumentLine::class, 'document_id')->where('document_type', 'invoice');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(InvoicePayment::class)->latest('id');
    }

    public function creditNotes(): HasMany
    {
        return $this->hasMany(CreditNote::class)->latest('id');
    }

    public function installments(): HasMany
    {
        return $this->hasMany(Installment::class)->orderBy('sequence');
    }

    public function reminders(): HasMany
    {
        return $this->hasMany(Reminder::class)->latest('id');
    }

    public function balance(): float
    {
        return round((float) $this->total - (float) $this->amount_paid - (float) $this->credited, 2);
    }

    public function isOverdue(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true) && $this->due_date && $this->due_date->lt(today());
    }

    public function displayStatus(): string
    {
        return $this->isOverdue() ? 'overdue' : $this->status;
    }

    public function daysOverdue(): int
    {
        return $this->isOverdue() ? (int) $this->due_date->diffInDays(today()) : 0;
    }
}
