<?php

declare(strict_types=1);

namespace Drupal\Tests\module_matrix\FunctionalJavascript;

use Behat\Mink\Driver\Selenium2Driver;
use Drupal\Tests\module_matrix\Traits\UpdateTestInfoKeyTrait;
use Drupal\Core\Url;
use Drupal\FunctionalJavascriptTests\WebDriverTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the report top: tiles, count switch, Show these and disclosures.
 *
 * Fixture: aaa_update_test installed with a security release; bbb_update_test
 * present on disk but not installed, so core lists it as an uninstalled
 * module (update.settings check.disabled_extensions is TRUE) and the count
 * switch prints. The fixture names follow UpdateReportFilterTest; the
 * bbb_update_test release-history file is bbb_update_test.1_0.xml in core
 * 11.x. Which tile bbb_update_test lands in is not asserted.
 *
 * A clean console is checked by core: WebDriverTestBase fails the test on
 * any JavaScript console error ($failOnJavascriptConsoleErrors is TRUE in
 * core 10.x and 11.x).
 *
 * Written, not run: it runs at the release gate.
 *
 * @group module_matrix
 */
#[Group('module_matrix')]
#[RunTestsInSeparateProcesses]
final class UpdateHealthTilesTest extends WebDriverTestBase {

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
    $this->config('update.settings')->set('check.disabled_extensions', TRUE)->save();
    $this->config('update_test.settings')->set($this->updateTestInfoKey(), [
      '#all' => ['version' => '8.0.0'],
      'aaa_update_test' => [
        'project' => 'aaa_update_test',
        'version' => '8.x-1.0',
        'hidden' => FALSE,
      ],
      'bbb_update_test' => [
        'project' => 'bbb_update_test',
        'version' => '1.0.0',
        'hidden' => FALSE,
      ],
    ])->save();
    $this->config('update_test.settings')->set('xml_map', [
      'drupal' => '8.0.0',
      'aaa_update_test' => 'sec.8.x-1.2',
      'bbb_update_test' => '1_0',
    ])->save();
    $this->config('update.settings')
      ->set('fetch.url', Url::fromUri('base:update-test', ['absolute' => TRUE])->toString())
      ->save();
    $this->drupalGet('admin/reports/updates');
    $this->clickLink('Check manually');
    $this->checkForMetaRefresh();
  }

  /**
   * A tile press drives mm_update; only one tile is pressed at a time.
   */
  public function testTilePress(): void {
    $this->drupalGet('admin/reports/updates');
    $page = $this->getSession()->getPage();
    $red = $page->find('css', 'button[data-mm-tile="attention"]');
    $green = $page->find('css', 'button[data-mm-tile="ok"]');
    $this->assertNotNull($red);
    $this->assertNotNull($green);

    // The red tile covers every bucket its rows are in: security for
    // aaa_update_test, and unsupported for bbb_update_test (its 1.0.0 is
    // outside the fixture's supported branch 8.x-1.). The press ticks
    // exactly those buckets, in the order of the status boxes.
    $attention = $this->getSession()->evaluateScript(<<<JS
      return Array.from(document.querySelectorAll('input[name^="update_status["]'))
        .map((box) => box.value)
        .filter((value) => document.querySelector('.mm-updates [data-mm-tile="attention"][data-mm-update="' + value + '"]'));
      JS);
    $this->assertContains('security', $attention);
    $expected = implode(',', $attention);
    $red->click();
    $this->assertJsCondition("new URLSearchParams(location.search).get('mm_update') === '$expected'", 5000);
    $this->assertSame('true', $red->getAttribute('aria-pressed'));

    // Pressing another tile moves the press; the red tile is released.
    $green->click();
    $this->assertJsCondition("new URLSearchParams(location.search).get('mm_update') === 'current'", 5000);
    $this->assertSame('true', $green->getAttribute('aria-pressed'));
    $this->assertSame('false', $red->getAttribute('aria-pressed'));

    // A second click clears the filter.
    $green->click();
    $this->assertJsCondition("!new URLSearchParams(location.search).has('mm_update')", 5000);
    $this->assertSame('false', $green->getAttribute('aria-pressed'));

    // Status boxes ticked by hand press the matching tile too, once they
    // cover exactly the tile's buckets.
    foreach ($attention as $bucket) {
      $page->find('css', 'input[name="update_status[' . $bucket . ']"]')->check();
    }
    $this->assertJsCondition("document.querySelector('button[data-mm-tile=\"attention\"]').getAttribute('aria-pressed') === 'true'", 5000);

    // Reload keeps the filter and the press.
    $this->getSession()->reload();
    $this->assertJsCondition("document.querySelector('button[data-mm-tile=\"attention\"]').getAttribute('aria-pressed') === 'true'", 5000);
  }

  /**
   * The count switch hides uninstalled rows, writes mm_scope, survives reload.
   */
  public function testScopeSwitch(): void {
    $this->drupalGet('admin/reports/updates');
    $page = $this->getSession()->getPage();
    $assert = $this->assertSession();
    $off = '.mm-update-row[data-mm-machine="bbb_update_test"][data-mm-installed="0"]';
    $assert->elementExists('css', $off);
    $installed = $page->find('css', 'button[data-mm-scope="installed"]');
    $all = $page->find('css', 'button[data-mm-scope="all"]');
    $this->assertNotNull($installed);
    $this->assertNotNull($all);

    // Default: installed only, the uninstalled row is hidden.
    $this->assertSame('true', $installed->getAttribute('aria-pressed'));
    $this->assertJsCondition("document.querySelector('" . $off . "').hidden", 5000);
    $this->assertTileNumbersFollow('installed');

    $all->click();
    $this->assertJsCondition("new URLSearchParams(location.search).get('mm_scope') === 'all'", 5000);
    $this->assertSame('true', $all->getAttribute('aria-pressed'));
    $this->assertSame('false', $installed->getAttribute('aria-pressed'));
    $this->assertJsCondition("!document.querySelector('" . $off . "').hidden", 5000);
    $this->assertTileNumbersFollow('all');

    // Reload keeps the scope from the URL.
    $this->getSession()->reload();
    $this->assertJsCondition("document.querySelector('button[data-mm-scope=\"all\"]').getAttribute('aria-pressed') === 'true'", 5000);

    // Opening the report without the key restores the kept scope and writes
    // it back to the address bar.
    $this->drupalGet('admin/reports/updates');
    $this->assertJsCondition("new URLSearchParams(location.search).get('mm_scope') === 'all'", 5000);

    // Back to installed: the key goes away.
    $page->find('css', 'button[data-mm-scope="installed"]')->click();
    $this->assertJsCondition("!new URLSearchParams(location.search).has('mm_scope')", 5000);
    $this->assertJsCondition("document.querySelector('" . $off . "').hidden", 5000);
  }

  /**
   * Show these lists only not installed projects that need attention.
   *
   * It sets mm_scope=off and ticks the attention and update buckets; no
   * installed row and no up to date row stays visible, and the count
   * switch's Installed only button leads back.
   */
  public function testShowThese(): void {
    $this->drupalGet('admin/reports/updates');
    $page = $this->getSession()->getPage();
    $show = $page->find('css', 'button[data-mm-show]');
    $this->assertNotNull($show);
    $show->click();
    $this->assertJsCondition("new URLSearchParams(location.search).get('mm_scope') === 'off'", 5000);
    $this->assertJsCondition("new URLSearchParams(location.search).has('mm_update')", 5000);
    // Neither count switch button is pressed under off.
    $this->assertSame('false', $page->find('css', 'button[data-mm-scope="all"]')->getAttribute('aria-pressed'));
    $this->assertSame('false', $page->find('css', 'button[data-mm-scope="installed"]')->getAttribute('aria-pressed'));
    // Up to date rows are not part of what needs work.
    $this->assertFalse($page->findField('Up to date')->isChecked());
    // Every visible row is not installed and in a bucket that needs work.
    $this->assertJsCondition(<<<JS
      Array.from(document.querySelectorAll('.mm-updates [data-mm-update]'))
        .filter((row) => !row.hidden)
        .every((row) => row.dataset.mmInstalled === '0'
          && ['attention', 'update'].includes(row.dataset.mmTile))
      JS, 5000);
    $this->assertFalse($page->find('css', '.mm-update-row[data-mm-machine="drupal"]')->isVisible());
    // The result is announced through Drupal.announce().
    $this->assertJsCondition("(document.getElementById('drupal-live-announce') || {}).textContent.includes('not installed project')", 5000);
    // Tiles print the not installed counts.
    foreach ($page->findAll('css', 'button[data-mm-tile]') as $tile) {
      $expected = (string) ((int) $tile->getAttribute('data-mm-count-all') - (int) $tile->getAttribute('data-mm-count-installed'));
      $this->assertSame($expected, $tile->find('css', '.mm-update-tile__n')->getText());
    }
    // Reload keeps the scope from the URL.
    $this->drupalGet($this->getSession()->getCurrentUrl());
    $this->assertJsCondition("new URLSearchParams(location.search).get('mm_scope') === 'off'", 5000);
    $this->assertFalse($page->find('css', '.mm-update-row[data-mm-machine="drupal"]')->isVisible());
    // The plain URL in the same tab restores the kept "off" scope and writes
    // it back, so the address bar shows what the list shows.
    $this->drupalGet('admin/reports/updates');
    $this->assertJsCondition("new URLSearchParams(location.search).get('mm_scope') === 'off'", 5000);
    $this->assertFalse($page->find('css', '.mm-update-row[data-mm-machine="drupal"]')->isVisible());
    // Installed only leads back and drops the key.
    $page->find('css', 'button[data-mm-scope="installed"]')->click();
    $this->assertJsCondition("!new URLSearchParams(location.search).has('mm_scope')", 5000);
    $this->assertSame('true', $page->find('css', 'button[data-mm-scope="installed"]')->getAttribute('aria-pressed'));
    $this->assertJsCondition("!Array.from(document.querySelectorAll('.mm-updates [data-mm-update]')).some((row) => !row.hidden && row.dataset.mmInstalled === '0')", 5000);
  }

  /**
   * A tile's accessible name is its visible content and follows the scope.
   *
   * No aria-label overrides the content (WCAG 4.1.2); the name starts with
   * the visible number and label (WCAG 2.5.3) and keeps the visually hidden
   * "Show these projects." action.
   */
  public function testTileNameFollowsContent(): void {
    $this->drupalGet('admin/reports/updates');
    $page = $this->getSession()->getPage();
    $this->assertSession()->elementNotExists('css', 'button[data-mm-tile][aria-label]');
    foreach ($page->findAll('css', 'button[data-mm-tile]') as $tile) {
      $this->assertStringStartsWith(
        // innerHTML, not getText(): the label's CSS may change its case.
        $tile->getAttribute('data-mm-count-installed') . ' ' . trim($tile->find('css', '.mm-update-tile__l')->getHtml()),
        $this->tileName($tile->getAttribute('data-mm-tile')),
      );
      $this->assertStringContainsString('Show these projects.', $this->tileName($tile->getAttribute('data-mm-tile')));
    }
    // Under All the name carries the new number.
    $page->find('css', 'button[data-mm-scope="all"]')->click();
    $this->assertJsCondition("new URLSearchParams(location.search).get('mm_scope') === 'all'", 5000);
    foreach ($page->findAll('css', 'button[data-mm-tile]') as $tile) {
      $this->assertStringStartsWith(
        $tile->getAttribute('data-mm-count-all') . ' ',
        $this->tileName($tile->getAttribute('data-mm-tile')),
      );
    }
  }

  /**
   * A rail filter link filters, then moves focus to the list.
   *
   * The link keeps href="#mm-update-list" for use without JavaScript; with
   * the script it writes no hash, so the URL stays bare for Reset.
   */
  public function testRailFilterLinkMovesFocus(): void {
    $this->drupalGet('admin/reports/updates');
    $page = $this->getSession()->getPage();
    $link = $page->find('css', '.mm-update-rail a[data-mm-jump="security"]');
    $this->assertNotNull($link);
    $this->assertSame('-1', $page->find('css', '#mm-update-list')->getAttribute('tabindex'));
    $link->click();
    $this->assertJsCondition("new URLSearchParams(location.search).get('mm_update') === 'security'", 5000);
    $this->assertJsCondition("document.activeElement && document.activeElement.id === 'mm-update-list'", 5000);
    $this->assertSame('', (string) $this->getSession()->evaluateScript('return location.hash;'));
  }

  /**
   * Runs "Check manually" and waits until the batch is back on the report.
   *
   * In a WebDriver test the batch runs through JavaScript, not a meta refresh,
   * so the report must not be read until the batch has redirected back to it.
   * Reading it earlier shows projects whose data was cleared but not yet
   * fetched (pipeline 1081016: drupal and aaa_update_test "not checked").
   * The wait is on core's finish message (update_fetch_data_finished()),
   * which only the report prints after the batch; the old report page and
   * the batch progress page never carry it in the messages area.
   */
  private function checkManuallyAndWait(): void {
    $this->drupalGet('admin/reports/updates');
    $this->clickLink('Check manually');
    $done = $this->assertSession()->waitForElement('xpath', '//*[@data-drupal-messages]//*[contains(., "available update data for")]', 30000);
    $this->assertNotNull($done, 'The update status batch finished and returned to the report.');
  }

  /**
   * The "Everything is up to date" box needs every project checked.
   *
   * Fixture: core and aaa_update_test on their recommended release, and
   * bbb_update_test pointed at a release file that does not exist, so its
   * status is not fetched (no tile, one "not checked"). The box must not
   * print. Control: with uninstalled projects no longer checked, bbb is not
   * listed, nothing is unchecked, and the box prints.
   */
  public function testCalmNeedsEveryProjectChecked(): void {
    // Every project here shares one fetch URL, and core stops fetching from a
    // URL after fetch.max_attempts failures (default 2, kept for 5 minutes).
    // bbb's missing release file counts as a failure, so without this the
    // control's second check fetches nothing and core and aaa stay "not
    // checked" (pipeline 1081116). Core's UpdateContribTest does the same.
    $this->config('update.settings')->set('fetch.max_attempts', 99999)->save();
    $this->config('update_test.settings')->set($this->updateTestInfoKey(), [
      '#all' => ['version' => '8.0.0'],
      'aaa_update_test' => [
        'project' => 'aaa_update_test',
        'version' => '8.x-1.2',
        'hidden' => FALSE,
      ],
      'bbb_update_test' => [
        'project' => 'bbb_update_test',
        'version' => '1.0.0',
        'hidden' => FALSE,
      ],
    ])->save();
    $this->config('update_test.settings')->set('xml_map', [
      'drupal' => '8.0.0',
      'aaa_update_test' => '8.x-1.2',
      'bbb_update_test' => 'no-such-release-file',
    ])->save();
    $this->checkManuallyAndWait();
    $assert = $this->assertSession();
    $assert->elementTextContains('css', '.mm-update-bar__text', 'not checked');
    $assert->elementNotExists('css', '.mm-update-calm');

    // Control: nothing unchecked, nothing to do, the box prints.
    $this->config('update.settings')->set('check.disabled_extensions', FALSE)->save();
    $this->checkManuallyAndWait();
    $assert->elementTextNotContains('css', '.mm-update-bar__text', 'not checked');
    $assert->elementExists('css', '.mm-update-calm');
  }

  /**
   * Reset clears every filter, the count switch included, and shows all.
   *
   * Owner, 2026-12-02: the count switch is part of the filters, so after
   * Show these (scope off) Reset presses All, keeps it, writes mm_scope=all
   * and the count reads the full total.
   */
  public function testResetShowsAllProjects(): void {
    $this->drupalGet('admin/reports/updates');
    $page = $this->getSession()->getPage();
    $page->find('css', 'button[data-mm-show]')->click();
    $this->assertJsCondition("new URLSearchParams(location.search).get('mm_scope') === 'off'", 5000);
    $page->find('css', '.mm-update-reset')->click();
    $this->assertJsCondition("new URLSearchParams(location.search).get('mm_scope') === 'all' && !new URLSearchParams(location.search).has('mm_update') && sessionStorage.getItem('moduleMatrix.updateScope') === 'all' && document.querySelector('button[data-mm-scope=\"all\"]').getAttribute('aria-pressed') === 'true'", 5000);
    $rows = count($page->findAll('css', '.mm-update-row'));
    $this->assertJsCondition("document.querySelector('.mm-update-count').textContent.includes('Showing $rows of $rows')", 5000);
  }

  /**
   * Every rail link filters: a project type shows only that type.
   *
   * A type whose rows are all not installed switches the count switch to
   * all, so the list is never empty; "All projects" shows everything again.
   */
  public function testRailTypeLinkFilters(): void {
    $this->drupalGet('admin/reports/updates');
    $page = $this->getSession()->getPage();
    $types = $page->findAll('css', '.mm-update-rail a[data-mm-jump^="type-"]');
    $this->assertNotEmpty($types);
    foreach ($types as $link) {
      $type = substr($link->getAttribute('data-mm-jump'), strlen('type-'));
      $link->click();
      $this->assertJsCondition("new URLSearchParams(location.search).get('mm_type') === '$type'", 5000);
      $this->assertSame('true', $link->getAttribute('aria-current'));
      $group = '#mm-update-type-' . $type;
      $this->assertTrue($page->find('css', $group)->isVisible(), "The $type group shows.");
      foreach ($page->findAll('css', '[data-mm-group]') as $other) {
        if ($other->getAttribute('id') !== 'mm-update-type-' . $type) {
          $this->assertFalse($other->isVisible(), "Only the $type group shows.");
        }
      }
      $this->assertNotEmpty($page->findAll('css', $group . ' .mm-update-row:not([hidden])'));
    }
    $page->find('css', '.mm-update-rail a[data-mm-jump="all"]')->click();
    $this->assertJsCondition("!new URLSearchParams(location.search).has('mm_type') && new URLSearchParams(location.search).get('mm_scope') === 'all'", 5000);
    $rows = count($page->findAll('css', '.mm-update-row'));
    $this->assertJsCondition("document.querySelector('.mm-update-count').textContent.includes('Showing $rows of $rows')", 5000);
  }

  /**
   * The type filter follows Back and Forward; an unknown type leaves the URL.
   */
  public function testRailTypeHistoryAndUnknownType(): void {
    $this->drupalGet('admin/reports/updates', ['query' => ['mm_type' => 'no-such-type']]);
    $this->assertJsCondition("!new URLSearchParams(location.search).has('mm_type')", 5000);
    $page = $this->getSession()->getPage();
    $link = $page->find('css', '.mm-update-rail a[data-mm-jump^="type-"]');
    $this->assertNotNull($link);
    $type = substr($link->getAttribute('data-mm-jump'), strlen('type-'));
    $link->click();
    $this->assertJsCondition("new URLSearchParams(location.search).get('mm_type') === '$type'", 5000);
    $this->getSession()->back();
    $this->assertJsCondition("!new URLSearchParams(location.search).has('mm_type') && document.querySelector('[data-mm-jump=\"type-$type\"]').getAttribute('aria-current') === null", 5000);
    $this->getSession()->forward();
    $this->assertJsCondition("new URLSearchParams(location.search).get('mm_type') === '$type' && document.querySelector('[data-mm-jump=\"type-$type\"]').getAttribute('aria-current') === 'true'", 5000);
  }

  /**
   * A rail status link never shows fewer projects than the rail counts.
   *
   * With the count switch on installed only, a status link whose rows are
   * not all installed switches the count switch to all.
   */
  public function testRailStatusLinkWidensScope(): void {
    $this->drupalGet('admin/reports/updates');
    $page = $this->getSession()->getPage();
    $installed = $page->find('css', 'button[data-mm-scope="installed"]');
    $this->assertNotNull($installed);
    $installed->click();
    foreach ($page->findAll('css', '.mm-update-rail a[data-mm-jump]:not([data-mm-jump="all"]):not([data-mm-jump^="type-"])') as $link) {
      $bucket = $link->getAttribute('data-mm-jump');
      $page->find('css', 'button[data-mm-scope="installed"]')->click();
      $link->click();
      $rows = count($page->findAll('css', '.mm-update-row[data-mm-update="' . $bucket . '"]'));
      $this->assertJsCondition("document.querySelectorAll('.mm-update-row[data-mm-update=\"$bucket\"]:not([hidden])').length === $rows", 5000);
    }
  }

  /**
   * On a narrow screen a rail click brings the list into view.
   *
   * The rail stacks above the list there; the click must not leave the
   * focused list below the window. On a wide screen at the top of the page
   * nothing scrolls.
   */
  public function testRailRevealsListWithoutJump(): void {
    $this->getSession()->resizeWindow(1280, 900);
    $this->drupalGet('admin/reports/updates');
    $page = $this->getSession()->getPage();
    $this->getSession()->executeScript('window.scrollTo(0, 0);');
    $page->find('css', '.mm-update-rail a[data-mm-jump="all"]')->click();
    $this->assertSame(0, (int) $this->getSession()->evaluateScript('return Math.round(window.scrollY);'), 'No jump when the list is already on screen.');

    $this->getSession()->resizeWindow(480, 700);
    $this->drupalGet('admin/reports/updates');
    $this->getSession()->executeScript('window.scrollTo(0, 0);');
    $link = $page->find('css', '.mm-update-rail a[data-mm-jump^="type-"]');
    $this->assertNotNull($link);
    $link->click();
    $this->assertJsCondition("(() => { const t = document.getElementById('mm-update-list').getBoundingClientRect().top; return t >= 0 && t < window.innerHeight && document.activeElement.id === 'mm-update-list'; })()", 5000);
  }

  /**
   * Reset leaves only mm_scope=all: no other mm_* key and no rail hash.
   *
   * A type-<id> rail link filters (mm_type); Reset drops it, the search and
   * the status boxes, and sets the count switch to all. A query key the
   * module does not own is kept.
   */
  public function testResetClearsUrl(): void {
    $this->drupalGet('admin/reports/updates', [
      'query' => [
        'mm_q' => 'x',
        'mm_update' => 'upd',
        'mm_scope' => 'all',
        'keep' => '1',
      ],
    ]);
    $page = $this->getSession()->getPage();
    $this->assertJsCondition("new URLSearchParams(location.search).get('mm_q') === 'x'", 5000);
    $type_link = $page->find('css', '[data-mm-jump^="type-"]');
    if ($type_link !== NULL) {
      $type_link->click();
      $this->assertJsCondition("new URLSearchParams(location.search).has('mm_type')", 5000);
    }
    $length = (int) $this->getSession()->evaluateScript('return history.length;');
    $page->find('css', '.mm-update-reset')->click();
    $this->assertJsCondition("location.search === '?keep=1&mm_scope=all' && location.hash === ''", 5000);
    $this->assertSame($length + 1, (int) $this->getSession()->evaluateScript('return history.length;'), 'Reset adds one history entry.');
    $this->assertSame('', $page->findField('Search projects')->getValue());
  }

  /**
   * A project item opens from the keyboard and shows Includes as flat text.
   */
  public function testItemOpensByKeyboardWithFlatIncludes(): void {
    $this->drupalGet('admin/reports/updates');
    $page = $this->getSession()->getPage();
    // Mink's CSS converter has no :has(); the browser marks the item.
    $this->getSession()->executeScript("const f = document.querySelector('details.mm-update-project .mm-update-fact--includes'); if (f) f.closest('details.mm-update-project').setAttribute('data-test-includes', '');");
    $item = 'details.mm-update-project[data-test-includes]';
    $summary = $page->find('css', $item . ' > summary');
    if ($summary === NULL) {
      $this->markTestSkipped('No project in this fixture lists included modules.');
    }
    $this->assertFalse((bool) $this->getSession()->evaluateScript("return document.querySelector('$item').open;"), 'The item is folded on load.');
    $this->sendKey($item . ' > summary', "\u{E007}");
    $this->assertJsCondition("document.querySelector('$item').open", 5000);
    // The facts are flat text: visible, with no nested disclosure.
    $this->assertTrue($page->find('css', $item . ' .mm-update-fact--includes dd')->isVisible());
    $this->assertSession()->elementNotExists('css', $item . ' .mm-update-fact--includes details');
    $this->assertStringContainsString('Includes', $page->find('css', $item . ' .mm-update-fact--includes dt')->getText());
  }

  /**
   * A search with no match shows the empty state and no tile is pressed.
   */
  public function testEmptyState(): void {
    $this->drupalGet('admin/reports/updates');
    $page = $this->getSession()->getPage();
    $page->fillField('Search projects', 'zzz-no-such-project');
    $this->assertSession()->waitForElementVisible('css', '[data-mm-nomatch]');
    $this->assertSession()->elementNotExists('css', 'button[data-mm-tile][aria-pressed="true"]');
  }

  /**
   * Returns a tile's text content with whitespace collapsed.
   *
   * With no aria-label, this is the button's accessible name: the icon is
   * aria-hidden and has no text.
   *
   * @param string $key
   *   The tile key: attention, update or ok.
   *
   * @return string
   *   The collapsed text.
   */
  private function tileName(string $key): string {
    return (string) $this->getSession()->evaluateScript(
      "return document.querySelector('button[data-mm-tile=\"" . $key . "\"]').textContent.replace(/\\s+/g, ' ').trim();"
    );
  }

  /**
   * Asserts each tile prints the count for the scope.
   *
   * @param string $scope
   *   The scope: installed or all.
   */
  private function assertTileNumbersFollow(string $scope): void {
    $attribute = $scope === 'all' ? 'data-mm-count-all' : 'data-mm-count-installed';
    foreach ($this->getSession()->getPage()->findAll('css', 'button[data-mm-tile]') as $tile) {
      $this->assertSame($tile->getAttribute($attribute), $tile->find('css', '.mm-update-tile__n')->getText());
    }
  }

  /**
   * Sends one real key press to an element through WebDriver.
   *
   * Mink's keyPress() dispatches a synthetic event (syn.js). The browser
   * does not treat it as user activation, so Enter on a summary never
   * toggles its details. The WebDriver element endpoint focuses the element
   * and sends a trusted key press, as a user would.
   *
   * @param string $css
   *   CSS selector of the element.
   * @param string $key
   *   The key: a character, or a WebDriver key code such as "\u{E007}"
   *   (Enter).
   */
  private function sendKey(string $css, string $key): void {
    $element = $this->getSession()->getPage()->find('css', $css);
    $this->assertNotNull($element, "Element $css exists.");
    $driver = $this->getSession()->getDriver();
    $this->assertInstanceOf(Selenium2Driver::class, $driver);
    $driver->getWebDriverSession()
      ->element('xpath', $element->getXpath())
      // W3C chromedriver reads "text"; the legacy protocol reads "value".
      ->postValue(['text' => $key, 'value' => [$key]]);
  }

}
