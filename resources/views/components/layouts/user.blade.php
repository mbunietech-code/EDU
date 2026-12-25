@props(['title' => config('app.name', 'MbunieEduHub'), 'header' => null])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <style>[x-cloak]{display:none!important;}</style>
    <title>{{ $title ? $title . ' | ' . config('app.name', 'MbunieEduHub') : config('app.name', 'MbunieEduHub') }}</title>
    <link rel="icon" href="{{ \App\Support\Branding::faviconUrl() ?? asset('images/mbuniehub-logo.png') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-screen bg-gray-100">
    <div class="min-h-full" x-data="{ sidebarOpen: false }">
        <aside class="fixed inset-y-0 left-0 z-40 flex w-64 flex-col bg-gray-900 transform transition-transform lg:translate-x-0"
            :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'">
            <div class="flex h-16 shrink-0 items-center justify-between gap-2 border-b border-gray-800 px-6">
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

            {{-- The link list scrolls on short screens; Sign out stays pinned below it instead of covering it. --}}
            <nav class="min-h-0 flex-1 space-y-1 overflow-y-auto overscroll-contain px-3 pb-3 pt-4">
                {{-- Seven entries instead of sixteen. Notifications (bell) and Profile & settings live in the top bar. --}}
                <x-user.sidebar-link :route="route('dashboard')" :active="request()->routeIs('dashboard')" label="Dashboard">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6A2.25 2.25 0 016 3.75h2.25A2.25 2.25 0 0110.5 6v2.25a2.25 2.25 0 01-2.25 2.25H6a2.25 2.25 0 01-2.25-2.25V6zM3.75 15.75A2.25 2.25 0 016 13.5h2.25a2.25 2.25 0 012.25 2.25V18a2.25 2.25 0 01-2.25 2.25H6A2.25 2.25 0 013.75 18v-2.25zM13.5 6a2.25 2.25 0 012.25-2.25H18A2.25 2.25 0 0120.25 6v2.25A2.25 2.25 0 0118 10.5h-2.25a2.25 2.25 0 01-2.25-2.25V6zM13.5 15.75a2.25 2.25 0 012.25-2.25H18a2.25 2.25 0 012.25 2.25V18A2.25 2.25 0 0118 20.25h-2.25A2.25 2.25 0 0113.5 18v-2.25z" />
                </x-user.sidebar-link>

                <x-user.sidebar-group label="Explore" :open="request()->routeIs('public.products.*', 'user.tools.*', 'public.scholarships.*')">
                    <x-slot:icon><path stroke-linecap="round" stroke-linejoin="round" d="M12 2.25l9 5.25-3.75 2.25L12 15.75l-5.25-3L3 7.5l9-5.25z M12 2.25v13.5 M3 12l9 5.25L21 12 M3 16.5l9 5.25 9-5.25" /></x-slot:icon>
                    <x-user.sidebar-sub :route="route('public.products.index')" :active="request()->routeIs('public.products.*')" label="Products" />
                    <x-user.sidebar-sub :route="route('user.tools.index')" :active="request()->routeIs('user.tools.*')" label="Research Tools" />
                    <x-user.sidebar-sub :route="route('public.scholarships.index')" :active="request()->routeIs('public.scholarships.*')" label="Scholarships" />
                    {{-- One click: Login with MbunieHub uses this browser's Hub session, so no second sign-in. --}}
                    <x-user.sidebar-sub :route="\App\Services\MbunieAiSync::launchUrl()" label="Mbunie AI" />
                    {{-- Mbunie VPN is bought on vpn.mbuniehub.com. --}}
                    <x-user.sidebar-sub :route="\App\Models\Product::vpnStoreUrl()" label="Mbunie VPN" target="_blank" rel="noopener" />
                </x-user.sidebar-group>

                @php($unseenResearch = \App\Models\ResearchRequest::unseenCountFor(auth()->user()))
                <x-user.sidebar-group label="Research" :open="request()->routeIs('user.research-requests.*', 'library.*', 'research.contributor.*')" :badge="$unseenResearch">
                    <x-slot:icon><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m5.231 13.481L15 17.25m-4.5-15H5.625c-.621 0-1.125.504-1.125 1.125v16.5c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9zm3.75 11.625a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z" /></x-slot:icon>
                    <x-user.sidebar-sub :route="route('user.research-requests.index')" :active="request()->routeIs('user.research-requests.*')" label="My research requests" :badge="$unseenResearch" />
                    <x-user.sidebar-sub :route="route('library.index')" :active="request()->routeIs('library.*')" label="Research library" />
                    @if (auth()->user()?->canWriteResearch())
                        <x-user.sidebar-sub :route="route('research.contributor.index')" :active="request()->routeIs('research.contributor.*')" label="My Research" />
                    @endif
                </x-user.sidebar-group>

                @php($learningLinks = [
                    ['route' => 'learn.dashboard', 'active' => 'learn.dashboard', 'label' => 'My Learning'],
                    ['route' => 'learn.categories.index', 'active' => 'learn.categories.*', 'label' => 'Categories'],
                    ['route' => 'learn.courses.index', 'active' => 'learn.courses.*', 'label' => 'Courses'],
                    ['route' => 'learn.videos.index', 'active' => 'learn.videos.*', 'label' => 'Video Lessons'],
                    ['route' => 'learn.rooms.index', 'active' => 'learn.rooms.*', 'label' => 'Live Rooms', 'badge' => \App\Models\LearningRoom::liveCountFor(auth()->user())],
                    ['route' => 'learn.calendar', 'active' => 'learn.calendar', 'label' => 'Calendar'],
                    ['route' => 'learn.progress', 'active' => 'learn.progress', 'label' => 'Progress'],
                ])
                <x-user.sidebar-group label="Learning" :open="request()->routeIs('learn.*', 'studio.*')">
                    <x-slot:icon><path stroke-linecap="round" stroke-linejoin="round" d="M4.26 10.147a60.436 60.436 0 00-.491 6.347A48.627 48.627 0 0112 20.904a48.627 48.627 0 018.232-4.41 60.46 60.46 0 00-.491-6.347m-15.482 0a50.57 50.57 0 00-2.658-.813A59.905 59.905 0 0112 3.493a59.902 59.902 0 0110.399 5.84c-.896.248-1.783.52-2.658.814m-15.482 0A50.697 50.697 0 0112 13.489a50.702 50.702 0 017.74-3.342M6.75 15a.75.75 0 100-1.5.75.75 0 000 1.5zm0 0v-3.675A55.378 55.378 0 0112 8.443m-7.007 11.55A5.981 5.981 0 006.75 15.75v-1.5" /></x-slot:icon>
                    @foreach ($learningLinks as $link)
                        <x-user.sidebar-sub :route="route($link['route'])" :active="request()->routeIs($link['active'])" :label="$link['label']" :badge="$link['badge'] ?? null" />
                    @endforeach
                    @if (auth()->user()?->canAccessStudio())
                        <x-user.sidebar-sub :route="route('studio.rooms.index')" :active="request()->routeIs('studio.*')" label="Teaching Studio" />
                    @endif
                </x-user.sidebar-group>

                <x-user.sidebar-group label="Billing" :open="request()->routeIs('user.orders.*', 'user.subscriptions.*', 'user.payments.*')">
                    <x-slot:icon><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 8.25h19.5M2.25 9h19.5m-16.5 5.25h6m-6 2.25h3m-3.75 3h15a2.25 2.25 0 002.25-2.25V6.75A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25v10.5A2.25 2.25 0 004.5 19.5z" /></x-slot:icon>
                    <x-user.sidebar-sub :route="route('user.orders.index')" :active="request()->routeIs('user.orders.*')" label="My Orders" />
                    <x-user.sidebar-sub :route="route('user.subscriptions.index')" :active="request()->routeIs('user.subscriptions.*')" label="My Subscriptions" />
                    <x-user.sidebar-sub :route="route('user.payments.index')" :active="request()->routeIs('user.payments.*')" label="Payments" />
                </x-user.sidebar-group>

                @php($unreadChat = auth()->user()->unreadChatMessagesCount())
                <x-user.sidebar-group label="Messages & Help" :open="request()->routeIs('user.chat.*', 'user.video-help.*', 'user.testimonial.*', 'user.feedback.*')" :badge="$unreadChat">
                    <x-slot:icon><path stroke-linecap="round" stroke-linejoin="round" d="M8.625 9.75a.375.375 0 11-.75 0 .375.375 0 01.75 0zm0 0H8.25m4.125 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zm0 0H12m4.125 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zm0 0h-.375M21 12c0 4.556-4.03 8.25-9 8.25a9.764 9.764 0 01-2.555-.337A5.972 5.972 0 015.41 20.97a5.969 5.969 0 01-.474-.065 4.48 4.48 0 00.978-2.025c.09-.457-.133-.901-.467-1.226C3.93 16.178 3 14.189 3 12c0-4.556 4.03-8.25 9-8.25s9 3.694 9 8.25z" /></x-slot:icon>
                    <x-user.sidebar-sub :route="route('user.chat.index')" :active="request()->routeIs('user.chat.*')" label="Messages" :badge="$unreadChat" />
                    <x-user.sidebar-sub :route="route('user.video-help.index')" :active="request()->routeIs('user.video-help.*')" label="Video help" />
                    <x-user.sidebar-sub :route="route('user.testimonial.show')" :active="request()->routeIs('user.testimonial.*')" label="Share your story" />
                    <x-user.sidebar-sub :route="route('user.feedback.create', ['from' => request()->path()])" :active="request()->routeIs('user.feedback.*')" label="Send feedback" />
                </x-user.sidebar-group>
            </nav>

            <div class="shrink-0 border-t border-gray-800 p-4">
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <x-mbui.button variant="ghost" type="submit" class="w-full justify-start !text-gray-300 hover:!bg-gray-800 hover:!text-white">
                        Sign out
                    </x-mbui.button>
                </form>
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
                    <div class="flex">
                        <h1 class="text-lg font-semibold text-gray-900">{{ $header ?? $title }}</h1>
                    </div>
                </div>
                <div class="flex items-center gap-3">
                    <x-lang-switch :action="route('ui.locale')" />
                    <x-message-bell />
                    <livewire:shared.notification-bell />
                    <x-account-menu />
                </div>
            </header>

            <main class="p-4 sm:p-6 lg:p-8">
                <x-partials.flash />
                {{ $slot }}
            </main>
        </div>
    </div>

    <script>
        document.addEventListener('alpine:init', () => {
            document.addEventListener('click', (e) => {
                if (e.target.closest('body')?.classList.contains('sidebar-open') && !e.target.closest('#sidebar') && window.innerWidth < 1024) {
                    document.querySelector('body').classList.remove('sidebar-open');
                }
            });
        });
    </script>

    <x-user.support-call />

    @livewireScripts
    @stack('scripts')
    <x-idle-guard />
</body>
</html>
