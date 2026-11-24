<!DOCTYPE html>
<html lang="en" class="h-full bg-gray-50">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sign in · Finance · MbunieHub</title>
    <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect width='32' height='32' rx='7' fill='%234f46e5'/%3E%3Ctext x='16' y='22' font-family='Arial' font-weight='700' font-size='17' fill='white' text-anchor='middle'%3EM%3C/text%3E%3C/svg%3E">
    @vite(['resources/css/fin.css', 'resources/js/fin.js'])
</head>
<body class="h-full font-sans antialiased">
<div class="flex min-h-full">
    <div class="relative hidden w-[44%] flex-col justify-between bg-gray-900 p-12 lg:flex">
        <div class="flex items-center gap-3">
            <span class="flex h-10 w-10 items-center justify-center rounded-lg bg-indigo-600 text-lg font-bold text-white">M</span>
            <span class="leading-tight">
                <span class="block text-xs font-semibold uppercase tracking-[0.18em] text-gray-400">MbunieHub</span>
                <span class="block text-base font-bold tracking-wide text-white">FINANCE</span>
            </span>
        </div>
        <div>
            <h1 class="text-3xl font-bold leading-tight text-white">One ledger.<br>Controlled workflows.<br>Clear accountability.</h1>
            <ul class="mt-8 space-y-3 text-sm text-gray-300">
                <li class="flex gap-3"><x-fin.icon name="book" class="h-5 w-5 text-indigo-400" />Double-entry general ledger as the source of truth</li>
                <li class="flex gap-3"><x-fin.icon name="check" class="h-5 w-5 text-indigo-400" />Maker-checker approvals on every sensitive payment</li>
                <li class="flex gap-3"><x-fin.icon name="shield" class="h-5 w-5 text-indigo-400" />Tamper-evident audit trail and period locks</li>
            </ul>
        </div>
        <p class="text-xs text-gray-500">Head of Finance · Accountants · Executive viewers</p>
    </div>

    <div class="flex flex-1 flex-col justify-center px-6 py-12 sm:px-12">
        <div class="mx-auto w-full max-w-sm">
            <div class="mb-8 flex items-center gap-3 lg:hidden">
                <span class="flex h-10 w-10 items-center justify-center rounded-lg bg-indigo-600 text-lg font-bold text-white">M</span>
                <span class="text-base font-bold text-gray-900">MbunieHub Finance</span>
            </div>
            <h2 class="text-2xl font-bold tracking-tight text-gray-900">Sign in to Finance</h2>
            <p class="mt-1 text-sm text-gray-500">Use your MbunieHub staff account with a finance role.</p>

            <div class="mt-6"><x-fin.flash /></div>

            <form method="POST" action="{{ route('login.attempt') }}" class="mt-2 space-y-5">
                @csrf
                <x-fin.field label="Email" name="email" type="email" required autocomplete="username" autofocus />
                <div x-data="{ show: false }">
                    <label for="password" class="mb-1 block text-sm font-medium text-gray-700">Password <span class="text-red-500">*</span></label>
                    <div class="relative">
                        <input id="password" name="password" :type="show ? 'text' : 'password'" required autocomplete="current-password"
                               class="block w-full rounded-lg border-gray-300 pr-10 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                        <button type="button" @click="show = !show" class="absolute inset-y-0 right-0 flex items-center px-3 text-gray-400 hover:text-gray-600" :aria-label="show ? 'Hide password' : 'Show password'">
                            <x-fin.icon name="eye" class="h-4 w-4" />
                        </button>
                    </div>
                </div>
                <label class="flex items-center gap-2 text-sm text-gray-600">
                    <input type="checkbox" name="remember" value="1" class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500"> Keep me signed in on this device
                </label>
                <x-fin.btn class="w-full">Sign in</x-fin.btn>
            </form>
            <p class="mt-8 text-center text-xs text-gray-400">Local test build · data stays on this computer</p>
        </div>
    </div>
</div>
</body>
</html>
