<?php

namespace App\Support;

use App\Models\Setting;

/** Whether signing up on the website asks for the emailed code. On unless an admin switches it off. */
class RegistrationSettings
{
    public const GROUP = 'registration';

    private const KEY = 'registration_otp';

    public static function otpRequired(): bool
    {
        return Setting::get(self::KEY, '1') !== '0';
    }

    public static function setOtpRequired(bool $required): void
    {
        Setting::set(self::KEY, $required ? '1' : '0', 'string', self::GROUP);
    }
}
