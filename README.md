# Seamless Media

A Drupal module that provides a drag-and-drop field widget for seamless media uploads with automatic media type detection.

## Overview

Drupal's default media reference workflow requires editors to: (1) click "Add media," (2) select a media type, (3) upload the file, (4) fill in fields, (5) save, and (6) select the entity on the parent form. This multi-step process is tedious and error-prone.

**Seamless Media** replaces that workflow with a single Dropzone.js-powered drag-and-drop area on any media reference field. The backend inspects the uploaded file's extension/MIME type, maps it to the correct Drupal media bundle, creates the media entity, and attaches it to the field — all without the editor ever choosing a media type manually.

## Requirements

- Drupal 9.x, 10.x, or 11.x
- PHP 8.0+
- Drupal core Media module
- [Dropzone.js](https://www.dropzonejs.com/) 5.x+ (see installation below)

## Installation

### Via Composer (recommended)

```bash
composer require drupal/seamless_media
```

### Manual Installation

1. Download or clone this module into your `web/modules/custom/` directory.
2. Enable the module at `/admin/modules` or via Drush:
   ```bash
   drush en seamless_media
   ```

### Installing Dropzone.js

Seamless Media requires the Dropzone.js library. You have two options:

#### Option 1: Using the Libraries module

1. Install the [Libraries API](https://www.drupal.org/project/libraries) module.
2. Download Dropzone.js v5.x:
   ```bash
   cd libraries
   git clone https://github.com/dropzone/dropzone.git
   cd dropzone
   npm install && npm run build
   ```
   The directory structure should be: `libraries/dropzone/dist/min/dropzone.min.js`

#### Option 2: Via Composer (npm-asset)

```bash
composer require npm-asset/dropzone:^5
```

Then update the library definition in `seamless_media.libraries.yml` to point to the Composer-managed path.

## Configuration

After enabling the module, configure it at **Administration → Configuration → Media → Seamless Media** (`/admin/config/media/seamless-media`).

### Extension Mapping

The default extension-to-media-type mapping is:

| Media Type | Default Extensions |
|------------|--------------------|
| `document` | `pdf, doc, docx, txt, rtf` |
| `image` | `jpg, jpeg, png, gif, webp, svg` |
| `video` | `mp4, webm, mov, avi` |
| `audio` | `mp3, wav, ogg, aac` |

You can customize this mapping on the settings form. Mappings are order-sensitive — the first match wins.

### Upload Destination

Configure whether uploaded files go to the public or private file system by default.

### Per-Field Overrides

When enabled, widget settings can override the global extension list on a per-field basis.

## Usage

1. Go to **Structure → Content types → [Your type] → Manage form display**.
2. For any entity reference field that targets media, select **"Seamless Media Upload"** as the widget.
3. Configure widget settings (allowed extensions, max file size, show previews) as needed.
4. When editing content, the field now displays a drag-and-drop area instead of the default media reference widget.

### Widget Settings

- **Allowed file extensions**: Override the global extension list (comma-separated). Leave empty to use global settings.
- **Maximum upload size**: Override the system max (e.g., "50MB"). Leave empty for system default.
- **Show media previews**: Display thumbnail/icon previews for uploaded media.

## Permissions

| Permission | Description | Default |
|------------|-------------|---------|
| `use seamless media widget` | Access the drag-and-drop upload widget | Authenticated user |
| `upload media via seamless media widget` | POST files to the upload endpoint | Authenticated user |
| `administer seamless media settings` | Configure extension mapping and settings | Administrator |

The module also checks Drupal core's per-bundle `create {type} media` permission before creating a media entity.

## Architecture

### Services

- **`seamless_media.media_type_detector`** — Maps file extensions/MIME types to media bundle machine names.
- **`seamless_media.media_entity_creator`** — Creates media entities with uploaded files attached to source fields.

### Upload Endpoint

- **Route**: `/seamless-media/upload` (POST)
- **CSRF protection**: Uses Drupal's AJAX token system
- **Response**: JSON with `{mid, media_type, filename, preview_html}` on success, `{error}` on failure

### Field Widget

- **Plugin ID**: `seamless_media_widget`
- **Applies to**: `entity_reference` fields targeting `media`
- **Select on**: "Manage form display" tab

## SVG Security

SVG files can contain embedded JavaScript. This module relies on Drupal core's file sanitization. For SVG-specific security, it is recommended to install the [SVG Sanitizer](https://www.drupal.org/project/svg_sanitizer) module.

## Development

### Running Tests

```bash
# Kernel tests
php web/core/scripts/run-tests.sh --module seamless_media --kernel

# Functional tests
php web/core/scripts/run-tests.sh --module seamless_media --functional

# Or with PHPUnit directly
cd web
../vendor/bin/phpunit modules/custom/seamless_media/tests
```

### Coding Standards

The module follows Drupal coding standards. Run PHPCS with:

```bash
vendor/bin/phpcs --standard=Drupal --standard=DrupalPractice modules/custom/seamless_media/
```

## Maintainers

- Chris McIntosh

## License

This module is licensed under the [GPL-2.0-or-later](https://www.gnu.org/licenses/gpl-2.0.html) license, as required by Drupal.org contribution policies.