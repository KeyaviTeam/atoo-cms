<?php

declare(strict_types=1);

namespace Drupal\atoo_contenu;

use Drupal\Core\Cache\Cache;
use Drupal\node\Entity\Node;
use Drupal\node\NodeInterface;
use Drupal\taxonomy\Entity\Term;
use Drupal\taxonomy\TermInterface;

/**
 * Campagne de l'accueil de l'appli (ex. les fêtes de fin d'année).
 *
 * Une carte sous la recherche : une ambiance (couleur et grand chiffre ou mot),
 * une pastille, un titre, une ligne de texte et une destination dans l'appli.
 * Elle ne dépend d'aucun hôtel : l'équipe la change ici, sans nouvelle version
 * de l'appli.
 *
 * Comme les autres réglages (AtooReglages), elle est rangée dans le State :
 * un déploiement réimporte la config du dépôt et l'effacerait sinon.
 *
 * Sécurité : l'appli affiche ces textes tels quels (texte brut, jamais du
 * HTML) et ne suit aucune adresse saisie ici : la destination est choisie
 * dans une liste fermée d'écrans de l'appli, ou parmi les villes et les
 * événements du CMS (listes, rien à taper).
 */
final class AtooCampagne {

  /** Clé du State. */
  private const STATE = 'atoo_contenu.campagne';

  /**
   * Ambiances du système « Campagne des fêtes » (v2) : valeur => libellé.
   * L'appli associe à chacune sa couleur et son grand chiffre par défaut.
   */
  public const AMBIANCES = [
    'noel' => 'Noël en famille (vert, « 25 »)',
    'reveillon' => 'Réveillon (marine nuit, « 31 »)',
    'akwaba' => 'Vacances et visiteurs (orange, « akwaba »)',
    'sorties' => 'Sorties en famille (sable)',
  ];

  /** Écrans de l'appli où mène la carte : valeur => libellé. */
  public const DESTINATIONS = [
    'decouvrir' => 'Découvrir',
    'evenements' => 'Événements',
    'hotels' => 'Hôtels',
    'residences' => 'Résidences',
    'ville' => 'Une ville : ses hôtels et résidences',
    'evenement' => 'Un événement : sa fiche',
  ];

  /** Longueurs maximales : la carte a une place fixe sur le téléphone. */
  public const MAX = [
    'marque' => 8,
    'etiquette' => 20,
    'titre' => 32,
    'texte' => 60,
  ];

  private const DEFAUTS = [
    'active' => FALSE,
    'du' => NULL,
    'au' => NULL,
    'ambiance' => 'noel',
    'marque' => '',
    'etiquette' => '',
    'titre' => '',
    'texte' => '',
    'destination' => 'decouvrir',
    // Identifiant du terme « Ville » (destination « ville »).
    'ville' => NULL,
    // Identifiant du contenu « Événement » (destination « evenement »).
    'evenement' => NULL,
  ];

  /**
   * La campagne enregistrée, complétée par les valeurs par défaut.
   *
   * @return array<string, mixed>
   */
  public static function all(): array {
    $saved = \Drupal::state()->get(self::STATE);
    return is_array($saved) ? array_intersect_key($saved, self::DEFAUTS) + self::DEFAUTS : self::DEFAUTS;
  }

  /**
   * Enregistre la campagne (clés inconnues ignorées) et vide le cache de /api/atoo/reglages.
   *
   * @param array<string, mixed> $values
   */
  public static function save(array $values): void {
    \Drupal::state()->set(self::STATE, array_intersect_key($values, self::DEFAUTS) + self::all());
    Cache::invalidateTags([AtooReglages::CACHE_TAG]);
  }

  /**
   * Villes proposées : [identifiant du terme => nom], par ordre alphabétique.
   *
   * @return array<int, string>
   */
  public static function villes(): array {
    $ids = \Drupal::entityQuery('taxonomy_term')
      ->accessCheck(TRUE)
      ->condition('vid', 'ville')
      ->condition('status', 1)
      ->sort('name')
      ->execute();
    $options = [];
    foreach (Term::loadMultiple($ids) as $id => $term) {
      $options[(int) $id] = $term->label();
    }
    return $options;
  }

  /**
   * Événements proposés : publiés, avec un code, pas encore terminés, du plus proche au plus lointain.
   *
   * @return array<int, string>
   */
  public static function evenements(): array {
    $ids = \Drupal::entityQuery('node')
      ->accessCheck(TRUE)
      ->condition('type', 'evenement')
      ->condition('status', 1)
      ->exists('field_code')
      ->sort('field_dates.value')
      ->execute();
    $options = [];
    foreach (Node::loadMultiple($ids) as $id => $node) {
      if (self::evenementOk($node)) {
        $debut = substr((string) $node->get('field_dates')->value, 0, 10);
        $options[(int) $id] = $node->label() . ($debut ? " ($debut)" : '');
      }
    }
    return $options;
  }

  /** Vrai si l'appli peut ouvrir cet événement : publié, avec un code, pas terminé. */
  public static function evenementOk(?NodeInterface $node): bool {
    if ($node === NULL || $node->bundle() !== 'evenement' || !$node->isPublished()) {
      return FALSE;
    }
    if (trim((string) $node->get('field_code')->value) === '') {
      return FALSE;
    }
    $dates = $node->get('field_dates');
    $fin = (string) ($dates->end_value ?: $dates->value);
    // Dates rangées en UTC (« AAAA-MM-JJTHH:MM:SS ») : comparables comme du texte.
    return $fin === '' || $fin >= gmdate('Y-m-d\TH:i:s');
  }

  /**
   * Ce que l'appli reçoit : null si la campagne est coupée ou sans titre.
   *
   * Les dates (AAAA-MM-JJ, bornes comprises) sont transmises et vérifiées par
   * l'appli : la réponse est mise en cache, elle ne change pas à minuit.
   *
   * @return array<string, string|null>|null
   */
  public static function forApp(): ?array {
    $c = self::all();
    if (empty($c['active']) || trim((string) $c['titre']) === '') {
      return NULL;
    }
    // Destination précise : la ville ou l'événement choisi, sinon l'écran général
    // correspondant (le terme ou l'événement a pu être supprimé, dépublié ou passé).
    $destination = isset(self::DESTINATIONS[$c['destination']]) ? $c['destination'] : 'decouvrir';
    $ville = NULL;
    $evenement = NULL;
    if ($destination === 'ville') {
      $term = $c['ville'] ? Term::load($c['ville']) : NULL;
      $ville = $term instanceof TermInterface && $term->bundle() === 'ville' ? $term->label() : NULL;
      $destination = $ville ? 'ville' : 'hotels';
    }
    elseif ($destination === 'evenement') {
      $node = $c['evenement'] ? Node::load($c['evenement']) : NULL;
      $evenement = $node instanceof NodeInterface && self::evenementOk($node) ? trim((string) $node->get('field_code')->value) : NULL;
      $destination = $evenement ? 'evenement' : 'evenements';
    }
    return [
      'ambiance' => isset(self::AMBIANCES[$c['ambiance']]) ? $c['ambiance'] : 'noel',
      'marque' => trim((string) $c['marque']) ?: NULL,
      'etiquette' => trim((string) $c['etiquette']) ?: NULL,
      'titre' => trim((string) $c['titre']),
      'texte' => trim((string) $c['texte']) ?: NULL,
      'destination' => $destination,
      'ville' => $ville,
      'evenement' => $evenement,
      'du' => $c['du'] ?: NULL,
      'au' => $c['au'] ?: NULL,
    ];
  }

}
