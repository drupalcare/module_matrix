<?php

declare(strict_types=1);

namespace Drupal\Tests\module_matrix\Functional;

use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the filter panel markup on the Extend page.
 *
 * @group module_matrix
 */
#[Group('module_matrix')]
#[RunTestsInSeparateProcesses]
class FilterPanelTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['module_matrix'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * Tests the Source group, More filters, the toggle and the live region.
   */
  public function testFilterPanelMarkup(): void {
    $this->drupalLogin($this->drupalCreateUser(['administer modules']));
    $this->drupalGet('admin/modules');
    $this->assertSession()->statusCodeEquals(200);
    $assert = $this->assertSession();

    // Source is one checkboxes group with three options.
    $assert->elementExists('css', '.module-matrix-source .source-filter');
    $this->assertCount(3, $this->getSession()->getPage()->findAll('css', '.source-filter input[type="checkbox"]'), 'Source offers exactly three options.');
    foreach (['core', 'contrib', 'custom'] as $value) {
      $assert->elementExists('css', '.source-filter input[type="checkbox"][value="' . $value . '"]');
    }

    // Lifecycle and Stability sit inside a closed "More filters" details.
    $assert->elementExists('css', 'details.module-matrix-more:not([open])');
    $assert->elementTextContains('css', 'details.module-matrix-more > summary', 'More filters');
    $assert->elementExists('css', 'details.module-matrix-more .lifecycle-filter');
    $assert->elementExists('css', 'details.module-matrix-more .stability-filter');
    // Status and Source stay outside it.
    $assert->elementNotExists('css', 'details.module-matrix-more .enable-filter');
    $assert->elementNotExists('css', 'details.module-matrix-more .source-filter');
    // The "On" flag exists and is hidden until the script shows it.
    $assert->elementExists('css', 'details.module-matrix-more > summary .mm-more-on[hidden]');

    // Not required is a plain button, off by default.
    $toggle = $assert->elementExists('css', 'button.mm-toggle');
    $this->assertSame('Not required', trim($toggle->getText()));
    $this->assertSame('button', $toggle->getAttribute('type'));
    $this->assertSame('false', $toggle->getAttribute('aria-pressed'));

    // The live region exists.
    $assert->elementExists('css', '.mm-filter-count[aria-live="polite"][role="status"]');

    // The search field keeps its title and explains the operators.
    $assert->fieldExists('Search Modules');
    $assert->elementTextContains('css', '#edit-text--description', 'requires:name');
  }

}
