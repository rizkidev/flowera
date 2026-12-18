<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->status !== 'aktif') {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            $msg = $user->status === 'suspended'
                ? 'Akun Anda sedang ditangguhkan oleh Admin.'
                : 'Akun Anda masih menunggu persetujuan Admin.';

            return redirect()->route('login')->withErrors(['email' => $msg]);
        }

        if ($user) {
            // Throttle presence writes: at most once per 60s per session,
            // instead of a DB write + settings query on every request.
            $now = now()->timestamp;
            $lastTouch = (int) $request->session()->get('flowera_presence_touched_at', 0);
            if ($now - $lastTouch >= 60 || ! $user->is_online) {
                $user->forceFill(['is_online' => true, 'last_seen_at' => now()])->saveQuietly();
                $request->session()->put('flowera_presence_touched_at', $now);
            }
            $locale = $request->session()->get('flowera_locale');
            if (! is_string($locale) || $locale === '') {
                $locale = $user->getOrCreateSettings()->language ?? 'id';
                $request->session()->put('flowera_locale', $locale);
            }
            app()->setLocale($locale);
        }

        return $next($request);
    }
}
