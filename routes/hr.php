<?php

use App\Hr\Http\Controllers as C;
use Illuminate\Support\Facades\Route;

/*
| MbunieHub HR inside the main system (/hr). Same login as the site; behind hr.auth (hr.access) and per-action
| hr.can checks; self-service and line-manager scope are enforced in controllers.
*/


Route::middleware(['auth', 'verified', 'hr.auth', \App\Hr\Http\Middleware\SetLocale::class, 'ui.translate'])->prefix('hr')->name('hr.')->group(function () {
    // Passcode (super admins and executives). Reachable before the unlock, but only with HR access.
    Route::get('passcode', [C\PasscodeController::class, 'show'])->name('passcode');
    Route::post('passcode', [C\PasscodeController::class, 'verify'])->middleware('throttle:20,1')->name('passcode.verify');
    Route::post('passcode/save', [C\PasscodeController::class, 'save'])->middleware('throttle:10,1')->name('passcode.save');
    Route::post('passcode/reset/{user}', [C\PasscodeController::class, 'reset'])->whereNumber('user')->name('passcode.reset');
    Route::post('lock', [C\PasscodeController::class, 'lock'])->name('lock');
});

Route::middleware(['auth', 'verified', 'hr.auth', 'hr.unlocked', \App\Hr\Http\Middleware\SetLocale::class, 'ui.translate'])->prefix('hr')->name('hr.')->group(function () {
    // Shell, navbar functions, self-service
    Route::get('/', [C\CoreController::class, 'dashboard'])->name('dashboard');
    Route::get('dashboard/export', [C\CoreController::class, 'export'])->middleware('hr.can:hr.reports|hr.people.view')->name('dashboard.export');
    Route::get('calendar', [C\CoreController::class, 'calendar'])->name('calendar');
    Route::post('calendar/events', [C\CoreController::class, 'storeEvent'])->middleware('hr.can:hr.people.manage|hr.leave.manage')->name('calendar.store');
    Route::get('calendar/export.ics', [C\CoreController::class, 'ics'])->name('calendar.ics');
    Route::get('search', [C\CoreController::class, 'search'])->name('search');
    Route::get('tasks', [C\CoreController::class, 'tasks'])->name('tasks');
    Route::get('messages', [C\CoreController::class, 'messages'])->name('messages');
    Route::post('messages', [C\CoreController::class, 'sendMessage'])->name('messages.send');
    Route::get('help', [C\CoreController::class, 'help'])->name('help');
    Route::post('locale', [C\CoreController::class, 'locale'])->name('locale');
    Route::get('profile', [C\CoreController::class, 'profile'])->name('profile');
    Route::put('profile/password', [C\CoreController::class, 'password'])->name('profile.password');
    Route::get('me', [C\CoreController::class, 'myHr'])->name('me');
    Route::put('me/details', [C\CoreController::class, 'updateMyDetails'])->name('me.details');
    Route::post('me/clock', [C\CoreController::class, 'clock'])->name('me.clock');

    // 03 People, 04 Organization, 07 Contracts & documents
    Route::get('people', [C\PeopleController::class, 'index'])->middleware('hr.can:team')->name('people.index');
    Route::get('people/{person}', [C\PeopleController::class, 'show'])->whereNumber('person')->name('people.show');
    Route::middleware('hr.can:hr.people.manage')->group(function () {
        Route::get('people/new', [C\PeopleController::class, 'create'])->name('people.create');
        Route::post('people', [C\PeopleController::class, 'store'])->name('people.store');
        Route::get('people/{person}/edit', [C\PeopleController::class, 'edit'])->name('people.edit');
        Route::put('people/{person}', [C\PeopleController::class, 'update'])->name('people.update');
        Route::post('people/{person}/status', [C\PeopleController::class, 'status'])->name('people.status');
        Route::post('people/{person}/unlink', [C\PeopleController::class, 'unlink'])->whereNumber('person')->name('people.unlink');
        Route::delete('people/{person}', [C\PeopleController::class, 'destroy'])->whereNumber('person')->name('people.destroy');
        Route::post('people/import', [C\PeopleController::class, 'import'])->name('people.import');
        Route::get('people/export', [C\PeopleController::class, 'export'])->name('people.export');
    });
    Route::post('people/{person}/salary', [C\PeopleController::class, 'salary'])->middleware('hr.can:hr.payroll.prepare')->name('people.salary');
    Route::get('org', [C\PeopleController::class, 'org'])->middleware('hr.can:hr.people.view')->name('org.index');
    Route::middleware('hr.can:hr.org.manage')->group(function () {
        Route::post('org/departments', [C\PeopleController::class, 'saveDepartment'])->name('org.departments.store');
        Route::put('org/departments/{department}', [C\PeopleController::class, 'saveDepartment'])->name('org.departments.update');
        Route::post('org/teams', [C\PeopleController::class, 'saveTeam'])->name('org.teams.store');
        Route::post('org/positions', [C\PeopleController::class, 'savePosition'])->name('org.positions.store');
        Route::post('org/manager', [C\PeopleController::class, 'assignManager'])->name('org.manager');
    });
    Route::middleware('hr.can:hr.documents')->group(function () {
        Route::get('documents', [C\PeopleController::class, 'documents'])->name('documents.index');
        Route::post('documents', [C\PeopleController::class, 'upload'])->name('documents.store');
        Route::post('documents/{document}/version', [C\PeopleController::class, 'newVersion'])->name('documents.version');
        Route::post('documents/{document}/archive', [C\PeopleController::class, 'archive'])->name('documents.archive');
        Route::post('contracts', [C\PeopleController::class, 'storeContract'])->name('contracts.store');
        Route::post('contracts/{contract}/renew', [C\PeopleController::class, 'renewContract'])->name('contracts.renew');
        Route::post('contracts/{contract}/signature', [C\PeopleController::class, 'signature'])->name('contracts.signature');
    });
    Route::get('documents/{document}/download', [C\PeopleController::class, 'download'])->name('documents.download');

    // 05 Recruitment, 06 Onboarding
    Route::middleware('hr.can:hr.recruit')->group(function () {
        Route::get('recruitment', [C\TalentController::class, 'recruitment'])->name('recruitment.index');
        Route::post('recruitment/vacancies', [C\TalentController::class, 'storeVacancy'])->name('recruitment.vacancies.store');
        Route::put('recruitment/vacancies/{vacancy}', [C\TalentController::class, 'updateVacancy'])->name('recruitment.vacancies.update');
        Route::post('recruitment/vacancies/{vacancy}/applicants', [C\TalentController::class, 'storeApplicant'])->name('recruitment.applicants.store');
        Route::get('recruitment/applicants/{applicant}', [C\TalentController::class, 'applicant'])->name('recruitment.applicants.show');
        Route::post('recruitment/applicants/{applicant}/move', [C\TalentController::class, 'move'])->name('recruitment.applicants.move');
        Route::post('recruitment/applicants/{applicant}/interview', [C\TalentController::class, 'interview'])->name('recruitment.applicants.interview');
        Route::post('recruitment/applicants/{applicant}/offer', [C\TalentController::class, 'offer'])->name('recruitment.applicants.offer');
        Route::post('recruitment/applicants/{applicant}/accept', [C\TalentController::class, 'accept'])->name('recruitment.applicants.accept');
        Route::post('recruitment/interviews/{interview}/outcome', [C\TalentController::class, 'interviewOutcome'])->name('recruitment.interviews.outcome');
    });
    Route::middleware('hr.can:hr.onboarding')->group(function () {
        Route::get('onboarding', [C\TalentController::class, 'onboarding'])->name('onboarding.index');
        Route::post('onboarding', [C\TalentController::class, 'startOnboarding'])->name('onboarding.store');
        Route::get('onboarding/{onboarding}', [C\TalentController::class, 'showOnboarding'])->whereNumber('onboarding')->name('onboarding.show');
        Route::post('onboarding/tasks/{task}', [C\TalentController::class, 'task'])->name('onboarding.task');
        Route::post('onboarding/{onboarding}/tasks', [C\TalentController::class, 'addTask'])->name('onboarding.tasks.store');
        Route::post('onboarding/{onboarding}/complete', [C\TalentController::class, 'complete'])->name('onboarding.complete');
        Route::post('onboarding/{onboarding}/probation', [C\TalentController::class, 'probation'])->name('onboarding.probation');
        Route::post('onboarding/templates', [C\TalentController::class, 'storeTemplate'])->name('onboarding.templates.store');
    });

    // 08 Attendance, 09 Shifts & overtime, 10 Leave
    Route::get('attendance', [C\TimeController::class, 'attendance'])->name('attendance.index');
    Route::get('attendance/export', [C\TimeController::class, 'exportAttendance'])->middleware('hr.can:hr.attendance.manage')->name('attendance.export');
    Route::post('attendance', [C\TimeController::class, 'record'])->middleware('hr.can:hr.attendance.manage')->name('attendance.store');
    Route::post('attendance/corrections', [C\TimeController::class, 'correction'])->name('attendance.correction');
    Route::post('attendance/timesheets', [C\TimeController::class, 'timesheet'])->name('attendance.timesheet');
    Route::get('shifts', [C\TimeController::class, 'shifts'])->name('shifts.index');
    Route::middleware('hr.can:hr.shifts.manage|team')->group(function () {
        Route::post('shifts/assign', [C\TimeController::class, 'assign'])->name('shifts.assign');
        Route::post('shifts/copy', [C\TimeController::class, 'copyWeek'])->name('shifts.copy');
    });
    Route::post('shifts/templates', [C\TimeController::class, 'storeTemplate'])->middleware('hr.can:hr.shifts.manage')->name('shifts.templates.store');
    Route::post('shifts/overtime', [C\TimeController::class, 'overtime'])->name('shifts.overtime');
    Route::get('leave', [C\TimeController::class, 'leave'])->name('leave.index');
    Route::post('leave', [C\TimeController::class, 'requestLeave'])->name('leave.store');
    Route::post('leave/{leave}/cancel', [C\TimeController::class, 'cancelLeave'])->name('leave.cancel');
    Route::middleware('hr.can:hr.leave.manage')->group(function () {
        Route::post('leave/types', [C\TimeController::class, 'storeType'])->name('leave.types.store');
        Route::put('leave/types/{type}', [C\TimeController::class, 'updateType'])->name('leave.types.update');
        Route::post('leave/balances/{balance}/adjust', [C\TimeController::class, 'adjust'])->name('leave.adjust');
        Route::post('leave/holidays', [C\TimeController::class, 'storeHoliday'])->name('leave.holidays.store');
        Route::get('leave/export', [C\TimeController::class, 'exportLeave'])->name('leave.export');
    });

    // 11 Payroll, 12 Benefits
    Route::get('payroll', [C\PayController::class, 'index'])->name('payroll.index');
    Route::get('payroll/payslip/{item}', [C\PayController::class, 'payslip'])->name('payroll.payslip');
    Route::middleware('hr.can:hr.payroll.prepare')->group(function () {
        Route::post('payroll/drafts', [C\PayController::class, 'draft'])->name('payroll.draft');
        Route::get('payroll/{period}', [C\PayController::class, 'show'])->whereNumber('period')->name('payroll.show');
        Route::post('payroll/items/{item}', [C\PayController::class, 'adjust'])->name('payroll.adjust');
        Route::post('payroll/{period}/submit', [C\PayController::class, 'submit'])->name('payroll.submit');
        Route::post('payroll/{period}/finance', [C\PayController::class, 'toFinance'])->name('payroll.finance');
        Route::post('payroll/{period}/refresh', [C\PayController::class, 'refresh'])->name('payroll.refresh');
        Route::get('payroll/{period}/export', [C\PayController::class, 'export'])->name('payroll.export');
        Route::post('payroll/groups', [C\PayController::class, 'storeGroup'])->name('payroll.groups.store');
    });
    Route::get('benefits', [C\PayController::class, 'benefits'])->name('benefits.index');
    Route::middleware('hr.can:hr.benefits')->group(function () {
        Route::post('benefits/plans', [C\PayController::class, 'storePlan'])->name('benefits.plans.store');
        Route::post('benefits/plans/{plan}/enroll', [C\PayController::class, 'enroll'])->name('benefits.enroll');
        Route::post('benefits/enrollments/{enrollment}/end', [C\PayController::class, 'endEnrollment'])->name('benefits.end');
    });

    // 13 Performance, 14 Training, 15 Cases
    Route::get('performance', [C\GrowthController::class, 'performance'])->name('performance.index');
    Route::post('performance/goals', [C\GrowthController::class, 'storeGoal'])->name('performance.goals.store');
    Route::post('performance/goals/{goal}', [C\GrowthController::class, 'updateGoal'])->name('performance.goals.update');
    Route::post('performance/reviews/{review}', [C\GrowthController::class, 'review'])->name('performance.reviews.update');
    Route::post('performance/feedback', [C\GrowthController::class, 'requestFeedback'])->name('performance.feedback.store');
    Route::post('performance/feedback/{feedback}', [C\GrowthController::class, 'giveFeedback'])->name('performance.feedback.give');
    Route::middleware('hr.can:hr.performance.manage')->group(function () {
        Route::post('performance/cycles', [C\GrowthController::class, 'storeCycle'])->name('performance.cycles.store');
        Route::post('performance/cycles/{cycle}/close', [C\GrowthController::class, 'closeCycle'])->name('performance.cycles.close');
    });
    Route::get('training', [C\GrowthController::class, 'training'])->name('training.index');
    Route::middleware('hr.can:hr.training.manage')->group(function () {
        Route::post('training/programs', [C\GrowthController::class, 'storeProgram'])->name('training.programs.store');
        Route::post('training/programs/{program}/enroll', [C\GrowthController::class, 'enroll'])->name('training.enroll');
        Route::post('training/enrollments/{enrollment}', [C\GrowthController::class, 'completeTraining'])->name('training.complete');
        Route::post('training/certificates', [C\GrowthController::class, 'storeCertificate'])->name('training.certificates.store');
        Route::post('training/skills', [C\GrowthController::class, 'storeSkill'])->name('training.skills.store');
    });
    Route::middleware('hr.can:hr.cases')->group(function () {
        Route::get('cases', [C\GrowthController::class, 'cases'])->name('cases.index');
        Route::post('cases', [C\GrowthController::class, 'openCase'])->name('cases.store');
        Route::get('cases/{case}', [C\GrowthController::class, 'showCase'])->name('cases.show');
        Route::post('cases/{case}/notes', [C\GrowthController::class, 'caseNote'])->name('cases.notes');
        Route::post('cases/{case}/assign', [C\GrowthController::class, 'assignCase'])->name('cases.assign');
        Route::post('cases/{case}/close', [C\GrowthController::class, 'closeCase'])->name('cases.close');
    });

    // 16 Approvals, 17 Assets, 18 Offboarding, 19 Announcements
    Route::get('approvals', [C\OpsController::class, 'approvals'])->name('approvals.index');
    Route::post('approvals/{approval}/decide', [C\OpsController::class, 'decide'])->name('approvals.decide');
    Route::post('approvals/{approval}/resubmit', [C\OpsController::class, 'resubmit'])->name('approvals.resubmit');
    Route::post('requests', [C\OpsController::class, 'storeRequest'])->name('requests.store');
    Route::post('delegations', [C\OpsController::class, 'delegate'])->name('delegations.store');
    Route::get('assets', [C\OpsController::class, 'assets'])->name('assets.index');
    Route::middleware('hr.can:hr.assets')->group(function () {
        Route::post('assets', [C\OpsController::class, 'storeAsset'])->name('assets.store');
        Route::post('assets/{asset}/assign', [C\OpsController::class, 'assign'])->name('assets.assign');
        Route::post('assets/{asset}/return', [C\OpsController::class, 'returnAsset'])->name('assets.return');
        Route::post('assets/{asset}/transfer', [C\OpsController::class, 'transfer'])->name('assets.transfer');
        Route::post('assets/{asset}/missing', [C\OpsController::class, 'missing'])->name('assets.missing');
    });
    Route::middleware('hr.can:hr.offboarding')->group(function () {
        Route::get('offboarding', [C\OpsController::class, 'offboarding'])->name('offboarding.index');
        Route::post('offboarding', [C\OpsController::class, 'startExit'])->name('offboarding.store');
        Route::get('offboarding/{exit}', [C\OpsController::class, 'showExit'])->name('offboarding.show');
        Route::post('offboarding/tasks/{task}', [C\OpsController::class, 'exitTask'])->name('offboarding.task');
        Route::post('offboarding/{exit}/update', [C\OpsController::class, 'updateExit'])->name('offboarding.update');
        Route::post('offboarding/{exit}/complete', [C\OpsController::class, 'completeExit'])->name('offboarding.complete');
    });
    Route::get('announcements', [C\OpsController::class, 'announcements'])->name('announcements.index');
    Route::post('announcements/{announcement}/read', [C\OpsController::class, 'read'])->name('announcements.read');
    Route::middleware('hr.can:hr.announce')->group(function () {
        Route::post('announcements', [C\OpsController::class, 'storeAnnouncement'])->name('announcements.store');
        Route::post('announcements/{announcement}/publish', [C\OpsController::class, 'publish'])->name('announcements.publish');
        Route::post('announcements/{announcement}/archive', [C\OpsController::class, 'archiveAnnouncement'])->name('announcements.archive');
    });

    // 20 Reports, 21 Policies, 22 Settings
    Route::middleware('hr.can:hr.reports')->group(function () {
        Route::get('reports', [C\AdminController::class, 'reports'])->name('reports.index');
        Route::get('reports/export/{format}', [C\AdminController::class, 'export'])->whereIn('format', ['csv', 'pdf'])->name('reports.export');
    });
    Route::get('policies', [C\AdminController::class, 'policies'])->name('policies.index');
    Route::post('policies/versions/{version}/ack', [C\AdminController::class, 'ack'])->name('policies.ack');
    Route::middleware('hr.can:hr.policies')->group(function () {
        Route::post('policies', [C\AdminController::class, 'storePolicy'])->name('policies.store');
        Route::post('policies/{policy}/versions', [C\AdminController::class, 'storeVersion'])->name('policies.versions.store');
        Route::post('policies/versions/{version}/publish', [C\AdminController::class, 'publishVersion'])->name('policies.publish');
    });
    Route::middleware('hr.can:hr.settings')->group(function () {
        Route::get('settings', [C\AdminController::class, 'settings'])->name('settings.index');
        Route::put('settings/rules', [C\AdminController::class, 'saveRules'])->name('settings.rules');
        Route::put('settings/users/{user}', [C\AdminController::class, 'role'])->name('settings.role');
        Route::post('settings/finance-test', [C\AdminController::class, 'financeTest'])->name('settings.finance');
        Route::get('settings/audit/export', [C\AdminController::class, 'exportAudit'])->name('settings.audit.export');
    });
});
