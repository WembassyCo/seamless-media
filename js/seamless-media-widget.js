/**
 * @file
 * Seamless Media widget — Dropzone.js integration.
 *
 * Initializes Dropzone.js on configured containers and handles file upload,
 * media creation, and preview rendering via the Drupal AJAX endpoint.
 */

(function (Drupal, drupalSettings, once, Dropzone) {
  'use strict';

  /**
   * Attaches the Seamless Media widget behavior.
   *
   * @param {HTMLElement} context
   *   The DOM context.
   */
  Drupal.behaviors.seamlessMediaWidget = {
    attach: function attach(context) {
      once('seamless-media', '[data-seamless-media]', context).forEach(function (element) {
        initWidget(element);
      });

      // Also handle existing media remove buttons.
      once('seamless-media-remove', '.seamless-media-remove-btn', context).forEach(function (btn) {
        btn.addEventListener('click', function (e) {
          e.preventDefault();
          e.stopPropagation();
          removeMediaItem(btn);
        });
      });
    },

    detach: function detach(context, settings, trigger) {
      if (trigger === 'unload') {
        once.remove('seamless-media', '[data-seamless-media]', context).forEach(function (element) {
          if (element._seamlessMediaDropzone) {
            element._seamlessMediaDropzone.destroy();
            element._seamlessMediaDropzone = null;
          }
        });
      }
    }
  };

  /**
   * Finds the widget settings for a given element.
   *
   * @param {HTMLElement} element
   *   The dropzone container element.
   * @return {Object|null}
   *   The settings object or null.
   */
  function getSettings(element) {
    var wrapper = element.closest('.seamless-media-widget-wrapper');
    if (!wrapper) return null;

    var hiddenInput = wrapper.querySelector('.seamless-media-ids');
    if (!hiddenInput) return null;

    var fieldName = hiddenInput.getAttribute('data-seamless-media-field');
    if (!fieldName || !drupalSettings.seamless_media || !drupalSettings.seamless_media[fieldName]) {
      return null;
    }

    return drupalSettings.seamless_media[fieldName];
  }

  /**
   * Initializes the Dropzone widget on an element.
   *
   * @param {HTMLElement} element
   *   The dropzone container element.
   */
  function initWidget(element) {
    var settings = getSettings(element);
    if (!settings) {
      console.error('Seamless Media: No settings found for widget.');
      return;
    }

    // Prevent Dropzone auto-discovery.
    Dropzone.autoDiscover = false;

    // Build accepted file types string.
    var acceptedFiles = '';
    if (settings.allowed_extensions && settings.allowed_extensions.length > 0) {
      acceptedFiles = '.' + settings.allowed_extensions.join(',.');
    }

    // Calculate max files.
    var maxFiles = settings.max_files ? settings.max_files : null;

    // Check existing media count for max files.
    var hiddenInput = element.closest('.seamless-media-widget-wrapper')
      .querySelector('.seamless-media-ids');
    var existingCount = 0;
    if (hiddenInput && hiddenInput.value) {
      existingCount = hiddenInput.value.split(',').filter(function (id) {
        return id.trim() !== '';
      }).length;
    }

    var dropzoneOptions = {
      url: settings.upload_url,
      paramName: 'file',
      maxFilesize: settings.max_filesize ? Math.round(settings.max_filesize / (1024 * 1024)) : 50,
      acceptedFiles: acceptedFiles || null,
      maxFiles: maxFiles ? (maxFiles - existingCount) : null,
      addRemoveLinks: false,
      autoProcessQueue: true,
      parallelUploads: 3,
      uploadMultiple: false,
      headers: {
        'X-CSRF-Token': drupalSettings.seamless_media.csrfToken || ''
      },
      params: {
        'form_build_id': settings.form_build_id,
        'field_name': settings.field_name,
        'entity_type': settings.entity_type,
        'bundle': settings.bundle
      },
      init: function () {
        var dz = this;

        this.on('success', function (file, response) {
          if (response && response.mid) {
            addMediaId(hiddenInput, response.mid);
            addPreviewElement(element, response);
            dz.removeFile(file);

            // Announce to screen readers.
            Drupal.announce(Drupal.t('File "@name" uploaded successfully.', {
              '@name': file.name
            }));

            // Check if max files reached.
            if (maxFiles) {
              var currentCount = getCurrentMediaCount(hiddenInput);
              if (currentCount >= maxFiles) {
                dz.disable();
                var msg = Drupal.t('Maximum number of items reached.');
                var placeholder = element.querySelector('.seamless-media-dropzone-placeholder');
                if (placeholder) {
                  placeholder.textContent = msg;
                }
              }
            }
          }
        });

        this.on('error', function (file, errorMessage) {
          var message = errorMessage;
          if (typeof errorMessage === 'object' && errorMessage.error) {
            message = errorMessage.error;
          }

          // Announce error to screen readers.
          Drupal.announce(Drupal.t('Upload error: @message', {'@message': message}), 'assertive');
        });

        this.on('maxfilesexceeded', function (file) {
          dz.removeFile(file);
          Drupal.announce(Drupal.t('Maximum number of items reached.'), 'assertive');
        });
      }
    };

    var dropzone = new Dropzone(element, dropzoneOptions);
    element._seamlessMediaDropzone = dropzone;
  }

  /**
   * Adds a media ID to the hidden input.
   *
   * @param {HTMLElement} hiddenInput
   *   The hidden input element storing media IDs.
   * @param {number} mid
   *   The media entity ID to add.
   */
  function addMediaId(hiddenInput, mid) {
    var current = hiddenInput.value ? hiddenInput.value.split(',') : [];
    current.push(String(mid));
    hiddenInput.value = current.join(',');
    // Trigger change event for Drupal form state.
    hiddenInput.dispatchEvent(new Event('change', {bubbles: true}));
  }

  /**
   * Removes a media ID from the hidden input.
   *
   * @param {HTMLElement} hiddenInput
   *   The hidden input element storing media IDs.
   * @param {number} mid
   *   The media entity ID to remove.
   */
  function removeMediaId(hiddenInput, mid) {
    var current = hiddenInput.value ? hiddenInput.value.split(',') : [];
    current = current.filter(function (id) {
      return String(id).trim() !== String(mid);
    });
    hiddenInput.value = current.join(',');
    hiddenInput.dispatchEvent(new Event('change', {bubbles: true}));
  }

  /**
   * Gets the current count of media IDs.
   *
   * @param {HTMLElement} hiddenInput
   *   The hidden input element storing media IDs.
   * @return {number}
   *   The number of media IDs.
   */
  function getCurrentMediaCount(hiddenInput) {
    if (!hiddenInput.value || hiddenInput.value.trim() === '') {
      return 0;
    }
    return hiddenInput.value.split(',').filter(function (id) {
      return id.trim() !== '';
    }).length;
  }

  /**
   * Adds a preview element for a newly uploaded media item.
   *
   * @param {HTMLElement} dropzoneElement
   *   The dropzone container element.
   * @param {Object} response
   *   The server response with mid, media_type, filename, preview_html.
   */
  function addPreviewElement(dropzoneElement, response) {
    var wrapper = dropzoneElement.closest('.seamless-media-widget-wrapper');
    var existingContainer = wrapper.querySelector('.seamless-media-existing');
    if (!existingContainer) return;

    var itemDiv = document.createElement('div');
    itemDiv.className = 'seamless-media-item';
    itemDiv.setAttribute('data-media-id', response.mid);

    if (response.preview_html) {
      var previewDiv = document.createElement('div');
      previewDiv.className = 'seamless-media-item-preview';
      previewDiv.innerHTML = response.preview_html;
      itemDiv.appendChild(previewDiv);
    }

    var labelSpan = document.createElement('span');
    labelSpan.className = 'seamless-media-item-label';
    labelSpan.textContent = response.filename || 'Media ' + response.mid;
    itemDiv.appendChild(labelSpan);

    var removeBtn = document.createElement('button');
    removeBtn.type = 'button';
    removeBtn.className = 'seamless-media-remove-btn';
    removeBtn.setAttribute('data-media-id', response.mid);
    removeBtn.textContent = Drupal.t('Remove');
    removeBtn.addEventListener('click', function (e) {
      e.preventDefault();
      e.stopPropagation();
      removeMediaItem(removeBtn);
    });
    itemDiv.appendChild(removeBtn);

    existingContainer.appendChild(itemDiv);
  }

  /**
   * Removes a media item from the display and the hidden input.
   *
   * @param {HTMLElement} button
   *   The remove button that was clicked.
   */
  function removeMediaItem(button) {
    var mid = button.getAttribute('data-media-id');
    var wrapper = button.closest('.seamless-media-widget-wrapper');
    if (!wrapper) return;

    var hiddenInput = wrapper.querySelector('.seamless-media-ids');
    if (hiddenInput) {
      removeMediaId(hiddenInput, mid);
    }

    // Remove the item from the DOM.
    var item = button.closest('.seamless-media-item');
    if (item) {
      item.remove();
    }

    // Re-enable dropzone if max files was limiting.
    var dropzoneElement = wrapper.querySelector('[data-seamless-media]');
    if (dropzoneElement && dropzoneElement._seamlessMediaDropzone) {
      var settings = getSettings(dropzoneElement);
      if (settings && settings.max_files) {
        var currentCount = getCurrentMediaCount(hiddenInput);
        if (currentCount < settings.max_files) {
          dropzoneElement._seamlessMediaDropzone.enable();
          var placeholder = dropzoneElement.querySelector('.seamless-media-dropzone-placeholder');
          if (placeholder) {
            placeholder.textContent = Drupal.t('Drop files here or click to upload.');
          }
        }
      }
    }

    Drupal.announce(Drupal.t('Media item removed.'));
  }

})(Drupal, drupalSettings, once, window.Dropzone);