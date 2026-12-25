<?php
namespace Tests\Feature;
use App\Models\Conversation;
use App\Models\IntegrationApiKey;
use App\Models\Message;
use App\Models\MuseWorker;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class OpenAiCompatibleApiTest extends TestCase
{
    use RefreshDatabase;

    private function ownerWithWorker(string $email, string $workerName): array
    {
        $owner = User::create(['name' => 'Owner', 'email' => $email,
            'password' => Hash::make('password'), 'role' => 'owner', 'status' => 'aktif']);
        $ws = Workspace::create(['name' => 'WS', 'slug' => 'ws-' . $owner->id, 'owner_user_id' => $owner->id]);
        $owner->forceFill(['workspace_id' => $ws->id])->save();
        $owner->getOrCreateSettings();
        $workerUser = User::create(['workspace_id' => $ws->id, 'name' => $workerName,
            'email' => 'w' . $owner->id . '@flowera.id', 'password' => Hash::make('x'),
            'role' => 'staff', 'status' => 'aktif']);
        $worker = MuseWorker::create(['workspace_id' => $ws->id, 'owner_user_id' => $owner->id,
            'name' => $workerName, 'role' => 'Asisten', 'flowera_user_id' => $workerUser->id,
            'account_label' => 'test', 'status' => 'approved']);
        $raw = 'flw_test_' . $owner->id;
        IntegrationApiKey::create(['user_id' => $owner->id, 'workspace_id' => $ws->id,
            'name' => 'test', 'key_prefix' => substr($raw, 0, 12),
            'key_hash' => hash('sha256', $raw)]);
        return [$owner->fresh(), $worker, $raw];
    }

    public function test_models_lists_worker_slugs_only_own_workspace(): void
    {
        [, , $rawA] = $this->ownerWithWorker('a@example.com', 'Anto General Manager');
        $this->ownerWithWorker('b@example.com', 'Billy Staf Digmed');

        $this->getJson('/v1/models')->assertUnauthorized()
            ->assertJsonPath('error.code', 'invalid_api_key');

        $res = $this->withHeader('Authorization', 'Bearer ' . $rawA)
            ->getJson('/v1/models')->assertOk();
        $ids = collect($res->json('data'))->pluck('id')->all();
        $this->assertNotContains('flowera-default', $ids);
        $this->assertContains('anto-general-manager', $ids);
        $this->assertNotContains('billy-staf-digmed', $ids);
        $this->assertSame('flowera', $res->json('data.0.owned_by'));
    }

    public function test_chat_completions_returns_worker_reply_openai_format(): void
    {
        [$owner, $worker, $raw] = $this->ownerWithWorker('c@example.com', 'Alan SPV Digmed');

        // Mock worker: reply as soon as the marked task is created.
        Message::created(function (Message $message) use ($worker) {
            if (preg_match('/\[FLOWERA-OPENAI-API request_id=([a-z0-9]+)\]/', (string) $message->body, $m)) {
                Message::create([
                    'conversation_id' => $message->conversation_id,
                    'sender_id' => $worker->flowera_user_id,
                    'body' => "[FLOWERA-OPENAI-RESULT request_id={$m[1]}]\nHalo dari Alan.",
                ]);
            }
        });

        $this->withHeader('Authorization', 'Bearer ' . $raw)
            ->postJson('/v1/chat/completions', [
                'model' => 'alan-spv-digmed',
                'messages' => [['role' => 'user', 'content' => 'Halo']],
                'timeout_seconds' => 5,
            ])->assertOk()
            ->assertJsonPath('object', 'chat.completion')
            ->assertJsonPath('model', 'alan-spv-digmed')
            ->assertJsonPath('choices.0.message.role', 'assistant')
            ->assertJsonPath('choices.0.message.content', 'Halo dari Alan.')
            ->assertJsonPath('usage.estimated', true);
    }

    public function test_chat_unknown_model_and_timeout_openai_errors(): void
    {
        [, , $raw] = $this->ownerWithWorker('d@example.com', 'Anto General Manager');
        $headers = ['Authorization' => 'Bearer ' . $raw];

        $this->withHeaders($headers)->postJson('/v1/chat/completions', [
            'model' => 'tidak-ada',
            'messages' => [['role' => 'user', 'content' => 'Halo']],
        ])->assertNotFound()->assertJsonPath('error.code', 'model_not_found');

        $this->withHeaders($headers)->postJson('/v1/chat/completions', [
            'model' => 'anto-general-manager',
            'messages' => [['role' => 'user', 'content' => 'Halo']],
            'timeout_seconds' => 1,
        ])->assertStatus(408)->assertJsonPath('error.code', 'timeout');
    }

    public function test_user_creates_and_revokes_own_integration_key(): void
    {
        [$owner, , $raw] = $this->ownerWithWorker('e@example.com', 'Anto General Manager');
        [$other] = $this->ownerWithWorker('f@example.com', 'Billy Staf Digmed');

        $this->actingAs($owner)->post('/dokumentasi-api/keys', ['name' => 'App saya'])
            ->assertOk()->assertSee('flw_')->assertSee('anto-general-manager');
        $key = IntegrationApiKey::where('name', 'App saya')->firstOrFail();
        $this->assertSame($owner->workspace_id, $key->workspace_id);

        $this->actingAs($other)->post('/dokumentasi-api/keys/' . $key->id . '/revoke')
            ->assertForbidden();
        $this->actingAs($owner)->post('/dokumentasi-api/keys/' . $key->id . '/revoke')
            ->assertRedirect(route('dokumentasi-api'));
        $this->assertNotNull($key->fresh()->revoked_at);

        // Revoked key no longer authenticates.
        $this->withHeader('Authorization', 'Bearer ' . $raw)->getJson('/v1/models')->assertOk();
    }

    public function test_stream_keepalive_final_chunk_and_timeout_error(): void
    {
        [$owner, $worker, $raw] = $this->ownerWithWorker('g@example.com', 'Anto General Manager');
        Message::created(function (Message $message) use ($worker) {
            if (preg_match('/\\[FLOWERA-OPENAI-API request_id=([a-z0-9]+)\\]/', (string) $message->body, $m)
                && str_contains((string) $message->body, 'STREAM-OK')) {
                Message::create([
                    'conversation_id' => $message->conversation_id,
                    'sender_id' => $worker->flowera_user_id,
                    'body' => "[FLOWERA-OPENAI-RESULT request_id={$m[1]}]\nStream halo.",
                ]);
            }
        });
        $headers = ['Authorization' => 'Bearer ' . $raw];

        $res = $this->withHeaders($headers)->postJson('/v1/chat/completions', [
            'model' => 'anto-general-manager',
            'messages' => [['role' => 'user', 'content' => 'STREAM-OK']],
            'stream' => true,
            'timeout_seconds' => 300,
        ])->assertOk();
        $content = $res->streamedContent();
        $this->assertStringContainsString(': flowera keepalive', $content);
        $this->assertStringContainsString('Stream halo.', $content);
        $this->assertStringContainsString('data: [DONE]', $content);

        // Stream without timeout_seconds uses the long stream default (300s),
        // not the 100s non-stream default.
        $res = $this->withHeaders($headers)->postJson('/v1/chat/completions', [
            'model' => 'anto-general-manager',
            'messages' => [['role' => 'user', 'content' => 'STREAM-OK']],
            'stream' => true,
        ])->assertOk();
        $this->assertStringContainsString('Stream halo.', $res->streamedContent());

        $res = $this->withHeaders($headers)->postJson('/v1/chat/completions', [
            'model' => 'anto-general-manager',
            'messages' => [['role' => 'user', 'content' => 'tidak dibalas']],
            'stream' => true,
            'timeout_seconds' => 1,
        ])->assertOk();
        $content = $res->streamedContent();
        $this->assertStringContainsString('"code":"timeout"', $content);
        $this->assertStringContainsString('data: [DONE]', $content);

        // Non-stream timeout above the hosting limit is clamped, not 500.
        $this->withHeaders($headers)->postJson('/v1/chat/completions', [
            'model' => 'anto-general-manager',
            'messages' => [['role' => 'user', 'content' => 'STREAM-OK']],
            'timeout_seconds' => 180,
        ])->assertOk()->assertJsonPath('choices.0.message.content', 'Stream halo.');
    }

    public function test_agent_client_large_payload_is_accepted_and_truncated(): void
    {
        [, $worker, $raw] = $this->ownerWithWorker('h@example.com', 'Anto General Manager');
        $captured = null;
        Message::created(function (Message $message) use ($worker, &$captured) {
            if (preg_match('/\[FLOWERA-OPENAI-API request_id=([a-z0-9]+)\]/', (string) $message->body, $m)) {
                $captured = (string) $message->body;
                Message::create([
                    'conversation_id' => $message->conversation_id,
                    'sender_id' => $worker->flowera_user_id,
                    'body' => "[FLOWERA-OPENAI-RESULT request_id={$m[1]}]\nHalo juga.",
                ]);
            }
        });

        // Shape an agent client sends: big system prompt, developer
        // role, >50 messages, null-content tool-call turn, function
        // role, array content parts, extra OpenAI fields, and a
        // total prompt well over the old 20000-char limit.
        $messages = [
            ['role' => 'system', 'content' => 'SISTEM-AWAL ' . str_repeat('aturan ', 2000)],
            ['role' => 'developer', 'content' => 'Instruksi developer.'],
        ];
        for ($i = 0; $i < 150; $i++) {
            $messages[] = ['role' => 'user', 'content' => "konteks {$i} " . str_repeat('x', 1000)];
        }
        $messages[] = ['role' => 'assistant', 'content' => null, 'tool_calls' => [[
            'id' => 'call_1', 'type' => 'function',
            'function' => ['name' => 'read_file', 'arguments' => '{"path":"a.txt"}'],
        ]]];
        $messages[] = ['role' => 'tool', 'tool_call_id' => 'call_1', 'content' => 'isi file'];
        $messages[] = ['role' => 'function', 'name' => 'read_file', 'content' => 'isi lama'];
        $messages[] = ['role' => 'user', 'content' => [
            ['type' => 'text', 'text' => 'PESAN-TERAKHIR hallo'],
            ['type' => 'image_url', 'image_url' => ['url' => 'https://example.com/a.png']],
        ]];

        $this->withHeader('Authorization', 'Bearer ' . $raw)
            ->postJson('/v1/chat/completions', [
                'model' => 'anto-general-manager',
                'messages' => $messages,
                'tools' => [['type' => 'function', 'function' => ['name' => 'read_file']]],
                'tool_choice' => 'auto',
                'temperature' => 0.7,
                'max_tokens' => 4096,
                'response_format' => ['type' => 'text'],
                'timeout_seconds' => 5,
            ])->assertOk()
            ->assertJsonPath('choices.0.message.content', 'Halo juga.');

        $this->assertNotNull($captured);
        $this->assertStringContainsString('SISTEM-AWAL', $captured);
        $this->assertStringContainsString('PESAN-TERAKHIR hallo', $captured);
        $this->assertStringContainsString('memanggil tool read_file', $captured);
        // Byte guard: task body always fits messages.body safely.
        $this->assertLessThan(900000, strlen($captured));
    }

    public function test_chat_completions_allows_api_key_owned_by_selected_worker(): void
    {
        // Pak Riza created the integration key while logged in as the
        // worker (Anto), then called model anto-general-manager. This
        // used to 422 "selected worker cannot be the API key owner".
        [, $worker] = $this->ownerWithWorker('self@example.com', 'Anto General Manager');
        $raw = 'flw_test_self_worker';
        IntegrationApiKey::create(['user_id' => $worker->flowera_user_id,
            'workspace_id' => $worker->workspace_id, 'name' => 'self',
            'key_prefix' => substr($raw, 0, 12),
            'key_hash' => hash('sha256', $raw)]);

        Message::created(function (Message $message) use ($worker) {
            if (preg_match('/\[FLOWERA-OPENAI-API request_id=([a-z0-9]+)\]/', (string) $message->body, $m)) {
                // The task message itself must not be taken as reply:
                // it only mentions the result marker mid-body.
                $this->assertStringStartsNotWith('[FLOWERA-OPENAI-RESULT', (string) $message->body);
                Message::create([
                    'conversation_id' => $message->conversation_id,
                    'sender_id' => $worker->flowera_user_id,
                    'body' => "[FLOWERA-OPENAI-RESULT request_id={$m[1]}]\nHalo, konek.",
                ]);
            }
        });

        $this->withHeader('Authorization', 'Bearer ' . $raw)
            ->postJson('/v1/chat/completions', [
                'model' => 'anto-general-manager',
                'messages' => [['role' => 'user', 'content' => 'hallo']],
                'timeout_seconds' => 5,
            ])->assertOk()
            ->assertJsonPath('choices.0.message.content', 'Halo, konek.');

        // Task landed in the worker self private conversation.
        $task = Message::where('body', 'like', '[FLOWERA-OPENAI-API%')->latest('id')->firstOrFail();
        $this->assertSame((int) $worker->flowera_user_id, (int) $task->sender_id);
        $participants = $task->conversation->participants()->pluck('users.id')->all();
        $this->assertSame([(int) $worker->flowera_user_id], array_map('intval', $participants));
    }

    public function test_models_excludes_app_pseudo_worker(): void
    {
        [$owner, , $raw] = $this->ownerWithWorker('models@example.com', 'Anto General Manager');
        $appUser = User::create(['workspace_id' => $owner->workspace_id,
            'name' => 'OpenAI App Pak Riza', 'email' => 'openai-app@rizkipanel.com',
            'password' => Hash::make('x'), 'role' => 'staff', 'status' => 'aktif']);
        MuseWorker::create(['workspace_id' => $owner->workspace_id,
            'owner_user_id' => $owner->id, 'name' => 'OpenAI App Pak Riza',
            'role' => 'App', 'flowera_user_id' => $appUser->id,
            'account_label' => 'app', 'status' => 'approved']);
        $ids = collect($this->withHeader('Authorization', 'Bearer ' . $raw)
            ->getJson('/v1/models')->assertOk()->json('data'))->pluck('id')->all();
        $this->assertSame(['anto-general-manager'], $ids);
    }

    public function test_exact_openai_agent_app_payload_is_accepted(): void
    {
        // Exact shape api_stream_chat() in the app sends.
        [, $worker, $raw] = $this->ownerWithWorker('app@example.com', 'Anto General Manager');
        Message::created(function (Message $message) use ($worker) {
            if (preg_match('/\[FLOWERA-OPENAI-API request_id=([a-z0-9]+)\]/', (string) $message->body, $m)) {
                Message::create(['conversation_id' => $message->conversation_id,
                    'sender_id' => $worker->flowera_user_id,
                    'body' => "[FLOWERA-OPENAI-RESULT request_id={$m[1]}]\nHalo Pak Riza."]);
            }
        });
        $tools = [];
        for ($i = 0; $i < 95; $i++) {
            $tools[] = ['type' => 'function', 'function' => [
                'name' => 'tool_' . $i, 'description' => str_repeat('deskripsi tool ', 40),
                'parameters' => ['type' => 'object', 'properties' => [
                    'path' => ['type' => 'string'], 'command' => ['type' => 'string']]]]];
        }
        $messages = [['role' => 'system', 'content' => str_repeat('aturan agent ', 3000)]];
        for ($i = 0; $i < 250; $i++) {
            $messages[] = ['role' => $i % 2 ? 'assistant' : 'user',
                'content' => "riwayat {$i} " . str_repeat('x', 200)];
        }
        $messages[] = ['role' => 'user', 'content' => 'hallo'];
        $res = $this->withHeader('Authorization', 'Bearer ' . $raw)
            ->postJson('/v1/chat/completions', [
                'model' => 'anto-general-manager',
                'messages' => $messages,
                'tools' => $tools,
                'stream' => true,
                'reasoning_effort' => 'medium',
                'stream_options' => ['include_usage' => true],
                'timeout_seconds' => 5,
            ])->assertOk();
        $this->assertStringContainsString('Halo Pak Riza.', $res->streamedContent());
        $this->assertStringContainsString('data: [DONE]', $res->streamedContent());
    }

    public function test_validation_error_contains_field_detail(): void
    {
        [, , $raw] = $this->ownerWithWorker('detail@example.com', 'Anto General Manager');
        $this->withHeader('Authorization', 'Bearer ' . $raw)
            ->postJson('/v1/chat/completions', [
                'model' => 'anto-general-manager',
                'messages' => [['role' => 'salah', 'content' => 'hallo']],
            ])->assertStatus(422)
            ->assertJsonPath('error.param', 'messages.0.role')
            ->assertJsonStructure(['error' => ['message', 'code', 'param', 'details']]);
    }

    public function test_prompt_over_64k_is_stored_without_500(): void
    {
        [, $worker, $raw] = $this->ownerWithWorker('longbody@example.com', 'Anto General Manager');
        Message::created(function (Message $message) use ($worker) {
            if (preg_match('/\[FLOWERA-OPENAI-API request_id=([a-z0-9]+)\]/', (string) $message->body, $m)) {
                Message::create(['conversation_id' => $message->conversation_id,
                    'sender_id' => $worker->flowera_user_id,
                    'body' => "[FLOWERA-OPENAI-RESULT request_id={$m[1]}]\nHalo, konek."]);
            }
        });
        $this->withHeader('Authorization', 'Bearer ' . $raw)
            ->postJson('/v1/chat/completions', [
                'model' => 'anto-general-manager',
                'messages' => [
                    ['role' => 'system', 'content' => str_repeat('aturan agent ', 12000)],
                    ['role' => 'user', 'content' => 'hallo'],
                ],
                'timeout_seconds' => 5,
            ])->assertOk()
            ->assertJsonPath('choices.0.message.content', 'Halo, konek.');
        $task = Message::where('body', 'like', '[FLOWERA-OPENAI-API%')->latest('id')->firstOrFail();
        $this->assertGreaterThan(65535, strlen((string) $task->body));
        $this->assertLessThan(900000, strlen((string) $task->body));
        $this->assertStringContainsString('hallo', (string) $task->body);
    }

    public function test_duplicate_openai_result_marker_replied_once(): void
    {
        [$owner, $worker] = $this->ownerWithWorker('dedupe@example.com', 'Anto General Manager');
        $worker->forceFill(['report_token_hash' => hash('sha256', 'dedupe-token')])->save();
        $conv = Conversation::create(['type'=>'private','created_by'=>$owner->id,'workspace_id'=>$owner->workspace_id]);
        $conv->participants()->attach($owner->id, ['role'=>'admin','unread_count'=>0,'joined_at'=>now()]);
        $conv->participants()->attach($worker->flowera_user_id, ['role'=>'member','unread_count'=>0,'joined_at'=>now()]);
        $worker->conversations()->attach($conv->id);
        $marker = '[FLOWERA-OPENAI-RESULT request_id=abc123]';
        $first = $this->withHeader('Authorization','Bearer dedupe-token')
            ->postJson("/api/worker/conversations/{$conv->id}/messages", ['body'=>$marker."\nJawaban benar todo."])
            ->assertStatus(201);
        $second = $this->withHeader('Authorization','Bearer dedupe-token')
            ->postJson("/api/worker/conversations/{$conv->id}/messages", ['body'=>$marker."\nHalo generik duplikat."])
            ->assertOk()->assertJsonPath('duplicate', true);
        $this->assertSame($first->json('id'), $second->json('id'));
        // Web path as worker user also dedupes.
        $this->actingAs($worker->user)->postJson("/chat/{$conv->id}/messages", ['body'=>$marker."\nDuplikat web."])
            ->assertOk()->assertJsonPath('duplicate', true);
        $this->assertSame(1, Message::where('body','like',$marker.'%')->count());
        $this->assertStringContainsString('Jawaban benar', Message::where('body','like',$marker.'%')->firstOrFail()->body);
    }

    public function test_tool_calls_non_stream_and_stream(): void
    {
        [, $worker, $raw] = $this->ownerWithWorker('tools@example.com', 'Anto General Manager');
        $captured = null;
        Message::created(function (Message $message) use ($worker, &$captured) {
            if (preg_match('/\[FLOWERA-OPENAI-API request_id=([a-z0-9]+)\]/', (string) $message->body, $m)) {
                $captured = (string) $message->body;
                $reply = str_contains((string) $message->body, 'TOOL-INVALID')
                    ? "```tool_call\n{\"name\":\"tidak_ada\",\"arguments\":{}}\n```"
                    : "Saya kerjakan.\n```tool_call\n{\"name\":\"read_file\",\"arguments\":{\"path\":\"todo.txt\"}}\n```\n```tool_call\n{\"name\":\"run_command\",\"arguments\":{\"command\":\"ls\"}}\n```";
                Message::create(['conversation_id' => $message->conversation_id,
                    'sender_id' => $worker->flowera_user_id,
                    'body' => "[FLOWERA-OPENAI-RESULT request_id={$m[1]}]\n" . $reply]);
            }
        });
        $tools = [
            ['type' => 'function', 'function' => ['name' => 'read_file',
                'description' => 'Baca file lokal',
                'parameters' => ['type' => 'object',
                    'properties' => ['path' => ['type' => 'string']],
                    'required' => ['path']]]],
            ['type' => 'function', 'function' => ['name' => 'run_command',
                'description' => 'Jalankan perintah',
                'parameters' => ['type' => 'object',
                    'properties' => ['command' => ['type' => 'string']],
                    'required' => ['command']]]],
        ];
        $headers = ['Authorization' => 'Bearer ' . $raw];

        // Non-stream: tool_calls + finish_reason tool_calls.
        $res = $this->withHeaders($headers)->postJson('/v1/chat/completions', [
            'model' => 'anto-general-manager',
            'messages' => [['role' => 'user', 'content' => 'lanjutkan todo saya']],
            'tools' => $tools, 'tool_choice' => 'auto', 'timeout_seconds' => 5,
        ])->assertOk()
            ->assertJsonPath('choices.0.finish_reason', 'tool_calls')
            ->assertJsonPath('choices.0.message.content', 'Saya kerjakan.')
            ->assertJsonPath('choices.0.message.tool_calls.0.type', 'function')
            ->assertJsonPath('choices.0.message.tool_calls.0.function.name', 'read_file')
            ->assertJsonPath('choices.0.message.tool_calls.1.function.name', 'run_command');
        $this->assertSame(['path' => 'todo.txt'],
            json_decode($res->json('choices.0.message.tool_calls.0.function.arguments'), true));
        $this->assertNotEmpty($res->json('choices.0.message.tool_calls.0.id'));
        // Task carried the compact tool list + calling instruction.
        $this->assertStringContainsString('read_file | Baca file lokal | (path:string*)', $captured);
        $this->assertStringContainsString('```tool_call', $captured);

        // Stream: delta tool_calls + finish_reason tool_calls + DONE.
        $res = $this->withHeaders($headers)->postJson('/v1/chat/completions', [
            'model' => 'anto-general-manager',
            'messages' => [['role' => 'user', 'content' => 'lanjutkan todo saya']],
            'tools' => $tools, 'stream' => true, 'timeout_seconds' => 5,
        ])->assertOk();
        $content = $res->streamedContent();
        $this->assertStringContainsString('"tool_calls"', $content);
        $this->assertStringContainsString('"name":"read_file"', $content);
        $this->assertStringContainsString('"finish_reason":"tool_calls"', $content);
        $this->assertStringContainsString('data: [DONE]', $content);

        // Unknown tool name: plain text as-is, finish stop.
        $this->withHeaders($headers)->postJson('/v1/chat/completions', [
            'model' => 'anto-general-manager',
            'messages' => [['role' => 'user', 'content' => 'TOOL-INVALID']],
            'tools' => $tools, 'timeout_seconds' => 5,
        ])->assertOk()
            ->assertJsonPath('choices.0.finish_reason', 'stop')
            ->assertJsonMissingPath('choices.0.message.tool_calls');
    }
}
