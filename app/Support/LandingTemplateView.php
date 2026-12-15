<?php

namespace App\Support;

use App\Models\Template;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Resolves a landing template row to a Blade view that really exists.
 *
 * Templates 1-6 were seeded before the design registry and have no view file.
 * A published landing page or campaign that still points at one of them must
 * keep rendering, so the resolver returns the configured fallback design and
 * logs the data gap for the admin instead of aborting with a 404.
 */
final class LandingTemplateView
{
    /**
     * @return array{view: string, template: Template|null}
     */
    public static function resolve(?Template $template): array
    {
        $primary = $template && filled($template->view_name)
            ? 'templates.'.$template->view_name
            : null;

        if ($primary && view()->exists($primary)) {
            return ['view' => $primary, 'template' => $template];
        }

        foreach (self::fallbackViewNames() as $viewName) {
            $view = 'templates.'.$viewName;

            if (! view()->exists($view)) {
                continue;
            }

            if ($template) {
                Log::warning('Landing template view missing; using the fallback design.', [
                    'template_id' => $template->id,
                    'view_name' => $template->view_name,
                    'fallback' => $viewName,
                ]);
            }

            return [
                'view' => $view,
                'template' => Template::query()->where('view_name', $viewName)->first(),
            ];
        }

        throw new RuntimeException('No landing template view is available for rendering.');
    }

    /**
     * Fallback order: the configured design, then the registry order, then a
     * generic `default` view if one is added later.
     *
     * @return list<string>
     */
    public static function fallbackViewNames(): array
    {
        $names = [];

        $configured = (string) config('landing_templates.fallback', '');
        if ($configured !== '') {
            $names[] = $configured;
        }

        foreach (array_keys((array) config('landing_templates.templates', [])) as $viewName) {
            $names[] = (string) $viewName;
        }

        $names[] = 'default';

        return array_values(array_unique($names));
    }
}
