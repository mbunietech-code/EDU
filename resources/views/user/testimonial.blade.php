<x-layouts.user title="Share your story" header="Share your story">

    <div class="mbui-page-header">
        <div>
            <h1 class="mbui-title">Share your story</h1>
            <p class="mt-1 text-sm text-gray-500">Tell others how MbunieEduHub helped you. With your photo and our team's approval, your words appear on the home page.</p>
        </div>
    </div>

    @if ($testimonial)
        <div class="mt-6 rounded-xl border p-4 text-sm
            {{ $testimonial->status === 'approved' ? 'border-green-200 bg-green-50 text-green-800' : ($testimonial->status === 'rejected' ? 'border-red-200 bg-red-50 text-red-800' : 'border-amber-200 bg-amber-50 text-amber-800') }}">
            @if ($testimonial->status === 'approved')
                <strong>Live on the home page.</strong> Thank you for inspiring others. Editing it sends it back for approval.
            @elseif ($testimonial->status === 'rejected')
                <strong>Not published.</strong> {{ $testimonial->admin_note ?: 'Please edit it and send it again.' }}
            @else
                <strong>Waiting for approval.</strong> Our team will review it soon.
            @endif
        </div>
    @endif

    <form method="POST" action="{{ route('user.testimonial.store') }}" enctype="multipart/form-data" class="mbui-card mt-6 max-w-2xl space-y-5 p-5 sm:p-6"
        x-data="{ rating: {{ (int) old('rating', $testimonial->rating ?? 5) }}, hover: 0, n: @js(old('body', $testimonial->body ?? '')), preview: @js($testimonial?->photoUrl()) }">
        @csrf

        <div class="flex items-center gap-4">
            <div class="flex h-20 w-20 shrink-0 items-center justify-center overflow-hidden rounded-full bg-indigo-100 text-2xl font-bold text-indigo-600 ring-4 ring-white shadow">
                <img x-show="preview" :src="preview" alt="" class="h-full w-full object-cover" x-cloak>
                <span x-show="!preview">{{ strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</span>
            </div>
            <div>
                <label class="mbui-label" for="photo">Your photo <span class="font-normal text-gray-400">(optional, a clear face looks best)</span></label>
                <input id="photo" type="file" name="photo" accept="image/jpeg,image/png,image/webp" class="mt-1 block text-sm text-gray-600 file:mr-3 file:rounded-md file:border-0 file:bg-gray-100 file:px-3 file:py-1.5 file:text-sm file:font-medium"
                    @change="preview = $event.target.files[0] ? URL.createObjectURL($event.target.files[0]) : null">
                <x-input-error :messages="$errors->get('photo')" class="mt-1" />
            </div>
        </div>

        <div>
            <span class="mbui-label">How was your experience?</span>
            <div class="mt-1 flex items-center gap-1" @mouseleave="hover = 0">
                @for ($i = 1; $i <= 5; $i++)
                    <button type="button" @click="rating = {{ $i }}" @mouseenter="hover = {{ $i }}" aria-label="{{ $i }} star{{ $i > 1 ? 's' : '' }}" class="p-0.5 transition hover:scale-110"
                        :class="(hover || rating) >= {{ $i }} ? 'text-amber-400' : 'text-gray-300'">
                        <svg class="h-8 w-8" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M10.868 2.884c-.321-.772-1.415-.772-1.736 0l-1.83 4.401-4.753.381c-.833.067-1.171 1.107-.536 1.651l3.62 3.102-1.106 4.637c-.194.813.691 1.456 1.405 1.02L10 15.591l4.069 2.485c.713.436 1.598-.207 1.404-1.02l-1.106-4.637 3.62-3.102c.635-.544.297-1.584-.536-1.65l-4.752-.382-1.831-4.401z" /></svg>
                    </button>
                @endfor
            </div>
            <input type="hidden" name="rating" :value="rating">
        </div>

        <div>
            <label for="body" class="mbui-label">Your testimonial</label>
            <textarea id="body" name="body" rows="5" minlength="20" maxlength="700" required x-model="n" class="mbui-input mt-1"
                placeholder="What did you need? What did we do for you? How do you feel now?">{{ old('body', $testimonial->body ?? '') }}</textarea>
            <p class="mt-1 text-right text-xs text-gray-400"><span x-text="n.length"></span> / 700</p>
            <x-input-error :messages="$errors->get('body')" class="mt-1" />
        </div>

        <div>
            <label for="role_label" class="mbui-label">Who you are <span class="font-normal text-gray-400">(optional, e.g. "MSc student, UDSM")</span></label>
            <input id="role_label" name="role_label" maxlength="120" value="{{ old('role_label', $testimonial->role_label ?? '') }}" class="mbui-input mt-1">
        </div>

        @if ($testimonial?->photo_path)
            <label class="flex items-center gap-2 text-sm text-gray-600"><input type="checkbox" name="remove_photo" value="1" class="rounded border-gray-300"> Remove my current photo</label>
        @endif

        <div class="flex justify-end">
            <x-mbui.button type="submit">{{ $testimonial ? 'Update and send for approval' : 'Send my story' }}</x-mbui.button>
        </div>
    </form>
</x-layouts.user>
