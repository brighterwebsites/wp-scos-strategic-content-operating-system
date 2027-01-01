---
title: "Check where people land after login"
slug: setup/login-and-admin-bar
module: Brighter Core, Site Essentials core
source:
  - site-essentials.php
  - site-essentials/Core/Settings_Manager.php
  - site-essentials/Core/Module_Loader.php
  - brighter-core-loader.php
  - brighter-core/brighter-core.php
  - site-essentials/Core/Admin_UI.php
  - site-essentials/Views/agency-page.php
  - brighter-core/includes/bw-admin-tweaks.php
  - brighter-core/includes/scos-support-options.php
status: draft
checked_version: "1.10.0 (9984ca559a4e03ff40dbcba82c5b4427453e92d8)"
known_issues: [413]
---

# Check where people land after login

Sign in with a test account for each role you support. An editor and an administrator can land on different screens after the same WordPress login.

## Check the destination

With Brighter Core loaded and no custom redirects saved, the first matching role in this list determines where a successful WordPress login takes the user.

| Role | Default destination | Field in Agency → Access |
|---|---|---|
| Administrator | Support | Admin redirect |
| Shop manager | Support | Shop Manager redirect |
| Editor | WordPress dashboard | Editor redirect |
| Other roles | The incoming WordPress destination | No override here |

The optional modules start off. The Support destination needs the Site Essentials Support screen and a user with access to it. Check both [loaders](loaders.md) if a user reaches an unavailable page.

## Change the landing page

With permission to manage options, open **Site Essentials → Agency → Access**. The current Agency menu also checks the account’s email against a fixed staff domain. Changing the configured staff domain alone may leave this menu hidden.

Record the old value, enter a full URL on this site and select **Save changes**. Sign out and back in with the relevant test account. Clear the field to return to the role default. Check the destination after login as well as the value saved in the form.

## Check the public site while signed in

Brighter Core hides the usual WordPress admin bar on the public site. Users with `edit_posts` can see Support and Dashboard links in its place when the theme runs `wp_footer`. On a page with a post ID, look for **Edit Page** and **Edit SEO**. Edit Page uses the builder link when Breakdance data is present and otherwise opens the WordPress editor.

The links and login redirects run even with all optional modules off. Edit SEO can still point to the editor when the SEO Module is off. The link alone doesn’t tell you whether its editing fields are available.

## Developer reference

- **GET** `/wp-admin/admin.php?page=site-essentials-agency&tab=access` opens the form. **POST** to the same screen saves the three fields with the form’s WordPress nonce.
- The separate staff-only **POST** to `/wp-admin/admin-post.php` with action `site_essentials_save_support` and tab `se_support_save_tab=agency-setup` also writes the administrator and editor destinations as part of a wider settings save. Use the Access form for a redirect change.
- The redirect itself runs through the WordPress `login_redirect` filter after successful authentication. No dedicated SCOS MCP action was identified for these settings.

[Check which modules are enabled](../start/modules.md) · [Review update emails](update-emails.md)
