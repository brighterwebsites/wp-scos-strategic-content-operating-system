---
title: "How SCOS works"
slug: start/how-scos-works
module: Content Architecture, Agentic
source:
  - site-essentials/Modules/ContentArchitecture/Meta_Fields.php
  - site-essentials/Modules/ContentArchitecture/Taxonomies.php
  - site-essentials/Modules/Agentic/Content_API.php
  - site-essentials/Modules/Agentic/Content_Topics.php
status: draft
checked_version: "1.10.0 (17a1a71)"
known_issues: []
---

# How SCOS works

Imagine a fencing contractor with three pages on their WordPress site. Two describe services they offer. The third helps customers choose a pool fence.

All three are WordPress Pages. With the SCOS Content Architecture module, you can also record what each page is about and what it’s there to do.

## Give each page a purpose and a topic

| WordPress Page | Purpose | Topic |
|---|---|---|
| Pool fencing | Service | Pool fencing |
| Farm fencing | Service | Farm fencing |
| Choosing a pool fence | Guide | Pool fencing |

**Purpose** lets you group pages that do the same job. **Topic** lets you bring together different kinds of information about the same subject.

## What can you do with those fields?

On a site with the Agentic module enabled, a customer’s AI assistant can use SCOS to ask for different lists of published content.

- **What services does the contractor offer?** Filter by the `service` purpose. In this example, the list includes *Pool fencing* and *Farm fencing*.
- **What can I read about pool fencing?** Filter by the *Pool fencing* topic. The list includes the service page and the guide.
- **Which page describes the pool fencing service?** Combine both filters to narrow the list to *Pool fencing*.

## How a site search differs from a filter

If someone searches the contractor’s website for “pool fencing”, the site search can find a page by the words in its title or content. The guide might appear too.

When you assign *Pool fencing* the purpose `service`, you also make it eligible for the SCOS service list. Its WordPress post type stays `page`, and you can keep its existing title and URL.

## How the modules work together

The editor uses **Content Architecture** to assign the purpose and topic. The **Agentic** module uses those saved values when an assistant requests a list. Both modules can run independently of the SCOS SEO module.

To see how an assistant goes from a list of services to reading a specific page, follow the [customer-facing AI agent tools walkthrough](../agents/search.md).

[What is SCOS?](what-is-scos.md)
