<?php

declare(strict_types=1);

namespace Drupal\Tests\module_matrix\FunctionalJavascript;

use Drupal\Tests\module_matrix\Traits\UpdateTestInfoKeyTrait;
use Drupal\Core\Url;
use Drupal\FunctionalJavascriptTests\WebDriverTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the search and status filters on the Available updates report.
 *
 * Covers the Module Matrix layout (Update pages switch on): rows in
 * [data-mm-group] sections in one flat list (every row, up to date ones
 * too, is its own collapsed item; there is no "Up to date" fold), tiles
 * with data-mm-tile, rail links with data-mm-jump. With the switch off the
 * report is core's own and the filter is gone.
 *
 * Uses core's update_test module and its release-history fixtures. The
 * fixture names and the system_info / xml_map config keys were read from
 * core 10.x (UpdateTestTrait, UpdateContribTest); whether they are the same
 * on 11.x and 12.x is checked when this runs at the release gate.
 *
 * @group module_matrix
 */
#[Group('module_matrix')]
#[RunTestsInSeparateProcesses]
final class UpdateReportFilterTest extends WebDriverTestBase {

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
    $this->config('module_matrix.settings')->set('update_pages', TRUE)->save();

    // Core is up to date; aaa_update_test 8.x-1.0 has a security release.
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
   * Every row is marked, filters show only matching rows, folds follow.
   */
  public function testFilters(): void {
    $this->drupalGet('admin/reports/updates');
    $page = $this->getSession()->getPage();
    $assert = $this->assertSession();

    // Drift check: goes red if the layout or the preprocess stops marking
    // the rows the script filters.
    $rows = $page->findAll('css', '.mm-updates .mm-update-row');
    $this->assertNotEmpty($rows);
    foreach ($rows as $row) {
      $this->assertTrue($row->hasAttribute('data-mm-update'), 'Every report row carries data-mm-update.');
    }
    $insecure = '.mm-update-row[data-mm-machine="aaa_update_test"][data-mm-update="security"]';
    $core = '.mm-update-group--core .mm-update-row[data-mm-machine="drupal"][data-mm-update="current"]';
    $assert->elementExists('css', $insecure);
    $assert->elementExists('css', $core);

    // Unfiltered: no "Up to date" fold; every row, up to date ones too, is
    // listed as its own collapsed item directly under its group.
    $assert->elementNotExists('css', 'details.mm-update-upto');
    $this->assertTrue($page->find('css', $core)->isVisible());
    $this->assertFalse((bool) $this->getSession()->evaluateScript("return document.querySelector('.mm-update-row[data-mm-machine=\"drupal\"] details').open;"));
    $assert->elementTextContains('css', '.mm-update-count', 'Showing');
    // The empty-state line is in the page but hidden while rows match.
    $no_match = $page->find('css', '[data-mm-nomatch]');
    $this->assertNotNull($no_match);
    $this->assertFalse($no_match->isVisible());

    // A search that matches nothing shows the empty-state line.
    $page->fillField('Search projects', 'zzz-no-such-project');
    $assert->waitForElementVisible('css', '[data-mm-nomatch]');
    $assert->elementTextContains('css', '[data-mm-nomatch]', 'No projects match your filters.');
    // The count is announced once per pause (300 ms debounce).
    $this->assertJsCondition("document.querySelector('.mm-update-count').textContent.startsWith('Showing 0 of')", 5000);
    $page->fillField('Search projects', '');
    $this->assertJsCondition("document.querySelector('[data-mm-nomatch]').hidden", 5000);

    // A search that matches only core leaves the core item; the other group
    // has no match and is hidden, heading too.
    $page->fillField('Search projects', 'drupal');
    $this->assertJsCondition("document.querySelector('.mm-update-row[data-mm-machine=\"aaa_update_test\"]').hidden", 5000);
    $this->assertTrue($page->find('css', $core)->isVisible());
    $this->assertFalse($page->find('css', $insecure)->isVisible());
    $this->assertFalse(
      $page->find('xpath', '//*[@data-mm-group][.//*[@data-mm-machine="aaa_update_test"]]')->isVisible(),
      'A group with no matching row is hidden.',
    );

    // Reset shows every group again.
    $page->pressButton('Reset');
    $assert->waitForElementVisible('css', $insecure);
    $this->assertTrue($page->find('css', $core)->isVisible());

    // Security update: only the insecure project stays; the core section,
    // with no matching row, is hidden.
    $page->checkField('Security update');
    $assert->waitForElementVisible('css', $insecure);
    $this->assertFalse($page->find('css', $core)->isVisible());
    $this->assertFalse($page->find('css', '.mm-update-group--core')->isVisible());
    $this->assertJsCondition("document.querySelector('.mm-update-count').textContent.startsWith('Showing 1 of')", 5000);
    $this->assertStringContainsString('mm_update=security', $this->getSession()->getCurrentUrl());
    $page->uncheckField('Security update');

    // A value outside the allowlist is ignored.
    $this->drupalGet('admin/reports/updates', ['query' => ['mm_update' => '<script>']]);
    $this->assertCount(0, array_filter(
      $page->findAll('css', '.mm-update-status input[type="checkbox"]'),
      static fn($box) => $box->isChecked(),
    ));
  }

  /**
   * A tile ticks its buckets and presses; a second click clears it.
   *
   * The red tile covers security and unsupported (UpdateStatus::tileMap()).
   * Only security rows exist in this fixture, so the tile ticks the buckets
   * read from the rows: security.
   */
  public function testTileFilter(): void {
    $this->drupalGet('admin/reports/updates');
    $page = $this->getSession()->getPage();
    $insecure = '.mm-update-row[data-mm-machine="aaa_update_test"]';
    $core = '.mm-update-row[data-mm-machine="drupal"]';

    $tile = $page->find('css', 'button[data-mm-tile="attention"]');
    $this->assertNotNull($tile, 'The report top shows the red tile.');
    $this->assertSame('false', $tile->getAttribute('aria-pressed'));
    $tile->click();
    $this->assertJsCondition("new URLSearchParams(location.search).get('mm_update') === 'security'", 5000);
    $this->assertTrue($page->findField('Security update')->isChecked());
    $this->assertTrue($page->find('css', $insecure)->isVisible());
    $this->assertFalse($page->find('css', $core)->isVisible());
    $this->assertSame('true', $tile->getAttribute('aria-pressed'));
    $this->assertSame('false', $page->find('css', 'button[data-mm-tile="ok"]')->getAttribute('aria-pressed'));

    $tile->click();
    $this->assertJsCondition("!new URLSearchParams(location.search).has('mm_update')", 5000);
    $this->assertFalse($page->findField('Security update')->isChecked());
    $this->assertSame('false', $tile->getAttribute('aria-pressed'));
  }

  /**
   * A rail bucket link filters to that status; "All projects" clears it.
   */
  public function testRailJump(): void {
    $this->drupalGet('admin/reports/updates');
    $page = $this->getSession()->getPage();
    $assert = $this->assertSession();
    $insecure = '.mm-update-row[data-mm-machine="aaa_update_test"]';
    $core = '.mm-update-row[data-mm-machine="drupal"]';

    $link = $page->find('css', '.mm-update-rail a[data-mm-jump="security"]');
    $this->assertNotNull($link, 'The rail lists the security bucket.');
    $link->click();
    $this->assertJsCondition("new URLSearchParams(location.search).get('mm_update') === 'security'", 5000);
    $this->assertTrue($page->findField('Security update')->isChecked());
    $this->assertTrue($page->find('css', $insecure)->isVisible());
    $this->assertFalse($page->find('css', $core)->isVisible());
    $this->assertSame('true', $link->getAttribute('aria-current'));
    // The rail counts are fixed totals in the approved design.
    $assert->elementExists('css', '.mm-update-rail a[data-mm-jump="all"] .mm-update-rail__count');
    // Rail and tiles share the status boxes: the red tile presses too.
    $this->assertSame('true', $page->find('css', 'button[data-mm-tile="attention"]')->getAttribute('aria-pressed'));

    $page->find('css', '.mm-update-rail a[data-mm-jump="all"]')->click();
    $this->assertJsCondition("!new URLSearchParams(location.search).has('mm_update')", 5000);
    $this->assertFalse($page->findField('Security update')->isChecked());
    $this->assertNull($link->getAttribute('aria-current'));
    $this->assertSame('false', $page->find('css', 'button[data-mm-tile="attention"]')->getAttribute('aria-pressed'));
  }

  /**
   * A valid mm_update value in the address restores the filter, both ways.
   */
  public function testUrlRoundTrip(): void {
    $this->drupalGet('admin/reports/updates', ['query' => ['mm_update' => 'security']]);
    $page = $this->getSession()->getPage();
    $assert = $this->assertSession();
    $this->assertTrue($page->findField('Security update')->isChecked());
    $this->assertFalse($page->findField('Up to date')->isChecked());
    $assert->waitForElementVisible('css', '.mm-update-row[data-mm-machine="aaa_update_test"]');
    $this->assertFalse($page->find('css', '.mm-update-row[data-mm-machine="drupal"]')->isVisible());
    // Clearing the box removes the key from the address and shows the core
    // row again (the list has no "Up to date" fold since 1.2.0).
    $page->uncheckField('Security update');
    $this->assertJsCondition("!new URLSearchParams(location.search).has('mm_update')", 5000);
    $this->assertJsCondition("!document.querySelector('.mm-update-row[data-mm-machine=\"drupal\"]').hidden", 5000);
  }

  /**
   * Switch off: core's report, no filter, and the script does nothing.
   */
  public function testSwitchOff(): void {
    $this->config('module_matrix.settings')->set('update_pages', FALSE)->save();
    $this->drupalGet('admin/reports/updates', ['query' => ['mm_update' => 'security']]);
    $assert = $this->assertSession();
    $assert->elementNotExists('css', '.mm-updates');
    $assert->elementNotExists('css', 'form.mm-update-filters');
    $assert->elementNotExists('css', '[data-mm-update]');
    // Every core row stays visible; nothing was hidden by a script.
    $assert->elementExists('css', 'table.update tbody tr');
    $this->assertJsCondition("document.querySelectorAll('table.update [hidden]').length === 0", 5000);
  }

}
