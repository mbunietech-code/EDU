<x-fin.layout :title="$invoice->number" module="sales" :crumbs="[$invoice->number => null]">
    @php $open = in_array($invoice->status, \App\Finance\Models\Invoice::OPEN_STATUSES); @endphp
    <x-fin.page-head :title="'Invoice '.$invoice->number" :subtitle="$invoice->customer->name">
        <x-fin.badge :status="$invoice->displayStatus()" />
        @if ($invoice->status !== 'draft')
            <x-fin.btn variant="secondary" icon="download" :href="route('fin.sales.invoices.pdf', $invoice)">PDF</x-fin.btn>
        @endif
        @if (fin_can('finance.prepare'))
            @if ($invoice->status === 'draft')
                <x-fin.btn variant="secondary" icon="pencil" :href="route('fin.sales.invoices.edit', $invoice)">Edit</x-fin.btn>
                <form method="POST" action="{{ route('fin.sales.invoices.issue', $invoice) }}" data-confirm="Issue and post this invoice?">@csrf<x-fin.btn icon="send">Issue</x-fin.btn></form>
            @endif
            @if ($open)
                <form method="POST" action="{{ route('fin.sales.invoices.send', $invoice) }}">@csrf<x-fin.btn variant="secondary" icon="send">{{ $invoice->sent_at ? 'Mark sent again' : 'Mark as sent' }}</x-fin.btn></form>
                <x-fin.btn icon="banknotes" type="button" x-data x-on:click="$dispatch('open-modal', 'payment')">Record payment</x-fin.btn>
            @endif
            @if (in_array($invoice->status, ['issued', 'partially_paid', 'paid']))
                <x-fin.btn variant="secondary" icon="return" type="button" x-data x-on:click="$dispatch('open-modal', 'credit')">Credit note</x-fin.btn>
            @endif
            @if (in_array($invoice->status, ['draft', 'issued']) && (float) $invoice->amount_paid == 0 && (float) $invoice->credited == 0)
                <x-fin.btn variant="ghost" icon="ban" type="button" x-data x-on:click="$dispatch('open-modal', 'void')">Void</x-fin.btn>
            @endif
        @endif
    </x-fin.page-head>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <div class="grid grid-cols-2 gap-4 sm:grid-cols-4">
                <x-fin.kpi label="Total" :value="fin_short($invoice->total)" />
                <x-fin.kpi label="Paid" :value="fin_short($invoice->amount_paid)" tone="good" />
                <x-fin.kpi label="Credited" :value="fin_short($invoice->credited)" />
                <x-fin.kpi label="Balance" :value="fin_short($invoice->balance())" :tone="$invoice->isOverdue() ? 'bad' : 'default'" :hint="$invoice->isOverdue() ? $invoice->daysOverdue().' days overdue' : 'Due '.fin_date($invoice->due_date)" />
            </div>

            <x-fin.card flush>
                <div class="flex flex-wrap justify-between gap-4 border-b border-gray-100 p-5 text-sm">
                    <div>
                        <p class="text-xs font-medium uppercase tracking-wider text-gray-500">Bill to</p>
                        <p class="mt-1 font-semibold text-gray-900"><a class="fin-link" href="{{ route('fin.receivables.customers.show', $invoice->customer) }}">{{ $invoice->customer->name }}</a></p>
                        <p class="text-gray-500">{{ $invoice->customer->email }} {{ $invoice->customer->phone }}</p>
                        @if ($invoice->customer->tin)<p class="text-gray-500">TIN {{ $invoice->customer->tin }}</p>@endif
                    </div>
                    <dl class="grid grid-cols-2 gap-x-6 gap-y-1">
                        <dt class="text-gray-500">Issued</dt><dd>{{ fin_date($invoice->issue_date) }}</dd>
                        <dt class="text-gray-500">Due</dt><dd>{{ fin_date($invoice->due_date) }}</dd>
                        <dt class="text-gray-500">Sent</dt><dd>{{ $invoice->sent_at ? $invoice->sent_at->format('d M Y') : 'Not yet' }}</dd>
                        @if ($invoice->order_id)<dt class="text-gray-500">Main-site order</dt><dd>#{{ $invoice->order_id }}</dd>@endif
                    </dl>
                </div>
                <div class="fin-scroll">
                    <table class="fin-table">
                        <thead><tr><th>Description</th><th class="num">Qty</th><th class="num">Unit price</th><th>VAT</th><th class="num">Net</th></tr></thead>
                        <tbody>
                        @foreach ($invoice->lines as $l)
                            <tr><td class="max-w-sm truncate">{{ $l->description }}<span class="block text-xs text-gray-500">{{ $l->account?->label() }}</span></td><td class="num">{{ rtrim(rtrim(number_format($l->quantity, 2), '0'), '.') }}</td><td class="num">{{ fin_amount($l->unit_price) }}</td><td>{{ $l->taxCode?->label() ?? '—' }}</td><td class="num">{{ fin_amount($l->line_total) }}</td></tr>
                        @endforeach
                        </tbody>
                        <tfoot>
                            <tr><td colspan="4" class="text-right">Subtotal</td><td class="num">{{ fin_amount($invoice->subtotal) }}</td></tr>
                            <tr><td colspan="4" class="text-right">VAT</td><td class="num">{{ fin_amount($invoice->tax_total) }}</td></tr>
                            <tr><td colspan="4" class="text-right">Total</td><td class="num">{{ fin_money($invoice->total) }}</td></tr>
                        </tfoot>
                    </table>
                </div>
            </x-fin.card>

            <x-fin.card title="Payments" flush>
                @if ($invoice->payments->isEmpty())
                    <x-fin.empty title="No payments yet" icon="banknotes" />
                @else
                    <div class="fin-scroll">
                        <table class="fin-table">
                            <thead><tr><th>Receipt</th><th>Date</th><th>Into</th><th>Method</th><th>Reference</th><th class="num">Amount</th></tr></thead>
                            <tbody>
                            @foreach ($invoice->payments as $p)
                                <tr><td>{{ $p->number }}</td><td>{{ fin_date($p->received_on) }}</td><td>{{ $p->moneyAccount?->name }}</td><td>{{ $p->method ?? '—' }}</td><td>{{ $p->reference ?? '—' }}</td><td class="num">{{ fin_amount($p->amount) }}</td></tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-fin.card>

            @if ($invoice->creditNotes->isNotEmpty())
                <x-fin.card title="Credit notes" flush>
                    <div class="fin-scroll">
                        <table class="fin-table">
                            <thead><tr><th>Number</th><th>Date</th><th>Reason</th><th>Status</th><th class="num">Total</th></tr></thead>
                            <tbody>
                            @foreach ($invoice->creditNotes as $c)
                                <tr><td>{{ $c->number }}</td><td>{{ fin_date($c->issue_date) }}</td><td class="max-w-xs truncate">{{ $c->reason }}</td><td>@if ($p = $c->pendingApproval())<a href="{{ route('fin.approvals.show', $p) }}"><x-fin.badge :status="$c->status" /></a>@else<x-fin.badge :status="$c->status" />@endif</td><td class="num">{{ fin_amount($c->total()) }}</td></tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                </x-fin.card>
            @endif

            @if ($invoice->journal)
                <x-fin.card title="Ledger posting" :subtitle="$invoice->journal->number" flush>
                    @include('finance.partials.journal-lines', ['lines' => $invoice->journal->lines])
                </x-fin.card>
            @endif
        </div>

        <div class="space-y-6">
            <x-fin.card title="Instalment plan" flush>
                @if ($invoice->installments->isEmpty())
                    <p class="px-5 py-4 text-sm text-gray-500">No instalment plan.</p>
                @else
                    <ul class="divide-y divide-gray-100 text-sm">
                        @foreach ($invoice->installments as $i)
                            <li class="flex items-center justify-between px-5 py-2.5"><span>#{{ $i->sequence }} · {{ fin_date($i->due_date) }}</span><span class="flex items-center gap-2 tabular-nums">{{ fin_amount($i->amount) }} <x-fin.badge :status="$i->status === 'open' && $i->due_date->lt(today()) ? 'overdue' : $i->status" /></span></li>
                        @endforeach
                    </ul>
                @endif
                @if ($open && fin_can('finance.prepare'))
                    <form method="POST" action="{{ route('fin.receivables.installments', $invoice) }}" class="grid grid-cols-2 gap-2 border-t border-gray-100 p-5">
                        @csrf
                        <x-fin.field label="Instalments" name="count" type="number" step="1" min="2" max="24" value="3" required />
                        <x-fin.field label="Every" name="every" :options="['month' => 'Month', 'week' => 'Week']" />
                        <x-fin.field label="First due" name="first_due" type="date" required :value="today()->addMonth()->toDateString()" class="col-span-2" />
                        <x-fin.btn variant="secondary" class="col-span-2">{{ $invoice->installments->isEmpty() ? 'Create plan' : 'Replace unpaid instalments' }}</x-fin.btn>
                    </form>
                @endif
            </x-fin.card>

            <x-fin.card title="Reminders" subtitle="Logged only. No email or SMS is sent from the local build." flush>
                @forelse ($invoice->reminders as $r)
                    <div class="border-b border-gray-100 px-5 py-3 text-sm last:border-0">
                        <p class="text-xs text-gray-500">{{ $r->created_at->format('d M Y H:i') }} · {{ strtoupper($r->channel) }} · <x-fin.badge :status="$r->status" /></p>
                        <p class="mt-1 text-gray-700">{{ $r->message }}</p>
                    </div>
                @empty
                    <p class="px-5 py-4 text-sm text-gray-500">No reminders yet.</p>
                @endforelse
                @if ($open && fin_can('finance.prepare'))
                    <form method="POST" action="{{ route('fin.receivables.reminders', $invoice) }}" class="flex gap-2 border-t border-gray-100 p-5">
                        @csrf
                        <select name="channel" class="rounded-lg border-gray-300 text-sm" aria-label="Channel"><option value="email">Email</option><option value="sms">SMS</option><option value="phone">Phone call</option><option value="letter">Letter</option></select>
                        <x-fin.btn variant="secondary" icon="bell">Log reminder</x-fin.btn>
                    </form>
                @endif
            </x-fin.card>
            <x-fin.attachments :owner="$invoice" />
            @if ($invoice->notes)<x-fin.card title="Notes"><p class="whitespace-pre-line text-sm text-gray-700">{{ $invoice->notes }}</p></x-fin.card>@endif
        </div>
    </div>

    @if (fin_can('finance.prepare'))
        <x-fin.modal name="payment" title="Record payment on {{ $invoice->number }}" :show="$errors->has('amount') && ! $errors->has('reason')">
            @if (! $moneyOptions)
                <p class="text-sm text-gray-600">Create a money account first.</p>
            @else
                <form method="POST" action="{{ route('fin.sales.invoices.payments', $invoice) }}" class="space-y-4">
                    @csrf
                    <div class="grid grid-cols-2 gap-3">
                        <x-fin.field label="Amount" name="amount" type="number" required min="1" :value="$invoice->balance()" />
                        <x-fin.field label="Received on" name="received_on" type="date" required :value="today()->toDateString()" />
                    </div>
                    <x-fin.field label="Into account" name="money_account_id" required :options="$moneyOptions" blank="Choose…" />
                    <div class="grid grid-cols-2 gap-3">
                        <x-fin.field label="Method" name="method" :options="['bank' => 'Bank transfer', 'mobile_money' => 'Mobile money', 'cash' => 'Cash', 'card' => 'Card', 'other' => 'Other']" />
                        <x-fin.field label="Reference" name="reference" />
                    </div>
                    @if ($invoice->installments->where('status', 'open')->isNotEmpty())
                        <x-fin.field label="Apply to instalment" name="installment_id" :options="$invoice->installments->where('status', 'open')->mapWithKeys(fn ($i) => [$i->id => '#'.$i->sequence.' due '.$i->due_date->format('d M Y')])->all()" blank="Oldest first" />
                    @endif
                    <div class="flex justify-end"><x-fin.btn>Record and post</x-fin.btn></div>
                </form>
            @endif
        </x-fin.modal>
        <x-fin.modal name="credit" title="Credit note on {{ $invoice->number }}" :show="$errors->has('reason')">
            <form method="POST" action="{{ route('fin.sales.invoices.credit', $invoice) }}" class="space-y-4">
                @csrf
                <x-fin.field label="Amount before VAT" name="amount" type="number" required min="1" hint="VAT is credited in the same proportion as the invoice." />
                <x-fin.field label="Date" name="issue_date" type="date" required :value="today()->toDateString()" />
                <x-fin.field label="Reason" name="reason" type="textarea" required />
                <div class="flex justify-end"><x-fin.btn>Send for approval</x-fin.btn></div>
            </form>
        </x-fin.modal>
        <x-fin.modal name="void" title="Void {{ $invoice->number }}">
            <form method="POST" action="{{ route('fin.sales.invoices.void', $invoice) }}" class="space-y-4">
                @csrf
                <x-fin.field label="Reason" name="reason" type="textarea" required />
                <div class="flex justify-end"><x-fin.btn variant="danger" data-confirm="Void this invoice?">Void invoice</x-fin.btn></div>
            </form>
        </x-fin.modal>
    @endif
</x-fin.layout>
