<?php

declare(strict_types=1);

namespace Drupal\Tests\module_matrix\Functional;

use Drupal\module_matrix\ComposerCommand;
use Drupal\module_matrix\UpdateStatus;
use Drupal\Tests\update\Functional\UpdateTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the copy command box on the Available updates report (1.2.0).
 *
 * The Composer rule: a command appears only for a contrib project whose
 * package drupal/<project> Composer manages at the extension's own folder.
 * aaa_update_test is a core test module, so Composer has no package for it
 * here: no command and no box. Drupal core never gets a command, only the
 * drupal.org guide link. Written, not run: the release-history fixture names
 * need checking at the release gate.
 *
 * @group module_matrix
 */
#[Group('module_matrix')]
#[RunTestsInSeparateProcesses]
class UpdateReportComposerCommandTest extends UpdateTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'module_matrix',
    'update',
    'update_test',
    'aaa_update_test',
  ];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * Tests that outdated core and an outdated non-Composer module add no box.
   */
  public function testNoCommandWhenComposerRuleFails(): void {
    $this->openReportWithUpdates();
    $assert = $this->assertSession();

    // The takeover is on and both projects need an update.
    $assert->elementExists('css', '.mm-updates .mm-update-health');
    $assert->elementExists('css', '.mm-update-row[data-mm-machine="aaa_update_test"]');
    // The module is not a Composer package here: no box, no copy button.
    $assert->elementNotExists('css', '.mm-update-composer');
    $assert->elementNotExists('css', '[data-mm-copy]');
    $assert->pageTextNotContains('composer update');
    $assert->pageTextNotContains('Command for Composer sites');
  }

  /**
   * Tests that core gets the guide link and never a command.
   */
  public function testCoreNeverGetsCommand(): void {
    $this->openReportWithUpdates();
    $assert = $this->assertSession();

    $assert->elementExists('css', '.mm-update-composer__core');
    $assert->linkByHrefExists(ComposerCommand::CORE_GUIDE_URL);
    // No command text names core, with or without a box.
    $assert->pageTextNotContains('drupal/core');
    $assert->pageTextNotContains('drupal/drupal');
    $assert->elementNotExists('css', '[data-mm-copy*="drupal/core"]');
    $assert->elementNotExists('css', '[data-mm-copy*="drupal/drupal"]');
  }

  /**
   * Tests that the tile labels on the page are the ones UpdateStatus names.
   */
  public function testTileLabelsComeFromOneHome(): void {
    $this->openReportWithUpdates();
    $assert = $this->assertSession();

    foreach (UpdateStatus::tileLabels() as $tile => $label) {
      $assert->elementTextContains('css', '.mm-update-tile[data-mm-tile="' . $tile . '"] .mm-update-tile__l', (string) $label);
    }
  }

  /**
   * Seeds an outdated core and an outdated contrib module, opens the report.
   */
  protected function openReportWithUpdates(): void {
    $this->config('module_matrix.settings')->set('update_pages', TRUE)->save();
    $this->mockDefaultExtensionsInfo(['version' => '8.0.0']);
    $this->mockInstalledExtensionsInfo([
      'aaa_update_test' => [
        'project' => 'aaa_update_test',
        'version' => '8.x-1.1',
        'hidden' => FALSE,
      ],
    ]);
    $this->drupalLogin($this->drupalCreateUser(['administer site configuration', 'view update notifications']));
    $this->refreshUpdateStatus([
      'drupal' => '8.1.1',
      'aaa_update_test' => 'sec.8.x-1.1_8.x-1.2',
    ]);
    $this->drupalGet('admin/reports/updates');
    $this->assertSession()->statusCodeEquals(200);
  }

}
