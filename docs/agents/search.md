---
title: "Customer-facing AI agent tools"
slug: agents/search
module: Agentic
source:
  - site-essentials/Modules/Agentic/Content_API.php
  - site-essentials/Modules/Agentic/Content_Search.php
  - site-essentials/Modules/Agentic/Content_Topics.php
  - site-essentials/Modules/Agentic/Enquiry_API.php
  - site-essentials/Modules/Agentic/Enquiry_Form.php
  - site-essentials/Modules/Agentic/Enquiry_Send.php
  - site-essentials/Modules/Agentic/Mcp_Server.php
  - site-essentials/Modules/Agentic/WebMCP_Tools.php
  - site-essentials/Modules/Agentic/WebMCP_Widget.php
  - site-essentials/Modules/Agentic/WebMCP_Native.php
status: draft
checked_version: "1.10.0 (17a1a71)"
known_issues: []
---

# Customer-facing AI agent tools

A customer shares a fencing contractor’s website with their assistant and asks, “Does this contractor install pool fencing in Ballarat? If they do, help me ask for a quote.”

The assistant already knows which website to visit. How the contractor appears in search results or gets recommended is a separate question. Here, the assistant searches within that contractor’s site.

With SCOS, an assistant can look up the service, read what the contractor has published and, where the site supports it, prepare an enquiry for the customer to review.

The contractor’s service page might mention pool fencing but leave the service area unclear. In that case, the assistant can include the location question in the enquiry.

## Try a read-only lookup

The public content API is in early beta. Use a site running the SCOS Agentic module with its public content routes available. The examples below are paths on that site. They assume a fictional service with the slug `pool-fencing` and the WordPress post type `page`. Use the actual values you find in step 2.

### 1. Check the site information

```http
GET /wp-json/scos/v1/site-info
```

Look for the business details and, if present, `content_topics`. Use the topic slugs supplied by the site when filtering by topic.

### 2. Search the site or filter its service list

To search the site’s published content through SCOS, pass the customer’s search terms in `query`.

```http
GET /wp-json/scos/v1/search?query=pool%20fencing
```

To see which pages the editor classified as services, filter the SCOS list by purpose.

```http
GET /wp-json/scos/v1/list?purpose=service
```

The list starts with up to 100 of the newest matching published items, then removes items SCOS identifies as `noindex`.

To narrow the list to pool fencing services, add the topic filter. This example assumes the site returned `pool-fences` as a topic slug in step 1.

```http
GET /wp-json/scos/v1/list?purpose=service&topic=pool-fences
```

### 3. Read the matching item

Check the title and URL in the result. Use the item’s `slug` and `type` to read the page. Here the page slug is `pool-fencing` and the topic slug is `pool-fences`.

```http
GET /wp-json/scos/v1/content/pool-fencing?type=page
```

Check the returned `url`, `content` and `format`. The response can include a short summary in `tldr` and associated `topics`. If `content_available` is false, open the returned `url` to inspect the published page.

SCOS can return a published item by slug even when it excludes that item from search and list results. Keep private information behind access controls.

## How enquiries work

If the site offers enquiry tools, use this request to inspect the form configuration.

```http
GET /wp-json/scos/v1/enquiry
```

The response gives you the field names and available choices for this site. In the pool fencing example, the assistant might draft this message for the customer to review.

> Do you install pool fencing in Ballarat? If so, what measurements or photos would you need for a quote?

**The read-only walkthrough ends here.** To prepare a link, a compatible assistant can call `prepare_enquiry_link` or a developer can use `POST /wp-json/scos/v1/enquiry/link` with a `fields` object. This passes the supplied details to the site to build the link. If the assistant can’t make a POST request, it can build the same link from the `link` details in the `GET /enquiry` response. The customer opens the form, checks the details and presses Send. Treat a populated link as private because it can contain the draft.

Direct submission is a separate, optional action. In confirmation-first mode the customer confirms by email before delivery. In delivery-first mode the business receives an unconfirmed enquiry immediately and the customer is asked to confirm afterwards.

## How assistants access the tools

| Interface | What the assistant needs |
|---|---|
| REST API | Permission for each request method. The lookup uses GET and the link builder uses POST. An assistant limited to GET can build the link itself. |
| Model Context Protocol (MCP) | A compatible client connected to the site’s enabled MCP endpoint. Check `tools/list` for the operations offered to that client. |
| WebMCP | A supporting browser and tools available on the current page. |

Turning on Agentic makes the public lookups available. MCP, WebMCP and direct enquiry sending are off until you enable them. Enquiry tools also need an enquiry page selected.

## Will an assistant use the tools on its own?

> In my December 2026 tests on local business websites, assistants usually browsed the public pages much as a customer would. I often had to ask them to use the website’s tools. I expect more assistants to try those tools automatically in 2027.
>
> Vanessa Wood, Brighter Websites

The same assistant could read a service page in one mode and need a different mode or additional permissions to prepare an enquiry link. See [Vanessa’s test results by assistant, plan and mode](https://brighterwebsites.com.au/blog/website-agent-tools-chatgpt-claude-gemini-meta-ai/#test-results-which-ai-assistants-can-use-public-agent-tools-and-endpoints-7) for what worked at the time.

## How to check your site

- **Check what the site offers.** For a local service business without an online shop, start with **Content Site** in [Cloudflare’s Is Your Site Agent-Ready?](https://isitagentready.com/). Run it before and after enabling Agentic to see which checks change. Some results also depend on settings outside WordPress, such as DNS.
- **Check an individual page.** The [Registered WebMCP tools audit in Lighthouse](https://developer.chrome.com/docs/lighthouse/agentic-browsing/registered-webmcp-tools) lists the tools the page makes available to the browser. In December 2026, Brighter Websites was enrolled in Chrome’s WebMCP origin trial. You can also [enable WebMCP locally in Chrome](https://developer.chrome.com/docs/devtools/agents/webmcp-debugging) to test your own site.
- **Check what the assistant chooses.** Give it the website URL and ask the pool fencing question above. Ask it to stop before sending anything. In a fresh chat, repeat the task and explicitly ask it to use the site’s tools. Compare the answers and check the recorded tool calls, where available.

[How SCOS works](../start/how-scos-works.md) · [What is SCOS?](../start/what-is-scos.md)
