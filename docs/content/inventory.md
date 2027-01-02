---
title: "Export and check the content inventory"
slug: content/inventory
module: Content Architecture, Brighter Core
source:
  - site-essentials.php
  - site-essentials/Core/Settings_Manager.php
  - site-essentials/Core/Module_Loader.php
  - site-essentials/Modules/ContentArchitecture/ContentArchitecture_Module.php
  - brighter-core-loader.php
  - brighter-core/brighter-core.php
  - site-essentials/Modules/ContentArchitecture/Content_Inventory_Gatherer.php
  - site-essentials/Modules/ContentArchitecture/CLI/Content_Inventory_Command.php
  - site-essentials/Modules/ContentArchitecture/Content_Analysis.php
  - site-essentials/Modules/ContentArchitecture/Meta_Fields.php
  - site-essentials/Modules/ContentArchitecture/Taxonomies.php
  - brighter-core/includes/api/class-brighter-api.php
  - brighter-core/includes/api/class-brighter-api-endpoints.php
  - brighter-core/includes/api/class-brighter-api-auth.php
status: draft
checked_version: "1.11.0 (562e85fe39b71cf34ab57e5a173bf076116e4b1b)"
known_issues: [391]
---

# Export and check the content inventory

Use the inventory to find published guides with no service pathway or to check which pages still need analysis. The export includes editorial fields and content. Keep the file in a private location outside the public website.

## Choose an export method

**Content Architecture** starts off. Enable it for the WP-CLI command. The authenticated Brighter Core route is registered separately. Both methods use the same inventory collector.

### WP-CLI

Run these from the WordPress installation. Replace the example path with a private, writable location and choose a new filename for each snapshot.

```sh
wp scos content-inventory --format=table
wp scos content-inventory --format=json --file=/private/path/content-inventory.json
```

The table previews up to 20 records. The JSON file holds the full result. Writing to a file keeps progress messages separate from the JSON. CSV is unavailable in this version.

### Authenticated REST

With Brighter Core loaded, Site Essentials code available and a configured API token, send the token in the `X-Brighter-Token` header.

```http
GET /wp-json/brighter-core/v1/content-inventory?page=1&per_page=50
```

The default page size is 50 and the maximum is 500. Increment `page` while `meta.pagination.has_more` is true. The server gathers the inventory before slicing each response. A smaller page reduces the response size but the server still collects all matching records.

For a complete review, omit both the CLI `--since` option and the REST `since` parameter. [Issue #391](https://github.com/brighterwebsites/wp-scos-strategic-content-operating-system/issues/391) tracks changed records that can be missed when filtering by date.

## Read the result

1. Check `meta.wp_post_types_included` and `meta.wp_post_types_excluded`. The collector selects published posts, pages and eligible public content types. Treat the export as private even for published items, since the collection query can include password-protected posts. Drafts and media attachments fall outside this list.
2. In `posts`, find a guide by `id`. Check `scos_ca_purpose`, `topic` and `scos_ca_service_pathway_id`. Match the destination ID to another record’s `id`. An empty pathway may be intentional.
3. Compare `analysis_status` with the saved counts and `content`. A completion marker can exist even when the text needs checking. If stored Markdown is empty, the collector can return legacy or WordPress content. [Check analysis](analysis.md) before treating the export as a copy of the rendered page.

With Content Architecture switched off, its CLI command and automatic analysis stop. Brighter Core can still request the collector through Site Essentials’ autoloader. Previously saved values may remain, while topic names depend on registration of the taxonomy. The public Agentic `list_content` tool is a separate visitor-facing list. There is no equivalent public POST or MCP export in this version.
