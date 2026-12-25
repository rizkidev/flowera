<?php

namespace App\Http\Controllers;

use App\Models\IntegrationApiKey;
use App\Models\Message;
use App\Models\MuseWorker;
use App\Services\MuseWebhook;
use App\Services\WorkerPrivateChats;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * OpenAI-compatible API served by Flowera itself.
 *
 * Base URL: https://flowera.rizkipanel.com/v1
 * A "model" is one approved Muse worker in the API key owner's
 * workspace. Chat completions are delivered as a marked task to the
 * private owner<->worker conversation and the worker's marked reply
 * is returned in OpenAI format. The integration key can never reach
 * another workspace.
 */
class OpenAiCompatibleController extends Controller
{
    public const DEFAULT_MODEL = 'flowera-default';
    private const MAX_PROMPT_BYTES = 850000;
    private const MAX_TASK_BODY_BYTES = 900000;

    public function models(Request $request): JsonResponse
    {
        $key = $this->authenticate($request);
        if (! $key) {
            return $this->error(401, 'Invalid API key.', 'invalid_api_key');
        }

        $workers = $this->workers($key);
        $data = [];
        // Only real Muse workers are listed as models: no
        // flowera-default alias, no app/demo pseudo-workers.
        foreach ($workers as $worker) {
            $data[] = $this->modelPayload($this->modelId($worker, $workers), $worker);
        }

        return response()->json(['object' => 'list', 'data' => $data]);
    }

    public function chatCompletions(Request $request): JsonResponse|StreamedResponse
    {
        $key = $this->authenticate($request);
        if (! $key) {
            return $this->error(401, 'Invalid API key.', 'invalid_api_key');
        }

        $validator = Validator::make($request->all(), [
            'model' => ['required', 'string', 'max:160'],
            'messages' => ['required', 'array', 'min:1'],
            'messages.*' => ['array'],
            'messages.*.role' => ['required', 'string', 'in:system,developer,user,assistant,tool,function'],
            // Agent clients send null content on tool-call turns and
            // omit content entirely in some shapes; renderMessages
            // handles both, so content must not be required here.
            'messages.*.content' => ['nullable'],
            'messages.*.name' => ['nullable', 'string'],
            'messages.*.tool_call_id' => ['nullable', 'string'],
            'messages.*.tool_calls' => ['nullable', 'array'],
            'messages.*.function_call' => ['nullable', 'array'],
            'stream' => ['nullable', 'boolean'],
            // Extra OpenAI fields agent clients always send. They are
            // accepted and ignored (the worker is a chat worker, not
            // a tool-calling model endpoint), never a 422.
            'tools' => ['nullable'],
            'tool_choice' => ['nullable'],
            'temperature' => ['nullable'],
            'max_tokens' => ['nullable'],
            'max_completion_tokens' => ['nullable'],
            'response_format' => ['nullable'],
            'top_p' => ['nullable'],
            'presence_penalty' => ['nullable'],
            'frequency_penalty' => ['nullable'],
            'stop' => ['nullable'],
            'user' => ['nullable'],
            // Exact fields the OpenAI Agent app sends on every call.
            'reasoning_effort' => ['nullable'],
            'stream_options' => ['nullable'],
            'stream_options.include_usage' => ['nullable'],
            'parallel_tool_calls' => ['nullable'],
            'seed' => ['nullable'],
            'logprobs' => ['nullable'],
            'top_logprobs' => ['nullable'],
            'modalities' => ['nullable'],
            'audio' => ['nullable'],
            'prediction' => ['nullable'],
            'service_tier' => ['nullable'],
            'store' => ['nullable'],
            'metadata' => ['nullable'],
            'timeout_seconds' => ['nullable', 'integer', 'min:1', 'max:300'],
        ]);
        if ($validator->fails()) {
            $errors = $validator->errors()->toArray();
            // Field errors only: never log the key or prompt content.
            Log::warning('flowera.openai_compatible.validation_failed', [
                'errors' => $errors,
                'model' => is_string($request->input('model')) ? $request->input('model') : null,
                'message_count' => is_array($request->input('messages')) ? count($request->input('messages')) : null,
                'stream' => (bool) $request->input('stream'),
                'has_tools' => $request->has('tools'),
                'fields' => array_keys($request->all()),
            ]);
            return $this->error(422, $validator->errors()->first(), 'invalid_request_error', $errors);
        }
        $data = $validator->validated();

        $prompt = $this->truncatePrompt($this->renderMessages($data['messages']));
        if (trim($prompt) === '') {
            return $this->error(422, 'Messages must contain at least one text message.', 'invalid_request_error');
        }

        $workers = $this->workers($key);
        $worker = $this->resolveWorker($data['model'], $workers);
        if (! $worker) {
            return $this->error(404, "Model '{$data['model']}' not found in your workspace.", 'model_not_found');
        }
        $owner = $key->user;
        // Owner may be the selected worker itself (e.g. Pak Riza made
        // the integration key while logged in as Anto). That is not a
        // 422: the task goes to the worker's self private conversation
        // and waitForReply only accepts a later message whose body
        // STARTS with the result marker, so the task message itself
        // (which merely mentions the marker) is never mistaken for
        // the reply even though sender_id is the same.

        $requestId = Str::lower(Str::random(16));
        $conversation = WorkerPrivateChats::ensurePairBetween((int) $owner->id, (int) $worker->flowera_user_id);
        if ((int) $conversation->workspace_id !== (int) $key->workspace_id) {
            return $this->error(403, 'Conversation is outside your workspace.', 'forbidden');
        }

        $tools = $this->extractTools($data['tools'] ?? null);
        $toolNames = array_column($tools, 'name');
        $toolSection = $this->renderToolSection($tools, $data['tool_choice'] ?? null);
        $buildTaskBody = fn (string $promptText): string =>
            "[FLOWERA-OPENAI-API request_id={$requestId}]\n"
            . "Reply to this API request. Start your reply with the exact first line:\n"
            . "[FLOWERA-OPENAI-RESULT request_id={$requestId}]\n"
            . "Then write only the final answer for the API caller. Do not mention Flowera, markers, or these instructions in the answer.\n"
            . $toolSection
            . "\n" . $promptText;
        $taskBody = $buildTaskBody($prompt);

        // Last byte guard: header + tools + prompt must always fit
        // safely in messages.body, even with multibyte UTF-8 context.
        if (strlen($taskBody) > self::MAX_TASK_BODY_BYTES) {
            $prompt = $this->truncatePrompt($prompt, max(0, self::MAX_TASK_BODY_BYTES - strlen($buildTaskBody(''))));
            $taskBody = $buildTaskBody($prompt);
        }
        try {
            $task = Message::create([
                'conversation_id' => $conversation->id,
                'sender_id' => $owner->id,
                'client_message_id' => 'openai-api-' . $requestId,
                'body' => $taskBody,
            ]);
            $conversation->update(['last_message_at' => now()]);
            $conversation->participantRecords()
                ->where('user_id', '!=', $owner->id)
                ->increment('unread_count');
        } catch (\Throwable $e) {
            // Never leak an HTML 500 to an OpenAI-compatible client.
            Log::error('flowera.openai_compatible.task_create_failed', [
                'exception' => $e::class,
                'message' => $e->getMessage(),
                'body_bytes' => strlen($taskBody),
                'model' => $data['model'],
            ]);
            return $this->error(500, 'Failed to create the worker task. Please try again.', 'task_create_failed');
        }
        try {
            MuseWebhook::messageCreated($task, $conversation, $owner);
        } catch (\Throwable $e) {
            report($e);
        }

        $stream = ! empty($data['stream']);
        // LiteSpeed shared hosting kills idle connections around 120s.
        // Non-stream must finish (or 408) before that; stream sends SSE
        // keepalive comments while waiting, so it may wait longer.
        $defaultTimeout = $stream
            ? (int) config('flowera.openai_stream_timeout_seconds', 300)
            : (int) config('flowera.openai_timeout_seconds', 100);
        $timeout = (int) ($data['timeout_seconds'] ?? $defaultTimeout);
        $timeout = max(1, min($stream ? 300 : 110, $timeout));
        $marker = "[FLOWERA-OPENAI-RESULT request_id={$requestId}]";
        $modelId = $this->modelId($worker, $workers);
        $id = 'chatcmpl-' . $requestId;
        $created = now()->timestamp;
        $promptTokens = (int) ceil(mb_strlen($prompt) / 4);

        if ($stream) {
            return response()->stream(function () use ($conversation, $worker, $task, $marker, $timeout, $id, $created, $modelId, $requestId, $toolNames) {
                $flush = function (): void {
                    if (ob_get_level() > 0) {
                        ob_flush();
                    }
                    flush();
                };
                echo ": flowera keepalive\n\n";
                $flush();
                $reply = $this->waitForReply($conversation->id, $worker->flowera_user_id, $task->id, $marker, $timeout, function () use ($flush): void {
                    echo ": flowera keepalive\n\n";
                    $flush();
                });
                if ($reply === null) {
                    echo 'data: ' . json_encode(['error' => [
                        'message' => 'Timed out waiting for the Muse worker reply. The task remains in Flowera chat.',
                        'type' => 'invalid_request_error',
                        'code' => 'timeout',
                    ]]) . "\n\n";
                    echo "data: [DONE]\n\n";
                    $flush();
                    return;
                }
                $parsed = $this->parseToolCalls($reply, $toolNames, $requestId);
                $delta = ['role' => 'assistant'];
                if ($parsed) {
                    if ($parsed['content'] !== '') {
                        $delta['content'] = $parsed['content'];
                    }
                    $delta['tool_calls'] = array_map(
                        fn ($call, $i) => ['index' => $i] + $call,
                        $parsed['tool_calls'], array_keys($parsed['tool_calls']));
                } else {
                    $delta['content'] = $reply;
                }
                $chunk = [
                    'id' => $id, 'object' => 'chat.completion.chunk', 'created' => $created,
                    'model' => $modelId,
                    'choices' => [[
                        'index' => 0,
                        'delta' => $delta,
                        'finish_reason' => null,
                    ]],
                ];
                echo 'data: ' . json_encode($chunk) . "\n\n";
                $chunk['choices'][0]['delta'] = new \stdClass();
                $chunk['choices'][0]['finish_reason'] = $parsed ? 'tool_calls' : 'stop';
                echo 'data: ' . json_encode($chunk) . "\n\n";
                echo "data: [DONE]\n\n";
                $flush();
            }, 200, [
                'Content-Type' => 'text/event-stream',
                'Cache-Control' => 'no-cache',
                'X-Accel-Buffering' => 'no',
            ]);
        }

        $reply = $this->waitForReply($conversation->id, $worker->flowera_user_id, $task->id, $marker, $timeout);
        if ($reply === null) {
            return $this->error(408, 'Timed out waiting for the Muse worker reply. The task remains in Flowera chat.', 'timeout');
        }
        $completionTokens = (int) ceil(mb_strlen($reply) / 4);
        $parsed = $this->parseToolCalls($reply, $toolNames, $requestId);
        $message = ['role' => 'assistant', 'content' => $parsed ? ($parsed['content'] !== '' ? $parsed['content'] : null) : $reply];
        if ($parsed) {
            $message['tool_calls'] = $parsed['tool_calls'];
        }

        return response()->json([
            'id' => $id,
            'object' => 'chat.completion',
            'created' => $created,
            'model' => $modelId,
            'choices' => [[
                'index' => 0,
                'message' => $message,
                'finish_reason' => $parsed ? 'tool_calls' : 'stop',
            ]],
            'usage' => [
                'prompt_tokens' => $promptTokens,
                'completion_tokens' => $completionTokens,
                'total_tokens' => $promptTokens + $completionTokens,
                'estimated' => true,
            ],
        ]);
    }


    /**
     * Normalize OpenAI tools (function tools and legacy functions)
     * into name/description/parameters entries.
     */
    private function extractTools(mixed $tools): array
    {
        if (! is_array($tools)) {
            return [];
        }
        $out = [];
        foreach ($tools as $tool) {
            if (! is_array($tool)) {
                continue;
            }
            $fn = is_array($tool['function'] ?? null) ? $tool['function'] : $tool;
            $name = trim((string) ($fn['name'] ?? ''));
            if ($name === '' || isset($out[$name])) {
                continue;
            }
            $out[$name] = [
                'name' => $name,
                'description' => is_string($fn['description'] ?? null) ? $fn['description'] : '',
                'parameters' => is_array($fn['parameters'] ?? null) ? $fn['parameters'] : [],
            ];
        }
        return array_values($out);
    }

    /**
     * Compact tool list for the worker task: name, short description,
     * parameter names/types/required. Full schemas of ~95 tools would
     * blow the task body; this is enough to call them correctly.
     */
    private function renderToolSection(array $tools, mixed $toolChoice): string
    {
        if (! $tools || $toolChoice === 'none') {
            return '';
        }
        $forced = null;
        if (is_array($toolChoice)) {
            $forced = $toolChoice['function']['name'] ?? $toolChoice['name'] ?? null;
        }
        $lines = [
            '',
            'TOOLS available on the caller machine. If the request needs a local action (read/write files, run commands, browser, todo, etc.), do NOT only describe it: call the tool(s). Reply with the result marker line first, then one fenced block per call, exactly:',
            '```tool_call',
            '{"name":"tool_name","arguments":{"key":"value"}}',
            '```',
            'Multiple tool_call blocks are allowed. Use only tool names from the list below and valid JSON arguments matching the parameters. Short explanatory text before the blocks is allowed. If no local action is needed, answer with plain text and no tool_call block.',
        ];
        if ($toolChoice === 'required') {
            $lines[] = 'tool_choice=required: you MUST call at least one tool.';
        } elseif (is_string($forced) && $forced !== '') {
            $lines[] = "tool_choice forces calling tool: {$forced}.";
        }
        $lines[] = 'Tool list (name | description | parameters name:type, * = required):';
        foreach ($tools as $tool) {
            $params = [];
            $props = is_array($tool['parameters']['properties'] ?? null) ? $tool['parameters']['properties'] : [];
            $required = is_array($tool['parameters']['required'] ?? null) ? $tool['parameters']['required'] : [];
            foreach ($props as $pname => $schema) {
                $type = is_array($schema) ? (string) ($schema['type'] ?? 'any') : 'any';
                $params[] = $pname . ':' . $type . (in_array($pname, $required, true) ? '*' : '');
            }
            $desc = trim(preg_replace('/\s+/', ' ', $tool['description']));
            $lines[] = '- ' . $tool['name']
                . ($desc !== '' ? ' | ' . mb_substr($desc, 0, 200) : '')
                . ' | (' . implode(', ', $params) . ')';
        }
        $section = implode("\n", $lines) . "\n";
        // Keep the tool section bounded even with hundreds of tools.
        if (strlen($section) > 120000) {
            $section = mb_strcut($section, 0, 120000, 'UTF-8') . "\n[... daftar tool dipotong ...]\n";
        }
        return $section;
    }

    /**
     * Parse ```tool_call {...}``` blocks from the worker reply into
     * OpenAI tool_calls. Returns null (plain text reply) when there
     * is no block, a tool name is not in the request tools, or the
     * JSON/arguments are invalid.
     */
    private function parseToolCalls(string $reply, array $toolNames, string $requestId): ?array
    {
        if (! $toolNames || ! preg_match_all('/```tool_call\s*(\{.*?\})\s*```/s', $reply, $matches)) {
            return null;
        }
        $calls = [];
        foreach ($matches[1] as $i => $json) {
            $decoded = json_decode($json, true);
            if (! is_array($decoded)) {
                return null;
            }
            $name = $decoded['name'] ?? null;
            if (! is_string($name) || ! in_array($name, $toolNames, true)) {
                return null;
            }
            $args = $decoded['arguments'] ?? [];
            if (is_string($args)) {
                $args = json_decode($args, true);
            }
            if (! is_array($args)) {
                return null;
            }
            $calls[] = [
                'id' => 'call_' . $requestId . '_' . $i,
                'type' => 'function',
                'function' => [
                    'name' => $name,
                    'arguments' => json_encode($args, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ],
            ];
        }
        $content = trim(preg_replace('/```tool_call\s*\{.*?\}\s*```/s', '', $reply));
        return ['content' => $content, 'tool_calls' => $calls];
    }

    private function waitForReply(int $conversationId, int $workerUserId, int $afterMessageId, string $marker, int $timeout, ?callable $keepalive = null): ?string
    {
        $deadline = microtime(true) + $timeout;
        $lastKeepalive = microtime(true);
        while (true) {
            $candidate = Message::where('conversation_id', $conversationId)
                ->where('sender_id', $workerUserId)
                ->where('id', '>', $afterMessageId)
                ->where('body', 'like', $marker . '%')
                ->orderBy('id')
                ->first();
            if ($candidate) {
                return trim(Str::after((string) $candidate->body, $marker));
            }
            if (microtime(true) >= $deadline) {
                return null;
            }
            if ($keepalive && microtime(true) - $lastKeepalive >= 10) {
                $keepalive();
                $lastKeepalive = microtime(true);
            }
            usleep(500000);
        }
    }

    private function authenticate(Request $request): ?IntegrationApiKey
    {
        $header = (string) $request->header('Authorization', '');
        if (! preg_match('/^Bearer\s+(.+)$/i', $header, $m)) {
            return null;
        }
        $key = IntegrationApiKey::with('user')
            ->where('key_hash', hash('sha256', trim($m[1])))
            ->whereNull('revoked_at')
            ->first();
        if (! $key || ! $key->user || (int) $key->user->workspace_id !== (int) $key->workspace_id) {
            return null;
        }
        $key->forceFill(['last_used_at' => now()])->saveQuietly();
        return $key;
    }

    private function workers(IntegrationApiKey $key)
    {
        return MuseWorker::where('workspace_id', $key->workspace_id)
            ->where('status', 'approved')
            // The paired local app is a client, not a Muse worker
            // model; never list/resolve it as one.
            ->where('name', '!=', \App\Models\MuseAppPairing::APP_USER_NAME)
            ->orderBy('id')
            ->get()
            ->reject(fn ($w) => Str::slug($w->name) === 'openai-app-pak-riza')
            ->values();
    }

    private function modelId(MuseWorker $worker, $workers): string
    {
        $slug = Str::slug($worker->name) ?: 'worker';
        $duplicates = $workers->filter(fn ($w) => (Str::slug($w->name) ?: 'worker') === $slug)->count();
        return $duplicates > 1 ? $slug . '-' . $worker->id : $slug;
    }

    private function resolveWorker(string $model, $workers): ?MuseWorker
    {
        $model = trim($model);
        if ($model === self::DEFAULT_MODEL || $model === 'default') {
            return $workers->first();
        }
        foreach ($workers as $worker) {
            if ($model === $this->modelId($worker, $workers)
                || Str::lower($model) === Str::lower($worker->name)) {
                return $worker;
            }
        }
        return null;
    }

    private function modelPayload(string $id, MuseWorker $worker): array
    {
        return [
            'id' => $id,
            'object' => 'model',
            'created' => $worker->created_at?->timestamp ?? now()->timestamp,
            'owned_by' => 'flowera',
            'name' => $worker->name,
            'role' => $worker->role,
            'online' => $worker->is_online,
        ];
    }

    /**
     * Agent clients resend the whole context (big system prompt,
     * tool definitions, tool results) on every turn. Cap the prompt
     * by BYTES (not characters) so multibyte UTF-8 can never exceed
     * messages.body: cut the middle, keep the opening
     * system/developer block and the most recent messages.
     */
    private function truncatePrompt(string $prompt, int $maxBytes = self::MAX_PROMPT_BYTES): string
    {
        if (strlen($prompt) <= $maxBytes) {
            return $prompt;
        }
        $marker = "\n\n[... konteks tengah dipotong karena terlalu panjang ...]\n\n";
        $head = '';
        if (preg_match('/^(SYSTEM|DEVELOPER):\n/', $prompt)) {
            $split = strpos($prompt, "\n\n");
            $head = $split === false ? $prompt : substr($prompt, 0, $split);
            // A giant system prompt must not eat the whole budget.
            $head = mb_strcut($head, 0, 160000, 'UTF-8');
        }
        $tailBudget = max(0, $maxBytes - strlen($head) - strlen($marker));
        $tail = mb_strcut($prompt, -$tailBudget, $tailBudget, 'UTF-8');
        return $head === '' ? $marker . $tail : $head . $marker . $tail;
    }

    private function renderMessages(array $messages): string
    {
        $lines = [];
        foreach ($messages as $message) {
            if (! is_array($message)) {
                continue;
            }
            $role = strtoupper((string) ($message['role'] ?? 'user'));
            $label = $role;
            if (! empty($message['name']) && is_string($message['name'])) {
                $label .= ' (' . $message['name'] . ')';
            }
            $content = $message['content'] ?? null;
            if (is_array($content)) {
                $parts = [];
                foreach ($content as $part) {
                    if (is_string($part)) {
                        $parts[] = $part;
                    } elseif (is_array($part)) {
                        $type = (string) ($part['type'] ?? '');
                        if (in_array($type, ['text', 'input_text', 'output_text'], true)
                            && is_string($part['text'] ?? null)) {
                            $parts[] = $part['text'];
                        } elseif (in_array($type, ['image_url', 'input_image', 'image'], true)) {
                            $parts[] = '[gambar terlampir]';
                        } elseif (is_string($part['text'] ?? null)) {
                            $parts[] = $part['text'];
                        }
                        // Unknown part types are skipped, never fatal.
                    }
                }
                $content = implode("\n", $parts);
            } elseif (is_int($content) || is_float($content) || is_bool($content)) {
                $content = (string) $content;
            } elseif (! is_string($content)) {
                $content = '';
            }
            // Tool-call turns often have null/empty content; render the
            // calls themselves so the worker still sees what happened.
            $calls = [];
            foreach ((array) ($message['tool_calls'] ?? []) as $call) {
                if (! is_array($call)) {
                    continue;
                }
                $fn = is_array($call['function'] ?? null) ? $call['function'] : $call;
                $name = (string) ($fn['name'] ?? 'tool');
                $args = $fn['arguments'] ?? '';
                $args = is_string($args) ? $args : (string) json_encode($args);
                $calls[] = '[memanggil tool ' . $name . ': ' . mb_substr($args, 0, 2000) . ']';
            }
            if (is_array($message['function_call'] ?? null)) {
                $fn = $message['function_call'];
                $args = $fn['arguments'] ?? '';
                $args = is_string($args) ? $args : (string) json_encode($args);
                $calls[] = '[memanggil tool ' . (string) ($fn['name'] ?? 'tool') . ': '
                    . mb_substr($args, 0, 2000) . ']';
            }
            $body = trim($content . ($calls ? "\n" . implode("\n", $calls) : ''));
            if ($body === '') {
                continue;
            }
            $lines[] = $label . ":\n" . $body;
        }
        return implode("\n\n", $lines);
    }

    private function error(int $status, string $message, string $code, ?array $details = null): JsonResponse
    {
        $error = [
            'message' => $message,
            'type' => $status === 401 ? 'authentication_error' : ($status >= 500 ? 'server_error' : 'invalid_request_error'),
            'code' => $code,
        ];
        if ($details) {
            // Per-field detail so clients show e.g. "messages: ..."
            // instead of a bare "Error 422:".
            $error['param'] = array_key_first($details);
            $error['details'] = $details;
        }
        return response()->json(['error' => $error], $status);
    }
}
