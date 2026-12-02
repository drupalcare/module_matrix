<?php

declare(strict_types=1);

namespace Drupal\module_matrix;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\update\UpdateManagerInterface;

/**
 * The one home of the update status buckets module_matrix filters on.
 *
 * The Available updates report hook writes these names to each row
 * (data-mm-update), the report filter form offers them as option keys, and
 * the script reads them back from the rendered form. A bucket name lives here
 * and nowhere else.
 *
 * The update module may be uninstalled. Only bucket() reads its interface, and
 * only for the arm that matches, so call it only where update data exists.
 *
 * @internal
 */
final class UpdateStatus {

  /**
   * The project runs the recommended release.
   */
  public const CURRENT = 'current';

  /**
   * A newer release is available.
   */
  public const NOT_CURRENT = 'not_current';

  /**
   * A security release is available, or the installed release was revoked.
   */
  public const SECURITY = 'security';

  /**
   * The installed release or branch is no longer supported.
   */
  public const UNSUPPORTED = 'unsupported';

  /**
   * Every status the filter does not offer: not checked, not fetched, pending.
   */
  public const UNKNOWN = 'unknown';

  /**
   * The red tile: security and unsupported projects.
   */
  public const TILE_ATTENTION = 'attention';

  /**
   * The amber tile: projects with a newer release.
   */
  public const TILE_UPDATE = 'update';

  /**
   * The green tile: projects on the recommended release.
   */
  public const TILE_OK = 'ok';

  /**
   * Maps an update module status constant to its bucket.
   *
   * @param mixed $status
   *   The status constant from the update module, or NULL.
   *
   * @return string
   *   One of the bucket constants on this class.
   */
  public static function bucket(mixed $status): string {
    return match ($status) {
      UpdateManagerInterface::CURRENT => self::CURRENT,
      UpdateManagerInterface::NOT_CURRENT => self::NOT_CURRENT,
      UpdateManagerInterface::NOT_SECURE, UpdateManagerInterface::REVOKED => self::SECURITY,
      UpdateManagerInterface::NOT_SUPPORTED => self::UNSUPPORTED,
      default => self::UNKNOWN,
    };
  }

  /**
   * The row kind the project row template styles with, from a bucket.
   *
   * The row template, its CSS classes, its icon and the core item's mood all
   * read this one value, so a row, the tiles and the rail never disagree. A
   * project whose module or theme is not installed is "off" whatever its
   * status; a bucket without a tile (UNKNOWN) is "unk", not checked.
   *
   * @param string $bucket
   *   A bucket name.
   * @param bool $installed
   *   FALSE for a project whose module or theme is not installed.
   *
   * @return string
   *   One of sec, uns, upd, ok, off, unk.
   */
  public static function kind(string $bucket, bool $installed = TRUE): string {
    if (!$installed) {
      return 'off';
    }
    return match ($bucket) {
      self::SECURITY => 'sec',
      self::UNSUPPORTED => 'uns',
      self::NOT_CURRENT => 'upd',
      self::CURRENT => 'ok',
      default => 'unk',
    };
  }

  /**
   * The buckets a person can filter on, with their labels, in display order.
   *
   * UNKNOWN is left out on purpose: the filter does not offer it.
   *
   * @return array<string, \Drupal\Core\StringTranslation\TranslatableMarkup>
   *   Labels keyed by bucket name.
   */
  public static function labels(): array {
    return [
      self::CURRENT => new TranslatableMarkup('Up to date'),
      self::NOT_CURRENT => new TranslatableMarkup('Update available'),
      self::SECURITY => new TranslatableMarkup('Security update'),
      self::UNSUPPORTED => new TranslatableMarkup('Unsupported'),
    ];
  }

  /**
   * Maps each bucket to the summary tile that counts it.
   *
   * The one home of the bucket-to-tile map. A bucket missing from this map
   * (UNKNOWN) has no tile; the report counts it as "not checked".
   *
   * @return array<string, string>
   *   Tile names (the TILE_* constants) keyed by bucket name.
   */
  public static function tileMap(): array {
    return [
      self::SECURITY => self::TILE_ATTENTION,
      self::UNSUPPORTED => self::TILE_ATTENTION,
      self::NOT_CURRENT => self::TILE_UPDATE,
      self::CURRENT => self::TILE_OK,
    ];
  }

  /**
   * The tile a bucket is counted in.
   *
   * @param string $bucket
   *   A bucket name.
   *
   * @return string|null
   *   A TILE_* constant, or NULL when the bucket has no tile.
   */
  public static function tile(string $bucket): ?string {
    return self::tileMap()[$bucket] ?? NULL;
  }

  /**
   * The tiles with their labels, in display order (red, amber, green).
   *
   * @return array<string, \Drupal\Core\StringTranslation\TranslatableMarkup>
   *   Labels keyed by tile name.
   */
  public static function tileLabels(): array {
    return [
      self::TILE_ATTENTION => new TranslatableMarkup('Security or unsupported'),
      self::TILE_UPDATE => new TranslatableMarkup('Updates available'),
      self::TILE_OK => new TranslatableMarkup('Up to date'),
    ];
  }

}
