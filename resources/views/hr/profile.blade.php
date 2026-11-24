<x-hr.layout title="Profile">
    <x-hr.page-head title="Profile, preferences & security" />
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <x-hr.card title="Account">
            <p class="text-base font-semibold">{{ $user->name }}</p>
            <p class="text-sm text-gray-500">{{ $user->email }}</p>
            <x-hr.badge status="active" :label="$user->hrRoleLabel()" class="mt-2" />
            @if ($user->person)<p class="mt-3 text-sm">Linked person: <a class="fin-link" href="{{ route('hr.people.show', $user->person) }}">{{ $user->person->fullName() }} ({{ $user->person->staff_number }})</a></p>@endif
        </x-hr.card>
        <x-hr.card title="Change password">
            <form method="POST" action="{{ route('hr.profile.password') }}" class="space-y-3">
                @csrf @method('PUT')
                <x-hr.field label="Current password" name="current_password" type="password" required />
                <x-hr.field label="New password" name="password" type="password" required hint="10+ characters, letters and numbers" />
                <x-hr.field label="Confirm" name="password_confirmation" type="password" required />
                <x-hr.btn>Update</x-hr.btn>
            </form>
        </x-hr.card>
        @if (\App\Hr\Http\Middleware\EnsureHrUnlocked::required($user))
        <x-hr.card title="My HR passcode">
            <form method="POST" action="{{ route('hr.passcode.save') }}" class="space-y-3">@csrf
                <x-hr.field label="Current passcode" name="current" type="password" autocomplete="off" inputmode="numeric" maxlength="6" pattern="[0-9]{6}" oninput="this.value=this.value.replace(/\D/g,'').slice(0,6)" hint="Leave empty only if none is set yet" />
                <x-hr.field label="New passcode (6 digits)" name="passcode" type="password" required autocomplete="off" inputmode="numeric" maxlength="6" pattern="[0-9]{6}" oninput="this.value=this.value.replace(/\D/g,'').slice(0,6)" />
                <x-hr.field label="Repeat new passcode" name="passcode_confirmation" type="password" required autocomplete="off" inputmode="numeric" maxlength="6" pattern="[0-9]{6}" oninput="this.value=this.value.replace(/\D/g,'').slice(0,6)" />
                <x-hr.btn variant="secondary">Change passcode</x-hr.btn>
            </form>
            <p class="mt-2 text-xs text-gray-500">Your own code, used every time you open HR. Changes are written to the audit log.</p>
        </x-hr.card>
        @endif
        <x-hr.card title="Permissions" flush>
            <ul class="divide-y divide-gray-100 text-sm">
                @foreach (config('hr.permissions') as $k => $label)
                    <li class="flex items-center gap-2 px-5 py-2"><x-hr.icon :name="$user->hrCan($k) ? 'tick' : 'x'" class="h-4 w-4 {{ $user->hrCan($k) ? 'text-emerald-600' : 'text-gray-300' }}" /><span class="{{ $user->hrCan($k) ? '' : 'text-gray-400' }}">{{ $label }}</span></li>
                @endforeach
            </ul>
        </x-hr.card>
    </div>
</x-hr.layout>
