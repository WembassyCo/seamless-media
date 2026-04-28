# PRD: Seamless Media

## Goal

Provide a Drupal field widget that lets content editors drag-and-drop files onto a media reference field and have the system automatically create the correct media entity — eliminating the manual step of choosing a media type before uploading.

## Context

Drupal's default media reference workflow requires editors to: (1) click "Add media," (2) select a media type, (3) upload the file, (4) fill in fields, (5) save, and (6) select the entity on the parent form. This multi-step process is tedious and error-prone, especially for content-heavy sites where editors upload dozens of media items daily.

The **Seamless Media** module replaces that workflow with a single Dropzone.js-powered drag-and-drop area on any media reference field. The backend inspects the uploaded file's extension/MIME type, maps it to the correct Drupal media bundle, creates the media entity, and attaches it to the field — all without the editor ever choosing a media type manually.

**Requested by:** Chris McIntosh (CEO)  
**Consumer:** Spock (CTO)  
**QA:** Knox  
**Priority:** TBD (Wren to set)

---

## Inputs

| Input | Type | Format | Source | Required |
|-------|------|--------|--------|----------|
| Uploaded file | Binary | Any supported file type | User's local filesystem via browser | Yes |
| Media reference field | Drupal Field | `entity_reference` targeting `media` | Node/entity form | Yes |
| Module configuration | Drupal Config | YAML/Config API | Admin settings form | No (defaults apply) |

## Outputs

| Output | Type | Format | Destination |
|--------|------|--------|-------------|
| Media entity | Drupal Entity | `media` bundle matching file type | Drupal database |
| File entity | Drupal Entity | `file` managed | Drupal database |
| Field value | Entity reference | `target_id` on parent field | Parent entity form state |
| Error message | Status message | Drupal `Messenger` API | User's browser (AJAX response) |

---

## User Stories

### US-1: Drag-and-Drop Upload
**As a** content editor  
**I want to** drag a file from my desktop onto a media reference field  
**So that** the file is uploaded and a media entity is created without me needing to select a media type.

### US-2: Browse-and-Upload
**As a** content editor  
**I want to** click the upload area to open a file browser  
**So that** I can select a file even when drag-and-drop isn't convenient.

### US-3: Automatic Media Type Detection
**As a** content editor  
**I want to** the system to automatically determine whether my file is an image, video, audio, or document  
**So that** I never have to manually choose a media type.

### US-4: Clear Error on Unsupported File
**As a** content editor  
**I want to** see a clear error message when I upload a file type that isn't configured for any media type  
**So that** I know what went wrong and what file types are accepted.

### US-5: Multiple File Upload
**As a** content editor  
**I want to** drag multiple files at once into the upload area  
**So that** I can quickly add several media items to a multi-value field.

### US-6: Remove Uploaded Media
**As a** content editor  
**I want to** remove a previously uploaded media item from the field  
**So that** I can correct mistakes before saving the parent entity.

### US-7: Preview Uploaded Media
**As a** content editor  
**I want to** see a preview (thumbnail for images, icon for documents, etc.) of my uploaded media  
**So that** I can confirm the correct file was uploaded.

### US-8: Admin Configuration
**As a** site administrator  
**I want to** configure which file extensions map to which media types  
**So that** I can customize the mapping for my site's specific media bundles.

### US-9: Existing Media Reuse
**As a** content editor  
**I want to** see existing media items already attached to the field when editing a node  
**So that** I can manage the full set of media on the entity.

### US-10: Permission Control
**As a** site administrator  
**I want to** control which roles can use the seamless media widget  
**So that** I can restrict media creation to authorized users.

---

## Functional Requirements

### FR-1: Dropzone.js Integration
- The module SHALL integrate Dropzone.js (v5+) as the frontend upload library.
- The upload area SHALL support drag-and-drop and click-to-browse.
- Dropzone.js SHALL be loaded via Drupal's `library` system as an asset.
- The module SHALL provide the Dropzone.js library via `composer.json` (using `npm-asset/dropzone` or a similar Composer package), or document the need for the library to be installed via `drupal/libraries` or manual placement in `libraries/`.
- The widget SHALL initialize Dropzone with AJAX endpoint configuration on form render.

### FR-2: Media Type Auto-Detection
- The module SHALL inspect the uploaded file's extension (primary) and MIME type (fallback) to determine the correct media bundle.
- The default mapping SHALL be:

| Media Type | Default Extensions |
|------------|--------------------|
| `document` | `pdf, doc, docx, txt, rtf` |
| `image` | `jpg, jpeg, png, gif, webp, svg` |
| `video` | `mp4, webm, mov, avi` |
| `audio` | `mp3, wav, ogg, aac` |

- The mapping SHALL be configurable per Drupal installation (see FR-8).
- If multiple media bundles share an extension, the module SHALL use the first matching bundle (configurable priority, or alphabetical as tiebreaker — document in settings).
- The module SHALL match against the Drupal `media_type` bundles that actually exist on the site. If a mapped bundle (e.g., `document`) does not exist, the extension SHALL fall through to the next matching bundle or produce an error.

### FR-3: Media Entity Creation
- Upon successful file upload, the module SHALL programmatically create a media entity of the detected type.
- The created media entity SHALL have:
  - The uploaded file attached to the media type's source field (e.g., `field_media_image` for image media).
  - A default name generated from the filename (stripping extension, or using the full filename if the media type's name field is required).
  - Published status (`status = 1`).
- The media entity's source field name SHALL be resolved via the media type's source plugin configuration (`\Drupal::service('entity_type.manager')->getStorage('media_type')->load($type)->getSource()->getSourceFieldDefinition()`).

### FR-4: Field Widget
- The module SHALL implement a custom field widget plugin: `seamless_media_widget`.
- The widget SHALL apply to `entity_reference` fields that target the `media` entity type.
- The widget SHALL replace the default media reference widget on the entity form when selected.
- The widget SHALL be selectable on the field's "Manage form display" tab.
- The widget settings SHALL include:
  - Allowed extensions override (comma-separated, per media type).
  - Max file size override.
  - Whether to show previews.

### FR-5: AJAX Upload Handling
- The module SHALL provide a Drupal controller/route that accepts `multipart/form-data` POST requests from Dropzone.js.
- The route SHALL:
  1. Validate the CSRF token (Drupal's AJAX token system).
  2. Validate the file extension against the allowed list for the detected media type.
  3. Validate the file size against Drupal's upload limits and the field's configured max.
  4. Save the file as a managed `file` entity.
  5. Create the media entity (per FR-3).
  6. Return a JSON response containing the media entity ID and rendered preview markup.
- The route path SHALL be `/seamless-media/upload`.
- The route SHALL require the `upload media via seamless media widget` permission.
- On error, the route SHALL return a JSON response with `error` key and human-readable message; Dropzone.js SHALL display the error on the file preview.

### FR-6: Error Handling
- The module SHALL return clear error messages for:
  - **No matching media type:** "The file type '{extension}' is not supported. Supported types: {list of all configured extensions}."
  - **File too large:** "The file exceeds the maximum upload size of {size}."
  - **Media type bundle missing:** "No media type '{type}' exists on this site. Contact your administrator."
  - **Permission denied:** "You do not have permission to create media of type '{type}'."
  - **Upload failed (server error):** "An error occurred while uploading {filename}. Please try again."
- Errors SHALL be displayed inline in the Dropzone.js preview area (using Dropzone's built-in error display).
- The module SHALL log unexpected server errors to Drupal's `watchdog` with severity `ERROR`.

### FR-7: File Validation and Security
- The module SHALL validate file extensions server-side (never trust client-side validation alone).
- The module SHALL validate MIME types against the extension using Drupal's `file.mime_type.guesser` service.
- The module SHALL respect Drupal's `file_upload_max_size()` for system-level limits.
- The module SHALL respect the field-level upload validator settings configured on the media type's source field.
- The module SHALL use Drupal's `file_save_upload()` or equivalent managed-file save logic to ensure files are stored securely in the private or public file system per site configuration.
- The module SHALL sanitize filenames (Drupal core handles this via `file_munge_filename()`).
- The upload endpoint SHALL validate the CSRF token using Drupal's AJAX token system to prevent cross-site request forgery.

### FR-8: Configuration
- The module SHALL provide a configuration form at `/admin/config/media/seamless-media` (route: `seamless_media.settings`).
- The configuration form SHALL allow administrators to:
  - Map file extensions to media type machine names (key/value pairs).
  - Set a default upload destination (public/private file system).
  - Enable/disable per-field extension overrides.
- Configuration SHALL be stored using Drupal's `config` system (`seamless_media.settings`).
- Default configuration SHALL be provided in `config/install/seamless_media.settings.yml`.
- Configuration SHALL be exportable via Drupal's configuration management system.

### FR-9: Permissions
- The module SHALL define the following permissions:

| Permission | Description | Default Roles |
|------------|-------------|---------------|
| `use seamless media widget` | Access the drag-and-drop upload widget on forms | Authenticated user |
| `upload media via seamless media widget` | POST files to the upload endpoint | Authenticated user |
| `administer seamless media settings` | Configure extension mapping and settings | Administrator |

- The module SHALL check the user's `create` permission for the specific media bundle before creating the entity (e.g., `create image media`, `create document media`).

### FR-10: Existing Media Display
- When editing an entity with existing media references, the widget SHALL display the currently attached media items as removable cards/thumbnails above the Dropzone area.
- Each existing media item SHALL display:
  - A preview thumbnail (image thumbnail, document icon, video thumbnail, audio icon).
  - The media label/name.
  - A "Remove" button that removes the item from the field (AJAX, no page reload).
- Removal SHALL only remove the reference — it SHALL NOT delete the media entity or file entity.

---

## Non-Functional Requirements

### NFR-1: Drupal Compatibility
- The module SHALL be compatible with Drupal 9.x, 10.x, and 11.x.
- The module SHALL use only stable, non-deprecated APIs available across all three versions.
- The module SHALL declare compatibility in `seamless_media.info.yml`:
  ```yaml
  core_version_requirement: ^9 || ^10 || ^11
  ```

### NFR-2: Performance
- The upload endpoint SHALL respond within 2 seconds for files under 10MB on a standard Drupal installation.
- The widget initialization SHALL add < 100ms to form render time.
- Media entity creation SHALL occur synchronously during the upload request (no queue required).
- For multi-file uploads, Dropzone.js SHALL upload files in parallel (max 3 concurrent) to avoid overwhelming the server.

### NFR-3: Accessibility
- The Dropzone area SHALL be keyboard-accessible (focusable, activatable via Enter/Space).
- The Dropzone area SHALL have appropriate ARIA labels (`aria-label`, `aria-describedby`).
- Error messages SHALL be announced to screen readers (using Drupal's `announce` AJAX command).
- Preview thumbnails SHALL have alt text appropriate to the media type.

### NFR-4: Browser Compatibility
- The module SHALL support the same browsers as Dropzone.js v5:
  - Chrome 60+
  - Firefox 55+
  - Safari 12+
  - Edge 79+
  - No IE11 support required.

### NFR-5: Code Quality
- The module SHALL follow Drupal coding standards (PHPCS with `Drupal` and `DrupalPractice` rulesets).
- The module SHALL have no PHP warnings or errors on `E_ALL` reporting.
- JavaScript SHALL follow Drupal's ESLint configuration.

---

## Technical Architecture

### Module Structure

```
seamless_media/
├── seamless_media.info.yml
├── seamless_media.libraries.yml
├── seamless_media.routing.yml
├── seamless_media.permissions.yml
├── seamless_media.module
├── seamless_media.links.menu.yml
├── composer.json
├── config/
│   ├── install/
│   │   └── seamless_media.settings.yml
│   └── schema/
│       └── seamless_media.schema.yml
├── css/
│   └── seamless-media-widget.css
├── js/
│   └── seamless-media-widget.js
├── src/
│   ├── Plugin/
│   │   └── Field/
│   │       └── FieldWidget/
│   │           └── SeamlessMediaWidget.php
│   ├── Controller/
│   │   └── SeamlessMediaUploadController.php
│   ├── Form/
│   │   └── SeamlessMediaSettingsForm.php
│   ├── Service/
│   │   ├── MediaTypeDetector.php
│   │   └── MediaEntityCreator.php
│   └── EventSubscriber/
│       └── SeamlessMediaEventSubscriber.php (optional: hook into media creation)
└── templates/
    └── seamless-media-widget.html.twig
```

### Component Descriptions

#### `SeamlessMediaWidget` (Field Widget Plugin)
- Extends `WidgetBase`.
- Implements `formElement()` to render the Dropzone area and existing media display.
- Implements `massageFormValues()` to convert uploaded media IDs into entity reference values.
- Settings: `allowed_extensions`, `max_filesize`, `show_preview`.
- Attaches the `seamless_media/widget` library (Dropzone.js + module JS + CSS).
- Passes configuration to JS via `drupalSettings`.

#### `SeamlessMediaUploadController` (Route Controller)
- Route: `/seamless-media/upload` (POST).
- Validates CSRF token, file extension, file size, user permissions.
- Delegates to `MediaTypeDetector` for type detection.
- Delegates to `MediaEntityCreator` for entity creation.
- Returns `JsonResponse` with `{ mid, preview_html }` on success or `{ error }` on failure.

#### `MediaTypeDetector` (Service)
- Maps file extension → media bundle machine name using module configuration.
- Falls back to MIME type inspection if extension is ambiguous.
- Returns the media type machine name or `NULL` if no mapping exists.
- Validates that the returned media type bundle exists on the site.

#### `MediaEntityCreator` (Service)
- Creates a media entity of the given type with the given file.
- Resolves the source field name from the media type's source plugin.
- Sets the media entity name from the filename.
- Sets `status = 1` (published).
- Returns the saved media entity or throws an exception.

#### `SeamlessMediaSettingsForm` (Config Form)
- Extends `ConfigFormBase`.
- Provides the extension → media type mapping UI.
- Validates that entered media type machine names exist.
- Validates that entered extensions are valid file extensions.

### Data Flow

```
[User drops file]
       │
       ▼
[Dropzone.js] ──POST (multipart/form-data)──▶ [/seamless-media/upload]
       │                                            │
       │                                    [CSRF validation]
       │                                            │
       │                                    [Extension/MIME check]
       │                                            │
       │                                    [MediaTypeDetector::detect()]
       │                                            │
       │                               ┌──── [No match?]──── error JSON
       │                               │                │
       │                               ▼                ▼
       │                        [MediaEntityCreator   [Dropzone shows
       │                         ::create()]          error message]
       │                               │
       │                        [Media entity saved]
       │                               │
       │                        [JSON: {mid, preview_html}]
       │                               │
       ▼                               ▼
[Dropzone.js renders preview] ◀─── AJAX response
       │
       ▼
[Widget adds mid to hidden input]
       │
       ▼
[User saves parent entity form]
       │
       ▼
[Widget::massageFormValues() converts to entity reference]
```

### Drupal Form API Integration

1. **Widget Form Element:** The widget renders a container (`#type => 'container'`) with:
   - A hidden `<input>` array to store media entity IDs (`field_name[0][target_id]`, etc.).
   - A Dropzone `<div>` with the `dropzone` class and `data-*` attributes for configuration.
   - A rendered list of existing media items with remove buttons.

2. **AJAX Removal:** The "Remove" button on existing items uses `#ajax` to remove the item from form state without a full page reload.

3. **Form State:** On form submit, `massageFormValues()` reads the media IDs from the hidden inputs and formats them as entity reference values (`[{target_id: 42}, {target_id: 43}]`).

4. **Validation:** The widget attaches form-level validation that confirms all referenced media IDs exist and are of allowed types for the field.

---

## Database Schema

The module does **not** create any custom database tables. It uses:
- Drupal core's `media` entity and `file` entity storage.
- Drupal core's `entity_reference` field storage for the parent field.
- Drupal's `config` table for `seamless_media.settings`.

### Configuration Schema (`config/schema/seamless_media.schema.yml`)

```yaml
seamless_media.settings:
  type: config_object
  label: 'Seamless Media settings'
  mapping:
    extension_mapping:
      type: sequence
      label: 'Extension to media type mapping'
      sequence:
        type: mapping
        mapping:
          extension:
            type: string
            label: 'File extension'
          media_type:
            type: string
            label: 'Media type machine name'
    default_destination:
      type: string
      label: 'Default upload destination scheme'
      default: 'public://'
    allow_field_overrides:
      type: boolean
      label: 'Allow per-field extension overrides'
      default: true
```

### Default Configuration (`config/install/seamless_media.settings.yml`)

```yaml
extension_mapping:
  - extension: 'pdf'
    media_type: 'document'
  - extension: 'doc'
    media_type: 'document'
  - extension: 'docx'
    media_type: 'document'
  - extension: 'txt'
    media_type: 'document'
  - extension: 'rtf'
    media_type: 'document'
  - extension: 'jpg'
    media_type: 'image'
  - extension: 'jpeg'
    media_type: 'image'
  - extension: 'png'
    media_type: 'image'
  - extension: 'gif'
    media_type: 'image'
  - extension: 'webp'
    media_type: 'image'
  - extension: 'svg'
    media_type: 'image'
  - extension: 'mp4'
    media_type: 'video'
  - extension: 'webm'
    media_type: 'video'
  - extension: 'mov'
    media_type: 'video'
  - extension: 'avi'
    media_type: 'video'
  - extension: 'mp3'
    media_type: 'audio'
  - extension: 'wav'
    media_type: 'audio'
  - extension: 'ogg'
    media_type: 'audio'
  - extension: 'aac'
    media_type: 'audio'
default_destination: 'public://'
allow_field_overrides: true
```

---

## API Specifications

### Upload Endpoint

**Route:** `seamless_media.upload`  
**Path:** `/seamless-media/upload`  
**Method:** `POST`  
**Content-Type:** `multipart/form-data`  
**Permission:** `upload media via seamless media widget`

#### Request Parameters

| Parameter | Type | Required | Description |
|-----------|------|----------|-------------|
| `file` | File | Yes | The uploaded file |
| `form_build_id` | String | Yes | Drupal form build ID for CSRF/validation |
| `field_name` | String | Yes | The field machine name on the parent entity |
| `entity_type` | String | Yes | The parent entity type (e.g., `node`) |
| `bundle` | String | Yes | The parent bundle (e.g., `article`) |

#### Success Response (200)

```json
{
  "mid": 42,
  "media_type": "image",
  "filename": "photo.jpg",
  "preview_html": "<div class=\"seamless-media-preview\">...</div>"
}
```

#### Error Responses

| Status | Condition | Body |
|--------|-----------|------|
| 403 | Missing/invalid CSRF token | `{"error": "Security token invalid. Please refresh the page."}` |
| 403 | User lacks permission | `{"error": "You do not have permission to upload media."}` |
| 422 | Unsupported file extension | `{"error": "The file type 'exe' is not supported. Supported types: pdf, doc, docx, txt, rtf, jpg, jpeg, png, gif, webp, svg, mp4, webm, mov, avi, mp3, wav, ogg, aac."}` |
| 422 | File too large | `{"error": "The file 'video.mp4' exceeds the maximum upload size of 50 MB."}` |
| 422 | Media type bundle missing | `{"error": "No media type 'audio' exists on this site. Contact your administrator."}` |
| 500 | Unexpected server error | `{"error": "An error occurred while uploading 'photo.jpg'. Please try again."}` |

### JavaScript API (`drupalSettings.seamless_media`)

The widget passes configuration to the frontend via `drupalSettings`:

```json
{
  "seamless_media": {
    "upload_url": "/seamless-media/upload",
    "max_filesize": 52428800,
    "allowed_extensions": ["jpg", "jpeg", "png", "gif", "webp", "svg", "mp4", "webm", "mov", "avi", "mp3", "wav", "ogg", "aac", "pdf", "doc", "docx", "txt", "rtf"],
    "max_files": null,
    "existing_media": [
      {"mid": 12, "media_type": "image", "label": "Photo", "preview": "<markup>"},
      {"mid": 14, "media_type": "document", "label": "Report.pdf", "preview": "<markup>"}
    ],
    "form_build_id": "abc123",
    "field_name": "field_media",
    "entity_type": "node",
    "bundle": "article",
    "thumbnail_styles": {
      "image": "medium",
      "document": "icon",
      "video": "media_thumbnail",
      "audio": "icon"
    }
  }
}
```

---

## Acceptance Criteria

### AC-1: Dropzone Renders on Form
- [ ] When the Seamless Media widget is selected for a media reference field, the form displays a Dropzone.js drag-and-drop area.
- [ ] The Dropzone area has placeholder text "Drop files here or click to upload."
- [ ] Clicking the Dropzone area opens the native file browser.
- [ ] Dragging a file over the Dropzone area shows a visual highlight state.

### AC-2: Single File Upload Creates Media Entity
- [ ] Dragging a `.jpg` file onto the Dropzone uploads the file and creates an `image` media entity.
- [ ] Dragging a `.pdf` file onto the Dropzone uploads the file and creates a `document` media entity.
- [ ] Dragging an `.mp4` file onto the Dropzone uploads the file and creates a `video` media entity.
- [ ] Dragging an `.mp3` file onto the Dropzone uploads the file and creates an `audio` media entity.
- [ ] The created media entity has the uploaded file in its source field.
- [ ] The created media entity has a name derived from the filename.
- [ ] The created media entity is published.

### AC-3: Field Value Updates After Upload
- [ ] After a successful upload, the media entity ID is added to the field's hidden input.
- [ ] When the parent form is saved, the media entity is correctly referenced by the field.
- [ ] The uploaded file appears as a preview card in the widget area.

### AC-4: Unsupported File Type Error
- [ ] Uploading a file with an unsupported extension (e.g., `.exe`, `.zip`) shows an inline error in the Dropzone preview.
- [ ] The error message lists the allowed file extensions.
- [ ] The failed file does NOT create a media entity or file entity.

### AC-5: File Size Validation
- [ ] Uploading a file that exceeds the configured maximum shows an inline error.
- [ ] The error message includes the maximum file size.
- [ ] The failed file does NOT create a media entity or file entity.

### AC-6: Missing Media Type Error
- [ ] If the mapped media type (e.g., `audio`) does not exist as a bundle on the site, the upload returns an error.
- [ ] The error message states that the media type is missing and suggests contacting the administrator.

### AC-7: Multiple File Upload
- [ ] Dragging multiple files at once uploads each file and creates a media entity for each.
- [ ] Each file appears as a separate preview card in the widget.
- [ ] Each file's media ID is added to the field's hidden input array.

### AC-8: Remove Media Item
- [ ] Each attached media item (existing or newly uploaded) has a "Remove" button.
- [ ] Clicking "Remove" removes the item from the widget display and the hidden input.
- [ ] Removal does NOT delete the media entity from the database.
- [ ] Removal does NOT require a page reload.

### AC-9: Existing Media Display
- [ ] When editing a node with existing media references, the widget displays all currently attached media items.
- [ ] Each existing item shows a preview (thumbnail, icon, etc.) and the media label.

### AC-10: Admin Configuration
- [ ] The configuration form at `/admin/config/media/seamless-media` allows editing the extension → media type mapping.
- [ ] Saving the configuration updates the stored settings.
- [ ] The configuration is exportable via Drupal's config management.
- [ ] The form validates that entered media type machine names exist.
- [ ] The form validates that entered extensions are non-empty, lowercase alphanumeric strings.

### AC-11: Permissions
- [ ] A user without the `use seamless media widget` permission does not see the Dropzone widget (falls back to default widget or access denied).
- [ ] A user without the `upload media via seamless media widget` permission receives a 403 error on the upload endpoint.
- [ ] A user without `create {type} media` permission receives an error when uploading a file of that type.
- [ ] Only users with `administer seamless media settings` can access the configuration form.

### AC-12: Cross-Site Request Forgery Protection
- [ ] The upload endpoint validates the CSRF/Drupal form token.
- [ ] A request with an invalid or missing token is rejected with 403.

### AC-13: Drupal Version Compatibility
- [ ] The module installs and activates on Drupal 9.x without errors.
- [ ] The module installs and activates on Drupal 10.x without errors.
- [ ] The module installs and activates on Drupal 11.x without errors.
- [ ] No deprecated API usage triggers warnings on any supported version.

### AC-14: Accessibility
- [ ] The Dropzone area is keyboard-focusable and activatable via Enter key.
- [ ] The Dropzone area has an `aria-label` attribute (e.g., "Media upload area").
- [ ] Error messages are announced to screen readers.
- [ ] Preview thumbnails have appropriate alt text.

### AC-15: Upload Progress
- [ ] During upload, the Dropzone shows a progress bar for each file.
- [ ] A failed upload shows a clear visual indicator (red border/error icon).

---

## Edge Cases

| Edge Case | Expected Behavior |
|-----------|-------------------|
| No media types exist on the site | The widget displays a message: "No media types are configured on this site. Contact your administrator." The Dropzone is disabled. |
| A mapped media type bundle is deleted after configuration | The upload returns an error: "No media type '{type}' exists on this site." The admin configuration form shows a warning for invalid mappings. |
| Two media bundles use the same source field and accept the same extension | The first match in the extension mapping list wins. Admin can reorder to change priority. |
| File extension is uppercase (e.g., `.JPG`) | The module lowercases the extension before matching. |
| File has no extension | The module falls back to MIME type detection. If MIME type also fails, returns unsupported file type error. |
| File has a double extension (e.g., `file.txt.pdf`) | The module matches on the last extension (`.pdf`). |
| User uploads to a cardinality-1 field that already has a value | The existing value is replaced by the new upload. A confirmation prompt is shown via JavaScript before replacing. |
| User uploads more files than the field's maximum cardinality | Dropzone disables further uploads and shows: "Maximum number of items reached." |
| Upload endpoint receives a request with no file | Returns 422: "No file was uploaded." |
| Network interruption during upload | Dropzone's built-in retry mechanism handles this. If retries fail, the error state is shown. |
| Concurrent uploads to the same field | Each upload is handled independently. Race conditions on form state are avoided because each upload response independently appends its media ID to the DOM. |
| File with a valid extension but malicious content (e.g., SVG with embedded script) | The module relies on Drupal core's file sanitization. For SVG specifically, the module SHOULD integrate with the `svg_sanitizer` service if available, or document that administrators should install `svg_sanitizer` module for SVG security. |
| User cancels the parent form after uploading | Uploaded media entities remain in the database as "orphaned" media (published, not referenced). This matches Drupal core behavior. A future enhancement could add cleanup via `hook_cron()`. |

---

## Dependencies

| Dependency | Type | Version | Notes |
|------------|------|---------|-------|
| Drupal Core | Platform | 9.x, 10.x, 11.x | Required. Uses media, file, system, user modules. |
| Media module | Drupal Core | Match core version | Required. Provides media entity type. |
| Dropzone.js | Third-party library | 5.x+ | Required. Drag-and-drop file upload UI. Should be declared as a Composer dependency (`npm-asset/dropzone` or similar). |
| PHP | Runtime | 8.0+ | Required. Drupal 9+ requires PHP 7.4+, but Drupal 10+ requires 8.1+. Target 8.0+ minimum for broad compatibility. |

---

## Implementation Phases

### Phase 1 — Core Widget & Upload (MVP)
**Target:** Basic functional widget with single-file upload and auto-detection.

- Set up module scaffolding (`.info.yml`, `.module`, `.libraries.yml`, `.routing.yml`, `.permissions.yml`).
- Implement `SeamlessMediaWidget` field widget plugin.
- Implement `SeamlessMediaUploadController` with POST endpoint.
- Implement `MediaTypeDetector` service with default mapping.
- Implement `MediaEntityCreator` service.
- Integrate Dropzone.js via library definition.
- Implement `seamless-media-widget.js` with Dropzone initialization and AJAX upload.
- Implement `seamless-media-widget.css` for basic styling.
- Implement `seamless-media-widget.html.twig` template.
- Write default configuration in `config/install/`.
- Basic error handling (unsupported file, file too large, CSRF).

**Acceptance:** AC-1, AC-2, AC-3, AC-4, AC-5, AC-12 pass.

### Phase 2 — Multi-File, Removal, Existing Display
**Target:** Full widget UX including multi-file, existing media display, and removal.

- Add multiple file upload support in Dropzone configuration.
- Implement existing media display on form load (previews + labels).
- Implement AJAX remove button for existing and newly uploaded items.
- Implement `massageFormValues()` for entity reference format.
- Handle field cardinality limits in Dropzone (max files).
- Handle cardinality-1 replacement with confirmation prompt.

**Acceptance:** AC-7, AC-8, AC-9 pass.

### Phase 3 — Configuration & Permissions
**Target:** Admin configuration form and granular permission control.

- Implement `SeamlessMediaSettingsForm` at `/admin/config/media/seamless-media`.
- Add configuration schema (`seamless_media.schema.yml`).
- Add menu link for settings form.
- Implement per-bundle `create` permission checks in upload controller.
- Add `use seamless media widget` permission check in widget rendering.
- Add `administer seamless media settings` permission check on config form.
- Validate configuration form inputs (existing media types, valid extensions).
- Make configuration exportable.

**Acceptance:** AC-10, AC-11 pass.

### Phase 4 — Polish, Accessibility, & Edge Cases
**Target:** Production-ready quality.

- Add ARIA labels and keyboard navigation to Dropzone.
- Add screen reader announcements for errors and successes.
- Handle uppercase extensions, no-extension files, double extensions.
- Add admin warning for mappings pointing to nonexistent media types.
- Disable widget when no media types exist.
- Add SVG security documentation/integration.
- Handle network interruption / retry UX.
- Browser testing across Chrome, Firefox, Safari, Edge.
- PHPCS and ESLint passes.
- Write automated tests (PHPUnit kernel tests for services, Behat/Mink tests for widget).

**Acceptance:** AC-6, AC-13, AC-14, AC-15 pass. All edge cases handled.

### Phase 5 — Optional Enhancements (Future)
- Orphaned media cleanup via `hook_cron()`.
- Media entity field editing inline (expand beyond name/source field).
- Drag-and-drop reordering of media items in the widget.
- Integration with media library for reusing existing media.
- Image crop/rotate widget after upload.
- Upload progress bar tied to actual server-side progress (requires PHP upload progress extension).
- Configurable thumbnail image style per media type.

---

## Notes

- **SVG Security:** SVG files can contain embedded JavaScript. The module SHOULD document that site administrators install the `svg_sanitizer` module or equivalent. The module SHOULD NOT attempt to sanitize SVGs itself — that is outside its scope.
- **Orphaned Media:** When a user uploads files via this widget but never saves the parent entity, the created media entities remain in the database as "orphaned" items. This matches Drupal core's behavior for the standard media widget. A `hook_cron()` implementation to clean up orphaned media is deferred to Phase 5.
- **Media Type Source Fields:** The module resolves each media type's source field dynamically. This means it works with any media type, including custom bundles, as long as the media type uses a standard file/image source field.
- **Dropzone.js Library Delivery:** The preferred approach is to declare Dropzone.js as a Composer dependency using `npm-asset/dropzone` via `composer/installers` and `oomphinc/composer-installers-extender`. If that's not feasible, the module SHOULD support loading Dropzone.js from the `libraries/` directory (similar to how the Colorbox module works).
- **No Custom Database Tables:** The module intentionally avoids custom tables. All data is stored in Drupal core's entity and config systems. This simplifies maintenance and ensures config-export compatibility.