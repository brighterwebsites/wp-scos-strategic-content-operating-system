# SCOS documentation

This folder is the master copy of the SCOS documentation. All pages are drafts until Vanessa reviews them. More pages are planned.

## Start

- [What is SCOS?](start/what-is-scos.md)
- [How SCOS works](start/how-scos-works.md)
- [What’s enabled on this site?](start/modules.md)
- [Choosing your modules](start/choosing-modules.md)

## Set up and remove

- [Installation and initial configuration](setup/loaders.md)
- [Using SCOS on an existing website](setup/existing-websites.md)
- [Disabling a module or removing SCOS](setup/removal.md)
- [Check the preview when someone shares a page](setup/social-previews.md)
- [Check the structured data on a service page](setup/structured-data.md)
- [Check where people land after login](setup/login-and-admin-bar.md)
- [Check image sizes before uploading photos](setup/image-resizing.md)
- [Choose which automatic update emails to receive](setup/update-emails.md)

## Content Architecture

- [Organise a service page and its supporting content](content/overview.md)
- [Assign a purpose to a page](content/purpose.md)
- [Choose primary and supporting topics](content/topics.md)
- [Set a service pathway for a guide](content/service-pathway.md)
- [Connect a customer review to a project](content/project-reviews.md)
- [Check the content SCOS analysed](content/analysis.md)
- [Export and check the content inventory](content/inventory.md)

## AI agents

- [Customer-facing AI agent tools](agents/search.md)
- [Keep developer tools away from other administrators](agents/developer-tools.md)

## Page header

Every page starts with this header.

| Field | What it holds |
|---|---|
| `title` | The page title. Matches the first heading. |
| `slug` | The file path inside `docs/`, without `.md`. |
| `module` | The SCOS module or modules the page covers. |
| `source` | The code the page describes. A path ending in `/` covers the whole folder. |
| `status` | `draft` or `reviewed`. Only Vanessa marks a page `reviewed`. |
| `checked_version` | The Site Essentials version and commit the page was last checked against. |
| `known_issues` | Open GitHub issues whose fix will change the page. |
