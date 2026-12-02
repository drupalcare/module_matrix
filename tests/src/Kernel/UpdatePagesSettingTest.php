<?php

declare(strict_types=1);

namespace Drupal\Tests\module_matrix\Kernel;

use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the update_pages switch: default, update 10102 and the settings form.
 *
 * The switch turns the Module Matrix layout for Available updates and Update
 * Status settings on or off. Off removes only that redesign; the 1.2.0 search
 * and status filter on the report is a separate feature and stays.
 *
 * @group module_matrix
 */
#[Group('module_matrix')]
#[RunTestsInSeparateProcesses]
class UpdatePagesSettingTest extends KernelTestBase {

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
   * Tests a new install has the switch on and typed as a boolean.
   */
  public function testDefaultIsOn(): void {
    $this->assertTrue($this->config('module_matrix.settings')->get('update_pages'));
  }

  /**
   * Tests update 10102 adds TRUE when the key is missing.
   */
  public function testUpdate10102AddsTrueWhenMissing(): void {
    \Drupal::moduleHandler()->loadInclude('module_matrix', 'install');
    \Drupal::configFactory()->getEditable('module_matrix.settings')->clear('update_pages')->save();
    $this->assertNull($this->config('module_matrix.settings')->get('update_pages'));

    module_matrix_update_10102();
    $this->assertTrue($this->config('module_matrix.settings')->get('update_pages'));
  }

  /**
   * Tests update 10102 keeps an existing FALSE and never overwrites it.
   */
  public function testUpdate10102KeepsFalse(): void {
    \Drupal::moduleHandler()->loadInclude('module_matrix', 'install');
    \Drupal::configFactory()->getEditable('module_matrix.settings')->set('update_pages', FALSE)->save();

    module_matrix_update_10102();
    $this->assertFalse($this->config('module_matrix.settings')->get('update_pages'));
  }

  /**
   * Tests update 10102 returns a message string.
   */
  public function testUpdate10102ReturnsMessage(): void {
    \Drupal::moduleHandler()->loadInclude('module_matrix', 'install');
    $this->assertNotSame('', module_matrix_update_10102());
  }

  /**
   * Tests the settings form carries the checkbox, its save and the Colors text.
   *
   * Source-level check, the same method ConfigSchemaTest uses for the field
   * lists: the form is built by a plugin-heavy page, so the strings and the
   * saved key are pinned here and the rendered form is covered by the
   * functional tests.
   */
  public function testSettingsFormSource(): void {
    $source = file_get_contents(\dirname(__DIR__, 3) . '/src/Form/ModuleMatrixSettingsForm.php');
    $this->assertStringContainsString("['color_theme']['update_pages']", $source);
    $this->assertStringContainsString("'Apply Module Matrix to the Update pages'", $source);
    $this->assertStringContainsString("->set('update_pages', (bool) \$form_state->getValue('update_pages'))", $source);
    $this->assertStringContainsString(
      "'Style mode and accent for the Extend, Uninstall, Available updates and Update Status settings pages'",
      $source,
    );
    $this->assertStringNotContainsString("'Style mode and accent for the Extend and Uninstall pages'", $source);
  }

}
