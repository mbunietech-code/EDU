{{-- The message a chat bubble replies to ($target is null when it was deleted). --}}
@props(['target', 'author' => null, 'text' => null])

<a @if ($target) href="#msg-{{ $target->id }}" @endif class="mt-1 block rounded-md border-l-2 border-current px-2 py-1 text-xs">
    @if ($target)
        <span class="block font-semibold">{{ $author }}</span>
        <span class="block truncate opacity-80">{{ $text ?? $target->quoteText() }}</span>
    @else
        <span class="block italic opacity-80">Message deleted</span>
    @endif
</a>
