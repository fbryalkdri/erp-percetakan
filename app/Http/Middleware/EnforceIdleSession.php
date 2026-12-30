<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnforceIdleSession
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $lastActivity = (int) $request->session()->get('erp_last_activity_at', 0);
        if (Auth::viaRemember() || ($lastActivity > 0 && now()->timestamp - $lastActivity >= 1800)) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return $request->expectsJson()
                ? response()->json(['message' => 'Sesi berakhir. Silakan masuk kembali.'], 401)
                : redirect()->route('login');
        }

        if ($request->isMethod('POST') || ! in_array($request->route()?->getName(), ['workspace.updates', 'notifications.index'], true)) {
            $request->session()->put('erp_last_activity_at', now()->timestamp);
        }

        return $next($request);
    }
}
