<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Templates 1-6 were seeded before the design registry and their view_name
     * has no Blade file, so any landing page or campaign still pointing at one
     * of them could only render a 404. Move those references to the configured
     * fallback design; the renderer also resolves at request time, but the data
     * should stop carrying a reference that cannot work.
     */
    public function up(): void
    {
        $fallbackView = (string) config('landing_templates.fallback', 't1');

        if ($fallbackView === '' || ! view()->exists('templates.'.$fallbackView)) {
            return;
        }

        $fallbackId = DB::table('templates')->where('view_name', $fallbackView)->value('id');

        if (! $fallbackId) {
            return;
        }

        $brokenIds = DB::table('templates')
            ->get(['id', 'view_name'])
            ->reject(fn ($template) => view()->exists('templates.'.$template->view_name))
            ->pluck('id')
            ->all();

        if ($brokenIds === []) {
            return;
        }

        DB::table('landing_pages')
            ->whereIn('template_id', $brokenIds)
            ->update(['template_id' => $fallbackId]);

        if (Schema::hasColumn('campaigns', 'template_id')) {
            DB::table('campaigns')
                ->whereIn('template_id', $brokenIds)
                ->update(['template_id' => $fallbackId]);
        }
    }

    public function down(): void
    {
        // The previous references pointed at templates without a view file,
        // so restoring them would bring the 404 back. There is nothing safe to
        // undo here; the fallback template is a real, editable design.
    }
};
