<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Refund;
use App\Models\Subscription;
use App\Services\RefundService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RefundController extends Controller
{
    public function store(Request $request, Subscription $subscription, RefundService $refunds): RedirectResponse
    {
        abort_unless(Refund::ready(), 404);

        $data = $request->validate([
            'requested_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'method' => ['required', Rule::in(Refund::METHODS)],
            'reference' => ['required', 'string', 'max:100'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $refund = $refunds->refund($subscription, $data, $request->user());

        return redirect()->route('admin.subscriptions.show', $subscription)
            ->with('success', 'Refund of TZS '.number_format((float) $refund->amount).' recorded and the customer told by email.');
    }
}
