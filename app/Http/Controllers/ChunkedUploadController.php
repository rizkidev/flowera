<?php

namespace App\Http\Controllers;

use App\Events\MessageSent;
use App\Models\ChunkedUpload;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\MuseWorker;
use App\Models\User;
use App\Services\MuseWebhook;
use App\Services\WebPushService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class ChunkedUploadController extends Controller
{
    public function init(Request $request, Conversation $conversation): JsonResponse
    {
        [$user, $isWorker] = $this->resolveActor($request, $conversation);
        if (! $user) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }
        if ($denied = $this->sendDeniedReason($conversation, $user)) {
            return response()->json(['error' => $denied], 403);
        }

        $data = $request->validate([
            'original_name' => ['required', 'string', 'max:255'],
            'mime_type' => ['nullable', 'string', 'max:120'],
            'total_size' => ['required', 'integer', 'min:1'],
            'total_chunks' => ['required', 'integer', 'min:1'],
            'caption' => ['nullable', 'string', 'max:5000'],
            'reply_to_id' => ['nullable', 'integer',
                \Illuminate\Validation\Rule::exists('messages', 'id')
                    ->where('conversation_id', $conversation->id)],
        ]);

        $storageDir = storage_path('app/public');
        File::ensureDirectoryExists($storageDir);
        $freeBytes = @disk_free_space($storageDir);
        if ($freeBytes !== false && $freeBytes < ($data['total_size'] + 52428800)) {
            $freeMb = round($freeBytes / 1048576, 1);
            $needMb = round($data['total_size'] / 1048576, 1);

            return response()->json([
                'error' => "Ruang disk hosting tidak cukup (tersisa {$freeMb} MB, dibutuhkan {$needMb} MB).",
            ], 422);
        }

        $this->cleanupExpired();

        $upload = ChunkedUpload::create([
            'upload_id' => (string) Str::uuid(),
            'user_id' => $user->id,
            'conversation_id' => $conversation->id,
            'original_name' => $data['original_name'],
            'mime_type' => $data['mime_type'] ?: 'application/octet-stream',
            'total_size' => $data['total_size'],
            'total_chunks' => $data['total_chunks'],
            'received_chunks' => [],
            'caption' => $data['caption'] ?? null,
            'reply_to_id' => $data['reply_to_id'] ?? null,
            'is_worker' => $isWorker,
            'expires_at' => now()->addHours(24),
        ]);

        return response()->json([
            'ok' => true,
            'upload_id' => $upload->upload_id,
            'chunk_size' => 2097152,
            'received_chunks' => [],
        ]);
    }

    public function uploadChunk(Request $request, string $uploadId): JsonResponse
    {
        $upload = ChunkedUpload::where('upload_id', $uploadId)->firstOrFail();
        [$user] = $this->resolveActor($request, Conversation::findOrFail($upload->conversation_id));
        if (! $user || $user->id !== $upload->user_id) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $data = $request->validate([
            'chunk_index' => ['required', 'integer', 'min:0', 'max:' . ($upload->total_chunks - 1)],
            'chunk' => ['required', 'file'],
        ]);

        $chunkDir = storage_path("app/chunks/{$uploadId}");
        File::ensureDirectoryExists($chunkDir);
        $request->file('chunk')->move($chunkDir, $data['chunk_index'] . '.part');

        $received = $upload->received_chunks ?? [];
        if (! in_array((int) $data['chunk_index'], $received, true)) {
            $received[] = (int) $data['chunk_index'];
            sort($received);
            $upload->update(['received_chunks' => $received]);
        }

        return response()->json([
            'ok' => true,
            'received_chunks' => $received,
        ]);
    }

    public function complete(Request $request, string $uploadId): JsonResponse
    {
        $upload = ChunkedUpload::where('upload_id', $uploadId)->firstOrFail();
        $conversation = Conversation::findOrFail($upload->conversation_id);
        [$user, $isWorker] = $this->resolveActor($request, $conversation);
        if (! $user || $user->id !== $upload->user_id) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }
        if ($denied = $this->sendDeniedReason($conversation, $user)) {
            return response()->json(['error' => $denied], 403);
        }

        $chunkDir = storage_path("app/chunks/{$uploadId}");
        for ($i = 0; $i < $upload->total_chunks; $i++) {
            if (! is_file("{$chunkDir}/{$i}.part")) {
                return response()->json([
                    'error' => "Potongan ke-{$i} belum diterima.",
                    'received_chunks' => $upload->received_chunks ?? [],
                ], 422);
            }
        }

        $attachDir = storage_path('app/public/attachments');
        File::ensureDirectoryExists($attachDir);
        $randomName = Str::uuid() . '.bin';
        $relativePath = "attachments/{$randomName}";
        $finalPath = "{$attachDir}/{$randomName}";

        $out = fopen($finalPath, 'wb');
        for ($i = 0; $i < $upload->total_chunks; $i++) {
            $in = fopen("{$chunkDir}/{$i}.part", 'rb');
            stream_copy_to_stream($in, $out);
            fclose($in);
        }
        fclose($out);

        $actualSize = filesize($finalPath);
        if ($actualSize !== (int) $upload->total_size) {
            @unlink($finalPath);
            return response()->json([
                'error' => "Ukuran file akhir ({$actualSize}) tidak cocok dengan ukuran total ({$upload->total_size}).",
            ], 422);
        }

        File::deleteDirectory($chunkDir);

        $message = $this->createAttachmentMessage(
            $conversation,
            $user,
            $relativePath,
            $upload->original_name,
            mime_content_type($finalPath) ?: 'application/octet-stream',
            $actualSize,
            $upload->caption,
            $upload->reply_to_id,
            $isWorker
        );

        $upload->delete();

        return response()->json([
            'ok' => true,
            'message' => $message,
        ]);
    }

    public function workerDirectAttachment(Request $request, Conversation $conversation): JsonResponse
    {
        [$user, $isWorker] = $this->resolveActor($request, $conversation);
        if (! $user || ! $isWorker) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }
        if ($denied = $this->sendDeniedReason($conversation, $user)) {
            return response()->json(['error' => $denied], 403);
        }

        $request->validate([
            'file' => ['required', 'file'],
            'caption' => ['nullable', 'string', 'max:5000'],
        ]);

        $file = $request->file('file');
        $attachDir = storage_path('app/public/attachments');
        File::ensureDirectoryExists($attachDir);
        $randomName = Str::uuid() . '.bin';
        $file->move($attachDir, $randomName);

        $formatted = $this->createAttachmentMessage(
            $conversation,
            $user,
            "attachments/{$randomName}",
            $file->getClientOriginalName(),
            mime_content_type("{$attachDir}/{$randomName}") ?: 'application/octet-stream',
            filesize("{$attachDir}/{$randomName}"),
            $request->input('caption'),
            null,
            true
        );

        return response()->json([
            'ok' => true,
            'id' => $formatted['id'],
            'message' => $formatted,
        ], 201);
    }

    private function createAttachmentMessage(
        Conversation $conversation,
        User $user,
        string $path,
        string $originalName,
        string $mimeType,
        int $size,
        ?string $caption,
        ?int $replyToId,
        bool $isWorker
    ): array {
        $message = Message::create([
            'conversation_id' => $conversation->id,
            'sender_id' => $user->id,
            'reply_to_id' => $replyToId,
            'body' => trim((string) $caption) ?: null,
            'attachment_path' => $path,
            'attachment_name' => $originalName,
            'attachment_type' => $mimeType,
            'attachment_size' => $size,
        ]);

        $conversation->update(['last_message_at' => now()]);
        $conversation->participantRecords()
            ->where('user_id', '!=', $user->id)
            ->increment('unread_count');

        $message->load(['sender', 'replyTo.sender']);

        $formatted = [
            'id' => $message->id,
            'sender_id' => $message->sender_id,
            'sender_name' => $message->sender->name,
            'is_mine' => ! $isWorker,
            'body' => $message->body,
            'attachment_url' => url('/media/' . $message->attachment_path),
            'attachment_name' => $message->attachment_name,
            'attachment_type' => $message->attachment_type,
            'reply_to' => $message->replyTo ? [
                'id' => $message->replyTo->id,
                'sender_name' => $message->replyTo->sender?->name,
                'body' => $message->replyTo->body ?? ($message->replyTo->attachment_name ?? 'Lampiran'),
            ] : null,
            'time' => $message->created_at->format('H.i'),
            'is_read' => false,
            'is_starred' => false,
        ];

        try {
            broadcast(new MessageSent($conversation, $message, $formatted))->toOthers();
        } catch (\Throwable $e) {
        }

        app()->terminating(function () use ($message, $conversation, $user) {
            MuseWebhook::messageCreated($message, $conversation, $user);
            app(WebPushService::class)->sendNewMessageNotification($conversation, $message, $user);
        });

        return $formatted;
    }

    private function resolveActor(Request $request, Conversation $conversation): array
    {
        $authHeader = $request->header('Authorization', '');
        if (preg_match('/^Bearer\s+(.+)$/i', $authHeader, $m)) {
            $worker = MuseWorker::where('status', 'approved')
                ->where('report_token_hash', hash('sha256', trim($m[1])))
                ->first();
            if (! $worker) {
                return [null, false];
            }
            abort_unless($worker->conversations()->where('conversations.id', $conversation->id)->exists(), 403);
            abort_unless(
                $conversation->participants()->where('users.id', $worker->flowera_user_id)->exists(),
                403
            );
            $worker->update(['last_seen_at' => now()]);

            return [$worker->user, true];
        }

        $user = $request->user();
        if (! $user || $user->status !== 'aktif') {
            return [null, false];
        }
        abort_unless($conversation->participants()->where('users.id', $user->id)->exists(), 403);

        return [$user, false];
    }

    private function sendDeniedReason(Conversation $conversation, User $user): ?string
    {
        $participant = $conversation->participantRecords()->where('user_id', $user->id)->first();
        if (! $participant) {
            return 'Forbidden';
        }
        if ($conversation->isGroup() && ! $conversation->members_can_send && $participant->role !== 'admin') {
            return 'Hanya admin grup yang diizinkan mengirim pesan.';
        }
        if (! $conversation->isGroup()) {
            $other = $conversation->participants()->where('users.id', '!=', $user->id)->first();
            if ($other && ($user->hasBlocked($other->id) || $other->hasBlocked($user->id))) {
                return 'Tidak dapat mengirim pesan karena kontak diblokir.';
            }
        }

        return null;
    }

    private function cleanupExpired(): void
    {
        ChunkedUpload::where('expires_at', '<', now())->get()->each(function (ChunkedUpload $u) {
            File::deleteDirectory(storage_path("app/chunks/{$u->upload_id}"));
            $u->delete();
        });
    }
}
