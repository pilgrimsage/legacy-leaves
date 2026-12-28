<?php

namespace App\Http\Controllers;

use App\Models\FamilyTree;
use App\Services\Usage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Throwable;

class HistoryController extends Controller
{
    public function show(Request $request, int $tree, ?int $person = null)
    {
        $family = $request->user()->trees()->with(['people', 'links'])->findOrFail($tree);
        if ($person !== null) {
            $family->people()->findOrFail($person);
        }
        $memories = $family->memories()->with('files')
            ->when($person, fn ($q) => $q->where(fn ($q) => $q->where('person_id', $person)->orWhere('partner_id', $person)))
            ->orderByRaw('occurred IS NULL')->orderBy('occurred')->orderBy('id')->get();

        return Inertia::render('History', ['tree' => $family, 'personId' => $person, 'entries' => $memories]);
    }

    public function save(Request $request, int $tree, ?int $memory = null)
    {
        $family = $request->user()->trees()->findOrFail($tree);
        $data = $request->validate([
            'kind' => 'required|in:birth,marriage,death,history,story',
            'title' => 'required|string|max:160',
            'place' => 'nullable|string|max:220',
            'body' => 'nullable|required_if:kind,story|string|max:12000',
            'person_id' => 'nullable|required_if:kind,birth,death,marriage|integer|min:1',
            'partner_id' => 'nullable|required_if:kind,marriage|prohibited_unless:kind,marriage|integer|min:1|different:person_id',
            'occurred' => ['nullable', 'required_unless:kind,story', 'string', 'max:10', function ($key, $value, $fail) {
                if (! preg_match('/^([0-9]{4})(?:-([0-9]{2})-([0-9]{2}))?$/D', $value, $m) || ! checkdate((int) ($m[2] ?? 1), (int) ($m[3] ?? 1), (int) $m[1]) || strcmp($value, today()->toDateString()) > 0) {
                    $fail('Enter a past or current year or date (YYYY or YYYY-MM-DD).');
                }
            }],
            'in_book' => 'required|boolean',
            'uploads' => 'sometimes|array|max:5',
            'uploads.*' => 'file|mimes:jpeg,png,webp,pdf|max:5120',
        ]);
        unset($data['uploads']);
        $data += ['person_id' => null, 'partner_id' => null, 'occurred' => null, 'place' => null, 'body' => null];
        $paths = [];
        try {
            DB::transaction(function () use ($request, $family, $data, $memory, &$paths) {
                $user = Usage::lock($request->user());
                Usage::check($user, 'bytes', collect($request->file('uploads', []))->sum(fn ($file) => $file->getSize()));
                $family = $user->trees()->lockForUpdate()->findOrFail($family->id);
                $entry = $memory !== null ? $family->memories()->findOrFail($memory) : $family->memories()->make();
                $this->checkMembers($family, $data, $memory);
                $entry->fill($data)->save();
                foreach ($request->file('uploads', []) as $upload) {
                    $path = $upload->store('history', 'local');
                    abort_unless($path, 500);
                    $paths[] = $path;
                    $entry->files()->create(['file_bytes' => $upload->getSize(), 'path' => $path, 'is_image' => str_starts_with($upload->getMimeType(), 'image/')]);
                }
            });
        } catch (Throwable $e) {
            if ($paths) {
                Storage::disk('local')->delete($paths);
            }
            throw $e;
        }

        return back();
    }

    private function checkMembers(FamilyTree $family, array $data, ?int $memory): void
    {
        $person = $data['person_id'] ? $family->people()->findOrFail($data['person_id']) : null;
        if ($data['partner_id']) {
            $partner = $family->people()->findOrFail($data['partner_id']);
            if ($person->is($partner)) {
                throw ValidationException::withMessages(['partner_id' => 'Choose two different people.']);
            }
        }
        if (! in_array($data['kind'], ['birth', 'death'])) {
            return;
        }
        $others = $family->memories()->where('person_id', $person->id)->when($memory, fn ($q) => $q->where('id', '!=', $memory))->whereIn('kind', ['birth', 'death'])->pluck('occurred', 'kind');
        if (isset($others[$data['kind']])) {
            throw ValidationException::withMessages(['kind' => 'Edit the existing record for this person.']);
        }
        $isBirth = $data['kind'] === 'birth';
        $year = (int) substr($data['occurred'], 0, 4);
        $editingBirth = $memory && $family->memories()->whereKey($memory)->where('kind', 'birth')->where('person_id', $person->id)->exists();
        if ($isBirth && ! $editingBirth && $person->birth_year && $person->birth_year != $year) {
            throw ValidationException::withMessages(['occurred' => 'Check the birth year on the profile.']);
        }
        $birth = $isBirth ? $data['occurred'] : ($others['birth'] ?? sprintf('%04d', $person->birth_year));
        $death = $isBirth ? ($others['death'] ?? null) : $data['occurred'];
        if ($death && strcmp($birth, $death.(strlen($death) === 4 ? '-12-31' : '')) > 0) {
            throw ValidationException::withMessages(['occurred' => 'Death cannot precede birth.']);
        }
        if ($isBirth) {
            $person->update(['birth_year' => $year]);
        }
    }

    public function file(Request $request, int $tree, int $memory, int $file)
    {
        $attachment = $request->user()->trees()->findOrFail($tree)->memories()->findOrFail($memory)->files()->findOrFail($file);
        $disk = Storage::disk('local');
        abort_unless($disk->exists($attachment->path), 404);

        return $disk->response($attachment->path, $attachment->is_image ? null : "document-$file.pdf", ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'], $attachment->is_image ? 'inline' : 'attachment');
    }

    public function remove(Request $request, int $tree, int $memory, ?int $file = null)
    {
        $entry = $request->user()->trees()->findOrFail($tree)->memories()->findOrFail($memory);
        if ($file !== null) {
            $attachment = $entry->files()->findOrFail($file);
            $paths = [$attachment->path];
            $attachment->delete();
        } else {
            $paths = $entry->files()->pluck('path')->all();
            $entry->delete();
        }
        if ($paths) {
            Storage::disk('local')->delete($paths);
        }

        return back();
    }
}
