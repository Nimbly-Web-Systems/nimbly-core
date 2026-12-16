<div class="[#_f.wrapper_class#] max-w-md">
    [#if _f.multi=(not-empty) tpl=multi#]
    [#if _f.multi=(empty) tpl=single#]
    [#field-actions#]
    [#if _f.resource=(not-empty) tpl=resource-link-check#]
    <label class="pointer-events-none absolute left-3 -top-2.5 px-1
            font-bold text-sm leading-tight [#get _f.bg default=bg-neutral-50#]
            text-neutral-800">
        [#_f.title#][#if _f.required=(not-empty) echo=" *"#]
    </label>
</div>
