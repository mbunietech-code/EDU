<x-layouts.admin title="Testimonials & Best of" header="Testimonials & Best of">

    <div class="mbui-page-header">
        <div>
            <h1 class="mbui-title">Testimonials &amp; Best of</h1>
            <p class="mt-1 text-sm text-gray-500">Approve what customers wrote, and choose the people celebrated on the home page.</p>
        </div>
    </div>

    {{-- Status tabs --}}
    <div class="mt-6 flex flex-wrap gap-2">
        @foreach (['pending' => 'Waiting', 'approved' => 'On home page', 'rejected' => 'Rejected'] as $key => $label)
            <a href="{{ route('admin.testimonials.index', ['status' => $key]) }}"
                class="rounded-full px-4 py-1.5 text-sm font-medium {{ $status === $key ? 'bg-indigo-600 text-white' : 'bg-white text-gray-700 ring-1 ring-gray-200 hover:bg-gray-50' }}">
                {{ $label }} <span class="opacity-70">({{ $counts[$key] ?? 0 }})</span>
            </a>
        @endforeach
    </div>

    <div class="mt-4 grid gap-4 lg:grid-cols-2">
        @forelse ($testimonials as $t)
            <div class="mbui-card p-5">
                <div class="flex items-start gap-3">
                    <div class="flex h-14 w-14 shrink-0 items-center justify-center overflow-hidden rounded-full bg-indigo-100 text-lg font-bold text-indigo-600">
                        @if ($t->photoUrl())<img src="{{ $t->photoUrl() }}" alt="" class="h-full w-full object-cover">@else{{ $t->initial() }}@endif
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="font-semibold text-gray-900">{{ $t->user?->name }} @if ($t->is_featured)<span class="ml-1 rounded bg-amber-100 px-1.5 py-0.5 text-xs font-medium text-amber-700">Pinned</span>@endif</p>
                        <p class="truncate text-xs text-gray-500">{{ $t->user?->email }}@if ($t->role_label) · {{ $t->role_label }}@endif</p>
                        <p class="mt-1 text-amber-400" aria-label="{{ $t->rating }} stars">{{ str_repeat('★', $t->rating) }}<span class="text-gray-300">{{ str_repeat('★', 5 - $t->rating) }}</span></p>
                    </div>
                </div>
                <p class="mt-3 whitespace-pre-line text-sm text-gray-700 [overflow-wrap:anywhere]">“{{ $t->body }}”</p>
                @if ($t->admin_note)<p class="mt-2 text-xs text-red-600">Note: {{ $t->admin_note }}</p>@endif
                <div class="mt-4 flex flex-wrap items-center gap-2" x-data="{ reject: false }">
                    @if ($t->status !== 'approved')
                        <form method="POST" action="{{ route('admin.testimonials.approve', $t) }}">@csrf <x-mbui.button type="submit">Approve</x-mbui.button></form>
                    @else
                        <form method="POST" action="{{ route('admin.testimonials.feature', $t) }}">@csrf <x-mbui.button type="submit" variant="secondary">{{ $t->is_featured ? 'Unpin' : 'Pin first' }}</x-mbui.button></form>
                    @endif
                    @if ($t->status !== 'rejected')
                        <x-mbui.button variant="secondary" @click="reject = !reject">Reject</x-mbui.button>
                    @endif
                    <form method="POST" action="{{ route('admin.testimonials.destroy', $t) }}" onsubmit="return confirm('Delete this testimonial for good?')">@csrf @method('DELETE')<x-mbui.button type="submit" variant="ghost" class="text-red-600">Delete</x-mbui.button></form>
                    <form x-show="reject" x-cloak method="POST" action="{{ route('admin.testimonials.reject', $t) }}" class="flex w-full gap-2">
                        @csrf
                        <input name="admin_note" maxlength="500" class="mbui-input" placeholder="Reason shown to the customer (optional)">
                        <x-mbui.button type="submit" variant="danger">Reject</x-mbui.button>
                    </form>
                </div>
            </div>
        @empty
            <p class="mbui-card p-8 text-center text-sm text-gray-500 lg:col-span-2">Nothing here yet.</p>
        @endforelse
    </div>
    <div class="mt-4">{{ $testimonials->links() }}</div>

    {{-- Best of the month / year --}}
    <section id="spotlight" class="mt-12">
        <h2 class="mbui-section-label">Best of the month / year</h2>
        <p class="mt-1 text-sm text-gray-500">These people appear in the "Hall of Fame" on the home page. Pick them yourself and add a line to motivate everyone else.</p>

        <form method="POST" action="{{ route('admin.testimonials.spotlights.store') }}" enctype="multipart/form-data" class="mbui-card mt-4 grid gap-4 p-5 sm:grid-cols-2">
            @csrf
            <div><label class="mbui-label" for="sp_name">Name shown</label><input id="sp_name" name="display_name" required maxlength="120" value="{{ old('display_name') }}" class="mbui-input mt-1" placeholder="e.g. Amina J."></div>
            <div><label class="mbui-label" for="sp_title">Award</label><input id="sp_title" name="title" required maxlength="120" value="{{ old('title', 'Best Researcher') }}" class="mbui-input mt-1" list="sp_titles">
                <datalist id="sp_titles"><option value="Best Researcher"><option value="Best Customer"><option value="Top Learner"><option value="Most Improved"></datalist></div>
            <div><label class="mbui-label" for="sp_kind">Period</label>
                <div class="mt-1 flex gap-2">
                    <select id="sp_kind" name="kind" class="mbui-input"><option value="month">Of the month</option><option value="year">Of the year</option></select>
                    <input type="month" name="month" required value="{{ old('month', now()->format('Y-m')) }}" class="mbui-input">
                </div></div>
            <div><label class="mbui-label" for="sp_email">Their account email <span class="font-normal text-gray-400">(optional, to link)</span></label><input id="sp_email" type="email" name="user_email" value="{{ old('user_email') }}" class="mbui-input mt-1"></div>
            <div class="sm:col-span-2"><label class="mbui-label" for="sp_mot">Motivation line</label><input id="sp_mot" name="motivation" maxlength="400" value="{{ old('motivation') }}" class="mbui-input mt-1" placeholder="e.g. Finished 3 chapters in one month. Consistency wins."></div>
            <div class="sm:col-span-2"><label class="mbui-label" for="sp_photo">Photo <span class="font-normal text-gray-400">(optional)</span></label><input id="sp_photo" type="file" name="photo" accept="image/jpeg,image/png,image/webp" class="mt-1 block text-sm text-gray-600 file:mr-3 file:rounded-md file:border-0 file:bg-gray-100 file:px-3 file:py-1.5 file:text-sm file:font-medium"></div>
            @if ($errors->any())<div class="sm:col-span-2 text-sm text-red-600">{{ $errors->first() }}</div>@endif
            <div class="sm:col-span-2 flex justify-end"><x-mbui.button type="submit">Add to the home page</x-mbui.button></div>
        </form>

        <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($spotlights as $s)
                <div class="mbui-card flex items-center gap-3 p-4 {{ $s->is_published ? '' : 'opacity-60' }}">
                    <div class="flex h-12 w-12 shrink-0 items-center justify-center overflow-hidden rounded-full bg-amber-100 font-bold text-amber-700">
                        @if ($s->photoUrl())<img src="{{ $s->photoUrl() }}" alt="" class="h-full w-full object-cover">@else{{ strtoupper(mb_substr($s->display_name, 0, 1)) }}@endif
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-semibold text-gray-900">{{ $s->display_name }}</p>
                        <p class="truncate text-xs text-gray-500">{{ $s->title }} · {{ $s->periodLabel() }}</p>
                    </div>
                    <form method="POST" action="{{ route('admin.testimonials.spotlights.toggle', $s) }}">@csrf <button class="text-xs font-medium text-indigo-600">{{ $s->is_published ? 'Hide' : 'Show' }}</button></form>
                    <form method="POST" action="{{ route('admin.testimonials.spotlights.destroy', $s) }}" onsubmit="return confirm('Remove this person?')">@csrf @method('DELETE') <button class="text-xs font-medium text-red-600">Remove</button></form>
                </div>
            @endforeach
        </div>
    </section>
</x-layouts.admin>
