<?php

/*
| MbunieHub HR module. Keys live in users.permissions (same column as the
| main site). super_admin has every key. Line managers are detected from the
| people directory (finance_staff.manager_staff_id), not from a key.
*/

return [

    'permissions' => [
        'hr.access' => 'Open the HR workspace (self-service at minimum)',
        'hr.people.view' => 'See every person record (not salary)',
        'hr.people.manage' => 'Add / edit people, change status, bulk import',
        'hr.org.manage' => 'Departments, teams, positions, reporting lines',
        'hr.recruit' => 'Vacancies, applicants, interviews, offers',
        'hr.onboarding' => 'Onboarding checklists and probation reviews',
        'hr.documents' => 'Contracts and HR documents (incl. confidential)',
        'hr.attendance.manage' => 'Attendance logs, corrections, timesheets',
        'hr.shifts.manage' => 'Shift planner and overtime',
        'hr.leave.manage' => 'Leave types, balances, holidays; approve any leave',
        'hr.payroll.prepare' => 'Prepare payroll drafts and pay groups',
        'hr.payroll.approve' => 'Approve HR payroll drafts and salary changes (never own)',
        'hr.salary.view' => 'See salaries and pay detail (explicit grant only)',
        'hr.benefits' => 'Benefit plans and enrolments',
        'hr.performance.manage' => 'Review cycles, goals and appraisals for everyone',
        'hr.training.manage' => 'Programs, enrolments, certificates',
        'hr.cases' => 'Grievance / discipline / welfare cases (restricted)',
        'hr.assets' => 'Asset register and assignments',
        'hr.offboarding' => 'Exit cases and clearances',
        'hr.announce' => 'Announcements and policy publishing',
        'hr.reports' => 'HR reports and analytics',
        'hr.policies' => 'Policy library and compliance evidence',
        'hr.settings' => 'Roles, workflows, rules, master data, integrations',
    ],

    // Blueprint p.27 access matrix.
    'roles' => [
        'hr_manager' => [
            'label' => 'HR Manager',
            'description' => 'HR scope: edit records, authorised salary data, approve leave and HR payroll drafts, case-scoped access.',
            'permissions' => ['hr.access', 'hr.people.view', 'hr.people.manage', 'hr.org.manage', 'hr.recruit', 'hr.onboarding', 'hr.documents',
                'hr.attendance.manage', 'hr.shifts.manage', 'hr.leave.manage', 'hr.payroll.prepare', 'hr.payroll.approve', 'hr.salary.view',
                'hr.benefits', 'hr.performance.manage', 'hr.training.manage', 'hr.cases', 'hr.assets', 'hr.offboarding', 'hr.announce',
                'hr.reports', 'hr.policies', 'hr.settings'],
        ],
        'hr_officer' => [
            'label' => 'HR Officer',
            'description' => 'Assigned people, scoped edits, prepares payroll (no approval), no salary data unless granted, no cases.',
            'permissions' => ['hr.access', 'hr.people.view', 'hr.people.manage', 'hr.recruit', 'hr.onboarding', 'hr.documents', 'hr.attendance.manage',
                'hr.shifts.manage', 'hr.leave.manage', 'hr.payroll.prepare', 'hr.benefits', 'hr.training.manage', 'hr.assets', 'hr.offboarding',
                'hr.announce', 'hr.reports', 'hr.policies'],
        ],
        'line_manager' => [
            'label' => 'Line Manager',
            'description' => 'Sees own team, approves team leave, overtime, corrections and timesheets, reviews team performance.',
            'permissions' => ['hr.access'],
        ],
        'employee' => [
            'label' => 'Employee self-service',
            'description' => 'Own profile, own attendance and leave, own payslips, requests, announcements and policies.',
            'permissions' => ['hr.access'],
        ],
        'executive' => [
            'label' => 'Executive (summary)',
            'description' => 'Dashboard and HR reports only.',
            'permissions' => ['hr.access', 'hr.reports'],
        ],
    ],

    'worker_types' => [
        'employee' => 'Employee', 'contractor' => 'Contractor', 'freelancer' => 'Freelancer',
        'intern' => 'Intern', 'volunteer' => 'Volunteer', 'tutor' => 'Tutor / trainer',
    ],

    // Other MbunieHub systems for the department switcher (navbar 12).
    'apps' => [
        'Admin panel' => '/admin',
        'Finance' => '/admin/finance',
    ],

    // Sidebar (blueprint p.03), grouped.
    'groups' => [
        'Overview' => [
            ['no' => '01', 'key' => 'dashboard', 'label' => 'Dashboard', 'route' => 'hr.dashboard', 'icon' => 'squares', 'perm' => null],
            ['no' => '02', 'key' => 'calendar', 'label' => 'HR Calendar', 'route' => 'hr.calendar', 'icon' => 'calendar', 'perm' => null],
        ],
        'People & organization' => [
            ['no' => '03', 'key' => 'people', 'label' => 'People Management', 'route' => 'hr.people.index', 'icon' => 'users', 'perm' => 'team'],
            ['no' => '04', 'key' => 'org', 'label' => 'Organization Structure', 'route' => 'hr.org.index', 'icon' => 'building', 'perm' => 'hr.people.view'],
            ['no' => '05', 'key' => 'recruitment', 'label' => 'Recruitment Management', 'route' => 'hr.recruitment.index', 'icon' => 'search', 'perm' => 'hr.recruit'],
            ['no' => '06', 'key' => 'onboarding', 'label' => 'Onboarding & Probation', 'route' => 'hr.onboarding.index', 'icon' => 'check', 'perm' => 'hr.onboarding'],
            ['no' => '07', 'key' => 'documents', 'label' => 'Contracts & Documents', 'route' => 'hr.documents.index', 'icon' => 'document', 'perm' => 'hr.documents'],
        ],
        'Time, pay & benefits' => [
            ['no' => '08', 'key' => 'attendance', 'label' => 'Attendance & Timesheets', 'route' => 'hr.attendance.index', 'icon' => 'clock', 'perm' => null],
            ['no' => '09', 'key' => 'shifts', 'label' => 'Shifts & Overtime', 'route' => 'hr.shifts.index', 'icon' => 'refresh', 'perm' => null],
            ['no' => '10', 'key' => 'leave', 'label' => 'Leave & Holidays', 'route' => 'hr.leave.index', 'icon' => 'sun', 'perm' => null],
            ['no' => '11', 'key' => 'payroll', 'label' => 'Payroll & Compensation', 'route' => 'hr.payroll.index', 'icon' => 'payroll', 'perm' => null],
            ['no' => '12', 'key' => 'benefits', 'label' => 'Benefits Management', 'route' => 'hr.benefits.index', 'icon' => 'shield', 'perm' => null],
        ],
        'Performance & wellbeing' => [
            ['no' => '13', 'key' => 'performance', 'label' => 'Performance Management', 'route' => 'hr.performance.index', 'icon' => 'chart', 'perm' => null],
            ['no' => '14', 'key' => 'training', 'label' => 'Training & Development', 'route' => 'hr.training.index', 'icon' => 'book', 'perm' => null],
            ['no' => '15', 'key' => 'cases', 'label' => 'People Relations & Discipline', 'route' => 'hr.cases.index', 'icon' => 'scale', 'perm' => 'hr.cases'],
        ],
        'HR operations' => [
            ['no' => '16', 'key' => 'approvals', 'label' => 'Requests & Approvals', 'route' => 'hr.approvals.index', 'icon' => 'inbox', 'perm' => null],
            ['no' => '17', 'key' => 'assets', 'label' => 'Asset Assignments', 'route' => 'hr.assets.index', 'icon' => 'cube', 'perm' => null],
            ['no' => '18', 'key' => 'offboarding', 'label' => 'Offboarding Management', 'route' => 'hr.offboarding.index', 'icon' => 'logout', 'perm' => 'hr.offboarding'],
            ['no' => '19', 'key' => 'announcements', 'label' => 'Announcements', 'route' => 'hr.announcements.index', 'icon' => 'megaphone', 'perm' => null],
            ['no' => '20', 'key' => 'reports', 'label' => 'HR Reports & Analytics', 'route' => 'hr.reports.index', 'icon' => 'report', 'perm' => 'hr.reports'],
        ],
        'Administration' => [
            ['no' => '21', 'key' => 'policies', 'label' => 'HR Policies & Compliance', 'route' => 'hr.policies.index', 'icon' => 'lock', 'perm' => null],
            ['no' => '22', 'key' => 'settings', 'label' => 'HR Settings', 'route' => 'hr.settings.index', 'icon' => 'cog', 'perm' => 'hr.settings'],
        ],
    ],

    'escalation_days' => 3,
];
