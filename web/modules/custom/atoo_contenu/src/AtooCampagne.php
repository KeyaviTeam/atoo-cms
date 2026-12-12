<?php

declare(strict_types=1);

namespace Drupal\atoo_contenu;

use Drupal\Core\Cache\Cache;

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
 * dans une liste fermée d'écrans de l'appli.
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
    return [
      'ambiance' => isset(self::AMBIANCES[$c['ambiance']]) ? $c['ambiance'] : 'noel',
      'marque' => trim((string) $c['marque']) ?: NULL,
      'etiquette' => trim((string) $c['etiquette']) ?: NULL,
      'titre' => trim((string) $c['titre']),
      'texte' => trim((string) $c['texte']) ?: NULL,
      'destination' => isset(self::DESTINATIONS[$c['destination']]) ? $c['destination'] : 'decouvrir',
      'du' => $c['du'] ?: NULL,
      'au' => $c['au'] ?: NULL,
    ];
  }

}
