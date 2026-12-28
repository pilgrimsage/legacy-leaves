<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Usage
{
    public static function summary(User $user): array
    {
        $trees = $user->trees()->select('id');
        $people = DB::table('people')->whereIn('family_tree_id', $trees);
        $files = DB::table('keepsakes')->join('memories', 'memories.id', '=', 'keepsakes.memory_id')->whereIn('memories.family_tree_id', $trees);

        return ['plan' => $user->plan, 'limits' => config("plans.$user->plan"), 'trees' => $user->trees()->count(), 'people' => $people->count(), 'bytes' => (int) $files->sum('file_bytes') + (int) $people->sum('file_bytes')];
    }

    // Lock the owner before reading totals so concurrent requests cannot spend the same allowance.
    public static function lock(User $user): User
    {
        return User::lockForUpdate()->findOrFail($user->id);
    }

    public static function check(User $user, string $resource, int $increase): void
    {
        if ($increase <= 0) {
            return;
        }
        $usage = self::summary($user);
        $limit = $resource === 'bytes' ? $usage['limits']['storage_mb'] * 1048576 : $usage['limits'][$resource];
        if ($limit < $usage[$resource] + $increase) {
            $label = $resource === 'bytes' ? 'storage' : $resource;
            throw ValidationException::withMessages(['quota' => "This would exceed your $label limit. Check your plan on My family trees."]);
        }
    }
}
