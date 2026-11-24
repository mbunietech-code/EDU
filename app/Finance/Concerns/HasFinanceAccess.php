<?php

namespace App\Finance\Concerns;

/**
 * Finance rights for a main-site user: explicit finance.* keys in users.permissions, only for admins
 * (super admins hold all). Uses permissionKeys() and initials() from App\Hr\Concerns\HasHrAccess.
 */
trait HasFinanceAccess
{
    public function financeCan(string $key): bool
    {
        if (! $this->isActive()) {
            return false;
        }
        if ($this->isSuperAdmin()) {
            return true;
        }
        if (! $this->is_admin) {
            return false;
        }

        return in_array($key, $this->permissionKeys(), true);
    }

    public function hasFinanceAccess(): bool
    {
        return $this->financeCan('finance.access');
    }

    /** The finance role whose bundle matches this user's keys, if any. */
    public function financeRole(): ?string
    {
        if ($this->isSuperAdmin()) {
            return 'super_admin';
        }
        $finance = array_values(array_filter($this->permissionKeys(), fn ($k) => str_starts_with($k, 'finance.')));
        sort($finance);
        foreach (config('finance.roles') as $role => $def) {
            $bundle = $def['permissions'];
            sort($bundle);
            if ($finance === $bundle) {
                return $role;
            }
        }

        return $finance ? 'custom' : null;
    }

    public function financeRoleLabel(): string
    {
        return match ($role = $this->financeRole()) {
            'super_admin' => 'Super admin',
            'custom' => 'Custom finance access',
            null => 'No finance access',
            default => config("finance.roles.$role.label", $role),
        };
    }
}
