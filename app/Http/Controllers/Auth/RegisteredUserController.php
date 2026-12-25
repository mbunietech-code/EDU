<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\PendingRegistration;
use App\Models\ActivityLog;
use App\Models\User;
use App\Support\RegistrationSettings;
use App\Notifications\Auth\EmailVerificationCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class RegisteredUserController extends Controller
{
    private const PENDING_EMAIL_SESSION_KEY = 'pending_registration_email';

    private bool $lastMailFailed = false;

    private ?string $lastVerificationCode = null;

    /**
     * Display the registration view.
     */
    public function create(): View
    {
        return view('auth.register');
    }

    /**
     * Handle an incoming registration request.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email:rfc,dns', 'max:255', 'unique:'.User::class],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        if (! RegistrationSettings::otpRequired()) {
            return $this->registerWithoutCode($request, $validated);
        }

        $pending = $this->storePendingRegistration($validated);

        $request->session()->put(self::PENDING_EMAIL_SESSION_KEY, $pending->email);
        if ($this->lastMailFailed) {
            $request->session()->put('verification_fallback_code', $this->lastVerificationCode);
        } else {
            $request->session()->forget('verification_fallback_code');
        }

        return redirect()->route('register.verify')
            ->with('status', $this->lastMailFailed ? 'verification-email-failed' : 'verification-code-sent');
    }

    public function verifyForm(Request $request): RedirectResponse|View
    {
        $pending = $this->pendingRegistration($request);

        // With the code switched off, signing up again from the form is all that is needed.
        if (! $pending || ! RegistrationSettings::otpRequired()) {
            return redirect()->route('register');
        }

        $fallback = $request->session()->get('verification_fallback_code');
        if (! $this->lastMailFailed && session('status') !== 'verification-email-failed'
            && ! is_string($fallback)) {
            $fallback = null;
        }

        return view('auth.verify-registration', compact('pending', 'fallback'));
    }

    /**
     * @throws ValidationException
     */
    public function verify(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'regex:/^\d{6}$/'],
        ]);

        $pending = $this->pendingRegistration($request);

        if (! $pending) {
            throw ValidationException::withMessages([
                'code' => 'Please start registration again so we can send a fresh verification code.',
            ]);
        }

        if (User::where('email', $pending->email)->exists()) {
            $this->deletePendingRegistration($pending);
            $request->session()->forget(self::PENDING_EMAIL_SESSION_KEY);

            throw ValidationException::withMessages([
                'code' => 'This email is already registered. Please sign in instead.',
            ]);
        }

        if (! $this->pendingCodeIsValid($pending, $validated['code'])) {
            throw ValidationException::withMessages([
                'code' => 'The verification code is invalid or has expired. Please request a new one.',
            ]);
        }

        $user = User::forceCreate([
            'name' => $pending->name,
            'email' => $pending->email,
            'email_verified_at' => now(),
            'password' => $pending->password,
        ]);

        $this->deletePendingRegistration($pending);
        $request->session()->forget([self::PENDING_EMAIL_SESSION_KEY, 'verification_fallback_code']);

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard', absolute: false).'?verified=1');
    }

    public function resend(Request $request): RedirectResponse
    {
        $pending = $this->pendingRegistration($request);

        if (! $pending) {
            return redirect()->route('register');
        }

        $this->refreshPendingRegistrationCode($pending);
        if ($this->lastMailFailed) {
            $request->session()->put('verification_fallback_code', $this->lastVerificationCode);
        } else {
            $request->session()->forget('verification_fallback_code');
        }

        return back()->with('status', $this->lastMailFailed ? 'verification-email-failed' : 'verification-code-sent');
    }

    /**
     * The admin has switched the emailed code off: create the account and sign in. The activity
     * log keeps who joined this way, because their address was never proven to be theirs.
     *
     * @param array{name:string,email:string,password:string} $validated
     */
    protected function registerWithoutCode(Request $request, array $validated): RedirectResponse
    {
        $user = User::forceCreate([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'email_verified_at' => now(),
            'password' => Hash::make($validated['password']),
        ]);

        if ($this->pendingRegistrationsTableExists()) {
            PendingRegistration::where('email', $user->email)->delete();
        }
        $request->session()->forget([self::PENDING_EMAIL_SESSION_KEY, 'verification_fallback_code']);

        Auth::login($user);
        $request->session()->regenerate();

        ActivityLog::log('registered_without_code', 'User', $user->id, ['email' => $user->email]);

        return redirect()->intended(route('dashboard', absolute: false));
    }

    /** Mail outages/rate limits must never turn registration into a 500 error. */
    protected function sendVerificationCode(string $email, string $code, int $expiresInMinutes): bool
    {
        try {
            Notification::route('mail', $email)
                ->notify(new EmailVerificationCode($code, $expiresInMinutes));

            return true;
        } catch (Throwable $e) {
            Log::warning('Registration verification email failed', [
                'email' => $email,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    protected function pendingRegistration(Request $request): ?object
    {
        $email = $request->session()->get(self::PENDING_EMAIL_SESSION_KEY);

        if (! is_string($email) || $email === '') {
            return null;
        }

        if ($this->pendingRegistrationsTableExists()) {
            return PendingRegistration::where('email', $email)->first();
        }

        $payload = Cache::get($this->pendingRegistrationCacheKey($email));

        return is_array($payload) ? (object) $payload : null;
    }

    /**
     * @param array{name:string,email:string,password:string} $validated
     */
    protected function storePendingRegistration(array $validated): object
    {
        $hashedPassword = Hash::make($validated['password']);

        if ($this->pendingRegistrationsTableExists()) {
            $pending = PendingRegistration::updateOrCreate([
                'email' => $validated['email'],
            ], [
                'name' => $validated['name'],
                'password' => $hashedPassword,
                'verification_code' => '000000',
                'verification_code_expires_at' => now(),
            ]);

            $this->lastMailFailed = ! $pending->refreshVerificationCode();
            $this->lastVerificationCode = (string) $pending->verification_code;

            return $pending;
        }

        $expiresInMinutes = 15;
        $code = (string) random_int(100000, 999999);
        $this->lastVerificationCode = $code;
        $payload = [
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => $hashedPassword,
            'verification_code' => $code,
            'verification_code_expires_at' => now()->addMinutes($expiresInMinutes)->timestamp,
        ];

        Cache::put($this->pendingRegistrationCacheKey($validated['email']), $payload, now()->addMinutes($expiresInMinutes));
        $this->lastMailFailed = ! $this->sendVerificationCode($validated['email'], $code, $expiresInMinutes);

        return (object) $payload;
    }

    protected function refreshPendingRegistrationCode(object $pending): void
    {
        if ($pending instanceof PendingRegistration) {
            $this->lastMailFailed = ! $pending->refreshVerificationCode();
            $this->lastVerificationCode = (string) $pending->verification_code;

            return;
        }

        $expiresInMinutes = 15;
        $code = (string) random_int(100000, 999999);
        $this->lastVerificationCode = $code;
        $payload = [
            'name' => $pending->name,
            'email' => $pending->email,
            'password' => $pending->password,
            'verification_code' => $code,
            'verification_code_expires_at' => now()->addMinutes($expiresInMinutes)->timestamp,
        ];

        Cache::put($this->pendingRegistrationCacheKey($pending->email), $payload, now()->addMinutes($expiresInMinutes));
        $this->lastMailFailed = ! $this->sendVerificationCode($pending->email, $code, $expiresInMinutes);
    }

    protected function pendingCodeIsValid(object $pending, string $code): bool
    {
        if ($pending instanceof PendingRegistration) {
            return $pending->hasValidVerificationCode($code);
        }

        return hash_equals((string) $pending->verification_code, preg_replace('/\D+/', '', $code))
            && now()->timestamp < (int) $pending->verification_code_expires_at;
    }

    protected function deletePendingRegistration(object $pending): void
    {
        if ($pending instanceof PendingRegistration) {
            $pending->delete();

            return;
        }

        Cache::forget($this->pendingRegistrationCacheKey($pending->email));
    }

    protected function pendingRegistrationCacheKey(string $email): string
    {
        return 'pending-registration:' . sha1(strtolower($email));
    }

    protected function pendingRegistrationsTableExists(): bool
    {
        return Schema::hasTable('pending_registrations');
    }
}
