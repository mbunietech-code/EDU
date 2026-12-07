<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\ImageStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Every picture that enters the server is stored as a small WebP, and the profile page uses that. */
class ImageWebpTest extends TestCase
{
    use RefreshDatabase;

    public function test_any_picture_is_stored_as_a_small_webp(): void
    {
        Storage::fake('private');
        $big = UploadedFile::fake()->image('phone.jpg', 3000, 2000)->size(3000);

        $path = ImageStore::store($big, 'private', 'x', maxSide: 800);

        $this->assertStringEndsWith('.webp', $path);
        $bytes = Storage::disk('private')->get($path);
        $this->assertSame('RIFF', substr($bytes, 0, 4));
        $this->assertSame('WEBP', substr($bytes, 8, 4));
        [$w, $h] = getimagesizefromstring($bytes);
        $this->assertSame(800, max($w, $h));
        $this->assertLessThan(200 * 1024, strlen($bytes));
    }

    public function test_square_crop_and_non_pictures(): void
    {
        $webp = ImageStore::encode(UploadedFile::fake()->image('a.png', 900, 300), 400, 80, true);
        [$w, $h] = getimagesizefromstring($webp);
        $this->assertSame([300, 300], [$w, $h]);

        $this->expectException(ValidationException::class);
        ImageStore::encode(UploadedFile::fake()->createWithContent('x.jpg', 'this is not a picture'));
    }

    public function test_profile_saves_details_and_photo_as_webp_and_replaces_the_old_one(): void
    {
        Storage::fake('private');
        $user = User::factory()->create();

        $this->actingAs($user)->patch(route('user.profile.update'), [
            'name' => 'Asha M.', 'phone' => '+255700000000', 'institution' => 'UDSM', 'country' => 'Tanzania', 'bio' => 'MSc student',
            'photo' => UploadedFile::fake()->image('me.png', 1200, 900),
        ])->assertSessionHasNoErrors();

        $user->refresh();
        $first = $user->avatar_path;
        $this->assertStringEndsWith('.webp', $first);
        $this->assertSame('UDSM', $user->institution);
        Storage::disk('private')->assertExists($first);

        $this->actingAs($user)->get(route('public.media.avatar', $user))->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->actingAs(User::factory()->create())->get(route('public.media.avatar', $user))->assertNotFound();

        $this->actingAs($user)->patch(route('user.profile.update'), ['name' => 'Asha M.', 'photo' => UploadedFile::fake()->image('new.jpg', 600, 600)]);
        Storage::disk('private')->assertMissing($first);
        $this->assertNotSame($first, $user->refresh()->avatar_path);

        $this->actingAs($user)->patch(route('user.profile.update'), ['name' => 'Asha M.', 'remove_photo' => 1]);
        $this->assertNull($user->refresh()->avatar_path);
    }
}
