<?php

namespace App\Finance\Http\Controllers;

use App\Finance\Models\Attachment;
use App\Finance\Models\Bill;
use App\Finance\Models\CapitalEntry;
use App\Finance\Models\Expense;
use App\Finance\Models\Invoice;
use App\Finance\Models\JournalEntry;
use App\Finance\Models\PurchaseOrder;
use App\Finance\Models\PurchaseRequest;
use App\Finance\Models\TaxObligation;
use App\Finance\Services\AttachmentService;
use App\Finance\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class AttachmentController extends Controller
{
    private const OWNERS = [
        'capital' => CapitalEntry::class, 'bill' => Bill::class, 'expense' => Expense::class, 'invoice' => Invoice::class,
        'journal' => JournalEntry::class, 'purchase_order' => PurchaseOrder::class, 'purchase_request' => PurchaseRequest::class,
        'tax_obligation' => TaxObligation::class,
    ];

    public function store(Request $request, string $type, int $id, AttachmentService $files)
    {
        abort_unless(isset(self::OWNERS[$type]), 404);
        $request->validate(['file' => ['required', ...AttachmentService::RULE]]);
        $owner = self::OWNERS[$type]::findOrFail($id);
        $files->store($owner, $request->file('file'));

        return $this->done('Document attached.');
    }

    public function download(Attachment $attachment)
    {
        abort_unless(Storage::disk('local')->exists($attachment->path), 404, 'The file is missing from storage.');
        if ($attachment->attachable_type === 'expense' || str_contains($attachment->path, 'payroll')) {
            Audit::log('attachment.downloaded', $attachment, 'Downloaded '.$attachment->original_name);
        }

        return Storage::disk('local')->download($attachment->path, $attachment->original_name);
    }
}
