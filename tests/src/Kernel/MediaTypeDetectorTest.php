<?php

declare(strict_types=1);

namespace Drupal\Tests\seamless_media\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\seamless_media\Service\MediaTypeDetector;

/**
 * Kernel tests for the MediaTypeDetector service.
 *
 * @group seamless_media
 */
class MediaTypeDetectorTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'media',
    'file',
    'user',
    'image',
    'seamless_media',
  ];

  /**
   * The media type detector service.
   */
  protected MediaTypeDetector $detector;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig('seamless_media');
    $this->detector = $this->container->get('seamless_media.media_type_detector');

    // Install default media types for testing.
    $this->installEntitySchema('media');
    $this->installEntitySchema('file');
    $this->installSchema('file', ['file_usage']);
  }

  /**
   * Tests detection of image file types.
   */
  public function testDetectImageTypes(): void {
    $this->assertEquals('image', $this->detector->detect('photo.jpg'));
    $this->assertEquals('image', $this->detector->detect('photo.jpeg'));
    $this->assertEquals('image', $this->detector->detect('photo.png'));
    $this->assertEquals('image', $this->detector->detect('photo.gif'));
    $this->assertEquals('image', $this->detector->detect('photo.webp'));
    $this->assertEquals('image', $this->detector->detect('photo.svg'));
  }

  /**
   * Tests detection of document file types.
   */
  public function testDetectDocumentTypes(): void {
    $this->assertEquals('document', $this->detector->detect('report.pdf'));
    $this->assertEquals('document', $this->detector->detect('document.doc'));
    $this->assertEquals('document', $this->detector->detect('document.docx'));
    $this->assertEquals('document', $this->detector->detect('notes.txt'));
    $this->assertEquals('document', $this->detector->detect('document.rtf'));
  }

  /**
   * Tests detection of video file types.
   */
  public function testDetectVideoTypes(): void {
    $this->assertEquals('video', $this->detector->detect('clip.mp4'));
    $this->assertEquals('video', $this->detector->detect('clip.webm'));
    $this->assertEquals('video', $this->detector->detect('clip.mov'));
    $this->assertEquals('video', $this->detector->detect('clip.avi'));
  }

  /**
   * Tests detection of audio file types.
   */
  public function testDetectAudioTypes(): void {
    $this->assertEquals('audio', $this->detector->detect('song.mp3'));
    $this->assertEquals('audio', $this->detector->detect('sound.wav'));
    $this->assertEquals('audio', $this->detector->detect('song.ogg'));
    $this->assertEquals('audio', $this->detector->detect('song.aac'));
  }

  /**
   * Tests that uppercase extensions are handled.
   */
  public function testUppercaseExtensionDetection(): void {
    $this->assertEquals('image', $this->detector->detect('photo.JPG'));
    $this->assertEquals('image', $this->detector->detect('photo.Jpeg'));
    $this->assertEquals('document', $this->detector->detect('report.PDF'));
  }

  /**
   * Tests that unsupported extensions return NULL.
   */
  public function testUnsupportedExtensionReturnsNull(): void {
    $this->assertNull($this->detector->detect('program.exe'));
    $this->assertNull($this->detector->detect('archive.zip'));
    $this->assertNull($this->detector->detect('script.sh'));
  }

  /**
   * Tests that files with no extension return NULL.
   */
  public function testNoExtensionReturnsNull(): void {
    $this->assertNull($this->detector->detect('README'));
  }

  /**
   * Tests extension with double extensions uses the last one.
   */
  public function testDoubleExtension(): void {
    $this->assertEquals('document', $this->detector->detect('file.txt.pdf'));
  }

  /**
   * Tests getSupportedExtensions().
   */
  public function testGetSupportedExtensions(): void {
    $extensions = $this->detector->getSupportedExtensions();
    $this->assertContains('jpg', $extensions);
    $this->assertContains('png', $extensions);
    $this->assertContains('pdf', $extensions);
    $this->assertContains('mp4', $extensions);
    $this->assertContains('mp3', $extensions);
  }

  /**
   * Tests isExtensionSupported().
   */
  public function testIsExtensionSupported(): void {
    $this->assertTrue($this->detector->isExtensionSupported('jpg'));
    $this->assertTrue($this->detector->isExtensionSupported('JPG'));
    $this->assertFalse($this->detector->isExtensionSupported('exe'));
  }

  /**
   * Tests that the default mapping returns expected keys.
   */
  public function testDefaultMapping(): void {
    $mapping = $this->detector->defaultMapping();
    $this->assertArrayHasKey('jpg', $mapping);
    $this->assertArrayHasKey('pdf', $mapping);
    $this->assertArrayHasKey('mp4', $mapping);
    $this->assertArrayHasKey('mp3', $mapping);
    $this->assertEquals('image', $mapping['jpg']);
    $this->assertEquals('document', $mapping['pdf']);
  }

  /**
   * Tests mediaTypeExists() returns FALSE for non-existent types.
   */
  public function testMediaTypeExistsNonExistent(): void {
    $this->assertFalse($this->detector->mediaTypeExists('nonexistent_type'));
  }

  /**
   * Tests mediaTypeExists() returns TRUE for existing types.
   */
  public function testMediaTypeExists(): void {
    // Create a media type.
    $media_type_storage = $this->container
      ->get('entity_type.manager')
      ->getStorage('media_type');

    $media_type = $media_type_storage->create([
      'id' => 'test_type',
      'label' => 'Test Type',
      'source' => 'image',
    ]);
    $media_type->save();

    $this->assertTrue($this->detector->mediaTypeExists('test_type'));
  }

}