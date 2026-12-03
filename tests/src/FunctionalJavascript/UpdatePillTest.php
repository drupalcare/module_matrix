<?php

declare(strict_types=1);

namespace Drupal\Tests\module_matrix\FunctionalJavascript;

use Drupal\Tests\module_matrix\Traits\UpdateTestInfoKeyTrait;
use Drupal\Core\Url;
use Drupal\FunctionalJavascriptTests\WebDriverTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the updates pill and the Filter by updates group on the Extend page.
 *
 * Uses core's update_test module and its release-history fixtures, set up as
 * in UpdateReportFilterTest. Whether the fixture keys are the same on every
 * supported core is checked when this runs at the release gate.
 *
 * @group module_matrix
 */
#[Group('module_matrix')]
#[RunTestsInSeparateProcesses]
final class UpdatePillTest extends WebDriverTestBase {

  use UpdateTestInfoKeyTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'update',
    'update_test',
    'aaa_update_test',
    'module_matrix',
  ];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->drupalLogin($this->drupalCreateUser([
      'administer site configuration',
      'administer modules',
    ]));
    $this->config('update_test.settings')->set($this->updateTestInfoKey(), [
      '#all' => ['version' => '8.0.0'],
      'aaa_update_test' => [
        'project' => 'aaa_update_test',
        'version' => '8.x-1.0',
        'hidden' => FALSE,
      ],
    ])->save();
    $this->config('update_test.settings')->set('xml_map', [
      'drupal' => '8.0.0',
      'aaa_update_test' => 'sec.8.x-1.2',
    ])->save();
    $this->config('update.settings')
      ->set('fetch.url', Url::fromUri('base:update-test', ['absolute' => TRUE])->toString())
      ->save();
    $this->drupalGet('admin/reports/updates');
    $this->clickLink('Check manually');
    $this->checkForMetaRefresh();
  }

  /**
   * The pill leads the status line, outside the live region.
   */
  public function testPillPlacement(): void {
    $this->drupalGet('admin/modules');
    $this->assertJsCondition("document.querySelectorAll('.module-matrix-list .module-matrix-list-inner').length > 0", 5000);
    $this->assertSession()->elementExists('css', '.mm-filter-status .mm-update-pill');
    // The pill comes before the count in the document, and the live region
    // does not contain it.
    $this->assertTrue((bool) $this->getSession()->evaluateScript("(function () { const pill = document.querySelector('.mm-update-pill'); const count = document.querySelector('.mm-filter-count'); return !!(pill.compareDocumentPosition(count) & Node.DOCUMENT_POSITION_FOLLOWING); })()"));
    $this->assertFalse((bool) $this->getSession()->evaluateScript("!!document.querySelector('.mm-update-pill').closest('[aria-live]')"));
    $this->assertStringContainsString('1 needs an update', $this->getSession()->getPage()->find('css', '.mm-update-pill')->getText());
  }

  /**
   * Filter by updates sits inside More filters.
   */
  public function testUpdateGroupInMoreFilters(): void {
    $this->drupalGet('admin/modules');
    $this->assertJsCondition("document.querySelectorAll('.module-matrix-list .module-matrix-list-inner').length > 0", 5000);
    $this->assertTrue((bool) $this->getSession()->evaluateScript("!!document.querySelector('input[data-mm-group=\"update\"]').closest('details.module-matrix-more')"));
  }

}
