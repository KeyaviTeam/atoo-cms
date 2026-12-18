<?php

declare(strict_types=1);

namespace Drupal\atoo_contenu\Form;

use Drupal\atoo_contenu\AtooCartes;
use Drupal\atoo_contenu\AtooLieuALaUne;
use Drupal\atoo_contenu\AtooReglages;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\media\Entity\Media;
use Drupal\media\MediaInterface;
use Drupal\node\Entity\Node;

/**
 * Réglages de l'appli modifiables sans nouvelle version de l'appli.
 *
 * - le lieu « À la une » de Découvrir ;
 * - le nombre de places du carrousel « À l'affiche » des Événements ;
 * - la photo des cartes « Itinéraires » et « Événements » de Découvrir ;
 * Les campagnes de l'accueil ont leur page (AtooCampagneForm).
 * L'appli les lit sur /api/atoo/reglages.
 *
 * Enregistrés dans le State (AtooReglages), pas dans la config : un
 * déploiement réimporte la config du dépôt et effacerait ces choix.
 */
final class AtooReglagesForm extends FormBase {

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

  public function buildForm(array $form, FormStateInterface $form_state): array {
    $reglages = AtooReglages::all();

    // Lieu à la une : une liste des lieux publiés avec photo, rien à taper.
    $lieux = AtooLieuALaUne::options();
    $lieu = $reglages['lieu_a_la_une'];
    $form['lieu_a_la_une'] = [
      '#type' => 'select',
      '#title' => $this->t('Lieu à la une de Découvrir'),
      '#description' => $this->t("La grande affiche en haut de Découvrir. Seuls les lieux publiés avec une photo sont proposés. Aucun choix : l'appli change de lieu chaque lundi, parmi ceux qui ont une photo."),
      '#options' => $lieux,
      '#empty_option' => $this->t('Aucun (un lieu différent chaque semaine)'),
      '#default_value' => $lieu && isset($lieux[$lieu]) ? $lieu : '',
    ];

    $form['places_affiche'] = [
      '#type' => 'number',
      '#title' => $this->t("Places du carrousel « À l'affiche »"),
      '#description' => $this->t("Les partenaires en cours passent d'abord, puis les prochains événements complètent. Plus de partenaires que de places : ils tournent à chaque ouverture de l'appli. Conseillé : 4."),
      '#min' => self::PLACES_MIN,
      '#max' => self::PLACES_MAX,
      '#step' => 1,
      '#required' => TRUE,
      '#default_value' => $reglages['places_affiche'] ?? 4,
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
      $id = $reglages[$key];
      $form['cartes'][$key] = [
        '#type' => 'select',
        '#title' => $this->t('Photo de la carte @carte', ['@carte' => $label]),
        '#options' => $options,
        '#empty_option' => $this->t('Aucune photo (le A d’Atoo)'),
        '#default_value' => $id && isset($options[$id]) ? $id : '',
      ];
    }

    // Les campagnes de l'accueil ont leur propre page (plusieurs, programmées).
    $form['campagnes'] = [
      '#type' => 'item',
      '#title' => $this->t("Campagnes de l'accueil"),
      '#markup' => $this->t('<a href=":url">Programmer les campagnes</a> : Noël, Bonne année, Saint-Valentin…', [':url' => Url::fromRoute('atoo_contenu.campagnes')->toString()]),
    ];

    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Enregistrer'),
      '#button_type' => 'primary',
    ];
    return $form;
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
    // Même chose pour le lieu : la liste ne propose que des lieux valables, mais
    // une requête peut être forgée, et le lieu a pu changer entre-temps.
    $lieu = $form_state->getValue('lieu_a_la_une');
    if ($lieu && !AtooLieuALaUne::ok(Node::load($lieu))) {
      $form_state->setErrorByName('lieu_a_la_une', $this->t('Ce lieu ne peut pas être à la une : il doit être publié et avoir une photo.'));
    }
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $values = ['places_affiche' => (int) $form_state->getValue('places_affiche')];
    foreach ([...array_keys(AtooCartes::CARTES), 'lieu_a_la_une'] as $key) {
      $id = $form_state->getValue($key);
      $values[$key] = $id ? (int) $id : NULL;
    }
    AtooReglages::save($values);
    $this->messenger()->addStatus($this->t('Réglages enregistrés. L’appli les prend à sa prochaine ouverture.'));
  }

}
