{{--
    One ui-demo grid row.

    The endpoint renders this partial and splits it into cells, so it must
    carry exactly one <td> per column declared in ui-demo.blade.php.

    The label lives on an inner .ui-cell span, not on the <td>: the datatable
    endpoint returns cell CONTENT only (the <td> wrapper is stripped), so a
    data-label on the cell itself would be lost before it reaches the browser
    and the mobile stacked view would print empty labels.
--}}
<tr>
    <td><span class="ui-cell" data-label="SL">{{ $index }}</span></td>
    <td><span class="ui-cell fw-medium" data-label="Name">{{ $record['name'] }}</span></td>
    <td><span class="ui-cell" data-label="Amount">৳{{ number_format($record['amount']) }}</span></td>
    <td>
        <span class="ui-cell" data-label="Status">
            <label class="switch" title="Toggle status">
                <input type="checkbox" class="switch-input" @checked($record['active'])>
                <span class="switch-toggle-slider">
                    <span class="switch-on"></span>
                    <span class="switch-off"></span>
                </span>
            </label>
        </span>
    </td>
    <td class="text-end">
        <span class="ui-cell" data-label="Action">
            <span class="ui-row-actions d-inline-flex justify-content-end align-items-center gap-1">
                <x-admin.button variant="text-secondary" size="sm" shape="icon" href="#" title="Edit" aria-label="Edit">
                    <i class="ri ri-edit-line"></i>
                </x-admin.button>
                <x-admin.button variant="text-danger" size="sm" shape="icon" type="button" title="Delete" aria-label="Delete" data-ui-action="confirm">
                    <i class="ri ri-delete-bin-line"></i>
                </x-admin.button>
            </span>
        </span>
    </td>
</tr>
