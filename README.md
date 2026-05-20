# Partner Directory

A WordPress plugin for managing and displaying a directory of **Partner
Organizations**. Partners are managed in the WordPress admin, displayed on the
front end through a Gutenberg block, and exposed through a custom REST API
endpoint.

---

## Features

- **Custom post type `partner`** with:
  - **Name** — the post title
  - **Logo** — the post's featured image, with an optional per-partner
    **alt text** override for accessibility (falls back to the media-library
    alt, then the partner name)
  - **Website URL** — a sanitised, nonce-protected meta field
  - **Category** — a real `partner_category` taxonomy (e.g. Education,
    Nonprofit, Corporate)
- **Dedicated admin page** — a single "Partners" screen with a list table and
  an add/edit modal dialog. The default CPT edit screens are suppressed, so
  every required field is on one focused page.
- **Gutenberg block** (`Partner Directory`) — server-rendered grid of partners
  with logo, name and website link; per-block category and column settings,
  plus an optional **visitor-facing category filter**.
- **REST API** — `GET /wp-json/custom/v1/partners` returning structured JSON,
  with category filtering, pagination, transient caching and a per-IP rate
  limit.
- **Role-based permissions** — a custom capability set and a dedicated
  `Partner Manager` role, so partner access is independent of regular posts.
- **Local dev environment** — DDEV config (preferred) plus a plain
  `docker-compose.yml` fallback.
- **Integration tests** — a PHPUnit suite running against the WordPress test
  framework, exercised on every push by GitHub Actions.

---

## Requirements

- WordPress 6.4+
- PHP 8.0+
- [DDEV](https://ddev.readthedocs.io/) **or** Docker + Docker Compose

---

## Setup

The repository root contains the plugin in `partner-directory/` and the dev
environment configuration. WordPress core itself is **not** committed — it is
downloaded into a gitignored `wp/` directory on first run.

### Option A — DDEV (preferred)

```bash
git clone <repo-url>
cd <repo>
ddev start
```

On first start, DDEV downloads WordPress, installs it, symlinks the plugin into
`wp-content/plugins/` and activates it. When it finishes:

- Site: the URL printed by `ddev start`
- Admin: `/wp-admin` — user `admin`, password `admin`

### Option B — Plain Docker Compose

```bash
git clone <repo-url>
cd <repo>
docker compose up -d
```

Then:

1. Open <http://localhost:8080> and complete the WordPress install wizard.
2. In **Plugins**, activate **Partner Directory**.

The plugin directory is bind-mounted, so host edits are picked up live.

### Try it out

1. **Partners** in the admin menu → click **Add New**. A modal opens with
   Name, Logo (with optional alt text), Website URL and Category fields.
2. Add the **Partner Directory** block to any page.
3. Hit the REST endpoint:
   `GET /wp-json/custom/v1/partners`

---

## Architecture

### Layout

```
partner-directory/
├── partner-directory.php          Plugin header, constants, bootstrap
├── uninstall.php                  Removes plugin options + role on delete
├── composer.json                  Dev dependencies (PHPUnit) — not shipped
├── phpunit.xml.dist               PHPUnit configuration
├── includes/
│   ├── class-plugin.php             Wires components together (lifecycle)
│   ├── class-cpt.php                Registers the CPT + taxonomy
│   ├── class-roles.php              Custom capabilities + Partner Manager role
│   ├── class-meta.php               Website-URL meta field registration
│   ├── class-admin.php              Custom admin page: table + add/edit modal
│   ├── class-renderer.php           Shared front-end HTML renderer
│   ├── class-block.php              Registers the Gutenberg block
│   └── class-rest.php               Custom REST endpoint
├── assets/
│   ├── admin.css                  Admin page + modal styles
│   └── admin.js                   Modal + WP media uploader behaviour
├── blocks/partners/
│   ├── block.json                 Block metadata (server-rendered)
│   ├── index.js                   Editor script (no build step)
│   ├── index.asset.php            Hand-written script dependency manifest
│   ├── render.php                 Server render callback
│   └── style.css                  Front-end + editor styles
├── bin/install-wp-tests.sh        Installs the WordPress test suite
└── tests/                         PHPUnit integration tests
```

### Separation of concerns

Each class has a single responsibility and exposes `register_hooks()`.
`Plugin` is the only class that knows about all of them — components never
reference each other directly, so any one can be modified or unit-tested in
isolation. Adding a feature (a shortcode, a widget, an admin setting) means
adding one class and one line in `Plugin::init()`.

The block and any future shortcode share `Renderer::render_grid()`, so the
front-end markup has a single source of truth.

### Key decisions & tradeoffs

| Decision | Why | Tradeoff |
|---|---|---|
| **Custom admin page, default CPT screens suppressed** | The four required fields (Name, Logo, Website, Category) fit a single focused form — a list table plus an add/edit modal — much better than the default post editor. `show_ui` and `show_in_menu` are off on both the CPT and the taxonomy so there is one way to manage partners. | Editors lose Gutenberg conveniences (autosave, revisions, block insertion) for the body. Acceptable because the data model has no rich-text body. |
| **Native `<dialog>` modal** | No jQuery UI / external dependency; the browser handles focus trap, `Esc`-to-close and the backdrop. The form posts to `admin-post.php` with standard nonces, so it works without JS too if the modal is ever surfaced inline. | `<dialog>.showModal()` puts the element in the browser top layer, which sits above WP's media frame. The picker closes the dialog and re-opens it on the frame's `close` event so the form state survives the round-trip. |
| **Logo = featured image** | Reuses the media library, attachment metadata and responsive markup instead of re-implementing image handling. The admin modal labels the picker "Logo" so editors never see the underlying terminology. | The thumbnail must exist as a real attachment; uploading inline still goes through the standard media frame. |
| **Per-partner logo alt text with fallback chain** | Accessibility: the admin can write contextual alt for the directory ("Acme Corp logo") while leaving the attachment's library alt untouched for other uses. Resolution order is *partner-set → attachment `_wp_attachment_image_alt` → partner title*, so images are never alt-less when context exists. | One extra meta key; the resolved value is computed on render rather than stored, so attachment alt edits take effect immediately. |
| **Category = taxonomy, not meta** | Gives consistent category names and REST/query filtering for free. The modal exposes a single-select dropdown plus an inline "add new" input (gated on `manage_partner_categories`). Default terms are seeded on activation. | A taxonomy is heavier than a text field — justified by the filtering requirement. |
| **Server-rendered block** | Partner data is dynamic; rendering on the server means edits appear instantly with no stale saved markup, and the block reuses the same PHP renderer as everything else. | Requires a render callback; no purely static fallback. |
| **No build step for the block** | The block is plain ES5 calling `wp.element.createElement`, with a hand-written `index.asset.php`. The plugin runs from a clean clone with zero `npm install`. | No JSX; slightly more verbose editor code. A JSX + `@wordpress/scripts` build would be the choice for a larger block. |
| **Public REST read access, gated by a filter** | Partner directories are public marketing data; the endpoint only returns published posts through a fixed query. The `partner_directory_rest_read_permission` filter lets a deployment require authentication without editing plugin code. | Default is open; sites needing gated data must add the filter. |
| **Version-counter cache invalidation** | The REST cache key embeds a counter bumped when partner posts, website URLs, logos, alt text or categories change, so edits show immediately without scanning the options table for transient keys. | Superseded transients linger until their TTL expires (harmless). |
| **Custom capabilities for the CPT** | Partner access is decoupled from regular posts — a `Partner Manager` role can manage partners and nothing else. | Slightly more setup than `capability_type => 'post'`; capabilities must be written on activation without overwriting site-specific role customizations. |
| **No-JavaScript visitor filter** | The category filter renders as plain links that reload the page with a query parameter, so it works without JS and is crawlable. | A full-page reload per filter change; one shared filter parameter per page. |

### REST API

`GET /wp-json/custom/v1/partners`

| Param | Type | Default | Notes |
|---|---|---|---|
| `category` | string | — | Filter by category slug |
| `page` | int | 1 | Page number |
| `per_page` | int | 20 | 1–100 |

Each item: `id`, `name`, `website`, `logo`, `logo_alt`, `description`,
`categories[]`. `logo_alt` is always a string (empty when there is no logo);
it resolves the same fallback chain the front-end renderer uses, so REST
consumers get an a11y-correct value without re-deriving one client-side.
Responses send `X-WP-Total` / `X-WP-TotalPages` headers, are cached in a
transient for 5 minutes, and are protected by a lightweight best-effort
60-requests/minute per-IP rate limit (HTTP 429 when exceeded). The rate limit
is intentionally not treated as a security boundary; a high-traffic or
multi-server deployment should move that counter to Redis, the edge layer or
another shared atomic store. Read access can be gated with the
`partner_directory_rest_read_permission` filter.

### Roles & capabilities

The `partner` post type uses its own capability set (`edit_partners`,
`publish_partners`, `assign_partner_categories`, …) instead of the generic
`post` capabilities. On activation the plugin:

- creates or updates a **Partner Manager** role that can manage partners and
  upload logos, but cannot touch regular posts;
- grants the partner capabilities to **Administrator**.

Editors and Authors get no partner access unless explicitly granted. Activation
adds this plugin's capabilities without removing any custom capabilities already
attached to the Partner Manager role. The role and plugin capabilities are
removed on uninstall.

### Testing

Integration tests run against the WordPress PHPUnit framework and cover the
CPT/taxonomy registration (including the suppressed default admin screens),
meta registration and sanitisation, the alt-text fallback chain, the admin
save/delete handlers (nonces, capabilities, wrong-post-type replay, term
creation gating), the REST endpoint (shape, filtering, validation, cache
invalidation), the renderer (escaping, empty state, the filter bar) and the
capability set.

```bash
cd partner-directory
composer install
bin/install-wp-tests.sh wordpress_test <db-user> <db-pass> 127.0.0.1
composer test
```

CI runs the same suite on PHP 8.0 and 8.2 on every push (see
`.github/workflows/ci.yml`).

---

## What I'd improve with more time

- **JSX block** — migrate to `@wordpress/scripts` if the block grows (richer
  editor UI, proper i18n extraction).
- **AJAX visitor filter** — the current category filter reloads the page; an
  optional progressive-enhancement layer could fetch the REST endpoint instead.
- **Distributed rate limiting** — the transient counter is per-server and not
  atomic; a real deployment behind multiple app servers would use a shared
  store.
- **Persistent object cache** — pairs well with the transient strategy in
  production (Redis/Memcached).
- **Wider test coverage** — the rate limiter and the editor JavaScript are not
  yet covered; the latter would need an end-to-end harness.

### Deploying to production

- Ship only the runtime code: `partner-directory/` minus the development-only
  files (`tests/`, `bin/`, `composer.json`, `phpunit.xml.dist`). A CI job could
  `zip` that subset as a release artifact.
- Run `flush_rewrite_rules()` once via activation — already handled.
- Enable a persistent object cache so transients survive across requests.
- Set `WP_DEBUG` off; keep `WP_DEBUG_LOG` on with log shipping.
- Promote through staging with the same WP/PHP versions as production; the
  pinned versions in the Docker config make this reproducible.

---

## AI Usage Notes

### Tools Used

Claude (Anthropic) was used as a pair-programming assistant for scaffolding and
review throughout this project.

### How You Used AI

AI was used to:

- Scaffold the class structure and boilerplate (plugin header, hook
  registration, label arrays).
- Draft the Docker/DDEV configuration.
- Draft the first version of the REST endpoint and the README.
- Act as a reviewer — re-reading generated code for missing escaping,
  capability checks and nonce handling.

### What You Changed or Reviewed

- **Logo field.** The first scaffold stored the logo as a custom image-URL
  meta field. I replaced it with the **featured image**, which reuses the
  media library, attachment metadata and responsive markup rather than
  re-implementing image handling.
- **Category field.** The initial draft modelled the category as a plain text
  meta field. I changed it to a **taxonomy** so filtering, admin columns and
  consistent naming come for free — this directly serves the category-filter
  requirement.
- **Cache invalidation.** The first REST draft cached responses but never
  invalidated them, so edits would not appear for 5 minutes. I added the
  save/delete-driven **version counter** baked into the cache key.
- **Admin UI scope.** AI's first cut at the admin UI extended the default
  CPT edit screen with extra meta boxes — Gutenberg block editor and all. I
  scoped it down to a **custom admin page** with a list table and a modal,
  hid the default CPT screens entirely (`show_ui` / `show_in_menu` off), and
  moved save/delete through `admin-post.php` handlers with per-action
  nonces. The save handler also rejects updates targeting a post of the
  wrong type, so a valid partner-save nonce cannot be replayed against a
  page or post — something AI's first version did not guard.
- **Modal vs media picker.** Generated code used `dialog.showModal()` and
  the WP media picker side-by-side. The native `<dialog>` lives in the
  browser top layer, so the picker was unreachable. I added a
  close-then-reopen handshake driven by the media frame's `close` event;
  form state survives because `dialog.close()` does not reset inputs.
- **Logo alt text.** AI hard-coded the partner title as the image alt in
  every render path. That works as a *fallback* but not as the primary
  source — admins should be able to write contextual alt text per partner.
  I added a dedicated meta field plus a resolver with the fallback chain
  (partner-set → attachment library alt → title) and wired it through the
  admin table, the front-end renderer and the REST response.
- **Visitor filter query parameter.** AI's first filter used `?partner_category=`
  as the query string. Because the taxonomy is public it registers that exact
  query variable, so the parameter would have collided with WordPress'
  taxonomy-archive routing on the host page. I renamed it to a plugin-specific
  `partner_filter`.
- **Role capabilities.** AI initially granted the meta capabilities
  (`edit_partner`) to the role. Those are resolved at runtime by
  `map_meta_cap` from the primitive capabilities — granting them is a no-op.
  I corrected the role to hold only the primitive capabilities.

### How You Verified Correctness

- Manual testing in the Docker environment: created and edited partners
  through the new admin modal with/without logos, websites, alt text and
  categories; confirmed the table view, the modal open/close handshake with
  the media picker, the block grid, the empty state and the column/category
  controls.
- Exercised the REST endpoint directly (`/wp-json/custom/v1/partners`,
  `?category=`, `?page=`/`?per_page=`, out-of-range values) and checked the
  pagination headers and the new `logo_alt` field.
- Verified cache behaviour by editing partner fields, website meta, logos,
  alt text and categories and confirming the endpoint reflected the change
  immediately.
- Wrote a PHPUnit integration suite (CPT, meta, admin handlers, REST,
  renderer, roles) that encodes these checks as repeatable tests, including
  the alt-text fallback chain and wrong-post-type nonce replay.
- `php -l` syntax checks and PHP_CodeSniffer against WordPress standards
  (wired into CI alongside the test suite).

### AI Limitations or Mistakes

The clearest miss was the **REST cache with no invalidation path** — the
generated code looked correct and would pass a quick test, but stale data
would have been served for up to five minutes after every edit. AI optimised
the happy path and silently ignored invalidation. I added the version-counter
mechanism and confirmed it with a manual edit-then-fetch test.

A second issue: AI initially registered the block editor script via
`file:./index.js` **without** an `index.asset.php`, so WordPress would not have
loaded the script's dependencies (`wp-blocks`, `wp-components`, …) and the
block would have failed silently in the editor. I added a hand-written
dependency manifest.

### Security & Maintainability Review

Specific items checked in the AI-generated code:

- **Output escaping.** Every dynamic value is escaped at the point of output
  (`esc_html`, `esc_attr`, `esc_url`). The renderer returns pre-escaped HTML
  and the two intentional unescaped `printf` arguments in `render.php` are
  annotated with the reason.
- **Input sanitisation.** The website URL is sanitised with `esc_url_raw` both
  in the registered meta `sanitize_callback` and in the admin save handler,
  so unsafe protocols never reach the database regardless of write path. The
  logo alt text uses `sanitize_text_field` (tags stripped) and the logo ID
  is rejected unless it actually points at an `attachment` post.
- **Nonce verification.** The admin save and delete handlers verify per-action
  nonces (the delete nonce is scoped to the partner ID) before trusting any
  `$_POST`/`$_GET` data.
- **Capability checks.** Saving meta requires `edit_post` for the specific
  post; the admin save handler additionally rejects updates targeting posts of
  the wrong type, so a valid nonce cannot be replayed against a page or post;
  inline category creation is gated on `manage_partner_categories`; the REST
  endpoint exposes read-only data only.
- **Direct-access guards.** Every PHP file aborts if `ABSPATH` is undefined.
- **Superglobal handling.** The one place the plugin reads `$_GET` (the visitor
  filter) wraps the value in `wp_unslash()` and `sanitize_title()`, and the
  read-only-navigation rationale for skipping nonce verification is documented
  inline.

---

## License

GPL-2.0-or-later.
