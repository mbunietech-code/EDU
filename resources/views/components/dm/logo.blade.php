@props(['class' => 'h-9 w-9'])
{{-- Site logo from Settings → Branding; falls back to the packaged MbunieHub mark. --}}
<img src="{{ \App\Support\Branding::logoUrl() ?? asset('images/mbuniehub-logo.png') }}" alt="MbunieHub"
     {{ $attributes->merge(['class' => trim($class.' shrink-0 rounded-lg object-contain')]) }}>
