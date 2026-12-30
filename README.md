# SCOS: Strategic Content Operating System for WordPress

SCOS is a WordPress extension for local service businesses. It connects content strategy, technical SEO, structured data, reviews, projects, analytics and content distribution. Its customer-facing tools let AI assistants find services, read published information and help customers make enquiries.

Brighter Websites develops and deploys SCOS as a modular set of WordPress must-use (MU) plugins. The modules and public tools available on each site depend on its configuration.

Brighter Websites uses [Evidence SEO](https://brighterwebsites.com.au/evidence-seo-framework/) to decide what to record about a site's content and how to use it. SCOS supplies the WordPress features that support that work.

## How the pieces work together

Take a business that offers several related services. A website designer can classify each service page by topic, purpose and search intent, connect it to relevant projects, reviews and FAQs, and reuse the business details in a linked JSON-LD graph.

A customer's assistant can then look for services on a particular topic, read the relevant page and check what the business needs for an enquiry. Depending on the site and the assistant, it can prepare a form for the customer to review or submit an enquiry with their permission.

The same content supports several jobs.

| Job | What SCOS provides |
|---|---|
| Plan and maintain content | Topics, clusters, intent, purpose, service pathways, content analysis and an inventory of published content |
| Manage search visibility | SEO titles and descriptions, canonicals, robots controls, redirects and sitemaps |
| Show evidence | Reusable projects, reviews and FAQs, with relationships to the content they support |
| Describe the business | Central business information, site-wide schema templates and page-specific structured data |
| Reach and measure audiences | Social distribution workflows, GA4 event context and measurement tools |
| Support customer enquiries | Public content tools, agent discovery, form preparation and configurable enquiry submission |
| Operate managed sites | Agency settings, client onboarding, performance controls, email delivery and WordPress utilities |

## Customer-facing agent tools

A site can offer several interfaces. Each depends on the enabled features.

| Interface | What it offers |
|---|---|
| Discovery | Links and machine-readable descriptions that point to content, search and available tools. Options include `llms.txt`, an Agentic Resource Discovery (ARD) catalogue and an MCP server card |
| Public REST API | Under `/wp-json/scos/v1/`: read site information, search, list content or retrieve an item by slug and type. Enquiry routes depend on site settings |
| Remote Model Context Protocol (MCP) | A compatible client can connect to `/wp-json/scos/v1/mcp` to list and call the available tools |
| WebMCP | A supporting browser can expose tools registered by the current page, including eligible forms |

### Try a read-only lookup

On a site with the Agentic module and topic data, follow these requests in order. Replace the values in braces with results from the previous step.

1. `GET /wp-json/scos/v1/site-info` lists available topics under `content_topics` when present.
2. `GET /wp-json/scos/v1/list?purpose=service&topic={topic-slug}` lists services in the selected topic.
3. `GET /wp-json/scos/v1/content/{slug}?type={type}` retrieves the selected item.

If the site has no topics, omit the topic filter. Listing by classification can find a service even when a keyword search misses it.

See the [Brighter Websites agent guide](https://brighterwebsites.com.au/mcp/) for a working example. Tool selection and execution vary by client, mode and permissions. Preparing an enquiry link leaves submission to the customer.

## Install

SCOS is free to use under GPL-3.0.

1. Download `scos-mu-plugins-<version>.zip` from the [Releases page](https://github.com/brighterwebsites/wp-scos-strategic-content-operating-system/releases). Use this zip, not the green Code button: it holds only the files a site needs.
2. Unzip it into `wp-content/mu-plugins/`. Create the folder if the site has none.
3. Check the result. These four items must sit directly in `mu-plugins/`, not inside another folder, or WordPress will not load them:

```
wp-content/mu-plugins/
├── brighter-core/
├── brighter-core-loader.php
├── site-essentials/
└── site-essentials.php
```

4. Open **Site Essentials › Modules** in the WordPress admin and switch on the modules you want.

Both loaders are needed. Brighter Core still supplies functions that Site Essentials uses.

**Updates are manual.** WordPress does not update must-use plugins and shows no update notice for them. To update, download the new zip and replace the four items above. Settings and content are stored in the database and are kept.

The managed stack uses Breakdance and LiteSpeed. Some features depend on a particular builder, server, plugin or external account, so check a feature's requirements before relying on it on another stack.

## Repository map

This repository contains two MU plugin loaders. Site Essentials is the home for new development. Brighter Core still supplies functions used by existing sites during migration.

| Path | Responsibility |
|---|---|
| `site-essentials.php` | Loads shared services and registers modules. The plugin version lives here |
| `site-essentials/Core/` | Settings, administration, agency controls, the abilities base classes and WP-CLI commands |
| `site-essentials/Modules/` | Feature modules (see below) |
| `site-essentials/assets/` | Design tokens and shared admin CSS and JS |
| `brighter-core-loader.php` and `brighter-core/` | Existing schema graph output, shortcodes, monitoring and the legacy token API |
| `design-set/` | Admin design system reference and snippets |
| `scripts/tests/` | Test scripts and the fixtures they share |

## Modules

Modules load only when enabled on a site. All paths are under `site-essentials/Modules/`.

| Module | Folder | What it does |
|---|---|---|
| Content Architecture | `ContentArchitecture/` | Content strategy fields, cluster and topic taxonomies, workflow tracking, content analysis |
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

## Developer notes

- Start with [CLAUDE.md](CLAUDE.md) for development conventions, key naming, testing, the admin design system and migration guidance.
- New features go in `site-essentials/` unless the migration cost says otherwise (`CLAUDE.md` Section 4).
- Check the module loader and individual feature settings when tracing behaviour. Shared services can initialise separately.
- Business logic lives in reusable classes, so the admin UI, REST, WP-CLI and AI agents call the same code. For internal automation, inspect the registered `scos/*` WordPress abilities, the WP-CLI commands and the authenticated routes. Each operation has its own inputs and permissions.
- Anything SCOS generates itself goes through the WordPress AI Client. SCOS holds no provider keys and names no provider or model (`CLAUDE.md` Section 6).
- The legacy `brighter-core/v1` token API is separate from the public customer tools.
- A module with contracts worth writing down keeps a `SPEC.md` beside its code. The backlog is [GitHub Issues](https://github.com/brighterwebsites/wp-scos-strategic-content-operating-system/issues).

## About

[Evidence SEO framework](https://brighterwebsites.com.au/evidence-seo-framework/) · [Brighter Websites](https://brighterwebsites.com.au/)

Created by Vanessa Wood, Brighter Websites. GPL-3.0: see [LICENSE](LICENSE).

© Brighter Websites. Framework and implementation methodology are proprietary IP.
