<x-fin.layout :title="$budget->name" module="budgets" :crumbs="['Budgets' => route('fin.budgets.index', ['tab' => 'budgets']), $budget->name => null]">
    <x-fin.page-head :title="$budget->name" :subtitle="'FY '.$budget->fiscal_year.' · '.($budget->department?->name ?? 'Company-wide').' · version '.$budget->version">
        <x-fin.badge :status="$budget->status" />
        @if (fin_can('finance.prepare'))
            @if (in_array($budget->status, ['draft', 'returned']))
                <x-fin.btn variant="secondary" icon="pencil" :href="route('fin.budgets.edit', $budget)">Edit</x-fin.btn>
                <form method="POST" action="{{ route('fin.budgets.submit', $budget) }}">@csrf<x-fin.btn icon="send">Send for approval</x-fin.btn></form>
            @endif
            @if ($budget->status === 'approved')
                <x-fin.btn variant="secondary" icon="pencil" type="button" x-data x-on:click="$dispatch('open-modal', 'revision')">Request revision</x-fin.btn>
            @endif
        @endif
    </x-fin.page-head>
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <x-fin.card :title="'Budget lines · '.fin_money($budget->total)" flush>
                <div class="fin-scroll">
                    <table class="fin-table">
                        <thead><tr><th>Account</th>@foreach ($months as $m)<th class="num">{{ $m }}</th>@endforeach<th class="num">Annual</th></tr></thead>
                        <tbody>
                        @foreach ($budget->lines as $l)
                            <tr><td>{{ $l->account?->label() }}</td>@foreach ($l->months as $v)<td class="num text-xs">{{ fin_short($v) }}</td>@endforeach<td class="num font-medium">{{ fin_amount($l->annual_amount) }}</td></tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </x-fin.card>
            @if ($variance)
                <x-fin.card title="Actual vs budget" :subtitle="'To fiscal month '.$variance['month']" flush>
                    <div class="fin-scroll">
                        <table class="fin-table">
                            <thead><tr><th>Account</th><th class="num">Budget to date</th><th class="num">Actual</th><th class="num">Variance</th></tr></thead>
                            <tbody>@foreach ($variance['rows'] as $r)<tr><td>{{ $r['account']->label() }}</td><td class="num">{{ fin_amount($r['ytd_budget']) }}</td><td class="num">{{ fin_amount($r['actual']) }}</td><td class="num {{ $r['account']->type === 'expense' && $r['variance'] < 0 ? 'text-red-700' : '' }}">{{ fin_amount($r['variance']) }}</td></tr>@endforeach</tbody>
                        </table>
                    </div>
                </x-fin.card>
            @endif
            <x-fin.card title="Revisions" flush>
                @if ($budget->revisions->isEmpty())
                    <x-fin.empty title="No revisions" icon="pencil" />
                @else
                    <ul class="divide-y divide-gray-100 text-sm">
                        @foreach ($budget->revisions as $r)
                            <li class="flex items-center justify-between gap-3 px-5 py-3">
                                <span class="min-w-0"><span class="font-medium">{{ $r->account?->name }}</span> · {{ $r->month ? 'month '.$r->month : 'rest of year' }}<span class="block truncate text-xs text-gray-500">{{ $r->reason }} · {{ $r->requester?->name }}</span></span>
                                <span class="flex shrink-0 items-center gap-2"><span class="tabular-nums {{ $r->change_amount < 0 ? 'text-red-700' : 'text-emerald-700' }}">{{ $r->change_amount > 0 ? '+' : '' }}{{ fin_amount($r->change_amount) }}</span>@if ($p = $r->pendingApproval())<a href="{{ route('fin.approvals.show', $p) }}"><x-fin.badge :status="$r->status" /></a>@else<x-fin.badge :status="$r->status" />@endif</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-fin.card>
        </div>
        <div class="space-y-6">
            <x-fin.approval-panel :doc="$budget" />
            @if ($budget->notes)<x-fin.card title="Notes"><p class="whitespace-pre-line text-sm text-gray-700">{{ $budget->notes }}</p></x-fin.card>@endif
        </div>
    </div>
    <x-fin.modal name="revision" title="Request budget revision" :show="$errors->has('change_amount')">
        <form method="POST" action="{{ route('fin.budgets.revisions.store', $budget) }}" class="space-y-4">
            @csrf
            <x-fin.field label="Account" name="gl_account_id" required :options="$accounts" blank="Choose…" />
            <div class="grid grid-cols-2 gap-3">
                <x-fin.field label="Change (+ increase / - decrease)" name="change_amount" type="number" required />
                <x-fin.field label="Fiscal month" name="month" :options="collect($months)->mapWithKeys(fn ($m, $i) => [$i + 1 => $m])->all()" blank="Spread over rest of year" />
            </div>
            <x-fin.field label="Reason" name="reason" type="textarea" required />
            <div class="flex justify-end"><x-fin.btn>Send for approval</x-fin.btn></div>
        </form>
    </x-fin.modal>
</x-fin.layout>
