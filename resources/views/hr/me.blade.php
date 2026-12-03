<x-hr.layout title="My HR" module="me">
    @if (! $p)
        <x-hr.page-head title="My HR" />
        <x-hr.card><x-hr.empty title="Your account is not linked to a person record" icon="user">Ask HR to link your login in People Management to see your own leave, attendance and payslips.</x-hr.empty></x-hr.card>
    @else
        <x-hr.page-head :title="'Hello, '.$p->first_name" :subtitle="$p->staff_number.' · '.$p->workerTypeLabel().' · '.($p->department?->name ?? 'No department')">
            <x-hr.btn variant="secondary" icon="user" :href="route('hr.people.show', $p)">My profile</x-hr.btn>
        </x-hr.page-head>
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
            <x-hr.card title="Today">
                <p class="text-sm text-gray-600">{{ now()->format('l d M') }}{{ $shift ? ' · shift '.$shift->label.($shift->starts_at ? ' '.substr($shift->starts_at, 0, 5).'–'.substr($shift->ends_at, 0, 5) : '') : '' }}</p>
                <div class="mt-3 grid grid-cols-2 gap-3 text-center">
                    <div class="rounded-lg bg-gray-50 p-3"><p class="text-xs text-gray-500">Check in</p><p class="text-lg font-semibold tabular-nums">{{ $today?->check_in ? substr($today->check_in, 0, 5) : '--' }}</p></div>
                    <div class="rounded-lg bg-gray-50 p-3"><p class="text-xs text-gray-500">Check out</p><p class="text-lg font-semibold tabular-nums">{{ $today?->check_out ? substr($today->check_out, 0, 5) : '--' }}</p></div>
                </div>
                <form method="POST" action="{{ route('hr.me.clock') }}" class="mt-4">
                    @csrf
                    @if (! $today?->check_in)
                        <x-hr.btn class="w-full" name="action" value="in" icon="clock">Check in</x-hr.btn>
                    @elseif (! $today->check_out)
                        <x-hr.btn class="w-full" variant="secondary" name="action" value="out" icon="clock">Check out</x-hr.btn>
                    @else
                        <p class="text-center text-sm text-gray-700">Day complete <x-hr.badge :status="$today->status" /></p>
                    @endif
                </form>
                <p class="mt-2 text-xs text-gray-400">No location is recorded.</p>
            </x-hr.card>
            <x-hr.card title="Leave balances" :subtitle="today()->year">
                <ul class="space-y-2 text-sm">
                    @forelse ($balances as $b)
                        <li class="flex justify-between"><span>{{ $b['type']->name }}</span><span class="font-semibold tabular-nums">{{ rtrim(rtrim(number_format($leave->available($b['bal']), 1), '0'), '.') }} days</span></li>
                    @empty
                        <li class="text-gray-500">No leave types for your worker type.</li>
                    @endforelse
                </ul>
                <x-hr.btn class="mt-4 w-full" variant="secondary" icon="sun" :href="route('hr.leave.index', ['new' => 1])">Request leave</x-hr.btn>
            </x-hr.card>
            <x-hr.card title="Payslips" flush>
                @forelse ($payslips as $i)
                    <a href="{{ route('hr.payroll.payslip', $i) }}" class="flex justify-between border-b border-gray-100 px-5 py-3 text-sm last:border-0 hover:bg-gray-50"><span>{{ $i->period->name }}</span><span class="font-semibold tabular-nums">{{ hr_money($i->net_pay) }}</span></a>
                @empty
                    <p class="px-5 py-4 text-sm text-gray-500">No payslips yet.</p>
                @endforelse
            </x-hr.card>
        </div>
        <div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-2">
            <x-hr.card title="My requests" flush>
                <x-slot:actions><a class="fin-link text-xs" href="{{ route('hr.approvals.index', ['tab' => 'mine', 'new' => 1]) }}">New request</a></x-slot:actions>
                @forelse ($requests as $r)
                    <div class="flex items-center justify-between gap-3 border-b border-gray-100 px-5 py-3 text-sm last:border-0"><span class="truncate">{{ $r->title }}</span><x-hr.badge :status="$r->status" /></div>
                @empty
                    <p class="px-5 py-4 text-sm text-gray-500">No requests yet.</p>
                @endforelse
            </x-hr.card>
            <x-hr.card title="Announcements" flush>
                <x-slot:actions><a class="fin-link text-xs" href="{{ route('hr.announcements.index') }}">All</a></x-slot:actions>
                @forelse ($announcements as $a)
                    <div class="border-b border-gray-100 px-5 py-3 last:border-0"><p class="text-sm font-medium">{{ $a->title }}</p><p class="text-xs text-gray-500">{{ $a->publish_at?->format('d M Y') }}{{ $a->requires_ack ? ' · acknowledgment required' : '' }}</p></div>
                @empty
                    <p class="px-5 py-4 text-sm text-gray-500">No announcements.</p>
                @endforelse
            </x-hr.card>
        </div>
        @if ($onboarding)
            <x-hr.card title="My onboarding" class="mt-6">
                <ul class="space-y-2 text-sm">@foreach ($onboarding->tasks as $t)<li class="flex justify-between"><span>{{ $t->title }}</span><x-hr.badge :status="$t->status === 'completed' ? 'approved' : 'pending'" :label="ucfirst(str_replace('_', ' ', $t->status))" /></li>@endforeach</ul>
            </x-hr.card>
        @endif

        <x-hr.card title="My details" subtitle="Keep your phone, address and emergency contact up to date. Name, position, salary and bank details still go through HR." class="mt-6">
            <form method="POST" action="{{ route('hr.me.details') }}" class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                @csrf
                @method('PUT')
                <x-hr.field label="Phone" name="phone" :value="$p->phone" />
                <x-hr.field label="Alternative phone" name="alternative_phone" :value="$p->alternative_phone" />
                <x-hr.field label="Personal email" name="email" type="email" :value="$p->email" />
                <x-hr.field label="Region" name="region" :value="$p->region" />
                <x-hr.field label="District" name="district" :value="$p->district" />
                <x-hr.field label="Emergency contact" name="emergency_contact" :value="$p->emergency_contact" />
                <x-hr.field label="Emergency phone" name="emergency_contact_phone" :value="$p->emergency_contact_phone" />
                <div class="sm:col-span-3">
                    <x-hr.field label="Address" name="address" :value="$p->address" />
                </div>
                <div class="flex justify-end sm:col-span-3">
                    <x-hr.btn icon="check">Save my details</x-hr.btn>
                </div>
            </form>
        </x-hr.card>
    @endif
</x-hr.layout>
