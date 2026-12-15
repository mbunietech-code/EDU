<x-layouts.admin :title="$campaign->subject" header="Bulk Email">

    <div class="mbui-page-header">
        <div class="min-w-0">
            <a href="{{ route('admin.bulk-emails.index') }}" class="mbui-anchor text-sm">&larr; Bulk Email</a>
            <h1 class="mbui-title mt-2 [overflow-wrap:anywhere]">{{ $campaign->subject }}</h1>
            <p class="mt-1 text-sm text-gray-500">{{ $campaign->audience }}</p>
            <p class="mt-1 text-xs text-gray-500">{{ $campaign->creator?->name ?? 'Someone' }} · {{ $campaign->created_at->format('d M Y, H:i') }}</p>
        </div>
        <div class="flex gap-2">
            @if ($campaign->status === 'paused')
                <form method="POST" action="{{ route('admin.bulk-emails.resume', $campaign) }}">@csrf<x-mbui.button type="submit">Continue sending</x-mbui.button></form>
            @endif
            @if (in_array($campaign->status, ['sending', 'paused'], true))
                <form method="POST" action="{{ route('admin.bulk-emails.cancel', $campaign) }}" data-confirm="Stop this campaign? Emails already sent stay sent.">@csrf<x-mbui.button type="submit" variant="danger">Stop</x-mbui.button></form>
            @endif
        </div>
    </div>

    @if ($campaign->status === 'paused')
        <x-mbui.alert type="warning" class="mt-4">Paused. {{ $campaign->paused_reason }} Check Settings &rarr; Email, then continue.</x-mbui.alert>
    @endif

    <div class="mt-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
        @foreach (['total' => 'Everyone', 'sent' => 'Sent', 'pending' => 'Waiting', 'failed' => 'Failed', 'skipped' => 'Skipped'] as $k => $label)
            <div class="mbui-card p-4"><p class="mbui-section-label">{{ $label }}</p><p class="mt-1 text-2xl font-bold text-gray-900">{{ number_format($counts[$k]) }}</p></div>
        @endforeach
    </div>
    @if ($campaign->status === 'sending')
        <p class="mt-2 text-xs text-gray-500">Sending {{ $perMinute }} a minute; about {{ max(1, (int) ceil($counts['pending'] / max(1, $perMinute))) }} minutes left. This page does not refresh by itself.</p>
    @endif

    <section class="mbui-card mt-5 p-5">
        <h2 class="text-sm font-semibold text-gray-900">Message</h2>
        <p class="mt-2 whitespace-pre-line text-sm text-gray-700 [overflow-wrap:anywhere]">{{ $campaign->body }}</p>
    </section>

    <div class="mbui-card mt-5 overflow-x-auto">
        <form method="GET" class="flex items-center gap-2 border-b border-gray-100 p-3">
            <label for="status" class="text-sm text-gray-600">Show</label>
            <select id="status" name="status" class="mbui-input !w-40" onchange="this.form.submit()">
                <option value="">All</option>
                @foreach (['pending' => 'Waiting', 'sent' => 'Sent', 'failed' => 'Failed', 'skipped' => 'Skipped'] as $k => $l)
                    <option value="{{ $k }}" @selected($status === $k)>{{ $l }}</option>
                @endforeach
            </select>
        </form>
        <table class="min-w-full text-sm">
            <thead class="border-b border-gray-200 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                <tr><th class="px-4 py-3">Person</th><th class="px-4 py-3">Status</th><th class="px-4 py-3">Sent</th><th class="px-4 py-3">Note</th></tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @foreach ($recipients as $r)
                    <tr>
                        <td class="px-4 py-2"><span class="font-medium text-gray-900">{{ $r->name }}</span><span class="block text-xs text-gray-500">{{ $r->email }}</span></td>
                        <td class="px-4 py-2">{{ ['pending' => 'Waiting', 'sent' => 'Sent', 'failed' => 'Failed', 'skipped' => 'Skipped'][$r->status] ?? $r->status }}</td>
                        <td class="whitespace-nowrap px-4 py-2 text-gray-600">{{ $r->sent_at?->format('d M, H:i') ?? '—' }}</td>
                        <td class="px-4 py-2 text-xs text-gray-500 [overflow-wrap:anywhere]">{{ $r->error }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $recipients->links() }}</div>

</x-layouts.admin>
