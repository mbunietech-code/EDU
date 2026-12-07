<?php

namespace App\Support;

use App\Models\Account;
use App\Models\ContactMessage;
use App\Models\FeedbackReport;
use App\Models\Payment;
use App\Models\Research;
use App\Models\ResearchRequest;
use App\Models\Testimonial;
use App\Models\User;

/**
 * Everything waiting for a person on the team, limited to what their permissions allow.
 * One place feeds the sidebar group badges and the dashboard "Needs your attention" panel,
 * and a missing table (before an alter is applied) never breaks the admin pages.
 */
class AdminAttention
{
    /** Per-app store (not static): one request, one dashboard, no counts left over for the next one. */
    private static function store(): \ArrayObject
    {
        if (! app()->bound('admin.attention.cache')) {
            app()->singleton('admin.attention.cache', fn () => new \ArrayObject);
        }

        return app('admin.attention.cache');
    }

    /** @return array<string, array{label:string, count:int, route:string, group:string, hint:string}> only entries with something waiting */
    public static function items(User $user): array
    {
        $store = self::store();
        if (isset($store[$user->id])) {
            return $store[$user->id];
        }

        $defs = [
            ['payments.view', 'payments', 'Payments to check', 'admin.payments.index', 'operations', 'Customers are waiting for approval', fn () => Payment::where('status', 'pending')->count()],
            ['chat.view', 'chat', 'Unread customer messages', 'admin.chat.index', 'operations', 'Reply while they are still online', fn () => $user->unreadChatMessagesCount()],
            ['contact_messages.view', 'contact', 'Website contact messages', 'admin.contact-messages.index', 'operations', 'From the public contact form', fn () => ContactMessage::where('is_read', false)->count()],
            ['research_requests.view', 'research', 'Research requests', 'admin.research-requests.index', 'management', 'Need a quote, a reply or a delivery', fn () => ResearchRequest::attentionCount()],
            ['research.view', 'library', 'Library items to review', 'admin.research.index', 'management', 'Waiting before they go public', fn () => Research::pendingReviewCount()],
            ['feedback.manage', 'feedback', 'New customer feedback', 'admin.feedback.index', 'management', 'Problems and ideas to read', fn () => FeedbackReport::newCount()],
            ['testimonials.manage', 'stories', 'Stories to approve', 'admin.testimonials.index', 'management', 'Shown on the home page once approved', fn () => Testimonial::where('status', 'pending')->count()],
            ['accounts.view', 'logins', 'Accounts awaiting login details', 'admin.accounts.index', 'management', 'Paid for, not yet handed over', fn () => Account::awaitingSetup()->count()],
        ];

        $out = [];
        foreach ($defs as [$permission, $key, $label, $route, $group, $hint, $count]) {
            if (! $user->can($permission)) {
                continue;
            }
            try {
                $n = (int) $count();
            } catch (\Throwable) {
                $n = 0;
            }
            if ($n > 0) {
                $out[$key] = ['label' => $label, 'count' => $n, 'route' => $route, 'group' => $group, 'hint' => $hint];
            }
        }

        return $store[$user->id] = $out;
    }

    /** Total waiting inside one sidebar group (management, operations). */
    public static function groupTotal(User $user, string $group): int
    {
        return (int) collect(self::items($user))->where('group', $group)->sum('count');
    }
}
