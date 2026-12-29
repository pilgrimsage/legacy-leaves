<?php

namespace Tests\Feature;

use App\Models\FamilyTree;
use App\Models\Relationship;
use App\Models\User;
use App\Services\TreeFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Page;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class TransferTest extends TestCase
{
    use RefreshDatabase;

    private FamilyTree $family;

    private User $owner;

    private string $base;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->owner = User::factory()->create();
        $this->actingAs($this->owner);
        $this->family = $this->owner->trees()->create(['name' => 'Test']);
        $this->base = '/trees/'.$this->family->id;
    }

    private function preview(string $data)
    {
        return $this->post($this->base.'/tools/preview', ['file' => UploadedFile::fake()->createWithContent('people.csv', $data)]);
    }

    private function apply(array $choices)
    {
        return $this->post($this->base.'/tools/apply', ['token' => session('transfer.'.$this->family->id.'.token'), 'choices' => $choices]);
    }

    public function test_duplicate_source_names_require_an_explicit_choice(): void
    {
        $this->preview("id,name,birth_year,parent_ids\n1,Mira,1970,\n2,MIRA,,\n3,Dev,2000,2");
        $this->apply(['new', 'row:0', 'new'])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('people', 2);
        $this->assertSame($this->family->people()->where('name', 'Mira')->first()->id, $this->family->links()->sole()->source);
    }

    public function test_csv_gedcom_round_trip_and_undo(): void
    {
        $this->preview(file_get_contents(public_path('family-template.csv')))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('people', 0);
        $this->apply(['new', 'new', 'new'])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('people', 3);
        $this->assertDatabaseCount('relationships', 3);
        $response = $this->get($this->base.'/tools/export')->assertOk();
        $parsed = TreeFile::read(UploadedFile::fake()->createWithContent('people.ged', $response->getContent()));
        $this->assertCount(3, $parsed['people']);
        $this->assertSame(1950, $parsed['people'][0]['birth_year']);
        $this->assertCount(3, $parsed['links']);
        $this->post($this->base.'/tools/undo/'.DB::table('tree_changes')->value('id'))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('people', 0);
        $this->assertDatabaseCount('relationships', 0);
    }

    public function test_excel_preview_and_stale_undo(): void
    {
        $book = new Spreadsheet;
        $book->getActiveSheet()->fromArray([['name', 'birth_year'], ['Anne', 1977]]);
        ob_start();
        (new Xlsx($book))->save('php://output');
        $bytes = ob_get_clean();
        $this->post($this->base.'/tools/preview', ['file' => UploadedFile::fake()->createWithContent('family.xlsx', $bytes)])->assertSessionHasNoErrors();
        $this->apply(['new'])->assertSessionHasNoErrors();
        $member = $this->family->people()->sole();
        $this->assertSame('Anne', $member->name);
        $member->update(['name' => 'Edited']);
        $this->post($this->base.'/tools/undo/'.DB::table('tree_changes')->value('id'))->assertSessionHasErrors('transfer');
        $this->assertDatabaseHas('people', ['name' => 'Edited']);
    }

    public function test_merge_reuses_only_confirmed_matches_and_preserves_source(): void
    {
        $existing = $this->family->people()->create(['name' => 'Mira', 'birth_year' => 1970]);
        $other = $this->owner->trees()->create(['name' => 'Other']);
        $a = $other->people()->create(['name' => 'MIRA']);
        $b = $other->people()->create(['name' => 'Dev']);
        Relationship::connect($other, $a->id, $b->id, 'parent');
        $this->post($this->base.'/tools/preview', ['source' => $other->id])->assertSessionHasNoErrors();
        $this->apply([(string) $b->id, 'new'])->assertSessionHasErrors('transfer');
        $this->apply([(string) $existing->id, 'new'])->assertSessionHasNoErrors();
        $this->assertSame($existing->id, $this->family->links()->sole()->source);
        $this->assertSame(1970, $existing->fresh()->birth_year);
        $this->assertSame(2, $other->people()->count());
        $this->assertSame(2, $this->family->people()->count());
    }

    public function test_cycles_limits_missing_ids_and_stale_previews(): void
    {
        $this->preview("id,name,parent_ids\n1,A,4")->assertSessionHasErrors('transfer');
        $this->preview("id,name,parent_ids\n1,A,2\n2,B,1");
        $this->apply(['new', 'new'])->assertSessionHasErrors('relationship');
        $this->assertDatabaseCount('people', 0);
        $this->preview("name\nA\nB");
        config(['plans.starter.people' => 1]);
        $this->apply(['new', 'new'])->assertSessionHasErrors('quota');
        $this->family->people()->create(['name' => 'Changed']);
        $this->apply(['new', 'new'])->assertSessionHasErrors('transfer');
        $this->assertDatabaseCount('people', 1);
    }

    public function test_sharing_exposes_only_chosen_members_and_is_revocable(): void
    {
        $reader = User::factory()->create();
        $a = $this->family->people()->create(['name' => 'Visible', 'birth_year' => 1972]);
        $a->bio = 'Personal';
        $a->photo = 'portraits/private.jpg';
        $a->save();
        $b = $this->family->people()->create(['name' => 'Secret']);
        Relationship::connect($this->family, $a->id, $b->id, 'parent');
        $this->post($this->base.'/invite', ['people' => [$a->id], 'years' => false, 'email' => $reader->email, 'days' => 3])->assertSessionHasNoErrors();
        $id = DB::table('tree_invitations')->value('id');
        $url = '/shared/'.$id;
        $this->actingAs(User::factory()->create())->post($url)->assertNotFound();
        $this->actingAs($reader)->get($url)->assertNotFound();
        $this->post($url)->assertRedirect($url);
        $this->get($url)->assertInertia(fn (Page $p) => $p->has('tree.people', 1)->where('tree.people.0.name', 'Visible')->missing('tree.people.0.photo')->missing('tree.people.0.bio')->missing('tree.people.0.birth_year')->has('tree.links', 0));
        $this->get($this->base.'/tools/export')->assertNotFound();
        $this->post($this->base.'/people', ['name' => 'Change'])->assertNotFound();
        $this->actingAs($this->owner)->delete($this->base.'/invite/'.$id)->assertRedirect();
        $this->actingAs($reader)->get($url)->assertNotFound();
    }

    public function test_expiry_and_foreign_tree_protection(): void
    {
        $viewer = User::factory()->create();
        $foreign = $viewer->trees()->create(['name' => 'Other']);
        $this->post($this->base.'/tools/preview', ['source' => $foreign->id])->assertNotFound();
        $invite = ['years' => true, 'email' => $viewer->email, 'days' => 1];
        $this->post($this->base.'/invite', $invite + ['people' => [$foreign->people()->create(['name' => 'X'])->id]])->assertNotFound();
        $this->post($this->base.'/invite', $invite + ['people' => [$this->family->people()->create(['name' => 'A'])->id]])->assertSessionHasNoErrors();
        $url = '/shared/'.DB::table('tree_invitations')->value('id');
        $this->actingAs($viewer)->post($url)->assertRedirect();
        $this->travel(2)->days();
        $this->get($url)->assertNotFound();
    }
}
