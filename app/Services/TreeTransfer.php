<?php

namespace App\Services;

use App\Models\FamilyTree;
use App\Models\Relationship;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TreeTransfer
{
    private static function signature(FamilyTree $tree): string
    {
        $state = [
            $tree->people()->orderBy('id')->get()->toArray(),
            $tree->links()->orderBy('id')->get()->toArray(),
            $tree->memories()->orderBy('id')->get(['id', 'person_id', 'partner_id'])->toArray(),
            $tree->book,
            DB::table('tree_invitations')->where('family_tree_id', $tree->id)->orderBy('id')->pluck('people'),
        ];

        return hash('sha256', json_encode($state, JSON_THROW_ON_ERROR));
    }

    private static function normalize(string $name): string
    {
        return mb_strtolower(preg_replace('/\s+/u', ' ', trim($name)));
    }

    public static function preview(FamilyTree $tree, array $data, string $label): array
    {
        $existing = $tree->people()->get(['id', 'name', 'birth_year'])->groupBy(fn ($p) => self::normalize($p->name));
        $groups = collect($data['people'])->countBy(fn ($p) => self::normalize($p['name']));
        $earlier = [];
        foreach ($data['people'] as $row => &$p) {
            $key = self::normalize($p['name']);
            $p['matches'] = $existing->get($key, collect())->pluck('id')->all();
            $p['repeated'] = $groups[$key] > 1;
            $p['earlier'] = $earlier[$key] ?? [];
            $earlier[$key][] = $row;
        }

        return $data + ['operation' => $label, 'signature' => self::signature($tree), 'token' => bin2hex(random_bytes(24)), 'expires' => time() + 900];
    }

    private static function reject(string $message): never
    {
        throw ValidationException::withMessages(['transfer' => $message]);
    }

    public static function apply(User $user, int $treeId, array $preview, array $choices): void
    {
        DB::transaction(function () use ($user, $treeId, $preview, $choices) {
            $owner = Usage::lock($user);
            $tree = $owner->trees()->lockForUpdate()->findOrFail($treeId);
            if (self::signature($tree) !== $preview['signature']) {
                self::reject('The target tree changed. Preview again.');
            }
            $count = 0;
            foreach ($preview['people'] as $i => $person) {
                $choice = $choices[$i] ?? null;
                if ($choice === 'new') {
                    $count++;
                } elseif (is_string($choice) && preg_match('/^row:([0-9]+)$/D', $choice, $m) && in_array((int) $m[1], $person['earlier'], true)) {
                    continue;
                } elseif (! is_string($choice) || ! ctype_digit($choice) || ! in_array((int) $choice, $person['matches'], true)) {
                    self::reject('Review every possible duplicate.');
                }
            }
            Usage::check($owner, 'people', $count);
            $added = ['people' => [], 'links' => []];
            $map = [];
            foreach ($preview['people'] as $i => $person) {
                $id = $choices[$i];
                if (str_starts_with($id, 'row:')) {
                    $id = $map[$preview['people'][(int) substr($id, 4)]['key']];
                } elseif ($id === 'new') {
                    $id = $tree->people()->create(['name' => $person['name'], 'birth_year' => $person['birth_year']])->id;
                    $added['people'][] = $id;
                }
                $map[$person['key']] = (int) $id;
            }
            $links = [];
            foreach ($preview['links'] as [$kind,$from,$to]) {
                $links[] = [$kind, $map[$from], $map[$to]];
            }
            $added['links'] = Relationship::connectMany($tree, $links);
            if (! $added['links'] && ! $added['people']) {
                self::reject('These people and relationships already exist.');
            }
            $id = DB::table('tree_changes')->insertGetId(['family_tree_id' => $treeId, 'operation' => $preview['operation'], 'added' => json_encode($added), 'after' => self::signature($tree), 'created_at' => now()]);
            Audit::record('Transfer.applied', $id);
        });
    }

    public static function undo(User $user, int $treeId, int $change): void
    {
        DB::transaction(function () use ($user, $treeId, $change) {
            $owner = Usage::lock($user);
            $tree = $owner->trees()->lockForUpdate()->findOrFail($treeId);
            $batch = DB::table('tree_changes')->where('family_tree_id', $treeId)->whereNull('undone_at')->latest('id')->first();
            abort_unless($batch && $batch->id === $change, 404);
            if (self::signature($tree) !== $batch->after) {
                self::reject('The tree changed after this transfer. Undo is blocked to protect later edits.');
            }
            $added = json_decode($batch->added, true);
            $tree->links()->whereKey($added['links'])->delete();
            $tree->people()->whereKey($added['people'])->delete();
            DB::table('tree_changes')->where('id', $change)->update(['undone_at' => now()]);
            Audit::record('Transfer.undone', $change);
        });
    }
}
