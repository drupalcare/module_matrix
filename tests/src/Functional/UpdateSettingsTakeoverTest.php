<?php

declare(strict_types=1);

namespace Drupal\Tests\module_matrix\Functional;

use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the Module Matrix takeover of the Update Status settings form.
 *
 * The form is core's UpdateSettingsForm; Module Matrix only moves its four
 * elements into two panels. Saving must store exactly what core stores, and
 * with the update_pages switch off the form must be core's own.
 *
 * Written, not run: tests run once at the release gate.
 *
 * @group module_matrix
 */
#[Group('module_matrix')]
#[RunTestsInSeparateProcesses]
class UpdateSettingsTakeoverTest extends BrowserTestBase {

  /**
   * The core fields, by form element name.
   *
   * @var list<string>
   */
  protected const FIELDS = [
    'update_check_frequency',
    'update_check_disabled',
    'update_notify_emails',
    'update_notification_threshold',
  ];

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['module_matrix', 'update'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * Sets the switch and logs in a person who may edit the settings.
   *
   * @param bool $switch
   *   The update_pages value.
   * @param string $style_mode
   *   The Style Mode to set.
   */
  protected function arrange(bool $switch, string $style_mode = 'light'): void {
    $this->config('module_matrix.settings')
      ->set('update_pages', $switch)
      ->set('style_mode', $style_mode)
      ->save();
    $this->drupalLogin($this->drupalCreateUser(['administer site configuration']));
  }

  /**
   * Tests the switch on: wrapper, two panels, bar and every core field.
   */
  public function testTakeoverOn(): void {
    $this->arrange(TRUE);
    $this->drupalGet('admin/reports/updates/settings');
    $assert = $this->assertSession();
    $assert->statusCodeEquals(200);

    $assert->elementExists('css', 'form.mm-updates.mm-updates--settings.mm-updates--styled');
    // Module Matrix draws these controls, so each one opts out of Selectify.
    $assert->elementExists('css', '.mm-update-panel__body input[type="radio"]');
    foreach (['radio', 'checkbox'] as $type) {
      $assert->elementNotExists('css', '.mm-update-panel__body input[type="' . $type . '"]:not([data-selectify-skip])');
    }
    $assert->linkExists('Adjust layout and options');
    $assert->elementsCount('css', 'form h2.mm-update-panel__title', 2);
    $assert->elementTextEquals('xpath', '(//form//h2[contains(@class, "mm-update-panel__title")])[1]', 'Checking');
    $assert->elementTextEquals('xpath', '(//form//h2[contains(@class, "mm-update-panel__title")])[2]', 'Notifications');
    // Every core field is inside a panel, none is lost, none is duplicated:
    // the radios print one input per option (two each), the others one.
    $expected = [
      'update_check_frequency' => 2,
      'update_check_disabled' => 1,
      'update_notify_emails' => 1,
      'update_notification_threshold' => 2,
    ];
    foreach ($expected as $name => $count) {
      $assert->elementsCount('css', 'form [name="' . $name . '"]', $count);
      $assert->elementsCount('css', 'form .mm-update-panel [name="' . $name . '"]', $count);
    }
    // Core's own words and its Save button are kept.
    $assert->pageTextContains('Check for updates');
    $assert->pageTextContains('Email notification threshold');
    $assert->buttonExists('Save configuration');
  }

  /**
   * Tests saving stores the same update.settings values as core.
   */
  public function testSaveStoresCoreValues(): void {
    $this->arrange(TRUE);
    $this->drupalGet('admin/reports/updates/settings');
    $this->submitForm([
      'update_check_frequency' => '7',
      'update_check_disabled' => TRUE,
      'update_notify_emails' => "one@example.com\ntwo@example.com",
      'update_notification_threshold' => 'security',
    ], 'Save configuration');
    $this->assertSession()->pageTextContains('The configuration options have been saved.');

    $config = $this->config('update.settings');
    $this->assertSame(7, $config->get('check.interval_days'));
    $this->assertTrue($config->get('check.disabled_extensions'));
    $this->assertSame(['one@example.com', 'two@example.com'], $config->get('notification.emails'));
    $this->assertSame('security', $config->get('notification.threshold'));
    // The form shows what was stored, from inside the panels.
    $this->assertSession()->fieldValueEquals('update_check_frequency', '7');
    $this->assertSession()->fieldValueEquals('update_notification_threshold', 'security');
  }

  /**
   * Tests an invalid email address still shows core's error on the field.
   */
  public function testInvalidEmailErrorStillShown(): void {
    $this->arrange(TRUE);
    $this->drupalGet('admin/reports/updates/settings');
    $this->submitForm([
      'update_notify_emails' => 'not-an-email',
    ], 'Save configuration');
    $assert = $this->assertSession();
    // Core words this error differently by version (a constraint message on
    // 11.4, a validation message before), so assert what is stable: the field
    // is flagged invalid, an error message region exists, and it names the
    // address. Nothing is reported as saved.
    $assert->elementExists('css', '.mm-update-panel textarea[name="update_notify_emails"][aria-invalid="true"]');
    $assert->elementExists('css', '[role="alert"], .messages--error');
    $assert->elementTextContains('css', '[role="alert"], .messages--error', 'not-an-email');
    $assert->pageTextNotContains('The configuration options have been saved.');
    // Nothing was stored.
    $this->assertSame([], $this->config('update.settings')->get('notification.emails'));
    // The error stays on the form, inside the panel.
    $assert->elementExists('css', '.mm-update-panel textarea[name="update_notify_emails"].error');
  }

  /**
   * Tests Style Mode "none" keeps the layout but adds no Module Matrix look.
   */
  public function testStyleModeNoneHasNoStyledClass(): void {
    $this->arrange(TRUE, 'none');
    $this->drupalGet('admin/reports/updates/settings');
    $assert = $this->assertSession();
    $assert->elementExists('css', 'form.mm-updates--settings');
    $assert->elementNotExists('css', 'form.mm-updates--styled');
    $assert->elementExists('css', '.mm-update-panel');
  }

  /**
   * Tests the switch off: core's form, untouched, and saving still works.
   */
  public function testSwitchOffLeavesCoreForm(): void {
    $this->arrange(FALSE);
    $this->drupalGet('admin/reports/updates/settings');
    $assert = $this->assertSession();
    $assert->statusCodeEquals(200);

    $assert->elementNotExists('css', '.mm-updates');
    $assert->elementNotExists('css', '.mm-update-panel');
    $assert->elementNotExists('css', '.intro-message-class');
    $assert->pageTextNotContains('Adjust layout and options');
    $assert->pageTextNotContains('Checking');
    foreach (self::FIELDS as $name) {
      $assert->elementExists('css', 'form [name="' . $name . '"]');
    }

    $this->submitForm(['update_notification_threshold' => 'security'], 'Save configuration');
    $assert->pageTextContains('The configuration options have been saved.');
    $this->assertSame('security', $this->config('update.settings')->get('notification.threshold'));
  }

}
