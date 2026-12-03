<?php

declare(strict_types=1);

namespace Drupal\Tests\module_matrix\Kernel;

use Drupal\Core\Form\FormState;
use Drupal\Core\Render\Element;
use Drupal\KernelTests\KernelTestBase;
use Drupal\module_matrix\Hook\ModuleMatrixHooks;
use Drupal\module_matrix\UpdateStatus;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The Filter by updates group and the "N modules need updates" link.
 *
 * Both appear only with the Update Manager and access to its report. Option
 * keys come from UpdateStatus; Unsupported is not counted.
 *
 * @group module_matrix
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('module_matrix')]
#[RunTestsInSeparateProcesses]
class UpdateFilterTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'update', 'module_matrix'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->container->get('router.builder')->rebuild();
  }

  /**
   * Runs the Extend form alter with fixed update buckets.
   *
   * The form gets one row per bucket key except those in $no_row, the way
   * core leaves hidden and obsolete modules out of the Extend form.
   *
   * @param array<string, string> $buckets
   *   Bucket names keyed by module machine name.
   * @param list<string> $no_row
   *   Modules in the update data that the form renders no row for.
   *
   * @return array<string, mixed>
   *   The altered form.
   */
  protected function alteredForm(array $buckets, array $no_row = []): array {
    // The parent constructor resolves every dependency the alter reads from
    // the Kernel container. Only the update buckets are fixed, through a
    // method, so the double keeps the parent's constructor signature.
    $hooks = new class extends ModuleMatrixHooks {

      /**
       * Fixes the update buckets the alter reads.
       *
       * @param array<string, string> $buckets
       *   Bucket names keyed by module machine name.
       */
      public function withBuckets(array $buckets): static {
        $this->updateBuckets = $buckets;
        return $this;
      }

    };
    $hooks->withBuckets($buckets);
    $form = ['modules' => ['Test' => []]];
    foreach (array_diff(array_keys($buckets), $no_row) as $module_name) {
      $form['modules']['Test'][$module_name] = ['name' => ['#markup' => $module_name]];
    }
    $hooks->formSystemModulesAlter($form, new FormState(), 'system_modules');
    return $form;
  }

  /**
   * With report access: group in More filters, options from UpdateStatus.
   */
  public function testGroupAndCountWithAccess(): void {
    $this->setUpCurrentUser([], ['administer site configuration']);
    $form = $this->alteredForm([
      'a' => UpdateStatus::NOT_CURRENT,
      'b' => UpdateStatus::SECURITY,
      'c' => UpdateStatus::SECURITY,
      'd' => UpdateStatus::UNSUPPORTED,
      'e' => UpdateStatus::CURRENT,
      // In the update data, but the form has no row for it (hidden or
      // obsolete): not counted, as no row carries its data-update.
      'hidden_one' => UpdateStatus::SECURITY,
    ], ['hidden_one']);
    $group = $form['filters']['more']['update']['checkboxes'];
    $this->assertSame('update', $group['#attributes']['data-mm-group']);
    $this->assertSame([UpdateStatus::NOT_CURRENT, UpdateStatus::SECURITY], array_keys($group['#options']));
    $this->assertContains(['key' => 'update', 'inMore' => TRUE], $form['filters']['#attached']['drupalSettings']['moduleMatrix']['groups']);
    // Three rows need updates, two of them security; Unsupported and the
    // module without a row are not counted. The link sits on the status line
    // after the live region, never inside it.
    $line = $form['filters']['status_line'];
    $summary = $line['update_summary'];
    // The security count is wrapped in a class for styling; the text is the
    // same without the tags.
    $this->assertSame('3 need updates (2 security)', strip_tags((string) $summary['#title']));
    $this->assertStringContainsString('<strong class="mm-update-security">2 security</strong>', (string) $summary['#title']);
    $this->assertSame('update.status', $summary['#url']->getRouteName());
    $this->assertSame(0, $summary['#cache']['max-age']);
    $this->assertContains('user.permissions', $summary['#cache']['contexts']);
    $this->assertSame('polite', $line['count']['#attributes']['aria-live']);
    $this->assertArrayNotHasKey('update_summary', $line['count']);
    $this->assertArrayNotHasKey('update_summary', $form);
    // Placement: the pill comes before the status text in render order.
    $this->assertSame(['update_summary', 'count'], Element::children($line));
  }

  /**
   * One module that needs an update reads in the singular.
   */
  public function testSingularPill(): void {
    $this->setUpCurrentUser([], ['administer site configuration']);
    $form = $this->alteredForm(['a' => UpdateStatus::NOT_CURRENT]);
    $this->assertSame('1 needs an update', strip_tags((string) $form['filters']['status_line']['update_summary']['#title']));
  }

  /**
   * No link at count 0; the group stays.
   */
  public function testNoLinkAtZero(): void {
    $this->setUpCurrentUser([], ['administer site configuration']);
    $form = $this->alteredForm(['a' => UpdateStatus::CURRENT, 'b' => UpdateStatus::UNSUPPORTED]);
    $this->assertArrayNotHasKey('#type', $form['filters']['status_line']['update_summary']);
    $this->assertArrayHasKey('update', $form['filters']['more']);
  }

  /**
   * Without report access: no group, no link.
   */
  public function testNothingWithoutAccess(): void {
    $this->setUpCurrentUser([], ['administer modules']);
    $form = $this->alteredForm(['a' => UpdateStatus::SECURITY]);
    $this->assertArrayNotHasKey('#type', $form['filters']['status_line']['update_summary']);
    $this->assertArrayNotHasKey('update', $form['filters']['more']);
    $this->assertNotContains(['key' => 'update', 'inMore' => TRUE], $form['filters']['#attached']['drupalSettings']['moduleMatrix']['groups']);
  }

  /**
   * Without the Update Manager: no group, no link, nothing read.
   */
  public function testNothingWithoutUpdateManager(): void {
    // Uninstalling a module runs the User module's cleanup of its stored data.
    $this->installSchema('user', ['users_data']);
    $this->container->get('module_installer')->uninstall(['update']);
    $this->container->get('router.builder')->rebuild();
    $this->setUpCurrentUser([], ['administer site configuration']);
    $form = $this->alteredForm(['a' => UpdateStatus::SECURITY]);
    // The key is an empty placeholder that fixes the render order; nothing is
    // built into it (no link, no cache metadata).
    $this->assertSame([], $form['filters']['status_line']['update_summary']);
    $this->assertArrayNotHasKey('update', $form['filters']['more']);
  }

}
