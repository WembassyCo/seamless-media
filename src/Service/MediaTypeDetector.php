<?php

declare(strict_types=1);

namespace Drupal\seamless_media\Service;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Symfony\Component\Mime\MimeTypeGuesserInterface;

/**
 * Service for detecting the appropriate media type from a file extension/MIME.
 */
class MediaTypeDetector {

  /**
   * The config factory.
   */
  protected ConfigFactoryInterface $configFactory;

  /**
   * The entity type manager.
   */
  protected EntityTypeManagerInterface $entityTypeManager;

  /**
   * The MIME type guesser.
   */
  protected MimeTypeGuesserInterface $mimeTypeGuesser;

  /**
   * Constructs a MediaTypeDetector object.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $config_factory
   *   The config factory.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entity_type_manager
   *   The entity type manager.
   * @param \Symfony\Component\Mime\MimeTypeGuesserInterface $mime_type_guesser
   *   The MIME type guesser.
   */
  public function __construct(
    ConfigFactoryInterface $config_factory,
    EntityTypeManagerInterface $entity_type_manager,
    MimeTypeGuesserInterface $mime_type_guesser,
  ) {
    $this->configFactory = $config_factory;
    $this->entityTypeManager = $entity_type_manager;
    $this->mimeTypeGuesser = $mime_type_guesser;
  }

  /**
   * Detects the media type machine name for a given file.
   *
   * @param string $filename
   *   The filename (with extension).
   *
   * @return string|null
   *   The media type machine name, or NULL if no mapping exists.
   */
  public function detect(string $filename): ?string {
    $extension = $this->extractExtension($filename);
    if ($extension === '') {
      // Fallback to MIME type detection.
      return $this->detectFromMimeType($filename);
    }

    $mapping = $this->getExtensionMapping();
    $media_type = $mapping[$extension] ?? NULL;

    if ($media_type !== NULL && $this->mediaTypeExists($media_type)) {
      return $media_type;
    }

    // If the mapped media type doesn't exist, try MIME fallback.
    if ($media_type !== NULL && !$this->mediaTypeExists($media_type)) {
      return $this->detectFromMimeType($filename);
    }

    return NULL;
  }

  /**
   * Gets the configured extension-to-media-type mapping.
   *
   * @return array<string, string>
   *   Associative array of extension => media_type.
   */
  public function getExtensionMapping(): array {
    $config = $this->configFactory->get('seamless_media.settings');
    $mapping = $config->get('extension_mapping');

    if (!is_array($mapping)) {
      return $this->defaultMapping();
    }

    return $mapping;
  }

  /**
   * Returns the default extension mapping.
   *
   * @return array<string, string>
   *   Default extension => media_type mapping.
   */
  public function defaultMapping(): array {
    return [
      'pdf' => 'document',
      'doc' => 'document',
      'docx' => 'document',
      'txt' => 'document',
      'rtf' => 'document',
      'jpg' => 'image',
      'jpeg' => 'image',
      'png' => 'image',
      'gif' => 'image',
      'webp' => 'image',
      'svg' => 'image',
      'mp4' => 'video',
      'webm' => 'video',
      'mov' => 'video',
      'avi' => 'video',
      'mp3' => 'audio',
      'wav' => 'audio',
      'ogg' => 'audio',
      'aac' => 'audio',
    ];
  }

  /**
   * Returns all supported file extensions from the current mapping.
   *
   * @return string[]
   *   Array of supported file extensions (lowercase, no dots).
   */
  public function getSupportedExtensions(): array {
    return array_keys($this->getExtensionMapping());
  }

  /**
   * Checks if a file extension is supported.
   *
   * @param string $extension
   *   The file extension (without dot, case-insensitive).
   *
   * @return bool
   *   TRUE if the extension is in the configured mapping.
   */
  public function isExtensionSupported(string $extension): bool {
    $mapping = $this->getExtensionMapping();
    return isset($mapping[strtolower($extension)]);
  }

  /**
   * Extracts the last extension from a filename.
   *
   * @param string $filename
   *   The filename.
   *
   * @return string
   *   The lowercase extension without dot, or empty string.
   */
  protected function extractExtension(string $filename): string {
    $basename = basename($filename);
    $pos = strrpos($basename, '.');
    if ($pos === FALSE || $pos === 0) {
      return '';
    }
    return strtolower(substr($basename, $pos + 1));
  }

  /**
   * Attempts to detect media type from MIME type.
   *
   * @param string $filename
   *   The filename.
   *
   * @return string|null
   *   The media type machine name, or NULL.
   */
  protected function detectFromMimeType(string $filename): ?string {
    $mime_type = $this->mimeTypeGuesser->guessMimeType($filename);
    if ($mime_type === NULL || $mime_type === '') {
      return NULL;
    }

    // Map MIME type categories to media types.
    $mime_mapping = [
      'image' => 'image',
      'video' => 'video',
      'audio' => 'audio',
      'application/pdf' => 'document',
      'application/msword' => 'document',
      'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'document',
      'text/plain' => 'document',
      'application/rtf' => 'document',
    ];

    // Check exact MIME type first.
    if (isset($mime_mapping[$mime_type])) {
      $media_type = $mime_mapping[$mime_type];
      if ($this->mediaTypeExists($media_type)) {
        return $media_type;
      }
    }

    // Check MIME type category.
    $category = explode('/', $mime_type)[0] ?? '';
    if (isset($mime_mapping[$category])) {
      $media_type = $mime_mapping[$category];
      if ($this->mediaTypeExists($media_type)) {
        return $media_type;
      }
    }

    return NULL;
  }

  /**
   * Checks if a media type bundle exists on the site.
   *
   * @param string $media_type
   *   The media type machine name.
   *
   * @return bool
   *   TRUE if the media type exists.
   */
  public function mediaTypeExists(string $media_type): bool {
    try {
      return $this->entityTypeManager
        ->getStorage('media_type')
        ->load($media_type) !== NULL;
    }
    catch (\Exception) {
      return FALSE;
    }
  }

}