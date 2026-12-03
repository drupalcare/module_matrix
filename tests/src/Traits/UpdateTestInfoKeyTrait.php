<?php

declare(strict_types=1);

namespace Drupal\Tests\module_matrix\Traits;

/**
 * Names the update_test config key that fakes installed extension info.
 *
 * Core's update_test module renamed its key when hook_system_info_alter()
 * became hook_extension_info_alter(): 'system_info' up to the 12.0.x branch,
 * 'extension_info' on core's main branch (update_test.schema.yml, read
 * 2026-12-02 from git.drupalcode.org). Writing the key the schema does not
 * know throws SchemaIncompleteException, so the key is read from the schema
 * of the core under test instead of from a version number.
 */
trait UpdateTestInfoKeyTrait {

  /**
   * Returns the update_test.settings key for faked extension info.
   */
  protected function updateTestInfoKey(): string {
    $definition = $this->container->get('config.typed')->getDefinition('update_test.settings');
    return isset($definition['mapping']['extension_info']) ? 'extension_info' : 'system_info';
  }

}
