---
title: "Organise a service page and its supporting content"
slug: content/overview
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
  - site-essentials/Modules/ContentArchitecture/Admin_Columns.php
  - site-essentials/Core/Inline_Edit.php
  - site-essentials/Core/Scos_Rest_Field.php
  - site-essentials/Modules/Agentic/Agentic_Module.php
  - site-essentials/Modules/Agentic/Content_API.php
  - site-essentials/Modules/Agentic/Content_Search.php
  - site-essentials/Modules/Agentic/Content_Topics.php
  - site-essentials/Modules/Agentic/Mcp_Server.php
  - site-essentials/Modules/Agentic/WebMCP_Native.php
  - site-essentials/Modules/Agentic/WebMCP_Widget.php
  - site-essentials/Modules/Agentic/WebMCP_Tools.php
  - site-essentials/Modules/Agentic/Well_Known_Router.php
  - site-essentials/Modules/Agentic/Search_For_Agents.php
  - site-essentials/Modules/ContentArchitecture/Content_Analysis.php
  - site-essentials/Modules/ContentArchitecture/Content_Inventory_Gatherer.php
status: draft
checked_version: "1.11.0 (562e85fe39b71cf34ab57e5a173bf076116e4b1b)"
known_issues: [415, 424]
---

# Organise a service page and its supporting content

A fencing contractor has a service page, a buying guide and a recent installation to show prospective customers. If you want to find everything about pool fencing, you need the topic. If you want just the page where someone can ask for a quote, you also need the purpose.

## Set up two pages

**Content Architecture** is off by default. Ask an administrator to [check the switch](../start/modules.md). You need permission to edit the pages. You can do this with ordinary WordPress Pages and leave the SEO Module and Agentic off.

1. Open *Pool fencing* and find **Content Architecture**. Set **Purpose** to *Service* and **Primary Topic** to *Pool fencing*. Save and publish the page when ready.
2. Open *Choosing a pool fence*. Give it the same primary topic and the purpose *Guide*. Select *Pool fencing* under **Service Pathway** and save.
3. Reopen the guide. Check the three selections, then preview the page. If you want a reader to follow a link to the service, add that link to the guide itself.

| Next task | Where to go |
|---|---|
| Decide which pages belong in a service list | [Assign a purpose](purpose.md) |
| Group pages on a subject | [Choose primary and supporting topics](topics.md) |
| Record where a guide should lead | [Set a service pathway](service-pathway.md) |
| Show the review for a particular installation | [Connect a review to a project](project-reviews.md) |
| Compare the published guide with its saved analysis | [Check content analysis](analysis.md) |
| Find other guides with no destination | [Export the content inventory](inventory.md) |

## How the editor saves your choices

The full editor submits the Content Architecture fields with the WordPress post save. Quick Edit uses the WordPress inline save action and Bulk Edit submits the selected rows through the list screen. The editable cells use a separate authenticated `POST /wp-admin/admin-ajax.php` with action `scos_inline_edit`. Use the on-screen forms so WordPress supplies the correct permissions and nonces.

## Check what an assistant can find

This optional check needs **Agentic**, also off by default. Use published, unprotected pages. Get the actual topic slug from the site before substituting it for `pool-fencing`.

| Task | Public REST request | MCP or WebMCP tool |
|---|---|---|
| Find available topics | `GET /wp-json/scos/v1/site-info` | `get_site_info` |
| List service pages on this topic | `GET /wp-json/scos/v1/list?purpose=service&topic=pool-fencing` | `list_content` with `purpose` and `topic` |
| Search within the topic | `GET /wp-json/scos/v1/search?query=fence&topic=pool-fencing` | `search_content` with `query` and `topic` |
| Read the matched page | `GET /wp-json/scos/v1/content/pool-fencing?type=page` | `get_content` with the returned slug and type |

The list takes the newest 100 matches before excluding items SCOS marks as noindex. Use the [inventory](inventory.md) for a full editorial check. The separate `GET /.well-known/search?q=fence` route provides text search with Agentic’s Search for Agents setting on by default. Use the REST list or search above for explicit purpose and topic filters.

Public MCP and WebMCP each start off. When MCP is enabled, send JSON-RPC by **POST** to `/wp-json/scos/v1/mcp`. Use `tools/list` to check availability and `tools/call` to run the named tool. WebMCP needs an enabled, supported browser and tools registered on the page. See [customer-facing AI agent tools](../agents/search.md).

## If you switch off Content Architecture

The editing panel and analysis hooks stop loading. Saved values remain. With Agentic still enabled, the purpose filter can still match saved post metadata. Topic filtering needs the registered topic taxonomy. WordPress users with edit access can still request the Site Essentials core field through `GET /wp-json/wp/v2/pages/123?context=edit&_fields=scos`, substituting a real page ID. Its read-only fields include purpose and registered topic slugs.
