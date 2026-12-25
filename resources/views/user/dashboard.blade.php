<x-layouts.user title="Dashboard" header="Dashboard">

    <style>
        @keyframes dash-rise { from { opacity: 0; transform: translateY(14px); } to { opacity: 1; transform: none; } }
        @keyframes dash-fill { from { width: 0; } }
        @keyframes dash-glow { 0%, 100% { box-shadow: 0 0 0 0 rgba(99,102,241,.35); } 50% { box-shadow: 0 0 0 8px rgba(99,102,241,0); } }
        .dash-rise { animation: dash-rise .55s cubic-bezier(.2,.7,.2,1) both; }
        .dash-fill { animation: dash-fill 1.1s cubic-bezier(.2,.7,.2,1) both; }
        .dash-glow { animation: dash-glow 2.4s ease-in-out infinite; }
        .dash-lift { transition: transform .25s ease, box-shadow .25s ease; }
        .dash-lift:hover { transform: translateY(-3px); box-shadow: 0 12px 28px -12px rgba(30,41,59,.28); }
        @media (prefers-reduced-motion: reduce) { .dash-rise, .dash-fill, .dash-glow { animation: none; } .dash-lift:hover { transform: none; } }
    </style>

    @php($hour = (int) now()->format('G'))
    @php($greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening'))

    {{-- Hero --}}
    <div class="dash-rise relative overflow-hidden rounded-2xl bg-slate-900 p-6 text-white shadow-lg sm:p-8">
        {{-- Same education photo as the home hero, under an indigo wash. --}}
        <img src="{{ asset('images/home-education-bg.jpg') }}" alt="" aria-hidden="true" class="absolute inset-0 h-full w-full object-cover" style="object-position: 0% 50%;">
        <div class="absolute inset-0" style="background: linear-gradient(100deg, rgba(49,46,129,.93) 0%, rgba(55,48,163,.72) 45%, rgba(15,23,42,.3) 100%);"></div>
        <div class="pointer-events-none absolute -right-16 -top-16 h-56 w-56 rounded-full bg-white/10 blur-2xl"></div>
        <div class="pointer-events-none absolute -bottom-20 left-1/3 h-48 w-48 rounded-full bg-amber-300/10 blur-3xl"></div>
        <div class="relative flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <p class="text-sm font-medium text-indigo-100">{{ $greeting }}</p>
                <h1 class="mt-1 text-2xl font-bold tracking-tight sm:text-3xl">{{ auth()->user()->name }}</h1>
                <p class="mt-1 text-sm text-indigo-100">Here is what needs you today.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ \App\Services\MbunieAiSync::launchUrl() }}" class="inline-flex items-center justify-center rounded-lg bg-emerald-400 px-4 py-2 text-sm font-semibold text-slate-900 shadow-sm transition hover:bg-emerald-300">Open Mbunie AI</a>
                <a href="{{ route('user.research-requests.create') }}" class="inline-flex items-center justify-center rounded-lg bg-white px-4 py-2 text-sm font-semibold text-indigo-700 shadow-sm transition hover:bg-indigo-50">New research request</a>
                <a href="{{ route('public.products.index') }}" class="inline-flex items-center justify-center rounded-lg border border-white/30 bg-white/10 px-4 py-2 text-sm font-semibold text-white transition hover:bg-white/20">Browse AI Tools</a>
            </div>
        </div>
    </div>

    {{-- Next for you --}}
    @php($tones = ['amber' => 'border-amber-200 bg-amber-50', 'green' => 'border-green-200 bg-green-50', 'indigo' => 'border-indigo-200 bg-indigo-50', 'red' => 'border-red-200 bg-red-50'])
    @php($dots = ['amber' => 'bg-amber-500', 'green' => 'bg-green-500', 'indigo' => 'bg-indigo-500', 'red' => 'bg-red-500'])
    <section class="mt-6" aria-labelledby="dash-next">
        <h2 id="dash-next" class="mbui-section-label">Next for you</h2>
        <div class="mt-3 grid gap-3 md:grid-cols-3">
            @foreach ($nextActions as $i => $a)
                <a href="{{ $a['href'] }}" style="animation-delay: {{ $i * 90 }}ms" class="dash-rise dash-lift group flex items-start gap-3 rounded-xl border p-4 {{ $tones[$a['tone']] ?? $tones['indigo'] }}">
                    <span class="dash-glow mt-1.5 h-2.5 w-2.5 shrink-0 rounded-full {{ $dots[$a['tone']] ?? $dots['indigo'] }}"></span>
                    <span class="min-w-0 flex-1">
                        <span class="block text-sm font-semibold text-gray-900">{{ $a['title'] }}</span>
                        <span class="mt-0.5 block text-sm text-gray-600 [overflow-wrap:anywhere]">{{ $a['text'] }}</span>
                        <span class="mt-2 inline-block text-sm font-semibold text-indigo-700 group-hover:underline">{{ $a['cta'] }} &rarr;</span>
                    </span>
                </a>
            @endforeach
        </div>
    </section>

    {{-- My research work --}}
    <section class="mt-8" aria-labelledby="dash-research">
        <div class="flex items-end justify-between gap-3">
            <h2 id="dash-research" class="mbui-section-label">My research work</h2>
            <a href="{{ route('user.research-requests.index') }}" class="mbui-anchor text-sm">All requests</a>
        </div>
        @if ($research->isEmpty())
            <div class="dash-rise mt-3 flex flex-col items-center gap-3 rounded-2xl border-2 border-dashed border-indigo-200 bg-white p-8 text-center">
                <span class="flex h-12 w-12 items-center justify-center rounded-full bg-indigo-50 text-indigo-600">
                    <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" /></svg>
                </span>
                <p class="text-base font-semibold text-gray-900">Your first research request starts here</p>
                <p class="max-w-md text-sm text-gray-500">Thesis, proposal, chapters, data analysis. Tell us what you need and we send you a price to accept.</p>
                <a href="{{ route('user.research-requests.create') }}" class="inline-flex items-center rounded-lg bg-indigo-600 px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-indigo-500">Start a request</a>
            </div>
        @else
            <div class="mt-3 grid gap-4 lg:grid-cols-3">
                @foreach ($research as $i => $rr)
                    <a href="{{ route('user.research-requests.show', $rr) }}" style="animation-delay: {{ $i * 90 }}ms" class="dash-rise dash-lift mbui-card block p-4">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <p class="text-[11px] font-semibold uppercase tracking-wider text-gray-400">{{ $rr->reference }}</p>
                                <p class="truncate text-sm font-semibold text-gray-900">{{ $rr->title }}</p>
                            </div>
                            <span class="shrink-0 text-lg font-extrabold text-indigo-600">{{ (int) $rr->progress }}%</span>
                        </div>
                        <div class="mt-3 h-2 overflow-hidden rounded-full bg-gray-100" role="progressbar" aria-valuenow="{{ (int) $rr->progress }}" aria-valuemin="0" aria-valuemax="100">
                            <div class="dash-fill h-full rounded-full bg-gradient-to-r from-indigo-500 to-violet-500" style="width: {{ max(3, min(100, (int) $rr->progress)) }}%"></div>
                        </div>
                        <p class="mt-2 text-xs text-gray-500">{{ $rr->stage?->name ?? 'Received' }}@if ($rr->deadline) · {{ $rr->deadlineLabel() }}@endif</p>
                    </a>
                @endforeach
            </div>
        @endif
    </section>

    {{-- Scholarships closing soon --}}
    @if ($closingScholarships->isNotEmpty())
        <section class="mt-8" aria-labelledby="dash-schol">
            <div class="flex items-end justify-between gap-3">
                <h2 id="dash-schol" class="mbui-section-label">Scholarships closing soon</h2>
                <a href="{{ route('public.scholarships.index') }}" class="mbui-anchor text-sm">See all</a>
            </div>
            <div class="mt-3 grid gap-3 md:grid-cols-3">
                @foreach ($closingScholarships as $i => $sc)
                    @php($days = (int) now()->startOfDay()->diffInDays($sc->deadline, false))
                    <a href="{{ route('public.scholarships.show', $sc) }}" style="animation-delay: {{ $i * 90 }}ms" class="dash-rise dash-lift mbui-card flex items-center gap-3 p-4">
                        <span class="flex h-12 w-12 shrink-0 flex-col items-center justify-center rounded-lg {{ $days <= 7 ? 'bg-red-50 text-red-600' : 'bg-indigo-50 text-indigo-600' }}">
                            <span class="text-base font-extrabold leading-none">{{ max($days, 0) }}</span>
                            <span class="text-[10px] font-semibold uppercase">days</span>
                        </span>
                        <span class="min-w-0">
                            <span class="block truncate text-sm font-semibold text-gray-900">{{ $sc->title }}</span>
                            <span class="block truncate text-xs text-gray-500">{{ $sc->country ?: 'Open to apply' }} · {{ $sc->deadline->format('d M Y') }}</span>
                        </span>
                    </a>
                @endforeach
            </div>
        </section>
    @endif

    {{-- Share your story --}}
    @if ($canShareStory)
        <section class="dash-rise mt-8 flex flex-col gap-3 rounded-2xl border border-amber-200 bg-gradient-to-r from-amber-50 to-white p-5 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <p class="text-sm font-semibold text-gray-900">Happy with MbunieEduHub? Inspire the next person.</p>
                <p class="text-sm text-gray-600">Write a few lines and add your photo. Once approved, it appears on our home page.</p>
            </div>
            <a href="{{ route('user.testimonial.show') }}" class="inline-flex shrink-0 items-center justify-center rounded-lg bg-amber-500 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-amber-400">Share your story</a>
        </section>
    @endif

    {{-- My Learning (hidden when the learning feature is unavailable) --}}
    @if (! empty($learning))
        <section class="mt-8" aria-labelledby="dashboard-learning">
            <div class="flex items-end justify-between gap-3">
                <h2 id="dashboard-learning" class="mbui-section-label">My Learning</h2>
                <a href="{{ route('learn.dashboard') }}" class="mbui-anchor text-sm">Open My Learning</a>
            </div>

            @if ($learning['live']->isEmpty() && $learning['continue']->isEmpty() && $learning['upcoming']->isEmpty())
                <div class="mbui-card mt-3 flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between">
                    <p class="text-sm text-gray-600">You haven't started any lessons yet. Explore courses, video lessons and live classes.</p>
                    <x-mbui.btn-link :href="route('learn.courses.index')" variant="secondary" class="shrink-0">Browse courses</x-mbui.btn-link>
                </div>
            @else
                <div class="mt-3 grid gap-4 lg:grid-cols-3">
                    {{-- Live now --}}
                    <div class="mbui-card p-4">
                        <h3 class="text-sm font-semibold text-gray-900">Live now</h3>
                        @if ($learning['live']->isEmpty())
                            <p class="mt-2 text-sm text-gray-500">No live classes right now.</p>
                        @else
                            <ul class="mt-2 divide-y divide-gray-100">
                                @foreach ($learning['live'] as $room)
                                    <li class="flex items-center justify-between gap-3 py-2">
                                        <div class="min-w-0">
                                            <p class="truncate text-sm font-medium text-gray-900">{{ $room->title }}</p>
                                            @if ($room->host)<p class="truncate text-xs text-gray-500">{{ $room->host->name }}</p>@endif
                                        </div>
                                        <x-mbui.btn-link :href="route('learn.rooms.live', $room)" variant="danger" class="shrink-0 px-3 py-1.5 text-xs">Join</x-mbui.btn-link>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>

                    {{-- Continue learning --}}
                    <div class="mbui-card p-4">
                        <h3 class="text-sm font-semibold text-gray-900">Continue learning</h3>
                        @if ($learning['continue']->isEmpty())
                            <p class="mt-2 text-sm text-gray-500">You haven't started any lessons yet.</p>
                        @else
                            <ul class="mt-2 divide-y divide-gray-100">
                                @foreach ($learning['continue'] as $row)
                                    <li class="py-2">
                                        <a href="{{ route('learn.videos.show', $row->video) }}" class="block truncate text-sm font-medium text-gray-900 hover:text-indigo-600">{{ $row->video->title }}</a>
                                        <x-learning.progress-bar class="mt-1.5" :percent="$row->percent" :label="$row->video->course?->title ?? $row->video->category?->name" />
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>

                    {{-- Upcoming sessions --}}
                    <div class="mbui-card p-4">
                        <h3 class="text-sm font-semibold text-gray-900">Upcoming sessions</h3>
                        @if ($learning['upcoming']->isEmpty())
                            <p class="mt-2 text-sm text-gray-500">No upcoming classes.</p>
                        @else
                            <ul class="mt-2 divide-y divide-gray-100">
                                @foreach ($learning['upcoming'] as $room)
                                    <li class="py-2">
                                        <a href="{{ route('learn.rooms.show', $room) }}" class="block truncate text-sm font-medium text-gray-900 hover:text-indigo-600">{{ $room->title }}</a>
                                        <p class="text-xs text-gray-500">
                                            {{ $room->scheduled_at?->format('D, d M · H:i') }}@if ($room->host) · {{ $room->host->name }}@endif
                                        </p>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                </div>
            @endif
        </section>
    @endif

    @if ($activeSubscriptions->isNotEmpty())
        <div class="mt-8">
            <h2 class="mbui-section-label">Your Active Access</h2>
            <div class="mt-4 grid gap-6 lg:grid-cols-2">
                @foreach ($activeSubscriptions as $subscription)
                    <div class="mbui-card overflow-hidden">
                        <div class="border-b border-gray-200 bg-gray-50 px-6 py-4 flex items-center justify-between">
                            <div>
                                <h3 class="text-lg font-semibold text-gray-900">{{ $subscription->product->name }}</h3>
                                <p class="text-sm text-gray-500">{{ $subscription->plan->name }} Plan</p>
                            </div>
                            <x-mbui.status-badge :status="$subscription->status" />
                        </div>
                        <dl class="grid grid-cols-2 gap-4 px-6 py-5 text-sm">
                            <div>
                                <dt class="mbui-section-label">Started</dt>
                                <dd class="mt-1 font-medium text-gray-900">{{ $subscription->start_date->format('d M Y') }}</dd>
                            </div>
                            <div>
                                <dt class="mbui-section-label">Expires</dt>
                                <dd class="mt-1 font-medium text-gray-900">{{ $subscription->expiry_date->format('d M Y') }}</dd>
                            </div>
                            <div>
                                <dt class="mbui-section-label">Days remaining</dt>
                                <dd class="mt-1 font-bold text-lg {{ $subscription->daysRemaining() <= 3 ? 'text-red-600' : 'text-gray-700' }}">
                                    {{ max($subscription->daysRemaining(), 0) }} days
                                </dd>
                            </div>
                            <div>
                                <dt class="mbui-section-label">Payment status</dt>
                                <dd class="mt-1">
                                    <x-mbui.status-badge :status="$subscription->order->payment?->status ?? 'pending'" />
                                </dd>
                            </div>
                        </dl>
                        <div class="flex items-center justify-between border-t border-gray-100 px-6 py-4">
                            <a href="{{ route('user.subscriptions.show', $subscription) }}" class="mbui-anchor text-sm">View details</a>
                            <a href="{{ route('public.products.show', $subscription->product) }}" class="text-sm font-medium text-gray-600 hover:text-gray-900">Renew</a>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    {{-- Always shown: Mbunie VPN has a card here even with no featured products. --}}
        <div class="mt-10">
            <div class="mbui-page-header">
                <div>
                    <h2 class="mbui-section-label">Popular AI Tools</h2>
                    <p class="mt-1 text-sm text-gray-500">Trusted by users across Tanzania</p>
                </div>
                <a href="{{ route('public.products.index') }}" class="mbui-anchor text-sm">View all</a>
            </div>
            <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <x-vpn-card :product="\App\Models\Product::where('type', 'vpn')->latest()->first()" />
                @foreach ($featuredProducts as $product)
                    <a href="{{ route('public.products.show', $product) }}" class="mbui-card group flex items-center gap-3 p-3 transition hover:shadow-md">
                        <div class="flex h-16 w-16 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-gray-100 bg-gray-50">
                            @if ($product->imageUrl())
                                <img src="{{ $product->imageUrl() }}" alt="{{ $product->name }}" class="h-full w-full object-contain p-1.5">
                            @else
                                <svg class="h-6 w-6 text-indigo-600" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9.813 15.904L9 18.75l-.813-2.846a4.5 4.5 0 00-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 003.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 003.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 00-3.09 3.09z" />
                                </svg>
                            @endif
                        </div>
                        <div class="min-w-0 flex-1">
                            <h3 class="truncate text-sm font-semibold text-gray-900 group-hover:text-indigo-600">{{ $product->name }}</h3>
                            <p class="mt-1 text-sm font-bold text-gray-900">TZS {{ number_format($product->price) }}</p>
                            <p class="text-xs font-semibold text-gray-600">
                                &asymp; ${{ number_format($product->price * $rates['USD'], 2) }} USD &middot; &asymp; &yen;{{ number_format($product->price * $rates['CNY'], 2) }} CNY
                            </p>
                        </div>
                    </a>
                @endforeach
            </div>
        </div>

    @if ($pendingOrders->isNotEmpty())
        <div class="mt-10">
            <h2 class="mbui-section-label">Pending Orders</h2>
            <x-mbui.table class="mt-3" :title="'Pending Orders'">
                <thead>
                    <tr class="border-b border-gray-200 bg-gray-50">
                        <th class="mbui-th">Order</th>
                        <th class="mbui-th">Product</th>
                        <th class="mbui-th">Amount</th>
                        <th class="mbui-th">Status</th>
                        <th class="mbui-th">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @foreach ($pendingOrders as $order)
                        <tr>
                            <td class="mbui-td">
                                <x-mbui.order-link :order="$order" :href="route('user.orders.show', $order)" :show-date="false" />
                            </td>
                            <td class="mbui-td">{{ $order->itemName() }}</td>
                            <td class="mbui-td">TZS {{ number_format($order->amount) }}
                                <x-currency-conversion :amount="$order->amount" class="mt-1 text-xs font-semibold text-gray-600" />
                            </td>
                            <td class="mbui-td"><x-mbui.status-badge :status="$order->displayStatus()" :label="$order->displayStatusLabel()" /></td>
                            <td class="mbui-td">
                                <a href="{{ route('user.payments.create', $order) }}" class="text-sm font-medium text-indigo-600 hover:text-indigo-800">Submit payment</a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </x-mbui.table>
        </div>
    @endif

    @if ($subscriptions->isNotEmpty())
        <div class="mt-10">
            <div class="mbui-page-header">
                <h2 class="mbui-section-label">Recent Subscriptions</h2>
                <a href="{{ route('user.subscriptions.index') }}" class="mbui-anchor text-sm">View all</a>
            </div>
            <x-mbui.table class="mt-3">
                <thead>
                    <tr class="border-b border-gray-200 bg-gray-50">
                        <th class="mbui-th">Product</th>
                        <th class="mbui-th">Plan</th>
                        <th class="mbui-th">Expires</th>
                        <th class="mbui-th">Days left</th>
                        <th class="mbui-th">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @foreach ($subscriptions as $subscription)
                        <tr>
                            <td class="mbui-td font-medium text-gray-900">{{ $subscription->product->name }}</td>
                            <td class="mbui-td">{{ $subscription->plan->name }}</td>
                            <td class="mbui-td">{{ $subscription->expiry_date->format('d M Y') }}</td>
                            <td class="mbui-td">{{ max($subscription->daysRemaining(), 0) }}</td>
                            <td class="mbui-td"><x-mbui.status-badge :status="$subscription->status" /></td>
                        </tr>
                    @endforeach
                </tbody>
            </x-mbui.table>
        </div>
    @endif

    <a href="{{ route('user.research-requests.create') }}" class="fixed bottom-5 right-5 z-30 inline-flex h-14 w-14 items-center justify-center rounded-full bg-indigo-600 text-white shadow-lg transition hover:bg-indigo-500 sm:hidden" aria-label="New research request">
        <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" /></svg>
    </a>

</x-layouts.user>
