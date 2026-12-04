<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Finance ledger tables and the columns it adds to the older finance tables. Live already gets these from database/alters/0049. */
return new class extends Migration
{
    public function up(): void
    {
        $this->createMissing('finance_gl_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20);
            $table->string('name', 150);
            $table->string('type', 20);
            $table->string('subtype', 40)->nullable();
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->boolean('is_postable')->default(true);
            $table->boolean('is_active')->default(true);
            $table->string('system_key', 60)->nullable();
            $table->text('description')->nullable();
            $table->timestamps();
            $table->unique('code');
            $table->unique('system_key');
            $table->index(['type', 'is_active']);
        });

        $this->createMissing('finance_fiscal_periods', function (Blueprint $table) {
            $table->id();
            $table->string('name', 40);
            $table->unsignedSmallInteger('fiscal_year');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('status', 20)->default('open');
            $table->unsignedBigInteger('closed_by')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->text('close_note')->nullable();
            $table->timestamps();
            $table->unique(['starts_on', 'ends_on']);
        });

        $this->createMissing('finance_journal_entries', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30);
            $table->date('entry_date');
            $table->unsignedBigInteger('fiscal_period_id')->nullable();
            $table->string('memo', 255);
            $table->string('source_type', 60)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('reference', 120)->nullable();
            $table->string('status', 20)->default('draft');
            $table->decimal('total', 16, 2)->default(0);
            $table->string('currency', 3)->default('TZS');
            $table->boolean('is_manual')->default(false);
            $table->unsignedBigInteger('reversal_of_id')->nullable();
            $table->unsignedBigInteger('reversed_by_entry_id')->nullable();
            $table->text('reversal_reason')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();
            $table->unique('number');
            $table->index(['source_type', 'source_id']);
            $table->index(['status', 'entry_date']);
        });

        $this->createMissing('finance_journal_lines', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('journal_entry_id');
            $table->unsignedBigInteger('gl_account_id');
            $table->decimal('debit', 16, 2)->default(0);
            $table->decimal('credit', 16, 2)->default(0);
            $table->string('description', 255)->nullable();
            $table->unsignedBigInteger('money_account_id')->nullable();
            $table->unsignedBigInteger('finance_department_id')->nullable();
            $table->string('party_type', 30)->nullable();
            $table->unsignedBigInteger('party_id')->nullable();
            $table->timestamps();
            $table->index(['gl_account_id', 'journal_entry_id']);
            $table->index('money_account_id');
        });

        $this->createMissing('finance_currencies', function (Blueprint $table) {
            $table->id();
            $table->string('code', 3);
            $table->string('name', 60);
            $table->decimal('rate_to_base', 18, 6)->default(1);
            $table->boolean('is_base')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique('code');
        });

        $this->createMissing('finance_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 80);
            $table->text('value')->nullable();
            $table->timestamps();
            $table->unique('key');
        });

        $this->createMissing('finance_sequences', function (Blueprint $table) {
            $table->id();
            $table->string('prefix', 20);
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('last_number')->default(0);
            $table->timestamps();
            $table->unique(['prefix', 'year']);
        });

        $this->createMissing('finance_attachments', function (Blueprint $table) {
            $table->id();
            $table->string('attachable_type', 60);
            $table->unsignedBigInteger('attachable_id');
            $table->string('path', 255);
            $table->string('original_name', 255);
            $table->string('mime', 100)->nullable();
            $table->unsignedInteger('size')->default(0);
            $table->unsignedBigInteger('uploaded_by')->nullable();
            $table->timestamps();
            $table->index(['attachable_type', 'attachable_id']);
        });

        $this->createMissing('finance_approval_rules', function (Blueprint $table) {
            $table->id();
            $table->string('document_type', 40);
            $table->decimal('min_amount', 16, 2)->default(0);
            $table->decimal('max_amount', 16, 2)->nullable();
            $table->string('approver_permission', 60)->default('finance.approve');
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['document_type', 'is_active']);
        });

        $this->createMissing('finance_spending_limits', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('document_type', 40)->default('*');
            $table->decimal('max_amount', 16, 2);
            $table->timestamps();
            $table->unique(['user_id', 'document_type']);
        });

        $this->createMissing('finance_approvals', function (Blueprint $table) {
            $table->id();
            $table->string('approvable_type', 40);
            $table->unsignedBigInteger('approvable_id');
            $table->string('title', 200);
            $table->decimal('amount', 16, 2)->default(0);
            $table->string('status', 20)->default('pending');
            $table->string('required_permission', 60)->default('finance.approve');
            $table->unsignedBigInteger('requested_by')->nullable();
            $table->timestamp('requested_at')->nullable();
            $table->unsignedBigInteger('decided_by')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->text('comment')->nullable();
            $table->boolean('escalated')->default(false);
            $table->timestamps();
            $table->index(['status', 'approvable_type']);
            $table->index(['approvable_type', 'approvable_id']);
        });

        $this->createMissing('finance_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_name', 150)->nullable();
            $table->string('event', 60);
            $table->string('subject_type', 60)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('summary', 255);
            $table->json('changes')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->string('prev_hash', 64)->nullable();
            $table->string('hash', 64);
            $table->timestamp('created_at')->nullable();
            $table->index(['subject_type', 'subject_id']);
            $table->index('event');
        });

        $this->createMissing('finance_control_exceptions', function (Blueprint $table) {
            $table->id();
            $table->string('type', 60);
            $table->string('severity', 10)->default('medium');
            $table->string('message', 255);
            $table->string('subject_type', 60)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('status', 20)->default('open');
            $table->unsignedBigInteger('resolved_by')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->text('resolution')->nullable();
            $table->timestamps();
            $table->index(['status', 'type']);
        });

        $this->createMissing('finance_tax_codes', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20);
            $table->string('name', 100);
            $table->string('kind', 20);
            $table->decimal('rate', 7, 4)->default(0);
            $table->string('applies_to', 20)->default('both');
            $table->unsignedBigInteger('gl_account_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique('code');
        });

        $this->createMissing('finance_suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20);
            $table->string('name', 150);
            $table->string('contact_person', 120)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('tin', 40)->nullable();
            $table->string('vrn', 40)->nullable();
            $table->string('address', 255)->nullable();
            $table->unsignedSmallInteger('payment_terms_days')->default(30);
            $table->string('bank_name', 120)->nullable();
            $table->text('bank_account_number')->nullable();
            $table->string('bank_account_name', 150)->nullable();
            $table->string('mobile_money', 40)->nullable();
            $table->unsignedBigInteger('default_expense_account_id')->nullable();
            $table->string('status', 20)->default('active');
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->unique('code');
        });

        $this->createMissing('finance_supplier_bank_changes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('supplier_id');
            $table->string('bank_name', 120)->nullable();
            $table->text('bank_account_number')->nullable();
            $table->string('bank_account_name', 150)->nullable();
            $table->string('mobile_money', 40)->nullable();
            $table->text('reason')->nullable();
            $table->string('status', 20)->default('pending_approval');
            $table->unsignedBigInteger('requested_by')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
        });

        $this->createMissing('finance_purchase_requests', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30);
            $table->string('title', 200);
            $table->unsignedBigInteger('finance_department_id')->nullable();
            $table->unsignedBigInteger('supplier_id')->nullable();
            $table->date('needed_by')->nullable();
            $table->decimal('estimated_total', 16, 2)->default(0);
            $table->text('justification')->nullable();
            $table->string('status', 20)->default('draft');
            $table->unsignedBigInteger('requested_by')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
            $table->unique('number');
        });

        $this->createMissing('finance_purchase_request_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('purchase_request_id');
            $table->string('description', 255);
            $table->decimal('quantity', 12, 2)->default(1);
            $table->decimal('unit_cost', 16, 2)->default(0);
            $table->decimal('line_total', 16, 2)->default(0);
            $table->timestamps();
        });

        $this->createMissing('finance_purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30);
            $table->unsignedBigInteger('purchase_request_id')->nullable();
            $table->unsignedBigInteger('supplier_id');
            $table->date('order_date');
            $table->date('expected_date')->nullable();
            $table->decimal('subtotal', 16, 2)->default(0);
            $table->decimal('tax_total', 16, 2)->default(0);
            $table->decimal('total', 16, 2)->default(0);
            $table->string('status', 20)->default('draft');
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
            $table->unique('number');
        });

        $this->createMissing('finance_purchase_order_lines', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('purchase_order_id');
            $table->string('description', 255);
            $table->unsignedBigInteger('gl_account_id')->nullable();
            $table->decimal('quantity', 12, 2)->default(1);
            $table->decimal('received_quantity', 12, 2)->default(0);
            $table->decimal('unit_cost', 16, 2)->default(0);
            $table->unsignedBigInteger('tax_code_id')->nullable();
            $table->decimal('tax_amount', 16, 2)->default(0);
            $table->decimal('line_total', 16, 2)->default(0);
            $table->timestamps();
        });

        $this->createMissing('finance_goods_receipts', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30);
            $table->unsignedBigInteger('purchase_order_id');
            $table->date('received_on');
            $table->text('notes')->nullable();
            $table->json('lines')->nullable();
            $table->unsignedBigInteger('received_by')->nullable();
            $table->timestamps();
            $table->unique('number');
        });

        $this->createMissing('finance_bills', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30);
            $table->string('supplier_invoice_number', 80)->nullable();
            $table->unsignedBigInteger('supplier_id');
            $table->unsignedBigInteger('purchase_order_id')->nullable();
            $table->unsignedBigInteger('finance_department_id')->nullable();
            $table->date('bill_date');
            $table->date('due_date');
            $table->string('currency', 3)->default('TZS');
            $table->decimal('subtotal', 16, 2)->default(0);
            $table->decimal('tax_total', 16, 2)->default(0);
            $table->decimal('withholding_total', 16, 2)->default(0);
            $table->decimal('total', 16, 2)->default(0);
            $table->decimal('amount_paid', 16, 2)->default(0);
            $table->string('status', 20)->default('draft');
            $table->string('source_system', 40)->nullable();
            $table->string('source_reference', 80)->nullable();
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->unsignedBigInteger('journal_entry_id')->nullable();
            $table->timestamps();
            $table->unique('number');
            $table->index(['status', 'due_date']);
        });

        $this->createMissing('finance_bill_lines', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('bill_id');
            $table->string('description', 255);
            $table->unsignedBigInteger('gl_account_id');
            $table->decimal('quantity', 12, 2)->default(1);
            $table->decimal('unit_cost', 16, 2)->default(0);
            $table->unsignedBigInteger('tax_code_id')->nullable();
            $table->decimal('tax_amount', 16, 2)->default(0);
            $table->unsignedBigInteger('withholding_code_id')->nullable();
            $table->decimal('withholding_amount', 16, 2)->default(0);
            $table->decimal('line_total', 16, 2)->default(0);
            $table->timestamps();
        });

        $this->createMissing('finance_payment_batches', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30);
            $table->unsignedBigInteger('money_account_id');
            $table->date('payment_date');
            $table->decimal('total', 16, 2)->default(0);
            $table->string('status', 20)->default('draft');
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->unsignedBigInteger('released_by')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->timestamps();
            $table->unique('number');
        });

        $this->createMissing('finance_bill_payments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('bill_id');
            $table->unsignedBigInteger('payment_batch_id')->nullable();
            $table->unsignedBigInteger('money_account_id')->nullable();
            $table->decimal('amount', 16, 2);
            $table->date('paid_on')->nullable();
            $table->string('reference', 120)->nullable();
            $table->string('status', 20)->default('scheduled');
            $table->unsignedBigInteger('journal_entry_id')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        $this->createMissing('finance_customers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20);
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('name', 150);
            $table->string('type', 20)->default('individual');
            $table->string('email', 150)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('tin', 40)->nullable();
            $table->string('address', 255)->nullable();
            $table->unsignedSmallInteger('payment_terms_days')->default(14);
            $table->decimal('credit_limit', 16, 2)->nullable();
            $table->string('status', 20)->default('active');
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->unique('code');
        });

        $this->createMissing('finance_quotes', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30);
            $table->unsignedBigInteger('customer_id');
            $table->date('quote_date');
            $table->date('valid_until')->nullable();
            $table->decimal('subtotal', 16, 2)->default(0);
            $table->decimal('tax_total', 16, 2)->default(0);
            $table->decimal('total', 16, 2)->default(0);
            $table->string('status', 20)->default('draft');
            $table->unsignedBigInteger('invoice_id')->nullable();
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->unique('number');
        });

        $this->createMissing('finance_invoices', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30);
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('quote_id')->nullable();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->date('issue_date');
            $table->date('due_date');
            $table->string('currency', 3)->default('TZS');
            $table->decimal('subtotal', 16, 2)->default(0);
            $table->decimal('tax_total', 16, 2)->default(0);
            $table->decimal('total', 16, 2)->default(0);
            $table->decimal('amount_paid', 16, 2)->default(0);
            $table->decimal('credited', 16, 2)->default(0);
            $table->string('status', 20)->default('draft');
            $table->timestamp('sent_at')->nullable();
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('issued_by')->nullable();
            $table->unsignedBigInteger('journal_entry_id')->nullable();
            $table->timestamps();
            $table->unique('number');
            $table->index(['status', 'due_date']);
        });

        $this->createMissing('finance_document_lines', function (Blueprint $table) {
            $table->id();
            $table->string('document_type', 20);
            $table->unsignedBigInteger('document_id');
            $table->unsignedBigInteger('product_id')->nullable();
            $table->string('description', 255);
            $table->unsignedBigInteger('gl_account_id')->nullable();
            $table->decimal('quantity', 12, 2)->default(1);
            $table->decimal('unit_price', 16, 2)->default(0);
            $table->unsignedBigInteger('tax_code_id')->nullable();
            $table->decimal('tax_amount', 16, 2)->default(0);
            $table->decimal('line_total', 16, 2)->default(0);
            $table->timestamps();
            $table->index(['document_type', 'document_id']);
        });

        $this->createMissing('finance_invoice_payments', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30);
            $table->unsignedBigInteger('invoice_id');
            $table->unsignedBigInteger('money_account_id');
            $table->decimal('amount', 16, 2);
            $table->date('received_on');
            $table->string('method', 40)->nullable();
            $table->string('reference', 120)->nullable();
            $table->unsignedBigInteger('installment_id')->nullable();
            $table->unsignedBigInteger('journal_entry_id')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->unique('number');
        });

        $this->createMissing('finance_credit_notes', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30);
            $table->unsignedBigInteger('invoice_id');
            $table->date('issue_date');
            $table->decimal('amount', 16, 2);
            $table->decimal('tax_amount', 16, 2)->default(0);
            $table->text('reason');
            $table->string('status', 20)->default('pending_approval');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->unsignedBigInteger('journal_entry_id')->nullable();
            $table->timestamps();
            $table->unique('number');
        });

        $this->createMissing('finance_installments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('invoice_id');
            $table->unsignedSmallInteger('sequence');
            $table->date('due_date');
            $table->decimal('amount', 16, 2);
            $table->decimal('amount_paid', 16, 2)->default(0);
            $table->string('status', 20)->default('open');
            $table->timestamps();
        });

        $this->createMissing('finance_reminders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('invoice_id');
            $table->string('channel', 20)->default('email');
            $table->text('message');
            $table->string('status', 20)->default('logged');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        $this->createMissing('finance_expense_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->unsignedBigInteger('gl_account_id');
            $table->boolean('requires_receipt')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique('name');
        });

        $this->createMissing('finance_recurring_expenses', function (Blueprint $table) {
            $table->id();
            $table->string('label', 200);
            $table->unsignedBigInteger('expense_category_id');
            $table->unsignedBigInteger('finance_department_id')->nullable();
            $table->unsignedBigInteger('money_account_id')->nullable();
            $table->unsignedBigInteger('supplier_id')->nullable();
            $table->decimal('amount', 16, 2);
            $table->string('frequency', 20)->default('monthly');
            $table->date('next_due_on');
            $table->date('ends_on')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        $this->createMissing('finance_budgets', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->unsignedSmallInteger('fiscal_year');
            $table->unsignedBigInteger('finance_department_id')->nullable();
            $table->unsignedSmallInteger('version')->default(1);
            $table->decimal('total', 16, 2)->default(0);
            $table->string('status', 20)->default('draft');
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
        });

        $this->createMissing('finance_budget_lines', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('budget_id');
            $table->unsignedBigInteger('gl_account_id');
            $table->json('months');
            $table->decimal('annual_amount', 16, 2)->default(0);
            $table->timestamps();
        });

        $this->createMissing('finance_budget_revisions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('budget_id');
            $table->unsignedBigInteger('gl_account_id');
            $table->unsignedTinyInteger('month')->nullable();
            $table->decimal('change_amount', 16, 2);
            $table->text('reason');
            $table->string('status', 20)->default('pending_approval');
            $table->unsignedBigInteger('requested_by')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
        });

        $this->createMissing('finance_budget_requests', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30);
            $table->string('source_system', 40);
            $table->string('source_reference', 80)->nullable();
            $table->unsignedBigInteger('finance_department_id')->nullable();
            $table->string('title', 200);
            $table->decimal('amount', 16, 2);
            $table->date('needed_by')->nullable();
            $table->text('purpose')->nullable();
            $table->string('requested_by_name', 150)->nullable();
            $table->string('status', 20)->default('pending_approval');
            $table->unsignedBigInteger('gl_account_id')->nullable();
            $table->unsignedBigInteger('budget_id')->nullable();
            $table->unsignedBigInteger('decided_by')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->timestamps();
            $table->unique('number');
            $table->unique(['source_system', 'source_reference']);
        });

        $this->createMissing('finance_bank_statements', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('money_account_id');
            $table->date('period_start');
            $table->date('period_end');
            $table->decimal('opening_balance', 16, 2)->default(0);
            $table->decimal('closing_balance', 16, 2)->default(0);
            $table->string('status', 20)->default('open');
            $table->string('source_file', 255)->nullable();
            $table->unsignedBigInteger('imported_by')->nullable();
            $table->unsignedBigInteger('closed_by')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->text('close_note')->nullable();
            $table->timestamps();
        });

        $this->createMissing('finance_bank_statement_lines', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('bank_statement_id');
            $table->date('txn_date');
            $table->string('description', 255);
            $table->string('reference', 120)->nullable();
            $table->decimal('amount', 16, 2);
            $table->string('status', 20)->default('unmatched');
            $table->unsignedBigInteger('journal_line_id')->nullable();
            $table->text('note')->nullable();
            $table->unsignedBigInteger('matched_by')->nullable();
            $table->timestamp('matched_at')->nullable();
            $table->timestamps();
            $table->index(['bank_statement_id', 'status']);
        });

        $this->createMissing('finance_tax_obligations', function (Blueprint $table) {
            $table->id();
            $table->string('tax_type', 30);
            $table->string('authority', 80);
            $table->string('period_label', 40);
            $table->date('period_start');
            $table->date('period_end');
            $table->date('due_date');
            $table->decimal('amount', 16, 2)->default(0);
            $table->string('status', 20)->default('draft');
            $table->unsignedBigInteger('liability_account_id')->nullable();
            $table->unsignedBigInteger('money_account_id')->nullable();
            $table->string('filing_reference', 120)->nullable();
            $table->unsignedBigInteger('prepared_by')->nullable();
            $table->unsignedBigInteger('verified_by')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('filed_at')->nullable();
            $table->unsignedBigInteger('journal_entry_id')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['status', 'due_date']);
        });

        $this->createMissing('finance_integration_keys', function (Blueprint $table) {
            $table->id();
            $table->string('system', 40);
            $table->string('label', 120);
            $table->string('key_prefix', 12);
            $table->string('key_hash', 64);
            $table->json('scopes');
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_used_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->unique('key_hash');
        });

        $this->addMissing('finance_money_accounts', [
            'gl_account_id' => fn (Blueprint $table) => $table->unsignedBigInteger('gl_account_id')->nullable(),
            'currency' => fn (Blueprint $table) => $table->string('currency', 3)->default('TZS'),
            'provider' => fn (Blueprint $table) => $table->string('provider', 80)->nullable(),
            'branch' => fn (Blueprint $table) => $table->string('branch', 120)->nullable(),
            'opening_journal_id' => fn (Blueprint $table) => $table->unsignedBigInteger('opening_journal_id')->nullable(),
        ]);

        $this->addMissing('finance_money_transfers', [
            'status' => fn (Blueprint $table) => $table->string('status', 20)->default('posted'),
            'journal_entry_id' => fn (Blueprint $table) => $table->unsignedBigInteger('journal_entry_id')->nullable(),
            'approved_by' => fn (Blueprint $table) => $table->unsignedBigInteger('approved_by')->nullable(),
        ]);

        $this->addMissing('finance_capital_entries', [
            'movement_type' => fn (Blueprint $table) => $table->string('movement_type', 30)->nullable(),
            'status' => fn (Blueprint $table) => $table->string('status', 20)->default('legacy'),
            'reference' => fn (Blueprint $table) => $table->string('reference', 120)->nullable(),
            'owner_name' => fn (Blueprint $table) => $table->string('owner_name', 150)->nullable(),
            'journal_entry_id' => fn (Blueprint $table) => $table->unsignedBigInteger('journal_entry_id')->nullable(),
            'approved_by' => fn (Blueprint $table) => $table->unsignedBigInteger('approved_by')->nullable(),
            'approved_at' => fn (Blueprint $table) => $table->timestamp('approved_at')->nullable(),
        ]);

        $this->addMissing('finance_loan_repayments', [
            'journal_entry_id' => fn (Blueprint $table) => $table->unsignedBigInteger('journal_entry_id')->nullable(),
        ]);

        $this->addMissing('finance_expenses', [
            'number' => fn (Blueprint $table) => $table->string('number', 30)->nullable(),
            'status' => fn (Blueprint $table) => $table->string('status', 20)->default('legacy'),
            'payment_mode' => fn (Blueprint $table) => $table->string('payment_mode', 20)->nullable(),
            'expense_category_id' => fn (Blueprint $table) => $table->unsignedBigInteger('expense_category_id')->nullable(),
            'gl_account_id' => fn (Blueprint $table) => $table->unsignedBigInteger('gl_account_id')->nullable(),
            'finance_department_id' => fn (Blueprint $table) => $table->unsignedBigInteger('finance_department_id')->nullable(),
            'claimant_user_id' => fn (Blueprint $table) => $table->unsignedBigInteger('claimant_user_id')->nullable(),
            'tax_code_id' => fn (Blueprint $table) => $table->unsignedBigInteger('tax_code_id')->nullable(),
            'tax_amount' => fn (Blueprint $table) => $table->decimal('tax_amount', 14, 2)->default(0),
            'reference' => fn (Blueprint $table) => $table->string('reference', 120)->nullable(),
            'receipt_verified_by' => fn (Blueprint $table) => $table->unsignedBigInteger('receipt_verified_by')->nullable(),
            'receipt_verified_at' => fn (Blueprint $table) => $table->timestamp('receipt_verified_at')->nullable(),
            'approved_by' => fn (Blueprint $table) => $table->unsignedBigInteger('approved_by')->nullable(),
            'approved_at' => fn (Blueprint $table) => $table->timestamp('approved_at')->nullable(),
            'journal_entry_id' => fn (Blueprint $table) => $table->unsignedBigInteger('journal_entry_id')->nullable(),
            'payment_journal_id' => fn (Blueprint $table) => $table->unsignedBigInteger('payment_journal_id')->nullable(),
            'recurring_expense_id' => fn (Blueprint $table) => $table->unsignedBigInteger('recurring_expense_id')->nullable(),
        ]);

        $this->addMissing('finance_payroll_periods', [
            'hr_reference' => fn (Blueprint $table) => $table->string('hr_reference', 80)->nullable(),
            'hr_submitted_by' => fn (Blueprint $table) => $table->unsignedBigInteger('hr_submitted_by')->nullable(),
            'hr_submitted_at' => fn (Blueprint $table) => $table->timestamp('hr_submitted_at')->nullable(),
            'reviewed_by' => fn (Blueprint $table) => $table->unsignedBigInteger('reviewed_by')->nullable(),
            'reviewed_at' => fn (Blueprint $table) => $table->timestamp('reviewed_at')->nullable(),
            'approved_by' => fn (Blueprint $table) => $table->unsignedBigInteger('approved_by')->nullable(),
            'paid_by' => fn (Blueprint $table) => $table->unsignedBigInteger('paid_by')->nullable(),
            'money_account_id' => fn (Blueprint $table) => $table->unsignedBigInteger('money_account_id')->nullable(),
            'payment_reference' => fn (Blueprint $table) => $table->string('payment_reference', 120)->nullable(),
            'return_reason' => fn (Blueprint $table) => $table->text('return_reason')->nullable(),
            'journal_entry_id' => fn (Blueprint $table) => $table->unsignedBigInteger('journal_entry_id')->nullable(),
            'payment_journal_id' => fn (Blueprint $table) => $table->unsignedBigInteger('payment_journal_id')->nullable(),
        ]);

        $this->addMissing('finance_statutory_returns', [
            'money_account_id' => fn (Blueprint $table) => $table->unsignedBigInteger('money_account_id')->nullable(),
            'journal_entry_id' => fn (Blueprint $table) => $table->unsignedBigInteger('journal_entry_id')->nullable(),
        ]);
    }

    public function down(): void
    {
        // Left in place: on live these belong to database/alters/0049 and hold real data.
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
