<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ActiveUser
{
    public function handle(Request $request, Closure $next)
    {
        $legacySession = $request->session()->has(Auth::guard()->getName())
            && ! $request->session()->has('password_hash_web');
        if (! $request->user()?->active || $legacySession) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return response()->json(['message' => 'Sesi berakhir atau akun tidak aktif. Silakan masuk kembali.'], 401);
        }

        return $next($request);
    }
}
