<x-layouts.admin title="New bulk email" header="Bulk Email">

    @php
        $f = array_merge(['purchase' => 'any', 'window' => 'none', 'days' => 90, 'subscription' => '', 'min_spent' => '', 'country' => '', 'product_ids' => []], old() ? old() : []);
        $verified = old() ? (bool) old('verified_only') : true;
    @endphp

    <div class="mbui-page-header">
        <div>
            <a href="{{ route('admin.bulk-emails.index') }}" class="mbui-anchor text-sm">&larr; Bulk Email</a>
            <h1 class="mbui-title mt-2">New bulk email</h1>
        </div>
    </div>

    <form method="POST" action="{{ route('admin.bulk-emails.store') }}" class="mt-6 grid gap-6 lg:grid-cols-2">
        @csrf

        <section class="mbui-card space-y-4 p-5 sm:p-6">
            <h2 class="text-sm font-semibold text-gray-900">1. Who gets it</h2>
            <p class="text-xs text-gray-500">Staff, guests, suspended accounts and people who unsubscribed are never included.</p>

            <div>
                <label for="purchase" class="mbui-label">Customers</label>
                <select id="purchase" name="purchase" class="mbui-input mt-1">
                    @foreach (\App\Services\BulkEmailAudience::PURCHASE as $k => $l)
                        <option value="{{ $k }}" @selected($f['purchase'] === $k)>{{ $l }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="product_ids" class="mbui-label">Bought these products <span class="font-normal text-gray-400">(hold Ctrl to choose several, empty = any)</span></label>
                <select id="product_ids" name="product_ids[]" multiple size="6" class="mbui-input mt-1">
                    @foreach ($products as $p)
                        <option value="{{ $p->id }}" @selected(in_array($p->id, array_map('intval', (array) $f['product_ids']), true))>{{ $p->name }}</option>
                    @endforeach
                </select>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label for="window" class="mbui-label">When</label>
                    <select id="window" name="window" class="mbui-input mt-1">
                        @foreach (\App\Services\BulkEmailAudience::WINDOWS as $k => $l)
                            <option value="{{ $k }}" @selected($f['window'] === $k)>{{ $l }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="days" class="mbui-label">Days</label>
                    <select id="days" name="days" class="mbui-input mt-1">
                        @foreach (\App\Services\BulkEmailAudience::DAYS as $d)
                            <option value="{{ $d }}" @selected((int) $f['days'] === $d)>{{ $d }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label for="subscription" class="mbui-label">Subscription</label>
                    <select id="subscription" name="subscription" class="mbui-input mt-1">
                        @foreach (\App\Services\BulkEmailAudience::SUBSCRIPTIONS as $k => $l)
                            <option value="{{ $k }}" @selected($f['subscription'] === $k)>{{ $l }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="min_spent" class="mbui-label">Spent at least (TZS)</label>
                    <input id="min_spent" type="number" name="min_spent" min="0" step="any" value="{{ $f['min_spent'] }}" class="mbui-input mt-1">
                </div>
            </div>

            <div>
                <label for="country" class="mbui-label">Country</label>
                <select id="country" name="country" class="mbui-input mt-1">
                    <option value="">Any</option>
                    @foreach ($countries as $c)
                        <option value="{{ $c }}" @selected($f['country'] === $c)>{{ $c }}</option>
                    @endforeach
                </select>
            </div>

            <label class="flex items-center gap-2 text-sm text-gray-700">
                <input type="checkbox" name="verified_only" value="1" @checked($verified) class="rounded border-gray-300">
                Only addresses the person has verified
            </label>
            @error('product_ids.*')<p class="text-xs font-medium text-red-600">{{ $message }}</p>@enderror

            <x-mbui.button type="submit" variant="secondary" formaction="{{ route('admin.bulk-emails.preview') }}">Check who this reaches</x-mbui.button>

            @if ($count !== null)
                <div class="rounded-lg border border-gray-200 bg-gray-100 p-4 text-sm">
                    <p class="font-semibold text-gray-900">{{ number_format($count) }} {{ \Illuminate\Support\Str::plural('person', $count) }}@if ($count > $limit) <span class="font-normal text-red-700">(only the first {{ number_format($limit) }} will get it)</span>@endif</p>
                    @if ($count > 0)
                        <p class="mt-1 text-xs text-gray-500">About {{ max(1, (int) ceil(min($count, $limit) / max(1, $perMinute))) }} minutes to send all of them.</p>
                        <ul class="mt-2 space-y-0.5 text-xs text-gray-600">
                            @foreach ($sample as $u)<li>{{ $u->name }} · {{ $u->email }}</li>@endforeach
                            @if ($count > $sample->count())<li class="text-gray-400">and {{ number_format($count - $sample->count()) }} more</li>@endif
                        </ul>
                    @endif
                </div>
            @endif
        </section>

        <section class="mbui-card space-y-4 p-5 sm:p-6">
            <h2 class="text-sm font-semibold text-gray-900">2. What it says</h2>
            <div>
                <label for="subject" class="mbui-label">Subject</label>
                <input id="subject" name="subject" maxlength="150" required value="{{ old('subject') }}" class="mbui-input mt-1">
                @error('subject')<p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="body" class="mbui-label">Message <span class="font-normal text-gray-400">(plain text; {name} becomes their first name)</span></label>
                <textarea id="body" name="body" rows="12" maxlength="10000" required class="mbui-input mt-1">{{ old('body') }}</textarea>
                @error('body')<p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>@enderror
            </div>
            <p class="text-xs text-gray-500">Every email ends with a link to stop receiving them. Web addresses become clickable.</p>
            <div class="flex flex-wrap gap-3">
                <x-mbui.button type="submit" variant="secondary" formaction="{{ route('admin.bulk-emails.test') }}">Send a test to me</x-mbui.button>
                <x-mbui.button type="submit" data-confirm="Start sending to everyone who matches? You can stop it at any time, but emails already sent cannot be taken back.">Send to everyone matching</x-mbui.button>
            </div>
        </section>
    </form>

</x-layouts.admin>
