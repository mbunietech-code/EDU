    <section class="mbui-container py-12">
        <nav class="text-sm text-gray-500">
            <a href="{{ route('public.products.index') }}" class="hover:text-gray-900">AI Tools</a>
            <span class="mx-1">/</span>
            <span class="text-gray-900">{{ $product->name }}</span>
        </nav>

        <div class="mt-8 grid gap-8 lg:grid-cols-3">
            <div class="lg:col-span-2">
                <div class="flex items-start justify-between">
                    <h1 class="text-3xl font-bold tracking-tight text-gray-900">{{ $product->name }}</h1>
                    @if ($product->is_featured)
                        <x-mbui.badge appearance="warning">Featured</x-mbui.badge>
                    @endif
                </div>
                <div class="mt-4 prose prose-gray max-w-none">
                    @if (filled($product->description))
                        <p class="text-gray-600">{{ $product->description }}</p>
                    @elseif ($product->isVpn())
                        <p class="text-gray-600">Fast, private internet that works in China and wherever you travel. Pay here once and your VPN switches on by itself; then install the app and sign in with the same email.</p>
                    @endif
                </div>

                @if ($product->features)
                    <div class="mt-8">
                        <h2 class="mbui-title text-lg">Key features</h2>
                        <ul class="mt-4 space-y-2">
                            @foreach ($product->features as $feature)
                                <li class="flex items-start gap-3 text-sm text-gray-700">
                                    <svg class="mt-0.5 h-5 w-5 shrink-0 text-gray-700" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                    </svg>
                                    {{ $feature }}
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @if ($product->isVpn())
                    @include('public.products._vpn-info')
                @endif
            </div>

            <div class="lg:col-span-1">
                <div class="mbui-card p-6 sticky top-24">
                    <h2 class="text-lg font-semibold text-gray-900">Plans</h2>
                    <p class="mt-1 text-sm text-gray-500">Select a plan to continue.</p>
                    <div class="mt-6 space-y-4">
                        @php($rates = app(\App\Services\CurrencyRateService::class)->rates())
                        @forelse ($product->plans as $plan)
                            <div class="rounded-lg border border-gray-200 p-4">
                                <div class="flex items-start justify-between gap-3">
                                    <h3 class="text-sm font-semibold text-gray-900">{{ $plan->name }}</h3>
                                    {{-- Yuan first. Shillings (what is charged) in black, the other currencies in green. --}}
                                    <div class="shrink-0 text-right">
                                        @if ($plan->price > 0)
                                            <p class="text-lg font-bold text-green-700">&yen; {{ number_format($plan->price * $rates['CNY'], 2) }}</p>
                                        @endif
                                        <p class="text-sm font-bold text-gray-900">TZS {{ number_format($plan->price) }}</p>
                                        @if ($plan->price > 0)
                                            <p class="text-xs font-semibold text-green-700">&asymp; ${{ number_format($plan->price * $rates['USD'], 2) }} USD</p>
                                        @endif
                                    </div>
                                </div>
                                <p class="mt-1 text-xs text-gray-500">{{ $plan->description }}</p>
                                <p class="mt-2 text-xs font-medium text-gray-600">{{ $plan->durationLabel() }} duration</p>
                                @if ((float) $plan->price <= 0)
                                    @php($isMbunieAi = strtolower((string) $product->slug) === 'mbunie-ai' || strtolower((string) $product->name) === 'mbunie ai')
                                    <a href="{{ $isMbunieAi ? \App\Services\MbunieAiSync::launchUrl() : route('public.products.show', ['product' => $product->slug]) }}"
                                       class="mt-3 inline-flex w-full items-center justify-center rounded-lg px-4 py-2 text-sm font-semibold text-white"
                                       style="background-color:#059669;color:#ffffff;">
                                        Start free &rarr;
                                    </a>
                                    <p class="mt-2 text-center text-xs font-medium" style="color:#047857;">Signs in with your MbunieHub account automatically. No payment needed.</p>
                                @elseif (auth()->check())
                                    {{-- One click: the order is created and the customer goes straight to choosing how to pay. --}}
                                    <form method="POST" action="{{ route('user.orders.store') }}" class="mt-3" x-data="{ sending: false }" @submit="sending = true">
                                        @csrf
                                        <input type="hidden" name="product_id" value="{{ $product->id }}">
                                        <input type="hidden" name="plan_id" value="{{ $plan->id }}">
                                        <button type="submit" x-bind:disabled="sending" class="inline-flex w-full items-center justify-center rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-500 disabled:opacity-60">
                                            <span x-show="! sending">Order now</span>
                                            <span x-show="sending" x-cloak>Opening payment...</span>
                                        </button>
                                    </form>
                                @else
                                    <a href="{{ route('user.orders.create.plan', ['product' => $product->slug, 'plan' => $plan->id]) }}" class="mt-3 inline-flex w-full items-center justify-center rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-500">
                                        Order now
                                    </a>
                                @endif
                            </div>
                        @empty
                            <p class="text-sm text-gray-500">No active plans available for this product.</p>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>
    </section>
