---
title: "Check the content SCOS analysed"
slug: content/analysis
module: Content Architecture
source:
  - site-essentials.php
  - site-essentials/Core/Settings_Manager.php
  - site-essentials/Core/Module_Loader.php
  - site-essentials/Modules/ContentArchitecture/ContentArchitecture_Module.php
  - site-essentials/Modules/ContentArchitecture/Taxonomies.php
  - site-essentials/Modules/ContentArchitecture/Content_Analysis.php
  - site-essentials/Modules/ContentArchitecture/Rendered_Content_Extractor.php
  - site-essentials/Modules/ContentArchitecture/Admin_Menu.php
  - site-essentials/Modules/ContentArchitecture/assets/ca-overview.js
  - site-essentials/Modules/ContentArchitecture/CLI/Analyse_Command.php
  - site-essentials/Modules/ContentArchitecture/Content_Inventory_Gatherer.php
  - site-essentials/Core/Scos_Rest_Field.php
  - site-essentials/Modules/ContentArchitecture/Meta_Box.php
  - site-essentials/Modules/ContentArchitecture/views/meta-box.php
status: draft
checked_version: "1.11.0 (562e85fe39b71cf34ab57e5a173bf076116e4b1b)"
known_issues: [92]
---

# Check the content SCOS analysed

A page built with Breakdance can contain more than you see in the WordPress editor. SCOS tries to read the main content from the rendered page. If a call to action appears inside that region, it can contribute words and links to the result.

## Check one published page

[Content Architecture](../start/modules.md) is off by default. With it enabled, save a published page you can edit. SCOS marks the previous analysis as pending and schedules a WordPress cron event about 15 seconds ahead. The job runs when cron processes it. Repeated saves can share a pending event. Adding or updating Breakdance’s `_breakdance_data` can also schedule the job.

1. Pick a page with a distinctive heading and a link you can recognise. Note the page ID and its public URL.
2. Reopen the editor and select **Content Architecture → Analysis** to inspect the saved figures for that page.
3. Open **Content Architecture → Overview → Content Analysis** with permission to edit posts. Check the pending count for Pages. **Run Analysis (pending only)** processes published items missing an analysis marker.
4. In the [inventory](inventory.md), find your page by ID. Check the heading in `content`, then compare the word, H2, image and outgoing link counts with the page. SCOS estimates reading time at 200 words per minute, rounding up for non-empty content.

For a single WordPress Page, an authenticated editor can also **GET** `/wp-json/wp/v2/pages/123?context=edit&_fields=scos`. Look in `scos.meta` for `scos_ca_word_count` and `scos_ca_last_analyzed`. The latter stores the post’s modification time. A failed batch job can also leave this marker. Check the text and counts before relying on the marker.

## If the text looks different

The rendered lookup needs a viewable published item with a permalink and no password. The server must be able to fetch that URL by **GET**. SCOS removes regions including the header, navigation and footer before converting the selected content to Markdown. If the rendered result is empty, it tries the legacy content collector when available, then the stored WordPress content.

Check the public page and its cache before re-running analysis. A new empty result can leave the previous Markdown in place. **Force Re-analyze All** clears analysis markers across the site. Use a targeted command for one page.

## Other ways to run analysis

With WP-CLI and the module loaded, preview the selection, then run only the second command when you want to update the stored analysis. Replace `123` with your page ID.

```sh
wp scos ca analyse --ids=123 --all --dry-run
wp scos ca analyse --ids=123 --all
```

Without `--all`, the command selects items with missing or empty Markdown. That differs from the dashboard’s pending check. The command excludes password-protected items.

The dashboard sends authenticated **POST** requests to `/wp-admin/admin-ajax.php` with a nonce and the actions `scos_analysis_status`, `scos_run_analysis_batch` or `scos_clear_analysis_cache`. The public agent tools read content and do not trigger this batch operation.

Switching off Content Architecture removes its scheduling, worker, dashboard and CLI hooks. Existing counts and Markdown can still appear in stored data. The Site Essentials read-only REST field remains available to authorised editors.
