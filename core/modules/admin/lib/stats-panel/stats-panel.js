document.addEventListener("alpine:init", () => {
    /* Regroups UTC hourly counts into the viewer's local hours, days or months for the chosen range. */
    Alpine.data("stats_panel", (data) => ({
        from: data.from,
        to: data.to,
        source: "",
        hovered: "",
        unit: "day",
        totals: { visitors: 0, pageviews: 0 },
        bars: [],
        sources: [],
        tables: {},
        slots: {},
        span: 1,
        local_date: new Intl.DateTimeFormat("en-CA", { year: "numeric", month: "2-digit", day: "2-digit" }),
        init() {
            const local_date = this.local_date;
            this.span = Math.round((new Date(this.to + "T12:00:00") - new Date(this.from + "T12:00:00")) / 86400000) + 1;
            this.unit = this.span <= 2 ? "hour" : (this.span <= 92 ? "day" : "month");
            const in_range = (key) => {
                const date = new Date(key + ":00:00Z");
                const day = local_date.format(date);
                return day >= this.from && day <= this.to ? { date, day } : null;
            };
            for (const [key, counts] of Object.entries(data.hours || {})) {
                const local = in_range(key);
                if (local) {
                    const slot = this.slot_of(local);
                    slot.visitors += counts.visitors || 0;
                    slot.pageviews += counts.pageviews || 0;
                }
            }
            const per_source = {};
            for (const [key, sources] of Object.entries(data.sources || {})) {
                const local = in_range(key);
                if (!local) {
                    continue;
                }
                const slot = this.slot_of(local);
                for (const [name, count] of Object.entries(sources)) {
                    slot.sources[name] = (slot.sources[name] || 0) + count;
                    per_source[name] = (per_source[name] || 0) + count;
                }
            }
            this.sources = this.rows(per_source);
            const days = Object.entries(data.days || {}).filter(([day]) => day >= this.from && day <= this.to);
            for (const table of ["pages", "shared", "device", "language"]) {
                const sum = {};
                for (const [, counts] of days) {
                    for (const [name, count] of Object.entries(counts[table] || {})) {
                        sum[name] = (sum[name] || 0) + count;
                    }
                }
                this.tables[table] = this.rows(sum).slice(0, table === "pages" ? 15 : 10);
            }
            this.draw();
        },
        /* The local hour, day or month a UTC hour falls in. */
        slot_of(local) {
            const key = this.unit === "hour" ? local.day + "T" + String(local.date.getHours()).padStart(2, "0")
                : (this.unit === "day" ? local.day : local.day.slice(0, 7));
            return this.slots[key] ??= { visitors: 0, pageviews: 0, sources: {} };
        },
        /* Every hour, day or month of the range, so empty ones show as gaps. */
        keys() {
            const keys = [];
            const cursor = new Date(this.from + "T00:00:00");
            const end = new Date(this.to + "T23:59:59");
            while (cursor <= end) {
                const day = this.local_date.format(cursor);
                if (this.unit === "hour") {
                    keys.push(day + "T" + String(cursor.getHours()).padStart(2, "0"));
                    cursor.setHours(cursor.getHours() + 1);
                } else if (this.unit === "day") {
                    keys.push(day);
                    cursor.setDate(cursor.getDate() + 1);
                } else {
                    keys.push(day.slice(0, 7));
                    cursor.setMonth(cursor.getMonth() + 1, 1);
                }
            }
            return [...new Set(keys)];
        },
        draw() {
            const value = (slot) => this.source ? (slot?.sources[this.source] || 0) : (slot?.visitors || 0);
            const keys = this.keys();
            const max = Math.max(1, ...keys.map((key) => value(this.slots[key])));
            this.totals = keys.reduce((total, key) => {
                total.visitors += value(this.slots[key]);
                total.pageviews += this.slots[key]?.pageviews || 0;
                return total;
            }, { visitors: 0, pageviews: 0 });
            this.bars = keys.map((key) => {
                const visits = value(this.slots[key]);
                return {
                    key,
                    height: visits ? Math.max(3, Math.round(visits / max * 100)) : 0,
                    label: this.label(key) + ": " + this.format(visits) + " visits"
                        + (this.source ? " from " + this.source : ", " + this.format(this.slots[key]?.pageviews || 0) + " pageviews"),
                };
            });
        },
        label(key) {
            if (this.unit === "hour") {
                const date = new Date(key.slice(0, 10) + "T12:00:00");
                return new Intl.DateTimeFormat(undefined, { weekday: "short", day: "numeric", month: "short" }).format(date) + " " + key.slice(11) + ":00";
            }
            if (this.unit === "day") {
                return new Intl.DateTimeFormat(undefined, { weekday: "short", day: "numeric", month: "short" }).format(new Date(key + "T12:00:00"));
            }
            return new Intl.DateTimeFormat(undefined, { month: "long", year: "numeric" }).format(new Date(key + "-15T12:00:00"));
        },
        axis(index) {
            const key = this.bars[index]?.key || "";
            if (this.unit === "hour") {
                return key.slice(11) + ":00";
            }
            return this.label(key);
        },
        rows(counts) {
            const total = Object.values(counts).reduce((sum, count) => sum + count, 0) || 1;
            return Object.entries(counts).sort((a, b) => b[1] - a[1])
                .map(([name, count]) => ({ name, count, share: Math.round(count / total * 100) }));
        },
        pick_source(name) {
            this.source = this.source === name ? "" : name;
            this.draw();
        },
        /* A day or month bar opens that day or month; an hour bar stays. */
        zoom(key) {
            if (this.unit === "day") {
                this.go(key, key);
            } else if (this.unit === "month") {
                const last = new Date(Number(key.slice(0, 4)), Number(key.slice(5, 7)), 0);
                this.go(key + "-01", this.local_date.format(last));
            }
        },
        preset(name) {
            const today = new Date();
            today.setHours(12, 0, 0, 0);
            const shift = (days) => {
                const date = new Date(today);
                date.setDate(date.getDate() + days);
                return this.local_date.format(date);
            };
            const now = this.local_date.format(today);
            const ranges = {
                today: [now, now],
                yesterday: [shift(-1), shift(-1)],
                week: [shift(-6), now],
                month: [shift(-29), now],
                this_month: [now.slice(0, 8) + "01", now],
                year: [now.slice(0, 5) + "01-01", now],
            };
            this.go(...ranges[name]);
        },
        go(from, to) {
            const url = new URL(window.location.href);
            url.searchParams.set("from", from);
            url.searchParams.set("to", to);
            window.location.href = url.toString();
        },
        format(number) {
            return new Intl.NumberFormat().format(number || 0);
        },
    }));
});
