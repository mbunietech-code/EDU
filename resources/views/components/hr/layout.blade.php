@props(['title' => 'HR', 'module' => null, 'crumbs' => []])
@php
    $user = auth()->user();
    $badges = $hrBadges ?? ['approvals' => 0, 'tasks' => 0, 'messages' => 0, 'alerts' => []];
    $visible = function ($m) use ($user) {
        if ($m['perm'] === null) return true;
        if ($m['perm'] === 'team') return $user->hrCan('hr.people.view') || $user->isLineManager();
        return $user->hrCan($m['perm']);
    };
    $groups = collect(config('hr.groups'))->map(fn ($items) => collect($items)->filter($visible))->filter->isNotEmpty();
    $current = collect(config('hr.groups'))->flatten(1)->firstWhere('key', $module);
    $quick = array_filter([
        hr_can('hr.people.manage') ? ['Person', route('hr.people.create'), 'users'] : null,
        hr_can('hr.people.manage') || hr_can('hr.leave.manage') ? ['Event', route('hr.calendar', ['new' => 1]), 'calendar'] : null,
        ['Leave request', route('hr.leave.index', ['new' => 1]), 'sun'],
        ['Request', route('hr.approvals.index', ['tab' => 'mine', 'new' => 1]), 'inbox'],
        hr_can('hr.recruit') ? ['Vacancy', route('hr.recruitment.index', ['new' => 1]), 'search'] : null,
        hr_can('hr.announce') ? ['Announcement', route('hr.announcements.index', ['new' => 1]), 'megaphone'] : null,
    ]);
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" class="h-full bg-gray-50">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title }} · HR · MbunieHub</title>
    <link rel="icon" href="{{ \App\Support\Branding::faviconUrl() ?? asset('images/mbuniehub-logo.png') }}">
    @vite(['resources/css/hr.css', 'resources/js/hr.js'])
</head>
<body class="h-full font-sans text-gray-900 antialiased"
      x-data="{ sidebar: false, collapsed: (() => { try { return localStorage.getItem('hr.sidebar') === '1' } catch (e) { return false } })() }"
      x-init="$watch('collapsed', v => { try { localStorage.setItem('hr.sidebar', v ? '1' : '0') } catch (e) {} })"
      @keydown.escape.window="sidebar = false">
<div class="min-h-full">
    <aside class="fixed inset-y-0 left-0 z-40 flex w-72 -translate-x-full flex-col bg-gray-900 lg:translate-x-0"
           :class="[sidebar ? '!translate-x-0 transition-transform duration-200' : '', collapsed ? 'lg:!w-20' : '']" aria-label="HR modules">
        <div class="flex h-16 shrink-0 items-center justify-between border-b border-gray-800 px-5">
            <a href="{{ route('hr.dashboard') }}" class="flex items-center gap-3">
                <x-hr.logo class="h-9 w-9" />
                <span class="leading-tight" :class="collapsed && 'lg:hidden'">
                    <span class="block text-[11px] font-semibold uppercase tracking-[0.18em] text-gray-400">MbunieHub</span>
                    <span class="block text-sm font-bold tracking-wide text-white">HR workspace</span>
                </span>
            </a>
            <button type="button" class="rounded-md p-1 text-gray-400 hover:text-white lg:hidden" @click="sidebar = false" aria-label="Close menu"><x-hr.icon name="x" /></button>
        </div>
        <nav class="flex-1 overflow-y-auto px-3 py-3">
            @if ($user->person)
                <a href="{{ route('hr.me') }}" title="{{ hr_t('My HR') }}" class="mb-2 flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium {{ $module === 'me' ? 'bg-indigo-600 text-white' : 'text-gray-300 hover:bg-gray-800 hover:text-white' }}">
                    <x-hr.icon name="user" class="h-5 w-5 shrink-0" /><span :class="collapsed && 'lg:hidden'">{{ hr_t('My HR') }}</span>
                </a>
            @endif
            @foreach ($groups as $group => $items)
                @php $open = $items->contains('key', $module) || $loop->first; @endphp
                <div x-data="{ open: @js($open) }" class="mb-1">
                    <button type="button" @click="open = !open" class="flex w-full items-center justify-between px-3 pb-1 pt-3 text-[11px] font-semibold uppercase tracking-wider text-gray-500 hover:text-gray-300" :class="collapsed && 'lg:hidden'" :aria-expanded="open">
                        {{ hr_t($group) }} <x-hr.icon name="chevron-down" class="h-3 w-3 transition-transform" ::class="open ? '' : '-rotate-90'" />
                    </button>
                    <div x-show="open || collapsed" class="space-y-0.5">
                        @foreach ($items as $m)
                            @php $active = $module === $m['key']; @endphp
                            <a href="{{ route($m['route']) }}" title="{{ $m['label'] }}"
                               class="group flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium {{ $active ? 'bg-indigo-600 text-white' : 'text-gray-300 hover:bg-gray-800 hover:text-white' }}">
                                <span class="w-5 shrink-0 text-[11px] font-semibold tabular-nums {{ $active ? 'text-indigo-100' : 'text-gray-500' }}" :class="collapsed && 'lg:hidden'">{{ $m['no'] }}</span>
                                <x-hr.icon :name="$m['icon']" class="h-5 w-5 shrink-0 {{ $active ? 'text-white' : 'text-gray-400 group-hover:text-gray-200' }}" />
                                <span class="truncate" :class="collapsed && 'lg:hidden'">{{ hr_t($m['label']) }}</span>
                                @if ($m['key'] === 'approvals' && $badges['approvals'])
                                    <span class="ml-auto rounded-full bg-amber-400 px-2 py-0.5 text-[11px] font-bold text-gray-900" :class="collapsed && 'lg:hidden'">{{ $badges['approvals'] }}</span>
                                @endif
                            </a>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </nav>
        <div class="shrink-0 border-t border-gray-800 p-3">
            @php $backAdmin = $user->is_admin || $user->isSuperAdmin(); @endphp
            <form method="POST" action="{{ route('hr.lock') }}" class="mb-2">@csrf<input type="hidden" name="leave" value="1">
                <button type="submit" title="{{ $backAdmin ? 'Back to admin' : 'Back to site' }}" class="flex w-full items-center gap-3 rounded-lg px-3 py-2 text-left text-sm font-medium text-gray-300 hover:bg-gray-800 hover:text-white">
                    <x-hr.icon name="chevron-right" class="h-5 w-5 shrink-0 rotate-180" /><span :class="collapsed && 'lg:hidden'">{{ $backAdmin ? 'Back to admin' : 'Back to site' }}</span>
                </button>
            </form>
            <div class="flex items-center gap-3 rounded-lg px-2 py-2">
                <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-gray-700 text-xs font-semibold text-white">{{ $user->initials() }}</span>
                <div class="min-w-0 flex-1" :class="collapsed && 'lg:hidden'">
                    <p class="truncate text-sm font-medium text-white">{{ $user->name }}</p>
                    <p class="truncate text-xs text-gray-400">{{ $user->hrRoleLabel() }}</p>
                </div>
            </div>
        </div>
    </aside>
    <div x-show="sidebar" x-transition.opacity class="fixed inset-0 z-30 bg-gray-900/50 lg:hidden" @click="sidebar = false" x-cloak></div>

    <div class="lg:pl-72" :class="collapsed && 'lg:!pl-20'">
        <header class="sticky top-0 z-20 border-b border-gray-200 bg-white">
            <div class="flex h-16 items-center gap-1.5 px-3 sm:px-6">
                {{-- 01 sidebar toggle --}}
                <button type="button" class="rounded-lg p-2 text-gray-600 hover:bg-gray-100 lg:hidden" @click="sidebar = true" aria-label="Open menu"><x-hr.icon name="menu" class="h-6 w-6" /></button>
                <button type="button" class="hidden rounded-lg p-2 text-gray-600 hover:bg-gray-100 lg:inline-flex" @click="collapsed = !collapsed" aria-label="Collapse or expand the sidebar"><x-hr.icon name="menu" class="h-5 w-5" /></button>
                {{-- 02 breadcrumbs --}}
                <nav class="hidden min-w-0 items-center gap-1.5 text-sm md:flex" aria-label="Breadcrumb">
                    <a href="{{ route('hr.dashboard') }}" class="font-medium text-gray-500 hover:text-gray-800">HR</a>
                    @if ($current)<x-hr.icon name="chevron-right" class="h-3.5 w-3.5 text-gray-400" /><a href="{{ route($current['route']) }}" class="truncate font-medium {{ $crumbs ? 'text-gray-500' : 'text-gray-900' }}">{{ hr_t($current['label']) }}</a>@endif
                    @foreach ($crumbs as $label => $url)
                        <x-hr.icon name="chevron-right" class="h-3.5 w-3.5 text-gray-400" />
                        @if ($url)<a href="{{ $url }}" class="truncate font-medium text-gray-500">{{ $label }}</a>@else<span class="truncate font-medium text-gray-900">{{ $label }}</span>@endif
                    @endforeach
                </nav>
                {{-- 03 search --}}
                <form action="{{ route('hr.search') }}" method="GET" class="ml-auto hidden w-full max-w-xs lg:block" role="search">
                    <div class="relative">
                        <x-hr.icon name="search" class="pointer-events-none absolute left-3 top-2.5 h-4 w-4 text-gray-400" />
                        <input name="q" value="{{ request('q') }}" placeholder="{{ hr_t('Search people…') }}" aria-label="Search" class="block w-full rounded-lg border-gray-300 py-2 pl-9 pr-3 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                    </div>
                </form>
                <div class="ml-auto flex items-center gap-0.5 lg:ml-2">
                    <a href="{{ route('hr.search') }}" class="rounded-lg p-2 text-gray-600 hover:bg-gray-100 lg:hidden" aria-label="Search"><x-hr.icon name="search" /></a>
                    <x-lang-switch :action="route('hr.locale')" />
                    @if (auth()->user()->is_admin)
                        <a href="{{ route('admin.calendar.index') }}" title="Calendar" aria-label="Calendar" class="rounded-lg p-2 text-gray-600 hover:bg-gray-100">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5" /></svg>
                        </a>
                    @endif
                    {{-- 04 quick add --}}
                    <div class="relative" x-data="{ open: false }" @click.outside="open = false">
                        <button type="button" @click="open = !open" class="inline-flex items-center gap-1.5 rounded-lg bg-indigo-600 px-3 py-2 text-sm font-semibold text-white hover:bg-indigo-700" :aria-expanded="open"><x-hr.icon name="plus" class="h-4 w-4" /><span class="hidden sm:inline">{{ hr_t('Quick add') }}</span></button>
                        <div x-show="open" x-transition x-cloak class="absolute right-0 mt-2 w-52 rounded-xl border border-gray-200 bg-white p-1.5 shadow-lg">
                            @foreach ($quick as [$label, $url, $icon])
                                <a href="{{ $url }}" class="flex items-center gap-2.5 rounded-lg px-3 py-2 text-sm text-gray-700 hover:bg-gray-50"><x-hr.icon :name="$icon" class="h-4 w-4 text-gray-400" />{{ $label }}</a>
                            @endforeach
                        </div>
                    </div>
                    {{-- 05 approvals --}}
                    <a href="{{ route('hr.approvals.index') }}" class="relative rounded-lg p-2 text-gray-600 hover:bg-gray-100" title="{{ hr_t('Approvals') }}" aria-label="Approvals">
                        <x-hr.icon name="check" />@if ($badges['approvals'])<span class="absolute -right-0.5 -top-0.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-amber-500 px-1 text-[10px] font-bold text-white">{{ $badges['approvals'] }}</span>@endif
                    </a>
                    {{-- 06 my tasks --}}
                    <a href="{{ route('hr.tasks') }}" class="relative hidden rounded-lg p-2 text-gray-600 hover:bg-gray-100 sm:inline-flex" title="{{ hr_t('My tasks') }}" aria-label="My tasks">
                        <x-hr.icon name="tasks" />@if ($badges['tasks'])<span class="absolute -right-0.5 -top-0.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-indigo-600 px-1 text-[10px] font-bold text-white">{{ $badges['tasks'] }}</span>@endif
                    </a>
                    {{-- 07 notifications --}}
                    <div class="relative" x-data="{ open: false }" @click.outside="open = false">
                        <button type="button" @click="open = !open" class="relative rounded-lg p-2 text-gray-600 hover:bg-gray-100" aria-label="{{ hr_t('Notifications') }}"><x-hr.icon name="bell" />@if (count($badges['alerts']))<span class="absolute right-1 top-1 flex h-4 min-w-4 items-center justify-center rounded-full bg-red-600 px-1 text-[10px] font-bold text-white">{{ count($badges['alerts']) }}</span>@endif</button>
                        <div x-show="open" x-transition x-cloak class="absolute right-0 mt-2 w-80 rounded-xl border border-gray-200 bg-white p-1.5 shadow-lg">
                            <p class="px-3 py-2 text-sm font-semibold text-gray-900">{{ hr_t('Notifications') }}</p>
                            @forelse ($badges['alerts'] as $a)
                                <a href="{{ $a['url'] }}" class="flex gap-3 rounded-lg px-3 py-2.5 hover:bg-gray-50"><span class="mt-1.5 h-2 w-2 shrink-0 rounded-full {{ $a['level'] === 'warning' ? 'bg-amber-500' : 'bg-indigo-500' }}"></span><span class="text-sm text-gray-800">{{ $a['title'] }}</span></a>
                            @empty
                                <p class="px-3 py-5 text-center text-sm text-gray-500">Nothing new.</p>
                            @endforelse
                        </div>
                    </div>
                    {{-- 08 messages --}}
                    <a href="{{ route('hr.messages') }}" class="relative hidden rounded-lg p-2 text-gray-600 hover:bg-gray-100 sm:inline-flex" title="{{ hr_t('Messages') }}" aria-label="Messages">
                        <x-hr.icon name="chat" />@if ($badges['messages'])<span class="absolute -right-0.5 -top-0.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-indigo-600 px-1 text-[10px] font-bold text-white">{{ $badges['messages'] }}</span>@endif
                    </a>
                    {{-- 09 help --}}
                    <a href="{{ route('hr.help') }}" class="hidden rounded-lg p-2 text-gray-600 hover:bg-gray-100 md:inline-flex" title="{{ hr_t('Help') }}" aria-label="Help"><x-hr.icon name="help" /></a>
                    {{-- 10 language, 11 profile, 12 department switcher --}}
                    <div class="relative" x-data="{ open: false }" @click.outside="open = false">
                        <button type="button" @click="open = !open" class="flex items-center gap-1.5 rounded-lg p-1.5 hover:bg-gray-100" aria-label="Profile menu" :aria-expanded="open">
                            <span class="flex h-8 w-8 items-center justify-center rounded-full bg-indigo-600 text-xs font-semibold text-white">{{ $user->initials() }}</span>
                        </button>
                        <div x-show="open" x-transition x-cloak class="absolute right-0 mt-2 w-64 rounded-xl border border-gray-200 bg-white p-1.5 shadow-lg">
                            <div class="border-b border-gray-100 px-3 py-2.5"><p class="truncate text-sm font-semibold">{{ $user->name }}</p><p class="truncate text-xs text-gray-500">{{ $user->hrRoleLabel() }}</p></div>
                            <a href="{{ route('hr.profile') }}" class="mt-1 flex items-center gap-2.5 rounded-lg px-3 py-2 text-sm text-gray-700 hover:bg-gray-50"><x-hr.icon name="user" class="h-4 w-4 text-gray-400" />{{ hr_t('Profile') }}</a>
                            <a href="{{ route('hr.tasks') }}" class="flex items-center gap-2.5 rounded-lg px-3 py-2 text-sm text-gray-700 hover:bg-gray-50 sm:hidden"><x-hr.icon name="tasks" class="h-4 w-4 text-gray-400" />{{ hr_t('My tasks') }}</a>
                            <a href="{{ route('hr.messages') }}" class="flex items-center gap-2.5 rounded-lg px-3 py-2 text-sm text-gray-700 hover:bg-gray-50 sm:hidden"><x-hr.icon name="chat" class="h-4 w-4 text-gray-400" />{{ hr_t('Messages') }}</a>
                            <form method="POST" action="{{ route('hr.locale') }}" class="flex items-center gap-2.5 px-3 py-2 text-sm text-gray-700">
                                @csrf <x-hr.icon name="globe" class="h-4 w-4 text-gray-400" />
                                <button name="locale" value="en" class="rounded px-1.5 py-0.5 {{ app()->getLocale() === 'en' ? 'bg-indigo-50 font-semibold text-indigo-700' : 'hover:bg-gray-100' }}">English</button>
                                <button name="locale" value="sw" class="rounded px-1.5 py-0.5 {{ app()->getLocale() === 'sw' ? 'bg-indigo-50 font-semibold text-indigo-700' : 'hover:bg-gray-100' }}">Kiswahili</button>
                            </form>
                            <form method="POST" action="{{ route('hr.lock') }}">@csrf<input type="hidden" name="leave" value="1"><button type="submit" class="flex w-full items-center gap-2.5 rounded-lg px-3 py-2 text-left text-sm text-gray-700 hover:bg-gray-50"><x-hr.icon name="chevron-right" class="h-4 w-4 rotate-180 text-gray-400" />{{ ($user->is_admin || $user->isSuperAdmin()) ? 'Back to admin' : 'Back to site' }}</button></form>
                            <p class="px-3 pt-2 text-[11px] font-semibold uppercase tracking-wider text-gray-400">Switch department</p>
                            <span class="flex items-center gap-2.5 rounded-lg px-3 py-2 text-sm font-medium text-indigo-700"><x-hr.icon name="switch" class="h-4 w-4" />HR (here)</span>
                            @foreach (config('hr.apps') as $name => $url)
                                <a href="{{ $url }}" class="flex items-center gap-2.5 rounded-lg px-3 py-2 text-sm text-gray-700 hover:bg-gray-50"><x-hr.icon name="switch" class="h-4 w-4 text-gray-400" />{{ $name }}</a>
                            @endforeach
                            @if (\App\Hr\Http\Middleware\EnsureHrUnlocked::required($user))
                                <form method="POST" action="{{ route('hr.lock') }}">@csrf<button class="flex w-full items-center gap-2.5 rounded-lg px-3 py-2 text-left text-sm text-gray-700 hover:bg-gray-50"><x-hr.icon name="lock" class="h-4 w-4 text-gray-400" />Lock HR now</button></form>
                            @endif
                            <form method="POST" action="{{ route('logout') }}" class="border-t border-gray-100 pt-1">@csrf<button class="flex w-full items-center gap-2.5 rounded-lg px-3 py-2 text-left text-sm text-gray-700 hover:bg-gray-50"><x-hr.icon name="logout" class="h-4 w-4 text-gray-400" />{{ hr_t('Sign out') }}</button></form>
                        </div>
                    </div>
                </div>
            </div>
        </header>
        @if (\App\Hr\Support\HrSettings::get('demo_data') === '1')
            <div class="border-b border-amber-200 bg-amber-50 px-4 py-2 text-center text-xs font-medium text-amber-800">Local test copy with DEMO people and records. Not the live MbunieHub database. No email or SMS is sent.</div>
        @endif
        <main class="px-4 py-6 sm:px-6 lg:px-8">
            <x-hr.flash />
            {{ $slot }}
        </main>
    </div>
</div>
@stack('scripts')
    <x-idle-guard />
</body>
</html>
