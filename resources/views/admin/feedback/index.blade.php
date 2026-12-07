<x-layouts.admin title="Customer feedback" header="Customer feedback">

    <div class="mbui-page-header">
        <div>
            <h1 class="mbui-title">Customer feedback</h1>
            <p class="mt-1 text-sm text-gray-500">Problems, ideas and praise sent by customers. Read them, reply, and mark each one done.</p>
        </div>
    </div>

    <div class="mt-5 flex flex-wrap items-center gap-2 text-sm">
        @php
            $tabs = [null => 'All', 'new' => 'New', 'seen' => 'Seen', 'resolved' => 'Resolved'];
        @endphp
        @foreach ($tabs as $key => $label)
            <a href="{{ route('admin.feedback.index', array_filter(['status' => $key, 'type' => $type])) }}"
                class="rounded-full px-3 py-1.5 font-medium {{ $status === $key ? 'bg-gray-900 text-white' : 'bg-white text-gray-600 ring-1 ring-gray-200 hover:bg-gray-50' }}">
                {{ $label }}@if ($key) <span class="opacity-70">({{ $counts[$key] ?? 0 }})</span>@endif
            </a>
        @endforeach
        <span class="mx-1 text-gray-300">|</span>
        @foreach ([null => 'Any kind'] + \App\Models\FeedbackReport::TYPES as $key => $label)
            <a href="{{ route('admin.feedback.index', array_filter(['status' => $status, 'type' => $key])) }}"
                class="rounded-full px-3 py-1.5 {{ $type === $key ? 'bg-indigo-600 text-white' : 'bg-white text-gray-600 ring-1 ring-gray-200 hover:bg-gray-50' }}">{{ $label }}</a>
        @endforeach
    </div>

    <div class="mt-5 space-y-4">
        @forelse ($items as $f)
            <div class="mbui-card p-5" x-data="{ open: {{ $f->status === 'new' ? 'true' : 'false' }} }">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div class="min-w-0">
                        <p class="text-sm font-semibold text-gray-900">{{ $f->user->name ?? 'Deleted user' }} <span class="font-normal text-gray-500">{{ $f->user->email ?? '' }}</span></p>
                        <p class="mt-0.5 text-xs text-gray-500">{{ $f->typeLabel() }} · {{ $f->created_at->format('d M Y H:i') }}@if ($f->page_url) · <span class="break-all">{{ $f->page_url }}</span>@endif</p>
                    </div>
                    <x-mbui.status-badge :status="$f->status" />
                </div>
                <p class="mt-3 whitespace-pre-line text-sm text-gray-800">{{ $f->message }}</p>
                @if ($f->screenshot_path)
                    <a href="{{ route('admin.feedback.screenshot', $f) }}" target="_blank" rel="noopener" class="mt-3 inline-block">
                        <img src="{{ route('admin.feedback.screenshot', $f) }}" alt="Screenshot" loading="lazy" class="max-h-48 rounded-lg ring-1 ring-gray-200">
                    </a>
                @endif
                @if ($f->user_agent)<p class="mt-2 truncate text-xs text-gray-400" title="{{ $f->user_agent }}">{{ $f->user_agent }}</p>@endif

                <form method="POST" action="{{ route('admin.feedback.update', $f) }}" class="mt-4 grid gap-3 border-t border-gray-100 pt-4 sm:grid-cols-4">
                    @csrf
                    @method('PATCH')
                    <div class="sm:col-span-3">
                        <label class="mbui-label" for="reply{{ $f->id }}">Reply to the customer <span class="font-normal text-gray-400">(they see it on their feedback page)</span></label>
                        <textarea id="reply{{ $f->id }}" name="admin_reply" rows="2" maxlength="1500" class="mbui-input mt-1">{{ $f->admin_reply }}</textarea>
                    </div>
                    <div>
                        <label class="mbui-label" for="st{{ $f->id }}">Status</label>
                        <select id="st{{ $f->id }}" name="status" class="mbui-input mt-1">
                            @foreach (['new' => 'New', 'seen' => 'Seen', 'resolved' => 'Resolved'] as $v => $l)
                                <option value="{{ $v }}" @selected($f->status === $v)>{{ $l }}</option>
                            @endforeach
                        </select>
                        <x-mbui.button type="submit" class="mt-2 w-full">Save</x-mbui.button>
                    </div>
                </form>
                <form method="POST" action="{{ route('admin.feedback.destroy', $f) }}" class="mt-2" onsubmit="return confirm('Delete this feedback?')">
                    @csrf @method('DELETE')
                    <button class="text-xs font-medium text-red-600 hover:text-red-800">Delete</button>
                </form>
            </div>
        @empty
            <p class="mbui-card p-8 text-center text-sm text-gray-500">No feedback here yet.</p>
        @endforelse
    </div>
    <div class="mt-4">{{ $items->links() }}</div>
</x-layouts.admin>
