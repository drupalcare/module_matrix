<?php

declare(strict_types=1);

namespace Drupal\Tests\module_matrix\Kernel;

use Drupal\Core\Template\Attribute;
use Drupal\KernelTests\KernelTestBase;
use Drupal\module_matrix\Hook\ModuleMatrixHooks;
use Drupal\module_matrix\UpdateStatus;
use Drupal\update\UpdateManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Routing\Route;

/**
 * Theme suggestions and preprocess for the Available updates report.
 *
 * With the update_pages switch on, on the update.status route only, the four
 * update theme hooks get a __module_matrix suggestion. Off, or on any other
 * route, none. With the switch off the report is core's own: no redesign
 * data, no search and status filter form, no row marks and no attachments.
 *
 * @group module_matrix
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('module_matrix')]
#[RunTestsInSeparateProcesses]
class UpdateReportSuggestionTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'update', 'module_matrix'];

  /**
   * The four update theme hooks that get a suggestion.
   *
   * @var list<string>
   */
  protected const HOOKS = [
    'update_report',
    'update_project_status',
    'update_version',
    'update_last_check',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['module_matrix']);
    $this->container->get('router.builder')->rebuild();
  }

  /**
   * Makes the given route the current route and sets the switch.
   *
   * @param string $route_name
   *   The current route name.
   * @param bool $switch
   *   The update_pages value.
   */
  protected function arrange(string $route_name, bool $switch): void {
    $request = Request::create('/');
    // Real requests carry a session; the form builder reads it (a token).
    $request->setSession(new Session(new MockArraySessionStorage()));
    $request->attributes->set('_route', $route_name);
    $request->attributes->set('_route_object', new Route('/'));
    $this->container->get('request_stack')->push($request);
    $this->config('module_matrix.settings')->set('update_pages', $switch)->save();
  }

  /**
   * Runs the suggestion alter for one hook through the module handler.
   *
   * @param string $hook
   *   The base theme hook.
   *
   * @return list<string>
   *   The suggestions after the alter.
   */
  protected function suggestions(string $hook): array {
    $suggestions = [];
    $variables = [];
    $this->container->get('module_handler')->alter('theme_suggestions_' . $hook, $suggestions, $variables, $hook);
    return $suggestions;
  }

  /**
   * Tests every hook gets its suggestion on update.status with the switch on.
   */
  public function testSuggestionsPresentWhenOnOnReportRoute(): void {
    $this->arrange('update.status', TRUE);
    foreach (self::HOOKS as $hook) {
      $this->assertContains($hook . '__module_matrix', $this->suggestions($hook), $hook);
    }
  }

  /**
   * Tests no suggestion with the switch off, even on the report route.
   */
  public function testNoSuggestionsWhenOff(): void {
    $this->arrange('update.status', FALSE);
    foreach (self::HOOKS as $hook) {
      $this->assertSame([], $this->suggestions($hook), $hook);
    }
  }

  /**
   * Tests no suggestion on another route, even with the switch on.
   *
   * The settings route is not part of this batch: the report suggestions
   * must not leak onto it.
   *
   * @dataProvider otherRoutes
   */
  #[DataProvider('otherRoutes')]
  public function testNoSuggestionsOnOtherRoutes(string $route_name): void {
    $this->arrange($route_name, TRUE);
    foreach (self::HOOKS as $hook) {
      $this->assertSame([], $this->suggestions($hook), $hook);
    }
  }

  /**
   * Routes that must never get the report suggestions.
   *
   * @return array<string, array{string}>
   *   Route names.
   */
  public static function otherRoutes(): array {
    return [
      'update settings' => ['update.settings'],
      'extend page' => ['system.modules_list'],
      'status report' => ['system.status'],
    ];
  }

  /**
   * Tests hook_theme registers each suggestion with its base hook.
   */
  public function testThemeEntriesUseBaseHooks(): void {
    $entries = ModuleMatrixHooks::create($this->container)->theme([], 'module', 'module_matrix', 'modules/module_matrix');
    foreach (self::HOOKS as $hook) {
      $key = $hook . '__module_matrix';
      $this->assertArrayHasKey($key, $entries);
      $this->assertSame($hook, $entries[$key]['base hook']);
      $this->assertSame(str_replace('_', '-', $hook) . '--module-matrix', $entries[$key]['template']);
      $this->assertSame('modules/module_matrix/templates', $entries[$key]['path']);
    }
  }

  /**
   * Builds update_report variables with one row per given status.
   *
   * @param array<string, int> $statuses
   *   Update module status constants keyed by project name.
   *
   * @return array<string, mixed>
   *   Variables as core's preprocess leaves them.
   */
  protected function reportVariables(array $statuses): array {
    $rows = ['#type' => 'table'];
    foreach ($statuses as $name => $status) {
      $rows[$name]['status'] = [
        '#theme' => 'update_project_status',
        '#project' => ['name' => $name, 'title' => ucfirst($name), 'status' => $status],
      ];
      $rows[$name]['#attributes'] = ['class' => ['color-warning']];
    }
    return [
      'project_types' => [['label' => 'Modules', 'table' => $rows]],
      'last_checked' => ['#markup' => 'core last checked'],
    ];
  }

  /**
   * Tests the preprocess adds rail counts and the fold split when on.
   */
  public function testPreprocessBuildsTriageWhenOn(): void {
    $this->arrange('update.status', TRUE);
    $variables = $this->reportVariables([
      'alpha' => UpdateManagerInterface::CURRENT,
      'beta' => UpdateManagerInterface::CURRENT,
      'gamma' => UpdateManagerInterface::NOT_CURRENT,
      'delta' => UpdateManagerInterface::NOT_SECURE,
    ]);
    ModuleMatrixHooks::create($this->container)->preprocessUpdateReport($variables);

    $this->assertTrue($variables['mm_updates']);
    $this->assertArrayHasKey('mm_layout_bar', $variables);
    $this->assertSame(['current' => 2, 'total' => 4], $variables['mm_rail']['all']);
    // Rail attention: labels come from UpdateStatus, in its order.
    $labels = UpdateStatus::labels();
    $this->assertEquals([
      ['bucket' => UpdateStatus::NOT_CURRENT, 'label' => $labels[UpdateStatus::NOT_CURRENT], 'count' => 1],
      ['bucket' => UpdateStatus::SECURITY, 'label' => $labels[UpdateStatus::SECURITY], 'count' => 1],
    ], $variables['mm_rail']['attention']);
    $this->assertSame([['id' => 'modules', 'label' => 'Modules', 'current' => 2, 'total' => 4]], $variables['mm_rail']['types']);
    // Groups: the contract in update-report--module-matrix.html.twig.
    $this->assertCount(1, $variables['mm_groups']);
    $group = $variables['mm_groups'][0];
    $this->assertSame('modules', $group['id']);
    $this->assertSame('Modules', $group['label']);
    $this->assertSame(4, $group['total']);
    $this->assertSame(2, $group['current_count']);
    $this->assertSame(['alpha', 'beta'], array_keys($group['current']));
    $this->assertSame(['gamma', 'delta'], array_keys($group['attention']));
    $row = $group['attention']['gamma'];
    $this->assertSame(['attributes', 'bucket', 'installed', 'status'], array_keys($row));
    // The fixture row has no module-uninstalled project type: it is installed.
    $this->assertTrue($row['installed']);
    $this->assertInstanceOf(Attribute::class, $row['attributes']);
    $this->assertSame(UpdateStatus::NOT_CURRENT, $row['bucket']);
    $this->assertSame('update_project_status', $row['status']['#theme']);
    // Core's row class and the filter marks travel in the Attribute.
    $this->assertSame('color-warning', (string) $row['attributes']['class']);
    $this->assertSame(UpdateStatus::NOT_CURRENT, $row['attributes']['data-mm-update']->value());
    // The old per-type 'mm' key is gone.
    $this->assertArrayNotHasKey('mm', $variables['project_types'][0]);
    // Never cached: the counts come from update data with no cache tags.
    $this->assertSame(0, $variables['#cache']['max-age']);
  }

  /**
   * Tests an unknown status needs attention rather than folding away.
   */
  public function testUnknownStatusIsNotFolded(): void {
    $this->arrange('update.status', TRUE);
    $variables = $this->reportVariables(['alpha' => UpdateManagerInterface::NOT_SUPPORTED]);
    ModuleMatrixHooks::create($this->container)->preprocessUpdateReport($variables);
    $this->assertSame(['alpha'], array_keys($variables['mm_groups'][0]['attention']));
    $this->assertSame([], $variables['mm_groups'][0]['current']);
    $this->assertSame(UpdateStatus::UNSUPPORTED, $variables['mm_groups'][0]['attention']['alpha']['bucket']);
  }

  /**
   * Tests switch off: the report is core's own, nothing is added.
   *
   * Owner, 2026-12-01: switch off also removes the 1.2.0 search and status
   * filter (issue 3643255) and its row marks from the report.
   */
  public function testSwitchOffAddsNothing(): void {
    $this->arrange('update.status', FALSE);
    $variables = $this->reportVariables([
      'alpha' => UpdateManagerInterface::CURRENT,
      'gamma' => UpdateManagerInterface::NOT_CURRENT,
    ]);
    $before = $variables;
    ModuleMatrixHooks::create($this->container)->preprocessUpdateReport($variables);

    $this->assertArrayNotHasKey('mm_updates', $variables);
    $this->assertArrayNotHasKey('mm_rail', $variables);
    $this->assertArrayNotHasKey('mm_groups', $variables);
    $this->assertArrayNotHasKey('mm_layout_bar', $variables);
    $this->assertArrayNotHasKey('visibility', $variables);
    $this->assertArrayNotHasKey('mm', $variables['project_types'][0]);
    // No filter form: last_checked is exactly core's element.
    $this->assertSame($before['last_checked'], $variables['last_checked']);
    $this->assertArrayNotHasKey('mm_filter', $variables['last_checked']);
    // No row marks, and core's row attributes are untouched.
    foreach (['alpha', 'gamma'] as $row) {
      $this->assertSame(['class' => ['color-warning']], $variables['project_types'][0]['table'][$row]['#attributes'], $row);
    }
    // No Module Matrix library or other attachment.
    $this->assertArrayNotHasKey('#attached', $variables);
    $this->assertSame($before['project_types'], $variables['project_types']);
    // Only the settings tag is added, so saving the switch refreshes the page.
    $this->assertContains('config:module_matrix.settings', $variables['#cache']['tags']);
    $this->assertSame(['#cache'], array_values(array_diff(array_keys($variables), array_keys($before))));
  }

  /**
   * Tests nothing is added on another route, even with the switch on.
   *
   * @dataProvider otherRoutes
   */
  #[DataProvider('otherRoutes')]
  public function testNothingAddedOnOtherRoutes(string $route_name): void {
    $this->arrange($route_name, TRUE);
    $variables = $this->reportVariables(['gamma' => UpdateManagerInterface::NOT_CURRENT]);
    $before = $variables;
    ModuleMatrixHooks::create($this->container)->preprocessUpdateReport($variables);
    $this->assertArrayNotHasKey('mm_updates', $variables);
    $this->assertSame($before['last_checked'], $variables['last_checked']);
    $this->assertSame($before['project_types'], $variables['project_types']);
    $this->assertArrayNotHasKey('#attached', $variables);
  }

  /**
   * Tests the switch on keeps the filter form and the row marks.
   */
  public function testSwitchOnHasFilterAndMarks(): void {
    $this->arrange('update.status', TRUE);
    $variables = $this->reportVariables(['gamma' => UpdateManagerInterface::NOT_CURRENT]);
    ModuleMatrixHooks::create($this->container)->preprocessUpdateReport($variables);
    $this->assertArrayHasKey('mm_filter', $variables['last_checked']);
    $this->assertSame('core last checked', $variables['last_checked']['core']['#markup']);
    $attributes = $variables['project_types'][0]['table']['gamma']['#attributes'];
    $this->assertSame(UpdateStatus::NOT_CURRENT, $attributes['data-mm-update']);
    $this->assertSame('gamma', $attributes['data-mm-machine']);
  }

  /**
   * Tests the config tag is added when on, and core's row classes are kept.
   */
  public function testConfigTagAndCoreClassesKeptWhenOn(): void {
    $this->arrange('update.status', TRUE);
    $variables = $this->reportVariables(['gamma' => UpdateManagerInterface::NOT_CURRENT]);
    ModuleMatrixHooks::create($this->container)->preprocessUpdateReport($variables);
    $this->assertContains('config:module_matrix.settings', $variables['#cache']['tags']);
    $this->assertSame(['color-warning'], $variables['project_types'][0]['table']['gamma']['#attributes']['class']);
  }

}
