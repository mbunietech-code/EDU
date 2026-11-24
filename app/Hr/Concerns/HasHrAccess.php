<?php

namespace App\Hr\Concerns;

use App\Hr\Models\Person;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * HR rights for a main-site user. HR keys (hr.*) live in users.permissions next to
 * every other permission. Only super admins and explicit hr.* keys count: an admin
 * whose permissions are "null = everything" does NOT get HR (salaries, cases) by that.
 */
trait HasHrAccess
{
    public function person(): HasOne
    {
        return $this->hasOne(Person::class, 'user_id');
    }

    /** @return list<string> */
    public function permissionKeys(): array
    {
        return array_values(array_filter((array) ($this->permissions ?? []), 'is_string'));
    }

    public function hrCan(string $key): bool
    {
        if (! $this->isActive()) {
            return false;
        }
        if ($this->isSuperAdmin()) {
            return true;
        }

        return in_array($key, $this->permissionKeys(), true);
    }

    public function hasHrAccess(): bool
    {
        return $this->hrCan('hr.access');
    }

    /** Staff ids this user manages directly (line manager scope). */
    public function teamStaffIds(): array
    {
        $me = $this->person;

        return $me ? Person::where('manager_staff_id', $me->id)->pluck('id')->all() : [];
    }

    public function isLineManager(): bool
    {
        return (bool) $this->teamStaffIds();
    }

    public function hrRole(): ?string
    {
        if ($this->isSuperAdmin()) {
            return 'super_admin';
        }
        $hr = array_values(array_filter($this->permissionKeys(), fn ($k) => str_starts_with($k, 'hr.')));
        sort($hr);
        foreach (['hr_manager', 'hr_officer', 'executive'] as $role) {
            $bundle = config("hr.roles.$role.permissions");
            sort($bundle);
            if ($hr === $bundle) {
                return $role;
            }
        }
        if ($hr === ['hr.access']) {
            return $this->isLineManager() ? 'line_manager' : 'employee';
        }

        return $hr ? 'custom' : null;
    }

    public function hrRoleLabel(): string
    {
        return match ($role = $this->hrRole()) {
            'super_admin' => 'Super admin', 'custom' => 'Custom HR access', null => 'No HR access',
            default => config("hr.roles.$role.label", $role),
        };
    }

    public function initials(): string
    {
        $p = preg_split('/\s+/', trim((string) $this->name)) ?: [];

        return strtoupper(mb_substr($p[0] ?? 'U', 0, 1).mb_substr($p[1] ?? '', 0, 1));
    }
}
