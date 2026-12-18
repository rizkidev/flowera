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
            $user->forceFill(['is_online' => true, 'last_seen_at' => now()])->saveQuietly();
            app()->setLocale($user->getOrCreateSettings()->language ?? 'id');
        }

        return $next($request);
    }
}
