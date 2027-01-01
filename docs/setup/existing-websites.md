---
title: "Using SCOS on an existing website"
slug: setup/existing-websites
module: SEO Module, Content Architecture, Brighter Core
source:
  - site-essentials/Modules/Seo/Seo_Module.php
  - site-essentials/Modules/SeoMeta/
  - site-essentials/Modules/ContentArchitecture/Meta_Box.php
  - brighter-core/includes/brighter-og-meta.php
  - brighter-core/includes/image-optimisation.php
  - brighter-core/includes/scos-schema-output.php
status: draft
checked_version: "1.10.0 (17a1a71)"
known_issues: [406, 407]
---

# Using SCOS on an existing website

Suppose the site already uses Yoast, Rank Math or SEOPress. You want to organise the contractor’s pages by service and topic. You can evaluate **Content Architecture** independently while keeping the current SEO plugin responsible for titles and descriptions. SCOS still adds its own social tags and structured data, so check for duplicates.

Work on a private copy. If you’re adding SCOS for the first time, record the [installation baseline](loaders.md) before loading either plugin. If SCOS is already present, [check the current switches](../start/modules.md) first.

## Compare one page before changing anything else

1. Choose a service page with a deliberately written title and description. Save the public URL and the values in the current SEO plugin.
2. View the page source. Record the title, description, canonical URL, robots instructions, social tags and structured data. Save the current sitemap URL and check that the page appears where expected.
3. On the copy, enable **Content Architecture** if needed. Assign *Service* as the purpose and *Pool fencing* as the topic. Save the page and reopen it to check the values.
4. Clear the test site’s page cache and repeat the comparison. Check the sitemap separately. If anything changed, compare the first installation snapshot with the result after enabling the module to isolate when it happened.

If an external assistant edits your metadata, give it the field names used by the current plugin. Test a single edit and confirm which value appears on the public page.

## If you want SCOS to manage SEO

Start with the values you want to keep. SCOS can detect other SEO plugins and still has some handling for SEOPress. Check each field separately.

### Ask an agent to prepare the migration

If you use [Agent Connector for WP](https://wpagentconnector.com/docs/settings/), check which tools your assistant can use on the test site. The available tools depend on the installed versions, enabled features and account permissions.

| Current plugin | What to look for |
|---|---|
| [Yoast SEO](https://developer.yoast.com/features/yoast-seo-abilities/overview/) | The ability to read a post’s SEO data. |
| [Rank Math](https://rankmath.com/kb/mcp-tools/) | Check whether the connection exposes `rank-math/get-post-seo-meta` and `rank-math/get-settings`. Rank Math documents these as MCP tools. |
| [SEOPress](https://www.seopress.org/support/guides/seopress-abilities/) | In version 10, check for `seopress/get-post-title-description` and `seopress/get-global-titles-settings`. The second requires access to site settings. |

Try this request before giving the agent a migration script or asking it to change data.

> Work read-only. Compare one service page with a custom SEO title and one that uses the site default. Show the saved values, the template each page uses and the title visitors see in their browser. Mark anything you can’t verify. Map each value to its SCOS destination and flag existing values that would be overwritten. Leave all records unchanged.

If the agent can’t read a setting, provide an export of the relevant fields or check it in WordPress. An agent can map a value returned by a plugin without knowing its internal database key.

Where available, the SCOS tool `scos/get-seo-meta-instructions` supplies destination keys and, with a post ID, current field values. This tool needs the **SEO Module** on. Use it on the test copy only, because both plugins may then print SEO tags. For example, a custom SEO title maps to `scos_seo_title` and a custom meta description to `scos_seo_description`. For a title generated from a template, map the template separately. Copying today’s result into every page would freeze those titles when the template changes.

### Review and test the transfer

| Check | Example |
|---|---|
| Where does the value come from? | A custom service title may be saved on the page. A default title may be generated from a site-wide template. |
| Which component should produce it? | Choose one source for the title and description. Check schema and sitemaps separately. |
| What counts as a successful transfer? | The intended title appears once, the canonical URL is correct and the page retains its intended indexing instructions. |

Export the existing settings and metadata and keep a full backup. For a one-off migration, a developer or agent can prepare a separate script using the reviewed field map. Ask for a dry run showing the old and proposed values, skipped records and conflicts. Review the report before allowing any writes.

Trial the transfer on the copy with a homepage, a service page with custom values, a page using defaults and an archive. Compare the rendered results with the original site after switching providers. Include redirects and sitemap entries in the comparison.

If values are missing or duplicated, restore the previous configuration on the copy and check the mapping before moving more records. Keep the original data until you’ve verified the replacement.

[Choose your modules](../start/choosing-modules.md) · [Plan for removal](removal.md)
