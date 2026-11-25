@props(['title' => 'Finance', 'module' => null, 'crumbs' => []])
@php
    $user = auth()->user();
    $modules = collect(config('finance.modules'))->filter(fn ($m) => $user->financeCan($m['perm']));
    $current = collect(config('finance.modules'))->firstWhere('key', $module);
    $pendingCount = $finPendingCount ?? 0;
    $alerts = $finAlerts ?? [];
    $newItems = array_filter([
        fin_can('finance.prepare') ? ['Invoice', route('fin.sales.invoices.create'), 'document'] : null,
        fin_can('finance.prepare') ? ['Quote', route('fin.sales.quotes.create'), 'document'] : null,
        fin_can('finance.prepare') ? ['Supplier bill', route('fin.payables.bills.create'), 'truck'] : null,
        fin_can('finance.prepare') ? ['Purchase request', route('fin.purchases.requests.create'), 'cart'] : null,
        fin_can('finance.prepare') ? ['Expense / claim', route('fin.expenses.create'), 'receipt'] : null,
        fin_can('finance.prepare') ? ['Journal entry', route('fin.ledger.journals.create'), 'book'] : null,
        fin_can('finance.prepare') ? ['Capital transaction', route('fin.capital.index', ['new' => 1]), 'banknotes'] : null,
        fin_can('finance.prepare') ? ['Budget', route('fin.budgets.create'), 'pie'] : null,
        fin_can('finance.reconcile') ? ['Statement import', route('fin.reconciliation.index', ['new' => 1]), 'scale'] : null,
    ]);
@endphp
<!DOCTYPE html>
<html lang="en" class="h-full bg-gray-50">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title }} · Finance · MbunieHub</title>
    <link rel="icon" href="{{ \App\Support\Branding::faviconUrl() ?? asset('images/mbuniehub-logo.png') }}">
    @vite(['resources/css/fin.css', 'resources/js/fin.js'])
</head>
<body class="h-full font-sans text-gray-900 antialiased" x-data="{ sidebar: false }" @keydown.escape.window="sidebar = false">
<div class="min-h-full">
    {{-- Sidebar --}}
    <aside class="fixed inset-y-0 left-0 z-40 flex w-72 -translate-x-full flex-col bg-gray-900 lg:translate-x-0"
           :class="sidebar ? '!translate-x-0 transition-transform duration-200' : ''" aria-label="Finance modules">
        <div class="flex h-16 shrink-0 items-center justify-between border-b border-gray-800 px-5">
            <a href="{{ route('fin.home') }}" class="flex items-center gap-3">
                <x-fin.logo class="h-9 w-9" />
                <span class="leading-tight">
                    <span class="block text-[11px] font-semibold uppercase tracking-[0.18em] text-gray-400">MbunieHub</span>
                    <span class="block text-sm font-bold tracking-wide text-white">FINANCE</span>
                </span>
            </a>
            <button type="button" class="rounded-md p-1 text-gray-400 hover:text-white lg:hidden" @click="sidebar = false" aria-label="Close menu">
                <x-fin.icon name="x" />
            </button>
        </div>

        <nav class="flex-1 space-y-0.5 overflow-y-auto px-3 py-4">
            @foreach ($modules as $m)
                @php $active = $module === $m['key']; @endphp
                <a href="{{ route($m['route']) }}" title="{{ $m['label'] }}"
                   class="group flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium {{ $active ? 'bg-indigo-600 text-white' : 'text-gray-300 hover:bg-gray-800 hover:text-white' }}">
                    <span class="w-5 shrink-0 text-[11px] font-semibold tabular-nums {{ $active ? 'text-indigo-100' : 'text-gray-500 group-hover:text-gray-400' }}">{{ $m['no'] }}</span>
                    <x-fin.icon :name="$m['icon']" class="h-5 w-5 shrink-0 {{ $active ? 'text-white' : 'text-gray-400 group-hover:text-gray-200' }}" />
                    <span class="truncate">{{ $m['label'] }}</span>
                    @if ($m['key'] === 'approvals' && $pendingCount)
                        <span class="ml-auto rounded-full bg-amber-400 px-2 py-0.5 text-[11px] font-bold text-gray-900">{{ $pendingCount }}</span>
                    @endif
                </a>
            @endforeach
        </nav>

        <div class="shrink-0 border-t border-gray-800 p-3">
            <form method="POST" action="{{ route('fin.lock') }}" class="mb-2">@csrf<input type="hidden" name="leave" value="1">
                <button type="submit" title="Back to admin" class="flex w-full items-center gap-3 rounded-lg px-3 py-2 text-left text-sm font-medium text-gray-300 hover:bg-gray-800 hover:text-white">
                    <x-fin.icon name="chevron-right" class="h-5 w-5 shrink-0 rotate-180" /><span>Back to admin</span>
                </button>
            </form>
            <div class="flex items-center gap-3 rounded-lg px-2 py-2">
                <span class="flex h-8 w-8 items-center justify-center rounded-full bg-gray-700 text-xs font-semibold text-white">{{ $user->initials() }}</span>
                <div class="min-w-0 flex-1">
                    <p class="truncate text-sm font-medium text-white">{{ $user->name }}</p>
                    <p class="truncate text-xs text-gray-400">{{ $user->financeRoleLabel() }}</p>
                </div>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="rounded-md p-1.5 text-gray-400 hover:bg-gray-800 hover:text-white" title="Sign out" aria-label="Sign out">
                        <x-fin.icon name="logout" class="h-4 w-4" />
                    </button>
                </form>
            </div>
        </div>
    </aside>
    <div x-show="sidebar" x-transition.opacity class="fixed inset-0 z-30 bg-gray-900/50 lg:hidden" @click="sidebar = false" x-cloak></div>

    <div class="lg:pl-72">
        {{-- Top navbar --}}
        <header class="sticky top-0 z-20 border-b border-gray-200 bg-white">
            <div class="flex h-16 items-center gap-2 px-3 sm:px-6">
                <button type="button" class="rounded-lg p-2 text-gray-600 hover:bg-gray-100 lg:hidden" @click="sidebar = true" aria-label="Open menu">
                    <x-fin.icon name="menu" class="h-6 w-6" />
                </button>

                <nav class="hidden min-w-0 items-center gap-1.5 text-sm md:flex" aria-label="Breadcrumb">
                    <a href="{{ route('fin.home') }}" class="font-medium text-gray-500 hover:text-gray-800">Finance</a>
                    @if ($current)
                        <x-fin.icon name="chevron-right" class="h-3.5 w-3.5 text-gray-400" />
                        <a href="{{ route($current['route']) }}" class="truncate font-medium {{ $crumbs ? 'text-gray-500 hover:text-gray-800' : 'text-gray-900' }}">{{ $current['label'] }}</a>
                    @endif
                    @foreach ($crumbs as $label => $url)
                        <x-fin.icon name="chevron-right" class="h-3.5 w-3.5 text-gray-400" />
                        @if ($url)
                            <a href="{{ $url }}" class="truncate font-medium text-gray-500 hover:text-gray-800">{{ $label }}</a>
                        @else
                            <span class="truncate font-medium text-gray-900">{{ $label }}</span>
                        @endif
                    @endforeach
                </nav>

                <form action="{{ route('fin.search') }}" method="GET" class="ml-auto hidden w-full max-w-xs lg:block" role="search">
                    <label for="global-search" class="sr-only">Search finance</label>
                    <div class="relative">
                        <x-fin.icon name="search" class="pointer-events-none absolute left-3 top-2.5 h-4 w-4 text-gray-400" />
                        <input id="global-search" name="q" value="{{ request('q') }}" placeholder="Search invoices, bills, people…"
                               class="block w-full rounded-lg border-gray-300 py-2 pl-9 pr-3 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                    </div>
                </form>

                <div class="ml-auto flex items-center gap-1 lg:ml-2">
                    <a href="{{ route('fin.search') }}" class="rounded-lg p-2 text-gray-600 hover:bg-gray-100 lg:hidden" aria-label="Search">
                        <x-fin.icon name="search" />
                    </a>
                    <x-lang-switch :action="route('fin.locale')" />
                    @if (auth()->user()->is_admin)
                        <a href="{{ route('admin.calendar.index') }}" title="Calendar" aria-label="Calendar" class="rounded-lg p-2 text-gray-600 hover:bg-gray-100">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5" /></svg>
                        </a>
                    @endif

                    @if ($newItems)
                        <div class="relative" x-data="{ open: false }" @click.outside="open = false">
                            <button type="button" @click="open = !open" class="inline-flex items-center gap-1.5 rounded-lg bg-indigo-600 px-3 py-2 text-sm font-semibold text-white hover:bg-indigo-700" :aria-expanded="open">
                                <x-fin.icon name="plus" class="h-4 w-4" /><span class="hidden sm:inline">New</span>
                            </button>
                            <div x-show="open" x-transition.origin.top.right x-cloak class="absolute right-0 mt-2 w-56 rounded-xl border border-gray-200 bg-white p-1.5 shadow-lg">
                                @foreach ($newItems as [$label, $url, $icon])
                                    <a href="{{ $url }}" class="flex items-center gap-2.5 rounded-lg px-3 py-2 text-sm text-gray-700 hover:bg-gray-50">
                                        <x-fin.icon :name="$icon" class="h-4 w-4 text-gray-400" />{{ $label }}
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    <a href="{{ route('fin.approvals.index') }}" class="relative inline-flex items-center gap-1.5 rounded-lg px-2.5 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100" title="Pending approvals">
                        <x-fin.icon name="check" />
                        <span class="hidden xl:inline">Approvals</span>
                        @if ($pendingCount)
                            <span class="absolute -right-0.5 -top-0.5 flex h-5 min-w-5 items-center justify-center rounded-full bg-amber-500 px-1 text-[11px] font-bold text-white xl:static xl:ml-0.5">{{ $pendingCount }}</span>
                        @endif
                    </a>

                    <div class="relative" x-data="{ open: false }" @click.outside="open = false">
                        <button type="button" @click="open = !open" class="relative rounded-lg p-2 text-gray-600 hover:bg-gray-100" aria-label="Alerts" :aria-expanded="open">
                            <x-fin.icon name="bell" />
                            @if (count($alerts))
                                <span class="absolute right-1 top-1 flex h-4 min-w-4 items-center justify-center rounded-full bg-red-600 px-1 text-[10px] font-bold text-white">{{ count($alerts) }}</span>
                            @endif
                        </button>
                        <div x-show="open" x-transition.origin.top.right x-cloak class="absolute right-0 mt-2 w-80 rounded-xl border border-gray-200 bg-white shadow-lg">
                            <div class="flex items-center justify-between border-b border-gray-100 px-4 py-3">
                                <p class="text-sm font-semibold text-gray-900">Alerts</p>
                                <a href="{{ route('fin.alerts') }}" class="text-xs font-medium text-indigo-600 hover:text-indigo-800">View all</a>
                            </div>
                            <div class="max-h-96 overflow-y-auto p-1.5">
                                @forelse ($alerts as $a)
                                    <a href="{{ $a['url'] }}" class="flex gap-3 rounded-lg px-3 py-2.5 hover:bg-gray-50">
                                        <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full {{ ['danger' => 'bg-red-500', 'warning' => 'bg-amber-500', 'info' => 'bg-indigo-500'][$a['level']] ?? 'bg-gray-400' }}"></span>
                                        <span class="min-w-0">
                                            <span class="block text-sm font-medium text-gray-900">{{ $a['title'] }}</span>
                                            <span class="block text-xs text-gray-500">{{ $a['detail'] }}</span>
                                        </span>
                                    </a>
                                @empty
                                    <p class="px-3 py-6 text-center text-sm text-gray-500">Nothing needs attention right now.</p>
                                @endforelse
                            </div>
                        </div>
                    </div>

                    <a href="{{ route('fin.help') }}" class="hidden rounded-lg p-2 text-gray-600 hover:bg-gray-100 sm:inline-flex" aria-label="Help" title="Help">
                        <x-fin.icon name="help" />
                    </a>

                    <div class="relative" x-data="{ open: false }" @click.outside="open = false">
                        <button type="button" @click="open = !open" class="flex items-center gap-2 rounded-lg p-1.5 hover:bg-gray-100" aria-label="Profile menu" :aria-expanded="open">
                            <span class="flex h-8 w-8 items-center justify-center rounded-full bg-indigo-600 text-xs font-semibold text-white">{{ $user->initials() }}</span>
                            <x-fin.icon name="chevron-down" class="hidden h-4 w-4 text-gray-500 sm:block" />
                        </button>
                        <div x-show="open" x-transition.origin.top.right x-cloak class="absolute right-0 mt-2 w-60 rounded-xl border border-gray-200 bg-white p-1.5 shadow-lg">
                            <div class="border-b border-gray-100 px-3 py-2.5">
                                <p class="truncate text-sm font-semibold text-gray-900">{{ $user->name }}</p>
                                <p class="truncate text-xs text-gray-500">{{ $user->financeRoleLabel() }}</p>
                            </div>
                            <a href="{{ route('fin.profile') }}" class="mt-1 flex items-center gap-2.5 rounded-lg px-3 py-2 text-sm text-gray-700 hover:bg-gray-50"><x-fin.icon name="user" class="h-4 w-4 text-gray-400" />Profile & access</a>
                            <a href="{{ route('fin.help') }}" class="flex items-center gap-2.5 rounded-lg px-3 py-2 text-sm text-gray-700 hover:bg-gray-50"><x-fin.icon name="help" class="h-4 w-4 text-gray-400" />Help</a>
                            <form method="POST" action="{{ route('fin.lock') }}">@csrf<button class="flex w-full items-center gap-2.5 rounded-lg px-3 py-2 text-left text-sm text-gray-700 hover:bg-gray-50"><x-fin.icon name="lock" class="h-4 w-4 text-gray-400" />Lock Finance now</button></form>
                            <form method="POST" action="{{ route('fin.locale') }}" class="flex items-center gap-2.5 px-3 py-2 text-sm text-gray-700">
                                @csrf <x-fin.icon name="globe" class="h-4 w-4 text-gray-400" />
                                <button name="locale" value="en" class="rounded px-1.5 py-0.5 {{ app()->getLocale() === 'en' ? 'bg-gray-100 font-semibold text-gray-900' : 'hover:bg-gray-100' }}">English</button>
                                <button name="locale" value="sw" class="rounded px-1.5 py-0.5 {{ app()->getLocale() === 'sw' ? 'bg-gray-100 font-semibold text-gray-900' : 'hover:bg-gray-100' }}">Kiswahili</button>
                            </form>
                            <form method="POST" action="{{ route('fin.lock') }}">@csrf<input type="hidden" name="leave" value="1"><button class="flex w-full items-center gap-2.5 rounded-lg px-3 py-2 text-left text-sm text-gray-700 hover:bg-gray-50"><x-fin.icon name="chevron-right" class="h-4 w-4 rotate-180 text-gray-400" />Back to admin</button></form>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button class="flex w-full items-center gap-2.5 rounded-lg px-3 py-2 text-left text-sm text-gray-700 hover:bg-gray-50"><x-fin.icon name="logout" class="h-4 w-4 text-gray-400" />Sign out</button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </header>

        @if (\App\Finance\Support\FinanceSettings::get('demo_data') === '1')
            <div class="border-b border-amber-200 bg-amber-50 px-4 py-2 text-center text-xs font-medium text-amber-800 sm:px-6">
                Local test copy with DEMO data (records marked “DEMO”). Not the live MbunieHub database. No money, email or SMS leaves this system.
            </div>
        @endif

        <main class="px-4 py-6 sm:px-6 lg:px-8">
            <x-fin.flash />
            {{ $slot }}
        </main>
    </div>
</div>
@stack('scripts')
    <x-idle-guard />
</body>
</html>
