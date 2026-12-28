<?php

namespace App\Http\Middleware;

use App\Services\Subscriptions;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ActiveAccount
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->user()?->suspended) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return to_route('login')->withErrors(['email' => 'This account is suspended.']);
        }

        if ($request->user()?->plan_until) {
            Subscriptions::refresh($request->user());
        }

        return $next($request);
    }
}
