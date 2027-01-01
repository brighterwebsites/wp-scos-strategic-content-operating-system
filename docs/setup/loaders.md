---
title: "Installation and initial configuration"
slug: setup/loaders
module: Site Essentials core, Brighter Core
source:
  - site-essentials.php
  - brighter-core-loader.php
  - brighter-core/brighter-core.php
  - brighter-core/includes/image-optimisation.php
  - brighter-core/includes/bw-admin-tweaks.php
  - brighter-core/includes/brighter-frontend.php
  - brighter-core/includes/scos-support-options.php
  - site-essentials/Core/Settings_Manager.php
  - site-essentials/Core/Update_Emails.php
  - site-essentials/Modules/ClientOnboarding/
  - site-essentials/Modules/BusinessInfo/Privacy_Policy.php
status: draft
checked_version: "1.10.0 (17a1a71)"
known_issues: [406, 407]
---

# Installation and initial configuration

Use a disposable WordPress site for your first installation. This walkthrough covers Site Essentials 1.10.0 and Brighter Core at [revision 17a1a71](https://github.com/brighterwebsites/wp-scos-strategic-content-operating-system/tree/17a1a71bda5f9485b462ef59b766ff5407005454). It follows the source code. The clean installation test is still pending.

**Before the first request**, take a snapshot of the database and files. Brighter Core can set saved image dimensions to zero when size preferences are missing. Its upload handler can resize a new image in place. Removing the plugin later won’t recover the previous dimensions or original file.

## Why SCOS uses must-use plugins

SCOS can supply parts of a site that visitors rely on every day. For example, a privacy page can use a shortcode from Business Info to display the policy. Deactivating the plugin that provides the shortcode would leave the page without its policy text.

WordPress automatically loads the two SCOS loaders before regular plugins. The **Plugins** screen lists them under **Must-Use** without a **Deactivate** link. This keeps SCOS in place when someone switches off regular plugins during troubleshooting.

Administrators can still [switch individual modules on or off](../start/modules.md), including Business Info. Whoever maintains the site needs file access to [remove the loaders](removal.md) and a plan for updates. WordPress omits [must-use plugins](https://developer.wordpress.org/advanced-administration/plugins/mu-plugins/) from its usual plugin update notifications.

## 1. Record the starting point

Use a site with a published page and a sample image. Keep the original image outside WordPress. Route outgoing mail to a test inbox and keep live integrations disconnected.

- Record WordPress media dimensions and crop settings, including any additional sizes used by the theme.
- Open the current sitemap and save its URL and contents. Record the sample page’s title and structured data.
- Record the current password reset expiry and automatic update email settings where available.

For a copy of a working website, also follow the [existing website checks](existing-websites.md).

## 2. Place the must-use plugins

These steps use the source files. If you’re working from a packaged release, check the extracted folder structure against the table below before copying anything.

You’ll need file access and a WordPress administrator account. WordPress loads must-use plugins automatically. Prepare both directories before placing either loader, and keep requests paused until all four items are in place.

Copy these items from the same revision into the WordPress must-use plugin directory, usually `wp-content/mu-plugins/`.

| Copy this directory first | Then place its loader alongside it |
|---|---|
| `site-essentials/` | `site-essentials.php` |
| `brighter-core/` | `brighter-core-loader.php` |

Keep each directory’s contents intact. The Brighter Core loader requires `brighter-core/brighter-core.php` at that relative path.

### How updates reach the site

Publishing a release on GitHub makes a new version available to download. WordPress won’t automatically install it through the usual plugin update screen. Unless your hosting or deployment process handles SCOS updates, you’ll need to deploy each version yourself.

Record the installed revision. Back up the files and database, test the new version on a copy and deploy both loaders and their matching directories together. Preserve unrelated files in `mu-plugins`. Repeat the checks below and keep the previous version and snapshot available for recovery.

## 3. Check the first two requests

Open **Site Essentials → Settings → Modules**. Record the switch positions, then refresh and check again. With no saved configuration the default module list is empty. Some code runs independently of those switches.

| Check | Why it matters |
|---|---|
| Compare saved media settings before uploading anything. Then upload a spare JPEG over 2,480 pixels on its longest side. | Missing preferences can change dimensions. The default resize limit is 2,480 pixels. Inspect the uploaded file and generated sizes. |
| Reopen the original sitemap and check the URLs it lists. | SCOS turns off WordPress’s built-in sitemap, even with every module off. Unless the SEO Module or another plugin supplies one, the site has no sitemap. |
| Check password reset expiry for a test account and inspect update email settings. | The reset filter defaults to seven days. Successful update notices can be suppressed independently of mail delivery settings. |
| View a public page while signed in. | SCOS hides the WordPress admin bar on the front end. People who can edit posts see a small set of SCOS links instead. |
| Sign out, then sign in as an administrator. | SCOS opens its Support page after login. To change the destination, set the `se_agency_login_redirect_admin` option to a URL on your site. |
| View the page source and find the `designer`, `web_author` and `generator` tags. | They name Brighter Websites, Vanessa Wood and SCOS until you set `se_agency_meta_designer`, `se_agency_meta_web_author` and `se_agency_meta_generator`. |

The **Agency** screen for the last two rows appears only to administrators with a Brighter Websites email address. On other sites, set those options with [WP-CLI](https://developer.wordpress.org/cli/commands/option/update/).

## 4. Try one module

If the baseline is understood, [choose one module](../start/choosing-modules.md) and test its effect on the sample page. Record any changes separately from those you saw on first load.

If you see unexpected changes, stop the trial and restore the snapshot. Repeat the original checks before reusing the environment. See [disabling and removal](removal.md) for the order of operations.
