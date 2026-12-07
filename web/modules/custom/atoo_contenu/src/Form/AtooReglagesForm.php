<?php

declare(strict_types=1);

namespace Drupal\atoo_contenu\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * Réglages de l'appli modifiables sans nouvelle version de l'appli.
 *
 * Pour l'instant, un seul : le nombre de places du carrousel « À l'affiche »
 * des Événements. L'appli le lit sur /api/atoo/reglages.
 */
final class AtooReglagesForm extends ConfigFormBase {

  /** Bornes du carrousel : au moins une affiche, et pas une deuxième liste. */
  public const PLACES_MIN = 1;
  public const PLACES_MAX = 8;

  public function getFormId(): string {
    return 'atoo_contenu_reglages';
  }

  protected function getEditableConfigNames(): array {
    return ['atoo_contenu.settings'];
  }

  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['places_affiche'] = [
      '#type' => 'number',
      '#title' => $this->t("Places du carrousel « À l'affiche »"),
      '#description' => $this->t("Les partenaires en cours passent d'abord, puis les prochains événements complètent. Plus de partenaires que de places : ils tournent à chaque ouverture de l'appli. Conseillé : 4."),
      '#min' => self::PLACES_MIN,
      '#max' => self::PLACES_MAX,
      '#step' => 1,
      '#required' => TRUE,
      '#default_value' => $this->config('atoo_contenu.settings')->get('places_affiche') ?? 4,
    ];
    return parent::buildForm($form, $form_state);
  }

  public function validateForm(array &$form, FormStateInterface $form_state): void {
    // Le champ « number » borne déjà la saisie dans le navigateur ; on revérifie
    // côté serveur, une requête pouvant être forgée.
    $places = $form_state->getValue('places_affiche');
    if (filter_var($places, FILTER_VALIDATE_INT, ['options' => ['min_range' => self::PLACES_MIN, 'max_range' => self::PLACES_MAX]]) === FALSE) {
      $form_state->setErrorByName('places_affiche', $this->t('Entre @min et @max places.', ['@min' => self::PLACES_MIN, '@max' => self::PLACES_MAX]));
    }
    parent::validateForm($form, $form_state);
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $this->config('atoo_contenu.settings')
      ->set('places_affiche', (int) $form_state->getValue('places_affiche'))
      ->save();
    parent::submitForm($form, $form_state);
  }

}
