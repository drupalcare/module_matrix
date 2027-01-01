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
 * Tests the accordion items and Open all / Collapse all on the report.
 *
 * Each report row holds one native details item (details.mm-update-item,
 * else the first details in the row, as the script reads it). The Open all
 * button sits in the filter form, after the status switches, and acts only
 * on the items the user can see.
 *
 * Fixture: aaa_update_test has a security release (attention group, always
 * listed); drupal core is up to date. Since S16 (owner 2026-12-02) there is
 * no "Up to date" fold: both are collapsed items in the flat list, so Open
 * all opens both.
 * Same update_test config keys as UpdateReportFilterTest.
 *
 * A clean console is checked by core: WebDriverTestBase fails the test on
 * any JavaScript console error ($failOnJavascriptConsoleErrors).
 *
 * @group module_matrix
 */
#[Group('module_matrix')]
#[RunTestsInSeparateProcesses]
final class UpdateAccordionTest extends WebDriverTestBase {

  use UpdateTestInfoKeyTrait;

  /**
   * The insecure project's accordion item.
   */
  private const INSECURE_ITEM = '.mm-update-row[data-mm-machine="aaa_update_test"] details';

  /**
   * Core's accordion item, at the top of the list (no core heading).
   */
  private const CORE_ITEM = '.mm-update-row[data-mm-machine="drupal"] details';

  /**
   * The Open all button, inside the filter form.
   */
  private const BUTTON = 'form.mm-update-filters button.mm-update-openall';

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
   * Collapsed on load, button acts on visible items, label follows.
   */
  public function testOpenAllFollowsVisibleItems(): void {
    $this->drupalGet('admin/reports/updates');
    $page = $this->getSession()->getPage();
    $assert = $this->assertSession();

    // Every item is collapsed on load.
    $items = $page->findAll('css', '.mm-update-row details');
    $this->assertNotEmpty($items, 'The rows carry accordion items.');
    foreach ($items as $item) {
      $this->assertFalse($item->hasAttribute('open'), 'Every item starts collapsed.');
    }

    // The script reveals the button with the "Open all" label, controlling
    // the visible items only.
    $button = $assert->waitForElementVisible('css', self::BUTTON);
    $this->assertNotNull($button);
    $this->assertSame('button', $button->getAttribute('type'));
    // Owner, 2026-12-02: the button is in the filter bar, after the status
    // switches, and the old list bar above the list is gone.
    $assert->elementExists('css', 'form.mm-update-filters fieldset.mm-update-status ~ button.mm-update-openall');
    $assert->elementNotExists('css', '.mm-update-listbar');
    $assert->elementNotExists('css', '#mm-update-list button.mm-update-openall');
    $this->assertSame('Open all', $button->getText());
    $insecure_id = $page->find('css', self::INSECURE_ITEM)->getAttribute('id');
    $this->assertNotEmpty($insecure_id);
    $this->assertStringContainsString($insecure_id, (string) $button->getAttribute('aria-controls'));

    // The up to date core item is visible and controlled too.
    $core_id = $page->find('css', self::CORE_ITEM)->getAttribute('id');
    $this->assertNotEmpty($core_id);
    $this->assertStringContainsString($core_id, (string) $button->getAttribute('aria-controls'));

    // Open all opens every visible item, the up to date core item included.
    $button->press();
    $this->assertJsCondition($this->isOpen(self::INSECURE_ITEM), 5000);
    $this->assertJsCondition($this->isOpen(self::CORE_ITEM), 5000);
    $this->assertJsCondition($this->labelIs('Collapse all'), 5000);
    $this->assertSame('open', $button->getAttribute('data-mm-all'));

    // Collapse all closes them again.
    $button->press();
    $this->assertJsCondition('!' . $this->isOpen(self::INSECURE_ITEM), 5000);
    $this->assertJsCondition('!' . $this->isOpen(self::CORE_ITEM), 5000);
    $this->assertJsCondition($this->labelIs('Open all'), 5000);

    // A filter hides the insecure row: the button now acts on core only and
    // leaves the hidden row alone.
    $page->fillField('Search projects', 'drupal');
    $this->assertJsCondition("document.querySelector('.mm-update-row[data-mm-machine=\"aaa_update_test\"]').hidden", 5000);
    $this->assertJsCondition($this->labelIs('Open all'), 5000);
    $button->press();
    $this->assertJsCondition($this->isOpen(self::CORE_ITEM), 5000);
    $this->assertJsCondition($this->labelIs('Collapse all'), 5000);
    $this->assertFalse($page->find('css', self::INSECURE_ITEM)->hasAttribute('open'), 'A hidden row is not opened.');

    // Reset shows the insecure row again, still collapsed: the label goes
    // back to "Open all" after the filter apply (core is still open).
    $page->pressButton('Reset');
    $this->assertJsCondition($this->labelIs('Open all'), 5000);
    $this->assertJsCondition($this->isOpen(self::CORE_ITEM), 5000);

    // Opening the last visible item by hand flips the label.
    $page->find('css', self::INSECURE_ITEM . ' > summary')->click();
    $this->assertJsCondition($this->isOpen(self::INSECURE_ITEM), 5000);
    $this->assertJsCondition($this->labelIs('Collapse all'), 5000);
  }

  /**
   * The Open all choice survives a reload; Collapse all forgets it.
   */
  public function testOpenAllSurvivesReload(): void {
    $this->drupalGet('admin/reports/updates');
    $assert = $this->assertSession();
    $assert->waitForElementVisible('css', self::BUTTON)->press();
    $this->assertJsCondition($this->labelIs('Collapse all'), 5000);

    $this->getSession()->reload();
    $assert->waitForElementVisible('css', self::BUTTON);
    $this->assertJsCondition($this->isOpen(self::INSECURE_ITEM), 5000);
    $this->assertJsCondition($this->labelIs('Collapse all'), 5000);

    $this->getSession()->getPage()->find('css', self::BUTTON)->press();
    $this->assertJsCondition($this->labelIs('Open all'), 5000);
    $this->getSession()->reload();
    $assert->waitForElementVisible('css', self::BUTTON);
    $this->assertJsCondition($this->labelIs('Open all'), 5000);
    $this->assertFalse($this->getSession()->getPage()->find('css', self::INSECURE_ITEM)->hasAttribute('open'));
  }

  /**
   * Enter and Space on a summary toggle the item and re-sync the label.
   */
  public function testKeyboardTogglesItem(): void {
    // Only the insecure item is listed, so opening it opens every visible
    // item and flips the label.
    $this->drupalGet('admin/reports/updates', ['query' => ['mm_q' => 'aaa_update_test']]);
    $this->assertSession()->waitForElementVisible('css', self::BUTTON);
    $this->assertJsCondition("document.querySelector('.mm-update-row[data-mm-machine=\"drupal\"]').hidden", 5000);
    $summary = self::INSECURE_ITEM . ' > summary';

    // Enter opens the item.
    $this->sendKey($summary, "\u{E007}");
    $this->assertJsCondition($this->isOpen(self::INSECURE_ITEM), 5000);
    $this->assertJsCondition($this->labelIs('Collapse all'), 5000);

    // Space closes it.
    $this->sendKey($summary, ' ');
    $this->assertJsCondition('!' . $this->isOpen(self::INSECURE_ITEM), 5000);
    $this->assertJsCondition($this->labelIs('Open all'), 5000);
  }

  /**
   * A summary click opens and closes a row and the Composer box with motion.
   *
   * S17 (owner 2026-12-02): the Extend page's open and close. The script
   * sets [open] and grows the body; on close it shrinks the body, then
   * removes [open]. After a run no inline motion style is left, so the open
   * body is not clipped. Open all still opens every visible item.
   */
  public function testSummaryClickAnimatesOpenAndClose(): void {
    $this->drupalGet('admin/reports/updates');
    $assert = $this->assertSession();
    $page = $this->getSession()->getPage();
    $assert->waitForElementVisible('css', self::BUTTON);

    // A row: open, then the body is fully shown once the run has ended.
    $body = self::INSECURE_ITEM . ' > .mm-update-project__body';
    $page->find('css', self::INSECURE_ITEM . ' > summary')->click();
    $this->assertJsCondition($this->isOpen(self::INSECURE_ITEM), 5000);
    $this->assertJsCondition($this->settledOpen(self::INSECURE_ITEM, $body), 5000);
    $this->assertTrue($page->find('css', $body)->isVisible(), 'The open row body is visible.');

    // Close: [open] goes after the body has shrunk.
    $page->find('css', self::INSECURE_ITEM . ' > summary')->click();
    $this->assertJsCondition('!' . $this->isOpen(self::INSECURE_ITEM), 5000);
    $this->assertJsCondition("!document.querySelector('" . self::INSECURE_ITEM . "').hasAttribute('data-mm-anim')", 5000);

    // Two quick clicks never leave the row half open: it ends closed and
    // settled, or open with no inline height.
    $this->getSession()->executeScript("const s = document.querySelector('" . self::INSECURE_ITEM . " > summary'); s.click(); s.click();");
    $this->assertJsCondition("!document.querySelector('" . self::INSECURE_ITEM . "').hasAttribute('data-mm-anim')", 5000);
    $this->assertJsCondition("document.querySelector('" . $body . "').style.height === ''", 5000);
    $this->assertJsCondition('!' . $this->isOpen(self::INSECURE_ITEM), 5000);

    // The Composer box: the fixture's insecure project gets a command.
    $composer = '.mm-updates details.mm-update-composer';
    $composer_body = $composer . ' > .mm-update-composer__body';
    if ($page->find('css', $composer)) {
      $page->find('css', $composer . ' > summary')->click();
      $this->assertJsCondition($this->isOpen($composer), 5000);
      $this->assertJsCondition($this->settledOpen($composer, $composer_body), 5000);
      $this->assertTrue($page->find('css', $composer_body)->isVisible(), 'The open Composer box body is visible.');
      $page->find('css', $composer . ' > summary')->click();
      $this->assertJsCondition('!' . $this->isOpen($composer), 5000);
    }

    // Open all still opens every visible item, and the label follows.
    $page->find('css', self::BUTTON)->press();
    $this->assertJsCondition($this->isOpen(self::INSECURE_ITEM), 5000);
    $this->assertJsCondition($this->isOpen(self::CORE_ITEM), 5000);
    $this->assertJsCondition($this->labelIs('Collapse all'), 5000);
  }

  /**
   * A JS condition: the item is open and its run has ended.
   *
   * @param string $item
   *   The details selector (no single quotes inside).
   * @param string $body
   *   Its body selector (no single quotes inside).
   *
   * @return string
   *   The JavaScript expression.
   */
  private function settledOpen(string $item, string $body): string {
    return "(() => { const d = document.querySelector('" . $item . "'); const b = document.querySelector('" . $body . "'); return d.open && !d.hasAttribute('data-mm-anim') && b.style.height === '' && b.offsetHeight > 0; })()";
  }

  /**
   * A JS condition that is TRUE while the item is open.
   *
   * @param string $selector
   *   The item selector (no single quotes inside).
   *
   * @return string
   *   The JavaScript expression.
   */
  private function isOpen(string $selector): string {
    return "document.querySelector('" . $selector . "').open";
  }

  /**
   * A JS condition that is TRUE while the button label reads the text.
   *
   * @param string $text
   *   The expected label.
   *
   * @return string
   *   The JavaScript expression.
   */
  private function labelIs(string $text): string {
    return "document.querySelector('" . self::BUTTON . " .mm-update-openall__label').textContent.trim() === '" . $text . "'";
  }

  /**
   * Sends one real key press to an element through WebDriver.
   *
   * Mink's keyPress(), keyDown() and keyUp() dispatch synthetic events
   * (syn.js). The browser does not treat them as user activation, so Enter
   * or Space on a summary never toggles its details. The WebDriver element
   * endpoint focuses the element and sends a trusted key press, as a user
   * would.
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
