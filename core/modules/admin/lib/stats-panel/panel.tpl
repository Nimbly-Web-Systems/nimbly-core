<script>
    var _stats_panel_data = [#_sp.json#];
</script>
<div x-data="stats_panel(_stats_panel_data)">
    <div class="mb-4 flex flex-wrap items-end gap-2">
        <div class="flex flex-wrap gap-1">
            <button type="button" class="btn btn-sm" @click="preset('today')">[#text Today#]</button>
            <button type="button" class="btn btn-sm" @click="preset('yesterday')">[#text Yesterday#]</button>
            <button type="button" class="btn btn-sm" @click="preset('week')">[#text 7 days#]</button>
            <button type="button" class="btn btn-sm" @click="preset('month')">[#text 30 days#]</button>
            <button type="button" class="btn btn-sm" @click="preset('this_month')">[#text This month#]</button>
            <button type="button" class="btn btn-sm" @click="preset('year')">[#text This year#]</button>
        </div>
        <form class="flex items-center gap-2" @submit.prevent="go($refs.from.value, $refs.to.value)">
            <input type="date" class="input input-sm input-bordered" x-ref="from" :value="from" aria-label="[#text From#]">
            <span class="text-sm text-neutral-500">–</span>
            <input type="date" class="input input-sm input-bordered" x-ref="to" :value="to" aria-label="[#text To#]">
            <button type="submit" class="btn btn-sm btn-primary">[#text Show#]</button>
        </form>
    </div>

    <section class="card mb-4 bg-neutral-50 shadow">
        <div class="card-body p-3 sm:p-6">
            <div class="stats stats-horizontal self-start bg-transparent">
                <div class="stat px-0 pr-8">
                    <div class="stat-title">[#text Visits#]<span x-show="source" x-text="' · ' + source"></span></div>
                    <div class="stat-value text-2xl" x-text="format(totals.visitors)"></div>
                </div>
                <div class="stat pl-8" x-show="!source">
                    <div class="stat-title">[#text Pageviews#]</div>
                    <div class="stat-value text-2xl" x-text="format(totals.pageviews)"></div>
                </div>
            </div>
            <p class="mt-2 h-5 truncate text-sm text-neutral-700" x-text="hovered"></p>
            <div class="mt-1 flex h-40 items-end gap-px border-b border-neutral-200 sm:gap-0.5" role="img" aria-label="[#text Visits over time#]" @mouseleave="hovered = ''">
                <template x-for="bar in bars" :key="bar.key">
                    <button type="button" class="group flex h-full min-w-0 flex-1 items-end" :class="unit === 'hour' ? 'cursor-default' : 'cursor-pointer'"
                        :title="bar.label" :aria-label="bar.label" @mouseenter="hovered = bar.label" @focus="hovered = bar.label" @click="zoom(bar.key)">
                        <span class="block w-full rounded-t-sm bg-primary group-hover:opacity-70" :style="'height: ' + bar.height + '%'"></span>
                    </button>
                </template>
            </div>
            <div class="mt-1 flex justify-between text-xs text-neutral-500">
                <span x-text="axis(0)"></span>
                <span x-text="axis(Math.floor(bars.length / 2))"></span>
                <span x-text="axis(bars.length - 1)"></span>
            </div>
        </div>
    </section>

    <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
        <div class="card bg-neutral-50 shadow lg:row-span-2">
            <div class="card-body p-3 sm:p-6">
                <div class="flex items-center justify-between gap-2">
                    <h2 class="card-title text-base font-medium">[#text Sources#]</h2>
                    <button type="button" class="btn btn-ghost btn-xs" x-show="source" @click="pick_source(source)">[#text All sources#]</button>
                </div>
                <p class="text-sm text-neutral-500" x-show="!sources.length">[#text No data for this range.#]</p>
                <table class="table table-sm" x-show="sources.length">
                    <tbody>
                        <template x-for="row in sources" :key="row.name">
                            <tr class="cursor-pointer hover:bg-neutral-100" :class="source === row.name ? 'bg-neutral-100 font-semibold' : ''" @click="pick_source(row.name)">
                                <td class="max-w-0 px-0">
                                    <div class="truncate" :title="row.name" x-text="row.name"></div>
                                    <div class="mt-1 h-1 rounded-full bg-primary" :style="'width: ' + Math.max(1, row.share) + '%'"></div>
                                </td>
                                <td class="w-16 px-0 text-right tabular-nums" x-text="format(row.count)"></td>
                                <td class="w-12 px-0 text-right tabular-nums text-neutral-500" x-text="row.share + '%'"></td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
        </div>
        [#_sp.tables#]
    </div>
    <script>
        [#include file=[#base-path#]core/modules/admin/lib/stats-panel/stats-panel.js#]
    </script>
</div>
