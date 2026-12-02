<?php

declare(strict_types=1);

namespace Drupal\Tests\module_matrix\Unit;

use Composer\InstalledVersions;
use Drupal\module_matrix\ComposerCommand;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the Composer rule that decides whether a copy command is offered.
 *
 * @group module_matrix
 */
#[Group('module_matrix')]
class ComposerCommandTest extends UnitTestCase {

  /**
   * A command needs the package installed AND the same folder.
   */
  public function testCommandOnlyWhenPackageAndFolderMatch(): void {
    if (!class_exists(InstalledVersions::class) || !InstalledVersions::isInstalled('drupal/core')) {
      $this->markTestSkipped('drupal/core is not a Composer package here.');
    }
    $install_path = (string) InstalledVersions::getInstallPath('drupal/core');
    // The same folder: the command, in the drupal.org guide's wording.
    $this->assertSame('composer update drupal/core --with-all-dependencies', ComposerCommand::forProject('core', $install_path));
    // Another folder: no command.
    $this->assertNull(ComposerCommand::forProject('core', sys_get_temp_dir()));
  }

  /**
   * An unknown package, an unsafe name or an empty folder gives no command.
   */
  public function testNoCommandForUnknownOrUnsafeInput(): void {
    $this->assertNull(ComposerCommand::forProject('module_matrix_no_such_project', sys_get_temp_dir()));
    $this->assertNull(ComposerCommand::forProject('core; rm -rf /', sys_get_temp_dir()));
    $this->assertNull(ComposerCommand::forProject('Core', sys_get_temp_dir()));
    $this->assertNull(ComposerCommand::forProject('core', ''));
  }

  /**
   * A final newline is rejected by the name rule alone.
   *
   * The fixture installs BOTH the package and its newline-suffixed twin in the
   * folder being asked about, so every later check would accept the name. Only
   * the regex can say no: a "$" in place of "\z" turns this test red.
   */
  public function testTrailingNewlineIsRejectedByTheNameRuleAlone(): void {
    $directory = sys_get_temp_dir() . '/mm_composer_command_' . bin2hex(random_bytes(4));
    mkdir($directory);
    $original = InstalledVersions::getAllRawData()[0];
    $package = ['type' => 'drupal-module', 'install_path' => $directory, 'dev_requirement' => FALSE];
    InstalledVersions::reload([
      'root' => $original['root'],
      'versions' => [
        'drupal/mm_fixture_project' => $package,
        "drupal/mm_fixture_project\n" => $package,
      ],
    ]);
    try {
      // Control: the fixture is accepted for the plain name, so a NULL below
      // can only come from the name rule.
      $this->assertSame('composer update drupal/mm_fixture_project --with-all-dependencies', ComposerCommand::forProject('mm_fixture_project', $directory));
      $this->assertNull(ComposerCommand::forProject("mm_fixture_project\n", $directory));
    }
    finally {
      InstalledVersions::reload($original);
      rmdir($directory);
    }
  }

}
