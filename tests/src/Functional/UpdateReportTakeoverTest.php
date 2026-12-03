<?php

declare(strict_types=1);

namespace Drupal\Tests\module_matrix\Functional;

use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the Module Matrix takeover of the Available updates report.
 *
 * Needs the Update Manager to hold project data. update_test serves fake
 * release data; whether it fills the report without a seeded fetch needs
 * checking at the release gate (written, not run).
 *
 * @group module_matrix
 */
#[Group('module_matrix')]
#[RunTestsInSeparateProcesses]
class UpdateReportTakeoverTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['module_matrix', 'update', 'update_test'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * Tests the report with the switch on: wrapper, tiles, rail, core items.
   */
  public function testTakeoverOn(): void {
    $this->config('module_matrix.settings')->set('update_pages', TRUE)->save();
    $this->drupalLogin($this->drupalCreateUser(['administer site configuration', 'view update notifications']));
    $this->drupalGet('admin/reports/updates');
    $this->assertSession()->statusCodeEquals(200);
    $assert = $this->assertSession();

    $assert->elementExists('css', '.mm-updates.mm-updates--report');
    // The report top sits above the rail and the list; the rail stays
    // (owner, 2026-12-02).
    $assert->elementExists('css', 'section.mm-update-health');
    $assert->elementsCount('css', 'section.mm-update-health button[data-mm-tile][aria-pressed]', 3);
    $assert->elementExists('css', 'aside.mm-update-rail[aria-label]');
    $assert->elementExists('css', '.mm-update-layout > aside.mm-update-rail + .mm-update-list');
    // Core items kept: last checked, Check manually, status text and icon,
    // title, installed version.
    $assert->elementExists('css', '.mm-update-lastcheck');
    $assert->pageTextContains('Last checked:');
    $assert->linkExists('Check manually');
    // Groups (S16): a flat list, no "Up to date" fold, no core heading.
    $assert->elementExists('css', '.mm-update-group[data-mm-group]');
    $assert->elementNotExists('css', 'details.mm-update-upto');
    $assert->elementNotExists('css', '.mm-update-group--core h2');
    $assert->elementExists('css', '.mm-update-row .project-update__status');
    // The status icon is the module's own icon inside core's status class.
    $assert->elementExists('css', '.mm-update-row .project-update__status .mm-i[aria-hidden="true"]');
    // Core's title class is kept on the summary, without core's link: a link
    // inside <summary> would compete with the disclosure toggle. The project
    // page link sits in the facts list and needs fetched release data.
    $assert->elementExists('css', '.mm-update-row summary .project-update__title .mm-update-project__name');
    $assert->elementNotExists('css', '.mm-update-row summary a');
    $assert->elementExists('css', '.mm-update-row[data-mm-update]');
    // Core's row status class is kept.
    $assert->elementExists('css', '.mm-update-row.color-success, .mm-update-row.color-warning, .mm-update-row.color-error');
    // Installed and uninstalled wording, not Enabled and Disabled.
    $assert->elementExists('css', 'details.mm-update-project > summary');
    $assert->elementNotExists('css', 'details.mm-update-includes');
    $assert->pageTextNotContains('Enabled:');
    $assert->pageTextNotContains('Disabled:');
    // The 1.2.0 filter panel is placed by the template.
    $assert->elementExists('css', '.mm-update-filterbar form.mm-update-filters');
  }

  /**
   * Tests the report with the switch off: core markup, no filter form.
   */
  public function testTakeoverOff(): void {
    $this->config('module_matrix.settings')->set('update_pages', FALSE)->save();
    $this->drupalLogin($this->drupalCreateUser(['administer site configuration', 'view update notifications']));
    $this->drupalGet('admin/reports/updates');
    $this->assertSession()->statusCodeEquals(200);
    $assert = $this->assertSession();

    $assert->elementNotExists('css', '.mm-updates');
    $assert->elementNotExists('css', '.mm-update-health');
    $assert->elementNotExists('css', '.mm-update-rail');
    $assert->elementNotExists('css', '.mm-update-project');
    // Core's own table and its items.
    $assert->elementExists('css', 'table.update');
    $assert->linkExists('Check manually');
    // Owner, 2026-12-01: switch off also removes the 1.2.0 search and status
    // filter from the report; the core page is fully untouched.
    $assert->elementNotExists('css', 'form.mm-update-filters');
    $assert->elementNotExists('css', '.mm-update-filterbar');
  }

}
