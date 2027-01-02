# CLAUDE.md — SCOS / Site Essentials (wp-scos-strategic-content-operating-system)

This file is the standing instruction set for all development work on this codebase.
Read it fully before touching any file. All rules apply to every task unless explicitly overridden in the task prompt.

It is the **single source** for these rules. There are no mirrored copies (the old `.cursor/rules/*.mdc`
files, `Naming-conventions.md` and `DEVELOPMENT_GUIDE.md` were folded in here) — change a rule here and nowhere else.

---

## 1. Ways of Working

### Clarify Before Building

Before starting any new functionality or major expansion:

- Do not assume — ask questions
- Get baseline requirements clear before writing code
- Confirm the use case is understood and the expected outcome is agreed

**Ask before building:**
- "What's the primary use case for this feature?"
- "Should this work for all content types or just specific ones?"
- "Are there any constraints I should know about?"
- "What's the expected user workflow?"

---

### Debug Threshold — Stop After 3–4 Attempts

If something is broken after 3–4 attempts using similar approaches, **stop and debug properly**. Do not keep varying the same fix.

**Debugging steps in order:**
1. Add `error_log()` to verify what data actually exists
2. Check PHP error logs (`/home/[domain]/logs/` on CyberPanel/LiteSpeed)
3. Enable `WP_DEBUG` and `WP_DEBUG_LOG` if not already on
4. Use Query Monitor to profile queries and hook order
5. Check browser console for JS errors
6. Confirm data is actually being saved — don't assume
7. Consider whether the approach itself needs changing, not just the implementation

---

### Common Issues — Check These First

| Symptom | Check first |
|---|---|
| Module is ticked but its features are missing | `get_dependencies()` and whether the required modules are enabled; the PHP error log for a fatal in `init()` |
| Settings form submits, nothing is saved | Nonce action or field name mismatch; the capability check; a sanitize callback rejecting the value; the key missing from an explicit save list (the Tweaks save handler in `Core/Admin_UI.php` has one); a JS error blocking the submit |
| Output appears twice (two sitemaps, two schema blocks, two notices) | `brighter-core` and `site-essentials` both registering it. Guard on the feature, and switch the legacy one off one feature at a time |
| Page is slower after a change | Query Monitor before and after; an N+1 meta load; whether the cache is being hit; disable modules one at a time to isolate it |
| Data is missing after a key migration | The old → new key mapping and the legacy fallback read; a typo in the key |
| Old data shows after an update | The flush hook is registered; the cache group name matches the one used in `Cache_Helper::remember()`; an object cache purge removes transients, so durable state belongs in an option or a table |

---

### MCP-First Architecture

All new features must be built with MCP/Claude CLI compatibility in mind. Claude CLI + WP-CLI connected MCPs are active.

**Principles:**
- Separate business logic from interface layer
- Make classes reusable across REST API, WP-CLI, and MCP tool calls
- No duplication — one source of truth for logic
- When designing a feature, ask: "Could an AI agent call this directly?"

```php
// ✅ Core logic in its own class — reusable everywhere
class Content_Analyzer {
    public function analyze( $post_id ) {
        return $analysis;
    }
}

// REST API uses it
class Analysis_API {
    public function endpoint_analyze() {
        $analyzer = new Content_Analyzer();
        return $analyzer->analyze( $_POST['post_id'] );
    }
}

// WP-CLI / MCP tool uses the same logic — no duplication
class Analysis_MCP_Tool {
    public function tool_analyze_content( $params ) {
        $analyzer = new Content_Analyzer();
        return $analyzer->analyze( $params['post_id'] );
    }
}
```

---

### Versioning

**Minor increment (e.g. 1.0 → 1.1):** when >10 lines changed, or any structural/logic change.

**Major increment (e.g. 1.x → 2.0):** only after a full Plan → Build → Test cycle completes. All success criteria confirmed passing before bumping. Bump the primary files the plan changed — dependents that only picked up a typo or a 1–2 line fix stay on a minor bump or none.

**If no version header exists:** add `// v1.0 | YYYY-MM-DD` on first edit.

**Format:** `v1.0`, `v1.1`, `v1.12` (top of file comment block). Update the date on every increment.

**Plugin version:** the `Version:` header in `site-essentials.php` and `SITE_ESSENTIALS_VERSION` are one number. Bump both in the same commit, in the PR that ships a release-worthy change (minor for features, patch for fixes). Neither says which code a site runs: the deployed commit does (`deploy-wp --status scos` on the host). Gate a check on a feature (a function, ability or option exists), never on the plugin version alone.

---

### Testing — Before a PR Is Ready

There is no local PHP environment. A change is tested on a live site: deploy the branch to **one**
low-traffic site, never to every site. Before deploying a feature branch, check it contains current
`main` — a branch behind `main` rolls merged fixes back on that site.

Check every change against this list, and say in the PR what was and was not tested:

- **Functionality** — the feature works; settings save and are still there after a reload; no PHP errors in the log; no JS console errors
- **Toggle** — the module enables and disables cleanly; nothing loads and nothing errors when it is off
- **Integration** — works with the other enabled modules; dependency checking holds
- **Performance** — inside the benchmarks in Section 2, measured with Query Monitor before and after
- **Admin UX** — the settings page renders, forms submit, help text is clear, usable on a narrow admin screen
- **Clean-up** — test users, test content and switched-on settings are removed afterwards

Rollout after merge: one low-traffic site first, check its error log and home page, then the rest.

**Moving a feature out of `brighter-core`** (Section 4) adds: list the option and meta keys it uses
before starting; run old and new side by side and confirm there is no duplicate output; confirm
settings and data are intact afterwards; remove the old code only once the new code has run clean.

---

### Commit & PR

- Commit and open a PR once a logical chunk of work with a real, testable outcome is complete
- Don't commit mid-change or half-finished work just to checkpoint it
- Don't let multiple unrelated outcomes pile up in one PR — one outcome, one PR
- The PR description states what changed and how to test it
- Close issues from the PR (`Closes #123`), so they close when it merges, not before

---

### Docs & Backlog

Docs exist to serve current work. A doc that describes finished or abandoned work is noise — retire it.

**Where things live:**

| Kind | Home | Notes |
|---|---|---|
| Standing dev instructions | `CLAUDE.md` | Canonical, including key / prefix naming (Section 3) |
| Backlog — open tasks, bugs, requirements | GitHub Issues on this repo | The **only** backlog |
| Roadmap / module strategy | `docs-private/SCOS_module-development-plan.md` | Direction and sequencing, not a task list |
| Build plans | `docs-private/plans/` | Temporary. One plan per feature |
| Module spec | `site-essentials/Modules/[Module]/SPEC.md` | Only when the module has non-obvious contracts |
| User-facing documentation | `docs/` | Public master copy. See Public documentation below |
| Retired docs | `docs-private/history/` (plans → `docs-private/history/plans/`) | Read-only. Never cite as current |

Do not create new markdown files in the repo root. `README.md` and `CLAUDE.md` are the only root docs.

`docs/` is tracked and public. `docs-private/` is gitignored (local only): never move a file from it into
`docs/`. Anything that must survive a lost machine belongs in `CLAUDE.md`, a tracked `SPEC.md` or an issue.

**Public documentation (`docs/`):**
- `docs/README.md` is the index and defines the page header. Every page has the full header.
- When a PR changes a file, find the pages whose `source` covers it (search `docs/` for the path and its
  parent folders). Update them in the same PR, or say in the PR why no change is needed.
- If a page's meaning changed, set `status: draft`. Only Vanessa marks a page `reviewed`.
- After checking a page against the code, update `checked_version`.
- When a page describes a bug, log the issue and add its number to `known_issues`. The PR that fixes the
  issue updates the page and removes the number.
- No client names, server details, keys or private notes.

**Before creating a doc:**
- Could this be a section in an existing doc? Add it there.
- Is it a task, bug or requirement? Open a GitHub issue, not a new file.
- Is it a user how-to? It belongs in `docs/`.
- Only a public documentation page, a build plan or a module spec justifies a new file.

**Retiring a plan or requirements doc** — when the work it describes ships (PR merged):
1. Verify against the code — never trust the doc's own checkboxes or todo statuses.
2. Open a GitHub issue for anything still outstanding. Search open issues first to avoid duplicates.
3. Move the doc to `docs-private/history/`.

A doc is never "partially retired". Either it's live, or its remaining items become issues and the doc goes to history.
If a change makes a live doc wrong, fix the doc in the same PR.

**Issue conventions:**
- One issue per fixable outcome. Group related work under a parent issue with sub-issues.
- Body: the problem, evidence (`file:line`), and what "done" looks like.
- **The repo is public.** No client names, domains, credentials or server details in issues, PRs or commits.
- Labels — one type plus one area:

| Type | Area |
|---|---|
| `bug` `enhancement` `chore` `docs` `ops` | `mod:seo` `mod:content-architecture` `mod:social-amplification` `mod:analytics` `mod:schema` `mod:custom-posts` `mod:tweaks` `mod:agency` `mod:agentic` `migration` |

`migration` = moving code out of `brighter-core`. `ops` = a one-off task run on live sites, not a code change.

---

## 2. Code Standards

**PHP Namespace:** `SiteEssentials\`
**One class per file. File name must match class name.**

### Naming Conventions

| Type | Convention | Example |
|------|-----------|---------|
| Classes | `PascalCase` | `Content_Analyzer` |
| Methods | `snake_case()` | `get_post_meta()` |
| Properties | `$snake_case` | `$post_id` |
| Constants | `SCREAMING_SNAKE_CASE` | `SE_VERSION` |
| Files | Match class name | `Content_Analyzer.php` |

---

### Hook Registration — Always Named Callbacks

```php
// ✅ Named class method — can be removed later
add_action( 'save_post', [ $this, 'on_save_post' ], 10, 3 );
add_action( 'init', [ self::class, 'register_post_type' ] );

// ❌ Anonymous function — cannot be removed, never use
add_action( 'init', function() { ... } );
```

Hook priority defaults to 10 unless there is a specific reason. If using a non-default priority, add a comment explaining why.

---

### Admin JS — Enqueue and Localise

Named callback, only on the page that needs it, in the footer. Pass PHP data and the nonce with
`wp_localize_script()` — never print them inline.

```php
add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_admin_scripts' ] );

public function enqueue_admin_scripts( $hook ) {
    if ( strpos( $hook, 'site-essentials' ) === false ) {
        return; // Only on SCOS pages.
    }

    wp_enqueue_script(
        'se-module-admin',
        plugin_dir_url( __FILE__ ) . 'assets/js/admin.js',
        [],      // Dependencies. Do not add jQuery unless the script uses it.
        '1.0.0',
        true     // In the footer.
    );

    wp_localize_script( 'se-module-admin', 'seModuleAdmin', [
        'ajaxUrl' => admin_url( 'admin-ajax.php' ),
        'nonce'   => wp_create_nonce( 'se_module_action' ),
        'strings' => [
            'confirm' => __( 'Are you sure?', 'site-essentials' ),
        ],
    ] );
}
```

---

### Database Queries — WP Methods, Not Direct SQL

```php
// ✅
$posts = get_posts( [
    'post_type'      => 'post',
    'posts_per_page' => 10,
    'no_found_rows'  => true,
] );

// ❌ Avoid direct SQL unless absolutely necessary
$posts = $wpdb->get_results( "SELECT * FROM {$wpdb->posts} ..." );
```

When direct SQL is unavoidable, it goes through `$wpdb->prepare()` — see Security below.

---

### Security — All PHP

These apply to every form handler, AJAX/REST callback and admin action, not only admin pages.

Always in this order — skipping or reordering a step is a security defect:

1. **Verify nonce** — `wp_verify_nonce()` on every form submission. Nonces are generated server-side per request, never hardcoded
2. **Check capability** — `current_user_can()` before any admin action
3. **Sanitize input** — `sanitize_text_field()`, `sanitize_email()`, `esc_url_raw()`, `absint()` before storing or processing
4. **Process / save**
5. **Escape output** — at the point of output, not storage: `esc_html()`, `esc_attr()`, `esc_url()`, `wp_kses_post()` when HTML is allowed

Never put a raw variable in SQL:

```php
// ✅
$result = $wpdb->get_results(
    $wpdb->prepare(
        "SELECT * FROM {$wpdb->posts} WHERE ID = %d AND post_status = %s",
        $post_id,
        'publish'
    )
);

// ❌
$result = $wpdb->get_results( "SELECT * FROM {$wpdb->posts} WHERE ID = $post_id" );
```

---

### Post Meta — Always Batch-Load

Never load meta individually inside a loop.

```php
// ✅ 1 query for all meta
$post_ids = wp_list_pluck( $posts, 'ID' );
update_meta_cache( 'post', $post_ids );
foreach ( $posts as $post ) {
    $value = get_post_meta( $post->ID, 'scos_seo_title', true ); // from cache
}

// ❌ N+1 — hits DB on every iteration
foreach ( $posts as $post ) {
    $value = get_post_meta( $post->ID, 'scos_seo_title', true );
}
```

---

### Performance Benchmarks

| Metric | Limit |
|--------|-------|
| Admin page load | < 500ms |
| Frontend overhead | < 50ms |
| Additional queries per page | < 5 |
| Memory increase | < 10MB |

Use `Cache_Helper::remember()` for any expensive or repeated operation:

```php
$data = Cache_Helper::remember( 'unique_cache_key', function() {
    return expensive_database_query();
}, 3600, 'module_name' );

// Invalidate on data change
add_action( 'save_post', [ $this, 'flush_module_cache' ] );

public function flush_module_cache( $post_id ) {
    Cache_Helper::flush( 'module_name' );
}
```

---

### Module Interface

Every module must implement `Module_Interface`:

```php
// Static — module metadata
public static function get_id();
public static function get_name();
public static function get_description();
public static function get_tier();           // basic | pro | agency
public static function get_dependencies();   // array of module IDs
public static function get_version();

// Instance — lifecycle
public function init();
public function render_settings();
```

**Module directory structure:**
```
modules/
└── {module-name}/
    ├── {Module_Name}_Module.php
    ├── class-{feature}.php
    ├── views/
    │   └── settings.php
    └── assets/
        ├── css/
        └── js/
```

---

## 3. Meta Key & Option Naming

This section is the canonical naming reference for database keys, options, tables and abilities.

Clean prefixes are infrastructure, not cosmetics: `wp post meta list --keys=scos_sa_%` scopes exactly
to Social Amplification, which is what makes bulk operations, DB cleanup and WP-CLI/MCP queries safe.

### Post Meta Prefixes

| Prefix | Scope | Example |
|--------|-------|---------|
| `scos_seo_` | SEO module | `scos_seo_focus_keyword` |
| `scos_ca_` | Content Architecture module | `scos_ca_topic` |
| `scos_sa_` | Social Amplification module | `scos_sa_generated_caption` |
| `scos_cpt_` | CPT customisation | `scos_cpt_icon` |
| `se_` | Site-wide / shared across modules | `se_site_launched_at` |

### Options Prefixes

| Prefix | Scope | Example |
|--------|-------|---------|
| `site_essentials_` | Plugin-level config, version, flags | `site_essentials_version` |
| `se_` | Site-wide user-configurable settings | `se_ga4_id` |
| `se_agency_` | Agency white label — branding, meta defaults, credit, login redirects | `se_agency_name` |
| `se_support_` | Support hub URLs, landing HTML, head snippets | `se_support_manual_full` |
| `scos_` | SCOS module-level settings | `scos_sa_default_tone` |
| `scos_biz_` | Business Info module options | `scos_biz_business_name` |

### Tables, Transients, ACF

- Tables: `wp_se_[tablename]` (e.g. `wp_se_proof_library`) — the `wp_` part comes from `$wpdb->prefix` at runtime, never hardcode it
- Transients: `se_[name]`
- ACF field keys: `field_scos_[module]_[fieldname]`

### Rules

- ALL new meta and option keys MUST follow the prefix tables above
- Format: always lowercase, words separated by underscores
- `scos_[module]_` owns module-specific meta — even if another module reads it
- `se_` is for settings genuinely global or shared by two or more modules. If a setting will clearly be shared (e.g. a third-party service ID), use `se_` from the start
- NEVER create new keys with `bw_` prefix — deprecated
- This applies to **PHP meta and option keys only**. Front-end CSS class and custom-property namespaces are a separate convention: a shared agency component keeps the `bw-` prefix (e.g. the Tables module's `bw-stack`, `--bw-t-accent`)
- If you encounter `bw_` keys in existing code, flag with `// TODO: migrate to scos_ or se_` — do NOT auto-rename. Migration is a deliberate DB operation
- Legacy inconsistencies exist throughout the codebase — flag them, never silently "fix" them
- `_seopress_*` is a read-only legacy migration fallback — never write to it in new code
- **AI provider keys and model strings are not SCOS options** — never store them under any prefix. Credentials belong to the AI Provider plugins (`connectors_ai_*`); the model is resolved by the WP AI Client. See Section 6

### WordPress Abilities API Naming

| Type | Pattern | Example |
|---|---|---|
| Ability slug | `scos/[verb]-[noun]` | `scos/suggest-intent-goal` |
| Category slug | `scos-[module-name]` | `scos-content-architecture` |

- Ability slugs use a forward slash after `scos` — the namespace separator
- Category slugs use dashes only — a forward slash in a category slug makes registration fail
- An ability that can run code, change files, plugins or users, or overwrite site-wide data goes in
  `Ability_Policy::DEFAULT_PATTERNS` (`Core/Ability_Policy.php`), so only `SCOS_DEV_USERS` can run it
- **Ability names are permanent API contracts** — never rename after first deployment on any site (breaks REST, WP-CLI and MCP consumers)
- Register abilities on `wp_abilities_api_init`, categories on `wp_abilities_api_categories_init`
- Guard on the **core** Abilities API only — never on an AI plugin class, or the ability will not
  register on sites without that plugin and MCP agents will not find it:
  ```php
  if ( ! Ability_Support::is_abilities_api_available() ) return;
  ```
- Always explicitly set `'category'` in `wp_register_ability()` args — do not rely on base class defaults

---

## 4. Refactor-First — brighter-core → site-essentials

**Before writing a single line of new code in `brighter-core`, run this assessment.**

### Step 1 — Classify the task

- **Bug fix in existing brighter-core logic?** → Fix in place. No migration needed.
- **New feature, new setting, new UI, or new integration?** → Go to Step 2.
- **Modification or extension of existing brighter-core functionality?** → Go to Step 2.

### Step 2 — Migration cost assessment

| Scenario | Estimate |
|---|---|
| A. Add to brighter-core | Time to add it where it lives now |
| B. Add to site-essentials | Time to add it correctly in site-essentials |

**If B ≤ A + 20%: build in site-essentials. Do not add to brighter-core.**

If B > A + 20%: build in brighter-core and add:
```php
// TODO: migrate to site-essentials — [brief reason cost was high]
```

### Step 3 — site-essentials module placement

| Capability | Module |
|---|---|
| SEO meta, canonical, robots, OG, sitemaps | `SEO` |
| Content metadata, ALTC, cluster assignment | `ContentArchitecture` |
| Reviews, Projects, Services CPTs and fields | `CustomPosts` |
| Social posting, talking points, short links | `SocialAmplification` |
| GA4 tracking, custom events, dimensions | `Analytics` |
| JSON-LD schema output | `Schema` |
| Business name, address, contact fields | `BusinessInfo` |
| Performance tweaks, security, WP cleanup | `WordPressTweaks` |
| Front-end table styling and layouts | `Tables` |
| Agency identity, support hub, redirects | `Agency` (site-essentials core) |

**File and folder conventions:**
- Module folder: `site-essentials/Modules/[ModuleName]/`
- Main class: `[ModuleName].php`
- Admin page: `[ModuleName]AdminPage.php` or `views/[module-name].php`
- Shared assets: `site-essentials/assets/`
- Module assets: `Modules/[ModuleName]/assets/`

### Step 4 — Admin UI (if applicable)

If the task includes any admin UI, follow Section 5 of this file in full.

### Step 5 — Multi-site safety check

SCOS deploys across multiple client sites from a shared MU plugin. Before implementing:

- [ ] Will this change affect all sites it's deployed on?
- [ ] Is it safe to deploy broadly, or does it need a per-site config gate?
- [ ] If it touches DB schema, CPT registration, or hook priorities — is it backward compatible?
- [ ] Does it require a `site_essentials_version` bump?

If any of these introduce risk: add a module enable/disable toggle or site-level config option before deploying.

---

## 5. Admin UI — SCOS Design System

Canonical references (read before generating any admin UI):
- `design-set/README.md` — page templates, menu structure, do's/don'ts (wins over this file if conflict)
- `site-essentials/assets/css/tokens.css` — all design tokens
- `site-essentials/assets/css/scos-ui.css` — all component styles
- `design-set/snippets.html` — copy-paste markup for every component

The design-set docs still call their folder `cursor-handoff/` — read that as `design-set/`, and the
live CSS is in `site-essentials/assets/css/`.

### Mandatory: Page Wrapper

Every admin page body MUST open with:
```html
<div class="wrap scos">
```
Both classes required. No exceptions.

### Mandatory: Asset Enqueue

```php
add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_admin_assets' ] );

public function enqueue_admin_assets( $hook ) {
    if ( strpos( $hook, 'site-essentials' ) === false ) return;
    $base = plugin_dir_url( __FILE__ ) . 'assets/';
    wp_enqueue_style( 'scos-tokens', $base . 'tokens.css', [],             '1.0.0' );
    wp_enqueue_style( 'scos-ui',     $base . 'scos-ui.css', ['scos-tokens'], '1.0.0' );
}
```

`scos-tokens` must be a dependency of `scos-ui`. Never enqueue `scos-ui` alone.

### Five Canonical Page Templates — Pick One, Don't Invent

| Template | Used by |
|---|---|
| A. Tabbed settings page | Agency, Import/Export, API Keys |
| B. Modules grid | Site Essentials › Modules (default page) |
| C. Single-section settings | Small/single-purpose settings pages |
| D. Support landing (hero) | Support page only |
| E. Meta box | Post editor sidebars |

### Tokens — Never Raw Values

| ❌ Don't | ✅ Do |
|---|---|
| `color: #4f46e5` | `color: var(--scos-accent)` |
| `padding: 16px` | `padding: var(--scos-s-4)` |
| `font-size: 14px` | `font-size: var(--scos-fs-lg)` |
| `border-radius: 8px` | `border-radius: var(--scos-r-lg)` |
| `background: #eef2ff` | `background: var(--scos-accent-soft)` |

If a token doesn't exist for what you need, add it to `tokens.css` first.

### Classes — Match Snippets, Don't Invent

Always match a pattern from `snippets.html`. If no snippet exists for what you need, add the snippet first, then use it.

| Pattern | Classes |
|---|---|
| Page chrome | `.scos__header` `.scos__title` `.scos__subtitle` `.scos__header-actions` |
| Tabs | `.scos__tabs` `.scos__tab` `.scos__tab--active` `.scos__tab-count` |
| Card | `.scos-card` `.scos-card__header` `.scos-card__header--plain` `.scos-card__body` `.scos-card__footer` `.scos-card__title` `.scos-card__desc` |
| Section label | `.scos__section-label` |
| Module grid | `.scos-modules` `.scos-module` `.scos-module--on` `.scos-module__head` `.scos-module__title` `.scos-module__desc` `.scos-module__meta` `.scos-module__divider` `.scos-module__foot` `.scos-module__status` `.scos-module__status--on/off/error` |
| Buttons | `.scos-btn` `.scos-btn--primary` `.scos-btn--danger` `.scos-btn--ghost` `.scos-btn--lg` |
| Form | `.scos-form` `.scos-input` `.scos-input--mono` `.scos-select` `.scos-textarea` `.scos-checkbox-row` |
| Toggle | `.scos-toggle` `.scos-toggle__track` |
| Badge | `.scos-badge` `.scos-badge--basic` `.scos-badge--pro` `.scos-badge--enterprise` `.scos-badge--soft` |
| Notice | `.scos-notice` `.scos-notice--success/warning/danger/info` `.scos-notice__title` `.scos-notice__close` |
| Meta box | `.scos-metabox` `.scos-metabox__row` `.scos-metabox__row--inline` `.scos-metabox__label` `.scos-metabox__hint` |
| Support | `.scos-support__hero` `.scos-support__grid` `.scos-support__tile` `.scos-support__row` `.scos-support__list` `.scos-support__status` `.scos-support__status-dot` |
| Empty state | `.scos-empty` `.scos-empty__icon` `.scos-empty__title` `.scos-empty__desc` |

### Page Header Pattern

```html
<header class="scos__header">
  <div>
    <h1 class="scos__title"><?php esc_html_e( 'Page title', 'scos' ); ?></h1>
    <p class="scos__subtitle">Site Essentials › Subsection</p>
  </div>
  <div class="scos__header-actions">
    <button type="submit" class="scos-btn scos-btn--primary">Save changes</button>
  </div>
</header>
```

One primary button per card footer. One primary button per page header. Never two `.scos-btn--primary` in the same card.

### Form Rows — Option Key Must Be Visible

```html
<table class="scos-form">
  <tbody>
    <tr>
      <th>
        <label for="se_agency_name">Agency name</label>
        <div class="scos-form__slug">se_agency_name</div>
      </th>
      <td>
        <input id="se_agency_name" name="se_agency_name" type="text" class="scos-input"
               value="<?php echo esc_attr( get_option('se_agency_name') ); ?>">
        <p class="description">Shown in client dashboards and the Support hub.</p>
      </td>
    </tr>
  </tbody>
</table>
```

`<label for>`, input `id`, and input `name` MUST all equal the option key.

### Security — Non-Negotiable on Every Admin Page

The general rules and order of operations are in Section 2 (Security — All PHP). On an admin page that means:

```php
// Capability check at the top of every render function
if ( ! current_user_can( 'manage_options' ) ) {
    wp_die( esc_html__( 'Insufficient permissions.', 'scos' ) );
}

// Nonce in every form
wp_nonce_field( 'scos_save_settings', 'scos_nonce' );

// Verify before processing
if ( ! isset( $_POST['scos_nonce'] ) || ! wp_verify_nonce( $_POST['scos_nonce'], 'scos_save_settings' ) ) {
    wp_die( 'Nonce check failed.' );
}

// Sanitize before saving, escape before output
update_option( 'se_agency_name', sanitize_text_field( $_POST['se_agency_name'] ) );
echo esc_html( get_option( 'se_agency_name' ) );
```

### Hard Don'ts

- ❌ Never use WP core `.button-primary` — use `.scos-btn.scos-btn--primary`
- ❌ Never nest `.scos-card` inside `.scos-card`
- ❌ Never use Bootstrap, Tailwind, or any third-party CSS framework in admin pages
- ❌ Never add inline `style=""` for color, spacing, or typography — use a class
- ❌ Never add emoji as functional icons in production
- ❌ Never override the `.scos-support__grid` column count on screens < 1200px
- ❌ Never enqueue `scos-ui.css` without `scos-tokens.css` as a dependency

### New Admin Page Checklist

Before considering any admin page complete:

- [ ] Wrapped in `<div class="wrap scos">`
- [ ] Uses one of the five canonical templates
- [ ] Page header follows the pattern above
- [ ] All inputs: `id` = `name` = option key; key shown via `.scos-form__slug`
- [ ] Option keys use correct prefix (Section 3)
- [ ] No raw colors, spacing, or font sizes — all via tokens
- [ ] `current_user_can()` check at top of render function
- [ ] `wp_nonce_field()` in form, `wp_verify_nonce()` before processing
- [ ] `sanitize_*()` before saving, `esc_*()` before output
- [ ] CSS enqueued only on SCOS pages, `scos-tokens` as dependency of `scos-ui`
- [ ] One primary button per card footer max
- [ ] Markup matched to a pattern in `snippets.html`

---

## 6. AI Integration — Provider & Model Agnostic

Canonical reference for all AI work. Ability slugs, category slugs, registration hooks and guards
are in Section 3 (WordPress Abilities API Naming).

### The one rule

**No provider name, model string, API endpoint, or AI API key may appear in SCOS code or in a
SCOS-owned option.**

SCOS supplies *instructions* and *tools*. The provider and model are resolved at runtime by the
WordPress AI Client and governed by the site's connector approvals.

### Why — this is not stylistic

Breakdance's agent connector calls SCOS abilities from inside its own AI chat. Cursor, Claude Code,
WP-CLI and REST call the same abilities. Every caller arrives with its own model already chosen.

An ability that pins a model does three bad things: it runs a second, hidden inference the caller
did not ask for and cannot see; it bills to a key the site owner cannot govern from one place; and
it goes stale the moment that model is retired. A model string in SCOS is a defect, not a setting.

### Ownership — who owns what

| Concern | Owned by | Never in SCOS |
|---|---|---|
| Credentials | AI Provider plugins — `connectors_ai_anthropic_api_key`, `connectors_ai_openai_api_key` | any `*_api_key` option for an AI provider |
| Provider + model selection | WP AI Client — `get_preferred_models_for_text_generation()` | model strings, `DEFAULT_MODEL` constants, model settings fields |
| Per-plugin provider access | `wpai_connector_approvals` (connector → provider → bool) | a private key that bypasses approval |
| Transport | `wp_ai_client_prompt()` | `wp_remote_post()` to a provider endpoint |
| Instructions | `system-instruction.php` beside the ability class | prompt text embedded in engine or client classes |

Required stack on a site that runs SCOS generation: the `ai` plugin, at least one AI Provider
plugin, a provider key, and an approval row for `site-essentials`.

### Decide which kind of ability you are building

**1. Tool ability — no AI inside. Prefer this.**
A deterministic action: fetch, compute, write meta, schedule, publish. Callable by any agent.
The calling agent brings the intelligence; the ability brings the capability.

**2. Generation ability — AI inside, because there is no calling agent.**
In-admin "Suggest" buttons, cron, publish hooks. Must route through `wp_ai_client_prompt()`.

**3. Hybrid — accepts pre-generated content, generates only as fallback.**
Use when the same operation runs both agent-initiated and unattended.

```php
// Agent supplied the content → use it.
// Nothing supplied (cron / publish hook) → generate via the WP AI Client.
$captions = ! empty( $input['captions'] )
    ? $input['captions']
    : $this->generate_captions( $context ); // wp_ai_client_prompt()
```

**Test:** if a calling agent could reasonably write the content itself, accept it as an input
*before* you generate it server-side.

### Canonical generation pattern

Reference implementation: `site-essentials/Modules/SeoMeta/Abilities/Suggest_Tldr/Suggest_Tldr.php`.

Every ability extends `SiteEssentials\Core\Abilities\Abstract_Scos_Ability`, which extends the
**core** `WP_Ability`. Never extend `WordPress\AI\Abstracts\Abstract_Ability` — that class lives in
the `ai` plugin, so extending it means the ability does not register at all on a site without the
plugin, and MCP agents cannot discover it.

Generation goes through `Ability_Support::text_prompt()`, which returns a `WP_Error` when the AI
client is absent instead of fatalling:

```php
use SiteEssentials\Core\Abilities\Ability_Support;

$prompt_builder = Ability_Support::text_prompt(
	$prompt,
	$this->get_system_instruction(),
	0.4
);

$prompt_builder = $this->ensure_text_generation_supported(
	$prompt_builder,
	esc_html__( 'Suggestion failed. Please ensure you have a connected provider that supports text generation.', 'site-essentials' )
);
if ( is_wp_error( $prompt_builder ) ) {
	return $prompt_builder;
}

$result = $prompt_builder->generate_text();
if ( is_wp_error( $result ) ) {
	return $result;
}
```

`Ability_Support` applies the AI Client's own preferred-model list when the client is present, and
applies **no** model preference when it is not. Never hand-write a model list to fill the gap.

Use `Ability_Support::get_post_content_for_prompt()` for post content — it prefers the rendered
`scos_ca_content_md` and falls back to post content. Never call `WordPress\AI\*` helper functions
directly; `Ability_Support` wraps the ones we need behind `function_exists()`.

### Prohibited

```php
// ❌ Hardcoded endpoint, model and key — bypasses the approval layer entirely
const API_URL       = 'https://api.anthropic.com/v1/messages';
const DEFAULT_MODEL = 'claude-haiku-4-5-20251001';
$api_key = get_option( 'bw_anthropic_api_key', '' );
wp_remote_post( self::API_URL, [ ... ] );

// ❌ A SCOS-owned model setting is still a hardcode — it has only moved to the DB
$model = get_option( 'scos_ai_model', 'gpt-5.6-luna' );

// ❌ Naming a provider inside a system instruction
'…that is handled by the Anthropic API within the amplification engine.'
```

This codebase used to carry a hand-rolled provider client in Social Amplification
(`Anthropic_Client.php`, since removed). Do not reintroduce one, for any provider.

### Credentials & approval

- Never read, write, or add a settings field for an AI provider key. The provider plugins own them.
- Access is granted per connector in `wpai_connector_approvals`, e.g. `{"site-essentials":{"openai":true}}`.
- On a connector's first AI call the request is queued in `wpai_connector_approval_pending` and
  WordPress raises an admin notice that persists until approved or dismissed. Do **not** build a
  parallel approval prompt, preflight gate, or status panel — the platform already handles it.
- An unapproved or unconfigured provider returns `WP_Error`. Surface it; never fatal.
- A provider approved for one connector is not approved for another. Approvals are per plugin,
  which is the point: it is the single place a site owner governs what SCOS may spend.

### System instructions

- Must live in `system-instruction.php` **in the same directory as the ability class** —
  `Abstract_Scos_Ability` locates it by reflection.
- Must `return` a string. Never echo.
- All prompt rules, tone and formatting belong there, or in `wp-content/ai-knowledge/*.md` —
  never inline in an engine or client class.
- Write them provider-neutral: describe the task and the output contract, never the model or vendor.

### Writing instructions — the *what*, separate from the *how*

How a kind of content is written (meta keys, limits, rules per content type, vocabulary to avoid,
voice rule) lives in one instructions class and is exposed as a `scos/get-*-instructions` tool
ability, so every writer follows the same rules — the Suggest button, an MCP agent, a site plugin.

| Instructions class | Covers | Ability | WP-CLI |
|---|---|---|---|
| `Modules/SeoMeta/Seo_Meta_Instructions.php` | breadcrumb label, meta title, meta description, TLDR | `scos/get-seo-meta-instructions` | `wp scos seo-meta-instructions` |
| `Modules/SeoMeta/Image_Meta_Instructions.php` | image alt text, media title | `scos/get-image-meta-instructions` | `wp scos image-meta-instructions` |

- A generation ability's `system-instruction.php` pulls its rules from the instructions class and
  adds only its own *how* — how many options, the output format. Never restate the rules there.
- What all writing shares — the business (from `scos_biz_*`), vocabulary to avoid,
  page purpose, intent goal, content type — comes from `Core\Writing_Context`. Add shared context
  there, not in one instructions class.
- Site-specific rules and post-specific facts come in through the class's filter
  (`scos_seo_meta_instructions`, `scos_image_meta_instructions`), from the site's own plugin.
  Never put them in SCOS.
- SEO meta does not send a brand voice file (image meta never did). Meta matches the voice of the page it
  describes (person, tone, plain words) through one rule in `general_rules()`, so there is no second
  copy of the voice to keep in sync and no note when a site has no file.
- `Writing_Context::voice()` still reads `wp-content/ai-knowledge/205-brand-voice.md` for future
  long-form writing, where there is no existing page to match. A missing file is normal there:
  write without it and say so in the result's `notes`.

### Unattended contexts (cron, publish hooks, WP-CLI)

- No user is present. Never depend on `current_user_can()` inside the generation path.
- A missing plugin, provider or approval must log and skip cleanly. Never throw out of a hook.
- Connector approval is site-level (a stored option), so it does carry into cron — but the *first*
  call on a fresh site may sit pending. Treat pending/unapproved as a normal skip, not an error state.

### Checklist — before any AI-touching change

- [ ] No provider name, model string, endpoint or API key anywhere in the diff
- [ ] Generation routes through `Ability_Support::text_prompt()` — no direct `WordPress\AI\*` calls, no hand-written model list
- [ ] Ability type chosen deliberately — tool / generation / hybrid
- [ ] Agent-supplyable content accepted as input before being generated server-side
- [ ] Instructions in `system-instruction.php`, provider-neutral, returns a string
- [ ] `WP_Error` from the AI client returned, not swallowed or thrown
- [ ] Unattended path degrades to a logged skip
- [ ] No new settings field for a key or a model
