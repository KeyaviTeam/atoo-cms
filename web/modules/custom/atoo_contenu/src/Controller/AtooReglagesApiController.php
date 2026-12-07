<?php

declare(strict_types=1);

namespace Drupal\atoo_contenu\Controller;

use Drupal\Core\Cache\CacheableJsonResponse;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Controller\ControllerBase;

/**
 * GET /api/atoo/reglages : les réglages publics de l'appli, en JSON.
 *
 * Lecture seule et anonyme, comme le reste de l'API (JSON:API) : on n'expose
 * que des valeurs choisies une à une, jamais toute la config. Réponse mise en
 * cache par Drupal et vidée dès qu'un réglage change (tag de la config).
 */
final class AtooReglagesApiController extends ControllerBase {

  public function get(): CacheableJsonResponse {
    $config = $this->config('atoo_contenu.settings');
    $response = new CacheableJsonResponse([
      'placesAffiche' => (int) ($config->get('places_affiche') ?? 4),
    ]);
    $response->addCacheableDependency(CacheableMetadata::createFromObject($config));
    return $response;
  }

}
