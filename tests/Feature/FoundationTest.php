<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

class FoundationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_registration_logout_and_login(): void
    {
        $credentials = ['email' => 'tester@example.test', 'password' => 'only-a-test-123'];
        $this->post('/register', $credentials + ['name' => 'Tester', 'password_confirmation' => $credentials['password']])->assertRedirect('/trees');
        $this->assertAuthenticated();
        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
        $this->post('/login', ['password' => 'incorrect'] + $credentials)->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->post('/login', $credentials)->assertRedirect('/trees');
        $this->assertAuthenticated();
    }

    public function test_guest_cannot_open_private_trees(): void
    {
        $this->get('/trees')->assertRedirect('/login');
        $this->post('/trees', ['name' => 'Hidden'])->assertRedirect('/login');
    }

    public function test_only_owner_can_read_and_add_people(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $this->actingAs($owner)->post('/trees', ['name' => 'First', 'user_id' => $other->id]);
        $first = $owner->trees()->sole();
        $this->post('/trees', ['name' => 'Second']);
        $second = $owner->trees()->latest('id')->first();
        $this->assertCount(2, $owner->trees);
        $path = '/trees/'.$first->id;
        $this->post($path.'/people', ['name' => 'Alex', 'family_tree_id' => $second->id])->assertRedirect($path);
        $this->get($path)->assertInertia(fn (Page $page) => $page->where('tree.people.0.name', 'Alex'));
        $this->assertCount(0, $second->people);
        $this->actingAs($other)->get('/trees')->assertInertia(fn (Page $page) => $page->has('trees', 0));
        $this->get($path)->assertNotFound();
        $this->post($path.'/people', ['name' => 'Unauthorised'])->assertNotFound();
        $this->assertDatabaseCount('people', 1);
    }

    public function test_invalid_names_and_future_birth_years_are_rejected(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post('/trees', ['name' => ' '])->assertSessionHasErrors('name');
        $tree = $user->trees()->create(['name' => 'Family']);
        $this->post("/trees/{$tree->id}/people", ['name' => 'Test', 'birth_year' => now()->year + 1])->assertSessionHasErrors('birth_year');
        $this->assertDatabaseCount('people', 0);
    }
}
