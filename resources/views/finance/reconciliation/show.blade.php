<x-fin.layout title="Reconciliation" module="reconciliation" :crumbs="[$statement->moneyAccount->name.' · '.fin_date($statement->period_end) => null]">
    @php $isOpen = $statement->status === 'open'; @endphp
    <x-fin.page-head :title="$statement->moneyAccount->name" :subtitle="'Statement '.fin_date($statement->period_start).' – '.fin_date($statement->period_end)">
        <x-fin.badge :status="$statement->status" />
        @if ($isOpen)
            <form method="POST" action="{{ route('fin.reconciliation.auto', $statement) }}">@csrf<x-fin.btn variant="secondary" icon="refresh">Auto-match</x-fin.btn></form>
            <x-fin.btn :variant="$summary['can_close'] ? 'success' : 'secondary'" icon="lock" type="button" x-data x-on:click="$dispatch('open-modal', 'close-rec')">Close reconciliation</x-fin.btn>
        @endif
    </x-fin.page-head>

    <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
        <x-fin.kpi label="Statement closing" :value="fin_short($summary['statement_closing'])" />
        <x-fin.kpi label="Ledger closing" :value="fin_short($summary['ledger_closing'])" :hint="'At '.fin_date($statement->period_end)" />
        <x-fin.kpi label="Difference" :value="fin_short($summary['difference'])" :tone="abs($summary['difference']) < 0.01 ? 'good' : 'bad'" />
        <x-fin.kpi label="Lines" :value="$summary['matched'].' matched'" :hint="$summary['unmatched'].' unmatched · '.$summary['investigating'].' investigating · '.$summary['excluded'].' excluded'" :tone="$summary['open_lines'] ? 'warn' : 'good'" />
    </div>

    <div class="mt-6 grid grid-cols-1 gap-6 xl:grid-cols-3">
        <x-fin.card title="Statement lines" class="xl:col-span-2" flush>
            <x-slot:actions>
                @foreach (['open' => 'To do', 'matched' => 'Matched', 'excluded' => 'Excluded', 'all' => 'All'] as $k => $v)
                    <a href="{{ request()->fullUrlWithQuery(['show' => $k]) }}" class="rounded-md px-2 py-1 text-xs font-medium {{ $filter === $k ? 'bg-indigo-50 text-indigo-700' : 'text-gray-500 hover:bg-gray-100' }}">{{ $v }}</a>
                @endforeach
            </x-slot:actions>
            @if ($lines->isEmpty())
                <x-fin.empty title="Nothing in this view" icon="check" />
            @else
                <div class="divide-y divide-gray-100">
                    @foreach ($lines as $l)
                        <div class="px-5 py-3" x-data="{ open: false }">
                            <div class="flex flex-wrap items-center gap-3">
                                <span class="w-24 shrink-0 text-sm text-gray-600">{{ fin_date($l->txn_date) }}</span>
                                <span class="min-w-0 flex-1 truncate text-sm text-gray-900">{{ $l->description }}<span class="block text-xs text-gray-500">{{ $l->reference }}</span></span>
                                <span class="w-32 text-right text-sm font-semibold tabular-nums {{ $l->amount < 0 ? 'text-red-700' : 'text-emerald-700' }}">{{ $l->amount > 0 ? '+' : '' }}{{ fin_amount($l->amount) }}</span>
                                <x-fin.badge :status="$l->status" />
                                @if ($isOpen && $l->status !== 'matched')
                                    <button type="button" @click="open = !open" class="fin-link text-xs">Resolve</button>
                                @endif
                            </div>
                            @if ($l->status === 'matched' && $l->journalLine)
                                <p class="mt-1 pl-24 text-xs text-gray-500">Matched to <a class="fin-link" href="{{ route('fin.ledger.journals.show', $l->journalLine->entry) }}">{{ $l->journalLine->entry->number }}</a> · {{ $l->journalLine->entry->memo }}</p>
                            @endif
                            @if ($l->note)<p class="mt-1 pl-24 text-xs text-gray-500">Note: {{ $l->note }}</p>@endif
                            @if ($isOpen && $l->status !== 'matched')
                                <div x-show="open" x-cloak class="mt-3 grid grid-cols-1 gap-3 rounded-lg bg-gray-50 p-3 md:grid-cols-3">
                                    @php $same = $candidates->filter(fn ($c) => abs(($l->amount >= 0 ? (float) $c->debit : -(float) $c->credit) - (float) $l->amount) < 0.01); @endphp
                                    <form method="POST" action="{{ route('fin.reconciliation.lines.match', $l) }}" class="space-y-2">
                                        @csrf
                                        <label class="block text-xs font-medium text-gray-600">Match to a ledger line</label>
                                        <select name="journal_line_id" required class="w-full rounded-lg border-gray-300 text-xs">
                                            <option value="">{{ $same->count() ? 'Same amount ('.$same->count().')' : 'No unmatched ledger line with this amount' }}</option>
                                            @foreach ($same as $c)<option value="{{ $c->id }}">{{ fin_date($c->entry_date) }} · {{ $c->number }} · {{ \Illuminate\Support\Str::limit($c->memo, 40) }}</option>@endforeach
                                        </select>
                                        <x-fin.btn size="sm" variant="secondary" :disabled="$same->isEmpty()">Match</x-fin.btn>
                                    </form>
                                    @if (fin_can('finance.post'))
                                        <form method="POST" action="{{ route('fin.reconciliation.lines.adjust', $l) }}" class="space-y-2">
                                            @csrf
                                            <label class="block text-xs font-medium text-gray-600">Bank charge / interest: post it</label>
                                            <select name="counter_account_id" required class="w-full rounded-lg border-gray-300 text-xs">
                                                @foreach ($counterAccounts as $id => $n)<option value="{{ $id }}" @selected(str_contains($n, $l->amount < 0 ? 'Bank and mobile' : 'Other income'))>{{ $n }}</option>@endforeach
                                            </select>
                                            <x-fin.btn size="sm" variant="secondary">Post and match</x-fin.btn>
                                        </form>
                                    @endif
                                    <form method="POST" action="{{ route('fin.reconciliation.lines.status', $l) }}" class="space-y-2">
                                        @csrf
                                        <label class="block text-xs font-medium text-gray-600">Investigate or exclude</label>
                                        <input name="note" placeholder="Note (required to exclude)" class="w-full rounded-lg border-gray-300 text-xs">
                                        <div class="flex gap-2">
                                            <x-fin.btn size="sm" variant="secondary" name="status" value="investigating">Investigate</x-fin.btn>
                                            <x-fin.btn size="sm" variant="ghost" name="status" value="excluded">Exclude</x-fin.btn>
                                        </div>
                                    </form>
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif
        </x-fin.card>

        <x-fin.card title="Ledger lines not on the statement" subtitle="Posted in the period but not yet matched (timing differences or errors)" flush>
            @if ($candidates->isEmpty())
                <x-fin.empty title="All ledger lines matched" icon="check" />
            @else
                <ul class="divide-y divide-gray-100 text-sm">
                    @foreach ($candidates as $c)
                        <li class="flex items-center justify-between gap-2 px-5 py-2.5">
                            <span class="min-w-0"><a class="fin-link" href="{{ route('fin.ledger.journals.show', $c->journal_entry_id) }}">{{ $c->number }}</a><span class="block truncate text-xs text-gray-500">{{ fin_date($c->entry_date) }} · {{ $c->memo }}</span></span>
                            <span class="shrink-0 tabular-nums {{ (float) $c->credit > 0 ? 'text-red-700' : 'text-emerald-700' }}">{{ (float) $c->credit > 0 ? '-'.fin_amount($c->credit) : '+'.fin_amount($c->debit) }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-fin.card>
    </div>

    @if ($statement->status === 'closed')
        <x-fin.card title="Closed" class="mt-6"><p class="text-sm text-gray-700">Closed by {{ $statement->closer?->name }} on {{ $statement->closed_at?->format('d M Y H:i') }}. {{ $statement->close_note }}</p></x-fin.card>
    @endif

    <x-fin.modal name="close-rec" title="Close reconciliation">
        @if ($summary['can_close'])
            <form method="POST" action="{{ route('fin.reconciliation.close', $statement) }}" class="space-y-4">
                @csrf
                <p class="text-sm text-gray-600">Every line is resolved and the statement agrees with the ledger.</p>
                <x-fin.field label="Note" name="note" type="textarea" />
                <div class="flex justify-end"><x-fin.btn variant="success">Close</x-fin.btn></div>
            </form>
        @else
            <p class="text-sm text-gray-700">Not ready to close:</p>
            <ul class="mt-2 list-disc pl-5 text-sm text-gray-600">
                @if ($summary['open_lines'])<li>{{ $summary['open_lines'] }} statement line(s) still unmatched or under investigation.</li>@endif
                @if (abs($summary['difference']) >= 0.01)<li>Statement and ledger differ by {{ fin_money($summary['difference']) }}.</li>@endif
            </ul>
        @endif
    </x-fin.modal>
</x-fin.layout>
