---
title: "Check the preview when someone shares a page"
slug: setup/social-previews
module: SEO, Brighter Core
source:
  - site-essentials.php
  - site-essentials/Core/Settings_Manager.php
  - site-essentials/Core/Module_Loader.php
  - brighter-core-loader.php
  - brighter-core/brighter-core.php
  - site-essentials/Modules/Seo/Seo_Module.php
  - site-essentials/Modules/SeoMeta/SeoMeta_Module.php
  - site-essentials/Modules/SeoMeta/Head_Output.php
  - site-essentials/Modules/SeoMeta/Archive_Settings.php
  - brighter-core/includes/brighter-og-meta.php
  - brighter-core/includes/image-optimisation.php
status: draft
checked_version: "1.10.0 (9984ca559a4e03ff40dbcba82c5b4427453e92d8)"
known_issues: [385, 407]
---

# Check the preview when someone shares a page

When someone shares *Pool fencing*, the page can suggest a title, description and image for the link. You can check all three without publishing a social post.

## Read the page a visitor gets

Open the public page while signed out. View the page source and search for `og:title`, `og:description` and `og:image`. A developer can make the same check with an ordinary **GET** request to the page URL and inspect the HTML head. Use a single WordPress Page for this check. Archives have separate settings.

For a service page, compare the title with the SEO title and the image with the featured image. Open the image URL to check the crop. If you find several sets of tags, record them in order before changing plugins.

## Where the text comes from

The **SEO Module** is off by default on a fresh installation. With both [must-use plugins](loaders.md) present, Brighter Core can still supply Open Graph tags. Social Amplification can stay off throughout this check.

| Field | SEO Module off, Brighter Core loaded | SEO Module loaded |
|---|---|---|
| Title | Saved SCOS SEO title, then the WordPress title | Same order |
| Description | Saved SCOS description, then a manual excerpt, then up to 30 words from the stored content with tags stripped | Saved SCOS description, then a manual excerpt. Without either, the SEO handler omits the tag. |

Brighter Core steps aside for this text when the SEO Module takes over. An existing SEO title can therefore still appear after you switch the module off.

## Where the image comes from

Brighter Core checks the featured image separately, even with SEO enabled. If there’s no featured image, it can use a configured image for the post type when the archive settings class is available. With neither source, this handler skips the image. A featured image is the most direct choice for a service page.

The image handler requests the `og-image` size and falls back to the full image if the lookup fails. Check the actual image dimensions, especially after [changing image settings](image-resizing.md). The `twitter:card` tag alone tells you which card format was requested.

On a test copy, change one input, clear the page cache and read the HTML again. Restore the original value after the comparison. If another plugin also writes tags, use the [existing website checks](existing-websites.md).
