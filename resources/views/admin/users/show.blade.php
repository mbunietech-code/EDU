<x-layouts.admin title="User" header="User details">

    <div class="mbui-page-header">
        <div>
            <h1 class="mbui-title">{{ $user->name }}</h1>
            <p class="mt-1 text-sm text-gray-500">{{ $user->email }} &middot; Joined {{ $user->created_at->format('d M Y') }}</p>
        </div>
        <div class="flex items-center gap-3">
            <x-mbui.status-badge :status="$user->status" />
            @if (! $user->is_admin)
                @if ($user->status === 'suspended')
                    <form method="POST" action="{{ route('admin.users.activate', $user) }}">
                        @csrf
                        <x-mbui.button type="submit" variant="success">Activate</x-mbui.button>
                    </form>
                @else
                    <form method="POST" action="{{ route('admin.users.suspend', $user) }}">
                        @csrf
                        <x-mbui.button type="submit" variant="danger">Suspend</x-mbui.button>
                    </form>
                @endif
            @endif
        </div>
    </div>

    @if (auth()->user()->can('users.manage') && auth()->user()->can('update', $user))
        <x-mbui.card class="mt-6">
            <h2 class="text-base font-semibold text-gray-900">Account details</h2>
            <p class="mt-1 text-sm text-gray-500">Correct the name or the email this person signs in with.</p>
            <form method="POST" action="{{ route('admin.users.update', $user) }}" class="mt-4 grid gap-4 sm:grid-cols-2">
                @csrf
                @method('PUT')
                <div>
                    <x-input-label for="user-name" value="Name" />
                    <x-text-input id="user-name" class="mbui-input mt-1" type="text" name="name" :value="old('name', $user->name)" required maxlength="255" />
                    <x-input-error :messages="$errors->get('name')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="user-email" value="Email" />
                    <x-text-input id="user-email" class="mbui-input mt-1" type="email" name="email" :value="old('email', $user->email)" required maxlength="255" />
                    <x-input-error :messages="$errors->get('email')" class="mt-2" />
                </div>
                <div class="sm:col-span-2">
                    <x-mbui.button type="submit">Save details</x-mbui.button>
                </div>
            </form>
        </x-mbui.card>
    @endif

    @if (auth()->user()->can('users.manage'))
        <x-mbui.card class="mt-6">
            <h2 class="text-base font-semibold text-gray-900">Send email</h2>
            <p class="mt-1 text-sm text-gray-500">Send a direct email to {{ $user->email }}. Mail settings are under Admin → Settings → Mail.</p>
            <form method="POST" action="{{ route('admin.users.email', $user) }}" class="mt-4 space-y-3">
                @csrf
                <div>
                    <x-input-label for="email-subject" value="Subject" />
                    <x-text-input id="email-subject" class="mbui-input mt-1" type="text" name="subject" :value="old('subject')" required maxlength="150" />
                    <x-input-error :messages="$errors->get('subject')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="email-message" value="Message" />
                    <textarea id="email-message" name="message" rows="5" required maxlength="5000" class="mbui-input mt-1">{{ old('message') }}</textarea>
                    <x-input-error :messages="$errors->get('message')" class="mt-2" />
                </div>
                <x-mbui.button type="submit">Send email</x-mbui.button>
            </form>
        </x-mbui.card>
    @endif

    @can('learning.manage')
        <x-mbui.card class="mt-6">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="text-base font-semibold text-gray-900">Instructor access</h2>
                    <p class="mt-1 text-sm text-gray-500">
                        @if ($user->isInstructor())
                            {{ $user->name }} can host live rooms and upload lessons in the Teaching Studio.
                        @else
                            Instructors can host live rooms and upload lessons in the Teaching Studio.
                        @endif
                    </p>
                </div>
                @if ($user->isInstructor())
                    <x-learning.confirm-delete :action="route('admin.learning.instructors.destroy', $user)"
                        :title="'Remove instructor access from '.$user->name.'?'"
                        :impact="['Their rooms, lessons and courses stay in place', 'They can no longer host new rooms or upload lessons']"
                        button-label="Remove access">
                        <x-slot:trigger>
                            <x-mbui.button variant="secondary" class="text-red-700">Revoke access</x-mbui.button>
                        </x-slot:trigger>
                    </x-learning.confirm-delete>
                @elseif ($user->isActive())
                    <form method="POST" action="{{ route('admin.learning.instructors.store') }}">
                        @csrf
                        <input type="hidden" name="user_id" value="{{ $user->id }}">
                        <x-mbui.button type="submit">Grant instructor access</x-mbui.button>
                    </form>
                @else
                    <p class="text-sm text-gray-700">Activate the account to grant instructor access.</p>
                @endif
            </div>
        </x-mbui.card>
    @endcan

    <div class="mt-6 grid gap-6 lg:grid-cols-2">
        <x-mbui.table :title="'Orders (' . $user->orders->count() . ')'">
            <thead>
                <tr class="bg-gray-50 border-b border-gray-200">
                    <th class="mbui-th">Order</th>
                    <th class="mbui-th">Product</th>
                    <th class="mbui-th">Amount</th>
                    <th class="mbui-th">Status</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">
                @forelse ($user->orders as $order)
                    <tr>
                        <td class="mbui-td"><a href="{{ route('admin.orders.show', $order) }}" class="mbui-anchor">{{ $order->order_number }}</a></td>
                        <td class="mbui-td">{{ $order->itemName() }}</td>
                        <td class="mbui-td">TZS {{ number_format($order->amount) }}
                            <x-currency-conversion :amount="$order->amount" class="mt-1 text-xs font-semibold text-gray-600" />
                        </td>
                        <td class="mbui-td"><x-mbui.status-badge :status="$order->status" /></td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="mbui-td text-center text-gray-400">No orders</td></tr>
                @endforelse
            </tbody>
        </x-mbui.table>

        <x-mbui.table :title="'Subscriptions (' . $user->subscriptions->count() . ')'">
            <thead>
                <tr class="bg-gray-50 border-b border-gray-200">
                    <th class="mbui-th">Product</th>
                    <th class="mbui-th">Plan</th>
                    <th class="mbui-th">Expires</th>
                    <th class="mbui-th">Status</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">
                @forelse ($user->subscriptions as $subscription)
                    <tr>
                        <td class="mbui-td"><a href="{{ route('admin.subscriptions.show', $subscription) }}" class="mbui-anchor">{{ $subscription->product->name }}</a></td>
                        <td class="mbui-td">{{ $subscription->plan->name }}</td>
                        <td class="mbui-td">{{ $subscription->expiry_date->format('d M Y') }}</td>
                        <td class="mbui-td"><x-mbui.status-badge :status="$subscription->status" /></td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="mbui-td text-center text-gray-400">No subscriptions</td></tr>
                @endforelse
            </tbody>
        </x-mbui.table>
    </div>

    <div class="mt-6">
        <x-mbui.table :title="'Payments (' . $user->payments->count() . ')'">
            <thead>
                <tr class="bg-gray-50 border-b border-gray-200">
                    <th class="mbui-th">Order</th>
                    <th class="mbui-th">Method</th>
                    <th class="mbui-th">Reference</th>
                    <th class="mbui-th">Amount</th>
                    <th class="mbui-th">Status</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">
                @forelse ($user->payments as $payment)
                    <tr>
                        <td class="mbui-td"><a href="{{ route('admin.payments.show', $payment) }}" class="mbui-anchor">{{ $payment->order->order_number }}</a></td>
                        <td class="mbui-td">{{ $payment->paymentMethodLabel() }}</td>
                        <td class="mbui-td">{{ $payment->transaction_reference }}</td>
                        <td class="mbui-td">TZS {{ number_format($payment->amount) }}
                            <x-currency-conversion :amount="$payment->amount" class="mt-1 text-xs font-semibold text-gray-600" />
                        </td>
                        <td class="mbui-td"><x-mbui.status-badge :status="$payment->status" /></td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="mbui-td text-center text-gray-400">No payments</td></tr>
                @endforelse
            </tbody>
        </x-mbui.table>
    </div>

</x-layouts.admin>