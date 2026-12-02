<?php

declare(strict_types=1);

namespace Drupal\module_matrix;

use Composer\InstalledVersions;

/**
 * The one home of the Composer rule for the update report's copy command.
 *
 * A command is offered only when Composer itself manages the project: the
 * package drupal/<project> is installed AND its install path is the folder the
 * project's extension lives in. A site that copies code by hand, or that has a
 * module Composer does not know, gets no command. Nothing is run here.
 *
 * The wording follows the drupal.org guide "Updating modules and themes using
 * Composer": composer update drupal/modulename --with-all-dependencies.
 *
 * @internal
 */
final class ComposerCommand {

  /**
   * The drupal.org guide for Drupal core, which never gets a command here.
   */
  public const CORE_GUIDE_URL = 'https://www.drupal.org/docs/updating-drupal/updating-drupal-core-via-composer';

  /**
   * The command for one project, or NULL when the Composer rule does not hold.
   *
   * @param string $project
   *   The project machine name, for example pathauto.
   * @param string $directory
   *   The folder of the project's extension, as Drupal reports it.
   *
   * @return string|null
   *   The command text, or NULL.
   */
  public static function forProject(string $project, string $directory): ?string {
    // A machine name is lowercase letters, digits and underscores; refuse
    // anything else so the text can never carry shell syntax. \z, not $: a
    // dollar also matches before a final newline.
    if (preg_match('/^[a-z0-9_]+\z/', $project) !== 1 || $directory === '') {
      return NULL;
    }
    if (!class_exists(InstalledVersions::class)) {
      return NULL;
    }
    $package = 'drupal/' . $project;
    if (!InstalledVersions::isInstalled($package)) {
      return NULL;
    }
    $install_path = InstalledVersions::getInstallPath($package);
    if ($install_path === NULL) {
      return NULL;
    }
    $composer_dir = realpath($install_path);
    $extension_dir = realpath($directory);
    if ($composer_dir === FALSE || $extension_dir === FALSE || $composer_dir !== $extension_dir) {
      return NULL;
    }
    return 'composer update ' . $package . ' --with-all-dependencies';
  }

}
