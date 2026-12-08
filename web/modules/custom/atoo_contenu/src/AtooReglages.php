<?php

declare(strict_types=1);

namespace Drupal\atoo_contenu;

use Drupal\Core\Cache\Cache;

/**
 * Réglages éditoriaux de l'appli : places « À l'affiche », photos des cartes,
 * lieu à la une de Découvrir.
 *
 * Rangés dans le State de Drupal et non dans la config : à chaque déploiement,
 * Jenkins réimporte la config du dépôt (drush config:import), ce qui remettait
 * à zéro tout choix fait en ligne. Le State n'est jamais exporté ni réimporté :
 * un choix de l'équipe survit aux mises à jour du CMS.
 *
 * La config atoo_contenu.settings ne sert plus que de valeurs de départ, lues
 * tant que rien n'a été enregistré ici.
 */
final class AtooReglages {

  /** Clé du State. */
  private const STATE = 'atoo_contenu.reglages';

  /** Étiquette de cache de la route /api/atoo/reglages, vidée à chaque enregistrement. */
  public const CACHE_TAG = 'atoo_reglages';

  /** Réglages connus et leur valeur par défaut. */
  private const DEFAUTS = [
    'places_affiche' => 4,
    'carte_itineraires' => NULL,
    'carte_evenements' => NULL,
    'lieu_a_la_une' => NULL,
  ];

  /**
   * Tous les réglages : ceux enregistrés, sinon la config de départ, sinon le défaut.
   *
   * @return array<string, int|null>
   */
  public static function all(): array {
    $saved = \Drupal::state()->get(self::STATE);
    $config = \Drupal::config('atoo_contenu.settings');
    $values = [];
    foreach (self::DEFAUTS as $key => $default) {
      $value = is_array($saved) && array_key_exists($key, $saved) ? $saved[$key] : ($config->get($key) ?? $default);
      // Seuls des entiers (ou NULL) sont rangés : identifiants et nombre de places.
      $values[$key] = $value === NULL ? NULL : (int) $value;
    }
    return $values;
  }

  public static function get(string $key): ?int {
    return self::all()[$key] ?? NULL;
  }

  /**
   * Enregistre des réglages (les clés inconnues sont ignorées) et vide le cache de l'API.
   *
   * @param array<string, int|null> $values
   */
  public static function save(array $values): void {
    $next = self::all();
    foreach (array_intersect_key($values, self::DEFAUTS) as $key => $value) {
      $next[$key] = $value === NULL ? NULL : (int) $value;
    }
    \Drupal::state()->set(self::STATE, $next);
    Cache::invalidateTags([self::CACHE_TAG]);
  }

}
