<?php

namespace Tests\Feature;

use App\Models\FamilyTree;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

class BookTest extends TestCase
{
    use RefreshDatabase;

    private FamilyTree $tree;

    private string $url;

    private int $person;

    private array $draft;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $user = User::factory()->create();
        $this->actingAs($user);
        $this->tree = $user->trees()->create(['name' => 'Family']);
        $this->url = '/trees/'.$this->tree->id.'/book';
        $this->person = $this->tree->people()->create(['name' => 'Mira'])->id;
        $this->draft = ['title' => 'Our family', 'subtitle' => null, 'cover' => null, 'theme' => 'heritage', 'blocks' => []];
    }

    public function test_cross_account_access_is_denied(): void
    {
        $this->actingAs(User::factory()->create());
        $this->get($this->url)->assertNotFound();
        $this->post($this->url, $this->draft)->assertNotFound();
        $this->get($this->url.'/pdf')->assertNotFound();
        $this->post($this->url.'/biography/'.$this->person)->assertNotFound();
    }

    public function test_invalid_references_are_not_saved(): void
    {
        $other = auth()->user()->trees()->create(['name' => 'Other']);
        $person = $other->people()->create(['name' => 'Alex']);
        $memory = $other->memories()->create(['kind' => 'story', 'title' => 'Private', 'in_book' => true]);
        $file = $memory->files()->create(['path' => 'private.jpg', 'is_image' => true]);
        $hidden = $this->tree->memories()->create(['kind' => 'story', 'title' => 'Hidden', 'in_book' => false]);
        foreach ([['type' => 'diagram', 'id' => $person->id], ['type' => 'entry', 'id' => $memory->id], ['type' => 'entry', 'id' => $hidden->id], ['type' => 'chapter', 'text' => '']] as $block) {
            $this->post($this->url, ['blocks' => [$block]] + $this->draft)->assertSessionHasErrors('blocks');
        }
        $this->post($this->url, ['cover' => $file->id] + $this->draft)->assertSessionHasErrors('cover');
        $this->assertNull($this->tree->fresh()->book);
    }

    public function test_order_is_saved_and_withdrawing_an_entry_removes_its_cover(): void
    {
        $e = $this->tree->memories()->create(['kind' => 'story', 'title' => 'Included', 'in_book' => true]);
        $file = $e->files()->create(['path' => 'private.jpg', 'is_image' => true]);
        $this->post($this->url, ['cover' => $file->id, 'blocks' => [['type' => 'chapter', 'text' => 'Roots'], ['type' => 'entry', 'id' => $e->id]]] + $this->draft)->assertSessionHasNoErrors();
        $this->get($this->url)->assertInertia(fn (Page $p) => $p->where('draft.blocks.0.text', 'Roots')->where('draft.blocks.1.id', $e->id)->where('draft.cover', $file->id));
        $e->update(['in_book' => false]);
        $this->get($this->url)->assertInertia(fn (Page $p) => $p->has('draft.blocks', 1)->where('draft.cover', null)->has('entries', 0));
        $this->get($this->url.'/pdf')->assertOk();
    }

    public function test_server_pdf_and_preview(): void
    {
        $this->post($this->url, ['blocks' => [['type' => 'bio', 'id' => $this->person, 'text' => 'A life in music.'], ['type' => 'diagram', 'id' => $this->person]]] + $this->draft)->assertSessionHasNoErrors();
        $response = $this->get($this->url.'/pdf')->assertOk()->assertDownload('legacy-book.pdf')->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $response->getContent());
        $this->get($this->url.'/pdf?preview=1')->assertHeader('Content-Disposition', 'inline; filename="legacy-book.pdf"');
    }

    public function test_ai_draft_never_writes_a_book_or_profile(): void
    {
        config(['family.endpoint' => 'https://example.test/chat']);
        Http::fake(['*' => Http::response(['choices' => [['message' => ['content' => 'A suggested biography.']]]])]);
        $this->post($this->url.'/biography/'.$this->person)->assertSessionHas('biography.'.$this->tree->id.'.text', 'A suggested biography.');
        $this->assertNull($this->tree->fresh()->book);
        $this->assertNull($this->tree->people()->sole()->bio);
        Http::assertSentCount(1);
    }
}
