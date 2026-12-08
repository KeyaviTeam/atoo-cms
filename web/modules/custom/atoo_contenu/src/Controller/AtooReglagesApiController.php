<?php

declare(strict_types=1);

namespace Drupal\atoo_contenu\Controller;

use Drupal\atoo_contenu\AtooCartes;
use Drupal\Core\Cache\CacheableJsonResponse;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Controller\ControllerBase;
use Drupal\media\Entity\Media;

/**
 * GET /api/atoo/reglages : les réglages publics de l'appli, en JSON.
 *
 * Lecture seule et anonyme, comme le reste de l'API (JSON:API) : on n'expose
 * que des valeurs choisies une à une, jamais toute la config. Réponse mise en
 * cache par Drupal et vidée dès qu'un réglage ou une photo choisie change.
 */
final class AtooReglagesApiController extends ControllerBase {

  public function get(): CacheableJsonResponse {
    $config = $this->config('atoo_contenu.settings');
    $cache = CacheableMetadata::createFromObject($config);

    // Photo de chaque carte de Découvrir : adresse relative, ou null.
    $cartes = [];
    foreach (AtooCartes::CARTES as $key => $label) {
      $id = $config->get($key);
      $media = $id ? Media::load($id) : NULL;
      if ($media) {
        $cache->addCacheableDependency($media);
      }
      // « carte_itineraires » => « itineraires » dans la réponse.
      $cartes[substr($key, strlen('carte_'))] = AtooCartes::photoUrl($media);
    }

    $response = new CacheableJsonResponse([
      'placesAffiche' => (int) ($config->get('places_affiche') ?? 4),
      'cartes' => $cartes,
    ]);
    $response->addCacheableDependency($cache);
    return $response;
  }

}
