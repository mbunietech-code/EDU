<?php

namespace Tests\Feature;

use App\Models\Spotlight;
use App\Models\Testimonial;
use App\Models\User;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Home-page people: a customer's testimonial shows only after an admin approves it,
 * its photo is private until then, and the admin-chosen Best-of picks appear.
 */
class TestimonialsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(Testimonial::DISK);
    }

    private function admin(array $permissions): User
    {
        return User::factory()->create(['is_admin' => true, 'role' => Permissions::ROLE_ADMIN, 'permissions' => $permissions]);
    }

    private function submit(User $customer, array $extra = [])
    {
        return $this->actingAs($customer)->post(route('user.testimonial.store'), $extra + [
            'body' => 'MbunieEduHub helped me finish my proposal on time and I feel confident now.',
            'rating' => 5,
            'role_label' => 'MSc student',
            'photo' => UploadedFile::fake()->image('me.jpg', 600, 400),
        ]);
    }

    public function test_testimonial_is_hidden_until_an_admin_approves_it(): void
    {
        $customer = User::factory()->create();
        $this->submit($customer)->assertRedirect(route('user.testimonial.show'));

        $t = Testimonial::firstOrFail();
        $this->assertSame('pending', $t->status);
        $this->assertNotNull($t->photo_path);

        $this->get(route('public.home'))->assertOk()->assertDontSee('finish my proposal on time');
        auth()->logout();
        $this->get(route('public.media.testimonial', $t))->assertNotFound();
        $this->actingAs($customer)->get(route('public.media.testimonial', $t))->assertOk();

        $admin = $this->admin(['testimonials.manage']);
        $this->actingAs($admin)->post(route('admin.testimonials.approve', $t))->assertRedirect();

        auth()->logout();
        $this->get(route('public.home'))->assertOk()->assertSee('finish my proposal on time')->assertSee('MSc student');
        $this->get(route('public.media.testimonial', $t))->assertOk();
    }

    public function test_editing_sends_an_approved_testimonial_back_for_review(): void
    {
        $customer = User::factory()->create();
        $this->submit($customer);
        Testimonial::first()->forceFill(['status' => 'approved', 'is_featured' => true, 'approved_at' => now()])->save();

        $this->submit($customer, ['body' => 'Updated words that are definitely long enough to pass.'])->assertRedirect();

        $t = Testimonial::first();
        $this->assertSame('pending', $t->status);
        $this->assertFalse($t->is_featured);
        $this->assertSame(1, Testimonial::count());
    }

    public function test_rules_and_access(): void
    {
        $customer = User::factory()->create();
        $this->submit($customer, ['body' => 'too short'])->assertSessionHasErrors('body');
        $this->submit($customer, ['photo' => UploadedFile::fake()->create('evil.php', 10, 'application/x-php')])->assertSessionHasErrors('photo');

        $t = Testimonial::create(['user_id' => $customer->id, 'body' => str_repeat('x', 30), 'rating' => 4]);
        $this->actingAs($customer)->post(route('admin.testimonials.approve', $t))->assertForbidden();
        $this->actingAs($this->admin(['settings.manage']))->get(route('admin.testimonials.index'))->assertForbidden();
        $this->actingAs($this->admin(['testimonials.manage']))->get(route('admin.testimonials.index'))->assertOk();
    }

    public function test_best_of_picks_appear_on_the_home_page(): void
    {
        $admin = $this->admin(['testimonials.manage']);
        $this->actingAs($admin)->post(route('admin.testimonials.spotlights.store'), [
            'display_name' => 'Amina J.', 'kind' => 'month', 'month' => now()->format('Y-m'),
            'title' => 'Best Researcher', 'motivation' => 'Three chapters in one month.',
        ])->assertRedirect();

        $s = Spotlight::firstOrFail();
        auth()->logout();
        $this->get(route('public.home'))->assertOk()->assertSee('Amina J.')->assertSee('Best Researcher')->assertSee('Three chapters in one month.');

        $s->forceFill(['is_published' => false])->save();
        $this->get(route('public.home'))->assertDontSee('Amina J.');
    }
}
