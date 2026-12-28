<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class AdminController extends Controller
{
    public function index(Request $request)
    {
        $search = $request->validate(['search' => 'nullable|string|max:120'])['search'] ?? '';
        $users = User::query()->withCount('trees')->when($search !== '', fn ($q) => $q->where('name', 'like', "%$search%")->orWhere('email', 'like', "%$search%"))->latest('id')->simplePaginate(15)->withQueryString();
        // Aggregate usage only for accounts on the current page.
        $ids = $users->getCollection()->modelKeys();
        $members = DB::table('people')->join('family_trees', 'family_trees.id', '=', 'people.family_tree_id')
            ->whereIn('family_trees.user_id', $ids)->groupBy('user_id')
            ->selectRaw('user_id, count(*) as total, sum(file_bytes) as bytes')->get()->keyBy('user_id');
        $media = DB::table('keepsakes')->join('memories', 'memories.id', '=', 'keepsakes.memory_id')
            ->join('family_trees', 'family_trees.id', '=', 'memories.family_tree_id')
            ->whereIn('family_trees.user_id', $ids)->groupBy('user_id')
            ->selectRaw('user_id, sum(file_bytes) as bytes')->pluck('bytes', 'user_id');
        $users->through(fn ($user) => $user->only('id', 'name', 'email', 'is_admin', 'suspended', 'email_verified_at', 'plan') + [
            'trees' => $user->trees_count, 'people' => $members->get($user->id)?->total ?? 0,
            'bytes' => (int) $media->get($user->id, 0) + (int) ($members->get($user->id)?->bytes ?? 0),
        ]);

        return Inertia::render('Admin', [
            'search' => $search, 'users' => $users, 'plans' => config('plans'),
            'billing' => ['family' => User::where('plan', 'family')->count(), 'expiring' => User::whereBetween('plan_until', [now(), now()->addDays(7)])->count(), 'transactions' => DB::table('purchases')->whereNotNull('paid_at')->count(), 'volume' => (int) DB::table('purchases')->whereNotNull('paid_at')->sum('amount')],
            'totals' => ['accounts' => User::count(), 'suspended' => User::where('suspended', true)->count(), 'trees' => DB::table('family_trees')->count(), 'bytes' => DB::table('people')->sum('file_bytes') + DB::table('keepsakes')->sum('file_bytes')],
            'events' => DB::table('audit_events')->latest('id')->simplePaginate(20, ['*'], 'log')->withQueryString(),
        ]);
    }

    public function update(Request $request, int $id)
    {
        $data = $request->validate(['plan' => ['required', Rule::in(array_keys(config('plans')))], 'suspended' => 'required|boolean']);
        DB::transaction(function () use ($id, $data) {
            $user = User::lockForUpdate()->findOrFail($id);
            abort_if($user->is_admin, 403);
            if ($user->plan !== $data['plan']) {
                $user->plan_until = null;
                Audit::record('Plan.'.$user->plan.'.'.$data['plan'], $id);
            }
            if ($user->suspended !== (bool) $data['suspended']) {
                Audit::record($data['suspended'] ? 'Account.suspended' : 'Account.restored', $id);
            }
            $user->forceFill($data)->save();
            if ($user->suspended && config('session.driver') === 'database') {
                DB::table('sessions')->where('user_id', $id)->delete();
            }
        });

        return back()->with('notice', 'Account updated.');
    }
}
