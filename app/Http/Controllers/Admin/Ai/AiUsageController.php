<?php

namespace App\Http\Controllers\Admin\Ai;

use App\Http\Controllers\Controller;
use App\Services\Ai\AiUsageService;
use Illuminate\View\View;

class AiUsageController extends Controller
{
    public function __construct(private AiUsageService $usage)
    {
        $this->middleware('permission:ai-usage-list', ['only' => ['index']]);
    }

    public function index(): View
    {
        return view('backEnd.ai.usage', [
            'summary' => $this->usage->summary(14),
        ]);
    }
}
