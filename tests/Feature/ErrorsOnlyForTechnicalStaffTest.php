<?php

namespace Tests\Feature;

use App\Models\ErrorLog;
use App\Models\User;
use App\Notifications\Admin\ErrorOccurred;
use App\Support\AdminNotifications;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ErrorsOnlyForTechnicalStaffTest extends TestCase
{
    use RefreshDatabase;

    private function staff(string $role, ?string $title = null, ?array $perms = null): User
    {
        return User::factory()->create(['is_admin' => true, 'role' => $role, 'job_title' => $title, 'permissions' => $perms]);
    }

    public function test_only_technical_staff_can_open_the_error_logs(): void
    {
        $log = ErrorLog::create(['fingerprint' => 'f', 'exception' => 'Error', 'message' => 'x', 'occurrences' => 1, 'first_seen_at' => now(), 'last_seen_at' => now()]);

        $this->actingAs($this->staff(Permissions::ROLE_SUPER_ADMIN, 'Finance Director'))->get(route('admin.error-logs.index'))->assertForbidden();
        $this->actingAs($this->staff(Permissions::ROLE_SUPER_ADMIN))->get(route('admin.error-logs.show', $log))->assertForbidden();
        $this->actingAs($this->staff(Permissions::ROLE_ADMIN, 'Support', ['orders.view']))->get(route('admin.error-logs.index'))->assertForbidden();

        $this->actingAs($this->staff(Permissions::ROLE_SUPER_ADMIN, 'CTO'))->get(route('admin.error-logs.index'))->assertOk();
        $this->actingAs($this->staff(Permissions::ROLE_ADMIN, 'IT Officer', []))->get(route('admin.error-logs.show', $log))->assertOk();
        $this->actingAs($this->staff(Permissions::ROLE_ADMIN, null, ['error_logs.view']))->get(route('admin.error-logs.index'))->assertOk();
    }

    public function test_error_alerts_go_to_technical_staff_not_to_every_admin(): void
    {
        $cto = $this->staff(Permissions::ROLE_SUPER_ADMIN, 'Chief Technology Officer');
        $dev = $this->staff(Permissions::ROLE_ADMIN, 'Software Developer', []);
        $boss = $this->staff(Permissions::ROLE_SUPER_ADMIN, 'Managing Director');
        $clerk = $this->staff(Permissions::ROLE_ADMIN, 'Clerk', ['orders.view']);

        $ids = AdminNotifications::recipientsFor(ErrorOccurred::class)->pluck('id')->all();

        $this->assertEqualsCanonicalizing([$cto->id, $dev->id], $ids);
        $this->assertContains(ErrorOccurred::class, AdminNotifications::hiddenFor($boss));
        $this->assertNotContains(ErrorOccurred::class, AdminNotifications::hiddenFor($cto));
    }

    public function test_an_email_in_the_technical_list_counts_and_other_permissions_are_untouched(): void
    {
        config(['permissions.technical_staff_emails' => 'tech@example.test, other@example.test']);
        $tech = $this->staff(Permissions::ROLE_ADMIN, null, []);
        $tech->forceFill(['email' => 'tech@example.test'])->save();
        $this->assertTrue($tech->fresh()->hasPermission('error_logs.view'));

        $boss = $this->staff(Permissions::ROLE_SUPER_ADMIN, 'Director');
        $this->assertFalse($boss->hasPermission('error_logs.manage'));
        $this->assertTrue($boss->hasPermission('orders.view'));
    }
}
