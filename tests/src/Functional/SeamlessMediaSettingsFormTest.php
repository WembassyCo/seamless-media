<?php

declare(strict_types=1);

namespace Drupal\Tests\seamless_media\Functional;

use Drupal\Tests\BrowserTestBase;
use Drupal\user\Entity\User;

/**
 * Functional tests for the Seamless Media settings form.
 *
 * @group seamless_media
 */
class SeamlessMediaSettingsFormTest extends BrowserTestBase {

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
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * Tests that the settings form is accessible to admins.
   */
  public function testSettingsFormAccess(): void {
    $admin = $this->createUser(['administer seamless media settings']);
    $this->drupalLogin($admin);

    $this->drupalGet('/admin/config/media/seamless-media');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('Extension to Media Type Mapping');
  }

  /**
   * Tests that non-admins cannot access the settings form.
   */
  public function testSettingsFormAccessDenied(): void {
    $user = $this->createUser([]);
    $this->drupalLogin($user);

    $this->drupalGet('/admin/config/media/seamless-media');
    $this->assertSession()->statusCodeEquals(403);
  }

  /**
   * Tests saving the settings form.
   */
  public function testSaveSettingsForm(): void {
    $admin = $this->createUser(['administer seamless media settings']);
    $this->drupalLogin($admin);

    $this->drupalGet('/admin/config/media/seamless-media');
    $this->assertSession()->statusCodeEquals(200);

    // The form should have the default configuration.
    $this->assertSession()->pageTextContains('Extension to Media Type Mapping');

    // Submit the form with modifications.
    $edit = [
      'default_destination' => 'public://',
      'allow_field_overrides' => TRUE,
    ];
    $this->submitForm($edit, 'Save configuration');
    $this->assertSession()->pageTextContains('The configuration options have been saved.');
  }

}