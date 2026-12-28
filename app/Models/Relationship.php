<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

#[Fillable(['source', 'target', 'kind'])]
class Relationship extends Model
{
    public $timestamps = false;

    // Call inside a transaction after locking the owning tree.
    public static function connect(FamilyTree $tree, int $source, int $target, string $kind): void
    {
        if ($source === $target) {
            self::reject('Choose two different people.');
        }
        if ($kind === 'child') {
            [$source,$target] = [$target, $source];
            $kind = 'parent';
        }
        if ($kind === 'spouse' && $source > $target) {
            [$source,$target] = [$target, $source];
        }
        if ($tree->people()->whereKey([$source, $target])->count() !== 2) {
            self::reject('Both members must belong to this tree.');
        }
        $children = [];
        $couples = [];
        foreach ($tree->links()->get() as $link) {
            $a = (int) $link->source;
            $b = (int) $link->target;
            if ($a === $source && $b === $target && $kind === $link->kind) {
                self::reject('This relationship already exists.');
            }
            if ($link->kind === 'parent') {
                $children[$a][] = $b;
            } else {
                $couples[] = [$a, $b];
            }
        }
        if ($kind === 'parent') {
            $children[$source][] = $target;
            if (self::reachable($children, $target, $source)) {
                self::reject('This would make someone their own ancestor.');
            }
        } else {
            $couples[] = [$source, $target];
        }
        foreach ($couples as [$a,$b]) {
            if (self::reachable($children, $a, $b) || self::reachable($children, $b, $a)) {
                self::reject('Spouses cannot be ancestors of each other.');
            }
        }
        $tree->links()->create(compact('source', 'target', 'kind'));
    }

    private static function reachable(array $children, int $start, int $end): bool
    {
        $stack = [$start];
        $seen = [];
        while ($stack) {
            $id = array_pop($stack);
            if ($id === $end) {
                return true;
            }
            if (isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            foreach ($children[$id] ?? [] as $child) {
                $stack[] = $child;
            }
        }

        return false;
    }

    private static function reject(string $message): never
    {
        throw ValidationException::withMessages(['relationship' => $message]);
    }
}
