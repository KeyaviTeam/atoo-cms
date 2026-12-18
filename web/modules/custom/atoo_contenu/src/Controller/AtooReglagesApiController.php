<?php

declare(strict_types=1);

namespace Drupal\atoo_contenu\Controller;

use Drupal\atoo_contenu\AtooCampagne;
use Drupal\atoo_contenu\AtooCartes;
use Drupal\atoo_contenu\AtooLieuALaUne;
use Drupal\atoo_contenu\AtooReglages;
use Drupal\Core\Cache\CacheableJsonResponse;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Cache\CacheableResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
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
    $campagnes = AtooCampagne::forApp();
    $cache->addCacheTags(['taxonomy_term_list:ville', 'node_list:evenement']);
    if ($campagnes) {
      $cache->mergeCacheMaxAge(3600);
    }
    $response = new CacheableJsonResponse([
      'placesAffiche' => $reglages['places_affiche'] ?? 4,
      'cartes' => $cartes,
      'lieuALaUne' => AtooLieuALaUne::code($lieu),
      // Campagnes de l'accueil affichées et pas encore terminées, des plus
      // proches aux plus lointaines. L'appli montre celle dont les dates
      // couvrent le jour (vérifiées de son côté : la réponse est en cache).
      'campagnesVersion' => 1,
      'campagnes' => $campagnes,
      // Ancien format, lu par les applis d'avant la liste.
      'campagne' => AtooCampagne::ancienFormat($campagnes),
    ]);
    $response->addCacheableDependency($cache);
    return $response;
  }


  /**
   * Décor d'une campagne : SVG nettoyé (AtooSvg). L'adresse change avec le
   * dessin (empreinte) : l'appli garde sa copie tant qu'elle ne change pas.
   *
   * Servi comme une image : type fixe, pas de devinette du navigateur, et une
   * politique de sécurité qui interdit tout script si quelqu'un l'ouvre.
   */
  public function decor(string $id, string $fichier): CacheableResponse {
    $c = AtooCampagne::idOk($id) ? AtooCampagne::get($id) : NULL;
    $svg = $c ? AtooCampagne::decorSvg($c) : NULL;
    if (!$svg || $fichier !== AtooCampagne::hash($svg) . '.svg') {
      throw new NotFoundHttpException();
    }
    $response = new CacheableResponse($svg, 200, [
      'Content-Type' => 'image/svg+xml; charset=utf-8',
      'X-Content-Type-Options' => 'nosniff',
      'Content-Security-Policy' => "default-src 'none'; sandbox",
    ]);
    $response->addCacheableDependency((new CacheableMetadata())->addCacheTags([AtooReglages::CACHE_TAG]));
    return $response;
  }

}
