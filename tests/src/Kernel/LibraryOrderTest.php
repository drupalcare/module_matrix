<?php

declare(strict_types=1);

namespace Drupal\Tests\module_matrix\Kernel;

use Drupal\Core\Asset\AttachedAssets;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that the style files load after the layout files they restyle.
 *
 * @group module_matrix
 */
#[Group('module_matrix')]
#[RunTestsInSeparateProcesses]
class LibraryOrderTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'module_matrix'];

  /**
   * The stylesheets of each page load in the order they were written for.
   */
  public function testStylesLoadAfterLayout(): void {
    $this->assertOrder(
      ['icons', 'layout', 'main', 'inner', 'filter', 'package', 'details', 'style', 'style.accent'],
      ['matrix-style', 'main'],
    );
    $this->assertOrder(
      ['icons', 'uninstall', 'style.uninstall', 'style.accent'],
      ['matrix-style-uninstall', 'main-uninstall'],
    );
    $this->assertOrder(
      ['icons', 'filter', 'style.accent', 'style.updates', 'update-report'],
      ['matrix-style-updates', 'update-report'],
    );
  }

  /**
   * Asserts the stylesheet order of a set of libraries.
   *
   * @param string[] $expected
   *   The expected files, without the prefix and the extension.
   * @param string[] $libraries
   *   The library names, in the order the page attaches them.
   */
  protected function assertOrder(array $expected, array $libraries): void {
    $assets = new AttachedAssets();
    $assets->setLibraries(array_map(static fn (string $name): string => "module_matrix/$name", $libraries));
    $files = [];
    foreach (array_keys($this->container->get('asset.resolver')->getCssAssets($assets, FALSE)) as $path) {
      if (preg_match('/^module-matrix\.(.+)\.css$/', basename($path), $match)) {
        $files[] = $match[1];
      }
    }
    $this->assertSame($expected, $files);
  }

}
