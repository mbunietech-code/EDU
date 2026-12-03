<?php

/*
|--------------------------------------------------------------------------
| MbunieHub Finance module
|--------------------------------------------------------------------------
|
| Permission keys are stored in users.permissions (JSON), the same column
| the main site uses. On integration this group is added to the main site's
| config/permissions.php. A super_admin has every key implicitly.
|
*/

return [

    'base_currency' => 'TZS',

    'permissions' => [
        'finance.access' => 'Open the Finance area',
        'finance.view' => 'View finance records (accounts, sales, payables, expenses)',
        'finance.prepare' => 'Prepare transactions: invoices, bills, expenses, journals, imports',
        'finance.approve' => 'Approve / reject / return documents (never their own)',
        'finance.post' => 'Post and reverse journal entries',
        'finance.reconcile' => 'Bank reconciliation: import, match, close',
        'finance.payroll.view' => 'See payroll detail (salaries per person)',
        'finance.payroll.manage' => 'Review payroll from HR and authorise payout',
        'finance.reports.view' => 'View financial reports and dashboard summaries',
        'finance.reports.export' => 'Export reports to PDF / CSV',
        'finance.tax.manage' => 'Prepare and file tax & statutory obligations',
        'finance.settings.manage' => 'Roles, approval matrix, limits, currencies, integrations',
        'finance.period.close' => 'Close and reopen fiscal periods',
    ],

    // Blueprint page 03: roles are bundles of the keys above.
    'roles' => [
        'head_of_finance' => [
            'label' => 'Head of Finance',
            'description' => 'Full finance visibility; review and approve; close periods; oversee controls.',
            'permissions' => ['finance.access', 'finance.view', 'finance.prepare', 'finance.approve', 'finance.post',
                'finance.reconcile', 'finance.payroll.view', 'finance.payroll.manage', 'finance.reports.view',
                'finance.reports.export', 'finance.tax.manage', 'finance.settings.manage', 'finance.period.close'],
        ],
        'accountant' => [
            'label' => 'Accountant',
            'description' => 'Prepare transactions, reconcile, generate reports; cannot approve own payments.',
            'permissions' => ['finance.access', 'finance.view', 'finance.prepare', 'finance.post', 'finance.reconcile',
                'finance.reports.view', 'finance.reports.export', 'finance.tax.manage', 'finance.payroll.view'],
        ],
        'executive_viewer' => [
            'label' => 'Executive viewer',
            'description' => 'Read-only management summaries; no payroll detail.',
            'permissions' => ['finance.access', 'finance.reports.view'],
        ],
    ],

    // Documents that go through maker-checker approval.
    'documents' => [
        'capital' => 'Capital transaction',
        'transfer' => 'Internal transfer',
        'purchase_request' => 'Purchase request',
        'purchase_order' => 'Purchase order',
        'bill' => 'Supplier bill',
        'payment_batch' => 'Payment batch',
        'supplier_bank_change' => 'Supplier bank details change',
        'expense' => 'Expense / staff claim',
        'credit_note' => 'Credit note',
        'journal' => 'Manual journal',
        'payroll' => 'Payroll run',
        'budget' => 'Budget',
        'budget_revision' => 'Budget revision',
        'budget_request' => 'Budget request from another system',
        'tax_filing' => 'Tax filing record',
    ],

    // Pending approvals older than this are flagged and escalated.
    'escalation_days' => 3,

    // Sidebar, blueprint page 02 (numbering kept).
    'modules' => [
        ['no' => '01', 'key' => 'dashboard', 'label' => 'Dashboard', 'route' => 'fin.dashboard', 'icon' => 'squares', 'perm' => 'finance.reports.view'],
        ['no' => '02', 'key' => 'capital', 'label' => 'Capital', 'route' => 'fin.capital.index', 'icon' => 'banknotes', 'perm' => 'finance.view'],
        ['no' => '02a', 'key' => 'funds', 'label' => 'Product Funds', 'route' => 'fin.funds.index', 'icon' => 'pie', 'perm' => 'finance.view'],
        ['no' => '02b', 'key' => 'model', 'label' => 'Business Model', 'route' => 'fin.model.index', 'icon' => 'chart', 'perm' => 'finance.view'],
        ['no' => '03', 'key' => 'money', 'label' => 'Money Accounts', 'route' => 'fin.money.index', 'icon' => 'wallet', 'perm' => 'finance.view'],
        ['no' => '04', 'key' => 'payables', 'label' => 'Creditors / Accounts Payable', 'route' => 'fin.payables.index', 'icon' => 'truck', 'perm' => 'finance.view'],
        ['no' => '05', 'key' => 'purchases', 'label' => 'Payments & Purchases', 'route' => 'fin.purchases.index', 'icon' => 'cart', 'perm' => 'finance.view'],
        ['no' => '06', 'key' => 'sales', 'label' => 'Sales & Invoicing', 'route' => 'fin.sales.index', 'icon' => 'document', 'perm' => 'finance.view'],
        ['no' => '07', 'key' => 'receivables', 'label' => 'Debtors / Accounts Receivable', 'route' => 'fin.receivables.index', 'icon' => 'users', 'perm' => 'finance.view'],
        ['no' => '08', 'key' => 'expenses', 'label' => 'Expenses', 'route' => 'fin.expenses.index', 'icon' => 'receipt', 'perm' => 'finance.view'],
        ['no' => '08a', 'key' => 'petty-cash', 'label' => 'Petty Cash', 'route' => 'fin.petty-cash.index', 'icon' => 'wallet', 'perm' => 'finance.view'],
        ['no' => '09', 'key' => 'pnl', 'label' => 'Profit & Loss', 'route' => 'fin.pnl.index', 'icon' => 'chart', 'perm' => 'finance.reports.view'],
        ['no' => '10', 'key' => 'payroll', 'label' => 'Payroll', 'route' => 'fin.payroll.index', 'icon' => 'payroll', 'perm' => 'finance.payroll.view'],
        ['no' => '11', 'key' => 'budgets', 'label' => 'Budgets & Forecasts', 'route' => 'fin.budgets.index', 'icon' => 'pie', 'perm' => 'finance.view'],
        ['no' => '12', 'key' => 'ledger', 'label' => 'Chart of Accounts & General Ledger', 'route' => 'fin.ledger.index', 'icon' => 'book', 'perm' => 'finance.view'],
        ['no' => '13', 'key' => 'reconciliation', 'label' => 'Bank Reconciliation', 'route' => 'fin.reconciliation.index', 'icon' => 'scale', 'perm' => 'finance.reconcile'],
        ['no' => '14', 'key' => 'tax', 'label' => 'Tax & Compliance', 'route' => 'fin.tax.index', 'icon' => 'shield', 'perm' => 'finance.view'],
        ['no' => '15', 'key' => 'reports', 'label' => 'Financial Reports', 'route' => 'fin.reports.index', 'icon' => 'report', 'perm' => 'finance.reports.view'],
        ['no' => '16', 'key' => 'approvals', 'label' => 'Approvals & Internal Controls', 'route' => 'fin.approvals.index', 'icon' => 'check', 'perm' => 'finance.view'],
        ['no' => '17', 'key' => 'settings', 'label' => 'Audit Trail & Settings', 'route' => 'fin.settings.index', 'icon' => 'cog', 'perm' => 'finance.view'],
    ],

    // Department switcher
    'apps' => ['Admin panel' => '/admin', 'HR' => '/hr', 'Digital Marketing' => '/digital'],

];
