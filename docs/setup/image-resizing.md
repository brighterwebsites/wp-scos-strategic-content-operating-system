---
title: "Check image sizes before uploading photos"
slug: setup/image-resizing
module: WordPress Tweaks, Brighter Core
source:
  - site-essentials.php
  - site-essentials/Core/Settings_Manager.php
  - site-essentials/Core/Module_Loader.php
  - brighter-core-loader.php
  - brighter-core/brighter-core.php
  - site-essentials/Core/Admin_UI.php
  - site-essentials/Views/performance-page.php
  - site-essentials/Modules/Tweaks/Tweaks_Module.php
  - brighter-core/includes/brighter-support-image-settings.php
  - brighter-core/includes/image-optimisation.php
status: draft
checked_version: "1.10.0 (9984ca559a4e03ff40dbcba82c5b4427453e92d8)"
known_issues: []
---

# Check image sizes before uploading photos

Keep the original photo outside WordPress. With Brighter Core installed, a large JPEG can be resized in place as it uploads. The smaller image sizes WordPress creates for layouts are a separate step.

## Check the controls

**WordPress Tweaks** is off by default. Enabling it gives an administrator with permission to manage options access to **Site Essentials → Performance → Image Optimisation**. The image controls need the settings code supplied by Brighter Core.

Under **Image Settings**, check **Resize uploaded images** and **Max Upload Dimension (px)**. Record both before changing anything. Turning off WordPress Tweaks removes the Performance menu. Brighter Core still applies the saved settings on upload.

| Setting | With no saved preference |
|---|---|
| Resize uploaded images | On for JPEG, PNG and GIF uploads handled by this filter |
| Maximum dimension | 2,480 pixels on the longest side |
| Disable the WordPress big image threshold | Off. WordPress can apply its own scaling separately. |

The resize step needs the PHP GD functions for the file format. Clearing **Resize uploaded images** skips this step for future uploads. It leaves WordPress scaling and other image plugins in control of their own changes.

## Test with a copy

1. Before loading SCOS on a test site, save a database snapshot and record the thumbnail, medium and large dimensions and crop settings. Missing size preferences can cause Brighter Core to write zero dimensions during initialisation, even before an upload.
2. Check the settings again after loading the site. If values changed unexpectedly, stop and compare them with your snapshot before continuing.
3. With resizing on at the default limit, upload a spare 3,000 × 1,500 JPEG and a 1,200 × 600 control. This resize step should produce 2,480 × 1,240 for the first file and leave the control unchanged.
4. Compare the uploaded file with its separately generated thumbnail sizes. If you use the photo for [social previews](social-previews.md), inspect that image too.

Restore the previous settings after testing. To recover detail lost in a resized file, start with the original photo. [Removing the loaders](removal.md) won’t recreate it.

## Developer reference

**GET** `/wp-admin/admin.php?page=site-essentials-performance&tab=image-optimization` displays the controls. The image settings and thumbnail forms each **POST** to `/wp-admin/options.php` using the `brighter_optimisation_settings` group. Use the complete form, including its hidden fields. The upload itself runs through `wp_handle_upload`. No dedicated SCOS MCP action was identified for these controls.
