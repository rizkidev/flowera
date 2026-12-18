<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class SendMuseWebhook implements ShouldQueue
{
    use Dispatchable, Queueable;

    public function __construct(
        public array $payload,
    ) {}

    public function handle(): void
    {
        $url = config('muse-webhook.url');
        $secret = config('muse-webhook.secret');

        if (empty($url) || empty($secret)) {
            return;
        }

        try {
            $rawBody = json_encode($this->payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($rawBody === false) {
                return;
            }

            $timestamp = (string) time();
            $signature = 'sha256=' . hash_hmac('sha256', "{$timestamp}.{$rawBody}", $secret);
            $timeout = max(1, (int) config('muse-webhook.timeout', 5));

            $response = Http::timeout($timeout)
                ->withHeaders([
                    'Content-Type' => 'application/json',
                    'X-Flowera-Event' => $this->payload['event'] ?? 'message.created',
                    'X-Flowera-Timestamp' => $timestamp,
                    'X-Flowera-Signature' => $signature,
                ])
                ->withBody($rawBody, 'application/json')
                ->post($url);

            if ($response->failed()) {
                Log::warning('MuseWebhook delivery returned non-2xx status', [
                    'status' => $response->status(),
                    'message_id' => $this->payload['message']['id'] ?? null,
                ]);
            }
        } catch (Throwable $e) {
            Log::warning('MuseWebhook delivery failed', [
                'error' => $e->getMessage(),
                'message_id' => $this->payload['message']['id'] ?? null,
            ]);
        }
    }
}
