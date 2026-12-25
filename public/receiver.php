<?php
declare(strict_types=1);

/*
 * FlowEra webhook receiver (shared hosting, no queue worker needed).
 * Public URL stays /receiver.php?after=N and returns ID-only events.
 *
 * Secret is NEVER hardcoded here. It is read (first match wins) from:
 *   1. env MUSE_WEBHOOK_SECRET
 *   2. ../.receiver-secret          (app root, outside public/)
 *   3. MUSE_WEBHOOK_SECRET in ../.env
 * Create ../.receiver-secret with the same value as .env
 * MUSE_WEBHOOK_SECRET and chmod 600 it.
 *
 * Queue + seq state live outside public/ when storage/app is writable
 * (../storage/app/receiver-queue.jsonl); otherwise next to this file
 * with .htaccess denying direct download.
 */

const MAX_EVENTS = 1000;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function receiver_secret(): string
{
    $env = getenv('MUSE_WEBHOOK_SECRET');
    if (is_string($env) && trim($env) !== '') {
        return trim($env);
    }
    $secretFile = dirname(__DIR__) . '/.receiver-secret';
    if (is_readable($secretFile)) {
        $value = trim((string) file_get_contents($secretFile));
        if ($value !== '') {
            return $value;
        }
    }
    $dotenv = dirname(__DIR__) . '/.env';
    if (is_readable($dotenv)) {
        foreach (file($dotenv, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            if (preg_match('/^\s*MUSE_WEBHOOK_SECRET\s*=\s*(.*)\s*$/', $line, $m)) {
                return trim($m[1], "\"'");
            }
        }
    }

    return '';
}

function receiver_dir(): string
{
    $storage = dirname(__DIR__) . '/storage/app';
    if (is_dir($storage) && is_writable($storage)) {
        return $storage;
    }

    return __DIR__;
}

function queue_file(): string
{
    return receiver_dir() . '/receiver-queue.jsonl';
}

function state_file(): string
{
    return receiver_dir() . '/receiver-state.json';
}

/** Run $fn while holding an exclusive lock; returns its result. */
function with_lock(callable $fn)
{
    $lockPath = receiver_dir() . '/receiver.lock';
    $handle = fopen($lockPath, 'c');
    if ($handle === false) {
        return $fn();
    }
    flock($handle, LOCK_EX);
    try {
        return $fn();
    } finally {
        flock($handle, LOCK_UN);
        fclose($handle);
    }
}

function read_state(): array
{
    $raw = @file_get_contents(state_file());
    $state = is_string($raw) ? json_decode($raw, true) : null;
    if (! is_array($state)) {
        $state = ['seq' => 0, 'seen' => []];
    }
    $state['seq'] = (int) ($state['seq'] ?? 0);
    $state['seen'] = is_array($state['seen'] ?? null) ? $state['seen'] : [];

    return $state;
}

function write_state(array $state): void
{
    $state['seen'] = array_slice(array_values($state['seen']), -MAX_EVENTS);
    file_put_contents(state_file(), json_encode($state), LOCK_EX);
}

/** Import a legacy public queue.jsonl once, assigning monotonic seq. */
function import_legacy(array &$state): void
{
    $legacy = __DIR__ . '/queue.jsonl';
    if (queue_file() === $legacy || ! is_readable($legacy) || file_exists(queue_file())) {
        return;
    }
    $out = [];
    foreach (file($legacy, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        $item = json_decode($line, true);
        if (! is_array($item)) {
            continue;
        }
        $state['seq']++;
        $item['seq'] = $state['seq'];
        if (! empty($item['message_id'])) {
            $state['seen'][] = (int) $item['message_id'];
        }
        $out[] = json_encode($item);
    }
    if ($out !== []) {
        file_put_contents(queue_file(), implode("\n", array_slice($out, -MAX_EVENTS)) . "\n", LOCK_EX);
    }
    write_state($state);
}

function read_events(): array
{
    if (! is_readable(queue_file())) {
        return [];
    }
    $events = [];
    foreach (file(queue_file(), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        $item = json_decode($line, true);
        if (is_array($item) && isset($item['seq'])) {
            $events[] = $item;
        }
    }

    return $events;
}

$secret = receiver_secret();
$configured = $secret !== '' && $secret !== 'CHANGE_ME_MUSE_WEBHOOK_SECRET';

if (isset($_GET['health']) && $_GET['health'] === '1') {
    echo json_encode(['ok' => true, 'configured' => $configured]);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'POST') {
    if (! $configured) {
        http_response_code(500);
        echo json_encode(['error' => 'Receiver secret not configured']);
        exit;
    }
    $rawBody = file_get_contents('php://input') ?: '';
    $timestamp = $_SERVER['HTTP_X_FLOWERA_TIMESTAMP'] ?? '';
    $signature = $_SERVER['HTTP_X_FLOWERA_SIGNATURE'] ?? '';

    if ($timestamp === '' || ! ctype_digit((string) $timestamp)
        || abs(time() - (int) $timestamp) > 300) {
        http_response_code(401);
        echo json_encode(['error' => 'Invalid or expired timestamp']);
        exit;
    }
    $expected = 'sha256=' . hash_hmac('sha256', "{$timestamp}.{$rawBody}", $secret);
    if (! hash_equals($expected, (string) $signature)) {
        http_response_code(401);
        echo json_encode(['error' => 'Invalid signature']);
        exit;
    }
    $decoded = json_decode($rawBody, true);
    if (! is_array($decoded)) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid JSON']);
        exit;
    }

    $messageId = isset($decoded['message']['id']) ? (int) $decoded['message']['id'] : null;
    $isSupport = ($decoded['event'] ?? null) === 'support_message';
    $supportMessageId = $isSupport && isset($decoded['support']['message_id'])
        ? (int) $decoded['support']['message_id'] : null;
    $seenKey = $isSupport && $supportMessageId !== null ? 'support:' . $supportMessageId : null;
    $result = with_lock(function () use ($decoded, $messageId, $isSupport, $supportMessageId, $seenKey) {
        $state = read_state();
        import_legacy($state);
        if (($messageId !== null && in_array($messageId, $state['seen'], true))
            || ($seenKey !== null && in_array($seenKey, $state['seen'], true))) {
            return ['ok' => true, 'duplicate' => true, 'seq' => $state['seq']];
        }
        $state['seq']++;
        if ($messageId !== null) {
            $state['seen'][] = $messageId;
        }
        if ($seenKey !== null) {
            $state['seen'][] = $seenKey;
        }
        $event = [
            'seq' => $state['seq'],
            'type' => $isSupport ? 'support_message' : 'message',
            'conversation_id' => $decoded['conversation']['id'] ?? null,
            'message_id' => $messageId,
            'sender_id' => $decoded['message']['sender_id'] ?? ($decoded['support']['sender_id'] ?? null),
            'workspace_id' => $decoded['conversation']['workspace_id'] ?? ($decoded['support']['workspace_id'] ?? null),
            'support_ticket_id' => $decoded['support']['ticket_id'] ?? null,
            'support_message_id' => $supportMessageId,
            'assigned_agent_id' => $decoded['support']['assigned_agent_id'] ?? null,
        ];
        $events = read_events();
        $events[] = $event;
        $events = array_slice($events, -MAX_EVENTS);
        $lines = array_map(fn ($e) => json_encode($e), $events);
        file_put_contents(queue_file(), implode("\n", $lines) . "\n", LOCK_EX);
        write_state($state);

        return ['ok' => true, 'seq' => $state['seq']];
    });
    echo json_encode($result);
    exit;
}

if ($method === 'GET') {
    $after = max(0, (int) ($_GET['after'] ?? 0));
    $payload = with_lock(function () use ($after) {
        $state = read_state();
        import_legacy($state);
        $events = [];
        foreach (read_events() as $item) {
            if ((int) $item['seq'] > $after) {
                $events[] = [
                    'seq' => (int) $item['seq'],
                    'type' => $item['type'] ?? 'message',
                    'conversation_id' => $item['conversation_id'] ?? null,
                    'message_id' => $item['message_id'] ?? null,
                    'sender_id' => $item['sender_id'] ?? null,
                    'workspace_id' => $item['workspace_id'] ?? null,
                    'support_ticket_id' => $item['support_ticket_id'] ?? null,
                    'support_message_id' => $item['support_message_id'] ?? null,
                    'assigned_agent_id' => $item['assigned_agent_id'] ?? null,
                ];
            }
        }

        // total = highest seq ever issued (monotonic, never resets).
        return ['events' => $events, 'total' => $state['seq']];
    });
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

http_response_code(405);
echo json_encode(['error' => 'Method not allowed']);
