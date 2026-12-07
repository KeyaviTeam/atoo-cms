<?php

declare(strict_types=1);

namespace Drupal\atoo_contenu\Form;

use Drupal\atoo_contenu\AtooCartes;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\media\Entity\Media;
use Drupal\media\MediaInterface;

/**
 * Réglages de l'appli modifiables sans nouvelle version de l'appli.
 *
 * - le nombre de places du carrousel « À l'affiche » des Événements ;
 * - la photo des cartes « Itinéraires » et « Événements » de Découvrir.
 * L'appli les lit sur /api/atoo/reglages.
 */
final class AtooReglagesForm extends ConfigFormBase {

  /** Libellés des licences acceptées sur les cartes, pour la liste. */
  private const LICENCES = [
    'atoo' => 'Photo Atoo',
    'autorisation_ecrite' => 'Autorisation écrite',
    'cc0' => 'CC0',
    'domaine_public' => 'Domaine public',
  ];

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
    $config = $this->config('atoo_contenu.settings');
    $form['places_affiche'] = [
      '#type' => 'number',
      '#title' => $this->t("Places du carrousel « À l'affiche »"),
      '#description' => $this->t("Les partenaires en cours passent d'abord, puis les prochains événements complètent. Plus de partenaires que de places : ils tournent à chaque ouverture de l'appli. Conseillé : 4."),
      '#min' => self::PLACES_MIN,
      '#max' => self::PLACES_MAX,
      '#step' => 1,
      '#required' => TRUE,
      '#default_value' => $config->get('places_affiche') ?? 4,
    ];

    $form['cartes'] = [
      '#type' => 'details',
      '#title' => $this->t('Cartes de Découvrir'),
      '#open' => TRUE,
      '#description' => $this->t("Photo des cartes « Pour aller plus loin », parmi « Photos et crédits ». Les cartes n'affichent pas de crédit : la liste ne montre que les photos « Photo Atoo », « Autorisation écrite », « CC0 » ou « Domaine public ». Aucune photo : la carte montre le A d'Atoo."),
    ];
    // Une liste plutôt qu'une recherche : rien à taper, et seules les photos
    // autorisées sont proposées.
    $options = AtooCartes::options(self::LICENCES);
    foreach (AtooCartes::CARTES as $key => $label) {
      $id = $config->get($key);
      $form['cartes'][$key] = [
        '#type' => 'select',
        '#title' => $this->t('Photo de la carte @carte', ['@carte' => $label]),
        '#options' => $options,
        '#empty_option' => $this->t('Aucune photo (le A d’Atoo)'),
        '#default_value' => $id && isset($options[$id]) ? $id : '',
      ];
    }
    return parent::buildForm($form, $form_state);
  }

  public function validateForm(array &$form, FormStateInterface $form_state): void {
    // Le champ « number » borne déjà la saisie dans le navigateur ; on revérifie
    // côté serveur, une requête pouvant être forgée.
    $places = $form_state->getValue('places_affiche');
    if (filter_var($places, FILTER_VALIDATE_INT, ['options' => ['min_range' => self::PLACES_MIN, 'max_range' => self::PLACES_MAX]]) === FALSE) {
      $form_state->setErrorByName('places_affiche', $this->t('Entre @min et @max places.', ['@min' => self::PLACES_MIN, '@max' => self::PLACES_MAX]));
    }
    foreach (AtooCartes::CARTES as $key => $label) {
      $id = $form_state->getValue($key);
      if (!$id) {
        continue;
      }
      $media = Media::load($id);
      if (!$media instanceof MediaInterface || !AtooCartes::licenceOk($media)) {
        $form_state->setErrorByName($key, $this->t("Carte @carte : cette photo demande de citer son auteur (licence CC BY ou CC BY-SA), ce que la carte ne fait pas. Choisissez une photo Atoo, avec autorisation écrite, CC0 ou du domaine public.", ['@carte' => $label]));
      }
    }
    parent::validateForm($form, $form_state);
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $config = $this->config('atoo_contenu.settings')
      ->set('places_affiche', (int) $form_state->getValue('places_affiche'));
    foreach (array_keys(AtooCartes::CARTES) as $key) {
      $id = $form_state->getValue($key);
      $config->set($key, $id ? (int) $id : NULL);
    }
    $config->save();
    parent::submitForm($form, $form_state);
  }

}
