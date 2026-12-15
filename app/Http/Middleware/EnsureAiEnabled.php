<?php

namespace App\Http\Middleware;

use App\Models\AiSetting;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAiEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        if (AiSetting::bool('ai_kill_switch', false)) {
            abort(404);
        }

        if (! config('ai.enabled') && app()->environment('production')) {
            abort(404);
        }

        return $next($request);
    }
}
