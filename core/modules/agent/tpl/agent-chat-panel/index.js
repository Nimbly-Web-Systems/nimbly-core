function agent_chat_widget(nimblybar_side) {
    const url = nb.base_url + "/api/v1/agent-chat";
    const remembered = (() => {
        try { return JSON.parse(sessionStorage.getItem("agent_chat") || "{}"); } catch (error) { return {}; }
    })();
    return {
        side: nimblybar_side === "right" ? "left" : "right",
        // A phone starts every page with the chat closed, so a full-screen chat never traps anyone.
        open: Boolean(remembered.open) && !window.matchMedia("(max-width: 767px)").matches,
        history: false,
        team: {},
        conversations: [],
        conversation: null,
        draft: "",
        busy: false,
        unread: 0,
        waiting: false,
        at_end: true,
        timer: null,
        delay: 2000,
        phone: false,
        visible: null,
        fit: null,
        // Where the button was dragged to, as fractions of the window (remembered per browser); null: its corner.
        place: (() => {
            try {
                const saved = JSON.parse(localStorage.getItem("nb_chat_place") || "null");
                return saved && typeof saved.x === "number" && typeof saved.y === "number" ? saved : null;
            } catch (error) { return null; }
        })(),
        dragging: false,
        view: { width: window.innerWidth, height: window.innerHeight },
        get team_names() { return Object.values(this.team).join(", "); },
        init() {
            // On a phone the chat fills the part of the screen the keyboard leaves free.
            const phone = window.matchMedia("(max-width: 767px)");
            this.phone = phone.matches;
            phone.addEventListener("change", (event) => { this.phone = event.matches; this.lock_page(); });
            const viewport = window.visualViewport;
            if (viewport) {
                this.fit = () => {
                    // Only follow the visible area while the keyboard takes part of the screen.
                    const keyboard = window.innerHeight - viewport.height > 80;
                    this.visible = keyboard ? { top: Math.max(0, viewport.offsetTop), height: viewport.height } : null;
                    if (this.open && this.phone) this.to_latest();
                };
                viewport.addEventListener("resize", this.fit);
                viewport.addEventListener("scroll", this.fit);
                this.fit();
            }
            this.lock_page();
            window.addEventListener("resize", () => { this.view = { width: window.innerWidth, height: window.innerHeight }; });
            // A closed chat starts slow; activity speeds it up.
            this.delay = this.open ? 2000 : 64000;
            document.addEventListener("visibilitychange", () => {
                if (document.hidden) return clearTimeout(this.timer);
                this.delay = 2000;
                this.check();
            });
            this.load_list().then(() => {
                if (remembered.uuid) this.open_conversation(remembered.uuid);
            });
            this.poll();
        },
        remember() {
            try {
                sessionStorage.setItem("agent_chat", JSON.stringify({ open: this.open, uuid: this.conversation?.uuid || "" }));
            } catch (error) {}
        },
        // An object, not a string: a style string would replace the display: none that x-show sets.
        panel_style() {
            if (this.phone) return this.visible ? { top: `${this.visible.top}px`, height: `${this.visible.height}px` } : { top: "", height: "", maxHeight: "" };
            // The panel never runs off the screen, wherever the button sits.
            const button = this.button_rect();
            const room = this.opens_down() ? this.view.height - button.bottom : button.top;
            return { top: "", height: "", maxHeight: `${Math.max(240, room - 80)}px` };
        },
        /* Placement: drag the button out of the way of the page; the panel opens towards the room left. */
        area() {
            // Never under the Nimbly bar (it pads the body on its side).
            const body = getComputedStyle(document.body);
            return {
                left: (parseFloat(body.paddingLeft) || 0) + 8,
                right: this.view.width - (parseFloat(body.paddingRight) || 0) - 8,
                bottom: this.view.height - (parseFloat(body.paddingBottom) || 0) - 8,
            };
        },
        button_size() { return this.$refs.button?.offsetWidth || 64; },
        button_rect() {
            const size = this.button_size();
            if (!this.place) {
                // Its corner (bottom-20 / md:bottom-4, left-4 / right-4), worked out from the window size:
                // measuring the button reads 0 while x-cloak still hides it, and that panel height then sticks.
                const bottom = this.view.height - (this.phone ? 80 : 16);
                const left = this.side === "left" ? 16 : this.view.width - 16 - size;
                return { left, top: bottom - size, right: left + size, bottom };
            }
            const a = this.area();
            const left = Math.max(a.left, Math.min(this.place.x * this.view.width, a.right - size));
            const top = Math.max(8, Math.min(this.place.y * this.view.height, a.bottom - size));
            return { left, top, right: left + size, bottom: top + size };
        },
        place_style() {
            if (!this.place) return { left: "", top: "", right: "", bottom: "" };
            const rect = this.button_rect();
            return { left: `${rect.left}px`, top: `${rect.top}px`, right: "auto", bottom: "auto" };
        },
        opens_left() {
            if (!this.place) return this.side === "left";
            const rect = this.button_rect();
            return rect.left + this.button_size() / 2 < this.view.width / 2;
        },
        opens_down() {
            if (!this.place) return false;
            const rect = this.button_rect();
            return this.view.height - rect.bottom > rect.top;
        },
        save_place(place) {
            this.place = place;
            try { localStorage.setItem("nb_chat_place", JSON.stringify(place)); } catch (error) {}
            window.dispatchEvent(new CustomEvent("nb:chat-moved"));
        },
        drag_start(event) {
            if (event.button !== 0 || this.phone && this.open) return;
            // A press that is released without moving opens the chat; one that moves only moves the button.
            // (The click event is left to the keyboard: browsers differ in whether a drag still ends in a click.)
            event.preventDefault();
            const button = this.$refs.button;
            const start = button.getBoundingClientRect();
            const dx = event.clientX - start.left;
            const dy = event.clientY - start.top;
            const move = (ev) => {
                // A press that hardly moves is a click.
                if (!this.dragging && Math.hypot(ev.clientX - event.clientX, ev.clientY - event.clientY) < 6) return;
                this.dragging = true;
                this.place = { x: (ev.clientX - dx) / this.view.width, y: (ev.clientY - dy) / this.view.height };
            };
            const up = (ev) => {
                button.removeEventListener("pointermove", move);
                button.removeEventListener("pointerup", up);
                button.removeEventListener("pointercancel", up);
                if (this.dragging) {
                    this.dragging = false;
                    const rect = this.button_rect();
                    this.save_place({ x: rect.left / this.view.width, y: rect.top / this.view.height });
                } else if (ev.type === "pointerup") {
                    this.toggle();
                }
            };
            button.setPointerCapture(event.pointerId);
            button.addEventListener("pointermove", move);
            button.addEventListener("pointerup", up);
            button.addEventListener("pointercancel", up);
        },
        // Keyboard: arrow keys move the button to another corner.
        move_by_key(event) {
            const keys = { ArrowUp: [null, 0], ArrowDown: [null, 1], ArrowLeft: [0, null], ArrowRight: [1, null] };
            if (!keys[event.key]) return;
            event.preventDefault();
            const rect = this.button_rect();
            const [h, v] = keys[event.key];
            const at_right = h === null ? rect.left + this.button_size() / 2 >= this.view.width / 2 : h === 1;
            const at_bottom = v === null ? rect.top + this.button_size() / 2 >= this.view.height / 2 : v === 1;
            this.save_place({ x: at_right ? 1 : 0, y: at_bottom ? 1 : 0 });
        },
        lock_page() {
            document.documentElement.classList.toggle("overflow-hidden", this.open && this.phone);
            document.body.classList.toggle("overflow-hidden", this.open && this.phone);
        },
        name(agent_id) { return this.team[agent_id] || agent_id; },
        // Agents mark names like **Add project** in bold; everything else stays plain text.
        format(text) {
            const escaped = String(text || "").replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[c]);
            return escaped.replace(/\*\*(\S(?:.*?\S)?)\*\*/g, "<strong>$1</strong>");
        },
        toggle() {
            this.open = !this.open;
            this.remember();
            this.lock_page();
            if (this.open) {
                this.delay = 2000;
                this.fit?.();
                // A conversation with a new reply, or one an agent is still writing, opens right away.
                const waiting = this.conversations.find(item => item.unread) || this.conversations.find(item => item.waiting);
                if (waiting && waiting.uuid !== this.conversation?.uuid) this.open_conversation(waiting.uuid);
                else this.conversation ? this.refresh() : this.load_list();
                // A hidden panel forgets where it was scrolled: open at the latest message.
                this.to_latest();
                // On a phone the keyboard waits until the input is tapped.
                if (!this.phone) this.$nextTick(() => this.$refs.input.focus());
            }
            this.poll();
        },
        toggle_history() {
            this.history = !this.history;
            if (this.history) this.load_list();
            else this.to_latest();
        },
        // Scroll to the newest message once the panel has drawn it.
        to_latest() {
            this.$nextTick(() => requestAnimationFrame(() => {
                const messages = this.$refs.messages;
                messages.scrollTop = messages.scrollHeight;
                this.at_end = true;
            }));
        },
        track_end() {
            const messages = this.$refs.messages;
            this.at_end = messages.scrollHeight - messages.scrollTop - messages.clientHeight < 80;
        },
        // Every 2 s after activity or while an agent is answering, doubling up to 64 s while nothing changes.
        // A hidden browser tab does not check at all.
        poll() {
            clearTimeout(this.timer);
            if (document.hidden) return;
            if (this.waiting) this.delay = 2000;
            this.timer = setTimeout(() => {
                this.delay = Math.min(this.delay * 2, 64000);
                this.check();
            }, this.delay);
        },
        async check() {
            try { this.open && this.conversation ? await this.refresh() : await this.check_unread(); } finally { this.poll(); }
        },
        async check_unread() {
            const response = await nb.api.get(url + "?operation=unread");
            if (!response.success) return;
            this.waiting = response.waiting;
            if (response.unread !== this.unread) {
                this.delay = 2000;
                await this.load_list();
            }
        },
        async load_list() {
            const response = await nb.api.get(url + "?operation=list");
            if (!response.success) return;
            this.team = response.team;
            this.conversations = response.conversations;
            this.unread = this.conversations.reduce((sum, item) => sum + item.unread, 0);
            this.waiting = this.conversations.some(item => item.waiting);
        },
        // A new chat starts empty; the conversation is created with its first message.
        start() {
            this.conversation = null;
            this.history = false;
            this.delay = 2000;
            this.remember();
            this.poll();
            this.$nextTick(() => this.$refs.input.focus());
        },
        async remove(item) {
            if (!window.confirm(this.$el.closest("#agent-chat").dataset.confirmDelete)) return;
            const response = await nb.api.post(url, { operation: "delete", uuid: item.uuid });
            if (!response.success) return;
            if (this.conversation?.uuid === item.uuid) this.conversation = null;
            this.remember();
            this.load_list();
        },
        async open_conversation(uuid) {
            const response = await nb.api.get(url + "?operation=get&uuid=" + encodeURIComponent(uuid));
            this.history = false;
            if (!response.success) return;
            this.show(response);
            this.to_latest();
        },
        async refresh() {
            if (!this.conversation) return;
            const response = await nb.api.get(url + "?operation=get&uuid=" + encodeURIComponent(this.conversation.uuid));
            if (response.success && this.conversation?.uuid === response.uuid) this.show(response);
        },
        show(view) {
            // Nothing new: leave the messages as they are, so selected text stays selected.
            if (JSON.stringify(this.conversation) === JSON.stringify(view)) return;
            const before = this.conversation?.uuid === view.uuid ? this.conversation.messages.length : -1;
            // A reply that arrived while you were here and asks to open a page: go there (the chat stays open).
            if (before >= 0) {
                const opener = view.messages.slice(before).find(message => message.link?.open && message.from !== "user");
                if (opener) {
                    this.conversation = view;
                    this.remember();
                    window.location.href = nb.base_url + opener.link.path;
                    return;
                }
            }
            const working = JSON.stringify(this.conversation?.working || []);
            this.team = view.team;
            this.conversation = view;
            if (view.working.some(work => work.status === "working")) this.waiting = true;
            if (before !== view.messages.length || working !== JSON.stringify(view.working)) this.delay = 2000;
            this.remember();
            this.poll();
            if (before !== view.messages.length && this.open) {
                nb.api.post(url, { operation: "read", uuid: view.uuid }).then(() => this.load_list());
            }
            // Follow along at the end; someone reading further up keeps their place and gets the latest button.
            if ((before !== view.messages.length || working !== JSON.stringify(view.working)) && this.at_end) {
                this.to_latest();
            }
        },
        // The site path the colleague is on (without the site's base path), so "this page" means something.
        page() {
            const base = new URL(nb.base_url || "/", window.location.href).pathname.replace(/\/$/, "");
            const path = window.location.pathname;
            return (base && (path === base || path.startsWith(base + "/")) ? path.slice(base.length) : path) || "/";
        },
        async send() {
            const text = this.draft.trim();
            if (!text || this.busy) return;
            this.busy = true;
            try {
                const response = await nb.api.post(url, { operation: "post", uuid: this.conversation?.uuid || "", text, page: this.page() });
                if (!response.success) throw new Error(response.message);
                this.draft = "";
                this.$refs.input.style.height = "auto";
                this.show(response);
                this.to_latest();
            } catch (error) {
                nb.notify(error.message || "Message not sent");
            } finally {
                this.busy = false;
            }
        },
    };
}
