---
title: "Assign a purpose to a page"
slug: content/purpose
module: Content Architecture, Agentic, Brighter Core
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
  - site-essentials/Modules/ContentArchitecture/CA_Defaults.php
  - site-essentials/Modules/ContentArchitecture/Admin_Columns.php
  - site-essentials/Core/Inline_Edit.php
  - site-essentials/Core/Scos_Rest_Field.php
  - site-essentials/Modules/Agentic/Content_API.php
  - site-essentials/Modules/Agentic/Content_Search.php
  - site-essentials/Modules/Agentic/Agentic_Module.php
  - brighter-core/includes/scos-schema-output.php
status: draft
checked_version: "1.11.0 (562e85fe39b71cf34ab57e5a173bf076116e4b1b)"
known_issues: [415]
---

# Assign a purpose to a page

Use **Purpose** to record the job a page does for a visitor. Two pages can cover the same subject and belong in different lists.

| Page | Purpose | Saved value |
|---|---|---|
| Pool fencing installation | Service | `service` |
| What to consider when choosing a pool fence | Guide | `guide` |
| Glass fence installation in Ballarat | Social Proof | `social-proof` |
| All fencing services | Collection | `collection` |
| Request a quote | Conversion Tool | `conversion-tool` |

## Set the value

[Enable Content Architecture](../start/modules.md) first. It’s off by default and works independently of the SEO Module. Open a page you can edit, choose **Content Architecture → Purpose** and save. Reopen the editor or check the **Purpose** column under **Pages**. The page keeps its WordPress type and URL.

On an ordinary Page, *Not Set* is available until you make a choice. Some record types get a value on save when the field is empty. The shipped defaults include *Answer* for FAQs, *Social Proof* for projects and reviews, *Product* for `bw_product` and *Insight* for news. Sites can change the defaults through `scos_ca_defaults`. Clearing one of these fields can bring its default back on save.

## Change several pages

Use Quick Edit for one row or Bulk Edit for records that share a purpose. Check the selected titles before applying a bulk change. You can also use an editable Purpose cell in the list. These controls save to `scos_ca_purpose` through the editor, WordPress list actions or the authenticated `scos_inline_edit` POST to `/wp-admin/admin-ajax.php`.

To check a single page through WordPress, request `GET /wp-json/wp/v2/pages/123?context=edit&_fields=scos` with edit permission and look at `scos.meta.scos_ca_purpose`. The field is read-only there. The [public lookup routes](overview.md#check-what-an-assistant-can-find) use the saved value to narrow a list.

## Check the effects of a change

Changing *Guide* to *Service* can make a published page eligible as a [service pathway](service-pathway.md). With Brighter Core loaded, the saved purpose can also affect [Service structured data](../setup/structured-data.md). Check that output before reclassifying a group of pages.

Switching Content Architecture off stops the editor controls and automatic defaults. The saved purpose remains available to Brighter Core and to Agentic when it’s running. To reverse a classification, restore the previous value and check the affected list again.
