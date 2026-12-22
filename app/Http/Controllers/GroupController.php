<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Report;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class GroupController extends Controller
{
    public function create(Request $request): View
    {
        $users = User::visible()->sameWorkspaceAs($request->user())->where('id', '!=', $request->user()->id)
            ->where('status', 'aktif')
            ->orderBy('name')
            ->take(200)
            ->get();

        return view('groups.create', [
            'user' => $request->user(),
            'settings' => $request->user()->getOrCreateSettings(),
            'users' => $users,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'disappearing_timer' => ['nullable', 'in:off,24h,7d,90d'],
            'members_can_send' => ['nullable', 'boolean'],
            'members' => ['nullable', 'array'],
            'members.*' => ['integer', 'exists:users,id'],
        ]);

        $creator = $request->user();
        $memberIds = array_values(array_unique(array_map('intval', $data['members'] ?? [])));
        if ($memberIds && User::whereIn('id', $memberIds)->get()->contains(fn (User $u) => ! $creator->canAccessUser($u))) {
            abort(403, 'Anggota berada di workspace lain.');
        }

        $conversation = Conversation::create([
            'workspace_id' => $creator->workspace_id,
            'type' => 'group',
            'name' => $data['name'],
            'description' => $data['description'] ?? 'Grup koordinasi tim Flow Era.',
            'created_by' => $creator->id,
            'disappearing_timer' => $data['disappearing_timer'] ?? 'off',
            'members_can_send' => $request->boolean('members_can_send', true),
            'is_encrypted' => true,
            'last_message_at' => now(),
        ]);

        $attachments = [
            $creator->id => ['role' => 'admin', 'unread_count' => 0, 'joined_at' => now()],
        ];
        foreach (($data['members'] ?? []) as $memberId) {
            if ((int) $memberId !== $creator->id) {
                $attachments[(int) $memberId] = ['role' => 'member', 'unread_count' => 1, 'joined_at' => now()];
            }
        }
        $conversation->participants()->attach($attachments);

        Message::create([
            'conversation_id' => $conversation->id,
            'sender_id' => $creator->id,
            'body' => "Grup \"{$conversation->name}\" telah dibuat. Selamat berkolaborasi!",
        ]);

        ActivityLog::record($creator, "membuat grup baru {$conversation->name}");

        return redirect()->route('chat.show', $conversation)->with('status', 'Grup baru berhasil dibuat!');
    }

    public function show(Request $request, Conversation $conversation): View
    {
        abort_unless($conversation->isGroup(), 404);
        $user = $request->user();
        $participant = $conversation->participantRecords()->where('user_id', $user->id)->first();
        abort_unless($participant !== null, 403);

        $conversation->load(['participants', 'creator']);

        $mediaMessages = $conversation->messages()
            ->whereNotNull('attachment_path')
            ->where('created_at', '>', \App\Services\AttachmentRetention::cutoff())
            ->latest('id')
            ->take(60)
            ->get();
        $recentMessages = $conversation->messages()
            ->with('sender')
            ->reorder('id', 'desc')
            ->take(6)
            ->get()
            ->reverse()
            ->values();

        $memberIds = $conversation->participants->pluck('id')->all();
        $addableUsers = User::visible()->sameWorkspaceAs($user)->where('status', 'aktif')
            ->whereNotIn('id', $memberIds)
            ->orderBy('name')
            ->take(200)
            ->get();

        return view('groups.show', [
            'user' => $user,
            'settings' => $user->getOrCreateSettings(),
            'conversation' => $conversation,
            'participant' => $participant,
            'mediaMessages' => $mediaMessages,
            'addableUsers' => $addableUsers,
            'recentMessages' => $recentMessages,
        ]);
    }

    public function update(Request $request, Conversation $conversation): RedirectResponse
    {
        abort_unless($conversation->isGroup(), 404);
        $participant = $conversation->participantRecords()->where('user_id', $request->user()->id)->firstOrFail();
        abort_unless($participant->role === 'admin' || $request->user()->isAdmin(), 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'disappearing_timer' => ['nullable', 'in:off,24h,7d,90d'],
            'members_can_send' => ['nullable', 'boolean'],
        ]);

        $conversation->update([
            'name' => $data['name'],
            'description' => $data['description'] ?? $conversation->description,
            'disappearing_timer' => $data['disappearing_timer'] ?? $conversation->disappearing_timer,
            'members_can_send' => $request->boolean('members_can_send', $conversation->members_can_send),
        ]);

        return back()->with('status', 'Informasi grup berhasil diperbarui.');
    }

    public function addMember(Request $request, Conversation $conversation): RedirectResponse
    {
        abort_unless($conversation->isGroup(), 404);
        $participant = $conversation->participantRecords()->where('user_id', $request->user()->id)->firstOrFail();
        abort_unless($participant->role === 'admin' || $request->user()->isAdmin(), 403);

        $data = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
        ]);

        $target = User::findOrFail($data['user_id']);
        abort_unless($request->user()->canAccessUser($target) && (int) $conversation->workspace_id === (int) $target->workspace_id, 403, 'Anggota berada di workspace lain.');
        if (! $conversation->participants()->where('users.id', $data['user_id'])->exists()) {
            $conversation->participants()->attach($data['user_id'], [
                'role' => 'member',
                'joined_at' => now(),
            ]);
        }

        return back()->with('status', 'Anggota berhasil ditambahkan ke grup.');
    }

    public function toggleAdmin(Request $request, Conversation $conversation, User $member): RedirectResponse
    {
        abort_unless($conversation->isGroup(), 404);
        $actor = $conversation->participantRecords()->where('user_id', $request->user()->id)->firstOrFail();
        abort_unless($actor->role === 'admin' || $request->user()->isAdmin(), 403);

        $target = $conversation->participantRecords()->where('user_id', $member->id)->firstOrFail();
        $target->update(['role' => $target->role === 'admin' ? 'member' : 'admin']);

        return back()->with('status', "Role {$member->name} di grup diperbarui.");
    }

    public function removeMember(Request $request, Conversation $conversation, User $member): RedirectResponse
    {
        abort_unless($conversation->isGroup(), 404);
        $actor = $conversation->participantRecords()->where('user_id', $request->user()->id)->firstOrFail();
        abort_unless($actor->role === 'admin' || $request->user()->isAdmin(), 403);

        $conversation->participants()->detach($member->id);
        $this->revokeWorkerAssignment($conversation, $member->id);

        return back()->with('status', "{$member->name} telah dikeluarkan dari grup.");
    }

    public function leave(Request $request, Conversation $conversation): RedirectResponse
    {
        abort_unless($conversation->isGroup(), 404);
        $conversation->participants()->detach($request->user()->id);
        $this->revokeWorkerAssignment($conversation, $request->user()->id);

        return redirect()->route('chat.index')->with('status', "Anda telah keluar dari grup {$conversation->name}.");
    }

    private function revokeWorkerAssignment(Conversation $conversation, int $userId): void
    {
        // A Muse worker removed from (or leaving) a group loses its
        // task assignment for that conversation immediately.
        \App\Models\MuseWorker::where('flowera_user_id', $userId)->get()
            ->each(fn ($worker) => $worker->allConversations()->detach($conversation->id));
    }

    public function report(Request $request, Conversation $conversation): RedirectResponse
    {
        Report::create([
            'reporter_id' => $request->user()->id,
            'reported_conversation_id' => $conversation->id,
            'reason' => $request->input('reason', 'Dilaporkan oleh anggota grup'),
        ]);

        return back()->with('status', 'Laporan grup telah dikirim ke Admin IT.');
    }
}
