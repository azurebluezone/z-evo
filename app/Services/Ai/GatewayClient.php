<?php

namespace App\Services\Ai;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class GatewayClient
{
    private string $baseUrl;

    private ?string $token;

    private int $timeout;

    public function __construct(?string $baseUrl = null, ?string $token = null, ?int $timeout = null)
    {
        $this->baseUrl = rtrim($baseUrl ?? (string) config('ai.base_url'), '/');
        $this->token = $token ?? config('ai.token');
        $this->timeout = $timeout ?? (int) config('ai.timeout', 60);
    }

    public function health(): bool
    {
        try {
            $response = Http::timeout(5)->get($this->baseUrl.'/health');

            return $response->ok() && $response->json('healthy') === true;
        } catch (\Throwable) {
            return false;
        }
    }

    public function vision(string $absolutePath, string $prompt): array
    {
        $raw = @file_get_contents($absolutePath);

        if ($raw === false) {
            throw new RuntimeException('image_unreadable');
        }

        $mime = function_exists('mime_content_type') ? (string) mime_content_type($absolutePath) : 'image/jpeg';
        $payload = [
            'model' => (string) config('ai.vision.model', 'auto'),
            'temperature' => 0,
            'max_tokens' => 300,
            'messages' => [[
                'role' => 'user',
                'content' => [
                    ['type' => 'text', 'text' => $prompt],
                    ['type' => 'image_url', 'image_url' => ['url' => 'data:'.$mime.';base64,'.base64_encode($raw)]],
                ],
            ]],
        ];
        $request = Http::timeout((int) config('ai.vision_timeout', 45))->acceptJson();

        if ($this->token) {
            $request = $request->withToken($this->token);
        }

        $response = $request->post($this->baseUrl.'/v1/chat/completions', $payload + ['stream' => false]);

        if (! $response->ok()) {
            throw new RuntimeException('vision_http_'.$response->status());
        }

        $content = $response->json('choices.0.message.content');

        if (is_array($content)) {
            $content = implode('', array_map(fn ($part) => is_array($part) ? (string) ($part['text'] ?? '') : (string) $part, $content));
        }

        $content = trim((string) $content);
        $content = preg_replace('/^```(?:json)?\s*|\s*```$/', '', $content) ?? $content;
        $start = strpos($content, '{');
        $end = strrpos($content, '}');

        if ($start !== false && $end !== false && $end > $start) {
            $content = substr($content, $start, $end - $start + 1);
        }

        $data = json_decode($content, true);

        if (! is_array($data)) {
            throw new RuntimeException('vision_json');
        }

        return $data;
    }

    public function chat(array $payload, ?callable $onDelta = null): array
    {
        $attempts = 0;
        $last = null;

        while ($attempts <= (int) config('ai.retry', 1)) {
            try {
                return $onDelta === null ? $this->complete($payload) : $this->stream($payload, $onDelta);
            } catch (\Throwable $error) {
                $last = $error;
                $attempts++;
            }
        }

        throw $last ?? new RuntimeException('gateway_unavailable');
    }

    private function complete(array $payload): array
    {
        $request = Http::timeout($this->timeout)->acceptJson();

        if ($this->token) {
            $request = $request->withToken($this->token);
        }

        $response = $request->post($this->baseUrl.'/v1/chat/completions', $payload + ['stream' => false]);

        if (! $response->ok()) {
            throw new RuntimeException('gateway_http_'.$response->status());
        }

        $data = $response->json();

        if (! is_array($data) || ! isset($data['choices'][0]['message']['content'])) {
            throw new RuntimeException('gateway_body');
        }

        return $data;
    }

    private function stream(array $payload, callable $onDelta): array
    {
        $content = '';
        $usage = [];
        $buffer = '';
        $headers = ['Content-Type: application/json', 'Accept: text/event-stream'];

        if ($this->token) {
            $headers[] = 'Authorization: Bearer '.$this->token;
        }

        $handle = curl_init($this->baseUrl.'/v1/chat/completions');
        curl_setopt_array($handle, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload + ['stream' => true]),
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_WRITEFUNCTION => function ($curl, string $chunk) use (&$buffer, &$content, &$usage, $onDelta): int {
                $buffer .= $chunk;

                while (($position = strpos($buffer, "\n")) !== false) {
                    $line = trim(substr($buffer, 0, $position));
                    $buffer = substr($buffer, $position + 1);

                    if (! str_starts_with($line, 'data:')) {
                        continue;
                    }

                    $data = trim(substr($line, 5));

                    if ($data === '' || $data === '[DONE]') {
                        continue;
                    }

                    $event = json_decode($data, true);

                    if (! is_array($event)) {
                        continue;
                    }

                    if (isset($event['usage']) && is_array($event['usage'])) {
                        $usage = $event['usage'];
                    }

                    $delta = $event['choices'][0]['delta']['content'] ?? null;

                    if (is_string($delta) && $delta !== '') {
                        $content .= $delta;
                        $onDelta($delta);
                    }
                }

                return strlen($chunk);
            },
        ]);

        $result = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $error = curl_error($handle);
        curl_close($handle);

        if ($result === false) {
            throw new RuntimeException('gateway_transport_'.$error);
        }

        if ($status !== 200) {
            throw new RuntimeException('gateway_http_'.$status);
        }

        return ['choices' => [['message' => ['content' => $content]]], 'usage' => $usage];
    }
}
