<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;

class TreeController extends Controller
{
    public function index(Request $request)
    {
        return Inertia::render('Trees', [
            'trees' => $request->user()->trees()->withCount('people')->latest('id')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $tree = $request->user()->trees()->create($request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:600'],
        ]));

        return to_route('tree', $tree->id);
    }

    public function show(Request $request, int $tree)
    {
        return Inertia::render('Tree', [
            'tree' => $request->user()->trees()->with(['people', 'links'])->findOrFail($tree),
            'remote' => (bool) config('family.endpoint'),
            'proposal' => $request->session()->get('proposal.'.$tree),
        ]);
    }

    public function addPerson(Request $request, int $tree)
    {
        $family = $request->user()->trees()->findOrFail($tree);
        $family->people()->create($request->validate([
            'name' => ['required', 'string', 'max:150'],
            'birth_year' => ['nullable', 'integer', 'between:1,'.now()->year],
        ]));

        return to_route('tree', $tree);
    }
}
