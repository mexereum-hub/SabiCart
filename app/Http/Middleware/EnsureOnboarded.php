<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class EnsureOnboarded
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && $user->role === 'merchant' && $user->store_id) {
            $store = DB::table('stores')->where('id', $user->store_id)->first(['onboarding_required', 'onboarded_at']);
            // Legacy stores default onboarding_required=0 and keep full access.
            if ($store && $store->onboarding_required && ! $store->onboarded_at) {
                return redirect()->route('onboarding');
            }
        }

        return $next($request);
    }
}
