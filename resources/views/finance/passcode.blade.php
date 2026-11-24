<!DOCTYPE html>
<html lang="en" class="h-full bg-gray-50">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Finance passcode · MbunieHub</title>
    <link rel="icon" href="{{ \App\Support\Branding::faviconUrl() ?? asset('images/mbuniehub-logo.png') }}">
    @vite(['resources/css/fin.css', 'resources/js/fin.js'])
</head>
<body class="flex h-full items-center justify-center px-6 font-sans antialiased">
<div class="w-full max-w-sm">
    <div class="mb-6 flex items-center gap-3">
        <x-fin.logo class="h-10 w-10" />
        <span class="text-base font-bold text-gray-900">Finance</span>
    </div>
    <div class="rounded-xl border border-gray-200 bg-white p-6">
        @if ($isSet)
            <h1 class="text-lg font-bold text-gray-900">Enter your Finance passcode</h1>
            <p class="mt-1 text-sm text-gray-500">Signed in as {{ auth()->user()->name }}. Finance holds the books, payroll and payments, so everyone confirms with their own passcode. Everything you open here is recorded with your user ID.</p>
            <form method="POST" action="{{ route('fin.passcode.verify') }}" class="mt-5 space-y-4">@csrf
                <x-fin.field label="6-digit passcode" name="passcode" type="password" required autocomplete="off" inputmode="numeric" maxlength="6" pattern="[0-9]{6}" oninput="this.value=this.value.replace(/\D/g,'').slice(0,6)" autofocus />
                <x-fin.btn class="w-full">Unlock Finance</x-fin.btn>
            </form>
        @else
            <h1 class="text-lg font-bold text-gray-900">Set your Finance passcode</h1>
            <p class="mt-1 text-sm text-gray-500">You have no passcode yet. Choose your own 6-digit code. It is personal: nobody else uses it, and only you should know it.</p>
            <form method="POST" action="{{ route('fin.passcode.save') }}" class="mt-5 space-y-4">@csrf
                <x-fin.field label="New passcode" name="passcode" type="password" required autocomplete="off" inputmode="numeric" maxlength="6" pattern="[0-9]{6}" oninput="this.value=this.value.replace(/\D/g,'').slice(0,6)" />
                <x-fin.field label="Repeat passcode" name="passcode_confirmation" type="password" required autocomplete="off" inputmode="numeric" maxlength="6" pattern="[0-9]{6}" oninput="this.value=this.value.replace(/\D/g,'').slice(0,6)" />
                <x-fin.btn class="w-full">Save and open Finance</x-fin.btn>
            </form>
        @endif
        <div class="mt-5 flex justify-between border-t border-gray-100 pt-4 text-sm">
            <a href="{{ route('admin.dashboard') }}" class="fin-link">Back to admin</a>
            <form method="POST" action="{{ route('logout') }}">@csrf<button class="text-gray-500 hover:text-gray-800">Sign out</button></form>
        </div>
    </div>
</div>
</body>
</html>
