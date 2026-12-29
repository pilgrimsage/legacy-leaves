<?php

namespace App\Http\Controllers;

use App\Models\FamilyTree;
use App\Models\User;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class SharingController extends Controller
{
    private static function available(User $viewer)
    {
        return DB::table('tree_invitations as i')->join('family_trees as t', 't.id', '=', 'i.family_tree_id')->join('users as owner', 'owner.id', '=', 't.user_id')
            ->where('owner.suspended', false)->where('i.email', $viewer->email)->where('i.expires_at', '>', now());
    }

    public static function inbox(User $viewer)
    {
        return self::available($viewer)->select(['i.id', 'i.accepted_at', 'i.expires_at', 't.name', 'owner.name as sender'])->get();
    }

    public function invite(Request $request, int $tree)
    {
        $family = $request->user()->trees()->findOrFail($tree);
        $data = $request->validate(['email' => 'required|email|max:254', 'people' => 'required|array|list|min:1|max:500', 'people.*' => 'integer|distinct|min:1', 'years' => 'required|boolean', 'days' => 'required|integer|between:1,90']);
        if (strcasecmp($request->user()->email, $data['email']) === 0) {
            throw ValidationException::withMessages(['email' => 'Choose another account.']);
        }
        DB::transaction(function () use ($family, $data) {
            $locked = FamilyTree::lockForUpdate()->findOrFail($family->id);
            if ($locked->people()->whereKey($data['people'])->count() !== count($data['people'])) {
                abort(404);
            }
            $key = ['family_tree_id' => $family->id, 'email' => $data['email']];
            if (DB::table('tree_invitations')->where($key)->where('expires_at', '>', now())->exists()) {
                throw ValidationException::withMessages(['email' => 'Revoke the current invitation before changing access.']);
            }
            DB::table('tree_invitations')->where($key)->delete();
            $id = DB::table('tree_invitations')->insertGetId($key + ['people' => json_encode(array_map('intval', $data['people'])), 'years' => $data['years'], 'expires_at' => now()->addDays((int) $data['days']), 'created_at' => now()]);
            Audit::record('Invitation.created', $id);
        });

        return to_route('tools', $tree)->with('notice', 'Invitation created. It will appear in the recipient’s verified account.');
    }

    public function revoke(Request $request, int $tree, int $invite)
    {
        $request->user()->trees()->findOrFail($tree);
        abort_unless(DB::table('tree_invitations')->where('family_tree_id', $tree)->where('id', $invite)->delete(), 404);
        Audit::record('Invitation.revoked', $invite);

        return to_route('tools', $tree)->with('notice', 'Access revoked.');
    }

    public function accept(Request $request, int $invite)
    {
        $row = self::available($request->user())->where('i.id', $invite)->first(['i.id']);
        abort_unless($row, 404);
        DB::table('tree_invitations')->where('id', $invite)->update(['accepted_at' => now()]);
        Audit::record('Invitation.accepted', $invite);

        return to_route('shared', $invite);
    }

    public function view(Request $request, int $invite)
    {
        $row = self::available($request->user())->where('i.id', $invite)->whereNotNull('i.accepted_at')->first(['i.*']);
        abort_unless($row, 404);
        $tree = FamilyTree::findOrFail($row->family_tree_id);
        $ids = json_decode($row->people, true);
        $people = $tree->people()->whereKey($ids)->get($row->years ? ['id', 'name', 'birth_year'] : ['id', 'name']);
        $links = $tree->links()->whereIn('source', $ids)->whereIn('target', $ids)->get(['id', 'kind', 'source', 'target']);

        return Inertia::render('Shared', ['tree' => ['name' => $tree->name, 'people' => $people, 'links' => $links], 'expires' => $row->expires_at])->toResponse($request)->header('Cache-Control','private, no-store');
    }
}
