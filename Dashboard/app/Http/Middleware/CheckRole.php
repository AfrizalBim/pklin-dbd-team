<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
class CheckRole {
    public function handle(Request $request, Closure $next, string ...$roles) {
        if ($request->user()->status !== 'aktif') {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            return redirect()->route('login');
        }
        abort_unless(in_array($request->user()->role, $roles, true), 403);
        return $next($request);
    }
}

