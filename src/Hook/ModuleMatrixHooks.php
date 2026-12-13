<?php

namespace Drupal\module_matrix\Hook;

use Drupal\Component\Utility\DeprecationHelper;
use Drupal\Component\Utility\Html;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\Extension\Exception\UnknownExtensionException;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Extension\ThemeExtensionList;
use Drupal\Core\Form\FormBuilderInterface;
use Drupal\Core\Url;
use Drupal\Core\Render\Element;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Template\Attribute;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Update\UpdateHookRegistry;
use Drupal\module_matrix\ComposerCommand;
use Drupal\module_matrix\Form\UpdateReportFilterForm;
use Drupal\module_matrix\UpdateStatus;
use Drupal\update\UpdateManagerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Hook implementations for module_matrix.
 *
 * The class implements ContainerInjectionInterface on purpose. It is a service
 * (module_matrix.services.yml), and the #[LegacyHook] wrappers in the .module
 * file reach it through the class resolver. The resolver takes the service when
 * the container has it. A site updated from 1.0.12 runs the new .module against
 * a container compiled before the service existed, until a cache rebuild; then
 * the resolver calls create() instead, which builds the same object from the
 * same services. LegacyHookStaleContainerTest guards that second path.
 *
 * The class is not final because tests subclass it. create() builds it with
 * "new static", so the constructor signature is a contract subclasses keep.
 *
 * @phpstan-consistent-constructor
 */
class ModuleMatrixHooks implements ContainerInjectionInterface {
  use StringTranslationTrait;

  /**
   * Update buckets keyed by module machine name, once per instance.
   *
   * @var array<string, string>|null
   */
  protected ?array $updateBuckets = NULL;

  /**
   * The config factory.
   */
  protected readonly ConfigFactoryInterface $configFactory;

  /**
   * The current route match.
   */
  protected readonly RouteMatchInterface $routeMatch;

  /**
   * The module handler.
   */
  protected readonly ModuleHandlerInterface $moduleHandler;

  /**
   * The form builder.
   */
  protected readonly FormBuilderInterface $formBuilder;

  /**
   * The module extension list.
   */
  protected readonly ModuleExtensionList $moduleExtensionList;

  /**
   * The update hook registry, read for the schema version field.
   */
  protected readonly UpdateHookRegistry $updateHookRegistry;

  /**
   * The update manager, or NULL while the update module is not installed.
   */
  protected readonly ?UpdateManagerInterface $updateManager;

  /**
   * The theme extension list, read for the Composer command of a theme.
   */
  protected readonly ThemeExtensionList $themeExtensionList;

  /**
   * The Drupal root folder, which extension paths are relative to.
   */
  protected readonly string $appRoot;

  /**
   * Constructs the hook class.
   *
   * Every argument is nullable because a container compiled for release 1.1.1
   * builds this service with no arguments until the cache is rebuilt. A missing
   * argument is read from the container; remove the fallback when support for
   * 1.1.x ends. This is not a caller mistake, so it triggers no deprecation.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface|null $configFactory
   *   The config factory.
   * @param \Drupal\Core\Routing\RouteMatchInterface|null $routeMatch
   *   The current route match.
   * @param \Drupal\Core\Extension\ModuleHandlerInterface|null $moduleHandler
   *   The module handler.
   * @param \Drupal\Core\Form\FormBuilderInterface|null $formBuilder
   *   The form builder.
   * @param \Drupal\Core\Extension\ModuleExtensionList|null $moduleExtensionList
   *   The module extension list.
   * @param \Drupal\Core\Update\UpdateHookRegistry|null $updateHookRegistry
   *   The update hook registry, read for the schema version field.
   * @param \Drupal\update\UpdateManagerInterface|null $updateManager
   *   The update manager. When NULL it is read from the container, but only
   *   while the update module is installed.
   * @param \Drupal\Core\Extension\ThemeExtensionList|null $themeExtensionList
   *   The theme extension list. When NULL it is read from the container.
   * @param string|null $appRoot
   *   The Drupal root folder. When NULL it is read from the container.
   */
  // phpcs:disable DrupalPractice.Objects.GlobalDrupal.GlobalDrupal
  public function __construct(
    ?ConfigFactoryInterface $configFactory = NULL,
    ?RouteMatchInterface $routeMatch = NULL,
    ?ModuleHandlerInterface $moduleHandler = NULL,
    ?FormBuilderInterface $formBuilder = NULL,
    ?ModuleExtensionList $moduleExtensionList = NULL,
    ?UpdateHookRegistry $updateHookRegistry = NULL,
    ?UpdateManagerInterface $updateManager = NULL,
    ?ThemeExtensionList $themeExtensionList = NULL,
    ?string $appRoot = NULL,
  ) {
    $this->configFactory = $configFactory ?? \Drupal::service('config.factory');
    $this->routeMatch = $routeMatch ?? \Drupal::service('current_route_match');
    $this->moduleHandler = $moduleHandler ?? \Drupal::service('module_handler');
    $this->formBuilder = $formBuilder ?? \Drupal::service('form_builder');
    $this->moduleExtensionList = $moduleExtensionList ?? \Drupal::service('extension.list.module');
    $this->updateHookRegistry = $updateHookRegistry ?? \Drupal::service('update.update_hook_registry');
    if ($updateManager === NULL && $this->moduleHandler->moduleExists('update')) {
      $updateManager = \Drupal::service('update.manager');
    }
    $this->updateManager = $updateManager;
    $this->themeExtensionList = $themeExtensionList ?? \Drupal::service('extension.list.theme');
    $this->appRoot = $appRoot ?? \Drupal::root();
  }

  // phpcs:enable DrupalPractice.Objects.GlobalDrupal.GlobalDrupal

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('config.factory'),
      $container->get('current_route_match'),
      $container->get('module_handler'),
      $container->get('form_builder'),
      $container->get('extension.list.module'),
      $container->get('update.update_hook_registry'),
      $container->get('update.manager', ContainerInterface::NULL_ON_INVALID_REFERENCE),
      $container->get('extension.list.theme'),
      (string) $container->getParameter('app.root'),
    );
  }

  /**
   * The update_pages switch, the one place its default is decided.
   *
   * Delegates to module_matrix_update_pages_enabled(), which the settings form
   * calls too.
   *
   * @return bool
   *   TRUE when the Module Matrix layout applies to the Update pages.
   */
  protected function updatePagesEnabled(): bool {
    return module_matrix_update_pages_enabled($this->configFactory->get('module_matrix.settings'));
  }

  /**
   * Implements hook_help().
   */
  #[Hook('help')]
  public function help(string $route_name, RouteMatchInterface $route_match): ?string {
    if ($route_name === 'help.page.module_matrix') {
      return _module_matrix_helper_render_readme();
    }
    return NULL;
  }

  /**
   * Implements hook_theme_registry_alter().
   *
   * @param array<string, mixed> $theme_registry
   *   The theme registry.
   */
  #[Hook('theme_registry_alter')]
  public function themeRegistryAlter(array &$theme_registry): void {
    $templates = [
      'system_modules_uninstall' => 'system-modules-uninstall',
      'system_modules_details' => 'system-modules-details',
    ];
    $module_path = $this->moduleExtensionList->getPath('module_matrix') . '/templates';
    foreach ($templates as $key => $template) {
      if (isset($theme_registry[$key])) {
        $theme_registry[$key]['path'] = $module_path;
        $theme_registry[$key]['template'] = $template;
      }
    }
  }

  /**
   * Implements hook_preprocess_HOOK() for system_modules_details.
   *
   * @param array<mixed> $variables
   *   The template variables.
   */
  #[Hook('preprocess_system_modules_details')]
  public function preprocessSystemModulesDetails(array &$variables): void {
    $config = $this->configFactory->get('module_matrix.settings');
    // The output depends on this config, so say so; the preprocess read it
    // without declaring it before.
    CacheableMetadata::createFromRenderArray($variables)
      ->addCacheTags($config->getCacheTags())
      ->applyTo($variables);
    $extension_list = $this->moduleExtensionList->getList();
    // Get categorized modules (parents and submodules).
    [$parent_modules, $sub_modules] = module_matrix_categorize_modules($extension_list);
    // Only fetched when the schema version field is switched on.
    $schema_registry = $config->get('module_schema_version')
      ? $this->updateHookRegistry
      : NULL;
    // Update buckets for the Filter by updates group (data-update), only for
    // a person who may see the Available updates report.
    $update_access = $this->updateReportAccess();
    $update_buckets = [];
    if ($update_access !== NULL) {
      $this->updateCacheability($update_access)->applyTo($variables);
      if ($update_access->isAllowed()) {
        $update_buckets = $this->updateBuckets();
      }
    }
    // Enhance module details.
    foreach ($variables['modules'] as &$module) {
      $id = $module['name']['#parents'][1] ?? NULL;
      if ($id && isset($extension_list[$id])) {
        module_matrix_enhance_module($module, $extension_list[$id], $parent_modules, $sub_modules, $extension_list);
        $module['update'] = $update_buckets[$id] ?? '';
        if ($schema_registry !== NULL) {
          // A module that is not installed has no schema version (-1).
          $schema_version = $schema_registry->getInstalledVersion($id);
          $module['schema_version'] = $schema_version >= 0 ? $schema_version : NULL;
        }
      }
    }
    foreach ($variables['modules'] as &$module) {
      // Process "requires" field to style missing/disabled modules.
      if (isset($module['requires']) && is_array($module['requires']) && !empty($module['requires']['#markup'])) {
        $module['requires']['#markup'] = module_matrix_style_dependency_status($module['requires']['#markup']);
      }
      // Process "required_by" field to style missing/disabled modules.
      if (isset($module['required_by']) && is_array($module['required_by']) && !empty($module['required_by']['#markup'])) {
        $module['required_by']['#markup'] = module_matrix_style_dependency_status($module['required_by']['#markup']);
      }
    }
    // Add visibility settings and enabled count to variables.
    $module_options = module_matrix_get_modules_options($config);
    $variables['enabled_count'] = count(array_filter($module_options, fn($value) => $value === TRUE));
    // Merge module options with visibility settings.
    $variables['visibility'] = array_merge($module_options, module_matrix_get_visibility_settings($config));
  }

  /**
   * Implements hook_preprocess_HOOK() for system_modules_uninstall.
   *
   * @param array<mixed> $variables
   *   The template variables.
   */
  #[Hook('preprocess_system_modules_uninstall')]
  public function preprocessSystemModulesUninstall(array &$variables): void {
    $config = $this->configFactory->get('module_matrix.settings');
    CacheableMetadata::createFromRenderArray($variables)
      ->addCacheTags($config->getCacheTags())
      ->applyTo($variables);
    $variables['visibility'] = module_matrix_get_visibility_settings($config);
    $extension_list = $this->moduleExtensionList->getList();
    // Package rail, same as the Extend page. Read from each module's info
    // file; nothing is stored. Keyed by package name, value is the row count.
    $packages = [];
    foreach ($variables['modules'] as &$module) {
      // Core keys the form by machine name but drops the key in its own
      // preprocess; the checkbox parents still carry it (uninstall[NAME]).
      $machine_name = $module['checkbox']['#parents'][1] ?? '';
      $package = (string) ($extension_list[$machine_name]->info['package'] ?? $this->t('Other'));
      $module['machine_name'] = $machine_name;
      $module['package'] = $package;
      $packages[$package] = ($packages[$package] ?? 0) + 1;
      // Process "required_by" field for uninstall page.
      if (isset($module['required_by']) && is_array($module['required_by']) && !empty($module['required_by']['#markup'])) {
        $module['required_by']['#markup'] = module_matrix_style_dependency_status($module['required_by']['#markup']);
      }
    }
    unset($module);
    ksort($packages, SORT_NATURAL | SORT_FLAG_CASE);
    $variables['packages'] = $packages;
    $variables['modules_total'] = count($variables['modules']);
  }

  /**
   * Implements hook_preprocess_HOOK() for update_report.
   *
   * With the update_pages switch on, on the report route, it prepares
   * everything the Module Matrix report template prints: the layout bar, the
   * rail counts, each project type's rows split into "needs attention" and
   * "up to date", the row marks (data-mm-*) and the search and status filter
   * form above the tables. Core's markup and classes are kept as they are.
   * With the switch off, or on any other route, it adds nothing: core's page
   * stays exactly as core builds it. Only the cache tag is added, so that
   * saving the switch refreshes the page either way.
   *
   * @param array<mixed> $variables
   *   The template variables.
   */
  #[Hook('preprocess_update_report')]
  public function preprocessUpdateReport(array &$variables): void {
    $config = $this->configFactory->get('module_matrix.settings');
    // The output depends on the switch (and on style mode and accent), so say
    // so, whether the switch is on or off: saving the settings form must
    // refresh the page either way.
    CacheableMetadata::createFromRenderArray($variables)
      ->addCacheTags($config->getCacheTags())
      ->applyTo($variables);
    // Switch off: nothing else is added, not even the filter form or the row
    // marks (owner, 2026-12-01).
    if (!$this->takesOverUpdateReport()) {
      return;
    }
    $variables['mm_updates'] = TRUE;
    $variables['visibility'] = module_matrix_get_visibility_settings($config);
    $variables['mm_layout_bar'] = $this->buildLayoutBar();
    if (empty($variables['project_types']) || !is_array($variables['project_types'])) {
      return;
    }
    foreach ($variables['project_types'] as &$project_type) {
      if (!isset($project_type['table']) || !is_array($project_type['table'])) {
        continue;
      }
      foreach (Element::children($project_type['table']) as $row_key) {
        $project = $project_type['table'][$row_key]['status']['#project'] ?? NULL;
        if (!is_array($project)) {
          continue;
        }
        $name = (string) ($project['name'] ?? '');
        $title = (string) ($project['title'] ?? '');
        // Core sets only 'class' here; add to it, never replace it.
        $attributes = &$project_type['table'][$row_key]['#attributes'];
        $attributes['data-mm-update'] = $this->updateBucket($project['status'] ?? NULL);
        $attributes['data-mm-name'] = mb_strtolower($title !== '' ? $title : $name);
        $attributes['data-mm-machine'] = mb_strtolower($name);
        unset($attributes);
      }
    }
    unset($project_type);

    $this->buildReportTriage($variables);

    $variables['last_checked'] = [
      'mm_filter' => $this->formBuilder->getForm(UpdateReportFilterForm::class),
      'core' => $variables['last_checked'] ?? [],
    ];
  }

  /**
   * Whether the Module Matrix layout applies to the current Update page.
   *
   * True only on the Available updates report route and only while the
   * update_pages switch is on. Everything Module Matrix adds to the report
   * asks this one method, the 1.2.0 search and status filter included.
   *
   * @return bool
   *   TRUE when the redesign applies.
   */
  protected function takesOverUpdateReport(): bool {
    if ($this->routeMatch->getRouteName() !== 'update.status') {
      return FALSE;
    }
    return $this->updatePagesEnabled();
  }

  /**
   * Adds the Module Matrix suggestion to one update theme hook.
   *
   * A suggestion is chosen at render time, so the switch needs no theme
   * registry rebuild. Nothing is added off the report route or with the
   * switch off, so core's markup (or the theme's override) renders.
   *
   * @param array<int, string> $suggestions
   *   The suggestions to add to.
   * @param string $hook
   *   The base theme hook, for example update_report.
   */
  protected function addUpdateSuggestion(array &$suggestions, string $hook): void {
    if ($this->takesOverUpdateReport()) {
      $suggestions[] = $hook . '__module_matrix';
    }
  }

  /**
   * Implements hook_theme_suggestions_HOOK_alter() for update_report.
   *
   * @param array<int, string> $suggestions
   *   The suggestions.
   * @param array<string, mixed> $variables
   *   The template variables.
   */
  #[Hook('theme_suggestions_update_report_alter')]
  public function themeSuggestionsUpdateReportAlter(array &$suggestions, array $variables): void {
    $this->addUpdateSuggestion($suggestions, 'update_report');
  }

  /**
   * Implements hook_preprocess_HOOK() for update_project_status.
   *
   * Gives every project row its UpdateStatus bucket as mm_bucket, so the row
   * template, the tiles and the rail read one mapping (UpdateStatus::bucket())
   * and never a second one of their own, and its row kind as mm_kind.
   *
   * @param array<string, mixed> $variables
   *   The template variables.
   */
  #[Hook('preprocess_update_project_status')]
  public function preprocessUpdateProjectStatus(array &$variables): void {
    $project = $variables['project'] ?? [];
    if (!is_array($project)) {
      return;
    }
    $variables['mm_bucket'] = UpdateStatus::bucket($project['status'] ?? NULL);
    $installed = !in_array($project['project_type'] ?? '', ['module-uninstalled', 'theme-uninstalled'], TRUE);
    $variables['mm_kind'] = UpdateStatus::kind($variables['mm_bucket'], $installed);
  }

  /**
   * Implements hook_theme_suggestions_HOOK_alter() for update_project_status.
   *
   * @param array<int, string> $suggestions
   *   The suggestions.
   * @param array<string, mixed> $variables
   *   The template variables.
   */
  #[Hook('theme_suggestions_update_project_status_alter')]
  public function themeSuggestionsUpdateProjectStatusAlter(array &$suggestions, array $variables): void {
    $this->addUpdateSuggestion($suggestions, 'update_project_status');
  }

  /**
   * Implements hook_theme_suggestions_HOOK_alter() for update_version.
   *
   * @param array<int, string> $suggestions
   *   The suggestions.
   * @param array<string, mixed> $variables
   *   The template variables.
   */
  #[Hook('theme_suggestions_update_version_alter')]
  public function themeSuggestionsUpdateVersionAlter(array &$suggestions, array $variables): void {
    $this->addUpdateSuggestion($suggestions, 'update_version');
  }

  /**
   * Implements hook_theme_suggestions_HOOK_alter() for update_last_check.
   *
   * @param array<int, string> $suggestions
   *   The suggestions.
   * @param array<string, mixed> $variables
   *   The template variables.
   */
  #[Hook('theme_suggestions_update_last_check_alter')]
  public function themeSuggestionsUpdateLastCheckAlter(array &$suggestions, array $variables): void {
    $this->addUpdateSuggestion($suggestions, 'update_last_check');
  }

  /**
   * Prepares the triage data for the Module Matrix report template.
   *
   * Reads only what core already put in $variables['project_types'] (rows
   * carry data-mm-update from the caller); no update data is read again.
   * Adds mm_groups (one entry per project type: id, label, is_core, total,
   * current_count, attention_count and the attention and current row
   * lists) and mm_rail (the
   * numbers the rail prints) and mm_health (the three summary tiles: per
   * tile the installed and not installed project counts, the installed and
   * all totals, the not checked count, has_not_installed, the tile labels
   * and off_attention, the Show these count) and mm_commands (the copy
   * commands the Composer rule allows, and whether core needs an update). A
   * row is
   * attributes (an Attribute object made from core's row attributes, the
   * data-mm-* marks included, data-mm-tile and data-mm-installed too),
   * bucket, installed (FALSE for an uninstalled module or theme, which core
   * lists only when it is set to check disabled extensions) and status
   * (core's update_project_status render array). "Needs attention" is
   * every bucket except up to date, so an unknown or unsupported status is
   * counted as needing attention. The shape is the contract written in the
   * docblock of update-report--module-matrix.html.twig.
   *
   * @param array<mixed> $variables
   *   The update_report variables, changed in place.
   */
  protected function buildReportTriage(array &$variables): void {
    $groups = [];
    $rail_types = [];
    $attention_counts = [];
    $all_total = 0;
    $all_current = 0;
    $used_ids = [];
    $tile_counts = [];
    foreach (array_keys(UpdateStatus::tileLabels()) as $tile_name) {
      $tile_counts[$tile_name] = ['installed' => 0, 'not_installed' => 0];
    }
    $installed_total = 0;
    $not_checked = 0;
    $commands = [];
    $core_needs_update = FALSE;
    foreach ($variables['project_types'] as $index => $project_type) {
      $attention = [];
      $current = [];
      $is_core = FALSE;
      if (isset($project_type['table']) && is_array($project_type['table'])) {
        foreach (Element::children($project_type['table']) as $row_key) {
          $row = $project_type['table'][$row_key];
          $bucket = (string) ($row['#attributes']['data-mm-update'] ?? UpdateStatus::UNKNOWN);
          // A project whose module or theme is not installed: core gives it
          // the project type module-uninstalled or theme-uninstalled. A
          // project with some extensions installed stays an installed one.
          $project_kind = (string) ($row['status']['#project']['project_type'] ?? '');
          $installed = !in_array($project_kind, ['module-uninstalled', 'theme-uninstalled'], TRUE);
          $tile = UpdateStatus::tile($bucket);
          // The copy command: contrib projects with a newer or a security
          // release only, and only when the Composer rule holds. Core never
          // gets a command; it gets the drupal.org guide instead.
          if ($project_kind === 'core' || ($row['status']['#project']['name'] ?? '') === 'drupal') {
            $is_core = TRUE;
            $core_needs_update = $core_needs_update || in_array($bucket, [
              UpdateStatus::SECURITY,
              UpdateStatus::UNSUPPORTED,
              UpdateStatus::NOT_CURRENT,
            ], TRUE);
          }
          elseif (in_array($bucket, [UpdateStatus::SECURITY, UpdateStatus::NOT_CURRENT], TRUE)) {
            $project_name = (string) ($row['status']['#project']['name'] ?? '');
            $directory = $this->projectDirectory($project_name, $project_kind);
            $command = $directory === NULL ? NULL : ComposerCommand::forProject($project_name, $directory);
            if ($command !== NULL) {
              $commands[$project_name] = $command;
            }
          }
          $row_attributes = $row['#attributes'] ?? [];
          $row_attributes['data-mm-tile'] = $tile ?? 'none';
          $row_attributes['data-mm-installed'] = $installed ? '1' : '0';
          $entry = [
            'attributes' => new Attribute($row_attributes),
            'bucket' => $bucket,
            'installed' => $installed,
            'status' => $row['status'] ?? [],
          ];
          if ($tile === NULL) {
            $not_checked++;
          }
          else {
            $tile_counts[$tile][$installed ? 'installed' : 'not_installed']++;
          }
          if ($installed) {
            $installed_total++;
          }
          if ($bucket === UpdateStatus::CURRENT) {
            $current[$row_key] = $entry;
          }
          else {
            $attention[$row_key] = $entry;
            $attention_counts[$bucket] = ($attention_counts[$bucket] ?? 0) + 1;
          }
        }
      }
      $total = count($attention) + count($current);
      // Core gives a type a label only; make a stable anchor id from it, and
      // fall back to the position when the label gives nothing or repeats.
      $label = (string) ($project_type['label'] ?? '');
      $id = Html::getId($label);
      if ($id === '' || isset($used_ids[$id])) {
        $id = 'type-' . $index;
      }
      $used_ids[$id] = TRUE;
      // The template prints the attention rows, then the up to date ones,
      // in one flat list. The group message prints the two counts.
      $groups[] = [
        'id' => $id,
        'label' => $project_type['label'] ?? '',
        'is_core' => $is_core,
        'total' => $total,
        'current_count' => count($current),
        'attention_count' => count($attention),
        'attention' => $attention,
        'current' => $current,
      ];
      $rail_types[] = [
        'id' => $id,
        'label' => $project_type['label'] ?? '',
        'current' => count($current),
        'total' => $total,
      ];
      $all_total += $total;
      $all_current += count($current);
    }
    // The counts come from the rows above, which depend on stored update
    // data that carries no cache tags: never cache them.
    CacheableMetadata::createFromRenderArray($variables)
      ->setCacheMaxAge(0)
      ->applyTo($variables);
    // One rail entry per bucket that needs attention and has projects, in
    // the order and with the labels UpdateStatus names. Unknown has no label
    // there, so it is counted in the groups but not listed in the rail.
    $rail_attention = [];
    foreach (UpdateStatus::labels() as $bucket => $label) {
      if ($bucket === UpdateStatus::CURRENT || empty($attention_counts[$bucket])) {
        continue;
      }
      $rail_attention[] = [
        'bucket' => $bucket,
        'label' => $label,
        'count' => $attention_counts[$bucket],
      ];
    }
    $not_installed_total = $all_total - $installed_total;
    // The Show these count: projects not installed that need attention, the
    // same set the script shows for data-mm-installed="0" rows in the
    // attention and update tiles.
    $off_attention = $tile_counts[UpdateStatus::TILE_ATTENTION]['not_installed'] + $tile_counts[UpdateStatus::TILE_UPDATE]['not_installed'];
    ksort($commands);
    $variables['mm_groups'] = $groups;
    $variables['mm_commands'] = [
      'commands' => $commands,
      'core_needs_update' => $core_needs_update,
      'core_url' => ComposerCommand::CORE_GUIDE_URL,
    ];
    $variables['mm_health'] = [
      'labels' => UpdateStatus::tileLabels(),
      'off_attention' => $off_attention,
      'tiles' => $tile_counts,
      'installed_total' => $installed_total,
      'all_total' => $all_total,
      'not_checked' => $not_checked,
      'has_not_installed' => $not_installed_total > 0,
    ];
    $variables['mm_rail'] = [
      'attention' => $rail_attention,
      'all' => ['current' => $all_current, 'total' => $all_total],
      'types' => $rail_types,
    ];
  }

  /**
   * The folder of a project's extension, or NULL when Drupal does not know it.
   *
   * The project machine name is taken as the extension machine name, which
   * holds for the project's main module or theme. A project whose name matches
   * no extension gets no command. The path is made absolute from the Drupal
   * root so it can be compared with Composer's install path.
   *
   * @param string $name
   *   The project machine name.
   * @param string $project_kind
   *   The project type core reports, for example module or theme-uninstalled.
   *
   * @return string|null
   *   The absolute folder, or NULL.
   */
  protected function projectDirectory(string $name, string $project_kind): ?string {
    if ($name === '') {
      return NULL;
    }
    $lists = str_starts_with($project_kind, 'theme')
      ? [$this->themeExtensionList, $this->moduleExtensionList]
      : [$this->moduleExtensionList, $this->themeExtensionList];
    foreach ($lists as $list) {
      try {
        return $this->appRoot . '/' . $list->getPath($name);
      }
      catch (UnknownExtensionException) {
        // Not in this list; try the next one.
      }
    }
    return NULL;
  }

  /**
   * The "Adjust layout and options" bar, shared by the styled pages.
   *
   * One home for the markup: the Extend page, the Available updates report
   * and the Update Status settings form all print this element.
   *
   * @return array<string, mixed>
   *   A render array, weighted to sit at the top of its page or form.
   */
  protected function buildLayoutBar(): array {
    return [
      '#type' => 'markup',
      // The icon sits outside the translatable string so translators never
      // see markup that is only decoration.
      '#markup' => '<p><span class="mm-i mm-i--tune" aria-hidden="true"></span> ' . $this->t('<a href=":layout_url" target="_blank" rel="noopener">Adjust layout and options</a>', [
        ':layout_url' => Url::fromRoute('module_matrix.settings_form')->toString(),
      ]) . '</p>',
      // Ensures it appears at the top.
      '#weight' => -100,
      '#prefix' => '<div class="intro-message-class">',
      '#suffix' => '</div>',
    ];
  }

  /**
   * Maps a project's update status to a filter bucket.
   *
   * @param mixed $status
   *   The status constant from the update module.
   *
   * @return string
   *   One of the UpdateStatus bucket names; UpdateStatus::UNKNOWN for every
   *   status the filter does not offer (not checked, not fetched, pending).
   */
  protected function updateBucket(mixed $status): string {
    return UpdateStatus::bucket($status);
  }

  /**
   * The one registry of the Extend page filter groups.
   *
   * Every group is built from this list, and the same list goes to the
   * script as drupalSettings.moduleMatrix.groups. The key is the group's
   * machine name: it names the form element, the data-mm-group attribute and
   * the mm_KEY address-bar parameter. Order is display order.
   *
   * @return array<string, array{title: \Drupal\Core\StringTranslation\TranslatableMarkup, options: array<string, \Drupal\Core\StringTranslation\TranslatableMarkup>, class: string, inMore: bool}>
   *   Groups keyed by machine name. 'class' is the group's existing filter
   *   class, kept so themes and CSS keep working; 'inMore' places the group
   *   behind the More filters disclosure.
   */
  protected function filterGroups(): array {
    return [
      'status' => [
        'title' => $this->t('Filter by status'),
        'options' => [
          '1' => $this->t('Enabled'),
          '0' => $this->t('Disabled'),
          'unavailable' => $this->t('Unavailable'),
        ],
        'class' => 'enable-filter',
        'inMore' => FALSE,
      ],
      // Core, contrib or custom.
      'source' => [
        'title' => $this->t('Filter by source'),
        'options' => [
          'core' => $this->t('Core'),
          'contrib' => $this->t('Contrib'),
          'custom' => $this->t('Custom'),
        ],
        'class' => 'source-filter',
        'inMore' => FALSE,
      ],
      'lifecycle' => [
        'title' => $this->t('Filter by lifecycle'),
        'options' => [
          'stable' => $this->t('Stable'),
          'deprecated' => $this->t('Deprecated'),
          'experimental' => $this->t('Experimental'),
          'obsolete' => $this->t('Obsolete'),
        ],
        'class' => 'lifecycle-filter',
        'inMore' => TRUE,
      ],
      'stability' => [
        'title' => $this->t('Filter by stability'),
        'options' => [
          'stable' => $this->t('Stable'),
          'rc' => $this->t('Release Candidate'),
          'beta' => $this->t('Beta'),
          'alpha' => $this->t('Alpha'),
          'dev' => $this->t('Development'),
        ],
        'class' => 'stability-filter',
        'inMore' => TRUE,
      ],
    ] + $this->updateFilterGroup();
  }

  /**
   * The Filter by updates group, or nothing when it cannot be offered.
   *
   * Offered only when the Update Manager is installed and the current user
   * may open the Available updates report. Option keys and labels come from
   * UpdateStatus, the one home of the bucket names.
   *
   * @return array<string, array{title: \Drupal\Core\StringTranslation\TranslatableMarkup, options: array<string, \Drupal\Core\StringTranslation\TranslatableMarkup>, class: string, inMore: bool}>
   *   The group keyed 'update', or an empty array.
   */
  protected function updateFilterGroup(): array {
    if (!$this->updateReportAccess()?->isAllowed()) {
      return [];
    }
    return [
      'update' => [
        'title' => $this->t('Filter by updates'),
        'options' => array_intersect_key(UpdateStatus::labels(), array_flip([
          UpdateStatus::NOT_CURRENT,
          UpdateStatus::SECURITY,
        ])),
        'class' => 'update-filter',
        'inMore' => TRUE,
      ],
    ];
  }

  /**
   * Access to the Available updates report, or NULL without Update Manager.
   *
   * @return \Drupal\Core\Access\AccessResultInterface|null
   *   The access result with its cacheability, or NULL when the update
   *   module is not installed (its route does not exist then).
   */
  protected function updateReportAccess(): ?AccessResultInterface {
    if (!$this->moduleHandler->moduleExists('update')) {
      return NULL;
    }
    // With $return_as_object TRUE the access result is always an object.
    return Url::fromRoute('update.status')->access(NULL, TRUE);
  }

  /**
   * Cacheability of anything built from update data.
   *
   * Update data lives in the update module's expirable key-value store and
   * carries no cache tags, so the parts built from it are never cached.
   *
   * @param \Drupal\Core\Access\AccessResultInterface $access
   *   The report access result, whose contexts (permissions) apply too.
   *
   * @return \Drupal\Core\Cache\CacheableMetadata
   *   The cacheability to apply.
   */
  protected function updateCacheability(AccessResultInterface $access): CacheableMetadata {
    return CacheableMetadata::createFromObject($access)->setCacheMaxAge(0);
  }

  /**
   * Update buckets for every module the update data covers.
   *
   * Reads the stored update data the same way core's status report does
   * (update_get_available(FALSE) before 11.5, the update manager service
   * from 11.5). FALSE never fetches from the update server; like the status
   * report, core may queue a fetch task for a project with no data.
   *
   * @return array<string, string>
   *   UpdateStatus bucket names keyed by module machine name. Empty without
   *   the update module or without stored data.
   */
  protected function updateBuckets(): array {
    if ($this->updateBuckets !== NULL) {
      return $this->updateBuckets;
    }
    $this->updateBuckets = [];
    if (!$this->moduleHandler->moduleExists('update')) {
      return $this->updateBuckets;
    }
    $this->moduleHandler->loadInclude('update', 'inc', 'update.compare');
    $projects = $this->loadUpdateProjects();
    foreach ($projects as $project) {
      $bucket = UpdateStatus::bucket($project['status'] ?? NULL);
      foreach (array_keys($project['includes'] ?? []) as $module_name) {
        $this->updateBuckets[(string) $module_name] = $bucket;
      }
    }
    return $this->updateBuckets;
  }

  /**
   * Reads the stored update data and calculates the project data from it.
   *
   * From Drupal 11.5 the update manager service does this
   * (UpdateManagerInterface::getAvailable() and ::calculateProjectData());
   * before that, update_get_available() and update_calculate_project_data()
   * did, and both are deprecated from 11.5. DeprecationHelper picks the path
   * for the running version. The class was added in Drupal 10.1.3 (core tag
   * 10.1.2 has no Drupal\Component\Utility\DeprecationHelper, tag 10.1.3 has
   * it), and this module claims ^10, so on core without the class the legacy
   * path runs: core that old is always below 11.5.
   *
   * @return array<string, array<string, mixed>>
   *   The project data keyed by project name, empty without stored data.
   */
  protected function loadUpdateProjects(): array {
    $legacy = static function (): array {
      $available = update_get_available(FALSE);
      return $available ? update_calculate_project_data($available) : [];
    };
    if (!class_exists(DeprecationHelper::class)) {
      return $legacy();
    }
    $update_manager = $this->updateManager;
    return DeprecationHelper::backwardsCompatibleCall(
      \Drupal::VERSION,
      '11.5.0',
      static function () use ($update_manager): array {
        $available = $update_manager?->getAvailable(FALSE);
        return $available ? $update_manager->calculateProjectData($available) : [];
      },
      $legacy,
    );
  }

  /**
   * The "N modules need updates (M security)" link, or nothing.
   *
   * Counts modules, not projects. Unsupported modules are not counted: they
   * have no update to apply, and the report has its own Unsupported filter.
   *
   * @param array<string, string> $buckets
   *   UpdateStatus bucket names keyed by module machine name.
   *
   * @return array<string, mixed>
   *   A link render array, or an empty array when no module needs an update.
   */
  protected function buildUpdateSummary(array $buckets): array {
    $counts = array_count_values($buckets);
    $security = $counts[UpdateStatus::SECURITY] ?? 0;
    $total = ($counts[UpdateStatus::NOT_CURRENT] ?? 0) + $security;
    if ($total === 0) {
      return [];
    }
    return [
      '#type' => 'link',
      // A pill that leads the status line, before "N checked · Showing X of
      // Y modules". The security count is emphasized in the text itself.
      // No "(0 security)": a count is shown only when there is one.
      '#title' => $security > 0
        ? $this->formatPlural($total, '1 needs an update (<strong class="mm-update-security">@security security</strong>)', '@count need updates (<strong class="mm-update-security">@security security</strong>)', [
          '@security' => $security,
        ])
        : $this->formatPlural($total, '1 needs an update', '@count need updates'),
      '#url' => Url::fromRoute('update.status'),
      '#attributes' => [
        'class' => ['mm-update-pill'],
      ],
      '#prefix' => '<span class="mm-update-summary">',
      '#suffix' => '</span>',
    ];
  }

  /**
   * Update buckets of the modules the Extend form renders a row for.
   *
   * Core's form leaves hidden and obsolete modules out
   * (ModulesListForm::buildForm()), while the update data lists every module
   * of a project. The count is taken over the form's rows so it matches the
   * data-update values preprocessSystemModulesDetails() writes on them.
   *
   * @param array<string, mixed> $form
   *   The Extend form, with its rows under modules[PACKAGE][MODULE].
   *
   * @return array<string, string>
   *   UpdateStatus bucket names keyed by module machine name.
   */
  protected function rowUpdateBuckets(array $form): array {
    $rows = [];
    // Element::children() takes its argument by reference, so it must be
    // given the real array element, never an expression.
    if (empty($form['modules']) || !is_array($form['modules'])) {
      return [];
    }
    foreach (Element::children($form['modules']) as $package_name) {
      foreach (Element::children($form['modules'][$package_name]) as $module_name) {
        $rows[$module_name] = TRUE;
      }
    }
    return array_intersect_key($this->updateBuckets(), $rows);
  }

  /**
   * Builds one filter group's container from its registry entry.
   *
   * @param string $key
   *   The group's machine name.
   * @param array{title: \Drupal\Core\StringTranslation\TranslatableMarkup, options: array<string, \Drupal\Core\StringTranslation\TranslatableMarkup>, class: string, inMore: bool} $group
   *   The group's entry from filterGroups().
   *
   * @return array<string, mixed>
   *   The container render array.
   */
  protected function buildFilterGroup(string $key, array $group): array {
    return [
      '#type' => 'container',
      '#attributes' => [
        'class' => [
          'module-matrix-' . $key,
          'form-item',
        ],
      ],
      'checkboxes' => [
        '#type' => 'checkboxes',
        '#title' => $group['title'],
        '#options' => $group['options'],
        '#default_value' => [],
        '#attributes' => [
          'class' => [
            'form-checkboxes',
            $group['class'],
          ],
          // Core copies these to every option (Checkboxes::processCheckboxes)
          // while the wrapper keeps them. The script finds a group's inputs
          // by input[data-mm-group=KEY]; module_matrix draws the chips.
          'data-mm-group' => $key,
          'data-selectify-skip' => 'true',
        ],
      ],
    ];
  }

  /**
   * Implements hook_form_FORM_ID_alter().
   *
   * @param array<string, mixed> $form
   *   The form render array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   * @param string $form_id
   *   The form ID.
   */
  #[Hook('form_system_modules_alter')]
  public function formSystemModulesAlter(array &$form, FormStateInterface $form_state, string $form_id): void {
    // Remove the 'container' wrapper explicitly if it's part of the render
    // array.
    // Adjust module packages and elements similar to module_filter.
    if (isset($form['modules']) && is_array($form['modules'])) {
      foreach (Element::children($form['modules']) as $package_name) {
        $package =& $form['modules'][$package_name];
        // Modify the package-level details element.
        if (isset($package['#type']) && $package['#type'] === 'details') {
          $package['#type'] = 'container';
          unset($package['#open']);
          $package['#attributes']['class'][] = 'module-package-wrapper';
        }
        // The module switch is drawn by module_matrix, not by Selectify.
        foreach (Element::children($package) as $module_name) {
          if (isset($package[$module_name]['enable']) && is_array($package[$module_name]['enable'])) {
            $package[$module_name]['enable']['#attributes']['data-selectify-skip'] = 'true';
          }
        }
      }
      unset($package);
    }
    $form['intro_message'] = $this->buildLayoutBar();
    // Update data: the count link and the Filter by updates group. Without
    // the Update Manager neither exists and nothing is read. The count covers
    // only the rows this form renders (core leaves hidden and obsolete modules
    // out), the same rows that carry data-update, so the link always equals
    // what the filter shows with both options ticked.
    $update_access = $this->updateReportAccess();
    $update_summary = NULL;
    if ($update_access !== NULL) {
      $update_cacheability = $this->updateCacheability($update_access);
      $update_summary = $update_access->isAllowed()
        ? $this->buildUpdateSummary($this->rowUpdateBuckets($form))
        : [];
      $update_cacheability->applyTo($update_summary);
    }
    $form['filters'] = [
      '#type' => 'fieldset',
      '#attributes' => [
        'class' => [
          'module-matrix-filters',
        ],
      ],
    ];
    // Add the text filter field.
    $form['filters']['text'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Search Modules'),
      '#placeholder' => $this->t('Name, machine name or description'),
      // Operator tips. FAPI links a description to the field with
      // aria-describedby, so screen readers read them with the field. The
      // operators are placeholders so translators never change the syntax.
      '#description' => $this->t('Narrow the list with @requires, @required_by or @description. Put @phrase in double quotes to match an exact phrase.', [
        '@requires' => 'requires:name',
        '@required_by' => 'requiredBy:name',
        '@description' => 'description:text',
        '@phrase' => '"module matrix"',
      ]),
      '#attributes' => [
        'class' => [
          'form-control',
        ],
        // A live filter, not a field to remember: no browser history popup.
        'autocomplete' => 'off',
      ],
    ];
    // The filter groups come from one registry (filterGroups()). Groups
    // outside More filters are added here, before the disclosure, so the
    // render order stays as it was.
    $groups = $this->filterGroups();
    foreach ($groups as $key => $group) {
      if (!$group['inMore']) {
        $form['filters'][$key] = $this->buildFilterGroup($key, $group);
      }
    }
    // Lifecycle and stability sit behind one disclosure. The summary carries
    // a hidden "On" flag that the filter script shows when a hidden filter
    // is active; the closed panel must never filter the list out of sight.
    $form['filters']['more'] = [
      '#type' => 'details',
      '#title' => [
        'label' => [
          '#type' => 'html_tag',
          '#tag' => 'span',
          '#value' => $this->t('More filters'),
        ],
        'on' => [
          '#type' => 'html_tag',
          '#tag' => 'span',
          '#value' => $this->t('On'),
          '#attributes' => [
            'class' => ['mm-more-on'],
            'hidden' => 'hidden',
          ],
        ],
      ],
      '#open' => FALSE,
      '#attributes' => [
        'class' => [
          'module-matrix-more',
        ],
      ],
    ];
    foreach ($groups as $key => $group) {
      if ($group['inMore']) {
        $form['filters']['more'][$key] = $this->buildFilterGroup($key, $group);
      }
    }
    // The same registry tells the script which groups exist and which sit
    // behind More filters. Attached with the main library on one element, so
    // a cached or rebuilt form carries both or neither.
    $form['filters']['#attached']['library'][] = 'module_matrix/main';
    $form['filters']['#attached']['drupalSettings']['moduleMatrix']['groups'] = array_map(
      static fn(string $key, array $group): array => [
        'key' => $key,
        'inMore' => $group['inMore'],
      ],
      array_keys($groups),
      $groups,
    );
    // Add the reset button.
    $form['filters']['reset'] = [
      '#type' => 'button',
      '#value' => $this->t('Reset'),
      '#attributes' => [
        'id' => 'reset-filters',
              // Adding Drupal button classes.
        'class' => [
          'button',
          'reset-button',
          'form-button',
        ],
      ],
    ];
    // The "Not required" toggle. An html_tag button never submits the form
    // (a FAPI button renders input type=submit) and can carry aria-pressed.
    // The filter script flips aria-pressed; the server always renders it off.
    $form['filters']['not_required'] = [
      '#type' => 'html_tag',
      '#tag' => 'button',
      '#value' => $this->t('Not required'),
      '#attributes' => [
        'type' => 'button',
        'id' => 'not-required-toggle',
        'class' => [
          'button',
          'reset-button',
          'form-button',
          'mm-toggle',
        ],
        'aria-pressed' => 'false',
        'title' => $this->t('Shows modules that no enabled module depends on.'),
      ],
    ];
    // The status line under the search box. Last in the DOM so a screen
    // reader reaches the controls first; CSS grid places it. The live region
    // holds only "N checked" and "Showing X of Y"; the update link sits
    // before it, outside the region, so a filter change never re-announces
    // it.
    $form['filters']['status_line'] = [
      '#type' => 'container',
      '#weight' => 100,
      '#attributes' => [
        'class' => ['mm-filter-status'],
      ],
      // Filled below when the update data allows it; kept first so the link
      // leads the line.
      'update_summary' => [],
      'count' => [
        '#type' => 'html_tag',
        '#tag' => 'output',
        '#value' => '',
        '#attributes' => [
          'class' => ['mm-filter-count'],
          'role' => 'status',
          'aria-live' => 'polite',
        ],
      ],
    ];
    if ($update_summary !== NULL) {
      $form['filters']['status_line']['update_summary'] = $update_summary;
    }
    // Marks the Option B layout so its rules outrank the style mode rules.
    $form['filters']['#attributes']['class'][] = 'mm-filter-bar';
    // The group list depends on report access and update data.
    if (isset($update_cacheability)) {
      CacheableMetadata::createFromRenderArray($form['filters'])
        ->merge($update_cacheability)
        ->applyTo($form['filters']);
    }
  }

  /**
   * Implements hook_form_FORM_ID_alter() for system_modules_uninstall.
   *
   * @param array<string, mixed> $form
   *   The form render array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   * @param string $form_id
   *   The form ID.
   */
  #[Hook('form_system_modules_uninstall_alter')]
  public function formSystemModulesUninstallAlter(array &$form, FormStateInterface $form_state, string $form_id): void {
    // The uninstall picks are drawn by module_matrix, not by Selectify.
    if (isset($form['uninstall']) && is_array($form['uninstall'])) {
      foreach (Element::children($form['uninstall']) as $module_name) {
        $form['uninstall'][$module_name]['#attributes']['data-selectify-skip'] = 'true';
      }
    }
  }

  /**
   * Implements hook_form_FORM_ID_alter() for update_settings.
   *
   * Gives the Update Status settings form the Module Matrix layout: the
   * "Adjust layout and options" bar and two panels, Checking and
   * Notifications. Each core element is moved into its panel as it is, so its
   * key, #config_target and the form's submit stay core's: the form is not
   * tree-shaped, so a nested element keeps its #parents and the form state
   * values stay flat. #group is not used because the radios element does not
   * process it. No #submit, #validate or #config_target is changed. With the
   * update_pages switch off nothing but the cache tag is added.
   *
   * @param array<mixed> $form
   *   The form render array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   * @param string $form_id
   *   The form ID.
   */
  #[Hook('form_update_settings_alter')]
  public function formUpdateSettingsAlter(array &$form, FormStateInterface $form_state, string $form_id): void {
    $config = $this->configFactory->get('module_matrix.settings');
    // The form depends on the switch, style mode and accent.
    CacheableMetadata::createFromRenderArray($form)
      ->addCacheTags($config->getCacheTags())
      ->applyTo($form);
    if (!$this->updatePagesEnabled()) {
      return;
    }
    $panels = [
      'mm_checking' => [
        'title' => $this->t('Checking'),
        'elements' => ['update_check_frequency', 'update_check_disabled'],
      ],
      'mm_notifications' => [
        'title' => $this->t('Notifications'),
        'elements' => ['update_notify_emails', 'update_notification_threshold'],
      ],
    ];
    $weight = -50;
    foreach ($panels as $key => $panel) {
      // Only the elements core built are moved: if another module removed one,
      // its panel simply holds less.
      $members = array_filter($panel['elements'], static fn(string $name): bool => isset($form[$name]));
      if ($members === []) {
        continue;
      }
      $form[$key] = [
        '#type' => 'container',
        '#attributes' => ['class' => ['mm-update-panel']],
        '#weight' => $weight++,
        'heading' => [
          '#type' => 'html_tag',
          '#tag' => 'h2',
          '#value' => $panel['title'],
          '#attributes' => ['class' => ['mm-update-panel__title']],
          '#weight' => -100,
        ],
        'body' => [
          '#type' => 'container',
          '#attributes' => ['class' => ['mm-update-panel__body']],
        ],
      ];
      foreach ($members as $name) {
        $form[$key]['body'][$name] = $form[$name];
        unset($form[$name]);
      }
    }
    $form['mm_layout_bar'] = $this->buildLayoutBar();

    $visibility = module_matrix_get_visibility_settings($config);
    $styled = $visibility['style_mode'] !== 'none' && $visibility['accent_color'] !== '';
    $form['#attributes']['class'][] = 'mm-updates';
    $form['#attributes']['class'][] = 'mm-updates--settings';
    if ($styled) {
      // The style mode draws the radios and the switch, not Selectify.
      foreach ($panels as $key => $panel) {
        foreach ($panel['elements'] as $name) {
          $type = $form[$key]['body'][$name]['#type'] ?? '';
          if ($type === 'radios' || $type === 'checkbox') {
            $form[$key]['body'][$name]['#attributes']['data-selectify-skip'] = 'true';
          }
        }
      }
      $form['#attributes']['class'][] = 'mm-updates--styled';
      $form['#attached']['library'][] = 'module_matrix/matrix-style-updates';
      $form['#attached']['library'][] = 'module_matrix/matrix-style-' . $visibility['style_mode'] . '-' . $visibility['accent_color'];
    }
    $form['#attached']['library'][] = 'module_matrix/update-settings';
  }

  /**
   * Implements hook_theme_suggestions_fieldset_alter().
   *
   * @param array<int, string> $suggestions
   *   The suggestions.
   * @param array<string, mixed> $variables
   *   The template variables.
   */
  #[Hook('theme_suggestions_fieldset_alter')]
  public function themeSuggestionsFieldsetAlter(array &$suggestions, array $variables): void {
    // Get the current route name.
    $route_name = $this->routeMatch->getRouteName();
    // Apply only on 'admin/modules' and 'module_matrix.settings_form'.
    if (in_array($route_name, [
      'system.modules_list',
      'module_matrix.settings_form',
    ])) {
      $suggestions[] = 'fieldset__module_matrix';
    }
  }

  /**
   * Implements hook_theme().
   *
   * @param array<string, mixed> $existing
   *   The theme hooks defined so far.
   * @param string $type
   *   The type of the extension (module, theme, profile, theme_engine).
   * @param string $theme
   *   The name of the extension.
   * @param string $path
   *   The path of the extension.
   *
   * @return array<string, array<string, mixed>>
   *   The theme hook definitions.
   */
  #[Hook('theme')]
  public function theme(array $existing, string $type, string $theme, string $path): array {
    return [
      'fieldset__module_matrix' => [
        'base hook' => 'fieldset',
        'template' => 'fieldset--module-matrix',
        'path' => $path . '/templates',
      ],
      // The Available updates report. 'base hook' makes core's own preprocess
      // run for each, so core computes every variable the templates print.
      'update_report__module_matrix' => [
        'base hook' => 'update_report',
        'template' => 'update-report--module-matrix',
        'path' => $path . '/templates',
      ],
      'update_project_status__module_matrix' => [
        'base hook' => 'update_project_status',
        'template' => 'update-project-status--module-matrix',
        'path' => $path . '/templates',
      ],
      'update_version__module_matrix' => [
        'base hook' => 'update_version',
        'template' => 'update-version--module-matrix',
        'path' => $path . '/templates',
      ],
      'update_last_check__module_matrix' => [
        'base hook' => 'update_last_check',
        'template' => 'update-last-check--module-matrix',
        'path' => $path . '/templates',
      ],
    ];
  }

}
