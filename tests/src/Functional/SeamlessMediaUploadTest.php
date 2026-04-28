<?php

declare(strict_types=1);

namespace Drupal\Tests\seamless_media\Functional;

use Drupal\Tests\BrowserTestBase;
use Drupal\node\Entity\NodeType;

/**
 * Functional tests for the Seamless Media upload endpoint.
 *
 * @group seamless_media
 */
class SeamlessMediaUploadTest extends BrowserTestBase {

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
    'node',
    'seamless_media',
  ];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * Tests that unauthenticated users get 403 on the upload endpoint.
   */
  public function testUnauthenticatedUploadAccessDenied(): void {
    $this->drupalGet('/seamless-media/upload');
    // Anonymously accessing the POST endpoint should be denied.
    // Drupal will return 403 for access-denied routes.
    $this->assertSession()->statusCodeEquals(403);
  }

  /**
   * Tests that authenticated users without permission get 403.
   */
  public function testAuthenticatedUserWithoutPermission(): void {
    $user = $this->createUser([]);
    $this->drupalLogin($user);

    $this->drupalGet('/seamless-media/upload');
    $this->assertSession()->statusCodeEquals(403);
  }

  /**
   * Tests that users with permission can access the upload endpoint.
   */
  public function testUserWithUploadPermissionCanAccess(): void {
    $user = $this->createUser(['upload media via seamless media widget']);
    $this->drupalLogin($user);

    // GET request to the endpoint won't be a valid upload, but should not 403.
    // (It may 405 method not allowed, or 422 for no file.)
    $this->drupalGet('/seamless-media/upload');
    // The route is POST-only, so GET might give method not allowed.
    $status = $this->getSession()->getStatusCode();
    $this->assertNotEquals(403, $status, 'User with upload permission is not denied access (403).');
  }

}