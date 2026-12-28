<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Archive;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

class AdministrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_verification_and_password_reset(): void
    {
        Notification::fake();
        $email = 'tester@example.test';
        $password = 'first-password';
        $this->post('/register', compact('email', 'password') + ['password_confirmation' => $password, 'name' => 'Tester', 'is_admin' => true])->assertRedirect('/trees');
        $user = User::sole();
        $this->assertFalse($user->is_admin);
        $this->get('/trees')->assertRedirect('/verify-email');
        $this->get('/verify-email/'.$user->id.'/'.sha1($email))->assertForbidden();
        $notification = Notification::sent($user, VerifyEmail::class)->sole();
        $this->get($notification->toMail($user)->actionUrl)->assertRedirect('/trees');
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $this->post('/logout');
        $this->post('/forgot-password', compact('email'))->assertSessionHas('notice');
        $token = Notification::sent($user, ResetPassword::class)->sole()->token;
        $data = compact('email', 'token') + ['password' => 'another-password', 'password_confirmation' => 'another-password'];
        $this->post('/reset-password', $data)->assertRedirect('/login');
        $this->assertTrue(Hash::check('another-password', $user->fresh()->password));
        $this->post('/reset-password', $data)->assertSessionHasErrors('email');
    }

    public function test_admin_management_does_not_grant_private_tree_access(): void
    {
        $owner = User::factory()->create();
        $tree = $owner->trees()->create(['name' => 'Private']);
        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($owner)->get('/admin')->assertForbidden();
        $this->actingAs($admin)->get('/admin')->assertInertia(fn (Page $p) => $p->has('users.data', 2)->missing('users.data.0.password'));
        $this->get('/trees/'.$tree->id)->assertNotFound();
        $change = ['plan' => 'family', 'suspended' => true];
        $this->post('/admin/users/'.$admin->id, $change)->assertForbidden();
        $this->post('/admin/users/'.$owner->id, $change)->assertSessionHasNoErrors();
        $this->assertSame('family', $owner->fresh()->plan);
        $this->assertDatabaseHas('audit_events', ['actor' => $admin->id, 'action' => 'Account.suspended', 'subject' => $owner->id]);
        $this->actingAs($owner->fresh())->get('/trees')->assertRedirect('/login');
        $this->assertGuest();
        $this->post('/login', ['email' => $owner->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->actingAs($admin)->post('/admin/users/'.$owner->id, ['plan' => 'starter', 'suspended' => false])->assertSessionHasNoErrors();
        $this->assertFalse($owner->fresh()->suspended);
    }

    public function test_limits_cover_direct_and_assisted_creation_and_uploads(): void
    {
        Storage::fake('local');
        config(['plans.starter' => ['trees' => 1, 'people' => 1, 'storage_mb' => 0], 'family.endpoint' => null]);
        $user = User::factory()->create();
        $this->actingAs($user)->post('/trees', ['name' => 'First'])->assertSessionHasNoErrors();
        $this->post('/trees', ['name' => 'Second'])->assertSessionHasErrors('quota');
        $path = '/trees/'.$user->trees()->sole()->id;
        $this->post($path.'/preview', ['text' => 'A is parent of B']);
        $this->post($path.'/confirm', ['token' => session('review.'.$user->trees()->sole()->id.'.token')])->assertSessionHasErrors('quota');
        $this->assertDatabaseCount('people', 0);
        $this->post($path.'/people', ['name' => 'A'])->assertSessionHasNoErrors();
        $this->post($path.'/people', ['name' => 'B'])->assertSessionHasErrors('quota');
        $file = UploadedFile::fake()->createWithContent('a.pdf', "%PDF-1.4\n%%EOF");
        $this->post($path.'/history', ['kind' => 'story', 'title' => 'A', 'body' => 'Text', 'uploads' => [$file], 'in_book' => false])->assertSessionHasErrors('quota');
        $this->assertCount(0, Storage::disk('local')->allFiles());
    }

    public function test_encrypted_archive_round_trip_and_no_overwrite(): void
    {
        Storage::fake('local');
        $name = 'test-'.Str::uuid();
        $dir = storage_path('backups/'.$name);
        $user = User::factory()->create();
        $tree = $user->trees()->create(['name' => 'Private tree']);
        $person = $tree->people()->create(['name' => 'Alex']);
        $person->photo = 'portraits/test.jpg';
        $person->save();
        Storage::disk('local')->put($person->photo, 'media contents');
        try {
            $this->artisan('leaves:backup', ['name' => $name])->assertSuccessful();
            $this->assertStringNotContainsString('Private tree', file_get_contents($dir.'/family_trees-0'));
            try {
                app(Archive::class)->restore($name);
                $this->fail('Overwrote live records');
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString('fresh migrated database', $e->getMessage());
            }
            DB::table('users')->delete();
            DB::table('audit_events')->delete();
            Storage::disk('local')->delete($person->photo);
            $this->artisan('leaves:restore', ['name' => $name])->assertSuccessful();
            $this->assertSame('Private tree', User::sole()->trees()->sole()->name);
            $this->assertSame('media contents', Storage::disk('local')->get($person->photo));
            $this->assertNull(User::sole()->remember_token);
        } finally {
            File::deleteDirectory($dir);
        }
    }
}
