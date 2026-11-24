@if (session('success'))
    <div class="mb-5 flex items-start gap-3 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status" x-data="{ show: true }" x-show="show">
        <x-fin.icon name="tick" class="mt-0.5 h-4 w-4 shrink-0" />
        <span class="flex-1">{{ session('success') }}</span>
        <button type="button" @click="show = false" class="text-emerald-600 hover:text-emerald-800" aria-label="Dismiss"><x-fin.icon name="x" class="h-4 w-4" /></button>
    </div>
@endif
@if (session('error'))
    <div class="mb-5 flex items-start gap-3 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert" x-data="{ show: true }" x-show="show">
        <x-fin.icon name="alert" class="mt-0.5 h-4 w-4 shrink-0" />
        <span class="flex-1">{{ session('error') }}</span>
        <button type="button" @click="show = false" class="text-red-600 hover:text-red-800" aria-label="Dismiss"><x-fin.icon name="x" class="h-4 w-4" /></button>
    </div>
@endif
@if (session('secret'))
    <div class="mb-5 rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="alert">
        <p class="font-semibold">Copy this key now. It will not be shown again.</p>
        <code class="mt-2 block break-all rounded-lg bg-white px-3 py-2 font-mono text-xs text-gray-900 ring-1 ring-amber-200">{{ session('secret') }}</code>
    </div>
@endif
@if ($errors->any())
    <div class="mb-5 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">
        <p class="font-semibold">Please check the form:</p>
        <ul class="mt-1 list-disc space-y-0.5 pl-5">
            @foreach ($errors->all() as $e)
                <li>{{ $e }}</li>
            @endforeach
        </ul>
    </div>
@endif
