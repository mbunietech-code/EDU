<x-dm.layout title="Profile">
    <x-dm.page-head title="Profile, preferences & security" />
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <x-dm.card title="Account">
            <p class="text-base font-semibold">{{ $user->name }}</p>
            <p class="text-sm text-gray-500">{{ $user->email }}</p>
            <x-dm.badge status="active" :label="$user->dmRoleLabel()" class="mt-2" />
            <p class="mt-4 text-xs text-gray-500">Sign-in is the main MbunieHub account. Two-factor sign-in (MFA) will come from the central login when the systems are integrated.</p>
            <a href="{{ route('dm.notifications', ['tab' => 'preferences']) }}" class="fin-link mt-3 inline-block text-sm">Notification preferences</a>
        </x-dm.card>
        <x-dm.card title="Change password">
            <form method="POST" action="{{ route('dm.profile.password') }}" class="space-y-3">
                @csrf @method('PUT')
                <x-dm.field label="Current password" name="current_password" type="password" required />
                <x-dm.field label="New password" name="password" type="password" required hint="10+ characters, letters and numbers" />
                <x-dm.field label="Confirm" name="password_confirmation" type="password" required />
                <x-dm.btn>Update</x-dm.btn>
            </form>
        </x-dm.card>
        @if (\App\Digital\Http\Middleware\EnsureDigitalUnlocked::required($user))
        <x-dm.card title="My Digital Marketing passcode">
            <form method="POST" action="{{ route('dm.passcode.save') }}" class="space-y-3">@csrf
                <x-dm.field label="Current passcode" name="current" type="password" autocomplete="off" inputmode="numeric" maxlength="6" pattern="[0-9]{6}" oninput="this.value=this.value.replace(/\D/g,'').slice(0,6)" hint="Leave empty only if none is set yet" />
                <x-dm.field label="New passcode (6 digits)" name="passcode" type="password" required autocomplete="off" inputmode="numeric" maxlength="6" pattern="[0-9]{6}" oninput="this.value=this.value.replace(/\D/g,'').slice(0,6)" />
                <x-dm.field label="Repeat new passcode" name="passcode_confirmation" type="password" required autocomplete="off" inputmode="numeric" maxlength="6" pattern="[0-9]{6}" oninput="this.value=this.value.replace(/\D/g,'').slice(0,6)" />
                <x-dm.btn variant="secondary">Change passcode</x-dm.btn>
            </form>
            <p class="mt-2 text-xs text-gray-500">Your own code, used every time you open Digital Marketing. Changes are written to the audit log.</p>
        </x-dm.card>
        @endif
        <x-dm.card title="What I can do" flush>
            <ul class="divide-y divide-gray-100 text-sm">
                @foreach (config('digital.permissions') as $k => $label)
                    <li class="flex items-center gap-2 px-5 py-2"><x-dm.icon :name="$user->dmCan($k) ? 'tick' : 'x'" class="h-4 w-4 {{ $user->dmCan($k) ? 'text-emerald-600' : 'text-gray-300' }}" /><span class="{{ $user->dmCan($k) ? '' : 'text-gray-400' }}">{{ $label }}</span></li>
                @endforeach
            </ul>
        </x-dm.card>
    </div>
</x-dm.layout>
