<x-fin.layout title="Profile">
    <x-fin.page-head title="Profile & access" subtitle="Your finance role and what it allows. Roles are assigned in Audit Trail & Settings." />
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <x-fin.card title="Account" class="lg:col-span-1">
            <div class="flex items-center gap-4">
                <span class="flex h-14 w-14 items-center justify-center rounded-full bg-indigo-600 text-lg font-semibold text-white">{{ $user->initials() }}</span>
                <div class="min-w-0">
                    <p class="truncate text-base font-semibold text-gray-900">{{ $user->name }}</p>
                    <p class="truncate text-sm text-gray-500">{{ $user->email }}</p>
                    <x-fin.badge status="active" :label="$user->financeRoleLabel()" class="mt-1" />
                </div>
            </div>
            <form method="POST" action="{{ route('fin.profile.password') }}" class="mt-6 space-y-3 border-t border-gray-100 pt-5">
                @csrf @method('PUT')
                <p class="text-sm font-semibold text-gray-900">Change password</p>
                <x-fin.field label="Current password" name="current_password" type="password" required autocomplete="current-password" />
                <x-fin.field label="New password" name="password" type="password" required autocomplete="new-password" hint="At least 10 characters with letters and numbers." />
                <x-fin.field label="Confirm new password" name="password_confirmation" type="password" required autocomplete="new-password" />
                <x-fin.btn>Update password</x-fin.btn>
            </form>
        </x-fin.card>
        <x-fin.card title="My Finance passcode" class="lg:col-span-1">
            <form method="POST" action="{{ route('fin.passcode.save') }}" class="space-y-3">@csrf
                <x-fin.field label="Current passcode" name="current" type="password" autocomplete="off" inputmode="numeric" maxlength="6" pattern="[0-9]{6}" oninput="this.value=this.value.replace(/\D/g,'').slice(0,6)" hint="Leave empty only if none is set yet" />
                <x-fin.field label="New passcode (6 digits)" name="passcode" type="password" required autocomplete="off" inputmode="numeric" maxlength="6" pattern="[0-9]{6}" oninput="this.value=this.value.replace(/\D/g,'').slice(0,6)" />
                <x-fin.field label="Repeat new passcode" name="passcode_confirmation" type="password" required autocomplete="off" inputmode="numeric" maxlength="6" pattern="[0-9]{6}" oninput="this.value=this.value.replace(/\D/g,'').slice(0,6)" />
                <x-fin.btn variant="secondary">Change passcode</x-fin.btn>
            </form>
            <p class="mt-2 text-xs text-gray-500">Your own code, used every time you open Finance. Changes are written to the audit log.</p>
        </x-fin.card>
        <x-fin.card title="Permissions" subtitle="Checked on the server for every page and action." class="lg:col-span-2" flush>
            <ul class="divide-y divide-gray-100">
                @foreach ($perms as $p)
                    <li class="flex items-center gap-3 px-5 py-3 text-sm">
                        <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full {{ $p['on'] ? 'bg-emerald-50 text-emerald-600' : 'bg-gray-100 text-gray-400' }}">
                            <x-fin.icon :name="$p['on'] ? 'tick' : 'x'" class="h-3.5 w-3.5" />
                        </span>
                        <span class="flex-1 {{ $p['on'] ? 'text-gray-900' : 'text-gray-500' }}">{{ $p['label'] }}</span>
                        <code class="hidden text-xs text-gray-400 sm:inline">{{ $p['key'] }}</code>
                    </li>
                @endforeach
            </ul>
        </x-fin.card>
    </div>
</x-fin.layout>
