<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Digital Marketing module tables. Live already gets these from database/alters/0048. */
return new class extends Migration
{
    public function up(): void
    {
        $this->createMissing('dm_approvals', function (Blueprint $table) {
            $table->id();
            $table->string('approvable_type', 20);
            $table->unsignedBigInteger('approvable_id');
            $table->string('title', 200);
            $table->string('status', 20)->default('pending');
            $table->unsignedBigInteger('requested_by')->nullable();
            $table->unsignedBigInteger('decided_by')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->text('comment')->nullable();
            $table->boolean('self_approved')->default(false);
            $table->timestamps();
            $table->index(['approvable_type', 'approvable_id']);
            $table->index('status');
        });

        $this->createMissing('dm_assets', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30);
            $table->string('folder', 60)->default('Media');
            $table->string('title', 200);
            $table->string('kind', 20)->default('image');
            $table->string('path', 255)->nullable();
            $table->string('original_name', 255)->nullable();
            $table->string('mime', 100)->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->json('tags')->nullable();
            $table->string('usage_rights', 255)->nullable();
            $table->date('license_expires_on')->nullable();
            $table->unsignedBigInteger('owner_user_id')->nullable();
            $table->unsignedSmallInteger('version')->default(1);
            $table->unsignedBigInteger('previous_id')->nullable();
            $table->string('status', 20)->default('active');
            $table->timestamps();
            $table->unique('code');
        });

        $this->createMissing('dm_audit_logs', function (Blueprint $table) {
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

        $this->createMissing('dm_budget_lines', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('campaign_id');
            $table->unsignedBigInteger('channel_id')->nullable();
            $table->date('month');
            $table->decimal('planned', 14, 2);
            $table->timestamps();
        });

        $this->createMissing('dm_budget_requests', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30);
            $table->unsignedBigInteger('campaign_id')->nullable();
            $table->string('title', 200);
            $table->decimal('amount', 14, 2);
            $table->date('needed_by')->nullable();
            $table->text('purpose')->nullable();
            $table->string('status', 20)->default('draft');
            $table->string('finance_number', 40)->nullable();
            $table->string('finance_status', 30)->nullable();
            $table->string('message', 255)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->unique('code');
        });

        $this->createMissing('dm_campaigns', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30);
            $table->string('name', 150);
            $table->string('objective', 30);
            $table->string('status', 20)->default('draft');
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->json('channel_ids')->nullable();
            $table->decimal('budget_planned', 14, 2)->default(0);
            $table->string('target_kpi', 30)->nullable();
            $table->decimal('target_value', 14, 2)->nullable();
            $table->unsignedBigInteger('owner_user_id')->nullable();
            $table->json('team_user_ids')->nullable();
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('duplicated_from_id')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->unique('code');
        });

        $this->createMissing('dm_channels', function (Blueprint $table) {
            $table->id();
            $table->string('platform', 20);
            $table->string('name', 120);
            $table->string('handle', 120)->nullable();
            $table->string('profile_url', 255)->nullable();
            $table->string('status', 20)->default('manual');
            $table->unsignedInteger('followers')->default(0);
            $table->unsignedBigInteger('owner_user_id')->nullable();
            $table->json('access_user_ids')->nullable();
            $table->text('connection_note')->nullable();
            $table->timestamp('last_sync_at')->nullable();
            $table->timestamps();
        });

        $this->createMissing('dm_content_items', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30);
            $table->string('kind', 20);
            $table->string('title', 200);
            $table->text('body')->nullable();
            $table->unsignedBigInteger('campaign_id')->nullable();
            $table->string('platform', 20)->nullable();
            $table->unsignedBigInteger('owner_user_id')->nullable();
            $table->string('status', 20)->default('draft');
            $table->unsignedSmallInteger('version')->default(1);
            $table->timestamps();
            $table->unique('code');
        });

        $this->createMissing('dm_content_versions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('content_item_id');
            $table->unsignedSmallInteger('version');
            $table->string('title', 200);
            $table->text('body')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamp('created_at')->nullable();
        });

        $this->createMissing('dm_conversation_replies', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('conversation_id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('kind', 10)->default('reply');
            $table->text('body');
            $table->timestamp('created_at')->nullable();
        });

        $this->createMissing('dm_conversations', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30);
            $table->unsignedBigInteger('channel_id')->nullable();
            $table->string('kind', 20)->default('comment');
            $table->string('author', 150);
            $table->text('body');
            $table->string('sentiment', 10)->default('neutral');
            $table->string('priority', 10)->default('normal');
            $table->string('status', 20)->default('open');
            $table->unsignedBigInteger('assigned_to')->nullable();
            $table->json('tags')->nullable();
            $table->dateTime('received_at');
            $table->dateTime('sla_due_at')->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->unique('code');
            $table->index(['status', 'sla_due_at']);
        });

        $this->createMissing('dm_events', function (Blueprint $table) {
            $table->id();
            $table->string('title', 200);
            $table->string('kind', 20)->default('milestone');
            $table->date('date');
            $table->unsignedBigInteger('campaign_id')->nullable();
            $table->timestamps();
        });

        $this->createMissing('dm_lead_activities', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('lead_id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('kind', 20)->default('note');
            $table->text('body');
            $table->timestamp('created_at')->nullable();
        });

        $this->createMissing('dm_leads', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30);
            $table->string('name', 150);
            $table->string('phone', 40)->nullable();
            $table->string('email', 150)->nullable();
            $table->unsignedBigInteger('channel_id')->nullable();
            $table->string('source_label', 60)->nullable();
            $table->unsignedBigInteger('campaign_id')->nullable();
            $table->string('interest', 150)->nullable();
            $table->string('stage', 20)->default('new');
            $table->unsignedBigInteger('assigned_to')->nullable();
            $table->decimal('value', 14, 2)->nullable();
            $table->boolean('consent')->default(false);
            $table->timestamp('consent_at')->nullable();
            $table->string('consent_source', 120)->nullable();
            $table->date('next_follow_up_on')->nullable();
            $table->date('retain_until')->nullable();
            $table->timestamp('converted_at')->nullable();
            $table->string('lost_reason', 255)->nullable();
            $table->text('notes')->nullable();
            $table->boolean('anonymised')->default(false);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->unique('code');
            $table->index('stage');
        });

        $this->createMissing('dm_metrics', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->unsignedBigInteger('channel_id');
            $table->unsignedBigInteger('post_id')->nullable();
            $table->unsignedBigInteger('campaign_id')->nullable();
            $table->unsignedBigInteger('reach')->default(0);
            $table->unsignedBigInteger('impressions')->default(0);
            $table->unsignedBigInteger('engagements')->default(0);
            $table->unsignedBigInteger('clicks')->default(0);
            $table->unsignedBigInteger('conversions')->default(0);
            $table->unsignedInteger('followers')->nullable();
            $table->string('source', 20)->default('manual');
            $table->unsignedBigInteger('entered_by')->nullable();
            $table->timestamps();
            $table->index(['date', 'channel_id']);
        });

        $this->createMissing('dm_notification_prefs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('type', 40);
            $table->boolean('enabled')->default(true);
            $table->unique(['user_id', 'type']);
        });

        $this->createMissing('dm_notifications', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('type', 40);
            $table->string('severity', 10)->default('info');
            $table->string('title', 200);
            $table->text('body')->nullable();
            $table->string('link', 255)->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'read_at']);
        });

        $this->createMissing('dm_post_versions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('post_id');
            $table->unsignedSmallInteger('version');
            $table->text('caption')->nullable();
            $table->string('hashtags', 500)->nullable();
            $table->string('note', 255)->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamp('created_at')->nullable();
        });

        $this->createMissing('dm_posts', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30);
            $table->string('title', 200);
            $table->text('caption')->nullable();
            $table->string('hashtags', 500)->nullable();
            $table->unsignedBigInteger('campaign_id')->nullable();
            $table->unsignedBigInteger('asset_id')->nullable();
            $table->json('channel_ids')->nullable();
            $table->dateTime('scheduled_at')->nullable();
            $table->string('status', 20)->default('draft');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->boolean('self_approved')->default(false);
            $table->timestamp('published_at')->nullable();
            $table->string('published_url', 255)->nullable();
            $table->text('failure_reason')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->unsignedSmallInteger('version')->default(1);
            $table->timestamps();
            $table->unique('code');
            $table->index(['status', 'scheduled_at']);
        });

        $this->createMissing('dm_report_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('type', 20);
            $table->json('filters')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        $this->createMissing('dm_sequences', function (Blueprint $table) {
            $table->id();
            $table->string('prefix', 12);
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('last_number')->default(0);
            $table->unique(['prefix', 'year']);
        });

        $this->createMissing('dm_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 60);
            $table->text('value')->nullable();
            $table->timestamps();
            $table->unique('key');
        });

        $this->createMissing('dm_spend', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30);
            $table->unsignedBigInteger('campaign_id')->nullable();
            $table->unsignedBigInteger('channel_id')->nullable();
            $table->date('date');
            $table->decimal('amount', 14, 2);
            $table->string('description', 255);
            $table->string('reference', 120)->nullable();
            $table->string('status', 20)->default('recorded');
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->string('reconciled_reference', 120)->nullable();
            $table->timestamp('reconciled_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->unique('code');
        });

        $this->createMissing('dm_task_comments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('task_id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->text('body');
            $table->timestamp('created_at')->nullable();
        });

        $this->createMissing('dm_tasks', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30);
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->unsignedBigInteger('assignee_id')->nullable();
            $table->string('status', 20)->default('todo');
            $table->string('priority', 10)->default('normal');
            $table->date('due_on')->nullable();
            $table->unsignedBigInteger('campaign_id')->nullable();
            $table->unsignedBigInteger('post_id')->nullable();
            $table->json('checklist')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->unique('code');
        });

        $this->createMissing('dm_vendor_bills', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30);
            $table->unsignedBigInteger('campaign_id')->nullable();
            $table->string('supplier_name', 150);
            $table->date('bill_date');
            $table->date('due_date')->nullable();
            $table->json('lines');
            $table->decimal('total', 14, 2);
            $table->string('status', 20)->default('draft');
            $table->string('finance_reference', 40)->nullable();
            $table->string('message', 255)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->unique('code');
        });
    }

    public function down(): void
    {
        // Left in place: on live these belong to database/alters/0048 and hold real data.
    }

    private function createMissing(string $name, Closure $definition): void
    {
        if (! Schema::hasTable($name)) {
            Schema::create($name, $definition);
        }
    }
};
