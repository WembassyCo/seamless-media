<?php

declare(strict_types=1);

namespace Drupal\seamless_media\Controller;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Render\RendererInterface;
use Drupal\file\FileRepositoryInterface;
use Drupal\seamless_media\Service\MediaEntityCreator;
use Drupal\seamless_media\Service\MediaEntityCreationException;
use Drupal\seamless_media\Service\MediaTypeDetector;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\File\Upload\FileUploadHandler;
use Drupal\Core\Utility\Error;

/**
 * Controller for handling Seamless Media file uploads.
 */
class SeamlessMediaUploadController extends ControllerBase {

  /**
   * The media type detector service.
   */
  protected MediaTypeDetector $mediaTypeDetector;

  /**
   * The media entity creator service.
   */
  protected MediaEntityCreator $mediaEntityCreator;

  /**
   * The file repository.
   */
  protected FileRepositoryInterface $fileRepository;

  /**
   * The file system.
   */
  protected FileSystemInterface $fileSystem;

  /**
   * The current user.
   */
  protected AccountInterface $currentUser;

  /**
   * The renderer.
   */
  protected RendererInterface $renderer;

  /**
   * The logger channel factory.
   */
  protected LoggerChannelFactoryInterface $loggerFactory;

  /**
   * The file upload handler.
   */
  protected FileUploadHandler $fileUploadHandler;

  /**
   * Constructs a SeamlessMediaUploadController object.
   */
  public function __construct(
    MediaTypeDetector $media_type_detector,
    MediaEntityCreator $media_entity_creator,
    FileRepositoryInterface $file_repository,
    FileSystemInterface $file_system,
    AccountInterface $current_user,
    RendererInterface $renderer,
    LoggerChannelFactoryInterface $logger_factory,
    ConfigFactoryInterface $config_factory,
    FileUploadHandler $file_upload_handler,
    EntityTypeManagerInterface $entity_type_manager,
  ) {
    $this->mediaTypeDetector = $media_type_detector;
    $this->mediaEntityCreator = $media_entity_creator;
    $this->fileRepository = $file_repository;
    $this->fileSystem = $file_system;
    $this->currentUser = $current_user;
    $this->renderer = $renderer;
    $this->loggerFactory = $logger_factory;
    $this->configFactory = $config_factory;
    $this->fileUploadHandler = $file_upload_handler;
    $this->entityTypeManager = $entity_type_manager;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('seamless_media.media_type_detector'),
      $container->get('seamless_media.media_entity_creator'),
      $container->get('file.repository'),
      $container->get('file_system'),
      $container->get('current_user'),
      $container->get('renderer'),
      $container->get('logger.factory'),
      $container->get('config.factory'),
      $container->get('file.upload_handler'),
      $container->get('entity_type.manager'),
    );
  }

  /**
   * Handles the file upload request from Dropzone.js.
   *
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The incoming HTTP request.
   *
   * @return \Symfony\Component\HttpFoundation\JsonResponse
   *   JSON response with media entity info or error.
   */
  public function upload(Request $request): JsonResponse {
    $file = $request->files->get('file');

    if ($file === NULL) {
      return new JsonResponse(['error' => 'No file was uploaded.'], 422);
    }

    $filename = $file->getClientOriginalName() ?? 'unknown';

    try {
      // 1. Validate extension.
      $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
      if ($extension === '' || !$this->mediaTypeDetector->isExtensionSupported($extension)) {
        $supported = implode(', ', $this->mediaTypeDetector->getSupportedExtensions());
        return new JsonResponse([
          'error' => "The file type '{$extension}' is not supported. Supported types: {$supported}.",
        ], 422);
      }

      // 2. Check file size against system limits.
      $max_size = file_upload_max_size();
      if ($file->getSize() > $max_size) {
        $formatted = format_size($max_size);
        return new JsonResponse([
          'error' => "The file '{$filename}' exceeds the maximum upload size of {$formatted}.",
        ], 422);
      }

      // 3. Detect the media type.
      $media_type = $this->mediaTypeDetector->detect($filename);
      if ($media_type === NULL) {
        $supported = implode(', ', $this->mediaTypeDetector->getSupportedExtensions());
        return new JsonResponse([
          'error' => "The file type '{$extension}' is not supported. Supported types: {$supported}.",
        ], 422);
      }

      // 4. Verify the media type bundle exists.
      if (!$this->mediaTypeDetector->mediaTypeExists($media_type)) {
        return new JsonResponse([
          'error' => "No media type '{$media_type}' exists on this site. Contact your administrator.",
        ], 422);
      }

      // 5. Check the user's create permission for this media bundle.
      if (!$this->currentUser->hasPermission("create {$media_type} media")) {
        return new JsonResponse([
          'error' => "You do not have permission to create media of type '{$media_type}'.",
        ], 403);
      }

      // 6. Save the file as a managed file entity.
      $destination = $this->configFactory
        ->get('seamless_media.settings')
        ->get('default_destination') ?? 'public://';

      $this->fileSystem->prepareDirectory($destination, FileSystemInterface::CREATE_DIRECTORY | FileSystemInterface::MODIFY_PERMISSIONS);

      // Write the uploaded file to the destination.
      $file_contents = file_get_contents($file->getRealPath());
      /** @var \Drupal\file\FileInterface $file_entity */
      $file_entity = $this->fileRepository->writeData(
        $file_contents,
        $destination . $filename,
        FileSystemInterface::EXISTS_RENAME
      );

      if ($file_entity === FALSE) {
        return new JsonResponse([
          'error' => "An error occurred while uploading '{$filename}'. Please try again.",
        ], 500);
      }

      // 7. Create the media entity.
      $media = $this->mediaEntityCreator->create($media_type, $file_entity, $destination);

      // 8. Build preview HTML.
      $preview_html = $this->buildPreviewHtml($media);

      return new JsonResponse([
        'mid' => $media->id(),
        'media_type' => $media_type,
        'filename' => $filename,
        'preview_html' => $preview_html,
      ]);

    }
    catch (MediaEntityCreationException $e) {
      return new JsonResponse(['error' => $e->getMessage()], 422);
    }
    catch (AccessDeniedHttpException $e) {
      return new JsonResponse(['error' => 'You do not have permission to upload media.'], 403);
    }
    catch (\Exception $e) {
      Error::logException(
        $this->loggerFactory->get('seamless_media'),
        $e,
        'Unexpected error during media upload: @message',
        ['@message' => $e->getMessage()]
      );
      return new JsonResponse([
        'error' => "An error occurred while uploading '{$filename}'. Please try again.",
      ], 500);
    }
  }

  /**
   * Builds preview HTML for a media entity.
   *
   * @param \Drupal\media\MediaInterface $media
   *   The media entity.
   *
   * @return string
   *   Rendered preview HTML.
   */
  protected function buildPreviewHtml($media): string {
    try {
      $view_builder = $this->entityTypeManager->getViewBuilder('media');
      $preview = $view_builder->view($media, 'seamless_media_preview');
      return (string) $this->renderer->renderRoot($preview);
    }
    catch (\Exception) {
      // Fallback to a simple label.
      return '<div class="seamless-media-preview"><span class="media-label">' .
        htmlspecialchars($media->label() ?? 'Media') . '</span></div>';
    }
  }

}