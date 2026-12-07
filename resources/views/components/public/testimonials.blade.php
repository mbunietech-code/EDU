@props(['testimonials' => collect()])

{{-- What customers say. Only testimonials an admin approved reach this component. --}}
@if ($testimonials->isNotEmpty())
    <section class="border-y border-gray-200 bg-white">
        <div class="mbui-container py-16">
            <div class="text-center">
                <h2 class="text-2xl font-bold tracking-tight text-gray-900">Real people, real results</h2>
                <p class="mt-1 text-sm text-gray-500">Words from learners and researchers who used MbunieEduHub</p>
            </div>
            <div class="mt-10 grid gap-6 md:grid-cols-2 lg:grid-cols-3">
                @foreach ($testimonials as $t)
                    <figure class="relative flex flex-col rounded-2xl border border-gray-200 bg-gradient-to-b from-white to-gray-50 p-6 shadow-sm transition duration-300 hover:-translate-y-1 hover:shadow-lg {{ $t->is_featured ? 'ring-2 ring-indigo-200' : '' }}">
                        <svg class="absolute right-5 top-5 h-8 w-8 text-indigo-100" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M9.5 6C6.5 7 4 9.8 4 14v4h6v-6H7c0-2 1.2-3.4 3-4l-.5-2zm9 0C15.5 7 13 9.8 13 14v4h6v-6h-3c0-2 1.2-3.4 3-4l-.5-2z"/></svg>
                        <p class="text-amber-400" aria-label="{{ $t->rating }} out of 5 stars">{{ str_repeat('★', $t->rating) }}<span class="text-gray-300">{{ str_repeat('★', 5 - $t->rating) }}</span></p>
                        <blockquote class="mt-3 flex-1 text-sm leading-6 text-gray-700 [overflow-wrap:anywhere]">“{{ $t->body }}”</blockquote>
                        <figcaption class="mt-5 flex items-center gap-3 border-t border-gray-100 pt-4">
                            <span class="flex h-11 w-11 shrink-0 items-center justify-center overflow-hidden rounded-full bg-indigo-100 text-sm font-bold text-indigo-600">
                                @if ($t->photoUrl())<img src="{{ $t->photoUrl() }}" alt="{{ $t->user?->name }}" loading="lazy" class="h-full w-full object-cover">@else{{ $t->initial() }}@endif
                            </span>
                            <span class="min-w-0">
                                <span class="block truncate text-sm font-semibold text-gray-900">{{ $t->user?->name }}</span>
                                @if ($t->role_label)<span class="block truncate text-xs text-gray-500">{{ $t->role_label }}</span>@endif
                            </span>
                        </figcaption>
                    </figure>
                @endforeach
            </div>
        </div>
    </section>
@endif
