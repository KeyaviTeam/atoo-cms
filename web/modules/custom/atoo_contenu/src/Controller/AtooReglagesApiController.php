<?php

declare(strict_types=1);

namespace Drupal\atoo_contenu\Controller;

use Drupal\atoo_contenu\AtooCampagne;
use Drupal\atoo_contenu\AtooCartes;
use Drupal\atoo_contenu\AtooLieuALaUne;
use Drupal\atoo_contenu\AtooReglages;
use Drupal\Core\Cache\CacheableJsonResponse;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Controller\ControllerBase;
use Drupal\media\Entity\Media;
use Drupal\node\Entity\Node;

/**
 * GET /api/atoo/reglages : les réglages publics de l'appli, en JSON.
 *
 * Lecture seule et anonyme, comme le reste de l'API (JSON:API) : on n'expose
 * que des valeurs choisies une à une, jamais toute la config. Réponse mise en
 * cache par Drupal et vidée dès qu'un réglage, une photo ou le lieu choisi change.
 */
final class AtooReglagesApiController extends ControllerBase {

  public function get(): CacheableJsonResponse {
    $reglages = AtooReglages::all();
    // Réglages enregistrés (étiquette vidée à chaque enregistrement) et config
    // de départ (lue tant que rien n'est enregistré).
    $cache = CacheableMetadata::createFromObject($this->config('atoo_contenu.settings'))
      ->addCacheTags([AtooReglages::CACHE_TAG]);

    // Photo de chaque carte de Découvrir : adresse relative, ou null.
    $cartes = [];
    foreach (AtooCartes::CARTES as $key => $label) {
      $id = $reglages[$key];
      $media = $id ? Media::load($id) : NULL;
      if ($media) {
        $cache->addCacheableDependency($media);
      }
      // « carte_itineraires » => « itineraires » dans la réponse.
      $cartes[substr($key, strlen('carte_'))] = AtooCartes::photoUrl($media);
    }

    // Lieu à la une : son code, ou null (l'appli fait alors tourner les lieux).
    // Dépendance de cache sur le lieu : dépublié ou sans photo, il disparaît aussitôt.
    $lieu = $reglages['lieu_a_la_une'] ? Node::load($reglages['lieu_a_la_une']) : NULL;
    if ($lieu) {
      $cache->addCacheableDependency($lieu);
    }

    // Campagne : la réponse suit aussi la ville ou l'événement visé (renommé,
    // dépublié…). Un événement qui se termine ne change rien en base : une heure
    // de cache au plus, et l'appli revérifie de son côté.
    $campagne = AtooCampagne::forApp();
    $cache->addCacheTags(['taxonomy_term_list:ville', 'node_list:evenement']);
    if ($campagne) {
      $cache->mergeCacheMaxAge(3600);
    }
    $response = new CacheableJsonResponse([
      'placesAffiche' => $reglages['places_affiche'] ?? 4,
      'cartes' => $cartes,
      'lieuALaUne' => AtooLieuALaUne::code($lieu),
      // Campagne de l'accueil, ou null (coupée, sans titre). Dates vérifiées par l'appli.
      'campagne' => $campagne,
    ]);
    $response->addCacheableDependency($cache);
    return $response;
  }

}
