<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class EnsureSubscribed
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && $user->role === 'merchant') {
            $active = $user->store_id && DB::table('subscriptions')->where('store_id', $user->store_id)->where('status', 'active')->where('paid_until', '>', now())->exists();
            if (! $active) {
                return redirect()->route('subscription');
            }
        }

        return $next($request);
    }
}
