<?php

declare(strict_types=1);

namespace Drupal\seamless_media\Form;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\seamless_media\Service\MediaTypeDetector;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Configuration form for Seamless Media settings.
 */
class SeamlessMediaSettingsForm extends ConfigFormBase {

  /**
   * The entity type manager.
   */
  protected EntityTypeManagerInterface $entityTypeManager;

  /**
   * The media type detector.
   */
  protected MediaTypeDetector $mediaTypeDetector;

  /**
   * Constructs a SeamlessMediaSettingsForm object.
   */
  public function __construct(
    ConfigFactoryInterface $config_factory,
    EntityTypeManagerInterface $entity_type_manager,
    MediaTypeDetector $media_type_detector,
  ) {
    parent::__construct($config_factory);
    $this->entityTypeManager = $entity_type_manager;
    $this->mediaTypeDetector = $media_type_detector;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('config.factory'),
      $container->get('entity_type.manager'),
      $container->get('seamless_media.media_type_detector'),
    );
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames(): array {
    return ['seamless_media.settings'];
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'seamless_media_settings_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $config = $this->config('seamless_media.settings');
    $mapping = $config->get('extension_mapping') ?? $this->mediaTypeDetector->defaultMapping();

    // Get available media types for validation.
    $media_types = $this->entityTypeManager->getStorage('media_type')->loadMultiple();
    $media_type_options = [];
    foreach ($media_types as $type) {
      $media_type_options[$type->id()] = $type->label();
    }

    $form['extension_mapping'] = [
      '#type' => 'table',
      '#header' => [
        $this->t('File Extension'),
        $this->t('Media Type'),
        $this->t('Status'),
        $this->t('Weight'),
      ],
      '#tabledrag' => [
        [
          'action' => 'order',
          'relationship' => 'sibling',
          'group' => 'extension-mapping-weight',
        ],
      ],
      '#title' => $this->t('Extension to Media Type Mapping'),
      '#description' => $this->t('Map file extensions to media type bundles. The first matching media type wins when multiple bundles accept the same extension.'),
      '#prefix' => '<div id="extension-mapping-wrapper">',
      '#suffix' => '</div>',
    ];

    $weight = 0;
    foreach ($mapping as $extension => $media_type) {
      $bundle_exists = isset($media_type_options[$media_type]);
      $form['extension_mapping'][$extension] = [
        '#attributes' => ['class' => ['draggable']],
        'extension' => [
          '#type' => 'textfield',
          '#default_value' => $extension,
          '#size' => 12,
          '#attributes' => ['class' => ['extension-field']],
        ],
        'media_type' => [
          '#type' => 'select',
          '#default_value' => $media_type,
          '#options' => $media_type_options,
          '#empty_value' => '',
          '#empty_option' => $this->t('- Select -'),
        ],
        'status' => [
          '#markup' => $bundle_exists
            ? '<span class="marker--ok">' . $this->t('Valid') . '</span>'
            : '<span class="marker--error">' . $this->t('Bundle missing') . '</span>',
        ],
        'weight' => [
          '#type' => 'weight',
          '#default_value' => $weight++,
          '#attributes' => ['class' => ['extension-mapping-weight']],
        ],
      ];
    }

    $form['add_mapping'] = [
      '#type' => 'details',
      '#title' => $this->t('Add new mapping'),
      '#open' => FALSE,
    ];

    $form['add_mapping']['new_extension'] = [
      '#type' => 'textfield',
      '#title' => $this->t('File extension'),
      '#description' => $this->t('Enter a lowercase file extension without a dot (e.g., "pdf").'),
      '#size' => 12,
    ];

    $form['add_mapping']['new_media_type'] = [
      '#type' => 'select',
      '#title' => $this->t('Media type'),
      '#options' => $media_type_options,
      '#empty_value' => '',
      '#empty_option' => $this->t('- Select -'),
    ];

    $form['add_mapping']['add'] = [
      '#type' => 'submit',
      '#value' => $this->t('Add mapping'),
      '#submit' => ['::addMapping'],
      '#ajax' => [
        'callback' => '::addMappingAjax',
        'wrapper' => 'extension-mapping-wrapper',
      ],
    ];

    $form['default_destination'] = [
      '#type' => 'radios',
      '#title' => $this->t('Default upload destination'),
      '#description' => $this->t('The file system scheme where uploaded files will be stored.'),
      '#default_value' => $config->get('default_destination') ?? 'public://',
      '#options' => [
        'public://' => $this->t('Public files'),
        'private://' => $this->t('Private files'),
      ],
    ];

    $form['allow_field_overrides'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Allow per-field extension overrides'),
      '#description' => $this->t('Allow widget settings to override the global extension list on a per-field basis.'),
      '#default_value' => $config->get('allow_field_overrides') ?? TRUE,
    ];

    return parent::buildForm($form, $form_state);
  }

  /**
   * AJAX callback for adding a new mapping row.
   */
  public function addMappingAjax(array &$form, FormStateInterface $form_state): array {
    return $form['extension_mapping'];
  }

  /**
   * Submit handler for adding a new mapping row.
   */
  public function addMapping(array &$form, FormStateInterface $form_state): void {
    $extension = strtolower(trim($form_state->getValue('new_extension') ?? ''));
    $media_type = $form_state->getValue('new_media_type') ?? '';

    if (empty($extension) || empty($media_type)) {
      $this->messenger()->addError($this->t('Both extension and media type are required.'));
      return;
    }

    if (!preg_match('/^[a-z0-9]+$/', $extension)) {
      $this->messenger()->addError($this->t('Extension must be a lowercase alphanumeric string.'));
      return;
    }

    $mapping = $form_state->getValue('extension_mapping') ?? [];
    $mapping[$extension] = [
      'extension' => $extension,
      'media_type' => $media_type,
    ];

    $form_state->setValue('extension_mapping', $mapping);
    $form_state->setRebuild();
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    parent::validateForm($form, $form_state);

    $mapping = $form_state->getValue('extension_mapping') ?? [];
    $seen = [];

    foreach ($mapping as $key => $row) {
      $extension = strtolower(trim($row['extension'] ?? ''));
      $media_type = $row['media_type'] ?? '';

      if (empty($extension)) {
        $form_state->setErrorByName("extension_mapping][{$key}][extension", $this->t('Extension cannot be empty.'));
        continue;
      }

      if (!preg_match('/^[a-z0-9]+$/', $extension)) {
        $form_state->setErrorByName("extension_mapping][{$key}][extension", $this->t('Extension must be a lowercase alphanumeric string.'));
      }

      if (empty($media_type)) {
        $form_state->setErrorByName("extension_mapping][{$key}][media_type", $this->t('Media type is required for extension @ext.', ['@ext' => $extension]));
      }
      elseif (!$this->mediaTypeDetector->mediaTypeExists($media_type)) {
        $form_state->setErrorByName("extension_mapping][{$key}][media_type", $this->t('Media type @type does not exist.', ['@type' => $media_type]));
      }

      if (isset($seen[$extension])) {
        $form_state->setErrorByName("extension_mapping][{$key}][extension", $this->t('Duplicate extension @ext.', ['@ext' => $extension]));
      }
      $seen[$extension] = TRUE;
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $mapping_rows = $form_state->getValue('extension_mapping') ?? [];
    $extension_mapping = [];

    // Sort by weight.
    usort($mapping_rows, function ($a, $b) {
      return ($a['weight'] ?? 0) <=> ($b['weight'] ?? 0);
    });

    foreach ($mapping_rows as $row) {
      $extension = strtolower(trim($row['extension'] ?? ''));
      $media_type = $row['media_type'] ?? '';
      if (!empty($extension) && !empty($media_type)) {
        $extension_mapping[$extension] = $media_type;
      }
    }

    $this->config('seamless_media.settings')
      ->set('extension_mapping', $extension_mapping)
      ->set('default_destination', $form_state->getValue('default_destination'))
      ->set('allow_field_overrides', $form_state->getValue('allow_field_overrides'))
      ->save();

    parent::submitForm($form, $form_state);
  }

}