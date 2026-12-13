{{-- Profile & settings: name, sign-in email and password on one page. Admins see it inside the admin panel. --}}
<x-dynamic-component :component="auth()->user()->is_admin ? 'layouts.admin' : 'layouts.user'" title="Profile & settings" header="Profile & settings">

    <div class="grid gap-6 lg:grid-cols-2">
        @php $me = auth()->user(); $hrPerson = $me->person; @endphp
        @if ($hrPerson || $me->is_admin)
            <div class="lg:col-span-2">
                <x-mbui.btn-link href="#hr-details" variant="secondary">My HR details</x-mbui.btn-link>
            </div>
        @endif
        <div class="mbui-card p-6 lg:col-span-2">
            <h2 class="mbui-section-label">Profile information</h2>
            <p class="mt-1 text-sm text-gray-500">A complete profile helps our team serve you better. Your photo is private: only you and our team can see it.</p>
            <form method="POST" action="{{ route('user.profile.update') }}" enctype="multipart/form-data" class="mt-5 grid gap-5 sm:grid-cols-2"
                x-data="{ preview: @js($me->avatarUrl()), bio: @js(old('bio', $me->bio ?? '')), remove: false }">
                @csrf
                @method('PATCH')

                <div class="flex items-center gap-4 sm:col-span-2">
                    <div class="relative flex h-24 w-24 shrink-0 items-center justify-center overflow-hidden rounded-full bg-indigo-100 text-3xl font-bold text-indigo-600 shadow ring-4 ring-white">
                        <img x-show="preview && !remove" :src="preview" alt="" class="h-full w-full object-cover" x-cloak>
                        <span x-show="!preview || remove">{{ $me->initial() }}</span>
                    </div>
                    <div class="min-w-0">
                        <label for="photo" class="mbui-label">Profile photo</label>
                        <input id="photo" type="file" name="photo" accept="image/jpeg,image/png,image/webp,image/gif" class="mt-1 block max-w-full text-sm text-gray-600 file:mr-3 file:rounded-md file:border-0 file:bg-gray-100 file:px-3 file:py-1.5 file:text-sm file:font-medium"
                            @change="if ($event.target.files[0]) { preview = URL.createObjectURL($event.target.files[0]); remove = false }">
                        <p class="mt-1 text-xs text-gray-400">Any picture up to 6 MB. We shrink it to a small WebP file automatically.</p>
                        <x-input-error :messages="$errors->get('photo')" class="mt-1" />
                        @if ($me->avatar_path)
                            <label class="mt-2 inline-flex items-center gap-2 text-sm text-gray-600"><input type="checkbox" name="remove_photo" value="1" x-model="remove" class="rounded border-gray-300"> Remove my photo</label>
                        @endif
                    </div>
                </div>

                <div>
                    <x-input-label for="name" value="Full name" />
                    <x-text-input id="name" class="mbui-input mt-1" type="text" name="name" :value="old('name', $me->name)" required />
                    <x-input-error :messages="$errors->get('name')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="phone" value="Phone (WhatsApp if you can)" />
                    <x-text-input id="phone" class="mbui-input mt-1" type="text" name="phone" :value="old('phone', $me->phone)" placeholder="+255 ..." autocomplete="tel" />
                    <x-input-error :messages="$errors->get('phone')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="institution" value="University / institution" />
                    <x-text-input id="institution" class="mbui-input mt-1" type="text" name="institution" :value="old('institution', $me->institution)" placeholder="e.g. University of Dar es Salaam" />
                    <x-input-error :messages="$errors->get('institution')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="country" value="Country" />
                    <x-text-input id="country" class="mbui-input mt-1" type="text" name="country" :value="old('country', $me->country)" placeholder="Tanzania" autocomplete="country-name" />
                    <x-input-error :messages="$errors->get('country')" class="mt-2" />
                </div>
                <div class="sm:col-span-2">
                    <x-input-label for="bio" value="About you" />
                    <textarea id="bio" name="bio" rows="3" maxlength="300" x-model="bio" class="mbui-input mt-1" placeholder="What are you studying or working on?">{{ old('bio', $me->bio) }}</textarea>
                    <p class="mt-1 text-right text-xs text-gray-400"><span x-text="bio.length"></span> / 300</p>
                    <x-input-error :messages="$errors->get('bio')" class="mt-2" />
                </div>
                <div class="sm:col-span-2">
                    <x-mbui.button type="submit">Save changes</x-mbui.button>
                </div>
            </form>
        </div>

        @if ($hrPerson)
            <div id="hr-details" class="mbui-card scroll-mt-24 p-6 lg:col-span-2">
                <h2 class="mbui-section-label">HR contact details</h2>
                <p class="mt-1 text-sm text-gray-500">
                    These are your own HR details. You can update them here without opening HR. Name, position, salary and bank changes still go through HR.
                </p>
                <form method="POST" action="{{ route('user.profile.hr') }}" class="mt-4 grid gap-4 sm:grid-cols-2">
                    @csrf
                    @method('PATCH')
                    <div>
                        <x-input-label for="hr_phone" value="Phone" />
                        <x-text-input id="hr_phone" class="mbui-input mt-1" type="text" name="phone" :value="old('phone', $hrPerson->phone)" />
                    </div>
                    <div>
                        <x-input-label for="hr_alt_phone" value="Alternative phone" />
                        <x-text-input id="hr_alt_phone" class="mbui-input mt-1" type="text" name="alternative_phone" :value="old('alternative_phone', $hrPerson->alternative_phone)" />
                    </div>
                    <div>
                        <x-input-label for="hr_email" value="Personal email" />
                        <x-text-input id="hr_email" class="mbui-input mt-1" type="email" name="email" :value="old('email', $hrPerson->email)" />
                    </div>
                    <div>
                        <x-input-label for="hr_region" value="Region" />
                        <x-text-input id="hr_region" class="mbui-input mt-1" type="text" name="region" :value="old('region', $hrPerson->region)" />
                    </div>
                    <div>
                        <x-input-label for="hr_district" value="District" />
                        <x-text-input id="hr_district" class="mbui-input mt-1" type="text" name="district" :value="old('district', $hrPerson->district)" />
                    </div>
                    <div>
                        <x-input-label for="hr_emergency" value="Emergency contact" />
                        <x-text-input id="hr_emergency" class="mbui-input mt-1" type="text" name="emergency_contact" :value="old('emergency_contact', $hrPerson->emergency_contact)" />
                    </div>
                    <div>
                        <x-input-label for="hr_emergency_phone" value="Emergency phone" />
                        <x-text-input id="hr_emergency_phone" class="mbui-input mt-1" type="text" name="emergency_contact_phone" :value="old('emergency_contact_phone', $hrPerson->emergency_contact_phone)" />
                    </div>
                    <div class="sm:col-span-2">
                        <x-input-label for="hr_address" value="Address" />
                        <x-text-input id="hr_address" class="mbui-input mt-1" type="text" name="address" :value="old('address', $hrPerson->address)" />
                    </div>
                    <div class="sm:col-span-2">
                        <x-mbui.button type="submit" variant="secondary">Save HR details</x-mbui.button>
                    </div>
                </form>
            </div>
        @elseif ($me->is_admin)
            <div id="hr-details" class="mbui-card scroll-mt-24 p-6 lg:col-span-2">
                <h2 class="mbui-section-label">HR contact details</h2>
                <p class="mt-1 text-sm text-gray-500">Your login is not linked to an HR record yet. Ask HR to add you, or to link your login to your record; your details will then appear here.</p>
            </div>
        @endif

        <div class="mbui-card p-6">
            <h2 class="mbui-section-label">Account status</h2>
            <dl class="mt-4 space-y-3 text-sm">
                <div class="flex justify-between">
                    <dt class="text-gray-500">Status</dt>
                    <dd><x-mbui.status-badge :status="auth()->user()->status" /></dd>
                </div>
                <div class="flex justify-between">
                    <dt class="text-gray-500">Member since</dt>
                    <dd class="font-medium text-gray-900">{{ \App\Support\Dates::human(auth()->user()->created_at) }}</dd>
                </div>
            </dl>
        </div>

        <div class="mbui-card p-6 lg:col-span-2">
            <h2 class="mbui-section-label">Email</h2>
            <p class="mt-1 text-sm text-gray-500">The email you sign in with. Enter your password to confirm it is you.</p>
            <form method="POST" action="{{ route('user.settings.email') }}" class="mt-4 grid gap-4 sm:grid-cols-2">
                @csrf
                @method('PATCH')
                <div>
                    <x-input-label for="email" value="Email" />
                    <x-text-input id="email" class="mbui-input mt-1" type="email" name="email" :value="old('email', auth()->user()->email)" required autocomplete="email" />
                    <x-input-error :messages="$errors->get('email')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="email_password" value="Your password" />
                    <x-text-input id="email_password" class="mbui-input mt-1" type="password" name="email_password" required autocomplete="current-password" />
                    <x-input-error :messages="$errors->get('email_password')" class="mt-2" />
                </div>
                <div class="sm:col-span-2">
                    <x-mbui.button type="submit" variant="secondary">Change email</x-mbui.button>
                </div>
            </form>
        </div>

        <div class="mbui-card p-6 lg:col-span-2">
            <h2 class="mbui-section-label">Password</h2>
            <form method="POST" action="{{ route('user.profile.password') }}" class="mt-4 grid gap-4 sm:grid-cols-3">
                @csrf
                @method('PATCH')
                <div>
                    <x-input-label for="current_password" value="Current password" />
                    <x-text-input id="current_password" class="mbui-input mt-1" type="password" name="current_password" required autocomplete="current-password" />
                    <x-input-error :messages="$errors->get('current_password')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="password" value="New password" />
                    <x-text-input id="password" class="mbui-input mt-1" type="password" name="password" required autocomplete="new-password" />
                    <x-input-error :messages="$errors->get('password')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="password_confirmation" value="Confirm new password" />
                    <x-text-input id="password_confirmation" class="mbui-input mt-1" type="password" name="password_confirmation" required autocomplete="new-password" />
                    <x-input-error :messages="$errors->get('password_confirmation')" class="mt-2" />
                </div>
                <div class="sm:col-span-3">
                    <x-mbui.button type="submit" variant="secondary">Update password</x-mbui.button>
                </div>
            </form>
        </div>
    </div>

</x-dynamic-component>