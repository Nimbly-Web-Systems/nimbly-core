[#system-messages#]
<div id="nb-system-messages" class="toast toast-top toast-center z-[1102] w-full max-w-sm" aria-live="polite"></div>
<div id="nb-system-message-text" hidden>[#get system_message#]</div>
<template id="nb-notice-tpl">
    <div class="nb-notice alert relative block cursor-pointer overflow-hidden py-4 pl-5 pr-11 text-base shadow-lg" role="alert">
        <p class="nb-notice-text"></p>
        <button type="button" class="nb-notice-close btn btn-circle btn-ghost btn-sm absolute right-2 top-2" aria-label="Close">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" class="size-5">
                <path fill-rule="evenodd"
                    d="M5.47 5.47a.75.75 0 011.06 0L12 10.94l5.47-5.47a.75.75 0 111.06 1.06L13.06 12l5.47 5.47a.75.75 0 11-1.06 1.06L12 13.06l-5.47 5.47a.75.75 0 01-1.06-1.06L10.94 12 5.47 6.53a.75.75 0 010-1.06z"
                    clip-rule="evenodd" />
            </svg>
        </button>
        <span class="nb-notice-bar absolute bottom-0 left-0 h-1 w-full bg-current opacity-30"></span>
    </div>
</template>
