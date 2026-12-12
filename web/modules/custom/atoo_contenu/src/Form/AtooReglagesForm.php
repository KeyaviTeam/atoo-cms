<?php

declare(strict_types=1);

namespace Drupal\atoo_contenu\Form;

use Drupal\atoo_contenu\AtooCampagne;
use Drupal\atoo_contenu\AtooCartes;
use Drupal\atoo_contenu\AtooLieuALaUne;
use Drupal\atoo_contenu\AtooReglages;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\media\Entity\Media;
use Drupal\media\MediaInterface;
use Drupal\node\Entity\Node;

/**
 * Réglages de l'appli modifiables sans nouvelle version de l'appli.
 *
 * - le lieu « À la une » de Découvrir ;
 * - le nombre de places du carrousel « À l'affiche » des Événements ;
 * - la photo des cartes « Itinéraires » et « Événements » de Découvrir ;
 * - la campagne de l'accueil (ex. les fêtes), qui ne dépend d'aucun hôtel.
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

    // Campagne de l'accueil : une carte sous la recherche.
    $campagne = AtooCampagne::all();
    $form['campagne'] = [
      '#type' => 'details',
      '#title' => $this->t("Campagne de l'accueil"),
      '#open' => TRUE,
      '#tree' => TRUE,
      '#description' => $this->t("Une carte sous la recherche de l'accueil, pour un moment de l'année (ex. les fêtes). Textes affichés tels quels, sans mise en forme."),
    ];
    $form['campagne']['active'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Afficher la campagne'),
      '#default_value' => !empty($campagne['active']),
    ];
    $form['campagne']['du'] = [
      '#type' => 'date',
      '#title' => $this->t('À partir du'),
      '#description' => $this->t('Facultatif. Vide : dès maintenant.'),
      '#default_value' => $campagne['du'] ?? '',
    ];
    $form['campagne']['au'] = [
      '#type' => 'date',
      '#title' => $this->t("Jusqu'au"),
      '#description' => $this->t('Facultatif, jour compris. Vide : sans fin.'),
      '#default_value' => $campagne['au'] ?? '',
    ];
    $form['campagne']['ambiance'] = [
      '#type' => 'select',
      '#title' => $this->t('Ambiance'),
      '#options' => AtooCampagne::AMBIANCES,
      '#default_value' => $campagne['ambiance'],
    ];
    $form['campagne']['marque'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Grand chiffre ou mot'),
      '#description' => $this->t("Facultatif, @max caractères au plus. Vide : celui de l'ambiance.", ['@max' => AtooCampagne::MAX['marque']]),
      '#maxlength' => AtooCampagne::MAX['marque'],
      '#size' => 10,
      '#default_value' => $campagne['marque'],
    ];
    $form['campagne']['etiquette'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Pastille'),
      '#description' => $this->t('Facultatif, ex. « Les fêtes ».'),
      '#maxlength' => AtooCampagne::MAX['etiquette'],
      '#default_value' => $campagne['etiquette'],
    ];
    $form['campagne']['titre'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Titre'),
      '#description' => $this->t('Obligatoire pour afficher la campagne, ex. « Noël en famille ».'),
      '#maxlength' => AtooCampagne::MAX['titre'],
      '#default_value' => $campagne['titre'],
    ];
    $form['campagne']['texte'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Texte'),
      '#description' => $this->t('Facultatif, une ligne.'),
      '#maxlength' => AtooCampagne::MAX['texte'],
      '#default_value' => $campagne['texte'],
    ];
    $form['campagne']['destination'] = [
      '#type' => 'select',
      '#title' => $this->t("Écran ouvert d'un toucher"),
      '#options' => AtooCampagne::DESTINATIONS,
      '#default_value' => $campagne['destination'],
    ];
    // Listes plutôt que saisie : rien à taper, et seules des cibles valables.
    $villes = AtooCampagne::villes();
    $form['campagne']['ville'] = [
      '#type' => 'select',
      '#title' => $this->t('Ville'),
      '#description' => $this->t('Pour « Une ville » : la recherche de l’appli s’ouvre sur ses hôtels et résidences.'),
      '#options' => $villes,
      '#empty_option' => $this->t('Choisir une ville'),
      '#default_value' => $campagne['ville'] && isset($villes[$campagne['ville']]) ? $campagne['ville'] : '',
      '#states' => ['visible' => [':input[name="campagne[destination]"]' => ['value' => 'ville']]],
    ];
    $evenements = AtooCampagne::evenements();
    $form['campagne']['evenement'] = [
      '#type' => 'select',
      '#title' => $this->t('Événement'),
      '#description' => $this->t('Pour « Un événement » : sa fiche s’ouvre. Seuls les événements publiés et pas encore terminés sont proposés ; une fois passé, la carte ouvre la liste des événements.'),
      '#options' => $evenements,
      '#empty_option' => $this->t('Choisir un événement'),
      '#default_value' => $campagne['evenement'] && isset($evenements[$campagne['evenement']]) ? $campagne['evenement'] : '',
      '#states' => ['visible' => [':input[name="campagne[destination]"]' => ['value' => 'evenement']]],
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
    // Campagne : mêmes bornes que les champs, revérifiées côté serveur.
    $c = $form_state->getValue('campagne') ?? [];
    foreach (AtooCampagne::MAX as $key => $max) {
      if (mb_strlen(trim((string) ($c[$key] ?? ''))) > $max) {
        $form_state->setErrorByName("campagne][$key", $this->t('@max caractères au plus.', ['@max' => $max]));
      }
    }
    if (!isset(AtooCampagne::AMBIANCES[$c['ambiance'] ?? ''])) {
      $form_state->setErrorByName('campagne][ambiance', $this->t('Ambiance inconnue.'));
    }
    if (!isset(AtooCampagne::DESTINATIONS[$c['destination'] ?? ''])) {
      $form_state->setErrorByName('campagne][destination', $this->t('Écran inconnu.'));
    }
    foreach (['du', 'au'] as $key) {
      if (!empty($c[$key]) && !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $c[$key])) {
        $form_state->setErrorByName("campagne][$key", $this->t('Date invalide.'));
      }
    }
    if (!empty($c['du']) && !empty($c['au']) && $c['du'] > $c['au']) {
      $form_state->setErrorByName('campagne][au', $this->t('La fin ne peut pas précéder le début.'));
    }
    if (($c['destination'] ?? '') === 'ville' && !isset(AtooCampagne::villes()[$c['ville'] ?? ''])) {
      $form_state->setErrorByName('campagne][ville', $this->t('Choisissez la ville à ouvrir.'));
    }
    if (($c['destination'] ?? '') === 'evenement' && !AtooCampagne::evenementOk(!empty($c['evenement']) ? Node::load($c['evenement']) : NULL)) {
      $form_state->setErrorByName('campagne][evenement', $this->t('Choisissez un événement publié et pas encore terminé.'));
    }
    if (!empty($c['active']) && trim((string) ($c['titre'] ?? '')) === '') {
      $form_state->setErrorByName('campagne][titre', $this->t('Un titre est nécessaire pour afficher la campagne.'));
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
    $c = $form_state->getValue('campagne') ?? [];
    AtooCampagne::save([
      'active' => !empty($c['active']),
      'du' => ($c['du'] ?? '') ?: NULL,
      'au' => ($c['au'] ?? '') ?: NULL,
      'ambiance' => (string) $c['ambiance'],
      'marque' => trim((string) ($c['marque'] ?? '')),
      'etiquette' => trim((string) ($c['etiquette'] ?? '')),
      'titre' => trim((string) ($c['titre'] ?? '')),
      'texte' => trim((string) ($c['texte'] ?? '')),
      'destination' => (string) $c['destination'],
      'ville' => ($c['destination'] === 'ville' && !empty($c['ville'])) ? (int) $c['ville'] : NULL,
      'evenement' => ($c['destination'] === 'evenement' && !empty($c['evenement'])) ? (int) $c['evenement'] : NULL,
    ]);
    $this->messenger()->addStatus($this->t('Réglages enregistrés. L’appli les prend à sa prochaine ouverture.'));
  }

}
