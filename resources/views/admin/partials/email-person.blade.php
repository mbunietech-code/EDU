{{-- Write to one person without leaving the page. Needs users.manage (the route checks it too). --}}
@if (auth()->user()->can('users.manage') && ! $person->isGuest())
    <details class="mt-4 rounded-lg border border-gray-200" @if ($errors->hasAny(['subject', 'message'])) open @endif>
        <summary class="cursor-pointer select-none px-3 py-2 text-sm font-semibold text-indigo-600">Send email to {{ $person->name }}</summary>
        <form method="POST" action="{{ route('admin.users.email', $person) }}" class="space-y-3 border-t border-gray-200 p-3">
            @csrf
            <div>
                <label for="email-subject" class="mbui-label">Subject</label>
                <input id="email-subject" name="subject" maxlength="150" required value="{{ old('subject') }}" class="mbui-input mt-1">
                @error('subject')<p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="email-message" class="mbui-label">Message</label>
                <textarea id="email-message" name="message" rows="6" maxlength="5000" required class="mbui-input mt-1">{{ old('message') }}</textarea>
                @if ($errors->has('message'))<p class="mt-1 text-xs font-medium text-red-600">{{ $errors->first('message') }}</p>@endif
            </div>
            <p class="text-xs text-gray-500">Goes to {{ $person->email }}. {{ $note ?? '' }}</p>
            <x-mbui.button type="submit">Send email</x-mbui.button>
        </form>
    </details>
@endif
