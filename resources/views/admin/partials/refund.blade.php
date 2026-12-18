{{-- Refund the unused days. Admins with refunds.manage only; the route checks it too. --}}
@can('refunds.manage')
    @if (\App\Models\Refund::ready())
        @php
            $done = \App\Models\Refund::with('refundedBy:id,name')->where('subscription_id', $subscription->id)->latest('id')->get();
            $asked = request()->query('refund_date');
            $asked = is_string($asked) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $asked) && strtotime($asked) && $asked <= now()->toDateString() ? $asked : now()->toDateString();
            $quote = app(\App\Services\RefundService::class)->quote($subscription, $asked);
        @endphp
        <x-mbui.card>
            <h2 class="mbui-section-label">Refund</h2>

            @foreach ($done as $r)
                <p class="mt-3 rounded-lg border border-gray-200 bg-gray-100 px-3 py-2 text-sm text-gray-900">
                    Refunded <strong>TZS {{ number_format((float) $r->amount) }}</strong> of {{ number_format((float) $r->amount_paid) }} ({{ $r->used_days }} of {{ $r->total_days }} days used) by {{ $r->method }}, ref {{ $r->reference }}.
                    <span class="block text-xs text-gray-500">{{ $r->refundedBy?->name }} · {{ $r->created_at->format('d M Y, H:i') }} · {{ $r->reason }}</span>
                </p>
            @endforeach

            @error('refund')<p class="mt-3 text-sm font-medium text-red-600">{{ $message }}</p>@enderror

            <form method="GET" action="{{ route('admin.subscriptions.show', $subscription) }}" class="mt-3 flex flex-wrap items-end gap-2">
                <div>
                    <label for="refund_date" class="mbui-label">Day the customer asked</label>
                    <input id="refund_date" type="date" name="refund_date" value="{{ $asked }}" max="{{ now()->toDateString() }}" class="mbui-input mt-1">
                </div>
                <x-mbui.button type="submit" variant="secondary">Calculate</x-mbui.button>
            </form>

            @if ($quote['error'])
                <p class="mt-3 text-sm text-gray-500">{{ $quote['error'] }}</p>
            @else
                <dl class="mt-4 space-y-1 text-sm">
                    <div class="flex justify-between"><dt class="text-gray-500">Paid</dt><dd>TZS {{ number_format($quote['paid']) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-gray-500">Per day (paid / {{ $quote['total_days'] }})</dt><dd>TZS {{ number_format($quote['per_day'], 2) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-gray-500">Days used (from {{ $quote['from']->format('d M Y') }})</dt><dd>{{ $quote['used_days'] }}</dd></div>
                    <div class="flex justify-between border-t border-gray-200 pt-2 text-base font-bold text-gray-900"><dt>To refund</dt><dd>TZS {{ number_format($quote['amount']) }}</dd></div>
                </dl>

                <details class="mt-4 rounded-lg border border-gray-200" @if ($errors->hasAny(['method', 'reference', 'reason'])) open @endif>
                    <summary class="cursor-pointer select-none px-3 py-2 text-sm font-semibold text-indigo-600">I have sent the money, record it</summary>
                    <form method="POST" action="{{ route('admin.subscriptions.refund', $subscription) }}" class="space-y-3 border-t border-gray-200 p-3"
                          data-confirm="Record a refund of TZS {{ number_format($quote['amount']) }} and end this service? This cannot be undone.">
                        @csrf
                        <input type="hidden" name="requested_on" value="{{ $asked }}">
                        <div>
                            <label for="refund-method" class="mbui-label">Sent by</label>
                            <select id="refund-method" name="method" required class="mbui-input mt-1">
                                @foreach (\App\Models\Refund::METHODS as $m)<option @selected(old('method') === $m)>{{ $m }}</option>@endforeach
                            </select>
                        </div>
                        <div>
                            <label for="refund-reference" class="mbui-label">Transaction reference</label>
                            <input id="refund-reference" name="reference" maxlength="100" required value="{{ old('reference') }}" class="mbui-input mt-1">
                            @error('reference')<p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="refund-reason" class="mbui-label">Why</label>
                            <input id="refund-reason" name="reason" maxlength="500" required value="{{ old('reason') }}" class="mbui-input mt-1">
                            @error('reason')<p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>@enderror
                        </div>
                        <x-mbui.button type="submit" variant="danger">Record refund of TZS {{ number_format($quote['amount']) }}</x-mbui.button>
                    </form>
                </details>
            @endif
        </x-mbui.card>
    @endif
@endcan
