<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** HR module tables and the columns it adds to the finance tables. Live already gets these from database/alters/0047. */
return new class extends Migration
{
    public function up(): void
    {
        $this->createMissing('hr_announcement_reads', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('announcement_id');
            $table->unsignedBigInteger('staff_id');
            $table->timestamp('read_at')->nullable();
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamps();
            $table->unique(['announcement_id', 'staff_id']);
        });

        $this->createMissing('hr_announcements', function (Blueprint $table) {
            $table->id();
            $table->string('title', 200);
            $table->text('body');
            $table->string('audience', 20)->default('all');
            $table->string('audience_value', 60)->nullable();
            $table->string('status', 20)->default('draft');
            $table->dateTime('publish_at')->nullable();
            $table->boolean('requires_ack')->default(false);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        $this->createMissing('hr_applicants', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30);
            $table->unsignedBigInteger('vacancy_id');
            $table->string('name', 150);
            $table->string('email', 150)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('stage', 20)->default('applied');
            $table->string('source', 60)->nullable();
            $table->text('notes')->nullable();
            $table->decimal('offer_salary', 14, 2)->nullable();
            $table->date('offer_start_date')->nullable();
            $table->string('offer_status', 20)->nullable();
            $table->unsignedBigInteger('staff_id')->nullable();
            $table->date('retain_until')->nullable();
            $table->timestamps();
            $table->unique('code');
        });

        $this->createMissing('hr_approvals', function (Blueprint $table) {
            $table->id();
            $table->string('approvable_type', 40);
            $table->unsignedBigInteger('approvable_id');
            $table->string('title', 200);
            $table->string('status', 20)->default('pending');
            $table->unsignedBigInteger('requested_by')->nullable();
            $table->unsignedBigInteger('subject_staff_id')->nullable();
            $table->unsignedBigInteger('assignee_user_id')->nullable();
            $table->string('required_permission', 60)->nullable();
            $table->unsignedBigInteger('decided_by')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->unsignedBigInteger('delegated_from_user_id')->nullable();
            $table->text('comment')->nullable();
            $table->timestamps();
            $table->index(['status', 'approvable_type']);
            $table->index(['approvable_type', 'approvable_id']);
            $table->index(['assignee_user_id', 'status']);
        });

        $this->createMissing('hr_asset_assignments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('asset_id');
            $table->unsignedBigInteger('staff_id');
            $table->date('assigned_on');
            $table->date('due_back_on')->nullable();
            $table->date('returned_on')->nullable();
            $table->string('condition_out', 40)->nullable();
            $table->string('condition_in', 40)->nullable();
            $table->string('receipt_code', 30)->nullable();
            $table->unsignedBigInteger('assigned_by')->nullable();
            $table->timestamps();
        });

        $this->createMissing('hr_assets', function (Blueprint $table) {
            $table->id();
            $table->string('tag', 30);
            $table->string('name', 120);
            $table->string('category', 40);
            $table->string('serial', 80)->nullable();
            $table->string('location', 80)->nullable();
            $table->string('status', 20)->default('available');
            $table->decimal('value', 14, 2)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique('tag');
        });

        $this->createMissing('hr_attendance', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('staff_id');
            $table->date('date');
            $table->time('check_in')->nullable();
            $table->time('check_out')->nullable();
            $table->string('status', 20)->default('present');
            $table->string('source', 20)->default('manual');
            $table->text('note')->nullable();
            $table->unsignedBigInteger('recorded_by')->nullable();
            $table->timestamps();
            $table->unique(['staff_id', 'date']);
        });

        $this->createMissing('hr_attendance_corrections', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('staff_id');
            $table->date('date');
            $table->time('check_in')->nullable();
            $table->time('check_out')->nullable();
            $table->text('reason');
            $table->string('status', 20)->default('pending');
            $table->unsignedBigInteger('requested_by')->nullable();
            $table->timestamps();
        });

        $this->createMissing('hr_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_name', 150)->nullable();
            $table->string('event', 60);
            $table->string('subject_type', 60)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('summary', 255);
            $table->json('changes')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('prev_hash', 64)->nullable();
            $table->string('hash', 64);
            $table->timestamp('created_at')->nullable();
            $table->index(['subject_type', 'subject_id']);
            $table->index('event');
        });

        $this->createMissing('hr_balance_adjustments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('leave_balance_id');
            $table->decimal('days', 6, 2);
            $table->string('reason', 255);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        $this->createMissing('hr_benefit_enrollments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('plan_id');
            $table->unsignedBigInteger('staff_id');
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->string('status', 20)->default('active');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        $this->createMissing('hr_benefit_plans', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('category', 40);
            $table->string('provider', 120)->nullable();
            $table->decimal('employer_contribution', 14, 2)->default(0);
            $table->decimal('employee_contribution', 14, 2)->default(0);
            $table->json('worker_types')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $this->createMissing('hr_case_notes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('case_id');
            $table->text('note');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamps();
        });

        $this->createMissing('hr_cases', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30);
            $table->string('category', 20);
            $table->string('priority', 10)->default('medium');
            $table->unsignedBigInteger('subject_staff_id')->nullable();
            $table->text('summary');
            $table->unsignedBigInteger('owner_user_id')->nullable();
            $table->unsignedBigInteger('investigator_user_id')->nullable();
            $table->string('status', 20)->default('open');
            $table->date('due_on')->nullable();
            $table->text('resolution')->nullable();
            $table->unsignedBigInteger('opened_by')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->unique('code');
        });

        $this->createMissing('hr_certificates', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('staff_id');
            $table->string('name', 150);
            $table->string('issuer', 120)->nullable();
            $table->date('issued_on')->nullable();
            $table->date('expires_on')->nullable();
            $table->string('path', 255)->nullable();
            $table->timestamps();
        });

        $this->createMissing('hr_delegations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('from_user_id');
            $table->unsignedBigInteger('to_user_id');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('reason', 255)->nullable();
            $table->timestamps();
        });

        $this->createMissing('hr_documents', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30);
            $table->unsignedBigInteger('staff_id')->nullable();
            $table->unsignedBigInteger('contract_id')->nullable();
            $table->string('category', 40);
            $table->string('title', 200);
            $table->unsignedSmallInteger('version')->default(1);
            $table->unsignedBigInteger('previous_id')->nullable();
            $table->string('path', 255)->nullable();
            $table->string('original_name', 255)->nullable();
            $table->unsignedInteger('size')->default(0);
            $table->date('expires_on')->nullable();
            $table->boolean('confidential')->default(false);
            $table->string('status', 20)->default('active');
            $table->unsignedBigInteger('uploaded_by')->nullable();
            $table->timestamps();
            $table->unique('code');
        });

        $this->createMissing('hr_events', function (Blueprint $table) {
            $table->id();
            $table->string('title', 200);
            $table->string('type', 30)->default('event');
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->string('time_label', 40)->nullable();
            $table->string('visibility', 20)->default('public');
            $table->unsignedBigInteger('staff_id')->nullable();
            $table->text('description')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->index('starts_on');
        });

        $this->createMissing('hr_exit_cases', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30);
            $table->unsignedBigInteger('staff_id');
            $table->string('exit_type', 30);
            $table->date('notice_date')->nullable();
            $table->date('last_day');
            $table->text('reason')->nullable();
            $table->string('status', 20)->default('open');
            $table->text('exit_interview')->nullable();
            $table->decimal('final_settlement', 14, 2)->nullable();
            $table->boolean('finance_verified')->default(false);
            $table->text('exception_note')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->unique('code');
        });

        $this->createMissing('hr_exit_tasks', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('exit_case_id');
            $table->string('area', 20);
            $table->string('title', 200);
            $table->boolean('mandatory')->default(true);
            $table->string('status', 20)->default('pending');
            $table->unsignedBigInteger('completed_by')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        $this->createMissing('hr_feedback', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('about_staff_id');
            $table->unsignedBigInteger('from_user_id')->nullable();
            $table->unsignedBigInteger('requested_by')->nullable();
            $table->text('body')->nullable();
            $table->string('status', 20)->default('requested');
            $table->timestamps();
        });

        $this->createMissing('hr_goals', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('staff_id');
            $table->unsignedBigInteger('cycle_id')->nullable();
            $table->string('title', 200);
            $table->string('kpi', 200)->nullable();
            $table->unsignedTinyInteger('progress')->default(0);
            $table->unsignedTinyInteger('weight')->default(0);
            $table->date('due_on')->nullable();
            $table->string('status', 20)->default('on_track');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        $this->createMissing('hr_interviews', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('applicant_id');
            $table->dateTime('scheduled_at');
            $table->string('panel', 255)->nullable();
            $table->string('mode', 30)->default('in_person');
            $table->string('outcome', 20)->nullable();
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        $this->createMissing('hr_leave_balances', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('staff_id');
            $table->unsignedBigInteger('leave_type_id');
            $table->unsignedSmallInteger('year');
            $table->decimal('entitled', 6, 2)->default(0);
            $table->decimal('adjusted', 6, 2)->default(0);
            $table->decimal('taken', 6, 2)->default(0);
            $table->timestamps();
            $table->unique(['staff_id', 'leave_type_id', 'year']);
        });

        $this->createMissing('hr_leave_requests', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30);
            $table->unsignedBigInteger('staff_id');
            $table->unsignedBigInteger('leave_type_id');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->decimal('days', 6, 2);
            $table->text('reason')->nullable();
            $table->string('status', 20)->default('pending');
            $table->unsignedBigInteger('requested_by')->nullable();
            $table->timestamps();
            $table->unique('code');
            $table->index(['staff_id', 'starts_on']);
        });

        $this->createMissing('hr_leave_types', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20);
            $table->string('name', 80);
            $table->decimal('days_per_year', 6, 2)->default(0);
            $table->boolean('paid')->default(true);
            $table->json('worker_types')->nullable();
            $table->boolean('requires_document')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique('code');
        });

        $this->createMissing('hr_messages', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('from_user_id');
            $table->unsignedBigInteger('to_user_id');
            $table->string('subject', 200);
            $table->text('body');
            $table->string('link', 255)->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->index(['to_user_id', 'read_at']);
        });

        $this->createMissing('hr_onboarding_tasks', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('onboarding_id');
            $table->string('title', 200);
            $table->string('owner', 30)->default('hr');
            $table->unsignedBigInteger('assignee_user_id')->nullable();
            $table->date('due_on')->nullable();
            $table->boolean('mandatory')->default(true);
            $table->string('status', 20)->default('pending');
            $table->unsignedBigInteger('completed_by')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        $this->createMissing('hr_onboarding_template_tasks', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('template_id');
            $table->string('title', 200);
            $table->string('owner', 30)->default('hr');
            $table->unsignedSmallInteger('due_days')->default(3);
            $table->boolean('mandatory')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        $this->createMissing('hr_onboarding_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('worker_type', 20);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $this->createMissing('hr_onboardings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('staff_id');
            $table->unsignedBigInteger('template_id')->nullable();
            $table->unsignedBigInteger('applicant_id')->nullable();
            $table->date('start_date');
            $table->date('due_date');
            $table->string('status', 20)->default('in_progress');
            $table->date('probation_end_date')->nullable();
            $table->string('probation_outcome', 20)->nullable();
            $table->text('probation_notes')->nullable();
            $table->unsignedBigInteger('probation_reviewed_by')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        $this->createMissing('hr_overtime_requests', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('staff_id');
            $table->date('date');
            $table->decimal('hours', 5, 2);
            $table->text('reason');
            $table->string('status', 20)->default('pending');
            $table->unsignedBigInteger('requested_by')->nullable();
            $table->unsignedBigInteger('payroll_period_id')->nullable();
            $table->timestamps();
        });

        $this->createMissing('hr_pay_groups', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->json('worker_types')->nullable();
            $table->string('frequency', 20)->default('monthly');
            $table->string('pay_basis', 20)->default('salary');
            $table->boolean('statutory')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        $this->createMissing('hr_policies', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20);
            $table->string('title', 150);
            $table->string('category', 40)->nullable();
            $table->timestamps();
            $table->unique('code');
        });

        $this->createMissing('hr_policy_acks', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('policy_version_id');
            $table->unsignedBigInteger('staff_id');
            $table->timestamp('acknowledged_at');
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();
            $table->unique(['policy_version_id', 'staff_id']);
        });

        $this->createMissing('hr_policy_versions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('policy_id');
            $table->string('version', 10);
            $table->date('effective_on');
            $table->text('body');
            $table->string('status', 20)->default('draft');
            $table->boolean('requires_ack')->default(true);
            $table->unsignedBigInteger('published_by')->nullable();
            $table->timestamps();
        });

        $this->createMissing('hr_public_holidays', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->string('name', 120);
            $table->timestamps();
            $table->unique('date');
        });

        $this->createMissing('hr_requests', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30);
            $table->unsignedBigInteger('staff_id');
            $table->string('type', 30);
            $table->string('subject', 200);
            $table->text('details')->nullable();
            $table->string('status', 20)->default('pending');
            $table->unsignedBigInteger('requested_by')->nullable();
            $table->timestamps();
            $table->unique('code');
        });

        $this->createMissing('hr_review_cycles', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->date('review_due_on');
            $table->string('status', 20)->default('open');
            $table->timestamps();
        });

        $this->createMissing('hr_reviews', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('cycle_id');
            $table->unsignedBigInteger('staff_id');
            $table->unsignedBigInteger('reviewer_user_id')->nullable();
            $table->unsignedTinyInteger('self_score')->nullable();
            $table->unsignedTinyInteger('manager_score')->nullable();
            $table->text('self_comment')->nullable();
            $table->text('manager_comment')->nullable();
            $table->string('status', 20)->default('pending');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->unique(['cycle_id', 'staff_id']);
        });

        $this->createMissing('hr_salary_changes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('staff_id');
            $table->decimal('old_basic', 14, 2)->default(0);
            $table->decimal('new_basic', 14, 2);
            $table->decimal('old_allowances', 14, 2)->default(0);
            $table->decimal('new_allowances', 14, 2)->default(0);
            $table->date('effective_from');
            $table->text('reason');
            $table->string('status', 20)->default('pending');
            $table->unsignedBigInteger('requested_by')->nullable();
            $table->timestamps();
        });

        $this->createMissing('hr_sequences', function (Blueprint $table) {
            $table->id();
            $table->string('prefix', 20);
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('last_number')->default(0);
            $table->timestamps();
            $table->unique(['prefix', 'year']);
        });

        $this->createMissing('hr_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 80);
            $table->text('value')->nullable();
            $table->timestamps();
            $table->unique('key');
        });

        $this->createMissing('hr_shift_assignments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('staff_id');
            $table->date('date');
            $table->unsignedBigInteger('shift_template_id')->nullable();
            $table->string('label', 20);
            $table->time('starts_at')->nullable();
            $table->time('ends_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->unique(['staff_id', 'date']);
        });

        $this->createMissing('hr_shift_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60);
            $table->string('code', 10);
            $table->time('starts_at');
            $table->time('ends_at');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $this->createMissing('hr_staff_skills', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('staff_id');
            $table->string('skill', 80);
            $table->unsignedTinyInteger('level')->default(1);
            $table->timestamps();
            $table->unique(['staff_id', 'skill']);
        });

        $this->createMissing('hr_teams', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('finance_department_id')->nullable();
            $table->string('name', 120);
            $table->unsignedBigInteger('lead_staff_id')->nullable();
            $table->text('description')->nullable();
            $table->timestamps();
        });

        $this->createMissing('hr_timesheets', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('staff_id');
            $table->date('week_start');
            $table->decimal('hours', 6, 2)->default(0);
            $table->decimal('overtime_hours', 6, 2)->default(0);
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('draft');
            $table->unsignedBigInteger('submitted_by')->nullable();
            $table->timestamps();
            $table->unique(['staff_id', 'week_start']);
        });

        $this->createMissing('hr_training_enrollments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('program_id');
            $table->unsignedBigInteger('staff_id');
            $table->string('status', 20)->default('enrolled');
            $table->date('completed_on')->nullable();
            $table->unsignedTinyInteger('score')->nullable();
            $table->timestamps();
            $table->unique(['program_id', 'staff_id']);
        });

        $this->createMissing('hr_training_programs', function (Blueprint $table) {
            $table->id();
            $table->string('title', 150);
            $table->string('category', 40);
            $table->string('level', 20)->default('optional');
            $table->json('mandatory_for')->nullable();
            $table->date('due_on')->nullable();
            $table->string('provider', 120)->nullable();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $this->createMissing('hr_vacancies', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30);
            $table->string('title', 150);
            $table->unsignedBigInteger('finance_department_id')->nullable();
            $table->unsignedBigInteger('finance_position_id')->nullable();
            $table->string('worker_type', 20)->default('employee');
            $table->unsignedSmallInteger('openings')->default(1);
            $table->date('closes_on')->nullable();
            $table->text('description')->nullable();
            $table->string('status', 20)->default('open');
            $table->unsignedBigInteger('hiring_manager_user_id')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->unique('code');
        });

        $this->addMissing('finance_departments', [
            'head_staff_id' => fn (Blueprint $table) => $table->unsignedBigInteger('head_staff_id')->nullable(),
            'parent_id' => fn (Blueprint $table) => $table->unsignedBigInteger('parent_id')->nullable(),
        ]);

        $this->addMissing('finance_positions', [
            'reports_to_position_id' => fn (Blueprint $table) => $table->unsignedBigInteger('reports_to_position_id')->nullable(),
        ]);

        $this->addMissing('finance_staff_contracts', [
            'version' => fn (Blueprint $table) => $table->unsignedSmallInteger('version')->default(1),
            'previous_contract_id' => fn (Blueprint $table) => $table->unsignedBigInteger('previous_contract_id')->nullable(),
            'signature_status' => fn (Blueprint $table) => $table->string('signature_status', 20)->default('not_requested'),
            'signed_at' => fn (Blueprint $table) => $table->timestamp('signed_at')->nullable(),
        ]);

        $this->addMissing('finance_payroll_periods', [
            'hr_reference' => fn (Blueprint $table) => $table->string('hr_reference', 80)->nullable(),
            'hr_submitted_by' => fn (Blueprint $table) => $table->unsignedBigInteger('hr_submitted_by')->nullable(),
            'hr_submitted_at' => fn (Blueprint $table) => $table->timestamp('hr_submitted_at')->nullable(),
            'return_reason' => fn (Blueprint $table) => $table->text('return_reason')->nullable(),
            'hr_version' => fn (Blueprint $table) => $table->unsignedSmallInteger('hr_version')->default(1),
            'hr_approved_by' => fn (Blueprint $table) => $table->unsignedBigInteger('hr_approved_by')->nullable(),
            'hr_approved_at' => fn (Blueprint $table) => $table->timestamp('hr_approved_at')->nullable(),
            'finance_sync_status' => fn (Blueprint $table) => $table->string('finance_sync_status', 30)->nullable(),
            'finance_sync_message' => fn (Blueprint $table) => $table->string('finance_sync_message', 255)->nullable(),
        ]);
    }

    public function down(): void
    {
        // Left in place: on live these belong to database/alters/0047 and hold real data.
    }

    private function createMissing(string $name, Closure $definition): void
    {
        if (! Schema::hasTable($name)) {
            Schema::create($name, $definition);
        }
    }

    /** @param array<string, Closure> $columns */
    private function addMissing(string $table, array $columns): void
    {
        foreach ($columns as $name => $add) {
            if (! Schema::hasColumn($table, $name)) {
                Schema::table($table, fn (Blueprint $blueprint) => $add($blueprint));
            }
        }
    }
};
