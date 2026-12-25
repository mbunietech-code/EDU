@props(['title' => config('app.name', 'MbunieEduHub'), 'header' => null])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ? $title . ' | Admin | ' . config('app.name', 'MbunieEduHub') : 'Admin | ' . config('app.name', 'MbunieEduHub') }}</title>
    <link rel="icon" href="{{ \App\Support\Branding::faviconUrl() ?? asset('images/mbuniehub-logo.png') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
    <style>[x-cloak] { display: none !important; }</style>
</head>
<body class="min-h-screen bg-gray-100" x-data="{ sidebarOpen: false }">
    <div class="min-h-full">
        <aside class="fixed inset-y-0 left-0 z-40 flex w-64 flex-col bg-gray-900 transform transition-transform lg:translate-x-0"
            :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'">
            <div class="flex h-16 items-center justify-between gap-2 border-b border-gray-800 px-6">
                <div class="flex items-center gap-2">
                    <x-brand-mark class="h-8 w-8" />
                    <span class="text-base font-bold tracking-tight text-white">MbunieEduHub</span>
                </div>
                <button type="button" class="lg:hidden text-gray-400 hover:text-white" @click="sidebarOpen = false">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <nav class="mt-4 min-h-0 flex-1 overflow-y-auto px-3 pb-3">
                <x-admin.sidebar-link :route="route('admin.dashboard')" :active="request()->routeIs('admin.dashboard')" label="Dashboard">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6A2.25 2.25 0 016 3.75h2.25A2.25 2.25 0 0110.5 6v2.25a2.25 2.25 0 01-2.25 2.25H6a2.25 2.25 0 01-2.25-2.25V6zM3.75 15.75A2.25 2.25 0 016 13.5h2.25a2.25 2.25 0 012.25 2.25V18a2.25 2.25 0 01-2.25 2.25H6A2.25 2.25 0 013.75 18v-2.25zM13.5 6a2.25 2.25 0 012.25-2.25H18A2.25 2.25 0 0120.25 6v2.25A2.25 2.25 0 0118 10.5h-2.25a2.25 2.25 0 01-2.25-2.25V6zM13.5 15.75a2.25 2.25 0 012.25-2.25H18a2.25 2.25 0 012.25 2.25V18A2.25 2.25 0 0118 20.25h-2.25A2.25 2.25 0 0113.5 18v-2.25z" />
                </x-admin.sidebar-link>

                <x-admin.sidebar-link :route="\App\Services\MbunieAiSync::launchUrl()" label="Open Mbunie AI">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 6H5.25A2.25 2.25 0 003 8.25v10.5A2.25 2.25 0 005.25 21h10.5A2.25 2.25 0 0018 18.75V10.5m-10.5 6L21 3m0 0h-5.25M21 3v5.25" />
                </x-admin.sidebar-link>

                @php
                    $canAny = fn (...$perms) => collect($perms)->contains(fn ($p) => auth()->user()->can($p));
                    $me = auth()->user();
                    $systemSectionVisible = $canAny('settings.manage', 'chatbot.manage', 'finance.access', 'vault.view', 'database.access', 'ai.access', 'team.manage');
                    $adminNavSection = match (true) {
                        request()->routeIs('admin.tasks.*', 'admin.assets.*') => 'company',
                        request()->routeIs('admin.research-requests.*', 'admin.research-supervision.*', 'admin.bulk-emails.*', 'admin.users.*', 'admin.products.*', 'admin.plans.*', 'admin.accounts.*', 'admin.tools.*', 'admin.scholarships.*', 'admin.research.*', 'library.*', 'research.contributor.*') => 'management',
                        request()->routeIs('admin.learning.*', 'studio.*', 'learn.*') => 'learning',
                        request()->routeIs('admin.orders.*', 'admin.payments.*', 'admin.chat.*', 'admin.team-chat.*', 'admin.contact-messages.*', 'admin.payment-methods.*', 'admin.subscriptions.*') => 'operations',
                        request()->routeIs('admin.reports.*', 'admin.notifications.*') => 'insights',
                        request()->routeIs('admin.activity-logs.*', 'admin.deleted-records.*', 'admin.error-logs.*', 'admin.settings.*', 'admin.chatbot.*', 'fin.*', 'admin.vault.*', 'admin.database.*', 'admin.optimization.*', 'admin.ai-assistant.*', 'admin.team.*') => 'system',
                        default => null,
                    };
                @endphp

                <div class="mt-3 space-y-2" x-data="{ openSection: @js($adminNavSection) }">
                    {{-- Company: team tasks and what Mbunie pays for --}}
                    @php
                        $myOpenTasks = auth()->user()->openTasksCount();
                        $assetsAttention = 0;
                        if (auth()->user()->can('assets.view')) {
                            try {
                                $assetsAttention = \App\Models\CompanyAsset::query()->endingWithin(\App\Models\CompanyAsset::SOON_DAYS)->count();
                            } catch (\Throwable $e) {
                                $assetsAttention = 0;
                            }
                        }
                    @endphp
                    <button type="button" @click="openSection = openSection === 'company' ? null : 'company'"
                        class="flex w-full items-center justify-between rounded-lg px-3 py-2 text-left text-xs font-semibold uppercase tracking-wider text-gray-400 hover:bg-gray-800 hover:text-white">
                        <span class="flex items-center gap-2">Company
                            @if ($myOpenTasks + $assetsAttention > 0)
                                <span class="rounded-full bg-indigo-600 px-1.5 text-[10px] font-semibold normal-case leading-4 text-white">{{ $myOpenTasks + $assetsAttention }}</span>
                            @endif
                        </span>
                        <svg class="h-4 w-4 transition-transform" :class="{ 'rotate-180': openSection === 'company' }" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5" />
                        </svg>
                    </button>

                    <div class="space-y-1 pl-1" x-show="openSection === 'company'" x-cloak>
                        <x-admin.sidebar-link :route="route('admin.tasks.index')" :active="request()->routeIs('admin.tasks.*')" label="Tasks" :badge="$myOpenTasks">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12c0 1.268-.63 2.39-1.593 3.068a3.745 3.745 0 01-1.043 3.296 3.745 3.745 0 01-3.296 1.043A3.745 3.745 0 0112 21c-1.268 0-2.39-.63-3.068-1.593a3.746 3.746 0 01-3.296-1.043 3.745 3.745 0 01-1.043-3.296A3.745 3.745 0 013 12c0-1.268.63-2.39 1.593-3.068a3.745 3.745 0 011.043-3.296 3.746 3.746 0 013.296-1.043A3.746 3.746 0 0112 3c1.268 0 2.39.63 3.068 1.593a3.746 3.746 0 013.296 1.043 3.746 3.746 0 011.043 3.296A3.745 3.745 0 0121 12z" />
                        </x-admin.sidebar-link>

                        @can('assets.view')
                        <x-admin.sidebar-link :route="route('admin.assets.index')" :active="request()->routeIs('admin.assets.*')" label="Company Assets" :badge="$assetsAttention">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M20.25 7.5l-.625 10.632a2.25 2.25 0 01-2.247 2.118H6.622a2.25 2.25 0 01-2.247-2.118L3.75 7.5M10 11.25h4M3.375 7.5h17.25c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125z" />
                        </x-admin.sidebar-link>
                        @endcan
                    </div>

                    <button type="button" @click="openSection = openSection === 'management' ? null : 'management'"
                        class="flex w-full items-center justify-between rounded-lg px-3 py-2 text-left text-xs font-semibold uppercase tracking-wider text-gray-400 hover:bg-gray-800 hover:text-white">
                        <span class="flex items-center gap-2">Management
                            @if (($mgmtWaiting = \App\Support\AdminAttention::groupTotal($me, 'management')) > 0)
                                <span class="rounded-full bg-indigo-600 px-1.5 text-[10px] font-semibold normal-case leading-4 text-white">{{ $mgmtWaiting }}</span>
                            @endif
                        </span>
                        <svg class="h-4 w-4 transition-transform" :class="{ 'rotate-180': openSection === 'management' }" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5" />
                        </svg>
                    </button>

                    <div class="space-y-1 pl-1" x-show="openSection === 'management'" x-cloak>

                @can('bulk_email.send')
                <x-admin.sidebar-link :route="route('admin.bulk-emails.index')" :active="request()->routeIs('admin.bulk-emails.*')" label="Bulk Email">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M21.75 6.75v10.5a2.25 2.25 0 01-2.25 2.25h-15a2.25 2.25 0 01-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25m19.5 0v.243a2.25 2.25 0 01-1.07 1.916l-7.5 4.615a2.25 2.25 0 01-2.36 0L3.32 8.91a2.25 2.25 0 01-1.07-1.916V6.75" />
                </x-admin.sidebar-link>
                @endcan

                @can('users.view')
                <x-admin.sidebar-link :route="route('admin.users.index')" :active="request()->routeIs('admin.users.*')" label="Users">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z" />
                </x-admin.sidebar-link>
                @endcan

                @if ($canAny('products.view', 'accounts.view'))
                @php
                    $loginsWaiting = 0;
                    try {
                        $loginsWaiting = auth()->user()->can('accounts.view') ? \App\Models\Account::awaitingSetup()->count() : 0;
                    } catch (\Throwable $e) {
                        $loginsWaiting = 0;
                    }
                @endphp
                {{-- Products, their plans, the accounts we hand out and the AI plans we bought: one place, tabs inside. --}}
                <x-admin.sidebar-link :route="auth()->user()->can('products.view') ? route('admin.products.index') : route('admin.accounts.index')"
                    :active="request()->routeIs('admin.products.*', 'admin.plans.*', 'admin.accounts.*')" label="Products & accounts" :badge="$loginsWaiting">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M20.25 7.5l-.625 10.632a2.25 2.25 0 01-2.247 2.118H6.622a2.25 2.25 0 01-2.247-2.118L3.75 7.5M10 11.25h4M3.375 7.5h17.25c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125z" />
                </x-admin.sidebar-link>
                @endif

                @can('tools.view')
                <x-admin.sidebar-link :route="route('admin.tools.index')" :active="request()->routeIs('admin.tools.*')" label="Research Tools">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 2.25l9 5.25-3.75 2.25L12 15.75l-5.25-3L3 7.5l9-5.25z" />
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 2.25v13.5" />
                </x-admin.sidebar-link>
                @endcan

                @can('scholarships.view')
                <x-admin.sidebar-link :route="route('admin.scholarships.index')" :active="request()->routeIs('admin.scholarships.*')" label="Scholarships">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4.26 10.147a60.436 60.436 0 00-.491 6.347A48.627 48.627 0 0112 20.904a48.627 48.627 0 018.232-4.41 60.46 60.46 0 00-.491-6.347m-15.482 0a50.57 50.57 0 00-2.658-.813A59.905 59.905 0 0112 3.493a59.902 59.902 0 0110.399 5.84c-.896.248-1.783.52-2.658.814m-15.482 0A50.697 50.697 0 0112 13.489a50.702 50.702 0 017.74-3.342M6.75 15a.75.75 0 100-1.5.75.75 0 000 1.5zm0 0v-3.675A55.378 55.378 0 0112 8.443" />
                </x-admin.sidebar-link>
                @endcan

                @can('research.view')
                <x-admin.sidebar-link :route="route('admin.research.index')" :active="request()->routeIs('admin.research.index') || request()->routeIs('admin.research.show') || request()->routeIs('admin.research.read') || request()->routeIs('admin.research.categories')" label="Research"
                    :badge="\App\Models\Research::pendingReviewCount()">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 6.042A8.967 8.967 0 006 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 016 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 016-2.292c1.052 0 2.062.18 3 .512v14.25A8.987 8.987 0 0018 18a8.967 8.967 0 00-6 2.292m0-14.25v14.25" />
                </x-admin.sidebar-link>
                @endcan

                @if ($me->supervisesResearchOnly())
                <x-admin.sidebar-link :route="route('admin.research-supervision.index')" :active="request()->routeIs('admin.research-supervision.*')" label="My supervised work">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 6.042A8.967 8.967 0 006 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 016 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 016-2.292c1.052 0 2.062.18 3 .512v14.25A8.987 8.987 0 0018 18a8.967 8.967 0 00-6 2.292m0-14.25v14.25" />
                </x-admin.sidebar-link>
                @endif

                @can('research_requests.view')
                <x-admin.sidebar-link :route="route('admin.research-requests.index')" :active="request()->routeIs('admin.research-requests.*')" label="Research requests"
                    :badge="\App\Models\ResearchRequest::attentionCount()">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m5.231 13.481L15 17.25m-4.5-15H5.625c-.621 0-1.125.504-1.125 1.125v16.5c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9zm3.75 11.625a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z" />
                </x-admin.sidebar-link>
                @endcan

                @can('documents.manage')
                <x-admin.sidebar-link :route="route('admin.documents.index')" :active="request()->routeIs('admin.documents.*')" label="Documents">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z" />
                </x-admin.sidebar-link>
                @endcan

                @can('feedback.manage')
                <x-admin.sidebar-link :route="route('admin.feedback.index')" :active="request()->routeIs('admin.feedback.*')" label="Customer feedback"
                    :badge="\App\Models\FeedbackReport::newCount()">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M7.5 8.25h9m-9 3H12m-9.75 1.51c0 1.6 1.123 2.994 2.707 3.227 1.129.166 2.27.293 3.423.379.35.026.67.21.865.501L12 21l2.755-4.133a1.14 1.14 0 01.865-.501 48.172 48.172 0 003.423-.379c1.584-.233 2.707-1.626 2.707-3.228V6.741c0-1.602-1.123-2.995-2.707-3.228A48.394 48.394 0 0012 3c-2.392 0-4.744.175-7.043.513C3.373 3.746 2.25 5.14 2.25 6.741v6.018z" />
                </x-admin.sidebar-link>
                @endcan

                @can('testimonials.manage')
                <x-admin.sidebar-link :route="route('admin.testimonials.index')" :active="request()->routeIs('admin.testimonials.*')" label="Testimonials & Best of"
                    :badge="\App\Support\AdminAttention::items($me)['stories']['count'] ?? 0">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M11.48 3.499a.562.562 0 011.04 0l2.125 5.111a.563.563 0 00.475.345l5.518.442c.499.04.701.663.321.988l-4.204 3.602a.563.563 0 00-.182.557l1.285 5.385a.562.562 0 01-.84.61l-4.725-2.885a.563.563 0 00-.586 0L6.982 20.54a.562.562 0 01-.84-.61l1.285-5.386a.562.562 0 00-.182-.557l-4.204-3.602a.563.563 0 01.321-.988l5.518-.442a.563.563 0 00.475-.345L11.48 3.5z" />
                </x-admin.sidebar-link>
                @endcan

                <x-admin.sidebar-link :route="route('library.index')" :active="request()->routeIs('library.*')" label="Research Library">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 6.042A8.967 8.967 0 006 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 016 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 016-2.292c1.052 0 2.062.18 3 .512v14.25A8.987 8.987 0 0018 18a8.967 8.967 0 00-6 2.292m0-14.25v14.25" />
                </x-admin.sidebar-link>

                @if (auth()->user()?->canWriteResearch())
                <x-admin.sidebar-link :route="route('research.contributor.index')" :active="request()->routeIs('research.contributor.*')" label="My Research">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931zm0 0L19.5 7.125M18 14v4.75A2.25 2.25 0 0115.75 21H5.25A2.25 2.25 0 013 18.75V8.25A2.25 2.25 0 015.25 6H10" />
                </x-admin.sidebar-link>
                @endif
                    </div>

                    <button type="button" @click="openSection = openSection === 'learning' ? null : 'learning'"
                        class="flex w-full items-center justify-between rounded-lg px-3 py-2 text-left text-xs font-semibold uppercase tracking-wider text-gray-400 hover:bg-gray-800 hover:text-white">
                        <span>Learning</span>
                        <svg class="h-4 w-4 transition-transform" :class="{ 'rotate-180': openSection === 'learning' }" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5" />
                        </svg>
                    </button>

                    <div class="space-y-1 pl-1" x-show="openSection === 'learning'" x-cloak>

                @can('learning.view')
                <x-admin.sidebar-link :route="route('admin.learning.dashboard')" :active="request()->routeIs('admin.learning.dashboard')" label="Learning Overview">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 6a7.5 7.5 0 107.5 7.5h-7.5V6z" />
                    <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 10.5H21A7.5 7.5 0 0013.5 3v7.5z" />
                </x-admin.sidebar-link>
                @endcan

                @if ($me->can('rooms.view') || $me->canHostRooms())
                <x-admin.sidebar-link :route="route('studio.rooms.index')" :active="request()->routeIs('studio.rooms.*')" label="Live Rooms"
                    :badge="\App\Models\LearningRoom::liveCountFor($me)">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 10.5l4.72-4.72a.75.75 0 011.28.53v11.38a.75.75 0 01-1.28.53l-4.72-4.72M4.5 18.75h9a2.25 2.25 0 002.25-2.25v-9a2.25 2.25 0 00-2.25-2.25h-9A2.25 2.25 0 002.25 7.5v9a2.25 2.25 0 002.25 2.25z" />
                </x-admin.sidebar-link>
                @endif

                @if ($me->can('learning.view') || $me->canUploadLessons())
                <x-admin.sidebar-link :route="route('studio.videos.index')" :active="request()->routeIs('studio.videos.*')" label="Video Lessons">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15.91 11.672a.375.375 0 010 .656l-5.603 3.113a.375.375 0 01-.557-.328V8.887c0-.286.307-.466.557-.327l5.603 3.112z" />
                </x-admin.sidebar-link>
                @endif

                @can('learning.view')
                <x-admin.sidebar-link :route="route('admin.learning.courses.index')" :active="request()->routeIs('admin.learning.courses.*', 'admin.learning.categories.*', 'admin.learning.topics.*', 'admin.learning.enrollments.*')" label="Courses">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4.26 10.147a60.436 60.436 0 00-.491 6.347A48.627 48.627 0 0112 20.904a48.627 48.627 0 018.232-4.41 60.46 60.46 0 00-.491-6.347m-15.482 0a50.57 50.57 0 00-2.658-.813A59.905 59.905 0 0112 3.493a59.902 59.902 0 0110.399 5.84c-.896.248-1.783.52-2.658.814m-15.482 0A50.697 50.697 0 0112 13.489a50.702 50.702 0 017.74-3.342M6.75 15a.75.75 0 100-1.5.75.75 0 000 1.5zm0 0v-3.675A55.378 55.378 0 0112 8.443m-7.007 11.55A5.981 5.981 0 006.75 15.75v-1.5" />
                </x-admin.sidebar-link>

                <x-admin.sidebar-link :route="route('admin.learning.instructors.index')" :active="request()->routeIs('admin.learning.instructors.*')" label="Instructors">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 9h3.75M15 12h3.75M15 15h3.75M4.5 19.5h15a2.25 2.25 0 002.25-2.25V6.75A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25v10.5A2.25 2.25 0 004.5 19.5zm6-10.125a1.875 1.875 0 11-3.75 0 1.875 1.875 0 013.75 0zm1.294 6.336a6.721 6.721 0 01-3.17.789 6.721 6.721 0 01-3.168-.789 3.376 3.376 0 016.338 0z" />
                </x-admin.sidebar-link>

                <x-admin.sidebar-link :route="route('admin.learning.progress.index')" :active="request()->routeIs('admin.learning.progress.*')" label="Learner Progress">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 18L9 11.25l4.306 4.307a11.95 11.95 0 015.814-5.519l2.74-1.22m0 0l-5.94-2.28m5.94 2.28l-2.28 5.941" />
                </x-admin.sidebar-link>
                @endcan

                @can('rooms.view')
                <x-admin.sidebar-link :route="route('admin.learning.live.index')" :active="request()->routeIs('admin.learning.live.*')" label="Live Sessions">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9.348 14.651a3.75 3.75 0 010-5.303m5.304 0a3.75 3.75 0 010 5.303m-7.425 2.122a6.75 6.75 0 010-9.546m9.546 0a6.75 6.75 0 010 9.546M5.106 18.894c-3.808-3.808-3.808-9.98 0-13.789m13.788 0c3.808 3.808 3.808 9.981 0 13.79M12 12h.008v.007H12V12zm.375 0a.375.375 0 11-.75 0 .375.375 0 01.75 0z" />
                </x-admin.sidebar-link>

                <x-admin.sidebar-link :route="route('admin.learning.attendance.index')" :active="request()->routeIs('admin.learning.attendance.*')" label="Attendance">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M11.35 3.836c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 00.75-.75 2.25 2.25 0 00-.1-.664m-5.8 0A2.251 2.251 0 0113.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m8.9-4.414c.376.023.75.05 1.124.08 1.131.094 1.976 1.057 1.976 2.192V16.5A2.25 2.25 0 0118 18.75h-2.25m-7.5-10.5H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V18.75m-7.5-10.5h6.375c.621 0 1.125.504 1.125 1.125v9.375m-8.25-3l1.5 1.5 3-3.75" />
                </x-admin.sidebar-link>
                @endcan

                <x-admin.sidebar-link :route="route('learn.dashboard')" :active="request()->routeIs('learn.*')" label="Learning Library">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 3v11.25A2.25 2.25 0 006 16.5h2.25M3.75 3h-1.5m1.5 0h16.5m0 0h1.5m-1.5 0v11.25A2.25 2.25 0 0118 16.5h-2.25m-7.5 0h7.5m-7.5 0l-1 3m8.5-3l1 3m0 0l.5 1.5m-.5-1.5h-9.5m0 0l-.5 1.5M9 11.25v-5.25l4.5 2.625L9 11.25z" />
                </x-admin.sidebar-link>
                    </div>

                    <button type="button" @click="openSection = openSection === 'operations' ? null : 'operations'"
                        class="flex w-full items-center justify-between rounded-lg px-3 py-2 text-left text-xs font-semibold uppercase tracking-wider text-gray-400 hover:bg-gray-800 hover:text-white">
                        <span class="flex items-center gap-2">Operations
                            @if (($opsWaiting = \App\Support\AdminAttention::groupTotal($me, 'operations')) > 0)
                                <span class="rounded-full bg-indigo-600 px-1.5 text-[10px] font-semibold normal-case leading-4 text-white">{{ $opsWaiting }}</span>
                            @endif
                        </span>
                        <svg class="h-4 w-4 transition-transform" :class="{ 'rotate-180': openSection === 'operations' }" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5" />
                        </svg>
                    </button>

                    <div class="space-y-1 pl-1" x-show="openSection === 'operations'" x-cloak>

                @can('orders.view')
                <x-admin.sidebar-link :route="route('admin.orders.index')" :active="request()->routeIs('admin.orders.*')" label="Orders">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 10.5V6a3.75 3.75 0 10-7.5 0v4.5m11.356-1.993l1.263 12c.07.665-.45 1.243-1.119 1.243H4.25a1.125 1.125 0 01-1.12-1.243l1.264-12A1.125 1.125 0 015.513 7.5h12.974c.576 0 1.059.435 1.119 1.007z" />
                </x-admin.sidebar-link>
                @endcan

                @can('payments.view')
                <x-admin.sidebar-link :route="route('admin.payments.index')" :active="request()->routeIs('admin.payments.*')" label="Payments"
                    :badge="\App\Models\Payment::where('status', 'pending')->count()">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 8.25h19.5m-19.5 5.25h19.5m-16.5 5.25h13.5" />
                </x-admin.sidebar-link>
                @endcan

                @can('vpn.view')
                <x-admin.sidebar-link :route="route('admin.vpn.index')" :active="request()->routeIs('admin.vpn.*')" label="Mbunie VPN"
                    :badge="app(\App\Services\MvpnClient::class)->paymentsToReview()">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z" />
                </x-admin.sidebar-link>
                @endcan

                @can('chat.view')
                <x-admin.sidebar-link :route="route('admin.chat.index')" :active="request()->routeIs('admin.chat.*')" label="Messages" :badge="auth()->user()->unreadChatMessagesCount()">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M8.625 9.75a.375.375 0 11-.75 0 .375.375 0 01.75 0zm0 0H8.25m4.125 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zm0 0H12m4.125 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zm0 0h-.375M21 12c0 4.556-4.03 8.25-9 8.25a9.764 9.764 0 01-2.555-.337A5.972 5.972 0 015.41 20.97a5.969 5.969 0 01-.474-.065 4.48 4.48 0 00.978-2.025c.09-.457-.133-.901-.467-1.226C3.93 16.178 3 14.189 3 12c0-4.556 4.03-8.25 9-8.25s9 3.694 9 8.25z" />
                </x-admin.sidebar-link>
                @endcan

                @if (\App\Services\VideoHelpService::canAnswer(auth()->user()))
                <x-admin.sidebar-link :route="route('admin.video-help.index')" :active="request()->routeIs('admin.video-help.*')" label="Video help">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 10.5l4.72-4.72a.75.75 0 011.28.53v11.38a.75.75 0 01-1.28.53l-4.72-4.72M4.5 18.75h9a2.25 2.25 0 002.25-2.25v-9a2.25 2.25 0 00-2.25-2.25h-9A2.25 2.25 0 002.25 7.5v9a2.25 2.25 0 002.25 2.25z" />
                </x-admin.sidebar-link>
                @endif

                <x-admin.sidebar-link :route="route('admin.team-chat.index')" :active="request()->routeIs('admin.team-chat.*')" label="Team Chat" :badge="auth()->user()->unreadTeamChatMessagesCount()">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M18 18.72a9.094 9.094 0 003.741-.479 3 3 0 00-4.682-2.72m.94 3.198l.001.031c0 .225-.012.447-.037.666A11.944 11.944 0 0112 21c-2.17 0-4.207-.576-5.963-1.584A6.062 6.062 0 016 18.719m12 0a5.971 5.971 0 00-.941-3.197m0 0A5.995 5.995 0 0012 12.75a5.995 5.995 0 00-5.058 2.772m0 0a3 3 0 00-4.681 2.72 8.986 8.986 0 003.74.477m.94-3.197a5.971 5.971 0 00-.94 3.197M15 6.75a3 3 0 11-6 0 3 3 0 016 0zm6 3a2.25 2.25 0 11-4.5 0 2.25 2.25 0 014.5 0zm-13.5 0a2.25 2.25 0 11-4.5 0 2.25 2.25 0 014.5 0z" />
                </x-admin.sidebar-link>

                @can('contact_messages.view')
                <x-admin.sidebar-link :route="route('admin.contact-messages.index')" :active="request()->routeIs('admin.contact-messages.*')" label="Contact Messages"
                    :badge="\App\Models\ContactMessage::where('is_read', false)->count()">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M21.75 6.75v10.5a2.25 2.25 0 01-2.25 2.25h-15a2.25 2.25 0 01-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25m19.5 0v.243a2.25 2.25 0 01-1.07 1.916l-7.5 4.615a2.25 2.25 0 01-2.36 0L3.32 8.91a2.25 2.25 0 01-1.07-1.916V6.75" />
                </x-admin.sidebar-link>
                @endcan

                @can('payment_methods.manage')
                <x-admin.sidebar-link :route="route('admin.payment-methods.index')" :active="request()->routeIs('admin.payment-methods.*')" label="Payment Methods">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M21 15.546c-.523 0-1.046.151-1.5.454a2.704 2.704 0 01-3 0 2.704 2.704 0 00-3 0 2.704 2.704 0 01-3 0 2.704 2.704 0 00-3 0 2.704 2.704 0 01-3 0 2.701 2.701 0 00-1.5-.454m5.25 3.75a2.25 2.25 0 11-4.5 0 2.25 2.25 0 014.5 0zm9 0a2.25 2.25 0 11-4.5 0 2.25 2.25 0 014.5 0z" />
                </x-admin.sidebar-link>
                @endcan

                @can('subscriptions.view')
                <x-admin.sidebar-link :route="route('admin.subscriptions.index')" :active="request()->routeIs('admin.subscriptions.*')" label="Subscriptions">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                </x-admin.sidebar-link>
                @endcan
                    </div>

                    <button type="button" @click="openSection = openSection === 'insights' ? null : 'insights'"
                        class="flex w-full items-center justify-between rounded-lg px-3 py-2 text-left text-xs font-semibold uppercase tracking-wider text-gray-400 hover:bg-gray-800 hover:text-white">
                        <span>Insights</span>
                        <svg class="h-4 w-4 transition-transform" :class="{ 'rotate-180': openSection === 'insights' }" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5" />
                        </svg>
                    </button>

                    <div class="space-y-1 pl-1" x-show="openSection === 'insights'" x-cloak>

                @can('reports.view')
                <x-admin.sidebar-link :route="route('admin.reports.customers')" :active="request()->routeIs('admin.reports.customers')" label="Valuable Customers">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M11.48 3.499a.562.562 0 011.04 0l2.125 5.111a.563.563 0 00.475.345l5.518.442c.499.04.701.663.321.988l-4.204 3.602a.563.563 0 00-.182.557l1.285 5.385a.562.562 0 01-.84.61l-4.725-2.885a.563.563 0 00-.586 0L6.982 20.54a.562.562 0 01-.84-.61l1.285-5.386a.562.562 0 00-.182-.557l-4.204-3.602a.563.563 0 01.321-.988l5.518-.442a.563.563 0 00.475-.345L11.48 3.5z" />
                </x-admin.sidebar-link>
                <x-admin.sidebar-link :route="route('admin.reports.analytics')" :active="request()->routeIs('admin.reports.analytics')" label="Analytics">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 18L9 11.25l4.306 4.307a11.95 11.95 0 015.814-5.519l2.74-1.22m0 0l-5.94-2.28m5.94 2.28l-2.28 5.941" />
                </x-admin.sidebar-link>
                <x-admin.sidebar-link :route="route('admin.reports.index')" :active="request()->routeIs('admin.reports.*') && ! request()->routeIs('admin.reports.analytics', 'admin.reports.customers')" label="Reports">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 013 19.875v-6.75zM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V8.625zM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V4.125z" />
                </x-admin.sidebar-link>
                @endcan

                <x-admin.sidebar-link :route="route('admin.notifications.index')" :active="request()->routeIs('admin.notifications.*')" label="Notifications"
                    :badge="auth()->user()->unreadNotifications()->count()">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 005.454-1.31A8.967 8.967 0 0118 9.75v-.7V9A6 6 0 006 9v.75a8.967 8.967 0 01-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 01-5.714 0m5.714 0a3 3 0 11-5.714 0" />
                </x-admin.sidebar-link>
                    </div>

                    @if ($systemSectionVisible || $canAny('activity_logs.view', 'deleted_records.view', 'error_logs.view'))
                    @php $systemErrors = auth()->user()->can('error_logs.view') ? \App\Models\ErrorLog::openCount() : 0; @endphp
                    <button type="button" @click="openSection = openSection === 'system' ? null : 'system'"
                        class="flex w-full items-center justify-between rounded-lg px-3 py-2 text-left text-xs font-semibold uppercase tracking-wider text-gray-400 hover:bg-gray-800 hover:text-white">
                        <span class="flex items-center gap-2">System
                            @if ($systemErrors > 0)
                                <span class="rounded-full bg-red-600 px-1.5 text-[10px] font-semibold normal-case leading-4 text-white">{{ $systemErrors }}</span>
                            @endif
                        </span>
                        <svg class="h-4 w-4 transition-transform" :class="{ 'rotate-180': openSection === 'system' }" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5" />
                        </svg>
                    </button>
                    <div class="space-y-1 pl-1" x-show="openSection === 'system'" x-cloak>
                @can('activity_logs.view')
                <x-admin.sidebar-link :route="route('admin.activity-logs.index')" :active="request()->routeIs('admin.activity-logs.*')" label="Activity Logs">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z" />
                </x-admin.sidebar-link>
                @endcan

                @can('deleted_records.view')
                <x-admin.sidebar-link :route="route('admin.deleted-records.index')" :active="request()->routeIs('admin.deleted-records.*')" label="Deleted Items">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" />
                </x-admin.sidebar-link>
                @endcan

                @can('error_logs.view')
                <x-admin.sidebar-link :route="route('admin.error-logs.index')" :active="request()->routeIs('admin.error-logs.*')" label="Error Logs"
                    :badge="\App\Models\ErrorLog::openCount()">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z" />
                </x-admin.sidebar-link>
                @endcan


                @can('settings.manage')
                <x-admin.sidebar-link :route="route('admin.settings.index')" :active="request()->routeIs('admin.settings.*')" label="Settings">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9.594 3.94c.09-.542.56-.94 1.11-.94h2.593c.55 0 1.02.398 1.11.94l.213 1.281c.063.374.313.686.645.87.074.04.147.083.22.127.324.196.72.257 1.075.124l1.217-.456a1.125 1.125 0 011.37.49l1.296 2.247a1.125 1.125 0 01-.26 1.431l-1.003.827c-.293.24-.438.613-.431.992a6.759 6.759 0 010 .255c-.007.378.138.75.43.99l1.005.828c.424.35.534.954.26 1.43l-1.298 2.247a1.125 1.125 0 01-1.369.491l-1.217-.456c-.355-.133-.75-.072-1.076.124a6.57 6.57 0 01-.22.128c-.331.183-.581.495-.644.869l-.213 1.28c-.09.543-.56.941-1.11.941h-2.594c-.55 0-1.02-.398-1.11-.94l-.213-1.281c-.062-.374-.312-.686-.644-.87a6.52 6.52 0 01-.22-.127c-.325-.196-.72-.257-1.076-.124l-1.217.456a1.125 1.125 0 01-1.369-.49l-1.297-2.247a1.125 1.125 0 01.26-1.431l1.004-.827c.292-.24.437-.613.43-.992a6.932 6.932 0 010-.255c.007-.378-.138-.75-.43-.99l-1.004-.828a1.125 1.125 0 01-.26-1.43l1.297-2.247a1.125 1.125 0 011.37-.491l1.216.456c.356.133.751.072 1.076-.124.072-.044.146-.087.22-.128.332-.183.582-.495.644-.869l.214-1.28z" />
                </x-admin.sidebar-link>
                @endcan

                @can('chatbot.manage')
                <x-admin.sidebar-link :route="route('admin.chatbot.edit')" :active="request()->routeIs('admin.chatbot.*')" label="Website chatbot">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M20.25 8.511c.884.284 1.5 1.128 1.5 2.097v4.286c0 1.136-.847 2.1-1.98 2.193-.34.027-.68.052-1.02.072v3.091l-3-3c-1.354 0-2.694-.055-4.02-.163a2.115 2.115 0 01-.825-.242m9.345-8.334a2.126 2.126 0 00-.476-.095 48.64 48.64 0 00-8.048 0c-1.131.094-1.976 1.057-1.976 2.192v4.286c0 .837.46 1.58 1.155 1.951m9.345-8.334V6.637c0-1.621-1.152-3.026-2.76-3.235A48.455 48.455 0 0011.25 3c-2.115 0-4.198.137-6.24.402-1.608.209-2.76 1.614-2.76 3.235v6.226c0 1.621 1.152 3.026 2.76 3.235.577.075 1.157.14 1.74.194V21l4.155-4.155" />
                </x-admin.sidebar-link>
                @endcan

                @if (auth()->user()->hasFinanceAccess())
                <x-admin.sidebar-link :route="route('fin.home')" :active="request()->routeIs('fin.*')" label="Finance">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 18.75a60.07 60.07 0 0115.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 013 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.625c.621 0 1.125.504 1.125 1.125v.375m-18 0h18M3.75 6.75h16.5M4.5 6.75v10.5c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V6.75M8.25 9.75h7.5M8.25 12.75h5.25" />
                </x-admin.sidebar-link>
                @endif

                @if (auth()->user()->hasHrAccess())
                <x-admin.sidebar-link :route="route('hr.dashboard')" :active="request()->routeIs('hr.*')" label="HR">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z" />
                </x-admin.sidebar-link>
                @endif

                @if (auth()->user()->hasDigitalAccess())
                <x-admin.sidebar-link :route="route('dm.dashboard')" :active="request()->routeIs('dm.*')" label="Digital Marketing">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M10.34 15.84c-.688-.06-1.386-.09-2.09-.09H7.5a4.5 4.5 0 110-9h.75c.704 0 1.402-.03 2.09-.09m0 9.18c.253.962.584 1.892.985 2.783.247.55.06 1.21-.463 1.511l-.657.38c-.551.318-1.26.117-1.527-.461a20.845 20.845 0 01-1.44-4.282m3.102.069a18.03 18.03 0 01-.59-4.59c0-1.586.205-3.124.59-4.59m0 9.18a23.848 23.848 0 018.835 2.535M10.34 6.66a23.847 23.847 0 008.835-2.535m0 0A23.74 23.74 0 0018.795 3m.38 1.125a23.91 23.91 0 011.014 5.395m-1.014 8.855c-.118.38-.245.754-.38 1.125m.38-1.125a23.91 23.91 0 001.014-5.395m0-3.46c.495.413.811 1.035.811 1.73 0 .695-.316 1.317-.811 1.73m0-3.46a24.347 24.347 0 010 3.46" />
                </x-admin.sidebar-link>
                @endif

                @can('vault.view')
                <x-admin.sidebar-link :route="route('admin.vault.pin')" :active="request()->routeIs('admin.vault.*')" label="Password vault">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 5.25a3 3 0 013 3m3 0a6 6 0 01-7.029 5.912c-.563-.097-1.159.026-1.563.43L10.5 17.25H8.25v2.25H6v2.25H2.25v-2.818c0-.597.237-1.17.659-1.591l6.499-6.499c.404-.404.527-1 .43-1.563A6 6 0 1121.75 8.25z" />
                </x-admin.sidebar-link>
                @endcan

                @can('database.access')
                <x-admin.sidebar-link :route="route('admin.database.index')" :active="request()->routeIs('admin.database.*')" label="Database">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M20.25 6.375c0 2.278-3.694 4.125-8.25 4.125S3.75 8.653 3.75 6.375m16.5 0c0-2.278-3.694-4.125-8.25-4.125S3.75 4.097 3.75 6.375m16.5 0v11.25c0 2.278-3.694 4.125-8.25 4.125s-8.25-1.847-8.25-4.125V6.375m16.5 0v3.75m-16.5-3.75v3.75m16.5 0v3.75C20.25 16.153 16.556 18 12 18s-8.25-1.847-8.25-4.125v-3.75m16.5 0c0 2.278-3.694 4.125-8.25 4.125s-8.25-1.847-8.25-4.125" />
                </x-admin.sidebar-link>
                @endcan

                @can('database.access')
                <x-admin.sidebar-link :route="route('admin.optimization.index')" :active="request()->routeIs('admin.optimization.*')" label="AI Optimization">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9.813 15.904L9 18.75l-.813-2.846a4.5 4.5 0 00-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 003.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 003.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 00-3.09 3.09zM18.259 8.715L18 9.75l-.259-1.035a3.375 3.375 0 00-2.455-2.456L14.25 6l1.036-.259a3.375 3.375 0 002.455-2.456L18 2.25l.259 1.035a3.375 3.375 0 002.456 2.456L21.75 6l-1.035.259a3.375 3.375 0 00-2.456 2.456z" />
                </x-admin.sidebar-link>
                @endcan

                @can('ai.access')
                <x-admin.sidebar-link :route="route('admin.ai-assistant.index')" :active="request()->routeIs('admin.ai-assistant.*')" label="AI Assistant">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M8.625 12a.375.375 0 11-.75 0 .375.375 0 01.75 0zm0 0H8.25m4.125 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zm0 0H12m4.125 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zm0 0h-.375M21 12c0 4.556-4.03 8.25-9 8.25a9.764 9.764 0 01-2.555-.337A5.972 5.972 0 015.41 20.97a5.969 5.969 0 01-.474-.065 4.48 4.48 0 00.978-2.025c.09-.457-.133-.901-.467-1.226C3.93 16.178 3 14.189 3 12c0-4.556 4.03-8.25 9-8.25s9 3.694 9 8.25z" />
                </x-admin.sidebar-link>
                @endcan

                @can('team.manage')
                <x-admin.sidebar-link :route="route('admin.team.index')" :active="request()->routeIs('admin.team.*')" label="Team">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M18 18.72a9.094 9.094 0 003.741-.479 3 3 0 00-4.682-2.72m.94 3.198l.001.031c0 .225-.012.447-.037.666A11.944 11.944 0 0112 21c-2.17 0-4.207-.576-5.963-1.584A6.062 6.062 0 016 18.719m12 0a5.971 5.971 0 00-.941-3.197m0 0A5.995 5.995 0 0012 12.75a5.995 5.995 0 00-5.058 2.772m0 0a3 3 0 00-4.681 2.72 8.986 8.986 0 003.74.477m.94-3.197a5.971 5.971 0 00-.94 3.197M15 6.75a3 3 0 11-6 0 3 3 0 016 0zm6 3a2.25 2.25 0 11-4.5 0 2.25 2.25 0 014.5 0zm-13.5 0a2.25 2.25 0 11-4.5 0 2.25 2.25 0 014.5 0z" />
                </x-admin.sidebar-link>
                @endcan
                    </div>
                    @endif
                </div>
            </nav>

            <div class="shrink-0 border-t border-gray-800 p-2">
                <div class="grid grid-cols-2 gap-2">
                    <a href="{{ route('public.home') }}" class="inline-flex min-w-0 items-center justify-center gap-1.5 rounded-lg px-2 py-2 text-xs font-medium text-gray-300 hover:bg-gray-800 hover:text-white">
                        <svg class="h-3.5 w-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 15L3 9m0 0l6-6M3 9h12a6 6 0 010 12h-3" />
                        </svg>
                        <span class="truncate">Public Site</span>
                    </a>
                    <form method="POST" action="{{ route('logout') }}" class="m-0">
                    @csrf
                        <button type="submit" class="inline-flex w-full items-center justify-center gap-1.5 rounded-lg px-2 py-2 text-xs font-medium text-gray-300 hover:bg-gray-800 hover:text-white">
                            <svg class="h-3.5 w-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 9V5.25A2.25 2.25 0 0013.5 3h-6A2.25 2.25 0 005.25 5.25v13.5A2.25 2.25 0 007.5 21h6a2.25 2.25 0 002.25-2.25V15m3 0l3-3m0 0l-3-3m3 3H9" />
                            </svg>
                            <span class="truncate">Sign out</span>
                        </button>
                    </form>
                </div>
            </div>
        </aside>

        <div x-show="sidebarOpen" x-transition.opacity @click="sidebarOpen = false" class="fixed inset-0 z-30 bg-gray-900/50 lg:hidden"></div>

        <div class="lg:pl-64">
            <header class="sticky top-0 z-30 flex h-16 items-center justify-between border-b border-gray-200 bg-white px-4 sm:px-6">
                <div class="flex items-center gap-3">
                    <button type="button" class="lg:hidden p-2 rounded-lg text-gray-600 hover:bg-gray-100" @click="sidebarOpen = true">
                        <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5" />
                        </svg>
                    </button>
                    <h1 class="text-lg font-semibold text-gray-900">{{ $header ?? $title }}</h1>
                </div>
                <div class="flex items-center gap-3">
                    <x-lang-switch :action="route('ui.locale')" />
                    {{-- Calendar: events and reminders. The dot shows how many are on today. --}}
                    @php($calendarToday = \App\Models\CalendarEvent::todayCountFor(auth()->user()))
                    <a href="{{ route('admin.calendar.index') }}" title="Calendar" aria-label="Calendar"
                       class="relative rounded-lg p-2 transition {{ request()->routeIs('admin.calendar.*') ? 'bg-gray-100 text-gray-900' : 'text-gray-600 hover:bg-gray-100 hover:text-gray-900' }}">
                        <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5" />
                        </svg>
                        @if ($calendarToday > 0)
                            <span class="absolute -top-0.5 -right-0.5 inline-flex h-5 min-w-5 items-center justify-center rounded-full bg-gray-900 px-1.5 text-xs font-semibold text-white">{{ $calendarToday > 9 ? '9+' : $calendarToday }}</span>
                        @endif
                    </a>
                    {{-- Team notes: every admin and helpdesk member. The dot = notes others added since your last visit. --}}
                    @php($unseenNotes = \App\Models\StickyNote::unseenCountFor(auth()->user()))
                    <a href="{{ route('admin.sticky-notes.index') }}" title="Team notes" aria-label="Team notes"
                       class="group relative rounded-lg p-2 transition {{ request()->routeIs('admin.sticky-notes.*') ? 'bg-gray-100 text-gray-700' : 'text-gray-600 hover:bg-gray-100 hover:text-gray-700' }}">
                        <svg class="h-6 w-6 transition-transform duration-300 group-hover:-rotate-12 group-hover:scale-110" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 3.75H6A2.25 2.25 0 003.75 6v12A2.25 2.25 0 006 20.25h8.25l6-6V6A2.25 2.25 0 0018 3.75h-2.25zM14.25 20.25v-4.5a1.5 1.5 0 011.5-1.5h4.5M7.5 8.25h9M7.5 11.25h6" />
                        </svg>
                        @if ($unseenNotes > 0)
                            <span class="absolute -top-0.5 -right-0.5 inline-flex h-5 min-w-5 items-center justify-center rounded-full bg-gray-500 px-1.5 text-xs font-semibold text-white">
                                <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-gray-500 opacity-60"></span>
                                <span class="relative">{{ $unseenNotes > 9 ? '9+' : $unseenNotes }}</span>
                            </span>
                        @endif
                    </a>
                    <x-message-bell />
                    <livewire:shared.notification-bell />
                    <x-account-menu />
                </div>
            </header>

            <main class="p-4 sm:p-6 lg:p-8">
                @if (\App\Support\DevSettings::adminDebugEnabled())
                    <div class="mb-4 flex items-center justify-between gap-3 rounded-lg border border-gray-300 bg-gray-100 px-4 py-2.5 text-sm text-gray-900">
                        <span><strong>Error details are ON</strong> for admins. Visitors still see the friendly page.</span>
                        @can('settings.manage')
                            <a href="{{ route('admin.settings.index') }}" class="shrink-0 font-semibold underline">Turn off</a>
                        @endcan
                    </div>
                @endif
                <x-partials.flash />
                {{ $slot }}
            </main>
        </div>
    </div>

    {{-- Video help calls (admins who may answer) and AI Assistant alerts ring here, on every admin page. --}}
    @if (auth()->user()?->is_admin)
        <x-admin.video-help-ringer />
    @endif

    @livewireScripts
    @stack('scripts')
    <x-idle-guard />
</body>
</html>
