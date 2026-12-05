<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\InteractsWithDataTable;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class UiDemoController extends Controller
{
    use InteractsWithDataTable;

    public function index(Request $request)
    {
        return view('backEnd.demo.ui-demo');
    }

    /**
     * DataTables feed for the ui-demo grid.
     *
     * The kit page must exercise the same contract every admin list screen
     * uses, so this endpoint returns the standard
     * draw/recordsTotal/recordsFiltered/data envelope from in-memory demo rows.
     * It never touches the database and never mutates anything.
     */
    public function datatable(Request $request)
    {
        [$start, $length] = $this->dtPaging($request);
        $search = $this->dtSearch($request);

        $records = collect(range(1, 25))->map(fn (int $i): array => [
            'id' => $i,
            'name' => 'Sample record '.$i,
            'amount' => 100 + ($i * 5),
            'active' => $i % 3 !== 0,
        ]);

        $total = $records->count();

        if ($search !== '') {
            $needle = mb_strtolower($search);
            $records = $records
                ->filter(fn (array $record): bool => str_contains(mb_strtolower($record['name']), $needle))
                ->values();
        }

        $filtered = $records->count();

        [$column, $dir] = $this->dtOrdering($request, [1 => 'name', 2 => 'amount', 3 => 'active'], 'name');
        $records = $dir === 'asc' ? $records->sortBy($column) : $records->sortByDesc($column);

        $rows = [];
        foreach ($records->slice($start, $length)->values() as $i => $record) {
            $html = trim(view('backEnd.demo._ui-demo-row', [
                'record' => $record,
                'index' => $start + $i + 1,
            ])->render());
            $rows[] = $this->dtCells($html, 5, 'demo/_ui-demo-row.blade.php');
        }

        return $this->dtResponse((int) $request->input('draw', 1), $total, $filtered, $rows);
    }
}
