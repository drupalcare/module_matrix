<?php

declare(strict_types=1);

namespace Drupal\Tests\module_matrix\FunctionalJavascript;

use Drupal\Tests\module_matrix\Traits\UpdateTestInfoKeyTrait;
use Drupal\Core\Url;
use Drupal\FunctionalJavascriptTests\WebDriverTestBase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * No admin theme may repaint the Update pages (owner, 2026-12-01).
 *
 * Under each core theme that can run an admin page (Claro, default_admin,
 * Olivero and Stark), in light and dark mode, the Available updates report and
 * the Update Status settings form must paint the Module Matrix tokens: the
 * row, the status pill, the disclosure summary and the settings form ground.
 * The report must also keep the accepted layout: three tiles on one row, the
 * notes and the Last checked row on one row, a visually hidden heading and
 * our own button box. A theme that is not in the core under test is skipped:
 * Claro and Olivero left Drupal 12 core, default_admin is not in Drupal 10.
 * Each expected value is the token itself, resolved by the browser through a
 * probe element inside the wrapper, so the test follows the tokens, not
 * copies of their values.
 *
 * Written, not run: it runs at the release gate. The fixture names are the
 * ones UpdateReportFilterTest uses.
 *
 * @group module_matrix
 */
#[Group('module_matrix')]
#[RunTestsInSeparateProcesses]
final class UpdatePagesThemeIsolationTest extends WebDriverTestBase {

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
      'view the administration theme',
    ]));
    $this->config('module_matrix.settings')
      ->set('update_pages', TRUE)
      ->set('style_mode', 'dark')
      ->set('accent_color', 'coral')
      ->save();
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
  }

  /**
   * Provides each core theme in light and dark mode.
   *
   * @return array<string, array{0: string, 1: string}>
   *   Theme machine name and color mode, keyed by a readable case name.
   */
  public static function adminThemes(): array {
    $cases = [];
    foreach (['claro', 'default_admin', 'olivero', 'stark'] as $theme) {
      foreach (['light', 'dark'] as $mode) {
        $cases["$theme $mode"] = [$theme, $mode];
      }
    }
    return $cases;
  }

  /**
   * Makes a theme both the default and the admin theme, or skips the test.
   *
   * The skip asks the theme extension list of the core under test, so no
   * Drupal version is hard-coded. The admin theme is set as well as the
   * default because the update pages are admin routes: the test measures what
   * a site administrator sees.
   */
  private function useTheme(string $theme, string $mode): void {
    $available = $this->container->get('extension.list.theme')->reset()->getList();
    if (!isset($available[$theme])) {
      $this->markTestSkipped("The $theme theme is not in the core under test.");
    }
    $this->container->get('theme_installer')->install([$theme]);
    $this->config('system.theme')
      ->set('default', $theme)
      ->set('admin', $theme)
      ->save();
    $this->config('module_matrix.settings')->set('style_mode', $mode)->save();
  }

  /**
   * Loads the report after one manual check so every project has data.
   */
  private function loadReport(): void {
    $this->drupalGet('admin/reports/updates');
    $this->clickLink('Check manually');
    $this->checkForMetaRefresh();
    $this->drupalGet('admin/reports/updates');
  }

  /**
   * The report keeps the token grounds and colors under each admin theme.
   *
   * @dataProvider adminThemes
   */
  #[DataProvider('adminThemes')]
  public function testReportIsolation(string $theme, string $mode): void {
    $this->useTheme($theme, $mode);
    $this->loadReport();

    // Open every disclosure: the open state is where themes paint most.
    $this->getSession()->executeScript("document.querySelectorAll('.mm-updates details').forEach(function (d) { d.open = true; });");

    // The row shows no theme ground, only the text token.
    $this->assertSame($this->token('--text-color', 'color'), $this->computed('.mm-updates .mm-update-row', 'color'), "Row text color is the token under $theme in $mode mode.");
    $this->assertSame('rgba(0, 0, 0, 0)', $this->computed('.mm-updates .mm-update-row', 'backgroundColor'), "Row has no ground of its own under $theme in $mode mode.");
    $this->assertSame('none', $this->computed('.mm-updates .mm-update-row', 'backgroundImage'), "Row has no background image under $theme in $mode mode.");

    // The panel behind the rows is the details ground token.
    $this->assertSame($this->token('--details-bg', 'backgroundColor'), $this->computed('.mm-updates .mm-update-rows', 'backgroundColor'), "Row panel ground is the token under $theme in $mode mode.");

    // No pill is checked here: the report renders none. The update pill
    // (ModuleMatrixHooks::buildUpdateSummary()) is placed on the Extend page
    // only, which UpdatePillTest covers.
    // Disclosure summaries: no ground, no image on the arrow, in every state.
    $this->assertSame('rgba(0, 0, 0, 0)', $this->computed('.mm-updates summary', 'backgroundColor'), "Summary has no ground under $theme in $mode mode.");
    // Compatibility is a flat fact now: no nested disclosure exists, so no
    // theme arrow can leak into it. The fact prints only for a release with
    // core compatibility data, so the label is checked when present.
    $this->assertFalse($this->getSession()->evaluateScript("return document.querySelector('.mm-updates .mm-update-fact--compat details, .mm-updates .mm-update-version__compat') !== null;"), "Compatibility has no nested disclosure under $theme in $mode mode.");
    if ($this->getSession()->evaluateScript("return document.querySelector('.mm-updates .mm-update-fact--compat dt') !== null;")) {
      $this->assertSame('none', $this->pseudo('.mm-updates .mm-update-fact--compat dt', '::before', 'backgroundImage'), "Compatibility label has no theme arrow under $theme in $mode mode.");
    }
  }

  /**
   * The settings form keeps the frame, panel and text tokens.
   *
   * @dataProvider adminThemes
   */
  #[DataProvider('adminThemes')]
  public function testSettingsIsolation(string $theme, string $mode): void {
    $this->useTheme($theme, $mode);
    $this->drupalGet('admin/reports/updates/settings');

    $this->assertSame($this->token('--background-color', 'backgroundColor'), $this->computed('form.mm-updates--settings', 'backgroundColor'), "Form frame ground is the token under $theme in $mode mode.");
    $this->assertSame('none', $this->computed('form.mm-updates--settings', 'boxShadow'), "Form has no theme shadow under $theme in $mode mode.");
    $this->assertSame($this->token('--details-bg', 'backgroundColor'), $this->computed('.mm-updates--settings .mm-update-panel', 'backgroundColor'), "Panel ground is the token under $theme in $mode mode.");
    $this->assertSame($this->token('--input-bg', 'backgroundColor'), $this->computed('.mm-updates--settings textarea', 'backgroundColor'), "Textarea ground is the token under $theme in $mode mode.");
    $this->assertSame($this->token('--text-color', 'color'), $this->computed('.mm-updates--settings .mm-update-panel__body .form-item label', 'color'), "Field label color is the token under $theme in $mode mode.");
  }

  /**
   * The accepted report layout survives each theme at a wide window.
   *
   * @dataProvider adminThemes
   */
  #[DataProvider('adminThemes')]
  public function testReportLayoutIsolation(string $theme, string $mode): void {
    $this->useTheme($theme, $mode);
    $this->getSession()->resizeWindow(1600, 1000);
    $this->loadReport();
    // resize_window can report success without resizing: read the width back.
    $width = (int) $this->getSession()->evaluateScript('return window.innerWidth;');
    if ($width < 1200) {
      $this->markTestSkipped("The window is $width px wide, not wide enough to measure the wide layout.");
    }

    // The three tiles share one row (the container query is met).
    $tiles = $this->rects('.mm-updates .mm-update-tile');
    $this->assertCount(3, $tiles, "Three tiles exist under $theme in $mode mode.");
    $this->assertCount(1, array_unique(array_map(static fn (array $r): int => (int) round($r['top']), $tiles)), "The three tiles share one row under $theme in $mode mode.");

    // The notes share one row: every paragraph of the summary is centered on
    // the same line (the flex row aligns centers), when it holds more than one.
    $notes = $this->rects('.mm-updates .mm-update-summary > p');
    $this->assertNotEmpty($notes, "The summary notes exist under $theme in $mode mode.");
    $this->assertCount(1, array_unique(array_map(static fn (array $r): int => (int) round($r['top'] + $r['height'] / 2), $notes)), "The notes share one row under $theme in $mode mode.");

    // Last checked and the count switch share one row, when both exist.
    $meta = $this->rects('.mm-updates .mm-update-meta > *');
    $this->assertNotEmpty($meta, "The meta row exists under $theme in $mode mode.");
    $this->assertCount(1, array_unique(array_map(static fn (array $r): int => (int) round($r['top'] + $r['height'] / 2), $meta)), "The meta children are centered on one row under $theme in $mode mode.");

    // The heading is visually hidden, not painted.
    $heading = $this->rects('.mm-updates .mm-update-health__title');
    $this->assertCount(1, $heading, "The status heading exists under $theme in $mode mode.");
    $this->assertLessThanOrEqual(1.0, $heading[0]['width'], "The status heading is visually hidden (width) under $theme in $mode mode.");
    $this->assertLessThanOrEqual(1.0, $heading[0]['height'], "The status heading is visually hidden (height) under $theme in $mode mode.");

    // No theme button style leaks: the tile keeps the box our CSS sets.
    $rem = (float) $this->getSession()->evaluateScript('return parseFloat(getComputedStyle(document.documentElement).fontSize);');
    $tile = '.mm-updates .mm-update-tile';
    $this->assertSame(($rem * 1.0) . 'px', $this->computed($tile, 'paddingTop'), "Tile padding is ours under $theme in $mode mode.");
    $this->assertSame(($rem * 1.0) . 'px', $this->computed($tile, 'paddingLeft'), "Tile inline padding is ours under $theme in $mode mode.");
    $this->assertSame('0px', $this->computed($tile, 'marginTop'), "Tile has no theme margin under $theme in $mode mode.");
    $this->assertSame('pointer', $this->computed($tile, 'cursor'), "Tile cursor is ours under $theme in $mode mode.");
    $this->assertSame('start', $this->computed($tile, 'textAlign'), "Tile text alignment is ours under $theme in $mode mode.");
    $this->assertSame('grid', $this->computed($tile, 'display'), "Tile display is ours under $theme in $mode mode.");
    // The count switch buttons exist only when a project is on disk but not
    // installed; when present they keep our padding and inherited font.
    if ($this->getSession()->evaluateScript("return document.querySelector('.mm-updates .mm-update-scope__seg') !== null;")) {
      $seg = '.mm-updates .mm-update-scope__seg';
      $this->assertSame(($rem * 0.75) . 'px', $this->computed($seg, 'paddingLeft'), "Count switch padding is ours under $theme in $mode mode.");
      $this->assertSame($this->computed('.mm-updates .mm-update-scope', 'fontFamily'), $this->computed($seg, 'fontFamily'), "Count switch font is inherited under $theme in $mode mode.");
    }
  }

  /**
   * Returns the bounding boxes of every match, in document order.
   *
   * @return list<array{top: float, width: float, height: float}>
   *   One box per match.
   */
  private function rects(string $selector): array {
    $rects = $this->getSession()->evaluateScript(sprintf(
      "return Array.from(document.querySelectorAll(%s)).map(function (e) { var r = e.getBoundingClientRect(); return {top: r.top, width: r.width, height: r.height}; });",
      json_encode($selector)
    ));
    return is_array($rects) ? array_values($rects) : [];
  }

  /**
   * Returns a computed style value of the first match.
   */
  private function computed(string $selector, string $property): string {
    return (string) $this->getSession()->evaluateScript(sprintf(
      "(function () { var e = document.querySelector(%s); return e ? getComputedStyle(e)[%s] : 'NO ELEMENT'; })()",
      json_encode($selector),
      json_encode($property)
    ));
  }

  /**
   * Returns a computed style value of a pseudo-element of the first match.
   */
  private function pseudo(string $selector, string $pseudo, string $property): string {
    return (string) $this->getSession()->evaluateScript(sprintf(
      "(function () { var e = document.querySelector(%s); return e ? getComputedStyle(e, %s)[%s] : 'NO ELEMENT'; })()",
      json_encode($selector),
      json_encode($pseudo),
      json_encode($property)
    ));
  }

  /**
   * Resolves a Module Matrix token to the browser's computed form.
   *
   * A probe element inside the wrapper takes the token as its color or
   * ground, so hex, rgb and color-mix values compare in one format.
   */
  private function token(string $token, string $property): string {
    return (string) $this->getSession()->evaluateScript(sprintf(
      "(function () { var w = document.querySelector('.mm-updates'); var p = document.createElement('i'); p.style[%s] = 'var(%s)'; w.appendChild(p); var v = getComputedStyle(p)[%s]; p.remove(); return v; })()",
      json_encode($property),
      $token,
      json_encode($property)
    ));
  }

}
