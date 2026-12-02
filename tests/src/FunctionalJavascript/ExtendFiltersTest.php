<?php

declare(strict_types=1);

namespace Drupal\Tests\module_matrix\FunctionalJavascript;

use Drupal\FunctionalJavascriptTests\WebDriverTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the Extend page filtering script.
 *
 * Covers the search operators, the Source group, the "Not required" toggle,
 * the More filters "On" flag, the live region, Reset and the filter state
 * kept in the URL.
 *
 * @group module_matrix
 */
#[Group('module_matrix')]
#[RunTestsInSeparateProcesses]
class ExtendFiltersTest extends WebDriverTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['module_matrix'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * Time in milliseconds to wait for a debounced filter pass.
   */
  private const WAIT = 5000;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->drupalLogin($this->drupalCreateUser(['administer modules']));
    $this->drupalGet('admin/modules');
    // The behavior moves every row into the matrix list on attach.
    $this->assertJsCondition("document.querySelectorAll('.module-matrix-list .module-matrix-list-inner').length > 0", self::WAIT);
  }

  /**
   * Tests the search text: machine name, operator and quoted phrase.
   */
  public function testSearchOperators(): void {
    // A machine name with an underscore matches only the machine name.
    $this->search('module_matrix');
    $this->assertJsCondition($this->rowVisibleJs('module_matrix'), self::WAIT);
    $this->assertJsCondition('!' . $this->rowVisibleJs('system'), self::WAIT);

    // requires:system keeps only rows whose requirements name system.
    // module_matrix.info.yml declares drupal:system.
    $this->search('requires:system');
    $this->assertJsCondition($this->rowVisibleJs('module_matrix'), self::WAIT);
    $this->assertJsCondition($this->everyVisibleRowJs("(el.dataset.requires || '').includes('system')"), self::WAIT);

    // A quoted phrase is one term, matched against the human name.
    $this->search('"module matrix"');
    $this->assertJsCondition($this->rowVisibleJs('module_matrix'), self::WAIT);
    $this->assertJsCondition('!' . $this->rowVisibleJs('system'), self::WAIT);

    // An unknown key is a plain term, so it matches nothing here.
    $this->search('foo:bar');
    $this->assertJsCondition($this->visibleCountJs() . ' === 0', self::WAIT);

    // Inherited Object keys are plain terms too, and filtering keeps working.
    $this->search('constructor:x');
    $this->assertJsCondition($this->visibleCountJs() . ' === 0', self::WAIT);
    $this->search('__proto__:x');
    $this->assertJsCondition($this->visibleCountJs() . ' === 0', self::WAIT);
    $this->search('module_matrix');
    $this->assertJsCondition($this->rowVisibleJs('module_matrix'), self::WAIT);
  }

  /**
   * Tests that an inherited Object key in the URL does not stop the page.
   */
  public function testInheritedKeyInUrl(): void {
    $this->loadExtend(['mm_q' => 'constructor:x']);
    $this->assertJsCondition('document.querySelector("#edit-text").value === "constructor:x"', self::WAIT);
    $this->assertJsCondition($this->visibleCountJs() . ' === 0', self::WAIT);
    // Init finished: the submit listener that keeps filters is wired.
    $this->assertJsCondition("document.querySelector('form#system-modules').dataset.mmUrlState === '1'", self::WAIT);
  }

  /**
   * Tests the Source group, the toggle, the On flag, the count and Reset.
   */
  public function testCheckboxGroupsToggleAndReset(): void {
    $assert = $this->assertSession();
    $page = $this->getSession()->getPage();

    // Source = Core hides module_matrix, which is never under core/.
    $this->clickInput('.source-filter input[value="core"]');
    $this->assertJsCondition('!' . $this->rowVisibleJs('module_matrix'), self::WAIT);
    $this->assertJsCondition($this->rowVisibleJs('system'), self::WAIT);
    $this->assertJsCondition($this->everyVisibleRowJs("el.dataset.source === 'core'"), self::WAIT);
    $this->clickInput('.source-filter input[value="core"]');

    // The pressed toggle hides system: every enabled module needs it.
    $toggle = $assert->elementExists('css', 'button.mm-toggle');
    $toggle->click();
    $this->assertSame('true', $toggle->getAttribute('aria-pressed'));
    $this->assertJsCondition('!' . $this->rowVisibleJs('system'), self::WAIT);
    $this->assertJsCondition($this->everyVisibleRowJs("el.dataset.notRequired === '1'"), self::WAIT);

    // A tick inside the closed More filters panel shows the "On" flag.
    $assert->elementExists('css', 'details.module-matrix-more .mm-more-on[hidden]');
    $this->clickInput('.stability-filter input[value="stable"]');
    $this->assertJsCondition("!document.querySelector('details.module-matrix-more .mm-more-on').hidden", self::WAIT);

    // The live region counts what is checked and the visible rows, joined
    // by a middle dot (event-manager.js announceResults): the pressed toggle
    // and one Stability tick make two.
    $this->assertJsCondition("/^2 checked · Showing \\d+ of \\d+ modules$/.test(document.querySelector('.mm-filter-count').textContent.trim())", self::WAIT);
    // Each tick counts, not each group: a second Stability tick makes three.
    $this->clickInput('.stability-filter input[value="beta"]');
    $this->assertJsCondition("/^3 checked · Showing \\d+ of \\d+ modules$/.test(document.querySelector('.mm-filter-count').textContent.trim())", self::WAIT);

    // Reset clears the text, every tick and the toggle, and shows all rows.
    $this->search('module');
    $page->pressButton('Reset');
    $this->assertJsCondition("document.querySelector('#edit-text').value === ''", self::WAIT);
    $this->assertJsCondition("document.querySelectorAll('.module-matrix-filters input[type=\"checkbox\"]:checked').length === 0", self::WAIT);
    $this->assertJsCondition("document.querySelector('button.mm-toggle').getAttribute('aria-pressed') === 'false'", self::WAIT);
    $this->assertJsCondition("document.querySelector('details.module-matrix-more .mm-more-on').hidden", self::WAIT);
    $this->assertJsCondition("document.querySelectorAll('.module-matrix-list .module-matrix-list-inner.hidden').length === 0", self::WAIT);
    $this->assertJsCondition("/^Showing (\\d+) of \\1 modules$/.test(document.querySelector('.mm-filter-count').textContent.trim())", self::WAIT);
  }

  /**
   * Tests that filters in the query string set the controls on load.
   */
  public function testUrlStateAppliedOnLoad(): void {
    $this->loadExtend(['mm_q' => 'views', 'mm_status' => '1']);
    $this->assertJsCondition("document.querySelector('#edit-text').value === 'views'", self::WAIT);
    $this->assertJsCondition("document.querySelector('.enable-filter input[value=\"1\"]').checked", self::WAIT);
    $this->assertJsCondition("!document.querySelector('.enable-filter input[value=\"0\"]').checked", self::WAIT);
    // The form posts back to the filtered URL.
    $this->assertJsCondition("document.querySelector('form#system-modules').getAttribute('action').includes('mm_q=views')", self::WAIT);
  }

  /**
   * Tests that a change writes the URL and Back restores the earlier view.
   */
  public function testBackRestoresPreviousState(): void {
    $this->clickInput('.source-filter input[value="core"]');
    $this->assertJsCondition("new URLSearchParams(location.search).get('mm_source') === 'core'", self::WAIT);

    $this->assertSession()->elementExists('css', 'button.mm-toggle')->click();
    $this->assertJsCondition("new URLSearchParams(location.search).get('mm_notreq') === '1'", self::WAIT);

    $this->getSession()->executeScript('history.back();');
    $this->assertJsCondition("document.querySelector('button.mm-toggle').getAttribute('aria-pressed') === 'false'", self::WAIT);
    $this->assertJsCondition("document.querySelector('.source-filter input[value=\"core\"]').checked", self::WAIT);
    $this->assertJsCondition($this->rowVisibleJs('system'), self::WAIT);

    $this->getSession()->executeScript('history.back();');
    $this->assertJsCondition("!document.querySelector('.source-filter input[value=\"core\"]').checked", self::WAIT);
    $this->assertJsCondition($this->rowVisibleJs('module_matrix'), self::WAIT);
  }

  /**
   * Tests that Save keeps the filters, with and without the confirm step.
   */
  public function testSaveKeepsFilters(): void {
    // automated_cron has no dependencies: Save redirects straight back.
    $this->loadExtend(['mm_q' => 'cron']);
    $this->assertJsCondition($this->rowVisibleJs('automated_cron'), self::WAIT);
    $this->clickInput('input[name="modules[automated_cron][enable]"]');
    $this->getSession()->getPage()->pressButton('Install');
    $this->assertJsCondition("document.querySelectorAll('.module-matrix-list .module-matrix-list-inner').length > 0", self::WAIT);
    $this->assertStringContainsString('mm_q=cron', $this->getSession()->getCurrentUrl());
    $this->assertJsCondition("document.querySelector('#edit-text').value === 'cron'", self::WAIT);

    // views_ui needs views: core's confirm step drops the query, and the
    // filters come back from sessionStorage.
    $this->loadExtend(['mm_q' => 'views']);
    $this->assertJsCondition($this->rowVisibleJs('views_ui'), self::WAIT);
    $this->clickInput('input[name="modules[views_ui][enable]"]');
    $this->getSession()->getPage()->pressButton('Install');
    // pressButton() does not wait for the next page: wait for the confirm
    // form's button before reading the address.
    $this->assertNotNull($this->assertSession()->waitForButton('Continue', self::WAIT));
    $this->assertSession()->addressMatches('#/admin/modules/list/confirm#');
    $this->getSession()->getPage()->pressButton('Continue');
    $this->assertJsCondition("document.querySelectorAll('.module-matrix-list .module-matrix-list-inner').length > 0", self::WAIT);
    $this->assertJsCondition("document.querySelector('#edit-text').value === 'views'", self::WAIT);
    $this->assertJsCondition("new URLSearchParams(location.search).get('mm_q') === 'views'", self::WAIT);
  }

  /**
   * Tests that values outside the rendered options are ignored.
   */
  public function testUrlValuesAreAllowlisted(): void {
    $markup = '<img id="mm-xss" src="x">';
    $this->loadExtend([
      'mm_status' => '<script>window.mmXss=1</script>,1',
      'mm_source' => 'nowhere',
      'mm_pkg' => $markup,
      'mm_q' => $markup,
    ]);
    // Only the allowed status value is ticked; the unknown source is not.
    $this->assertJsCondition("document.querySelector('.enable-filter input[value=\"1\"]').checked", self::WAIT);
    $this->assertJsCondition("document.querySelectorAll('.source-filter input:checked').length === 0", self::WAIT);
    // The text reaches the field as text, and nothing is parsed as markup.
    $this->assertJsCondition('document.querySelector("#edit-text").value === ' . json_encode($markup), self::WAIT);
    $this->assertJsCondition("document.getElementById('mm-xss') === null && typeof window.mmXss === 'undefined'", self::WAIT);
    // An unknown package leaves "All modules" active.
    $this->assertJsCondition("document.querySelector('.module-matrix-sidebar .package-link-all').classList.contains('active')", self::WAIT);
  }

  /**
   * Loads the Extend page with a query and waits for the list.
   *
   * @param array<string, string> $query
   *   Query keys and values.
   */
  private function loadExtend(array $query): void {
    $this->drupalGet('admin/modules', ['query' => $query]);
    $this->assertJsCondition("document.querySelectorAll('.module-matrix-list .module-matrix-list-inner').length > 0", self::WAIT);
  }

  /**
   * Types into the search field, replacing what was there.
   */
  private function search(string $text): void {
    $this->getSession()->getPage()->fillField('edit-text', $text);
  }

  /**
   * Clicks a checkbox the module draws as a chip (the input itself is hidden).
   */
  private function clickInput(string $selector): void {
    $this->assertSession()->elementExists('css', $selector);
    $this->getSession()->executeScript('document.querySelector(' . json_encode($selector) . ').click();');
  }

  /**
   * JS expression: the row for a machine name exists and is not hidden.
   */
  private function rowVisibleJs(string $machine_name): string {
    $selector = json_encode('.module-matrix-list .name-package[data-machine-name="' . $machine_name . '"]');
    return "(function(){var n=document.querySelector($selector);return !!n && !n.closest('.module-matrix-list-inner').classList.contains('hidden');})()";
  }

  /**
   * JS expression: number of visible rows.
   */
  private function visibleCountJs(): string {
    return "document.querySelectorAll('.module-matrix-list .module-matrix-list-inner:not(.hidden)').length";
  }

  /**
   * JS expression: every visible row's .name-package (el) passes a check.
   */
  private function everyVisibleRowJs(string $check): string {
    return "Array.from(document.querySelectorAll('.module-matrix-list .module-matrix-list-inner:not(.hidden) .name-package')).every(function(el){return $check;})";
  }

}
