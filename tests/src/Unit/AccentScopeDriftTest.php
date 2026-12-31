<?php

declare(strict_types=1);

namespace Drupal\Tests\module_matrix\Unit;

use Drupal\module_matrix\Form\ModuleMatrixSettingsForm;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Drift test: the color tokens and shared parts have one home each.
 *
 * Goes red when an accent file stops scoping its tokens to the Update pages
 * (.mm-updates) or to the two Extend forms, when its accent color differs
 * from ModuleMatrixSettingsForm::ACCENTS, when the shared style file loses its
 * .mm-updates twin for an Uninstall selector, or when the icon map names a
 * file that is not in icons/.
 *
 * @group module_matrix
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('module_matrix')]
class AccentScopeDriftTest extends UnitTestCase {

  /**
   * Returns the module root.
   */
  private static function root(): string {
    return dirname(__DIR__, 3);
  }

  /**
   * Parses a stylesheet into rules: comments removed, selectors normalized.
   *
   * Comments are stripped first and every run of whitespace (including the line
   * breaks a formatter puts inside a selector list) becomes one space, so the
   * guards below do not depend on how Prettier wrapped the file.
   *
   * @return list<array{selectors: list<string>, body: string}>
   *   One entry per rule block, in file order.
   */
  public static function parseRules(string $css): array {
    $css = (string) preg_replace('~/\*.*?\*/~s', '', $css);
    $rules = [];
    preg_match_all('/([^{}]+)\{([^{}]*)\}/', $css, $blocks, PREG_SET_ORDER);
    foreach ($blocks as $block) {
      $selectors = [];
      $depth = 0;
      $current = '';
      foreach (str_split($block[1]) as $char) {
        if ($char === '(' || $char === '[') {
          $depth++;
        }
        elseif ($char === ')' || $char === ']') {
          $depth--;
        }
        if ($char === ',' && $depth === 0) {
          $selectors[] = $current;
          $current = '';
          continue;
        }
        $current .= $char;
      }
      $selectors[] = $current;
      $rules[] = [
        'selectors' => array_values(array_filter(array_map(
          static fn (string $selector): string => trim((string) preg_replace('/\s+/', ' ', $selector)),
          $selectors
        ))),
        'body' => $block[2],
      ];
    }
    return $rules;
  }

  /**
   * Provides every light and dark accent file.
   *
   * @return array<string, array{string, string, int}>
   *   Keyed by mode and accent: mode, accent, ACCENTS color index.
   */
  public static function accentFiles(): array {
    $cases = [];
    foreach (array_keys(ModuleMatrixSettingsForm::ACCENTS) as $accent) {
      $cases["light $accent"] = ['light', $accent, 0];
      $cases["dark $accent"] = ['dark', $accent, 1];
    }
    return $cases;
  }

  /**
   * Every accent file scopes its tokens to Extend, Uninstall and Update pages.
   *
   * @dataProvider accentFiles
   */
  #[DataProvider('accentFiles')]
  public function testAccentFileScope(string $mode, string $accent, int $index): void {
    $file = self::root() . "/css/accent/module-matrix.$mode.$accent.css";
    $this->assertFileExists($file);
    $css = file_get_contents($file);
    $rules = self::parseRules($css);
    $this->assertNotEmpty($rules, "$file has a selector block.");
    $selectors = $rules[0]['selectors'];
    foreach ([
      'form#system-modules',
      'form#system-modules *',
      'form#system-modules-uninstall',
      'form#system-modules-uninstall *',
      '.mm-updates',
      '.mm-updates *',
    ] as $expected) {
      $this->assertContains($expected, $selectors, "$file scopes tokens to $expected.");
    }
  }

  /**
   * Every accent file's --accent-color equals the ACCENTS constant.
   *
   * @dataProvider accentFiles
   */
  #[DataProvider('accentFiles')]
  public function testAccentColorMatchesConstant(string $mode, string $accent, int $index): void {
    $css = file_get_contents(self::root() . "/css/accent/module-matrix.$mode.$accent.css");
    $this->assertSame(1, preg_match('/--accent-color:\s*(#[0-9a-fA-F]{6})\s*;/', $css, $m));
    $this->assertSame(
      strtolower(ModuleMatrixSettingsForm::ACCENTS[$accent][$index]),
      strtolower($m[1]),
      "$mode $accent: --accent-color must equal ModuleMatrixSettingsForm::ACCENTS."
    );
  }

  /**
   * The accent files on disk are exactly the ACCENTS keys, in both modes.
   */
  public function testAccentFilesEqualConstant(): void {
    $expected = [];
    foreach (array_keys(ModuleMatrixSettingsForm::ACCENTS) as $accent) {
      $expected[] = "module-matrix.dark.$accent.css";
      $expected[] = "module-matrix.light.$accent.css";
    }
    sort($expected);
    $found = array_map('basename', glob(self::root() . '/css/accent/*.css'));
    sort($found);
    $this->assertSame($expected, $found);
  }

  /**
   * Every Uninstall selector of the shared style file has a .mm-updates twin.
   */
  public function testSharedStyleHasUpdatesTwin(): void {
    $css = file_get_contents(self::root() . '/css/style/module-matrix.style.accent.css');
    $uninstall = preg_match_all('/form#system-modules-uninstall(?![\w-])/', $css);
    $this->assertGreaterThan(0, $uninstall);
    $twins = preg_match_all('/\.mm-updates(?![\w-])/', $css);
    $this->assertGreaterThanOrEqual($uninstall, $twins, 'Every form#system-modules-uninstall scope has a .mm-updates twin.');

    // Every selector naming the Uninstall form has the same selector scoped
    // under .mm-updates in the same list (or names it inside the same :is()
    // scope list).
    $checked = 0;
    foreach (self::parseRules($css) as $rule) {
      foreach ($rule['selectors'] as $selector) {
        if (!preg_match('/form#system-modules-uninstall(?![\w-])/', $selector)) {
          continue;
        }
        $checked++;
        if (preg_match('/:is\\([^)]*form#system-modules-uninstall/', $selector)) {
          $this->assertStringContainsString('.mm-updates', $selector, "Selector $selector");
          continue;
        }
        $twin = (string) preg_replace('/form#system-modules-uninstall(?![\w-])/', '.mm-updates', $selector);
        // The rail of the Update pages may opt out of a rule for the sidebar.
        $twins = [$twin, $twin . ':not(.mm-update-rail)'];
        $this->assertNotEmpty(array_intersect($twins, $rule['selectors']), "Selector $selector has its twin $twin in the same list.");
      }
    }
    $this->assertGreaterThan(0, $checked, 'The scan found Uninstall selectors.');
  }

  /**
   * The icon map scopes to the Update pages and every icon file exists.
   */
  public function testIconMap(): void {
    $css = file_get_contents(self::root() . '/css/module-matrix.icons.css');
    $this->assertStringContainsString(':is(form#system-modules, form#system-modules-uninstall, .mm-updates) .mm-i {', $css);
    $this->assertGreaterThan(0, preg_match_all('/\.mm-i--([a-z_]+)\s*\{\s*--mm-icon:\s*url\(\.\.\/icons\/([a-z_-]+\.svg)\);\s*\}/', $css, $m, PREG_SET_ORDER));
    $names = [];
    foreach ($m as $row) {
      $names[] = $row[1];
      $this->assertFileExists(self::root() . '/icons/' . $row[2], "Icon map names {$row[2]}.");
    }
    foreach (['security', 'mail'] as $new) {
      $this->assertContains($new, $names, "Icon map carries $new.");
    }
    $this->assertSame(array_unique($names), $names, 'Each icon name is mapped once.');
  }

}
