---
title: "Connect a customer review to a project"
slug: content/project-reviews
module: Recommended Custom Posts & Fields, Content Architecture
source:
  - site-essentials.php
  - site-essentials/Core/Settings_Manager.php
  - site-essentials/Core/Module_Loader.php
  - site-essentials/Modules/ContentArchitecture/ContentArchitecture_Module.php
  - site-essentials/Modules/CustomPosts/Cpt_Module.php
  - site-essentials/Modules/CustomPosts/views/reviews-meta-box.php
  - site-essentials/Modules/CustomPosts/Project_Reviews_Renderer.php
  - site-essentials/Modules/ContentArchitecture/CA_Defaults.php
  - site-essentials/Modules/ContentArchitecture/Meta_Fields.php
status: draft
checked_version: "1.11.0 (562e85fe39b71cf34ab57e5a173bf076116e4b1b)"
known_issues: [382]
---

# Connect a customer review to a project

A homeowner reviews a glass pool fence you installed. Use **Related Project** on the review to identify that installation. A shared *Pool fencing* topic can group many jobs together. The project link identifies which one the customer reviewed.

## Set up the records

The **Recommended Custom Posts & Fields** module and its project and review options start off. Ask an administrator to enable the module, Projects (customer success stories) and Reviews. You need permission to edit the review. Publish the project first so it appears in the built-in selector.

1. Edit the review and find **Related Project**. Select the installation by its title.
2. Check the review date, rating and text. Save the review and reopen it to confirm the selected project. Publish the review when it’s ready to appear on the site.
3. On the project page, add a Shortcode block containing `[bw_project_reviews]`. To show the same reviews elsewhere, use `[bw_project_reviews id="123"]` with the project’s ID.
4. Preview the page while signed out. Look for the customer’s own words. A site-wide rating can appear when the shortcode finds no matching published reviews, so stars alone don’t confirm the relationship.

## Which field will you see?

Without Advanced Custom Fields (ACF), the built-in selector appears when there are published projects. With ACF, SCOS registers a single project selector on the review. With ACF Extended detected, SCOS also configures the reverse relationship on the project. Check the review itself when verifying the saved link.

The WordPress review editor submits the relationship with the review save. The native form saves the project ID in `bw_related_project`. The shortcode queries published reviews using this field and orders matches by `bw_date`. If an imported review is missing, check the date field as well as its publication status and selected project.

There’s no dedicated public SCOS POST or MCP action for assigning a customer review to a project. Check the rendered result with a normal GET of the project page.

## If a module is switched off

Content Architecture is optional here. When enabled it can give projects and reviews the default purpose *Social Proof*. Turning it off leaves the review relationship and shortcode available while the custom posts module and Reviews remain enabled.

Turning off Reviews or the whole custom posts module stops this shortcode registration. Replace the shortcode in pages and templates before doing so. See [disabling a module](../setup/removal.md).
