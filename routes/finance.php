<?php

use App\Finance\Http\Controllers as C;
use Illuminate\Support\Facades\Route;

/*
| MbunieHub Finance (standalone local build). Every route below the login
| is behind fin.auth (finance.access) and a per-action fin.can permission.
| On integration this file is mounted under /admin/finance in the main site.
*/


Route::middleware(['auth', 'verified', 'admin', 'fin.auth', 'ui.locale', 'ui.translate'])->prefix('admin/finance')->name('fin.')->group(function () {
    // Passcode: everyone enters their own. Reachable before the unlock, but only with Finance access.
    Route::get('passcode', [C\PasscodeController::class, 'show'])->name('passcode');
    Route::post('passcode', [C\PasscodeController::class, 'verify'])->middleware('throttle:20,1')->name('passcode.verify');
    Route::post('passcode/save', [C\PasscodeController::class, 'save'])->middleware('throttle:10,1')->name('passcode.save');
    Route::post('passcode/reset/{user}', [C\PasscodeController::class, 'reset'])->whereNumber('user')->name('passcode.reset');
    Route::post('lock', [C\PasscodeController::class, 'lock'])->name('lock');
    Route::post('locale', \App\Http\Controllers\UiLocaleController::class)->name('locale');
});

Route::middleware(['auth', 'verified', 'admin', 'fin.auth', 'fin.unlocked', 'ui.locale', 'ui.translate'])->prefix('admin/finance')->name('fin.')->group(function () {
    Route::get('/', [C\DashboardController::class, 'home'])->name('home');
    Route::get('dashboard', [C\DashboardController::class, 'index'])->middleware('fin.can:finance.reports.view')->name('dashboard');
    Route::get('dashboard/export', [C\DashboardController::class, 'export'])->middleware('fin.can:finance.reports.export')->name('dashboard.export');
    Route::get('search', [C\SearchController::class, 'index'])->name('search');
    Route::get('help', [C\HelpController::class, 'index'])->name('help');
    Route::get('alerts', [C\HelpController::class, 'alerts'])->name('alerts');
    Route::get('profile', [C\ProfileController::class, 'show'])->name('profile');
    Route::put('profile/password', [C\ProfileController::class, 'password'])->name('profile.password');

    Route::get('attachments/{attachment}', [C\AttachmentController::class, 'download'])->middleware('fin.can:finance.view')->name('attachments.download');
    Route::post('attachments/{type}/{id}', [C\AttachmentController::class, 'store'])->middleware('fin.can:finance.prepare')->whereNumber('id')->name('attachments.store');

    // Product funds: a share of each sale kept for that product's own purchases
    Route::get('funds', [C\ProductFundController::class, 'index'])->middleware('fin.can:finance.view')->name('funds.index');
    Route::post('funds', [C\ProductFundController::class, 'update'])->middleware('fin.can:finance.settings.manage')->name('funds.update');

    // Business model: cost per product, the profit pool and the capital it returns
    Route::get('business-model', [C\BusinessModelController::class, 'index'])->middleware('fin.can:finance.view')->name('model.index');
    Route::post('business-model/costs', [C\BusinessModelController::class, 'updateCosts'])->middleware('fin.can:finance.settings.manage')->name('model.costs');

    // 02 Capital
    Route::middleware('fin.can:finance.view')->group(function () {
        Route::get('capital', [C\CapitalController::class, 'index'])->name('capital.index');
        Route::get('capital/{capital}', [C\CapitalController::class, 'show'])->whereNumber('capital')->name('capital.show');
    });
    Route::middleware('fin.can:finance.prepare')->group(function () {
        Route::post('capital', [C\CapitalController::class, 'store'])->name('capital.store');
        Route::put('capital/{capital}', [C\CapitalController::class, 'update'])->whereNumber('capital')->name('capital.update');
        Route::post('capital/{capital}/repayments', [C\CapitalController::class, 'repayment'])->name('capital.repayments.store');
    });

    // 03 Money accounts
    Route::middleware('fin.can:finance.view')->group(function () {
        Route::get('money', [C\MoneyAccountController::class, 'index'])->name('money.index');
        Route::get('money/{account}', [C\MoneyAccountController::class, 'show'])->whereNumber('account')->name('money.show');
    });
    Route::middleware('fin.can:finance.prepare')->group(function () {
        Route::post('money', [C\MoneyAccountController::class, 'store'])->name('money.store');
        Route::put('money/{account}', [C\MoneyAccountController::class, 'update'])->whereNumber('account')->name('money.update');
        Route::post('money/{account}/link', [C\MoneyAccountController::class, 'link'])->whereNumber('account')->name('money.link');
        Route::post('money/transfers', [C\MoneyAccountController::class, 'transfer'])->name('money.transfer');
    });

    // 04 Creditors / accounts payable
    Route::middleware('fin.can:finance.view')->group(function () {
        Route::get('payables', [C\PayablesController::class, 'index'])->name('payables.index');
        Route::get('payables/suppliers/{supplier}', [C\PayablesController::class, 'supplier'])->whereNumber('supplier')->name('payables.suppliers.show');
        Route::get('payables/bills/{bill}', [C\PayablesController::class, 'bill'])->whereNumber('bill')->name('payables.bills.show');
    });
    Route::middleware('fin.can:finance.prepare')->group(function () {
        Route::post('payables/suppliers', [C\PayablesController::class, 'storeSupplier'])->name('payables.suppliers.store');
        Route::put('payables/suppliers/{supplier}', [C\PayablesController::class, 'updateSupplier'])->name('payables.suppliers.update');
        Route::post('payables/suppliers/{supplier}/bank', [C\PayablesController::class, 'bankChange'])->name('payables.suppliers.bank');
        Route::get('payables/bills/new', [C\PayablesController::class, 'createBill'])->name('payables.bills.create');
        Route::post('payables/bills', [C\PayablesController::class, 'storeBill'])->name('payables.bills.store');
        Route::get('payables/bills/{bill}/edit', [C\PayablesController::class, 'editBill'])->name('payables.bills.edit');
        Route::put('payables/bills/{bill}', [C\PayablesController::class, 'updateBill'])->name('payables.bills.update');
        Route::post('payables/bills/{bill}/submit', [C\PayablesController::class, 'submitBill'])->name('payables.bills.submit');
        Route::post('payables/bills/{bill}/void', [C\PayablesController::class, 'voidBill'])->name('payables.bills.void');
    });

    // 05 Payments & purchases
    Route::middleware('fin.can:finance.view')->group(function () {
        Route::get('purchases', [C\PurchasesController::class, 'index'])->name('purchases.index');
        Route::get('purchases/requests/{pr}', [C\PurchasesController::class, 'showRequest'])->whereNumber('pr')->name('purchases.requests.show');
        Route::get('purchases/orders/{po}', [C\PurchasesController::class, 'showOrder'])->whereNumber('po')->name('purchases.orders.show');
        Route::get('purchases/batches/{batch}', [C\PurchasesController::class, 'showBatch'])->whereNumber('batch')->name('purchases.batches.show');
    });
    Route::middleware('fin.can:finance.prepare')->group(function () {
        Route::get('purchases/requests/new', [C\PurchasesController::class, 'createRequest'])->name('purchases.requests.create');
        Route::post('purchases/requests', [C\PurchasesController::class, 'storeRequest'])->name('purchases.requests.store');
        Route::get('purchases/requests/{pr}/edit', [C\PurchasesController::class, 'editRequest'])->name('purchases.requests.edit');
        Route::put('purchases/requests/{pr}', [C\PurchasesController::class, 'updateRequest'])->name('purchases.requests.update');
        Route::post('purchases/requests/{pr}/submit', [C\PurchasesController::class, 'submitRequest'])->name('purchases.requests.submit');
        Route::get('purchases/orders/new', [C\PurchasesController::class, 'createOrder'])->name('purchases.orders.create');
        Route::post('purchases/orders', [C\PurchasesController::class, 'storeOrder'])->name('purchases.orders.store');
        Route::get('purchases/orders/{po}/edit', [C\PurchasesController::class, 'editOrder'])->name('purchases.orders.edit');
        Route::put('purchases/orders/{po}', [C\PurchasesController::class, 'updateOrder'])->name('purchases.orders.update');
        Route::post('purchases/orders/{po}/submit', [C\PurchasesController::class, 'submitOrder'])->name('purchases.orders.submit');
        Route::post('purchases/orders/{po}/receive', [C\PurchasesController::class, 'receive'])->name('purchases.orders.receive');
        Route::post('purchases/orders/{po}/bill', [C\PurchasesController::class, 'bill'])->name('purchases.orders.bill');
        Route::get('purchases/batches/new', [C\PurchasesController::class, 'createBatch'])->name('purchases.batches.create');
        Route::post('purchases/batches', [C\PurchasesController::class, 'storeBatch'])->name('purchases.batches.store');
    });
    Route::post('purchases/batches/{batch}/release', [C\PurchasesController::class, 'release'])->middleware('fin.can:finance.post')->name('purchases.batches.release');

    // 06 Sales & invoicing
    Route::middleware('fin.can:finance.view')->group(function () {
        Route::get('sales', [C\SalesController::class, 'index'])->name('sales.index');
        Route::get('sales/invoices/{invoice}', [C\SalesController::class, 'showInvoice'])->whereNumber('invoice')->name('sales.invoices.show');
        Route::get('sales/invoices/{invoice}/pdf', [C\SalesController::class, 'pdf'])->whereNumber('invoice')->name('sales.invoices.pdf');
        Route::get('sales/quotes/{quote}', [C\SalesController::class, 'showQuote'])->whereNumber('quote')->name('sales.quotes.show');
    });
    Route::middleware('fin.can:finance.prepare')->group(function () {
        Route::get('sales/invoices/new', [C\SalesController::class, 'createInvoice'])->name('sales.invoices.create');
        Route::post('sales/invoices', [C\SalesController::class, 'storeInvoice'])->name('sales.invoices.store');
        Route::get('sales/invoices/{invoice}/edit', [C\SalesController::class, 'editInvoice'])->name('sales.invoices.edit');
        Route::put('sales/invoices/{invoice}', [C\SalesController::class, 'updateInvoice'])->name('sales.invoices.update');
        Route::post('sales/invoices/{invoice}/issue', [C\SalesController::class, 'issue'])->name('sales.invoices.issue');
        Route::post('sales/invoices/{invoice}/send', [C\SalesController::class, 'send'])->name('sales.invoices.send');
        Route::post('sales/invoices/{invoice}/void', [C\SalesController::class, 'void'])->name('sales.invoices.void');
        Route::post('sales/invoices/{invoice}/payments', [C\SalesController::class, 'payment'])->name('sales.invoices.payments');
        Route::post('sales/invoices/{invoice}/credit-notes', [C\SalesController::class, 'creditNote'])->name('sales.invoices.credit');
        Route::get('sales/quotes/new', [C\SalesController::class, 'createQuote'])->name('sales.quotes.create');
        Route::post('sales/quotes', [C\SalesController::class, 'storeQuote'])->name('sales.quotes.store');
        Route::get('sales/quotes/{quote}/edit', [C\SalesController::class, 'editQuote'])->name('sales.quotes.edit');
        Route::put('sales/quotes/{quote}', [C\SalesController::class, 'updateQuote'])->name('sales.quotes.update');
        Route::post('sales/quotes/{quote}/status', [C\SalesController::class, 'quoteStatus'])->name('sales.quotes.status');
        Route::post('sales/quotes/{quote}/convert', [C\SalesController::class, 'convert'])->name('sales.quotes.convert');
        Route::post('sales/import-main-site', [C\SalesController::class, 'importMainSite'])->name('sales.import');
    });

    // 07 Debtors / accounts receivable
    Route::middleware('fin.can:finance.view')->group(function () {
        Route::get('receivables', [C\ReceivablesController::class, 'index'])->name('receivables.index');
        Route::get('receivables/customers/{customer}', [C\ReceivablesController::class, 'customer'])->whereNumber('customer')->name('receivables.customers.show');
    });
    Route::middleware('fin.can:finance.prepare')->group(function () {
        Route::post('receivables/customers', [C\ReceivablesController::class, 'storeCustomer'])->name('receivables.customers.store');
        Route::put('receivables/customers/{customer}', [C\ReceivablesController::class, 'updateCustomer'])->name('receivables.customers.update');
        Route::post('receivables/invoices/{invoice}/installments', [C\ReceivablesController::class, 'installments'])->name('receivables.installments');
        Route::post('receivables/invoices/{invoice}/reminders', [C\ReceivablesController::class, 'reminder'])->name('receivables.reminders');
    });

    // 08 Expenses
    Route::middleware('fin.can:finance.view')->group(function () {
        Route::get('expenses', [C\ExpenseController::class, 'index'])->name('expenses.index');
        Route::get('expenses/{expense}', [C\ExpenseController::class, 'show'])->whereNumber('expense')->name('expenses.show');
    });
    Route::middleware('fin.can:finance.prepare')->group(function () {
        Route::get('expenses/new', [C\ExpenseController::class, 'create'])->name('expenses.create');
        Route::post('expenses', [C\ExpenseController::class, 'store'])->name('expenses.store');
        Route::get('expenses/{expense}/edit', [C\ExpenseController::class, 'edit'])->whereNumber('expense')->name('expenses.edit');
        Route::put('expenses/{expense}', [C\ExpenseController::class, 'update'])->whereNumber('expense')->name('expenses.update');
        Route::post('expenses/{expense}/submit', [C\ExpenseController::class, 'submit'])->whereNumber('expense')->name('expenses.submit');
        Route::post('expenses/{expense}/verify', [C\ExpenseController::class, 'verify'])->whereNumber('expense')->name('expenses.verify');
        Route::post('expenses/categories', [C\ExpenseController::class, 'storeCategory'])->name('expenses.categories.store');
        Route::put('expenses/categories/{category}', [C\ExpenseController::class, 'updateCategory'])->name('expenses.categories.update');
        Route::post('expenses/cost-centres', [C\ExpenseController::class, 'storeDepartment'])->name('expenses.departments.store');
        Route::post('expenses/recurring', [C\ExpenseController::class, 'storeRecurring'])->name('expenses.recurring.store');
        Route::put('expenses/recurring/{recurring}', [C\ExpenseController::class, 'updateRecurring'])->name('expenses.recurring.update');
        Route::post('expenses/recurring/generate', [C\ExpenseController::class, 'generate'])->name('expenses.recurring.generate');
    });
    Route::post('expenses/{expense}/reimburse', [C\ExpenseController::class, 'reimburse'])->middleware('fin.can:finance.post')->whereNumber('expense')->name('expenses.reimburse');

    // 08a Petty cash: monthly float and small daily costs
    Route::get('petty-cash', [C\PettyCashController::class, 'index'])->middleware('fin.can:finance.view')->name('petty-cash.index');
    Route::post('petty-cash/month', [C\PettyCashController::class, 'saveMonth'])->middleware('fin.can:finance.prepare')->name('petty-cash.month');
    Route::post('petty-cash/items', [C\PettyCashController::class, 'storeItem'])->middleware('fin.can:finance.prepare')->name('petty-cash.items.store');
    Route::delete('petty-cash/items/{item}', [C\PettyCashController::class, 'destroyItem'])->middleware('fin.can:finance.prepare')->whereNumber('item')->name('petty-cash.items.destroy');

    // 09 Profit & loss
    Route::get('profit-loss', [C\PnlController::class, 'index'])->middleware('fin.can:finance.reports.view')->name('pnl.index');
    Route::get('profit-loss/export', [C\PnlController::class, 'export'])->middleware('fin.can:finance.reports.export')->name('pnl.export');

    // 10 Payroll (HR prepares; Finance reviews, approves, pays)
    Route::middleware('fin.can:finance.payroll.view')->group(function () {
        Route::get('payroll', [C\PayrollController::class, 'index'])->name('payroll.index');
        Route::get('payroll/{period}', [C\PayrollController::class, 'show'])->whereNumber('period')->name('payroll.show');
    });
    Route::middleware('fin.can:finance.payroll.manage')->group(function () {
        Route::post('payroll/import', [C\PayrollController::class, 'import'])->name('payroll.import');
        Route::post('payroll/{period}/review', [C\PayrollController::class, 'review'])->name('payroll.review');
        Route::post('payroll/{period}/return', [C\PayrollController::class, 'returnToHr'])->name('payroll.return');
        Route::post('payroll/{period}/submit', [C\PayrollController::class, 'submit'])->name('payroll.submit');
        Route::post('payroll/{period}/pay', [C\PayrollController::class, 'pay'])->name('payroll.pay');
        Route::post('payroll/statutory/{return}/pay', [C\PayrollController::class, 'payStatutory'])->name('payroll.statutory.pay');
    });

    // 11 Budgets & forecasts
    Route::middleware('fin.can:finance.view')->group(function () {
        Route::get('budgets', [C\BudgetController::class, 'index'])->name('budgets.index');
        Route::get('budgets/{budget}', [C\BudgetController::class, 'show'])->whereNumber('budget')->name('budgets.show');
    });
    Route::middleware('fin.can:finance.prepare')->group(function () {
        Route::get('budgets/new', [C\BudgetController::class, 'create'])->name('budgets.create');
        Route::post('budgets', [C\BudgetController::class, 'store'])->name('budgets.store');
        Route::get('budgets/{budget}/edit', [C\BudgetController::class, 'edit'])->whereNumber('budget')->name('budgets.edit');
        Route::put('budgets/{budget}', [C\BudgetController::class, 'update'])->whereNumber('budget')->name('budgets.update');
        Route::post('budgets/{budget}/submit', [C\BudgetController::class, 'submit'])->whereNumber('budget')->name('budgets.submit');
        Route::post('budgets/{budget}/revisions', [C\BudgetController::class, 'revision'])->whereNumber('budget')->name('budgets.revisions.store');
        Route::post('budgets/requests', [C\BudgetController::class, 'storeRequest'])->name('budgets.requests.store');
    });

    // 12 Chart of accounts & general ledger
    Route::middleware('fin.can:finance.view')->group(function () {
        Route::get('ledger', [C\LedgerController::class, 'index'])->name('ledger.index');
        Route::get('ledger/accounts/{account}', [C\LedgerController::class, 'account'])->whereNumber('account')->name('ledger.accounts.show');
        Route::get('ledger/journals/{journal}', [C\LedgerController::class, 'journal'])->whereNumber('journal')->name('ledger.journals.show');
    });
    Route::middleware('fin.can:finance.prepare')->group(function () {
        Route::get('ledger/journals/new', [C\LedgerController::class, 'createJournal'])->name('ledger.journals.create');
        Route::post('ledger/journals', [C\LedgerController::class, 'storeJournal'])->name('ledger.journals.store');
    });
    Route::post('ledger/journals/{journal}/reverse', [C\LedgerController::class, 'reverse'])->middleware('fin.can:finance.post')->name('ledger.journals.reverse');
    Route::middleware('fin.can:finance.settings.manage')->group(function () {
        Route::post('ledger/accounts', [C\LedgerController::class, 'storeAccount'])->name('ledger.accounts.store');
        Route::put('ledger/accounts/{account}', [C\LedgerController::class, 'updateAccount'])->name('ledger.accounts.update');
    });
    Route::middleware('fin.can:finance.period.close')->group(function () {
        Route::post('ledger/periods/year', [C\LedgerController::class, 'openYear'])->name('ledger.periods.year');
        Route::post('ledger/periods/{period}/close', [C\LedgerController::class, 'closePeriod'])->name('ledger.periods.close');
        Route::post('ledger/periods/{period}/reopen', [C\LedgerController::class, 'reopenPeriod'])->name('ledger.periods.reopen');
        Route::post('ledger/year-end', [C\LedgerController::class, 'yearEnd'])->name('ledger.year-end');
    });

    // 13 Bank reconciliation
    Route::middleware('fin.can:finance.reconcile')->group(function () {
        Route::get('reconciliation', [C\ReconciliationController::class, 'index'])->name('reconciliation.index');
        Route::post('reconciliation', [C\ReconciliationController::class, 'import'])->name('reconciliation.import');
        Route::get('reconciliation/template', [C\ReconciliationController::class, 'template'])->name('reconciliation.template');
        Route::get('reconciliation/{statement}', [C\ReconciliationController::class, 'show'])->whereNumber('statement')->name('reconciliation.show');
        Route::post('reconciliation/{statement}/auto', [C\ReconciliationController::class, 'auto'])->name('reconciliation.auto');
        Route::post('reconciliation/{statement}/close', [C\ReconciliationController::class, 'close'])->name('reconciliation.close');
        Route::post('reconciliation/lines/{line}/match', [C\ReconciliationController::class, 'match'])->name('reconciliation.lines.match');
        Route::post('reconciliation/lines/{line}/status', [C\ReconciliationController::class, 'status'])->name('reconciliation.lines.status');
        Route::post('reconciliation/lines/{line}/adjust', [C\ReconciliationController::class, 'adjust'])->middleware('fin.can:finance.post')->name('reconciliation.lines.adjust');
    });

    // 14 Tax & compliance
    Route::middleware('fin.can:finance.view')->group(function () {
        Route::get('tax', [C\TaxController::class, 'index'])->name('tax.index');
        Route::get('tax/obligations/{obligation}', [C\TaxController::class, 'show'])->whereNumber('obligation')->name('tax.show');
    });
    Route::middleware('fin.can:finance.tax.manage')->group(function () {
        Route::post('tax/obligations', [C\TaxController::class, 'store'])->name('tax.store');
        Route::post('tax/obligations/{obligation}/prepare', [C\TaxController::class, 'prepare'])->name('tax.prepare');
        Route::post('tax/obligations/{obligation}/verify', [C\TaxController::class, 'verify'])->name('tax.verify');
        Route::post('tax/obligations/{obligation}/file', [C\TaxController::class, 'file'])->name('tax.file');
        Route::post('tax/obligations/{obligation}/pay', [C\TaxController::class, 'pay'])->name('tax.pay');
    });
    Route::middleware('fin.can:finance.settings.manage')->group(function () {
        Route::post('tax/codes', [C\TaxController::class, 'storeCode'])->name('tax.codes.store');
        Route::put('tax/codes/{code}', [C\TaxController::class, 'updateCode'])->name('tax.codes.update');
    });

    // 15 Financial reports
    Route::middleware('fin.can:finance.reports.view')->group(function () {
        Route::get('reports', [C\ReportController::class, 'index'])->name('reports.index');
        Route::get('reports/{report}', [C\ReportController::class, 'show'])->name('reports.show');
    });
    Route::get('reports/{report}/export/{format}', [C\ReportController::class, 'export'])->middleware('fin.can:finance.reports.export')
        ->whereIn('format', ['csv', 'pdf'])->name('reports.export');

    // 16 Approvals & internal controls
    Route::middleware('fin.can:finance.view')->group(function () {
        Route::get('approvals', [C\ApprovalController::class, 'index'])->name('approvals.index');
        Route::get('approvals/{approval}', [C\ApprovalController::class, 'show'])->whereNumber('approval')->name('approvals.show');
    });
    Route::post('approvals/{approval}/decide', [C\ApprovalController::class, 'decide'])->middleware('fin.can:finance.approve|finance.payroll.manage')->name('approvals.decide');
    Route::middleware('fin.can:finance.settings.manage')->group(function () {
        Route::post('approvals/rules', [C\ApprovalController::class, 'storeRule'])->name('approvals.rules.store');
        Route::put('approvals/rules/{rule}', [C\ApprovalController::class, 'updateRule'])->name('approvals.rules.update');
        Route::post('approvals/limits', [C\ApprovalController::class, 'storeLimit'])->name('approvals.limits.store');
        Route::delete('approvals/limits/{limit}', [C\ApprovalController::class, 'deleteLimit'])->name('approvals.limits.destroy');
        Route::post('approvals/exceptions/{exception}/resolve', [C\ApprovalController::class, 'resolve'])->name('approvals.exceptions.resolve');
    });

    // 17 Audit trail & settings
    Route::get('settings', [C\SettingsController::class, 'index'])->middleware('fin.can:finance.view')->name('settings.index');
    Route::get('settings/audit/export', [C\SettingsController::class, 'exportAudit'])->middleware('fin.can:finance.settings.manage')->name('settings.audit.export');
    Route::middleware('fin.can:finance.settings.manage')->group(function () {
        Route::put('settings/company', [C\SettingsController::class, 'company'])->name('settings.company');
        Route::put('settings/users/{user}', [C\SettingsController::class, 'userRole'])->name('settings.users.role');
        Route::put('settings/exchange-rates', [C\SettingsController::class, 'exchangeRates'])->name('settings.rates');
        Route::post('settings/currencies', [C\SettingsController::class, 'storeCurrency'])->name('settings.currencies.store');
        Route::put('settings/currencies/{currency}', [C\SettingsController::class, 'updateCurrency'])->name('settings.currencies.update');
        Route::post('settings/integrations', [C\SettingsController::class, 'storeKey'])->name('settings.keys.store');
        Route::delete('settings/integrations/{key}', [C\SettingsController::class, 'revokeKey'])->name('settings.keys.revoke');
    });
    Route::middleware('fin.can:finance.post')->group(function () {
        Route::post('settings/legacy/capital/{capital}', [C\SettingsController::class, 'legacyCapital'])->name('settings.legacy.capital');
        Route::post('settings/legacy/expenses/{expense}', [C\SettingsController::class, 'legacyExpense'])->name('settings.legacy.expense');
    });
});
