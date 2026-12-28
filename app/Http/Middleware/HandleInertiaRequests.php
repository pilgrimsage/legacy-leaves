<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'account' => $request->user()?->only('name', 'is_admin'),
            'notice' => $request->session()->get('notice'),
        ];
    }
}
