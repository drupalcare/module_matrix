<?php

declare(strict_types=1);

namespace Drupal\Tests\module_matrix\FunctionalJavascript;

use Drupal\FunctionalJavascriptTests\WebDriverTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that the Extend filters read the PHP group registry.
 *
 * Covers one filter pass per checkbox change, one listener per control
 * after API.refresh(), the group list from drupalSettings and 1.1.x URL
 * keys restoring the same state.
 *
 * @group module_matrix
 */
#[Group('module_matrix')]
#[RunTestsInSeparateProcesses]
class FilterSingleSourceTest extends WebDriverTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['module_matrix'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * Time in milliseconds to wait for the script.
   */
  private const WAIT = 5000;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->drupalLogin($this->drupalCreateUser(['administer modules']));
  }

  /**
   * Waits until the behavior has built the matrix list.
   */
  private function waitForMatrix(): void {
    $this->assertJsCondition("document.querySelectorAll('.module-matrix-list .module-matrix-list-inner').length > 0", self::WAIT);
  }

  /**
   * Counts FilterManager.applyFilterState() calls in window.mmPasses.
   */
  private function installPassSpy(): void {
    $this->getSession()->executeScript(<<<'JS'
      window.mmPasses = 0;
      const fm = window.ModuleMatrix.FilterManager;
      const original = fm.applyFilterState;
      fm.applyFilterState = function (...args) {
        window.mmPasses += 1;
        return original.apply(this, args);
      };
      JS);
  }

  /**
   * Tests the group list and the keys the script reads from it.
   */
  public function testGroupsFromSettings(): void {
    $this->drupalGet('admin/modules');
    $this->waitForMatrix();
    $keys = $this->getSession()->evaluateScript("window.ModuleMatrix.Constants.getGroups().map((g) => g.key + ':' + g.inMore).join(',')");
    $this->assertSame('status:false,source:false,lifecycle:true,stability:true', $keys);
    // Inputs only: the wrapper carries data-mm-group too and is not counted.
    $inputs = $this->getSession()->evaluateScript("Object.values(window.ModuleMatrix.Constants.getGroupInputs(document)).every((list) => list.length > 0 && list.every((el) => el.tagName === 'INPUT'))");
    $this->assertTrue($inputs);
  }

  /**
   * Tests that one checkbox change runs one filter pass and one history entry.
   */
  public function testOnePassPerChange(): void {
    $this->drupalGet('admin/modules');
    $this->waitForMatrix();
    $this->installPassSpy();
    $before = (int) $this->getSession()->evaluateScript('window.history.length');
    $this->getSession()->getPage()->find('css', 'input[data-mm-group="status"][value="1"]')->click();
    $this->assertJsCondition("new URLSearchParams(location.search).get('mm_status') === '1'", self::WAIT);
    $this->assertSame(1, (int) $this->getSession()->evaluateScript('window.mmPasses'));
    $this->assertSame($before + 1, (int) $this->getSession()->evaluateScript('window.history.length'));
  }

  /**
   * Tests that API.refresh() leaves one listener per control.
   */
  public function testRefreshKeepsOneListener(): void {
    $this->drupalGet('admin/modules');
    $this->waitForMatrix();
    $this->getSession()->executeScript('window.ModuleMatrix.API.refresh();');
    $this->waitForMatrix();
    $this->installPassSpy();
    $this->getSession()->getPage()->find('css', 'input[data-mm-group="source"]')->click();
    $this->assertJsCondition("new URLSearchParams(location.search).has('mm_source')", self::WAIT);
    $this->assertSame(1, (int) $this->getSession()->evaluateScript('window.mmPasses'));
  }

  /**
   * Tests that a 1.1.x URL restores the same controls.
   */
  public function testLegacyUrlKeysRestore(): void {
    $this->drupalGet('admin/modules', ['query' => ['mm_status' => '1', 'mm_stability' => 'stable']]);
    $this->waitForMatrix();
    $this->assertJsCondition("document.querySelector('input[data-mm-group=\"status\"][value=\"1\"]').checked", self::WAIT);
    $this->assertJsCondition("!document.querySelector('input[data-mm-group=\"status\"][value=\"0\"]').checked", self::WAIT);
    // Stability sits behind More filters, so the "On" flag shows.
    $this->assertJsCondition("!document.querySelector('.mm-more-on').hidden", self::WAIT);
  }

}
