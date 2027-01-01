---
title: "What’s enabled on this site?"
slug: start/modules
module: Site Essentials core
source:
  - site-essentials.php
  - site-essentials/Core/Module_Loader.php
  - site-essentials/Core/Admin_UI.php
  - site-essentials/Views/module-toggle.php
  - site-essentials/Views/settings-page.php
  - site-essentials/assets/js/admin.js
  - brighter-core/brighter-core.php
status: draft
checked_version: "1.10.0 (17a1a71)"
known_issues: [406, 407]
---

# What’s enabled on this site?

Open **Site Essentials → Settings → Modules** in the WordPress dashboard. You can see which parts of SCOS the site uses without changing any settings.

If someone manages the site for you, ask them for a screenshot of the Modules tab. Access to these settings normally requires a WordPress administrator account.

## Read a module card

Suppose you want to know whether your fencing contractor’s site uses SCOS to organise service pages. Find **Content Architecture**. The switch shows the saved choice. The text below it tells you what happened when WordPress loaded the page.

| What the card says | What it means |
|---|---|
| Loaded | WordPress loaded the module for this request. You can now check the feature you’re interested in. |
| Enabled (loads on next page load) | The switch is on. Refresh the page and check the status again. |
| Toggle on to load | The switch is off. Leave it as it is while reviewing the site. |
| Failed to load | SCOS recorded a problem. Ask the administrator to check **Settings → Debug → Failed Modules** for the reason. |

Changing a switch sends the change straight away. There’s no separate save step.

## Check one page you recognise

If **Content Architecture** is loaded, open *Pool fencing* in the WordPress editor. Look at its saved purpose and topics. A purpose of *Service* tells you how the editor classified this particular page. The module makes that choice available across the site.

[See how purpose and topic work together](how-scos-works.md) or [choose modules for a task](choosing-modules.md).

## What else runs on the site?

The cards cover the parts of SCOS you can switch individually. Some settings, including email, have their own tabs. The underlying plugins can also affect image sizes, sitemaps, social sharing tags, structured data, the admin bar and where administrators land after login, even with all switches off. See [what to check on installation](../setup/loaders.md).
