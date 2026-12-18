<?php

namespace App\Services;

use App\Models\Subscription;
use App\Models\Account;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Support\Facades\DB;

class ReportService
{
    /** "year, month" columns of created_at (MySQL in production, SQLite in tests). */
    private function yearMonth(): string
    {
        return DB::connection()->getDriverName() === 'sqlite'
            ? "CAST(strftime('%Y', created_at) AS INTEGER) as year, CAST(strftime('%m', created_at) AS INTEGER) as month"
            : 'YEAR(created_at) as year, MONTH(created_at) as month';
    }

    /**
     * Approved payments per product and per research tool since $months ago.
     *
     * @return array{products: array<int,float>, tools: array<int,float>}
     */
    public function getRevenueByItem(int $months = 12): array
    {
        $startDate = now(config('app.timezone'))->subMonths($months)->startOfMonth();
        $base = fn () => Payment::query()
            ->join('orders', 'orders.id', '=', 'payments.order_id')
            ->where('payments.status', 'approved')
            ->whereDate('payments.created_at', '>=', $startDate);

        return [
            'products' => $base()->whereNotNull('orders.product_id')->groupBy('orders.product_id')
                ->selectRaw('orders.product_id as id, SUM(payments.amount) as total')->pluck('total', 'id')
                ->map(fn ($v) => (float) $v)->all(),
            'tools' => $base()->whereNotNull('orders.tool_id')->groupBy('orders.tool_id')
                ->selectRaw('orders.tool_id as id, SUM(payments.amount) as total')->pluck('total', 'id')
                ->map(fn ($v) => (float) $v)->all(),
        ];
    }

    /** A customer with no confirmed order for this many days should be followed up. */
    public const FOLLOW_UP_DAYS = 30;

    public const CUSTOMER_SORTS = ['total' => 'Most spent', 'orders' => 'Most orders', 'recent' => 'Bought recently', 'first' => 'First to buy'];

    /** Confirmed orders placed by real customers: not admins, not our own accounts. */
    private function customerOrders()
    {
        return Order::query()
            ->where('status', 'confirmed')
            ->whereHas('user', fn ($q) => $q->where('is_admin', false)
                ->whereNotIn('email', (array) config('reports.not_customers', [])));
    }

    /**
     * Customers ranked by their confirmed orders (staff accounts left out),
     * optionally only those placed in the last $days days.
     *
     * @return array{first: ?Order, customers: \Illuminate\Contracts\Pagination\LengthAwarePaginator, summary: array{customers:int,total:float,repeat:int,follow_up:int}}
     */
    public function getValuableCustomers(int $days = 0, string $sort = 'total'): array
    {
        $base = fn () => $this->customerOrders()
            ->when($days > 0, fn ($q) => $q->where('created_at', '>=', now()->subDays($days)))
            ->groupBy('user_id')
            ->selectRaw('user_id, COUNT(*) as orders_count, SUM(amount) as total, MIN(created_at) as first_at, MAX(created_at) as last_at');

        $all = $base()->toBase()->get();
        $quietSince = now()->subDays(self::FOLLOW_UP_DAYS)->toDateTimeString();

        [$column, $direction] = ['total' => ['total', 'desc'], 'orders' => ['orders_count', 'desc'], 'recent' => ['last_at', 'desc'], 'first' => ['first_at', 'asc']][$sort] ?? ['total', 'desc'];

        // The very first customer, whatever period is being looked at.
        $first = $this->customerOrders()->with('user:id,name,email,phone')
            ->orderBy('created_at')->orderBy('id')->first();

        return [
            'first' => $first,
            'customers' => $base()->with('user:id,name,email,phone')
                ->orderBy($column, $direction)->orderByDesc('total')->orderBy('user_id')
                ->paginate(25)->withQueryString(),
            'summary' => [
                'customers' => $all->count(),
                'total' => (float) $all->sum('total'),
                'repeat' => $all->where('orders_count', '>', 1)->count(),
                'follow_up' => $all->where('last_at', '<', $quietSince)->count(),
            ],
        ];
    }

    public function getRevenueReport(int $months = 12): array
    {
        $startDate = now(config('app.timezone'))->subMonths($months)->startOfMonth();

        $revenue = Payment::where('status', 'approved')
            ->whereDate('created_at', '>=', $startDate)
            ->selectRaw($this->yearMonth().', SUM(amount) as total')
            ->groupBy('year', 'month')
            ->orderBy('year', 'desc')
            ->orderBy('month', 'desc')
            ->get();

        // Money given back comes off the month it was refunded.
        if (\App\Models\Refund::ready()) {
            $back = \App\Models\Refund::whereDate('created_at', '>=', $startDate)->get(['amount', 'created_at'])
                ->groupBy(fn ($r) => $r->created_at->format('Y-n'))->map->sum('amount');
            $revenue->each(function ($row) use ($back) {
                $row->total = (float) $row->total - (float) ($back[((int) $row->year).'-'.((int) $row->month)] ?? 0);
            });
        }

        return $revenue->toArray();
    }

    public function getOrdersReport(int $months = 12): array
    {
        $startDate = now(config('app.timezone'))->subMonths($months)->startOfMonth();

        $orders = Order::whereDate('created_at', '>=', $startDate)
            ->selectRaw($this->yearMonth().', COUNT(*) as total, status')
            ->groupBy('year', 'month', 'status')
            ->orderBy('year', 'desc')
            ->orderBy('month', 'desc')
            ->get();

        return $orders->toArray();
    }

    public function getProductsReport(): array
    {
        $products = \App\Models\Product::withCount('orders')
            ->withCount('subscriptions')
            ->get();

        return $products->toArray();
    }

    public function getAccountsReport(): array
    {
        $accounts = Account::selectRaw('status, COUNT(*) as count')
            ->groupBy('status')
            ->get();

        return $accounts->toArray();
    }

    public function getSubscriptionsReport(): array
    {
        $subscriptions = Subscription::selectRaw('status, COUNT(*) as count')
            ->groupBy('status')
            ->get();

        return $subscriptions->toArray();
    }

    public function getDashboardMetrics(): array
    {
        return [
            'total_users' => \App\Models\User::query()->realUsers()->count(),
            'total_products' => \App\Models\Product::count(),
            'total_accounts' => Account::count(),
            'available_accounts' => Account::where('status', 'available')->count(),
            'assigned_accounts' => Account::where('status', 'assigned')->count(),
            'active_subscriptions' => Subscription::where('status', 'active')->count(),
            'expiring_soon' => Subscription::where('status', 'expiring_soon')->count(),
            'expired_subscriptions' => Subscription::where('status', 'expired')->count(),
            'pending_payments' => Payment::where('status', 'pending')->count(),
            'approved_payments' => Payment::where('status', 'approved')->count(),
            'monthly_revenue' => Payment::where('status', 'approved')
                ->whereMonth('created_at', now(config('app.timezone'))->month)
                ->sum('amount')
                - (\App\Models\Refund::ready() ? \App\Models\Refund::whereMonth('created_at', now(config('app.timezone'))->month)->sum('amount') : 0),
        ];
    }
}
