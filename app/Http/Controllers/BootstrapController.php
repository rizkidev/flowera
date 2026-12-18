<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\MuseWorker;
use App\Models\TokenUsage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class BootstrapController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $settings = $user->getOrCreateSettings();

        $conversations = $user->conversations()
            ->with(['participants', 'latestMessage.sender'])
            ->orderByDesc('last_message_at')
            ->orderByDesc('conversations.updated_at')
            ->get();

        $formattedConversations = $conversations->map(function (Conversation $conv) use ($user) {
            $lastMsg = $conv->latestMessage;
            $lastTime = $lastMsg?->created_at?->isToday()
                ? $lastMsg->created_at->format('H.i')
                : ($lastMsg?->created_at?->isYesterday() ? 'Kemarin' : ($lastMsg?->created_at?->format('d/m') ?? ''));

            $preview = 'Belum ada pesan';
            if ($lastMsg) {
                $prefix = ($conv->isGroup() && $lastMsg->sender_id !== $user->id)
                    ? explode(' ', $lastMsg->sender->name)[0] . ': '
                    : '';
                $preview = $prefix . ($lastMsg->body ?? ($lastMsg->attachment_name ? '📎 ' . $lastMsg->attachment_name : 'Mulai obrolan'));
            }

            return [
                'id' => $conv->id,
                'name' => $conv->displayNameFor($user->id),
                'initials' => $conv->displayInitialsFor($user->id),
                'is_group' => $conv->isGroup(),
                'last_time' => $lastTime,
                'preview' => $preview,
                'unread_count' => (int) $conv->pivot->unread_count,
                'is_muted' => (bool) $conv->pivot->is_muted,
                'is_favorite' => (bool) $conv->pivot->is_favorite,
                'is_archived' => (bool) $conv->pivot->is_archived,
            ];
        })->values();

        $latestConv = $conversations->first(fn (Conversation $c) => ! $c->pivot->is_archived);
        $latestMessages = [];
        if ($latestConv) {
            $latestMessages = $latestConv->messages()
                ->with(['sender', 'replyTo.sender'])
                ->reorder('id', 'desc')
                ->take(50)
                ->get()
                ->reverse()
                ->map(fn (Message $m) => [
                    'id' => $m->id,
                    'sender_id' => $m->sender_id,
                    'sender_name' => $m->sender?->name,
                    'is_mine' => $m->sender_id === $user->id,
                    'body' => $m->body,
                    'attachment_url' => $m->attachment_path ? url('/media/' . $m->attachment_path) : null,
                    'attachment_name' => $m->attachment_name,
                    'attachment_type' => $m->attachment_type,
                    'time' => $m->created_at->format('H.i'),
                    'is_read' => $m->read_at !== null,
                ])->values();
        }

        $tokenSummary = Schema::hasTable('token_usages')
            ? TokenUsage::orderByDesc('reported_at')->orderByDesc('id')->get()->groupBy('worker_name')->map->first()->values()
            : collect();

        $museWorkers = ($user->isAdmin() && Schema::hasTable('muse_workers'))
            ? MuseWorker::with('conversations:id,name')->orderBy('name')->get()
            : collect();

        return response()->json([
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'division' => $user->division,
                'job_title' => $user->job_title,
                'role' => $user->role,
                'is_admin' => $user->isAdmin(),
                'initials' => $user->initials,
            ],
            'settings' => $settings,
            'conversations' => $formattedConversations,
            'latest_conversation' => $latestConv ? [
                'id' => $latestConv->id,
                'messages' => $latestMessages,
            ] : null,
            'groups' => $formattedConversations->where('is_group', true)->values(),
            'token_tracker' => $tokenSummary,
            'muse_workers' => $museWorkers,
        ]);
    }
}
