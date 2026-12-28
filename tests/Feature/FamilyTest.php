<?php

namespace Tests\Feature;

use App\Models\FamilyTree;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FamilyTest extends TestCase
{
    use RefreshDatabase;

    private FamilyTree $tree;

    private string $base;

    protected function setUp(): void
    {
        parent::setUp();
        config(['family.endpoint' => null]);
        $user = User::factory()->create();
        $this->actingAs($user);
        $this->tree = $user->trees()->create(['name' => 'Test']);
        $this->base = '/trees/'.$this->tree->id;
    }

    private function person(string $name): int
    {
        return $this->tree->people()->create(compact('name'))->id;
    }

    private function connect(int $source, int $target, string $kind = 'parent')
    {
        return $this->post($this->base.'/links', compact('source', 'target', 'kind'));
    }

    public function test_parent_direction_duplicates_and_loops(): void
    {
        $a = $this->person('A');
        $b = $this->person('B');
        $c = $this->person('C');
        $this->connect($a, $a)->assertSessionHasErrors('relationship');
        $this->connect($b, $a, 'child')->assertSessionHasNoErrors();
        $this->connect($a, $b)->assertSessionHasErrors('relationship');
        $this->connect($b, $c)->assertSessionHasNoErrors();
        $this->connect($c, $a)->assertSessionHasErrors('relationship');
        $this->connect($a, $c, 'spouse')->assertSessionHasErrors('relationship');
        $this->assertDatabaseCount('relationships', 2);
    }

    public function test_spouses_are_symmetric_and_unlink_preserves_members(): void
    {
        $a = $this->person('A');
        $b = $this->person('B');
        $this->connect($b, $a, 'spouse')->assertSessionHasNoErrors();
        $this->connect($a, $b, 'spouse')->assertSessionHasErrors('relationship');
        $this->connect($a, $b)->assertSessionHasErrors('relationship');
        $this->delete($this->base.'/links/'.$this->tree->links()->sole()->id)->assertRedirect($this->base);
        $this->assertDatabaseCount('relationships', 0);
        $this->assertDatabaseCount('people', 2);
    }

    public function test_members_cannot_cross_trees_or_accounts(): void
    {
        $a = $this->person('A');
        $b = $this->person('B');
        $other = User::factory()->create();
        $foreign = $other->trees()->create(['name' => 'Other'])->people()->create(['name' => 'X']);
        $this->connect($a, $foreign->id)->assertSessionHasErrors('relationship');
        $this->post($this->base.'/people/'.$foreign->id, ['name' => 'Change'])->assertNotFound();
        $this->connect($a, $b);
        $this->actingAs($other);
        $this->delete($this->base.'/links/'.$this->tree->links()->sole()->id)->assertNotFound();
        $this->post($this->base.'/preview', ['text' => 'A is child of B'])->assertNotFound();
        $this->assertDatabaseCount('relationships', 1);
    }

    public function test_private_portrait(): void
    {
        Storage::fake('local');
        $url = $this->base.'/people/'.$this->person('A');
        $photo = UploadedFile::fake()->createWithContent('image.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jR4kAAAAASUVORK5CYII='));
        $this->post($url, ['name' => 'A', 'bio' => 'Writer', 'photo' => $photo])->assertSessionHasNoErrors();
        $this->get($url.'/photo')->assertOk();
        $this->actingAs(User::factory()->create())->get($url.'/photo')->assertNotFound();
    }

    public function test_preview_and_confirmation_are_separate_and_token_is_single_use(): void
    {
        $this->person('Mira');
        $this->post($this->base.'/preview', ['text' => 'Mira is the mother of Arun'])->assertSessionHasNoErrors();
        $token = session('review.'.$this->tree->id.'.token');
        $this->post($this->base.'/confirm', ['token' => 'wrong'])->assertSessionHasErrors('review');
        $this->assertDatabaseCount('people', 1);
        $this->assertDatabaseCount('relationships', 0);
        $this->post($this->base.'/confirm', compact('token'))->assertSessionHasNoErrors();
        $this->post($this->base.'/confirm', compact('token'))->assertSessionHasErrors('review');
        $this->assertDatabaseCount('people', 2);
        $this->assertDatabaseCount('relationships', 1);
    }

    public function test_stale_and_ambiguous_suggestions_are_rejected(): void
    {
        $data = ['text' => 'A is husband of B'];
        $this->post($this->base.'/preview', $data);
        $token = session('review.'.$this->tree->id.'.token');
        $this->person('B');
        $this->post($this->base.'/confirm', compact('token'))->assertSessionHasErrors('review');
        $this->assertDatabaseCount('people', 1);
        $this->person('B');
        $this->post($this->base.'/preview', $data)->assertSessionHasErrors('text');
    }

    public function test_cancel_invalidates_preview(): void
    {
        $this->post($this->base.'/preview', ['text' => 'Mira is mother of Arun']);
        $token = session('review.'.$this->tree->id.'.token');
        $this->assertNotEmpty($token);
        $this->delete($this->base.'/preview', compact('token'))->assertRedirect($this->base);
        $this->post($this->base.'/confirm', compact('token'))->assertSessionHasErrors('review');
        $this->assertDatabaseCount('people', 0);
    }

    public function test_provider_only_proposes_changes(): void
    {
        config(['family.endpoint' => 'https://example.test/chat']);
        Http::fake(['*' => Http::response(['choices' => [['message' => ['content' => '{"source":"Mira","target":"Arun","kind":"spouse"}']]]])]);
        $this->post($this->base.'/preview', ['text' => 'Mira married Arun'])->assertSessionHasNoErrors();
        $this->assertSame('spouse', session('review.'.$this->tree->id.'.kind'));
        $this->assertDatabaseCount('people', 0);
    }
}
