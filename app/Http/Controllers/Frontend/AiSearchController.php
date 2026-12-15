<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Http\Requests\AiQueryRequest;
use App\Http\Requests\AiVoiceRequest;
use App\Http\Requests\VisionUploadRequest;
use App\Jobs\RunAiQuery;
use App\Jobs\RunVisualQuery;
use App\Models\AiRequest;
use App\Services\Ai\AiFeatureGate;
use App\Services\Ai\AiQueryService;
use App\Services\Ai\PinService;
use App\Services\Ai\VisionService;
use App\Services\Ai\VisualSearchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AiSearchController extends Controller
{
    public function __construct(
        private AiQueryService $service,
        private PinService $pins,
        private AiFeatureGate $gate,
        private VisualSearchService $visual,
        private VisionService $vision,
    ) {
    }

    public function text(AiQueryRequest $request): JsonResponse
    {
        if (! $this->gate->enabled('ai_nl_search')) {
            abort(404);
        }

        return $this->submit(
            $request,
            'M13_NL_PRODUCT_SEARCH',
            (string) $request->validated('query'),
            $request->validated('idempotency_key'),
        );
    }

    public function voice(AiVoiceRequest $request): JsonResponse
    {
        if (! $this->gate->enabled('ai_voice_search')) {
            abort(404);
        }

        return $this->submit(
            $request,
            'M14_VOICE_PRODUCT_SEARCH',
            (string) $request->validated('transcript'),
            $request->validated('idempotency_key'),
        );
    }

    public function vision(VisionUploadRequest $request): JsonResponse
    {
        if (! $this->gate->enabled('ai_visual_search')) {
            abort(404);
        }

        if (! config('ai.enabled') && app()->environment('production')) {
            abort(404);
        }

        $this->throttle($request);
        $consent = (array) $request->validated('consent');

        if (filter_var($consent['visual'] ?? false, FILTER_VALIDATE_BOOL) !== true) {
            return response()->json(['message' => 'Visual consent is required.'], 422);
        }

        $limit = (int) config('ai.vision.daily_limit', 50);
        $dailyKey = 'ai.visual.daily.'.now()->toDateString();

        if ($limit > 0 && (int) Cache::get($dailyKey, 0) >= $limit) {
            return response()->json(['message' => 'Daily visual search limit reached.'], 429);
        }

        $file = $request->file('image');

        if ($file === null) {
            return response()->json(['message' => 'Image is required.'], 422);
        }

        try {
            $prepared = $this->vision->prepare($file);
        } catch (\Throwable) {
            return response()->json(['message' => 'The image could not be read.'], 422);
        }

        try {
            $row = $this->visual->create($request, $prepared, $request->session()->getId());
        } catch (\Throwable) {
            $this->vision->delete($prepared['absolute']);

            return response()->json(['message' => 'Visual search could not be started.'], 422);
        }

        if (! $row->wasRecentlyCreated) {
            $this->vision->delete($prepared['absolute']);
        }

        if ($row->wasRecentlyCreated) {
            Cache::increment($dailyKey);

            try {
                RunVisualQuery::dispatch($row->request_uid);
            } catch (\Throwable) {
                $this->vision->delete($prepared['absolute']);
                $row->status = 'failed';
                $row->error_code = 'dispatch_failed';
                $row->save();

                return response()->json(['message' => 'Visual search could not be started.'], 503);
            }
        }

        $row->refresh();

        return response()->json([
            'request_uid' => $row->request_uid,
            'status' => $row->status,
            'stream_url' => '/ai/stream/'.$row->request_uid,
            'result_url' => '/ai/result/'.$row->request_uid,
        ]);
    }

    public function query(AiQueryRequest $request): JsonResponse
    {
        if (! config('ai.enabled') && app()->environment('production')) {
            return response()->json(['message' => 'AI is disabled.'], 503);
        }

        $this->throttle($request);

        $pin = $this->pins->mint($request);

        try {
            $row = $this->service->create(
                (string) $request->validated('module'),
                (string) $request->validated('query'),
                (array) $request->validated('consent', []),
                $request->session()->getId(),
                $pin,
                $request->validated('idempotency_key'),
            );
        } catch (\InvalidArgumentException|\RuntimeException $error) {
            return response()->json(['message' => $error->getMessage()], 422);
        }

        if ($row->wasRecentlyCreated) {
            RunAiQuery::dispatch($row->request_uid);
        }

        return response()->json([
            'request_uid' => $row->request_uid,
            'status' => $row->status,
            'stream_url' => '/ai/stream/'.$row->request_uid,
            'result_url' => '/ai/result/'.$row->request_uid,
        ]);
    }

    public function stream(Request $request, string $uid): StreamedResponse
    {
        $row = $this->owned($request, $uid);

        return response()->stream(function () use ($row): void {
            $started = time();
            $sent = 0;

            echo "event: start\n";
            echo 'data: '.json_encode(['request_uid' => $row->request_uid, 'status' => $row->status])."\n\n";
            @ob_flush();
            flush();

            while (time() - $started < 60) {
                $row->refresh();
                $tokens = Cache::get('ai.stream.'.$row->request_uid, []);

                if (! is_array($tokens)) {
                    $tokens = [];
                }

                while ($sent < count($tokens)) {
                    echo "event: token\n";
                    echo 'data: '.json_encode(['delta' => $tokens[$sent]])."\n\n";
                    $sent++;
                }

                if (in_array($row->status, ['done', 'failed', 'cancelled'], true)) {
                    echo "event: done\n";
                    echo 'data: '.json_encode($this->service->result($row))."\n\n";
                    break;
                }

                @ob_flush();
                flush();
                usleep(150000);
            }

            @ob_flush();
            flush();
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache',
            'X-Accel-Buffering' => 'no',
            'Connection' => 'keep-alive',
        ]);
    }

    public function result(Request $request, string $uid): JsonResponse
    {
        $row = $this->owned($request, $uid);
        $template = $request->query('template') === 'fm' ? 'fm' : 'classic';
        $payload = $row->feature_key === 'ai_visual_search'
            ? $this->visual->result($row)
            : $this->service->result($row);
        $payload['template'] = $template;
        $payload['cards_html'] = $this->cardsHtml($payload, $template);
        $payload['empty_html'] = $payload['cards_html'] === '' ? view('frontend.shared.ai.empty')->render() : '';

        return response()->json($payload);
    }

    private function submit(Request $request, string $module, string $query, ?string $idempotencyKey): JsonResponse
    {
        if (! config('ai.enabled') && app()->environment('production')) {
            abort(404);
        }

        $this->throttle($request);

        $pin = $this->pins->mint($request);

        try {
            $row = $this->service->create(
                $module,
                $query,
                (array) $request->validated('consent', []),
                $request->session()->getId(),
                $pin,
                $idempotencyKey,
            );
        } catch (\InvalidArgumentException $error) {
            return response()->json(['message' => $error->getMessage()], 422);
        } catch (\RuntimeException $error) {
            $status = $error->getMessage() === 'budget_exhausted' ? 429 : 422;

            return response()->json(['message' => $error->getMessage()], $status);
        }

        if ($row->wasRecentlyCreated) {
            RunAiQuery::dispatch($row->request_uid);
        }

        return response()->json([
            'request_uid' => $row->request_uid,
            'status' => $row->status,
            'stream_url' => '/ai/stream/'.$row->request_uid,
            'result_url' => '/ai/result/'.$row->request_uid,
        ]);
    }

    private function cardsHtml(array $payload, string $template): string
    {
        $products = is_array($payload['products'] ?? null) ? $payload['products'] : [];

        if ($products === []) {
            return '';
        }

        $module = (string) ($payload['module'] ?? '');
        $visual = $module === 'M15_VISUAL_PRODUCT_SEARCH';

        if ($template === 'fm') {
            $view = $visual ? 'frontend.fm.components.ai.visual-results' : 'frontend.fm.components.ai.search-results';
        } else {
            $view = $visual ? 'frontend.components.ai.visual-results' : 'frontend.components.ai.search-results';
        }

        return view($view, ['products' => $products, 'payload' => $payload])->render();
    }

    private function owned(Request $request, string $uid): AiRequest
    {
        $row = AiRequest::where('request_uid', $uid)->firstOrFail();
        $sessionHash = (string) ($row->payload_json['session_hash'] ?? '');

        if (! hash_equals($sessionHash, sha1($request->session()->getId()))) {
            abort(404);
        }

        return $row;
    }

    private function throttle(Request $request): void
    {
        $ip = 'ai.ip.'.sha1((string) $request->ip());
        $pin = 'ai.pin.rate.'.sha1($request->session()->getId());

        foreach ([$ip => (int) config('ai.rate_limit.ip', 20), $pin => (int) config('ai.rate_limit.pin', 10)] as $key => $limit) {
            if (RateLimiter::tooManyAttempts($key, $limit)) {
                abort(429, 'Too many AI requests.');
            }

            RateLimiter::hit($key, (int) config('ai.rate_limit.window', 60));
        }
    }
}
