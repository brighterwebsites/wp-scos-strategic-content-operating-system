# Strategic Content Operating System (SCOS)

WordPress MU plugin stack that implements the [Website-First Blueprint](https://github.com/brighterwebsites/brighter-frameworks-docs) and [ALTC](https://brighterwebsites.com.au/altc-framework/) at the infrastructure level: content strategy, SEO, schema, evidence relationships, analytics, amplification and agent access built into how the site runs.

**Repository:** `wp-scos-strategic-content-operating-system`  
**Status:** Production  
**Components:** `site-essentials/` (modular, current) and `brighter-core/` (legacy, being migrated)

---

## Documentation

- **User documentation** (module guides, overview, stack): [brighterwebsites.com.au/software/scos/](https://brighterwebsites.com.au/software/scos/)
- **Framework concepts** (ALTC, Website-First Blueprint, terminology): [brighter-frameworks-docs](https://github.com/brighterwebsites/brighter-frameworks-docs)
- **Developer rules** for this repo: [`CLAUDE.md`](CLAUDE.md) covers ways of working, code standards, key naming, the admin design system and AI integration
- **Module specs:** `SPEC.md` beside the module it describes, where a module has contracts worth writing down
- **Backlog:** [GitHub Issues](https://github.com/brighterwebsites/wp-scos-strategic-content-operating-system/issues)

---

## What SCOS does

A Strategic Content Operating System is website infrastructure where content strategy, technical SEO, structured data, evidence and amplification are structural, not bolted on with separate tools and manual processes.

In practice:

- Per-page strategy is machine-readable (the [Content Architecture Record](#content-architecture-record-car))
- Technical SEO is handled in-plugin: meta, canonicals, robots, sitemaps, redirections, archive control
- Schema is generated from data already captured elsewhere
- Evidence post types (Reviews, Projects, FAQ) support E-E-A-T
- GA4 reads the Content Architecture Record for cluster, topic and maturity dimensions
- AI agents can discover the site, read its content as plain text and call SCOS abilities

---

## Plugin structure

```
wp-scos-strategic-content-operating-system/
├── site-essentials.php          # Site Essentials loader (version lives here)
├── brighter-core-loader.php     # Legacy brighter-core loader
├── site-essentials/             # Current architecture: build here
│   ├── Core/                    # Admin UI, settings, module loader, abilities base, WP-CLI
│   ├── Modules/                 # Feature modules (see table below)
│   ├── Views/                   # Shared admin views
│   └── assets/                  # Design tokens and shared admin CSS/JS
├── brighter-core/               # Legacy: being migrated to site-essentials
│   └── includes/                # CAR injection, schema output, token REST API, ntfy
├── design-set/                  # Admin design system reference and snippets
└── scripts/                     # Deploy script and test scripts
```

New features go in `site-essentials/` unless the migration cost says otherwise. See `CLAUDE.md` Section 4.

---

## Modules

Modules load only when enabled on a site. All paths are under `site-essentials/Modules/`.

| Module | Folder | What it does |
|---|---|---|
| Content Architecture | `ContentArchitecture/` | Content strategy fields, cluster and topic taxonomies (`scos_content_cluster`, `scos_topic`), workflow tracking, content analysis |
| SEO | `Seo/` | XML and HTML sitemaps, archive SEO, robots.txt and llms.txt, image SEO, redirections |
| SEO Meta | `SeoMeta/` | Per-page title, description, robots, TLDR and head output. Loaded by the SEO module, not a separate toggle |
| Schema | `SiteSchema/` | Site-wide JSON-LD templates (Local Business, Success Stories, Product, Service) |
| SEO Schema | `SeoSchema/` | Custom JSON-LD per post with live validation |
| Custom Posts | `CustomPosts/` | Reviews, Projects and FAQ post types, taxonomies, extended author fields |
| Business Info | `BusinessInfo/` | Central business identity, contact, media and social details. Feeds schema, shortcodes and OG tags |
| Analytics | `Analytics/` | GA4 configuration, event seeding, content strategy dimensions |
| Social Amplification | `SocialAmplification/` | Short link slugs and the amplification pipeline for social posts |
| Agentic | `Agentic/` | AI agent discovery and access: plain-text content, discovery signals, content search, enquiries |
| Commerce | `Commerce/` | WooCommerce hygiene: store CSS and JS stay off non-store pages, optional catalogue mode |
| Tables | `Tables/` | Responsive Gutenberg table styling, with per-table stacking on mobile |
| WordPress Tweaks | `Tweaks/` | Performance, security and clean-up toggles |
| Revision Viewer | `RevisionViewer/` | Browse rendered front-end revisions on content in Revise or Review status |
| Email Delivery | `EmailDelivery/` | Sends WordPress email through a mail API instead of PHP mail, with a log |
| Client Onboarding | `ClientOnboarding/` | Onboarding email for new client users, with a longer set-password link expiry |

Still in `brighter-core/includes/`: the `window.scosCAR` head injection (`scos-car-injection.php`), the token REST API (`api/`) and ntfy notifications (`ntfy/`).

---

## Content Architecture Record (CAR)

On singular pages, when the Content Architecture module is active, SCOS prints:

```javascript
window.scosCAR = {
  car: {
    "known-for-goal",         // scos_content_cluster term { title, description }
    topic,                    // scos_topic term name
    "topic-maturity",         // scos_ca_maturity
    intent, purpose,          // scos_ca_intent, scos_ca_purpose
    answers,                  // linked FAQ or scos_ca_intent_goal
    "commercial-end-target",  // scos_ca_service_pathway_id { url, title }
    metrics                   // scos_ca_* analysis fields, written on save
  },
  meta: { post_id, post_type, scos_version, car_generated }
};
```

The GA4 enhanced tracking script reads this for its custom dimensions.

## Key naming

New post meta and options use the `scos_*` and `se_*` prefixes: `scos_ca_*` (content architecture), `scos_seo_*` (SEO), `scos_sa_*` (social), `scos_biz_*` (business info), `se_*` (site-wide). Some legacy `bw_*` keys are still read as fallbacks. Do not create new `bw_*` keys. The full tables are in `CLAUDE.md` Section 3.

## Stack

- WordPress, deployed as MU plugins
- Breakdance (themeless builder) and LiteSpeed Cache
- GA4
- WP-CLI
- The WordPress Abilities API and the WordPress AI Client

## AI and agent access

Business logic lives in reusable classes, so the admin UI, REST, WP-CLI and AI agents all call the same code.

- **Abilities:** SCOS registers `scos/*` abilities with the WordPress Abilities API. Any connected agent can discover and call them.
- **Generation:** anything SCOS generates itself goes through the WordPress AI Client. SCOS holds no provider keys and names no provider or model; the site owner governs that in WordPress. See `CLAUDE.md` Section 6.
- **Agent REST API:** `scos/v1` (content search, list, plain-text content, site info, enquiries).
- **Token REST API:** `brighter-core/v1`, authenticated with the `X-Brighter-Token` header. `/scos` returns CAR-shaped data for a URL or post ID.

## Contributing and support

SCOS is agency infrastructure, developed in the open. For documentation corrections, see the [SCOS documentation hub](https://brighterwebsites.com.au/software/scos/).

## License

GPL-3.0. See `LICENSE`.

© Brighter Websites. Framework and implementation methodology are proprietary IP.  
Creator: Vanessa Wood · [brighterwebsites.com.au](https://brighterwebsites.com.au)
