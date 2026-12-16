<div class="absolute left-full top-0 [#if _f.has_actions=(not-empty) echo="ml-14" echo_else="ml-2"#] flex items-center"
    x-show="[#_f.model#] && [#_f.model#] !== '(empty)'" x-cloak>
    <a class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-md border border-neutral-300 bg-white text-neutral-500 hover:bg-neutral-100 hover:text-neutral-900 focus:outline-none focus:ring-2 focus:ring-neutral-300"
        :href="'[#base-url#]/nb-admin/[#_f.resource#]/' + encodeURIComponent([#_f.model#]) + '?view=1'" title="[#text Open#]" aria-label="[#text Open#]">
        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 6H18v4.5M18 6l-7.5 7.5" />
            <path stroke-linecap="round" stroke-linejoin="round" d="M18 13.5V18a2.25 2.25 0 0 1-2.25 2.25H6A2.25 2.25 0 0 1 3.75 18V8.25A2.25 2.25 0 0 1 6 6h4.5" />
        </svg>
    </a>
</div>
