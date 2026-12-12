{{-- Reply, and on the signed-in person's own messages pencil (edit) and dustbin (delete), under a chat bubble.
     The parent elements hold the Alpine `editing` flag and `reply`. $reply = data for the composer, $action = null on other people's messages. --}}
@props(['message', 'action' => null, 'reply' => null])

@php($failed = (int) old('edit_message_id') === $message->id)

<div x-show="! editing" class="mt-1 flex justify-end gap-1">
    @if ($reply)
        <button type="button" @click="reply = {{ \Illuminate\Support\Js::from($reply) }}; if (reply.internal) internal = true; $nextTick(() => document.getElementById('body').focus())" title="Reply" aria-label="Reply" class="rounded p-1 opacity-80 hover:opacity-100">
            <x-research-requests.icon name="reply" />
        </button>
    @endif
    @if ($action)
        <button type="button" @click="editing = true; $nextTick(() => $refs.editBody.focus())" title="Edit message" aria-label="Edit message" class="rounded p-1 opacity-80 hover:opacity-100">
            <x-research-requests.icon name="pencil" />
        </button>
        <form method="POST" action="{{ $action }}" @submit="if (! confirm('Delete this message? Any files attached to it are removed too.')) $event.preventDefault()">
            @csrf
            @method('DELETE')
            <button type="submit" title="Delete message" aria-label="Delete message" class="rounded p-1 opacity-80 hover:opacity-100">
                <x-research-requests.icon name="trash" />
            </button>
        </form>
    @endif
</div>

@if ($action)
    <form x-show="editing" x-cloak method="POST" action="{{ $action }}" class="mt-2" @keydown.escape="editing = false; $el.reset()">
        @csrf
        @method('PUT')
        <input type="hidden" name="edit_message_id" value="{{ $message->id }}">
        <label for="edit_body_{{ $message->id }}" class="sr-only">Edit message</label>
        <textarea id="edit_body_{{ $message->id }}" name="edit_body" x-ref="editBody" rows="4" maxlength="5000" class="mbui-input !text-gray-900">{{ $failed ? old('edit_body') : $message->body }}</textarea>
        @if ($failed && $errors->has('edit_body'))
            <p class="mt-1 rounded bg-white px-2 py-1 text-xs font-medium text-red-600">{{ $errors->first('edit_body') }}</p>
        @endif
        <div class="mt-2 flex justify-end gap-2">
            <x-mbui.button variant="secondary" @click="editing = false; $el.closest('form').reset()">Cancel</x-mbui.button>
            <x-mbui.button type="submit" variant="secondary">Save</x-mbui.button>
        </div>
    </form>
@endif
