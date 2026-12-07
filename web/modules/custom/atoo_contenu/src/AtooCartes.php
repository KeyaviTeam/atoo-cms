<?php

declare(strict_types=1);

namespace Drupal\atoo_contenu;

use Drupal\image\Entity\ImageStyle;
use Drupal\media\Entity\Media;
use Drupal\media\MediaInterface;

/**
 * Photos des cartes « Itinéraires » et « Événements » de Découvrir.
 *
 * Choisies à la main dans Réglages de l'appli (une photo de la médiathèque).
 * Les cartes n'affichent pas de crédit : seules les licences qui ne
 * l'exigent pas sont acceptées. Partagé par le formulaire (vérification) et
 * l'API (adresse de la photo).
 */
final class AtooCartes {

  /** Clé de config => nom de la carte. */
  public const CARTES = [
    'carte_itineraires' => 'Itinéraires',
    'carte_evenements' => 'Événements',
  ];

  /**
   * Licences sans obligation de citer l'auteur sur la photo.
   *
   * CC BY et CC BY-SA l'imposent là où la photo s'affiche : refusées ici.
   * « Licence Unsplash » ne l'impose pas non plus, mais Atoo n'en utilise plus.
   */
  public const LICENCES_SANS_CREDIT = ['atoo', 'autorisation_ecrite', 'cc0', 'domaine_public'];

  /**
   * Photos utilisables sur une carte, pour la liste du formulaire :
   * [identifiant => « nom · licence »], les plus récentes d'abord.
   *
   * @param array<string, string> $licences
   *   Libellés des licences (valeur => libellé).
   */
  public static function options(array $licences): array {
    $ids = \Drupal::entityQuery('media')
      ->accessCheck(TRUE)
      ->condition('bundle', 'photo')
      ->condition('status', 1)
      ->condition('field_licence', self::LICENCES_SANS_CREDIT, 'IN')
      ->sort('mid', 'DESC')
      ->execute();
    $options = [];
    foreach (Media::loadMultiple($ids) as $id => $media) {
      $licence = (string) $media->get('field_licence')->value;
      $options[$id] = $media->label() . ' · ' . ($licences[$licence] ?? $licence);
    }
    return $options;
  }

  /**
   * Vrai si cette photo peut aller sur une carte (sans crédit affiché).
   */
  public static function licenceOk(MediaInterface $media): bool {
    return $media->bundle() === 'photo'
      && in_array((string) $media->get('field_licence')->value, self::LICENCES_SANS_CREDIT, TRUE);
  }

  /**
   * Adresse (relative au site) de la photo en taille « large », ou NULL.
   *
   * Relative : l'appli la complète avec l'adresse du CMS qu'elle connaît, et
   * refuse toute autre origine.
   */
  public static function photoUrl(?MediaInterface $media): ?string {
    if (!$media || !$media->isPublished() || !self::licenceOk($media)) {
      return NULL;
    }
    $file = $media->get('field_media_image')->entity;
    $style = ImageStyle::load('large');
    if (!$file || !$style) {
      return NULL;
    }
    return \Drupal::service('file_url_generator')->transformRelative($style->buildUrl($file->getFileUri()));
  }

}
