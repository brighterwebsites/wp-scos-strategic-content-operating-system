---
title: "Keep developer tools away from other administrators"
slug: agents/developer-tools
module: Site Essentials core
source:
  - site-essentials/Core/Ability_Policy.php
  - site-essentials.php
status: draft
checked_version: "1.11.0 (pull request for #164)"
known_issues: []
---

# Keep developer tools away from other administrators

When an administrator connects an AI assistant to WordPress through a private MCP connector, the assistant can use every tool the site's plugins register. Some of those can run shell commands or PHP, edit files, delete plugins or rewrite the database.

Site Essentials keeps those tools for the accounts you name. This runs with every optional module switched off and needs WordPress 7.1 or later. It doesn't affect the [public tools for customers](search.md).

## Name your developers

Add this to `wp-config.php`, using WordPress usernames separated by commas:

```php
define( 'SCOS_DEV_USERS', 'agency-login, second-login' );
```

Without this line, nobody can use the developer tools over MCP or REST. List only accounts that exist. An administrator could create a listed username that doesn't exist yet and get access.

Run `wp scos ability-policy` to see who has access and which tools are blocked on the site. WP-CLI run without `--user` isn't restricted.

## What is blocked

| Tools | Abilities |
|---|---|
| Shell, WP-CLI, PHP, files, plugin changes, login links | Everything in `agent-connector-for-wp/`, except searching media and listing or searching plugins |
| Breakdance site tools, such as URL replace and settings import | `breakdance/run-site-tool` |
| Creating, changing or deleting users, and changing settings | `core-experimental/user-create`, `user-update`, `user-delete`, `settings-update` |
| WooCommerce system tools | `woocommerce/system-status-tool-run` |

Other administrators don't see these in the tool list. Calling one by name is refused.

## What this doesn't do

It stops an assistant on another administrator's account from doing damage. It doesn't restrict the administrator. Someone who can install plugins or edit users in WordPress can still get around it.

## Developer reference

Change the list from the site's own plugin with the `scos_dev_only_abilities` filter. An entry is an exact ability name or a prefix ending in `*`. An entry starting with `!` is an exception and always wins.

The constant grants the `scos_dev_tools` capability. Granting that capability to a role or user any other way has no effect.
