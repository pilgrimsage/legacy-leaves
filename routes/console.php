<?php

use App\Models\User;
use App\Services\Archive;
use App\Services\Audit;
use App\Services\Subscriptions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('leaves:admin {email} {--revoke}', function () {
    $user = User::where('email', $this->argument('email'))->firstOrFail();
    if (! $this->option('revoke') && (! $user->hasVerifiedEmail() || $user->suspended)) {
        $this->error('Verify and activate this account first.');

        return 1;
    }
    $user->is_admin = ! $this->option('revoke');
    $user->save();
    Audit::record($user->is_admin ? 'Admin.granted' : 'Admin.revoked', $user->id);
    $this->info('Administrator access updated.');
})->purpose('Grant or revoke administrator privileges');

Artisan::command('leaves:backup {name}', function (Archive $archive) {
    $archive->backup($this->argument('name'));
    $this->info('Encrypted archive created under storage/backups.');
})->purpose('Back up application records and private media');

Artisan::command('leaves:restore {name}', function (Archive $archive) {
    $archive->restore($this->argument('name'));
    $this->info('Archive restored.');
})->purpose('Restore into an empty installation');

Schedule::call(function () {
    User::where('plan_until', '<=', now()->addDays(7))->eachById(fn ($user) => Subscriptions::refresh($user));
})->daily()->name('subscription-reminders');
