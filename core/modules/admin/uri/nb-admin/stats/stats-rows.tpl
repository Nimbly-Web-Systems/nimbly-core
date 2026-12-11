<p class="text-sm text-neutral-500" x-show="!tables[table]?.length">[#text No data for this range.#]</p>
<table class="table table-sm" x-show="tables[table]?.length">
    <tbody>
        <template x-for="row in tables[table]" :key="row.name">
            <tr>
                <td class="max-w-0 truncate px-0" :title="row.name" x-text="row.name"></td>
                <td class="w-16 px-0 text-right tabular-nums" x-text="format(row.count)"></td>
            </tr>
        </template>
    </tbody>
</table>
