<?php

namespace App\Finance\Http\Controllers;

use App\Finance\Models\AuditLog;
use App\Finance\Models\CapitalEntry;
use App\Finance\Models\Currency;
use App\Finance\Models\Expense;
use App\Finance\Models\ExpenseCategory;
use App\Finance\Models\FiscalPeriod;
use App\Finance\Models\IntegrationKey;
use App\Finance\Services\LegacyImportService;
use App\Finance\Support\Audit;
use App\Finance\Support\FinanceSettings;
use App\Models\User;
use App\Services\CurrencyRateService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class SettingsController extends Controller
{
    public function index(Request $request, LegacyImportService $legacy)
    {
        $tab = $request->input('tab', 'audit');
        $canManage = fin_can('finance.settings.manage');
        if (! $canManage && $tab !== 'audit') {
            $tab = 'audit';
        }

        $logs = $tab === 'audit' ? AuditLog::query()
            ->when($request->input('q'), fn ($q, $s) => $q->where(fn ($w) => $w->where('summary', 'like', "%$s%")->orWhere('user_name', 'like', "%$s%")))
            ->when($request->input('event'), fn ($q, $e) => $q->where('event', 'like', $e.'%'))
            ->when($request->date('from'), fn ($q, $d) => $q->whereDate('created_at', '>=', $d))
            ->when($request->date('to'), fn ($q, $d) => $q->whereDate('created_at', '<=', $d))
            ->latest('id')->paginate(25)->withQueryString() : null;
        $brokenAt = $tab === 'audit' && $request->boolean('verify') ? (Audit::verifyChain() ?? 0) : null;

        $users = $tab === 'roles' ? User::where(fn ($q) => $q->where('is_admin', true)->orWhereNotNull('permissions'))
            ->when($request->input('q'), fn ($q, $s) => $q->where(fn ($w) => $w->where('name', 'like', "%$s%")->orWhere('email', 'like', "%$s%")))
            ->orderBy('name')->paginate(20)->withQueryString() : null;

        return view('finance.settings.index', [
            'tab' => $tab, 'canManage' => $canManage, 'logs' => $logs, 'brokenAt' => $brokenAt, 'users' => $users,
            'currencies' => Currency::orderByDesc('is_base')->orderBy('code')->get(),
            'rates' => $tab === 'currencies' ? app(CurrencyRateService::class)->rates() : [],
            'manualRates' => $tab === 'currencies' && app(CurrencyRateService::class)->manualRates() !== null,
            'keys' => IntegrationKey::latest('id')->get(),
            'settings' => FinanceSettings::all(),
            'legacy' => $tab === 'legacy' ? $legacy->pending() : null,
            'periods' => FiscalPeriod::where('status', 'closed')->latest('ends_on')->take(6)->get(),
            'categories' => ExpenseCategory::orderBy('name')->pluck('name', 'id')->all(),
            'moneyOptions' => $this->moneyOptions(),
            'eventGroups' => ['auth' => 'Sign-in', 'journal' => 'Journals', 'approval' => 'Approvals', 'bill' => 'Bills', 'invoice' => 'Invoices',
                'expense' => 'Expenses', 'payroll' => 'Payroll', 'control' => 'Controls', 'period' => 'Periods', 'settings' => 'Settings', 'reconciliation' => 'Reconciliation'],
        ]);
    }

    public function exportAudit(Request $request)
    {
        $rows = [['ID', 'Time', 'User', 'Event', 'Subject', 'Summary', 'IP', 'Hash']];
        AuditLog::query()->when($request->date('from'), fn ($q, $d) => $q->whereDate('created_at', '>=', $d))
            ->when($request->date('to'), fn ($q, $d) => $q->whereDate('created_at', '<=', $d))->orderBy('id')
            ->chunk(500, function ($chunk) use (&$rows) {
                foreach ($chunk as $l) {
                    $rows[] = [$l->id, $l->created_at?->format('Y-m-d H:i:s'), $l->user_name, $l->event, trim($l->subject_type.' '.$l->subject_id), $l->summary, $l->ip_address, $l->hash];
                }
            });
        Audit::log('settings.audit_exported', null, 'Audit trail exported');

        return $this->csv('finance-audit-trail-'.today()->toDateString().'.csv', $rows);
    }

    public function company(Request $request)
    {
        $data = $request->validate([
            'company_name' => ['required', 'string', 'max:150'],
            'company_tin' => ['nullable', 'string', 'max:40'],
            'company_vrn' => ['nullable', 'string', 'max:40'],
            'company_address' => ['nullable', 'string', 'max:255'],
            'accounting_basis' => ['required', 'in:accrual,cash'],
            'fiscal_year_start_month' => ['required', 'integer', 'min:1', 'max:12'],
            'escalation_days' => ['required', 'integer', 'min:1', 'max:60'],
            'invoice_terms' => ['nullable', 'string', 'max:500'],
            'statutory_due_day_paye' => ['nullable', 'string', 'max:4'],
            'statutory_due_day_sdl' => ['nullable', 'string', 'max:4'],
            'statutory_due_day_nssf' => ['nullable', 'string', 'max:4'],
            'statutory_due_day_wcf' => ['nullable', 'string', 'max:4'],
        ]);
        $before = FinanceSettings::all();
        if ((string) $before['fiscal_year_start_month'] !== (string) $data['fiscal_year_start_month'] && FiscalPeriod::exists()) {
            return back()->with('error', 'The fiscal year start cannot change once periods exist. Agree it before go-live.');
        }
        foreach ($data as $k => $v) {
            FinanceSettings::set($k, $v === null ? null : (string) $v);
        }
        Audit::log('settings.company', null, 'Company & accounting settings updated', ['before' => array_intersect_key($before, $data)]);

        return $this->done('Settings saved.');
    }

    public function userRole(Request $request, User $user)
    {
        $data = $request->validate(['role' => ['required', 'in:none,head_of_finance,accountant,executive_viewer']]);
        if ($user->isSuperAdmin()) {
            return back()->with('error', 'Super admins have every finance permission; their role is managed on the main site Team page.');
        }
        if ($user->id === $request->user()->id) {
            return back()->with('error', 'You cannot change your own finance role.');
        }
        if ($user->is_admin && $user->permissions === null) {
            return back()->with('error', 'This admin has all permissions. Give them a restricted permission list on the Team screen first.');
        }
        $keep = array_values(array_filter($user->permissionKeys(), fn ($k) => ! str_starts_with($k, 'finance.')));
        $new = $data['role'] === 'none' ? $keep : array_values(array_unique(array_merge($keep, config("finance.roles.{$data['role']}.permissions"))));
        $before = $user->financeRoleLabel();
        $user->forceFill(['permissions' => $new, 'is_admin' => $data['role'] === 'none' ? $user->is_admin : true, 'role' => $user->role ?: User::ROLE_ADMIN])->save();
        Audit::log('settings.role_changed', $user, "Finance role for {$user->name}: {$before} → ".$user->fresh()->financeRoleLabel());

        return $this->done("Finance role updated for {$user->name}.");
    }

    public function storeCurrency(Request $request)
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'size:3', 'alpha', 'unique:finance_currencies,code'],
            'name' => ['required', 'string', 'max:60'],
            'rate_to_base' => ['required', 'numeric', 'gt:0'],
        ]);
        $c = Currency::create(['code' => strtoupper($data['code'])] + $data + ['is_active' => true]);
        Audit::log('settings.currency_added', $c, 'Currency added: '.$c->code);

        return $this->done('Currency added.');
    }

    public function updateCurrency(Request $request, Currency $currency)
    {
        $data = $request->validate(['rate_to_base' => ['required', 'numeric', 'gt:0']]);
        if ($currency->is_base) {
            return back()->with('error', 'The base currency rate is always 1.');
        }
        $before = $currency->rate_to_base;
        $currency->update($data + ['is_active' => $request->boolean('is_active')]);
        Audit::log('settings.currency_rate', $currency, "Rate for {$currency->code}: {$before} → {$currency->rate_to_base}");

        return $this->done('Rate updated.');
    }

    /** The rates the whole system converts with, typed by hand (TZS for 1 unit). */
    public function exchangeRates(Request $request)
    {
        // The limits only catch typing mistakes: card payments are charged with these.
        $data = $request->validate([
            'usd' => ['required', 'numeric', 'min:1000', 'max:20000'],
            'cny' => ['required', 'numeric', 'min:100', 'max:3000'],
        ]);

        $changes = [];
        foreach (['USD' => ['US dollar', (float) $data['usd']], 'CNY' => ['Chinese yuan', (float) $data['cny']]] as $code => [$name, $rate]) {
            $currency = Currency::firstOrNew(['code' => $code]);
            $before = $currency->exists ? (float) $currency->rate_to_base : null;
            $currency->fill(['name' => $currency->name ?: $name, 'rate_to_base' => $rate, 'is_base' => false, 'is_active' => true])->save();
            $changes[] = $code.' '.($before ?? 'new').' → '.$rate;
        }
        FinanceSettings::set('manual_exchange_rates', '1');
        Audit::log('settings.currency_rate', Currency::where('code', 'USD')->first(), 'Exchange rates set by hand: '.implode(', ', $changes));

        return $this->done('Exchange rates saved. The system now uses them.');
    }

    public function storeKey(Request $request)
    {
        $data = $request->validate([
            'system' => ['required', 'in:hr,digital_marketing'],
            'label' => ['required', 'string', 'max:120'],
        ]);
        $plain = 'mfk_'.Str::random(40);
        $scopes = $data['system'] === 'hr' ? ['payroll.submit', 'payroll.read'] : ['budget.request', 'budget.read', 'bill.submit'];
        $k = IntegrationKey::create([
            'system' => $data['system'], 'label' => $data['label'], 'key_prefix' => substr($plain, 0, 12), 'key_hash' => hash('sha256', $plain),
            'scopes' => $scopes, 'is_active' => true, 'created_by' => $request->user()->id,
        ]);
        Audit::log('settings.key_created', $k, 'Integration key created for '.$data['system'].': '.$k->key_prefix.'…');

        return back()->with('success', 'Integration key created.')->with('secret', $plain);
    }

    public function revokeKey(IntegrationKey $key)
    {
        $key->update(['is_active' => false]);
        Audit::log('settings.key_revoked', $key, 'Integration key revoked: '.$key->key_prefix.'…');

        return $this->done('Key revoked.');
    }

    public function legacyCapital(Request $request, CapitalEntry $capital, LegacyImportService $legacy)
    {
        $data = $request->validate(['money_account_id' => ['required', 'integer', 'exists:finance_money_accounts,id']]);
        $legacy->postCapital($capital, $data['money_account_id']);

        return $this->done('Historic capital entry posted to the ledger.');
    }

    public function legacyExpense(Request $request, Expense $expense, LegacyImportService $legacy)
    {
        $data = $request->validate([
            'money_account_id' => ['required', 'integer', 'exists:finance_money_accounts,id'],
            'expense_category_id' => ['nullable', 'integer', 'exists:finance_expense_categories,id'],
        ]);
        $legacy->postExpense($expense, $data['money_account_id'], $data['expense_category_id'] ?? null);

        return $this->done('Historic expense posted to the ledger.');
    }
}
