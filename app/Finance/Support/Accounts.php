<?php

namespace App\Finance\Support;

use App\Finance\Models\GlAccount;

/**
 * Posting rules: the system accounts each business event posts to.
 * Keys are stored in finance_gl_accounts.system_key, so Finance can rename
 * or renumber the accounts without changing code.
 */
final class Accounts
{
    public const SYSTEM = [
        'cash_root' => 'Cash and bank (header)',
        'ar' => 'Accounts receivable',
        'vat_input' => 'VAT input (recoverable)',
        'ap' => 'Accounts payable',
        'vat_output' => 'VAT output (payable)',
        'wht_payable' => 'Withholding tax payable',
        'payroll_payable' => 'Net salaries payable',
        'paye_payable' => 'PAYE payable',
        'nssf_payable' => 'NSSF payable',
        'sdl_payable' => 'SDL payable',
        'wcf_payable' => 'WCF payable',
        'payroll_deductions' => 'Other payroll deductions payable',
        'claims_payable' => 'Staff claims payable',
        'loans_payable' => 'Loans payable',
        'owner_capital' => 'Owner capital',
        'drawings' => 'Owner withdrawals',
        'retained_earnings' => 'Retained earnings',
        'opening_equity' => 'Opening balance equity',
        'sales_revenue' => 'Sales: software & subscriptions',
        'service_revenue' => 'Service revenue',
        'sales_returns' => 'Sales returns & credit notes',
        'cost_of_sales' => 'Cost of sales',
        'salaries_expense' => 'Salaries and wages',
        'payroll_employer_expense' => 'Employer statutory contributions',
        'bank_charges' => 'Bank & mobile money charges',
        'general_expense' => 'General expenses',
        'marketing_expense' => 'Marketing & advertising',
    ];

    /** @var array<string,int> */
    private static array $cache = [];

    public static function id(string $key): int
    {
        if (! isset(self::$cache[$key])) {
            $id = GlAccount::where('system_key', $key)->value('id');
            if (! $id) {
                throw new FinanceException("Posting account “".(self::SYSTEM[$key] ?? $key)."” is not set up. Open Settings → Chart of accounts.");
            }
            self::$cache[$key] = (int) $id;
        }

        return self::$cache[$key];
    }

    public static function flush(): void
    {
        self::$cache = [];
    }
}
