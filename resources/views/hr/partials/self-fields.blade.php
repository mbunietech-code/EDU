{{-- A person's own details. Saving sends the differences to HR for approval. --}}
@props(['person'])
@php
    $service = app(\App\Hr\Services\ProfileChangeService::class);
    $last = $service->latest($person);
    $approval = $last ? $service->approvalFor($last) : null;
    $waiting = $last && $last->status === 'pending';
    $asked = $waiting ? $service->changes($last) : [];
    $value = fn (string $f) => old($f, array_key_exists($f, $asked) ? $asked[$f] : ($f === 'date_of_birth' ? $person->date_of_birth?->toDateString() : $person->getAttribute($f)));
@endphp

@if ($waiting)
    <div class="rounded-lg border border-gray-200 bg-gray-100 px-4 py-3 text-sm text-gray-800 sm:col-span-2">
        <p class="font-semibold">Waiting for HR to approve: {{ collect(array_keys($asked))->map(fn ($f) => $service::FIELDS[$f])->implode(', ') }}.</p>
        @if ($approval?->status === 'info_requested')<p class="mt-1">HR asks: {{ $approval->comment }} Correct the details below and send again.</p>@endif
    </div>
@elseif ($last && $last->status === 'rejected')
    <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800 sm:col-span-2">
        Your last change was not approved.@if ($approval?->comment) Reason: {{ $approval->comment }}@endif
    </div>
@endif

@foreach ($service::FIELDS as $field => $label)
    <div @class(['sm:col-span-2' => $field === 'address'])>
        <label for="self_{{ $field }}" class="mbui-label">{{ $label }}</label>
        @if ($field === 'gender')
            <select id="self_{{ $field }}" name="{{ $field }}" class="mbui-input mt-1">
                <option value=""></option>
                @foreach (['female' => 'Female', 'male' => 'Male', 'other' => 'Other'] as $k => $v)
                    <option value="{{ $k }}" @selected($value($field) === $k)>{{ $v }}</option>
                @endforeach
            </select>
        @else
            <input id="self_{{ $field }}" name="{{ $field }}" type="{{ $field === 'date_of_birth' ? 'date' : ($field === 'email' ? 'email' : 'text') }}" value="{{ $value($field) }}" class="mbui-input mt-1">
        @endif
        @error($field)<p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>@enderror
    </div>
@endforeach
