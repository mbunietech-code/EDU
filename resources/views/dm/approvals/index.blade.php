<x-dm.layout title="Approvals" module="approvals">
    <x-dm.page-head no="12" title="Approvals & workflow" subtitle="Review posts, content, campaigns and marketing spend. Every decision is logged." />
    <div class="mb-5 grid grid-cols-1 gap-3 md:grid-cols-3">
        <div class="rounded-xl border border-gray-200 bg-white p-4 text-sm"><p class="font-semibold">Publishing rule</p><p class="mt-1 text-gray-600">Officers cannot publish without DMO approval.</p></div>
        <div class="rounded-xl border border-gray-200 bg-white p-4 text-sm"><p class="font-semibold">Self-approval</p><p class="mt-1 text-gray-600">{{ $selfAllowed ? 'Allowed while one DMO runs the team; marked "self-approved" in the log.' : 'Switched off: another approver must decide.' }}</p></div>
        <div class="rounded-xl border border-gray-200 bg-white p-4 text-sm"><p class="font-semibold">Money</p><p class="mt-1 text-gray-600">Spend approval here is marketing approval only. Finance authorises payment.</p></div>
    </div>
    <x-dm.tabs :active="$tab" :tabs="['pending' => 'Pending reviews ('.$inbox->count().')', 'mine' => 'My submissions', 'history' => 'Decision history']" />
    @if ($tab === 'pending')
        <div class="space-y-4">
            @forelse ($inbox as $a)
                @php $doc = $docs[$a->id]; [$can, $why] = $checks[$a->id]; @endphp
                <x-dm.card>
                    <div class="flex flex-col gap-4 lg:flex-row">
                        <div class="min-w-0 flex-1">
                            <p class="text-xs font-semibold uppercase tracking-wider text-indigo-600">{{ $a->approvable_type }}</p>
                            <p class="text-base font-semibold">{{ $a->title }}</p>
                            <p class="text-xs text-gray-500">Sent by {{ $a->requester?->name }} · {{ $a->created_at->diffForHumans() }}</p>
                            @if ($a->approvable_type === 'post' && $doc)
                                <div class="mt-3 rounded-lg border border-gray-200 p-3"><p class="whitespace-pre-line text-sm">{{ $doc->caption }}</p><p class="mt-1 text-sm text-indigo-700">{{ $doc->hashtags }}</p>
                                    <p class="mt-2 text-xs text-gray-500">{{ collect($doc->channel_ids)->map(fn ($id) => isset($channels[$id]) ? dm_platform($channels[$id]->platform) : null)->filter()->join(', ') }}{{ $doc->scheduled_at ? ' · planned '.$doc->scheduled_at->format('d M H:i') : '' }}</p>
                                    <a href="{{ route('dm.posts.show', $doc) }}" class="fin-link mt-1 inline-block text-xs">Open post</a></div>
                            @elseif ($a->approvable_type === 'content' && $doc)
                                <div class="mt-3 rounded-lg border border-gray-200 p-3 text-sm"><p class="whitespace-pre-line">{{ \Illuminate\Support\Str::limit($doc->body, 600) }}</p><a href="{{ route('dm.studio.show', $doc) }}" class="fin-link mt-1 inline-block text-xs">Open content</a></div>
                            @elseif ($a->approvable_type === 'campaign' && $doc)
                                <p class="mt-3 text-sm">{{ $doc->objective }} · {{ dm_date($doc->starts_on) }} – {{ dm_date($doc->ends_on) }} · planned {{ dm_money($doc->budget_planned) }} <a href="{{ route('dm.campaigns.show', $doc) }}" class="fin-link text-xs">Open</a></p>
                            @elseif ($a->approvable_type === 'spend' && $doc)
                                <p class="mt-3 text-sm">{{ dm_money($doc->amount) }} · {{ $doc->description }} · {{ dm_date($doc->date) }}{{ $doc->reference ? ' · ref '.$doc->reference : '' }}</p>
                            @endif
                        </div>
                        <div class="w-full shrink-0 lg:w-80">
                            @if ($can)
                                <form method="POST" action="{{ route('dm.approvals.decide', $a) }}" class="space-y-2">@csrf
                                    <textarea name="comment" rows="2" placeholder="Reviewer note (needed for changes or reject)" class="block w-full rounded-lg border-gray-300 text-sm" aria-label="Reviewer note"></textarea>
                                    @if ($a->approvable_type === 'post' && dm_can('digital.publish'))<input name="publish_url" type="url" placeholder="Live link (approve & record published)" class="block w-full rounded-lg border-gray-300 text-xs" aria-label="Live link">@endif
                                    <div class="flex flex-wrap gap-2">
                                        <x-dm.btn size="sm" variant="success" name="action" value="approve">Approve</x-dm.btn>
                                        <x-dm.btn size="sm" variant="secondary" name="action" value="changes">Request changes</x-dm.btn>
                                        <x-dm.btn size="sm" variant="danger" name="action" value="reject" data-confirm="Reject this item?">Reject</x-dm.btn>
                                    </div>
                                    <p class="text-xs text-gray-500">{{ $why }}</p>
                                </form>
                            @else
                                <p class="rounded-lg bg-gray-50 px-3 py-2 text-sm text-gray-600">{{ $why }}</p>
                            @endif
                        </div>
                    </div>
                </x-dm.card>
            @empty
                <x-dm.card><x-dm.empty title="Nothing waiting" icon="check">Items sent for review appear here.</x-dm.empty></x-dm.card>
            @endforelse
        </div>
    @elseif ($tab === 'mine')
        <x-dm.card flush><div class="fin-scroll"><table class="fin-table"><thead><tr><th>Item</th><th>Sent</th><th>Status</th><th>Reviewer</th><th>Note</th></tr></thead><tbody>
            @forelse ($mine as $a)<tr><td>{{ $a->title }}</td><td>{{ $a->created_at->format('d M Y') }}</td><td><x-dm.badge :status="$a->status" :label="str_replace('_', ' ', $a->status)" /></td><td>{{ $a->decider?->name ?? '—' }}{{ $a->self_approved ? ' (self)' : '' }}</td><td class="max-w-xs">{{ $a->comment }}</td></tr>
            @empty<tr><td colspan="5" class="text-gray-500">You have not submitted anything yet.</td></tr>@endforelse
        </tbody></table></div></x-dm.card>
    @else
        <x-dm.card flush><div class="fin-scroll"><table class="fin-table"><thead><tr><th>Item</th><th>Type</th><th>Requested by</th><th>Decided by</th><th>When</th><th>Decision</th></tr></thead><tbody>
            @forelse ($history as $a)<tr><td>{{ $a->title }}@if ($a->comment)<p class="text-xs text-gray-500">{{ $a->comment }}</p>@endif</td><td>{{ $a->approvable_type }}</td><td>{{ $a->requester?->name }}</td><td>{{ $a->decider?->name }}{{ $a->self_approved ? ' (self)' : '' }}</td><td class="whitespace-nowrap">{{ $a->decided_at?->format('d M Y H:i') }}</td><td><x-dm.badge :status="$a->status" :label="str_replace('_', ' ', $a->status)" /></td></tr>
            @empty<tr><td colspan="6" class="text-gray-500">No decisions yet.</td></tr>@endforelse
        </tbody></table></div>
        @if ($history && $history->hasPages())<div class="border-t border-gray-100 px-5 py-3">{{ $history->links() }}</div>@endif</x-dm.card>
    @endif
</x-dm.layout>
