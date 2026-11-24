<?php

use App\Finance\Http\Controllers\Api\IntegrationController;
use Illuminate\Support\Facades\Route;

/*
| Inbound API for other MbunieHub systems. Header: X-Finance-Key: <key>
| Keys are created in Finance > Audit Trail & Settings > Integrations.
*/
Route::prefix('finance/v1')->middleware('throttle:60,1')->group(function () {
    Route::get('ping', [IntegrationController::class, 'ping']);
    Route::post('payroll-runs', [IntegrationController::class, 'payrollRun']);
    Route::get('payroll-runs/{month}', [IntegrationController::class, 'payrollStatus'])->where('month', '\d{4}-\d{2}');
    Route::post('budget-requests', [IntegrationController::class, 'budgetRequest']);
    Route::get('budget-requests/{reference}', [IntegrationController::class, 'budgetRequestStatus']);
    Route::post('vendor-bills', [IntegrationController::class, 'vendorBill']);
});
