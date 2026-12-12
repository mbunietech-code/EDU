{{-- "Edit" under a chat bubble the signed-in person sent. The parent element holds the Alpine `editing` flag. --}}
@props(['message', 'action'])

@php($failed = (int) old('edit_message_id') === $message->id)

<button type="button" x-show="! editing" @click="editing = true; $nextTick(() => $refs.editBody.focus())" class="mt-1 text-xs font-medium underline opacity-80 hover:opacity-100">Edit</button>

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
