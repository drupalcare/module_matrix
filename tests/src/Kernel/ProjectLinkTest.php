<?php

declare(strict_types=1);

namespace Drupal\Tests\module_matrix\Kernel;

use Drupal\Component\Utility\Html;
use Drupal\KernelTests\KernelTestBase;
use Drupal\system\Form\ModulesListForm;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests which module names link to a drupal.org project.
 *
 * @group module_matrix
 */
#[Group('module_matrix')]
#[RunTestsInSeparateProcesses]
class ProjectLinkTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'module_matrix'];

  /**
   * A core module does not link to a project page.
   *
   * The folder of a core module is not a project: Datetime is not
   * https://drupal.org/project/datetime.
   */
  public function testCoreModulesHaveNoProjectLink(): void {
    $this->installEntitySchema('user');
    $this->installConfig(['system', 'module_matrix']);
    $this->container->get('theme_installer')->install(['stark']);

    $form = $this->container->get('form_builder')->getForm(ModulesListForm::class);
    $xpath = new \DOMXPath(Html::load((string) $this->container->get('renderer')->renderRoot($form)));

    $rows = ['core' => 0, 'contrib' => 0];
    $links = ['core' => [], 'contrib' => []];
    // Core's own test modules are on this page only while tests run.
    foreach ($xpath->query('//div[@data-machine-name and @data-package != "Testing"]') as $row) {
      $this->assertInstanceOf(\DOMElement::class, $row);
      $source = $row->getAttribute('data-source');
      $rows[$source] = ($rows[$source] ?? 0) + 1;
      foreach ($xpath->query('.//a[@class="name"]', $row) as $link) {
        $this->assertInstanceOf(\DOMElement::class, $link);
        $links[$source][$row->getAttribute('data-machine-name')] = $link->getAttribute('href');
      }
    }

    // Control: the page lists the modules, and this one has its link when the
    // site keeps it below contrib/. drupal.org tests it below custom/.
    $this->assertGreaterThan(30, $rows['core']);
    $source = module_matrix_get_source($this->container->get('extension.list.module')->get('module_matrix'));
    $this->assertSame(
      $source === 'contrib' ? 'https://drupal.org/project/module_matrix' : NULL,
      $links[$source]['module_matrix'] ?? NULL,
    );

    $this->assertSame([], $links['core'], 'Core modules have no project link.');
  }

}
