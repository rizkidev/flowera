<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\LinkedDevice;
use App\Models\Message;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public const TABS = [
        'profil',
        'akun',
        'privasi',
        'chat',
        'notifikasi',
        'perangkat',
        'penyimpanan',
        'bahasa',
        'bantuan',
    ];

    public function index(Request $request, ?string $tab = null): View
    {
        $hasExplicitTab = $tab !== null;
        if (! in_array($tab, self::TABS, true)) {
            $tab = 'profil';
        }

        $user = $request->user();
        $settings = $user->getOrCreateSettings();

        $linkedDevices = $user->linkedDevices()->orderByDesc('last_active_at')->take(50)->get();
        $blockedUsers = $user->blockedUsers()->with('blockedUser')->take(100)->get();

        $userAttachments = Message::where('sender_id', $user->id)
            ->whereNotNull('attachment_path')
            ->where('created_at', '>', \App\Services\AttachmentRetention::cutoff())
            ->latest('id')
            ->take(100)
            ->get();

        $totalStorageBytes = (int) Message::where('sender_id', $user->id)
            ->whereNotNull('attachment_path')->sum('attachment_size');

        return view('settings.index', [
            'user' => $user,
            'settings' => $settings,
            'activeTab' => $tab,
            'hasExplicitTab' => $hasExplicitTab,
            'linkedDevices' => $linkedDevices,
            'blockedUsers' => $blockedUsers,
            'userAttachments' => $userAttachments,
            'totalStorageBytes' => $totalStorageBytes,
        ]);
    }

    public function updateProfile(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'job_title' => ['nullable', 'string', 'max:100'],
            'bio' => ['nullable', 'string', 'max:500'],
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png,gif,webp', 'max:2048'],
        ]);

        if ($request->hasFile('avatar')
            && \App\Services\UploadGuard::fileError(
                $request->file('avatar')->getRealPath() ?: '',
                $request->file('avatar')->getClientOriginalName()
            )) {
            return redirect()->back()->withErrors([
                'avatar' => 'File ditolak: format executable/script tidak diizinkan di Flowera.',
            ]);
        }

        if ($request->hasFile('avatar')) {
            if ($user->avatar_path) {
                Storage::disk('public')->delete($user->avatar_path);
            }
            $user->avatar_path = $request->file('avatar')->store('avatars', 'public');
        }

        $user->name = $data['name'];
        $user->job_title = $data['job_title'] ?? $user->job_title;
        $user->bio = $data['bio'] ?? $user->bio;
        $user->save();

        return redirect()->route('settings.index', 'profil')->with('status', 'Profil berhasil disimpan.');
    }

    public function updateAccount(Request $request): RedirectResponse
    {
        $user = $request->user();
        $settings = $user->getOrCreateSettings();

        $data = $request->validate([
            'email' => ['nullable', 'email', 'max:150', 'unique:users,email,' . $user->id],
            'security_notifications' => ['nullable', 'boolean'],
            'two_factor_enabled' => ['nullable', 'boolean'],
            'two_factor_pin' => ['nullable', 'digits:6'],
            'recovery_email' => ['nullable', 'email', 'max:150'],
        ]);

        if (! empty($data['email']) && $data['email'] !== $user->email) {
            $user->update(['email' => $data['email']]);
            ActivityLog::record($user, 'memperbarui email kantor', $data['email']);
        }

        $settings->update([
            'security_notifications' => $request->boolean('security_notifications'),
            'two_factor_enabled' => $request->boolean('two_factor_enabled'),
            'two_factor_pin' => ! empty($data['two_factor_pin']) ? Hash::make($data['two_factor_pin']) : $settings->two_factor_pin,
            'recovery_email' => $data['recovery_email'] ?? $settings->recovery_email,
        ]);

        return redirect()->route('settings.index', 'akun')->with('status', 'Pengaturan akun & keamanan diperbarui.');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $user = $request->user();
        $user->update([
            'password' => Hash::make($data['password']),
        ]);

        ActivityLog::record($user, 'mengubah kata sandi akun');

        return redirect()->route('settings.index', 'akun')->with('status', 'Kata sandi berhasil diubah.');
    }

    public function downloadAccountInfo(Request $request): Response
    {
        $user = $request->user();
        $payload = [
            'exported_at' => now()->toIso8601String(),
            'user' => [
                'name' => $user->name,
                'email' => $user->email,
                'division' => $user->division,
                'job_title' => $user->job_title,
                'role' => $user->role,
                'status' => $user->status,
            ],
            'settings' => collect($user->getOrCreateSettings()->toArray())->except(['two_factor_pin'])->all(),
            'linked_devices' => $user->linkedDevices()->get(['device_name', 'device_type', 'ip_address', 'last_active_at'])->toArray(),
        ];

        $json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

        return response($json, 200, [
            'Content-Type' => 'application/json',
            'Content-Disposition' => 'attachment; filename="flowera-account-info.json"',
        ]);
    }

    public function updatePrivacy(Request $request): RedirectResponse
    {
        $settings = $request->user()->getOrCreateSettings();

        $data = $request->validate([
            'last_seen_visibility' => ['required', 'in:all,division,nobody'],
            'default_disappearing_timer' => ['required', 'in:off,24h,7d,90d'],
        ]);

        $settings->update([
            'last_seen_visibility' => $data['last_seen_visibility'],
            'read_receipts' => $request->boolean('read_receipts'),
            'default_disappearing_timer' => $data['default_disappearing_timer'],
        ]);

        return redirect()->route('settings.index', 'privasi')->with('status', 'Pengaturan privasi disimpan.');
    }

    public function updateChat(Request $request): RedirectResponse
    {
        $settings = $request->user()->getOrCreateSettings();

        if ($request->input('action') === 'backup') {
            $settings->update(['last_backup_at' => now()]);
            return redirect()->route('settings.index', 'chat')->with('status', 'Cadangan chat perusahaan berhasil dibuat.');
        }

        $data = $request->validate([
            'theme' => ['required', 'in:light_blue,dark'],
        ]);

        $settings->update([
            'theme' => $data['theme'],
            'enter_to_send' => $request->boolean('enter_to_send'),
        ]);

        return redirect()->route('settings.index', 'chat')->with('status', 'Pengaturan chat & tema disimpan.');
    }

    public function updateNotifications(Request $request): RedirectResponse
    {
        $settings = $request->user()->getOrCreateSettings();
        $data = $request->validate([
            'notification_sound_type' => ['nullable', 'in:chime,pop,bell,droplet,marimba,ding'],
        ]);

        $settings->update([
            'popup_notifications' => $request->boolean('popup_notifications'),
            'notification_sound' => $request->boolean('notification_sound'),
            'notification_sound_type' => $data['notification_sound_type'] ?? ($settings->notification_sound_type ?? 'chime'),
            'pwa_installed' => $request->boolean('pwa_installed', $settings->pwa_installed),
        ]);

        return redirect()->route('settings.index', 'notifikasi')->with('status', 'Pengaturan notifikasi & PWA diperbarui.');
    }

    public function linkDevice(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'device_name' => ['required', 'string', 'max:120'],
            'device_type' => ['required', 'in:pwa_desktop,browser,mobile'],
        ]);

        $user = $request->user();
        LinkedDevice::create([
            'user_id' => $user->id,
            'device_name' => $data['device_name'],
            'device_type' => $data['device_type'],
            'ip_address' => $request->ip(),
            'is_active' => true,
            'last_active_at' => now(),
        ]);

        ActivityLog::record($user, "menautkan perangkat {$data['device_name']}", 'IP ' . $request->ip());

        return redirect()->route('settings.index', 'perangkat')->with('status', 'Perangkat baru berhasil ditautkan.');
    }

    public function disconnectDevice(Request $request, LinkedDevice $device): RedirectResponse
    {
        abort_unless($device->user_id === $request->user()->id, 403);
        $name = $device->device_name;
        $device->delete();

        ActivityLog::record($request->user(), "memutuskan perangkat {$name}");

        return redirect()->route('settings.index', 'perangkat')->with('status', "Perangkat {$name} telah diputuskan.");
    }

    public function updateStorage(Request $request): RedirectResponse
    {
        $settings = $request->user()->getOrCreateSettings();
        $settings->update([
            'auto_download_wifi' => $request->boolean('auto_download_wifi'),
        ]);

        return redirect()->route('settings.index', 'penyimpanan')->with('status', 'Pengaturan penyimpanan dan data disimpan.');
    }

    public function deleteAttachment(Request $request, Message $message): RedirectResponse
    {
        abort_unless($message->sender_id === $request->user()->id, 403);

        if ($message->attachment_path) {
            Storage::disk('public')->delete($message->attachment_path);
        }

        $message->update([
            'attachment_path' => null,
            'attachment_name' => null,
            'attachment_type' => null,
            'attachment_size' => null,
            'body' => $message->body ?: '[Lampiran dihapus oleh pengirim]',
        ]);

        return redirect()->route('settings.index', 'penyimpanan')->with('status', 'File lampiran dihapus.');
    }

    public function updateLanguage(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'language' => ['required', 'in:id,en'],
        ]);

        $request->user()->getOrCreateSettings()->update(['language' => $data['language']]);
        app()->setLocale($data['language']);
        $request->session()->put('flowera_locale', $data['language']);

        return redirect()->route('settings.index', 'bahasa')->with('status', 'Bahasa aplikasi diperbarui.');
    }
}
