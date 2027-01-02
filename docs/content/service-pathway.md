---
title: "Set a service pathway for a guide"
slug: content/service-pathway
module: Content Architecture, Brighter Core
source:
  - site-essentials.php
  - site-essentials/Core/Settings_Manager.php
  - site-essentials/Core/Module_Loader.php
  - site-essentials/Modules/ContentArchitecture/ContentArchitecture_Module.php
  - brighter-core-loader.php
  - brighter-core/brighter-core.php
  - site-essentials/Modules/ContentArchitecture/Meta_Box.php
  - site-essentials/Modules/ContentArchitecture/views/meta-box.php
  - site-essentials/Modules/ContentArchitecture/Meta_Fields.php
  - site-essentials/Modules/ContentArchitecture/Taxonomies.php
  - site-essentials/Modules/ContentArchitecture/Admin_Columns.php
  - site-essentials/Core/Inline_Edit.php
  - site-essentials/Modules/ContentArchitecture/Content_Inventory_Gatherer.php
  - brighter-core/includes/scos-car-injection.php
  - brighter-core/includes/api/class-brighter-api.php
  - brighter-core/includes/api/class-brighter-api-endpoints.php
  - brighter-core/includes/api/class-brighter-api-auth.php
status: draft
checked_version: "1.11.0 (562e85fe39b71cf34ab57e5a173bf076116e4b1b)"
known_issues: []
---

# Set a service pathway for a guide

A visitor reading *Choosing a pool fence* might want to see what the contractor installs. Set **Service Pathway** on the guide to record *Pool fencing* as the destination. The field records one destination by its WordPress ID. Add a link or button separately if you want visitors to follow it.

## Choose the destination

Content Architecture is off by default. [Check that it’s loaded](../start/modules.md) and that you can edit the guide. The destination needs to be published and have a qualifying [purpose](purpose.md).

| Destination | What makes it available |
|---|---|
| A service description | Service |
| An individual product | Product |
| A quote calculator | Conversion Tool |
| A commercial list of services | Collection with Commercial intent. Older records classified as `conversion-hub` also qualify. |

1. Open the destination first. Check its publication status and saved purpose. Save any changes before opening the guide.
2. Edit the guide and find **Content Architecture → Service Pathway**. Choose the destination under its purpose heading and save.
3. Reopen the guide or inspect **Pathway** in the WordPress list. Check the destination title, then preview the guide and follow its visible link. If the target changes later, check the saved pathway and the visible link separately.

Select **None** in the full editor to clear the relationship. This leaves the destination page in place.

## Other ways to check or change it

- **WordPress list.** Use the Pathway cell, Quick Edit or Bulk Edit. The editable cell uses authenticated `POST /wp-admin/admin-ajax.php` with action `scos_inline_edit`. Bulk Edit applies one selection to several records.
- **One record.** With the Brighter Core API configured, use an authenticated `GET /wp-json/brighter-core/v1/scos?post_id=123` or `GET /wp-json/brighter-core/v1/scos?url=/choosing-a-pool-fence/`. Look for `service_pathway` and check its ID, title and URL. Both use the `X-Brighter-Token` header.
- **Several records.** The [inventory](inventory.md) includes `scos_ca_service_pathway_id`. Match that value to the destination’s `id`. A missing match is a reason to check publication status and the export’s included types.

With both loaders running, the page’s `window.scosCAR` record can include the destination title and URL under `commercial-end-target`. Switching Content Architecture off removes its editing controls and stops that Brighter Core script from printing the record. Saved IDs remain readable through the separate Brighter Core API. Public assistant tools don’t set the pathway.
