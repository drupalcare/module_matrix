<?php

declare(strict_types=1);

namespace Drupal\Tests\module_matrix\Kernel;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Drupal\Component\Serialization\Yaml;
use Drupal\KernelTests\KernelTestBase;

/**
 * Tests the module_matrix configuration schema and defaults.
 *
 * @group module_matrix
 */
#[Group('module_matrix')]
#[RunTestsInSeparateProcesses]
class ConfigSchemaTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'module_matrix'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['module_matrix']);
  }

  /**
   * Tests that the installed config matches the schema.
   */
  public function testConfigSchema(): void {
    $config = $this->config('module_matrix.settings');

    // Verify boolean field defaults from install config.
    $boolean_fields = [
      'module_machine_name',
      'module_version',
      'module_lifecycle',
      'module_requires',
      'module_required_by',
      'module_status',
      'module_project',
      'module_subpath',
      'module_mtime',
      'module_stability',
      'module_links',
      'module_issue_link',
      'module_usage_link',
      'module_schema_version',
      'update_pages',
      'scrollable_sidebar',
      'grid_layout',
      'compact_layout',
    ];

    foreach ($boolean_fields as $field) {
      $value = $config->get($field);
      $this->assertIsBool($value, "Config key '$field' should be a boolean.");
    }

    // Verify string field defaults.
    $this->assertSame('light', $config->get('style_mode'));
    $this->assertSame('neutral', $config->get('accent_color'));
    $this->assertSame('left', $config->get('layout'));
  }

  /**
   * Tests the schema, the install defaults and the form submit list agree.
   *
   * Default settings live in three places (F6 of the 1.2.0 plan). Every
   * schema key must exist in config/install, and every module_* field must be
   * in the settings form's field list and its submit list, so a new key cannot
   * be added in one place only.
   */
  public function testSchemaInstallAndFormAgree(): void {
    $module_dir = \dirname(__DIR__, 3);
    $schema = Yaml::decode(file_get_contents($module_dir . '/config/schema/module_matrix.schema.yml'));
    $install = Yaml::decode(file_get_contents($module_dir . '/config/install/module_matrix.settings.yml'));
    $form_source = file_get_contents($module_dir . '/src/Form/ModuleMatrixSettingsForm.php');

    foreach (array_keys($schema['module_matrix.settings']['mapping']) as $key) {
      $this->assertArrayHasKey($key, $install, "Schema key '$key' is missing from config/install.");
      if (str_starts_with($key, 'module_')) {
        $this->assertSame(2, substr_count($form_source, "'$key'"), "Field '$key' must be in the form field list and the submit list.");
      }
    }
    foreach (array_keys($install) as $key) {
      $this->assertArrayHasKey($key, $schema['module_matrix.settings']['mapping'], "Install key '$key' is missing from the schema.");
    }
    $this->assertFalse($install['module_schema_version'], 'Schema version is off by default.');
    $this->assertTrue($install['update_pages'], 'The Update pages takeover is on by default.');
  }

  /**
   * Tests update 10101 adds the key only when it is missing.
   */
  public function testUpdate10101(): void {
    \Drupal::moduleHandler()->loadInclude('module_matrix', 'install');
    $editable = \Drupal::configFactory()->getEditable('module_matrix.settings');

    $editable->clear('module_schema_version')->save();
    module_matrix_update_10101();
    $this->assertFalse($this->config('module_matrix.settings')->get('module_schema_version'));

    $editable->set('module_schema_version', TRUE)->save();
    module_matrix_update_10101();
    $this->assertTrue($this->config('module_matrix.settings')->get('module_schema_version'));
  }

  /**
   * Tests that layout display options are disabled by default.
   */
  public function testLayoutDefaults(): void {
    $config = $this->config('module_matrix.settings');

    $this->assertFalse($config->get('scrollable_sidebar'));
    $this->assertFalse($config->get('grid_layout'));
    $this->assertFalse($config->get('compact_layout'));
  }

  /**
   * Tests that configuration can be updated and persisted.
   */
  public function testConfigUpdate(): void {
    // Update a few settings.
    $editable = \Drupal::configFactory()->getEditable('module_matrix.settings');
    $editable->set('layout', 'right');
    $editable->set('style_mode', 'dark');
    $editable->set('compact_layout', TRUE);
    $editable->set('module_links', FALSE);
    $editable->save();

    // Re-read and verify.
    $updated = $this->config('module_matrix.settings');
    $this->assertSame('right', $updated->get('layout'));
    $this->assertSame('dark', $updated->get('style_mode'));
    $this->assertTrue($updated->get('compact_layout'));
    $this->assertFalse($updated->get('module_links'));
  }

}
