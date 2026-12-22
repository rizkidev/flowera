<?php
namespace App\Http\Controllers;
use App\Models\ActivityLog;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class GoogleAuthController extends Controller
{
    public static function configured(): bool
    {
        return filled(config('services.google.client_id')) && filled(config('services.google.client_secret'));
    }
    public function redirect(Request $request): RedirectResponse
    {
        if (! self::configured()) {
            return redirect()->route('login')->withErrors(['email' => 'Login Google belum diatur admin.']);
        }
        $state = Str::random(40);
        $request->session()->put('google_oauth_state', $state);
        $query = http_build_query([
            'client_id' => config('services.google.client_id'),
            'redirect_uri' => config('services.google.redirect'),
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $state,
            'prompt' => 'select_account',
        ]);
        return redirect()->away('https://accounts.google.com/o/oauth2/v2/auth?' . $query);
    }
    public function callback(Request $request): RedirectResponse
    {
        if (! self::configured()) {
            return redirect()->route('login')->withErrors(['email' => 'Login Google belum diatur admin.']);
        }
        $state = (string) $request->query('state', '');
        abort_unless($state !== '' && hash_equals((string) $request->session()->pull('google_oauth_state', ''), $state), 403);
        $code = (string) $request->query('code', '');
        if ($code === '') return redirect()->route('login')->withErrors(['email' => 'Login Google dibatalkan.']);
        $token = Http::asForm()->post('https://oauth2.googleapis.com/token', [
            'code' => $code,
            'client_id' => config('services.google.client_id'),
            'client_secret' => config('services.google.client_secret'),
            'redirect_uri' => config('services.google.redirect'),
            'grant_type' => 'authorization_code',
        ]);
        if (! $token->successful() || ! $token->json('access_token')) {
            return redirect()->route('login')->withErrors(['email' => 'Login Google gagal. Coba lagi.']);
        }
        $info = Http::withToken($token->json('access_token'))
            ->get('https://openidconnect.googleapis.com/v1/userinfo');
        $data = $info->json() ?? [];
        $email = strtolower(trim((string) ($data['email'] ?? '')));
        $googleId = (string) ($data['sub'] ?? '');
        if (! $info->successful() || $email === '' || $googleId === '' || empty($data['email_verified'])) {
            return redirect()->route('login')->withErrors(['email' => 'Email Google belum terverifikasi.']);
        }
        $user = User::where('google_id', $googleId)->first() ?? User::where('email', $email)->first();
        if ($user && $user->status === 'suspended') {
            return redirect()->route('login')->withErrors(['email' => 'Akun Anda sedang ditangguhkan.']);
        }
        if (! $user) {
            $user = User::create([
                'name' => $data['name'] ?? Str::before($email, '@'),
                'email' => $email,
                'google_id' => $googleId,
                'password' => null,
                'division' => 'Pribadi',
                'job_title' => 'Owner',
                'role' => 'owner',
                'status' => 'aktif',
                'email_verified_at' => now(),
                'is_online' => true,
                'last_seen_at' => now(),
            ]);
            $workspace = Workspace::create([
                'name' => 'Workspace ' . $user->name,
                'slug' => 'ws-' . $user->id . '-' . Str::lower(Str::random(6)),
                'owner_user_id' => $user->id,
            ]);
            $user->forceFill(['workspace_id' => $workspace->id])->save();
            $user->getOrCreateSettings();
        } else {
            $user->forceFill([
                'google_id' => $googleId,
                'email_verified_at' => $user->email_verified_at ?? now(),
                'status' => $user->status === 'pending' ? 'aktif' : $user->status,
                'is_online' => true,
                'last_seen_at' => now(),
            ])->save();
            $user->ensureWorkspace();
            $user->getOrCreateSettings();
        }
        Auth::login($user, true);
        $request->session()->regenerate();
        ActivityLog::record($user, 'masuk dengan Google', 'IP ' . $request->ip());
        return redirect()->intended(route('chat.index'));
    }
}
