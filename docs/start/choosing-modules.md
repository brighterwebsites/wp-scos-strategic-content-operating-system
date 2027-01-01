---
title: "Choosing your modules"
slug: start/choosing-modules
module: Site Essentials core
source:
  - site-essentials.php
  - site-essentials/Core/Module_Loader.php
  - site-essentials/Modules/Agentic/Agentic_Module.php
  - site-essentials/Modules/ContentArchitecture/ContentArchitecture_Module.php
  - site-essentials/Modules/Commerce/
  - site-essentials/Modules/Tweaks/
status: draft
checked_version: "1.10.0 (17a1a71)"
known_issues: [407]
---

# Choosing your modules

Start with one job you want the site to do. For a fencing contractor, that might be separating service pages from buying guides, publishing contact details or helping a customer’s assistant find a service.

## Follow one service page

1. **Organise the page.** With **Content Architecture**, give *Pool fencing* the purpose *Service* and the topic *Pool fencing*. A buying guide can share that topic and have a different purpose.
2. **Offer a lookup.** If you want assistants to query the site, use **Agentic**. Its public content API can use the classifications you’ve saved to narrow a list of pages. You can also use Agentic independently of the **SEO Module**.
3. **Choose who manages the page title and description.** If the site already uses another SEO plugin, keep its settings in place while you [compare the output on a copy](../setup/existing-websites.md).

Each step serves a separate purpose. If you only need to classify pages, start with the first one.

## Match a task to a switch

Use these examples to find the relevant switch in **Site Essentials → Settings → Modules**.

| I want to… | Look at | First thing to check |
|---|---|---|
| Classify pages and connect related content | Content Architecture | Open a service page and check its purpose and topics. |
| Let assistants look up published information | Agentic | Try a [read-only lookup](../agents/search.md) with a known service. |
| Manage search titles, descriptions and sitemaps | SEO Module | Identify what currently generates each item. |
| Reuse business details | Business Info | Check where the phone number or privacy policy appears. |
| Add structured data to a page | Schema | Inspect the structured data already present on that page. Brighter Core can also generate it. |
| Give projects, reviews or FAQs their own records | Recommended Custom Posts & Fields | Check for existing record types and public URLs. |
| Prepare social posts | Social Amplification | Check connected accounts and scheduled activity before testing. |
| Configure Google Analytics 4 | Analytics | Check whether another integration already sends the same events. |
| Adjust WordPress behaviour | WordPress Tweaks | Review each setting against the theme, plugins and hosting configuration. |
| Adjust WooCommerce assets or catalogue controls | Commerce | Check the shop, product listings and cart on a test copy. |

## Try one change

On a test copy, record the [current module status](modules.md). Change one switch, wait for the page to reload and check the feature in the last column. A loaded module may still need settings, content or a connected account.

If the result is unexpected, return the switch to its previous position and repeat the check. For changes to stored settings or files, follow the [recovery checks](../setup/removal.md).
