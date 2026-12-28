<?php

namespace App\Providers;

use App\Models\FamilyTree;
use App\Models\Keepsake;
use App\Models\Memory;
use App\Models\Person;
use App\Models\Relationship;
use App\Services\Audit;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::define('administer', fn ($user) => $user->is_admin && ! $user->suspended);
        foreach ([FamilyTree::class, Person::class, Memory::class, Relationship::class, Keepsake::class] as $model) {
            foreach (['created', 'updated', 'deleted'] as $event) {
                $model::$event(fn ($row) => Audit::record(class_basename($model).'.'.$event, $row->id));
            }
        }
        foreach ([Registered::class, Login::class, Logout::class, PasswordReset::class, Verified::class] as $event) {
            Event::listen($event, function ($e) {
                if ($e->user) {
                    Audit::record('Account.'.class_basename($e), $e->user->id);
                }
            });
        }
    }
}
