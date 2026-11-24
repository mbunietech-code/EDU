<?php

namespace App\Digital\Concerns;

/**
 * Digital Marketing rights for a main-site user: explicit digital.* keys in users.permissions
 * (super admins hold all). An admin whose permissions are "null = everything" does NOT get
 * this area by that alone. Uses permissionKeys() and initials() from App\Hr\Concerns\HasHrAccess.
 */
trait HasDigitalAccess
{
    public function dmCan(string $key): bool
    {
        if (! $this->isActive()) {
            return false;
        }
        if ($this->isSuperAdmin()) {
            return true;
        }

        return in_array($key, $this->permissionKeys(), true);
    }

    public function hasDigitalAccess(): bool
    {
        return $this->dmCan('digital.access');
    }

    public function dmRole(): ?string
    {
        if ($this->isSuperAdmin()) {
            return 'super_admin';
        }
        $mine = array_values(array_filter($this->permissionKeys(), fn ($k) => str_starts_with($k, 'digital.')));
        sort($mine);
        foreach (array_keys(config('digital.roles')) as $role) {
            $bundle = config("digital.roles.$role.permissions");
            sort($bundle);
            if ($mine === $bundle) {
                return $role;
            }
        }

        return $mine ? 'custom' : null;
    }

    public function dmRoleLabel(): string
    {
        return match ($role = $this->dmRole()) {
            'super_admin' => 'Super admin', 'custom' => 'Custom access', null => 'No Digital access',
            default => config("digital.roles.$role.label", $role),
        };
    }
}
