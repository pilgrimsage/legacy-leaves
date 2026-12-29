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
        self::connectMany($tree, [[$kind, $source, $target]], false);
    }

    // Validate the final graph before inserting any of the proposed edges.
    public static function connectMany(FamilyTree $tree, array $links, bool $skipDuplicates = true): array
    {
        if (! $links) {
            return [];
        }
        $members = array_fill_keys($tree->people()->pluck('id')->all(), true);
        $known = $children = $couples = $pending = [];
        foreach ($tree->links()->get() as $link) {
            $a = (int) $link->source;
            $b = (int) $link->target;
            $known[$link->kind][$a][$b] = true;
            if ($link->kind === 'parent') {
                $children[$a][] = $b;
            } else {
                $couples[] = [$a, $b];
            }
        }
        foreach ($links as [$kind,$source,$target]) {
            if (! in_array($kind, ['parent', 'child', 'spouse'], true)) {
                self::reject('Unknown relationship.');
            }
            if ($source === $target) {
                self::reject('Choose two different people.');
            }
            if (! isset($members[$source],$members[$target])) {
                self::reject('Both members must belong to this tree.');
            }
            if ($kind === 'child') {
                [$source,$target] = [$target, $source];
                $kind = 'parent';
            }
            if ($kind === 'spouse' && $source > $target) {
                [$source,$target] = [$target, $source];
            }
            if (isset($known[$kind][$source][$target])) {
                if ($skipDuplicates) {
                    continue;
                }
                self::reject('This relationship already exists.');
            }
            $known[$kind][$source][$target] = true;
            if ($kind === 'parent') {
                if (self::reachable($children, $target, $source)) {
                    self::reject('This would make someone their own ancestor.');
                }
                $children[$source][] = $target;
            } else {
                $couples[] = [$source, $target];
            }
            $pending[] = compact('source', 'target', 'kind');
        }
        foreach ($couples as [$a,$b]) {
            if (self::reachable($children, $a, $b) || self::reachable($children, $b, $a)) {
                self::reject('Spouses cannot be ancestors of each other.');
            }
        }
        $ids = [];
        foreach ($pending as $link) {
            $ids[] = $tree->links()->create($link)->id;
        }

        return $ids;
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
