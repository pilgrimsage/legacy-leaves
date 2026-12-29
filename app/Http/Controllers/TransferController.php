<?php

namespace App\Http\Controllers;

use App\Services\TreeFile;
use App\Services\TreeTransfer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class TransferController extends Controller
{
    public function index(Request $request, int $tree)
    {
        $owner = $request->user();
        $family = $owner->trees()->findOrFail($tree);
        $changes = DB::table('tree_changes')->where('family_tree_id', $tree)->latest('id');
        $latest = (clone $changes)->whereNull('undone_at')->value('id');
        $preview = $request->session()->get("transfer.$tree");
        if ($preview && $preview['expires'] < time()) {
            $preview = null;
        }

        return Inertia::render('Tools', [
            'tree' => $family->only('id', 'name'),
            'people' => $family->people()->get(['id', 'name', 'birth_year']),
            'others' => $owner->trees()->where('id', '!=', $tree)->get(['id', 'name']),
            'preview' => $preview,
            'changes' => $changes->limit(30)->get()->map(function ($row) use ($latest) {
                $added = json_decode($row->added, true);

                return ['id' => $row->id, 'operation' => $row->operation, 'time' => $row->created_at, 'people' => count($added['people']), 'links' => count($added['links']), 'undone' => $row->undone_at, 'canUndo' => $latest === $row->id];
            }),
            'shares' => DB::table('tree_invitations')->where('family_tree_id', $tree)->get()->map(function ($row) {
                $row->people = json_decode($row->people);

                return $row;
            }),
        ]);
    }

    public function preview(Request $request, int $tree)
    {
        $family = $request->user()->trees()->findOrFail($tree);
        $request->validate(['source' => 'nullable|integer|min:1|required_without:file', 'file' => 'nullable|file|max:2048|required_without:source|prohibits:source']);
        if ($request->filled('source')) {
            $source = $request->user()->trees()->where('id', '!=', $tree)->findOrFail($request->integer('source'));
            $data = TreeFile::fromTree($source);
            $label = 'Merge from tree #'.$source->id;
        } else {
            $data = TreeFile::read($request->file('file'));
            $label = 'File import';
        }
        $request->session()->put("transfer.$tree", TreeTransfer::preview($family, $data, $label));

        return to_route('tools', $tree);
    }

    public function cancel(Request $request, int $tree)
    {
        $request->session()->forget("transfer.$tree");

        return to_route('tools', $tree);
    }

    public function apply(Request $request, int $tree)
    {
        $preview = $request->session()->get("transfer.$tree");
        if (! $preview || $preview['expires'] < time() || $request->input('token') !== $preview['token']) {
            throw ValidationException::withMessages(['transfer' => 'Preview expired or replaced. Please preview again.']);
        }
        $request->validate(['choices' => 'required|array|list', 'choices.*' => 'required|string|max:24']);
        TreeTransfer::apply($request->user(), $tree, $preview, $request->input('choices'));
        $request->session()->forget("transfer.$tree");

        return to_route('tools', $tree)->with('notice', 'Transfer completed.');
    }

    public function undo(Request $request, int $tree, int $change)
    {
        TreeTransfer::undo($request->user(), $tree, $change);

        return to_route('tools', $tree)->with('notice', 'Transfer undone.');
    }

    public function export(Request $request, int $tree)
    {
        $family = $request->user()->trees()->findOrFail($tree);

        return response(TreeFile::export($family), 200, ['Content-Type' => 'text/vnd.familysearch.gedcom; charset=utf-8', 'Content-Disposition' => 'attachment; filename="family-'.$tree.'.ged"', 'Cache-Control' => 'private, no-store']);
    }
}
