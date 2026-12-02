<?php

declare(strict_types=1);

namespace Drupal\module_matrix\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\module_matrix\UpdateStatus;

/**
 * Filter controls for the Available updates report.
 *
 * Only the controls are rendered here; the filtering happens in the browser
 * (js/module-matrix.update-report.js) on the rows core already printed. The
 * form never submits, so it has no submit handler and no CSRF token.
 */
final class UpdateReportFilterForm extends FormBase {

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'module_matrix_update_report_filter';
  }

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $form
   *   The form render array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return array<string, mixed>
   *   The form render array.
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['#token'] = FALSE;
    $form['#attributes']['role'] = 'search';
    $form['#attributes']['class'][] = 'mm-update-filters';
    $form['#attached']['library'][] = 'module_matrix/update-report';

    $form['text'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Search projects'),
      '#placeholder' => $this->t('Project name or machine name'),
      '#attributes' => [
        'class' => ['mm-update-search'],
        // A live filter, not a field to remember: no browser history popup.
        'autocomplete' => 'off',
      ],
    ];
    // One checkboxes group (owner rule). The keys are the bucket names that
    // ModuleMatrixHooks::updateBucket() writes to each row; both read them
    // from UpdateStatus.
    $form['update_status'] = [
      '#type' => 'checkboxes',
      '#title' => $this->t('Filter by status'),
      '#options' => UpdateStatus::labels(),
      '#default_value' => [],
      '#attributes' => [
        'class' => ['mm-update-status'],
        // Core copies this to every option; module_matrix draws the chips.
        'data-selectify-skip' => 'true',
      ],
    ];
    // An html_tag button never submits the form (a FAPI button renders
    // input type=submit).
    $form['reset'] = [
      '#type' => 'html_tag',
      '#tag' => 'button',
      '#value' => $this->t('Reset'),
      '#attributes' => [
        'type' => 'button',
        'class' => ['button', 'reset-button', 'mm-update-reset'],
      ],
    ];
    // Live region for "Showing X of Y projects"; filled by the script.
    $form['count'] = [
      '#type' => 'html_tag',
      '#tag' => 'output',
      '#value' => '',
      '#attributes' => [
        'class' => ['mm-update-count'],
        'role' => 'status',
        'aria-live' => 'polite',
      ],
    ];
    // Open all / Collapse all, placed by the CSS grid at the bottom right of
    // the bar, on the Filter by status row under Reset (like More filters on
    // the Extend page). Last in the DOM, so it is also last in the keyboard
    // order. Hidden until the script finds accordion items; the script owns
    // the label, aria-controls and data-mm-all. No #value: the spans below
    // render inside the tag.
    $form['openall'] = [
      '#type' => 'html_tag',
      '#tag' => 'button',
      '#attributes' => [
        'type' => 'button',
        'class' => ['mm-update-openall'],
        'data-mm-all' => 'closed',
        'hidden' => 'hidden',
      ],
      'icon' => [
        '#type' => 'html_tag',
        '#tag' => 'span',
        '#attributes' => [
          'class' => ['mm-i', 'mm-i--expand_more', 'mm-update-openall__icon'],
          'aria-hidden' => 'true',
        ],
      ],
      'label' => [
        '#type' => 'html_tag',
        '#tag' => 'span',
        '#value' => $this->t('Open all'),
        '#attributes' => [
          'class' => ['mm-update-openall__label'],
        ],
      ],
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $form
   *   The form render array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    // Nothing to submit: the script stops the submit event, and a submit
    // without JavaScript only reloads the report unfiltered.
  }

}
