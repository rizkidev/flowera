<?php

namespace App\Http\Controllers;

use App\Events\MessageSent;
use App\Models\ChunkedUpload;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\MuseWorker;
use App\Models\User;
use App\Services\AttachmentMime;
use App\Services\MessageAlbum;
use App\Services\MessageMentions;
use App\Services\UploadGuard;
use App\Services\MuseWebhook;
use App\Services\WebPushService;
use App\Services\WorkerPresence;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class ChunkedUploadController extends Controller
{
    // 512 KiB chunks stay safely under even a 1-2 MiB shared-hosting
    // post_max_size/upload_max_filesize once multipart overhead is
    // added. A single 31.9 MB direct request was rejected with 413
    // by the hosting PHP limit before Laravel could handle it, so
    // anything larger than one chunk must use this endpoint.
    public const CHUNK_SIZE = 1048576; // 1 MiB (live-verified 2026-12-19)

    // Pak Riza's limit: 100 GiB per file. The physical hosting disk
    // quota is checked separately at init/complete and reported
    // clearly; this constant is not a promise of disk capacity.
    public const MAX_TOTAL_SIZE = 107374182400; // 100 GiB

    public const SUPPORTED_EXTENSIONS = [
        'mp4', 'mov', 'webm', 'mkv', 'avi', 'm4v', '3gp', 'mpg', 'mpeg', 'wmv', 'flv',
        'jpg', 'jpeg', 'png', 'gif', 'webp', 'heic', 'heif', 'bmp', 'avif',
        'mp3', 'wav', 'ogg', 'm4a', 'aac', 'flac',
        'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'csv', 'md', 'json',
        'zip', 'rar', '7z', 'tar', 'gz',
    ];

    public static function unsupportedFormatError(string $originalName): ?string
    {
        // Double extensions (shell.php.jpg) fail here even though
        // the final extension looks like a supported image.
        if ($err = UploadGuard::nameError($originalName)) {
            return $err;
        }
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        if ($ext === '' || in_array($ext, self::SUPPORTED_EXTENSIONS, true)) {
            return null;
        }

        return "Format file .{$ext} tidak didukung. Format yang didukung: video (mp4, mov, webm, mkv), gambar, audio, dokumen, dan arsip (zip/rar/7z).";
    }

    public static function tooLargeError(int $totalSize): ?string
    {
        if ($totalSize <= self::MAX_TOTAL_SIZE) {
            return null;
        }
        $gb = round($totalSize / 1073741824, 1);

        return "File terlalu besar: {$gb} GB. Batas upload Flowera adalah 100 GB per file.";
    }

    public function init(Request $request, Conversation $conversation): JsonResponse
    {
        [$user, $isWorker] = $this->resolveActor($request, $conversation);
        if (! $user) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }
        if ($denied = $this->sendDeniedReason($conversation, $user)) {
            return response()->json(['error' => $denied], 403);
        }

        if ($err = self::tooLargeError((int) $request->input('total_size', 0))) {
            return response()->json(['error' => $err], 422);
        }
        if ($err = self::unsupportedFormatError((string) $request->input('original_name', ''))) {
            return response()->json(['error' => $err], 422);
        }

        $data = $request->validate([
            'original_name' => ['required', 'string', 'max:255'],
            // Client MIME is ignored; the server detects it at complete().
            'mime_type' => ['nullable', 'string', 'max:120'],
            'total_size' => ['required', 'integer', 'min:1', 'max:' . self::MAX_TOTAL_SIZE],
            'total_chunks' => ['required', 'integer', 'min:1', 'max:' . (int) ceil(self::MAX_TOTAL_SIZE / self::CHUNK_SIZE)],
            'caption' => ['nullable', 'string', 'max:5000'],
            'mentioned_user_ids' => ['nullable', 'array', 'max:100'],
            'mentioned_user_ids.*' => ['integer'],
            'mention_all' => ['nullable', 'boolean'],
            'upload_id' => ['nullable', 'uuid'],
            'album_id' => ['nullable', 'string', 'max:64'],
            'album_position' => ['nullable', 'integer', 'min:0', 'max:99'],
            'album_total' => ['nullable', 'integer', 'min:1', 'max:100'],
            'reply_to_id' => ['nullable', 'integer',
                \Illuminate\Validation\Rule::exists('messages', 'id')
                    ->where('conversation_id', $conversation->id)],
        ]);

        $expectedChunks = (int) ceil($data['total_size'] / self::CHUNK_SIZE);
        if ((int) $data['total_chunks'] !== $expectedChunks) {
            return response()->json([
                'error' => "total_chunks tidak cocok: untuk ukuran ini harus {$expectedChunks} potongan 1 MB.",
            ], 422);
        }

        $this->cleanupExpired();

        // Resume: same owner/conversation/file, not expired, not completed.
        if (! empty($data['upload_id'])) {
            $existing = ChunkedUpload::where('upload_id', $data['upload_id'])
                ->where('user_id', $user->id)
                ->where('conversation_id', $conversation->id)
                ->where('total_size', $data['total_size'])
                ->where('original_name', $data['original_name'])
                ->first();
            if ($existing && $existing->status !== 'completed'
                && $existing->expires_at->isFuture()) {
                return response()->json([
                    'ok' => true,
                    'upload_id' => $existing->upload_id,
                    'chunk_size' => self::CHUNK_SIZE,
                    'received_chunks' => $existing->received_chunks ?? [],
                    'resumed' => true,
                ]);
            }
        }

        $storageDir = storage_path('app/public');
        File::ensureDirectoryExists($storageDir);
        $freeBytes = @disk_free_space($storageDir);
        // Chunks plus the assembled final file coexist briefly, so
        // require room for both. The 100 GB limit does not promise
        // the hosting quota can physically hold that much.
        if ($freeBytes !== false && $freeBytes < ($data['total_size'] * 2 + 52428800)) {
            $freeGb = round($freeBytes / 1073741824, 2);
            $needGb = round(($data['total_size'] * 2) / 1073741824, 2);

            return response()->json([
                'error' => "Kuota disk hosting tidak cukup untuk file ini (ruang bebas {$freeGb} GB, dibutuhkan sekitar {$needGb} GB selama penggabungan). Batas Flowera 100 GB, tetapi kapasitas fisik hosting lebih kecil.",
            ], 422);
        }

        $upload = ChunkedUpload::create([
            'upload_id' => (string) Str::uuid(),
            'user_id' => $user->id,
            'conversation_id' => $conversation->id,
            'original_name' => $data['original_name'],
            'mime_type' => 'application/octet-stream', // replaced by server detection at complete()
            'total_size' => $data['total_size'],
            'total_chunks' => $data['total_chunks'],
            'received_chunks' => [],
            'caption' => $data['caption'] ?? null,
            'mentioned_user_ids' => $data['mentioned_user_ids'] ?? null,
            'mention_all' => (bool) ($data['mention_all'] ?? false),
            'reply_to_id' => $data['reply_to_id'] ?? null,
            'album_id' => $data['album_id'] ?? null,
            'album_position' => $data['album_position'] ?? null,
            'album_total' => $data['album_total'] ?? null,
            'is_worker' => $isWorker,
            'expires_at' => now()->addHours(24),
        ]);

        return response()->json([
            'ok' => true,
            'upload_id' => $upload->upload_id,
            'chunk_size' => self::CHUNK_SIZE,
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
        if ($upload->status === 'completed') {
            return response()->json(['ok' => true, 'received_chunks' => $upload->received_chunks ?? [], 'completed' => true]);
        }
        if ($upload->expires_at->isPast()) {
            $this->discard($upload);

            return response()->json(['error' => 'Upload kedaluwarsa, mulai lagi dari awal.'], 410);
        }

        $data = $request->validate([
            'chunk_index' => ['required', 'integer', 'min:0', 'max:' . ($upload->total_chunks - 1)],
            'chunk' => ['required', 'file', 'max:' . (int) (self::CHUNK_SIZE / 1024)],
        ]);

        $index = (int) $data['chunk_index'];
        $expectedSize = $index === $upload->total_chunks - 1
            ? $upload->total_size - (self::CHUNK_SIZE * ($upload->total_chunks - 1))
            : self::CHUNK_SIZE;
        if ($request->file('chunk')->getSize() !== $expectedSize) {
            return response()->json([
                'error' => "Ukuran potongan ke-{$index} harus {$expectedSize} byte.",
            ], 422);
        }

        $chunkDir = storage_path("app/chunks/{$uploadId}");
        File::ensureDirectoryExists($chunkDir);
        // Write to a temp name then rename so a concurrent complete()
        // never reads a half-written part.
        $tmp = "{$chunkDir}/{$index}.part.tmp." . getmypid();
        $request->file('chunk')->move($chunkDir, basename($tmp));
        rename($tmp, "{$chunkDir}/{$index}.part");

        $received = DB::transaction(function () use ($upload, $index) {
            $locked = ChunkedUpload::whereKey($upload->id)->lockForUpdate()->first();
            $received = $locked->received_chunks ?? [];
            if (! in_array($index, $received, true)) {
                $received[] = $index;
                sort($received);
                $locked->update(['received_chunks' => $received]);
            }

            return $received;
        });

        return response()->json([
            'ok' => true,
            'received_count' => count($received),
            'total_chunks' => (int) $upload->total_chunks,
        ]);
    }

    public function status(Request $request, string $uploadId): JsonResponse
    {
        $this->cleanupExpired();
        $upload = ChunkedUpload::where('upload_id', $uploadId)->firstOrFail();
        [$user] = $this->resolveActor($request, Conversation::findOrFail($upload->conversation_id));
        if (! $user || $user->id !== $upload->user_id) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        return response()->json([
            'ok' => true,
            'upload_id' => $upload->upload_id,
            'status' => $upload->status ?? 'pending',
            'total_size' => (int) $upload->total_size,
            'total_chunks' => (int) $upload->total_chunks,
            'chunk_size' => self::CHUNK_SIZE,
            'received_chunks' => $upload->received_chunks ?? [],
            'message_id' => $upload->message_id,
            'expires_at' => $upload->expires_at?->toIso8601String(),
        ]);
    }

    public function complete(Request $request, string $uploadId): JsonResponse
    {
        // Assembling a very large file is streamed chunk by chunk
        // (never loaded into memory) but can take a while.
        @set_time_limit(0);
        @ignore_user_abort(true);
        $upload = ChunkedUpload::where('upload_id', $uploadId)->firstOrFail();
        $conversation = Conversation::findOrFail($upload->conversation_id);
        [$user, $isWorker] = $this->resolveActor($request, $conversation);
        if (! $user || $user->id !== $upload->user_id) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }
        if ($denied = $this->sendDeniedReason($conversation, $user)) {
            return response()->json(['error' => $denied], 403);
        }

        // Idempotent + locked: a second complete() (double click, retry,
        // two tabs) waits for the first, then returns the same message
        // instead of creating a duplicate file/message.
        $result = DB::transaction(function () use ($upload, $conversation, $user, $isWorker, $uploadId) {
            $locked = ChunkedUpload::whereKey($upload->id)->lockForUpdate()->first();

            if ($locked->status === 'completed' && $locked->message_id) {
                $message = Message::with(['sender', 'replyTo.sender'])->find($locked->message_id);

                return ['message' => $message ? $this->formatMessage($message, $isWorker) : null, 'duplicate' => true];
            }
            if ($locked->expires_at->isPast()) {
                return ['expired' => true];
            }

            $chunkDir = storage_path("app/chunks/{$uploadId}");
            for ($i = 0; $i < $locked->total_chunks; $i++) {
                if (! is_file("{$chunkDir}/{$i}.part")) {
                    return [
                        'missing' => $i,
                        'received_chunks' => $locked->received_chunks ?? [],
                    ];
                }
            }

            $attachDir = storage_path('app/public/attachments');
            File::ensureDirectoryExists($attachDir);
            $freeBytes = @disk_free_space($attachDir);
            if ($freeBytes !== false && $freeBytes < ((int) $locked->total_size + 52428800)) {
                // Keep the chunks: freeing hosting space and calling
                // complete again resumes from here.
                return ['disk_full' => $freeBytes];
            }
            $randomName = Str::uuid() . '.bin';
            $relativePath = "attachments/{$randomName}";
            $finalPath = "{$attachDir}/{$randomName}";

            $out = fopen($finalPath, 'wb');
            for ($i = 0; $i < $locked->total_chunks; $i++) {
                $in = fopen("{$chunkDir}/{$i}.part", 'rb');
                stream_copy_to_stream($in, $out);
                fclose($in);
            }
            fclose($out);

            $actualSize = filesize($finalPath);
            if ($actualSize !== (int) $locked->total_size || $actualSize > self::MAX_TOTAL_SIZE) {
                @unlink($finalPath);

                return ['size_mismatch' => $actualSize];
            }

            // Bytes are sniffed server-side: a shell.jpg whose
            // content is PHP is rejected and deleted, never stored
            // as a message attachment.
            if ($guardErr = UploadGuard::contentError($finalPath, $locked->original_name)) {
                @unlink($finalPath);

                return ['blocked' => $guardErr];
            }

            // MIME is always detected by the server, never from the
            // client. AttachmentMime sniffs magic bytes first: the
            // hosting detector may call WebP octet-stream, which
            // would render as a download-only document in chat.
            $mimeType = AttachmentMime::detect($finalPath, $locked->original_name);

            $formatted = $this->createAttachmentMessage(
                $conversation,
                $user,
                $relativePath,
                $locked->original_name,
                $mimeType,
                $actualSize,
                $locked->caption,
                $locked->reply_to_id,
                $isWorker,
                $locked->mentioned_user_ids,
                $locked->mention_all ? true : null,
                $locked->album_id,
                $locked->album_position !== null ? (int) $locked->album_position : null
            );

            $locked->update([
                'status' => 'completed',
                'message_id' => $formatted['id'],
                'mime_type' => $mimeType,
            ]);
            File::deleteDirectory($chunkDir);

            return ['message' => $formatted, 'duplicate' => false];
        });

        if (! empty($result['blocked'])) {
            $this->discard($upload);

            return response()->json(['error' => $result['blocked']], 422);
        }
        if (! empty($result['expired'])) {
            $this->discard($upload);

            return response()->json(['error' => 'Upload kedaluwarsa, mulai lagi dari awal.'], 410);
        }
        if (isset($result['missing'])) {
            return response()->json([
                'error' => "Potongan ke-{$result['missing']} belum diterima.",
                'received_chunks' => $result['received_chunks'],
            ], 422);
        }
        if (isset($result['disk_full'])) {
            $freeGb = round($result['disk_full'] / 1073741824, 2);

            return response()->json([
                'error' => "Kuota disk hosting tidak cukup untuk menggabungkan file (ruang bebas {$freeGb} GB). Potongan upload tetap tersimpan; kosongkan ruang hosting lalu coba lagi.",
            ], 422);
        }
        if (isset($result['size_mismatch'])) {
            return response()->json([
                'error' => "Ukuran file akhir ({$result['size_mismatch']}) tidak cocok dengan ukuran total ({$upload->total_size}).",
            ], 422);
        }

        return response()->json([
            'ok' => true,
            'duplicate' => $result['duplicate'] ?? false,
            'message' => $result['message'],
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
            // Direct upload is only for tiny files: one big request
            // dies with 413 at the hosting post_max_size before
            // Laravel runs. Larger files must use chunked upload.
            'file' => ['nullable', 'file', 'max:' . (int) (self::CHUNK_SIZE / 1024)],
            // Multi-media: up to 100 files in one request (files[]),
            // each becomes its own message, caption/reply on first.
            'files' => ['nullable', 'array', 'max:100'],
            'files.*' => ['file', 'max:' . (int) (self::CHUNK_SIZE / 1024)],
            'caption' => ['nullable', 'string', 'max:5000'],
            'mentioned_user_ids' => ['nullable', 'array', 'max:100'],
            'mentioned_user_ids.*' => ['integer'],
            'mention_all' => ['nullable', 'boolean'],
            'reply_to_id' => ['nullable', 'integer',
                \Illuminate\Validation\Rule::exists('messages', 'id')
                    ->where('conversation_id', $conversation->id)],
            'album_id' => ['nullable', 'string', 'max:64'],
            'album_position' => ['nullable', 'integer', 'min:0', 'max:99'],
            'album_total' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $files = collect($request->file('files') ?: [])
            ->when($request->hasFile('file'), fn ($c) => $c->push($request->file('file')))
            ->values();
        if ($files->isEmpty()) {
            return response()->json([
                'error' => 'file atau files[] wajib dikirim. Untuk file di atas 512 KB gunakan endpoint chunked worker (/api/worker/conversations/{id}/attachments/chunked/init) supaya tidak kena limit PHP hosting; batas maks 100 GB per file, tergantung kuota disk hosting.',
            ], 422);
        }
        foreach ($files as $file) {
            if ($err = self::unsupportedFormatError($file->getClientOriginalName())) {
                return response()->json(['error' => $err], 422);
            }
            if ($err = self::tooLargeError((int) $file->getSize())) {
                return response()->json(['error' => $err], 422);
            }
            if ($err = UploadGuard::contentError($file->getRealPath() ?: '', $file->getClientOriginalName())) {
                return response()->json(['error' => $err], 422);
            }
        }

        $attachDir = storage_path('app/public/attachments');
        File::ensureDirectoryExists($attachDir);
        // Several files in one request form one WhatsApp album.
        $albumId = $request->input('album_id')
            ?: ($files->count() > 1 ? (string) Str::uuid() : null);
        $formattedMessages = [];
        foreach ($files as $index => $file) {
            $randomName = Str::uuid() . '.bin';
            $file->move($attachDir, $randomName);
            $formattedMessages[] = $this->createAttachmentMessage(
                $conversation,
                $user,
                "attachments/{$randomName}",
                $file->getClientOriginalName(),
                AttachmentMime::detect("{$attachDir}/{$randomName}", $file->getClientOriginalName()),
                filesize("{$attachDir}/{$randomName}"),
                $index === 0 ? $request->input('caption') : null,
                $index === 0 && $request->input('reply_to_id') ? (int) $request->input('reply_to_id') : null,
                true,
                $index === 0 ? $request->input('mentioned_user_ids') : null,
                $index === 0 && $request->has('mention_all') ? $request->boolean('mention_all') : null,
                $albumId,
                $albumId ? (int) ($request->input('album_position') ?? $index) : null,
            );
        }

        if ($albumId) {
            $first = Message::with(['sender', 'replyTo.sender'])->find($formattedMessages[0]['id']);
            if ($first) {
                $formattedMessages[0] = $this->formatMessage($first, true);
            }
        }

        return response()->json([
            'ok' => true,
            'id' => $formattedMessages[0]['id'],
            'album_id' => $albumId,
            'message' => $formattedMessages[0],
            'messages' => $formattedMessages,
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
        bool $isWorker,
        ?array $mentionedUserIds = null,
        ?bool $mentionAll = null,
        ?string $albumId = null,
        ?int $albumPosition = null
    ): array {
        $existingResult = Message::existingOpenAiResult($conversation->id, $user->id, $caption);
        if ($existingResult) {
            @unlink(storage_path('app/public/' . $path));
            $existingResult->load(['sender','replyTo.sender']);
            return $this->formatMessage($existingResult, $isWorker);
        }
        try {
        $message = Message::create([
            'conversation_id' => $conversation->id,
            'sender_id' => $user->id,
            'reply_to_id' => $replyToId,
            'body' => trim((string) $caption) ?: null,
            'attachment_path' => $path,
            'attachment_name' => $originalName,
            'attachment_type' => $mimeType,
            'attachment_size' => $size,
            'album_id' => $albumId,
            'album_position' => $albumId ? $albumPosition : null,
        ]);
        } catch (\Illuminate\Database\QueryException $e) {
            $existingResult = Message::existingOpenAiResult($conversation->id, $user->id, $caption);
            if (! $existingResult) throw $e;
            @unlink(storage_path('app/public/' . $path));
            $existingResult->load(['sender','replyTo.sender']);
            return $this->formatMessage($existingResult, $isWorker);
        }

        $conversation->update(['last_message_at' => now()]);
        // One unread bump per album, not per file.
        if (! $albumId || (int) $albumPosition === 0) {
            $conversation->participantRecords()
                ->where('user_id', '!=', $user->id)
                ->increment('unread_count');
        }

        // Caption mentions: explicit ids from the composer when
        // sent, otherwise @Name / @all parsed from the caption.
        MessageMentions::record($message, $conversation, $mentionedUserIds, $mentionAll);
        \App\Services\MessageReceipts::markDeliveredIfRecipientOnline($conversation, $message);
        $message->load(['sender', 'replyTo.sender']);

        $formatted = $this->formatMessage($message, $isWorker);

        // Realtime goes to web browsers: attachment URLs must be the
        // session-authenticated /media/ route, never the worker Bearer
        // route (401 in a browser, image only appears after reload).
        // The API response keeps the worker format; recipients are
        // never the sender, so is_mine stays false.
        $broadcast = $this->formatMessage($message, false);
        $broadcast['is_mine'] = false;

        try {
            broadcast(new MessageSent($conversation, $message, $broadcast))->toOthers();
        } catch (\Throwable $e) {
        }

        if (! $albumId || (int) $albumPosition === 0) {
            app()->terminating(function () use ($message, $conversation, $user) {
                MuseWebhook::messageCreated($message, $conversation, $user);
                app(WebPushService::class)->sendNewMessageNotification($conversation, $message, $user);
            });
        }

        return $formatted;
    }

    private function formatMessage(Message $message, bool $isWorker): array
    {
        return [
            'id' => $message->id,
            'sender_id' => $message->sender_id,
            'sender_name' => $message->sender->name,
            'sender_initials' => $message->sender->initials,
            'sender_avatar_url' => $message->sender->avatar_url,
            'is_mine' => ! $isWorker,
            'body' => $message->body,
            'attachment_url' => $isWorker
                ? url("/api/worker/conversations/{$message->conversation_id}/messages/{$message->id}/attachment")
                : url('/media/' . $message->attachment_path),
            'attachment_name' => $message->attachment_name,
            'attachment_type' => $message->attachment_type,
            ...MessageAlbum::payload($message, fn (Message $s) => $isWorker
                ? url("/api/worker/conversations/{$s->conversation_id}/messages/{$s->id}/attachment")
                : url('/media/' . $s->attachment_path)),
            'reply_to' => $message->replyTo ? [
                'id' => $message->replyTo->id,
                'sender_id' => $message->replyTo->sender_id,
                'sender_name' => $message->replyTo->sender?->name,
                'body' => $message->replyTo->body ?? ($message->replyTo->attachment_name ?? 'Lampiran'),
            ] : null,
            'time' => $message->created_at->format('H.i'),
            ...\App\Services\MessageReceipts::payload($message),
            ...MessageMentions::payload($message),
            'is_starred' => false,
        ];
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
            // Participation is enough to upload, matching attachment
            // download; task assignment is not required.
            abort_unless(
                (int) $conversation->workspace_id === (int) $worker->workspace_id && $conversation->participants()->where('users.id', $worker->flowera_user_id)->exists(),
                403
            );
            WorkerPresence::touch($worker);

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
        // Opportunistic cleanup (shared hosting: no scheduler assumed).
        // Completed rows survive until expiry so a retried complete()
        // still returns the same message.
        ChunkedUpload::where('expires_at', '<', now())
            ->limit(50)->get()
            ->each(fn (ChunkedUpload $u) => $this->discard($u));
    }

    private function discard(ChunkedUpload $upload): void
    {
        File::deleteDirectory(storage_path("app/chunks/{$upload->upload_id}"));
        $upload->delete();
    }
}
