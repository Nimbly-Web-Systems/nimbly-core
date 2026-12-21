import Alpine from 'alpinejs';
import nb_embed from './nb_embed.jsx';
import nb_api from './nb_api.jsx';
import nb_edit from './nb_edit.jsx';
import nb_bubble_editor from './nb_bubble_editor.jsx';
import nb_field_bar from './nb_field_bar.jsx';
import nb_upload from './nb_upload.jsx';
import nb_forms from './nb_forms.jsx';
import nb_media_library from './nb_media_library.jsx';
import nb_breakpoints from './nb_breakpoints.jsx';

window.Alpine = Alpine;
Alpine.store('form_language', { current: null });
window.nb.embed = nb_embed;
window.nb.api = nb_api;
window.nb.edit = nb_edit;
window.nb.bubble_editor = nb_bubble_editor;
window.nb.field_bar = nb_field_bar;
window.nb.upload = nb_upload;
window.nb.forms = nb_forms;
window.nb.media_library = nb_media_library;
window.nb.media_modal = window.nb.media_modal || {};

window.nb.edit.init();
window.nb.embed.init();
window.nb.upload.init();

const nb_notice_types = { success: 'alert-success', error: 'alert-error', warning: 'alert-warning', info: 'alert-info' };

// Shows a notice that closes itself after opts.seconds (default nb.notify.seconds).
// Clicking the notice keeps it open; the close button removes it at any time.
window.nb.notify = function (msg, opts = {}) {
    const box = document.getElementById('nb-system-messages');
    const tpl = document.getElementById('nb-notice-tpl');
    if (!box || !tpl) {
        return null;
    }
    const notice = tpl.content.firstElementChild.cloneNode(true);
    notice.querySelector('.nb-notice-text').innerHTML = msg;
    if (nb_notice_types[opts.type]) {
        notice.classList.add(nb_notice_types[opts.type]);
    }
    notice.style.setProperty('--nb-notice-seconds', (opts.seconds ?? nb.notify.seconds) + 's');
    notice.addEventListener('click', () => notice.classList.add('is-pinned'));
    notice.querySelector('.nb-notice-close').addEventListener('click', (e) => {
        e.stopPropagation();
        notice.remove();
    });
    notice.querySelector('.nb-notice-bar').addEventListener('animationend', () => notice.remove());
    box.append(notice);
    return notice;
}
window.nb.notify.seconds = 4;

window.nb.system_message = function (msg) {
    return nb.api.post(nb.base_url + '/api/v1/session', { "system_message": msg });
}

window.nb.hide_notification = function () {
    document.querySelectorAll('#nb-system-messages .nb-notice').forEach(notice => notice.remove());
}

const nb_server_message = document.getElementById('nb-system-message-text');
if (nb_server_message && nb_server_message.innerHTML.trim() !== '') {
    nb.notify(nb_server_message.innerHTML.trim());
}

window.nb.modal = {
    open(id) {
        const el = typeof id === 'string' ? document.getElementById(id) : id;
        if (!el) {
            return;
        }
        el.classList.remove('hidden');
        el.removeAttribute('aria-hidden');
        el.setAttribute('aria-modal', 'true');
        el.dispatchEvent(new CustomEvent('nb:modal:show', { bubbles: true }));
    },
    close(id) {
        const el = typeof id === 'string' ? document.getElementById(id) : id;
        if (!el) {
            return;
        }
        // aria-hidden on a subtree that still contains focus is invalid
        // (and modern browsers warn/intervene on it) whenever whatever
        // triggered the close — a click on a button inside the modal, most
        // commonly — left that element focused.
        if (document.activeElement && el.contains(document.activeElement)) {
            document.activeElement.blur();
        }
        el.classList.add('hidden');
        el.setAttribute('aria-hidden', 'true');
        el.removeAttribute('aria-modal');
        el.dispatchEvent(new CustomEvent('nb:modal:hide', { bubbles: true }));
    }
};

window.nb.populate_template = function (tpl_id, data) {
    const tpl_el = document.getElementById(tpl_id);
    if (!tpl_el) {
        console.warn('template not found:', tpl_id);
        return '';
    }
    var result = tpl_el.innerHTML;
    for (const v in data) {
        const re = new RegExp('\\{\\{' + v + '\\}\\}', 'g')
        result = result.replace(re, data[v]);
    }
    return result;
}

// console.log((186457865).fileSize()) ==> 177.8 Mb
Object.defineProperty(Number.prototype, 'fileSize', {
    value: function (a, b, c, d) {
        return (a = a ? [1e3, 'k', 'B'] : [1024, 'K', 'iB'], b = Math, c = b.log,
            d = c(this) / c(a[0]) | 0, this / b.pow(a[0], d)).toFixed(1)
            + ' ' + (d ? (a[1] + 'MGTPEZY')[--d] + a[2] : 'Bytes');
    }, writable: false, enumerable: false
});

window.nb.tw_breakpoints = {
    sm: 640,
    md: 768,
    lg: 1024,
    xl: 1280,
    xxl: 1536
};

nb_breakpoints.init();
