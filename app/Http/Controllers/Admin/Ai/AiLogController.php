<?php

namespace App\Http\Controllers\Admin\Ai;

use App\Http\Controllers\Controller;
use App\Models\AiRequest;
use App\Services\Ai\AiLogRedactor;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AiLogController extends Controller
{
    public function __construct(private AiLogRedactor $redactor)
    {
        $this->middleware('permission:ai-log-list', ['only' => ['index']]);
    }

    public function index(Request $request): View
    {
        $query = AiRequest::query()->latest('id');

        if ($request->filled('status')) {
            $query->where('status', (string) $request->query('status'));
        }

        if ($request->filled('feature')) {
            $query->where('feature_key', (string) $request->query('feature'));
        }

        if ($request->filled('q')) {
            $query->where('request_uid', 'like', '%'.$request->query('q').'%');
        }

        $logs = $query->paginate(25)->through(fn (AiRequest $row) => [
            'id' => $row->id,
            'request_uid' => $row->request_uid,
            'feature_key' => $row->feature_key,
            'status' => $row->status,
            'provider' => $row->provider,
            'model' => $row->model,
            'prompt_tokens' => $row->prompt_tokens,
            'completion_tokens' => $row->completion_tokens,
            'cost_usd' => $row->cost_usd,
            'latency_ms' => $row->latency_ms,
            'error_code' => $row->error_code,
            'payload' => $this->redactor->payload($row->payload_json),
            'created_at' => $row->created_at,
        ]);

        return view('backEnd.ai.logs', compact('logs'));
    }
}
