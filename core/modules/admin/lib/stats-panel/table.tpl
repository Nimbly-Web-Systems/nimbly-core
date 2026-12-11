<div class="card bg-neutral-50 shadow">
    <div class="card-body p-3 sm:p-6">
        <h2 class="card-title text-base font-medium">[#_sp.title#]</h2>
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
</div>
