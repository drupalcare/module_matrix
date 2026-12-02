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
 * The update health numbers (mm_health) and the bucket-to-tile map.
 *
 * Counts per tile, split into installed and not installed projects; a project
 * with no tile (status unknown) is counted as not checked. Includes a drift
 * check: every UpdateStatus bucket maps to exactly one tile or to none.
 *
 * @group module_matrix
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('module_matrix')]
#[RunTestsInSeparateProcesses]
class UpdateHealthCountsTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'update', 'module_matrix'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['module_matrix']);
    $this->container->get('router.builder')->rebuild();
    $request = Request::create('/');
    $request->setSession(new Session(new MockArraySessionStorage()));
    $request->attributes->set('_route', 'update.status');
    $request->attributes->set('_route_object', new Route('/'));
    $this->container->get('request_stack')->push($request);
    $this->config('module_matrix.settings')->set('update_pages', TRUE)->save();
  }

  /**
   * Runs the report preprocess over one fixture.
   *
   * @param list<array{0: string, 1: int, 2: string}> $projects
   *   Project name, update module status and project type, one per row.
   *
   * @return array<string, mixed>
   *   The variables after preprocessUpdateReport().
   */
  protected function preprocess(array $projects): array {
    $rows = ['#type' => 'table'];
    foreach ($projects as [$name, $status, $type]) {
      $rows[$name]['status'] = [
        '#theme' => 'update_project_status',
        '#project' => [
          'name' => $name,
          'title' => ucfirst($name),
          'status' => $status,
          'project_type' => $type,
        ],
      ];
      $rows[$name]['#attributes'] = ['class' => ['color-warning']];
    }
    $variables = [
      'project_types' => [['label' => 'Modules', 'table' => $rows]],
      'last_checked' => ['#markup' => 'core last checked'],
    ];
    ModuleMatrixHooks::create($this->container)->preprocessUpdateReport($variables);
    return $variables;
  }

  /**
   * Tests counts from a fixture with an uninstalled module and a theme.
   */
  public function testCountsSplitInstalledAndNotInstalled(): void {
    $variables = $this->preprocess([
      ['alpha', UpdateManagerInterface::CURRENT, 'module'],
      ['beta', UpdateManagerInterface::CURRENT, 'module-uninstalled'],
      ['gamma', UpdateManagerInterface::NOT_CURRENT, 'theme'],
      ['delta', UpdateManagerInterface::NOT_SECURE, 'module'],
      ['epsilon', UpdateManagerInterface::REVOKED, 'module-uninstalled'],
      ['zeta', UpdateManagerInterface::NOT_SUPPORTED, 'theme-uninstalled'],
      ['eta', UpdateManagerInterface::NOT_CURRENT, 'module-uninstalled'],
      ['theta', 999, 'module'],
    ]);
    $health = $variables['mm_health'];
    $this->assertSame(['installed' => 1, 'not_installed' => 2], $health['tiles'][UpdateStatus::TILE_ATTENTION]);
    $this->assertSame(['installed' => 1, 'not_installed' => 1], $health['tiles'][UpdateStatus::TILE_UPDATE]);
    $this->assertSame(['installed' => 1, 'not_installed' => 1], $health['tiles'][UpdateStatus::TILE_OK]);
    $this->assertSame(4, $health['installed_total']);
    $this->assertSame(8, $health['all_total']);
    $this->assertSame(1, $health['not_checked']);
    $this->assertTrue($health['has_not_installed']);
  }

  /**
   * Tests the rows carry the tile and installed marks and an installed flag.
   */
  public function testRowsCarryMarks(): void {
    $variables = $this->preprocess([
      ['alpha', UpdateManagerInterface::CURRENT, 'module'],
      ['beta', UpdateManagerInterface::NOT_SECURE, 'module-uninstalled'],
      ['gamma', 999, 'module'],
    ]);
    $rows = $variables['mm_groups'][0]['current'] + $variables['mm_groups'][0]['attention'];
    $this->assertInstanceOf(Attribute::class, $rows['alpha']['attributes']);
    $this->assertSame('ok', (string) $rows['alpha']['attributes']['data-mm-tile']);
    $this->assertSame('1', (string) $rows['alpha']['attributes']['data-mm-installed']);
    $this->assertTrue($rows['alpha']['installed']);
    $this->assertSame('attention', (string) $rows['beta']['attributes']['data-mm-tile']);
    $this->assertSame('0', (string) $rows['beta']['attributes']['data-mm-installed']);
    $this->assertFalse($rows['beta']['installed']);
    $this->assertSame('none', (string) $rows['gamma']['attributes']['data-mm-tile']);
  }

  /**
   * Tests not installed counts are zero when no uninstalled project is listed.
   */
  public function testNoNotInstalledWhenNoneListed(): void {
    $variables = $this->preprocess([
      ['alpha', UpdateManagerInterface::CURRENT, 'module'],
      ['gamma', UpdateManagerInterface::NOT_CURRENT, 'theme'],
      ['delta', UpdateManagerInterface::NOT_SECURE, 'module'],
    ]);
    $health = $variables['mm_health'];
    foreach (UpdateStatus::tileLabels() as $tile => $label) {
      $this->assertSame(0, $health['tiles'][$tile]['not_installed'], $tile);
    }
    $this->assertFalse($health['has_not_installed']);
    $this->assertSame(3, $health['installed_total']);
    $this->assertSame(3, $health['all_total']);
    $this->assertSame(0, $health['not_checked']);
  }

  /**
   * Tests the max-age stays 0: the counts depend on uncached update data.
   */
  public function testMaxAgeStaysZero(): void {
    $variables = $this->preprocess([['alpha', UpdateManagerInterface::CURRENT, 'module']]);
    $this->assertSame(0, $variables['#cache']['max-age']);
  }

  /**
   * Drift: every bucket maps to exactly one tile, or to none (unknown only).
   *
   * @dataProvider bucketProvider
   */
  #[DataProvider('bucketProvider')]
  public function testEveryBucketMapsToOneTileOrNone(string $bucket, ?string $expected): void {
    $this->assertSame($expected, UpdateStatus::tile($bucket));
    if ($expected !== NULL) {
      $this->assertArrayHasKey($expected, UpdateStatus::tileLabels());
    }
  }

  /**
   * Data provider for testEveryBucketMapsToOneTileOrNone().
   *
   * @return array<string, array{0: string, 1: string|null}>
   *   Bucket name and expected tile.
   */
  public static function bucketProvider(): array {
    return [
      'security' => [UpdateStatus::SECURITY, 'attention'],
      'unsupported' => [UpdateStatus::UNSUPPORTED, 'attention'],
      'not current' => [UpdateStatus::NOT_CURRENT, 'update'],
      'current' => [UpdateStatus::CURRENT, 'ok'],
      'unknown' => [UpdateStatus::UNKNOWN, NULL],
    ];
  }

  /**
   * Drift: the tile map holds only known buckets and only known tiles.
   */
  public function testTileMapCoversOnlyKnownBucketsAndTiles(): void {
    $buckets = [
      UpdateStatus::CURRENT,
      UpdateStatus::NOT_CURRENT,
      UpdateStatus::SECURITY,
      UpdateStatus::UNSUPPORTED,
      UpdateStatus::UNKNOWN,
    ];
    foreach (UpdateStatus::tileMap() as $bucket => $tile) {
      $this->assertContains($bucket, $buckets);
      $this->assertArrayHasKey($tile, UpdateStatus::tileLabels());
    }
    // Every bucket the filter offers has a tile; only unknown has none.
    foreach (array_keys(UpdateStatus::labels()) as $bucket) {
      $this->assertNotNull(UpdateStatus::tile($bucket), $bucket);
    }
    $this->assertNull(UpdateStatus::tile(UpdateStatus::UNKNOWN));
  }

}
