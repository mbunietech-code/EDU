<?php

namespace App\Providers;

use App\Models\User;
use App\Models\Product;
use App\Models\Plan;
use App\Models\Account;
use App\Models\LearningCourse;
use App\Models\LearningRoom;
use App\Models\LearningVideo;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Subscription;
use App\Policies\UserPolicy;
use App\Policies\ProductPolicy;
use App\Policies\PlanPolicy;
use App\Policies\AccountPolicy;
use App\Policies\LearningCoursePolicy;
use App\Policies\LearningRoomPolicy;
use App\Policies\LearningVideoPolicy;
use App\Policies\OrderPolicy;
use App\Policies\PaymentPolicy;
use App\Policies\SubscriptionPolicy;
use App\Support\Permissions;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AuthServiceProvider extends ServiceProvider
{
    protected array $policies = [
        User::class => UserPolicy::class,
        Product::class => ProductPolicy::class,
        Plan::class => PlanPolicy::class,
        Account::class => AccountPolicy::class,
        Order::class => OrderPolicy::class,
        Payment::class => PaymentPolicy::class,
        Subscription::class => SubscriptionPolicy::class,
        LearningCourse::class => LearningCoursePolicy::class,
        LearningVideo::class => LearningVideoPolicy::class,
        LearningRoom::class => LearningRoomPolicy::class,
    ];

    public function boot(): void
    {
        // Explicit model → policy map (auto-discovery would find most of
        // these by name, but being explicit keeps the mapping greppable).
        foreach ($this->policies as $model => $policy) {
            Gate::policy($model, $policy);
        }

        Gate::define('admin-access', fn (User $user) => $user->is_admin);

        // Super admins bypass every permission check.
        // Except the technical ones (server errors), which only technical staff get.
        Gate::before(fn (User $user, string $ability) => in_array($ability, Permissions::TECHNICAL, true) ? null : ($user->isSuperAdmin() ? true : null));

        // One gate per fine-grained admin permission.
        foreach (Permissions::keys() as $key) {
            Gate::define($key, fn (User $user) => $user->hasPermission($key));
        }

        // Learning (ROOM): the Teaching Studio is open to instructors and to
        // staff who oversee rooms or lessons; the trash to content managers.
        Gate::define('learning.studio', fn (User $user) => $user->canAccessStudio());
        Gate::define('learning.trash', fn (User $user) => $user->hasPermission('learning.manage') || $user->hasPermission('rooms.manage'));

        // These two are ALWAYS super-admin only — never grantable to a
        // normal admin, not even via the "unrestricted" (null) fallback.
        Gate::define('database.access', fn (User $user) => $user->isSuperAdmin());
        Gate::define('team.manage', fn (User $user) => $user->isSuperAdmin());
        Gate::define('ai.access', fn (User $user) => $user->isSuperAdmin());
        // Mbunie VPN dashboard (customers, payments, who is online) — super admin only.
        Gate::define('vpn.view', fn (User $user) => $user->isSuperAdmin());
        Gate::define('vpn.manage', fn (User $user) => $user->isSuperAdmin());

        // Password vault: only admins it was explicitly given to (super admins via
        // Gate::before). An admin with no permission list ("unrestricted") does NOT
        // get it, and manage needs view too.
        $explicit = fn (User $user, string $key) => $user->is_admin && is_array($user->permissions) && in_array($key, $user->permissions, true);
        // Controlling a customer's computer is explicit in the same way.
        Gate::define('remote_support.control', fn (User $user) => $explicit($user, 'remote_support.control'));

        Gate::define('vault.view', fn (User $user) => $explicit($user, 'vault.view'));
        Gate::define('vault.manage', fn (User $user) => $explicit($user, 'vault.view') && $explicit($user, 'vault.manage'));
    }
}
