{{-- The customer proposes their own price (or changes the proposal already waiting). --}}
@props(['rr'])

<div {{ $attributes }}>
    @if ($rr->hasCounterOffer())
        <p class="mb-3 text-sm text-gray-700">You proposed <span class="font-semibold">{{ $rr->counterLabel() }}</span>. The team will answer. You can send a different amount below.</p>
    @endif
    <form method="POST" action="{{ route('user.research-requests.quote.counter', $rr) }}">
        @csrf
        <label for="counter_amount" class="mbui-label">Your price ({{ $rr->quote_currency ?: $rr->currency }})</label>
        <input id="counter_amount" type="number" name="counter_amount" min="1" step="any" required value="{{ old('counter_amount') }}" class="mbui-input mt-1">
        @error('counter_amount')<p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>@enderror
        <label for="counter_reason" class="mbui-label mt-3">Reason <span class="font-normal text-gray-400">(optional)</span></label>
        <textarea id="counter_reason" name="reason" rows="2" maxlength="1000" class="mbui-input mt-1">{{ old('reason') }}</textarea>
        <div class="mt-2 flex justify-end"><x-mbui.button type="submit">Send my price</x-mbui.button></div>
    </form>
</div>
