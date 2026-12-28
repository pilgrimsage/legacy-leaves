<?php

namespace App\Http\Controllers;

use App\Models\Relationship;
use App\Services\FamilySuggestion;
use App\Services\Usage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class FamilyController extends Controller
{
    public function profile(Request $request, int $tree, int $person)
    {
        DB::transaction(function () use ($request, $tree, $person) {
            $user = Usage::lock($request->user());
            $family = $user->trees()->findOrFail($tree);
            $member = $family->people()->findOrFail($person);
            $data = $request->validate([
                'name' => 'required|string|max:150',
                'birth_year' => 'nullable|integer|between:1,'.now()->year,
                'bio' => 'nullable|string|max:3000',
                'photo' => 'nullable|file|image|mimes:jpeg,png,webp|max:3072|dimensions:max_width=5000,max_height=5000',
                'remove' => 'boolean',
            ]);
            $dates = $family->memories()->where('person_id', $person)->whereIn('kind', ['birth', 'death'])->pluck('occurred', 'kind');
            $year = $data['birth_year'] ?? null;
            if (isset($dates['birth']) && (int) substr($dates['birth'], 0, 4) !== (int) $year) {
                throw ValidationException::withMessages(['birth_year' => 'Edit the birth record in Family history first.']);
            }
            if (isset($dates['death']) && $year > (int) substr($dates['death'], 0, 4)) {
                throw ValidationException::withMessages(['birth_year' => 'Birth cannot follow death.']);
            }
            if ($request->hasFile('photo')) {
                $size = $request->file('photo')->getSize();
                Usage::check($user, 'bytes', $size - $member->file_bytes);
                $member->file_bytes = $size;
            } elseif ($request->boolean('remove')) {
                $member->file_bytes = 0;
            }
            $path = $request->file('photo')?->store('portraits', 'local');
            abort_if($path === false, 500);
            $old = $member->photo;
            $member->name = $data['name'];
            $member->birth_year = $data['birth_year'] ?? null;
            $member->bio = $data['bio'] ?? null;
            if ($path || $request->boolean('remove')) {
                $member->photo = $path;
            }
            $member->save();
            if ($old && $old !== $member->photo) {
                DB::afterCommit(fn () => Storage::disk('local')->delete($old));
            }

        });

        return to_route('tree', $tree);
    }

    public function photo(Request $request, int $tree, int $person)
    {
        $member = $request->user()->trees()->findOrFail($tree)->people()->findOrFail($person);
        abort_unless($member->photo && Storage::disk('local')->exists($member->photo), 404);

        return Storage::disk('local')->response($member->photo, null, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function connect(Request $request, int $tree)
    {
        $data = $request->validate(['source' => 'required|integer', 'target' => 'required|integer', 'kind' => 'required|in:parent,child,spouse']);
        DB::transaction(function () use ($request, $tree, $data) {
            $family = $request->user()->trees()->lockForUpdate()->findOrFail($tree);
            Relationship::connect($family, $data['source'], $data['target'], $data['kind']);
        });

        return to_route('tree', $tree);
    }

    public function unlink(Request $request, int $tree, int $link)
    {
        $request->user()->trees()->findOrFail($tree)->links()->findOrFail($link)->delete();

        return to_route('tree', $tree);
    }

    public function preview(Request $request, int $tree, FamilySuggestion $service)
    {
        $family = $request->user()->trees()->findOrFail($tree);
        $text = $request->validate(['text' => 'required|string|max:500'])['text'];
        [$a,$kind,$b] = $service->parse($text);
        $source = $service->matchPerson($family, $a);
        $target = $service->matchPerson($family, $b);
        if (mb_strtolower($a) === mb_strtolower($b)) {
            throw ValidationException::withMessages(['text' => 'Choose two different people.']);
        }
        $token = Str::random(48);
        $request->session()->put("review.$tree", compact('source', 'target', 'kind', 'token') + ['expires' => time() + 600, 'owner' => $request->user()->id]);

        return to_route('tree', $tree)->with("proposal.$tree", compact('source', 'target', 'kind', 'token'));
    }

    public function cancel(Request $request, int $tree)
    {
        $request->user()->trees()->findOrFail($tree);
        if ($request->input('token') === $request->session()->get("review.$tree.token")) {
            $request->session()->forget("review.$tree");
        }

        return to_route('tree', $tree);
    }

    public function confirm(Request $request, int $tree, FamilySuggestion $service)
    {
        $pending = $request->session()->get("review.$tree");
        $error = ['review' => 'This preview has changed or expired. Please preview again.'];
        if (! $pending || $pending['owner'] !== $request->user()->id || $pending['expires'] < time() || $request->input('token') !== $pending['token']) {
            throw ValidationException::withMessages($error);
        }
        $request->session()->forget("review.$tree");
        DB::transaction(function () use ($request, $tree, $service, $pending, $error) {
            $user = Usage::lock($request->user());
            $family = $request->user()->trees()->lockForUpdate()->findOrFail($tree);
            Usage::check($user, 'people', (int) ! $pending['source']['id'] + (int) ! $pending['target']['id']);
            foreach (['source', 'target'] as $key) {
                $person = $pending[$key];
                if ($service->matchPerson($family, $person['name']) !== $person) {
                    throw ValidationException::withMessages($error);
                }
                $ids[$key] = $person['id'] ?? $family->people()->create(['name' => $person['name']])->id;
            }
            Relationship::connect($family, $ids['source'], $ids['target'], $pending['kind']);
        });

        return to_route('tree', $tree);
    }
}
