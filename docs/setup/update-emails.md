---
title: "Choose which automatic update emails to receive"
slug: setup/update-emails
module: Site Essentials core, Agency
source:
  - site-essentials.php
  - site-essentials/Core/Settings_Manager.php
  - site-essentials/Core/Module_Loader.php
  - site-essentials/Core/Admin_UI.php
  - site-essentials/Core/Update_Emails.php
  - site-essentials/Views/agency-page.php
  - brighter-core/includes/scos-support-options.php
status: draft
checked_version: "1.10.0 (9984ca559a4e03ff40dbcba82c5b4427453e92d8)"
known_issues: [413]
---

# Choose which automatic update emails to receive

A quiet inbox can be expected after a successful WordPress update. Site Essentials defaults to **Only email when auto-updates fail**. This setting controls notifications. WordPress and your hosting configuration determine which updates run.

## Check the setting and recipients

Site Essentials loads the email filters with every optional module switched off. No separate mail provider is required for the filters. Receiving an email still depends on WordPress generating it and a working mail delivery method.

1. Open **Site Essentials → Agency → Agency Settings**. You need permission to manage options and an account that meets the current fixed staff email domain check. An administrator outside that domain may have no Agency menu.
2. Review the support email before saving. Site Essentials adds a valid saved agency email to the recipients WordPress supplies and removes duplicate addresses. The extra recipient applies with either checkbox setting.
3. Under **Auto-update emails**, leave **Only email when auto-updates fail** selected to suppress routine success notices. Clear it to let WordPress’s existing send decision stand. Select **Save changes**, then reopen the screen to verify the setting.

## Which messages can arrive?

| Automatic update result | With the default setting |
|---|---|
| WordPress core reports success | Site Essentials suppresses the success email. |
| Every plugin or theme in a non-empty result list reports success | Site Essentials suppresses that batch’s email. |
| A batch includes a failure, an unknown result or no results | WordPress’s existing decision stands. |
| WordPress already decided to skip a message | Clearing the checkbox won’t force a message. |

Compare a test inbox with the WordPress update history on a staging site. If an expected notice is missing, check the result of the update first, then the recipient list and mail logs. Restore the original setting after testing.

## Developer reference

**GET** `/wp-admin/admin.php?page=site-essentials-agency&tab=agency-settings` opens the form. **POST** to that screen saves the preference with the form nonce. The option is `se_agency_update_emails_failures_only`. The separate staff-only **POST** to `/wp-admin/admin-post.php` with action `site_essentials_save_support` and `se_support_save_tab=agency-setup` can also change the support address, `se_agency_email`. It leaves the notification preference alone. No dedicated SCOS MCP action was identified for this preference.

For updates to the SCOS must-use files themselves, see [installation](loaders.md).
