<?php

namespace Tests\Feature;

use App\Models\FamilyTree;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

class HistoryTest extends TestCase
{
    use RefreshDatabase;

    private FamilyTree $tree;

    private string $base;

    private int $person;

    private array $birth;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $user = User::factory()->create();
        $this->actingAs($user);
        $this->tree = $user->trees()->create(['name' => 'Family']);
        $this->base = '/trees/'.$this->tree->id;
        $this->person = $this->tree->people()->create(['name' => 'Mira'])->id;
        $this->birth = ['kind' => 'birth', 'person_id' => $this->person, 'occurred' => '1950', 'title' => 'Mira born', 'in_book' => false];
    }

    public function test_birth_year_sync_and_chronology(): void
    {
        $url = $this->base.'/history';
        foreach (['1900-02-29', '0000', '9999', '1950-13-10'] as $date) {
            $this->post($url, ['occurred' => $date] + $this->birth)->assertSessionHasErrors('occurred');
        }
        $this->post($url, $this->birth)->assertSessionHasNoErrors();
        $this->assertSame(1950, $this->tree->people()->sole()->birth_year);
        $this->post($url, $this->birth)->assertSessionHasErrors('kind');
        $this->post($url, ['kind' => 'death', 'occurred' => '1949'] + $this->birth)->assertSessionHasErrors('occurred');
        $id = $this->tree->memories()->sole()->id;
        $this->post("$url/$id", ['occurred' => '1948-02-29'] + $this->birth)->assertSessionHasNoErrors();
        $this->assertSame(1948, $this->tree->people()->sole()->birth_year);
        $this->post($this->base.'/people/'.$this->person, ['name' => 'Mira', 'birth_year' => 1953])->assertSessionHasErrors('birth_year');
        $this->post($url, ['kind' => 'death', 'occurred' => '2000'] + $this->birth)->assertSessionHasNoErrors();
    }

    public function test_marriage_is_on_both_profiles_and_timeline_orders_undated_last(): void
    {
        $url = $this->base.'/history';
        $partner = $this->tree->people()->create(['name' => 'Sam'])->id;
        $this->post($url, ['kind' => 'story', 'title' => 'A story', 'body' => 'A memory', 'in_book' => false])->assertSessionHasNoErrors();
        $this->post($url, ['kind' => 'marriage', 'partner_id' => $this->person] + $this->birth)->assertSessionHasErrors('partner_id');
        $this->post($url, ['kind' => 'marriage', 'partner_id' => $partner, 'occurred' => '1972', 'title' => 'Wedding', 'in_book' => true] + $this->birth)->assertSessionHasNoErrors();
        $this->post($url, $this->birth);
        $this->get($url)->assertInertia(fn (Page $p) => $p->has('entries', 3)->where('entries.0.kind', 'birth')->where('entries.1.in_book', true)->where('entries.2.kind', 'story'));
        foreach ([$this->person, $partner] as $person) {
            $this->get($this->base.'/people/'.$person)->assertInertia(fn (Page $p) => $p->where('personId', $person)->where('entries', fn ($entries) => collect($entries)->contains('title', 'Wedding')));
        }
        $this->assertDatabaseCount('relationships', 0);
    }

    public function test_profile_and_entry_boundaries(): void
    {
        $url = $this->base.'/history';
        $foreign = auth()->user()->trees()->create(['name' => 'Other']);
        $id = $foreign->people()->create(['name' => 'Mira'])->id;
        $this->post($url, ['person_id' => $id] + $this->birth)->assertNotFound();
        $this->post($url, ['kind' => 'marriage', 'partner_id' => $id] + $this->birth)->assertNotFound();
        $this->get($this->base.'/people/'.$id)->assertNotFound();
        $this->post($url, $this->birth);
        $entry = $this->tree->memories()->sole()->id;
        $this->actingAs(User::factory()->create());
        $this->get($url)->assertNotFound();
        $this->post("$url/$entry", $this->birth)->assertNotFound();
        $this->delete("$url/$entry")->assertNotFound();
        $this->assertDatabaseCount('memories', 1);
    }

    public function test_attachments_are_private_and_removed_with_entry(): void
    {
        Storage::fake('local');
        $url = $this->base.'/history';
        $this->post($url, ['uploads' => [UploadedFile::fake()->createWithContent('test.html', '<html>')]] + $this->birth)->assertSessionHasErrors('uploads.0');
        $this->post($url, ['uploads' => [UploadedFile::fake()->createWithContent('test.pdf', "%PDF-1.4\n%%EOF"), UploadedFile::fake()->createWithContent('photo.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jR4kAAAAASUVORK5CYII='))]] + $this->birth)->assertSessionHasNoErrors();
        $entry = $this->tree->memories()->sole();
        [$pdf,$image] = $entry->files()->orderBy('id')->get()->all();
        $path = "$url/$entry->id/files/$pdf->id";
        $owner = auth()->user();
        $this->get($path)->assertDownload("document-$pdf->id.pdf");
        $this->get("$url/$entry->id/files/$image->id")->assertOk();
        $this->actingAs(User::factory()->create())->get($path)->assertNotFound();
        $this->actingAs($owner)->delete("$url/$entry->id/$pdf->id")->assertRedirect();
        Storage::disk('local')->assertMissing($pdf->path);
        Storage::disk('local')->assertExists($image->path);
        $this->delete("$url/$entry->id")->assertRedirect();
        Storage::disk('local')->assertMissing($image->path);
        $this->assertDatabaseCount('keepsakes',0);
    }
}
