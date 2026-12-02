<?php

declare(strict_types=1);

namespace Drupal\Tests\module_matrix\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\module_matrix\Form\UpdateReportFilterForm;
use Drupal\module_matrix\UpdateStatus;
use Drupal\update\UpdateFetcherInterface;
use Drupal\update\UpdateManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Drift test: the update status buckets have one home, UpdateStatus.
 *
 * Goes red when a bucket name or the status mapping changes in one place and
 * not the other, or when the report filter form stops offering exactly the
 * buckets UpdateStatus::labels() names.
 *
 * @group module_matrix
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('module_matrix')]
#[RunTestsInSeparateProcesses]
class UpdateStatusTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'update', 'module_matrix'];

  /**
   * Every update status maps to the bucket 1.1.x wrote to the report rows.
   *
   * The annotation sits beside the attribute on purpose: PHPUnit 9.6, which
   * Drupal 10 runs, ignores #[DataProvider].
   *
   * @dataProvider statusProvider
   */
  #[DataProvider('statusProvider')]
  public function testBucket(mixed $status, string $expected): void {
    $this->assertSame($expected, UpdateStatus::bucket($status));
  }

  /**
   * Data provider for testBucket().
   *
   * @return array<string, array{0: mixed, 1: string}>
   *   Status constant and expected bucket name.
   */
  public static function statusProvider(): array {
    return [
      'current' => [UpdateManagerInterface::CURRENT, 'current'],
      'not current' => [UpdateManagerInterface::NOT_CURRENT, 'not_current'],
      'not secure' => [UpdateManagerInterface::NOT_SECURE, 'security'],
      'revoked' => [UpdateManagerInterface::REVOKED, 'security'],
      'not supported' => [UpdateManagerInterface::NOT_SUPPORTED, 'unsupported'],
      'not checked' => [UpdateFetcherInterface::NOT_CHECKED, 'unknown'],
      'unknown' => [UpdateFetcherInterface::UNKNOWN, 'unknown'],
      'not fetched' => [UpdateFetcherInterface::NOT_FETCHED, 'unknown'],
      'fetch pending' => [UpdateFetcherInterface::FETCH_PENDING, 'unknown'],
      'missing' => [NULL, 'unknown'],
    ];
  }

  /**
   * Every update status gives one row kind, through its bucket.
   *
   * The row, the tiles and the rail read the same bucket, so a status maps to
   * the kind its tile implies: security, unsupported and revoked are the red
   * tile, a newer release is amber, current is green.
   *
   * @dataProvider kindProvider
   */
  #[DataProvider('kindProvider')]
  public function testKind(mixed $status, bool $installed, string $expected_kind, ?string $expected_tile): void {
    $bucket = UpdateStatus::bucket($status);
    $this->assertSame($expected_kind, UpdateStatus::kind($bucket, $installed));
    if ($installed) {
      $this->assertSame($expected_tile, UpdateStatus::tile($bucket));
    }
  }

  /**
   * Data provider for testKind().
   *
   * @return array<string, array{0: mixed, 1: bool, 2: string, 3: string|null}>
   *   Status, installed flag, expected kind, expected tile.
   */
  public static function kindProvider(): array {
    return [
      'current' => [UpdateManagerInterface::CURRENT, TRUE, 'ok', UpdateStatus::TILE_OK],
      'not current' => [UpdateManagerInterface::NOT_CURRENT, TRUE, 'upd', UpdateStatus::TILE_UPDATE],
      'not secure' => [UpdateManagerInterface::NOT_SECURE, TRUE, 'sec', UpdateStatus::TILE_ATTENTION],
      'revoked' => [UpdateManagerInterface::REVOKED, TRUE, 'sec', UpdateStatus::TILE_ATTENTION],
      'not supported' => [UpdateManagerInterface::NOT_SUPPORTED, TRUE, 'uns', UpdateStatus::TILE_ATTENTION],
      'not checked' => [UpdateFetcherInterface::NOT_CHECKED, TRUE, 'unk', NULL],
      'unknown' => [UpdateFetcherInterface::UNKNOWN, TRUE, 'unk', NULL],
      'not fetched' => [UpdateFetcherInterface::NOT_FETCHED, TRUE, 'unk', NULL],
      'fetch pending' => [UpdateFetcherInterface::FETCH_PENDING, TRUE, 'unk', NULL],
      'missing' => [NULL, TRUE, 'unk', NULL],
      'not installed, security' => [UpdateManagerInterface::NOT_SECURE, FALSE, 'off', NULL],
      'not installed, current' => [UpdateManagerInterface::CURRENT, FALSE, 'off', NULL],
    ];
  }

  /**
   * The report filter offers exactly the labelled buckets, in order.
   */
  public function testReportFormOptionsComeFromUpdateStatus(): void {
    $this->assertSame(
      ['current', 'not_current', 'security', 'unsupported'],
      array_keys(UpdateStatus::labels()),
    );
    $form = $this->container->get('form_builder')->getForm(UpdateReportFilterForm::class);
    $this->assertSame(
      array_keys(UpdateStatus::labels()),
      array_map('strval', array_keys($form['update_status']['#options'])),
    );
    // The labels people saw in 1.1.x are unchanged.
    $labels = array_map('strval', $form['update_status']['#options']);
    $this->assertSame([
      'current' => 'Up to date',
      'not_current' => 'Update available',
      'security' => 'Security update',
      'unsupported' => 'Unsupported',
    ], $labels);
  }

}
