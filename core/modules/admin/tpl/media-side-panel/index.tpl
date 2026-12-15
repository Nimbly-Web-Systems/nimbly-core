<div class="border border-dashed border-neutral-400 relative bg-neutral-50 h-[80px] text-neutral-600"
    @nb_upload_progress.document="upload_status = $event.detail.total ? $event.detail : null">

    <input class="cursor-pointer relative block opacity-0 w-full h-full z-50" type="file" id="nb-edit-upload"
        data-nb-upload="nb-insert-media" multiple />

    <template x-if="upload_status">
        <div class="absolute inset-0 z-[60] flex flex-col justify-center gap-2 bg-neutral-50 px-4" role="status">
            <p class="text-sm tabular-nums"
                x-text="'[#text Uploading#] ' + (upload_status.total > 1 ? upload_status.done + '/' + upload_status.total + ' · ' : '') + Math.round(upload_status.progress * 100) + '%'">
            </p>
            <progress class="progress progress-primary w-full" max="100"
                :value="Math.round(upload_status.progress * 100)"></progress>
        </div>
    </template>

    <div class="top-0 right-0 left-0 bottom-0 absolute">
        <div class="flex flex-col items-center justify-center h-full">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5"
                stroke="currentColor" class="w-4 h-4">
                <path stroke-linecap="round" stroke-linejoin="round"
                    d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5m-13.5-9L12 3m0 0l4.5 4.5M12 3v13.5" />
            </svg>
            <p>[#text Click or drop to upload files#]</p>
            <p class="text-xs text-neutral-500">[#text Max file size:#] [#fmt [#max-upload-size#] bytes#]</p>
        </div>
    </div>
</div>

<!-- small screens: file details slide over the grid instead of sitting above it -->
<div class="fixed inset-0 z-[1101] bg-neutral-900/40 sm:hidden" x-cloak x-show="file_info && info_open"
    @click="info_open = false"></div>
<div class="border border-neutral-200 rounded my-4 p-4 bg-neutral-100
        max-sm:fixed max-sm:inset-x-0 max-sm:bottom-0 max-sm:z-[1102] max-sm:my-0 max-sm:max-h-[85vh] max-sm:overflow-y-auto max-sm:rounded-t-2xl max-sm:shadow-2xl"
    :class="info_open ? '' : 'max-sm:hidden'" id="nb_file_info"
    @nb_upload_ready.document="handle_upload_ready" x-cloak x-show="file_info">
    <template x-if="file_info">
        <div>
            <div class="mb-2 flex justify-end sm:hidden">
                <button type="button" class="btn btn-sm btn-circle btn-ghost" @click="info_open = false"
                    aria-label="[#text Close#]">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5"
                        stroke="currentColor" class="h-5 w-5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
            <template x-if="file_type() === 'img'">
                <figure class="h-[230px] w-[230px] mx-auto flex items-center justify-center bg-neutral-50 shadow-md">
                    <img :src="`[#base_url#]/img/${file_info.uuid}/230x230f`" :width="file_info.width"
                        :height="file_info.height" loading="lazy"
                        :class="file_info.aspect_ratio < 1.0? 'max-h-full w-auto' : 'max-w-full h-auto'">
                </figure>
            </template>

            <template x-if="file_type() === 'svg'">
                <figure class="h-[230px] w-[230px] mx-auto flex items-center justify-center bg-neutral-50 shadow-md">
                    <img :src="`[#base_url#]/img/${file_info.uuid}`"
                        :class="file_info.aspect_ratio < 1.0? 'max-h-full w-auto' : 'max-w-full h-auto'">
                </figure>
            </template>

            <template x-if="file_type() === 'vid'">
                <video width="230" height="230" controls loading="lazy"
                    class="h-[230px] w-[230px] mx-auto flex items-center justify-center bg-neutral-50 shadow-md">
                    <source :src="`[#base-url#]/video/${file_info.uuid}`" :type="`video/${vid_type()}`">
                </video>
            </template>

            <template x-if="file_type() === 'audio'">
                <audio controls width="230" class="w-[130px] mx-auto">
                    <source :src="`[#base-url#]/download/${file_info.uuid}`" :type="`audio/${audio_type()}`">
                </audio>
            </template>

            <p class="text-xs font-bold mt-2 break-words" x-text="file_info.name"></p>
            <div
                class="text-xs flex items-center flex-wrap justify-between text-neutral-600 mt-0.5 mb-4 gap-x-1 gap-y-0.5">
                <span class="text-xs text-neutral-600" x-text="file_date(file_info._created)">---</span>
                <template x-if="file_info.width">
                    <span x-text="`${file_info.width}x${file_info.height}`">---</span>
                </template>
                <span x-text="file_info.size? file_info.size.fileSize(1) : ''">---</span>
                <template x-if="file_info.in_use===false">
                    <div
                        class="flex flex-row items-center font-bold text-yellow-900 bg-yellow-400 border border-yellow-700 rounded py-1 px-2">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor"
                            class="w-4 h-4 mr-1">
                            <title>[#text File not in use#]</title>
                            <path fill-rule="evenodd"
                                d="M9.401 3.003c1.155-2 4.043-2 5.197 0l7.355 12.748c1.154 2-.29 4.5-2.599 4.5H4.645c-2.309 0-3.752-2.5-2.598-4.5L9.4 3.003ZM12 8.25a.75.75 0 0 1 .75.75v3.75a.75.75 0 0 1-1.5 0V9a.75.75 0 0 1 .75-.75Zm0 8.25a.75.75 0 1 0 0-1.5.75.75 0 0 0 0 1.5Z"
                                clip-rule="evenodd" />
                        </svg>
                        [#text File not in use#]
                    </div>
                </template>
            </div>
            <a :href="`[#base-url#]/download/${file_info.uuid}`" :download="file_info.name" class="inline-block cursor-pointer rounded border border-neutral-400
          hover:border-cnormal px-1 pb-0.5 pt-1
          text-xs font-medium uppercase text-neutral-700 transition duration-150 ease-in-out
           hover:bg-neutral-50 focus:bg-neutral-100 focus:outline-none focus:ring-0 active:bg-clight">[#text Download#]</a>

            <button @click="confirm('[#text Delete permanently? Are you sure?#]') && delete_file(file_info.uuid)" class="inline-block cursor-pointer rounded border border-neutral-400
           hover:border-cnormal px-1 pb-0.5 pt-1
           text-xs font-medium uppercase text-neutral-700 transition duration-150 ease-in-out
            hover:bg-neutral-50 focus:bg-neutral-100 focus:outline-none focus:ring-0 active:bg-clight">
                [#text Delete#]
            </button>

            <!-- caption language tabs -->
            <div class="mt-6 flex items-center justify-between gap-2">
                <ul class="flex flex-row">
                    <template x-for="l in nb.languages" :key="l">
                        <li><button type="button"
                            class="uppercase text-xs px-4 py-2 border-b-2 hover:font-bold hover:text-black"
                            :class="caption_lang === l ? 'border-b-primary' : 'border-b-transparent'"
                            @click="switch_caption_lang(l)" x-text="l"></button></li>
                    </template>
                </ul>
                <button type="button" x-show="nb.ai_translate_available && nb.languages.length > 1"
                    class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-md border border-neutral-300 bg-white text-neutral-600 hover:bg-neutral-100 hover:text-neutral-900 focus:outline-none focus:ring-2 focus:ring-neutral-300 disabled:pointer-events-none disabled:opacity-40"
                    :disabled="ai_busy_caption || !has_empty_caption_fields(caption_lang)"
                    @click="ai_translate_caption(caption_lang)" title="[#text Translate with AI#]">
                    <span class="inline-flex" :class="{ 'animate-spin': ai_busy_caption === caption_lang }">[#include file=[#base-path#]core/modules/forms/lib/field-actions/icon-sparkles.tpl#]</span>
                </button>
            </div>

            <!-- title input -->
            <div class="form-control mb-4">
                <label for="nb_media_title" class="label py-1">
                    <span class="label-text text-xs">[#text Title#]</span>
                    <span class="label-text-alt text-xs text-neutral-500" aria-live="polite">
                        <span x-show="caption_state === 'saving'" x-cloak class="inline-flex items-center gap-1"><span class="loading loading-spinner loading-xs"></span>[#text Saving#]</span>
                        <span x-show="caption_state === 'saved'" x-cloak class="text-success">[#text Saved#] ✓</span>
                        <span x-show="caption_state === 'error'" x-cloak class="text-error">[#text Not saved#]</span>
                    </span>
                </label>
                <input type="text" x-model="file_info.title[caption_lang]" @input.debounce.800ms="autosave_caption()" @blur="autosave_caption()" class="input input-bordered input-sm w-full bg-neutral-50" id="nb_media_title"
                    placeholder="[#text Title#]" />
            </div>

            <!-- description input -->
            <div class="form-control">
                <label for="nb_media_description" class="label py-1">
                    <span class="label-text text-xs">[#text Description#]</span>
                </label>
                <textarea x-model="file_info.description[caption_lang]" @input.debounce.800ms="autosave_caption()" @blur="autosave_caption()" class="textarea textarea-bordered w-full bg-neutral-50 text-xs" id="nb_media_description" rows="3" placeholder="[#text Description#]"></textarea>
            </div>

            <div class="mb-4"></div>

            <!-- document template picker -->
            <template x-if="file_type() === 'doc' && typeof hide_save_button !== 'undefined'">
                <div class="text-xs my-8 text-neutral-700">

                    <fieldset class="border border-neutral-200 px-4 py-2">
                        <legend class="text-xs text-neutral-600">[#text Select link type#]</legend>

                        <div class="flex flex-row items-center">
                            <input type="radio" id="link" name="link_type" value="link" checked
                                x-model="embed_info.doc.insert_mode" />
                            <label for="link" class="text-neutral-600 ml-2 pt-[1px]">[#text Link#]</label>
                        </div>

                        <div class="mt-2 flex flex-row items-center">
                            <input type="radio" id="download" name="link_type" value="download"
                                x-model="embed_info.doc.insert_mode" />
                            <label for="download" class="text-neutral-600 ml-2 pt-[1px]">[#text Download#]</label>
                        </div>

                    </fieldset>

                </div>
            </template>
        </div>
    </template>
</div>
