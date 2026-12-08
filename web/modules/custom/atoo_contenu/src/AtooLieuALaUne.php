<?php

declare(strict_types=1);

namespace Drupal\atoo_contenu;

use Drupal\node\NodeInterface;

/**
 * Lieu « À la une » de Découvrir, choisi dans Réglages de l'appli.
 *
 * Seul un lieu publié et qui a une photo peut être choisi : l'appli en fait une
 * grande affiche, qui n'a pas de sens sans image. Sans choix (ou si le lieu
 * choisi est dépublié, supprimé ou perd sa photo), l'appli fait tourner les
 * lieux avec photo chaque semaine.
 */
final class AtooLieuALaUne {

  /**
   * Lieux proposés dans la liste : [identifiant => titre], par ordre alphabétique.
   *
   * @return array<int, string>
   */
  public static function options(): array {
    $ids = \Drupal::entityQuery('node')
      ->accessCheck(TRUE)
      ->condition('type', 'lieu')
      ->condition('status', 1)
      ->exists('field_photo')
      ->sort('title')
      ->execute();
    $options = [];
    foreach (\Drupal::entityTypeManager()->getStorage('node')->loadMultiple($ids) as $id => $node) {
      $options[(int) $id] = $node->label();
    }
    return $options;
  }

  /**
   * Vrai si ce contenu peut être à la une : un lieu publié, avec une photo.
   */
  public static function ok(?NodeInterface $node): bool {
    return $node !== NULL
      && $node->bundle() === 'lieu'
      && $node->isPublished()
      && !$node->get('field_photo')->isEmpty();
  }

  /**
   * Code du lieu pour l'appli (son field_code, l'identifiant qu'elle connaît), ou NULL.
   */
  public static function code(?NodeInterface $node): ?string {
    if (!self::ok($node)) {
      return NULL;
    }
    $code = trim((string) $node->get('field_code')->value);
    return $code === '' ? NULL : $code;
  }

}
