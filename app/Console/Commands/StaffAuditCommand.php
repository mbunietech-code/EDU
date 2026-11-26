<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * READ-ONLY. Compares the admin/staff accounts in `users` with the staff records in `finance_staff`
 * (HR and Finance staff) and writes a report: who is an admin without a staff record, which staff
 * records look like the same person as an account, and possible duplicate accounts. Nothing is changed.
 * The report holds real names, so it is written under storage/app/private (never committed).
 */
class StaffAuditCommand extends Command
{
    protected $signature = 'staff:audit {--file= : report file name}';

    protected $description = 'Report how staff records and admin accounts line up (changes nothing)';

    public function handle(): int
    {
        $users = DB::table('users')->orderBy('id')->get(['id', 'name', 'email', 'role', 'is_admin', 'is_guest', 'status', 'job_title']);
        $hasLink = Schema::hasColumn('finance_staff', 'user_id');
        $staff = DB::table('finance_staff')->whereNull('deleted_at')->orderBy('id')
            ->get(array_merge(['id', 'first_name', 'last_name', 'email', 'phone', 'status'], $hasLink ? ['user_id'] : []));

        $admins = $users->filter(fn ($u) => (int) $u->is_admin === 1 && (int) $u->is_guest === 0)->values();
        $byEmail = $users->groupBy(fn ($u) => $this->email($u->email));
        $staffName = fn ($s) => trim($s->first_name.' '.$s->last_name);

        $linked = [];
        foreach ($staff as $s) {
            if ($hasLink && $s->user_id) {
                $linked[(int) $s->user_id][] = $s;
            }
        }

        $out = ['# Staff and admin audit', '', 'Read-only. Generated '.now()->format('Y-m-d H:i').'.', ''];

        // 1. Summary
        $customers = $users->count() - $admins->count();
        $out[] = '## Summary';
        $out[] = '- Accounts in `users`: '.$users->count().' ('.$admins->count().' admins, '.$customers.' customers/guests)';
        $out[] = '- Staff records in `finance_staff` (HR/Finance): '.$staff->count().($hasLink ? '' : ' (no `user_id` link column yet in this database)');
        $adminsWithout = $admins->filter(fn ($a) => empty($linked[(int) $a->id]));
        $out[] = '- Admins with NO staff record: '.$adminsWithout->count();
        $unlinked = $staff->filter(fn ($s) => ! ($hasLink && $s->user_id));
        $out[] = '- Staff records with NO login account linked: '.$unlinked->count();
        $out[] = '';

        // 2. Admins without a staff record, and whether a staff record looks like them
        $out[] = '## Admins without a staff record';
        $out[] = '| Account | Name | Email | Role | Looks like staff record |';
        $out[] = '|---|---|---|---|---|';
        foreach ($adminsWithout as $a) {
            $match = $this->matchStaff($a, $staff);
            $out[] = "| #{$a->id} | {$a->name} | {$a->email} | {$a->role} | ".($match ? "#{$match['s']->id} {$staffName($match['s'])} ({$match['why']})" : 'none')." |";
        }
        if ($adminsWithout->isEmpty()) {
            $out[] = '| (none) | | | | |';
        }
        $out[] = '';

        // 3. Staff records without an account, with a likely account
        $out[] = '## Staff records without a login account';
        $out[] = '| Staff | Name | Email | Phone | Likely account |';
        $out[] = '|---|---|---|---|---|';
        foreach ($unlinked as $s) {
            $likely = $users->first(fn ($u) => $this->email($u->email) !== '' && $this->email($u->email) === $this->email($s->email));
            $why = $likely ? 'same email' : null;
            if (! $likely) {
                $likely = $users->first(fn ($u) => $this->norm($u->name) !== '' && $this->norm($u->name) === $this->norm($staffName($s)));
                $why = $likely ? 'same name' : null;
            }
            $out[] = "| #{$s->id} | {$staffName($s)} | {$s->email} | {$s->phone} | ".($likely ? "#{$likely->id} {$likely->name} ({$why}, ".($likely->is_admin ? 'admin' : 'customer').')' : 'none')." |";
        }
        if ($unlinked->isEmpty()) {
            $out[] = '| (none) | | | | |';
        }
        $out[] = '';

        // 4. Linked pairs whose emails differ
        if ($hasLink) {
            $out[] = '## Linked pairs whose emails differ';
            $rows = [];
            foreach ($staff as $s) {
                $u = $s->user_id ? $users->firstWhere('id', (int) $s->user_id) : null;
                if ($u && $this->email($u->email) !== $this->email($s->email)) {
                    $rows[] = "| #{$s->id} {$staffName($s)} | {$s->email} | #{$u->id} | {$u->email} |";
                }
            }
            $out = array_merge($out, ['| Staff | Staff email | Account | Account email |', '|---|---|---|---|'], $rows ?: ['| (none) | | | |'], ['']);
        }

        // 5. Possible duplicate accounts (same name, or same name-part of the email)
        $out[] = '## Possible duplicate accounts';
        $out[] = '| Accounts | Why |';
        $out[] = '|---|---|';
        $dups = 0;
        foreach ($users->filter(fn ($u) => $this->norm($u->name) !== '')->groupBy(fn ($u) => $this->norm($u->name)) as $group) {
            if ($group->count() > 1) {
                $dups++;
                $out[] = '| '.$group->map(fn ($u) => "#{$u->id} {$u->email}".($u->is_admin ? ' (admin)' : ''))->implode(' · ').' | same name |';
            }
        }
        foreach ($users->filter(fn ($u) => $u->email)->groupBy(fn ($u) => $this->emailLocal($u->email)) as $local => $group) {
            if ($local !== '' && strlen($local) >= 5 && $group->count() > 1 && $group->pluck('email')->map(fn ($e) => $this->email($e))->unique()->count() > 1) {
                $dups++;
                $out[] = '| '.$group->map(fn ($u) => "#{$u->id} {$u->email}".($u->is_admin ? ' (admin)' : ''))->implode(' · ').' | same name before the @ |';
            }
        }
        if ($dups === 0) {
            $out[] = '| (none) | |';
        }
        $out[] = '';

        // 6. A second account for an admin
        $out[] = '## Admins who also have a customer account';
        $both = [];
        foreach ($admins as $a) {
            $others = $users->filter(fn ($u) => (int) $u->id !== (int) $a->id && (int) $u->is_admin === 0
                && ($this->norm($u->name) === $this->norm($a->name) || $this->emailLocal($u->email) === $this->emailLocal($a->email)));
            foreach ($others as $o) {
                $both[] = "- admin #{$a->id} {$a->name} ({$a->email})  <->  customer #{$o->id} {$o->name} ({$o->email})";
            }
        }
        $out = array_merge($out, $both ?: ['- (none found)'], ['']);

        $dir = storage_path('app/private');
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $file = $dir.'/'.($this->option('file') ?: 'staff-audit-'.now()->format('Ymd-His').'.md');
        file_put_contents($file, implode("\n", $out)."\n");

        $this->info('Admins: '.$admins->count().' | without a staff record: '.$adminsWithout->count().' | staff records without an account: '.$unlinked->count().' | possible duplicate groups: '.$dups.' | admin+customer pairs: '.count($both));
        $this->info('Report: '.$file);

        return self::SUCCESS;
    }

    private function email(?string $e): string
    {
        return strtolower(trim((string) $e));
    }

    private function emailLocal(?string $e): string
    {
        return preg_replace('~[^a-z0-9]~', '', strtolower(explode('@', (string) $e)[0])) ?? '';
    }

    private function norm(?string $s): string
    {
        return preg_replace('~[^a-z0-9]~', '', strtolower((string) $s)) ?? '';
    }

    /** @return array{s:object,why:string}|null */
    private function matchStaff(object $user, $staff): ?array
    {
        foreach ($staff as $s) {
            if ($this->email($s->email) !== '' && $this->email($s->email) === $this->email($user->email)) {
                return ['s' => $s, 'why' => 'same email'];
            }
        }
        foreach ($staff as $s) {
            if ($this->norm($s->first_name.$s->last_name) === $this->norm($user->name) && $this->norm($user->name) !== '') {
                return ['s' => $s, 'why' => 'same name'];
            }
        }

        return null;
    }
}
