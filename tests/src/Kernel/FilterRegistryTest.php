<?php

declare(strict_types=1);

namespace Drupal\Tests\module_matrix\Kernel;

use Drupal\Core\Form\FormState;
use Drupal\KernelTests\KernelTestBase;
use Drupal\module_matrix\Hook\ModuleMatrixHooks;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Drift test: the Extend page filter groups come from one registry.
 *
 * Goes red when a group's element, data-mm-group attribute, placement or the
 * drupalSettings list the script reads stop agreeing with filterGroups(), or
 * when a 1.1.x class, option or mm_ key name changes.
 *
 * @group module_matrix
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('module_matrix')]
#[RunTestsInSeparateProcesses]
class FilterRegistryTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'module_matrix'];

  /**
   * Runs the Extend form alter on an empty form.
   *
   * @return array<string, mixed>
   *   The altered form.
   */
  protected function alteredForm(): array {
    $this->container->get('router.builder')->rebuild();
    $form = [];
    $form_state = new FormState();
    $this->container->get('class_resolver')
      ->getInstanceFromDefinition(ModuleMatrixHooks::class)
      ->formSystemModulesAlter($form, $form_state, 'system_modules');
    return $form;
  }

  /**
   * Each group is built where 1.1.x put it, with its old class and options.
   */
  public function testGroupsKeepTheirMarkup(): void {
    $form = $this->alteredForm();
    /** @var array<string, array{0: bool, 1: string, 2: list<string>}> $expected */
    $expected = [
      'status' => [FALSE, 'enable-filter', ['1', '0', 'unavailable']],
      'source' => [FALSE, 'source-filter', ['core', 'contrib', 'custom']],
      'lifecycle' => [TRUE, 'lifecycle-filter', ['stable', 'deprecated', 'experimental', 'obsolete']],
      'stability' => [TRUE, 'stability-filter', ['stable', 'rc', 'beta', 'alpha', 'dev']],
    ];
    foreach ($expected as $key => [$in_more, $class, $options]) {
      $container = $in_more ? $form['filters']['more'][$key] : $form['filters'][$key];
      $this->assertSame(['module-matrix-' . $key, 'form-item'], $container['#attributes']['class'], $key);
      $checkboxes = $container['checkboxes'];
      $this->assertSame('checkboxes', $checkboxes['#type'], $key);
      $this->assertSame(['form-checkboxes', $class], $checkboxes['#attributes']['class'], $key);
      $this->assertSame($key, $checkboxes['#attributes']['data-mm-group'], $key);
      $this->assertSame('true', $checkboxes['#attributes']['data-selectify-skip'], $key);
      $this->assertSame($options, array_map('strval', array_keys($checkboxes['#options'])), $key);
    }
    // Render order stays: text, status, source, then the disclosure.
    $children = array_keys($form['filters']);
    $children = array_values(array_filter($children, static fn($k): bool => !str_starts_with((string) $k, '#')));
    $this->assertSame(['text', 'status', 'source', 'more'], array_slice($children, 0, 4));
  }

  /**
   * The script gets the same list, with its More filters placement.
   */
  public function testDrupalSettingsMatchTheRegistry(): void {
    $form = $this->alteredForm();
    $this->assertContains('module_matrix/main', $form['filters']['#attached']['library']);
    $this->assertSame([
      ['key' => 'status', 'inMore' => FALSE],
      ['key' => 'source', 'inMore' => FALSE],
      ['key' => 'lifecycle', 'inMore' => TRUE],
      ['key' => 'stability', 'inMore' => TRUE],
    ], $form['filters']['#attached']['drupalSettings']['moduleMatrix']['groups']);
    // Every listed group exists in the form, where inMore says it is.
    foreach ($form['filters']['#attached']['drupalSettings']['moduleMatrix']['groups'] as $group) {
      $parent = $group['inMore'] ? $form['filters']['more'] : $form['filters'];
      $this->assertArrayHasKey($group['key'], $parent);
    }
  }

}
