<?php

/*
|--------------------------------------------------------------------------
| Admin permissions
|--------------------------------------------------------------------------
|
| The catalogue of fine-grained permissions a "normal admin" can be granted.
|
|  - super_admin  -> implicitly has every permission (Gate::before)
|  - admin        -> only the permission keys stored on users.permissions
|  - user         -> no admin permissions
|
| Each group renders as a section on the Team member permissions form.
| "view" = can open/read the area, "manage" = can create/edit/act.
|
*/

return [

    'groups' => [

        'Catalogue' => [
            'products.view'      => 'View products & plans',
            'products.manage'    => 'Create / edit products & plans',
            'tools.view'         => 'View research tools',
            'tools.manage'       => 'Create / edit research tools',
            'scholarships.view'  => 'View scholarships',
            'scholarships.manage'=> 'Create / edit scholarships',
        ],

        'Sales & access' => [
            'orders.view'         => 'View orders',
            'orders.manage'       => 'Edit / reject / reopen orders',
            'payments.view'       => 'View payments',
            'payments.manage'     => 'Approve / reject payments',
            'payment_methods.manage' => 'Manage payment methods',
            'subscriptions.view'  => 'View subscriptions',
            'subscriptions.manage'=> 'Extend / suspend / revoke subscriptions',
            'refunds.manage'      => 'Refund a customer for unused days (ends their service)',
            'accounts.view'       => 'View shared accounts',
            'accounts.manage'     => 'Create / edit / decrypt shared accounts',
        ],

        'People & messages' => [
            'users.view'             => 'View members',
            'users.manage'           => 'Suspend / activate / delete members',
            'bulk_email.send'        => 'Send bulk emails to customers (filtered by product, purchases, country) and see how they went',
            'chat.view'              => 'Read support messages',
            'chat.manage'            => 'Reply to support messages',
            'contact_messages.view'  => 'View contact messages',
            'contact_messages.manage'=> 'Delete contact messages',
            'video_help.answer'      => 'Answer video help calls (rings on every admin page)',
        ],

        'Insights & records' => [
            'reports.view'          => 'View reports',
            'activity_logs.view'    => 'View activity logs',
            'deleted_records.view'  => 'View deleted items',
            'error_logs.view'       => 'View server error logs',
            'error_logs.manage'     => 'Resolve / clear error logs',
        ],

        'Research library' => [
            'research.view'    => 'View all research (incl. drafts & submissions)',
            'research.manage'  => 'Review, approve/reject, publish & manage categories',
        ],

        // Customers ordering research work to be done for them (not the library above).
        'Research work requests' => [
            'research_requests.view'   => 'View research work requests: board, details, files, messages & internal notes',
            'research_requests.manage' => 'Move stages, quote, assign, reply, upload drafts/finals & set up the process stages',
            'research_requests.supervise' => 'Instructor: supervise only the work assigned to them, with the student\'s name hidden (give it WITHOUT "view")',
        ],

        'Documents' => [
            'documents.manage' => 'Create, edit and share Word documents in the browser editor (WordCraft)',
        ],

        'Customer feedback' => [
            'feedback.manage' => 'Read customer feedback (problems, ideas), reply and mark it resolved',
        ],

        'Home page people' => [
            'testimonials.manage' => 'Approve customer testimonials and choose the Best of the month / year shown on the home page',
        ],

        'Learning & live rooms' => [
            'learning.view'   => 'View learning content, analytics, learner progress',
            'learning.manage' => 'Manage categories, courses, topics, videos, enrolments & instructors',
            'rooms.view'      => 'View all live rooms, participants & attendance',
            'rooms.manage'    => 'Create / start / end / delete any live room',
        ],

        'Company & tasks' => [
            'assets.view'   => 'View company assets (domains, hosting, software… and when they end)',
            'assets.manage' => 'Add / edit / renew / delete company assets',
            'tasks.manage'  => 'See and manage every task (everyone sees tasks they gave or got)',
        ],

        'System' => [
            'settings.manage'  => 'Change site settings',
            'chatbot.manage'   => 'Website chatbot: API keys, provider, model and visitor chats',
        ],

        // Must be ticked explicitly, even for older "unrestricted" admins (see AuthServiceProvider).
        'Remote support' => [
            'remote_support.control' => 'Request remote support and open a customer\'s screen (the customer must still allow it)',
        ],

        // Must be ticked explicitly, even for older "unrestricted" admins (see AuthServiceProvider).
        'Password vault' => [
            'vault.view'   => 'Open the Password vault and see / copy passwords (PIN still required)',
            'vault.manage' => 'Add / edit / delete logins in the Password vault',
        ],

        // Finance module (finance.*). Explicit-only; admins only.
        'Finance' => (require __DIR__.'/finance.php')['permissions'],

        // HR module (hr.*). Kept explicit-only: never implied by an "all permissions" admin (see App\Hr\Concerns\HasHrAccess).
        'HR' => (require __DIR__.'/hr.php')['permissions'],

        // Digital Marketing module (digital.*). Explicit-only, same as HR.
        'Digital Marketing' => (require __DIR__.'/digital.php')['permissions'],

        // Note: "Database" and "Team" are always super-admin only and cannot
        // be granted to a normal admin (see AuthServiceProvider).

    ],


    /*
    | Technical department (sees server errors). A job title on the Team screen that matches this pattern,
    | or an email listed in TECHNICAL_STAFF_EMAILS (comma separated), counts as technical staff.
    */
    'technical_job_title' => '/\b(cto|cio|ict|it|chief\s+(technology|technical|information)|information\s+technology|developer|devops|sysadmin|system\s+admin\w*|software|programmer|engineer|tech(nical)?\s+(lead|support|officer|manager|head)|technology)\b/i',
    'technical_staff_emails' => env('TECHNICAL_STAFF_EMAILS', ''),

];
