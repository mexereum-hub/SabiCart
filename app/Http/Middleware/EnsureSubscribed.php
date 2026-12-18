<?php

namespace App\Http\Middleware;

use App\Services\Billing;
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
            $store = $user->store_id ? DB::table('stores')->where('id', $user->store_id)->first() : null;
            if (! $store || ! Billing::active($store)) {
                return redirect()->route('subscription');
            }
        }

        return $next($request);
    }
}
