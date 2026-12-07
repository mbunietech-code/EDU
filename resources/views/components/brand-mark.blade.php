@props(['class' => 'h-9 w-9', 'rounded' => 'rounded-lg'])

{{-- The logo an admin uploaded in Settings, Branding; otherwise the packaged MbunieHub logo (the same one Finance, HR and DM use). --}}
@php $logo = \App\Support\Branding::logoUrl() ?: asset('images/mbuniehub-logo.png'); @endphp

@if ($logo)
    <img src="{{ $logo }}" alt="{{ config('app.name', 'MbunieEduHub') }} logo"
         {{ $attributes->merge(['class' => trim($class.' '.$rounded.' object-contain')]) }}>
@else
    <span {{ $attributes->merge(['class' => trim($class.' '.$rounded.' flex items-center justify-center bg-indigo-600 font-bold text-white')]) }}>M</span>
@endif
