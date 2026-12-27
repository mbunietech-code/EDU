@props(['name' => 'passcode', 'label' => null, 'hint' => null, 'autosubmit' => false, 'autofocus' => false])
{{--
    Six boxes for a 6-digit passcode (shared by HR, Digital Marketing and Finance).
    Digits only, one per box, masked. Moves on as you type, Backspace goes back, a pasted
    code fills all six. The combined value is posted in a hidden input called $name.
--}}
@php $err = $errors->first($name); @endphp
<div {{ $attributes->only('class') }}
     x-data="{
        d: ['', '', '', '', '', ''],
        autosubmit: {{ $autosubmit ? 'true' : 'false' }},
        get value() { return this.d.join('') },
        focus(i) { const b = this.$refs['b' + i]; if (b) { b.focus(); b.select(); } },
        type(i, e) {
            const v = e.target.value.replace(/\D/g, '');
            if (!v) { this.d[i] = ''; e.target.value = ''; return; }
            v.split('').slice(0, 6 - i).forEach((c, k) => { this.d[i + k] = c; });
            e.target.value = this.d[i];
            this.focus(Math.min(i + v.length, 5));
            this.done();
        },
        key(i, e) {
            if (e.key === 'Backspace' && !this.d[i] && i > 0) { e.preventDefault(); this.d[i - 1] = ''; this.focus(i - 1); }
            else if (e.key === 'ArrowLeft' && i > 0) { e.preventDefault(); this.focus(i - 1); }
            else if (e.key === 'ArrowRight' && i < 5) { e.preventDefault(); this.focus(i + 1); }
        },
        paste(e) {
            const t = (e.clipboardData.getData('text') || '').replace(/\D/g, '').slice(0, 6);
            if (!t) { return; }
            e.preventDefault();
            this.d = [0, 1, 2, 3, 4, 5].map(k => t[k] || '');
            this.$nextTick(() => this.d.forEach((c, k) => { this.$refs['b' + k].value = c; }));
            this.focus(Math.min(t.length, 5));
            this.done();
        },
        done() {
            if (!this.autosubmit || this.value.length !== 6) { return; }
            // Alpine updates the hidden field a moment later than this: fill it before sending, or five digits go.
            this.$refs.out.value = this.value;
            this.$root.closest('form').requestSubmit();
        },
     }"
     @if ($autofocus) x-init="$nextTick(() => focus(0))" @endif>
    @if ($label)<span class="mb-1.5 block text-sm font-medium text-gray-700">{{ $label }}</span>@endif
    <div class="flex gap-2" role="group" aria-label="{{ $label ?? '6-digit passcode' }}">
        @foreach (range(0, 5) as $i)
            <input type="password" inputmode="numeric" autocomplete="off" maxlength="6" x-ref="b{{ $i }}"
                   :value="d[{{ $i }}]" @input="type({{ $i }}, $event)" @keydown="key({{ $i }}, $event)" @paste="paste($event)" @focus="$event.target.select()"
                   aria-label="Digit {{ $i + 1 }} of 6"
                   class="h-12 w-11 rounded-lg border-gray-300 bg-white p-0 text-center text-xl font-semibold text-gray-900 focus:border-indigo-500 focus:ring-indigo-500 {{ $err ? 'border-red-400' : '' }}">
        @endforeach
    </div>
    <input type="hidden" x-ref="out" name="{{ $name }}" :value="value">
    @if ($hint)<p class="mt-1.5 text-xs text-gray-500">{{ $hint }}</p>@endif
    @if ($err)<p class="mt-1.5 text-xs text-red-600">{{ $err }}</p>@endif
</div>
