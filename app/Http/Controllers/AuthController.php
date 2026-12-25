<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\LinkedDevice;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function showLogin(): View
    {
        return view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', $credentials['email'])->first();

        if (! $user || ! $user->password || ! Hash::check($credentials['password'], $user->password)) {
            return back()
                ->withInput($request->only('email', 'remember'))
                ->withErrors(['email' => 'Email atau kata sandi tidak sesuai.']);
        }

        if ($user->status === 'pending') {
            return back()
                ->withInput($request->only('email'))
                ->withErrors(['email' => 'Akun Anda masih menunggu verifikasi Admin Divisi.']);
        }

        if ($user->status === 'suspended') {
            return back()
                ->withInput($request->only('email'))
                ->withErrors(['email' => 'Akun Anda sedang ditangguhkan. Hubungi Admin IT perusahaan.']);
        }

        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        $user->forceFill([
            'is_online' => true,
            'last_seen_at' => now(),
        ])->save();

        LinkedDevice::updateOrCreate(
            ['user_id' => $user->id, 'device_name' => $this->detectDeviceName($request)],
            [
                'device_type' => 'browser',
                'ip_address' => $request->ip(),
                'is_active' => true,
                'last_active_at' => now(),
            ]
        );

        ActivityLog::record($user, 'masuk ke Flow Era', 'IP ' . $request->ip());

        return redirect()->intended(route('chat.index'));
    }

    public function showRegister(): View
    {
        return view('auth.register');
    }

    public function register(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'job_title' => ['required', 'string', 'max:80'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'division' => 'Pribadi',
            'job_title' => $data['job_title'],
            'password' => Hash::make($data['password']),
            'role' => 'owner',
            'status' => 'aktif',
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
        ActivityLog::record($user, 'mendaftar akun publik', 'Workspace sendiri');
        Auth::login($user);
        $request->session()->regenerate();
        return redirect()->route('chat.index')->with('status', 'Akun dan workspace Anda siap. Hubungkan Muse Anda di menu Muse Saya.');
    }

    public function showForgotPassword(): View
    {
        return view('auth.forgot-password');
    }

    public function sendResetLink(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
        ]);

        // Always answer the same way, whether or not the email exists,
        // so this endpoint cannot be used to enumerate accounts.
        $user = User::where('email', $data['email'])->first();
        $resetUrl = null;

        if ($user) {
            $token = Str::random(64);

            DB::table('password_reset_tokens')->updateOrInsert(
                ['email' => $user->email],
                ['token' => Hash::make($token), 'created_at' => now()]
            );

            ActivityLog::record($user, 'meminta tautan reset kata sandi', 'Berlaku 15 menit');

            $resetUrl = route('password.reset', ['token' => $token, 'email' => $user->email]);

            // Actually deliver the link when a real mailer is configured.
            if (! in_array(config('mail.default'), ['log', 'array', null], true)) {
                try {
                    Mail::raw(
                        "Halo {$user->name},\n\nKlik tautan berikut untuk mengatur ulang kata sandi FlowEra Anda (berlaku 15 menit):\n{$resetUrl}\n\nAbaikan email ini bila Anda tidak memintanya.",
                        fn ($mail) => $mail->to($user->email)->subject('Reset Kata Sandi FlowEra')
                    );
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        }

        return back()->with([
            'status' => 'Bila email terdaftar, tautan reset kata sandi telah dikirim (berlaku 15 menit).',
            'reset_url' => app()->environment('local') ? $resetUrl : null,
        ]);
    }

    public function showResetPassword(Request $request, string $token): View
    {
        return view('auth.reset-password', [
            'token' => $token,
            'email' => $request->query('email', ''),
        ]);
    }

    public function resetPassword(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $record = DB::table('password_reset_tokens')->where('email', $data['email'])->first();

        if (! $record || ! Hash::check($data['token'], $record->token)) {
            return back()->withErrors(['email' => 'Token reset kata sandi tidak valid atau sudah digunakan.']);
        }

        if (now()->diffInMinutes($record->created_at) > 15) {
            return back()->withErrors(['email' => 'Tautan reset kata sandi sudah kedaluwarsa (lebih dari 15 menit).']);
        }

        $user = User::where('email', $data['email'])->firstOrFail();
        $user->update(['password' => Hash::make($data['password'])]);

        DB::table('password_reset_tokens')->where('email', $data['email'])->delete();

        ActivityLog::record($user, 'melakukan reset kata sandi', 'Terverifikasi email');

        return redirect()->route('login')->with('status', 'Kata sandi berhasil diperbarui. Silakan masuk dengan kata sandi baru.');
    }

    public function logout(Request $request): RedirectResponse
    {
        $user = $request->user();
        if ($user) {
            $user->forceFill([
                'is_online' => false,
                'last_seen_at' => now(),
            ])->saveQuietly();
            ActivityLog::record($user, 'keluar dari Flow Era', 'Sesi diakhiri');
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', 'Anda telah keluar dari Flow Era.');
    }

    private function detectDeviceName(Request $request): string
    {
        $ua = $request->userAgent() ?? '';
        $browser = str_contains($ua, 'Firefox') ? 'Firefox' : (str_contains($ua, 'Edg') ? 'Edge' : (str_contains($ua, 'Chrome') ? 'Google Chrome' : 'Web Browser'));
        $os = str_contains($ua, 'Windows') ? 'Windows' : (str_contains($ua, 'Mac') ? 'macOS' : (str_contains($ua, 'Android') ? 'Android' : 'Linux'));

        return "{$browser} ({$os})";
    }
}
