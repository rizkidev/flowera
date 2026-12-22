<?php

namespace App\Http\Controllers;

use App\Models\BlockedUser;
use App\Models\Conversation;
use App\Models\Report;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ContactController extends Controller
{
    public function show(Request $request, User $user): View
    {
        $currentUser = $request->user();
        abort_unless($currentUser->canAccessUser($user), 403);

        $privateConversation = Conversation::where('type', 'private')
            ->whereHas('participants', fn ($q) => $q->where('users.id', $currentUser->id))
            ->whereHas('participants', fn ($q) => $q->where('users.id', $user->id))
            ->with(['messages.sender'])
            ->first();

        $participant = $privateConversation?->participantRecords()
            ->where('user_id', $currentUser->id)
            ->first();

        $sharedGroups = Conversation::where('type', 'group')
            ->whereHas('participants', fn ($q) => $q->where('users.id', $currentUser->id))
            ->whereHas('participants', fn ($q) => $q->where('users.id', $user->id))
            ->with('participants')
            ->get();

        $isBlocked = $currentUser->hasBlocked($user->id);

        return view('contacts.show', [
            'currentUser' => $currentUser,
            'settings' => $currentUser->getOrCreateSettings(),
            'contact' => $user,
            'privateConversation' => $privateConversation,
            'participant' => $participant,
            'sharedGroups' => $sharedGroups,
            'isBlocked' => $isBlocked,
            'recentMessages' => $privateConversation?->messages->take(-5) ?? collect(),
        ]);
    }

    public function toggleBlock(Request $request, User $user): RedirectResponse
    {
        $currentUser = $request->user();
        abort_unless($currentUser->canAccessUser($user), 403);

        if ($currentUser->id === $user->id) {
            return back();
        }

        $existing = BlockedUser::where('user_id', $currentUser->id)
            ->where('blocked_user_id', $user->id)
            ->first();

        if ($existing) {
            $existing->delete();
            $msg = "{$user->name} berhasil dibuka blokirnya.";
        } else {
            BlockedUser::create([
                'user_id' => $currentUser->id,
                'blocked_user_id' => $user->id,
                'reason' => 'Diblokir oleh pengguna',
            ]);
            $msg = "{$user->name} telah diblokir.";
        }

        return back()->with('status', $msg);
    }

    public function report(Request $request, User $user): RedirectResponse
    {
        abort_unless($request->user()->canAccessUser($user), 403);
        Report::create([
            'reporter_id' => $request->user()->id,
            'reported_user_id' => $user->id,
            'reason' => $request->input('reason', 'Laporan kontak dari pengguna'),
        ]);

        return back()->with('status', "Laporan terhadap {$user->name} telah dikirim ke Admin.");
    }
}
