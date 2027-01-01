---
title: "Disabling a module or removing SCOS"
slug: setup/removal
module: Site Essentials core, Brighter Core
source:
  - site-essentials.php
  - brighter-core-loader.php
  - site-essentials/Core/Admin_UI.php
  - site-essentials/Core/Ai_Knowledge_Guard.php
  - site-essentials/Modules/Agentic/Markdown_Cache_Rule.php
  - site-essentials/Modules/BusinessInfo/Privacy_Policy.php
  - site-essentials/Modules/RevisionViewer/RevisionViewer_Module.php
status: draft
checked_version: "1.10.0 (17a1a71)"
known_issues: [406, 407]
---

# Disabling a module or removing SCOS

A privacy page can stay in WordPress while the policy text disappears. If the page contains `[scos_privacy_policy]`, **Business Info** supplies the text when someone visits. Replace that output before switching off the module.

## Find what depends on SCOS

Take a database and file snapshot. Work on a private copy and record the [current switches](../start/modules.md). Check published pages, reusable blocks, builder templates and integrations.

| If you use… | Check before switching off |
|---|---|
| Business Info | Find the privacy shortcode and other business details inserted into templates. Replace the output and view the page while signed out. |
| Recommended Custom Posts & Fields | Record project, review and FAQ URLs. Arrange for the content types and templates you still need to remain available. |
| Content Architecture | Check editorial workflows, filtered lists and agent lookups. Switch off Revision Viewer first if it’s enabled. |
| SEO Module or Schema | Identify what will supply titles, redirects, sitemaps and structured data. Check Brighter Core output separately. |
| Agentic | Identify assistants, forms and external clients using the site’s endpoints. Give customers a working contact route. |
| Social Amplification or Analytics | Review scheduled jobs, connected accounts and tracking. Check which tasks need rescheduling or replacement. |

## Disable one module

In **Site Essentials → Settings → Modules**, switch off the module and let the page reload. The switch updates the list of modules to load. The module’s saved fields can remain in the database while the feature that reads them stops running.

Revisit the same pages and repeat the customer task. For the privacy page, check that the policy text is visible and the shortcode itself is absent. If the replacement is incomplete, switch the module back on and check the page again.

## Remove both must-use plugins

A developer with file access should rehearse this on a copy first. Turning off every module leaves the underlying plugins in place.

1. Pause requests and scheduled work while changing files. Move `site-essentials.php` and `brighter-core-loader.php` out of the must-use plugin directory first.
2. Move the matching `site-essentials/` and `brighter-core/` directories to the backup location. Keep the files together by revision.
3. Resume the test site, clear caches and repeat the checks above. Compare media settings, sitemap contents, password reset behaviour and email settings with the [original baseline](loaders.md).
4. Check the database separately for retained settings and content. Keep the backup while deciding what to retain or migrate.
5. Check `.htaccess` for the `SCOS Markdown` and `AI-KNOWLEDGE PROTECTION` blocks and review `wp-content/ai-knowledge/` before deleting anything. Moving the plugins leaves both in place, and the folder can hold your own files.

To restore the plugins, put the directories back before their loaders. Restore changed database values and original media from the snapshot where needed. Verify the affected URLs and customer tasks again before making any change on the live site.
