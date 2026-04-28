<?php

declare(strict_types=1);

namespace Drupal\Tests\seamless_media\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\seamless_media\Service\MediaEntityCreator;
use Drupal\seamless_media\Service\MediaEntityCreationException;
use Drupal\file\FileInterface;

/**
 * Kernel tests for the MediaEntityCreator service.
 *
 * @group seamless_media
 */
class MediaEntityCreatorTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'media',
    'file',
    'user',
    'image',
    'field',
    'seamless_media',
  ];

  /**
   * The media entity creator service.
   */
  protected MediaEntityCreator $creator;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('media');
    $this->installEntitySchema('file');
    $this->installEntitySchema('user');
    $this->installSchema('file', ['file_usage']);

    // Create the 'image' media type that is in the default mapping.
    /** @var \Drupal\media\MediaTypeInterface $media_type */
    $media_type = $this->container
      ->get('entity_type.manager')
      ->getStorage('media_type')
      ->create([
        'id' => 'image',
        'label' => 'Image',
        'source' => 'image',
      ]);
    $media_type->save();

    // Create the source field for the image media type.
    $source = $media_type->getSource();
    $source_field = $source->createSourceField($media_type);
    $source_field->save();

    $media_type->set('source_configuration', [
      'source_field' => $source_field->getName(),
    ])->save();

    $this->creator = $this->container->get('seamless_media.media_entity_creator');
  }

  /**
   * Tests creating a media entity with a valid image file.
   */
  public function testCreateImageMediaEntity(): void {
    // Create a test file.
    $file_storage = $this->container
      ->get('entity_type.manager')
      ->getStorage('file');

    /** @var \Drupal\file\FileInterface $file */
    $file = $file_storage->create([
      'uri' => 'public://test_image.jpg',
      'filename' => 'test_image.jpg',
      'filemime' => 'image/jpeg',
      'filesize' => 1024,
      'status' => 1,
    ]);
    $file->save();

    $media = $this->creator->create('image', $file);

    $this->assertEquals('image', $media->bundle());
    $this->assertEquals('test_image', $media->getName());
    $this->assertEquals(1, $media->get('status')->value);
    $this->assertNotEmpty($media->id());
  }

  /**
   * Tests creating a media entity with a non-existent media type.
   */
  public function testCreateWithNonExistentMediaType(): void {
    // Create a test file.
    $file_storage = $this->container
      ->get('entity_type.manager')
      ->getStorage('file');

    /** @var \Drupal\file\FileInterface $file */
    $file = $file_storage->create([
      'uri' => 'public://test_audio.mp3',
      'filename' => 'test_audio.mp3',
      'filemime' => 'audio/mpeg',
      'filesize' => 512,
      'status' => 1,
    ]);
    $file->save();

    $this->expectException(MediaEntityCreationException::class);
    $this->expectExceptionMessage("'audio'");
    $this->creator->create('audio', $file);
  }

  /**
   * Tests that the created media entity name is derived from the filename.
   */
  public function testMediaEntityNameDerivation(): void {
    $file_storage = $this->container
      ->get('entity_type.manager')
      ->getStorage('file');

    // Test with a normal filename.
    $file = $file_storage->create([
      'uri' => 'public://my_photo.jpg',
      'filename' => 'my_photo.jpg',
      'filemime' => 'image/jpeg',
      'filesize' => 1024,
      'status' => 1,
    ]);
    $file->save();

    $media = $this->creator->create('image', $file);
    $this->assertEquals('my_photo', $media->getName());
  }

  /**
   * Tests that created media entities are published by default.
   */
  public function testCreatedMediaIsPublished(): void {
    $file_storage = $this->container
      ->get('entity_type.manager')
      ->getStorage('file');

    $file = $file_storage->create([
      'uri' => 'public://published_test.jpg',
      'filename' => 'published_test.jpg',
      'filemime' => 'image/jpeg',
      'filesize' => 1024,
      'status' => 1,
    ]);
    $file->save();

    $media = $this->creator->create('image', $file);
    $this->assertTrue($media->isPublished());
  }

}