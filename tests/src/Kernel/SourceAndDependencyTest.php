<?php

declare(strict_types=1);

namespace Drupal\Tests\module_matrix\Kernel;

use Drupal\Core\Extension\Dependency;
use Drupal\Core\Extension\Extension;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Render\RenderContext;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the data helpers behind the Source, Not required and link features.
 *
 * @group module_matrix
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('module_matrix')]
#[RunTestsInSeparateProcesses]
class SourceAndDependencyTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'module_matrix'];

  /**
   * Builds an extension fixture backed by a real info file.
   *
   * Core's Extension constructor asserts that the info file exists (from core
   * 11.4 on, with assertions on). The file is written under the test's own
   * site directory, which core removes after the test, so the same fixture
   * runs on 10.3, 11.x and 12.
   *
   * @param string $path
   *   The extension path, relative to the Drupal root.
   * @param array<string, mixed> $info
   *   The info file values.
   * @param array<string, mixed> $requires
   *   The requires list, keyed by dependency name.
   * @param array<string, mixed> $required_by
   *   The required_by list, keyed by dependent name.
   */
  protected function extension(string $path, array $info = [], array $requires = [], array $required_by = []): Extension {
    $name = basename($path);
    $pathname = $path . '/' . $name . '.info.yml';
    $file = $this->siteDirectory . '/' . $pathname;
    if (!is_dir(dirname($file))) {
      mkdir(dirname($file), 0777, TRUE);
    }
    file_put_contents($file, "name: $name\ntype: module\n");
    $extension = new Extension($this->siteDirectory, 'module', $pathname, $name . '.module');
    $extension->info = $info;
    $extension->requires = $requires;
    $extension->required_by = $required_by;
    return $extension;
  }

  /**
   * Tests the source rule for core, contrib and custom paths.
   */
  public function testSource(): void {
    $this->assertSame('core', module_matrix_get_source($this->extension('core/modules/node', ['project' => 'drupal'])));
    $this->assertSame('contrib', module_matrix_get_source($this->extension('modules/contrib/views_bulk')));
    $this->assertSame('contrib', module_matrix_get_source($this->extension('profiles/contrib/distro/modules/contrib/x')));
    // A project name written by drupal.org packaging, outside a contrib folder.
    $this->assertSame('contrib', module_matrix_get_source($this->extension('modules/pkg', ['project' => 'pkg'])));
    $this->assertSame('custom', module_matrix_get_source($this->extension('modules/custom/mine')));
    // The package is not used: another package still means custom.
    $this->assertSame('custom', module_matrix_get_source($this->extension('modules/custom/mine', ['package' => 'Other'])));
  }

  /**
   * Tests which modules have a drupal.org project, and which one.
   */
  public function testProject(): void {
    $this->assertNull(module_matrix_get_project($this->extension('core/modules/datetime', ['project' => 'drupal'])));
    // The folder name of a custom module can be somebody else's project.
    $this->assertNull(module_matrix_get_project($this->extension('modules/custom/mine', ['package' => 'Other'])));
    $this->assertNull(module_matrix_get_project($this->extension('modules/mine')));
    // The info file wins over the folder name.
    $this->assertSame('pkg', module_matrix_get_project($this->extension('modules/pkg_folder', ['project' => 'pkg'])));
    $this->assertSame('pkg', module_matrix_get_project($this->extension('modules/contrib/renamed/modules/pkg_ui', ['project' => 'pkg'])));
    // A Git checkout has no project in its info file.
    $this->assertSame('pkg', module_matrix_get_project($this->extension('modules/contrib/pkg/modules/pkg_ui')));
    $this->assertSame('inner', module_matrix_get_project($this->extension('profiles/contrib/distro/modules/contrib/inner')));
  }

  /**
   * Tests the module name in the row of a custom and of a contrib module.
   */
  public function testCustomModuleNameIsNoLink(): void {
    $rows = [];
    foreach (['modules/custom/mine', 'modules/contrib/pkg'] as $path) {
      $name = basename($path);
      $row = [
        'name' => ['#markup' => $name, '#parents' => ['modules', $name, 'name']],
        'machine_name' => $name,
        'checkbox' => [],
      ];
      module_matrix_enhance_module($row, $this->extension($path, ['name' => $name, 'package' => 'Other']), [], [], ['x' => $this->extension('modules/custom/x')]);
      $rows[] = $row;
    }
    $template = $this->container->get('twig')->load('@module_matrix/system-modules-details.html.twig');
    $html = $this->container->get('renderer')->executeInRenderContext(new RenderContext(), fn (): string => (string) $template->render([
      'modules' => $rows,
      'visibility' => module_matrix_get_visibility_settings($this->config('module_matrix.settings')),
      'enabled_count' => 0,
    ]));
    $this->assertStringContainsString('href="https://drupal.org/project/pkg"', $html);
    $this->assertStringNotContainsString('drupal.org/project/mine', $html);
    $this->assertStringContainsString('<span class="name name-mine">mine</span>', $html);
  }

  /**
   * Tests "not required" with enabled, disabled and hidden dependents.
   */
  public function testRequiredByEnabled(): void {
    $handler = $this->createMock(ModuleHandlerInterface::class);
    $handler->method('moduleExists')->willReturnCallback(static fn (string $name): bool => $name === 'enabled_dependent' || $name === 'hidden_dependent');

    $free = $this->extension('modules/custom/free');
    $this->assertFalse(module_matrix_is_required_by_enabled($free, $handler));

    $disabled_only = $this->extension('modules/custom/a', [], [], ['disabled_dependent' => 'x']);
    $this->assertFalse(module_matrix_is_required_by_enabled($disabled_only, $handler));

    $enabled = $this->extension('modules/custom/b', [], [], ['enabled_dependent' => 'x']);
    $this->assertTrue(module_matrix_is_required_by_enabled($enabled, $handler));

    // A hidden dependent is hidden from the list but still blocks uninstall.
    $hidden = $this->extension('modules/custom/c', [], [], ['hidden_dependent' => 'x']);
    $this->assertTrue(module_matrix_is_required_by_enabled($hidden, $handler));

    $profile_required = $this->extension('modules/custom/d', ['required' => TRUE]);
    $this->assertTrue(module_matrix_is_required_by_enabled($profile_required, $handler));
  }

  /**
   * Tests a drupal.org link is made only for a namespaced non-drupal project.
   */
  public function testMissingLinks(): void {
    $list = ['present' => $this->extension('modules/custom/present')];
    $extension = $this->extension('modules/custom/mine', [], [
      'present' => Dependency::createFromString('present'),
      'views_bulk_operations' => Dependency::createFromString('views_bulk_operations:views_bulk_operations'),
      'bare_missing' => Dependency::createFromString('bare_missing'),
      'core_missing' => Dependency::createFromString('drupal:core_missing'),
    ]);
    $links = module_matrix_get_missing_links($extension, $list);
    $this->assertSame(['views_bulk_operations'], array_keys($links['#items']));
    $this->assertSame('https://www.drupal.org/project/views_bulk_operations', $links['#items']['views_bulk_operations']['#url']->toString());

    $none = $this->extension('modules/custom/none', [], ['present' => Dependency::createFromString('present')]);
    $this->assertSame([], module_matrix_get_missing_links($none, $list));
  }

  /**
   * Tests the lowercase search text carries machine and human names.
   */
  public function testDependencyNames(): void {
    $list = ['views' => $this->extension('core/modules/views', ['name' => 'Views'])];
    $this->assertSame('views views', module_matrix_dependency_names(['views'], $list));
    $this->assertSame('', module_matrix_dependency_names([], $list));
  }

}
