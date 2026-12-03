<?php

declare(strict_types=1);

namespace Drupal\Tests\module_matrix\Kernel;

use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\KernelTests\KernelTestBase;
use Drupal\module_matrix\Hook\ModuleMatrixHooks;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder as SymfonyContainerBuilder;

/**
 * The Hook class works when its service was compiled with no arguments.
 *
 * WHY THIS EXISTS. Release 1.1.1 declared the ModuleMatrixHooks service with
 * autowire and a constructor-less class, so the container compiled for 1.1.1
 * builds it with no arguments. A site updated to 1.2.0 runs the new class
 * against that container until the cache is rebuilt. A constructor with
 * required arguments would throw ArgumentCountError and answer HTTP 500 on
 * every page that reaches a hook.
 *
 * This test keeps the service but clears its arguments and autowiring after
 * every other compiler pass, which is the shape the 1.1.1 container has. The
 * companion case, a container without the service at all, is
 * LegacyHookStaleContainerTest.
 *
 * @group module_matrix
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('module_matrix')]
#[RunTestsInSeparateProcesses]
class LegacyHookNoArgumentsContainerTest extends KernelTestBase implements CompilerPassInterface {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'module_matrix'];

  /**
   * {@inheritdoc}
   */
  public function register(ContainerBuilder $container): void {
    parent::register($container);
    $container->addCompilerPass($this, PassConfig::TYPE_AFTER_REMOVING, -1000);
  }

  /**
   * Builds the Hook class service as the 1.1.1 container defined it.
   */
  public function process(SymfonyContainerBuilder $container): void {
    $container->getDefinition(ModuleMatrixHooks::class)
      ->setArguments([])
      ->setAutowired(FALSE);
  }

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['module_matrix']);
  }

  /**
   * A 1.1.1 container builds the Hook class with no arguments and still works.
   */
  public function testHookServiceBuiltWithNoArguments(): void {
    // Control: the service is present and has no arguments, as the compiled
    // 1.1.1 container defines it. Without this a green result proves nothing.
    // The test container is a builder; the Symfony interface it is typed as
    // on newer core does not declare getDefinition().
    /** @var \Drupal\Core\DependencyInjection\ContainerBuilder $container */
    $container = $this->container;
    $definition = $container->getDefinition(ModuleMatrixHooks::class);
    $this->assertSame([], $definition->getArguments());
    $this->assertFalse($definition->isAutowired());

    // The class resolver takes the service, so the constructor runs with no
    // arguments. An ArgumentCountError here is the HTTP 500 of the defect,
    // so reaching the next line is the check: the resolver is typed to return
    // the class it is given, which makes an instanceof assertion redundant.
    $this->container->get('class_resolver')->getInstanceFromDefinition(ModuleMatrixHooks::class);

    $help = module_matrix_help('help.page.module_matrix', $this->container->get('current_route_match'));
    $this->assertIsString($help);
    $this->assertStringContainsString('Module Matrix', $help);

    $theme = module_matrix_theme([], 'module', 'module_matrix', 'modules/module_matrix');
    $this->assertArrayHasKey('fieldset__module_matrix', $theme);
  }

}
