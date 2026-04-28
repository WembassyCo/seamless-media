<?php

declare(strict_types=1);

namespace Drupal\seamless_media\Plugin\Field\FieldWidget;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Field\WidgetBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Url;
use Drupal\seamless_media\Service\MediaTypeDetector;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Plugin implementation of the 'seamless_media_widget' widget.
 *
 * @FieldWidget(
 *   id = "seamless_media_widget",
 *   label = @Translation("Seamless Media Upload"),
 *   description = @Translation("Drag-and-drop media upload with automatic media type detection."),
 *   field_types = {
 *     "entity_reference"
 *   },
 *   multiple_values = TRUE
 * )
 */
class SeamlessMediaWidget extends WidgetBase implements ContainerFactoryPluginInterface {

  /**
   * The media type detector service.
   */
  protected MediaTypeDetector $mediaTypeDetector;

  /**
   * The entity type manager.
   */
  protected EntityTypeManagerInterface $entityTypeManager;

  /**
   * The config factory.
   */
  protected ConfigFactoryInterface $configFactory;

  /**
   * Constructs a SeamlessMediaWidget object.
   */
  public function __construct(
    $plugin_id,
    $plugin_definition,
    FieldDefinitionInterface $field_definition,
    array $settings,
    array $third_party_settings,
    MediaTypeDetector $media_type_detector,
    EntityTypeManagerInterface $entity_type_manager,
    ConfigFactoryInterface $config_factory,
  ) {
    parent::__construct($plugin_id, $plugin_definition, $field_definition, $settings, $third_party_settings);
    $this->mediaTypeDetector = $media_type_detector;
    $this->entityTypeManager = $entity_type_manager;
    $this->configFactory = $config_factory;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    return new static(
      $plugin_id,
      $plugin_definition,
      $configuration['field_definition'],
      $configuration['settings'],
      $configuration['third_party_settings'],
      $container->get('seamless_media.media_type_detector'),
      $container->get('entity_type.manager'),
      $container->get('config.factory'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public static function defaultSettings(): array {
    return [
      'allowed_extensions' => '',
      'max_filesize' => '',
      'show_preview' => TRUE,
    ] + parent::defaultSettings();
  }

  /**
   * {@inheritdoc}
   */
  public function settingsForm(array $form, FormStateInterface $form_state): array {
    $elements = parent::settingsForm($form, $form_state);

    $elements['allowed_extensions'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Allowed file extensions'),
      '#description' => $this->t('A comma-separated list of file extensions. Leave empty to use the global configuration.'),
      '#default_value' => $this->getSetting('allowed_extensions'),
      '#placeholder' => 'jpg, png, pdf',
    ];

    $elements['max_filesize'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Maximum upload size'),
      '#description' => $this->t('Enter a value like <em>512KB</em>, <em>50MB</em>, etc. Leave empty to use the system default.'),
      '#default_value' => $this->getSetting('max_filesize'),
      '#placeholder' => '50MB',
    ];

    $elements['show_preview'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Show media previews'),
      '#description' => $this->t('Display thumbnail/icon previews for uploaded media.'),
      '#default_value' => $this->getSetting('show_preview'),
    ];

    return $elements;
  }

  /**
   * {@inheritdoc}
   */
  public function settingsSummary(): array {
    $summary = [];

    $extensions = $this->getSetting('allowed_extensions');
    if (!empty($extensions)) {
      $summary[] = $this->t('Extensions: @extensions', ['@extensions' => $extensions]);
    }
    else {
      $summary[] = $this->t('Using global extension settings');
    }

    $max_filesize = $this->getSetting('max_filesize');
    if (!empty($max_filesize)) {
      $summary[] = $this->t('Max size: @size', ['@size' => $max_filesize]);
    }

    $summary[] = $this->getSetting('show_preview')
      ? $this->t('Previews enabled')
      : $this->t('Previews disabled');

    return $summary;
  }

  /**
   * {@inheritdoc}
   */
  public function formElement(FieldItemListInterface $items, $delta, array $element, array &$form, FormStateInterface $form_state): array {
    // Only apply to media entity reference fields.
    $target_type = $this->fieldDefinition->getFieldStorageDefinition()->getSetting('target_type');
    if ($target_type !== 'media') {
      return $element;
    }

    $field_name = $this->fieldDefinition->getName();
    $cardinality = $this->fieldDefinition->getFieldStorageDefinition()->getCardinality();
    $max_files = $cardinality === -1 ? NULL : $cardinality;

    // Determine allowed extensions.
    $allowed_extensions = $this->getSetting('allowed_extensions');
    $allow_overrides = $this->configFactory->get('seamless_media.settings')->get('allow_field_overrides') ?? TRUE;

    if (empty($allowed_extensions) || !$allow_overrides) {
      $allowed_extensions_list = $this->mediaTypeDetector->getSupportedExtensions();
    }
    else {
      $allowed_extensions_list = array_map('trim', explode(',', $allowed_extensions));
    }

    // Determine max filesize.
    $max_filesize_bytes = file_upload_max_size();
    $max_filesize_setting = $this->getSetting('max_filesize');
    if (!empty($max_filesize_setting)) {
      $parsed = $this->parseSize($max_filesize_setting);
      if ($parsed > 0 && $parsed < $max_filesize_bytes) {
        $max_filesize_bytes = $parsed;
      }
    }

    // Collect existing media IDs.
    $existing_media = [];
    foreach ($items as $item) {
      if (!empty($item->target_id)) {
        $media = $this->entityTypeManager->getStorage('media')->load($item->target_id);
        if ($media !== NULL) {
          $existing_media[] = [
            'mid' => (int) $media->id(),
            'media_type' => $media->bundle(),
            'label' => $media->label(),
            'preview' => $this->renderMediaPreview($media),
          ];
        }
      }
    }

    // Build the element.
    $element['#type'] = 'container';
    $element['#attributes']['class'][] = 'seamless-media-widget-wrapper';

    // Hidden input to store media IDs.
    $element['media_ids'] = [
      '#type' => 'hidden',
      '#attributes' => [
        'class' => ['seamless-media-ids'],
        'data-seamless-media-field' => $field_name,
      ],
      '#default_value' => implode(',', array_column($existing_media, 'mid')),
    ];

    // Dropzone container.
    $element['dropzone'] = [
      '#type' => 'container',
      '#attributes' => [
        'class' => ['seamless-media-dropzone'],
        'data-seamless-media' => 'true',
        'aria-label' => $this->t('Media upload area'),
        'role' => 'button',
        'tabindex' => '0',
      ],
      '#markup' => '<div class="seamless-media-dropzone-placeholder">' .
        $this->t('Drop files here or click to upload.') . '</div>',
    ];

    // Existing media display container.
    $element['existing'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['seamless-media-existing']],
    ];

    foreach ($existing_media as $media_info) {
      $element['existing']['media_' . $media_info['mid']] = [
        '#type' => 'container',
        '#attributes' => [
          'class' => ['seamless-media-item'],
          'data-media-id' => $media_info['mid'],
        ],
        'preview' => [
          '#markup' => $media_info['preview'],
        ],
        'label' => [
          '#markup' => '<span class="seamless-media-item-label">' .
            htmlspecialchars($media_info['label']) . '</span>',
        ],
        'remove' => [
          '#type' => 'button',
          '#value' => $this->t('Remove'),
          '#name' => 'remove_media_' . $media_info['mid'],
          '#attributes' => [
            'class' => ['seamless-media-remove-btn'],
            'data-media-id' => $media_info['mid'],
          ],
          '#ajax' => [
            'callback' => [static::class, 'removeMediaAjax'],
            'wrapper' => 'edit-' . str_replace('_', '-', $field_name) . '-wrapper',
            'method' => 'replace',
          ],
        ],
      ];
    }

    // Attach library and settings.
    $element['#attached']['library'][] = 'seamless_media/widget';
    $element['#attached']['drupalSettings']['seamless_media'][$field_name] = [
      'upload_url' => Url::fromRoute('seamless_media.upload')->toString(),
      'max_filesize' => $max_filesize_bytes,
      'allowed_extensions' => $allowed_extensions_list,
      'max_files' => $max_files,
      'existing_media' => $existing_media,
      'form_build_id' => $form['#build_id'] ?? '',
      'field_name' => $field_name,
      'entity_type' => $items->getEntity()->getEntityTypeId(),
      'bundle' => $items->getEntity()->bundle(),
      'show_preview' => $this->getSetting('show_preview'),
    ];

    return $element;
  }

  /**
   * {@inheritdoc}
   */
  public function massageFormValues(array $values, array $form, FormStateInterface $form_state): array {
    // Convert the media_ids string into entity reference format.
    $massaged = [];

    if (!isset($values['media_ids'])) {
      return $massaged;
    }

    $ids_string = is_array($values['media_ids']) ? implode(',', $values['media_ids']) : $values['media_ids'];
    if (empty($ids_string)) {
      return $massaged;
    }

    $ids = array_filter(explode(',', (string) $ids_string), 'is_numeric');
    foreach ($ids as $id) {
      $massaged[] = ['target_id' => (int) $id];
    }

    return $massaged;
  }

  /**
   * AJAX callback for removing a media item.
   */
  public static function removeMediaAjax(array $form, FormStateInterface $form_state): array {
    $trigger = $form_state->getTriggeringElement();
    // Return the rebuilt widget element.
    $parents = array_slice($trigger['#array_parents'], 0, -2);
    return NestedArray::getValue($form, $parents);
  }

  /**
   * Renders a media preview.
   *
   * @param \Drupal\media\MediaInterface $media
   *   The media entity.
   *
   * @return string
   *   Rendered preview markup.
   */
  protected function renderMediaPreview($media): string {
    try {
      $view_builder = $this->entityTypeManager->getViewBuilder('media');
      $preview = $view_builder->view($media, 'seamless_media_preview');
      return (string) \Drupal::service('renderer')->render($preview);
    }
    catch (\Exception) {
      return '<div class="seamless-media-preview-icon">' . htmlspecialchars($media->label() ?? '') . '</div>';
    }
  }

  /**
   * Parses a human-readable file size string to bytes.
   *
   * @param string $size
   *   A size string like "50MB" or "512KB".
   *
   * @return int
   *   The size in bytes, or 0 on failure.
   */
  protected function parseSize(string $size): int {
    $size = trim($size);
    if ($size === '') {
      return 0;
    }
    // Use Drupal's component_sizes filter or manual parsing.
    $suffix = strtoupper(substr($size, -2));
    $value = (float) rtrim($size, 'KMkMmBbGg');

    $multipliers = [
      'KB' => 1024,
      'MB' => 1024 * 1024,
      'GB' => 1024 * 1024 * 1024,
    ];

    return (int) ($value * ($multipliers[$suffix] ?? 1));
  }

}