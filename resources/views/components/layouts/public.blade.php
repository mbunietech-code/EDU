@props(['title' => config('app.name', 'MbunieEduHub'), 'metaDescription' => null, 'bodyClass' => null])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ $title ? $title . ' | ' . config('app.name', 'MbunieEduHub') : config('app.name', 'MbunieEduHub') }}</title>

    @if ($metaDescription)
        <meta name="description" content="{{ $metaDescription }}">
    @endif

    <link rel="canonical" href="{{ url()->current() }}">
    <meta property="og:title" content="{{ $title ? $title . ' | ' . config('app.name', 'MbunieEduHub') : config('app.name', 'MbunieEduHub') }}">
    @if ($metaDescription)
        <meta property="og:description" content="{{ $metaDescription }}">
    @endif
    <meta property="og:type" content="website">
    <meta property="og:url" content="{{ url()->current() }}">

    <link rel="icon" href="{{ \App\Support\Branding::faviconUrl() ?? asset('images/mbuniehub-logo.png') }}">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body {{ $attributes->merge(['class' => 'min-h-screen bg-gray-50 ' . $bodyClass]) }}>
    <header class="bg-white/90 backdrop-blur border-b border-gray-200 sticky top-0 z-40">
        <nav class="mbui-container flex h-16 items-center justify-between">
            <div class="flex items-center gap-8">
                <a href="{{ route('public.home') }}" class="flex items-center gap-2">
                    <x-brand-mark class="h-9 w-9" />
                    <span class="text-lg font-bold tracking-tight text-gray-900">MbunieEduHub</span>
                </a>

                <div class="hidden md:flex items-center gap-6 text-sm font-medium text-gray-600">
                    <a href="{{ route('public.home') }}" class="hover:text-gray-900">Home</a>
                    <a href="{{ route('public.products.index') }}" class="hover:text-gray-900">AI Tools</a>
                    <a href="{{ \App\Services\MbunieAiSync::launchUrl() }}" class="font-semibold text-indigo-600 hover:text-indigo-800">Mbunie AI</a>
                    <a href="{{ route('public.scholarships.index') }}" class="hover:text-gray-900">Scholarships</a>
                    <a href="{{ route('research.index') }}" class="hover:text-gray-900">Research</a>
                    <a href="{{ route('public.about') }}" class="hover:text-gray-900">About</a>
                    <a href="{{ route('public.faq') }}" class="hover:text-gray-900">FAQ</a>
                    <a href="{{ route('public.contact') }}" class="hover:text-gray-900">Contact</a>
                </div>
            </div>

            <div class="flex items-center gap-3">
                <x-lang-switch :action="route('ui.locale')" />
                @auth
                    @if (auth()->user()->is_admin)
                        <a href="{{ route('admin.dashboard') }}" class="text-sm font-semibold text-indigo-600 hover:text-indigo-800">Admin Console</a>
                    @else
                        <a href="{{ route('dashboard') }}" class="text-sm font-semibold text-indigo-600 hover:text-indigo-800">My Dashboard</a>
                    @endif
                @else
                    <a href="{{ route('login') }}" class="text-sm font-semibold text-gray-700 hover:text-gray-900">Sign in</a>
                    <a href="{{ route('register') }}" class="inline-flex items-center justify-center rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500">Get started</a>
                @endauth
            </div>
        </nav>
    </header>

    <main class="flex-1">
        @if (session('success') || session('error') || $errors->any())
            <div class="mbui-container pt-6">
                <x-partials.flash />
            </div>
        @endif
        {{ $slot }}
    </main>

    <x-partials.app-downloads />

    <footer class="border-t border-gray-200 bg-white">
        <div class="mbui-container py-12">
            <div class="grid gap-8 md:grid-cols-4">
                <div class="md:col-span-2">
                    <div class="flex items-center gap-2">
                        <x-brand-mark class="h-8 w-8" />
                        <span class="text-base font-bold tracking-tight text-gray-900">MbunieEduHub</span>
                    </div>
                    <p class="mt-3 max-w-md text-sm text-gray-500">
                        Authorized AI access management for individuals and businesses. Simple payments, managed access, professional support.
                    </p>
                </div>
                <div>
                    <h4 class="mbui-section-label">Explore</h4>
                    <ul class="mt-3 space-y-2 text-sm text-gray-600">
                        <li><a class="hover:text-gray-900" href="{{ route('public.products.index') }}">AI Tools</a></li>
                        <li><a class="hover:text-gray-900" href="{{ \App\Services\MbunieAiSync::launchUrl() }}">Mbunie AI</a></li>
                        <li><a class="hover:text-gray-900" href="{{ route('research.index') }}">Research</a></li>
                        <li><a class="hover:text-gray-900" href="{{ route('public.about') }}">About</a></li>
                        <li><a class="hover:text-gray-900" href="{{ route('public.faq') }}">FAQ</a></li>
                        <li><a class="hover:text-gray-900" href="{{ route('public.contact') }}">Contact</a></li>
                    </ul>
                </div>
                <div>
                    <h4 class="mbui-section-label">Account</h4>
                    <ul class="mt-3 space-y-2 text-sm text-gray-600">
                        @auth
                            <li><a class="hover:text-gray-900" href="{{ auth()->user()->is_admin ? route('admin.dashboard') : route('dashboard') }}">Dashboard</a></li>
                            <li><a class="hover:text-gray-900" href="{{ route('user.subscriptions.index') }}">Subscriptions</a></li>
                        @else
                            <li><a class="hover:text-gray-900" href="{{ route('login') }}">Sign in</a></li>
                            <li><a class="hover:text-gray-900" href="{{ route('register') }}">Register</a></li>
                        @endauth
                    </ul>
                </div>
            </div>
            {{-- Mbunie operates under Black Innovators' business licence. The licence number is not published. --}}
            <div class="mt-10 flex items-center justify-center gap-3 border-t border-gray-100 pt-6 sm:justify-start">
                <img src="{{ asset('images/black-innovators.png') }}" alt="Black Innovators logo" width="92" height="116" class="h-12 w-auto" loading="lazy">
                <p class="text-sm text-gray-500">Operated by <span class="font-semibold text-gray-900">Black Innovators</span></p>
            </div>

            <div class="mt-6 border-t border-gray-100 pt-6 flex flex-col sm:flex-row items-center justify-between gap-3">
                <p class="text-xs text-gray-400">&copy; {{ date('Y') }} MbunieEduHub. All rights reserved.</p>
                <div class="flex items-center gap-4 text-xs text-gray-400">
                    <a href="{{ route('public.terms') }}" class="hover:text-gray-600">Terms of Service</a>
                    <a href="{{ route('public.privacy') }}" class="hover:text-gray-600">Privacy Policy</a>
                    <span>mt.co.tz</span>
                </div>
            </div>
        </div>
    </footer>

    <x-chatbot-widget />

    @livewireScripts
    @stack('scripts')
</body>
</html>
