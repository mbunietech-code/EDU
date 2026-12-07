<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\DocumentStore;
use App\Support\DocxFile;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DocumentGrammarTest extends TestCase
{
    use RefreshDatabase;

    private function staff(): User
    {
        return User::factory()->create(['is_admin' => true, 'role' => Permissions::ROLE_ADMIN, 'permissions' => ['documents.manage']]);
    }

    public function test_it_is_off_until_a_server_of_our_own_is_configured_and_sends_nothing_anywhere(): void
    {
        Storage::fake('private');
        Http::fake();
        config(['wordcraft.languagetool_url' => null]);
        $a = $this->staff();
        $doc = app(DocumentStore::class)->create($a, 'D', DocxFile::blank());

        $this->actingAs($a)->postJson(route('admin.documents.grammar', $doc), ['language' => 'en-US', 'blocks' => [['index' => 0, 'text' => 'Hello teh world']]])
            ->assertStatus(503)->assertJson(['error' => 'not_configured']);
        Http::assertNothingSent();
    }

    public function test_matches_are_mapped_back_to_the_paragraph_and_position(): void
    {
        Storage::fake('private');
        config(['wordcraft.languagetool_url' => 'http://lt.internal:8081']);
        // Paragraph 0 is 11 characters, so paragraph 2 starts at offset 12 + 5 + 1 = 18 in the joined text.
        Http::fake(['lt.internal:8081/v2/check' => Http::response(['matches' => [
            ['offset' => 18 + 6, 'length' => 3, 'message' => 'Did you mean "the"?', 'shortMessage' => 'Spelling', 'rule' => ['id' => 'MORFOLOGIK', 'category' => ['name' => 'Possible Typo']], 'replacements' => [['value' => 'the'], ['value' => 'ten']]],
            ['offset' => 11, 'length' => 4, 'message' => 'Crosses a paragraph break', 'rule' => ['id' => 'X', 'category' => ['name' => 'Other']], 'replacements' => []],
        ]])]);
        $a = $this->staff();
        $doc = app(DocumentStore::class)->create($a, 'D', DocxFile::blank());

        $res = $this->actingAs($a)->postJson(route('admin.documents.grammar', $doc), ['language' => 'en-US', 'blocks' => [
            ['index' => 0, 'text' => 'First block'],
            ['index' => 1, 'text' => 'Short'],
            ['index' => 3, 'text' => 'Hello teh world'],
        ]])->assertOk();

        $res->assertJsonCount(1, 'issues');
        $res->assertJsonPath('issues.0.block', 3)->assertJsonPath('issues.0.offset', 6)->assertJsonPath('issues.0.length', 3)
            ->assertJsonPath('issues.0.replacements.0', 'the')->assertJsonPath('issues.0.category', 'Possible Typo');

        Http::assertSent(fn ($r) => $r->url() === 'http://lt.internal:8081/v2/check' && str_contains($r['text'], "First block\nShort\nHello teh world") && $r['language'] === 'en-US');
    }

    public function test_access_and_input_rules(): void
    {
        Storage::fake('private');
        config(['wordcraft.languagetool_url' => 'http://lt.internal:8081', 'wordcraft.grammar_max_chars' => 50]);
        Http::fake(['*' => Http::response(['matches' => []])]);
        $owner = $this->staff();
        $stranger = $this->staff();
        $doc = app(DocumentStore::class)->create($owner, 'D', DocxFile::blank());
        $ok = ['language' => 'en-US', 'blocks' => [['index' => 0, 'text' => 'Fine.']]];

        $this->actingAs($stranger)->postJson(route('admin.documents.grammar', $doc), $ok)->assertForbidden();
        $this->actingAs($owner)->postJson(route('admin.documents.grammar', $doc), ['language' => 'http://evil', 'blocks' => $ok['blocks']])->assertStatus(422);
        $this->actingAs($owner)->postJson(route('admin.documents.grammar', $doc), ['language' => 'en-US', 'blocks' => [['index' => 0, 'text' => str_repeat('a', 80)]]])->assertStatus(422)->assertJson(['error' => 'too_long']);
        $this->actingAs($owner)->postJson(route('admin.documents.grammar', $doc), $ok)->assertOk()->assertJson(['issues' => []]);
    }

    public function test_a_down_grammar_server_gives_a_clear_error_not_a_crash(): void
    {
        Storage::fake('private');
        config(['wordcraft.languagetool_url' => 'http://lt.internal:8081']);
        Http::fake(['*' => Http::response('boom', 500)]);
        $a = $this->staff();
        $doc = app(DocumentStore::class)->create($a, 'D', DocxFile::blank());

        $this->actingAs($a)->postJson(route('admin.documents.grammar', $doc), ['language' => 'auto', 'blocks' => [['index' => 0, 'text' => 'Some text.']]])
            ->assertStatus(502)->assertJson(['error' => 'unavailable']);
    }
}
