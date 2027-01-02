---
title: "Choose primary and supporting topics"
slug: content/topics
module: Content Architecture, Agentic
source:
  - site-essentials.php
  - site-essentials/Core/Settings_Manager.php
  - site-essentials/Core/Module_Loader.php
  - site-essentials/Modules/ContentArchitecture/ContentArchitecture_Module.php
  - site-essentials/Modules/ContentArchitecture/Meta_Box.php
  - site-essentials/Modules/ContentArchitecture/views/meta-box.php
  - site-essentials/Modules/ContentArchitecture/Meta_Fields.php
  - site-essentials/Modules/ContentArchitecture/Taxonomies.php
  - site-essentials/Modules/ContentArchitecture/Admin_Menu.php
  - site-essentials/Modules/ContentArchitecture/Admin_Columns.php
  - site-essentials/Core/Inline_Edit.php
  - site-essentials/Core/Scos_Rest_Field.php
  - site-essentials/Modules/ContentArchitecture/Content_Inventory_Gatherer.php
  - site-essentials/Modules/Agentic/Agentic_Module.php
  - site-essentials/Modules/Agentic/Content_Topics.php
  - site-essentials/Modules/Agentic/Content_API.php
  - site-essentials/Modules/Agentic/Content_Search.php
status: draft
checked_version: "1.11.0 (562e85fe39b71cf34ab57e5a173bf076116e4b1b)"
known_issues: [424, 415]
---

# Choose primary and supporting topics

Give *Pool fencing* and *Choosing a pool fence* the same **Primary Topic** if you want both pages to appear when an assistant asks for content on that subject. If the guide also covers gate maintenance, record that under **Supporting Topics**.

## Assign the topics

Content Architecture starts off. With it [enabled](../start/modules.md), open a page you can edit. To create a term you also need permission to manage categories.

**Before editing imported content**, check whether the page already has several terms in the `scos_topic` taxonomy. The editor displays one primary term and saving can remove the others. Record the existing assignments before making a change. See [issue #424](https://github.com/brighterwebsites/wp-scos-strategic-content-operating-system/issues/424).

1. Choose an existing **Primary Topic**. To add one, use **Add Topic** in the editor or **Content Architecture → Topics**.
2. In **Supporting Topics**, select the other subjects you want to record. Use Ctrl or Command to select several. The full editor removes the selected primary ID from this supporting list on save.
3. Save, reopen and check both fields. For a single ordinary Page, an authorised editor can also read the assigned taxonomy slugs at `GET /wp-json/wp/v2/pages/123?context=edit&_fields=scos` under `scos.terms.scos_topic`.

## Check which pages a filter finds

The primary selection is a WordPress term assignment. Supporting topics are saved as IDs in `scos_ca_supporting_topics`. You can inspect both in the [content inventory](inventory.md). The public topic filter queries the term assignment. Selecting *Gate maintenance* only as a supporting topic won’t put the guide in that filtered list.

With Agentic enabled, try the [REST, MCP or WebMCP lookup](overview.md#check-what-an-assistant-can-find). Use the site's actual slug. An unknown topic returns HTTP 400 through REST. If Content Architecture is off and nothing else registers `scos_topic`, the saved assignments remain in WordPress but the public topic filter can’t resolve them.

## Other editing routes

The Topic column, Quick Edit and Bulk Edit change the primary assignment. Use the full editor to review supporting selections afterwards. The inline column sends `scos_inline_edit` to `POST /wp-admin/admin-ajax.php`. The editor’s new-term control uses the same endpoint with `scos_ca_add_term`. The Topics screen uses WordPress term management at `/wp-admin/edit-tags.php?taxonomy=scos_topic`. Public lookup tools read classifications only.
