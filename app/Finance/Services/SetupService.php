<?php

namespace App\Finance\Services;

use App\Finance\Models\ApprovalRule;
use App\Finance\Models\Currency;
use App\Finance\Models\ExpenseCategory;
use App\Finance\Models\GlAccount;
use App\Finance\Models\TaxCode;
use App\Finance\Support\Accounts;

/**
 * Starting chart of accounts, posting accounts, tax codes and approval
 * matrix. Safe to run more than once (updateOrCreate on code / key).
 * Tax rates are a starting point only: confirm with a qualified Tanzanian
 * accountant before production (blueprint p.23 rule 04).
 */
class SetupService
{
    public const CHART = [
        // code, name, type, subtype, parent code, postable, system key
        ['1000', 'Assets', 'asset', null, null, false, null],
        ['1100', 'Cash and bank', 'asset', 'cash_header', '1000', false, 'cash_root'],
        ['1200', 'Accounts receivable', 'asset', 'receivable', '1000', true, 'ar'],
        ['1250', 'VAT input (recoverable)', 'asset', 'tax', '1000', true, 'vat_input'],
        ['1300', 'Prepayments and deposits', 'asset', null, '1000', true, null],
        ['1500', 'Equipment and computers', 'asset', 'fixed_asset', '1000', true, null],
        ['2000', 'Liabilities', 'liability', null, null, false, null],
        ['2100', 'Accounts payable', 'liability', 'payable', '2000', true, 'ap'],
        ['2200', 'VAT output (payable)', 'liability', 'tax', '2000', true, 'vat_output'],
        ['2210', 'Withholding tax payable', 'liability', 'tax', '2000', true, 'wht_payable'],
        ['2300', 'Net salaries payable', 'liability', 'payroll', '2000', true, 'payroll_payable'],
        ['2310', 'PAYE payable', 'liability', 'payroll', '2000', true, 'paye_payable'],
        ['2320', 'NSSF payable', 'liability', 'payroll', '2000', true, 'nssf_payable'],
        ['2330', 'SDL payable', 'liability', 'payroll', '2000', true, 'sdl_payable'],
        ['2340', 'WCF payable', 'liability', 'payroll', '2000', true, 'wcf_payable'],
        ['2350', 'Other payroll deductions payable', 'liability', 'payroll', '2000', true, 'payroll_deductions'],
        ['2400', 'Loans payable', 'liability', null, '2000', true, 'loans_payable'],
        ['2500', 'Staff claims payable', 'liability', null, '2000', true, 'claims_payable'],
        ['3000', 'Equity', 'equity', null, null, false, null],
        ['3100', 'Owner capital', 'equity', null, '3000', true, 'owner_capital'],
        ['3200', 'Owner withdrawals', 'equity', null, '3000', true, 'drawings'],
        ['3300', 'Retained earnings', 'equity', null, '3000', true, 'retained_earnings'],
        ['3900', 'Opening balance equity', 'equity', null, '3000', true, 'opening_equity'],
        ['4000', 'Revenue', 'revenue', null, null, false, null],
        ['4100', 'Sales: software and subscriptions', 'revenue', null, '4000', true, 'sales_revenue'],
        ['4200', 'Service revenue (research, training)', 'revenue', null, '4000', true, 'service_revenue'],
        ['4300', 'Sales returns and credit notes', 'revenue', 'contra', '4000', true, 'sales_returns'],
        ['4900', 'Other income', 'revenue', null, '4000', true, null],
        ['5000', 'Cost of sales', 'expense', 'cost_of_sales', null, false, null],
        ['5100', 'Cost of sales: licences and hosting resold', 'expense', 'cost_of_sales', '5000', true, 'cost_of_sales'],
        ['6000', 'Operating expenses', 'expense', null, null, false, null],
        ['6100', 'Salaries and wages', 'expense', 'payroll', '6000', true, 'salaries_expense'],
        ['6110', 'Employer statutory contributions', 'expense', 'payroll', '6000', true, 'payroll_employer_expense'],
        ['6200', 'Rent and utilities', 'expense', null, '6000', true, null],
        ['6300', 'Internet, hosting and software', 'expense', null, '6000', true, null],
        ['6400', 'Marketing and advertising', 'expense', null, '6000', true, 'marketing_expense'],
        ['6500', 'Transport and travel', 'expense', null, '6000', true, null],
        ['6600', 'Office supplies', 'expense', null, '6000', true, null],
        ['6700', 'Bank and mobile money charges', 'expense', null, '6000', true, 'bank_charges'],
        ['6800', 'Professional and legal fees', 'expense', null, '6000', true, null],
        ['6900', 'General expenses', 'expense', null, '6000', true, 'general_expense'],
    ];

    public const CATEGORIES = [
        ['Rent and utilities', '6200'], ['Internet, hosting and software', '6300'], ['Marketing and advertising', '6400'],
        ['Transport and travel', '6500'], ['Office supplies', '6600'], ['Bank charges', '6700'],
        ['Professional fees', '6800'], ['General', '6900'],
    ];

    public function run(): void
    {
        $byCode = [];
        foreach (self::CHART as [$code, $name, $type, $subtype, $parent, $postable, $key]) {
            $acc = GlAccount::updateOrCreate(['code' => $code], [
                'name' => $name, 'type' => $type, 'subtype' => $subtype, 'parent_id' => $parent ? ($byCode[$parent] ?? null) : null,
                'is_postable' => $postable, 'is_active' => true, 'system_key' => $key,
            ]);
            $byCode[$code] = $acc->id;
        }
        Accounts::flush();

        foreach (self::CATEGORIES as [$name, $code]) {
            ExpenseCategory::firstOrCreate(['name' => $name], ['gl_account_id' => $byCode[$code], 'requires_receipt' => $name !== 'Bank charges']);
        }

        TaxCode::firstOrCreate(['code' => 'VAT-STD'], ['name' => 'VAT standard rate', 'kind' => 'vat', 'rate' => 18, 'applies_to' => 'both',
            'gl_account_id' => null, 'notes' => 'Starting value. Confirm rate and applicability with a qualified accountant before production.']);
        TaxCode::firstOrCreate(['code' => 'VAT-0'], ['name' => 'Zero-rated / exempt', 'kind' => 'vat', 'rate' => 0, 'applies_to' => 'both']);
        TaxCode::firstOrCreate(['code' => 'WHT-SERV'], ['name' => 'Withholding on services', 'kind' => 'withholding', 'rate' => 5, 'applies_to' => 'purchases',
            'notes' => 'Starting value. Confirm with a qualified accountant before production.']);

        Currency::firstOrCreate(['code' => 'TZS'], ['name' => 'Tanzanian shilling', 'rate_to_base' => 1, 'is_base' => true]);
        Currency::firstOrCreate(['code' => 'USD'], ['name' => 'US dollar', 'rate_to_base' => 2500, 'is_base' => false, 'is_active' => true]);

        if (! ApprovalRule::exists()) {
            ApprovalRule::create(['document_type' => '*', 'min_amount' => 0, 'max_amount' => null, 'approver_permission' => 'finance.approve',
                'notes' => 'Default: every document needs a Head of Finance approval. Confirm limits with the Head of Finance.']);
        }
    }
}
