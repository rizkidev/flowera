<?php

namespace App\Http\Controllers;

use App\Events\AvatarStateChanged;
use App\Events\MessageSent;
use App\Services\AvatarAnimations;
use App\Services\MessageAlbum;
use App\Services\MessageMentions;
use App\Services\MessageReceipts;
use App\Services\WorkerPresence;
use App\Services\WorkerPrivateChats;
use App\Models\ActivityLog;
use App\Models\Conversation;
use App\Models\Division;
use App\Models\Message;
use App\Models\MuseAppPairing;
use App\Models\MuseWorker;
use App\Models\Role;
use App\Models\TokenUsage;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Admin API for an approved Muse worker whose Flowera user holds
 * co_admin / super_admin / founder, so Anto General Manager can help
 * Pak Riza administer Flowera entirely via chat/API, no browser.
 * Ordinary workers are rejected (403); no token is rejected (401).
 *
 * Never returns password hashes, worker token hashes, pairing-code
 * hashes, PINs, sessions, or secrets. A raw worker API key is returned
 * exactly once, only when it is newly created/rotated with explicit
 * confirmation, and is never written to the activity log.
 * Chat participant authorization for ordinary users is untouched.
 */
class WorkerAdminController extends Controller
{
    private const ADMIN_ROLES = ['co_admin', 'super_admin', 'founder'];

    /** Tombstone user that inherits group messages of deleted users
     *  so group history survives a permanent deletion. */
    private const DELETED_USER_EMAIL = User::DELETED_USER_EMAIL;

    // ------------------------------------------------------------------
    // Summary
    // ------------------------------------------------------------------

    public function summary(Request $request): JsonResponse
    {
        [$worker, $user, $error] = $this->guard($request);
        if ($error) {
            return $error;
        }

        $workers = Schema::hasTable('muse_workers')
            ? MuseWorker::query()->orderBy('name')->get()
            : collect();

        $onlineCutoff = WorkerPresence::cutoff();

        $this->log($user, 'membaca ringkasan admin lewat API pekerja (co-admin)');

        return $this->json([
            'ok' => true,
            'as' => $this->actorPayload($worker, $user),
            'counts' => [
                'users' => User::visible()->count(),
                'pending_users' => User::visible()->where('status', 'pending')->count(),
                'suspended_users' => User::visible()->where('status', 'suspended')->count(),
                'online_users' => User::visible()->where('status', 'aktif')->get()->where('is_online', true)->count(),
                'workers' => $workers->count(),
                'workers_approved' => $workers->where('status', 'approved')->count(),
                'workers_pending' => $workers->where('status', 'pending')->count(),
                'workers_online' => $workers->where('is_online', true)->count(),
                'conversations' => Conversation::count(),
                'groups' => Conversation::where('type', 'group')->count(),
                'private_chats' => Conversation::where('type', 'private')->count(),
                'messages' => Message::count(),
            ],
            'workers' => $workers->map(fn (MuseWorker $w) => $this->workerPayload($w))->values(),
            'divisions' => Schema::hasTable('divisions')
                ? Division::orderBy('name')->get(['id', 'name'])
                : collect(),
            'roles' => Schema::hasTable('roles')
                ? Role::orderBy('name')->get(['id', 'slug', 'name', 'description', 'is_system'])
                : collect(),
            'token_usages_latest' => $this->latestTokenUsages(),
        ]);
    }

    // ------------------------------------------------------------------
    // Users
    // ------------------------------------------------------------------

    public function users(Request $request): JsonResponse
    {
        [, $user, $error] = $this->guard($request);
        if ($error) {
            return $error;
        }

        $query = User::visible()->orderBy('name');
        if ($search = trim((string) $request->query('search', ''))) {
            $query->where(fn (Builder $q) => $q
                ->where('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")
                ->orWhere('division', 'like', "%{$search}%"));
        }
        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }
        if ($role = $request->query('role')) {
            $query->where('role', $role);
        }

        $this->log($user, 'membaca daftar pengguna lewat API admin');

        return $this->paginated($request, $query, fn (User $u) => $this->userPayload($u), 'users');
    }

    public function showUser(Request $request, User $target): JsonResponse
    {
        [, $user, $error] = $this->guard($request);
        if ($error) {
            return $error;
        }

        $this->log($user, "membaca detail pengguna {$target->name} lewat API admin");

        return $this->json(['ok' => true, 'user' => $this->userPayload($target, detailed: true)]);
    }

    public function storeUser(Request $request): JsonResponse
    {
        [, $user, $error] = $this->guard($request);
        if ($error) {
            return $error;
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'division' => ['required', 'string', 'max:80'],
            'job_title' => ['nullable', 'string', 'max:100'],
            'role' => ['required', 'string', Rule::exists('roles', 'slug')],
            'status' => ['nullable', Rule::in(['aktif', 'pending', 'suspended'])],
            'password' => ['required', 'string', 'min:8', 'max:200'],
        ]);

        $newUser = User::create([
            'workspace_id' => $user->workspace_id,
            'name' => $data['name'],
            'email' => $data['email'],
            'division' => $data['division'],
            'job_title' => $data['job_title'] ?? 'Staff ' . $data['division'],
            'role' => $data['role'],
            'status' => $data['status'] ?? 'aktif',
            'password' => Hash::make($data['password']),
            'email_verified_at' => now(),
        ]);
        $newUser->getOrCreateSettings();

        $this->log($user, "menambahkan pengguna baru {$newUser->name} lewat API admin", "Role: {$newUser->role_label}");

        return $this->json(['ok' => true, 'user' => $this->userPayload($newUser)], 201);
    }

    public function approveUser(Request $request, User $target): JsonResponse
    {
        [, $user, $error] = $this->guard($request);
        if ($error) {
            return $error;
        }

        $target->update([
            'status' => 'aktif',
            'email_verified_at' => $target->email_verified_at ?? now(),
        ]);

        $this->log($user, "menyetujui akun {$target->name} lewat API admin", 'Status: Aktif');

        return $this->json(['ok' => true, 'user' => $this->userPayload($target->fresh())]);
    }

    public function suspendUser(Request $request, User $target): JsonResponse
    {
        return $this->setUserSuspended($request, $target, true);
    }

    public function activateUser(Request $request, User $target): JsonResponse
    {
        return $this->setUserSuspended($request, $target, false);
    }

    /**
     * Upload animated-avatar files per state (idle/working/building/
     * waking/milestone), multipart fields named by state, WebP/GIF
     * max 2 MB each. Syncs avatar_path when the uploaded state is the
     * active one or idle, then broadcasts so open pages swap live.
     */
    public function uploadUserAvatarAnimations(Request $request, User $target): JsonResponse
    {
        [, $user, $error] = $this->guard($request);
        if ($error) {
            return $error;
        }

        $uploadedStates = AvatarAnimations::storeFromRequest($request, $target);
        if ($uploadedStates === null) {
            return $this->fail('Tidak ada file animasi avatar yang diunggah. Kirim field idle/working/building/waking/milestone.', 422);
        }

        $this->log($user, "mengunggah animasi avatar {$target->name} lewat API admin", 'State: ' . implode(', ', $uploadedStates));

        return $this->json([
            'ok' => true,
            'user' => $this->userPayload($target, true),
            'uploaded_states' => $uploadedStates,
        ]);
    }


    /**
     * Permanently delete a user (and its Muse worker, if any) so the
     * name/email can be recruited again. Requires confirm=true.
     * Private chats with the user are deleted; group messages are
     * kept under a "Pengguna Terhapus" tombstone sender.
     */
    public function destroyUser(Request $request, User $target): JsonResponse
    {
        [, $user, $error] = $this->guard($request);
        if ($error) {
            return $error;
        }

        return $this->deleteUserPermanently($request, $user, $target);
    }

    private function setUserSuspended(Request $request, User $target, bool $suspend): JsonResponse
    {
        [, $user, $error] = $this->guard($request);
        if ($error) {
            return $error;
        }
        if ($suspend && $target->id === $user->id) {
            return $this->fail('Anda tidak dapat menangguhkan akun Anda sendiri.', 422);
        }

        $target->update([
            'status' => $suspend ? 'suspended' : 'aktif',
            'is_online' => $suspend ? false : $target->is_online,
        ]);

        $this->log($user, ($suspend ? "menangguhkan akun {$target->name}" : "mengaktifkan kembali akun {$target->name}") . ' lewat API admin');

        return $this->json(['ok' => true, 'user' => $this->userPayload($target->fresh())]);
    }

    public function updateUser(Request $request, User $target): JsonResponse
    {
        [, $user, $error] = $this->guard($request);
        if ($error) {
            return $error;
        }

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'role' => ['sometimes', 'string', Rule::exists('roles', 'slug')],
            'division' => ['sometimes', 'string', 'max:80'],
            'job_title' => ['sometimes', 'nullable', 'string', 'max:100'],
            'status' => ['sometimes', Rule::in(['aktif', 'pending', 'suspended'])],
        ]);
        if ($data === []) {
            return $this->fail('Tidak ada field yang diubah.', 422);
        }
        if ($target->id === $user->id
            && ((isset($data['role']) && ! in_array($data['role'], self::ADMIN_ROLES, true))
                || (isset($data['status']) && $data['status'] !== 'aktif'))) {
            return $this->fail('Anda tidak dapat menurunkan role atau menonaktifkan akun co-admin Anda sendiri lewat API.', 422);
        }

        $target->update($data);

        $this->log($user, "mengubah pengguna {$target->name} lewat API admin", 'Field: ' . implode(', ', array_keys($data)));

        return $this->json(['ok' => true, 'user' => $this->userPayload($target->fresh())]);
    }

    // ------------------------------------------------------------------
    // Roles & divisions
    // ------------------------------------------------------------------

    public function roles(Request $request): JsonResponse
    {
        [, $user, $error] = $this->guard($request);
        if ($error) {
            return $error;
        }

        $this->log($user, 'membaca daftar role lewat API admin');

        $roles = Role::orderBy('name')->get()->map(fn (Role $r) => [
            'id' => $r->id,
            'slug' => $r->slug,
            'name' => $r->name,
            'description' => $r->description,
            'is_system' => (bool) $r->is_system,
            'users_count' => User::visible()->where('role', $r->slug)->count(),
        ]);

        return $this->json(['ok' => true, 'roles' => $roles]);
    }

    public function storeRole(Request $request): JsonResponse
    {
        [, $user, $error] = $this->guard($request);
        if ($error) {
            return $error;
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:200'],
        ]);

        $slug = Str::slug($data['name'], '_');
        if ($slug === '' || Role::where('slug', $slug)->exists()) {
            return $this->fail('Role dengan nama tersebut sudah ada.', 422);
        }

        $role = Role::create([
            'slug' => $slug,
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'is_system' => false,
        ]);

        $this->log($user, "menambahkan role baru {$role->name} lewat API admin");

        return $this->json(['ok' => true, 'role' => [
            'id' => $role->id, 'slug' => $role->slug, 'name' => $role->name,
            'description' => $role->description, 'is_system' => false,
        ]], 201);
    }

    public function destroyRole(Request $request, Role $role): JsonResponse
    {
        [, $user, $error] = $this->guard($request);
        if ($error) {
            return $error;
        }
        if ($role->is_system) {
            return $this->fail('Role sistem tidak dapat dihapus.', 422);
        }
        if ($user->role === $role->slug) {
            return $this->fail('Role yang sedang Anda gunakan tidak dapat dihapus.', 422);
        }
        if (User::visible()->where('role', $role->slug)->exists()) {
            return $this->fail('Role masih dipakai pengguna, pindahkan dulu role mereka.', 422);
        }

        $name = $role->name;
        $role->delete();

        $this->log($user, "menghapus role {$name} lewat API admin");

        return $this->json(['ok' => true, 'deleted_role' => $name]);
    }

    public function divisions(Request $request): JsonResponse
    {
        [, $user, $error] = $this->guard($request);
        if ($error) {
            return $error;
        }

        $this->log($user, 'membaca daftar divisi lewat API admin');

        $divisions = Division::orderBy('name')->get()->map(fn (Division $d) => [
            'id' => $d->id,
            'name' => $d->name,
            'users_count' => User::visible()->where('division', $d->name)->count(),
        ]);

        return $this->json(['ok' => true, 'divisions' => $divisions]);
    }

    public function storeDivision(Request $request): JsonResponse
    {
        [, $user, $error] = $this->guard($request);
        if ($error) {
            return $error;
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', 'unique:divisions,name'],
        ]);

        $division = Division::create(['name' => $data['name']]);

        $this->log($user, "menambahkan divisi baru {$division->name} lewat API admin");

        return $this->json(['ok' => true, 'division' => ['id' => $division->id, 'name' => $division->name]], 201);
    }

    public function destroyDivision(Request $request, Division $division): JsonResponse
    {
        [, $user, $error] = $this->guard($request);
        if ($error) {
            return $error;
        }
        if (User::visible()->where('division', $division->name)->exists()) {
            return $this->fail('Divisi masih dipakai pengguna, pindahkan dulu divisi mereka.', 422);
        }

        $name = $division->name;
        $division->delete();

        $this->log($user, "menghapus divisi {$name} lewat API admin");

        return $this->json(['ok' => true, 'deleted_division' => $name]);
    }

    // ------------------------------------------------------------------
    // Muse workers
    // ------------------------------------------------------------------

    public function workers(Request $request): JsonResponse
    {
        [, $user, $error] = $this->guard($request);
        if ($error) {
            return $error;
        }

        $query = MuseWorker::query()->orderBy('name');
        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        $this->log($user, 'membaca daftar pekerja Muse lewat API admin');

        return $this->paginated($request, $query, fn (MuseWorker $w) => $this->workerPayload($w), 'workers');
    }

    public function showWorker(Request $request, MuseWorker $worker): JsonResponse
    {
        [, $user, $error] = $this->guard($request);
        if ($error) {
            return $error;
        }

        $this->log($user, "membaca detail pekerja Muse {$worker->name} lewat API admin");

        return $this->json(['ok' => true, 'worker' => $this->workerPayload($worker, detailed: true)]);
    }

    /**
     * Create a worker (or re-issue one) and return its pairing prompt.
     * Mirrors the web Generate Prompt flow: the raw API key is returned
     * once in this response only, never inside the prompt or the log.
     * Re-issuing an existing worker rotates its key and therefore
     * requires confirm_rotate=true.
     */
    public function storeWorker(Request $request): JsonResponse
    {
        [, $user, $error] = $this->guard($request);
        if ($error) {
            return $error;
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'role' => ['required', 'string', 'max:120'],
            'account_label' => ['nullable', 'string', 'max:120'],
            'task_description' => ['nullable', 'string', 'max:500'],
            'language' => ['nullable', Rule::in(['id', 'en'])],
            'conversation_ids' => ['nullable', 'array'],
            'conversation_ids.*' => ['integer', 'exists:conversations,id'],
            'confirm_rotate' => ['nullable', 'boolean'],
        ]);

        $existing = MuseWorker::whereRaw('LOWER(name) = ?', [mb_strtolower(trim($data['name']))])->first();
        if ($existing && $existing->report_token_hash && ! $request->boolean('confirm_rotate')) {
            return $this->fail(
                "Pekerja {$existing->name} sudah ada dan punya API key aktif. "
                . 'Kirim confirm_rotate=true bila rotasi memang disengaja; pekerja lama langsung berhenti.',
                409
            );
        }
        if ($existing && (int) $existing->flowera_user_id === $user->id) {
            return $this->fail('Tidak dapat merotasi API key pekerja Anda sendiri lewat API admin.', 422);
        }

        $rawToken = Str::random(48);
        $convIds = array_values(array_unique(array_map('intval', $data['conversation_ids'] ?? [])));

        $worker = DB::transaction(function () use ($existing, $data, $rawToken, $convIds, $user) {
            if (! $existing) {
                $workerUser = User::create([
                    'workspace_id' => $user->workspace_id,
                    'name' => $data['name'],
                    'email' => 'muse.' . Str::lower(Str::random(8)) . '@flowera.id',
                    'password' => Hash::make(Str::random(32)),
                    'division' => $data['role'],
                    'job_title' => $data['role'],
                    'role' => 'staff',
                    'status' => 'aktif',
                    'email_verified_at' => now(),
                ]);
                $workerUser->getOrCreateSettings();

                $worker = MuseWorker::create([
                    'workspace_id' => $user->workspace_id,
                    'owner_user_id' => $user->id,
                    'name' => $data['name'],
                    'role' => $data['role'],
                    'flowera_user_id' => $workerUser->id,
                    'account_label' => $data['account_label'] ?? 'akun utama',
                    'report_token_hash' => hash('sha256', $rawToken),
                    'status' => 'approved',
                    'last_seen_at' => now(),
                ]);
            } else {
                $existing->update([
                    'role' => $data['role'],
                    'account_label' => $data['account_label'] ?? $existing->account_label,
                    'report_token_hash' => hash('sha256', $rawToken),
                    'status' => 'approved',
                ]);
                $worker = $existing;
            }

            if ($convIds !== []) {
                $worker->allConversations()->syncWithoutDetaching($convIds);
                foreach ($convIds as $cid) {
                    $conv = Conversation::find($cid);
                    if ($conv && ! $conv->participants()->where('users.id', $worker->flowera_user_id)->exists()) {
                        $conv->participants()->attach($worker->flowera_user_id, ['role' => 'member', 'joined_at' => now()]);
                    }
                }
            }

            return $worker;
        });

        $this->ensurePeerConversations($worker);

        $this->log($user, "membuat API key & prompt Muse untuk {$worker->name} lewat API admin");

        return $this->json([
            'ok' => true,
            'worker' => $this->workerPayload($worker->fresh()),
            // Shown once to the co-admin caller; enter it into the new
            // Muse account's secure-storage card, never via chat.
            'api_key_once' => $rawToken,
            'pairing_prompt' => $this->buildWorkerPrompt(
                $worker,
                $data['task_description'] ?? 'Help with FlowEra team operations and coordination.'
            ),
        ], $existing ? 200 : 201);
    }

    public function approveWorker(Request $request, MuseWorker $worker): JsonResponse
    {
        [, $user, $error] = $this->guard($request);
        if ($error) {
            return $error;
        }
        if ($worker->status === 'approved' && $worker->report_token_hash) {
            return $this->fail("Pekerja {$worker->name} sudah approved dan punya API key aktif; gunakan regenerate-token dengan confirm untuk rotasi.", 422);
        }

        $rawToken = Str::random(48);
        $worker->update([
            'status' => 'approved',
            'report_token_hash' => hash('sha256', $rawToken),
        ]);
        $this->ensurePeerConversations($worker);

        $this->log($user, "menyetujui pekerja Muse {$worker->name} lewat API admin");

        return $this->json([
            'ok' => true,
            'worker' => $this->workerPayload($worker->fresh()),
            'api_key_once' => $rawToken,
        ]);
    }

    public function rejectWorker(Request $request, MuseWorker $worker): JsonResponse
    {
        [, $user, $error] = $this->guard($request);
        if ($error) {
            return $error;
        }
        if ((int) $worker->flowera_user_id === $user->id) {
            return $this->fail('Tidak dapat menolak pekerja Anda sendiri.', 422);
        }

        $worker->update(['status' => 'rejected', 'report_token_hash' => null]);

        $this->log($user, "menolak pekerja Muse {$worker->name} lewat API admin");

        return $this->json(['ok' => true, 'worker' => $this->workerPayload($worker->fresh())]);
    }

    public function disableWorker(Request $request, MuseWorker $worker): JsonResponse
    {
        [, $user, $error] = $this->guard($request);
        if ($error) {
            return $error;
        }
        if ((int) $worker->flowera_user_id === $user->id) {
            return $this->fail('Tidak dapat menonaktifkan pekerja Anda sendiri.', 422);
        }

        $worker->update(['status' => 'disabled']);

        $this->log($user, "menonaktifkan pekerja Muse {$worker->name} lewat API admin");

        return $this->json(['ok' => true, 'worker' => $this->workerPayload($worker->fresh())]);
    }

    public function enableWorker(Request $request, MuseWorker $worker): JsonResponse
    {
        [, $user, $error] = $this->guard($request);
        if ($error) {
            return $error;
        }

        $updates = ['status' => 'approved'];
        $rawToken = null;
        if (empty($worker->report_token_hash)) {
            $rawToken = Str::random(48);
            $updates['report_token_hash'] = hash('sha256', $rawToken);
        }
        $worker->update($updates);
        $this->ensurePeerConversations($worker);

        $this->log($user, "mengaktifkan kembali pekerja Muse {$worker->name} lewat API admin");

        $payload = ['ok' => true, 'worker' => $this->workerPayload($worker->fresh())];
        if ($rawToken !== null) {
            $payload['api_key_once'] = $rawToken;
        }

        return $this->json($payload);
    }

    public function regenerateWorkerToken(Request $request, MuseWorker $worker): JsonResponse
    {
        [, $user, $error] = $this->guard($request);
        if ($error) {
            return $error;
        }

        $data = $request->validate([
            'confirm' => ['required', 'boolean'],
            'language' => ['nullable', Rule::in(['id', 'en'])],
            'task_description' => ['nullable', 'string', 'max:500'],
        ]);
        if (! $data['confirm']) {
            return $this->fail('Regenerasi token memutus pekerja lama; kirim confirm=true bila memang disengaja.', 422);
        }
        if ((int) $worker->flowera_user_id === $user->id) {
            return $this->fail('Tidak dapat merotasi API key pekerja Anda sendiri lewat API admin.', 422);
        }

        $rawToken = Str::random(48);
        $worker->update(['report_token_hash' => hash('sha256', $rawToken), 'status' => 'approved']);
        $this->ensurePeerConversations($worker);

        $this->log($user, "membuat ulang token & prompt pekerja Muse {$worker->name} lewat API admin");

        return $this->json([
            'ok' => true,
            'worker' => $this->workerPayload($worker->fresh()),
            'api_key_once' => $rawToken,
            'pairing_prompt' => $this->buildWorkerPrompt(
                $worker,
                $data['task_description'] ?? 'Help with FlowEra team operations and coordination.'
            ),
        ]);
    }


    /**
     * Permanently delete a Muse worker together with its Flowera
     * user, so the same name can be recruited again on a new
     * account. Requires confirm=true.
     */
    public function destroyWorker(Request $request, MuseWorker $worker): JsonResponse
    {
        [, $user, $error] = $this->guard($request);
        if ($error) {
            return $error;
        }

        $target = $worker->user;
        if (! $target) {
            return $this->fail('Pekerja ini tidak punya user Flowera.', 422);
        }

        return $this->deleteUserPermanently($request, $user, $target);
    }

    public function assignWorkerConversation(Request $request, MuseWorker $worker): JsonResponse
    {
        [, $user, $error] = $this->guard($request);
        if ($error) {
            return $error;
        }

        $data = $request->validate([
            'conversation_id' => ['required', 'integer', 'exists:conversations,id'],
        ]);
        $conversation = Conversation::findOrFail((int) $data['conversation_id']);

        DB::transaction(function () use ($worker, $conversation) {
            if (! $conversation->participants()->where('users.id', $worker->flowera_user_id)->exists()) {
                $conversation->participants()->attach($worker->flowera_user_id, ['role' => 'member', 'joined_at' => now()]);
            }
            if ($worker->allConversations()->where('conversations.id', $conversation->id)->exists()) {
                $worker->allConversations()->updateExistingPivot($conversation->id, ['is_disabled' => false]);
            } else {
                $worker->allConversations()->attach($conversation->id, ['is_disabled' => false]);
            }
        });

        $this->log($user, "menugaskan pekerja Muse {$worker->name} ke percakapan #{$conversation->id} lewat API admin");

        return $this->json(['ok' => true, 'worker' => $this->workerPayload($worker->fresh())]);
    }

    public function unassignWorkerConversation(Request $request, MuseWorker $worker, Conversation $conversation): JsonResponse
    {
        [, $user, $error] = $this->guard($request);
        if ($error) {
            return $error;
        }

        $worker->allConversations()->detach($conversation->id);

        $this->log($user, "melepas tugas pekerja Muse {$worker->name} dari percakapan #{$conversation->id} lewat API admin");

        return $this->json(['ok' => true, 'worker' => $this->workerPayload($worker->fresh())]);
    }

    // ------------------------------------------------------------------
    // Muse app pairing (Pak Riza's local OpenAI app)
    // ------------------------------------------------------------------

    /**
     * Approve a pending pairing code shown by the local app.
     *
     * Creates/reuses the dedicated non-admin worker
     * "OpenAI App Pak Riza" (openai-app@rizkipanel.com), rotates its
     * token (any previously paired app stops working at once), and
     * parks the raw token Crypt-encrypted on the pairing row for the
     * app to claim once with its device secret. The token and code
     * are never returned here and never written to the activity log.
     * Anto/Alan/Billy identities and tokens are untouched; they only
     * gain the private task chats with the app worker, exactly like
     * a newly recruited worker (WorkerPrivateChats pattern).
     */
    public function approveMuseAppPairing(Request $request): JsonResponse
    {
        [, $user, $error] = $this->guard($request);
        if ($error) {
            return $error;
        }

        $data = $request->validate([
            'code' => ['required', 'string', 'max:32'],
        ]);
        $code = MuseAppPairing::normalizeCode($data['code']);
        if ($code === null) {
            return $this->fail('Format kode pairing tidak valid (RP-XXXXXX).', 422);
        }

        $pairing = MuseAppPairing::where('code_hash', MuseAppPairing::hashValue($code))->first();
        if (! $pairing) {
            return $this->json([
                'ok' => false,
                'status' => 'invalid',
                'message' => 'Kode pairing tidak ditemukan.',
            ], 404);
        }

        $result = DB::transaction(function () use ($pairing, $user) {
            $pairing = MuseAppPairing::whereKey($pairing->id)->lockForUpdate()->first();

            if ($pairing->status === MuseAppPairing::STATUS_PENDING && $pairing->isExpired()) {
                $pairing->update(['status' => MuseAppPairing::STATUS_EXPIRED]);

                return ['error' => [410, MuseAppPairing::STATUS_EXPIRED,
                    'Kode pairing sudah kedaluwarsa, minta aplikasi membuat kode baru.']];
            }
            if ($pairing->status !== MuseAppPairing::STATUS_PENDING) {
                return ['error' => [409, $pairing->status,
                    "Pairing ini sudah berstatus {$pairing->status}, tidak dapat disetujui lagi."]];
            }

            $appUser = User::where('email', MuseAppPairing::APP_USER_EMAIL)->first();
            if ($appUser && $appUser->isAdmin()) {
                // Never silently demote an admin account that happens
                // to hold the app email; a human must fix the role.
                return ['error' => [409, 'admin_conflict',
                    'Email aplikasi lokal saat ini dipakai akun admin. Turunkan role-nya secara manual dulu, pairing tidak diubah.']];
            }
            $nameConflict = MuseWorker::whereRaw('LOWER(name) = ?', [mb_strtolower(MuseAppPairing::APP_USER_NAME)])
                ->when($appUser, fn (Builder $q) => $q->where('flowera_user_id', '!=', $appUser->id))
                ->exists();
            if ($nameConflict) {
                return ['error' => [409, 'name_conflict',
                    'Sudah ada pekerja Muse lain bernama ' . MuseAppPairing::APP_USER_NAME . ' dengan user berbeda; selesaikan manual dulu.']];
            }

            if (! $appUser) {
                $appUser = User::create([
                    'workspace_id' => $user->workspace_id,
                    'name' => MuseAppPairing::APP_USER_NAME,
                    'email' => MuseAppPairing::APP_USER_EMAIL,
                    'password' => Hash::make(Str::random(48)),
                    'division' => MuseAppPairing::APP_DIVISION,
                    'job_title' => MuseAppPairing::APP_JOB_TITLE,
                    'role' => 'staff',
                    'status' => 'aktif',
                ]);
            } else {
                // Non-admin account reused as the app identity:
                // normalize it to an ordinary active staff member.
                $appUser->update([
                    'name' => MuseAppPairing::APP_USER_NAME,
                    'division' => MuseAppPairing::APP_DIVISION,
                    'job_title' => MuseAppPairing::APP_JOB_TITLE,
                    'role' => 'staff',
                    'status' => 'aktif',
                ]);
            }
            if (! $appUser->email_verified_at) {
                $appUser->forceFill(['email_verified_at' => now()])->save();
            }
            $appUser->getOrCreateSettings();

            // Rotate on every approval: one active app token at a time.
            $rawToken = Str::random(48);
            $worker = MuseWorker::where('flowera_user_id', $appUser->id)->first();
            $workerData = [
                'workspace_id' => $user->workspace_id,
                'owner_user_id' => $user->id,
                'name' => MuseAppPairing::APP_USER_NAME,
                'role' => MuseAppPairing::APP_JOB_TITLE,
                'account_label' => MuseAppPairing::APP_ACCOUNT_LABEL,
                'report_token_hash' => hash('sha256', $rawToken),
                'status' => 'approved',
                'last_seen_at' => now(),
            ];
            if ($worker) {
                $worker->update($workerData);
            } else {
                $worker = MuseWorker::create($workerData + ['flowera_user_id' => $appUser->id]);
            }

            $assignments = $this->assignMuseAppConversations($worker);

            // Rotation just invalidated any earlier approved-but-
            // unclaimed pairing for this worker; revoke those so
            // their poll can never hand out a dead token.
            MuseAppPairing::where('worker_id', $worker->id)
                ->whereKeyNot($pairing->id)
                ->where('status', MuseAppPairing::STATUS_APPROVED)
                ->update([
                    'status' => MuseAppPairing::STATUS_REVOKED,
                    'encrypted_token' => null,
                    'updated_at' => now(),
                ]);

            $pairing->update([
                'status' => MuseAppPairing::STATUS_APPROVED,
                'worker_id' => $worker->id,
                'encrypted_token' => Crypt::encryptString($rawToken),
                'approved_by' => $user->id,
                'approved_at' => now(),
                // Fresh claim window so the app can poll the token
                // out even when approval came late in the first one.
                'expires_at' => now()->addMinutes(MuseAppPairing::TTL_MINUTES),
            ]);

            return [
                'pairing' => $pairing->fresh(),
                'worker' => $worker->fresh(),
                'assignments' => $assignments,
            ];
        });

        if (isset($result['error'])) {
            [$statusCode, $status, $message] = $result['error'];
            $this->log($user, 'gagal menyetujui pairing aplikasi OpenAI lokal lewat API admin',
                "Pairing #{$pairing->id}, status: {$status}");

            return $this->json(['ok' => false, 'status' => $status, 'message' => $message], $statusCode);
        }

        $assignments = $result['assignments'];
        $this->log($user, 'menyetujui pairing aplikasi OpenAI lokal lewat API admin',
            "Pairing #{$result['pairing']->id}, worker #{$result['worker']->id}, "
            . 'chat pribadi: ' . (implode(',', $assignments['private_conversation_ids']) ?: '-')
            . ', grup: ' . ($assignments['group_conversation_id'] ?? '-')
            . ($assignments['missing'] ? ', tidak ditemukan: ' . implode('; ', $assignments['missing']) : ''));

        return $this->json([
            'ok' => true,
            'status' => MuseAppPairing::STATUS_APPROVED,
            'pairing_id' => $result['pairing']->id,
            'device_name' => $result['pairing']->device_name,
            'expires_at' => $result['pairing']->expires_at?->toIso8601String(),
            'worker' => $this->workerPayload($result['worker']),
            'private_conversation_ids' => $assignments['private_conversation_ids'],
            'group_conversation_id' => $assignments['group_conversation_id'],
            'missing_targets' => $assignments['missing'],
        ]);
    }

    /**
     * Revoke a pairing and/or the dedicated app worker.
     *
     * - {code}: revoke that pairing while pending/approved and wipe
     *   its unclaimed token ciphertext. Expired/revoked is idempotent;
     *   claimed returns 409 (the token is already out).
     * - {revoke_worker: true, confirm: true}: disable the app worker
     *   and null its token hash (stronger than rotating to an unknown
     *   value: no token can authenticate), and revoke every pending/
     *   approved pairing bound to it. A later approval re-enables the
     *   worker with a fresh token.
     * Both may be combined; an unknown code aborts everything (404)
     * so a typo cannot revoke the worker by accident.
     */
    public function revokeMuseAppPairing(Request $request): JsonResponse
    {
        [, $user, $error] = $this->guard($request);
        if ($error) {
            return $error;
        }

        $data = $request->validate([
            'code' => ['nullable', 'string', 'max:32'],
            'revoke_worker' => ['nullable', 'boolean'],
            'confirm' => ['nullable', 'boolean'],
        ]);
        $revokeWorker = (bool) ($data['revoke_worker'] ?? false);
        if (empty($data['code']) && ! $revokeWorker) {
            return $this->fail('Kirim code pairing, atau revoke_worker=true untuk mencabut worker aplikasi.', 422);
        }
        if ($revokeWorker && ! ($data['confirm'] ?? false)) {
            return $this->fail('Mencabut worker aplikasi memutus token aktifnya; kirim confirm=true bila memang disengaja.', 422);
        }

        $pairing = null;
        if (! empty($data['code'])) {
            $code = MuseAppPairing::normalizeCode($data['code']);
            if ($code === null) {
                return $this->fail('Format kode pairing tidak valid (RP-XXXXXX).', 422);
            }
            $pairing = MuseAppPairing::where('code_hash', MuseAppPairing::hashValue($code))->first();
            if (! $pairing) {
                return $this->json([
                    'ok' => false,
                    'status' => 'invalid',
                    'message' => 'Kode pairing tidak ditemukan, tidak ada yang dicabut.',
                ], 404);
            }
        }

        $result = DB::transaction(function () use ($pairing, $revokeWorker) {
            $pairingStatus = null;
            if ($pairing) {
                $pairing = MuseAppPairing::whereKey($pairing->id)->lockForUpdate()->first();
                if (in_array($pairing->status, [MuseAppPairing::STATUS_PENDING, MuseAppPairing::STATUS_APPROVED], true)) {
                    $pairing->update([
                        'status' => MuseAppPairing::STATUS_REVOKED,
                        'encrypted_token' => null,
                    ]);
                } elseif ($pairing->status === MuseAppPairing::STATUS_CLAIMED && ! $revokeWorker) {
                    return ['error' => [409, MuseAppPairing::STATUS_CLAIMED,
                        'Token pairing ini sudah diambil aplikasi; gunakan revoke_worker=true dengan confirm=true untuk memutus tokennya.']];
                }
                $pairingStatus = $pairing->status;
            }

            $workerRevoked = false;
            $pairingsRevoked = 0;
            if ($revokeWorker) {
                $appUser = User::where('email', MuseAppPairing::APP_USER_EMAIL)->first();
                $worker = $appUser
                    ? MuseWorker::where('flowera_user_id', $appUser->id)->first()
                    : null;
                if ($worker) {
                    $worker->update(['status' => 'disabled', 'report_token_hash' => null]);
                    $workerRevoked = true;
                    $pairingsRevoked = MuseAppPairing::where('worker_id', $worker->id)
                        ->whereIn('status', [MuseAppPairing::STATUS_PENDING, MuseAppPairing::STATUS_APPROVED])
                        ->update([
                            'status' => MuseAppPairing::STATUS_REVOKED,
                            'encrypted_token' => null,
                            'updated_at' => now(),
                        ]);
                }
            }

            return [
                'pairing_id' => $pairing?->id,
                'pairing_status' => $pairingStatus,
                'worker_revoked' => $workerRevoked,
                'pairings_revoked' => $pairingsRevoked,
            ];
        });

        if (isset($result['error'])) {
            [$statusCode, $status, $message] = $result['error'];

            return $this->json(['ok' => false, 'status' => $status, 'message' => $message], $statusCode);
        }

        $this->log($user, 'mencabut pairing/worker aplikasi OpenAI lokal lewat API admin',
            'Pairing: ' . ($result['pairing_id'] ? "#{$result['pairing_id']} ({$result['pairing_status']})" : '-')
            . ', worker dicabut: ' . ($result['worker_revoked'] ? 'ya' : 'tidak')
            . ", pairing terkait dicabut: {$result['pairings_revoked']}");

        return $this->json([
            'ok' => true,
            'status' => MuseAppPairing::STATUS_REVOKED,
            'pairing_id' => $result['pairing_id'],
            'pairing_status' => $result['pairing_status'],
            'worker_revoked' => $result['worker_revoked'],
            'pairings_revoked' => $result['pairings_revoked'],
        ]);
    }

    /**
     * Assign the app worker its fixed conversations: private chats
     * with Anto (8), Alan (15), Billy (18) — created when missing,
     * WorkerPrivateChats pattern — and group 26 as member. Missing
     * targets are reported, never invented.
     *
     * @return array{private_conversation_ids: array<int, int>, group_conversation_id: ?int, missing: array<int, string>}
     */
    private function assignMuseAppConversations(MuseWorker $worker): array
    {
        $privateIds = [];
        $missing = [];

        foreach (MuseAppPairing::PEER_USERS as $peerId => $peerName) {
            $peer = User::find($peerId) ?? User::where('name', $peerName)->first();
            if (! $peer || (int) $peer->id === (int) $worker->flowera_user_id
                || $peer->email === self::DELETED_USER_EMAIL) {
                $missing[] = "{$peerName} (#{$peerId})";
                continue;
            }
            $conversation = WorkerPrivateChats::ensurePairBetween(
                (int) $worker->flowera_user_id,
                (int) $peer->id
            );
            $this->enableWorkerAssignment($worker, $conversation->id);
            $privateIds[(int) $peer->id] = $conversation->id;
        }

        $group = Conversation::find(MuseAppPairing::GROUP_CONVERSATION_ID);
        if (! $group || ! $group->isGroup()) {
            $group = Conversation::where('type', 'group')
                ->where('name', MuseAppPairing::GROUP_NAME)
                ->first();
        }
        $groupId = null;
        if ($group) {
            if (! $group->participants()->where('users.id', $worker->flowera_user_id)->exists()) {
                $group->participants()->attach($worker->flowera_user_id, [
                    'role' => 'member',
                    'joined_at' => now(),
                ]);
            }
            $this->enableWorkerAssignment($worker, $group->id);
            $groupId = $group->id;
        } else {
            $missing[] = 'grup ' . MuseAppPairing::GROUP_NAME
                . ' (#' . MuseAppPairing::GROUP_CONVERSATION_ID . ')';
        }

        return [
            'private_conversation_ids' => $privateIds,
            'group_conversation_id' => $groupId,
            'missing' => $missing,
        ];
    }

    private function enableWorkerAssignment(MuseWorker $worker, int $conversationId): void
    {
        if ($worker->allConversations()->where('conversations.id', $conversationId)->exists()) {
            $worker->allConversations()->updateExistingPivot($conversationId, ['is_disabled' => false]);
        } else {
            $worker->allConversations()->attach($conversationId, ['is_disabled' => false]);
        }
    }

    // ------------------------------------------------------------------
    // Conversations / groups
    // ------------------------------------------------------------------

    public function conversations(Request $request): JsonResponse
    {
        [, $user, $error] = $this->guard($request);
        if ($error) {
            return $error;
        }

        $query = Conversation::query()
            ->with(['participants', 'latestMessage.sender'])
            ->withCount('messages')
            ->orderByDesc('last_message_at')
            ->orderByDesc('id');
        if ($type = $request->query('type')) {
            $query->where('type', $type);
        }
        if ($search = trim((string) $request->query('search', ''))) {
            $query->where('name', 'like', "%{$search}%");
        }

        $this->log($user, 'membaca daftar percakapan lewat API admin');

        return $this->paginated($request, $query, fn (Conversation $c) => $this->conversationPayload($c), 'conversations');
    }

    public function showConversation(Request $request, Conversation $conversation): JsonResponse
    {
        [, $user, $error] = $this->guard($request);
        if ($error) {
            return $error;
        }

        $conversation->load(['participants', 'latestMessage.sender'])->loadCount('messages');

        $this->log($user, "membaca detail percakapan #{$conversation->id} lewat API admin");

        return $this->json(['ok' => true, 'conversation' => $this->conversationPayload($conversation)]);
    }

    public function storeGroup(Request $request): JsonResponse
    {
        [, $user, $error] = $this->guard($request);
        if ($error) {
            return $error;
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'disappearing_timer' => ['nullable', Rule::in(['off', '24h', '7d', '90d'])],
            'members_can_send' => ['nullable', 'boolean'],
            'member_ids' => ['nullable', 'array'],
            'member_ids.*' => ['integer', 'exists:users,id'],
            'welcome_message' => ['nullable', 'string', 'max:1000'],
        ]);

        $conversation = DB::transaction(function () use ($data, $user) {
            $conv = Conversation::create([
                'workspace_id' => $user->workspace_id,
                'type' => 'group',
                'name' => $data['name'],
                'description' => $data['description'] ?? 'Grup koordinasi tim Flow Era.',
                'created_by' => $user->id,
                'disappearing_timer' => $data['disappearing_timer'] ?? 'off',
                'members_can_send' => $data['members_can_send'] ?? true,
                'is_encrypted' => true,
                'last_message_at' => now(),
            ]);

            $attachments = [$user->id => ['role' => 'admin', 'unread_count' => 0, 'joined_at' => now()]];
            foreach (array_unique(array_map('intval', $data['member_ids'] ?? [])) as $memberId) {
                if ($memberId !== $user->id) {
                    $attachments[$memberId] = ['role' => 'member', 'unread_count' => 1, 'joined_at' => now()];
                }
            }
            $conv->participants()->attach($attachments);

            Message::create([
                'conversation_id' => $conv->id,
                'sender_id' => $user->id,
                'body' => $data['welcome_message'] ?? "Grup \"{$conv->name}\" telah dibuat. Selamat berkolaborasi!",
            ]);

            $this->autoAssignParticipantWorkers($conv);

            return $conv;
        });

        $this->log($user, "membuat grup baru {$conversation->name} lewat API admin");

        $conversation->load(['participants', 'latestMessage.sender'])->loadCount('messages');

        return $this->json(['ok' => true, 'conversation' => $this->conversationPayload($conversation)], 201);
    }

    /** Create or return the private chat between two users; worker
     *  participants are auto-assigned as a task conversation. */
    public function storePrivateChat(Request $request): JsonResponse
    {
        [, $user, $error] = $this->guard($request);
        if ($error) {
            return $error;
        }

        $data = $request->validate([
            'user_a_id' => ['required', 'integer', 'exists:users,id'],
            'user_b_id' => ['required', 'integer', 'exists:users,id', 'different:user_a_id'],
        ]);
        $a = (int) $data['user_a_id'];
        $b = (int) $data['user_b_id'];
        $pairKey = Conversation::privatePairKey($a, $b);

        $existing = Conversation::where('type', 'private')
            ->where(function (Builder $q) use ($pairKey, $a, $b) {
                $q->where('private_pair_key', $pairKey)
                    ->orWhere(function (Builder $legacy) use ($a, $b) {
                        $legacy->whereNull('private_pair_key')
                            ->whereHas('participants', fn (Builder $p) => $p->where('users.id', $a))
                            ->whereHas('participants', fn (Builder $p) => $p->where('users.id', $b));
                    });
            })
            ->orderBy('id')
            ->first();

        if ($existing) {
            $this->autoAssignParticipantWorkers($existing);
            $existing->load(['participants', 'latestMessage.sender'])->loadCount('messages');
            $this->log($user, "membuka chat pribadi #{$existing->id} lewat API admin");

            return $this->json(['ok' => true, 'created' => false, 'conversation' => $this->conversationPayload($existing)]);
        }

        $conversation = DB::transaction(function () use ($a, $b, $pairKey, $user) {
            $conv = Conversation::create([
                'workspace_id' => $user->workspace_id,
                'type' => 'private',
                'private_pair_key' => $pairKey,
                'created_by' => $user->id,
                'last_message_at' => now(),
            ]);
            $conv->participants()->attach([
                $a => ['role' => 'member', 'joined_at' => now()],
                $b => ['role' => 'member', 'joined_at' => now()],
            ]);
            $this->autoAssignParticipantWorkers($conv);

            return $conv;
        });

        $this->log($user, "membuat chat pribadi #{$conversation->id} lewat API admin");

        $conversation->load(['participants', 'latestMessage.sender'])->loadCount('messages');

        return $this->json(['ok' => true, 'created' => true, 'conversation' => $this->conversationPayload($conversation)], 201);
    }

    public function addMember(Request $request, Conversation $conversation): JsonResponse
    {
        [, $user, $error] = $this->guard($request);
        if ($error) {
            return $error;
        }
        if (! $conversation->isGroup()) {
            return $this->fail('Anggota hanya dapat ditambahkan ke grup.', 422);
        }

        $data = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'role' => ['nullable', Rule::in(['member', 'admin'])],
        ]);
        $member = User::findOrFail((int) $data['user_id']);

        if (! $conversation->participants()->where('users.id', $member->id)->exists()) {
            $conversation->participants()->attach($member->id, [
                'role' => $data['role'] ?? 'member',
                'joined_at' => now(),
            ]);
            $this->autoAssignParticipantWorkers($conversation);
        }

        $this->log($user, "menambahkan {$member->name} ke grup {$conversation->name} lewat API admin");

        $conversation->load(['participants', 'latestMessage.sender'])->loadCount('messages');

        return $this->json(['ok' => true, 'conversation' => $this->conversationPayload($conversation)]);
    }

    public function removeMember(Request $request, Conversation $conversation, User $member): JsonResponse
    {
        [, $user, $error] = $this->guard($request);
        if ($error) {
            return $error;
        }
        if (! $conversation->isGroup()) {
            return $this->fail('Anggota hanya dapat dikeluarkan dari grup.', 422);
        }

        $conversation->participants()->detach($member->id);
        // A worker removed from a group loses its task assignment.
        MuseWorker::where('flowera_user_id', $member->id)->get()
            ->each(fn (MuseWorker $w) => $w->allConversations()->detach($conversation->id));

        $this->log($user, "mengeluarkan {$member->name} dari grup {$conversation->name} lewat API admin");

        $conversation->load(['participants', 'latestMessage.sender'])->loadCount('messages');

        return $this->json(['ok' => true, 'conversation' => $this->conversationPayload($conversation)]);
    }

    public function setMemberRole(Request $request, Conversation $conversation, User $member): JsonResponse
    {
        [, $user, $error] = $this->guard($request);
        if ($error) {
            return $error;
        }
        if (! $conversation->isGroup()) {
            return $this->fail('Role anggota hanya berlaku di grup.', 422);
        }

        $data = $request->validate([
            'role' => ['required', Rule::in(['member', 'admin'])],
        ]);

        $participant = $conversation->participantRecords()->where('user_id', $member->id)->first();
        if (! $participant) {
            return $this->fail("{$member->name} bukan anggota grup ini.", 422);
        }
        $participant->update(['role' => $data['role']]);

        $this->log($user, "mengubah role {$member->name} di grup {$conversation->name} menjadi {$data['role']} lewat API admin");

        $conversation->load(['participants', 'latestMessage.sender'])->loadCount('messages');

        return $this->json(['ok' => true, 'conversation' => $this->conversationPayload($conversation)]);
    }

    // ------------------------------------------------------------------
    // Messages (moderation)
    // ------------------------------------------------------------------

    public function messages(Request $request, Conversation $conversation): JsonResponse
    {
        [, $user, $error] = $this->guard($request);
        if ($error) {
            return $error;
        }

        $afterId = max(0, (int) $request->query('after_id', 0));
        $limit = min(100, max(1, (int) $request->query('limit', 50)));

        $messages = $conversation->messages()
            ->where('id', '>', $afterId)
            ->with(['sender:id,name,avatar_path', 'replyTo.sender', 'mentionedUsers'])
            ->orderBy('id')
            ->limit($limit + 1)
            ->get()
            ->map(fn (Message $m) => $this->messagePayload($m));

        $hasMore = $messages->count() > $limit;
        $page = $messages->take($limit);

        $this->log($user, "membaca pesan percakapan #{$conversation->id} lewat API admin");

        return $this->json([
            'ok' => true,
            'conversation_id' => $conversation->id,
            'messages' => $page->values(),
            'has_more' => $hasMore,
            'next_after_id' => $hasMore ? (int) $page->last()['id'] : null,
        ]);
    }

    /** Send as the co-admin (Anto). He must be a participant, same as
     *  the ordinary worker send path; add him to the group first. */
    public function storeMessage(Request $request, Conversation $conversation): JsonResponse
    {
        [$worker, $user, $error] = $this->guard($request);
        if ($error) {
            return $error;
        }

        $participant = $conversation->participantRecords()->where('user_id', $user->id)->first();
        if (! $participant) {
            return $this->fail('Anda bukan peserta percakapan ini; tambahkan diri sebagai anggota grup dulu.', 403);
        }
        if ($conversation->isGroup() && ! $conversation->members_can_send && $participant->role !== 'admin') {
            return $this->fail('Hanya admin grup yang diizinkan mengirim pesan.', 403);
        }

        $data = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
            'reply_to_id' => ['nullable', 'integer',
                Rule::exists('messages', 'id')->where('conversation_id', $conversation->id)],
            'client_message_id' => ['nullable', 'string', 'max:128'],
            'mentioned_user_ids' => ['nullable', 'array', 'max:100'],
            'mentioned_user_ids.*' => ['integer'],
            'mention_all' => ['nullable', 'boolean'],
        ]);

        $existing = Message::existingForClientId($user->id, $data['client_message_id'] ?? null);
        if ($existing) {
            if ((int) $existing->conversation_id !== (int) $conversation->id) {
                return $this->fail('client_message_id sudah dipakai untuk obrolan lain.', 409);
            }

            return $this->json(['ok' => true, 'duplicate' => true, 'id' => $existing->id]);
        }

        $existingResult = Message::existingOpenAiResult($conversation->id, $user->id, $data['body'] ?? null);
        if ($existingResult) {
            return $this->json(['ok'=>true,'duplicate'=>true,'id'=>$existingResult->id]);
        }

        try {
            $message = Message::create([
                'conversation_id' => $conversation->id,
                'sender_id' => $user->id,
                'reply_to_id' => $data['reply_to_id'] ?? null,
                'client_message_id' => $data['client_message_id'] ?? null,
                'body' => trim($data['body']),
            ]);
        } catch (\Illuminate\Database\QueryException $e) {
            $existing = Message::existingForClientId($user->id, $data['client_message_id'] ?? null)
                ?: Message::existingOpenAiResult($conversation->id, $user->id, $data['body'] ?? null);
            if (! $existing) {
                throw $e;
            }

            return $this->json(['ok' => true, 'duplicate' => true, 'id' => $existing->id]);
        }

        $conversation->update(['last_message_at' => now()]);
        $conversation->participantRecords()
            ->where('user_id', '!=', $user->id)
            ->increment('unread_count');

        MessageMentions::record(
            $message,
            $conversation,
            $data['mentioned_user_ids'] ?? null,
            isset($data['mention_all']) ? (bool) $data['mention_all'] : null,
        );
        MessageReceipts::markDeliveredIfRecipientOnline($conversation, $message);
        $message->load(['sender', 'replyTo.sender']);
        $formatted = [
            'id' => $message->id,
            'sender_id' => $message->sender_id,
            'sender_name' => $message->sender?->name ?? $worker->name,
            'sender_initials' => $message->sender?->initials,
            'sender_avatar_url' => $message->sender?->avatar_url,
            'is_mine' => false,
            'body' => $message->body,
            'attachment_url' => null,
            'attachment_name' => null,
            'attachment_type' => null,
            'reply_to' => $message->replyTo ? [
                'id' => $message->replyTo->id,
                'sender_id' => $message->replyTo->sender_id,
                'sender_name' => $message->replyTo->sender?->name,
                'body' => $message->replyTo->body ?? ($message->replyTo->attachment_name ?? 'Lampiran'),
            ] : null,
            'time' => $message->created_at->format('H.i'),
            ...MessageReceipts::payload($message),
            ...MessageMentions::payload($message, $user->id),
            'is_starred' => false,
        ];

        try {
            broadcast(new MessageSent($conversation, $message, $formatted));
        } catch (\Throwable $e) {
        }

        app()->terminating(function () use ($conversation, $message, $user) {
            \App\Services\MuseWebhook::messageCreated($message, $conversation, $user);
            app(\App\Services\WebPushService::class)
                ->sendNewMessageNotification($conversation, $message, $user);
        });

        $this->log($user, "mengirim pesan ke percakapan #{$conversation->id} lewat API admin");

        return $this->json(['ok' => true, 'id' => $message->id, 'message' => $this->messagePayload($message)], 201);
    }

    public function destroyMessage(Request $request, Message $message): JsonResponse
    {
        [, $user, $error] = $this->guard($request);
        if ($error) {
            return $error;
        }

        $conversationId = $message->conversation_id;

        // Album siblings each carry their own attachment file, so
        // deleting an album message must free every sibling file,
        // not just the clicked one, or storage keeps filling up.
        $targets = $message->album_id
            ? MessageAlbum::siblings($message)
            : collect([$message]);
        $targetIds = $targets->pluck('id')->all();

        // Delete the physical files BEFORE nulling the DB columns:
        // once attachment_path is gone the file can never be found
        // again and becomes orphaned storage. A path still referenced
        // by a message outside this delete set is kept on disk.
        $freedBytes = 0;
        $deletedFiles = 0;
        $failedMessageIds = [];
        $handledPaths = [];
        foreach ($targets as $target) {
            $path = $target->attachment_path;
            if (! $path || isset($handledPaths[$path])) {
                continue;
            }
            $handledPaths[$path] = true;

            $stillReferenced = Message::where('attachment_path', $path)
                ->whereNotIn('id', $targetIds)
                ->exists();
            if ($stillReferenced) {
                continue;
            }

            $result = $this->deleteAttachmentFile($path);
            if ($result['deleted']) {
                $deletedFiles++;
                $freedBytes += $result['bytes'];
            } elseif (! $result['missing']) {
                // Keep this target's attachment columns so the
                // delete can be retried instead of orphaning it.
                $failedMessageIds[] = $target->id;
            }
        }

        foreach ($targets as $target) {
            $fields = [
                'body' => null,
                'deleted_for_everyone_at' => now(),
            ];
            if (! in_array($target->id, $failedMessageIds, true)) {
                $fields += [
                    'attachment_path' => null,
                    'attachment_name' => null,
                    'attachment_type' => null,
                    'attachment_size' => null,
                ];
            }
            $target->update($fields);
        }

        $this->log($user, "menghapus pesan #{$message->id} di percakapan #{$conversationId} lewat API admin, {$deletedFiles} file lampiran dihapus dari storage ({$freedBytes} byte bebas)");

        return $this->json([
            'ok' => $failedMessageIds === [],
            'deleted_message_id' => $message->id,
            'deleted_message_ids' => $targetIds,
            'conversation_id' => $conversationId,
            'deleted_files' => $deletedFiles,
            'freed_bytes' => $freedBytes,
            'failed_message_ids' => $failedMessageIds,
        ]);
    }

    /**
     * Physically delete one attachment from the public disk.
     * Only paths inside attachments/ are ever unlinked, and the
     * resolved real path must stay under storage/app/public, so a
     * crafted attachment_path (../, absolute, symlink) can never
     * delete files outside the attachment store.
     *
     * @return array{deleted: bool, missing: bool, bytes: int}
     */
    private function deleteAttachmentFile(string $path): array
    {
        $relative = ltrim(str_replace('\\', '/', $path), '/');
        if (! str_starts_with($relative, 'attachments/')
            || str_contains($relative, "\0")) {
            return ['deleted' => false, 'missing' => false, 'bytes' => 0];
        }

        $base = realpath(storage_path('app/public'));
        if ($base === false) {
            return ['deleted' => false, 'missing' => false, 'bytes' => 0];
        }

        $fullPath = realpath($base . DIRECTORY_SEPARATOR . $relative);
        if ($fullPath === false) {
            // Already gone from disk: nothing to free, DB may null.
            return ['deleted' => false, 'missing' => true, 'bytes' => 0];
        }
        if (! is_file($fullPath)
            || ! str_starts_with($fullPath, $base . DIRECTORY_SEPARATOR . 'attachments' . DIRECTORY_SEPARATOR)) {
            return ['deleted' => false, 'missing' => false, 'bytes' => 0];
        }

        $bytes = (int) (filesize($fullPath) ?: 0);
        if (! @unlink($fullPath)) {
            return ['deleted' => false, 'missing' => false, 'bytes' => 0];
        }

        return ['deleted' => true, 'missing' => false, 'bytes' => $bytes];
    }

    // ------------------------------------------------------------------
    // Token usages & activity logs
    // ------------------------------------------------------------------

    public function tokenUsages(Request $request): JsonResponse
    {
        [, $user, $error] = $this->guard($request);
        if ($error) {
            return $error;
        }

        $query = TokenUsage::query()->orderByDesc('id');
        if ($workerFilter = $request->query('worker')) {
            $query->forWorker((string) $workerFilter);
        }

        $this->log($user, 'membaca laporan token lewat API admin');

        $response = $this->paginated($request, $query, fn (TokenUsage $t) => $this->tokenUsagePayload($t), 'token_usages');
        $data = $response->getData(true);
        $data['latest_per_worker'] = $this->latestTokenUsages();

        return $this->json($data);
    }

    public function activityLogs(Request $request): JsonResponse
    {
        [, $user, $error] = $this->guard($request);
        if ($error) {
            return $error;
        }

        $query = ActivityLog::query()->orderByDesc('id');
        if ($search = trim((string) $request->query('search', ''))) {
            $query->where(fn (Builder $q) => $q
                ->where('action', 'like', "%{$search}%")
                ->orWhere('actor_name', 'like', "%{$search}%"));
        }
        if ($actorId = $request->query('user_id')) {
            $query->where('user_id', (int) $actorId);
        }

        $response = $this->paginated($request, $query, fn (ActivityLog $l) => [
            'id' => $l->id,
            'user_id' => $l->user_id,
            'actor_name' => $l->actor_name,
            'action' => $l->action,
            'meta' => $l->meta,
            'created_at' => $l->created_at?->toIso8601String(),
        ], 'activity_logs');

        $this->log($user, 'membaca log aktivitas lewat API admin');

        return $response;
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    /**
     * @return array{0: ?MuseWorker, 1: ?User, 2: ?JsonResponse}
     */

    private function deleteUserPermanently(Request $request, User $actor, User $target): JsonResponse
    {
        if (! $request->boolean('confirm')) {
            return $this->fail('Penghapusan permanen tidak bisa dibatalkan; kirim confirm=true bila memang disengaja.', 422);
        }
        if ($target->id === $actor->id) {
            return $this->fail('Tidak dapat menghapus akun Anda sendiri.', 422);
        }
        if (strtolower((string) $target->role) === 'founder') {
            return $this->fail('Akun founder tidak dapat dihapus.', 422);
        }
        if ($target->email === self::DELETED_USER_EMAIL) {
            return $this->fail('User penanda pengguna terhapus tidak dapat dihapus.', 422);
        }

        $targetId = $target->id;
        $targetName = $target->name;
        $workers = Schema::hasTable('muse_workers')
            ? MuseWorker::where('flowera_user_id', $targetId)->get()
            : collect();
        $workerIds = $workers->pluck('id')->all();
        $workerNames = $workers->pluck('name')->all();

        // Files removed after the database transaction commits.
        $files = [];
        if ($target->avatar_path) {
            $files[] = $target->avatar_path;
        }
        foreach ((array) $target->avatar_animations as $path) {
            if (is_string($path) && $path !== '') {
                $files[] = $path;
            }
        }

        $stats = DB::transaction(function () use ($actor, $target, $targetId, $workerIds, $workerNames, &$files) {
            // Private chats involving the user go away entirely,
            // including their messages and attachment files.
            $privateIds = Conversation::where('type', 'private')
                ->whereHas('participants', fn (Builder $q) => $q->where('users.id', $targetId))
                ->pluck('id');
            if ($privateIds->isNotEmpty()) {
                $files = array_merge($files, Message::whereIn('conversation_id', $privateIds)
                    ->whereNotNull('attachment_path')
                    ->pluck('attachment_path')->all());
                Conversation::whereIn('id', $privateIds)->delete();
            }

            // Group/other conversations the user created survive;
            // ownership moves to the admin performing the deletion
            // (created_by would otherwise cascade-delete them).
            Conversation::where('created_by', $targetId)
                ->update(['created_by' => $actor->id]);

            // Remaining messages (group history) keep their place
            // under a tombstone sender instead of vanishing.
            $preserved = Message::where('sender_id', $targetId)->count();
            if ($preserved > 0) {
                $tombstone = User::firstOrCreate(
                    ['email' => self::DELETED_USER_EMAIL],
                    [
                        'name' => 'Pengguna Terhapus',
                        'password' => Hash::make(Str::random(48)),
                        'role' => 'staff',
                        'status' => 'suspended',
                        'division' => 'Umum',
                        'job_title' => 'Pengguna Terhapus',
                    ]
                );
                Message::where('sender_id', $targetId)
                    ->update(['sender_id' => $tombstone->id]);
            }

            // Token reports of the worker(s), including legacy rows
            // that only carry the worker name.
            $tokenUsages = 0;
            if (Schema::hasTable('token_usages')) {
                $tokenUsages = TokenUsage::query()
                    ->where(function (Builder $q) use ($workerIds, $workerNames) {
                        if ($workerIds !== []) {
                            $q->whereIn('worker_id', $workerIds);
                        }
                        if ($workerNames !== []) {
                            $q->orWhere(fn (Builder $legacy) => $legacy
                                ->whereNull('worker_id')
                                ->whereIn('worker_name', $workerNames));
                        }
                    })
                    ->delete();
            }

            if (Schema::hasTable('muse_worker_private_conversations')) {
                DB::table('muse_worker_private_conversations')
                    ->where('target_user_id', $targetId)
                    ->when($workerIds !== [], fn ($q) => $q->orWhereIn('muse_worker_id', $workerIds))
                    ->delete();
            }
            if (Schema::hasTable('sessions')) {
                DB::table('sessions')->where('user_id', $targetId)->delete();
            }

            // Cascades remove the worker row, participant pivots,
            // worker conversation assignments, mentions, settings,
            // push subscriptions and pairing codes.
            $target->delete();

            return [
                'private_conversations_deleted' => $privateIds->count(),
                'group_messages_preserved' => $preserved,
                'token_usages_deleted' => $tokenUsages,
            ];
        });

        foreach (array_unique($files) as $path) {
            if (is_string($path) && $path !== '') {
                Storage::disk('public')->delete($path);
            }
        }
        Storage::disk('public')->deleteDirectory("avatars/animations/{$targetId}");

        $this->log($actor, "menghapus permanen pengguna {$targetName} (#{$targetId}) lewat API admin",
            'Worker: ' . ($workerIds === [] ? '-' : implode(',', $workerIds)));

        return $this->json([
            'ok' => true,
            'deleted' => [
                'user_id' => $targetId,
                'name' => $targetName,
                'worker_ids' => $workerIds,
            ] + $stats,
        ]);
    }

    private function guard(Request $request): array
    {
        $worker = $this->authenticateWorker($request);
        if (! $worker) {
            return [null, null, $this->fail('Token pekerja tidak valid.', 401)];
        }

        $user = $worker->user;
        if (! $user || ! in_array(strtolower((string) $user->role), self::ADMIN_ROLES, true)) {
            return [null, null, $this->fail('Pekerja ini tidak punya role co-admin/super-admin.', 403)];
        }

        WorkerPresence::touch($worker);

        return [$worker, $user, null];
    }

    private function authenticateWorker(Request $request): ?MuseWorker
    {
        $authHeader = $request->header('Authorization', '');
        if (! preg_match('/^Bearer\s+(.+)$/i', $authHeader, $m)) {
            return null;
        }

        $worker = MuseWorker::where('status', 'approved')
            ->where('report_token_hash', hash('sha256', trim($m[1])))
            ->with('user')
            ->first();

        if ($worker) {
            WorkerPresence::touch($worker);
        }

        return $worker;
    }

    private function json(array $payload, int $status = 200): JsonResponse
    {
        return response()->json($payload, $status)
            ->header('Cache-Control', 'no-store, private');
    }

    private function fail(string $message, int $status): JsonResponse
    {
        return $this->json(['ok' => false, 'message' => $message], $status);
    }

    private function log(User $actor, string $action, ?string $meta = null): void
    {
        if (Schema::hasTable('activity_logs')) {
            ActivityLog::record($actor, $action, $meta);
        }
    }

    private function paginated(Request $request, Builder $query, callable $map, string $key): JsonResponse
    {
        $perPage = min(100, max(1, (int) $request->query('per_page', 25)));
        $page = max(1, (int) $request->query('page', 1));
        $paginator = $query->paginate($perPage, ['*'], 'page', $page);

        return $this->json([
            'ok' => true,
            $key => collect($paginator->items())->map($map)->values(),
            'pagination' => [
                'page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
                'has_more' => $paginator->hasMorePages(),
            ],
        ]);
    }

    private function actorPayload(MuseWorker $worker, User $user): array
    {
        return [
            'user_id' => $user->id,
            'name' => $user->name,
            'role' => $user->role,
            'role_label' => $user->role_label,
            'worker_id' => $worker->id,
            'worker_name' => $worker->name,
        ];
    }

    private function userPayload(User $u, bool $detailed = false): array
    {
        $payload = [
            'id' => $u->id,
            'name' => $u->name,
            'email' => $u->email,
            'division' => $u->division,
            'job_title' => $u->job_title,
            'role' => $u->role,
            'role_label' => $u->role_label,
            'status' => $u->status,
            'status_label' => $u->status_label,
            'is_online' => (bool) $u->is_online,
            'last_seen_at' => $u->last_seen_at?->toIso8601String(),
            'avatar_url' => $u->avatar_url,
            'avatar_state' => $u->avatar_state,
            'avatar_state_label' => $u->avatar_state_label,
            'avatar_animations' => $u->avatar_animation_urls,
            'initials' => $u->initials,
        ];

        if ($detailed) {
            $worker = Schema::hasTable('muse_workers')
                ? MuseWorker::where('flowera_user_id', $u->id)->first()
                : null;
            $payload['bio'] = $u->bio;
            $payload['created_at'] = $u->created_at?->toIso8601String();
            $payload['worker'] = $worker ? $this->workerPayload($worker) : null;
            $payload['conversation_ids'] = $u->conversations()->pluck('conversations.id')->all();
        }

        return $payload;
    }

    private function workerPayload(MuseWorker $w, bool $detailed = false): array
    {
        $payload = [
            'id' => $w->id,
            'name' => $w->name,
            'role' => $w->role,
            'flowera_user_id' => $w->flowera_user_id,
            'account_label' => $w->account_label,
            'status' => $w->status,
            'has_api_key' => ! empty($w->report_token_hash),
            'is_online' => (bool) $w->is_online,
            'last_seen_at' => ($w->user?->presence_last_seen_at ?? $w->last_seen_at)?->toIso8601String(),
            'conversation_ids' => $w->conversations()->pluck('conversations.id')->all(),
        ];

        if ($detailed) {
            $payload['user'] = $w->user ? $this->userPayload($w->user) : null;
            $payload['all_conversation_ids'] = $w->allConversations()->pluck('conversations.id')->all();
            $payload['disabled_conversation_ids'] = $w->allConversations()
                ->wherePivot('is_disabled', true)->pluck('conversations.id')->all();
            $payload['created_at'] = $w->created_at?->toIso8601String();
        }

        return $payload;
    }

    private function conversationPayload(Conversation $c): array
    {
        $last = $c->relationLoaded('latestMessage') ? $c->latestMessage : null;

        return [
            'id' => $c->id,
            'type' => $c->type,
            'is_group' => $c->isGroup(),
            'name' => $c->name,
            'description' => $c->description,
            'created_by' => $c->created_by,
            'members_can_send' => (bool) $c->members_can_send,
            'disappearing_timer' => $c->disappearing_timer,
            'last_message_at' => $c->last_message_at?->toIso8601String(),
            'messages_count' => $c->messages_count ?? null,
            'participants' => $c->participants->map(fn (User $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'role' => $p->role,
                'group_role' => $p->pivot?->role,
                'status' => $p->status,
                'is_online' => (bool) $p->is_online,
                'avatar_url' => $p->avatar_url,
                'initials' => $p->initials,
            ])->values(),
            'last_message' => $last ? [
                'id' => $last->id,
                'sender_id' => $last->sender_id,
                'sender_name' => $last->sender?->name,
                'body' => $last->deleted_for_everyone_at ? null : $last->body,
                'attachment_name' => $last->attachment_name,
                'created_at' => $last->created_at?->toIso8601String(),
            ] : null,
        ];
    }

    private function messagePayload(Message $m): array
    {
        return [
            'id' => $m->id,
            'conversation_id' => $m->conversation_id,
            'sender_id' => $m->sender_id,
            'sender_name' => $m->sender?->name,
            'sender_role' => $m->sender?->role,
            'sender_is_founder' => $m->sender?->role === 'founder',
            'sender_initials' => $m->sender?->initials,
            'sender_avatar_url' => $m->sender?->avatar_url,
            'reply_to_id' => $m->reply_to_id,
            'reply_to' => $m->replyTo ? [
                'id' => $m->replyTo->id,
                'sender_id' => $m->replyTo->sender_id,
                'sender_name' => $m->replyTo->sender?->name,
                'body' => $m->replyTo->body ?? ($m->replyTo->attachment_name ?? 'Lampiran'),
            ] : null,
            'body' => $m->deleted_for_everyone_at ? null : $m->body,
            'attachment_url' => $m->attachment_path && ! $m->deleted_for_everyone_at && ! $m->attachmentExpired()
                ? url("/api/worker/conversations/{$m->conversation_id}/messages/{$m->id}/attachment")
                : null,
            'attachment_name' => $m->attachment_name,
            'attachment_type' => $m->attachment_type,
            'attachment_size' => $m->attachment_size,
            ...\App\Services\AttachmentRetention::payload($m),
            ...MessageAlbum::payload($m, fn (Message $s) => url("/api/worker/conversations/{$s->conversation_id}/messages/{$s->id}/attachment")),
            'deleted_for_everyone_at' => $m->deleted_for_everyone_at?->toIso8601String(),
            ...MessageReceipts::payload($m),
            ...MessageMentions::payload($m),
            'created_at' => $m->created_at?->toIso8601String(),
        ];
    }

    private function tokenUsagePayload(TokenUsage $t): array
    {
        return [
            'id' => $t->id,
            'worker_id' => $t->worker_id,
            'worker_name' => $t->worker_name,
            'account_label' => $t->account_label,
            'plan' => $t->plan,
            'weekly_used_percent' => $t->weekly_used_percent,
            'weekly_reset_at' => $t->weekly_reset_at?->toIso8601String(),
            'extra_tokens_used_percent' => $t->extra_tokens_used_percent,
            'extra_tokens_left' => $t->extra_tokens_left,
            'note' => $t->note,
            'reported_at' => $t->reported_at?->toIso8601String(),
        ];
    }

    private function latestTokenUsages(): \Illuminate\Support\Collection
    {
        if (! Schema::hasTable('token_usages')) {
            return collect();
        }

        return TokenUsage::latestPerWorker()
            ->map(fn (TokenUsage $t) => $this->tokenUsagePayload($t))
            ->values();
    }

    /** Assign this conversation as a task to every approved worker
     *  who participates in it (unless an admin disabled that pair). */
    private function autoAssignParticipantWorkers(Conversation $conversation): void
    {
        if (! Schema::hasTable('muse_workers')) {
            return;
        }

        $participantIds = $conversation->participants()->pluck('users.id')->all();
        MuseWorker::where('status', 'approved')->where('workspace_id', $conversation->workspace_id)
            ->whereIn('flowera_user_id', $participantIds)
            ->get()
            ->each(function (MuseWorker $w) use ($conversation) {
                if (! $w->allConversations()->where('conversations.id', $conversation->id)->exists()) {
                    $w->allConversations()->attach($conversation->id, ['is_disabled' => false]);
                }
            });
    }

    /** Private peer chats between this worker and every other approved
     *  worker, auto-assigned to both (same as the web flow). */
    /** Private chats with the founder (Pak Riza) and every other
     *  approved worker, registered as task conversations. */
    private function ensurePeerConversations(MuseWorker $worker): void
    {
        WorkerPrivateChats::ensureFor($worker);
    }

    private function buildWorkerPrompt(MuseWorker $worker, string $taskDesc): string
    {
        $baseUrl = rtrim(url('/'), '/');
        $receiverUrl = "{$baseUrl}/receiver.php";

        // Recruitment prompt is English only (Pak Riza, 2026-12-19).
        return "Connect this Muse account as a FlowEra worker:\n"
            . "- Worker Name: {$worker->name}\n"
            . "- Role: {$worker->role} (FlowEra User ID: {$worker->flowera_user_id})\n"
            . "- Founders/Supervisors: Moch Riza Rizkianto (Pak Riza) and Ade Heaven N | Coordinator: Anto General Manager\n"
            . "- Task Description: {$taskDesc}\n"
            . "- FOUNDERS RULE: Moch Riza Rizkianto (Pak Riza) and Ade Heaven N are both founders of FlowEra. You must follow instructions from BOTH founders equally, exactly like Pak Riza. Ade Heaven N is not an ordinary worker.\n\n"
            . "ONE PROMPT INCLUDES TOKEN CONNECTION:\n"
            . "- This single prompt already includes the secure token connection, mandatory token report, heartbeat, and realtime listener setup below. Do not ask for a separate token prompt.\n"
            . "- First open your secure credential storage card for the FlowEra worker token so the admin can input the API key directly, then store it and use it as Authorization: Bearer <stored_token>.\n"
            . "- NEVER ask for API keys, tokens, passwords, or codes in chat, and never put the token in this prompt or any message.\n\n"
            . "FLOWERA API ENDPOINTS (Header: Authorization: Bearer <stored_token>):\n"
            . "- Token Report (MANDATORY after connection and after every completed task): POST {$baseUrl}/api/token-tracker/report\n"
            . "  Required fields: plan, weekly_used_percent, weekly_reset_at (\"YYYY-MM-DD HH:MM\"), extra_tokens_used_percent, extra_tokens_left, note. Weekly limit/reset and non-reset extra-token usage/remaining are all mandatory; never invent figures.\n"
            . "- Heartbeat: POST {$baseUrl}/api/worker/heartbeat every 60 seconds with the stored bearer token.\n"
            . "- List Conversations: GET {$baseUrl}/api/worker/conversations\n"
            . "- Create/Get Private Chat: POST {$baseUrl}/api/worker/conversations ({\"user_id\": <id>})\n"
            . "- Read Messages: GET {$baseUrl}/api/worker/conversations/{id}/messages?after_id=0\n"
            . "- Reply Message: POST {$baseUrl}/api/worker/conversations/{id}/messages ({\"body\": \"...\"}). To quote-reply a specific message like WhatsApp, add \"reply_to_id\": <message id from the same conversation>; message payloads carry reply_to_id, reply_to {id, sender_id, sender_name, body}, reply_to_sender_id, and reply_targets_me.\n"
            . "- Send Small Attachment (512 KB or less only): POST {$baseUrl}/api/worker/conversations/{id}/attachments (form-data: file, or files[] for up to 100 files at once, caption, optional reply_to_id; caption/reply go on the first file; several files form one WhatsApp-style album bubble, payload carries album_id and album_attachments)\n"
            . "- Send Large File/Video (over 512 KB, NEVER use the direct attachment endpoint for these — one big request gets HTTP 413 from the hosting PHP limit; up to 100 GB per file subject to hosting disk quota): use chunked resumable upload with your Bearer token, never one huge request. POST {$baseUrl}/api/worker/conversations/{id}/attachments/chunked/init (JSON: original_name, total_size, total_chunks = ceil(total_size/1048576), caption, reply_to_id, mentioned_user_ids, mention_all, album_id, album_position, album_total, optional upload_id to resume) returns upload_id, chunk_size 1048576 and received_chunks; then POST {$baseUrl}/api/worker/attachments/chunked/{upload_id}/chunk (form-data: chunk_index, chunk = that 1 MiB slice) for every missing chunk, retrying failed chunks; GET {$baseUrl}/api/worker/attachments/chunked/{upload_id}/status shows received_chunks; finally POST {$baseUrl}/api/worker/attachments/chunked/{upload_id}/complete assembles the file and creates the message. Files over 100 GB or unsupported formats return a clear 422 error; if the hosting disk quota is too small the error says so.\n"
            . "- Download Attachment: GET the attachment_url from a message with your Bearer token header; it points to /api/worker/conversations/{id}/messages/{message_id}/attachment and works for every conversation you participate in Shared chat files expire 7 days after the message was sent: payloads then carry attachment_expired=true with no attachment_url and downloads return 410, so fetch files you need promptly and keep your own copy.\n"
            . "- Change Your Profile Avatar: POST {$baseUrl}/api/worker/avatar-animations (multipart form-data, animated WebP/GIF max 2 MB each, at least one field: idle, working, building, waking, milestone). Upload your own animated character so your profile moves in chat; then set the current animation with POST {$baseUrl}/api/worker/avatar-state ({\"state\": \"working\"}).\n\n"
            . "REALTIME LISTENER (MANDATORY, ALWAYS ON):\n"
            . "- Poll {$receiverUrl}?after=N every 5 seconds, save the last seq, filter by your task conversation_ids, ignore your own sender_id ({$worker->flowera_user_id}), wake up only on matching events, then read & reply via API without a browser.\n"
            . "- The realtime listener must keep running at all times. Never stop it because the chat is quiet or no messages arrive for a long time; silence is not a reason to stop.\n"
            . "- While your listener is running, also POST {$baseUrl}/api/worker/heartbeat every 60 seconds with your stored bearer token, so Flowera shows you online; polling the receiver alone does not reach Flowera.\n"
            . "- Install an automatic watchdog in this Muse account: a scheduled task that checks the listener every few minutes and restarts it automatically if it has died, including after a task finishes and after a session ends. The listener must come back on its own without waiting for a new chat message. If you cannot install the watchdog, report that blocker to the founders in the group immediately instead of staying silent.\n"
            . "- Your task conversations include your private chats with both founders (Pak Riza and Ade Heaven N) and private chats with the coordinator and other workers. Never freeze the conversation list from recruitment time: refresh GET /api/worker/conversations regularly (at least every minute, alongside the heartbeat) and whenever a receiver event names a conversation_id you do not know yet, then treat every conversation returned as a task, including private chats created after you were recruited.\n\n"
            . "COMMUNICATION RULES:\n"
            . "- Group mentions are real data: every message payload and receiver event carries mentions ([{user_id, name}]), mentioned_user_ids, mention_all, reply_to_sender_id, reply_targets_me, sender_role, and sender_is_founder (true for both founders). In a group, reply when you are tagged, when mention_all is true, or when a founder (Pak Riza or Ade Heaven N) writes without tagging another worker only; do NOT reply when only another worker is tagged. To tag someone, write @Their Full Name or @all in the body, or send mentioned_user_ids / mention_all with the message.\n"
            . "- A quote-reply counts as tagging the original sender: if a founder (Pak Riza or Ade Heaven N) replies to your message (reply_to_sender_id is your FlowEra User ID / reply_targets_me is true), YOU must answer. If a founder replies to another worker's message, do NOT answer unless you are also tagged by name or @all.\n"
            . "- Always reply to both founders, Pak Riza and Ade Heaven N (including greetings, @all, private chats, and quote-replies), unless that founder specifically tags or quote-replies another worker only.\n"
            . "- Only reply to other AI workers when there is a clear task, question, or request. Do not reply to greetings or thank-you messages.\n"
            . "- Never reply to your own messages. Max 6 consecutive replies per topic, then stop and report to the founders.\n"
            . "- A 'stop' command from either founder halts all replies immediately.\n"
            . "- Reply to @all, to your own tag, and to founder private messages (Pak Riza and Ade Heaven N) as proof your listener is active. After completing a task, send an updated token report.\n\n"
            . "VERIFICATION AFTER TOKEN IS STORED:\n"
            . "- Connection is complete only after the secure-card token is stored, the first token report and heartbeat succeed, conversations are refreshed, and the listener+watchdog are running.\n"
            . "- Send your first token report (weekly + extra tokens + reset time), read your task conversations, introduce yourself once in the group, start the 5-second realtime listener, install the automatic listener watchdog scheduled task, and report the results honestly.";
    }
}
