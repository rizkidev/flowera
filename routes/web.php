<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BootstrapController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\ChunkedUploadController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\GoogleAuthController;
use App\Http\Controllers\GroupController;
use App\Http\Controllers\IntegrationApiKeyController;
use App\Http\Controllers\MyMuseController;
use App\Http\Controllers\OpenAiCompatibleController;
use App\Http\Controllers\MuseAppPairingController;
use App\Http\Controllers\MuseWorkerController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\PwaController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SupportController;
use App\Http\Controllers\TokenTrackerController;
use App\Http\Controllers\WorkerAdminController;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;

// Attachments & avatars: web login OR approved worker Bearer token,
// path must stay inside storage/app/public, message attachments only
// for conversation participants, MIME sniffed server-side,
// scriptable types download. Workers often receive /media URLs in
// payloads, so their token must work here too, not only on the
// /api/worker/.../attachment endpoint.
$servePublicFile = function (\Illuminate\Http\Request $request, string $path) {
    $userId = $request->user()?->id;
    if (! $userId && preg_match('/^Bearer\s+(.+)$/i', $request->header('Authorization', ''), $m)) {
        $worker = \App\Models\MuseWorker::where('status', 'approved')
            ->where('report_token_hash', hash('sha256', trim($m[1])))
            ->first();
        if (! $worker) {
            abort(401);
        }
        $userId = (int) $worker->flowera_user_id;
    }
    if (! $userId) {
        return redirect()->route('login');
    }
    $base = realpath(storage_path('app/public'));
    abort_unless($base !== false, 404);
    $fullPath = realpath($base . DIRECTORY_SEPARATOR . ltrim(str_replace('\\', '/', $path), '/'));
    abort_unless($fullPath !== false && is_file($fullPath), 404);
    abort_unless(str_starts_with($fullPath, $base . DIRECTORY_SEPARATOR), 404);

    $relative = str_replace(DIRECTORY_SEPARATOR, '/', substr($fullPath, strlen($base) + 1));
    $message = \App\Models\Message::where('attachment_path', $relative)->first();
    if ($message) {
        abort_unless(
            $message->conversation->participants()->where('users.id', $userId)->exists(),
            403
        );
        // Shared chat files live 7 days; refuse even if the daily
        // prune has not physically deleted the file yet. Avatars
        // never match a message, so they are unaffected.
        abort_if($message->attachmentExpired(), 410);
    } elseif (! str_starts_with($relative, 'avatars/')) {
        // Unmapped files are not public; avatars are the only shared assets.
        abort(404);
    }

    // Magic-byte detection: hosting libmagic may report WebP as
    // octet-stream, which would force a download instead of inline.
    $mime = \App\Services\AttachmentMime::detect($fullPath, $message?->attachment_name ?? $relative);
    $dangerous = \App\Services\UploadGuard::isDangerousMime($mime);
    $isMedia = ! $dangerous && (str_starts_with($mime, 'image/')
        || str_starts_with($mime, 'video/') || str_starts_with($mime, 'audio/'));
    $headers = [
        // Avatars are immutable (random stored names): let the phone
        // cache them privately so lists/headers don't refetch.
        'Cache-Control' => str_starts_with($relative, 'avatars/')
            ? 'private, max-age=86400'
            : 'private, no-store',
        'Content-Type' => $dangerous ? 'application/octet-stream' : $mime,
        'X-Content-Type-Options' => 'nosniff',
        'Content-Security-Policy' => "default-src 'none'; sandbox",
    ];

    return $isMedia
        ? response()->file($fullPath, $headers)
        : response()->download($fullPath, basename($fullPath), $headers);
};

Route::group([], function () use ($servePublicFile) {
    Route::get('/media/{path}', $servePublicFile)->where('path', '.*');
    Route::get('/storage/{path}', $servePublicFile)->where('path', '.*');
});

// PWA icons at the exact sizes the manifest declares (192/512/
// maskable, 180 for Apple touch icon), generated from the master logo.
Route::get('/pwa/icon-{size}.png', [PwaController::class, 'icon'])
    ->where('size', '180|192|512')->name('pwa.icon');
Route::get('/pwa/icon-{size}-maskable.png', fn (int $size) => app(PwaController::class)->icon($size, true))
    ->where('size', '512')->name('pwa.icon.maskable');

Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('chat.index')
        : redirect()->route('login');
});

Route::get('/panduan-muse', fn () => view('panduan-muse'))->name('panduan-muse');

Route::get('/aplikasi', fn () => view('aplikasi'))->name('aplikasi');

Route::get('/dokumentasi-api', [IntegrationApiKeyController::class, 'docs'])->name('dokumentasi-api');

// OpenAI-compatible API served by Flowera itself. Base URL:
// https://flowera.rizkipanel.com/v1 — a model is an approved Muse
// worker (slug name, e.g. anto-general-manager) in the key owner's
// workspace. Bearer integration key, no CSRF, rate-limited.
Route::get('/v1/models', [OpenAiCompatibleController::class, 'models'])
    ->middleware('throttle:60,1')->name('v1.models');
Route::post('/v1/chat/completions', [OpenAiCompatibleController::class, 'chatCompletions'])
    ->middleware('throttle:20,1')
    ->withoutMiddleware([PreventRequestForgery::class])
    ->name('v1.chat.completions');

// Live chat support (Anto General Manager as CS agent). Users and
// guests only ever see their own tickets; guest tickets are bound
// to a hashed session token. Rate-limited against spam.
Route::get('/support', [SupportController::class, 'index'])->name('support.index');
Route::post('/support', [SupportController::class, 'store'])->middleware('throttle:10,1')->name('support.store');
Route::get('/support/{ticket}', [SupportController::class, 'show'])->name('support.show');
Route::post('/support/{ticket}/reply', [SupportController::class, 'reply'])->middleware('throttle:30,1')->name('support.reply');
Route::get('/support/{ticket}/poll', [SupportController::class, 'poll'])->middleware('throttle:120,1')->name('support.poll');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1')->name('login.submit');

    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:5,1')->name('register.submit');

    Route::get('/auth/google', [GoogleAuthController::class, 'redirect'])->name('auth.google');
    Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback'])->name('auth.google.callback');

    Route::get('/forgot-password', [AuthController::class, 'showForgotPassword'])->name('password.request');
    Route::post('/forgot-password', [AuthController::class, 'sendResetLink'])->middleware('throttle:5,1')->name('password.email');

    Route::get('/reset-password/{token}', [AuthController::class, 'showResetPassword'])->name('password.reset');
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:10,1')->name('password.update');
});

Route::post('/api/token-tracker/report', [TokenTrackerController::class, 'report'])
    ->withoutMiddleware([PreventRequestForgery::class])
    ->name('api.token-tracker.report');

Route::post('/api/workers/register', [MuseWorkerController::class, 'register'])
    ->withoutMiddleware([PreventRequestForgery::class])
    ->name('api.workers.register');

Route::post('/api/workers/pair', [MuseWorkerController::class, 'pair'])
    ->withoutMiddleware([PreventRequestForgery::class])
    ->name('api.workers.pair');

// Local OpenAI app pairing: the app has no credential yet, so start
// and poll are public but rate-limited; only hashes of the code and
// device secret are stored, and the worker token is handed out once
// after a co-admin approves the code via the admin API below.
Route::post('/api/muse-app/pairings/start', [MuseAppPairingController::class, 'start'])
    ->middleware('throttle:10,1')
    ->withoutMiddleware([PreventRequestForgery::class])
    ->name('api.muse-app.pairings.start');

Route::post('/api/muse-app/pairings/poll', [MuseAppPairingController::class, 'poll'])
    ->middleware('throttle:120,1')
    ->withoutMiddleware([PreventRequestForgery::class])
    ->name('api.muse-app.pairings.poll');

Route::get('/api/worker/conversations', [MuseWorkerController::class, 'conversations'])
    ->name('api.worker.conversations.index');

Route::post('/api/worker/conversations', [MuseWorkerController::class, 'createOrGetConversation'])
    ->withoutMiddleware([PreventRequestForgery::class])
    ->name('api.worker.conversations.store');

Route::get('/api/worker/conversations/{conversation}/messages', [MuseWorkerController::class, 'getMessages'])
    ->name('api.worker.messages.index');

Route::get('/api/worker/conversations/{conversation}/messages/{message}/attachment', [MuseWorkerController::class, 'downloadAttachment'])
    ->middleware('throttle:120,1')
    ->name('api.worker.messages.attachment');

Route::post('/api/worker/conversations/{conversation}/messages', [MuseWorkerController::class, 'sendMessage'])
    ->withoutMiddleware([PreventRequestForgery::class])
    ->name('api.worker.messages.store');

Route::post('/api/worker/heartbeat', [MuseWorkerController::class, 'heartbeat'])
    ->middleware('throttle:120,1')
    ->withoutMiddleware([PreventRequestForgery::class])
    ->name('api.worker.heartbeat');

Route::post('/api/worker/typing', [MuseWorkerController::class, 'typing'])
    ->middleware('throttle:120,1')
    ->withoutMiddleware([PreventRequestForgery::class])
    ->name('api.worker.typing');

Route::post('/api/worker/avatar-state', [MuseWorkerController::class, 'updateAvatarState'])
    ->middleware('throttle:60,1')
    ->withoutMiddleware([PreventRequestForgery::class])
    ->name('api.worker.avatar-state');

Route::post('/api/worker/avatar-animations', [MuseWorkerController::class, 'uploadAvatarAnimations'])
    ->middleware('throttle:30,1')
    ->withoutMiddleware([PreventRequestForgery::class])
    ->name('api.worker.avatar-animations');

Route::post('/api/worker/conversations/{conversation}/attachments', [ChunkedUploadController::class, 'workerDirectAttachment'])
    ->withoutMiddleware([PreventRequestForgery::class])
    ->name('api.worker.attachments.store');

// Worker chunked resumable upload (bearer token, no CSRF): large
// videos up to 100 GB in 512 KiB chunks, subject to hosting disk
// quota, instead of one request that dies on the PHP size limit.
Route::post('/api/worker/conversations/{conversation}/attachments/chunked/init', [ChunkedUploadController::class, 'init'])
    ->middleware('throttle:120,1')
    ->withoutMiddleware([PreventRequestForgery::class])
    ->name('api.worker.attachments.chunked.init');
Route::post('/api/worker/attachments/chunked/{uploadId}/chunk', [ChunkedUploadController::class, 'uploadChunk'])
    ->middleware('throttle:1200,1')
    ->withoutMiddleware([PreventRequestForgery::class])
    ->name('api.worker.attachments.chunked.chunk');
Route::post('/api/worker/attachments/chunked/{uploadId}/complete', [ChunkedUploadController::class, 'complete'])
    ->middleware('throttle:120,1')
    ->withoutMiddleware([PreventRequestForgery::class])
    ->name('api.worker.attachments.chunked.complete');
Route::get('/api/worker/attachments/chunked/{uploadId}/status', [ChunkedUploadController::class, 'status'])
    ->middleware('throttle:120,1')
    ->name('api.worker.attachments.chunked.status');

// Admin API for a co-admin/super-admin/founder worker (Anto),
// authenticated by the worker Bearer token, so Flowera can be
// administered entirely via chat/API without a browser. Ordinary
// workers get 403, missing/invalid tokens 401, no secrets returned
// (a raw worker API key only once, on create/rotate with confirm).
Route::middleware('throttle:60,1')
    ->withoutMiddleware([PreventRequestForgery::class])
    ->prefix('api/worker/admin')
    ->name('api.worker.admin.')
    ->group(function () {
        Route::get('/summary', [WorkerAdminController::class, 'summary'])->name('summary');

        Route::get('/users', [WorkerAdminController::class, 'users'])->name('users.index');
        Route::post('/users', [WorkerAdminController::class, 'storeUser'])->name('users.store');
        Route::get('/users/{target}', [WorkerAdminController::class, 'showUser'])->name('users.show');
        Route::patch('/users/{target}', [WorkerAdminController::class, 'updateUser'])->name('users.update');
        Route::delete('/users/{target}', [WorkerAdminController::class, 'destroyUser'])->name('users.destroy');
        Route::post('/users/{target}/approve', [WorkerAdminController::class, 'approveUser'])->name('users.approve');
        Route::post('/users/{target}/suspend', [WorkerAdminController::class, 'suspendUser'])->name('users.suspend');
        Route::post('/users/{target}/activate', [WorkerAdminController::class, 'activateUser'])->name('users.activate');
        Route::post('/users/{target}/avatar-animations', [WorkerAdminController::class, 'uploadUserAvatarAnimations'])->name('users.avatar-animations');

        Route::get('/roles', [WorkerAdminController::class, 'roles'])->name('roles.index');
        Route::post('/roles', [WorkerAdminController::class, 'storeRole'])->name('roles.store');
        Route::delete('/roles/{role}', [WorkerAdminController::class, 'destroyRole'])->name('roles.destroy');

        Route::get('/divisions', [WorkerAdminController::class, 'divisions'])->name('divisions.index');
        Route::post('/divisions', [WorkerAdminController::class, 'storeDivision'])->name('divisions.store');
        Route::delete('/divisions/{division}', [WorkerAdminController::class, 'destroyDivision'])->name('divisions.destroy');

        Route::get('/workers', [WorkerAdminController::class, 'workers'])->name('workers.index');
        Route::post('/workers', [WorkerAdminController::class, 'storeWorker'])->name('workers.store');
        Route::get('/workers/{worker}', [WorkerAdminController::class, 'showWorker'])->name('workers.show');
        Route::post('/workers/{worker}/approve', [WorkerAdminController::class, 'approveWorker'])->name('workers.approve');
        Route::post('/workers/{worker}/reject', [WorkerAdminController::class, 'rejectWorker'])->name('workers.reject');
        Route::post('/workers/{worker}/disable', [WorkerAdminController::class, 'disableWorker'])->name('workers.disable');
        Route::post('/workers/{worker}/enable', [WorkerAdminController::class, 'enableWorker'])->name('workers.enable');
        Route::delete('/workers/{worker}', [WorkerAdminController::class, 'destroyWorker'])->name('workers.destroy');
        Route::post('/workers/{worker}/regenerate-token', [WorkerAdminController::class, 'regenerateWorkerToken'])->name('workers.regenerate-token');
        Route::post('/workers/{worker}/conversations', [WorkerAdminController::class, 'assignWorkerConversation'])->name('workers.conversations.assign');
        Route::delete('/workers/{worker}/conversations/{conversation}', [WorkerAdminController::class, 'unassignWorkerConversation'])->name('workers.conversations.unassign');

        Route::post('/muse-app-pairings/approve', [WorkerAdminController::class, 'approveMuseAppPairing'])->name('muse-app-pairings.approve');
        Route::post('/muse-app-pairings/revoke', [WorkerAdminController::class, 'revokeMuseAppPairing'])->name('muse-app-pairings.revoke');

        Route::get('/conversations', [WorkerAdminController::class, 'conversations'])->name('conversations.index');
        Route::post('/conversations/group', [WorkerAdminController::class, 'storeGroup'])->name('conversations.group');
        Route::post('/conversations/private', [WorkerAdminController::class, 'storePrivateChat'])->name('conversations.private');
        Route::get('/conversations/{conversation}', [WorkerAdminController::class, 'showConversation'])->name('conversations.show');
        Route::post('/conversations/{conversation}/members', [WorkerAdminController::class, 'addMember'])->name('conversations.members.add');
        Route::patch('/conversations/{conversation}/members/{member}', [WorkerAdminController::class, 'setMemberRole'])->name('conversations.members.role');
        Route::delete('/conversations/{conversation}/members/{member}', [WorkerAdminController::class, 'removeMember'])->name('conversations.members.remove');

        Route::get('/conversations/{conversation}/messages', [WorkerAdminController::class, 'messages'])->name('messages.index');
        Route::post('/conversations/{conversation}/messages', [WorkerAdminController::class, 'storeMessage'])->name('messages.store');
        Route::delete('/messages/{message}', [WorkerAdminController::class, 'destroyMessage'])->name('messages.destroy');

        Route::get('/token-usages', [WorkerAdminController::class, 'tokenUsages'])->name('token-usages.index');
        Route::get('/activity-logs', [WorkerAdminController::class, 'activityLogs'])->name('activity-logs.index');

        // Live chat support agent API (Anto, CS only).
        Route::get('/support/tickets', [SupportController::class, 'workerIndex'])->name('support.index');
        Route::get('/support/tickets/{ticket}', [SupportController::class, 'workerShow'])->name('support.show');
        Route::post('/support/tickets/{ticket}/reply', [SupportController::class, 'workerReply'])->name('support.reply');
        Route::post('/support/tickets/{ticket}/close', [SupportController::class, 'workerClose'])->name('support.close');
    });

// Chunked Resumable Uploads (supports both session auth and Bearer worker token)
Route::post('/uploads/chunked/{conversation}/init', [ChunkedUploadController::class, 'init'])
    ->middleware('csrf.unless.bearer')
    ->name('uploads.chunked.init');
Route::post('/uploads/chunked/{uploadId}/chunk', [ChunkedUploadController::class, 'uploadChunk'])
    ->middleware(['csrf.unless.bearer', 'throttle:1200,1'])
    ->name('uploads.chunked.chunk');
Route::post('/uploads/chunked/{uploadId}/complete', [ChunkedUploadController::class, 'complete'])
    ->middleware('csrf.unless.bearer')
    ->name('uploads.chunked.complete');
Route::get('/uploads/chunked/{uploadId}/status', [ChunkedUploadController::class, 'status'])
    ->name('uploads.chunked.status');

Route::middleware(['auth', 'active'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    // Bootstrap all app data in one request
    Route::get('/api/bootstrap', [BootstrapController::class, 'index'])->name('api.bootstrap');

    // Chat
    Route::get('/chat', [ChatController::class, 'index'])->name('chat.index');
    Route::get('/chat/poll-list', [ChatController::class, 'pollList'])->name('chat.poll-list');
    Route::post('/chat/start-private', [ChatController::class, 'startPrivate'])->name('chat.start-private');
    Route::get('/chat/{conversation}', [ChatController::class, 'index'])->name('chat.show');
    Route::get('/chat/{conversation}/data', [ChatController::class, 'showJson'])->name('chat.data');
    Route::get('/chat/{conversation}/messages', [ChatController::class, 'loadOlderMessages'])->name('chat.messages.older');
    Route::post('/chat/{conversation}/messages', [ChatController::class, 'sendMessage'])->name('chat.messages.store');
    Route::post('/chat/{conversation}/read', [ChatController::class, 'markAsRead'])->name('chat.read');
    Route::post('/chat/{conversation}/delivered', [ChatController::class, 'markDelivered'])->name('chat.delivered');
    Route::post('/chat/{conversation}/typing', [ChatController::class, 'typing'])->middleware('throttle:120,1')->name('chat.typing');
    Route::get('/chat/{conversation}/poll', [ChatController::class, 'pollMessages'])->name('chat.messages.poll');
    Route::post('/chat/{conversation}/mute', [ChatController::class, 'toggleMute'])->name('chat.mute');
    Route::post('/chat/{conversation}/archive', [ChatController::class, 'toggleArchive'])->name('chat.archive');
    Route::post('/chat/{conversation}/favorite', [ChatController::class, 'toggleFavorite'])->name('chat.favorite');
    Route::post('/chat/{conversation}/unread', [ChatController::class, 'markUnread'])->name('chat.unread');
    Route::post('/chat/{conversation}/clear', [ChatController::class, 'clearChat'])->name('chat.clear');
    Route::delete('/chat/{conversation}', [ChatController::class, 'deleteChat'])->name('chat.destroy');
    Route::post('/messages/{message}/star', [ChatController::class, 'toggleStar'])->name('messages.star');

    // Web Push Subscriptions
    Route::post('/push/subscribe', [PushSubscriptionController::class, 'store'])->name('push.subscribe');
    Route::post('/push/unsubscribe', [PushSubscriptionController::class, 'destroy'])->name('push.unsubscribe');

    // Self-service Muse milik user (workspace sendiri)
    Route::get('/my-muse', [MyMuseController::class, 'index'])->name('my-muse.index');
    Route::post('/my-muse', [MyMuseController::class, 'store'])->name('my-muse.store');
    Route::post('/my-muse/{worker}/regenerate', [MyMuseController::class, 'regenerate'])->name('my-muse.regenerate');
    Route::post('/my-muse/{worker}/disable', [MyMuseController::class, 'disable'])->name('my-muse.disable');
    Route::post('/my-muse/{worker}/enable', [MyMuseController::class, 'enable'])->name('my-muse.enable');

    // Integration API keys for the Flowera OpenAI-compatible /v1 API
    Route::post('/dokumentasi-api/keys', [IntegrationApiKeyController::class, 'store'])
        ->middleware('throttle:10,1')->name('dokumentasi-api.keys.store');
    Route::post('/dokumentasi-api/keys/{key}/revoke', [IntegrationApiKeyController::class, 'revoke'])
        ->name('dokumentasi-api.keys.revoke');

    // Token Tracker
    Route::get('/token-tracker', [TokenTrackerController::class, 'index'])->name('token-tracker.index');
    Route::post('/token-tracker', [TokenTrackerController::class, 'storeManual'])->name('token-tracker.store');

    // Groups
    Route::get('/groups/create', [GroupController::class, 'create'])->name('groups.create');
    Route::post('/groups', [GroupController::class, 'store'])->name('groups.store');
    Route::get('/groups/{conversation}', [GroupController::class, 'show'])->name('groups.show');
    Route::put('/groups/{conversation}', [GroupController::class, 'update'])->name('groups.update');
    Route::post('/groups/{conversation}/members', [GroupController::class, 'addMember'])->name('groups.members.add');
    Route::post('/groups/{conversation}/members/{member}/toggle-admin', [GroupController::class, 'toggleAdmin'])->name('groups.members.toggle-admin');
    Route::delete('/groups/{conversation}/members/{member}', [GroupController::class, 'removeMember'])->name('groups.members.remove');
    Route::post('/groups/{conversation}/leave', [GroupController::class, 'leave'])->name('groups.leave');
    Route::post('/groups/{conversation}/report', [GroupController::class, 'report'])->name('groups.report');

    // Contacts
    Route::get('/contacts/{user}', [ContactController::class, 'show'])->name('contacts.show');
    Route::post('/contacts/{user}/block', [ContactController::class, 'toggleBlock'])->name('contacts.block');
    Route::post('/contacts/{user}/report', [ContactController::class, 'report'])->name('contacts.report');

    // Settings (static POST/GET routes before wildcard {tab?})
    Route::post('/settings/profile', [SettingsController::class, 'updateProfile'])->name('settings.profile');
    Route::post('/settings/account', [SettingsController::class, 'updateAccount'])->name('settings.account');
    Route::post('/settings/password', [SettingsController::class, 'updatePassword'])->name('settings.password');
    Route::get('/settings/account/download', [SettingsController::class, 'downloadAccountInfo'])->name('settings.account.download');
    Route::post('/settings/privacy', [SettingsController::class, 'updatePrivacy'])->name('settings.privacy');
    Route::post('/settings/chat', [SettingsController::class, 'updateChat'])->name('settings.chat');
    Route::post('/settings/notifications', [SettingsController::class, 'updateNotifications'])->name('settings.notifications');
    Route::post('/settings/devices', [SettingsController::class, 'linkDevice'])->name('settings.devices.link');
    Route::delete('/settings/devices/{device}', [SettingsController::class, 'disconnectDevice'])->name('settings.devices.disconnect');
    Route::post('/settings/storage', [SettingsController::class, 'updateStorage'])->name('settings.storage');
    Route::delete('/settings/storage/{message}', [SettingsController::class, 'deleteAttachment'])->name('settings.storage.delete');
    Route::post('/settings/language', [SettingsController::class, 'updateLanguage'])->name('settings.language');
    Route::get('/settings/{tab?}', [SettingsController::class, 'index'])->name('settings.index');

    // Support agent panel (founder/co-admin only, enforced in controller)
    Route::get('/admin/support', [SupportController::class, 'adminIndex'])->name('admin.support.index');
    Route::post('/admin/support/{ticket}/reply', [SupportController::class, 'adminReply'])->name('admin.support.reply');
    Route::post('/admin/support/{ticket}/close', [SupportController::class, 'adminClose'])->name('admin.support.close');

    // Admin Panel
    Route::middleware('admin')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/users', [AdminController::class, 'index'])->name('users');
        Route::post('/users', [AdminController::class, 'storeUser'])->name('users.store');
        Route::post('/users/{user}/approve', [AdminController::class, 'approveUser'])->name('users.approve');
        Route::post('/users/{user}/toggle-suspend', [AdminController::class, 'toggleSuspend'])->name('users.toggle-suspend');
        Route::post('/users/{user}/role', [AdminController::class, 'updateRole'])->name('users.role');
        Route::post('/roles', [AdminController::class, 'storeRole'])->name('roles.store');
        Route::delete('/roles/{role}', [AdminController::class, 'destroyRole'])->name('roles.destroy');
        Route::post('/divisions', [AdminController::class, 'storeDivision'])->name('divisions.store');
        Route::delete('/divisions/{division}', [AdminController::class, 'destroyDivision'])->name('divisions.destroy');

        Route::get('/muse-workers', [MuseWorkerController::class, 'index'])->name('muse-workers');
        Route::post('/muse-workers/pairing', [MuseWorkerController::class, 'createPairing'])->name('muse-workers.pairing');
        Route::post('/muse-workers/{worker}/approve', [MuseWorkerController::class, 'approve'])->name('muse-workers.approve');
        Route::post('/muse-workers/{worker}/reject', [MuseWorkerController::class, 'reject'])->name('muse-workers.reject');
        Route::post('/muse-workers/{worker}/disable', [MuseWorkerController::class, 'disable'])->name('muse-workers.disable');
        Route::post('/muse-workers/{worker}/enable', [MuseWorkerController::class, 'enable'])->name('muse-workers.enable');
        Route::post('/muse-workers/{worker}/regenerate-token', [MuseWorkerController::class, 'regenerateToken'])->name('muse-workers.regenerate-token');
        Route::post('/muse-workers/pairs/{conversation}/disable', [MuseWorkerController::class, 'disablePair'])->name('muse-workers.pairs.disable');
    });
});
