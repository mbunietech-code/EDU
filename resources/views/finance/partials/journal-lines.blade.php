<div class="fin-scroll">
    <table class="fin-table">
        <thead><tr><th>Account</th><th>Description</th><th class="num">Debit</th><th class="num">Credit</th></tr></thead>
        <tbody>
        @foreach ($lines as $l)
            <tr>
                <td><a class="fin-link" href="{{ route('fin.ledger.accounts.show', $l->gl_account_id) }}">{{ $l->account?->label() }}</a></td>
                <td class="max-w-xs truncate text-gray-500">{{ $l->description }}</td>
                <td class="num">{{ (float) $l->debit ? fin_amount($l->debit) : '' }}</td>
                <td class="num">{{ (float) $l->credit ? fin_amount($l->credit) : '' }}</td>
            </tr>
        @endforeach
        </tbody>
        <tfoot>
            <tr><td colspan="2">Total</td><td class="num">{{ fin_amount($lines->sum('debit')) }}</td><td class="num">{{ fin_amount($lines->sum('credit')) }}</td></tr>
        </tfoot>
    </table>
</div>
