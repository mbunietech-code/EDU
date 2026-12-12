{{-- Above the composer while replying. The parent holds Alpine `reply` = {id, name, text} or null. --}}
<input type="hidden" name="reply_to_id" :value="reply ? reply.id : ''">
<div x-show="reply" x-cloak class="mb-2 flex items-start gap-2 rounded-md border-l-2 border-indigo-600 bg-gray-50 px-3 py-1.5 text-xs">
    <div class="min-w-0 flex-1">
        <p class="font-semibold text-gray-900">Replying to <span x-text="reply?.name"></span></p>
        <p class="truncate text-gray-500" x-text="reply?.text"></p>
    </div>
    <button type="button" @click="reply = null" title="Cancel reply" aria-label="Cancel reply" class="rounded p-1 text-gray-500 hover:text-gray-900">
        <x-research-requests.icon name="x" />
    </button>
</div>
@error('reply_to_id')<p class="mb-2 text-xs font-medium text-red-600">{{ $message }}</p>@enderror
