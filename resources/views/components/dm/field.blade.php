@props([
    'label' => null, 'name', 'type' => 'text', 'value' => null, 'required' => false, 'options' => null,
    'hint' => null, 'placeholder' => null, 'step' => null, 'blank' => null,
])
@php
    $id = 'f_'.str_replace(['[', ']', '.'], '_', $name).'_'.substr(md5($name.microtime()), 0, 5);
    $dot = str_replace(['[', ']'], ['.', ''], $name);
    $old = old($dot, $value);
    $err = $errors->first($dot);
    $base = 'block w-full rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500 '.($err ? 'border-red-400' : '');
@endphp
<div {{ $attributes->only('class')->merge(['class' => '']) }}>
    @if ($label)
        <label for="{{ $id }}" class="mb-1 block text-sm font-medium text-gray-700">{{ $label }} @if ($required)<span class="text-red-500">*</span>@endif</label>
    @endif
    @if ($options !== null)
        <select id="{{ $id }}" name="{{ $name }}" @required($required) {{ $attributes->except('class') }} class="{{ $base }}">
            @if ($blank !== null)<option value="">{{ $blank }}</option>@endif
            @foreach ($options as $k => $v)
                <option value="{{ $k }}" @selected((string) $old === (string) $k)>{{ $v }}</option>
            @endforeach
        </select>
    @elseif ($type === 'textarea')
        <textarea id="{{ $id }}" name="{{ $name }}" rows="{{ $attributes->get('rows', 3) }}" @required($required) placeholder="{{ $placeholder }}" {{ $attributes->except(['class', 'rows']) }} class="{{ $base }}">{{ $old }}</textarea>
    @elseif ($type === 'file')
        <input id="{{ $id }}" type="file" name="{{ $name }}" @required($required) {{ $attributes->except('class') }}
               class="block w-full text-sm text-gray-600 file:mr-3 file:rounded-lg file:border-0 file:bg-gray-100 file:px-3 file:py-2 file:text-sm file:font-medium file:text-gray-700 hover:file:bg-gray-200">
    @else
        <input id="{{ $id }}" type="{{ $type }}" name="{{ $name }}" value="{{ $old }}" @required($required) placeholder="{{ $placeholder }}"
               @if ($step) step="{{ $step }}" @endif @if ($type === 'number' && ! $step) step="0.01" @endif
               {{ $attributes->except('class') }} class="{{ $base }}">
    @endif
    @if ($err)
        <p class="mt-1 text-xs text-red-600">{{ $err }}</p>
    @elseif ($hint)
        <p class="mt-1 text-xs text-gray-500">{{ $hint }}</p>
    @endif
</div>
