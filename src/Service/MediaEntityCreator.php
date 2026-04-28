<?php

declare(strict_types=1);

namespace Drupal\seamless_media\Service;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\file\FileRepositoryInterface;
use Drupal\media\MediaInterface;

/**
 * Service for creating media entities from uploaded files.
 */
class MediaEntityCreator {

  /**
   * The entity type manager.
   */
  protected EntityTypeManagerInterface $entityTypeManager;

  /**
   * The file repository.
   */
  protected FileRepositoryInterface $fileRepository;

  /**
   * The logger factory.
   */
  protected LoggerChannelFactoryInterface $loggerFactory;

  /**
   * Constructs a MediaEntityCreator object.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entity_type_manager
   *   The entity type manager.
   * @param \Drupal\file\FileRepositoryInterface $file_repository
   *   The file repository.
   * @param \Drupal\Core\Logger\LoggerChannelFactoryInterface $logger_factory
   *   The logger factory.
   */
  public function __construct(
    EntityTypeManagerInterface $entity_type_manager,
    FileRepositoryInterface $file_repository,
    LoggerChannelFactoryInterface $logger_factory,
  ) {
    $this->entityTypeManager = $entity_type_manager;
    $this->fileRepository = $file_repository;
    $this->loggerFactory = $logger_factory;
  }

  /**
   * Creates a media entity of the given type with the given file.
   *
   * @param string $media_type
   *   The media type machine name.
   * @param \Drupal\file\FileInterface $file
   *   The file entity to attach.
   * @param string $destination
   *   The file destination URI scheme (e.g. 'public://').
   *
   * @return \Drupal\media\MediaInterface
   *   The created and saved media entity.
   *
   * @throws \Drupal\seamless_media\Service\MediaEntityCreationException
   *   If the media entity cannot be created.
   */
  public function create(string $media_type, $file, string $destination = 'public://'): MediaInterface {
    try {
      /** @var \Drupal\media\MediaTypeInterface|null $type_entity */
      $type_entity = $this->entityTypeManager
        ->getStorage('media_type')
        ->load($media_type);

      if ($type_entity === NULL) {
        throw new MediaEntityCreationException("No media type '{$media_type}' exists on this site. Contact your administrator.");
      }

      // Resolve the source field from the media type's source plugin.
      $source_field_definition = $type_entity->getSource()->getSourceFieldDefinition($type_entity);
      if ($source_field_definition === NULL) {
        throw new MediaEntityCreationException("Media type '{$media_type}' does not have a source field configured.");
      }
      $source_field_name = $source_field_definition->getName();

      // Move the file to the destination if needed.
      if ($destination && !$this->uriStartsWith($file->getFileUri(), $destination)) {
        $uri = $destination . $file->getFilename();
        $file = $this->fileRepository->move($file, $uri);
      }

      // Generate a media entity name from the filename.
      $filename = $file->getFilename();
      $name = pathinfo($filename, PATHINFO_FILENAME);
      if ($name === '' || $name === $filename) {
        $name = $filename;
      }

      /** @var \Drupal\media\MediaInterface $media */
      $media = $this->entityTypeManager
        ->getStorage('media')
        ->create([
          'bundle' => $media_type,
          'name' => $name,
          $source_field_name => ['target_id' => $file->id()],
          'status' => 1,
        ]);

      $media->save();

      return $media;
    }
    catch (MediaEntityCreationException $e) {
      throw $e;
    }
    catch (\Exception $e) {
      $this->loggerFactory->get('seamless_media')->error(
        'Failed to create media entity: @message',
        ['@message' => $e->getMessage()]
      );
      throw new MediaEntityCreationException("An error occurred while creating the media entity. Please try again.", 0, $e);
    }
  }

  /**
   * Checks if a URI starts with a given scheme/path prefix.
   *
   * @param string $uri
   *   The URI to check.
   * @param string $prefix
   *   The prefix to check against.
   *
   * @return bool
   *   TRUE if the URI starts with the prefix.
   */
  protected function uriStartsWith(string $uri, string $prefix): bool {
    return str_starts_with($uri, $prefix);
  }

}