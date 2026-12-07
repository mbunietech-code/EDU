@props(['spotlights' => collect()])

{{-- "Hall of Fame": the Best of the month / year chosen by the team, with a short motivation line. --}}
@if ($spotlights->isNotEmpty())
    <section class="relative overflow-hidden bg-slate-950 text-white">
        {{-- Same education photo as the home hero, under a dark indigo wash so the text stays readable. --}}
        <img src="{{ asset('images/home-education-bg.jpg') }}" alt="" aria-hidden="true" loading="lazy" class="absolute inset-0 h-full w-full object-cover object-center">
        <div class="absolute inset-0" style="background: linear-gradient(100deg, rgba(2,6,23,.86) 0%, rgba(30,27,75,.6) 55%, rgba(2,6,23,.3) 100%);"></div>
        <div class="pointer-events-none absolute -left-24 -top-24 h-72 w-72 rounded-full bg-indigo-500/20 blur-3xl"></div>
        <div class="pointer-events-none absolute -bottom-24 -right-24 h-72 w-72 rounded-full bg-amber-400/10 blur-3xl"></div>
        <div class="mbui-container relative py-16">
            <div class="text-center">
                <p class="text-xs font-semibold uppercase tracking-[0.25em] text-amber-300">Hall of Fame</p>
                <h2 class="mt-2 text-3xl font-bold tracking-tight sm:text-4xl">Our stars of the season</h2>
                <p class="mx-auto mt-2 max-w-xl text-sm text-slate-300">People who showed up, worked hard and got results. You could be next.</p>
            </div>

            <div class="mt-10 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($spotlights as $s)
                    <div class="group relative rounded-2xl border border-white/10 bg-white/5 p-6 text-center backdrop-blur transition duration-300 hover:-translate-y-1 hover:border-amber-300/40 hover:bg-white/10">
                        @if ($s->kind === 'year')
                            <span class="absolute right-4 top-4 rounded-full bg-amber-400 px-2.5 py-0.5 text-[11px] font-bold uppercase tracking-wide text-slate-900">Year</span>
                        @else
                            <span class="absolute right-4 top-4 rounded-full bg-indigo-400/90 px-2.5 py-0.5 text-[11px] font-bold uppercase tracking-wide text-slate-900">Month</span>
                        @endif
                        <div class="relative mx-auto h-24 w-24">
                            <div class="absolute inset-0 rounded-full bg-gradient-to-tr from-amber-300 to-indigo-400 p-[3px]">
                                <div class="flex h-full w-full items-center justify-center overflow-hidden rounded-full bg-slate-900 text-3xl font-bold text-amber-200">
                                    @if ($s->photoUrl())<img src="{{ $s->photoUrl() }}" alt="{{ $s->display_name }}" loading="lazy" class="h-full w-full object-cover">@else{{ strtoupper(mb_substr($s->display_name, 0, 1)) }}@endif
                                </div>
                            </div>
                            <svg class="absolute -top-3 left-1/2 h-7 w-7 -translate-x-1/2 text-amber-300 drop-shadow" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M3 8l4.5 4L12 5l4.5 7L21 8l-2 10H5L3 8z"/></svg>
                        </div>
                        <h3 class="mt-4 text-lg font-semibold">{{ $s->display_name }}</h3>
                        <p class="text-sm font-medium text-amber-300">{{ $s->title }}</p>
                        <p class="text-xs text-slate-400">{{ $s->periodLabel() }}</p>
                        @if ($s->motivation)
                            <p class="mt-3 text-sm italic text-slate-200">“{{ $s->motivation }}”</p>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
    </section>
@endif
