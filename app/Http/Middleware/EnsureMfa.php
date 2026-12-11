<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// Accounts with MFA enabled must pass the /mfa challenge once per session
// before reaching any authenticated route.
class EnsureMfa
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && $user->mfa_enabled_at && ! $request->session()->get('mfa_passed')) {
            return redirect()->route('mfa');
        }

        return $next($request);
    }
}
