<x-fin.layout :title="$account->label()" module="ledger" :crumbs="[$account->label() => null]">
    <x-fin.page-head :title="$account->label()" :subtitle="\App\Finance\Models\GlAccount::TYPES[$account->type].($account->system_key ? ' · posting rule: '.(\App\Finance\Support\Accounts::SYSTEM[$account->system_key] ?? $account->system_key) : '')">
        <x-fin.badge :status="$account->is_active ? 'active' : 'inactive'" />
        @if (fin_can('finance.settings.manage'))
            <x-fin.btn variant="secondary" icon="pencil" type="button" x-data x-on:click="$dispatch('open-modal', 'acc-edit')">Edit</x-fin.btn>
        @endif
        @if (fin_can('finance.reports.export'))
            <x-fin.btn variant="secondary" icon="download" :href="route('fin.reports.export', ['general-ledger', 'csv', 'account' => $account->id, 'from' => $from, 'to' => $to])">CSV</x-fin.btn>
        @endif
    </x-fin.page-head>
    @php $sign = $account->isDebitNormal() ? 1 : -1; @endphp
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <x-fin.kpi label="Opening" :value="fin_money($sign * $gl['opening'])" :hint="'Before '.fin_date($from)" />
        <x-fin.kpi label="Movement" :value="fin_money($sign * ($gl['closing'] - $gl['opening']))" :hint="$gl['rows']->count().' line(s)'" />
        <x-fin.kpi label="Closing" :value="fin_money($sign * $gl['closing'])" :hint="'At '.fin_date($to)" />
    </div>
    <x-fin.card class="mt-6" flush>
        <form method="GET" class="fin-filter border-b border-gray-100 p-4">
            <input type="date" name="from" value="{{ $from }}" class="rounded-lg border-gray-300 text-sm" aria-label="From">
            <input type="date" name="to" value="{{ $to }}" class="rounded-lg border-gray-300 text-sm" aria-label="To">
            <x-fin.btn variant="secondary" icon="filter">Apply</x-fin.btn>
        </form>
        @if ($gl['rows']->isEmpty())
            <x-fin.empty title="No lines in this period" icon="book" />
        @else
            <div class="fin-scroll">
                <table class="fin-table">
                    <thead><tr><th>Date</th><th>Entry</th><th>Description</th><th class="num">Debit</th><th class="num">Credit</th><th class="num">Balance</th></tr></thead>
                    <tbody>
                    <tr class="bg-gray-50"><td colspan="5" class="text-xs font-medium text-gray-500">Opening balance</td><td class="num">{{ fin_amount($sign * $gl['opening']) }}</td></tr>
                    @foreach ($gl['rows'] as $r)
                        <tr>
                            <td>{{ fin_date($r['line']->entry->entry_date) }}</td>
                            <td><a class="fin-link" href="{{ route('fin.ledger.journals.show', $r['line']->entry) }}">{{ $r['line']->entry->number }}</a></td>
                            <td class="max-w-md truncate">{{ $r['line']->description ?: $r['line']->entry->memo }}</td>
                            <td class="num">{{ (float) $r['line']->debit ? fin_amount($r['line']->debit) : '' }}</td>
                            <td class="num">{{ (float) $r['line']->credit ? fin_amount($r['line']->credit) : '' }}</td>
                            <td class="num font-medium">{{ fin_amount($sign * $r['balance']) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-fin.card>
    @if (fin_can('finance.settings.manage'))
        <x-fin.modal name="acc-edit" title="Edit account {{ $account->code }}">
            <form method="POST" action="{{ route('fin.ledger.accounts.update', $account) }}" class="space-y-4">
                @csrf @method('PUT')
                <x-fin.field label="Name" name="name" required :value="$account->name" />
                <x-fin.field label="Parent" name="parent_id" :options="$parents" blank="None" :value="$account->parent_id" />
                <x-fin.field label="Description" name="description" type="textarea" :value="$account->description" />
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" @checked($account->is_active) class="rounded border-gray-300 text-indigo-600"> Active</label>
                <p class="text-xs text-gray-500">Codes and types are fixed once created so history stays consistent.</p>
                <div class="flex justify-end"><x-fin.btn>Save</x-fin.btn></div>
            </form>
        </x-fin.modal>
    @endif
</x-fin.layout>
