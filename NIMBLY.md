# Nimbly — Implementation Reference

This document is the authoritative reference for implementing features in Nimbly. It is intended for AI agents and developers working on Nimbly projects. Follow these conventions exactly.

---

## Contents

- [1. Project Structure](#1-project-structure)
  - [Frontend Stack](#frontend-stack)
- [2. Template Syntax](#2-template-syntax)
- [3. Core Shortcode Reference](#3-core-shortcode-reference)
- [4. Resources](#4-resources)
- [5. Multi-language (i18n)](#5-multi-language-i18n)
- [6. Routing](#6-routing)
- [7. CLI](#7-cli)
- [8. Build](#8-build)
- [9. Deployment](#9-deployment)
- [10. Email](#10-email)
- [11. Forms](#11-forms)
- [12. Rich content fields — end-to-end](#12-rich-content-fields--end-to-end)
- [13. Admin](#13-admin)
- [14. API](#14-api)
- [15. Custom Shortcode Libraries](#15-custom-shortcode-libraries)
- [16. Modules](#16-modules)
- [17. UX principles](#17-ux-principles)
- [18. Anti-patterns](#18-anti-patterns)
- [19. Code Quality & Conventions](#19-code-quality--conventions)
- [20. Form field rendering pipeline](#20-form-field-rendering-pipeline)

Use `./nimbly docs:list` to inspect the complete hierarchy, `./nimbly docs:section "Heading > Child"` to print one section, and `./nimbly docs:search "term"` to find compact line-numbered matches.

---

## 1. Project Structure

### Two repositories, one runtime

Nimbly splits every project into two separate git repositories that live nested on disk:

| Repository | What it is | Who owns it |
|---|---|---|
| **core** | The Nimbly framework — routing, template engine, shortcodes, admin, API | Nimbly (never modified per project) |
| **ext** | Your application — routes, templates, data, custom shortcodes | You (every project has its own ext repo) |

On disk they combine into one directory tree:

```
my-project/          ← core repo root
  core/              # Framework internals
  ext/               ← ext repo root (nested inside core)
  css/               # CSS source (shared build)
  js/                # JS source (shared build)
```

This means `git status` at the project root reflects core changes; `git status` inside `ext/` reflects application changes. They are independent repos with independent histories, branches, and remotes.

They are also licensed separately: core is open source under the ISC license, and each ext repo belongs to the application's owner, who chooses its license and keeps it in `ext/LICENSE.txt`.

### Deciding core vs. ext

The "never modify core" rule is about not bending core's *existing* framework code to fit one app. It is not a rule about where *new* framework-level features belong. Ask: would every Nimbly app need this, not just this project?

- **Yes → core.** Built-in admin screens, generic resource CRUD, auth/roles/permissions, shortcodes any project could use. If getting basic functionality working in a new project would mean copy-pasting the same files into every ext repo, that's a sign the feature is stranded in the wrong place.
- **No → ext.** This project's own resources, routes, business logic, branding, and config — anything that only makes sense for this specific application.

Concrete example of getting it wrong: the role editor (`/nb-admin/roles/(id)` and `/nb-admin/roles/add`) was originally built entirely in `ext/uri/nb-admin/roles/`, even though every other admin resource page (users, media, jobs, ...) is served generically from `core/modules/admin/uri/nb-admin/(resource)/...` with no per-project override at all. Roles/permissions are core to Nimbly's own permission system, not app data — so that route belonged beside `debug/`, `media/`, `profile/` etc. under `core/modules/admin/uri/nb-admin/`, not in ext. Leaving it in ext meant every new project would have to hand-copy those files just to manage roles.

### Nimblify

To **nimblify** something means to rework it the Nimbly way. The source can be a design, a prototype, a static mock-up, or an implementation in another framework or CMS. The result keeps the source's look and behavior but is built from Nimbly building blocks:

- Hard-coded content and data become resources in `ext/data/<resource>/` with a `.meta`, so they are editable in the admin.
- Pages become routes in `ext/uri/`. Repeated markup becomes reusable templates in `ext/tpl/`, and conditional markup moves into separate templates (see [Template Syntax](#2-template-syntax)).
- Business logic moves into `ext/lib/` or a module. Markup stays out of PHP.
- Existing core shortcodes, modules, forms, auth, and API replace hand-rolled equivalents.
- Styling uses Tailwind and the theme colors. Client-side behavior uses Alpine.js only where the page needs it (see [Choosing the rendering boundary](#choosing-the-rendering-boundary)).
- Framework-level pieces go to core, following [Deciding core vs. ext](#deciding-core-vs-ext).

Nimblifying is a rebuild, not a wrapper: do not embed the original as a static file or keep its own runtime alongside Nimbly.

### Setting up a new project

```bash
# 1. Clone core
git clone git@github.com:Nimbly-Web-Systems/nimbly-core.git my-project
cd my-project

# 2. Clone your application into ext/, set up the site and build assets
./nimbly init git@github.com:your-org/your-app.git
```

The repository argument is optional. Without it, `init` uses `EXT_REPO` or
asks for a repository interactively. Leave the prompt empty to start a new
application. An existing `ext/` is kept as it is.

After this, the project is fully operational. Core and ext evolve independently.

Start the local site with `./nimbly up` and open `http://localhost`; the admin
is at `http://localhost/nb-admin/`. A site without pages of its own opens on
the starter home page that `system:setup` wrote to `ext/uri/`.

`./nimbly` uses npm internally for frontend dependencies and assets. It uses host PHP when PHP 8+ is available. If PHP is not available, it automatically runs PHP-backed commands through the Nimbly Docker Compose service. To force Docker explicitly:

```bash
./nimbly --docker init
```

### Updating core or ext from the terminal

From any project's root directory:

```bash
./nimbly core:update
./nimbly ext:update
```

`core:update` updates the root Core repository on `master`. `ext:update` updates
the separate application repository in `ext/` on its current branch. Both pull
from that branch's configured upstream and allow fast-forward updates only.
They stop on uncommitted changes (including untracked files), detached HEADs,
unfinished Git operations, missing upstreams or divergent history. They never
switch branches, stash, commit, rebase or push local work.

Run `./nimbly build` after updating to rebuild assets. After a Core update,
`./nimbly system:repair` reports any setup file changes needed; use its `--yes`
option only when ready to apply them. These update commands do not run setup,
builds or deployment steps automatically.

### Updating core or ext from the admin

Both repos can be updated without touching the terminal. The admin dashboard (`/nb-admin/`) shows when core and ext were each last updated, and — for roles with `pull-core-updates`/`pull-ext-updates` — an inline **Update now** action per repo once a pending update is detected, running `git pull` on the respective repository. Treat this as a simple self-managed update option for small installations. Production deployments should normally come from CI/CD so the same checkout, setup, build, and lint path has already passed before files reach the server.

### Directory layout

```
core/          # Framework — never modify
  lib/         # Core libraries and shortcode implementations
  modules/     # Core modules (admin, forms, api, install, user)
  tpl/         # Core templates (html wrapper, etc.)
  uri/         # Core routes
ext/           # Your application — all custom work goes here
  data/        # Resources (.meta + JSON records)
  lib/         # Custom libraries and shortcode implementations
  modules/     # Custom modules
  tpl/         # Reusable templates
  uri/         # Route templates
  static/      # Built assets (output of npm build)
css/           # CSS source
js/            # JS source (JSX/Alpine)
```

**Rule:** Never modify `core/`. All customization lives in `ext/`.

**Rule:** All text in `core/` must be in **English**. Use `[#text Key#]` for every user-facing string so projects can supply translations via `ext/data/.i18n/text.<lang>.po`. Never hard-code Dutch or any other language in core templates.

### Project context

Nimbly projects may include project-specific context for developers and AI agents.

| Path | Purpose | Git behavior |
|---|---|---|
| `.context/` | Local/private checkout context: requirements notes, design PDFs, screenshots, research, meeting notes, client material, and other background used while working locally. | Belongs to the core checkout but is local-only by default. Only housekeeping files such as `.context/readme.md` and `.context/.gitignore` should be committed. |
| `ext/.context/` | Shared application context: requirements, design notes, implementation decisions, or project references that should deliberately travel with the application repo. | Belongs to the nested ext repo and may be committed when the information is safe and useful for everyone working on that application. |

Use `.context/` for private/operator/client-specific material. Use `ext/.context/` only for shared project knowledge that should be part of the application history.

---

### Frontend Stack

Core and the admin use **Tailwind CSS 4**, **DaisyUI 5**, and **Alpine.js** exclusively, and a project gets them by default.

- Interactivity is handled with Alpine.js (`x-data`, `x-bind`, `@event`, etc.).
- CSS is written with Tailwind utility classes. Component styles use DaisyUI.

For a project's own routes this stack is the default, not a requirement. A route's output is plain HTML from its own templates, so every route is a blank canvas: a project may run React, Vue, vanilla JavaScript or any other toolset on a route where it chooses to. Agents keep to the default stack and do not introduce another library (jQuery included) unless the project asks for it.

### Tailwind class detection in templates

Tailwind CSS 4 only generates utilities it can detect in source files. When a
Nimbly variable stores one or more CSS classes, always quote the value so the
class names appear as a normal string in the template source.

```html
[#set menu-text="text-gray-500"#]
[#set menu-bg="bg-white"#]
[#set menu-divider="divide-gray-200"#]
[#set logo-filter="grayscale brightness-200"#]
```

Do not write class-valued variables without quotes:

```html
[#set menu-text=text-gray-500#]  <!-- bad: Tailwind may not generate this class -->
```

This is especially important for theme variants, menus, dropdowns, language
switchers, and any reusable component that assembles class names with
`[#set#]` and later injects them into a `class` attribute.

### Theme colors

Project-specific Nimbly theme colors and DaisyUI theme values are defined in `ext/tailwind.theme.js`.

This file exports the default Tailwind theme extension and a named `daisyuiThemes` export. Together they control the project color tokens used by Nimbly UI surfaces such as the Nimbly bar, admin controls, buttons, links, and related DaisyUI/Tailwind styling. Core keeps this JavaScript theme file as the project customization API while building with Tailwind CSS 4 and DaisyUI 5. Update colors there when matching a project design.

Use `ext/theme.css` for project-specific public-site CSS and component overrides. Do not use `ext/theme.css` as the primary place to redefine Nimbly/admin theme colors unless a narrow component override is required.

`ext/theme.css` is intentionally imported as unlayered CSS. Keep it that way so project overrides can beat third-party unlayered stylesheets such as Leaflet, even when those stylesheets are loaded later on a specific page.

**Always use theme colors instead of inventing colors.** Reach for the project's named tokens first — `primary`, `cnormal`, `clight`, `cdark`, `cdarkest`, `cbar`, `clink`, `secondary` — before using any Tailwind palette color (`red-700`, `blue-500`, etc.). Hard-coded palette colors bypass the theme and make redesigns harder. Only use a raw palette color when no theme token fits semantically and adding one to `ext/tailwind.theme.js` is not warranted.

### Favicons and progressive web apps

Core provides a modern favicon set for every site. Static files follow the normal Nimbly override order: a file in `ext/static/` replaces the identically named default in `core/static/`.

| File | Purpose |
|---|---|
| `favicon.ico` | Broad browser fallback with 16, 32, and 48 pixel variants |
| `favicon.svg` | Scalable modern browser icon |
| `favicon-32x32.png` | Raster browser fallback |
| `apple-touch-icon.png` | 180×180 Apple home-screen/web-clip icon |

Override only the files whose identity differs from the core Nimbly defaults. The shared HTML template adds `app-modified` to favicon URLs, so rebuilding the application invalidates stale browser icon caches. A legacy project may still override the complete `favicon` template, but same-name static files are the preferred customization mechanism.

PWA support is explicitly opt-in. Enable it in `.config/site`:

```json
{
  "pwa": {
    "enabled": true
  }
}
```

Core then links `manifest.webmanifest` and registers `service-worker.js`. Customize the installed application by copying any of these defaults to the same path in `ext/static/` and editing or replacing it:

- `manifest.webmanifest`
- `pwa-icon-192.png`
- `pwa-icon-512.png`
- `pwa-icon-maskable-512.png`
- `service-worker.js` (only when the application genuinely needs different caching behaviour)

Keep manifest `start_url`, `scope`, and icon URLs relative so the same application works at `/` and under aliases such as `/Koen/`. A maskable icon must keep all important artwork inside the central safe zone and should use an opaque background.

The default Phase 1 service worker precaches only the versioned application CSS, JavaScript, favicon, and PWA icon files. It never intercepts page navigation, admin or authentication pages, APIs, media/data endpoints, non-GET requests, or mutations. Disabling PWA support unregisters the worker and removes caches for that application scope. Offline navigation, cached content, offline editing, background synchronization, and conflict handling are application features for a separately designed Phase 2.

On an existing Apache installation, `./nimbly system:repair --yes` adds the manifest MIME type and the service-worker cache headers to its generated `.htaccess`.

### Choosing the rendering boundary

Do not default to frontend or backend rendering. Choose the smallest, clearest solution by weighing maintainability, lines of code, duplicated representations, performance, accessibility, SEO, and where the state actually changes. Alpine.js is an interaction layer, not a reason to move existing content and markup into JavaScript.

Keep content server-rendered when the browser only needs to show, hide, sort, or filter existing elements. Expose only the small values Alpine needs through `data-*` attributes:

```html
<article data-year='[#fmt [#get item.date#] type=date fmt="Y"#]'
    x-show="year === 'all' || year === $el.dataset.year">
    [#get-html item.body#]
</article>
```

Use `[#fmt var=data.records json#]` when the client genuinely needs structured records for reactive creation, transformation, editing, or state changes:

```html
<script type="application/json" id="articles-data">[#fmt var=data.articles empty={} type=json#]</script>
<div x-data="{ records: Object.values(JSON.parse(document.getElementById('articles-data').textContent)) }">
    <template x-for="item in records" :key="item.uuid">
        <div x-text="item.title"></div>
    </template>
</div>
```

Pass the JSON in a `<script type="application/json">` block, not inside a single-quoted attribute: `json_encode` leaves `'` as it is, so an apostrophe in a record ends the attribute.

For hybrid interfaces, server-render reusable markup inside a native `<template>` and let Alpine clone or populate it. This keeps the HTML structure in templates instead of duplicating it in JavaScript while still allowing client-side creation:

```html
<template id="result-card">
    <article class="result-card">
        <h2 data-result-title></h2>
    </article>
</template>
```

For large, paginated, permission-sensitive, expensive, or frequently changing datasets, do not preload every record into the page. Let Alpine request the required page or slice through the API and keep pagination, loading, empty, and error states explicit. This reduces initial page weight and server work, and avoids sending records the user has not requested. Do not introduce API loading for a small static list when server rendering is simpler and faster.

Choose among the four approaches deliberately:

| Approach | Prefer it when |
|---|---|
| Server-rendered elements plus `data-*` | Existing content only needs filtering, sorting, toggling, or selection |
| Server-rendered `<template>` plus Alpine | The client creates elements dynamically but their markup should remain template-owned |
| Alpine plus `[#fmt ... json#]` | The client genuinely needs structured data for reactive rendering or transformation |
| Alpine plus paginated API requests | The dataset is too large, expensive, sensitive, or dynamic to preload responsibly |

Prefer the option with the least duplicated data, markup, and logic. Passing already-loaded data to JSON is computationally cheap, but it can still add architectural complexity, duplicate server-rendered content, increase page weight, and move markup ownership into JavaScript. Count indirection and multiple representations as costs even when they require few lines of code.

### KISS, YAGNI and DRY

Keep implementations as small as the current requirement allows.

- Prefer the simplest solution that fully solves the actual task.
- Do not add speculative fields, statuses, workflow steps, or audit data "for later".
- Reuse built-in Nimbly metadata like `_created` and `_modified` before introducing parallel custom fields.
- Do not derive UUIDs from business fields unless the project explicitly requires it.
- Don't repeat logic — extract shared behaviour into a helper rather than duplicating it.
- Don't repeat substantial Tailwind class lists across links, buttons, or related UI elements. When the same long visual contract repeats, extract its canonical class list into a small `.tpl` class partial (for example `cls-action-link.tpl`) and reuse its rendered value. Place it at the narrowest useful scope: beside the route in `core/modules/<module>/uri/<route>/` or `ext/uri/<route>/` for page-scoped styles, in `core/tpl/` for framework-wide styles, or in `ext/tpl/` for reusable application-specific styles. Apply this only when the abstraction provides a real consistency or maintenance benefit. Keep one-off classes, single utilities, and short class lists inline; extracting those adds indirection without enough value.
- When duplicate prevention is needed, prefer an index on the business field before inventing a more complex identity scheme.

Production-ready does **not** mean speculative. It means clean, coherent, and sufficient for the current use case.

- If a project-specific solution exposes a reusable framework capability, explicitly mention the core/framework option before defaulting to a local workaround.

### Frontend forms

For simple public forms, prefer Alpine.js with `nb.api.post()` or `build-form` over route `post_*.inc`.

- Normalize values in the frontend when the stored value should be canonical, for example `trim().toLowerCase()` for email.
- If duplicate submissions should be treated as success in the UX, map `RESOURCE_EXISTS` to the same success state as `RESOURCE_CREATED`.

---

## 2. Template Syntax

Templates use shortcodes enclosed in `[#` and `#]`.

**Templates are logic-free, by design.** A template is clean, simple markup: it
prints values, repeats a template for a list and, at most, chooses which template
comes next (`[#if … tpl=…#]`). Decisions, calculations and data preparation live
in libraries, where they can be read and tested in one place. There are no
logic blocks, loops with conditions or expressions inside templates, as engines
such as Twig or Blade allow; mixing logic into markup is exactly what Nimbly
avoids. Present this as a strength, never as a limitation.

```
[#shortcode#]
[#shortcode param#]
[#shortcode key=value key2=value2#]
```

Shortcodes can be nested — any parameter value or shortcode name can itself contain a shortcode:

```
[#get data.users.[#get selected-id#]#]
```

Mind the order on one line: a shortcode with a nested shortcode runs only after the rest of its line has run. So a call that sets a variable with a nested value must stand on its own line, before the line that uses the variable. Here `[#repeat#]` runs first and finds nothing:

```
<div>[#data cases filter=slug:[#get record.slug#] limit=1 var=hero_case#][#repeat hero_case tpl=card#]</div>
```

Put the `[#data#]` call on a line of its own above, and the repeat finds the record:

```
[#data cases filter=slug:[#get record.slug#] limit=1 var=hero_case#]
<div>[#repeat hero_case tpl=card#]</div>
```

This also works inside `tpl=` parameters and shortcode names, which lets you **compose template names dynamically**:

```
[#if current_image=(not-empty) tpl=card-image[#if current_image=(empty) echo=-placeholder#]#]
```

Resolves to `tpl=card-image` when an image exists, `tpl=card-image-placeholder` when it doesn't.

A particularly powerful application is **content-type dispatch** — embed a type field directly in the shortcode name to route to a type-specific template without any branching:

```
[#card-[#get item.type#]#]
```

Resolves to `[#card-news#]`, `[#card-event#]`, `[#card-download#]`, etc. based on the item's type. This pattern eliminates chains of `[#if item.type=X tpl=Y#]` conditions and scales cleanly as new types are added.

Use `default=` to guarantee a valid shortcode name when the value may be missing or unrecognised — an unresolved shortcode renders as literal text in the output:

```
[#card-[#get item.type default=unknown#]#]
```

Implement `[#card-unknown#]` as a generic fallback (or leave it empty to render nothing).

Templates are plain files in the target output format (HTML, JSON, CSS, etc.). They have a `.tpl` extension.

### Route templates

Every URL maps to a file in `ext/uri/`:

```
ext/uri/index.tpl              → /
ext/uri/about/index.tpl        → /about/
ext/uri/blog/(slug)/index.tpl  → /blog/<anything>/
```

A route template renders the page:

```
[#html#]
```

The `main.tpl` in the same folder contains the page body, rendered inside the HTML shell. It is always scoped to that route — even `ext/uri/main.tpl` is only the body for the home page (`/`), not a global layout.

### Reusable templates

Stored in `ext/tpl/<name>/index.tpl`. Called with their name as a shortcode:

```
[#hero-section#]
```

Template components do **not** receive parameters directly. To pass data to a template, use `[#set ... overwrite#]` before calling it:

```
[#set back_url=/agenda overwrite#]
[#back-button#]
```

Inside the template, read the variable with `[#get back_url default=/#]`. Lib shortcodes (`ext/lib/<name>/`) are different — they receive `$params` and can be called with inline parameters.

### Template naming convention

Name every reusable template with the **partial type first**, followed by the route or subject it belongs to:

```
{type}-{route-or-subject}
```

Types and examples:

| Type | Used for | Example |
|------|----------|---------|
| `page-` | Full-page template (one per route) | `page-about`, `page-projects` |
| `section-` | A section or block rendered inside a page | `section-home-header`, `section-page-header` |
| `card-` | A repeatable card component | `card-project`, `card-team-member` |
| `logo-` | A logo display component | `logo-partner`, `logo-partner-image` |
| `icon-` | An inline icon snippet | `icon-arrow-right`, `icon-chevron-right` |
| `form-` | A form component | `form-registration` |

Sub-templates inside a page directory follow the same rule — type first:

```
ext/tpl/page-projects/
  section-project-list.tpl
  card-project.tpl
  card-project-image.tpl
```

**Never** put the type at the end (`project-card`, `about-page`). Type-first keeps all cards, all sections, and all page templates sorted together in the filesystem.

### URI-scoped templates

Templates can also live flat inside a URI folder (not in a subfolder). These are not routes — they are partial templates included from within that route's `index.tpl` or `main.tpl`.

```
ext/uri/new/page-settings-fields.tpl   ← partial, not a route
ext/uri/new/index.tpl                  ← route
ext/uri/new/main.tpl                   ← route body
```

Important: a subfolder inside `ext/uri/` **always** creates a new route. A flat `.tpl` file in a URI folder is a partial template scoped to that route.

### route.inc

`route.inc` is only used for **dynamic routes** — routes with `(param)` segments in the URL that need to be matched, validated, and accepted or rejected. Static routes (plain URL paths with no parameters) do not use `route.inc`; their `index.tpl` is loaded directly.

Dynamic routes are **not auto-discovered**. Every route with a `(param)` segment must also have a record in the `.routes` resource, otherwise the request will never reach its `route.inc` and will 404. For example, `ext/uri/en/blog/(slug)/route.inc` needs a `.routes` record with `route: "en/blog/(slug)"` and an appropriate `order`, usually `200`. Run `php core/cli/nimbly.php routes:sync` to scan `ext/uri/**/route.inc` files and create missing `.routes` records.

A `route.inc` sits alongside `index.tpl` and decides whether this route owns the request:

```php
<?php
$parts = router_match(__FILE__);
if ($parts === false) {
    return;
}

load_libraries(['data', 'util']);

$records = data_read_index('articles', 'title_slug', md5_uuid($parts[0]));
if (empty($records)) {
    return;
}

set_variable_dot('record', reset($records));
router_accept();
```

#### Router functions

| Function | Description |
|---|---|
| `router_match(__FILE__)` | Matches the current URL against this route's dynamic segments. Returns an array of captured values (one per `(param)` in the path), or `false` if the URL does not match. Always call first. |
| `router_accept()` | Signals that this route.inc accepts the request. The template engine proceeds to render `index.tpl`. |
| `router_deny()` | Signals rejection — the router continues looking for another matching route. Calling `return` without `router_accept()` has the same effect. |

The standard pattern: call `router_match()`, validate the result, load and validate any data, then call `router_accept()` only when everything checks out. If anything fails, just `return` — the request falls through to the next route or a 404.

#### Validate all route input at the boundary

Treat every value exposed through a URL as untrusted input. This includes dynamic path segments, GET/query parameters, headers used by the route, and any request value obtained through the template variable system. Automated scanners routinely send SQL fragments, shell syntax, traversal sequences, oversized numbers, and other fuzzing payloads to every public parameter, even when Nimbly does not use SQL.

Validate and normalize these values in the route before passing them to a library or using them in arithmetic, resource lookups, filesystem paths, cache keys, redirects, or commands:

- Prefer an allowlist for the exact accepted syntax; do not try to remove known-bad fragments.
- Enforce type, length, range, and allowed values as applicable.
- Convert validated numeric input to `int` or `float` before calculations.
- Keep raw request text out of filesystem and cache paths unless its complete syntax has been allowlist-validated and deliberately forms part of the cache identity.
- Reject invalid input immediately with the route's normal failure response. API-like asset routes may return an empty HTTP 400 when malformed input should be observable by rate limiting or bot detection.
- Validate independently in PHP even when Apache, a proxy, or a CDN already filters the same parameter; edge filtering is an optimization, not the trust boundary.

For example, a thumbnail `ratio` query parameter must be validated as a bounded positive decimal and converted to a float before image calculations. A string such as `ratio=1' OR 1=1` must never reach thumbnail arithmetic or cache-file creation.

Keep `route.inc` focused on routing logic only — match, validate, set a variable or two, accept or deny. Business logic belongs in a library loaded from `index.tpl` via a shortcode.

> **Never add `route.inc` to a static route.** A static route (e.g. `login/`, `about/`) has no `(param)` segments and is always accepted — adding `route.inc` without calling `router_accept()` causes a 404. If you need to run logic on a static page, put it in a shortcode called from `index.tpl`, not in `route.inc`.

> **`route` is a reserved shortcode name.** There is no `[#route#]` shortcode and one cannot be created. The `route.inc` filename belongs exclusively to the routing system.

---

## 3. Core Shortcode Reference

### Data

#### `[#data resource#]`
Loads all records of a resource into `data.<resource>`.

```
[#data articles#]
[#data articles sort=date|desc#]
[#data articles filter=published:1#]
[#data articles search=nimbly#]
[#data articles var=featured filter=featured:yes#]
[#data users.abc123#]           → loads single record into data.users.abc123
[#data users uuid=abc123#]      → same
[#data articles filter=published:1 sort=date|text|desc limit=20 offset=40#]   → the third page of 20
```

Parameters:
- `sort` — `field|asc`, `field|desc`, multiple: `date|desc,title|asc`
- `filter` — `field:value`, multiple: `published:1,status:new`, negation: `status:!draft`, or: `status:new||todo`
- `search` — full-text search across all fields
- `var` — custom variable name instead of `data.<resource>`
- `op` — `read` (default) or `list` (UUIDs only)
- `limit`, `offset` — one page of the list: at most `limit` records, after skipping `offset`. The number of records before the cut is in `data.<resource>-total` (or `<var>-total`)

With `limit` or `offset` the list is answered without reading every record. For each field the `filter` and the `sort` name, the values of all records are kept together in a cache file (`ext/data/.tmp/cache/_data/list/<resource>/<field>`), built the first time the field is asked for; only the records of the page are read. A write adds a line to those files, a Git pull makes them build again, and `./nimbly data:cache:clear` removes them. Use it for every list of a large resource; a sort with a type (`date|text|desc`, `price|num|asc`) is the fast one. `search` still reads every record. From PHP: `data_query($resource, ['filter' => …, 'sort' => …, 'limit' => 20, 'offset' => 40])` in `core/lib/data-list.php` returns `['records' => …, 'total' => …]`.

#### `[#repeat data.articles#]`
Iterates over a data variable, rendering the template with the same name for each item.

```
[#repeat data.articles#]
[#repeat data.articles tpl=article-card#]
[#repeat data.articles limit=3#]
[#repeat data.articles filter=published:1#]
[#repeat record.related_items csv tpl=related-item#]
[#repeat data.articles var=post#]   → item variable named "post" instead of "item"
```

Inside the template, each record's fields are available as `item.<field>`:

```html
<h2>[#get item.title#]</h2>
<p>[#get item.intro#]</p>
```

Also available per iteration:
- `item.ix` — numeric index (0-based)
- `item.x` — record key
- `item.key` — record key (string)

For comma-separated UUID reference fields, do not create a library just to load a subset. Load the target resource once with `[#data#]`, then repeat the UUID list with `csv` and read from the loaded resource variable:

```html
[#data participants#]
[#repeat stories.participants csv tpl=story-participant-item#]
```

```html
<!-- ext/tpl/story-participant-item/index.tpl -->
<a href="[#get data.participants.[#item.key#].link#]">
    [#get data.participants.[#item.key#].name#]
</a>
```

This uses the core data layer and its caching behavior, preserves the source record's UUID order, and avoids custom backend code for simple relationship rendering.

#### `[#data-sort data.articles sort=title|string|asc#]`
Sorts an existing data variable in place.

```
[#data-sort data.articles sort=date|desc#]
[#data-sort data.articles sort=title|string|asc#]
[#data-sort data.articles sort=price|numeric|asc#]
```

#### `[#data-join a b#]`
Merges `data.a` and `data.b` into `data.join`. Each record gets a `resource_type` field set to its source resource name.

#### `[#data-count resource#]`
Outputs the number of records in a resource.

---

### Variables

#### `[#set key=value#]`
Sets a template variable.

```
[#set page-title="About us"#]
[#set active-nav=about#]
[#set body-classes=editor-role append#]    → appends with a space separator
[#set tags=news append=,#]                 → appends with a custom separator
[#set key=value session#]                  → persists in session
[#set key=value overwrite#]                → replaces value even if already set
```

The `append` param concatenates rather than sets. Without a separator value it
inserts a space between the existing value and the new one; supply a character
to use a different separator. Useful for building CSS class lists or
comma-separated strings:

```
[#set body-classes=site-body#]
[#set body-classes=editor-role append#]    → "site-body editor-role"
[#set body-classes=dark-mode append#]      → "site-body editor-role dark-mode"
```

**`[#set#]` does not overwrite by default.** If the variable already has a
value, a plain `[#set#]` is a no-op. This makes it easy to define fallback
values in shared/core templates while letting route templates override them
first. Only add `overwrite` when you explicitly want to replace an existing
value (e.g. when passing data into a reusable template component).

#### `[#get varname#]`
Outputs a value. `[#get#]` is the unified value accessor.

Resolution order:
1. Flat variable lookup: session variables, then system variables. The URL and cookies are read only when the template asks for them with `from` (see below)
2. Dot-path lookup into nested system variables, using the longest matching variable prefix
3. Data lookup fallback for `resource.uuid.field` paths
4. Automatic i18n resolution when the result is an object keyed by configured language codes

Request input is opt-in: `from=url` reads the query parameter with the same name, `from=cookie` a cookie, `from=url,cookie` (or `url|cookie`) both in the order given, and `from=(any)` the cookie and then the URL. A page variable with that name always wins. `[#if#]` accepts the same `from` for its conditions.

```
[#get page-title#]
[#get item.title default="Untitled"#]
[#get q from=url#]
[#get language#]
[#get data.settings.theme#]
[#get users.abc123.name empty="Unknown"#]
[#get item.title lang=nl#]
[#get item json#]
```

Legacy `[#get-key#]`, `[#jget#]`, `[#get-i18n#]`, and `[#lookup#]` patterns should be migrated to `[#get#]`.

#### `[#fmt var=data.articles json#]`
Formats a variable for output.

```
[#fmt var=data.records json#]              → JSON encode
[#fmt var=myvar empty={} json#]            → JSON with fallback
[#fmt var=item.date type=date fmt="d-m-Y"#]
[#fmt var=item.body type=html#]            → strips all tags
[#fmt var=item.body type=plain#]           → strips tags and decodes entities
[#fmt var=item.size type=bytes#]           → human-readable bytes
[#fmt var=item.hours type=hours#]          → 3h 30m, 6m, 37h (whole minutes)
[#fmt var=item.created type=ago#]          → "3 days ago"
[#fmt val=[#data-count users#] type=number round=-2 round_mode=floor#]
[#fmt var=item.invoice type=file#]         → file download markup
[#fmt var=item.order type=pad length=4#]   → zero-padded number
```

Types: `text`, `plain`, `html`, `date`, `ago`, `json`, `bytes`, `hours`, `number`, `boolean`, `image`, `file`, `pad`

`var=` reads a variable; `val=` takes the value itself, usually a nested shortcode. The type is `type=`, or a bare word as the last parameter: `[#fmt var=list empty={} json#]` encodes, `[#fmt var=list json empty={}#]` does not.

#### `[#count varname#]`
Outputs the number of items in an array variable.

```
[#count data.articles#]
```

---

### Flow control

#### `[#if condition action#]`

```
[#if user=(empty) redirect=login#]
[#if language=en tpl=intro-en#]
[#if status=published echo=yes#]
[#if user=(not-empty) tpl=dashboard tpl_else=login#]
[#if score=0 echo_else=[#get score#]#]
[#if not role=admin redirect=home#]
[#if lang=en or lang=nl tpl=western-layout#]
```

Conditions: `key=value`, `key=(empty)`, `key=(not-empty)`
Actions: `tpl=`, `tpl_else=`, `echo=`, `echo_else=`, `redirect=`
Modifiers: `not`, `or`, `and`

**`[#if#]` is always a single self-closing tag — there is no block form
(`[#if#]...[#/if#]`), and this is by design.** Templates contain no business
logic. Conditional content always lives in a separate template referenced by
`tpl=`. Never write block-style `[#if#]…[#/if#]` in a template.

#### `[#redirect url#]`
Redirects immediately.

```
[#redirect login#]
[#redirect [#base-url#]/dashboard#]
```

#### `[#published-wall#]`
Keeps a new page offline until an editor publishes it. Put it on the first line of the route's `index.tpl`. The page then answers 404 to visitors until `published` is `true` in its page settings record (`.config/<url-key>`, e.g. `.config/nl_opschalingstafel`), so each language publishes on its own. Users with `edit-.config` see the page with a notice and publish it with the Published switch in the page actions bar or in the Page settings dialog. A menu item from the menu editor that leads to the page is left out for visitors until then (editors keep it, to reach the page), and a menu group left without items disappears. Once published, the wall does nothing; pages without it are always public.

On a page that shows one record, `[#published-wall resource=news var=record#]` uses that record's own `published` field instead (the route sets the record with `set_variable_dot('record', ...)`): visitors get a 404 for an unpublished record, and users with `edit-<resource>` see the notice and the same Published switch, which saves the record.

```
[#published-wall#]
[#set page_title="Opschalingstafel"#]
[#html#]
```

#### `[#password-wall name#]`
Lets a page in with a shared password instead of a login. `ext/data/.password-wall/<name>` holds the password hash and the features it grants; set it with `./nimbly password-wall:set <name>`. On the first line of a page, `[#password-wall partners#]` admits a session that typed that wall's password, or a logged-in user who has all its features; anyone else goes to `/password-wall` and returns to the page afterwards. The right password adds the wall's features to the session, so `[#access feature=...#]` and `[#feature-cond#]` work as usual. Setting a new password closes the wall again for every earlier session.

---

### URL and path

#### `[#base-url#]`
Returns the base URL path of the installation. Use this for all internal links.

```html
<a href="[#base-url#]/about">About</a>
<link href="[#base-url#]/ext/static/app.css">
```

**In JavaScript**, `[#base-url#]` is not available as a template tag. Use `nb.base_url` instead — it is set by core before any page scripts run. This is critical when building image URLs or API paths dynamically, especially when the site runs under an alias/subdirectory (e.g. staging). Never hardcode `/img/` or `/api/` as a bare path in JS.

```js
// wrong — breaks on staging aliases
return '/img/' + uuid + '/240w';

// correct
return nb.base_url + '/img/' + uuid + '/240w';
```

#### `[#base-path#]`
Returns the filesystem path to the installation root. For server-side file includes.

#### `[#url#]`
Returns the current full URL.

#### `[#is-url segment#]`
Sets `is-url` to `true` if the current URL starts with the given segment. Use for active nav states.

```
[#is-url about#]
[#if is-url=true echo=active#]

[#is-url (home) =#]   → exact match for homepage
```

### Content

#### `[#get-html field#]`
Outputs an editable HTML content field. Supports inline admin editing.

```
[#get-html main_text#]
[#get-html content.home.intro default="<p>Edit this text</p>"#]
```

Links in content are written from the site's root, `/contact` or `/en/article/deep-space`, without `[#base-url#]`. Where the site runs in a subfolder (staging under an alias), `get-html` puts the base path in front when the page is shown, and the editor takes it off again when it saves, so the stored link works on every environment. A link that already starts with the base path, and a link to another site, are left as they are.

I18n fields are resolved automatically by `[#get#]` and `[#fmt#]` when the value is an object keyed by configured language codes. Use `lang=` to force a language.

```
[#get item.title#]
[#get item.title lang=en#]
[#fmt var=item.title type=plain lang=nl#]
```

#### `[#text Label_key#]`
Outputs a translated UI label from `.po` files. Use underscores for spaces in the key.

```
[#text Search#]
[#text Save_changes#]
[#text No_results_found#]
```

Translations live in `ext/data/.i18n/text.<lang>.po`.

#### `[#cfield field#]`
Resolves the fully-qualified dot-path of a content field in the current template context. Used with `[#get-html#]` for static, inline-editable page content stored in the `.content` resource.

The `.content` resource is a key-value store for editable HTML blocks that are not tied to any data record. Each block is identified by `content.<page>.<field>`. When `[#get-html#]` targets a `.content` path that does not exist yet, it auto-creates the record and outputs the `default` value.

```html
<!-- In ext/tpl/about-intro/index.tpl -->
[#get-html content.about.intro default="<p>Edit this text</p>"#]
[#get-html content.about.body default="<p>Body text here</p>"#]
```

`[#cfield field#]` resolves the field path from the current template context, useful when the same template is used in multiple places:

```html
[#get-html [#cfield intro#] default="<p>Edit this</p>"#]
```

This pattern requires the user module to be active (loaded automatically).

#### `[#get-img-html uuid sizes="..." mode=w#]`
**Preferred way to render images.** Generates a responsive `<img>` with `srcset`, `sizes`, lazy loading, and anti-upscale dimension guards. Always use this over a manual `<img>` tag.

```
[#get-img-html [#record.main_img#] sizes="sm-100,md-50,lg-33"#]
```

**`sizes` param** — comma-separated breakpoint-percentage pairs. Each token is `breakpoint-vw` where `vw` is the percentage of viewport width the image occupies at that breakpoint and above (`sm` 640px, `md` 768px, `lg` 1024px). `xs-vw` sets the width below `sm`, which is otherwise `100vw`. Add `auto` for a lazy image whose width the layout decides (grids, cards): browsers that support it use the width the image really gets, others the list.

| Example | Meaning |
|---|---|
| `md-50` | Full width on phones, half on md+ |
| `md-33` | Full width on phones, one-third on md+ |
| `md-50,lg-25` | Full → half → quarter |
| `auto,xs-50,lg-25` | The real width; otherwise half on phones, a quarter on lg+ |

**`mode` param** — controls how the image is sized server-side:

| Mode | URL shape | Result |
|---|---|---|
| `w` (default) | `480w` | Resized to that width, height proportional |
| `c` | `480c` | Resized to that height, width proportional — good for consistent-height layouts |
| `w?ratio=R` | `480w?ratio=4` | Centre crop to width ÷ height = R, then resized to that width |

**Whenever the image box has a fixed shape, crop on the server with `ratio`.** Without it the browser downloads the whole photo and `object-fit: cover` throws most of it away; with it every `srcset` width arrives already in the box's shape, smaller and with the right part kept. Measure the box (width ÷ height) and pick one ratio for it; when the shape changes per breakpoint, take a value between them and let `object-fit: cover` trim the rest.

| Box | Ratio |
|---|---|
| Avatar, square tile | `mode=w?ratio=1.0` |
| Card photo, 3:2 | `mode=w?ratio=1.5` |
| Video-like hero, 16:9 | `mode=w?ratio=1.78` |
| Wide banner or strip | `mode=w?ratio=3` to `mode=w?ratio=4` |
| Portrait card, 4:5 | `mode=w?ratio=0.8` |

```
<!-- Avatar -->
[#get-img-html [#record.avatar#] sizes="sm-50,md-25" mode=w?ratio=1.0#]

<!-- Full-width strip on phones (about 3:1), half width on desktop (about 6:1): one 4:1 crop serves both -->
<div class="strip">[#get-img-html [#get .content.home.strip_photo default=(empty)#] sizes="auto,xs-100,md-50" mode=w?ratio=4 alt=""#]</div>
```

The crop is part of every URL in the `srcset` (`/img/{uuid}/800w?ratio=4`), so an image swapped with `data-nb-edit-img` keeps it. Only wide-open images (an article photo shown at its own shape) leave `ratio` out.

The inline `max-width`/`max-height` styles on the generated `<img>` are only anti-upscale guards — they do not interfere with CSS `object-fit: cover` or grid layouts when images are larger than their display size (which they always are for real content).

---

### HTML page

#### `[#html#]`
Renders the full HTML page shell (doctype, head, body). Place at the end of route templates.

The following variables influence the HTML shell when set before `[#html#]`:

| Variable | Description |
|---|---|
| `page-title` | Sets the `<title>` tag and OG/Twitter title |
| `body-classes` | Adds CSS classes to the `<body>` tag |
| `page-settings-link` | Points the page actions pill's settings button at the admin edit page for the current record, instead of the page settings modal. Use this on detail pages to allow quick admin access from the frontend. Example: `[#base-url#]/nb-admin/articles/[#record.uuid#]`. Its label becomes "Edit <resource>" (e.g. "Edit article"). |
| `page-settings-label` | Overrides that label. |
| `page-actions` | Set to `off` to hide the page actions pill on a page without page context. It never shows in the admin. |
| `page-description` | Overrides the site-wide meta description for this page. Falls back to the description in the page settings, then the site config description. |
| `og-image` | Image for social sharing. Accepts a **UUID** (expanded to an absolute `/img/UUID/1200w` URL), a **relative path** (`img/og-card.png`), or an **absolute URL**. Falls back to the project default set in `ext/tpl/meta/index.tpl`. |
| `og-type` | OG type for this page. Defaults to `website`. Use `article` for content detail pages. |
| `page-canonical-url` | Overrides the normalized canonical URL and matching `og:url`. Set it before `[#html#]`. |

```
[#set page-title="[#get record.title#]"#]
[#set og-type=article#]
[#set og-image=[#record.main_img#]#]
[#set page-description="[#fmt var=record.main_text type=html max_length=160#]"#]
[#set page-settings-link="[#base-url#]/nb-admin/event/[#record.uuid#]"#]
[#set body-classes=site-body#]
[#html#]
```

The project default OG image is set once in `ext/tpl/meta/index.tpl` without `overwrite`, so per-page values always take priority. Two image utilities are available as shortcodes:

- `[#img-url UUID-or-path-or-URL#]` — normalises any image reference to an absolute URL (useful outside meta, e.g. for JSON-LD). For an uploaded image, `format=jpg` or `format=png` asks the image route for that format instead of WebP; the OG image uses `format=jpg`, because some link previews (WhatsApp) do not show WebP
- `[#first-img-uuid var=record.main_text#]` — extracts the UUID of the first embedded image from an HTML field; returns `(empty)` when none is found

### Importing resource records from DOCX

Resource add forms can expose the Core **Import document** action. It accepts a
`.docx`, extracts its paragraphs and hyperlinks, and sends the bounded document
text to the configured OpenAI import endpoint to propose values for the
resource's fields. Editors review the populated form before saving; importing
does not create a record by itself.

DOCX extraction requires PHP's ZIP extension because an Office Open XML
document is a ZIP archive. Every CLI and web/FPM runtime that can execute the
import or its tests must provide `ZipArchive`. Debian and Ubuntu installations
normally install it with the version-matched `php-zip` package; the Nimbly dev
and production Docker images include `php-zip` explicitly. Verify a manual
server with:

```bash
php -r 'echo class_exists("ZipArchive") ? "available\n" : "missing\n";'
php core/tests/docx-test.php
```

Do not infer web availability from CLI alone when CLI and PHP-FPM load separate
configuration trees. Confirm the extension in both runtimes after installation
and verify the document-import action through the web application.

### PDF documents

Install the core PDF module dependency with `php core/cli/nimbly.php module:install pdf`.
Application routes provide their project-specific HTML and use the core PDF
library for rendering, content-addressed caching, and safe browser downloads:

```php
load_library('pdf');
$pdf_bytes = pdf_render_cached_document([
    'paper_size' => 'a4',
    'orientation' => 'portrait',
    'margins' => ['top' => 20, 'right' => 18, 'bottom' => 20, 'left' => 18],
    'pages' => [$document_html],
]);
pdf_send_download($pdf_bytes, 'Document-123.pdf');
exit();
```

`pdf_render_document()` always renders fresh bytes. Prefer
`pdf_render_cached_document()` for downloads: its cache identity includes the
complete document configuration and core renderer files, so changed content or
renderer code invalidates automatically. Do not build resource timestamps or
template dependency lists in individual routes. `pdf_send_download()` sanitizes
the filename and sends private, non-browser-cacheable PDF download headers.

A footer or header on every page goes in `repeat_html`, with `position: fixed`
in its style. dompdf repeats only fixed elements placed directly in the body, so
a fixed element inside a page's HTML appears once. Repeated elements also land on
a cover page: give them `z-index: -1` and the cover's background paints over them.
Lay a footer out with a table rather than floats: a float there narrows lines
elsewhere on the page.

```php
$pdf_bytes = pdf_render_cached_document([
    'paper_size' => 'letter',
    'pages' => [$document_html],
    'repeat_html' => '<div class="footer"><table><tr><td>Proposal · Client</td>'
        . '<td style="text-align: right">Page <span class="pn"></span></td></tr></table></div>',
]);
```

with `.footer { position: fixed; bottom: -10mm; left: 0; right: 0; z-index: -1; }`
and `.pn:after { content: counter(page); }` in the document's style.

---

### Utilities

#### `[#include file=path#]`
Includes a file server-side. The path must resolve inside the project; anything else prints nothing.

```
[#include file=[#base-path#]ext/tpl/head-scripts/index.tpl#]
```

UUID, salt, slug, MD5, resource-key normalization, and plain-text stripping are PHP helpers in `core/lib/util.php`, not template shortcodes. Use them from PHP libraries, route files, install scripts, and CLI scripts:

```php
load_library('util');

$uuid = generate_uuid();
$salt = generate_salt();
$slug = make_slug($title);
$hash = md5_uuid($slug);
$text = plain_text($html);
```

#### `[#env KEY default=value#]`
Returns a value from `.env`, falling back to `default` when the key is missing. The settings core keeps secret (`PEPPER`, `STATS_KEY`, `ADMIN_PASSWORD`, `SMTP_PASSWORD`, `AGENT_REMOTE_PASSWORD`, `OPENAI_API_KEY`, `RESEND_API_KEY`, `GIT_TOKEN`) are never printed: read those in PHP with `env()`.

```
[#env STRIPE_LINK_ANNUAL#]
[#env MAIL_SERVICE default=resend#]
```

#### `[#logged-in#]`
Returns `"logged-in"` if a user session is active.

```
[#if logged-in=(empty) redirect=login#]
```

#### `[#feature-cond features=name#]`
Conditionally renders content based on whether the current user has a specific feature/permission.

```
[#feature-cond features=edit-articles tpl=edit-button#]
[#feature-cond features=view-admin-dashboard echo="<a href='/nb-admin'>Admin</a>"#]
[#feature-cond features=view-admin-dashboard tpl=admin-panel tpl_else=access-denied#]
[#feature-cond features=edit-articles,view-reports tpl=dashboard#]
```

Parameters:
- `features` — comma-separated list of feature names; access is granted if the user has **any** of them, or has `(all)` (admin)
- `tpl` — template to render if access is granted
- `tpl_else` — template to render if access is denied
- `echo` — string to output if access is granted
- `echo_else` — string to output if access is denied

Canonical permissions use `<operation>-<resource_id>`, for example `view-articles`, `create-products`, `edit-.content`, or `delete-users`. Hidden resource ids keep their leading dot in stored permissions. `manage-<resource_id>` grants all standard operations for that one resource. The admin role always has `(all)` which bypasses all feature checks.

Permissions are assigned to roles in `/nb-admin/roles/`. Use the role permissions screen to edit checkbox-based permissions; custom tokens can still be stored for project-specific checks. Legacy tokens such as `manage-content`, `(any)`, `get_<resource>`, `add-<resource>`, and `(any)_<resource>` are normalized during session loading and upgrade migration, but new code should use canonical permissions.

#### `[#date input fmt=Y-m-d#]`
Formats a date value. Input can be a Unix timestamp, a date string, or omitted (defaults to today). Use `fmt=full`, `long`, `medium`, or `short` for locale-aware human-readable output. Any other `fmt` value uses PHP date format syntax for an exact technical format. Pass `lang=` to override the detected language.

```
[#date fmt=d-m-Y#]                        → today in d-m-Y format
[#date item.date fmt="j F Y"#]            → formats item.date
[#date 1741265734 fmt=Y-m-d#]             → formats Unix timestamp
[#date item.date fmt=long#]               → locale-aware long date
```

`[#fmt var=item.date type=date fmt=long#]` uses the same date formatter. Named formats use PHP's `intl` extension when available and fall back to deterministic English PHP formats without failing the page.

#### `[#get-first dataset#]`
Stores the first item of a dataset into `first` (or a custom variable).

```
[#get-first data.articles#]
[#get first.title#]

[#get-first data.articles var=latest#]
[#get latest.date#]
```

#### `[#last-update#]`
Returns a Unix timestamp of the most recently modified source file across `ext/` and `core/`. Useful with `[#fmt type=ago#]` to display when the site was last updated.

```
[#fmt val=[#last-update#] type=ago#]   → "3 days ago"
[#fmt val=[#last-update#] type=date fmt=d-m-Y#]
```

#### `[#obfuscate text#]`
Renders text using invisible Unicode characters and Alpine.js so it's invisible to bots/scrapers but readable by users. Use for email addresses and phone numbers.

```
[#obfuscate info@example.com#]
```

#### `[#uri-path#]`
Returns the filesystem path of the current route's directory.

#### `[#url-key#]`
Returns a normalized string key for the current URL, useful for body classes or JS page detection.

```
[#set body-classes=[#url-key#]#]
```

`/admin/users/` → `admin_users`, homepage → `_home`.

#### `[#http-header type#]`
Outputs a response Content-Type header. Use at the top of non-HTML routes.

```
[#http-header json#]
[#http-header css#]
[#http-header csv#]
```

Types: `css`, `js`, `json`, `xml`, `txt`, `woff`, `csv`, `403`, `404`, `500`.

A second parameter also sends long-lived cache headers (`Cache-Control: private`, `Expires`, `Last-Modified`) and answers `304` to a conditional request: `[#http-header css cached#]`.

#### `[#system-messages#]`
Renders any queued system messages (set server-side via the session). Use in the HTML template or layout to display flash messages.

On the page, `core/tpl/html/callouts.tpl` shows the queued message as a notice, and `nb.notify(msg, opts)` adds one from JavaScript. Notices are daisyUI `alert`s in a `toast` at the top centre; several stack. Each closes itself after `opts.seconds` (default `nb.notify.seconds`, 4), with a bar along the bottom running down the time. Hovering pauses the bar, clicking the notice keeps it open, and its close button removes it at any time. `opts.type` is `success`, `error`, `warning` or `info`; without it the notice is neutral. `nb.hide_notification()` removes all notices.

```js
nb.notify(nb.text.saved, { type: 'success' });
nb.notify(data.message, { type: 'error', seconds: 8 });
```

#### `[#empty-img#]`
Outputs a 1×1 transparent GIF as a data URI. Use as a placeholder `src` before a real image is set.

#### `[#max-upload-size#]`
Outputs the PHP `upload_max_filesize` value in human-readable form. Useful in upload form hints.

#### `[#unquote varname#]`
Outputs a variable's value with quotes HTML-escaped (`"` → `&quot;`, `'` → `&apos;`). Safe for embedding variable values inside HTML attribute strings.

```html
<div x-data='{"title": "[#unquote item.title#]"}'></div>
```

#### `[#collect-script path#]`
Defers a template to be rendered together at the end of the page, after `app.js` and before Alpine starts, avoiding duplicates. The path is a template file on disk, not a URL: put the `<script>` tag in that template. Call without arguments to render all collected scripts; the page shell already does this.

```
[#collect-script [#base-path#]ext/tpl/chart/scripts.tpl#]
```

`ext/tpl/chart/scripts.tpl`:
```html
<script src="[#base-url#]/ext/static/chart.js?v=[#app-modified#]"></script>
```

#### `[#is-dev-env#]`
Outputs `DEV` or `PROD`. Useful for conditional debug output or environment-specific behaviour.

```
[#if [#is-dev-env#]=DEV tpl=debug-panel#]
```

#### `[#detect-language#]`
Returns the active language code. Detection order:
1. URL prefix (`/en/`, `/nl/`)
2. User preference (`?lang=en`)
3. Domain TLD (`.en`, `.nl`)
4. Browser language header
5. Fallback — first language defined in site config

#### `[#debug#]`
Outputs debug information. Use during development only.

```
[#debug#]
[#debug variables session#]
```

#### `[#log message#]`
Writes to `ext/data/.tmp/logs/system.log`.

#### `[#nop#]`
No-op. Use to comment out shortcodes temporarily.

### Shortcode API classification

The inventory below is generated from `*_sc()` implementations in `core/lib` and `core/modules/*/lib` and cross-checked against local `ext/` usage. Public shortcodes are stable for project templates. Internal/admin shortcodes are supported for core templates and modules but should not be treated as project-facing APIs.

| Classification | Shortcodes |
|---|---|
| Public core | `base-path`, `base-url`, `cfield`, `collect-script`, `count`, `data`, `data-count`, `data-join`, `data-last-update`, `data-sort`, `date`, `debug`, `detect-language`, `empty-img`, `env`, `fmt`, `get`, `get-first`, `get-html`, `http-header`, `if`, `include`, `is-url`, `last-update`, `log`, `logged-in`, `max-upload-size`, `module`, `nop`, `obfuscate`, `redirect`, `repeat`, `set`, `system-messages`, `text`, `unquote`, `uri-path`, `url`, `url-key` |
| Public module | `access`, `api-allow`, `build-form`, `feature-cond`, `first-img-uuid`, `form-key`, `get-form-errors`, `get-img-html`, `get-user`, `honeypot-field`, `img-url`, `json2post`, `logout`, `post`, `role-cond`, `role-switch`, `sanitize`, `sticky`, `userfield`, `username`, `validate` |
| Internal/admin | `api-session`, `api-token`, `disk-space-resource`, `exif`, `field-name`, `files`, `files-unused`, `files-usage`, `find`, `get-resource-meta`, `get-resource-record`, `get-resource-records`, `get-system-log`, `get-user-resources`, `json`, `openai-complete`, `openai-translate`, `pages`, `render-field`, `resource-name`, `resources`, `sys-messages`, `thumbnail` |

---

## 4. Resources

Resources are structured data collections defined in `ext/data/`.

Data is files by design: there is no database server. Each record is a JSON file in the `ext/` repository, so content is versioned, branched and reverted with the code, a clone brings every record and media file, and a resource gets admin, API, OpenAPI, permissions and history from its `.meta` without migrations. User accounts, sessions, jobs, history, caches and `.env` stay out of Git (setup's `ext/.gitignore`). Indexes, list caches, paged queries and `splitdir` (above about 10,000 records) keep a resource fast up to around 100,000 records; design resources as one kind of thing each, index what is looked up, and keep records focused.

### Structure

```
ext/data/<resource>/
  .meta          → field definitions and configuration (JSON)
  <uuid>         → one record per file (JSON, no extension)
```

Example:

```
ext/data/articles/
  ├── .meta
  ├── a1b2c3d4e5f6g7h8
  └── z9y8x7w6v5u4t3s2
```

### .meta file

Defines the structure and behavior of a resource. All fields must be explicitly configured.

```json
{
  "fields": {
    "title": {
      "name": "Title",
      "type": "text",
      "required": true
    },
    "title_slug": {
      "name": "URL slug",
      "type": "slug",
      "source": "title"
    },
    "published": {
      "name": "Published",
      "type": "boolean"
    },
    "body": {
      "name": "Body",
      "type": "html",
      "buttons": "h2,h3,h4,bold,italic,orderedlist,unorderedlist,quote,anchor",
      "media": true,
      "media_sizes": "sm-90,md-70,lg-60,xl-50,xxl-40",
      "admin_col": false
    },
    "sort_order": {
      "name": "Sort order",
      "type": "text",
      "admin_col": false
    }
  },
  "sort": {
    "field": "sort_order",
    "flags": "numeric",
    "order": "asc"
  }
}
```

### Field types

| Type | Description |
|---|---|
| `text` | Single-line text |
| `textarea` | Multi-line plain text |
| `html` | Rich text (bubble editor and field bar, see Editor buttons) |
| `slug` | URL-safe slug field computed from configured source fields |
| `boolean` | True/false toggle |
| `date` | Date picker |
| `email` | Email address |
| `url` | URL |
| `password` | Encrypted password field |
| `image` | Single image upload |
| `file` | Single file upload |
| `upload` | Generic upload |
| `gallery` | Multiple image upload |
| `select` | Dropdown — fixed options or from resource |
| `number` | Numeric input — supports optional `min` and `max` |
| `color` | Color picker |
| `location-picker` | Interactive world map that stores latitude in the field and longitude in the configured `longitude_field` companion field |

Field type names must match exactly.

### Page settings fields

Page settings render inside the shared Nimbly bar modal, but custom page-settings templates still use the normal form field pipeline. Do not call ad hoc field names such as `[#boolean-field#]`, `[#image-field#]`, `[#url-field#]`, or `[#text-field#]`; those are not field templates and will render as raw shortcode text.

Use the real `field-{type}` template names and set the `_f.*` context expected by the field templates:

```html
[#set _f.key=panorama overwrite#]
[#set _f.type=boolean overwrite#]
[#set _f.value="[#get page_settings.panorama#]" overwrite#]
[#set _f.title="[#text Toon panorama header#]" overwrite#]
[#set _f.model="settings.panorama" overwrite#]
[#set _f.wrapper_class="nb-field relative my-6" overwrite#]
[#set _f.x_init="x-init='settings.panorama=[#fmt var=page_settings.panorama type=boolean boolean=true|false#]'" overwrite#]
[#field-boolean#]
```

When changing route URLs, migrate the matching `.content` records as part of the same change. Page settings are stored under the route key, so renaming `/nl/deelnemers` to `/nl/community` means `ext/data/.content/nl_deelnemers` must be copied or migrated to `ext/data/.content/nl_community`; otherwise page title, panorama settings, and editable page content appear to be lost.

### Field configuration

Common options per field:

| Key | Type | Description |
|---|---|---|
| `name` | string | Display label in admin |
| `required` | boolean | Validation — must be set on all title/name fields |
| `admin_col` | boolean | Show in admin overview table (default: true) |
| `admin_filter` | boolean or object | Add an admin overview filter for a `select` or `boolean` field. Use `{ "default": <stored-value> }` to enable it with a default selection, and optional `"feature": "permission-name"` to show it only to users with that feature. Independent from `admin_col`. |
| `editable_options` | boolean | For a `select` with `options` in the `.meta`: users with `edit-<resource>` may add, rename, reorder and remove the options from the screen (the document explorer sidebar does this) through `PUT /api/v1/<resource>/options` with `{"field": "...", "options": [{"value": "...", "label": "..."}]}`. A new option has no `value`; one is made from its label. An option a record still uses cannot be removed. Labels are plain text. Not for translated labels. |
| `multi` | boolean | Allow multiple values |
| `i18n` | boolean | Translate per language |
| `accept` | string | File type restriction for image/file fields |
| `group` | string | Key of a section in the root `groups` map: the admin view and the add and edit forms show the field in that section. See Field groups below. Not the `group` field *type*, which is a repeating set of sub-fields. |

**HTML fields** must explicitly use one of two configurations:

Simple (short text blocks, e.g. intro):
```json
"buttons": "bold,italic",
"admin_col": false
```

Rich (full content, e.g. body):
```json
"buttons": "h2,h3,h4,bold,italic,orderedlist,unorderedlist,quote,anchor",
"media": true,
"media_sizes": "sm-90,md-70,lg-60,xl-50,xxl-40",
"admin_col": false
```

Never define an `html` field without choosing one of these. `media_sizes` is required when `media: true`.

**Editor buttons.** `buttons` lists the formatting buttons of an `html` field, in order. Without `buttons` a field gets `bold,italic,removeFormat`. Built in:

| Button | Does |
|---|---|
| `bold`, `italic` | Inline formatting (Ctrl/Cmd+B, Ctrl/Cmd+I) |
| `h2`, `h3`, `h4`, `quote`, `pre` | Block format; again turns it back into a paragraph |
| `orderedlist`, `unorderedlist` | Lists |
| `anchor` | Link: add, edit (prefilled) or remove; Ctrl/Cmd+K |
| `removeFormat` | Clear formatting |
| `strikethrough`, `subscript`, `superscript`, `underline` | Optional, in no default set |

The same buttons show in two places: the bubble toolbar on selected text, and the field bar. In admin forms the field bar is part of the field box; on inline editing it floats above the focused field and also holds Media (when `media: true`) and Save (Ctrl/Cmd+S). Alt+F10 moves keyboard focus to the field bar. Pasting keeps only plain text unless the field sets `"paste_html": true`, which keeps basic formatting and strips Word/Google Docs markup.

**Media in an html field: images, video, YouTube, Vimeo and embed code.** With `media: true` the field has a Media button that opens the media library. From there an editor inserts an image or uploads one, uploads a video file (served from `/video/<id>`), or opens the **Embed** tab ("Embed external media") to embed:

- **Embed Youtube**: the video ID only (the part after `watch?v=`, e.g. `OpT2pLjnGPw`), plus width and height.
- **Embed Vimeo**: the Vimeo video ID, the same way.
- **Paste embed code**: any `<iframe>` (YouTube, Vimeo, maps, forms, podcasts…), optionally with external scripts. Pasting an iframe straight into the editor works too.

Embeds are sandboxed by default; turning that off needs `manage-unsandboxed-embeds`. A YouTube iframe whose `src` holds the whole watch link after `/embed/` shows nothing; the `src` must be `https://www.youtube.com/embed/<ID>`. Sandboxing, scripts and validation: `core/modules/admin/tpl/media-modal/README.md`.

**Custom editor buttons.** A project declares its own buttons as JSON in `ext/tpl/bubble-editor-buttons/index.tpl` (the template may use shortcodes, e.g. `[#text ...#]` for labels), then lists them in a field's `buttons` like the built-in ones:

```json
{
    "highlight": { "kind": "wrap", "tag": "mark", "label": "[#text Highlight#]", "icon": "M" },
    "h5": { "kind": "block", "tag": "h5", "label": "Heading 5", "icon": "H5" },
    "poi": {
        "kind": "event", "event": "nb:insert-point", "insert": true, "bubble": true,
        "active": "[data-poi-link]", "label": "[#text Point of interest#]", "icon": "<svg ...></svg>"
    }
}
```

| Kind | Does |
|---|---|
| `command` | A formatting command (`"command": "bold"`) |
| `block` | Block format (`"tag": "h5"`) |
| `list` | List command |
| `wrap` | Wraps the selection in an element (`"tag"`, optional `"class"`); again unwraps it |
| `insert` | Inserts fixed HTML at the caret (`"html"`) |
| `event` | Fires a DOM event on the field (`"event"`, bubbling, `detail: { editor, range }`) for the project's own code, e.g. to open a picker |
| `link` | URL prompt, like `anchor` |

Options: `"insert": true` puts a button next to Media in the field bar instead of with the formatting buttons; add `"bubble": true` when it also acts on selected text; `"active"` is a selector that marks the button active when the caret is inside a match. Links are `a[href]`: a project may use `<a>` without `href` for its own inline elements. Code can also register buttons with `nb.bubble_editor.register(name, { label, icon, run(ctx), is_active(ctx) })`.

A project's editing tools (the modal and script behind an `event` button) go in `ext/tpl/edit-extras/index.tpl`, which renders for users who can edit inline, on site and admin pages.

**Slug fields:**

Slugs are explicit fields. Do not add `"slug": true` to another field. Define a separate field with `"type": "slug"` and a `source` that points
to the field or fields it is derived from.

The admin form computes the slug in the browser from its source fields before
submit. The API does not invent missing slug fields on save; it stores the slug
field value it receives. If code creates or imports records outside the admin
form, it must also set the slug field value.

Set `"preserve_existing": true` on the slug field to generate missing slugs while
keeping saved URLs unchanged when the form opens or its source title changes.
Editors can still change a saved slug explicitly.

```json
"url_slug": {
  "name": "URL slug",
  "type": "slug",
  "source": "title",
  "admin_col": false
}
```

Multiple sources are comma-separated — values are joined with a space before slugifying:

```json
"url_slug": {
  "name": "URL slug",
  "type": "slug",
  "source": "title,date",
  "admin_col": false
}
```

With `"source": "title,date"` and title `"Jazz Night"`, date `"2026-04-09"`, the slug becomes `jazz-night-2026-04-09`. Always add `url_slug` to the resource `index` array so it can be looked up in `route.inc`.

If the source field is i18n, the slug field is treated as i18n too. For example,
`title.nl`, `title.en`, and `title.fr` produce matching values under
`title_slug.nl`, `title_slug.en`, and `title_slug.fr`. Do not hand-translate
slugs; let the slug field derive them from the language-specific source values.

**Select fields:**

Fixed options:
```json
"type": "select",
"options": {
  "new": "New",
  "active": "Active",
  "closed": "Closed"
}
```

Options from another resource:
```json
"type": "select",
"resource": "categories"
```

In the admin, a chosen record is one click away for users with the `view-<resource>` feature: the view page shows its label as a link to that record's view page, and the edit form puts a small open button beside the select once a record is chosen (single selects).

Admin overview filters are opt-in for `select` and `boolean` fields:

```json
"status": {
  "type": "select",
  "options": { "active": "Active", "closed": "Closed" },
  "admin_filter": { "default": "active" }
},
"published": {
  "type": "boolean",
  "admin_col": false,
  "admin_filter": true
}
```

Filters compare raw stored values while displaying configured option or related
resource labels. Multi-value selects match when the record contains the selected
value. Multiple filters combine with AND logic and continue to work with search,
sorting, and pagination. Selections persist in the URL as
`filter[field]=value`. An absent parameter uses the configured default; an empty
parameter explicitly selects **All**. Invalid URL values normalize to **All**.

**Location picker fields:**

Use `location-picker` when editors should choose coordinates on a map instead
of typing them. The picker field stores latitude in its own field and updates a
separate numeric longitude field named by `longitude_field`. Hide the companion
field with `wrapper_class: "hidden"` so the editor sees one atomic control while
the resource retains simple scalar coordinates:

```json
"location_lat": {
  "name": "Location",
  "type": "location-picker",
  "longitude_field": "location_lng",
  "required": true,
  "admin_col": false
},
"location_lng": {
  "name": "Longitude",
  "type": "number",
  "required": true,
  "min": -180,
  "max": 180,
  "wrapper_class": "hidden",
  "admin_col": false
}
```

### Root-level .meta configuration

| Key | Description |
|---|---|
| `sort` | Default sort (`field`, `flags`: `string`/`numeric`, `order`: `asc`/`desc`) |
| `validate` | Validation rules (e.g. `natural-short-text`) |
| `languages` | Enabled languages for this resource |
| `ai_prompts` | Per-field AI translation instructions |
| `name` | Object with optional `singular` and `plural` labels used by `[#resource-name#]`, admin headings, and Nimbly-bar resource entries. Labels fall back to names derived from the resource ID. Example: `{"singular": "Member", "plural": "Members"}`. |
| `nimblybar` | Boolean controlling whether the resource appears in the Nimbly-bar Resources menu. Regular resources are visible by default; `users` and `roles` are hidden by default. Set `true` to include or `false` to hide explicitly. The current user still needs `view-<resource>`. |
| `admin_view` | `"documents"` replaces the admin overview table with the document explorer: a category list, a list view with sortable columns (type, title, size, created, modified) and a grid view with previews and a sort menu, drag-and-drop upload of several files at once, and drag-and-drop ordering. It uses the resource's own fields: the first `file` field holds the document, the first `select` field with `admin_filter` is the category, and a `number` field named in `sort.field` keeps the manual order. Categories can be managed in the sidebar: kept as `options` with `editable_options: true` they can be added, renamed (double-click), dragged into order and removed when empty; kept as records of a category resource (`select` with `resource`) they can be added and dragged into order (the category resource needs a `number` sort field), and the sidebar links to their admin list. Add, edit, history and import stay the same. Dropping files needs `create-<resource>` and `create-files`. Covers can be made from the documents themselves with `job:document-cover` in `events` (see Resource lifecycle events). |
| `private_files` | Boolean. `true` keeps the files in this resource's `file` fields private: `/download`, `/img` and `/video` serve them only to users with `view-<resource>`, and answer 404 to everyone else. Their thumbnails are cached outside the public thumbnail folder, and the Media Library leaves them out. Index the file field when the resource is large. Files of other resources stay public. |
| `actions` | Object with optional `view_url` and `url` keys. `view_url` overrides the generic admin View action (default `/nb-admin/{resource}/{uuid}?view=1`); `url` adds the separate “View on site” action. Both support `[#record.<field>#]` substitutions. Example: `{"view_url": "/review/?id=[#record.uuid#]", "url": "[#base-url#]/articles/[#record.title_slug#]"}`. |
| `events` | Resource lifecycle event declarations. Supported keys: `create`, `update`, `delete`. Values are arrays of named events or `job:<type>` queue entries. See below. |
| `splitdir` | Boolean. When `true`, records are stored in a two-level subdirectory tree by UUID prefix for filesystem performance at scale (> ~10,000 records). See API > Scalability. |
| `index` | Array of field names to index. Creates fast lookup paths for those fields. See Indexes below. |
| `groups` | Sections for the admin view and forms: `{"<key>": {"name": "...", "collapsed": true, "summary": ["<field>"]}}`, joined by fields with `"group": "<key>"`. See Field groups. |
| `upsert` | Boolean. When `true`, `data_update()` (and therefore `PUT /api/v1/{resource}/{uuid}`) creates a missing record instead of failing. Use only for key-value-style resources where "record may not exist yet" is the normal, expected state (e.g. core's `.config`, used for per-page settings) — not for regular content resources, where updating a non-existent record should stay an error. |
| `self_edit` | `users` only. Comma-separated fields a user may save on their own record through `PUT /api/v1/users/{uuid}`. Default: `name`. Anyone who may edit users (`edit-users`, `manage-users`, admin) saves every field. |
| `hidden` | Comma-separated fields the API never returns: not in a list, a single record, the answer to a create or update, or an export. They are still stored and saved as usual; read them in PHP with `data_read()`. Fields named in `encrypt` are always hidden. For `users`, `password`, `salt`, `api`, `password_reset_token` and `change_email_token` are hidden by core, whatever the `.meta` says. |
| `owner_field` | Field name, for personal records: `"owner_field": "user_id"`. The API stores the requesting user's uuid in that field on every create and update, lists only that user's records, answers 404 for anyone else's, and refuses bulk update, bulk delete, import, export and field options. This holds for everyone, admins included, and whatever the role allows. `unique` then means unique per owner, `private_files` are served to the owner only, and the site's agents leave the resource alone. Code that uses `data_read()` sees every record: filter it yourself. |
| `keep_shortcodes` | Boolean. By default a shortcode tag in a value that is written to a record is stored as text (`[#` and `#]` become HTML entities), whoever writes it: the API, an import, an agent, a form handler or `data_create()` / `data_update()` in a library. It then displays as typed and is never run when the value is printed inside another shortcode. Values a record already holds and the `.meta` itself are not touched. Set `true` only for a resource that no template prints and that must hold its text exactly as written; core does so for the job queue and the agent's own records. |
| `history` | Boolean. Whether changes to the resource's records are kept, see Record history below. Default: on for regular resources and `users`, off for hidden resources other than `.content`, `.config` and `.navigation`. |
| `sitemap` | Lazy sitemap declaration. `url` is a string or language-keyed URL template; optional `published` names a publication field and optional `each` names one array field to expand. Rendering exposes `record`, `language`, and `sitemap_item`. |

### Resource lifecycle events

Nimbly uses `.meta` event declarations for resource lifecycle side effects. A resource can declare what should happen after a record is created, updated, or deleted:

```json
{
  "events": {
    "create": ["job:application-email-created"],
    "update": ["application-updated"],
    "delete": ["application-deleted"]
  }
}
```

Event payloads are intentionally small:

```php
[
    'action' => 'create',
    'resource' => 'membership-applications',
    'uuid' => 'record-uuid',
    'data' => $record_data, // available for create/update/delete when already loaded
]
```

Plain event names are dispatched to module libraries by convention:

```text
ext/modules/member/lib/application-updated.php
function application_updated($event) {}
```

Entries prefixed with `job:` enqueue a `.jobs` record instead of running work inline:

```json
"events": {
  "create": ["job:application-email-created"]
}
```

Core setup creates the `.jobs` resource. `job_enqueue()` also creates it lazily if an older install does not have it yet.

Run queued jobs from CLI:

```bash
php core/cli/nimbly.php jobs:run
```

By default, `jobs:run` processes one eligible job. Pass an explicit limit only for catch-up runs:

```bash
php core/cli/nimbly.php jobs:run 25
```

Job handlers are module-discovered by convention:

```text
ext/modules/member/lib/application-email-created.php
function application_email_created_job($job) {}
```

The queue stores intent and payload, not shell commands. Handlers may send email, call APIs, or perform other side effects.

Core ships one job for use in a `.meta`: `job:document-cover`. On create and update it gives the record a cover image made from the first page of its document: the first `file` field is the document and the first `image` field receives the cover (the same fields the document explorer uses, see `admin_view`). PDFs are read directly; office and text files (doc, docx, odt, rtf, txt, md, xls, xlsx, ods, csv, ppt, pptx, odp) go through LibreOffice, which must be installed on the server. Other files get no cover. An empty cover, or one made from an earlier file, is replaced; a cover someone picked by hand stays. When LibreOffice is busy the job fails and is tried again. Code: `core/modules/admin/lib/document-cover.php`.

```json
"events": {
  "create": ["job:document-cover"],
  "update": ["job:document-cover"]
}
```

### Record ids

`generate_uuid()` (`core/lib/util.php`) gives every record 80 random bits in base 36, up to 16 characters (`1ztuvo56o5vze6t0`): unique within Nimbly, not an RFC 4122 UUID. The id is the file name and never changes, so a record keeps its id across development, staging, production, Git, exports and imports, and `select` references stay valid wherever data moves; there are no auto-increment numbers to renumber. A create with an existing id answers `RESOURCE_EXISTS`. A caller may set its own id (`POST /api/v1/<resource>/<id>`). Public URLs use an indexed slug, not the id.

### Field groups

A long record reads better in sections. A field joins a section with `"group": "<key>"`; the root `groups` map names each section and can start it collapsed:

```json
"fields": {
  "name": {"type": "text", "name": "Name"},
  "city": {"type": "text", "name": "City", "group": "contact"},
  "winback_ok": {"type": "boolean", "name": "Winback approved", "group": "reminders"},
  "reminder_30d_sent": {"type": "date", "name": "30-day reminder sent", "group": "reminders"}
},
"groups": {
  "contact": {"name": "Contact"},
  "reminders": {"name": "Membership reminders", "collapsed": true}
}
```

The admin record view and the add and edit forms (`build_form()`, so also `[#build-form resource=...#]`) show each group as a section that opens and closes. A group sits where its first field is and gathers all its fields there; fields without a group keep their place. Without a `groups` entry the section is named from its key and starts open. A collapsed section still starts open in a form when one of its fields is `required`. Grouping changes only the layout: the fields stay ordinary fields for validation, the API, history and the overview table, and everyone who may edit the record can edit them. The layout comes from `field_groups_layout()` in `core/lib/field-groups.php`.

A section title also says what is inside, so a closed section rarely needs opening. When none of its fields is filled it reads "Contact · Empty" (a switch that is off counts as empty). With `"summary": ["<field>", ...]` on the group, the title shows the first of those fields that is filled, as "Field name: value"; a switch that is on shows its name only. List the fields in order of importance:

```json
"groups": {
  "deceased": {"name": "Deceased", "collapsed": true, "summary": ["deceased_on", "deceased"]},
  "reminders": {"name": "Membership reminders", "collapsed": true, "summary": ["reminder_expired_sent", "reminder_7d_sent", "reminder_30d_sent"]}
}
```

gives "Deceased · Deceased on: 2024-03-11" or "Membership reminders · Expired notice sent: 2026-05-12". In the edit form the title shows the record as it was loaded. The Record section shows the date of the last change. See `field_groups_summary()`.

Use it for fields people rarely need, such as flags a job sets or data kept from an old system: they stay editable, so a mistake can be corrected, and history shows who changed what.

`group_start` / `group_end` (see Forms > Grouping fields) is something else: a heading inside a public form definition file, not a resource `.meta`.

### System fields (auto-managed)

Every record automatically has: `uuid`, `_created`, `_modified`, `_created_by`, `_modified_by`. Never define these in `.meta`. The admin record view shows them in a collapsed **Record** section at the bottom, with the author's email for a user and `System` for writes by no one logged in (jobs, the command line, public sign-ups).

### Hidden resources

Resources whose names begin with `.` are hidden from the admin data management UI by default (Unix hidden-file convention). They remain fully accessible via the data library and API.

Built-in hidden resources: `.config`, `.content`, `.routes`, `.i18n`, `.jobs`, `.state`.

Custom hidden resources follow the same convention — name them with a leading dot to keep them out of the admin overview.

### Indexes

Indexes allow fast lookup of records by a field value without scanning the entire resource. This is the standard way to resolve a slug from a URL to a record UUID.

#### Enabling indexes

Add an `index` array to `.meta` listing the field names to index:

```json
{
  "fields": {
    "title": { "name": "Title", "type": "text", "required": true },
    "title_slug": { "name": "URL slug", "type": "slug", "source": "title" }
  },
  "index": ["title_slug"]
}
```

Every time a record is written (`data_create` / `data_update`), the index is updated automatically.

#### How indexes are stored

For each indexed field, Nimbly creates an empty file at:

```
ext/data/<resource>/.index/<field_name>/<md5(field_value)>/<record_uuid>
```

For example, an article with `title_slug = "my-article"` and `uuid = "abc123"` would create:

```
ext/data/articles/.index/title_slug/1a79a4d60de6718e8e5b326e338ae533/abc123
```

The file is empty — its presence is the index entry. Storing under `.index/` keeps indexes separate from record files and ensures they are naturally skipped by directory scans (which skip dot-prefixed entries).

#### With splitdir

When `splitdir: true` is also set, index directories follow the same two-level split:

```
ext/data/<resource>/.index/<field_name>/<aa>/<bb>/<md5(value)>/<record_uuid>
```

The data library handles this transparently — same API regardless of whether `splitdir` is set.

#### Looking up a record by slug (route.inc pattern)

```php
<?php

$parts = router_match(__FILE__);
if ($parts === false || count($parts) !== 1) {
    return;
}

load_libraries(['data', 'util']);

$records = data_read_index('articles', 'title_slug', md5_uuid($parts[0]));
if (empty($records)) {
    return;
}

$record = reset($records);
set_variable_dot('record', $record);
router_accept();
```

`data_read_index($resource, $index_name, $index_uuid)` returns an associative array of `uuid => record` for all records matching the indexed value. For slug lookups this is always one record.

#### Rebuilding indexes

If you add `index` to an existing resource's `.meta`, existing records won't have index entries yet. Rebuild them with:

```bash
php core/cli/nimbly.php index:rebuild
# prompts — lists all indexed resources and asks you to choose

php core/cli/nimbly.php index:rebuild articles
# direct — reindexes the 'articles' resource immediately
```

The command is idempotent — safe to run multiple times. `reindex` still exists
as a legacy alias, but new documentation and scripts should use
`index:rebuild`.

### Record history

Every create, update and delete of a record by a logged-in user, an API user or the chat agent is kept: the record as it was before the change, who made the change, when, which fields changed, and for the chat agent the id of its run. A save that changes nothing is not kept, and neither is what the site writes by itself (scheduled tasks, webhooks, forms posted by visitors), except on `users`: every change to an account is kept, whoever makes it, so a helpdesk can tell a member when their password or email changed and how. A password reset or email confirmation through its link names the user; a reset request names nobody. Emptying or removing a resource keeps every record it held.

Signing in and out is not a record change. Each security event goes to two places, through `security_log($event, $context)` in `core/lib/log.php`:

- **The request archive**, with the time, account uuid, IP address and browser, in a daily file of its own: `raw/YYYY/YYYY-MM-DD.auth.log.gz.enc` next to the request log (see Request statistics). It is encrypted with `STATS_KEY`, has no clear button, and holds the record of who came in. Read a day with `./nimbly stats:raw YYYY-MM-DD --auth`. Each request line written while signed in also carries the account (`uid`), so a session's pages can be tied to an account.
- **The system log** (`ext/data/.tmp/logs/system.log`, shown at `/nb-admin/syslog`), with the event and account only, never the address or browser:

```
event=login.success {"user_uuid":"…","method":"password"}
event=login.failed  {"reason":"wrong_password","user_uuid":"…","method":"password"}
event=logout        {"user_uuid":"…"}
```

`method` is `password` for the login form, `api_token` for `/api/v1/auth/token`, and `direct` for `persist_oauth_login()`: a sign-in without a password, such as single sign-on or a signed-in user switching to another account. For `direct`, `by_user_uuid` names the account that was signed in before. `reason` on a failure is one of `unknown_account` (no uuid, and the typed email is not logged), `wrong_password`, `locked` (too many wrong passwords from that address), `no_password`, `no_roles` or `no_api_access`. A session that ends by idle expiry leaves no `logout` line. Where request statistics are off (`dev` by default), only the system log line is written.

The events:

| Event | When | Extra fields |
|---|---|---|
| `login.success`, `login.failed`, `logout` | Sign-in, failed sign-in, sign-out | `method`, `reason`, `by_user_uuid` |
| `data.export` | An export of a resource (`?export=` or `/export`) | `resource`, `format`, `count` |
| `data.import` | A finished import into a resource | `resource`, `count` (records imported) |
| `account.created`, `account.deleted` | A user account is added or removed, however it happens | `record_uuid`, `to` / `from` (roles) |
| `account.roles_changed` | Roles of an account change | `record_uuid`, `from`, `to` |
| `account.api_access_changed` | The API access switch of an account changes | `record_uuid`, `from`, `to` (`on`/`off`) |

`user_uuid` is the signed-in account that acted; changes made from the command line carry `method: cli` and no address. The account events come from the data layer, so they hold for the admin, the API, imports, scripts and the chat agent alike.

The system log is never deleted at once. **Clear** in `/nb-admin/syslog` moves it aside as `system.log.1` and writes `event=system_log.cleared` with the account that cleared it. The daily `log:rotate` task does the same once the log passes 5 MB. The ten newest rotated logs are kept.

In the admin:

- The action panel beside a record shows its latest changes; a record without changes says so. The block appears wherever a screen renders `[#resource-record-actions#]`. A resource adds its own entries to the panel: see Record actions.
- `/nb-admin/<resource>/<uuid>/history` lists every change of one record with the fields it touched. **Restore** puts the record back as it was before that change: the whole record is replaced, except the fields `.meta` lists under `encrypt` and their `salt`, which stay as they are now so an earlier password never works again. The restore is itself a change in the list. **Clear history** removes the earlier versions of the record for good.
- `/nb-admin/<resource>/history`, linked from the resource overview, lists the latest 500 changes of the whole resource, with search and a filter for deleted records. A deleted record can be restored there, or removed for good with **Delete permanently**; **Empty** does that for all deleted records of the resource.

The dashboard's data panel has a **History** link per resource, and under it the history of what has no resource screen: page text edited on the page (`.content`), page settings (`.config`) and menus (`.navigation`).

The pages need `edit-<resource>`; removing for good needs `delete-<resource>`. The two routes are dynamic: `system:setup` registers them for a new site and `system:repair` for an existing one.

History is stored under `ext/data/.state/.history/<resource>/<uuid>/`, outside Git, so it is not part of a deploy or of `ext:sync`. Changes older than 90 days are removed by the mandatory `history-prune` task. A deleted record therefore stays on disk for up to 90 days unless someone deletes it permanently; set `"history": false` in the `.meta` of a resource whose deleted records must always be gone at once.

`history` in `.meta` turns it on or off for one resource. Without it, regular resources and `users` keep history; hidden resources do not, except `.content`, `.config` and `.navigation`.

Writes that are upkeep rather than a change go through `data_without_history(fn() => ...)`: core uses it for an API token and for a password re-hashed at login. A write that a link proves to be the user's own goes through `data_as($email, fn() => ...)`, so the history names that user.

In PHP (`load_library('history')`): `history_list($resource, $uuid)`, `history_resource_list($resource)`, `history_deleted($resource)`, `history_restore($resource, $uuid, $id)`, `history_forget($resource, $uuid)`.

### Record actions (the action panel)

The admin record screens (add, edit and view) have a panel beside the form, rendered by `[#resource-record-actions#]`. Core puts the record's history there, and for users the API access switch (admins, or a role with the `grant-api-access` feature). A resource adds its own entries with `record_actions` in its `.meta`:

```json
"record_actions": [
  {"template": "wish-moderate-actions", "scope": "view,edit", "feature": "edit-wishes"}
]
```

| Key | Meaning |
|---|---|
| `template` | the template to render (lowercase, digits and dashes); a template that is missing or renders nothing adds nothing |
| `scope` | `add`, `edit`, `view`, or several separated by commas; default `edit` |
| `feature` | shown only to users with this feature; default everyone who sees the screen |

The template runs with the record's `uuid` and the entry itself as `record_action.*`, so extra keys in the entry reach the template. What the record holds is read by a small shortcode in the module's `lib/` that sets variables (`[#proposal-actions [#get uuid#]#]` sets `proposal_action.*`); `[#if#]` then decides what shows. A link or download is a plain `<a>` with `[#btn-class-secondary#]`.

An action that changes the record calls the API from the page with `nb.api`, which uses the signed-in user's session and permissions, so no route or handler is needed. Example: approve or reject a wish while it is pending.

```text
ext/data/wishes/.meta                   "record_actions": [{"template": "wish-moderate-actions", "scope": "view,edit", "feature": "edit-wishes"}]
ext/modules/wishes/lib/wish-actions.php wish_actions_sc(): sets wish_action.uuid and wish_action.status
ext/tpl/wish-moderate-actions/index.tpl [#wish-actions [#get uuid#]#]
                                        [#if wish_action.status=pending tpl=wish-moderate-buttons#]
```

```html
<!-- ext/tpl/wish-moderate-buttons/index.tpl -->
<div class="flex flex-col gap-2" x-data="{ busy: false, async decide(status) {
        this.busy = true;
        const r = await nb.api.put(nb.base_url + '/api/v1/wishes/[#get wish_action.uuid#]', { status });
        r && r.success ? location.reload() : this.busy = false;
    } }">
    <button type="button" class="btn btn-success w-full" :disabled="busy" @click="decide('approved')">[#text Approve#]</button>
    <button type="button" class="btn btn-error btn-outline w-full" :disabled="busy" @click="decide('rejected')">[#text Reject#]</button>
</div>
```

`PUT` changes only the fields it sends, and the change is kept in the record's history like a save in the form.

### Data caching

The data library automatically caches all query results in `ext/data/.tmp/cache/`. The cache is invalidated when a record in the queried resource is saved, added or removed, by the site, the API, Git or `ext:sync`, and when its `.meta` is edited. No manual cache management is needed for any of those.

One case is not seen: a record file edited in place by hand (an editor that writes into the existing file). A cached list shows the old values until the next write to that resource. Clear the cache after such an edit:

```bash
./nimbly data:cache:clear
```

The admin dashboard has the same action, `Clear data cache`.

---

### When not to create a resource

Creating a resource for everything is an anti-pattern. Every resource adds an admin screen, API endpoints, permissions, history and an `ext/data/` folder that editors and developers have to understand. A resource is for records that grow or change over time, have their own page, are filtered or searched, or are referenced by other records. The rest is page content:

- A fixed set of items on one page (team members, partner logos, values, steps, a timeline) is inline-editable page text in `.content.<page>`, with numbered fields such as `member_1_name` or `partner_1`.
- A file that a page offers, such as a brochure PDF, is a field in its page settings: a `page-settings-fields.tpl` next to the route with `[#render-field def="{'type':'file','name':'Download'}" name=download store=settings source=page_settings#]`, read on the page as `page_settings.download`. A file that belongs to a record is a file field on that record.
- A link between records that nothing displays is not a field, and never a resource of its own.
- Data that belongs to an existing record is a field on that resource, not a resource of its own. A partner's logo is a `logo` field on `partners`, never a `partner_logos` resource. Several logos are one `gallery` field, and several linked records are one `select` field with `"multi": true`. Neither needs a coupling resource. Records are flexible JSON, not database tables: don't design join tables, lookup tables or normalised schemas the way a relational database would need them.

Before adding `ext/data/<name>/.meta`, check that the data passes this test. A small, fixed list is never enough reason on its own.

### Resource conventions (required)

These rules are mandatory for all resources unless explicitly stated otherwise.

**Always include:**
- `"required": true` on all name/title fields
- `published` boolean field on content resources
- `sort_order` field + `sort` config on resources whose order is set by hand
- `"admin_col": false` on images, html, urls, large text, and technical fields like sort_order

**Always consider:**
- Does this resource need a `published` field?
- Does ordering matter? Add `sort_order` + `sort`
- Is this linked from a URL? Add a slug field and list it in `index`
- Does any field need to be unique? Add it to `unique`; a unique field is indexed by itself
- Does the admin overview need a specific column order? Use `admin_columns`, including `_modified` and `_created` when useful
- Does content need to be translated? Add `languages` and `i18n` per field
- Can this be smaller while still fully solving the current requirement?
- Can existing system metadata or a single field index solve this without extra custom fields?

**Admin visibility — fields to hide by default:**
- images
- html content
- urls
- large text fields
- sort_order and other technical fields

### Production-ready .meta examples

#### Example A: Partners (list with sorting)

```json
{
  "fields": {
    "title": {
      "name": "Partner name",
      "type": "text",
      "required": true
    },
    "published": {
      "name": "Published",
      "type": "boolean"
    },
    "logo": {
      "name": "Logo",
      "type": "image",
      "admin_col": false
    },
    "website": {
      "name": "Website",
      "type": "url",
      "admin_col": false
    },
    "sort_order": {
      "name": "Sort order",
      "type": "text",
      "admin_col": false
    }
  },
  "sort": {
    "field": "sort_order",
    "flags": "numeric",
    "order": "asc"
  }
}
```

#### Example B: Articles (content with date sorting)

```json
{
  "fields": {
    "title": {
      "name": "Title",
      "type": "text",
      "required": true
    },
    "published": {
      "name": "Published",
      "type": "boolean"
    },
    "featured": {
      "name": "Featured",
      "type": "boolean"
    },
    "date": {
      "name": "Date",
      "type": "date"
    },
    "main_img": {
      "name": "Image",
      "type": "image",
      "admin_col": false
    },
    "intro": {
      "name": "Intro",
      "type": "html",
      "buttons": "bold,italic",
      "admin_col": false
    },
    "main_text": {
      "name": "Main text",
      "type": "html",
      "buttons": "h2,h3,h4,bold,italic,orderedlist,unorderedlist,quote,anchor",
      "media": true,
      "media_sizes": "sm-90,md-70,lg-60,xl-50,xxl-40",
      "admin_col": false
    }
  },
  "sort": {
    "field": "date",
    "flags": "string",
    "order": "desc"
  }
}
```

#### Example C: Admin overview columns

Use `admin_columns` to control the admin table column order. This can include built-in system columns `_modified` and `_created`.

```json
{
  "admin_columns": ["email", "_modified", "_created"],
  "sort": {
    "field": "_modified",
    "flags": "numeric",
    "order": "desc"
  }
}
```

### Validation checklist before outputting a resource schema

- [ ] All name/title fields have `"required": true`
- [ ] HTML fields have `buttons` configured (simple or rich)
- [ ] HTML fields with `media: true` have `media_sizes`
- [ ] `admin_col: false` is set on images, html, urls, large text, sort_order
- [ ] List resources have `sort_order` field and `sort` config
- [ ] Content resources have a `published` boolean
- [ ] No system fields defined (`uuid`, `_created`, etc.)

---

## 5. Multi-language (i18n)

Nimbly supports multi-language systems out of the box. Languages are handled at three levels: site configuration, routing, and data.

### Step 1 — Define site languages

`ext/data/.config/site`:
```json
{
  "languages": ["en", "nl"]
}
```

Rules:
- Required for all multi-language setups
- Only 2-letter language codes
- First language is the fallback

### Step 2 — Set up language routing

Each language gets its own URL prefix: `/en/`, `/nl/`

Redirect root to the detected language in `ext/uri/index.tpl`:
```
[#redirect [#detect-language#]#]
```

Language detection order:
1. URL prefix (`/en/`, `/nl/`)
2. User preference (`?lang=en`)
3. Domain TLD (`.en`, `.nl`)
4. Browser language header
5. Fallback — first language in site config

Once a user is inside a language scope, it persists automatically across navigation.

### Step 3 — Configure resources for translation

Core uses field-level i18n. Add `languages` to every resource `.meta`
that stores translated values in the same record:

```json
"languages": ["en", "nl"]
```

Mark translatable fields with `i18n: true`:

```json
"title": {
  "type": "text",
  "required": true,
  "i18n": true
},
"intro": {
  "type": "html",
  "buttons": "bold,italic",
  "admin_col": false,
  "i18n": true
}
```

Fields without `i18n: true` are shared across all languages. Most technical
fields should stay shared, but `i18n: true` is valid for any field whose value
intentionally differs per language, such as a language-specific image,
visibility flag, sort order, or date.

### Old record-level i18n vs new field-level i18n

Older Nimbly projects may still use record-level i18n:

- Resource `.meta` has `translations`, not `languages`
- Each record has a scalar `lang` field
- Each language is a separate record
- Records are linked through a `translations` object in the record data

Core's field-level i18n is different:

- Resource `.meta` has `languages`
- Individual fields opt in with `"i18n": true`
- One record stores all language values for that field
- Translated field values are objects such as `{ "nl": "Titel", "en": "Title" }`

Both models can use `/nl/` and `/en/` routes. The difference is the data shape
and admin behavior, not the public URL shape.

Do not add `.meta.languages` to an old record-level resource just because the
site has multiple languages. That opts the admin into the 1.1 field-level data
shape and can corrupt editing workflows unless the existing records are being
intentionally migrated to `{nl,en,...}` field objects.

### Step 4 — Add static text translations

Use `[#text Key#]` for UI labels in templates. Keys use underscores for spaces.

Create translation files per language:

`ext/data/.i18n/text.en.po`:
```po
msgid "Search"
msgstr "Search"

msgid "Read_more"
msgstr "Read more"
```

`ext/data/.i18n/text.nl.po`:
```po
msgid "Search"
msgstr "Zoeken"

msgid "Read_more"
msgstr "Lees meer"
```

Build the merged base file after changes:
```bash
./nimbly build
```

### Step 5 — Templates per language

Languages are not just translations of the same site — each language can have its own templates, routing, and structure. They are effectively separate sites under `/en/`, `/nl/`, etc.

```
ext/uri/en/index.tpl      → /en/
ext/uri/en/about/index.tpl → /en/about/
ext/uri/nl/index.tpl      → /nl/
ext/uri/nl/about/index.tpl → /nl/about/
```

When structure is shared across languages, extract it into a reusable template:

`ext/uri/nl/about/main.tpl`:
```
[#about-main#]
```

`ext/tpl/about-main/index.tpl`:
```html
<h1>[#text About#]</h1>
<p>[#text About_intro#]</p>
```

### AI-assisted translation

Fields can define translation instructions using `ai_prompts`. The admin uses these to guide AI translation.

Structure:
```json
"ai_prompts": {
  "_all": [...],   → shared context for all languages
  "en": [...],     → English-specific instructions
  "nl": [...]      → Dutch-specific instructions
}
```

**For text fields:**
```json
"title": {
  "type": "text",
  "i18n": true,
  "ai_prompts": {
    "_all": ["Your style is accurate and professional."],
    "en": ["You translate to English."],
    "nl": ["You translate to Dutch."]
  }
}
```

**For HTML fields — strict rules apply:**

HTML fields require explicit instructions to preserve structure. Always include all of the following in `_all`:

```json
"main_text": {
  "type": "html",
  "i18n": true,
  "ai_prompts": {
    "_all": [
      "The input and output are in HTML, properly escaped for safe use in an HTML editor.",
      "You preserve existing HTML structures including images, lists, links and other tags as much as possible.",
      "You do not introduce raw < or > characters in your output, but use &lt; and &gt;.",
      "Your style is accurate and professional."
    ],
    "en": ["You translate to English."],
    "nl": ["You translate to Dutch."]
  }
}
```

Rules for HTML translation:
- Always include the HTML safety instructions in `_all`
- Always preserve images, links, lists, and formatting tags
- Never allow the model to simplify or restructure the HTML

### i18n rules for AI agents

- Always define `languages` in both site config and resource `.meta`
- Always use 2-letter language codes, consistently everywhere
- Add `"i18n": true` only when the field value should intentionally differ per language
- Never hand-translate slug fields or UUIDs. I18n slug fields are valid when
  they are generated from i18n source fields.
- Keep resource structure identical across languages
- Use `[#text#]` for UI labels; use `i18n` fields for structured content
- Always include HTML safety instructions in `ai_prompts._all` for html fields

---

## 6. Routing

### Subdomain folders

A subdomain is part of the site, not a separate installation. Its routes live in a folder named after it:

```text
ext/uri/(subdomain-docs)/index.tpl             → docs.example.com/
ext/uri/(subdomain-docs)/guide/index.tpl       → docs.example.com/guide
ext/uri/(subdomain-docs)/nl/index.tpl          → docs.example.com/nl
ext/uri/(subdomain-docs)/article/(slug)/       → docs.example.com/article/my-post
```

The name is the first label of the request host, so `docs.localhost` reaches the same folder during development. There is nothing to configure; point the subdomain at the same document root.

- The folder is looked up first. What it does not have (admin, API, login, media) comes from the site's normal routes.
- The request URI stays what the visitor asked for. Links, language detection and canonical URLs need no translation: write `[#base-url#]/guide`.
- A dynamic route is written like any other; `router_match(__FILE__)` leaves the subdomain folder out, and the route only answers on its own subdomain.
- The folder is not reachable as a path on any host, and its pages are left out of the main sitemap. The subdomain has its own `sitemap.xml` with its static pages.
- Templates in `ext/tpl/`, resources, users and the admin are shared with the main site.
- The login is shared too: on a site with subdomain folders the session cookie is set for the main domain, so it also reaches its subdomains. A single-label host such as `localhost` keeps one login per host.
- Link between the site and its subdomains with `[#subdomain-url docs#]/guide` (the `docs` subdomain) and `[#subdomain-url#]/contact` (the main site); both work from either side and on a local host name.
- A site served from a subfolder, such as a shared staging host (`staging.example.com/site/`), has no host its subdomains can hang off, and its subdomain folders are not reachable there. Set `SUBDOMAIN_HOST=example.com` in that environment's `.env` and `[#subdomain-url docs#]` links to `https://docs.example.com` instead.
- A page from the site's normal routes that is reached on a subdomain (the fallback above) keeps the main site as its canonical address, so search engines see one address per page.

### Localized route URLs

Add `i18n-url.json` beside a route's `index.tpl` or `route.inc` to declare the
equivalent URL for each configured language. Values are installation-relative
and may use normal Nimbly shortcodes:

```json
{
  "nl": "nl/artikel/[#get record.title_slug lang=nl#]/",
  "en": "en/article/[#get record.title_slug lang=en#]/"
}
```

`[#i18n-url en#]` resolves the English URL. `(home)` resolves to the language
homepage and `(hide)` makes that language unavailable. A route may override a
mapping for the current request with `[#set i18n-url.en="en/special-page/"#]`.
When no mapping exists, `.config.site.lang_switch_fallback` accepts `home`
(the default), `hide`, or `disabled`.

`[#language-switch#]` renders all languages in `.config.site.languages`. Apps
may override that template to provide a menu or dropdown while retaining the
core URL resolution behavior.

Translated routes that render the same author-managed page can set a shared
page and content key before `[#html#]`, for example
`[#set page-content-key=about#]`. Both `.config` page settings and `.content`
fields then resolve through that key instead of creating language-route copies.

Routes are `.tpl` files in `ext/uri/`. The folder structure maps directly to the URL.

Dynamic URL segments use parentheses:

```
ext/uri/blog/(slug)/index.tpl     → /blog/<anything>/
ext/uri/user/(id)/index.tpl       → /user/<anything>/
```

Dynamic routes are not registered from the folder structure alone. If the route contains a `(param)` segment, add a matching `.routes` record or run `php core/cli/nimbly.php routes:sync` after creating the route files. Static routes do not need `.routes` records.

### Route-scoped JavaScript

If a route folder contains an `index.js` file, it is automatically loaded by the HTML template for that route only. Use this for JavaScript that is specific to a single page and should not be part of the global bundle.

```
ext/uri/dashboard/index.tpl
ext/uri/dashboard/index.js     ← auto-loaded on /dashboard/ only
```

---

## 7. CLI

Nimbly ships a CLI at `core/cli/nimbly.php`. The root `./nimbly` launcher is the preferred way to invoke it:

```bash
./nimbly init
./nimbly up
./nimbly deps
./nimbly build
./nimbly watch
./nimbly test:run
./nimbly user:create
./nimbly module:install <name>
```

`./nimbly init [repository]` accepts an optional application repository to clone
into `ext/`. The argument takes precedence over `EXT_REPO`; without either,
`init` asks interactively. Existing `ext/` files are kept. Extra arguments and
unknown options are rejected before setup. The repository argument also works
with `./nimbly --docker init <repository>`.

`init`, `deps`, `build`, and `watch` use npm internally. PHP-backed commands use host PHP when available and fall back to Docker automatically. Explicit variants are also available:

```bash
php core/cli/nimbly.php system:setup   # require host PHP
./nimbly --docker system:setup         # force Docker Compose
```

Equivalent direct invocations:

```bash
php core/cli/nimbly.php system:setup
php core/cli/nimbly.php user:create
php core/cli/nimbly.php module:install <name>
php core/cli/nimbly.php routes:sync
php core/cli/nimbly.php index:rebuild [resource]
php core/cli/nimbly.php data:cache:clear
php core/cli/nimbly.php user:email-index:rebuild
php core/cli/nimbly.php system:repair
php core/cli/nimbly.php help
```

### Documentation lookup

The documentation commands are read-only and read only the local `NIMBLY.md`.
Use them to load the smallest useful reference section while working:

```bash
./nimbly docs:list
./nimbly docs:section "Template Syntax"
./nimbly docs:section "Template Syntax > Route templates"
./nimbly docs:search "router_accept"
```

Matching is case-insensitive. A section path may identify a nested heading; a
heading name without a path must resolve uniquely. Missing and ambiguous
sections return an error.

### Commands

`./nimbly help` lists the commands. `./nimbly <command> --help` (or `-h`) prints what one command does and takes, without running it.

#### `system:setup`
Sets up the local system. Safe to re-run — existing files and records are never overwritten.

What it does:
- Creates `.env` with `APP_ENV`, a generated `PEPPER`, and `BASE_PATH` only for subdirectory installs
- Generates `.htaccess` from template
- Generates `.user.ini` from template for PHP-FPM runtime settings
- Creates the `ext/` directory scaffold (`data/`, `static/`, `lib/`, `modules/`, `tpl/`, `uri/`, temp dirs)
- Gives a site without any page a first home page (`ext/uri/index.tpl` and `main.tpl`): a short, editable page that shows where pages, content and data live, with one example resource (`ext/data/messages/.meta`) and one form that saves to it (`ext/uri/message.json`), closed to visitors. It is yours to change or remove; a site that already has a route is left alone
- Creates `.config/site`, the `.content` resource, core `.routes` records, and default roles (`admin`, `editor`)
- Creates the `users` resource and an initial admin user

Prompts: **Site name**, **Admin email**, **Admin password**. Steps that are already complete are skipped silently.

**Non-interactive (CI/CD):** Set environment variables to skip all prompts:

| Variable | Description |
|---|---|
| `APP_ENV` | Environment label (`prod`, `stage`, `dev`; default `dev`) |
| `BASE_PATH` | Optional URL base path for subdirectory installs, e.g. `/mysite/`; omit for root installs |
| `PEPPER` | Encryption pepper — set to reuse an existing value; omit to auto-generate |
| `EXT_REPO` | Git remote URL for the ext repo (written to `ext/readme.md`) |
| `SITE_NAME` | Site name written to `.config/site` |
| `SITE_LANGUAGE` | Validated lowercase two-letter primary language for a new site (default `en`) |
| `ADMIN_EMAIL` | Initial admin user email |
| `ADMIN_PASSWORD` | Initial admin user password (min 8 chars) |

```bash
SITE_NAME="My Site" ADMIN_EMAIL=admin@example.com ADMIN_PASSWORD=secret123 ./nimbly system:setup
```

Without a terminal (a container start, a scheduler) setup never waits for an answer. A missing `SITE_NAME` becomes `My Nimbly Site`. A site without users needs `ADMIN_EMAIL` and `ADMIN_PASSWORD`: when one is missing, setup stops with one line that names it and exit code 1, so a production container on an empty volume does not start until both are set.

#### `user:create`
Creates an additional user account. Prompts for email, role, and password interactively. Available roles are read from `ext/data/roles/`. The user is always also assigned the `user` role. Requires setup to have been run first.

#### `module:install`
Runs a module's `.install.inc` script. Looks in `ext/modules/` first, then `core/modules/` as fallback. Requires setup to have been run first.

```bash
./nimbly module:install event
```

#### `routes:sync`
Scans `ext/uri/**/route.inc` and creates missing records in `.routes` for dynamic routes. Use this after adding a new route folder with `(param)` segments.

```bash
./nimbly routes:sync
```

#### `index:rebuild`
Rebuilds index entries for an indexed resource. Use this after adding `index` to an existing resource's `.meta`, or after importing records outside of the normal API flow.

```bash
php core/cli/nimbly.php index:rebuild             # interactive: lists indexed resources, prompts for choice
php core/cli/nimbly.php index:rebuild articles    # direct: reindex the 'articles' resource
```

The command scans all records in the resource and creates any missing index files. It is idempotent — existing entries are left untouched.

#### `data:cache:clear`
Throws away the cached query results of every resource; the next read builds them again. Use this after editing a record file in place by hand (see Data caching). Saving through the site, the API, Git or `ext:sync` needs no clearing.

```bash
php core/cli/nimbly.php data:cache:clear
```

#### `user:email-index:rebuild`
Adds email lookup metadata to the `users` resource and rebuilds its email index.

```bash
php core/cli/nimbly.php user:email-index:rebuild
php core/cli/nimbly.php user:email-index:rebuild --yes
```

This migration supports the user identity model, where the user
record UUID is stable and email is an indexed lookup field. It adds `email` to
`users/.meta.index`, adds `email` to `users/.meta.unique` when no duplicate
emails exist, and creates index entries for all existing users, including
legacy users whose UUID was originally `md5(email)`.

If duplicate emails are found, the command reports them and skips adding
`unique=email` until the duplicates are resolved. The email index is still
rebuilt so login lookups remain fast where possible.

#### `test:run`
Runs the E2E suite. The command creates temporary test data with `test:setup`, installs the Chromium Playwright browser if needed, runs Playwright using `core/tests/playwright.config.js`, then removes the temporary data with `test:teardown`.

```bash
./nimbly test:run
./nimbly --docker test:run
```

Use `--docker` in CI or whenever PHP data files must be written through the same Docker user model as the web runtime.
Core tests must not call metered external providers. Mock the provider boundary
and test Nimbly's request, response handling, validation, and UI behavior
deterministically. Provider availability is an operational integration check,
not part of the Core test suite.

#### `test:setup` / `test:teardown`
Low-level commands used by `./nimbly test:run`. `test:setup` creates the `test` role, `test@nimbly.dev` user, `test-records` resource, and seed records. `test:teardown` removes those records and the temporary `.test` route config entries.

#### `system:repair`

Brings generated files and system records level with the current core. A core update never rewrites them, so an older site can miss what a new install gets from `system:setup`. Each check reports first; nothing changes without `--yes`.

| Check | Repaired when |
|-------|---------------|
| Root `.htaccess` | It differs from `core/cli/setup/htaccess.tpl`. The pepper and the rewrite base are taken from the existing file; the previous file is kept as `.htaccess.before-repair`. |
| Directory guards | An `.htaccess` under `ext/` or `core/` is missing or still in the old `<files *.*>` form. A guard with its own content is reported and left alone. |
| `ext/.gitignore` | It does not ignore the thumbnail cache, the job queue, the scheduler state or the agent chats and runs. |
| `.config/.meta` | It has no `upsert`, so page settings cannot be saved for a page that has none yet. |
| Core routes | A core route added after the site was set up is not registered. |
| Users email index | `users/.meta` does not index `email`. `unique` is added only when no two users share an address. |

```bash
./nimbly system:repair         # report only
./nimbly system:repair --yes   # apply
```

The ignored folders change on every server by themselves (the scheduler state every minute), so tracking one makes `ext:sync` conflict and can leave the server's `ext/` stuck in a rebase. The ignore rule does not untrack a folder that is already tracked:

```bash
git -C ext rm -r --cached data/.state
```

#### `schedule:run`
Runs due scheduled commands for one project. On manual VPS servers with multiple
Nimbly projects, do not create one cron entry per project. Use the server-level
scheduler orchestrator instead and let it call each registered project's
`schedule:run` sequentially.

Projects may define schedules in `ext/cli/`. The scheduler selects files in this order:

1. `SCHEDULE_FILE` from `.env` or the process environment, as an explicit file path.
2. `ext/cli/schedule.<env>.inc`, where `<env>` comes from `SCHEDULE_ENV`, `APP_ENV`, or `NIMBLY_ENV`.
3. `ext/cli/schedule.inc`.
4. `core/cli/schedule.inc`.

Environment aliases are normalized: `production` → `prod`, `staging` → `stage`, `development` and `local` → `dev`.

Use environment-specific schedule files when staging or development must run background jobs but must not run production-only tasks such as member reminders.

Schedule tasks may use `every_minutes` for intervals longer than one minute:

```php
[
    'id' => 'uptime-poll',
    'command' => 'uptime:poll',
    'every_minutes' => 2,
]
```

The value must be a positive integer. A new task is due immediately; after it
runs, it becomes due when the clock enters the next interval bucket. Existing
`every`, `daily_at`, and optional `timezone` schedules remain supported.

Scheduler last-run state is stored in `ext/data/.state/schedule`. Existing installs with older `ext/data/.config/schedule` state are read as a migration fallback until the scheduler writes the new state file.

#### Mandatory maintenance and session expiry

Every `schedule:run` invocation includes the Core task definitions before it
loads the application's schedule. Application schedules add tasks; they cannot
remove or reschedule these mandatory invocations:

| Task ID | Command | Interval |
|---|---|---|
| `sessions-prune` | `sessions:prune` | 30 minutes |
| `jobs-run` | `jobs:run 10` | 1 minute |
| `jobs-prune` | `jobs:prune --days=30` | 24 hours |
| `history-prune` | `history:prune --days=90` | 24 hours |
| `agent-prune` | `agent:prune --days=30` | 24 hours |
| `stats-rollup` | `stats:rollup` | 1 hour |
| `log-rotate` | `log:rotate` | 24 hours |

Existing application entries with these IDs or commands are deduplicated.
Override an **implementation**, not its schedule: define the same command in
`ext/cli/commands.php`, using the normal command registry contract. Core trusts
the implementation's exit status. No inspection of its internal work occurs.
The host registry lists projects, not task choices; legacy `enabled` flags no
longer suppress registered projects. Remove retired deployments from the
registry. Before registering an older unscheduled project, review its queued
jobs and application schedule: enabling processing may deliver pending email
or execute other queued work.

`./nimbly schedule:status` reports successful mandatory task completion and
exits nonzero when a task failed, never succeeded, or is overdue by more than
two intervals. A successful run with an empty queue is healthy. The admin
**Needs attention** band and host audit independently read this state, so they
also detect a stopped scheduler. Check this command after every deployment;
installing cron alone is not proof of working maintenance. The installed host
audit ships a root-owned `nimbly-maintenance.php` helper beside its collector.

For VPS installations, use the existing host orchestrator and register **all**
active projects. Container images already invoke the project scheduler every
minute. Other cloud platforms must invoke the same CLI every minute using a
single scheduler with access to the application's persistent `ext/data` and
runtime configuration. Monitor `schedule:status` independently of that runner.
No extra session-cleanup daemon or per-project cleanup registration is needed.

Session functions, including file inspection and cleanup, live in
`core/lib/session.php`. Defaults are rolling inactivity limits: anonymous
4 hours, authenticated users 3 days, admins 7 days. There is **no absolute
login-age limit**: regular activity keeps an authenticated session alive.
Session ID rotation does not reset its identity or sign the user out.
Anonymous reads and permission checks do not create sessions; forms and other
stateful features may do so. Authenticated cookies persist across browser
restarts; anonymous cookies remain browser-session cookies.

Every cookie core sets has the same options (`session_cookie_options()`): the
site's base path, `HttpOnly`, `SameSite=Lax`, and `Secure` on https. That goes
for the session cookie, the form key of a visitor without a session (`key`) and
a variable kept with `[#set session ...#]` when there is no session; the last
two last 30 days (`persistent_cookie_options()`). Scripts in the page cannot
read them.

The session cookie is named after the site (`session_cookie_name()`:
`nb_session_` plus a hash of its cookie domain or host and its path). Sites
under one parent domain, such as `a.stage.example.com` next to an
`example.com` that shares its login with its subdomains, never read each
other's session.

Projects can configure durations in seconds under `session` in `.config/site`:

```json
{
  "session": {
    "anonymous": 14400,
    "authenticated": 259200,
    "roles": { "admin": 604800, "editor": 259200 }
  }
}
```

The longest matching assigned-role override wins; otherwise the authenticated
default applies. Temporary role switching does not change the assigned-role
snapshot. Login, cookies, and cleanup use the same policy. Core disables PHP's
request-triggered garbage collection for its private session directory.

`./nimbly sessions:prune --dry-run` reports aggregate counts without changing
sessions. Normal execution streams files, skips locked files and symlinks, and
removes expired sessions only. Malformed, unsupported serialized objects or
references, and files larger than 1 MiB are reported as failures rather than
deleted. The reader accepts scalar/array `php` and `php_serialize` encodings.
The separate **Sign out everyone** action intentionally removes every session.
Remember-me UI and its longer timeout are deferred.

#### Request statistics (`stats:*`)

Core records every request that reaches `index.php` without cookies or
JavaScript. Recording is on for `APP_ENV=prod` and `stage`; set
`STATS_ENABLED=1` or `0` to override. Files served directly by `.htaccess`
(`ext/static`, `core/static`, `/img/` thumbnails) and blocked `.php` probes
never reach PHP and are not recorded.

A shutdown function appends one JSON line per request to
`ext/data/.tmp/stats/running-YYYY-MM-DD.log`: UTC time, method, host, path with
query (relative to the base url), status, content type, duration, IP, user agent, referrer, first
`Accept-Language` tag and a logged-in flag. Past `STATS_MAX_DAY_BYTES`
(default 200 MB) a day only counts further requests as overflow.

`stats:rollup` (mandatory maintenance, hourly)
archives finished days under `ext/data/.stats/<env>/`, which `ext:sync`
commits:

| Path | Content |
|---|---|
| `raw/YYYY/YYYY-MM-DD.log.gz.enc` | the complete day, gzipped and AES-256-GCM encrypted |
| `raw/YYYY/YYYY-MM-DD.apache.log.gz.enc` | optional Apache enrichment from `apache-YYYY-MM-DD.log` |
| `months/YYYY-MM.json` | complete counts per day by status, route, visitor class, device, browser, language, bot, referrer, source and path, plus `hours` (requests, pageviews, visitors, bots, scanners per UTC hour) and `hour_sources` (visitors per source per UTC hour) |
| `years/YYYY.json` | the same counts summed per month, plus a year total |

Each visitor gets one source, from their first pageview of the day: a link tag
(`?utm_source=` or `?via=`, also when it sat on a request that redirected, such
as `/?via=whatsapp` to `/en`), else the app whose built-in browser opened the
page (Facebook, Instagram, LinkedIn…), else the referring site (`www.`
stripped, social sites named), else `direct`. Messaging apps such as WhatsApp
send no referrer, so their visits count as `direct` unless the shared link
carries a tag: share `https://example.com/?via=whatsapp`. Link previews those
apps fetch count as bots (`WhatsApp`, `Facebook`, `LinkedIn`…), one per paste
in a chat or post.

All dates, file names and day boundaries are UTC. Interfaces convert to the
viewer's timezone by regrouping `hours`; a visitor counts in the hour of their
first pageview of the UTC day. Zoom from year to month to day to the raw requests; weeks and all-time views
are derived from these files. Above day level `visitors` becomes `visits`, the
sum of daily unique visitors. The JSON files hold counts only, never rankings
or IP addresses; interfaces derive top lists from them. On days with Apache lines, a
browser that requests pages but never the site's styling or scripts counts as
a bot (`page only`); page views after the last imported Apache line are not
judged yet. Classification (human, editor, bot, scanner,
suspect, monitor, tool) happens during rollup, so `stats:rollup --rebuild`
recomputes every month from `raw/` after rules improve.

`stats:import-apache` reads Apache access log lines (`combined` or
`vhost_combined`) from stdin, so only the log read needs root:

```bash
zcat -f /var/log/apache2/site-access.log.* | sudo -u www-data ./nimbly stats:import-apache --mode=full --before=2026-09-25T02:02:00Z
zcat -f /var/log/apache2/site-access.log.1 | sudo -u www-data ./nimbly stats:import-apache
```

`--mode=full` backfills every line before `--before` (days before recording
started). The default `--mode=enrich` only adds what never reaches PHP: files
served from `ext/static` or `core/static`, `/img/` thumbnails and blocked
`.php` probes. Lines are written to `apache-YYYY-MM-DD.log` (UTC dates) and
archived by the next rollup; a watermark in `.tmp/stats/apache.watermark` skips
lines already imported. Run it every hour (rotated log, then the current one)
so today's page views are judged within the hour. Use `--base=/subdir/` for subdirectory installs and
`--host=` when `SITE_URL` is not set. Apache lines have no `Accept-Language`,
content type or login state: content types are guessed from the path and
editors count as visitors.

`STATS_KEY` (64 hex characters, generated by `system:setup`) encrypts the raw
archive. Back it up: without it the raw history cannot be read. While it is
missing, rollup fails and keeps the running logs. `stats:raw YYYY-MM-DD
[--apache|--auth]` prints a decrypted day: the requests, the Apache lines, or the security events.

#### `scheduler:*`
Runs multiple project schedulers from one server-level cron. The project schedule
files remain project-local in `ext/cli/`; the server registry is the only source
of truth for which projects are orchestrated.

The orchestrator uses these server-managed files by default:

| Path | Purpose |
|---|---|
| `/usr/local/bin/nimbly-scheduler-orchestrator` | Wrapper run by cron |
| `/etc/nimbly/scheduler-projects.json` | Registered projects and defaults |
| `/etc/cron.d/nimbly-scheduler` | System cron entry |
| `/var/log/nimbly-scheduler.log` | Scheduler output log |
| `/etc/logrotate.d/nimbly-scheduler` | Weekly rotation of the log, eight weeks kept |

Install it once per server from any current Nimbly core checkout:

```bash
sudo php core/cli/nimbly.php scheduler:install
sudo php core/cli/nimbly.php scheduler:project:add site-name /var/www/site-name
sudo php core/cli/nimbly.php scheduler:cron:install --user=www-data
```

Useful management commands:

```bash
php core/cli/nimbly.php scheduler:project:list
sudo -u www-data php core/cli/nimbly.php scheduler:run --dry-run
sudo -u www-data /usr/local/bin/nimbly-scheduler-orchestrator
php core/cli/nimbly.php scheduler:cron:status
```

`scheduler:run` takes a short global lock and decides per registered project
what to start, from small files in the project's `ext/data/.state/`:

| File | Written by | The host starts |
|---|---|---|
| `schedule-due` | `schedule:run`: the next minute a task is due, at most 15 minutes ahead | `schedule:run` (plus `jobs:run 10`) once that time is reached |
| `jobs-due` | `job_enqueue()`; `jobs:run` clears it and writes it again while delayed jobs remain | `jobs:run 10` once that time is reached |
| `chat-worker.lock` | the chat worker, holding it while it runs | `agent:chat --worker` when nobody holds it |

A project with nothing due starts no PHP at all that minute. A project whose
Core does not write `schedule-due` yet gets both workers every minute. Under the
host, `schedule:run` runs with `NIMBLY_SCHEDULER_HOST=1` and leaves the
`agent-chat` and `jobs-run` tasks to the host. Their health then judges the
waiting work instead of the last run: a job due for more than two minutes, or
no chat worker for more than two minutes. Workers log their completion and exit
code to the host scheduler log; only projects that start something are logged.
A long application task does not delay another project's minute tasks or its
own queued alerts. Job runners use a per-project lock so two runners never
dispatch the same job. The project scheduler retains its own lock, so later
cron ticks do not duplicate a long schedule run. Legacy
`default_delay_after_seconds` values in the registry are ignored.

`scheduler:run` itself always dispatches the due workers immediately (it never waits before spawning), so a slow project cannot delay
the next cron tick's dispatch. Concurrency is instead capped inside each
`scheduler:worker`: before running the project's real `jobs:run`/`schedule:run`,
a worker blocks on a shared slot semaphore, and releases it when done. This
keeps a large fleet from pushing every project's worker onto a single-CPU host
at the same instant. The cap defaults to 5 simultaneous workers across the
whole host and is configurable with `NIMBLY_SCHEDULER_MAX_CONCURRENCY`; the
slot lock files themselves live under `NIMBLY_SCHEDULER_SEMAPHORE_DIR`
(default: the system temp directory).

#### `host:sites`

Asks every Nimbly site on the server for the pages a visitor needs, from the
server itself, and prints one line per site:

```bash
php core/cli/nimbly.php host:sites
php core/cli/nimbly.php host:sites --format=json
php core/cli/nimbly.php host:sites --url=https://example.com --path=/var/www/example
```

Per site it requests the home page, `app.css` with the version in
`ext/static/app.version`, `app.js`, the login page, an unknown page, `/health`
and the bot tripwire, and shows each answer as `status:size`. A site is `ok`
when the home page loads the current stylesheet, the unknown page answers 404,
the tripwire answers 418 and the rest answer 200; the command exits 1 when a
site fails. Sites are found in Apache's enabled site configuration, at a host's
root or under an `Alias`. It reads only, needs no root, and its requests come
from the loopback address, so a server's own ban rules leave it alone. Use it
after a deploy, and keep two runs to compare a rollout before and after.

#### `host:proxy-conf`

Prints the Apache lines that go with `TRUSTED_PROXIES` in `.env` (see
Deployment), so that Apache's own access log shows the visitor and not the
load balancer:

```bash
php core/cli/nimbly.php host:proxy-conf
```

It prints nothing when the setting is absent or names no valid address. The
lines need `mod_remoteip` (`sudo a2enmod remoteip`) and belong in the site's
`<VirtualHost>`, not in `.htaccess`. The container images run it at every
start.

#### `host:audit`

Runs a read-only health audit for a manually managed Nimbly host. Project
inventory comes from the configured Nimbly `ext/data/projects` resource: every
active hosted project is included automatically. Apache `sites-enabled` aliases
resolve inventory records to staging checkouts. The scheduler registry
contributes only each project's `Active` or `Not scheduled` state.

```bash
sudo php core/cli/nimbly.php host:audit --format=json
sudo php core/cli/nimbly.php host:audit --format=text
sudo php core/cli/nimbly.php host:audit --format=json --since=2d
```

The default window is the previous rolling 24 hours. Supported duration suffixes
are `s`, `m`, `h`, and `d`.

The audit is stateless and never repairs the host. It checks:

- uptime, load, memory, root-disk usage, failed systemd units, and required
  services;
- CPU count, Apache service uptime, request totals and 2xx/3xx/4xx/5xx
  distribution for the reporting window;
- Apache, SSH, and fail2ban configuration validity;
- certificate expiry and the last Certbot renewal service result;
- effective key-only SSH policy and required fail2ban jails;
- Fail2ban bans and SSH authentication failures observed during the reporting
  window;
- Apache 5xx responses, PHP fatal errors and warnings, worker exhaustion, and
  crash events while suppressing routine missing-script and denied-scanner
  noise;
- each active hosted project's Nimbly system log, job queue, environment, and
  interrupted core/ext Git operations, locally known pending remote commits,
  attributed requests, 5xx responses, PHP errors, and derived health status;
- scheduler freshness and nonzero project scheduler exits.

The default infrastructure policy follows the current Ubuntu LTS release, that
release's official default PHP line, and PHP-FPM. Configure the semantic policy
under `runtime_policy` in `/etc/nimbly/host-audit.json`; do not pin release
numbers in tracked profiles. The audit resolves concrete versions from Ubuntu's
release and package metadata and emits warning findings for an Ubuntu, web PHP,
command-line PHP, or handler mismatch, including the host and expected and
observed values. Central health
ingest compares staging and production and raises a critical environment-drift
finding when their PHP versions or handlers differ; equal but outdated hosts
still fail their individual baseline checks.

Ubuntu currency and Ubuntu upgrade availability are separate facts. The host
audit records the installed release, `Prompt` policy, installed and candidate
`ubuntu-release-upgrader-core` versions, Canonical `meta-release-lts` entries
including the raw `Supported` value, and the exact `do-release-upgrade -c`
result. A missing upgrade offer never proves that the installed LTS is current.
The restricted agent gateway exposes the same bounded evidence through
`inspect_host_detail upgrade_path` on staging and production. Release
investigations can separately retrieve Ubuntu lifecycle evidence and the
published target release's official PHP-FPM package metadata through
`inspect_host_detail releases`.

Apache 404 analysis filters common probes and normalizes dynamic identifiers.
Known routes warn on the first failure and become critical on the second in the
24-hour audit period. Other dynamic patterns warn at two failures and become
critical at ten. Password-reset routes are represented only as
`/password-reset/(uuid)/(key)`. Core logs safe reset lifecycle event names and a
validated-reset fallthrough. Known-account events include the stable user UUID
for investigation, but never tokens, complete reset URLs, passwords, or other
submitted values.

JSON is the canonical automation format. Findings have stable IDs, severity,
scope, evidence, count, and first/last timestamps where available, so a separate
collector or monitoring task can compare runs without parsing prose. The exit
codes are:

| Exit | Meaning |
|---|---|
| `0` | Healthy |
| `1` | One or more warnings |
| `2` | One or more critical findings |
| `3` | Audit incomplete or invalid invocation |

Install a root-owned wrapper and default configuration from any current core
checkout:

```bash
sudo php core/cli/nimbly.php host:audit:install
```

This creates:

| Path | Purpose |
|---|---|
| `/usr/local/bin/nimbly-host-audit` | Stable command wrapper |
| `/usr/local/lib/nimbly-host-audit.php` | Self-contained audit collector |
| `/etc/nimbly/host-audit.json` | Thresholds, required services/jails, and log paths |

For a trusted SSH collector, add `--user=<ssh-user>`. The installer then creates
`/etc/sudoers.d/nimbly-host-audit`, validates it with `visudo`, and permits only
the exact read-only JSON invocation:

```bash
sudo php core/cli/nimbly.php host:audit:install --user=deploy-user
sudo -n /usr/local/bin/nimbly-host-audit --format=json
```

Do not put credentials in the audit configuration or output. Public DNS, TLS,
and HTTP reachability belong in the external collector: an audit running on a
host cannot reliably report that the host itself is unreachable.

#### `agent:*`

The Core agent module is a small, generic kernel. An agent is a folder
`<agent-id>/` with an `agent.json` that defines its version 3 pipeline, tools,
targets, authority, and configuration, and a Markdown file with its
instructions. Agents every site has live in `core/modules/agent/agents/`
(currently only `nimbly`); project agents live in `ext/agents/`. Core agents
carry no project target, recipient, or project policy. See "Adding or
customizing an agent" and "Team chat" below.

`core/modules/agent/lib/agent.php` is the single kernel entry point. It owns
definition validation, immutable artifacts, durable runs and steps, retries,
governed-action records, tool dispatch, the queue entry point, and the health
shortcode. It does not require fragments of itself. Separately loadable
libraries named `agent-connector-<id>.php` provide capabilities such as OpenAI,
email, or restricted SSH. Projects may provide connectors with the same naming
convention under `ext/lib/`.

Every pipeline step declares a stable `connector` capability, receives one
artifact, and returns one artifact envelope with `type`, `version`, `data`,
`evidence`, and `meta`. The three ordered groups are `input`, `agent`, and
`output`; `from` references an earlier step. `result_from` and `delivery_from`
select the durable result and delivery receipt. JSON never names PHP callbacks.
Legacy pipeline versions are rejected rather than adapted.

Definitions are validated before execution. Invalid connector names, ordering,
schemas, tool risk classes, and governed authorizers fail immediately. Declare
targets once in Ext and have connectors enforce membership and authority. Use
`agent_config($context, 'path.to.value', $default)` inside a connector to read
the resolved definition.

`id` is the stable machine identifier used by CLI commands, schedules, runs,
and resource indexes. `name` is the human-facing identity of the configured
agent. When a project refers to an agent by that name, treat it as the Nimbly
software agent and inspect its `ext/agents/<agent-id>/` definition, schedule,
and run state; do not assume the name identifies an external email contact.
Record important project-specific agent identities in shared `ext/.context/`
when future operators and AI agents need that association.

```bash
php core/cli/nimbly.php agent:enqueue infra-expert --scheduled
php core/cli/nimbly.php agent:enqueue infra-expert --operator=incident-review
php core/cli/nimbly.php agent:run <run-uuid>
php core/cli/nimbly.php agent:recover
```

Use `--operator=<key>` for a deliberately requested, uniquely keyed rerun that
uses normal delivery. `--manual=<key>` remains the shadow-mode inspection path.

Code may enqueue a scoped event-driven run with `target`, `read_only`, an
idempotency suffix, and `event_context`. Event context must be a JSON-encodable
object no larger than 32 KiB. It is persisted on `.agent_runs`, supplied to the
agent as an additional user input, exposed to callbacks through
`$dependencies['run']['event_context']`, and preserved on retry. Use it for
bounded facts about the triggering event, such as an incident and monitor ID;
it does not expand the run's configured targets or authority.

Scheduled agents should enqueue quickly and execute through the existing job
runner. Runs use deterministic occurrence IDs, append-only `.agent_events`,
terminally immutable `.agent_runs`, resumable `.agent_steps`, append-only
`.agent_events`, and a durable `.agent_actions` ledger. A retry resumes at the
failed step; completed model, tool, and rendering work is not repeated merely
because delivery failed. Ignore runtime records in Git and include them in the
host's persistent backup policy.

The scheduler adds `--scheduled` to `agent:enqueue` commands automatically.
Direct CLI invocations must explicitly choose `--scheduled`, `--operator=<key>`,
or `--manual=<key>` so an interactive run cannot accidentally consume the
daily scheduled occurrence.

The schemas for these internal resources are declarative JSON files under
`core/modules/agent/resources/`. The runtime installs them through one generic
loader; do not embed resource `.meta` arrays in runtime PHP.

Tool argument schemas use a bounded local JSON Schema subset: one `type`
(`string`, `integer`, `number`, `boolean`, `null`, `object`, or `array`), optional
`description`, scalar `enum`, object `properties`/`required` and boolean
`additionalProperties` (default true), array `items` (required), and string
`format: date-time`. Date-times require a valid calendar date and explicit
RFC 3339 time/offset; leap seconds are unsupported. Integer arguments must decode
as PHP integers, numbers must be finite, and values are never coerced. Schema
nesting is bounded to 32 levels. Other keywords, type unions, references,
compositions, and schema-valued additional properties fail definition loading.
The root tool schema must be an object. JSON objects decode as `stdClass` for
recursive validation; only the root argument object becomes a connector argument
map afterward. Nested objects remain `stdClass`, arrays remain lists, including
empty containers. Provider strict schemas and gateway validation remain separate
checks. This subset governs tool arguments, not application output schemas.

Tools declare a strict JSON argument schema, `read_only` or `governed` risk, a
connector name, and connector configuration. A tool may expose general
command, file, or API execution only when its connector independently
enforces, outside model discretion: an explicit target/scope allow-list;
verbatim capture of every request and result as durable evidence; a
deterministic protected/destructive-class policy that blocks or escalates
regardless of the model's stated intent; and, for any mutating call, the
standard governed-action authorization and idempotency machinery. A tool that
cannot guarantee all four must not expose shell, SSH, sudo, filesystem,
database, or API access. Governed tools additionally name an authorizer
connector. Authorization denial is a normal blocked result; once
execution is reserved, interruption becomes `uncertain` and must be inspected
before any repeat. Action identity is stable across retry lineage. After acquiring the run lock,
the kernel marks persisted `executing` actions `uncertain`, records the interrupted
reservation, and returns an explicit unresolved result without reauthorization
or connector execution. Successful and blocked receipts are reused before
consulting authorization again. Uncertain outcomes require read-only inspection;
there is no automatic mutation replay.

Read-only request identity uses the run, pipeline step, logical `call_id`, tool,
and arguments. Replaying that request reuses its observation; a new call ID or
step executes a fresh inspection even with identical arguments. Tool results
carry kernel-owned `_agent_observation` metadata (reference, target, tool, risk,
local observation time, and connector provenance). Consumers of current evidence
use `agent_latest_tool_results()` to select the newest successful observation
per target in event sequence order. Earlier observations remain in the event
history; completed pipeline artifacts remain unchanged during delivery retries.

The standard `ssh-gateway` connector is only a generic client for fixed remote
verbs. The forced-command endpoint, verb catalog, privileged registered actions,
and their installation commands belong to the project that defines those
operations. Likewise, the standard `email` connector safely delivers a bounded
item collection with a stable per-run idempotency key. Domain-specific input,
evidence validation, and presentation belong in Ext connectors.

Agent schedules may set an explicit IANA timezone:

```php
[
    'id' => 'daily-agent',
    'command' => 'agent:enqueue example-agent',
    'daily_at' => '08:00',
    'timezone' => 'America/Sao_Paulo',
]
```

OpenAI-backed agents use the Responses API with provider-side storage disabled;
Nimbly owns the tool loop, audit trail, retries, permissions, and durable state.
Record the model, instruction hash, provider request IDs, token usage, and a
versioned pricing snapshot on every run.

Model phases that return a stable machine-readable contract should declare an
`output_schema` in their pipeline definition. Nimbly sends that schema through
the Responses API Structured Outputs format with strict enforcement. Keep the
application validator as an independent semantic check: a schema guarantees
shape and enum adherence, while the validator enforces relationships between
fields, configured targets, authority, and current evidence. When semantic
validation rejects a model result, the runtime records a bounded, redacted
`model_validation_failed` event containing the phase, error, and rejected
structured output. Provider storage remains disabled.

##### Adding or customizing an agent

To add a project agent, create `ext/agents/<agent-id>/` (lowercase letters,
digits and dashes) with:

- `agent.json`: at least `id` (equal to the folder name), `name`, `version`
  and `instructions`, plus `role` (one line; colleague agents see it in the
  chat), `requires_env` (environment variables that must be set, such as
  `OPENAI_API_KEY`; without them the agent stays out of the chat), `model`,
  limits, `pricing`, `tools`, and one or both pipelines:
  - `pipeline`: scheduled or event-driven runs through `agent:enqueue`. Add a
    schedule entry (see the timezone example above) to run it daily.
  - `chat_pipeline`: makes the agent a member of the team chat.
- the instructions file named by `instructions` (and by any step's
  `instructions`), for example `instructions.md` for the scheduled run and
  `chat.md` for the chat.
- optionally `ext/lib/agent-connector-<id>.php` for project-specific
  connectors used by its steps or tools.

Paths in `agent.json` are relative to the agent's folder. Use
`core/modules/agent/agents/nimbly/agent.json` as the starting point for a
chat agent and `ext/agents/infra-expert/` in nimbly-site as an example of an
agent with both a daily pipeline and a chat pipeline.

To customize an existing agent for one site, choose the lightest option:

1. **Add site context.** `ext/agents/<agent-id>/project.md` is appended to
   the agent's instructions under "About this site", for every pipeline
   step. Use it for who runs the site, what it contains, and site-specific
   rules. This works for Core agents too: `ext/agents/nimbly/project.md`
   extends the Nimbly agent without copying it, so Core updates still arrive.
2. **Switch it off** in the chat (see Team chat) or leave out its
   `requires_env` variable.
3. **Replace it.** An `ext/agents/<agent-id>/agent.json` overrides the Core
   agent with the same id completely (definition and instructions); Core
   changes to that agent then no longer apply. Only do this when the
   definition itself must differ.

An agent can extend another and stay inside one application. `extends` takes the named tools from that agent; `scope` limits them to those resources and, on resources with an `owner_field`, to the asker's own records. A scoped agent is told of no team and no other conversations.

```json
"extends": {"agent": "nimbly", "tools": ["site_map", "records", "save_record"]},
"scope": {"resources": [".app_records"]}
```

##### Team chat

Logged-in users get a team chat button (`[#agent-chat-widget#]` in the Core
HTML layout) when at least one agent is available to them. The button can be
dragged anywhere (or moved to a corner with the arrow keys) when it covers part
of the page; each browser remembers the place, and the chat opens towards the
side with the most room. A conversation
belongs to one user and includes their whole team. A message goes to the
agents named with `@<id>` or `@<name>`, otherwise to the agent most recently
involved, otherwise to Nimbly; each addressed agent answers through one run of
its `chat_pipeline`. Each message keeps the site path the user was on when
writing it (without the base path), and the `chat-history` connector shows it
to the model as "Colleague (on /nl/contact): …", so "this page" is known.
An operator gives an agent context in an existing conversation with
`./nimbly agent:follow-up <agent-id> --conversation=<uuid> --message=<text>`
on the site's server: the agent then answers the colleague there in its own
words, with the colleague's rights.
Chat runs have their own
worker, `agent:chat`, kept running by the Core maintenance schedule (or, on a
server, by the host scheduler), so a long daily run never delays a reply.

An agent is in a user's team when all of these hold:

- it has a `chat_pipeline`, and every `requires_env` variable is set;
- the chat and that agent are switched on in Settings (`site.chat.enabled`
  and `site.chat.<agent-id>` in `.config`; both default to on, and the
  Settings page has a switch for the chat and for each agent);
- the user's role has the `chat-<agent-id>` feature, for example
  `chat-nimbly` or `chat-infra-expert` (the admin role's `(all)` includes
  them).

A chat pipeline typically reads the conversation with the `chat-history`
input connector, answers with a model step whose `output_schema` has at
least `reply` (optionally `link_path`, `link_label`, and `open_now` to offer
or open a page), and delivers with the `chat-reply` output connector. Give
agents the `hand_over` tool (connector `chat-hand-over`) so they can bring a
colleague agent into the conversation, and the `check_back` tool (connector
`chat-check-back`, arguments `minutes` 5–240 and `note`) for work that runs on
after the reply: when due, the `agent-check-back` job gives the agent a new turn
in the same chat, with its note as the occasion. One check-back per agent and
chat; a new one replaces it. For an agent living on another site, the hub keeps
the time. The Nimbly agent's tools act with the
asking user's own rights; `save_record` is governed and authorized per user.

**Agents living on another site.** A hub site can include agents whose home is
another Nimbly site, without copying them. On the hub, set in `.env`:

```dotenv
AGENT_REMOTES=infra-expert=https://home.example.com,other-agent=https://home.example.com
AGENT_REMOTE_EMAIL=hub-user@example.com
AGENT_REMOTE_PASSWORD=...
```

On the home site, create that user with a role holding `agent-remote` and
`chat-<agent-id>` for each agent the hub may ask. Hub users still need
`chat-<agent-id>` on the hub. Questions run read-only; the agent may act only
when both the asking user's role on the hub and the hub user's role at home
have `agent-act`. The hub calls the home; the home never calls the hub.

---

## 8. Build

```bash
./nimbly build      # full build: Tailwind + CSS + JS + i18n
npm run build       # same build, direct npm form
npm run build:tw    # build Tailwind once
npm run build:css   # build CSS (esbuild)
npm run build:js    # build JS (esbuild)
npm run build:text  # merge .po translation files
./nimbly up         # start the local Docker environment at http://localhost
```

Built files go to `ext/static/`. Always run build after changing CSS, JS, or Tailwind classes.

### Watch mode

```bash
./nimbly watch
```

Runs one full build, then keeps assets live during development:

- **Tailwind** — watches all `*.tpl` files in `core/` and `ext/` and rebuilds `css/tw/out.css` on any class change
- **CSS** — esbuild watches `css/index.css` and its imports (including `css/tw/out.css`); rebuilds `ext/static/app.css` whenever Tailwind or the CSS source changes
- **JS** — esbuild watches `js/index.jsx` and rebuilds `ext/static/app.js`
- **Text** — polls `text.po` files every 2 s and reruns `merge-text-po.mjs` on change

`ext/static/app.version` is updated after every rebuild to preserve cache busting (commit it with the assets). Press `Ctrl+C` to stop.

---

## 9. Deployment

Nimbly supports both container and manual VPS deployment. Containers package the
app and runtime together for repeatable image updates. Manual VPS deployment is
equally valid for self-managed Apache/PHP hosts where you prefer direct control
over the server. Choose the model that matches how the site will be operated.

Every site answers `/health` for a load balancer or container check: `200` with
`ok` when PHP runs and `ext/data` can be written, `503` otherwise. The answer is
never cached. An `ext/uri/health` route replaces it.

Behind a load balancer that ends TLS, name its address in `.env`:

```env
TRUSTED_PROXIES=10.0.0.0/8
```

Addresses and ranges, separated by commas. A request that comes straight from
one of them gets its scheme, port and visitor address from `X-Forwarded-Proto`,
`X-Forwarded-Port` and `X-Forwarded-For`, so the session cookie is `secure`,
absolute links start with `https://` and the login pause and the statistics
count the visitor rather than the balancer. From any other address, and
without the setting, these headers are ignored.

The web server's own access log, and what reads it (the bot rules below), need
the visitor's address as well. The container images arrange that at start from
the same setting. On a server of your own, enable `mod_remoteip` and put the
lines this prints in the site's `<VirtualHost>` (not in `.htaccess`), again
after a change of the setting:

```bash
sudo a2enmod remoteip
./nimbly host:proxy-conf
```

A ban by address stops nothing behind a load balancer: the connection comes
from the balancer. Have the balancer or its firewall refuse the addresses the
rules find.

### Bots

Bots are welcome when they follow `robots.txt`, ask only for addresses the
site published, and read at most a page a second. Nimbly answers accurately and
leaves the banning to the server:

- **Tripwire.** Every site has one address, `/nb-` plus twelve characters
  derived from its `PEPPER`, that `robots.txt` forbids and that every page
  links to out of sight (`[#bot-tripwire-link#]` in the page shell). A request
  for it is answered with status `418`. The address is fixed per site and
  differs between sites; a page shell of your own needs the shortcode too.
  Addresses only scanners ask for, such as `wlwmanifest.xml` and anything under
  `wp-json`, get the same answer on every site.
- **Server rules.** `core/cli/setup/fail2ban/` holds three fail2ban filters and
  one jail file for a server with Apache access logs: a ban on any `418`
  answer, on more than 60 page requests in a minute, and on 20 not-found
  answers in ten minutes. Images, styles, scripts, API calls and admin screens
  are not page requests, and a missing image, style, script or document does
  not count as not found: that is the site's own broken link. Copy the filters to `/etc/fail2ban/filter.d/` and the
  jail file to `/etc/fail2ban/jail.d/`, add your own servers to `ignoreip`, and
  run each filter with `fail2ban-regex` against your logs before switching it
  on.

### Docker deployment

From the project checkout, generate the app image files in `ext/`:

```bash
./nimbly docker:init
```

Commit the generated `ext/Dockerfile`, `ext/.dockerignore`, and
`ext/.github/workflows/docker-publish.yml` in the `ext/` repository. On push,
GitHub Actions builds the app image from the current Nimbly `master` image and
publishes it to GHCR. Core continuously publishes
`ghcr.io/nimbly-web-systems/nimbly-core:master`; generated application builds
use that image and clone the matching `master` source for their asset build.

For local deployment testing without waiting for GitHub Actions to publish a
new core image, build a local core image and pass it as the app build base:

```bash
docker build -t nimbly-core-local:master -f docker/prod/Dockerfile .
docker build -t nimbly-app-local:test \
  --build-arg NIMBLY_BASE_IMAGE=nimbly-core-local:master \
  -f ext/Dockerfile ext
```

Choose the production data source-of-truth before deploying:

- **Immutable dev-to-live:** edit content in development, commit it to `ext/`,
  and deploy a new image. Production should not be used as an editor. No Git
  write token is needed.
- **Live editing:** editors change content, uploads, or resource records on the
  production site. In this mode production writes to `ext/data/`, and those
  changes must be pushed back to the `ext/` repository before the next deploy
  replaces the container.

For live editing, the production image must include `ext/.git` and the container
must receive `GIT_TOKEN`. The prod and stage schedules include `ext:sync`, which
commits and pushes data changes back to the `ext/` repository. For GitHub, use a
fine-grained token scoped to the `ext/` repository with **Contents: Read and
write**. The container configures Git credentials from this token at startup; do
not commit the token or bake it into the image.

For local Docker testing or a self-managed VPS, an untracked env file is fine:

```bash
docker run --rm --env-file .env.prod ghcr.io/your-org/your-nimbly-app:main
```

Keep `.env`, `.env.prod`, `.env.stage`, and similar files out of Git. Commit
only example files such as `.env.example` or `.env.prod.example` with dummy
values. On managed container platforms, configure these as runtime environment
variables or secrets instead:

- **AWS ECS/Fargate:** store secrets in AWS Secrets Manager or SSM Parameter
  Store and reference them from the task definition `secrets` block.
- **AWS App Runner:** configure runtime environment variables and secrets on the
  service.
- **Other container hosts:** use the platform's secret/env mechanism, not the
  Docker image build.

Minimal production Compose example:

```yaml
services:
  web:
    image: ghcr.io/your-org/your-nimbly-app:main
    restart: unless-stopped
    env_file:
      - .env.prod
    ports:
      - "80:80"
    environment:
      APP_ENV: prod
      SITE_URL: https://example.com
      SITE_NAME: Example
      MAIL_SERVICE: resend
      MAIL_FROM: no-reply@example.com
      MAIL_FROM_NAME: Example
    volumes:
      - nimbly-data:/var/www/nimbly/ext/data

volumes:
  nimbly-data:
```

If production content is edited in place, do not add `.git` to
`ext/.dockerignore`. Without `ext/.git` or `GIT_TOKEN`, the container still
starts, but `ext:sync` cannot push live data changes and those changes may be
lost on the next image deployment.

Container updates are image updates: push `ext/`, let the workflow publish a
new image, pull the image on the host, and restart the container. The container
runs `system:setup` at startup and runs the scheduler every minute. In live
editing mode, make sure `ext:sync` has pushed current production data before
replacing the container.

### Several containers

A site can run in several identical containers behind a load balancer. There is
no setting for it: everything a site remembers is a file under `ext/`
(records, uploads, sessions, jobs, scheduler state, request statistics,
caches), so the containers only have to share that folder.

- **One volume.** Mount the same volume at `/var/www/nimbly/ext/data` in every
  container. With live editing, mount the whole `ext/` instead, so there is one
  Git checkout for `ext:sync` and not one per container. The volume must
  support file locks (`flock`): NFSv4 and Amazon EFS do.
- **Same `.env`.** Every container gets the same `PEPPER` and settings.
- **Load balancer.** Point its check at `/health` and set `TRUSTED_PROXIES`
  (above) to its address. No sticky sessions are needed: a login on one
  container is valid on the others.
- **Scheduler.** Every container runs it each minute; a lock on the shared
  volume lets one of them do the work, so a task runs once.
- **Writes.** Changes to the records of a resource happen one at a time across
  all containers, so two editors saving the same record lose nothing.

```yaml
services:
  web:
    image: ghcr.io/your-org/your-nimbly-app:main
    restart: unless-stopped
    env_file:
      - .env.prod
    deploy:
      replicas: 2
    volumes:
      - nimbly-data:/var/www/nimbly/ext/data
      - nimbly-thumbs:/var/www/nimbly/ext/static/_thumb_

volumes:
  nimbly-data:
    driver_opts:
      type: nfs
      o: addr=10.0.0.10,nfsvers=4.1,rw
      device: ":/nimbly/example/data"
  nimbly-thumbs:
    driver_opts:
      type: nfs
      o: addr=10.0.0.10,nfsvers=4.1,rw
      device: ":/nimbly/example/thumbs"
```

Thumbnails are cached in `ext/static/_thumb_`. Mount a second shared volume
there as well: otherwise each container makes its own, and the thumbnails of a
deleted image stay behind on the containers that did not handle the delete.

Every container runs `system:setup` when it starts and then makes `www-data`
the owner of the site's files, the shared volume included. So the volume must
let root change owners (on NFS: `no_root_squash`, or an export already owned
by `www-data`), and a volume with very many files makes a start slow. Two
containers may start on an empty volume at the same moment.

`core/tests/multi-node.sh` tries this on a workstation: it starts a throwaway
site in two containers on one folder (`docker/dev/docker-compose.nodes.yml`)
and checks the login, concurrent writes to one record, the scheduler and the
request statistics. It has run on a local disk only, not on a network volume
and not behind a real load balancer.

### Manual VPS deployment

Manual VPS deployment is supported for self-managed installations. The release
baseline is the same path used in CI:

```bash
./nimbly deps
APP_ENV=prod SITE_NAME="My Site" ADMIN_EMAIL=admin@example.com ADMIN_PASSWORD="change-me" PEPPER="$PEPPER" ./nimbly system:setup
./nimbly build
./nimbly help
find core -name '*.php' -print0 | xargs -0 -n1 php -l
```

When host PHP is not available, use the Docker-backed CLI and PHP lint:

```bash
APP_ENV=prod SITE_NAME="My Site" ADMIN_EMAIL=admin@example.com ADMIN_PASSWORD="change-me" PEPPER="$PEPPER" ./nimbly --docker system:setup
docker compose -f docker/dev/docker-compose.yml run --rm --build nimbly sh -lc "find core -name '*.php' -print0 | xargs -0 -n1 php -l"
```

Keep `.env` on the target host and ensure it contains the production `APP_ENV`, stable `PEPPER`, canonical `SITE_URL`, and mail settings. Re-running `system:setup` is idempotent and is safe when a deployment needs to create missing directories, routes, roles, `.jobs`, or `.htaccess`.

### Scheduler and jobs

For manual VPS deployments, install the scheduler orchestrator once per server.
Register every deployed project; scheduling is required even without application-specific tasks:

```bash
sudo php /var/www/site/core/cli/nimbly.php scheduler:install
sudo php /var/www/site/core/cli/nimbly.php scheduler:project:add site /var/www/site
sudo php /var/www/site/core/cli/nimbly.php scheduler:cron:install --user=www-data
```

This creates `/etc/cron.d/nimbly-scheduler`, which runs
`/usr/local/bin/nimbly-scheduler-orchestrator` every minute as `www-data`, and
`/etc/logrotate.d/nimbly-scheduler`, which rotates the scheduler log weekly. The
orchestrator then dispatches registered project schedulers independently. In Docker
containers the scheduler runs automatically, so no host cron setup is required.

Run `schedule:init` once to create project schedule files in `ext/cli/`:

```bash
./nimbly schedule:init
```

This generates three files:

| File | Used when |
|---|---|
| `ext/cli/schedule.inc` | `APP_ENV=dev` or no env-specific file found |
| `ext/cli/schedule.prod.inc` | `APP_ENV=prod` |
| `ext/cli/schedule.stage.inc` | `APP_ENV=stage` |

The prod and stage schedules include `ext:sync`, which commits and pushes data changes in `ext/` back to the repository every hour. The dev schedule does not. Customize each file independently for environment-specific tasks.

When migrating an existing VPS, first install the orchestrator, register the
projects, run `scheduler:run --dry-run`, run the wrapper once
manually as `www-data`, and confirm `/var/log/nimbly-scheduler.log`. Back up the
old `www-data` crontab under `/etc/nimbly/backups/`, then remove only migrated
per-project `schedule:run` lines. Do not remove unrelated cron jobs.

Admin `git pull` remains available under Settings as a simple self-managed update option. For release-managed sites, prefer a repeatable deploy path: pull the intended git revision, run setup/build/lint, and make sure the scheduler is active.

---

## 10. Email

Core-managed emails use `.env` settings. Resend is recommended for new installs:

```env
MAIL_SERVICE=resend
MAIL_FROM=no-reply@yourdomain.com
MAIL_FROM_NAME="Your Site Name"
RESEND_API_KEY=re_xxxxxxxxxxxx
SYSTEM_ALERT_EMAIL=alerts@example.com
```

`SYSTEM_ALERT_EMAIL` receives deduplicated fatal PHP error alerts and final job-failure alerts. If it is empty, Nimbly falls back to `ADMIN_EMAIL`. Alert delivery is queued, so the project scheduler must be running.

SMTP is also supported for projects that send through an SMTP provider:

```env
MAIL_SERVICE=smtp
MAIL_FROM=no-reply@yourdomain.com
MAIL_FROM_NAME="Your Site Name"
SMTP_HOST=smtp.example.com
SMTP_PORT=465
SMTP_USER=smtp-user
SMTP_PASSWORD=smtp-password
SMTP_SECURE=smtps
```

`SMTP_SECURE` accepts `smtps` for implicit TLS on port 465, or `starttls`/`tls`
for STARTTLS on port 587. Nimbly uses bundled PHPMailer internally as its SMTP
adapter; projects configure SMTP through `.env`, not by calling PHPMailer
directly. `MAIL_SERVICE=phpmailer` is accepted as a compatibility alias for
older configs.

### Sending an email from code: `email()`

`email()` in `core/lib/email/email.php` sends one message and returns `true` on success; a failure is logged. `email_last_result()` returns the details of the last send (`success`, `id`, `error`).

```php
load_libraries(['email', 'env', 'set']);
set_variable('contact_name', $contact['name']);        // read by the template
email([
    'service'   => env('MAIL_SERVICE', 'resend'),
    'from'      => env('MAIL_FROM'),
    'from_name' => env('MAIL_FROM_NAME'),
    'recipient' => 'office@example.com',
    'subject'   => 'New contact message',
    'tpl'       => 'email-contact',                     // or 'html' => '<p>…</p>'
    'reply_to'  => $contact['email'],                   // "Reply" goes to the sender
]);
```

| Key | Meaning |
|---|---|
| `recipient`, `subject` | Required |
| `tpl` or `html` | The body: a template rendered with the current variables, or ready HTML |
| `text` | Plain-text part; made from the HTML when left out |
| `service` | `resend`, `smtp`, `mailgun` or `system`; without it `email()` uses `system` (PHP mail), so pass `env('MAIL_SERVICE')` |
| `from`, `from_name` | Default to `MAIL_FROM` and `MAIL_FROM_NAME` |
| `reply_to`, `headers` | Resend and SMTP |
| `cc`, `bcc`, `tags` | Resend only |

Send one message per recipient when each should see only their own address.

### Email templates: tables and the bulletproof button

An email template is an ordinary template (`ext/tpl/email-<name>/index.tpl`, sent with `email(['tpl' => 'email-<name>', ...])`), but mail apps are not browsers. Classic Outlook draws with Word: it ignores `margin` on tables, `padding` on links and `div`s, `max-width` and `border-radius`, and adds its own line height. Gmail drops `<style>` blocks. So:

- Lay out with tables; put padding on `td`, styles inline, `width` as an attribute and `max-width` in the style.
- Make vertical space with a spacer, never a margin: `<div style="height:26px;line-height:26px;font-size:1px;mso-line-height-rule:exactly;">&nbsp;</div>`.
- **Every button is a bulletproof button:** Outlook gets a VML shape with the label centred, every other app a link with a fixed height equal to its line height.

```html
<!--[if mso]>
<v:roundrect xmlns:v="urn:schemas-microsoft-com:vml" xmlns:w="urn:schemas-microsoft-com:office:word" href="[#get url#]" style="height:44px;v-text-anchor:middle;width:250px;" arcsize="50%" stroke="f" fillcolor="#1a3f97">
    <w:anchorlock/>
    <center style="color:#ffffff;font-family:Arial,Helvetica,sans-serif;font-size:15px;font-weight:bold;"><a href="[#get url#]" style="color:#ffffff;text-decoration:none;">Open the list</a></center>
</v:roundrect>
<![endif]-->
<!--[if !mso]><!-->
<a href="[#get url#]" style="display:inline-block;width:250px;height:44px;line-height:44px;background:#1a3f97;border-radius:22px;color:#ffffff;font-family:Arial,Helvetica,sans-serif;font-size:15px;font-weight:bold;text-align:center;text-decoration:none;">Open the list</a>
<!--<![endif]-->
```

The label inside the VML shape is a link too: Outlook shows the arrow over a shape and the hand only over a link. Make the width fit the longest label. The HTML comments pass through the template engine unchanged. A plain text link needs none of this.

---

## 11. Forms

The forms module handles front-end form submissions with CSRF protection, honeypot spam filtering, validation, and Alpine.js-powered submission via the REST API.

### Rendering a form — `[#build-form name#]`

`[#build-form contact#]` reads `contact.json` from the same directory as the current route and renders a complete form. The form submits via Alpine.js to the API — no page reload.

An edit form (one that opens an existing record, such as the admin's edit page) remembers the record as it was loaded. Leaving it with changes that are not saved yet, such as a text edit or a photo added to a gallery, asks first: a link opens a dialog with Save, Discard and Keep editing, and closing or reloading the tab gets the browser's own question. Uploads and photo details in the media library are saved straight away; the record changes only when the form is saved.

Form definition file (`ext/uri/contact/contact.json`):

```json
{
  "name": "contact",
  "resource": "leads",
  "success_message": "Thank you, we will be in touch.",
  "fields": {
    "name": {
      "type": "text",
      "name": "Your name",
      "required": true
    },
    "email": {
      "type": "email",
      "name": "Email address",
      "required": true
    },
    "message": {
      "type": "textarea",
      "name": "Message"
    }
  },
  "buttons": [
    { "type": "submit", "title": "Send" }
  ]
}
```

The `resource` field is the target resource that will receive the new record via the API. Make sure that resource exists in `ext/data/` with a matching `.meta`.

### Form styling hooks

`[#build-form#]` adds stable classes to the rendered form and field wrappers.
By default the class suffix is the form definition's `name`:

```html
<form class="nb-form nb-form-contact ...">
```

Each rendered field wrapper receives:

```html
<div class="nb-field nb-form-field-contact relative my-10">
```

Set `class_name` in the form JSON to share one styling hook across multiple
forms. The value is treated as a class suffix, not a full class list:

```json
{
  "name": "contact",
  "class_name": "site",
  "resource": "leads",
  "fields": {}
}
```

This renders `nb-form-site` on the form and `nb-form-field-site` on each
field wrapper. The default field wrapper style remains `relative my-10`.

To add classes for a specific render, set `form-field-wrapper-class` before
calling `[#build-form#]`:

```html
[#set form-field-wrapper-class="my-2"#]
[#build-form contact#]
```

Or pass the class directly to the shortcode:

```html
[#build-form contact field-wrapper-class="my-2"#]
```

These classes replace the default wrapper style slot (`relative my-10`). The
generated hook classes `nb-field` and `nb-form-field-{suffix}` are always kept.
With `field-wrapper-class="my-2"`, the field wrapper becomes:

```html
<div class="nb-field nb-form-field-contact my-2">
```

For a public form, explicitly allow the API POST with a route such as:

```
ext/uri/api/v1/leads/index.tpl
```

```html
[#api-allow post leads#]
```

This allows anonymous submissions for that one method/resource pair while keeping the rest of the API protected.

### Public submission form checklist

Contact forms, questionnaires, signup forms, and lead forms all use the same resource-write pattern:

1. Create a target resource for submitted records, e.g. `ext/data/questionnaire_entries/.meta`.
2. Create the form definition JSON next to the route, e.g. `questionnaire.json`.
3. Render it with `[#build-form questionnaire#]`.
4. Open only anonymous `POST` for the target resource:

```html
[#api-allow post questionnaire_entries#]
```

5. If the submission should send an email or trigger other side effects, attach an explicit create event to the target resource `.meta`:

```json
"events": {
  "create": ["questionnaire-entry-created"]
}
```

Each submission is stored as a normal record in the target resource and appears in the admin like any other resource record.

### Field types in forms

Same type names as resource fields: `text`, `textarea`, `email`, `url`, `select`, `upload`. Add `"help": "Hint text"` to any field for a help label below the input.

**Select field:**
```json
"status": {
  "type": "select",
  "name": "Type",
  "options": {
    "general": "General question",
    "support": "Support request"
  }
}
```

**Upload field:**
```json
"attachment": {
  "type": "upload",
  "name": "Attachment",
  "accept": ".pdf,.doc"
}
```

For forms with file upload, also set `"upload_field": "attachment"` at the root of the form definition.

### Grouping fields

Use `group_start` / `group_end` to visually group fields side by side:

```json
"fields": {
  "_g1": { "type": "group_start", "name": "Name" },
  "first_name": { "type": "text", "name": "First name" },
  "last_name":  { "type": "text", "name": "Last name" },
  "_g1e": { "type": "group_end" }
}
```

### CSRF and honeypot

Both are handled automatically by `[#build-form#]`. The form includes a hidden `form_key` (session-matched token) and a honeypot field. No extra configuration needed.

### Custom form handlers

For forms that need server-side processing beyond writing to a resource (e.g. file imports or enqueueing a background job), add handler files alongside the route:

```
ext/uri/contact/contact.json       ← form definition
ext/uri/contact/post_contact.inc   ← runs on submission
ext/uri/contact/validate_contact.inc  ← runs before post, return false to abort
```

The files are named `post_{name}.inc` and `validate_{name}.inc`, where `{name}` matches the form's `name` field. Both are optional — use one or both as needed.

---

An application login page uses the core login handling and only sets where it leads:

```text
[#set login_url=app/#]
[#post route=login#]
```

The form itself is `[#form-key login#]` with `email` and `password` fields.

## 12. Rich content fields — end-to-end

This section shows the full flow for an editable HTML field: resource definition → template output → inline admin editing.

### Step 1 — Define the field in `.meta`

```json
"intro": {
  "name": "Intro",
  "type": "html",
  "buttons": "bold,italic",
  "admin_col": false,
  "i18n": true
},
"body": {
  "name": "Body",
  "type": "html",
  "buttons": "h2,h3,h4,bold,italic,orderedlist,unorderedlist,quote,anchor",
  "media": true,
  "media_sizes": "sm-90,md-70,lg-60,xl-50,xxl-40",
  "admin_col": false,
  "i18n": true
}
```

- `buttons` is mandatory — always specify the exact toolbar buttons needed
- `media: true` enables the media browser; requires `media_sizes`
- `allow_tags` keeps extra tags in this field, for markup editors keep but the toolbar does not make, such as cards and tables: `"allow_tags": "article,span,table,thead,tbody,tr,th,td"`. Saving through the API keeps them, and `[#get-html resource.uuid.field#]` prints them. When the value reaches the template through a variable, name the same tags on output: `[#get-html story_html allow_tags="article,span,table,thead,tbody,tr,th,td"#]`. Without it, rich text keeps only headings, paragraphs, bold, italic, links, lists, quotes, line breaks and media. `script`, `style`, `object`, `embed` and `template` are never allowed, and event attributes and unsafe links are removed as in every html field.
- `admin_col: false` is mandatory for html fields (too large for table view)
- Add `i18n: true` if the site is multi-language

### Step 2 — Load the record in route.inc

```php
<?php
router_deny();
$parts = router_match(__FILE__);
if ($parts === false) {
    return;
}
load_library('data');
$record = data_read('articles', $parts[0]);
if (!$record) {
    return;
}
set_variable('article', $record);
router_accept();
```

### Step 3 — Output in the template

Use `[#get-html#]` to output an editable html field. When a logged-in admin views the page, the field becomes inline-editable directly in the frontend.

```html
<div class="prose">
  [#get-html article.intro#]
</div>

<div class="prose prose-lg">
  [#get-html article.body#]
</div>
```

For multi-language content, `[#get-html#]` resolves i18n field objects automatically. Add a language suffix when you explicitly need one language:

```
[#get-html article.body#]
[#get-html article.body.nl#]
```

### Step 4 — Enable inline editing

Add `[#html#]` to the route and ensure the user module is active (auto-loaded). Logged-in editors (`edit-inline-content`) then get the page actions pill: **Edit** switches inline editing on and off (asking to save or discard unsaved changes), and the settings button opens page settings or the record's admin page (`page-settings-link`). The pill can be dragged anywhere and docks in a corner when dropped near one. While editing, the focused field shows its field bar with Save.

### Inline editing attributes

For finer control over the inline editor (e.g. different toolbar than the `.meta` default, or to enable media on a field that doesn't have it in `.meta`), add `data-nb-edit` directly to a wrapper element:

```html
<div data-nb-edit="event.[#record.uuid#].main_text" data-nb-edit-options='{
    "buttons":"h2,h3,bold,italic,anchor",
    "media": true,
    "media_sizes":"md-70,lg-60"}'>
  [#get-html record.main_text#]
</div>
```

For inline image replacement, use `data-nb-edit-img` on the image wrapper:

```html
<div data-nb-edit-img="event.[#record.uuid#].main_img">
  [#get-img-html [#record.main_img#] sizes="xs-100,md-50"#]
</div>
```

Both attributes only activate for logged-in admins. The value format is `resource.uuid.field`.

An editable field may sit inside a `<dialog>` opened with `showModal()` (a privacy statement, for example): its toolbar and field bar open inside that dialog, so they stay above the page's top layer.

**Editors get formatting.** Inline-editable page text gives editors formatting by default: body text gets the rich set (headings, lists, quote, links, and media where the section can hold images or video); labels and titles get `bold,italic,anchor`. `"plain": true` (no toolbar, `[#get-html field plain#]` on output) is only for text where markup cannot work: a button label or card that sits inside an `<a>`, a record name used as an identifier, a page title that also feeds `<title>`.

**The host element follows the content.** Formatted text goes in a `<div>` host, never in a `<p>`: a `<p>` cannot hold paragraphs, lists, headings or media, and Enter inside a `<p>` host nests `<p>` elements. Only plain text may live in a `<p>`. A heading (`<h1>`–`<h6>`) or inline element (`<span>`, `<strong>`) may be a host with inline formatting only (`bold,italic,anchor`). Give a rich `<div>` host `prose prose-slate max-w-none` (plus `prose-invert` on a dark background) so headings, lists and paragraph spacing are styled:

```html
<h2 data-nb-edit="[#cfield intro_title#]" data-nb-edit-options='{"buttons":"bold,italic,anchor"}'>[#get-html intro_title#]</h2>
<div class="prose prose-slate max-w-none" data-nb-edit="[#cfield intro_text#]"
     data-nb-edit-options='{"buttons":"h2,h3,h4,bold,italic,orderedlist,unorderedlist,quote,anchor","media":true,"media_sizes":"sm-90,md-70,lg-60,xl-50,xxl-40"}'>
  [#get-html intro_text#]
</div>
```

`./nimbly test:architecture` warns about a `<p>` host that is not plain, and about block formatting or media on a heading or inline host.

---

## 13. Admin

The built-in admin is available at `/nb-admin/`.

The admin uses DaisyUI components. The following shortcodes from `core/modules/admin/lib/` handle data loading for admin views:

- `[#get-resource-records resource=users role=table#]` — loads all records + table-filtered fields into `data.records` and `data.fields`
- `[#get-resource-record resource=users uuid=abc123#]` — loads a single record for editing, with i18n and encryption handling
- `[#get-resource-meta resource=users#]` — loads only field definitions into `data.fields`

The legacy `_dep_` admin UI has been removed. Active admin routes and templates live in the non-`_dep_` admin paths.

### Dashboard

`/nb-admin/` (`[#dashboard#]`, `core/modules/admin/lib/dashboard/`) is organized around what a user needs to act on, not one card per subsystem. It renders up to five bands, plus any application bands, each present only when it has something to show for the current user's role:

- **Needs attention** — failed jobs, a recent fatal error or low disk space. Assets are not checked here: `orchestration:fleet:build` builds every site after a core change and commits `app.css`/`app.js` only when they changed.
- **Site status** — is the site current and healthy, in one glance. Every item follows the same shape: a dark, small uppercase label (Data/Core/Ext/System), then the one fact that actually answers "is this OK" rendered large but in a lighter tone (so labels anchor the eye and values don't shout), with supporting detail as a small caption underneath. For **Data**, the large fact is *when* ("18 hours ago", with the specific resource named in the caption below it — e.g. "Projects updated" — so it's directly checkable against the matching row in Your data, not an anonymous number). For **Core**/**Ext**, the large fact is *status* ("Up to date" or "N updates", amber when something's pending), with the raw "Updated X ago" timestamp demoted to the caption, plus an inline **Update now** for roles with `pull-core-updates`/`pull-ext-updates`. For **System** (`view-debug`), the large fact is a plain-language status — "OK" or "Low resources" (below 1GB RAM or 500MB disk free) — with the actual RAM/disk numbers as the caption and a **View debug** link into `/nb-admin/debug`. Everything here is a fact (with an action attached where one applies), never bare navigation — that's what Manage below is for.
- **Visits** — for roles with `view-stats`: visits, pageviews and bot/scanner requests over the last 30 days with the change against the 30 days before, and one bar per day (today partial, from the running log). PHP passes UTC hourly counts from `stats_recent_days()` in `core/lib/stats.php`; the `dashboard_stats` Alpine component groups them into the viewer's local days. The heading's Details link and each day bar open `/nb-admin/stats` (the bar for that day). That page (`core/modules/admin/uri/nb-admin/stats/`: a template-local `stats-data.inc` prepares the data, the route's `index.js` draws it; same permission) takes `?from=&to=` in the viewer's local dates, offers Today, Yesterday, 7 and 30 days, this month and this year, and shows visits and pageviews per hour (a range of up to 2 days), per day (up to 92) or per month, up to 400 days. Clicking a source filters the chart to that source; clicking a day or month bar opens it. Tables list sources, link previews per app ("Shared in"), pages, devices and languages. Hours and sources are regrouped in the viewer's timezone; the tables are summed in PHP over the UTC days of the range. See Request statistics.
- **Application bands** — every `ext/tpl/dashboard-band.tpl` and `ext/modules/<name>/tpl/dashboard-band.tpl`, rendered after Visits in name order (`dashboard_app_bands()`). This is how an application or ext module adds its own card without touching core. The template decides its own visibility (render nothing when the user may not see it) and uses the same section styling as Visits.
- **Your data** — the resources the current role can see, with record counts, disk usage, and last-updated time per resource.
- **Manage** — a section card like the others (`rounded-2xl bg-neutral-50 p-6 shadow`, same heading style as Your data), containing grouped clusters, one per resource, laid out with equal height (`items-stretch` on the row) so the row reads as one set rather than cards of mismatched size. Each cluster follows a strict internal order: a dark small uppercase heading, a caption fact (same `text-neutral-500` as Site status), then — only if the cluster genuinely has one — its single most important pill (e.g. `Media Library (N)`, `Jobs (N)`, or `Add user` when a cluster's main draw is a create action rather than a list), and finally a **secondary row** where everything else (remaining entry pills like `Users (N)`/`Roles (N)`, plus every other action) renders as plain underlined text links, all sharing one canonical link style (`dashboard_secondary_link_class()` in `dashboard.php`, reused as-is by the Site status "Update now"/"View debug" links and every `quick-action-*.tpl` partial — one style everywhere, not a per-context variant). A cluster has exactly one pill-weight element, never two competing for attention:
  - **Users & roles**: "N active sessions" caption, `Add user` pill (the create action is the main reason to visit this cluster), then `Users (N)` / `Roles (N)` / `Sign out everyone (N)` as secondary text links.
  - **Media library**: "Updated X ago" caption (the library's own last-modified time), `Media Library (N)` pill, then `Clear thumbnail cache` / `Delete unused media` as secondary text links.
  - **System**: "Scheduler last ran" caption, `Jobs (N)` pill (N = currently queued jobs — Jobs lives here, not its own cluster, since queue/scheduler and general site maintenance are the same "background infrastructure" concern), then `Run jobs now` / `Clear data cache` as secondary text links and `View system log` for roles with `view-system-log`. Data cache (`ext/data/.tmp/cache/_data`, the per-resource `data_read_all()` result cache from `core/lib/data.php` — normally self-invalidating on resource modification, but clearable here for troubleshooting) lives here rather than in Media library — it's a site-wide cache, not a media one, even though thumbnail cache (media-specific, `ext/static/_thumb_`) does belong in Media library.

  "Add role" is deliberately not a cluster action — not a daily action, so Roles is a plain secondary link, not a create button. The System cluster doubles as the only entry point into `/nb-admin/jobs` anywhere in the admin. Site settings is **not** a Manage cluster — it has no fact of its own to show, so it's a small gear-icon button in the dashboard's own header (top-right, `core/modules/admin/uri/nb-admin/dashboard-settings-btn.tpl`, gated on `edit-.config`) instead.

  Needs attention's items follow a similar "fact, then a light secondary pill action" shape (`core/modules/admin/lib/dashboard/attention.tpl`) — no em dashes separating message from action; the action sits on its own line below the message instead.

  Every Site status item and Manage cluster heading (`dashboard_status_heading()` in `dashboard.php`) uses the project's actual brand color (`text-primary`, from `ext/tailwind.theme.js`) rather than plain gray — one consistent accent, not a different hue per category. A per-category rainbow was tried and rejected (read as visual noise); a small colored icon badge per heading was also tried and rejected (it indented the label relative to the caption/value below it, breaking the column's flush-left edge). `text-primary` stays reserved for these headings only — amber/red keep their separate meaning (attention/warning) elsewhere on the page.

Users, Roles, and Media Library are **not** in the nimblybar's Resources sidebar dropdown (`core/tpl/nimblybar/menu-resources.tpl`) — that list shows only the project's own ext-defined resources. Users/Roles/Media Library are reachable from the dashboard's Manage clusters instead, keeping the sidebar scoped to "this project's data."

### Roles and permissions editor

`/nb-admin/roles/(id)` and `/nb-admin/roles/add` share one permissions matrix component (`core/modules/admin/lib/role-permissions/`, `[#role-permissions [#role-id#]#]` / `[#role-permissions new#]`) so the add and edit flows never drift apart. The matrix renders one row per resource (including the hidden `.content`, `.config`, `.files`, `.jobs` resources) with per-operation checkboxes plus a `manage-<resource>` column, and a separate `(all)` toggle for super-admin roles. Unchecking `(all)` never clears the individual checkboxes underneath — they are only hidden while `(all)` is active, so switching it off restores whatever was set before.

Identity (name/description) and permissions are saved together from a single form (`core/modules/admin/lib/role-identity/`) via one PUT/POST to the generic `/api/v1/roles` endpoint — there is no separate role-permissions API. The client (`matrix-sync.js`) collapses a row's checked operations into `manage-<resource>` when every operation is checked, and builds the final comma-joined `features` string sent as a plain field alongside the role's name/description.

`.files_meta`, `files_unused` and `files_usage` are not resources with their own row in the matrix — they are internal, derived data. `permission_normalize_hidden_alias()` (`core/modules/user/lib/permissions.php`) aliases them to `.files`, so granting a role any operation on the **Files** row also covers file metadata lookups, the unused-file check and the "Used in" filter the media picker relies on. Do not add separate matrix rows or permission tokens for them.

### Jobs and Site settings

`/nb-admin/jobs` (`core/modules/admin/lib/jobs-panel/`) is a diagnostic view over the job queue and scheduler — queued/running/done/failed counts, a table of jobs with their last error, and "Run due jobs now" / "Prune old jobs" actions, gated on `view-.jobs` / `manage-.jobs`. "Prune old jobs" removes both `done` jobs (aged off `completed_at`) and terminally `failed` jobs with no retries left (aged off `_modified`) older than 30 days — the same rule the scheduled `jobs:prune --days=30` task applies, so a fixed-and-forgotten failure eventually drops off the **Needs attention** band on its own. Each `done`/`failed` row also has its own **Delete** button (gated on `manage-.jobs`) for clearing an individual job immediately regardless of age — queued/running rows show it disabled, since deleting an in-flight job could orphan a lock or a running process.

`/nb-admin/settings` (`core/modules/admin/lib/site-settings/`) is one flat page gated on `edit-.config`. It edits the site-wide `.config/site` record: name, description, languages, text direction (`direction`, `ltr`/`rtl`, rendered as `<html dir>`) and admin sidebar position (`nimblybar.side`). Name, description, direction and side are per-language values, and each field has its own language switch. On save, direction and side are filled in for every site language: Arabic, Persian and Hebrew start `rtl` with the sidebar on the right, and other languages start `ltr` and left. For users with `manage-system`, it also holds the custom pages switch with its page types, and the navigation editing switch (`.config/managed_pages`). Each switch shows only when there is a `pages` resource or navigation slots to switch on. Pages appear under Resources in the Nimbly bar; the Navigation admin tab is hidden for everyone while its switch is off. A template shows an editable menu with `[#managed-navigation slot=main var=main_navigation#]` and renders the tree itself; each item carries `label_html`, `href` (ready for a link; empty for a group), `kind`, `current`, `ancestor` and `children`. Setup is in `core/modules/managed-pages/README.md`. This is distinct from the per-page title editor behind the nimblybar gear icon, which edits `page_settings.page_title`, `page_settings.page_description` and `page_settings.share_image` for the current page only. The page is its route, keyed by `[#url-key#]`: on a dynamic route such as `uri/en/work/(slug)/` every record shares one key (`en_work_slug_`, stored as `.config/en_work_slug_`), so a share image set from one case page applies to all of them. For a different image per record, the route sets `og-image` from a record field. A description the route sets itself wins over the page setting, so on a dynamic route each record keeps its own. The share image is a media-library image that becomes the page's `og-image` (`og:image` and `twitter:image`, the picture in link previews), unless the route sets `og-image` itself; without one the page has no preview image.

### Resource record switcher

Generic resource edit pages (`/nb-admin/(resource)/(id)`) include a record switcher (`core/modules/admin/lib/resource-switcher/`) so an editor can jump between records without going back to the list. It picks a UI based on record count: a handful of records render as pills, up to ~100 render as a native `<select>` (browsers already support type-ahead-to-jump), and beyond that it switches to a debounced live-search input backed by `resource_get()`'s `search`/`limit` GET params (`core/modules/api/lib/api.php`) rather than loading every record client-side.

---

## 14. API

The Nimbly API has routes for every resource. Access is still controlled by role permissions, bearer tokens, or an explicit public `[#api-allow#]` route for narrow cases such as public forms.

### Endpoints

```
GET    /api/v1/{resource}          → list all records
POST   /api/v1/{resource}          → create a new record
GET    /api/v1/{resource}/{uuid}   → get a single record
PUT    /api/v1/{resource}/{uuid}   → update a record (partial update — only supplied fields are changed)
PATCH  /api/v1/{resource}/{uuid}   → same as PUT
DELETE /api/v1/{resource}/{uuid}   → delete a record
DELETE /api/v1/{resource}          → delete all records (requires `api_delete_resource_{resource}` or `(all)`)
```

A list takes these query parameters:

- `limit`, `offset`: one page of the list, `?limit=20&offset=40`.
- `sort`: as in `[#data#]`, e.g. `date|desc` or `title|text|asc`, several separated by commas.
- `filter`: as in `[#data#]`, e.g. `status:new||todo,published:1`.
- `search`: records whose title contains the text; in a resource without a title field, records with the text in any field.

With any of the first four the answer has `total`, the number of records before the cut, next to `count`, the number returned. A page is answered without reading every record. Sorting or filtering on a field the API never returns (`hidden`, `encrypt`) is refused with HTTP 400.

Collection deletion is a distinct destructive capability. Record deletion
permissions such as `api_delete_{resource}`, API wildcards, ordinary
`delete-{resource}`, and `manage-{resource}` never grant it. A denied collection
deletion returns HTTP 403 and names the required
`api_delete_resource_{resource}` permission in `needs`.

### OpenAPI

`GET /api/v1/openapi.json` (`core/modules/api/lib/api-openapi.php`) answers this site's API as an OpenAPI 3.0.3 document generated from the resource `.meta` files: per resource the operations the caller may use (`_api_access_str()`, the same check as the API) and a record schema with field types, `required`, select options as `enum`, and i18n fields as objects keyed by language. Hidden and encrypted fields and the users' sign-in values are left out; dot-resources other than `.files` are not listed. Without a session or token it answers 403.

### From the site's own scripts

Code on the site needs no token: the browser sends the signed-in user's session and the API applies that user's permissions. `nb.api` (core `js/nb_api.jsx`, loaded with `app.js`) wraps `fetch` with the session cookie and returns the parsed JSON, also for errors:

```js
const list = await nb.api.get(nb.base_url + '/api/v1/projects?limit=12');
const created = await nb.api.post(nb.base_url + '/api/v1/projects', { title: 'Harbour Atlas' });
await nb.api.put(nb.base_url + '/api/v1/projects/' + uuid, { published: true });
await nb.api.delete(nb.base_url + '/api/v1/projects/' + uuid);
```

Any client that sends the session cookie (`credentials: 'same-origin'`) works the same way.

### Authentication

> **Use this for all external API access.** Any site, script or service that reads or writes through the API signs in as a Nimbly user with API access and gets a token here. Don't invent shared secrets, per-record keys or other parallel auth. Give the calling party its own user, with a role holding only the feature it needs. In a custom endpoint, check that feature with `api_access('<feature>')` (core/modules/api/lib/api.php), then scope the data to the signed-in user (`$_SESSION['username']`).

The user needs API access: the **API access** switch in the user's action panel at `/nb-admin/users/<uuid>` (admins, or a role with the `grant-api-access` feature) sets `api.access` on the user record; off, the token endpoint and existing tokens are refused. Through the users API only that role may send `api`, and only `{"access": true|false}`; the token itself comes from the token endpoint alone.

Obtain a Bearer token by posting credentials:

```bash
curl -X POST "/api/v1/auth/token" \
  -H "Content-Type: application/json" \
  -d '{"email": "admin@example.com", "password": "yourpassword"}'
```

Response:
```json
{
  "token": "anSojGGKOveDuIypVGbx...",
  "token_created": 1741265734,
  "token_expires": 1741308617,
  "code": 200,
  "success": true,
  "status": "ok"
}
```

Tokens expire after **10 minutes**. Refresh before expiry with a GET to the same endpoint:

> **PHP-FPM and the Authorization header**
> On servers running PHP-FPM (rather than mod_php), Apache strips the `Authorization` header before it reaches PHP. The Nimbly API validates Bearer tokens via `getallheaders()["Authorization"]`, so without the header, every authenticated API call returns `403 ACCESS_DENIED` even with a valid token.
>
> `core/cli/setup/htaccess.tpl` includes the fix by default (`system:setup` for new installs; `system:repair` brings an existing project's `.htaccess` level with it):
>
> ```apache
> CGIPassAuth On
> RewriteCond %{HTTP:Authorization} ^(.*)
> RewriteRule .* - [E=HTTP_AUTHORIZATION:%1]
> ```
>
> `CGIPassAuth On` tells Apache to forward the Authorization header to the FPM process. The `RewriteRule` additionally exposes it as `$_SERVER['HTTP_AUTHORIZATION']` for any code that reads that directly. Both lines are needed for full compatibility. Any project that exposes the Nimbly API to external clients on a PHP-FPM host requires this — if `.htaccess` was hand-edited after generation and lost this block, run `system:repair --yes` to restore it.

```bash
curl -X GET "/api/v1/auth/token" \
  -H "Authorization: Bearer YOUR_VALID_TOKEN"
```

Include the token in every API request:

```
Authorization: Bearer YOUR_TOKEN
Content-Type: application/json
```

### Response format

All successful responses return `success: true` and `status: ok`:

```json
{
  "articles": {
    "abc123": {
      "uuid": "abc123",
      "title": "Hello world",
      "published": "1"
    }
  },
  "count": 1,
  "message": "RESOURCE_CREATED",
  "code": 201,
  "success": true,
  "status": "ok",
  "memory_usage": "403Kb",
  "execution_time": "0.010s"
}
```

| Field | Description |
|---|---|
| `count` | Number of records returned or affected |
| `message` | `RESOURCE_CREATED` (201), `RESOURCE_UPDATED` (200), `RESOURCE_DELETED` (200) |
| `code` | HTTP status code |
| `success` | `true` on success, `false` on error |
| `execution_time` | Server processing time |

### Error responses

```json
{
  "message": "ACCESS_DENIED",
  "needs": "api_delete_users,api_delete_(any),api_(any)",
  "code": 403,
  "success": false,
  "status": "error"
}
```

Common error codes:

| Code | Message | Description |
|---|---|---|
| 400 | `INVALID_DATA` | Malformed request, or a filter or sort on a hidden field |
| 401 | `INVALID_CREDENTIALS` | Wrong email or password at `auth/token` |
| 403 | `ACCESS_DENIED` | No session, token or allowance with the required permission; `needs` lists them |
| 404 | `RESOURCE_NOT_FOUND` | Record or resource does not exist |
| 405 | `METHOD_NOT_ALLOWED` | The method has no handler |
| 409 | `RESOURCE_EXISTS` | A record with this identifier already exists |
| 413 | `UPLOAD_TOO_LARGE` | The upload exceeds the server limit |
| 422 | `INVALID_DATA` | A value fails the resource's validation |
| 500 | `RESOURCE_CREATE_FAILED`, `RESOURCE_UPDATE_FAILED`, `RESOURCE_DELETE_FAILED` | The write failed |

### Authorization

Access is role-based. When a request is denied, the `needs` field lists the permission patterns that would grant access:

```json
"needs": "api_delete_users_123,api_delete_users,api_(any)_users,api_delete_(any),api_(any),delete-users,manage-users"
```

User roles should use canonical resource permissions: `view-<resource>` for GET, `create-<resource>` for POST, `edit-<resource>` for PUT/PATCH, `delete-<resource>` for DELETE, plus `import-<resource>` and `export-<resource>` for import/export routes. Legacy `api_*` tokens are still accepted for compatibility. Roles and their permissions are managed in the admin under `/nb-admin/roles/`.

### Custom UUID

Records use generated uuids; leave `uuid` out of the POST body. A meaningful value such as a date, slug or external system ID is not a record key: store it in a field and list that field in the `.meta` `index` and `unique` keys, so it can be looked up and cannot be duplicated.

### File upload

Files are uploaded to the special `.files` resource as `multipart/form-data`:

```bash
curl -X POST "/api/v1/.files" \
  -H "Authorization: Bearer TOKEN" \
  -F "file=@photo.jpg"
```

Response includes the file UUID, which is the **MD5 checksum** of the file content:

```json
{
  "files": {
    "uuid": "44556fd2a0d9463b6506e6e101e20bfe",
    "name": "photo.jpg",
    "type": "image/jpeg",
    "size": 2048
  },
  "message": "RESOURCE_CREATED",
  "code": 201
}
```

Re-uploading an identical file returns `RESOURCE_CREATED` with the same UUID — the upload is idempotent by checksum.

### File metadata — `.files_meta`

Every uploaded file has a corresponding metadata record in `.files_meta/{uuid}`. This is a separate resource from `.files` (which stores the raw binary). The metadata record contains:

| Field | Description |
|---|---|
| `uuid` | File UUID — MD5 checksum of the file content |
| `name` | Original filename (e.g. `KH-Menukaart.pdf`) |
| `title` | Admin-set display title per language (e.g. `{"en": "KetelHuis Menu", "nl": "KetelHuis Menukaart"}`) — may be empty |
| `description` | Admin-set description per language — may be empty |
| `type` | MIME type (e.g. `application/pdf`, `image/jpeg`) |
| `size` | File size in bytes |

When displaying a file reference stored as a UUID (e.g. in page settings or a resource field), always read the display name and type from `.files_meta`, not from the UUID itself. In templates, `nb.media_library.unfiltered` contains the full `.files_meta` records loaded at page init — use this for client-side display without extra API calls.

Prefer `title` over `name` as the user-facing display label; fall back to `name` when `title` is empty.

The caption fields need no setup. When a site's `.files_meta/.meta` declares no fields, `data_meta()` supplies core's `title` and `description` (per site language, with `ai_prompts`), so the Translate with AI button in the media library works on every multilingual site. A site that declares its own `.files_meta` fields keeps them; they replace the default, for example to change the prompts:

```json
{"fields": {"title": {"type": "text", "i18n": true, "ai_prompts": {"_all": ["Translate the title of a product photo."]}}}, "languages": "site"}
```

### Image serving

Uploaded images are served at `/img/{uuid}/{spec}`:

| Spec | Example | Description |
|---|---|---|
| `{W}x{H}f` | `300x300f` | Fit into box, aspect ratio preserved |
| `{W}x{H}c` | `300x200c` | Crop from center to exact dimensions |
| `{W}w` | `300w` | Resize to width |
| `{H}h` | `300h` | Resize to height |
| `{W}w?ratio=R` | `800w?ratio=4` | Resize to width, centre-cropped to width ÷ height = R |

```
/img/44556fd2a0d9463b6506e6e101e20bfe/500x500c
```

Images are served as **WebP**. Upscaling is not allowed.

Files of a resource with `"private_files": true` are only served to users who may view that resource; see the root `.meta` keys.

A PDF gets the same thumbnails, made from its first page, when the server has `pdftoppm` (Ubuntu package `poppler-utils`). Use fit (`f`) to show the whole page. The page is rendered once and then served from the thumbnail cache.

### Scalability

Nimbly loads resources into memory for fast access. By default, all records live in one flat directory. Above ~10,000 records filesystem performance starts to degrade.

For high-volume resources, enable `splitdir` in `.meta`:

```json
{
  "fields": { ... },
  "splitdir": true
}
```

With `splitdir` enabled, records are stored in a two-level directory tree based on the first characters of their UUID (e.g. `ab/cd/<uuid>`). This keeps directory sizes small and maintains performance at large scale. The data library handles the path transparently — no changes needed in templates or code.

---

## 15. Custom Shortcode Libraries

Custom shortcode libraries live as single PHP files in `ext/lib/`:

```
ext/lib/prepare-events.php
```

The older directory format is still supported for compatibility:

```
ext/lib/prepare-events/prepare-events.php
```

Use the directory format only when the library needs support files that belong beside the entrypoint.

The function must be named `<name>_sc($params)` with hyphens converted to underscores:

```php
<?php

function prepare_events_sc($params)
{
    // Read a variable set by [#data#] or [#set#]
    $events = get_variable('data.event');

    $result = [];
    $today = date('Y-m-d');
    foreach ($events as $event) {
        if ($event['date'] >= $today) {
            $result[] = $event;
        }
    }

    // Write back — [#repeat data.event#] will now only see future events
    set_variable('data.event', $result);
}
```

Called in templates exactly like any other shortcode:

```
[#data event filter=published:1 sort=date|string|asc#]
[#prepare-events#]
[#repeat data.event#]
```

### PHP variable API

| Function | Description |
|---|---|
| `get_variable('data.event')` | Reads any template variable by dot-notation path |
| `set_variable('data.event', $value)` | Writes a variable at the given path |
| `set_variable_dot('record', $array)` | Writes an associative array as a dot-notation variable (`record.field`, `record.uuid`, etc.) |

### Libraries are for business logic, not simple value lookup

Use a library only when the work involves real business logic or data preparation that cannot be expressed cleanly with existing shortcodes. Simple lookup, conditionals, date formatting, and direct field output belong in templates using `[#get#]`, `[#if#]`, `[#fmt#]`, `[#date#]`, `[#data#]`, and similar shortcodes.

Before creating anything in `ext/lib/`, answer these questions in order:

1. **Can core already do this?** Prefer existing Nimbly shortcodes, core libraries, resource configuration, `[#data#]`, `[#repeat#]`, `[#if#]`, `[#fmt#]`, and local templates. For comma-separated UUID reference fields, load the target resource once and `[#repeat ... csv#]` over the UUIDs before considering PHP. Do not create a project library because you missed an existing core facility.
2. **Is backend PHP the right place?** If the work is filtering, searching, sorting, toggling UI state, expanding/collapsing content, map/list synchronization, or other browser interaction, prefer Alpine.js with `[#fmt var=... json#]`. Backend PHP should prepare canonical server data, not manage client interaction state.
3. **Can the data model or template structure solve it?** If the code only works around awkward data shape, consider whether the resource field, route template, or reusable `.tpl` component should change instead.
4. **If a library is still needed, is it minimal?** A justified library should do the smallest server-only job: normalize input, read records, compute values, and set template variables. It must not own markup, styling, layout, UI state, or copy that belongs in templates/content.

Do not create a library just to copy fields into new variables, rename values for display, or wrap a template call. That adds indirection without behavior.

Keep responsibilities narrow. A library named for one concept must not quietly take ownership of unrelated concerns such as rendering decisions, payment links, session banners, analytics, or layout state. Split those concerns into templates, existing shortcodes, configuration data, or separate purpose-built libraries.

When a library is justified, it should prepare data and set template variables. HTML belongs exclusively in `.tpl` files — never in PHP strings returned from a library function.

Prefer returning a small value when the logic is just classification:

```php
// correct
function membership_status_sc($_params)
{
    $expires = get_variable('user.membership_expires');
    if ($expires === '2037-12-31') {
        return 'lifetime';
    }
    if ($expires <= date('Y-m-d')) {
        return 'expired';
    }
    return 'active';
}
```

```html
[#member-status-[#membership-status#]#]
```

Use prepare-then-render when logic needs to compute multiple values for a template:

```php
function prepare_membership_status_sc($_params)
{
    load_library('env');
    $expires = get_variable('user.membership_expires');
    $link_annual = env('STRIPE_LINK_ANNUAL');
    set_variable('member-expires-date', date('M j, Y', strtotime($expires)));
    set_variable('member-link-annual', htmlspecialchars($link_annual));
}
```

```html
[#prepare-membership-status#]
[#membership-status#]
```

```php
// wrong — never do this
function membership_status_switch_sc($_params)
{
    return '<section class="mb-10"><div class="bg-cnormal ...">Active Member</div></section>';
}
```

If a library must render a template, use `run_buffered($path_to_tpl_file)`. The path is a filesystem path; anchor it with `dirname(__FILE__)`. Templates for a module live in `ext/modules/<name>/tpl/`.

### Template-local libraries (.inc)

Not every library is a reusable building block. Some PHP files exist only to serve a single template — bootstrap logic, page-specific data preparation, or one-off configuration that does not belong in the global `ext/lib/` namespace.

Place these as `(shortcode-name).inc` files alongside the template that uses them:

```
core/tpl/html/
  init.tpl
  create-settings.inc    ← loaded only when called from init.tpl
```

`find_library()` checks the calling template's directory for a matching `.inc` before falling back to `ext/lib/` or `core/lib/`. Because the lookup walks the shortcode stack, it resolves to the innermost calling template's directory — so `[#create-settings#]` called from `core/tpl/html/init.tpl` finds `core/tpl/html/create-settings.inc`, not a global lib.

The `.inc` extension signals "private / internal". These files are invisible to templates in other directories.

Rules:
- Use `.inc` for logic that is only meaningful in the context of one template and would not make sense reused elsewhere.
- The function name still follows the `<name>_sc($params)` convention.
- Do not name a `.inc` file after a global lib (`data.inc`, `url-key.inc`) — the local file would silently shadow the global one within that template scope.
- `route` is a **forbidden** shortcode name — `route.inc` belongs exclusively to the routing system and cannot be repurposed as a library.

---

## 16. Modules

A module is a self-contained feature that bundles its own routes, templates, libraries, and install logic.

Use a module when:
- A feature has **both a library (shortcode) and a dedicated route** that belong together — e.g. a Stripe integration with a webhook endpoint and a `stripe-webhook` shortcode.
- A feature ships as a **reusable unit** — e.g. an event system, a shop, a blog — rather than a loose set of pages.
- A feature needs an **install script** to create resources or register routes.

Use `ext/lib/` and `ext/uri/` directly (without a module) for things that don't naturally group together — a standalone utility shortcode, or a one-off page with no associated library.

### Module directory structure

```
ext/modules/<name>/
  .install.inc     # Install script — runs once when the module is installed
  lib/             # Shortcode libraries scoped to this module
  tpl/             # Templates scoped to this module
  uri/             # Routes scoped to this module (merged into the URL space)
```

Module templates follow the same `index.tpl` convention as `ext/tpl/`. A template at `ext/modules/member/tpl/member-status/index.tpl` is callable as `[#member-status#]`. Flat `.tpl` files inside the folder are partials — only `index.tpl` is the public shortcode entry point.

Routes inside `modules/<name>/uri/` are served at the same paths as if they were in `ext/uri/`. A route at `ext/modules/event/uri/event/(slug)/index.tpl` is accessible at `/event/<slug>/`.

### Module auto-discovery

All modules in `ext/modules/` and `core/modules/` are discovered automatically on the first template lookup of any request. There is no need to declare or load a module explicitly — its templates, libraries, and routes are always available.

The `[#module name#]` shortcode is a no-op and should not be used. Use `[#nop module event#]` or a comment if you want to document a dependency inline.

### `.install.inc`

The install script runs when `./nimbly module:install <name>` (or the admin install button) is executed. Use it to create the resource(s) and register any dynamic routes the module needs.

```php
<?php

load_library("data");

// Create the resource if it doesn't exist yet
$result = data_create_resource("events", [
    "fields" => [
        "title"     => ["name" => "Title", "type" => "text", "required" => true],
        "title_slug" => ["name" => "URL slug", "type" => "slug", "source" => "title"],
        "published" => ["name" => "Published", "type" => "boolean"],
        "date"      => ["name" => "Date", "type" => "date"],
        "body"      => ["name" => "Body", "type" => "html",
                        "buttons" => "h2,h3,bold,italic,anchor",
                        "media" => true, "media_sizes" => "sm-90,md-70,lg-60",
                        "admin_col" => false],
        "sort_order" => ["name" => "Sort order", "type" => "text", "admin_col" => false]
    ],
    "index" => ["title_slug"],
    "sort" => ["field" => "sort_order", "flags" => "numeric", "order" => "asc"]
]);

// Register any dynamic routes this module needs
$route = 'events/(slug)';
$result &= data_exists(".routes", md5($route))
    || data_create(".routes", md5($route), ["route" => $route, "order" => 200]);

return $result;
```

### PHP data API (available in `.install.inc` and `route.inc`)

| Function | Description |
|---|---|
| `data_create_resource($name, $meta)` | Creates a new resource with the given `.meta` definition |
| `data_create($resource, $uuid, $data)` | Creates a new record |
| `data_read($resource, $uuid)` | Reads a single record by UUID |
| `data_exists($resource, $uuid)` | Returns true if a record exists |
| `load_library($name)` | Loads a shortcode library so its PHP functions are available |

### Slug-to-UUID routing

Use the index system to resolve a slug from the URL to a record. Add `title_slug` to the `index` array in `.meta`, then look it up in `route.inc`:

```php
<?php

$parts = router_match(__FILE__);
if ($parts === false || count($parts) !== 1) {
    return;
}

load_libraries(['data', 'util']);

$records = data_read_index('events', 'title_slug', md5_uuid($parts[0]));
if (empty($records)) {
    return;
}

$record = reset($records);
set_variable_dot('record', $record);

router_accept();
```

The record UUID is stable and random — slugs are stored as regular fields and indexed for fast lookup. If the slug field changes, the index updates automatically on next save.

---

## 17. UX principles

Before deciding what to put on a page, reason through these questions:

- **Does the user know what this is?** Only show data the user can interpret and act on. Internal IDs, legacy reference numbers, and system fields have no place on a user-facing page — keep them in the data layer.
- **Does it help the user right now?** Every element must earn its place. If it does not reduce confusion, enable an action, or communicate something the user needs, leave it out.
- **Does it match the user's mental model?** (Nielsen heuristic #2 — match between system and real world.) Show concepts in the user's language, not the system's. A membership number from an old platform is meaningless to someone who never knew it existed.
- **Is the hierarchy clear?** The most important information should be most prominent. Supporting details are secondary. Technical details are hidden or absent.
- **Is there friction?** Every extra field, label, or link adds cognitive load. Default to less. Add only when there is a clear user need.

Apply this reasoning before adding any field, section, or link to a template.

---

## 18. Anti-patterns

- Do not modify `core/`
- Do not add database concepts (tables, joins, foreign keys) — use resources
- Do not define system fields (`uuid`, `_created`, etc.) in `.meta`
- Do not create HTML fields without explicit `buttons` config
- Do not create resources without considering `admin_col`, sorting, and required fields
- Do not add `i18n: true` by habit to technical fields; use it only when the field value should intentionally differ per language
- Do not define `languages` on a resource without also defining it in site config
- Do not create sloppy or inconsistent resource schemas. Keep them production-ready, but still minimal and requirement-driven.
- **Do not put HTML in library PHP files** — libraries set variables and call `run_buffered()`, templates render HTML

---

## 19. Code Quality & Conventions

### Efficient development with agents

Agents should minimize context and command output. Search locally before
reading a large file, and use `docs:section` or `docs:search` for targeted
reference lookup. For bulk inspection, validation, or mechanical
transformations, create or reuse deterministic local scripts. Prefer scripts
that support dry runs and concise summaries.

Scripts can collect evidence and apply mechanical changes, but agents must
review the diff and make architectural decisions themselves. Do not delegate
judgment blindly to a script.

### Always use curly brackets

Every control-flow block — `if`, `else`, `foreach`, `while`, `for` — must use `{` and `}`, even for single-line bodies. This applies to both PHP and JavaScript.

```php
// correct
if ($value) {
    do_something();
}

// wrong
if ($value) do_something();
if ($value)
    do_something();
```

```javascript
// correct
if (value) {
    doSomething();
}

// wrong
if (value) doSomething();
```

PHP naming: **snake_case everywhere** — functions, variables, parameters, file names. No camelCase or PascalCase in PHP.

### Proper solutions over hacks

Always solve the underlying problem. If the right fix requires a refactor, do the refactor. Never paper over an issue with workarounds, conditional flags, or code that compensates for a broken assumption.

- If a template needs data that isn't available, fix the data loading — don't hardcode a fallback.
- If a field type doesn't support a use case, extend the field type — don't work around it in the template.
- If a layout breaks, fix the layout — don't hide the symptom with z-index tricks or overflow hacks.

A proper solution is always preferable to a hack, even when it takes more effort.

### Component architecture

When adding a self-contained feature to a project — a photo collage, an interactive map, a newsletter signup block, a countdown timer — build it as a component, not as inline code on a page.

In Nimbly, a component is a reusable template in `ext/tpl/<name>/`:

```
ext/tpl/photo-collage/index.tpl    ← template, styled with Tailwind classes
ext/tpl/interactive-map/index.tpl
```

Called from any page template with its shortcode name:

```
[#photo-collage#]

[#set map_location=Amsterdam overwrite#]
[#interactive-map#]
```

A template takes no parameters: a call with parameters, such as `[#interactive-map location=Amsterdam#]`, is not rendered. Set the variables the template reads before calling it. A library shortcode does take parameters.

Rules for components:

- **Self-contained** — all markup and logic live inside the component directory, styled with Tailwind classes in the template. The page template only calls the shortcode. Stylesheets are possible too: `ext/theme.css` is the entry point, so import them there. They suit CSS a class cannot express (keyframes, print rules, third-party widget overrides).
- **Configurable by the caller** — read anything that varies per use from variables the caller sets (`[#set map_zoom=12 overwrite#]`). Do not hardcode values that belong to the caller.
- **No side effects** — a component should not assume what page it is on, what other components are present, or what CSS classes the parent defines.
- **Portable** — a well-built component can be copied to another `ext/` repo and used immediately without modification.

For most UI components a template is sufficient. Promote to a module (see Modules) only when you need to install a resource (e.g. an event system that creates an `events` resource on install) or register dedicated routes (e.g. `/event/(slug)/`). A photo collage, an interactive map, a countdown timer, a newsletter block — none of these need a module.

### Commit messages

Use the [Conventional Commits](https://www.conventionalcommits.org/) standard for commit messages. Keep messages short, specific, and professional. One line is almost always enough. No "Co-authored-by", no generated noise, no trailing metadata.

**Good:**
```
fix: prevent mobile h1 overflow and align hamburger
feat: add eventdates field with per-occurrence time and ticket info
style: reduce tablet section top padding to match mobile
```

**Bad:**
```
fix stuff
WIP
Update files
Fix mobile h1 overflow and hamburger alignment
Co-Authored-By: Claude <noreply@anthropic.com>
```

If more context is needed, add it as a second paragraph after a blank line — but the first line must stand alone and be specific.

---

## 20. Form field rendering pipeline

This section explains the full flow from a resource field definition to a rendered form input. Read this before building a new field type.

### Flow overview

```
.meta field definition
  ↓
render_field() — PHP (core/modules/forms/lib/render-field.php)
  ↓
_f.* template variables
  ↓
[#field-{type}#] template (core/modules/forms/tpl/field-{type}/index.tpl)
  ↓
Alpine.js form_data.{field}   ← x-model binding
  ↓
API POST/PUT on submit
```

### `render_field()` and the `_f.*` context

`render_field()` is the gateway. It:

1. Takes a field definition array, the field key, and optional value/store/source parameters
2. Spreads the entire field definition into `_f.*` via `set_variable_dot('_f', $def)` — every `.meta` attribute is automatically available in the template
3. Sets computed variables on top: `_f.key`, `_f.title`, `_f.value`, `_f.model`, `_f.required`, `_f.ai`, `_f.bg`
4. Dispatches to `[#field-{type}#]` — the template for that field type

`_f.model` is the Alpine.js `x-model` expression, computed as `{store}.{field}`. The default store is `form_data`. For i18n fields it becomes `form_data.{field}[{lang}]`.

Standard `_f.*` variables available in every field template:

| Variable | Contents |
|---|---|
| `_f.key` | Field name / HTML name attribute |
| `_f.title` | Display label (from `name` in .meta) |
| `_f.value` | Pre-populated value |
| `_f.model` | Alpine x-model expression, e.g. `form_data.email` |
| `_f.required` | Whether the field is required |
| `_f.bg` | Background color class for the floating label |
| `_f.*` (any) | All other field definition keys — `_f.accept`, `_f.options`, `_f.resource`, etc. |

### `form_data` — the Alpine.js store

`form_data` is the reactive Alpine.js object that holds all current field values. It is declared on the `<form>` element. Each field writes its value here via `x-model="[#_f.model#]"`.

On submit, `form_data` is spread into the API payload and POSTed to `/api/v1/{resource}`. Rich editor fields (HTML, gallery, image) write their values through a separate mechanism (`nb.edit.get_field_values()`), which is merged in automatically — field templates do not need to handle this.

### The simplest field template

`field-default/index.tpl` is the base for text-like fields:

```html
<div class="[#_f.wrapper_class#]">
    <input type="[#_f.type#]" value="[#_f.value#]" name="[#_f.key#]"
        x-init="[#_f.model#]=`[#_f.value#]`"
        x-model="[#_f.model#]"
        [#if _f.required=(not-empty) echo=required#]
        class="input input-bordered w-full" />
    <label class="pointer-events-none absolute left-3 -top-2.5 px-1
            font-bold text-sm leading-tight [#get _f.bg default=bg-neutral-50#]">
        [#_f.title#][#if _f.required=(not-empty) echo=" *"#]
    </label>
</div>
```

### Adding a new field type

1. Create the template:
   ```
   core/modules/forms/tpl/field-{type}/index.tpl   ← core types
   ext/tpl/field-{type}/index.tpl                   ← project-specific types
   ```

2. In the template:
   - Bind to Alpine via `x-model="[#_f.model#]"`
   - Seed the initial value with `x-init="[#_f.model#]='[#_f.value#]'"`
   - Use `[#_f.key#]` as the HTML `name` attribute
   - Access type-specific options via `_f.*` (e.g. `[#_f.accept#]` for file restrictions)

3. Register the type name in `.meta` — it is immediately usable once the template exists.

4. If the field manages complex state (e.g. a file picker, a media browser trigger), nest its own `x-data` inside the form's `x-data`. The outer `form_data` remains accessible from nested scopes.

Custom fields use the `field-{type}` template convention and the `_f.*`
context (`_f.model`, `_f.key`, `_f.title`, `_f.bg`, etc.). Field templates
from an older generation, with `_fmodel`, `_fid`, `_ftitle`, `_fbg`,
`_bf_render_field()` or Tailwind Elements `data-te-*` attributes, are rebuilt
in this form rather than carried forward.

Nested and repeater fields must explicitly manage nested Alpine model paths.
For example, a `group` field that stores `locations` should bind child fields
to paths such as `form_data.locations[ix].location` or pass an explicit model
override when reusing `render_field()`. Do not assume the core renderer can
infer nested array paths from a flat field key.
