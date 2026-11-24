<?php

/*
| MbunieHub Digital Marketing (blueprint v1.0, Nov 2026). Permission keys are
| stored in users.permissions like every other main-site key.
*/

return [
    'permissions' => [
        'digital.access' => 'Open Digital Marketing',
        'digital.content.create' => 'Create drafts (posts, content, assets)',
        'digital.content.approve' => 'Approve content',
        'digital.publish' => 'Publish and schedule posts',
        'digital.campaigns.manage' => 'Activate, pause and close campaigns',
        'digital.campaigns.draft' => 'Draft campaigns',
        'digital.analytics.all' => 'View all analytics (otherwise assigned campaigns only)',
        'digital.spend' => 'Record and approve marketing spend',
        'digital.budget' => 'Request budgets and send bills to Finance',
        'digital.leads' => 'Work leads and inquiries',
        'digital.leads.export' => 'Export leads (personal data)',
        'digital.community' => 'Answer the audience inbox',
        'digital.channels' => 'Manage social accounts',
        'digital.team' => 'Manage team access and assign tasks to others',
        'digital.reports' => 'Reports and exports',
        'digital.settings' => 'Settings and audit log',
    ],

    // Blueprint p.20 role matrix. Today one DMO; officers when the team grows.
    'roles' => [
        'dmo' => [
            'label' => 'Digital Marketing Officer / Manager',
            'description' => 'Creates, approves (self-approval logged), schedules and publishes; runs campaigns; approves marketing spend; manages team access.',
            'permissions' => ['digital.access', 'digital.content.create', 'digital.content.approve', 'digital.publish', 'digital.campaigns.manage',
                'digital.campaigns.draft', 'digital.analytics.all', 'digital.spend', 'digital.budget', 'digital.leads', 'digital.leads.export',
                'digital.community', 'digital.channels', 'digital.team', 'digital.reports', 'digital.settings'],
        ],
        'digital_officer' => [
            'label' => 'Digital Officer',
            'description' => 'Drafts content and campaigns and submits for review; cannot approve or publish; analytics for assigned campaigns; leads without export.',
            'permissions' => ['digital.access', 'digital.content.create', 'digital.campaigns.draft', 'digital.leads', 'digital.community', 'digital.reports'],
        ],
        'marketing_viewer' => [
            'label' => 'Executive viewer',
            'description' => 'Dashboard, analytics and reports only.',
            'permissions' => ['digital.access', 'digital.analytics.all', 'digital.reports'],
        ],
    ],

    'platforms' => [
        'facebook' => 'Facebook', 'instagram' => 'Instagram', 'tiktok' => 'TikTok', 'youtube' => 'YouTube', 'linkedin' => 'LinkedIn', 'x' => 'X', 'whatsapp' => 'WhatsApp Business',
    ],

    // Caption limits used by the studio preview (characters).
    'caption_limits' => ['facebook' => 63206, 'instagram' => 2200, 'tiktok' => 2200, 'youtube' => 5000, 'linkedin' => 3000, 'x' => 280, 'whatsapp' => 1024],

    'post_statuses' => [
        'draft' => 'Draft', 'in_review' => 'In review', 'changes_requested' => 'Changes requested', 'approved' => 'Approved',
        'scheduled' => 'Scheduled', 'published' => 'Published', 'failed' => 'Failed', 'archived' => 'Archived',
    ],

    'lead_stages' => ['new' => 'New', 'contacted' => 'Contacted', 'qualified' => 'Qualified', 'proposal' => 'Proposal', 'won' => 'Converted', 'lost' => 'Lost'],

    'apps' => [
        'Admin panel' => '/admin',
        'HR' => '/hr',
        'Finance' => '/admin/finance',
    ],

    // Sidebar (blueprint p.03), 16 modules in collapsible groups.
    'groups' => [
        'Overview' => [
            ['no' => '01', 'key' => 'dashboard', 'label' => 'Dashboard', 'route' => 'dm.dashboard', 'icon' => 'squares', 'perm' => null],
        ],
        'Content' => [
            ['no' => '02', 'key' => 'channels', 'label' => 'Social Media Accounts', 'route' => 'dm.channels.index', 'icon' => 'globe', 'perm' => null],
            ['no' => '03', 'key' => 'calendar', 'label' => 'Content Calendar', 'route' => 'dm.calendar', 'icon' => 'calendar', 'perm' => 'digital.content.create'],
            ['no' => '04', 'key' => 'studio', 'label' => 'Content Studio', 'route' => 'dm.studio.index', 'icon' => 'pencil', 'perm' => 'digital.content.create'],
            ['no' => '05', 'key' => 'posts', 'label' => 'Post Management', 'route' => 'dm.posts.index', 'icon' => 'send', 'perm' => 'digital.content.create'],
        ],
        'Growth' => [
            ['no' => '06', 'key' => 'campaigns', 'label' => 'Campaign Management', 'route' => 'dm.campaigns.index', 'icon' => 'megaphone', 'perm' => null],
            ['no' => '07', 'key' => 'budgets', 'label' => 'Ads Budgets & Spend', 'route' => 'dm.budgets.index', 'icon' => 'banknotes', 'perm' => 'digital.spend|digital.budget'],
            ['no' => '08', 'key' => 'community', 'label' => 'Audience & Community', 'route' => 'dm.community.index', 'icon' => 'chat', 'perm' => 'digital.community'],
            ['no' => '09', 'key' => 'leads', 'label' => 'Leads & Inquiries', 'route' => 'dm.leads.index', 'icon' => 'users', 'perm' => 'digital.leads'],
            ['no' => '10', 'key' => 'analytics', 'label' => 'Analytics & Insights', 'route' => 'dm.analytics', 'icon' => 'chart', 'perm' => null],
        ],
        'Operations' => [
            ['no' => '11', 'key' => 'tasks', 'label' => 'Team & Task Management', 'route' => 'dm.tasks.index', 'icon' => 'tasks', 'perm' => 'digital.content.create'],
            ['no' => '12', 'key' => 'approvals', 'label' => 'Approvals & Workflow', 'route' => 'dm.approvals.index', 'icon' => 'check', 'perm' => 'digital.content.create'],
            ['no' => '13', 'key' => 'reports', 'label' => 'Reports & Exports', 'route' => 'dm.reports.index', 'icon' => 'report', 'perm' => 'digital.reports'],
            ['no' => '14', 'key' => 'assets', 'label' => 'Brand & Digital Assets', 'route' => 'dm.assets.index', 'icon' => 'cube', 'perm' => null],
            ['no' => '15', 'key' => 'notifications', 'label' => 'Notifications & Activity', 'route' => 'dm.notifications', 'icon' => 'bell', 'perm' => null],
            ['no' => '16', 'key' => 'settings', 'label' => 'Settings & Integrations', 'route' => 'dm.settings.index', 'icon' => 'cog', 'perm' => 'digital.settings'],
        ],
    ],
];
