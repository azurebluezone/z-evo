<?php

namespace App\Services\Ai;

use App\Models\AiProviderSetting;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * One standard OpenAI-compatible client for every provider row.
 *
 * There is no vendor-specific branch here: the local gateway, Groq, NVIDIA or
 * any other provider is only a base URL plus an optional bearer key. Endpoints are always {base}/models and {base}/chat/completions.
 */
class OpenAiCompatibleAdapter implements ProviderAdapter
{
    public function __construct(private AiProviderSetting $setting)
    {
    }

    public function healthy(): bool
    {
        try {
            return Http::timeout(20)
                ->acceptJson()
                ->withHeaders($this->requestHeaders())
                ->get($this->setting->modelsEndpoint())
                ->ok();
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function models(): array
    {
        $response = Http::timeout(20)
            ->acceptJson()
            ->withHeaders($this->requestHeaders())
            ->get($this->setting->modelsEndpoint());

        if (! $response->ok()) {
            throw new RuntimeException('provider_models_http_'.$response->status());
        }

        $data = $response->json('data');

        if (! is_array($data)) {
            throw new RuntimeException('provider_models_body');
        }

        $models = [];

        foreach ($data as $item) {
            if (is_array($item) && isset($item['id'])) {
                $models[] = $item;
            } elseif (is_string($item)) {
                $models[] = ['id' => $item];
            }
        }

        return $models;
    }

    public function complete(array $payload, ?callable $onDelta = null): array
    {
        $payload = $this->payload($payload);

        return $onDelta === null ? $this->completeOnce($payload) : $this->stream($payload, $onDelta);
    }

    private function completeOnce(array $payload): array
    {
        $response = Http::timeout($this->timeout())
            ->withHeaders($this->headers())
            ->post($this->setting->chatEndpoint(), $payload + ['stream' => false]);

        if (! $response->ok()) {
            throw new RuntimeException('provider_http_'.$response->status());
        }

        $data = $response->json();

        if (! is_array($data)) {
            throw new RuntimeException('provider_body');
        }

        $this->assertMessage($data);

        return $data;
    }

    /**
     * Standard SSE: every "data:" line carries one chat.completion.chunk and
     * "[DONE]" ends the stream. Content deltas go to the callback; tool-call
     * fragments are accumulated so a tool-using provider is not an error.
     */
    private function stream(array $payload, callable $onDelta): array
    {
        $content = '';
        $toolCalls = [];
        $usage = [];
        $buffer = '';
        $finishReason = null;

        $headers = array_merge(
            app(BrandPersona::class)->identityHeaderLines(),
            [
                'Content-Type: application/json',
                'Accept: text/event-stream',
            ]
        );

        if ($this->setting->api_key) {
            $headers[] = 'Authorization: Bearer '.$this->setting->api_key;
        }

        $handle = curl_init($this->setting->chatEndpoint());
        curl_setopt_array($handle, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload + ['stream' => true]),
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_TIMEOUT => $this->timeout(),
            CURLOPT_WRITEFUNCTION => function ($curl, string $chunk) use (&$buffer, &$content, &$toolCalls, &$usage, &$finishReason, $onDelta): int {
                $buffer .= $chunk;

                while (($position = strpos($buffer, "\n")) !== false) {
                    $line = trim(substr($buffer, 0, $position));
                    $buffer = substr($buffer, $position + 1);

                    if (! str_starts_with($line, 'data:')) {
                        continue;
                    }

                    $data = trim(substr($line, 5));

                    if ($data === '[DONE]') {
                        continue;
                    }

                    $event = json_decode($data, true);

                    if (! is_array($event)) {
                        continue;
                    }

                    if (isset($event['usage']) && is_array($event['usage'])) {
                        $usage = $event['usage'];
                    }

                    $choice = $event['choices'][0] ?? null;

                    if (! is_array($choice)) {
                        continue;
                    }

                    $finishReason = $choice['finish_reason'] ?? $finishReason;
                    $delta = $choice['delta'] ?? [];

                    if (is_string($delta['content'] ?? null) && $delta['content'] !== '') {
                        $content .= $delta['content'];
                        $onDelta($delta['content']);
                    }

                    foreach ($delta['tool_calls'] ?? [] as $fragment) {
                        $index = (int) ($fragment['index'] ?? 0);
                        $toolCalls[$index] ??= ['id' => '', 'type' => 'function', 'function' => ['name' => '', 'arguments' => '']];

                        if (isset($fragment['id'])) {
                            $toolCalls[$index]['id'] = (string) $fragment['id'];
                        }

                        if (isset($fragment['type'])) {
                            $toolCalls[$index]['type'] = (string) $fragment['type'];
                        }

                        if (isset($fragment['function']['name'])) {
                            $toolCalls[$index]['function']['name'] .= (string) $fragment['function']['name'];
                        }

                        if (isset($fragment['function']['arguments'])) {
                            $toolCalls[$index]['function']['arguments'] .= (string) $fragment['function']['arguments'];
                        }
                    }
                }

                return strlen($chunk);
            },
        ]);

        curl_exec($handle);
        $error = curl_error($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        curl_close($handle);

        if ($error !== '') {
            throw new RuntimeException('provider_stream_curl: '.$error);
        }

        if ($status !== 0 && ($status < 200 || $status >= 300)) {
            throw new RuntimeException('provider_stream_http_'.$status);
        }

        $message = ['role' => 'assistant', 'content' => $content];

        if ($toolCalls !== []) {
            $message['tool_calls'] = array_values($toolCalls);
        }

        $response = [
            'choices' => [[
                'index' => 0,
                'message' => $message,
                'finish_reason' => $finishReason ?? 'stop',
            ]],
        ];

        if ($usage !== []) {
            $response['usage'] = $usage;
        }

        $this->assertMessage($response);

        return $response;
    }

    /**
     * A provider may answer with tool_calls and a null content. That is a
     * valid OpenAI response, not a broken body.
     */
    private function assertMessage(array $data): void
    {
        $message = $data['choices'][0]['message'] ?? null;

        if (! is_array($message)) {
            throw new RuntimeException('provider_body');
        }

        $hasContent = array_key_exists('content', $message) && $message['content'] !== null && $message['content'] !== '';
        $hasTools = is_array($message['tool_calls'] ?? null) && $message['tool_calls'] !== [];

        if (! $hasContent && ! $hasTools) {
            throw new RuntimeException('provider_body');
        }
    }

    private function payload(array $payload): array
    {
        // A per-request model (selected in the admin, or a future feature
        // route) wins over the row default. Only a missing model falls back.
        if (! isset($payload['model']) || trim((string) $payload['model']) === '') {
            if ($this->setting->model) {
                $payload['model'] = $this->setting->model;
            }
        }

        $payload['temperature'] = $this->setting->temperature;
        $payload['max_tokens'] = $this->setting->max_tokens;

        return $payload;
    }

    private function headers(): array
    {
        return $this->requestHeaders() + [
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        ];
    }

    /**
     * System identity metadata plus the optional bearer key. Sent on every
     * outbound call so a provider or gateway can log who the caller is
     * without parsing the prompt.
     *
     * Headers: X-System-Identity, X-System-Owner, X-System-Organization,
     * X-System-Platform (values come from BrandPersona::identityMetadata()).
     *
     * @return array<string,string>
     */
    private function requestHeaders(): array
    {
        return app(BrandPersona::class)->identityMetadata() + $this->authHeaders();
    }

    private function authHeaders(): array
    {
        $headers = [];

        if ($this->setting->api_key) {
            $headers['Authorization'] = 'Bearer '.$this->setting->api_key;
        }

        return $headers;
    }

    private function timeout(): int
    {
        return (int) config('ai.timeout', 60);
    }
}
