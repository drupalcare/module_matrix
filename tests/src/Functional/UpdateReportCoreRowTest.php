<?php

declare(strict_types=1);

namespace Drupal\Tests\module_matrix\Functional;

use Drupal\Tests\module_matrix\Traits\UpdateTestInfoKeyTrait;
use Drupal\Core\Url;
use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the Drupal core item of the Available updates report.
 *
 * Only the core item speaks: a mood face and one speech line, no logo. The
 * mood follows the status of the core project (up to date is happy, a newer
 * release is alert, a security or unsupported release is panic). Other
 * projects get none of it.
 *
 * Fixture: the same update_test keys as UpdateAccordionTest. Core is on
 * 8.0.0 and current (happy); aaa_update_test has a security release and is
 * not core, so it has no face. Written, not run (release gate): whether the
 * update_test feed gives core a "current" status here needs checking.
 *
 * @group module_matrix
 */
#[Group('module_matrix')]
#[RunTestsInSeparateProcesses]
class UpdateReportCoreRowTest extends BrowserTestBase {

  use UpdateTestInfoKeyTrait;

  /**
   * Core's item, at the top of the list (no core heading, no fold).
   */
  private const CORE_ITEM = '.mm-update-row[data-mm-machine="drupal"] details.mm-update-project';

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
      'view update notifications',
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
   * Core, up to date: the happy face and the speech line, no logo.
   */
  public function testCoreItemIsHappyWhenCurrent(): void {
    $this->drupalGet('admin/reports/updates');
    $assert = $this->assertSession();

    $assert->elementExists('css', self::CORE_ITEM . '.mm-update-project--core.mm-update-project--mood-happy');
    // The happy face is inlined and decorative.
    $assert->elementExists('css', self::CORE_ITEM . ' > summary .mm-update-core__speaker[aria-hidden="true"] svg.mm-core-face--happy');
    $assert->elementNotExists('css', self::CORE_ITEM . ' svg.mm-core-face--alert');
    $assert->elementNotExists('css', self::CORE_ITEM . ' svg.mm-core-face--panic');
    // No Drupal logo on the core row (owner, 2026-12-02).
    $assert->elementNotExists('css', self::CORE_ITEM . ' img');
    // The speech line holds the installed version; the status word stays.
    $line = $assert->elementExists('css', self::CORE_ITEM . ' > summary .mm-update-core__say');
    $this->assertStringContainsString('8.0.0', $line->getText());
    $this->assertStringContainsString('up to date', $line->getText());
    $assert->elementExists('css', self::CORE_ITEM . ' > summary .project-update__status');
  }

  /**
   * Other projects have no face and no speech line.
   */
  public function testOtherProjectsHaveNoFace(): void {
    $this->drupalGet('admin/reports/updates');
    $assert = $this->assertSession();

    $other = '.mm-update-row[data-mm-machine="aaa_update_test"] details.mm-update-project';
    $assert->elementExists('css', $other);
    $assert->elementNotExists('css', $other . '.mm-update-project--core');
    $assert->elementNotExists('css', $other . ' svg.mm-core-face');
    $assert->elementNotExists('css', $other . ' .mm-update-core__say');
    // Exactly one core item speaks on the whole report.
    $assert->elementsCount('css', '.mm-update-core__say', 1);
  }

  /**
   * The flat list: no fold, no core heading, a status message per group.
   *
   * Owner 2026-12-02 (S16). Core's group label "Drupal core" gives the id
   * drupal-core (Html::getId); that core lists aaa_update_test alone in the
   * Modules group here needs checking at the release gate.
   */
  public function testFlatListLayout(): void {
    $this->drupalGet('admin/reports/updates');
    $assert = $this->assertSession();

    // No "Up to date (N)" fold anywhere; every row is a direct item.
    $assert->elementNotExists('css', 'details.mm-update-upto');
    $assert->elementNotExists('css', '.mm-update-rows--folded');
    $assert->elementExists('css', '.mm-update-group > .mm-update-rows > .mm-update-row[data-mm-machine="drupal"]');
    $assert->elementExists('css', '.mm-update-group > .mm-update-rows > .mm-update-row[data-mm-machine="aaa_update_test"]');

    // Core: the first group, no heading and no count, the rail target id
    // kept on the section.
    $first = $assert->elementExists('xpath', '(//section[@data-mm-group])[1]');
    $this->assertStringContainsString('mm-update-group--core', (string) $first->getAttribute('class'));
    $this->assertSame('mm-update-type-drupal-core', $first->getAttribute('id'));
    $this->assertNotEmpty($first->getAttribute('aria-label'));
    $assert->elementNotExists('css', '.mm-update-group--core h2');
    $assert->elementNotExists('css', '.mm-update-group__count');
    $assert->elementExists('css', '.mm-update-group--core ' . self::CORE_ITEM);

    // Modules keeps its heading; beside it the group message counts the
    // projects that need attention (aaa_update_test has a security release).
    $assert->elementExists('css', '.mm-update-group:not(.mm-update-group--core) > .mm-update-group__head > h2');
    $message = $assert->elementExists('css', '.mm-update-group__head > p.mm-update-group__status.mm-update-group__status--attention');
    $this->assertMatchesRegularExpression('/\b\d+ needs? attention\b/', $message->getText());
    $this->assertStringNotContainsString('All up to date', $message->getText());
  }

}
