<x-layouts.user title="Send feedback" header="Send feedback">

    <div class="mbui-page-header">
        <div>
            <h1 class="mbui-title">Send feedback</h1>
            <p class="mt-1 text-sm text-gray-500">Found a problem or have an idea? Tell our team. We read every message and use it to make MbunieEduHub better.</p>
        </div>
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-5">
        <form method="POST" action="{{ route('user.feedback.store') }}" enctype="multipart/form-data" class="mbui-card space-y-5 p-5 sm:p-6 lg:col-span-3"
            x-data="{ n: @js(old('message', '')) }">
            @csrf
            <input type="hidden" name="page_url" value="{{ old('page_url', $from) }}">

            <div>
                <span class="mbui-label">What is it about?</span>
                <div class="mt-2 grid gap-2 sm:grid-cols-2">
                    @foreach (\App\Models\FeedbackReport::TYPES as $key => $label)
                        <label class="flex cursor-pointer items-center gap-2 rounded-lg border border-gray-200 p-3 text-sm text-gray-700 has-[:checked]:border-indigo-500 has-[:checked]:bg-indigo-50">
                            <input type="radio" name="type" value="{{ $key }}" class="text-indigo-600" @checked(old('type', 'problem') === $key)> {{ $label }}
                        </label>
                    @endforeach
                </div>
                <x-input-error :messages="$errors->get('type')" class="mt-1" />
            </div>

            <div>
                <label class="mbui-label" for="message">Tell us more</label>
                <textarea id="message" name="message" rows="6" maxlength="2000" x-model="n" required class="mbui-input mt-1" placeholder="What happened, or what would you like us to improve? If something broke, say what you clicked.">{{ old('message') }}</textarea>
                <p class="mt-1 text-right text-xs text-gray-400"><span x-text="n.length"></span> / 2000</p>
                <x-input-error :messages="$errors->get('message')" class="mt-1" />
            </div>

            <div>
                <label class="mbui-label" for="screenshot">A picture of the problem <span class="font-normal text-gray-400">(optional)</span></label>
                <input id="screenshot" type="file" name="screenshot" accept="image/jpeg,image/png,image/webp" class="mt-1 block max-w-full text-sm text-gray-600 file:mr-3 file:rounded-md file:border-0 file:bg-gray-100 file:px-3 file:py-1.5 file:text-sm file:font-medium">
                <p class="mt-1 text-xs text-gray-400">We shrink it to a small file automatically.</p>
                <x-input-error :messages="$errors->get('screenshot')" class="mt-1" />
            </div>

            <div class="flex justify-end"><x-mbui.button type="submit">Send to the team</x-mbui.button></div>
        </form>

        <div class="lg:col-span-2">
            <h2 class="mbui-section-label">Your earlier feedback</h2>
            <div class="mt-3 space-y-3">
                @forelse ($mine as $f)
                    <div class="mbui-card p-4">
                        <div class="flex items-center justify-between gap-2">
                            <p class="text-xs font-medium text-gray-500">{{ $f->typeLabel() }} · {{ $f->created_at->diffForHumans() }}</p>
                            <x-mbui.status-badge :status="$f->status" />
                        </div>
                        <p class="mt-2 text-sm text-gray-800">{{ \Illuminate\Support\Str::limit($f->message, 160) }}</p>
                        @if ($f->admin_reply)
                            <div class="mt-3 rounded-lg bg-gray-50 p-3 text-sm text-gray-700"><span class="font-medium text-gray-900">Our team:</span> {{ $f->admin_reply }}</div>
                        @endif
                    </div>
                @empty
                    <p class="mbui-card p-6 text-center text-sm text-gray-500">Nothing sent yet.</p>
                @endforelse
            </div>
        </div>
    </div>
</x-layouts.user>
