<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Plan;
use App\Models\Product;
use App\Models\Tool;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Large program files (DMG, EXE …) go up in pieces from the product and tool forms. */
class SoftwareChunkedUploadTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('private');
        config(['learning.chunk_mb' => 1]);
    }

    private function admin(?array $permissions = null): User
    {
        // An admin without a role counts as super admin: give restricted ones the ordinary role.
        return User::factory()->create(['is_admin' => true, 'permissions' => $permissions]
            + ($permissions === null ? [] : ['role' => \App\Support\Permissions::ROLE_ADMIN]));
    }

    /** Sends $content the way the browser does; returns the answer to "complete". */
    private function upload(string $routes, string $name, string $content): array
    {
        $start = $this->postJson(route($routes.'.init'), ['filename' => $name, 'size' => strlen($content)])->assertCreated()->json();

        foreach (str_split($content, $start['chunk_bytes']) as $index => $piece) {
            $this->post(route($routes.'.chunk', $start['token']), ['index' => $index, 'chunk' => UploadedFile::fake()->createWithContent('chunk.bin', $piece)], ['Accept' => 'application/json'])
                ->assertOk();
        }

        return $this->postJson(route($routes.'.complete', $start['token']))->assertOk()->json();
    }

    public function test_a_dmg_sent_in_pieces_arrives_whole_and_completing_twice_is_harmless(): void
    {
        $this->actingAs($this->admin());
        $content = random_bytes(2 * 1048576 + 321);

        $done = $this->upload('admin.software-files.chunked', 'NVivo 15.dmg', $content);

        $this->assertSame('software/'.$done['token'].'.dmg', $done['path']);
        $this->assertSame('NVivo 15.dmg', $done['filename']);
        $this->assertSame(hash('sha256', $content), hash('sha256', Storage::disk('private')->get($done['path'])));
        $this->postJson(route('admin.software-files.chunked.complete', $done['token']))->assertOk()->assertJson(['path' => $done['path']]);
    }

    public function test_removing_deletes_an_unsaved_file_but_never_one_a_product_uses(): void
    {
        $this->actingAs($this->admin());

        $unused = $this->upload('admin.software-files.chunked', 'a.exe', 'MZ unused');
        $this->deleteJson(route('admin.software-files.chunked.abort', $unused['token']))->assertNoContent();
        Storage::disk('private')->assertMissing($unused['path']);

        $used = $this->upload('admin.software-files.chunked', 'b.exe', 'MZ used');
        Product::factory()->create(['type' => 'software', 'software_file' => $used['path'], 'software_filename' => 'b.exe']);
        $this->deleteJson(route('admin.software-files.chunked.abort', $used['token']))->assertNoContent();
        Storage::disk('private')->assertExists($used['path']);
    }

    public function test_tool_files_go_to_the_tools_folder(): void
    {
        $this->actingAs($this->admin());

        $done = $this->upload('admin.tool-files.chunked', 'EndNote.exe', 'MZ tool');

        $this->assertSame('tools/'.$done['token'].'.exe', $done['path']);
        Storage::disk('private')->assertExists($done['path']);
    }

    public function test_other_file_types_and_files_over_the_limit_are_refused(): void
    {
        $this->actingAs($this->admin());
        config(['software.max_upload_mb' => 3]);

        $this->postJson(route('admin.software-files.chunked.init'), ['filename' => 'shell.php', 'size' => 10])->assertJsonValidationErrors('filename');
        $this->postJson(route('admin.software-files.chunked.init'), ['filename' => 'big.dmg', 'size' => 4 * 1048576])->assertJsonValidationErrors('size');
    }

    public function test_the_default_limit_takes_a_two_gigabyte_file(): void
    {
        $this->actingAs($this->admin())
            ->postJson(route('admin.software-files.chunked.init'), ['filename' => 'NVivo.dmg', 'size' => 2 * 1073741824])
            ->assertCreated();
    }

    public function test_only_people_who_manage_the_catalogue_may_upload(): void
    {
        $file = ['filename' => 'a.exe', 'size' => 10];

        $this->actingAs($this->admin([]))->postJson(route('admin.software-files.chunked.init'), $file)->assertForbidden();
        $this->actingAs($this->admin(['tools.manage']))->postJson(route('admin.software-files.chunked.init'), $file)->assertForbidden();
        $this->actingAs(User::factory()->create(['can_teach' => true]))->postJson(route('admin.software-files.chunked.init'), $file)->assertForbidden();
        // The teaching studio's uploader must not accept program files.
        $this->actingAs($this->admin())->postJson(route('studio.uploads.init'), $file + ['purpose' => 'software'])->assertJsonValidationErrors('purpose');
    }

    public function test_the_product_and_tool_forms_use_the_piece_by_piece_uploader(): void
    {
        $this->actingAs($this->admin());
        $product = Product::factory()->create(['type' => 'software', 'software_filename' => 'old.exe']);
        $tool = Tool::create(['name' => 'EndNote', 'slug' => 'endnote', 'price' => 1000, 'status' => 'draft']);

        foreach ([route('admin.products.create'), route('admin.products.edit', $product), route('admin.tools.create'), route('admin.tools.edit', $tool)] as $page) {
            $this->get($page)->assertOk()->assertSee('learnChunkUploader(', false)->assertSee('up to 3 GB')->assertDontSee('150MB');
        }
    }

    public function test_a_form_error_does_not_lose_the_uploaded_file(): void
    {
        $this->actingAs($this->admin());
        $done = $this->upload('admin.software-files.chunked', 'NVivo.dmg', 'koly');

        $this->withSession(['_old_input' => ['software_file_path' => $done['path'], 'software_filename' => 'NVivo.dmg']])
            ->get(route('admin.products.create'))->assertOk()->assertSee($done['token']);
    }

    public function test_a_buyer_can_resume_a_broken_download(): void
    {
        Storage::disk('private')->put('software/x.dmg', '0123456789');
        $product = Product::factory()->create(['status' => 'published', 'type' => 'software', 'software_file' => 'software/x.dmg', 'software_filename' => 'NVivo.dmg']);
        $plan = Plan::factory()->create(['product_id' => $product->id, 'status' => 'active', 'duration_days' => null]);
        $buyer = User::factory()->create();
        $order = Order::factory()->create(['user_id' => $buyer->id, 'product_id' => $product->id, 'plan_id' => $plan->id, 'status' => 'confirmed', 'software_access_expires_at' => now()->addMinutes(20)]);

        $this->actingAs($buyer)->get(route('user.orders.download-software', $order))
            ->assertOk()->assertDownload('NVivo.dmg')->assertHeader('Accept-Ranges', 'bytes')->assertHeader('Content-Length', 10);
        $this->actingAs($buyer)->get(route('user.orders.download-software', $order), ['Range' => 'bytes=4-'])
            ->assertStatus(206)->assertHeader('Content-Range', 'bytes 4-9/10');
    }
}
