<?php

namespace App\Services;

use App\Models\BulkEmailOptOut;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Contracts\Database\Eloquent\Builder as BuilderContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

/**
 * Who a bulk email goes to: customers (never staff, guests or suspended
 * accounts, nobody who unsubscribed) narrowed down by what they bought.
 */
class BulkEmailAudience
{
    public const PURCHASE = ['any' => 'Everyone', 'bought' => 'Bought something', 'never' => 'Never bought anything'];

    public const WINDOWS = ['none' => 'Any time', 'within' => 'Bought in the last…', 'lapsed' => 'Bought before, but not in the last…'];

    public const SUBSCRIPTIONS = ['' => 'Any', 'active' => 'Active now', 'expired' => 'Expired'];

    public const DAYS = [7, 30, 60, 90, 180, 365];

    public static function rules(): array
    {
        return [
            'product_ids' => ['nullable', 'array', 'max:50'], 'product_ids.*' => ['integer', 'exists:products,id'],
            'purchase' => ['nullable', Rule::in(array_keys(self::PURCHASE))],
            'window' => ['nullable', Rule::in(array_keys(self::WINDOWS))],
            'days' => ['nullable', 'integer', Rule::in(self::DAYS)],
            'subscription' => ['nullable', Rule::in(array_keys(self::SUBSCRIPTIONS))],
            'min_spent' => ['nullable', 'numeric', 'min:0', 'max:1000000000'],
            'country' => ['nullable', 'string', 'max:80'],
            'verified_only' => ['nullable', 'boolean'],
        ];
    }

    /** Only the keys that matter, in a fixed shape. */
    public function normalize(array $f): array
    {
        return [
            'product_ids' => array_values(array_unique(array_map('intval', (array) ($f['product_ids'] ?? [])))),
            'purchase' => $f['purchase'] ?? 'any',
            'window' => $f['window'] ?? 'none',
            'days' => (int) ($f['days'] ?? 90),
            'subscription' => $f['subscription'] ?? '',
            'min_spent' => (float) ($f['min_spent'] ?? 0),
            'country' => trim((string) ($f['country'] ?? '')),
            'verified_only' => array_key_exists('verified_only', $f) ? (bool) $f['verified_only'] : true,
        ];
    }

    public function users(array $filters): Builder
    {
        $f = $this->normalize($filters);
        $confirmed = fn () => Order::query()->where('status', 'confirmed');

        $q = User::query()
            ->where('is_admin', false)->where('is_guest', false)->where('status', 'active')
            ->whereNotNull('email')->where('email', '!=', '')
            // A list, not a sub-query: the two tables use different collations on live, and MySQL refuses to compare them directly.
            ->whereNotIn('email', BulkEmailOptOut::query()->pluck('email')->all())
            ->when($f['verified_only'], fn ($q) => $q->whereNotNull('email_verified_at'))
            ->when($f['country'] !== '', fn ($q) => $q->where('country', $f['country']));

        if ($f['purchase'] === 'never') {
            return $q->whereNotIn('id', $confirmed()->select('user_id'));
        }

        $wantsOrders = $f['purchase'] === 'bought' || $f['product_ids'] !== [] || $f['subscription'] !== '' || $f['window'] !== 'none';
        if ($wantsOrders) {
            $orders = Order::query()
                ->when($f['subscription'] !== '', fn ($o) => $o->filterStatus($f['subscription']), fn ($o) => $o->where('status', 'confirmed'))
                ->when($f['product_ids'] !== [], fn ($o) => $o->whereIn('product_id', $f['product_ids']))
                ->when($f['window'] === 'within', fn ($o) => $o->where('created_at', '>=', now()->subDays($f['days'])));
            $q->whereIn('id', $orders->select('user_id'));
        }
        if ($f['window'] === 'lapsed') {
            $q->whereNotIn('id', $confirmed()->where('created_at', '>=', now()->subDays($f['days']))->select('user_id'));
        }
        if ($f['min_spent'] > 0) {
            $q->whereIn('id', $confirmed()->groupBy('user_id')->havingRaw('SUM(amount) >= '.(float) $f['min_spent'])->select('user_id'));
        }

        return $q;
    }

    /** A sentence for the list of campaigns. */
    public function describe(array $filters): string
    {
        $f = $this->normalize($filters);
        $parts = [self::PURCHASE[$f['purchase']] ?? 'Everyone'];
        if ($f['product_ids'] !== []) {
            $parts[] = 'product: '.Product::whereIn('id', $f['product_ids'])->pluck('name')->implode(', ');
        }
        if ($f['subscription'] !== '') {
            $parts[] = 'subscription '.$f['subscription'];
        }
        if ($f['window'] === 'within') {
            $parts[] = 'bought in the last '.$f['days'].' days';
        } elseif ($f['window'] === 'lapsed') {
            $parts[] = 'no purchase in the last '.$f['days'].' days';
        }
        if ($f['min_spent'] > 0) {
            $parts[] = 'spent at least TZS '.number_format($f['min_spent']);
        }
        if ($f['country'] !== '') {
            $parts[] = 'country: '.$f['country'];
        }
        $parts[] = $f['verified_only'] ? 'verified emails only' : 'including unverified emails';

        return mb_substr(implode(' · ', $parts), 0, 500);
    }
}
