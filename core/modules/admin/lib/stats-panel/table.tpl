<div class="rounded-lg bg-neutral-50 p-3 shadow sm:p-6">
    <h2 class="mb-3 text-base font-medium text-neutral-900">[#_sp.title#]</h2>
    <p class="text-sm text-neutral-500" x-show="!tables.[#get _sp.table#]?.length">[#text No data for this range.#]</p>
    <table class="table table-sm" x-show="tables.[#get _sp.table#]?.length">
        <tbody>
            <template x-for="row in tables.[#get _sp.table#]" :key="row.name">
                <tr>
                    <td class="max-w-0 truncate px-0" :title="row.name" x-text="row.name"></td>
                    <td class="w-16 px-0 text-right tabular-nums" x-text="format(row.count)"></td>
                </tr>
            </template>
        </tbody>
    </table>
</div>
