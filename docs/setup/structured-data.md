---
title: "Check the structured data on a service page"
slug: setup/structured-data
module: Schema, Content Architecture, Brighter Core
source:
  - site-essentials.php
  - site-essentials/Core/Settings_Manager.php
  - site-essentials/Core/Module_Loader.php
  - brighter-core-loader.php
  - brighter-core/brighter-core.php
  - site-essentials/Modules/SiteSchema/SiteSchema_Module.php
  - site-essentials/Modules/SeoSchema/Meta_Box.php
  - site-essentials/Modules/ContentArchitecture/Meta_Fields.php
  - brighter-core/includes/scos-schema-output.php
  - brighter-core/includes/brighter-business-info.php
status: draft
checked_version: "1.10.0 (9984ca559a4e03ff40dbcba82c5b4427453e92d8)"
known_issues: [407]
---

# Check the structured data on a service page

Use a published WordPress Page such as *Pool fencing*. You can check which business provides the service and whether the page describes the right service area.

## Find the graph

Open the public URL while signed out and view the page source. A developer can also **GET** the public page URL and inspect the HTML. Search for `bw-schema-graph`. This identifies Brighter Core’s JSON-LD script. Other plugins can add separate scripts.

Within `@graph`, find the entry whose `@type` is `Service`. Compare its name and URL with the page. Follow the `provider` identifier to the corresponding business entry, if present. Check `areaServed` against the places the contractor actually works.

## What creates each entry?

**Schema** and **Content Architecture** start switched off. Schema supplies editing controls, including the page schema box. Content Architecture supplies the [purpose field](../start/how-scos-works.md). Brighter Core reads saved values independently of those switches and the SEO Module.

- **Website and page.** Brighter Core builds these entries on an eligible public page even before you enter a business name.
- **Business.** It checks the current Local Business template, then the legacy template if the current value is empty. With both empty, it can build an entry when the business settings reader is available and a business name is saved. Check the contact details before relying on this entry.
- **Service.** A saved service template needs a matching page ID or another inclusion rule, such as enabled automatic matching by purpose. On a WordPress Page with the purpose *Service*, Brighter Core can also build a basic entry when there’s no custom page schema and the current template rules don’t cover it. That basic entry uses Australia as the service area.

## Check a change

On a test copy, compare the graph with Schema on and off. A saved template or page value can still affect the result. Count the service entries and check their identifiers before adding custom JSON-LD.

If the script is missing, check that Brighter Core loads and the theme calls `wp_head`. A developer can suppress this graph with `SCOS_DISABLE_SCHEMA` set to boolean `true` or restrict it through `SCOS_SCHEMA_ALLOWED_SITES`. Check the test site’s hostname against any configured list. A REST response won’t show this HTML script.

[Review social previews](social-previews.md) · [Plan for removal](removal.md)
